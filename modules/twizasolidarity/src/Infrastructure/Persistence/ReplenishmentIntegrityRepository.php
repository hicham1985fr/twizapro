<?php
/**
 * TWIZA Solidarity — seventy read-only checks on replenishment planning.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE ONES THAT MATTER MOST ARE THE THREE THAT WOULD HIDE A NEED.        │
 * │                                                                         │
 * │  `need_arithmetic_mismatch`, `stale_inbound_counted_as_supply` and      │
 * │  `closed_remainder_still_counted`. Each of them makes a shop believe    │
 * │  goods are coming that nobody is sending — so it does not order, and    │
 * │  then it has nothing, and the cooperative that could have supplied it   │
 * │  was never asked (ADR-143).                                             │
 * │                                                                         │
 * │  Every other check here describes bookkeeping that is wrong. Those      │
 * │  three describe an empty shelf nobody saw coming.                       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * SELECT only. Empty before schema 11 — an empty set is the right answer, not
 * fifty errors about missing tables.
 *
 * Several are expected empty forever: the boundary scans. The day one fires is
 * the day P11 grew a stock write, a product write, a hook, or a settlement.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Replenishment\OfferSelectionPolicy;
use Twiza\Solidarity\Domain\Replenishment\ReplenishmentPolicy;
use Twiza\Solidarity\Domain\Replenishment\RequestSource;
use Twiza\Solidarity\Domain\Replenishment\RequestStatus;

final class ReplenishmentIntegrityRepository
{
    public const SEVERITY_ERROR = 'error';
    public const SEVERITY_WARNING = 'warning';

    private const SAMPLE_LIMIT = 5;

    /** @var \Db */
    private $db;

    /** @var string */
    private $moduleDir;

    public function __construct(?\Db $db = null, ?string $moduleDir = null)
    {
        $this->db = $db ?: \Db::getInstance(_PS_USE_SQL_SLAVE_);
        $this->moduleDir = $moduleDir ?: (_PS_MODULE_DIR_ . 'twizasolidarity');
    }

    /**
     * @return array<int, array{key:string, severity:string, count:int, sample:string, target:string}>
     */
    public function runAll(): array
    {
        if (!$this->tableExists(ReplenishmentRepository::TABLE_POLICY)) {
            return [];
        }

        return array_merge(
            $this->policyChecks(),
            $this->needChecks(),
            $this->requestChecks(),
            $this->offerChecks(),
            $this->conversionChecks(),
            $this->boundaryChecks(),
            $this->inboundAgeChecks()
        );
    }

    /* ═══════════════════════ Policies (1–8) ═══════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function policyChecks(): array
    {
        $p = _DB_PREFIX_;
        $PO = $p . ReplenishmentRepository::TABLE_POLICY;

        return [
            /* 1 */ $this->result('replenishment_policy_without_product', self::SEVERITY_ERROR,
                'FROM `' . $PO . '` po
                 LEFT JOIN `' . $p . 'product` pr ON pr.`id_product` = po.`id_product`
                 WHERE pr.`id_product` IS NULL', 'po.`code`'),

            /* 2 */ $this->result('replenishment_policy_invalid_combination', self::SEVERITY_ERROR,
                'FROM `' . $PO . '` po
                 LEFT JOIN `' . $p . 'product_attribute` pa
                     ON pa.`id_product_attribute` = po.`id_product_attribute`
                 WHERE po.`id_product_attribute` <> 0 AND pa.`id_product_attribute` IS NULL', 'po.`code`'),

            /* 3 */ $this->result('replenishment_policy_without_sales_point', self::SEVERITY_ERROR,
                'FROM `' . $PO . '` po
                 LEFT JOIN `' . $p . 'ts_sales_point` sp ON sp.`id_ts_sales_point` = po.`id_ts_sales_point`
                 WHERE sp.`id_ts_sales_point` IS NULL', 'po.`code`'),

            /* 4 — two active policies would each compute a need from the same
                   free stock, and both would be ordered. */
            /* 4 */ $this->staticResult('replenishment_policy_duplicate_active', self::SEVERITY_ERROR,
                ...$this->countAndSample(
                    'SELECT CONCAT(`id_product`, "/", `id_product_attribute`, "@", `id_ts_sales_point`) AS `v`
                     FROM `' . $PO . '` WHERE `active` = 1
                     GROUP BY `id_product`, `id_product_attribute`, `id_ts_sales_point`
                     HAVING COUNT(*) > 1')),

            /* 5 — equal thresholds fire and then ask for nothing, which reads
                   as "no need" and is the hardest kind of bug to notice. */
            /* 5 */ $this->result('replenishment_policy_target_not_above_reorder', self::SEVERITY_ERROR,
                'FROM `' . $PO . '` po WHERE po.`target_stock_level` <= po.`reorder_point`', 'po.`code`'),

            /* 6 */ $this->result('replenishment_policy_invalid_order_bounds', self::SEVERITY_ERROR,
                'FROM `' . $PO . '` po
                 WHERE po.`minimum_order_quantity` < 1
                    OR (po.`maximum_order_quantity` IS NOT NULL
                        AND po.`maximum_order_quantity` < po.`minimum_order_quantity`)', 'po.`code`'),

            /* 7 */ $this->result('replenishment_policy_invalid_status', self::SEVERITY_ERROR,
                'FROM `' . $PO . '` po WHERE po.`policy_status` NOT IN ('
                . self::quoteList(ReplenishmentPolicy::statuses()) . ')', 'po.`code`'),

            /* 8 */ $this->result('replenishment_policy_stale_version', self::SEVERITY_WARNING,
                'FROM `' . $PO . '` po WHERE po.`policy_version` <> "'
                . pSQL(ReplenishmentPolicy::VERSION) . '"', 'po.`code`'),
        ];
    }

    /* ═══════════════════════ Needs (9–17) ═══════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function needChecks(): array
    {
        $p = _DB_PREFIX_;
        $PO = $p . ReplenishmentRepository::TABLE_POLICY;
        $NE = $p . ReplenishmentRepository::TABLE_NEED;
        $RI = $p . ReplenishmentRepository::TABLE_REQUEST_ITEM;
        $LK = $p . ReplenishmentRepository::TABLE_LINK;
        $CL = $p . ReplenishmentRepository::TABLE_CLOSURE;

        return [
            /* 9 */ $this->result('replenishment_need_without_policy', self::SEVERITY_ERROR,
                'FROM `' . $NE . '` n
                 LEFT JOIN `' . $PO . '` po ON po.`id_ts_replenishment_policy` = n.`id_ts_replenishment_policy`
                 WHERE po.`id_ts_replenishment_policy` IS NULL', 'n.`code`'),

            /* 10 — THE STORED ARITHMETIC MUST ADD UP. A snapshot whose parts do
                    not has been edited by hand, and every decision downstream
                    was made on a number that was never calculated. */
            /* 10 */ $this->result('replenishment_need_arithmetic_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $NE . '` n
                 WHERE n.`projected_supply_snapshot`
                     <> n.`free_to_reserve_snapshot` + n.`expected_inbound_snapshot`', 'n.`code`'),

            /* 11 */ $this->result('replenishment_need_negative_suggestion', self::SEVERITY_ERROR,
                'FROM `' . $NE . '` n WHERE n.`suggested_quantity` < 0', 'n.`code`'),

            /* 12 */ $this->result('replenishment_need_stale_policy_version', self::SEVERITY_WARNING,
                'FROM `' . $NE . '` n WHERE n.`policy_version` <> "'
                . pSQL(ReplenishmentPolicy::VERSION) . '"', 'n.`code`'),

            /* 13 — stale supply counted as real. THE CHECK THAT WOULD HIDE AN
                    EMPTY SHELF: the shop believes goods are coming, does not
                    order, and then has nothing (ADR-143). */
            /* 13 */ $this->result('replenishment_stale_inbound_counted', self::SEVERITY_ERROR,
                'FROM `' . $NE . '` n
                 WHERE n.`stale_inbound_snapshot` > 0 AND n.`expected_inbound_snapshot` > 0
                   AND n.`resolved_at` IS NULL', 'n.`code`'),

            /* 14 — a closure that claims more than was ever expected. */
            /* 14 */ $this->result('replenishment_closed_remainder_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $CL . '` c
                 JOIN `' . $p . 'ts_stock_shipment_item` si
                     ON si.`id_ts_stock_shipment_item` = c.`id_ts_stock_shipment_item`
                 WHERE c.`closed_quantity` > si.`expected_quantity`', 'c.`id_ts_shipment_remainder_closure`'),

            /* 15 */ $this->result('replenishment_closure_without_shipment_item', self::SEVERITY_ERROR,
                'FROM `' . $CL . '` c
                 LEFT JOIN `' . $p . 'ts_stock_shipment_item` si
                     ON si.`id_ts_stock_shipment_item` = c.`id_ts_stock_shipment_item`
                 WHERE si.`id_ts_stock_shipment_item` IS NULL', 'c.`id_ts_shipment_remainder_closure`'),

            /* 16 */ $this->result('replenishment_need_unresolved_after_conversion', self::SEVERITY_WARNING,
                'FROM `' . $NE . '` n
                 JOIN `' . $RI . '` i ON i.`id_ts_replenishment_need` = n.`id_ts_replenishment_need`
                 JOIN `' . $LK . '` l
                     ON l.`id_ts_replenishment_request_item` = i.`id_ts_replenishment_request_item`
                 WHERE n.`resolved_at` IS NULL', 'n.`code`'),

            /* 17 */ $this->result('replenishment_need_resolution_incomplete', self::SEVERITY_ERROR,
                'FROM `' . $NE . '` n
                 WHERE n.`resolved_at` IS NOT NULL
                   AND (n.`resolution_type` IS NULL OR n.`resolution_type` = "")', 'n.`code`'),
        ];
    }

    /* ═══════════════════════ Requests (18–30) ═══════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function requestChecks(): array
    {
        $p = _DB_PREFIX_;
        $RQ = $p . ReplenishmentRepository::TABLE_REQUEST;
        $RI = $p . ReplenishmentRepository::TABLE_REQUEST_ITEM;
        $approved = '"approved", "sent_to_cooperative", "partially_acknowledged", "acknowledged", "converted_to_shipment"';

        return [
            /* 18 */ $this->result('replenishment_request_without_sales_point', self::SEVERITY_ERROR,
                'FROM `' . $RQ . '` r
                 LEFT JOIN `' . $p . 'ts_sales_point` sp ON sp.`id_ts_sales_point` = r.`id_ts_sales_point`
                 WHERE sp.`id_ts_sales_point` IS NULL', 'r.`code`'),

            /* 19 */ $this->result('replenishment_request_without_items', self::SEVERITY_ERROR,
                'FROM `' . $RQ . '` r
                 LEFT JOIN `' . $RI . '` i ON i.`id_ts_replenishment_request` = r.`id_ts_replenishment_request`
                 WHERE i.`id_ts_replenishment_request_item` IS NULL', 'r.`code`'),

            /* 20 */ $this->result('replenishment_item_without_request', self::SEVERITY_ERROR,
                'FROM `' . $RI . '` i
                 LEFT JOIN `' . $RQ . '` r ON r.`id_ts_replenishment_request` = i.`id_ts_replenishment_request`
                 WHERE r.`id_ts_replenishment_request` IS NULL', 'i.`id_ts_replenishment_request_item`'),

            /* 21 */ $this->result('replenishment_item_invalid_requested_quantity', self::SEVERITY_ERROR,
                'FROM `' . $RI . '` i WHERE i.`requested_quantity` < 1', 'i.`id_ts_replenishment_request_item`'),

            /* 22 */ $this->result('replenishment_item_invalid_approved_quantity', self::SEVERITY_ERROR,
                'FROM `' . $RI . '` i WHERE i.`approved_quantity` IS NOT NULL AND i.`approved_quantity` < 1',
                'i.`id_ts_replenishment_request_item`'),

            /* 23 — AN APPROVED LINE WITH NO OFFER NAMES NO COOPERATIVE, and
                    nobody can convert it into a shipment. */
            /* 23 */ $this->result('replenishment_approved_item_without_offer', self::SEVERITY_ERROR,
                'FROM `' . $RI . '` i
                 JOIN `' . $RQ . '` r ON r.`id_ts_replenishment_request` = i.`id_ts_replenishment_request`
                 WHERE r.`request_status` IN (' . $approved . ')
                   AND (i.`id_ts_cooperative_product_offer` IS NULL
                        OR i.`id_ts_cooperative_product_offer` = 0)',
                'i.`id_ts_replenishment_request_item`'),

            /* 24 */ $this->result('replenishment_request_invalid_status', self::SEVERITY_ERROR,
                'FROM `' . $RQ . '` r WHERE r.`request_status` NOT IN ('
                . self::quoteList(RequestStatus::all()) . ')', 'r.`code`'),

            /* 25 */ $this->result('replenishment_request_invalid_source', self::SEVERITY_ERROR,
                'FROM `' . $RQ . '` r WHERE r.`request_source` NOT IN ('
                . self::quoteList(RequestSource::all()) . ')', 'r.`code`'),

            /* 26 — declared and never written by P11. */
            /* 26 */ $this->result('replenishment_reserved_source_written', self::SEVERITY_ERROR,
                'FROM `' . $RQ . '` r WHERE r.`request_source` = "'
                . pSQL(RequestSource::AVAILABILITY_ALERT) . '"', 'r.`code`'),

            /* 27 — THE ONE THAT PROVES APPROVAL IS HUMAN. An approved request
                    with no employee id means something approved itself. */
            /* 27 */ $this->result('replenishment_approved_without_employee', self::SEVERITY_ERROR,
                'FROM `' . $RQ . '` r
                 WHERE r.`request_status` IN (' . $approved . ')
                   AND (r.`approved_by_employee` IS NULL OR r.`approved_by_employee` = 0)', 'r.`code`'),

            /* 28 */ $this->result('replenishment_approved_without_timestamp', self::SEVERITY_ERROR,
                'FROM `' . $RQ . '` r
                 WHERE r.`request_status` IN (' . $approved . ') AND r.`approved_at` IS NULL', 'r.`code`'),

            /* 29 */ $this->result('replenishment_cancelled_without_reason', self::SEVERITY_ERROR,
                'FROM `' . $RQ . '` r
                 WHERE r.`request_status` = "' . RequestStatus::CANCELLED . '"
                   AND (r.`cancellation_reason` IS NULL OR r.`cancellation_reason` = ""
                        OR r.`cancelled_by_employee` IS NULL)', 'r.`code`'),

            /* 30 */ $this->result('replenishment_request_without_requester', self::SEVERITY_ERROR,
                'FROM `' . $RQ . '` r WHERE r.`requested_by_employee` = 0', 'r.`code`'),
        ];
    }

    /* ═══════════════════════ Offers and terms (31–39) ═══════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function offerChecks(): array
    {
        $p = _DB_PREFIX_;
        $RQ = $p . ReplenishmentRepository::TABLE_REQUEST;
        $RI = $p . ReplenishmentRepository::TABLE_REQUEST_ITEM;
        $live = '"approved", "sent_to_cooperative"';

        return [
            /* 31 */ $this->result('replenishment_item_offer_missing', self::SEVERITY_ERROR,
                'FROM `' . $RI . '` i
                 LEFT JOIN `' . $p . 'ts_cooperative_product_offer` o
                     ON o.`id_ts_cooperative_product_offer` = i.`id_ts_cooperative_product_offer`
                 WHERE i.`id_ts_cooperative_product_offer` IS NOT NULL
                   AND o.`id_ts_cooperative_product_offer` IS NULL',
                'i.`id_ts_replenishment_request_item`'),

            /* 32 */ $this->result('replenishment_item_offer_product_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $RI . '` i
                 JOIN `' . $p . 'ts_cooperative_product_offer` o
                     ON o.`id_ts_cooperative_product_offer` = i.`id_ts_cooperative_product_offer`
                 WHERE o.`id_product` <> i.`id_product`', 'i.`id_ts_replenishment_request_item`'),

            /* 33 — an offer for combination 3 cannot serve combination 5. An
                    offer for the product (0) MAY, as an explicit fallback. */
            /* 33 */ $this->result('replenishment_item_offer_combination_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $RI . '` i
                 JOIN `' . $p . 'ts_cooperative_product_offer` o
                     ON o.`id_ts_cooperative_product_offer` = i.`id_ts_cooperative_product_offer`
                 WHERE o.`id_product_attribute` <> 0
                   AND o.`id_product_attribute` <> i.`id_product_attribute`',
                'i.`id_ts_replenishment_request_item`'),

            /* 34 */ $this->result('replenishment_item_offer_not_eligible', self::SEVERITY_ERROR,
                'FROM `' . $RI . '` i
                 JOIN `' . $RQ . '` r ON r.`id_ts_replenishment_request` = i.`id_ts_replenishment_request`
                 JOIN `' . $p . 'ts_cooperative_product_offer` o
                     ON o.`id_ts_cooperative_product_offer` = i.`id_ts_cooperative_product_offer`
                 WHERE r.`request_status` IN (' . $live . ')
                   AND (o.`status` <> "approved" OR o.`eligibility_status` <> "eligible" OR o.`active` <> 1)',
                'i.`id_ts_replenishment_request_item`'),

            /* 35 */ $this->result('replenishment_item_cooperative_not_eligible', self::SEVERITY_ERROR,
                'FROM `' . $RI . '` i
                 JOIN `' . $RQ . '` r ON r.`id_ts_replenishment_request` = i.`id_ts_replenishment_request`
                 JOIN `' . $p . 'ts_cooperative_product_offer` o
                     ON o.`id_ts_cooperative_product_offer` = i.`id_ts_cooperative_product_offer`
                 JOIN `' . $p . 'ts_cooperative` c ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
                 WHERE r.`request_status` IN (' . $live . ')
                   AND (c.`status` <> "approved" OR c.`verification_status` <> "verified" OR c.`active` <> 1)',
                'i.`id_ts_replenishment_request_item`'),

            /* 36 */ $this->result('replenishment_quoted_price_invalid', self::SEVERITY_ERROR,
                'FROM `' . $RI . '` i WHERE i.`quoted_purchase_price` IS NOT NULL
                 AND i.`quoted_purchase_price` < 0', 'i.`id_ts_replenishment_request_item`'),

            /* 37 — the whole platform trades in MAD. A second currency in a
                    quote would be a settlement question nobody has answered. */
            /* 37 */ $this->result('replenishment_quoted_currency_not_mad', self::SEVERITY_ERROR,
                'FROM `' . $RI . '` i WHERE i.`quoted_currency_iso` IS NOT NULL
                 AND i.`quoted_currency_iso` <> "MAD"', 'i.`id_ts_replenishment_request_item`'),

            /* 38 */ $this->result('replenishment_quoted_supply_mode_invalid', self::SEVERITY_ERROR,
                'FROM `' . $RI . '` i WHERE i.`quoted_supply_mode` IS NOT NULL
                 AND i.`quoted_supply_mode` NOT IN ("purchased", "consignment", "made_to_order")',
                'i.`id_ts_replenishment_request_item`'),

            /* 39 */ $this->result('replenishment_quoted_preparation_invalid', self::SEVERITY_ERROR,
                'FROM `' . $RI . '` i
                 WHERE i.`quoted_preparation_days_min` IS NOT NULL
                   AND i.`quoted_preparation_days_max` IS NOT NULL
                   AND i.`quoted_preparation_days_max` < i.`quoted_preparation_days_min`',
                'i.`id_ts_replenishment_request_item`'),
        ];
    }

    /* ═══════════════════════ Conversion (40–46) ═══════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function conversionChecks(): array
    {
        $p = _DB_PREFIX_;
        $RQ = $p . ReplenishmentRepository::TABLE_REQUEST;
        $RI = $p . ReplenishmentRepository::TABLE_REQUEST_ITEM;
        $LK = $p . ReplenishmentRepository::TABLE_LINK;

        return [
            /* 40 */ $this->result('replenishment_converted_without_shipment', self::SEVERITY_ERROR,
                'FROM `' . $RQ . '` r
                 WHERE r.`request_status` = "' . RequestStatus::CONVERTED_TO_SHIPMENT . '"
                   AND NOT EXISTS (SELECT 1 FROM `' . $LK . '` l
                       WHERE l.`id_ts_replenishment_request` = r.`id_ts_replenishment_request`)', 'r.`code`'),

            /* 41 — the unique index prevents it; this proves the index is
                    still there. Converting twice sends a cooperative two
                    orders for one request. */
            /* 41 */ $this->staticResult('replenishment_duplicate_conversion', self::SEVERITY_ERROR,
                ...$this->countAndSample(
                    'SELECT `id_ts_replenishment_request_item` AS `v` FROM `' . $LK . '`
                     GROUP BY `id_ts_replenishment_request_item` HAVING COUNT(*) > 1')),

            /* 42 */ $this->result('replenishment_link_without_request_item', self::SEVERITY_ERROR,
                'FROM `' . $LK . '` l
                 LEFT JOIN `' . $RI . '` i
                     ON i.`id_ts_replenishment_request_item` = l.`id_ts_replenishment_request_item`
                 WHERE i.`id_ts_replenishment_request_item` IS NULL', 'l.`id_ts_replenishment_shipment_link`'),

            /* 43 */ $this->result('replenishment_link_without_shipment_item', self::SEVERITY_ERROR,
                'FROM `' . $LK . '` l
                 LEFT JOIN `' . $p . 'ts_stock_shipment_item` si
                     ON si.`id_ts_stock_shipment_item` = l.`id_ts_stock_shipment_item`
                 WHERE si.`id_ts_stock_shipment_item` IS NULL', 'l.`id_ts_replenishment_shipment_link`'),

            /* 44 — the shipment must promise what was approved. */
            /* 44 */ $this->result('replenishment_shipment_quantity_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $LK . '` l
                 JOIN `' . $RI . '` i
                     ON i.`id_ts_replenishment_request_item` = l.`id_ts_replenishment_request_item`
                 JOIN `' . $p . 'ts_stock_shipment_item` si
                     ON si.`id_ts_stock_shipment_item` = l.`id_ts_stock_shipment_item`
                 WHERE si.`expected_quantity` <> COALESCE(i.`approved_quantity`, i.`requested_quantity`)',
                'l.`id_ts_replenishment_shipment_link`'),

            /* 45 */ $this->result('replenishment_shipment_destination_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $LK . '` l
                 JOIN `' . $RQ . '` r ON r.`id_ts_replenishment_request` = l.`id_ts_replenishment_request`
                 JOIN `' . $p . 'ts_stock_shipment` s ON s.`id_ts_stock_shipment` = l.`id_ts_stock_shipment`
                 WHERE s.`id_ts_sales_point` <> r.`id_ts_sales_point`',
                'l.`id_ts_replenishment_shipment_link`'),

            /* 46 */ $this->result('replenishment_shipment_cooperative_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $LK . '` l
                 JOIN `' . $RI . '` i
                     ON i.`id_ts_replenishment_request_item` = l.`id_ts_replenishment_request_item`
                 JOIN `' . $p . 'ts_cooperative_product_offer` o
                     ON o.`id_ts_cooperative_product_offer` = i.`id_ts_cooperative_product_offer`
                 JOIN `' . $p . 'ts_stock_shipment` s ON s.`id_ts_stock_shipment` = l.`id_ts_stock_shipment`
                 WHERE s.`id_ts_cooperative` <> o.`id_ts_cooperative`',
                'l.`id_ts_replenishment_shipment_link`'),
        ];
    }

    /* ═══════════════════════ Inbound age (51–70) ═══════════════════════ */

    /**
     * The P11.5 closure checks.
     *
     * Half of them are SOURCE scans, because the defect P11.5 fixes was not a
     * bad row — it was a bad line of code. A data check could never have found
     * `updated_at` being used as an age reference; only reading the source
     * could (ADR-151).
     *
     * @return array<int, array<string, mixed>>
     */
    private function inboundAgeChecks(): array
    {
        $p = _DB_PREFIX_;
        $NE = $p . ReplenishmentRepository::TABLE_NEED;
        $CL = $p . ReplenishmentRepository::TABLE_CLOSURE;
        $SH = $p . 'ts_stock_shipment';
        $SI = $p . 'ts_stock_shipment_item';
        $inbound = self::quoteList(ReplenishmentRepository::inboundStatuses());
        $sources = $this->ageSources();
        $offenders = $this->ageSourceOffenders($sources);

        return [
            /* 51 — THE DEFECT ITSELF. Any age arithmetic on `updated_at`. */
            $this->staticResult('inbound_age_uses_updated_at', self::SEVERITY_ERROR,
                count($offenders['updated_at']), implode(', ', $offenders['updated_at'])),

            /* 52 — a second staleness calculation anywhere but the policy. */
            $this->staticResult('inbound_age_duplicated_calculation', self::SEVERITY_ERROR,
                count($offenders['duplicate']), implode(', ', $offenders['duplicate'])),

            /* 53 — SQL date arithmetic, which cannot be unit-tested and would
                    drift from the policy the moment either changed. */
            $this->staticResult('inbound_age_sql_date_arithmetic', self::SEVERITY_ERROR,
                count($offenders['sql_date']), implode(', ', $offenders['sql_date'])),

            /* 54 — the policy must stay pure, or it cannot be trusted to give
                    the same answer twice. */
            $this->staticResult('inbound_age_policy_impure', self::SEVERITY_ERROR,
                count($offenders['impure']), implode(', ', $offenders['impure'])),

            /* 55 — the canonical policy must exist and be reachable. */
            $this->staticResult('inbound_age_policy_unavailable', self::SEVERITY_ERROR,
                class_exists('\\Twiza\\Solidarity\\Domain\\Replenishment\\ExpectedInboundAgePolicy') ? 0 : 1,
                'ExpectedInboundAgePolicy'),

            /* 56 — and the repository must actually call it. */
            $this->staticResult('inbound_age_policy_not_applied', self::SEVERITY_ERROR,
                count($offenders['not_applied']), implode(', ', $offenders['not_applied'])),

            /* 57 — an inbound shipment with no operational date at all is a
                    record nobody finished. Warning, not error: it is still
                    classified, from `created_at`. */
            $this->result('inbound_missing_operational_dates', self::SEVERITY_WARNING,
                'FROM `' . $SH . '` s
                 WHERE s.`status` IN (' . $inbound . ')
                   AND s.`expected_at` IS NULL AND s.`shipped_at` IS NULL AND s.`arrived_at` IS NULL',
                's.`code`'),

            /* 58 — arrived, but nobody recorded when. The status says the
                    goods are here and the dates cannot say since when. */
            $this->result('inbound_arrived_without_arrival_date', self::SEVERITY_WARNING,
                'FROM `' . $SH . '` s
                 WHERE s.`status` IN ("arrived", "receiving", "partially_received")
                   AND s.`arrived_at` IS NULL', 's.`code`'),

            /* 59 — the `0000-00-00` sentinel, which reads as 1970 to every
                    date function (the P4.5 audit). */
            $this->result('inbound_zero_date_sentinel', self::SEVERITY_ERROR,
                'FROM `' . $SH . '` s
                 WHERE s.`expected_at` = "0000-00-00" OR s.`shipped_at` = "0000-00-00"
                    OR s.`arrived_at` = "0000-00-00 00:00:00"', 's.`code`'),

            /* 60 — a promised date before the shipment existed. */
            $this->result('inbound_expected_before_created', self::SEVERITY_WARNING,
                'FROM `' . $SH . '` s
                 WHERE s.`expected_at` IS NOT NULL AND s.`expected_at` <> "0000-00-00"
                   AND s.`expected_at` < DATE(s.`created_at`)', 's.`code`'),

            /* 61 — arrived before it was shipped. */
            $this->result('inbound_arrived_before_shipped', self::SEVERITY_ERROR,
                'FROM `' . $SH . '` s
                 WHERE s.`arrived_at` IS NOT NULL AND s.`shipped_at` IS NOT NULL
                   AND s.`shipped_at` <> "0000-00-00" AND DATE(s.`arrived_at`) < s.`shipped_at`',
                's.`code`'),

            /* 62 — a closure recorded against a line with nothing outstanding
                    at the time, which would make the arithmetic go negative. */
            $this->result('inbound_closure_exceeds_expected', self::SEVERITY_ERROR,
                'FROM `' . $CL . '` c
                 JOIN `' . $SI . '` si ON si.`id_ts_stock_shipment_item` = c.`id_ts_stock_shipment_item`
                 WHERE c.`closed_quantity` > si.`expected_quantity`',
                'c.`id_ts_shipment_remainder_closure`'),

            /* 63 — a stored need whose stale figure and expected figure are
                    both positive is a snapshot taken before P11.5, or one
                    where a stale line leaked into supply. */
            $this->result('inbound_stale_and_expected_together', self::SEVERITY_WARNING,
                'FROM `' . $NE . '` n
                 WHERE n.`stale_inbound_snapshot` > 0 AND n.`expected_inbound_snapshot` > 0
                   AND n.`resolved_at` IS NULL', 'n.`code`'),

            /* 64 — negative remaining, which the repository clamps but which
                    would mean receiving recorded more than was expected. */
            $this->result('inbound_negative_remaining', self::SEVERITY_ERROR,
                'FROM `' . $SI . '` si
                 JOIN `' . $SH . '` s ON s.`id_ts_stock_shipment` = si.`id_ts_stock_shipment`
                 WHERE s.`status` IN (' . $inbound . ')
                   AND si.`expected_quantity` < COALESCE((
                       SELECT SUM(rl.`received_quantity`) FROM `' . $p . 'ts_receiving_line` rl
                       JOIN `' . $p . 'ts_receiving_session` rs
                           ON rs.`id_ts_receiving_session` = rl.`id_ts_receiving_session`
                       WHERE rl.`id_ts_stock_shipment_item` = si.`id_ts_stock_shipment_item`
                         AND rs.`status` = "committed"), 0)',
                'si.`id_ts_stock_shipment_item`'),

            /* 65 — acknowledgement statuses without an employee. They are
                    OPERATOR-RECORDED, and an operator record with nobody's
                    name on it is a claim about a cooperative that nobody
                    made (ADR-154). */
            $this->result('acknowledgement_without_employee', self::SEVERITY_ERROR,
                'FROM `' . $p . ReplenishmentRepository::TABLE_REQUEST . '` r
                 WHERE r.`request_status` IN ("sent_to_cooperative", "partially_acknowledged", "acknowledged")
                   AND (r.`approved_by_employee` IS NULL OR r.`approved_by_employee` = 0)', 'r.`code`'),

            /* 66 — a need snapshot with no inbound policy recorded anywhere is
                    from before the policy existed. */
            $this->result('inbound_policy_version_missing', self::SEVERITY_WARNING,
                'FROM `' . $NE . '` n WHERE n.`policy_version` IS NULL OR n.`policy_version` = ""',
                'n.`code`'),

            /* 67 — P11.5 must not have grown a stock write. */
            $this->staticResult('p11_5_stock_mutation', self::SEVERITY_ERROR,
                count($offenders['stock']), implode(', ', $offenders['stock'])),

            /* 68 */
            $this->staticResult('p11_5_stock_available_write', self::SEVERITY_ERROR,
                count($offenders['stock_available']), implode(', ', $offenders['stock_available'])),

            /* 69 */
            $this->staticResult('p11_5_product_modification', self::SEVERITY_ERROR,
                count($offenders['product']), implode(', ', $offenders['product'])),

            /* 70 — test fixtures left behind. */
            $this->result('inbound_test_fixture_present', self::SEVERITY_WARNING,
                'FROM `' . $SH . '` s WHERE s.`code` LIKE "TEST-%"', 's.`code`'),
        ];
    }

    /** @return array<string, string> */
    private function ageSources(): array
    {
        $paths = [
            'ExpectedInboundAgePolicy' => '/src/Domain/Replenishment/ExpectedInboundAgePolicy.php',
            'ReplenishmentRepository' => '/src/Infrastructure/Persistence/ReplenishmentRepository.php',
            'ReplenishmentNeedService' => '/src/Application/Replenishment/ReplenishmentNeedService.php',
            'ReplenishmentReconciliationService' => '/src/Application/Replenishment/ReplenishmentReconciliationService.php',
            'AdminTsReplenishmentController' => '/controllers/admin/AdminTsReplenishmentController.php',
        ];

        $out = [];

        foreach ($paths as $name => $path) {
            $full = $this->moduleDir . $path;

            if (is_file($full)) {
                $out[$name] = self::stripComments((string) file_get_contents($full));
            }
        }

        return $out;
    }

    /**
     * @param array<string, string> $sources
     *
     * @return array<string, string[]>
     */
    private function ageSourceOffenders(array $sources): array
    {
        $o = ['updated_at' => [], 'duplicate' => [], 'sql_date' => [], 'impure' => [],
              'not_applied' => [], 'stock' => [], 'stock_available' => [], 'product' => []];

        foreach ($sources as $name => $code) {
            /* Age arithmetic on `updated_at` in any form. */
            if (preg_match('/updated_at[^;\n]{0,60}(strtotime|DATEDIFF|TIMESTAMPDIFF|<\s*\$stale|>\s*\$stale)/i', $code)
                || preg_match('/\$stale[A-Za-z]*\s*[=<>].{0,80}updated_at/i', $code)) {
                $o['updated_at'][] = $name;
            }

            /* A second staleness comparison outside the policy. */
            if ($name !== 'ExpectedInboundAgePolicy'
                && preg_match('/STALE_(INBOUND_)?DAYS[^;\n]{0,80}\*\s*86400/', $code)) {
                $o['duplicate'][] = $name;
            }

            if (preg_match('/\b(DATEDIFF|TIMESTAMPDIFF|DATE_SUB|DATE_ADD)\s*\(/i', $code)) {
                $o['sql_date'][] = $name;
            }

            if ($name === 'ExpectedInboundAgePolicy'
                && (preg_match('/\bDb::|_DB_PREFIX_|executeS|getValue/', $code)
                    || preg_match('/\bdate\s*\(|time\s*\(\)|new Clock|new DateTime/', $code))) {
                $o['impure'][] = $name;
            }

            if ($name === 'ReplenishmentRepository'
                && strpos($code, 'ExpectedInboundAgePolicy::classify(') === false) {
                $o['not_applied'][] = $name;
            }

            if (preg_match('/(INSERT\s+INTO|UPDATE)[^;]{0,160}(ts_stock_batch|ts_stock_movement)/i', $code)) {
                $o['stock'][] = $name;
            }

            if (preg_match('/(INSERT\s+INTO|UPDATE|DELETE\s+FROM)[^;]{0,160}stock_available/i', $code)) {
                $o['stock_available'][] = $name;
            }

            if (preg_match('/UPDATE[^;]{0,80}`?' . preg_quote(_DB_PREFIX_, '/') . 'product`?\s+SET/i', $code)) {
                $o['product'][] = $name;
            }
        }

        return $o;
    }

    /* ═══════════════════════ Boundaries (47–50) ═══════════════════════ */

    /**
     * Source scans. They read code, not data, and are expected empty forever.
     *
     * @return array<int, array<string, mixed>>
     */
    private function boundaryChecks(): array
    {
        $sources = $this->replenishmentSources();
        $offenders = ['stock' => [], 'product' => [], 'hook' => [], 'money' => []];

        foreach ($sources as $name => $code) {
            /* A batch or a movement created by a REQUEST would mean goods
               existed because somebody asked for them (ADR-149, ADR-150). */
            if (preg_match('/(INSERT\s+INTO|UPDATE)[^;]{0,160}(ts_stock_batch|ts_stock_movement)/i', $code)
                || preg_match('/(INSERT\s+INTO|UPDATE|DELETE\s+FROM)[^;]{0,160}stock_available/i', $code)
                || strpos($code, 'StockLedgerService') !== false
                || preg_match('/\breceipt_in\b/', $code)) {
                $offenders['stock'][] = $name;
            }

            if (preg_match('/UPDATE[^;]{0,80}`?' . preg_quote(_DB_PREFIX_, '/') . 'product`?\s+SET/i', $code)) {
                $offenders['product'][] = $name;
            }

            if (preg_match('/->registerHook\s*\(/', $code) || preg_match('/public function hook[A-Z]/', $code)) {
                $offenders['hook'][] = $name;
            }

            /* Settlement, commission and payment belong to P12. A quoted price
               here is a SNAPSHOT of agreed terms, not an amount owed. */
            if (preg_match('/\b(class|function)\s+\w*(Settlement|Commission|Payout|Payment|Invoice)\w*/i', $code)) {
                $offenders['money'][] = $name;
            }
        }

        return [
            /* 47 */ $this->staticResult('p11_created_stock', self::SEVERITY_ERROR,
                count($offenders['stock']), implode(', ', $offenders['stock'])),
            /* 48 */ $this->staticResult('p11_product_modification', self::SEVERITY_ERROR,
                count($offenders['product']), implode(', ', $offenders['product'])),
            /* 49 */ $this->staticResult('p11_unapproved_hook', self::SEVERITY_ERROR,
                count($offenders['hook']), implode(', ', $offenders['hook'])),
            /* 50 */ $this->staticResult('p11_settlement_entity', self::SEVERITY_ERROR,
                count($offenders['money']), implode(', ', $offenders['money'])),
        ];
    }

    /** @return array<string, string> */
    private function replenishmentSources(): array
    {
        $paths = [
            'ReplenishmentNeedService' => '/src/Application/Replenishment/ReplenishmentNeedService.php',
            'ReplenishmentRequestService' => '/src/Application/Replenishment/ReplenishmentRequestService.php',
            'ReplenishmentOfferSelectionService' => '/src/Application/Replenishment/ReplenishmentOfferSelectionService.php',
            'ReplenishmentConversionService' => '/src/Application/Replenishment/ReplenishmentConversionService.php',
            'ReplenishmentReconciliationService' => '/src/Application/Replenishment/ReplenishmentReconciliationService.php',
            'ReplenishmentRepository' => '/src/Infrastructure/Persistence/ReplenishmentRepository.php',
        ];

        $out = [];

        foreach ($paths as $name => $path) {
            $full = $this->moduleDir . $path;

            if (is_file($full)) {
                /* COMMENTS STRIPPED FIRST. Every one of these files explains in
                   prose that it never posts a receipt or touches the ledger,
                   and a scan that read the prose would report the explanation
                   as the violation — which is exactly what it did on the
                   first run. */
                $out[$name] = self::stripComments((string) file_get_contents($full));
            }
        }

        return $out;
    }

    /* ═══════════════════════ Helpers ═══════════════════════ */

    /**
     * Source with comments removed.
     *
     * `token_get_all` rather than a regular expression. A regex for comments
     * gets comment delimiters INSIDE a string literal wrong, and these files
     * are full of SQL strings. The docblock that first explained this contained
     * a literal close-comment marker and terminated itself early — which is a
     * fitting way to learn why the tokeniser is the right tool.
     */
    private static function stripComments(string $source): string
    {
        $out = '';

        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            $out .= is_array($token) ? $token[1] : $token;
        }

        return $out;
    }

    /** @param string[] $values */
    private static function quoteList(array $values): string
    {
        return implode(',', array_map(static function (string $v): string {
            return '\'' . pSQL($v) . '\'';
        }, $values));
    }

    /** @return array{0:int, 1:string} */
    private function countAndSample(string $sql): array
    {
        $rows = $this->db->executeS($sql);

        if (!is_array($rows) || $rows === []) {
            return [0, ''];
        }

        $sample = array_slice(array_map(static function (array $row): string {
            return (string) $row['v'];
        }, $rows), 0, self::SAMPLE_LIMIT);

        return [count($rows), implode(', ', $sample)];
    }

    private function tableExists(string $table): bool
    {
        $rows = $this->db->executeS('SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\'');

        return is_array($rows) && $rows !== [];
    }

    /** @return array{key:string, severity:string, count:int, sample:string, target:string} */
    private function result(string $key, string $severity, string $from, string $sampleColumn): array
    {
        $count = (int) $this->db->getValue('SELECT COUNT(*) ' . $from);
        $sample = '';

        if ($count > 0) {
            $rows = $this->db->executeS('SELECT ' . $sampleColumn . ' ' . $from . ' LIMIT ' . self::SAMPLE_LIMIT);

            if (is_array($rows) && $rows !== []) {
                $sample = implode(', ', array_map(static function (array $row) {
                    return (string) reset($row);
                }, $rows));
            }
        }

        return [
            'key' => $key, 'severity' => $severity, 'count' => $count,
            'sample' => $sample, 'target' => 'AdminTsReplenishment',
        ];
    }

    /** @return array{key:string, severity:string, count:int, sample:string, target:string} */
    private function staticResult(string $key, string $severity, int $count, string $sample): array
    {
        return [
            'key' => $key, 'severity' => $severity, 'count' => $count,
            'sample' => $count > 0 ? substr($sample, 0, 500) : '',
            'target' => 'AdminTsReplenishment',
        ];
    }
}
