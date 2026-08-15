<?php
/**
 * TWIZA Solidarity — reading seller facts out of the evidence.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A READ MODEL. IT WRITES NOTHING, ANYWHERE, EVER.                      │
 * │                                                                        │
 * │  There is no fact table, no snapshot and no cache. Every number here   │
 * │  is derived from canonical evidence at the moment it is asked for, so  │
 * │  it cannot drift from the evidence, cannot be stale, and cannot be     │
 * │  edited into something the evidence does not say.                      │
 * │                                                                        │
 * │  That is affordable because the evidence is small: 603 order lines and │
 * │  2 549 history events, every aggregate indexed. Persistence would buy  │
 * │  nothing and would introduce the one failure this layer must not have  │
 * │  — a stored number nobody can reproduce.                               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY EVERY METHOD TAKES A LIST OF COOPERATIVES
 *
 * Because the obvious shape — ask each cooperative in turn — is an N+1, and
 * the future allocator will want many cooperatives at once. Each method here
 * issues ONE grouped query for the whole list and returns a map keyed by
 * cooperative, so the cost is the number of fact FAMILIES, never the number
 * of cooperatives.
 *
 * WHY NOTHING RETURNS ZERO FOR A MISSING COOPERATIVE
 *
 * A cooperative absent from a GROUP BY result has no row, and a repository
 * that filled the gap with 0 would have destroyed the distinction this phase
 * exists to preserve before the caller ever saw it. The maps returned here
 * are SPARSE. Deciding what a missing key means is the service's job, and it
 * decides with the catalogue in hand.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Assignment\AssignmentStatus;
use Twiza\Solidarity\Domain\Outcome\OutcomeIdentity;

final class SellerFactRepository
{
    public const VERSION = 'p17d1-seller-fact-repository-1.0.0';

    /** @var \Db */
    private $db;

    /** @var array<string,bool> memoised table-existence answers */
    private $tableExists = [];

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?? \Db::getInstance();
    }

    /* ═════════════════════════════ exposure ══════════════════════════════ */

    /**
     * Counts, quantities and the two timestamps, in one grouped pass.
     *
     * @param int[] $cooperativeIds
     *
     * @return array<int,array<string,mixed>> sparse, keyed by cooperative id
     */
    public function assignmentFacts(array $cooperativeIds, ?string $since = null): array
    {
        $ids = $this->idList($cooperativeIds);

        if ($ids === '' || !$this->tableExists('ts_order_line_assignment')) {
            return [];
        }

        $active = $this->quotedList(AssignmentStatus::ASSIGNED, AssignmentStatus::ACCEPTED);
        $proving = $this->quotedList(...$this->involvementProvingStatuses());

        $rows = (array) $this->db->executeS(
            'SELECT a.`id_ts_cooperative` AS id,
                    COUNT(*) AS assignments_recorded,
                    SUM(CASE WHEN a.`active_line_key` IS NOT NULL
                              AND a.`assignment_status` IN (' . $active . ')
                             THEN 1 ELSE 0 END) AS assignments_active,
                    SUM(CASE WHEN a.`assignment_status` = \'' . pSQL(AssignmentStatus::SUPERSEDED) . '\'
                             THEN 1 ELSE 0 END) AS assignments_superseded,
                    SUM(CASE WHEN a.`assignment_status` = \'' . pSQL(AssignmentStatus::CANCELLED) . '\'
                             THEN 1 ELSE 0 END) AS assignments_released,
                    COUNT(DISTINCT CASE WHEN a.`assignment_status` IN (' . $proving . ')
                                        THEN a.`id_order_detail` END) AS distinct_order_lines_assigned,
                    COUNT(DISTINCT CASE WHEN a.`assignment_status` IN (' . $proving . ')
                                        THEN a.`id_order` END) AS distinct_orders_assigned,
                    /* ACTIVE ONLY. Summing superseded rows too would count a
                       reassigned line under both cooperatives and inflate the
                       total by exactly the quantity that moved away. */
                    SUM(CASE WHEN a.`active_line_key` IS NOT NULL
                              AND a.`assignment_status` IN (' . $active . ')
                             THEN a.`assigned_quantity` ELSE 0 END) AS assigned_quantity,
                    MIN(a.`created_at`) AS first_assignment_at,
                    MAX(a.`created_at`) AS last_assignment_at
               FROM `' . _DB_PREFIX_ . 'ts_order_line_assignment` a
              WHERE a.`id_ts_cooperative` IN (' . $ids . ')'
            . $this->windowClause('a', $since) . '
              GROUP BY a.`id_ts_cooperative`');

        return $this->keyById($rows);
    }

    /**
     * Customer-facing TTC exposure, from the order line as it was stored.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  THE MONEY COMES FROM `order_detail`, NOT FROM `product`.      │
     * │                                                                │
     * │  PrestaShop froze the tax-inclusive line total at the moment   │
     * │  of sale. Recomputing it from the catalogue price today would  │
     * │  restate every historical figure the next time anybody edits a │
     * │  price — silently, and in whichever direction the edit went.   │
     * └────────────────────────────────────────────────────────────────┘
     *
     * Prorated where a line is only partly assigned. `NULLIF` keeps a line
     * with zero ordered quantity from dividing by zero: it contributes NULL,
     * which SUM ignores, rather than an error or an invented figure.
     *
     * @param int[] $cooperativeIds
     *
     * @return array<int,array<string,mixed>>
     */
    public function assignedValue(array $cooperativeIds, ?string $since = null): array
    {
        $ids = $this->idList($cooperativeIds);

        if ($ids === '' || !$this->tableExists('ts_order_line_assignment')) {
            return [];
        }

        $active = $this->quotedList(AssignmentStatus::ASSIGNED, AssignmentStatus::ACCEPTED);

        $rows = (array) $this->db->executeS(
            'SELECT a.`id_ts_cooperative` AS id,
                    SUM(od.`total_price_tax_incl` * a.`assigned_quantity`
                        / NULLIF(od.`product_quantity`, 0)) AS assigned_gmv_ttc,
                    COUNT(*) AS priced_lines,
                    SUM(CASE WHEN od.`product_quantity` = 0 THEN 1 ELSE 0 END) AS unpriceable_lines
               FROM `' . _DB_PREFIX_ . 'ts_order_line_assignment` a
               JOIN `' . _DB_PREFIX_ . 'order_detail` od
                 ON od.`id_order_detail` = a.`id_order_detail`
              WHERE a.`id_ts_cooperative` IN (' . $ids . ')
                AND a.`active_line_key` IS NOT NULL
                AND a.`assignment_status` IN (' . $active . ')'
            . $this->windowClause('a', $since) . '
              GROUP BY a.`id_ts_cooperative`');

        return $this->keyById($rows);
    }

    /* ═════════════════════════════ outcomes ══════════════════════════════ */

    /**
     * Outcome facts for the orders each cooperative was involved in.
     *
     * ORDER GRAIN, AND IT CANNOT BE OTHERWISE. The outcome log is written at
     * order scope, so an order served by two cooperatives yields the same
     * outcome row to both. That is not double counting — it is the honest
     * shape of the evidence, and `multiCooperativeOrders()` measures exactly
     * how much of it is shared.
     *
     * The DISTINCT subquery matters: without it an order with three lines
     * assigned to one cooperative would multiply its outcome rows by three.
     *
     * @param int[] $cooperativeIds
     *
     * @return array<int,array<string,int>> cooperative => attribution => count
     */
    public function outcomeFactsByParty(array $cooperativeIds, ?string $since = null): array
    {
        $ids = $this->idList($cooperativeIds);

        if ($ids === '' || !$this->tableExists('ts_order_outcome')
            || !$this->tableExists('ts_order_line_assignment')) {
            return [];
        }

        $proving = $this->involvementProvingStatuses();

        $rows = (array) $this->db->executeS(
            'SELECT inv.`id_ts_cooperative` AS id, o.`attribution` AS attribution,
                    COUNT(*) AS n
               FROM (SELECT DISTINCT `id_ts_cooperative`, `id_order`
                       FROM `' . _DB_PREFIX_ . 'ts_order_line_assignment`
                      WHERE `id_ts_cooperative` IN (' . $ids . ')
                        AND `assignment_status` IN (' . $this->quotedList(...$proving) . ')'
            . $this->windowClause('', $since) . ') inv
               JOIN `' . _DB_PREFIX_ . 'ts_order_outcome` o
                 ON o.`id_order` = inv.`id_order`
                AND o.`scope` = \'' . pSQL(OutcomeIdentity::SCOPE_ORDER) . '\'
              GROUP BY inv.`id_ts_cooperative`, o.`attribution`');

        $out = [];

        foreach ($rows as $row) {
            $out[(int) $row['id']][(string) $row['attribution']] = (int) $row['n'];
        }

        return $out;
    }

    /**
     * Orders this cooperative shares with another cooperative.
     *
     * The coverage caveat, made countable. Without it a reader cannot tell
     * whether an order-grain outcome fact is about this cooperative alone.
     *
     * @param int[] $cooperativeIds
     *
     * @return array<int,int>
     */
    public function multiCooperativeOrders(array $cooperativeIds): array
    {
        $ids = $this->idList($cooperativeIds);

        if ($ids === '' || !$this->tableExists('ts_order_line_assignment')) {
            return [];
        }

        $statuses = $this->quotedList(...$this->involvementProvingStatuses());
        $table = _DB_PREFIX_ . 'ts_order_line_assignment';

        $rows = (array) $this->db->executeS(
            'SELECT mine.`id_ts_cooperative` AS id, COUNT(DISTINCT mine.`id_order`) AS n
               FROM `' . $table . '` mine
               JOIN `' . $table . '` other
                 ON other.`id_order` = mine.`id_order`
                AND other.`id_ts_cooperative` <> mine.`id_ts_cooperative`
                AND other.`assignment_status` IN (' . $statuses . ')
              WHERE mine.`id_ts_cooperative` IN (' . $ids . ')
                AND mine.`assignment_status` IN (' . $statuses . ')
              GROUP BY mine.`id_ts_cooperative`');

        return $this->scalarById($rows);
    }

    /* ═══════════════════ fulfilment, neutrally counted ═══════════════════ */

    /**
     * Fulfilment items recorded against lines assigned to each cooperative.
     *
     * Deliberately NOT called "fulfilled by". A fulfilment row names an
     * order, a reservation and a sales point — never a cooperative — so this
     * counts that an assigned line moved, and stops there.
     *
     * @param int[] $cooperativeIds
     *
     * @return array<int,int>
     */
    public function fulfilmentTouches(array $cooperativeIds): array
    {
        $ids = $this->idList($cooperativeIds);

        if ($ids === '' || !$this->tableExists('ts_fulfillment_item')
            || !$this->tableExists('ts_order_line_assignment')) {
            return [];
        }

        $rows = (array) $this->db->executeS(
            'SELECT a.`id_ts_cooperative` AS id, COUNT(DISTINCT fi.`id_ts_fulfillment_item`) AS n
               FROM `' . _DB_PREFIX_ . 'ts_order_line_assignment` a
               JOIN `' . _DB_PREFIX_ . 'ts_fulfillment_item` fi
                 ON fi.`id_order_detail` = a.`id_order_detail`
              WHERE a.`id_ts_cooperative` IN (' . $ids . ')
              GROUP BY a.`id_ts_cooperative`');

        return $this->scalarById($rows);
    }

    /**
     * What each cooperative was settled — the SUPPLY amount, from the
     * settlement ledger's own cooperative snapshot.
     *
     * A different quantity from customer TTC, read from a different table,
     * returned under a different name so the two can never be added together
     * by accident.
     *
     * @param int[] $cooperativeIds
     *
     * @return array<int,array<string,mixed>>
     */
    public function settledSupply(array $cooperativeIds): array
    {
        $ids = $this->idList($cooperativeIds);

        if ($ids === '' || !$this->tableExists('ts_settlement_line')) {
            return [];
        }

        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_cooperative_snapshot` AS id,
                    SUM(`line_amount`) AS settled_supply_amount,
                    COUNT(*) AS settlement_lines,
                    COUNT(DISTINCT `currency_iso`) AS currencies
               FROM `' . _DB_PREFIX_ . 'ts_settlement_line`
              WHERE `id_ts_cooperative_snapshot` IN (' . $ids . ')
              GROUP BY `id_ts_cooperative_snapshot`');

        return $this->keyById($rows);
    }

    /* ═════════════════════ fairness / opportunity ════════════════════════ */

    /**
     * Whether each cooperative was ever seen, was eligible, and was passed over.
     *
     * Read entirely from the OBSERVATION-TIME snapshot in the candidate log.
     * Eligibility is never recomputed from today's catalogue: a cooperative
     * eligible now may not have been eligible when the order happened, and
     * back-dating today's eligibility would fabricate opportunities.
     *
     * @param int[] $cooperativeIds
     *
     * @return array<int,array<string,mixed>>
     */
    public function opportunityFacts(array $cooperativeIds): array
    {
        $ids = $this->idList($cooperativeIds);

        if ($ids === '' || !$this->tableExists('ts_allocation_candidate')
            || !$this->tableExists('ts_allocation_opportunity')) {
            return [];
        }

        $rows = (array) $this->db->executeS(
            'SELECT c.`id_ts_cooperative` AS id,
                    COUNT(*) AS allocation_opportunities_seen,
                    SUM(CASE WHEN c.`is_eligible` = 1 THEN 1 ELSE 0 END) AS eligible_opportunities,
                    /* Eligible, and no assignment to this cooperative followed
                       on that order line. A fact about ACCESS: it does not say
                       the cooperative should have been chosen. */
                    SUM(CASE WHEN c.`is_eligible` = 1 AND NOT EXISTS (
                            SELECT 1 FROM `' . _DB_PREFIX_ . 'ts_order_line_assignment` a
                             WHERE a.`id_order_detail` = op.`id_order_detail`
                               AND a.`id_ts_cooperative` = c.`id_ts_cooperative`)
                        THEN 1 ELSE 0 END) AS eligible_opportunities_not_assigned
               FROM `' . _DB_PREFIX_ . 'ts_allocation_candidate` c
               JOIN `' . _DB_PREFIX_ . 'ts_allocation_opportunity` op
                 ON op.`id_ts_allocation_opportunity` = c.`id_ts_allocation_opportunity`
              WHERE c.`id_ts_cooperative` IN (' . $ids . ')
              GROUP BY c.`id_ts_cooperative`');

        return $this->keyById($rows);
    }

    /* ═══════════════════════════ geography ═══════════════════════════════ */

    /**
     * Locality facts, from the two snapshots taken at observation time.
     *
     * Both sides come from the observation: the customer's resolved region
     * from the opportunity, the cooperative's region from the candidate
     * snapshot. Comparing today's cooperative region against a two-year-old
     * order would answer a question nobody asked.
     *
     * A same-region count and nothing else. There is no proximity score in
     * this phase, no distance, and no preference for one region over another.
     *
     * @param int[] $cooperativeIds
     *
     * @return array<int,array<string,mixed>>
     */
    public function localityFacts(array $cooperativeIds): array
    {
        $ids = $this->idList($cooperativeIds);

        if ($ids === '' || !$this->tableExists('ts_allocation_candidate')
            || !$this->tableExists('ts_order_line_assignment')) {
            return [];
        }

        $rows = (array) $this->db->executeS(
            'SELECT a.`id_ts_cooperative` AS id,
                    COUNT(*) AS assignments_with_opportunity,
                    SUM(CASE WHEN op.`customer_region_resolved` > 0 THEN 1 ELSE 0 END)
                        AS assignments_with_known_customer_region,
                    /* Both regions must be RESOLVED. An unresolved address is
                       unknown, never "somewhere else". */
                    SUM(CASE WHEN op.`customer_region_resolved` > 0
                              AND c.`snapshot_seller_region` > 0
                              AND op.`customer_region_resolved` = c.`snapshot_seller_region`
                             THEN 1 ELSE 0 END) AS same_region_assignments
               FROM `' . _DB_PREFIX_ . 'ts_order_line_assignment` a
               JOIN `' . _DB_PREFIX_ . 'ts_allocation_opportunity` op
                 ON op.`id_order_detail` = a.`id_order_detail`
               JOIN `' . _DB_PREFIX_ . 'ts_allocation_candidate` c
                 ON c.`id_ts_allocation_opportunity` = op.`id_ts_allocation_opportunity`
                AND c.`id_ts_cooperative` = a.`id_ts_cooperative`
              WHERE a.`id_ts_cooperative` IN (' . $ids . ')
              GROUP BY a.`id_ts_cooperative`');

        return $this->keyById($rows);
    }

    /**
     * The terms one assignment was made under, as observed at that instant.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  READS THE ASSIGNMENT ROW. NEVER JOINS THE OFFER.              │
     * │                                                                │
     * │  The offer is a MUTABLE row: the cooperative may raise its     │
     * │  capacity or lengthen its lead time tomorrow. Joining it here  │
     * │  would silently restate what every past assignment was made    │
     * │  under, and the restatement would look like a correction.      │
     * │                                                                │
     * │  There is deliberately no `ts_cooperative_product_offer` in    │
     * │  this query, not even for a name.                              │
     * └────────────────────────────────────────────────────────────────┘
     *
     * @return array<string,mixed>|null
     */
    public function assignmentTerms(int $idAssignment): ?array
    {
        if ($idAssignment <= 0 || !$this->tableExists('ts_order_line_assignment')) {
            return null;
        }

        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_order_line_assignment`, `id_ts_cooperative`,
                    `id_ts_cooperative_product_offer`, `id_order_detail`,
                    `assignment_status`, `created_at`,
                    `capacity_quantity_snapshot`, `capacity_period_snapshot`,
                    `preparation_days_min_snapshot`, `preparation_days_max_snapshot`,
                    `assignment_policy_version`, `eligibility_policy_version`
               FROM `' . _DB_PREFIX_ . 'ts_order_line_assignment`
              WHERE `id_ts_order_line_assignment` = ' . (int) $idAssignment);

        return $rows === [] ? null : $rows[0];
    }

    /**
     * The active assignment for a line, with its terms. Null when unassigned.
     *
     * @return array<string,mixed>|null
     */
    public function activeAssignmentTermsForLine(int $idOrderDetail): ?array
    {
        if ($idOrderDetail <= 0 || !$this->tableExists('ts_order_line_assignment')) {
            return null;
        }

        $id = (int) $this->db->getValue(
            'SELECT `id_ts_order_line_assignment`
               FROM `' . _DB_PREFIX_ . 'ts_order_line_assignment`
              WHERE `active_line_key` = ' . (int) $idOrderDetail);

        return $id > 0 ? $this->assignmentTerms($id) : null;
    }

    /**
     * Each cooperative's own recorded region, or null.
     *
     * @param int[] $cooperativeIds
     *
     * @return array<int,int|null>
     */
    public function cooperativeRegions(array $cooperativeIds): array
    {
        $ids = $this->idList($cooperativeIds);

        if ($ids === '') {
            return [];
        }

        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_cooperative` AS id, `id_ts_geo_region` AS region
               FROM `' . _DB_PREFIX_ . 'ts_cooperative`
              WHERE `id_ts_cooperative` IN (' . $ids . ')');

        $out = [];

        foreach ($rows as $row) {
            $region = $row['region'] === null ? null : (int) $row['region'];
            $out[(int) $row['id']] = ($region !== null && $region > 0) ? $region : null;
        }

        return $out;
    }

    /**
     * Every cooperative the fact layer could be asked about.
     *
     * @return int[]
     */
    public function allCooperativeIds(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_cooperative` AS id FROM `' . _DB_PREFIX_ . 'ts_cooperative`
              ORDER BY `id_ts_cooperative` ASC');

        return array_map(static function (array $row) {
            return (int) $row['id'];
        }, $rows);
    }

    /**
     * Is any evidence recorded at all, per source?
     *
     * Used to tell NO_OBSERVATIONS from NO_EVIDENCE_PATH: a source with a
     * working producer and no rows is the former, and will resolve itself.
     *
     * @return array<string,int>
     */
    public function evidenceRowCounts(): array
    {
        $counts = [];

        foreach ([
            /* PrestaShop's own, and the only one of these that is not empty on
               this installation. Counted so that coverage reporting can say
               the money source is populated while the exposure that would draw
               on it is not. */
            'order_detail' => 'order_detail',
            'assignment_log' => 'ts_order_line_assignment',
            'outcome_log' => 'ts_order_outcome',
            'decision_log' => 'ts_order_outcome_decision',
            'fulfilment_log' => 'ts_fulfillment_item',
            'settlement_log' => 'ts_settlement_line',
            'opportunity_log' => 'ts_allocation_candidate',
            'cooperative_record' => 'ts_cooperative',
        ] as $source => $table) {
            $counts[$source] = $this->tableExists($table)
                ? (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . $table . '`')
                : 0;
        }

        return $counts;
    }

    /* ═══════════════════════════ plumbing ════════════════════════════════ */

    /**
     * Restrict to a time window, on the assignment's own clock.
     *
     * `$alias` may be empty for a query with no table alias. A null $since
     * adds nothing at all — LIFETIME is the absence of a bound, not a very
     * old one.
     */
    private function windowClause(string $alias, ?string $since): string
    {
        if ($since === null) {
            return '';
        }

        $prefix = $alias === '' ? '' : $alias . '.';

        /* Inclusive lower bound, matching FactWindow::contains(). */
        return ' AND ' . $prefix . '`created_at` >= \'' . pSQL($since) . '\'';
    }

    /**
     * @param int[] $ids
     */
    private function idList(array $ids): string
    {
        $clean = [];

        foreach ($ids as $id) {
            $id = (int) $id;

            if ($id > 0) {
                $clean[$id] = $id;
            }
        }

        return implode(',', $clean);
    }

    private function quotedList(string ...$values): string
    {
        $out = [];

        foreach ($values as $value) {
            $out[] = '\'' . pSQL($value) . '\'';
        }

        return implode(',', $out);
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     *
     * @return array<int,array<string,mixed>>
     */
    private function keyById(array $rows): array
    {
        $out = [];

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            unset($row['id']);
            $out[$id] = $row;
        }

        return $out;
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     *
     * @return array<int,int>
     */
    private function scalarById(array $rows): array
    {
        $out = [];

        foreach ($rows as $row) {
            $out[(int) $row['id']] = (int) $row['n'];
        }

        return $out;
    }

    /**
     * Memoised per instance.
     *
     * Every fact family guards on the tables it reads, so an unmemoised check
     * asked `information_schema` fourteen times to answer one question about
     * one cooperative — a constant cost, but a pointless one, and one that
     * grows with every fact family a later phase adds.
     */
    private function tableExists(string $table): bool
    {
        if (array_key_exists($table, $this->tableExists)) {
            return $this->tableExists[$table];
        }

        $name = _DB_PREFIX_ . $table;

        return $this->tableExists[$table] = (bool) $this->db->getValue(
            'SELECT COUNT(*) FROM information_schema.`TABLES`
              WHERE `TABLE_SCHEMA` = DATABASE() AND `TABLE_NAME` = \'' . pSQL($name) . '\'');
    }

    /**
     * The statuses under which a row proves the cooperative was involved.
     *
     * Asked of the domain rather than listed here, so that a change to what
     * involvement means reaches every query in this file at once — including
     * the three that would otherwise quietly keep the old definition.
     *
     * @return string[]
     */
    private function involvementProvingStatuses(): array
    {
        $proving = [];

        foreach (AssignmentStatus::all() as $status) {
            if (AssignmentStatus::provesInvolvement($status)) {
                $proving[] = $status;
            }
        }

        return $proving;
    }
}
