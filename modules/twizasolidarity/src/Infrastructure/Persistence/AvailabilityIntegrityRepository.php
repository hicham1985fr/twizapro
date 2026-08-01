<?php
/**
 * TWIZA Solidarity — read-only checks on availability and its boundary.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SELECT ONLY, AND NO REPAIR BUTTON.                                     │
 * │                                                                         │
 * │  Two kinds of check live here. The first look for stock in states the   │
 * │  policy has to exclude — a sellable location under a blocked batch,     │
 * │  quantity at an inactive point — which are worth knowing about even     │
 * │  though the service handles them correctly.                             │
 * │                                                                         │
 * │  The second are BOUNDARY checks: does any P7A file write to             │
 * │  `stock_available`, register a hook, render a front-office template, or │
 * │  create a reservation? They exist because the most dangerous change to  │
 * │  this phase is the one that looks helpful (ADR-094).                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Availability\AvailabilityPolicy;
use Twiza\Solidarity\Domain\Availability\AvailabilityQuery;
use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Availability\AvailabilityReason;
use Twiza\Solidarity\Domain\Offer\SupplyMode;
use Twiza\Solidarity\Domain\SalesPoint\LocationType;
use Twiza\Solidarity\Domain\SalesPoint\SalesPointStatus;
use Twiza\Solidarity\Domain\Stock\BatchStatus;

final class AvailabilityIntegrityRepository
{
    public const SEVERITY_ERROR = 'error';
    public const SEVERITY_WARNING = 'warning';

    public const FIXTURE_PREFIX = 'TEST-';

    /** How many queries one availability answer may cost before it is N+1. */
    public const QUERY_BUDGET = 6;

    private const SAMPLE_LIMIT = 5;

    /** @var \Db */
    private $db;

    /** @var Clock the SAME clock the service answers with */
    private $clock;

    public function __construct(?\Db $db = null, ?Clock $clock = null)
    {
        $this->db = $db ?: \Db::getInstance(_PS_USE_SQL_SLAVE_);
        $this->clock = $clock ?: new Clock();
    }

    /**
     * @return array<int, array{key:string, severity:string, count:int, sample:string, target:string}>
     */
    public function runAll(): array
    {
        if (!$this->tableExists(StockRepository::TABLE_BATCH)) {
            return [];
        }

        return array_merge(
            $this->stockStateChecks(),
            $this->offerChecks(),
            $this->serviceChecks(),
            $this->boundaryChecks()
        );
    }

    /* ═══════════════════ Stock in states policy excludes ═══════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function stockStateChecks(): array
    {
        $m = _DB_PREFIX_ . StockRepository::TABLE_MOVEMENT;
        $b = _DB_PREFIX_ . StockRepository::TABLE_BATCH;
        $l = _DB_PREFIX_ . 'ts_storage_location';
        $sp = _DB_PREFIX_ . 'ts_sales_point';

        /* Balance per batch and location, positive only — the shape almost
           every check below needs. */
        $positive = 'SELECT mv.`id_ts_stock_batch`, mv.`id_ts_storage_location`,
                            SUM(mv.`quantity_delta`) AS `balance`
                     FROM `' . $m . '` mv
                     GROUP BY mv.`id_ts_stock_batch`, mv.`id_ts_storage_location`
                     HAVING SUM(mv.`quantity_delta`) > 0';

        $sellableType = '\'' . pSQL(LocationType::SELLABLE) . '\'';

        return [
            /* 1 */ $this->result('availability_sellable_location_blocked_batch', self::SEVERITY_WARNING,
                'FROM (' . $positive . ') d
                 INNER JOIN `' . $b . '` bt ON bt.`id_ts_stock_batch` = d.`id_ts_stock_batch`
                 INNER JOIN `' . $l . '` sl ON sl.`id_ts_storage_location` = d.`id_ts_storage_location`
                 WHERE sl.`location_type` = ' . $sellableType . '
                   AND bt.`status` = \'' . pSQL(BatchStatus::BLOCKED) . '\'', 'bt.`code`'),

            /* 2 */ $this->result('availability_sellable_location_expired_batch', self::SEVERITY_WARNING,
                'FROM (' . $positive . ') d
                 INNER JOIN `' . $b . '` bt ON bt.`id_ts_stock_batch` = d.`id_ts_stock_batch`
                 INNER JOIN `' . $l . '` sl ON sl.`id_ts_storage_location` = d.`id_ts_storage_location`
                 WHERE sl.`location_type` = ' . $sellableType . '
                   AND bt.`expiry_date` IS NOT NULL
                   AND bt.`expiry_date` < \'' . pSQL($this->clock->today()) . '\'', 'bt.`code`'),

            /* 3 */ $this->result('availability_sellable_location_archived_batch', self::SEVERITY_ERROR,
                'FROM (' . $positive . ') d
                 INNER JOIN `' . $b . '` bt ON bt.`id_ts_stock_batch` = d.`id_ts_stock_batch`
                 INNER JOIN `' . $l . '` sl ON sl.`id_ts_storage_location` = d.`id_ts_storage_location`
                 WHERE sl.`location_type` = ' . $sellableType . '
                   AND bt.`status` IN (\'' . pSQL(BatchStatus::ARCHIVED) . '\',\''
                   . pSQL(BatchStatus::CLOSED) . '\')', 'bt.`code`'),

            /* 4 */ $this->result('availability_balance_in_inactive_location', self::SEVERITY_WARNING,
                'FROM (' . $positive . ') d
                 INNER JOIN `' . $l . '` sl ON sl.`id_ts_storage_location` = d.`id_ts_storage_location`
                 WHERE sl.`active` <> 1', 'sl.`code`'),

            /* 5 */ $this->result('availability_balance_under_inactive_point', self::SEVERITY_WARNING,
                'FROM (' . $positive . ') d
                 INNER JOIN `' . $l . '` sl ON sl.`id_ts_storage_location` = d.`id_ts_storage_location`
                 INNER JOIN `' . $sp . '` p ON p.`id_ts_sales_point` = sl.`id_ts_sales_point`
                 WHERE p.`status` <> \'' . pSQL(SalesPointStatus::ACTIVE) . '\' OR p.`active` <> 1', 'p.`code`'),

            /* 6 */ $this->result('availability_balance_without_storage_capability', self::SEVERITY_ERROR,
                'FROM (' . $positive . ') d
                 INNER JOIN `' . $l . '` sl ON sl.`id_ts_storage_location` = d.`id_ts_storage_location`
                 INNER JOIN `' . $sp . '` p ON p.`id_ts_sales_point` = sl.`id_ts_sales_point`
                 WHERE p.`can_store_stock` <> 1', 'p.`code`'),

            /* 7 */ $this->result('availability_product_snapshot_missing', self::SEVERITY_ERROR,
                'FROM (' . $positive . ') d
                 INNER JOIN `' . $b . '` bt ON bt.`id_ts_stock_batch` = d.`id_ts_stock_batch`
                 LEFT JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = bt.`id_product_snapshot`
                 WHERE p.`id_product` IS NULL', 'bt.`code`'),

            /* 8 */ $this->result('availability_combination_snapshot_invalid', self::SEVERITY_ERROR,
                'FROM (' . $positive . ') d
                 INNER JOIN `' . $b . '` bt ON bt.`id_ts_stock_batch` = d.`id_ts_stock_batch`
                 LEFT JOIN `' . _DB_PREFIX_ . 'product_attribute` pa
                     ON pa.`id_product_attribute` = bt.`id_product_attribute_snapshot`
                 WHERE bt.`id_product_attribute_snapshot` > 0
                   AND (pa.`id_product_attribute` IS NULL
                        OR pa.`id_product` <> bt.`id_product_snapshot`)', 'bt.`code`'),

            /* 9 */ $this->result('availability_negative_derived_balance', self::SEVERITY_ERROR,
                'FROM (SELECT CONCAT(mv.`id_ts_stock_batch`, \'/\', mv.`id_ts_storage_location`) AS `code`
                       FROM `' . $m . '` mv
                       GROUP BY mv.`id_ts_stock_batch`, mv.`id_ts_storage_location`
                       HAVING SUM(mv.`quantity_delta`) < 0) d', 'd.`code`'),

            /* 10 — a quarantine batch sitting in a sellable location. */
            $this->result('availability_quarantine_batch_in_sellable_location', self::SEVERITY_ERROR,
                'FROM (' . $positive . ') d
                 INNER JOIN `' . $b . '` bt ON bt.`id_ts_stock_batch` = d.`id_ts_stock_batch`
                 INNER JOIN `' . $l . '` sl ON sl.`id_ts_storage_location` = d.`id_ts_storage_location`
                 WHERE sl.`location_type` = ' . $sellableType . '
                   AND bt.`status` = \'' . pSQL(BatchStatus::BLOCKED) . '\'
                   AND EXISTS (SELECT 1 FROM `' . $m . '` mv2
                               WHERE mv2.`id_ts_stock_batch` = bt.`id_ts_stock_batch`
                                 AND mv2.`movement_type` = \'receipt_in\')', 'bt.`code`'),

            /* 11 — an open batch sitting in quarantine, received as accepted. */
            $this->result('availability_open_batch_in_quarantine_location', self::SEVERITY_WARNING,
                'FROM (' . $positive . ') d
                 INNER JOIN `' . $b . '` bt ON bt.`id_ts_stock_batch` = d.`id_ts_stock_batch`
                 INNER JOIN `' . $l . '` sl ON sl.`id_ts_storage_location` = d.`id_ts_storage_location`
                 WHERE sl.`location_type` = \'' . pSQL(LocationType::QUARANTINE) . '\'
                   AND bt.`status` = \'' . pSQL(BatchStatus::OPEN) . '\'
                   AND EXISTS (SELECT 1 FROM `' . $m . '` mv3
                               WHERE mv3.`id_ts_stock_batch` = bt.`id_ts_stock_batch`
                                 AND mv3.`movement_type` = \'receipt_in\')', 'bt.`code`'),

            /* 12 — general storage holding stock policy V1 will not publish.
                    Not a defect: a stated consequence, reported so nobody is
                    surprised by the difference between physical and sellable. */
            $this->result('availability_general_location_excluded_quantity', self::SEVERITY_WARNING,
                'FROM (' . $positive . ') d
                 INNER JOIN `' . $l . '` sl ON sl.`id_ts_storage_location` = d.`id_ts_storage_location`
                 WHERE sl.`location_type` = \'' . pSQL(LocationType::GENERAL) . '\'', 'sl.`code`'),

            /* 13 — display stock, same reasoning. */
            $this->result('availability_display_location_excluded_quantity', self::SEVERITY_WARNING,
                'FROM (' . $positive . ') d
                 INNER JOIN `' . $l . '` sl ON sl.`id_ts_storage_location` = d.`id_ts_storage_location`
                 WHERE sl.`location_type` = \'' . pSQL(LocationType::DISPLAY) . '\'', 'sl.`code`'),

            /* 27 */ $this->result('availability_test_fixture', self::SEVERITY_WARNING,
                'FROM (' . $positive . ') d
                 INNER JOIN `' . $b . '` bt ON bt.`id_ts_stock_batch` = d.`id_ts_stock_batch`
                 WHERE bt.`code` LIKE \'' . pSQL(self::FIXTURE_PREFIX) . '%\'
                    OR bt.`code` LIKE \'RCV-' . pSQL(self::FIXTURE_PREFIX) . '%\'', 'bt.`code`'),
        ];
    }

    /* ═══════════════════════════ Offers ═══════════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function offerChecks(): array
    {
        $o = _DB_PREFIX_ . 'ts_cooperative_product_offer';
        $c = _DB_PREFIX_ . 'ts_cooperative';

        return [
            /* 14 — a preparation range that cannot be quoted. */
            $this->result('availability_offer_invalid_preparation_range', self::SEVERITY_ERROR,
                'FROM `' . $o . '` o
                 WHERE o.`active` = 1 AND o.`status` = \'approved\'
                   AND (o.`preparation_days_min` < 0
                        OR o.`preparation_days_max` < o.`preparation_days_min`)', 'o.`code`'),

            /* 15 — made to order with no time at all is not made to order. */
            $this->result('availability_made_to_order_zero_preparation', self::SEVERITY_WARNING,
                'FROM `' . $o . '` o
                 WHERE o.`active` = 1 AND o.`status` = \'approved\'
                   AND o.`default_supply_mode` = \'' . pSQL(SupplyMode::MADE_TO_ORDER) . '\'
                   AND o.`preparation_days_max` = 0', 'o.`code`'),

            /* 16 — an active offer whose cooperative is not eligible. */
            $this->result('availability_active_offer_ineligible_cooperative', self::SEVERITY_ERROR,
                'FROM `' . $o . '` o
                 INNER JOIN `' . $c . '` c ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
                 WHERE o.`active` = 1 AND o.`status` = \'approved\'
                   AND o.`eligibility_status` = \'eligible\'
                   AND (c.`active` <> 1 OR c.`status` <> \'approved\'
                        OR c.`verification_status` <> \'verified\')', 'o.`code`'),
        ];
    }

    /* ═══════════════════ The service, exercised live ═══════════════════ */

    /**
     * Run the service over the products that actually hold stock and check
     * that its own answers are internally consistent.
     *
     * This is the group that would catch a policy change breaking the
     * arithmetic — a breakdown that no longer reconciles, a sellable figure
     * above the physical one, an unknown reason, or a missing policy version.
     *
     * @return array<int, array<string, mixed>>
     */
    private function serviceChecks(): array
    {
        $unreconciled = [];
        $exceeds = [];
        $negative = [];
        $unknownReason = [];
        $missingPolicy = [];
        $overBudget = [];
        $unavailable = 0;
        $detail = '';

        try {
            $repository = new AvailabilityRepository($this->db);
            $service = new \Twiza\Solidarity\Application\Availability\AvailabilityService($repository, $this->clock);

            foreach ($this->stockedProducts() as $row) {
                $repository->resetQueryCount();

                $result = $service->answer(new AvailabilityQuery(
                    (int) $row['id_product_snapshot'],
                    (int) $row['id_product_attribute_snapshot']
                ));

                $label = $row['id_product_snapshot'] . '/' . $row['id_product_attribute_snapshot'];

                if (!$result->reconciles()) {
                    $unreconciled[] = $label;
                }

                if ($result->sellableCandidate() > $result->physicalOnHand()) {
                    $exceeds[] = $label;
                }

                if ($result->sellableCandidate() < 0 || $result->physicalOnHand() < 0) {
                    $negative[] = $label;
                }

                foreach (array_keys($result->breakdown()->excludedByReason()) as $reason) {
                    if (!AvailabilityReason::isValid((string) $reason)) {
                        $unknownReason[] = $label . ':' . $reason;
                    }
                }

                if ($result->policyVersion() !== AvailabilityPolicy::VERSION) {
                    $missingPolicy[] = $label;
                }

                /* 22 — the N+1 budget, measured rather than asserted in prose. */
                if ($repository->queryCount() > self::QUERY_BUDGET) {
                    $overBudget[] = $label . ':' . $repository->queryCount();
                }
            }
        } catch (\Throwable $e) {
            /* 28 — the service must be answerable at all. */
            $unavailable = 1;
            $detail = get_class($e) . ': ' . substr($e->getMessage(), 0, 120);
        }

        return [
            /* 17 */ $this->staticResult('availability_negative_amount', self::SEVERITY_ERROR,
                count($negative), implode(', ', $negative)),
            /* 18 */ $this->staticResult('availability_breakdown_not_reconciled', self::SEVERITY_ERROR,
                count($unreconciled), implode(', ', $unreconciled)),
            /* 19 */ $this->staticResult('availability_sellable_exceeds_physical', self::SEVERITY_ERROR,
                count($exceeds), implode(', ', $exceeds)),
            /* 20 */ $this->staticResult('availability_unknown_exclusion_reason', self::SEVERITY_ERROR,
                count($unknownReason), implode(', ', $unknownReason)),
            /* 21 */ $this->staticResult('availability_policy_version_missing', self::SEVERITY_ERROR,
                count($missingPolicy), implode(', ', $missingPolicy)),
            /* 22 */ $this->staticResult('availability_query_budget_exceeded', self::SEVERITY_ERROR,
                count($overBudget), implode(', ', $overBudget)),
            /* 28 */ $this->staticResult('availability_service_unavailable', self::SEVERITY_ERROR,
                $unavailable, $detail),
        ];
    }

    /* ═══════════════════════════ The boundary ═══════════════════════════ */

    /**
     * Does any P7A file cross the line this phase drew?
     *
     * Source scanning, not data checking — because the danger is a future
     * edit, not the current data. Every one of these is a thing that would
     * make PrestaShop depend on TWIZA availability, which is exactly what P7A
     * exists not to do (ADR-094).
     *
     * @return array<int, array<string, mixed>>
     */
    private function boundaryChecks(): array
    {
        $writes = [];
        $hooks = [];
        $frontOffice = [];
        $reservations = [];

        foreach ($this->availabilitySourceFiles() as $path) {
            $code = (string) file_get_contents($path);
            $name = basename($path);

            /* A write to stock_available, in SQL or through the class. */
            if (preg_match('/(INSERT\s+INTO|UPDATE|DELETE\s+FROM)[^;]{0,160}stock_available/i', $code)
                || preg_match('/StockAvailable::(setQuantity|updateQuantity|synchronize)/i', $code)) {
                $writes[] = $name;
            }

            if (preg_match('/->registerHook\s*\(/', $code) || preg_match('/public function hook[A-Z]/', $code)) {
                $hooks[] = $name;
            }

            if (preg_match('/views\/templates\/front/', $code)
                || preg_match('/\bFrontController\b/', $code)) {
                $frontOffice[] = $name;
            }

            if (preg_match('/\b(class|function)\s+\w*(Reservation|Allocation)\w*/i', $code)) {
                $reservations[] = $name;
            }
        }

        return [
            /* 23 */ $this->staticResult('availability_writes_stock_available', self::SEVERITY_ERROR,
                count($writes), implode(', ', $writes)),
            /* 24 */ $this->staticResult('availability_registers_hook', self::SEVERITY_ERROR,
                count($hooks), implode(', ', $hooks)),
            /* 25 */ $this->staticResult('availability_front_office_output', self::SEVERITY_ERROR,
                count($frontOffice), implode(', ', $frontOffice)),
            /* 26 */ $this->staticResult('availability_reservation_entity', self::SEVERITY_ERROR,
                count($reservations), implode(', ', $reservations)),
        ];
    }

    /**
     * The files P7A owns.
     *
     * Listed by directory rather than by name, so a file added tomorrow is
     * scanned without anyone remembering to register it.
     *
     * @return string[]
     */
    private function availabilitySourceFiles(): array
    {
        $base = _PS_MODULE_DIR_ . 'twizasolidarity';
        $dirs = [
            $base . '/src/Domain/Availability',
            $base . '/src/Application/Availability',
        ];

        $files = [];

        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }

            foreach ((array) glob($dir . '/*.php') as $path) {
                $files[] = (string) $path;
            }
        }

        $repository = $base . '/src/Infrastructure/Persistence/AvailabilityRepository.php';

        if (is_file($repository)) {
            $files[] = $repository;
        }

        return $files;
    }

    /* ═══════════════════════════ Internals ═══════════════════════════ */

    /**
     * The product/combination pairs that actually hold stock.
     *
     * One query. The service is then run once per pair — which is the point of
     * the budget check: a handful of pairs must not cost hundreds of queries.
     *
     * @return array<int, array<string, mixed>>
     */
    private function stockedProducts(): array
    {
        $rows = $this->db->executeS(
            'SELECT DISTINCT bt.`id_product_snapshot`, bt.`id_product_attribute_snapshot`
             FROM `' . _DB_PREFIX_ . StockRepository::TABLE_BATCH . '` bt
             INNER JOIN `' . _DB_PREFIX_ . StockRepository::TABLE_MOVEMENT . '` mv
                 ON mv.`id_ts_stock_batch` = bt.`id_ts_stock_batch`
             LIMIT 50'
        );

        return is_array($rows) ? $rows : [];
    }

    private function tableExists(string $table): bool
    {
        $rows = $this->db->executeS('SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\'');

        return is_array($rows) && $rows !== [];
    }

    /**
     * @return array{key:string, severity:string, count:int, sample:string, target:string}
     */
    private function result(string $key, string $severity, string $from, string $sampleColumn): array
    {
        $count = (int) $this->db->getValue('SELECT COUNT(*) ' . $from);
        $sample = '';

        if ($count > 0) {
            $rows = $this->db->executeS('SELECT ' . $sampleColumn . ' ' . $from . ' LIMIT ' . self::SAMPLE_LIMIT);

            if (is_array($rows) && $rows !== []) {
                $sample = implode(', ', array_map(
                    static function (array $row) {
                        return (string) reset($row);
                    },
                    $rows
                ));
            }
        }

        return [
            'key' => $key,
            'severity' => $severity,
            'count' => $count,
            'sample' => $sample,
            'target' => 'AdminTsStockLedger',
        ];
    }

    /** @return array{key:string, severity:string, count:int, sample:string, target:string} */
    private function staticResult(string $key, string $severity, int $count, string $sample): array
    {
        return [
            'key' => $key,
            'severity' => $severity,
            'count' => $count,
            'sample' => $count > 0 ? $sample : '',
            'target' => 'AdminTsStockLedger',
        ];
    }
}
