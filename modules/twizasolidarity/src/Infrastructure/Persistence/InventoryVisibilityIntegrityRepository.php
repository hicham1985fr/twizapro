<?php
/**
 * TWIZA Solidarity — integrity of what the inventory views are allowed to say.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  STRICTLY READ-ONLY. NOTHING HERE MOVES OR COUNTS STOCK.               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * These guard the READING of a ledger that other phases write. The failures
 * that matter are not bad data — the ledger is append-only and already
 * guarded — but a view that quietly answers a different question than the one
 * on screen.
 *
 * `inventory_transit_counted_as_physical` is the one worth reading twice.
 * Adding declared units to counted ones is a one-line change that makes every
 * number on the page larger and more satisfying, and it would let a
 * cooperative believe TWIZA can sell goods nobody has opened a box to confirm.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Application\Inventory\CooperativeInventoryView;
use Twiza\Solidarity\Application\Inventory\SalesPointInventoryView;
use Twiza\Solidarity\Infrastructure\Source\ModuleSourceIndex;

final class InventoryVisibilityIntegrityRepository
{
    private const SEVERITY_ERROR = 'error';
    private const SAMPLE_LIMIT = 5;
    /* The screen this check sends the operator to. It named a class that
       has no tab, so the row rendered a link that led nowhere. */
    private const TARGET = 'AdminTsStockLedger';

    /** ADR-165: a scanner that names its own needles reports itself. */
    private const SELF = 'InventoryVisibilityIntegrityRepository.php';

    private const REPOSITORY = 'CooperativeInventoryRepository.php';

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
        return [
            $this->tenantPredicateMissing(),
            $this->transitCountedAsPhysical(),
            $this->balanceClamped(),
            $this->viewSelectsSupplierOrDemand(),
            $this->secondBalanceStored(),
            $this->negativeBalancePresent(),
        ];
    }

    /* ═══════════ structural: meaningful with one pilot batch ═══════════ */

    /**
     * Does an inventory query forget whose goods it is counting?
     *
     * Provenance lives on the batch, so the tenant predicate is a column
     * comparison. Dropping it would merge two cooperatives supplying the same
     * product into one number, and each would be shown the other's goods.
     */
    private function tenantPredicateMissing(): array
    {
        $offenders = [];
        $code = $this->repositorySource();

        if ($code === null) {
            return $this->result('inventory_tenant_predicate_missing', self::SEVERITY_ERROR,
                1, self::REPOSITORY . ' could not be read');
        }

        foreach ([
            ['physicalByPoint', 'id_ts_cooperative_snapshot` = ', 'no longer scopes by batch provenance'],
            ['inTransitByPoint', 's.`id_ts_cooperative` = ', 'no longer scopes by the sending cooperative'],
            ['physicalAtPoint', 'l.`id_ts_sales_point` = ', 'no longer scopes by sales point'],
            /* The cooperative must remain part of the grouping key too, or
               two tenants collapse into one row even with the predicate. */
            ['physicalByPoint', 'GROUP BY b.`id_ts_cooperative_snapshot`', 'has left the physical grouping key'],
        ] as [$method, $needle, $complaint]) {
            $body = self::methodBody($code, $method);

            if ($body === null || strpos($body, $needle) === false) {
                $offenders[] = $method . '() ' . $complaint;
            }
        }

        return $this->result('inventory_tenant_predicate_missing', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Have declared units started counting as counted units?
     *
     * The two totals are reported separately and must never be summed. A view
     * exposing a combined figure would be selling goods nobody has seen.
     */
    private function transitCountedAsPhysical(): array
    {
        $offenders = [];
        $code = $this->viewSource();

        if ($code === null) {
            return $this->result('inventory_transit_counted_as_physical', self::SEVERITY_ERROR, 0, '');
        }

        /* A key summing the two, under any of the obvious names. */
        foreach (['total' . '_units', 'available' . '_units', 'combined' . '_units',
            'all' . '_units'] as $shape) {
            if (strpos($code, $shape) !== false) {
                $offenders[] = 'the view exposes ' . $shape;
            }
        }

        if (preg_match('/physical_units.{0,40}\+.{0,40}in_transit_units/s', $code)
            || preg_match('/in_transit_units.{0,40}\+.{0,40}physical_units/s', $code)) {
            $offenders[] = 'the two totals are added together';
        }

        /* The in-transit query must read SHIPMENTS, never the ledger: goods
           nobody has counted have no movement row. */
        $repository = $this->repositorySource();

        /* BOUNDED TO THE METHOD BODY, PROPERLY.

           Draft 1 used `.*?` with /s and ran past the end of
           inTransitByPoint() into physicalAtPoint(), which reads the ledger
           legitimately — the check reported its own subject as a defect.

           Draft 2 used `[^;]*?`, which stops at the FIRST semicolon — the
           guard clause, several lines before the SQL. That check could
           never fire again: a diagnostic reporting perfect health because
           it cannot see, which is the failure this codebase has met four
           times now.

           So the body is extracted first, and only then searched. */
        $body = self::methodBody($repository, 'inTransitByPoint');

        if ($body !== null && strpos($body, 'ts_stock_movement') !== false) {
            $offenders[] = 'in-transit is read from the stock ledger';
        }

        return $this->result('inventory_transit_counted_as_physical', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Is a negative balance being hidden?
     *
     * `GREATEST(0, …)` or a `max(0, …)` in the read path would turn a ledger
     * integrity problem into a tidy zero on the one screen somebody might
     * have noticed it on.
     */
    private function balanceClamped(): array
    {
        $offenders = [];
        $repository = $this->repositorySource();

        /* P17-D8.1 MADE THIS PRECISE, because one floor is now legitimate.

           `public_sellable` is floored at zero deliberately: a customer
           cannot buy minus two. That is only acceptable because
           `raw_sellable` sits beside it keeping the sign, so an
           over-reservation stays visible.

           A clamp on a PHYSICAL balance has no such companion and would
           delete the evidence outright — so the physical methods are
           checked, and the sellable one is checked for the OPPOSITE
           property: that its raw twin is still unclamped. */
        foreach (['physicalByPoint', 'physicalAtPoint', 'inTransitByPoint'] as $method) {
            $body = self::methodBody($repository, $method);

            if ($body === null) {
                continue;
            }

            foreach (['GREA' . 'TEST(0', 'max(0,', '< 0 ? 0'] as $shape) {
                if (stripos($body, $shape) !== false) {
                    $offenders[] = $method . '() clamps a balance with ' . trim($shape);
                }
            }
        }

        $sellable = self::methodBody($repository, 'sellableByPoint');

        if ($sellable !== null
            && strpos($sellable, "'raw_sellable' => \$physical - \$reserved") === false) {
            $offenders[] = 'the raw sellable figure no longer keeps its sign';
        }

        /* And the view must read the RAW figure when asking about oversell:
           the floored one cannot be negative, so it would always say no. */
        $oversell = self::methodBody($this->viewSource(), 'hasOversell');

        if ($oversell !== null && strpos($oversell, 'raw_sellable') === false) {
            $offenders[] = 'the oversell flag no longer reads the raw figure';
        }

        return $this->result('inventory_balance_clamped', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Has a read model started choosing a supplier or creating a demand?
     *
     * Seeing an empty shelf is evidence. Deciding who fills it is a governed
     * decision that lives in the P11 domain and is driven by a person.
     */
    private function viewSelectsSupplierOrDemand(): array
    {
        $offenders = [];

        if (CooperativeInventoryView::selectsSupplier()) {
            $offenders[] = 'the cooperative view selects a supplier';
        }

        if (CooperativeInventoryView::suggestsQuantity()) {
            $offenders[] = 'the cooperative view suggests a quantity';
        }

        if (SalesPointInventoryView::selectsSupplier()) {
            $offenders[] = 'the sales-point view selects a supplier';
        }

        if (SalesPointInventoryView::createsDemand()) {
            $offenders[] = 'the sales-point view creates replenishment demand';
        }

        $shapes = ['choose' . 'Supplier', 'select' . 'Supplier', 'recommended' . 'Supplier',
            'supplier' . 'Score', 'supplier' . 'Rank', 'auto' . 'Replenish',
            'select' . 'CustomerOrder', 'fallback' . 'ToCooperative'];

        foreach ($this->source->paths(['src']) as $path) {
            $base = basename($path);

            if ($base === self::SELF || strpos($path, '/Inventory/') === false) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            foreach ($shapes as $shape) {
                if (stripos($code, $shape) !== false) {
                    $offenders[] = $base . ': ' . $shape;
                }
            }
        }

        return $this->result('inventory_view_selects_supplier', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /* ═════════════════════ data: read the database ═════════════════════ */

    /**
     * A stored per-cooperative or per-point balance beside the ledger's.
     *
     * Every quantity these views report is derived. A cached figure would be
     * the one nobody refreshes on the day it matters, and the discrepancy
     * would have no arbiter (ADR-259).
     */
    private function secondBalanceStored(): array
    {
        $suspects = ['cooperative_balance', 'point_balance', 'inventory_balance',
            'cached_quantity', 'physical_quantity_cache'];

        $rows = (array) $this->db->executeS(
            'SELECT CONCAT(`TABLE_NAME`, \'.\', `COLUMN_NAME`) AS id
               FROM information_schema.`COLUMNS`
              WHERE `TABLE_SCHEMA` = DATABASE()
                AND `TABLE_NAME` LIKE \'' . pSQL(_DB_PREFIX_) . 'ts\\_%\'
                AND `COLUMN_NAME` IN (\'' . implode('\', \'', array_map('pSQL', $suspects)) . '\')');

        $names = [];

        foreach (array_slice($rows, 0, self::SAMPLE_LIMIT) as $row) {
            $names[] = (string) $row['id'];
        }

        return $this->result('inventory_second_balance_stored', self::SEVERITY_ERROR,
            count($rows), implode(', ', $names));
    }

    /**
     * A batch whose ledger balance has gone below zero.
     *
     * Reported rather than clamped. More stock left a location than ever
     * entered it, which is an integrity fault somewhere upstream — and the
     * views deliberately show it, so this exists to make sure somebody is
     * told even when nobody opens the page.
     */
    private function negativeBalancePresent(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT CONCAT(`id_ts_stock_batch`, \'@\', `id_ts_storage_location`) AS id
               FROM `' . _DB_PREFIX_ . 'ts_stock_movement`
              GROUP BY `id_ts_stock_batch`, `id_ts_storage_location`
             HAVING SUM(`quantity_delta`) < 0');

        $names = [];

        foreach (array_slice($rows, 0, self::SAMPLE_LIMIT) as $row) {
            $names[] = (string) $row['id'];
        }

        return $this->result('inventory_negative_balance', self::SEVERITY_ERROR,
            count($rows), implode(', ', $names));
    }

    /* ═══════════════════════════ plumbing ══════════════════════════════ */

    /**
     * One method's body, from its signature to its closing brace.
     *
     * Every needle below is searched INSIDE a body rather than across the
     * file, because a pattern that can wander into the next method reports
     * the innocent, and one that stops at the first semicolon reports
     * nobody at all. Both have happened here.
     */
    private static function methodBody(?string $code, string $method): ?string
    {
        if ($code === null) {
            return null;
        }

        $pattern = '/function ' . preg_quote($method, '/') . '\(.*?\n    \}/s';

        return preg_match($pattern, $code, $m) === 1 ? $m[0] : null;
    }

    private function repositorySource(): ?string
    {
        return $this->sourceOf(self::REPOSITORY, ['src']);
    }

    private function viewSource(): ?string
    {
        return $this->sourceOf('CooperativeInventoryView.php', ['src']);
    }

    /** @param string[] $roots */
    private function sourceOf(string $basename, array $roots): ?string
    {
        foreach ($this->source->paths($roots) as $path) {
            if (basename($path) === $basename) {
                return $this->source->withoutComments($path);
            }
        }

        return null;
    }

    /** @return array{key:string,severity:string,count:int,sample:string,target:string} */
    private function result(string $key, string $severity, int $count, string $sample): array
    {
        return ['key' => $key, 'severity' => $severity, 'count' => $count,
            'sample' => $sample, 'target' => self::TARGET];
    }
}
