<?php
/**
 * TWIZA Solidarity — integrity of sales-point authorization.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  STRICTLY READ-ONLY. NOTHING HERE GRANTS OR REVOKES ANYTHING.          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * An empty authorization table is the CORRECT state of a workflow nobody has
 * started using, so none of these warn about emptiness (§44). What they watch
 * for is the shape of a permission quietly becoming something else: a grant
 * pointing at an employee or a building that no longer exists, an operation
 * path that stopped asking, or the request being trusted to name its own
 * authority.
 *
 * `access_receiving_trusts_request` is the one worth reading twice. The
 * destination is read from the SHIPMENT under its lock precisely so a caller
 * cannot nominate the building it would like to be judged against — and that
 * property lives in one line of one method, which is exactly the kind of line
 * a later refactor moves without noticing.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\SalesPoint\SalesPointAuthorization;
use Twiza\Solidarity\Infrastructure\Source\ModuleSourceIndex;

final class SalesPointAccessIntegrityRepository
{
    private const SEVERITY_ERROR = 'error';

    /* The first non-error this repository emits. Everything it checked until
       now was a contradiction in the data; « nobody is authorized here yet »
       is work that has not been done, which is a different kind of finding
       and must not turn the health screen red. */
    private const SEVERITY_WARNING = 'warning';
    private const SAMPLE_LIMIT = 5;
    private const TARGET = 'AdminTsSalesPoints';

    /** ADR-165: a scanner that names its own needles reports itself. */
    private const SELF = 'SalesPointAccessIntegrityRepository.php';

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
        $checks = [
            $this->receivingTrustsRequest(),
            $this->authorizationBypassed(),
            $this->superAdminBypassAdded(),
        ];

        if (!$this->tableExists(SalesPointAuthorizationRepository::TABLE)) {
            return $checks;
        }

        return array_merge($checks, [
            $this->grantWithoutEmployee(),
            $this->grantForMissingPoint(),
            $this->grantWithoutGrantor(),
            $this->liveGrantCarryingRevocation(),
            $this->sellablePointWithoutOperator(),
        ]);
    }

    /* ═══════════ structural: meaningful with an empty table ═══════════ */

    /**
     * Does the receiving path judge a point the REQUEST chose?
     *
     * The only point that matters is the one the goods are addressed to, so
     * the destination is read from the shipment row. A refactor that started
     * passing a caller-supplied id would look harmless and would let anybody
     * authorized for any point receive into every point.
     */
    private function receivingTrustsRequest(): array
    {
        $offenders = [];
        $path = null;

        foreach ($this->source->paths(['src']) as $candidate) {
            if (basename($candidate) === 'ReceivingSessionService.php') {
                $path = $candidate;

                break;
            }
        }

        if ($path === null) {
            return $this->result('access_receiving_trusts_request', self::SEVERITY_ERROR,
                1, 'ReceivingSessionService.php could not be read');
        }

        $code = $this->source->withoutComments($path);

        /* The destination must be derived from the shipment row. */
        if (preg_match('/\$destination\s*=\s*\(int\)\s*\$shipment\[/', $code) !== 1) {
            $offenders[] = 'the receiving destination no longer comes from the shipment';
        }

        /* And the request must never be read here at all. */
        foreach (['Tools::' . 'getValue', '$_POS' . 'T', '$_GE' . 'T'] as $shape) {
            if (strpos($code, $shape) !== false) {
                $offenders[] = 'ReceivingSessionService reads ' . $shape;
            }
        }

        return $this->result('access_receiving_trusts_request', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Has the authorization question stopped being asked?
     *
     * Before P17-D6 the receiving path asked only whether the employee id was
     * greater than zero, and nothing noticed for three phases. This is what
     * notices.
     */
    private function authorizationBypassed(): array
    {
        $offenders = [];
        $path = null;

        foreach ($this->source->paths(['src']) as $candidate) {
            if (basename($candidate) === 'ReceivingSessionService.php') {
                $path = $candidate;

                break;
            }
        }

        if ($path !== null) {
            $code = $this->source->withoutComments($path);

            if (strpos($code, '->authorize(') === false) {
                $offenders[] = 'the receiving path no longer authorizes anybody';
            }

            /* The gate must sit BEFORE the session row is written. */
            $gate = strpos($code, '->authorize(');
            $write = strpos($code, '->createSession(');

            if ($gate !== false && $write !== false && $gate > $write) {
                $offenders[] = 'the authorization check runs after the session is created';
            }
        }

        return $this->result('access_authorization_bypassed', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Has somebody granted SuperAdmin a way past the table?
     *
     * Option B was chosen deliberately (§7): a SuperAdmin may grant themselves
     * any point in one click, so a bypass buys convenience and costs the only
     * thing the table produces — a named party on every operational act.
     */
    private function superAdminBypassAdded(): array
    {
        $offenders = [];

        if (SalesPointAuthorization::superAdminBypassesAuthorization()) {
            $offenders[] = 'a SuperAdmin now bypasses sales-point authorization';
        }

        if (SalesPointAuthorization::grantsAnythingBeyondItsPoint()) {
            $offenders[] = 'an authorization now grants something beyond its own point';
        }

        if (!SalesPointAuthorization::revocationIsImmediate()) {
            $offenders[] = 'a revocation no longer takes effect immediately';
        }

        return $this->result('access_sales_point_bypass_added', self::SEVERITY_ERROR,
            count($offenders), implode('; ', $offenders));
    }

    /* ═════════════════════ data: read the grants ═══════════════════════ */

    /**
     * A live grant naming an employee PrestaShop no longer has.
     *
     * The id is deliberately not a foreign key — the same boundary rule
     * `ts_cooperative_user` follows — so a deleted employee leaves a dangling
     * grant rather than making the deletion fail. This reports it.
     */
    private function grantWithoutEmployee(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT a.`id_ts_sales_point_user` AS id
               FROM `' . _DB_PREFIX_ . SalesPointAuthorizationRepository::TABLE . '` a
               LEFT JOIN `' . _DB_PREFIX_ . 'employee` e ON e.`id_employee` = a.`id_employee`
              WHERE a.`active_pair_key` IS NOT NULL
                AND e.`id_employee` IS NULL');

        return $this->result('access_grant_employee_missing', self::SEVERITY_ERROR,
            count($rows), $this->sampleIds($rows));
    }

    /** A live grant for a building that does not exist or is switched off. */
    private function grantForMissingPoint(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT a.`id_ts_sales_point_user` AS id
               FROM `' . _DB_PREFIX_ . SalesPointAuthorizationRepository::TABLE . '` a
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point` s
                      ON s.`id_ts_sales_point` = a.`id_ts_sales_point`
              WHERE a.`active_pair_key` IS NOT NULL
                AND s.`id_ts_sales_point` IS NULL');

        return $this->result('access_grant_point_missing', self::SEVERITY_ERROR,
            count($rows), $this->sampleIds($rows));
    }

    /**
     * Access that nobody gave.
     *
     * ADR-210's rule, carried across from cooperative membership: an
     * unattributed grant is the one kind nobody can ever question.
     */
    private function grantWithoutGrantor(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_sales_point_user` AS id
               FROM `' . _DB_PREFIX_ . SalesPointAuthorizationRepository::TABLE . '`
              WHERE `granted_by_employee` = 0');

        return $this->result('access_grant_without_grantor', self::SEVERITY_ERROR,
            count($rows), $this->sampleIds($rows));
    }

    /**
     * A row claiming to be both live and revoked.
     *
     * The generated key already refuses to include such a row, so this catches
     * the day the generation expression is changed rather than the day a write
     * goes wrong.
     */
    private function liveGrantCarryingRevocation(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_sales_point_user` AS id
               FROM `' . _DB_PREFIX_ . SalesPointAuthorizationRepository::TABLE . '`
              WHERE `active_pair_key` IS NOT NULL
                AND (`revoked_at` IS NOT NULL OR `active` = 0)');

        return $this->result('access_live_grant_revoked', self::SEVERITY_ERROR,
            count($rows), $this->sampleIds($rows));
    }

    /* ═══════════════════════════ plumbing ══════════════════════════════ */

    /** @param array<int,array<string,mixed>> $rows */
    /**
     * A counter that may sell, and nobody authorized to stand at it.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  A CONSEQUENCE OF CLOSING THE SELLING GATE, MADE VISIBLE.      │
     * │                                                                │
     * │  `sales_point:sell` means every till needs a grant before its  │
     * │  first sale. That is the point of it — and it is also a way to │
     * │  take a shop off the air by accident, because the symptom      │
     * │  appears at a counter with a customer waiting and reads as     │
     * │  « the till is broken ».                                       │
     * │                                                                │
     * │  A WARNING, not an error: nothing is corrupt, and a point that │
     * │  has not opened yet is allowed to have nobody on it. It goes   │
     * │  down by one every time somebody is granted.                   │
     * └────────────────────────────────────────────────────────────────┘
     */
    private function sellablePointWithoutOperator(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT s.`id_ts_sales_point` AS id
               FROM `' . _DB_PREFIX_ . 'ts_sales_point` s
              WHERE s.`can_sell_in_store` = 1
                AND s.`active` = 1
                AND s.`status` = "active"
                AND NOT EXISTS (
                    SELECT 1 FROM `' . _DB_PREFIX_ . SalesPointAuthorizationRepository::TABLE . '` a
                     WHERE a.`id_ts_sales_point` = s.`id_ts_sales_point`
                       AND a.`revoked_at` IS NULL)');

        return $this->result('access_sellable_point_without_operator', self::SEVERITY_WARNING,
            count($rows), $this->sampleIds($rows));
    }
    private function sampleIds(array $rows): string
    {
        $ids = [];

        foreach (array_slice($rows, 0, self::SAMPLE_LIMIT) as $row) {
            $ids[] = '#' . (int) $row['id'];
        }

        return implode(', ', $ids);
    }

    /** @return array{key:string,severity:string,count:int,sample:string,target:string} */
    private function result(string $key, string $severity, int $count, string $sample): array
    {
        return ['key' => $key, 'severity' => $severity, 'count' => $count,
            'sample' => $sample, 'target' => self::TARGET];
    }

    private function tableExists(string $table): bool
    {
        return (bool) $this->db->getValue(
            'SELECT COUNT(*) FROM information_schema.`TABLES`
              WHERE `TABLE_SCHEMA` = DATABASE()
                AND `TABLE_NAME` = \'' . pSQL(_DB_PREFIX_ . $table) . '\'');
    }
}
