<?php
/**
 * TWIZA Solidarity — where a real allocation opportunity is written down.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  APPEND-ONLY. THE ONLY UPDATES ARE WRITE-ONCE OUTCOME FIELDS, AND      │
 * │  EVERY ONE CARRIES `IS NULL` IN ITS WHERE CLAUSE.                      │
 * │                                                                        │
 * │  There is no `delete`, no `save`, and no method that takes a           │
 * │  cooperative id in order to record a choice. Observing is not          │
 * │  assigning, and this class contains nothing that could be mistaken for │
 * │  assignment (ADR-226).                                                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THE FACTS ARE COLUMNS RATHER THAN A JOIN
 *
 * P17-C's finding, made persistent: an offer's price, a cooperative's status
 * and a batch's stock all move, so a fairness figure recomputed from them
 * changes retroactively. A candidate row is what was true when the customer
 * asked, and it stays that way (ADR-225).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Infrastructure\Persistence;

use Twiza\Allocation\Domain\Allocation\ObservationStage;

final class AllocationOpportunityRepository
{
    /** Which rules produced an observation, so an old one stays legible later. */
    public const OBSERVATION_POLICY_VERSION = 'ALLOCATION_OBSERVATION_V1';

    /** Which integration produced it — the hook, not the mode. */
    public const INTEGRATION_VERSION = 'P17B_ORDER_VALIDATE_V1';

    public const TABLE = 'ts_allocation_opportunity';
    public const TABLE_CANDIDATE = 'ts_allocation_candidate';
    public const TABLE_SHADOW = 'ts_allocation_shadow';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    public function tableExists(): bool
    {
        try {
            $rows = $this->db->executeS(
                'SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . self::TABLE) . '\'');

            return is_array($rows) && $rows !== [];
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * The durable identity of one observation.
     *
     * Built from the SOURCE, not from the clock or a sequence, so a replayed
     * hook produces the same key and the UNIQUE index refuses the second row.
     * The opening stage is part of it because an outcome is not a new
     * opportunity — it is the same one, later.
     */
    public static function operationKey(string $sourceType, int $idOrderDetail, int $idOrder, int $idProduct): string
    {
        return substr(sha1(implode('|', [
            'p17b', $sourceType, ObservationStage::opening(),
            $idOrderDetail, $idOrder, $idProduct,
        ])), 0, 40);
    }

    /**
     * One opportunity by its own id.
     *
     * P17-E4 needs the order identity — `id_order`, `id_order_detail` — which
     * the E2 snapshot deliberately does not carry: a snapshot describes the
     * demand and the candidates, not the row that must be written.
     *
     * @return array<string,mixed>|null
     */
    public function findById(int $idOpportunity): ?array
    {
        if ($idOpportunity <= 0 || !$this->tableExists()) {
            return null;
        }

        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE
            . '` WHERE `id_ts_allocation_opportunity` = ' . $idOpportunity);

        return is_array($row) && $row !== [] ? $row : null;
    }

    public function findByOperationKey(string $key): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `operation_key` = \'' . pSQL($key) . '\''
        );

        return (is_array($rows) && $rows !== []) ? $rows[0] : null;
    }

    /**
     * Open an opportunity. Returns 0 when one already exists for this source.
     *
     * A CLOSED COLUMN LIST. Nothing a caller passes can reach a column this
     * method does not name, which is the SSP-3B lesson applied to a new table.
     *
     * @param array<string, mixed> $row
     */
    public function open(array $row): int
    {
        $existing = $this->findByOperationKey((string) $row['operation_key']);

        if ($existing !== null) {
            return 0;
        }

        $now = date('Y-m-d H:i:s');

        $data = [
            'source_type' => pSQL((string) $row['source_type']),
            'id_order' => isset($row['id_order']) ? (int) $row['id_order'] : null,
            'id_order_detail' => isset($row['id_order_detail']) ? (int) $row['id_order_detail'] : null,
            'id_cart' => isset($row['id_cart']) ? (int) $row['id_cart'] : null,
            'id_product' => (int) $row['id_product'],
            'id_product_attribute' => (int) ($row['id_product_attribute'] ?? 0),
            'requested_quantity' => max(1, (int) ($row['requested_quantity'] ?? 1)),
            'line_value_tax_excl' => number_format((float) ($row['line_value_tax_excl'] ?? 0), 6, '.', ''),
            'currency_iso' => pSQL((string) ($row['currency_iso'] ?? 'MAD')),

            /* Geography as KNOWN. Never inferred — see LocalityFact. */
            'customer_id_country' => isset($row['customer_id_country']) ? (int) $row['customer_id_country'] : null,
            'customer_id_state' => isset($row['customer_id_state']) ? (int) $row['customer_id_state'] : null,
            'customer_postcode' => isset($row['customer_postcode']) ? pSQL((string) $row['customer_postcode']) : null,
            'customer_region_resolved' => isset($row['customer_region_resolved'])
                ? (int) $row['customer_region_resolved'] : null,
            'locality_resolution' => pSQL((string) ($row['locality_resolution'] ?? 'unresolved')),

            /* ── P17-B.2 — the provenance, without which a region id is a
                  claim nobody can check (§15, ADR-239). Every one of these is
                  NULL when the caller did not resolve, and NULL therefore
                  means "observed before the resolver existed" rather than
                  "resolved to nothing". */
            'customer_province_resolved' => isset($row['customer_province_resolved'])
                ? (int) $row['customer_province_resolved'] : null,
            'customer_city_resolved' => isset($row['customer_city_resolved'])
                ? (int) $row['customer_city_resolved'] : null,
            'customer_country_supported' => isset($row['customer_country_supported'])
                ? (int) $row['customer_country_supported'] : null,
            'locality_source' => isset($row['locality_source'])
                ? pSQL((string) $row['locality_source']) : null,
            'locality_reason' => isset($row['locality_reason'])
                ? pSQL((string) $row['locality_reason']) : null,
            'locality_ambiguous' => isset($row['locality_ambiguous'])
                ? (int) $row['locality_ambiguous'] : null,
            'locality_resolver_version' => isset($row['locality_resolver_version'])
                ? pSQL((string) $row['locality_resolver_version']) : null,

            'candidate_count' => (int) ($row['candidate_count'] ?? 0),
            'eligible_count' => (int) ($row['eligible_count'] ?? 0),
            'serveable_count' => (int) ($row['serveable_count'] ?? 0),

            'observation_mode' => pSQL((string) $row['observation_mode']),
            'observation_policy_version' => pSQL((string) $row['observation_policy_version']),
            'eligibility_policy_version' => pSQL((string) $row['eligibility_policy_version']),
            'integration_version' => pSQL((string) $row['integration_version']),

            'stage' => ObservationStage::opening(),
            'demand_seen_at' => pSQL((string) ($row['demand_seen_at'] ?? $now)),
            'operation_key' => pSQL((string) $row['operation_key']),
            'created_at' => $now,
        ];

        /* `$null_values = true`: a genuinely unknown region must read back as
           NULL, not as 0, or "we could not resolve it" becomes "region zero"
           and the research record lies quietly. */
        if (!$this->db->insert(self::TABLE, $data, true)) {
            return 0;
        }

        return (int) $this->db->Insert_ID();
    }

    /**
     * Write one opportunity and every candidate it evaluated, atomically.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  ONE TRANSACTION, BECAUSE A HEADER WITHOUT ITS CANDIDATES IS A   │
     * │  RECORD THAT SAYS A DEMAND EXISTED AND NOBODY LOOKED AT IT.      │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * Returns 0 when the operation key already exists — the idempotency
     * guarantee, enforced by the UNIQUE index and checked here so a replayed
     * hook costs one SELECT rather than a caught constraint violation.
     *
     * @param array<string, mixed>                 $header
     * @param array<int, array<string, mixed>>     $candidates
     */
    public function record(array $header, array $candidates): int
    {
        if ($this->findByOperationKey((string) $header['operation_key']) !== null) {
            return 0;
        }

        $this->db->execute('START TRANSACTION');

        try {
            $idOpportunity = $this->open($header);

            if ($idOpportunity <= 0) {
                $this->db->execute('ROLLBACK');

                return 0;
            }

            foreach ($candidates as $candidate) {
                $this->addCandidate($idOpportunity, $candidate);
            }

            $this->db->execute('COMMIT');

            return $idOpportunity;
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return 0;
        }
    }

    /**
     * Record one candidate. Never overwrites an existing row for the same offer.
     *
     * @param array<string, mixed> $row
     */
    public function addCandidate(int $idOpportunity, array $row): int
    {
        if ($idOpportunity <= 0) {
            return 0;
        }

        $data = [
            'id_ts_allocation_opportunity' => $idOpportunity,
            'id_ts_cooperative' => (int) $row['id_ts_cooperative'],
            'id_ts_cooperative_product_offer' => (int) $row['id_ts_cooperative_product_offer'],
            'is_eligible' => !empty($row['is_eligible']) ? 1 : 0,
            'eligibility_reason' => pSQL((string) ($row['eligibility_reason'] ?? '')),
            'outcome' => pSQL((string) $row['outcome']),
            'outcome_reason' => pSQL((string) ($row['outcome_reason'] ?? '')),

            'snapshot_purchase_price' => isset($row['snapshot_purchase_price'])
                ? number_format((float) $row['snapshot_purchase_price'], 6, '.', '') : null,
            'snapshot_supply_mode' => isset($row['snapshot_supply_mode'])
                ? pSQL((string) $row['snapshot_supply_mode']) : null,
            'snapshot_minimum_quantity' => isset($row['snapshot_minimum_quantity'])
                ? (int) $row['snapshot_minimum_quantity'] : null,
            'snapshot_maximum_quantity' => isset($row['snapshot_maximum_quantity'])
                && $row['snapshot_maximum_quantity'] !== null
                ? (int) $row['snapshot_maximum_quantity'] : null,
            'snapshot_preparation_days_min' => isset($row['snapshot_preparation_days_min'])
                ? (int) $row['snapshot_preparation_days_min'] : null,
            'snapshot_preparation_days_max' => isset($row['snapshot_preparation_days_max'])
                ? (int) $row['snapshot_preparation_days_max'] : null,
            'snapshot_declared_capacity' => isset($row['snapshot_declared_capacity'])
                && $row['snapshot_declared_capacity'] !== null
                ? (int) $row['snapshot_declared_capacity'] : null,
            'snapshot_capacity_period' => isset($row['snapshot_capacity_period'])
                && $row['snapshot_capacity_period'] !== null
                ? pSQL((string) $row['snapshot_capacity_period']) : null,
            'snapshot_sellable_stock' => isset($row['snapshot_sellable_stock'])
                && $row['snapshot_sellable_stock'] !== null
                ? (int) $row['snapshot_sellable_stock'] : null,
            'snapshot_seller_region' => isset($row['snapshot_seller_region'])
                && $row['snapshot_seller_region'] !== null
                ? (int) $row['snapshot_seller_region'] : null,
            'locality_fact' => pSQL((string) ($row['locality_fact'] ?? 'unresolved')),

            'prior_opportunity_count' => (int) ($row['prior_opportunity_count'] ?? 0),
            'prior_serveable_count' => (int) ($row['prior_serveable_count'] ?? 0),
            'enumeration_order' => (int) ($row['enumeration_order'] ?? 0),
            'created_at' => date('Y-m-d H:i:s'),
        ];

        try {
            if (!$this->db->insert(self::TABLE_CANDIDATE, $data, true)) {
                return 0;
            }
        } catch (\Throwable $e) {
            /* The UNIQUE index refused a duplicate offer on this opportunity.
               That is the guard working, not an error worth propagating. */
            return 0;
        }

        return (int) $this->db->Insert_ID();
    }

    /**
     * Record what an EXPERIMENTAL policy would have said. It selected nobody.
     *
     * @param array<string, mixed> $row
     */
    public function addShadow(int $idOpportunity, array $row): int
    {
        if ($idOpportunity <= 0) {
            return 0;
        }

        $data = [
            'id_ts_allocation_opportunity' => $idOpportunity,
            'policy_id' => pSQL((string) $row['policy_id']),
            'policy_version' => pSQL((string) $row['policy_version']),
            'policy_parameters' => pSQL(substr((string) ($row['policy_parameters'] ?? ''), 0, 255)),
            'would_select_id_ts_cooperative' => isset($row['would_select_id_ts_cooperative'])
                && $row['would_select_id_ts_cooperative'] !== null
                ? (int) $row['would_select_id_ts_cooperative'] : null,
            'outcome' => pSQL((string) $row['outcome']),
            'explanation' => pSQL(substr((string) ($row['explanation'] ?? ''), 0, 255)),
            'created_at' => date('Y-m-d H:i:s'),
        ];

        try {
            if (!$this->db->insert(self::TABLE_SHADOW, $data, true)) {
                return 0;
            }
        } catch (\Throwable $e) {
            return 0;
        }

        return (int) $this->db->Insert_ID();
    }

    /**
     * Attach an outcome. WRITE-ONCE.
     *
     * `IS NULL` in the WHERE is what makes this append-only rather than an
     * update: a second confirmation cannot move the first one's timestamp, so
     * the record of when something happened is not editable by a replayed
     * event (§6).
     */
    /**
     * Keyed on the ORDER, because that is what a lifecycle hook actually has.
     * Every opportunity the order opened receives the same outcome.
     *
     * @return array{updated: int, reason: string}
     */
    public function recordOutcome(int $idOrder, string $stage, int $orderState, ?string $at = null): array
    {
        if ($idOrder <= 0) {
            return ['updated' => 0, 'reason' => 'no_order'];
        }

        if (!ObservationStage::isValid($stage) || $stage === ObservationStage::opening()) {
            return ['updated' => 0, 'reason' => 'not_an_outcome_stage'];
        }

        $column = [
            ObservationStage::DEMAND_CONFIRMED => 'confirmed_at',
            ObservationStage::DEMAND_CANCELLED => 'cancelled_at',
            ObservationStage::DEMAND_DELIVERED => 'delivered_at',
        ][$stage];

        $when = $at !== null && $at !== '' ? $at : date('Y-m-d H:i:s');
        $updated = 0;

        foreach ($this->findByOrder($idOrder) as $opportunity) {
            /* An impossible sequence is skipped rather than forced. A
               delivered order does not become confirmed afterwards, and
               recording that it did would make the stage model a fiction. */
            if (!ObservationStage::canFollow((string) $opportunity['stage'], $stage)) {
                continue;
            }

            $ok = $this->db->execute(
                'UPDATE `' . _DB_PREFIX_ . self::TABLE . '`
                 SET `' . $column . '` = \'' . pSQL($when) . '\',
                     `stage` = \'' . pSQL($stage) . '\',
                     `outcome_order_state` = ' . (int) $orderState . '
                 WHERE `id_ts_allocation_opportunity` = '
                    . (int) $opportunity['id_ts_allocation_opportunity'] . '
                   AND `' . $column . '` IS NULL'
            );

            if ($ok) {
                ++$updated;
            }
        }

        return ['updated' => $updated, 'reason' => $updated > 0 ? '' : 'nothing_to_update'];
    }

    /** @return array<int, array<string, mixed>> */
    public function findByOrder(int $idOrder): array
    {
        if ($idOrder <= 0) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `id_order` = ' . (int) $idOrder . '
             ORDER BY `id_ts_allocation_opportunity` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /** @return array<int, array<string, mixed>> */
    public function candidatesFor(int $idOpportunity): array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_CANDIDATE . '`
             WHERE `id_ts_allocation_opportunity` = ' . (int) $idOpportunity . '
             ORDER BY `enumeration_order` ASC, `id_ts_allocation_candidate` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /** @return array<int, array<string, mixed>> */
    public function shadowsFor(int $idOpportunity): array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_SHADOW . '`
             WHERE `id_ts_allocation_opportunity` = ' . (int) $idOpportunity . '
             ORDER BY `policy_id` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /** @return array<int, array<string, mixed>> */
    public function recent(int $limit = 25): array
    {
        $limit = max(1, min($limit, 200));
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
             ORDER BY `id_ts_allocation_opportunity` DESC
             LIMIT ' . (int) $limit
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * How many opportunities this cooperative has been a candidate for, and
     * how many of those it could actually have served.
     *
     * The beginning of fairness history — and it counts only what THIS record
     * observed. Nothing pre-P17-B is derived (ADR-227).
     *
     * @return array{opportunities: int, serveable: int}
     */
    public function priorFor(int $idCooperative): array
    {
        if ($idCooperative <= 0) {
            return ['opportunities' => 0, 'serveable' => 0];
        }

        $rows = $this->db->executeS(
            'SELECT COUNT(*) AS `n`,
                    SUM(CASE WHEN `outcome` = \'serveable\' THEN 1 ELSE 0 END) AS `s`
             FROM `' . _DB_PREFIX_ . self::TABLE_CANDIDATE . '`
             WHERE `id_ts_cooperative` = ' . (int) $idCooperative
        );

        if (!is_array($rows) || $rows === []) {
            return ['opportunities' => 0, 'serveable' => 0];
        }

        return [
            'opportunities' => (int) $rows[0]['n'],
            'serveable' => (int) $rows[0]['s'],
        ];
    }
}
