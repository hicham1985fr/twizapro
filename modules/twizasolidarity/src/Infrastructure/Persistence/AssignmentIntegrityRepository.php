<?php
/**
 * TWIZA Solidarity — integrity of order-line seller assignment.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  STRICTLY READ-ONLY. NOTHING HERE REPAIRS ANYTHING.                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Two checks are worth reading before the rest.
 *
 * `assignment_batch_cooperative_mismatch` compares the two seller facts this
 * installation now has: the assignment says who was SELECTED, and the batch
 * chain says whose stock was CONSUMED. They should agree. When they do not,
 * something real happened — work was moved without the stock following, or
 * stock was drawn from the wrong place — and no automatic repair could know
 * which. It is reported, never fixed.
 *
 * `assignment_automatic_selection_reachable` guards the promise the whole
 * phase rests on. A `chooseSeller()` appearing anywhere on a production path
 * would turn a record of human decisions into an allocator, and it would do so
 * without a single row looking wrong.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Assignment\AssignmentStatus;
use Twiza\Solidarity\Infrastructure\Source\ModuleSourceIndex;

final class AssignmentIntegrityRepository
{
    private const SEVERITY_ERROR = 'error';
    private const SEVERITY_WARNING = 'warning';
    private const SAMPLE_LIMIT = 5;
    private const TARGET = 'AdminTsOrderOutcomes';

    /** ADR-165: a scanner that names its own needles reports itself. */
    private const SELF = 'AssignmentIntegrityRepository.php';

    /** @var \Db */
    private $db;

    /** @var ModuleSourceIndex */
    private $source;

    public function __construct(?\Db $db = null, ?ModuleSourceIndex $source = null)
    {
        $this->db = $db ?? \Db::getInstance();
        $this->source = $source ?? new ModuleSourceIndex();
    }

    /** @return array<int,array{key:string,severity:string,count:int,sample:string,target:string}> */
    public function runAll(): array
    {
        /* Source checks answer with zero rows, which is this installation's
           state, and are exactly where a regression would otherwise hide. */
        $checks = [
            $this->automaticSelectionReachable(),
            $this->observerOrSimulationAssigns(),
            $this->sellerIdentityRewritten(),
            $this->historicalBackfill(),
            $this->involvementTreatedAsResponsibility(),
        ];

        if (!$this->tableExists('ts_order_line_assignment')) {
            return $checks;
        }

        return array_merge($checks, [
            $this->duplicateActiveAssignment(),
            $this->offerBelongsToAnotherCooperative(),
            $this->productDoesNotMatchLine(),
            $this->quantityExceedsLine(),
            $this->invalidQuantity(),
            $this->orphanOrderLine(),
            $this->orphanCooperative(),
            $this->orphanOffer(),
            $this->missingProvenance(),
            $this->batchCooperativeMismatch(),
        ]);
    }

    private function table(): string
    {
        return _DB_PREFIX_ . 'ts_order_line_assignment';
    }

    /* ═════════════════ the firewall, meaningful with zero rows ═══════════ */

    private function automaticSelectionReachable(): array
    {
        $offenders = [];

        /* Assembled from parts so this file does not match itself. */
        $shapes = ['function choose' . 'Seller', 'function choose' . 'Cooperative',
            'function select' . 'Seller', 'function auto' . 'Assign'];

        foreach ($this->source->paths(['src', 'controllers', 'cli']) as $path) {
            if (basename($path) === self::SELF) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            foreach ($shapes as $shape) {
                if (stripos($code, $shape) !== false) {
                    $offenders[] = basename($path) . ': ' . $shape;
                }
            }
        }

        return $this->result('assignment_automatic_selection_reachable',
            self::SEVERITY_ERROR, count($offenders), implode('; ', $offenders));
    }

    private function observerOrSimulationAssigns(): array
    {
        $offenders = [];

        $names = ['OrderLineAssignmentRepository', 'OrderLineAssignmentService',
            'ts_order_line' . '_assignment'];

        foreach ($this->source->paths(['src/Application/Allocation', 'src/Domain/Allocation',
            'src/Simulation']) as $path) {
            $code = $this->source->withoutComments($path);

            foreach ($names as $needle) {
                if (strpos($code, $needle) !== false) {
                    $offenders[] = basename($path) . ' reaches ' . $needle;
                }
            }
        }

        return $this->result('assignment_written_by_observer_or_simulation',
            self::SEVERITY_ERROR, count($offenders), implode('; ', $offenders));
    }

    /**
     * An UPDATE that rewrites who the seller was.
     *
     * Supersession may touch the status, the active key and the audit columns.
     * Touching the cooperative, the offer or the quantity would erase the
     * answer to "who held this line in May".
     */
    private function sellerIdentityRewritten(): array
    {
        $offenders = [];

        foreach ($this->source->paths(['src', 'controllers', 'cli']) as $path) {
            if (basename($path) === self::SELF) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            if (strpos($code, 'ts_order_line' . '_assignment') === false) {
                continue;
            }

            foreach (['id_ts_cooperative', 'id_ts_cooperative_product_offer',
                'assigned_quantity'] as $frozen) {
                if (preg_match('/SET[^;]{0,400}' . preg_quote($frozen, '/') . '\s*=/i', $code)) {
                    $offenders[] = basename($path) . ' updates ' . $frozen;
                }
            }

            /* ADR-165: assembled from parts, or topic 9 reports this scanner
 for naming the very statements it exists to find. */
            foreach (['DELE' . 'TE FROM', 'TRUN' . 'CATE'] as $destructive) {
                /* The table may be named literally OR through the accessor
                   the rest of this repository uses. Matching only the literal
                   let a real `DELETE FROM \` . tableName() . \`` through — which
                   is precisely how such a line would actually be written. */
                if (preg_match('/' . preg_quote($destructive, '/')
                    . '[^;]{0,80}(ts_order_line_assignment|tableName\s*\()/i', $code)) {
                    $offenders[] = basename($path) . ' destroys assignment history';
                }
            }
        }

        return $this->result('assignment_seller_identity_rewritten',
            self::SEVERITY_ERROR, count($offenders), implode('; ', $offenders));
    }

    private function historicalBackfill(): array
    {
        $offenders = [];

        foreach ($this->source->paths(['upgrade', 'cli']) as $path) {
            $code = $this->source->withoutComments($path);

            if (preg_match('/INSERT\s+(INTO|IGNORE)[^;]{0,80}ts_order_line_assignment/i', $code)
                || preg_match('/->insert\s*\(\s*[\'"]ts_order_line_assignment/i', $code)) {
                $offenders[] = basename($path) . ' writes assignments';
            }
        }

        return $this->result('assignment_historical_backfill',
            self::SEVERITY_ERROR, count($offenders), implode('; ', $offenders));
    }

    /**
     * Code that turns "the seller was involved" into "the seller is responsible".
     *
     * The P17-B.1 invariant, guarded at the boundary where it is now newly
     * possible to break: involvement became answerable in this phase, and the
     * tempting next line is `if ($involved) { $party = SELLER; }`.
     */
    private function involvementTreatedAsResponsibility(): array
    {
        $offenders = [];

        foreach ($this->source->paths(['src']) as $path) {
            if (basename($path) === self::SELF) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            if (stripos($code, 'involve') === false) {
                continue;
            }

            /* The violation is ASSIGNING seller responsibility, not comparing
               against it. `$party = AttributionParty::SELLER` near involvement
               is the failure; `if ($party === SELLER && !$involved) throw` is
               the guard, and `WHERE attribution = SELLER AND involved = 0` is
               the diagnostic that finds violations.

               Matching mere proximity reported both of those — a check that
               reports the code enforcing it is worse than no check, because it
               trains people to silence the one that would have caught the real
               thing. The comparison operators are excluded explicitly. */
            /* Proximity is the wrong measure in both directions. Requiring the
               two on the same line missed a violation split across two
               statements; allowing any proximity reported the guard.

               What actually separates them is the OPERATOR. A file that talks
               about involvement and ASSIGNS the seller party is deriving one
               from the other; a file that only ever COMPARES against it is
               enforcing or reporting the rule. */
            /* The namespace prefix is optional: a violation written as
               `\Twiza\Solidarity\Domain\Outcome\AttributionParty::SELLER`
               evaded a pattern anchored on the short name alone. */
            $seller = '(?:\\\\?[A-Za-z_][A-Za-z0-9_]*\\\\)*AttributionParty::SELLER\b';

            if (preg_match('/(?<![=!<>])=(?!=)\s*' . $seller . '/', $code)
                || preg_match('/=>\s*' . $seller . '/', $code)) {
                $offenders[] = basename($path) . ' derives seller responsibility from involvement';
            }
        }

        return $this->result('assignment_involvement_treated_as_responsibility',
            self::SEVERITY_ERROR, count($offenders), implode('; ', $offenders));
    }

    /* ═════════════════════════ the recorded rows ════════════════════════ */

    private function duplicateActiveAssignment(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT `id_order_detail` AS `code` FROM `' . $this->table() . '`
              WHERE `active_line_key` IS NOT NULL
              GROUP BY `id_order_detail` HAVING COUNT(*) > 1');

        return $this->rows('assignment_duplicate_active', self::SEVERITY_ERROR, $rows);
    }

    private function offerBelongsToAnotherCooperative(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT a.`id_ts_order_line_assignment` AS `code`
               FROM `' . $this->table() . '` a
               INNER JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                       ON o.`id_ts_cooperative_product_offer` = a.`id_ts_cooperative_product_offer`
              WHERE o.`id_ts_cooperative` <> a.`id_ts_cooperative`');

        return $this->rows('assignment_offer_wrong_cooperative', self::SEVERITY_ERROR, $rows);
    }

    private function productDoesNotMatchLine(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT a.`id_ts_order_line_assignment` AS `code`
               FROM `' . $this->table() . '` a
               INNER JOIN `' . _DB_PREFIX_ . 'order_detail` d
                       ON d.`id_order_detail` = a.`id_order_detail`
              WHERE d.`product_id` <> a.`id_product`
                 OR d.`product_attribute_id` <> a.`id_product_attribute`');

        return $this->rows('assignment_product_mismatch', self::SEVERITY_ERROR, $rows);
    }

    private function quantityExceedsLine(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT a.`id_order_detail` AS `code`
               FROM `' . $this->table() . '` a
               INNER JOIN `' . _DB_PREFIX_ . 'order_detail` d
                       ON d.`id_order_detail` = a.`id_order_detail`
              WHERE a.`active_line_key` IS NOT NULL
              GROUP BY a.`id_order_detail`, d.`product_quantity`
             HAVING SUM(a.`assigned_quantity`) > d.`product_quantity`');

        return $this->rows('assignment_quantity_exceeds_line', self::SEVERITY_ERROR, $rows);
    }

    private function invalidQuantity(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_order_line_assignment` AS `code` FROM `' . $this->table() . '`
              WHERE `assigned_quantity` = 0');

        return $this->rows('assignment_quantity_invalid', self::SEVERITY_ERROR, $rows);
    }

    private function orphanOrderLine(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT a.`id_ts_order_line_assignment` AS `code` FROM `' . $this->table() . '` a
               LEFT JOIN `' . _DB_PREFIX_ . 'order_detail` d
                      ON d.`id_order_detail` = a.`id_order_detail`
              WHERE d.`id_order_detail` IS NULL');

        return $this->rows('assignment_orphan_order_line', self::SEVERITY_ERROR, $rows);
    }

    private function orphanCooperative(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT a.`id_ts_order_line_assignment` AS `code` FROM `' . $this->table() . '` a
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                      ON c.`id_ts_cooperative` = a.`id_ts_cooperative`
              WHERE c.`id_ts_cooperative` IS NULL');

        return $this->rows('assignment_orphan_cooperative', self::SEVERITY_ERROR, $rows);
    }

    private function orphanOffer(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT a.`id_ts_order_line_assignment` AS `code` FROM `' . $this->table() . '` a
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                      ON o.`id_ts_cooperative_product_offer` = a.`id_ts_cooperative_product_offer`
              WHERE o.`id_ts_cooperative_product_offer` IS NULL');

        return $this->rows('assignment_orphan_offer', self::SEVERITY_ERROR, $rows);
    }

    private function missingProvenance(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_order_line_assignment` AS `code` FROM `' . $this->table() . '`
              WHERE `eligibility_policy_version` = \'\' OR `assignment_policy_version` = \'\'
                 OR (`created_by_actor_type` = \'employee\' AND `created_by_actor_id` = 0)');

        return $this->rows('assignment_missing_provenance', self::SEVERITY_ERROR, $rows);
    }

    /**
     * The assignment says one cooperative; the consumed batch says another.
     *
     * Both facts are legitimate and they answer different questions — who was
     * selected, and whose stock moved. A disagreement is an operational
     * integrity problem for a human, and auto-repairing it would mean choosing
     * which of two true records to destroy.
     */
    private function batchCooperativeMismatch(): array
    {
        foreach (['ts_order_fulfillment', 'ts_fulfillment_item', 'ts_fulfillment_allocation',
            'ts_stock_batch'] as $required) {
            if (!$this->tableExists($required)) {
                return $this->result('assignment_batch_cooperative_mismatch',
                    self::SEVERITY_WARNING, 0, '');
            }
        }

        $rows = (array) $this->db->executeS(
            'SELECT a.`id_ts_order_line_assignment` AS `code`
               FROM `' . $this->table() . '` a
               INNER JOIN `' . _DB_PREFIX_ . 'ts_fulfillment_item` fi
                       ON fi.`id_order_detail` = a.`id_order_detail`
               INNER JOIN `' . _DB_PREFIX_ . 'ts_fulfillment_allocation` fa
                       ON fa.`id_ts_fulfillment_item` = fi.`id_ts_fulfillment_item`
               INNER JOIN `' . _DB_PREFIX_ . 'ts_stock_batch` b
                       ON b.`id_ts_stock_batch` = fa.`id_ts_stock_batch`
               INNER JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                       ON o.`id_ts_cooperative_product_offer` = b.`id_ts_cooperative_product_offer`
              WHERE a.`assignment_status` IN (\'' . pSQL(AssignmentStatus::ASSIGNED) . '\','
                . '\'' . pSQL(AssignmentStatus::ACCEPTED) . '\','
                . '\'' . pSQL(AssignmentStatus::FULFILLED) . '\')
                AND o.`id_ts_cooperative` <> a.`id_ts_cooperative`');

        return $this->rows('assignment_batch_cooperative_mismatch', self::SEVERITY_ERROR, $rows);
    }

    /* ═══════════════════════════ helpers ════════════════════════════════ */

    /** @param array<int,array<string,mixed>> $rows */
    private function rows(string $key, string $severity, array $rows): array
    {
        $sample = [];

        foreach (array_slice($rows, 0, self::SAMPLE_LIMIT) as $row) {
            $sample[] = (string) ($row['code'] ?? '');
        }

        return $this->result($key, $severity, count($rows), implode(', ', $sample));
    }

    private function result(string $key, string $severity, int $count, string $sample): array
    {
        return ['key' => $key, 'severity' => $severity, 'count' => $count,
            'sample' => $sample, 'target' => self::TARGET];
    }

    private function tableExists(string $table): bool
    {
        try {
            $rows = $this->db->executeS('SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\'');

            return is_array($rows) && $rows !== [];
        } catch (\Throwable $e) {
            return false;
        }
    }
}
