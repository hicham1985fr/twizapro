<?php
/**
 * TWIZA Solidarity — what looks wrong in the supply plan, and the two things
 * it is safe to put right.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT NEVER DECIDES.                                                      │
 * │                                                                         │
 * │  It will not approve, will not choose a cooperative, will not change a  │
 * │  quantity, will not create stock, will not receive a shipment and will  │
 * │  not pay anybody. Every one of those is a judgement somebody has to     │
 * │  make and sign their name to (ADR-144, ADR-145).                        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The two repairs are both bookkeeping catch-ups, not decisions: marking a
 * need resolved when an exact link already proves it was, and advancing a
 * request status when every line is already linked to a shipment. Both record
 * what the immutable links already say.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Replenishment;

use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Replenishment\RequestStatus;
use Twiza\Solidarity\Infrastructure\Persistence\ReplenishmentRepository;

final class ReplenishmentReconciliationService
{
    public const POLICY_INVALID_PRODUCT = 'policy_product_missing';
    public const POLICY_INVALID_COMBINATION = 'policy_combination_missing';
    public const POLICY_DUPLICATE_ACTIVE = 'policy_duplicate_active';
    public const POLICY_INVALID_THRESHOLDS = 'policy_target_not_above_reorder';
    public const NEED_ARITHMETIC_MISMATCH = 'need_snapshot_arithmetic_mismatch';
    public const NEED_UNRESOLVED_AFTER_CONVERSION = 'need_unresolved_after_conversion';
    public const ITEM_WITHOUT_REQUEST = 'request_item_without_request';
    public const ITEM_APPROVED_WITHOUT_OFFER = 'approved_item_without_offer';
    public const ITEM_INVALID_APPROVED_QUANTITY = 'approved_quantity_invalid';
    public const OFFER_NO_LONGER_ELIGIBLE = 'offer_no_longer_eligible';
    public const COOPERATIVE_NO_LONGER_ELIGIBLE = 'cooperative_no_longer_eligible';
    public const SNAPSHOT_WITHOUT_EXPLANATION = 'approved_snapshot_differs_from_offer';
    public const REQUEST_CONVERTED_TWICE = 'request_converted_twice';
    public const ITEM_LINKED_TWICE = 'request_item_linked_more_than_once';
    public const SHIPMENT_QUANTITY_MISMATCH = 'shipment_quantity_differs_from_approved';
    public const CONVERTED_WITHOUT_SHIPMENT = 'converted_request_without_shipment';
    public const SHIPMENT_WITHOUT_LINK = 'replenishment_shipment_without_link';
    public const STALE_INBOUND_COUNTED = 'stale_inbound_counted_as_supply';
    public const CLOSED_REMAINDER_COUNTED = 'closed_remainder_still_counted';
    public const APPROVED_WITH_ZERO_NEED = 'approved_request_with_zero_current_need';
    public const CANCELLED_WITH_ACTIVE_SHIPMENT = 'cancelled_request_with_active_shipment';
    public const PARTIAL_CONVERSION_UNRECORDED = 'partial_conversion_not_recorded';

    /** @var ReplenishmentRepository */
    private $repository;

    /** @var Clock */
    private $clock;

    /** @var \Db */
    private $db;

    public function __construct(
        ?ReplenishmentRepository $repository = null,
        ?Clock $clock = null,
        ?\Db $db = null
    ) {
        $this->repository = $repository ?: new ReplenishmentRepository();
        $this->clock = $clock ?: new Clock();
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * Everything that looks wrong, with no side effect whatsoever.
     *
     * @return array<int, array{code: string, id: int, detail: string}>
     */
    public function detect(int $limit = 200): array
    {
        $p = _DB_PREFIX_;
        $PO = $p . ReplenishmentRepository::TABLE_POLICY;
        $NE = $p . ReplenishmentRepository::TABLE_NEED;
        $RQ = $p . ReplenishmentRepository::TABLE_REQUEST;
        $RI = $p . ReplenishmentRepository::TABLE_REQUEST_ITEM;
        $LK = $p . ReplenishmentRepository::TABLE_LINK;
        $CL = $p . ReplenishmentRepository::TABLE_CLOSURE;
        $limit = max(1, min(1000, $limit));
        $findings = [];

        /* Every query is a SELECT. `detect()` runs on a screen somebody opened
           because they were already worried; it must not also change anything. */
        $queries = [
            self::POLICY_INVALID_PRODUCT =>
                'SELECT po.`id_ts_replenishment_policy` AS id, po.`code` AS detail
                 FROM `' . $PO . '` po
                 LEFT JOIN `' . $p . 'product` pr ON pr.`id_product` = po.`id_product`
                 WHERE pr.`id_product` IS NULL',

            self::POLICY_INVALID_COMBINATION =>
                'SELECT po.`id_ts_replenishment_policy` AS id, po.`code` AS detail
                 FROM `' . $PO . '` po
                 LEFT JOIN `' . $p . 'product_attribute` pa
                     ON pa.`id_product_attribute` = po.`id_product_attribute`
                 WHERE po.`id_product_attribute` <> 0 AND pa.`id_product_attribute` IS NULL',

            self::POLICY_DUPLICATE_ACTIVE =>
                'SELECT MIN(po.`id_ts_replenishment_policy`) AS id, COUNT(*) AS detail
                 FROM `' . $PO . '` po WHERE po.`active` = 1
                 GROUP BY po.`id_product`, po.`id_product_attribute`, po.`id_ts_sales_point`
                 HAVING COUNT(*) > 1',

            self::POLICY_INVALID_THRESHOLDS =>
                'SELECT po.`id_ts_replenishment_policy` AS id, po.`code` AS detail
                 FROM `' . $PO . '` po
                 WHERE po.`target_stock_level` <= po.`reorder_point`
                    OR po.`minimum_order_quantity` < 1
                    OR (po.`maximum_order_quantity` IS NOT NULL
                        AND po.`maximum_order_quantity` < po.`minimum_order_quantity`)',

            /* The stored arithmetic must add up. A snapshot whose parts do not
               has been edited by hand, and every decision downstream of it was
               made on a number that was never calculated. */
            self::NEED_ARITHMETIC_MISMATCH =>
                'SELECT n.`id_ts_replenishment_need` AS id, n.`code` AS detail
                 FROM `' . $NE . '` n
                 WHERE n.`projected_supply_snapshot`
                     <> n.`free_to_reserve_snapshot` + n.`expected_inbound_snapshot`',

            self::NEED_UNRESOLVED_AFTER_CONVERSION =>
                'SELECT n.`id_ts_replenishment_need` AS id, n.`code` AS detail
                 FROM `' . $NE . '` n
                 JOIN `' . $RI . '` i ON i.`id_ts_replenishment_need` = n.`id_ts_replenishment_need`
                 JOIN `' . $LK . '` l ON l.`id_ts_replenishment_request_item` = i.`id_ts_replenishment_request_item`
                 WHERE n.`resolved_at` IS NULL',

            self::ITEM_WITHOUT_REQUEST =>
                'SELECT i.`id_ts_replenishment_request_item` AS id, i.`id_ts_replenishment_request` AS detail
                 FROM `' . $RI . '` i
                 LEFT JOIN `' . $RQ . '` r ON r.`id_ts_replenishment_request` = i.`id_ts_replenishment_request`
                 WHERE r.`id_ts_replenishment_request` IS NULL',

            self::ITEM_APPROVED_WITHOUT_OFFER =>
                'SELECT i.`id_ts_replenishment_request_item` AS id, r.`code` AS detail
                 FROM `' . $RI . '` i
                 JOIN `' . $RQ . '` r ON r.`id_ts_replenishment_request` = i.`id_ts_replenishment_request`
                 WHERE r.`request_status` IN ("approved", "sent_to_cooperative", "partially_acknowledged",
                     "acknowledged", "converted_to_shipment")
                   AND (i.`id_ts_cooperative_product_offer` IS NULL OR i.`id_ts_cooperative_product_offer` = 0)',

            self::ITEM_INVALID_APPROVED_QUANTITY =>
                'SELECT i.`id_ts_replenishment_request_item` AS id, i.`approved_quantity` AS detail
                 FROM `' . $RI . '` i
                 WHERE i.`approved_quantity` IS NOT NULL AND i.`approved_quantity` = 0',

            self::OFFER_NO_LONGER_ELIGIBLE =>
                'SELECT i.`id_ts_replenishment_request_item` AS id, o.`code` AS detail
                 FROM `' . $RI . '` i
                 JOIN `' . $p . 'ts_cooperative_product_offer` o
                     ON o.`id_ts_cooperative_product_offer` = i.`id_ts_cooperative_product_offer`
                 JOIN `' . $RQ . '` r ON r.`id_ts_replenishment_request` = i.`id_ts_replenishment_request`
                 WHERE r.`request_status` IN ("approved", "sent_to_cooperative")
                   AND (o.`status` <> "approved" OR o.`eligibility_status` <> "eligible" OR o.`active` <> 1)',

            self::COOPERATIVE_NO_LONGER_ELIGIBLE =>
                'SELECT i.`id_ts_replenishment_request_item` AS id, c.`code` AS detail
                 FROM `' . $RI . '` i
                 JOIN `' . $p . 'ts_cooperative_product_offer` o
                     ON o.`id_ts_cooperative_product_offer` = i.`id_ts_cooperative_product_offer`
                 JOIN `' . $p . 'ts_cooperative` c ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
                 JOIN `' . $RQ . '` r ON r.`id_ts_replenishment_request` = i.`id_ts_replenishment_request`
                 WHERE r.`request_status` IN ("approved", "sent_to_cooperative")
                   AND (c.`status` <> "approved" OR c.`verification_status` <> "verified" OR c.`active` <> 1)',

            /* NOT an error on its own — a price can legitimately change after
               approval, and the frozen snapshot is the point (ADR-147). It is
               reported so an operator can see WHERE the two differ. */
            self::SNAPSHOT_WITHOUT_EXPLANATION =>
                'SELECT i.`id_ts_replenishment_request_item` AS id, o.`code` AS detail
                 FROM `' . $RI . '` i
                 JOIN `' . $p . 'ts_cooperative_product_offer` o
                     ON o.`id_ts_cooperative_product_offer` = i.`id_ts_cooperative_product_offer`
                 WHERE i.`quoted_purchase_price` IS NOT NULL
                   AND i.`quoted_purchase_price` <> o.`purchase_price`',

            self::REQUEST_CONVERTED_TWICE =>
                'SELECT l.`id_ts_replenishment_request` AS id, COUNT(DISTINCT l.`id_ts_stock_shipment_item`) AS detail
                 FROM `' . $LK . '` l
                 GROUP BY l.`id_ts_replenishment_request_item`
                 HAVING COUNT(*) > 1',

            self::ITEM_LINKED_TWICE =>
                'SELECT l.`id_ts_replenishment_request_item` AS id, COUNT(*) AS detail
                 FROM `' . $LK . '` l
                 GROUP BY l.`id_ts_replenishment_request_item` HAVING COUNT(*) > 1',

            self::SHIPMENT_QUANTITY_MISMATCH =>
                'SELECT l.`id_ts_replenishment_request_item` AS id, si.`expected_quantity` AS detail
                 FROM `' . $LK . '` l
                 JOIN `' . $RI . '` i ON i.`id_ts_replenishment_request_item` = l.`id_ts_replenishment_request_item`
                 JOIN `' . $p . 'ts_stock_shipment_item` si
                     ON si.`id_ts_stock_shipment_item` = l.`id_ts_stock_shipment_item`
                 WHERE si.`expected_quantity` <> COALESCE(i.`approved_quantity`, i.`requested_quantity`)',

            self::CONVERTED_WITHOUT_SHIPMENT =>
                'SELECT r.`id_ts_replenishment_request` AS id, r.`code` AS detail
                 FROM `' . $RQ . '` r
                 WHERE r.`request_status` = "converted_to_shipment"
                   AND NOT EXISTS (SELECT 1 FROM `' . $LK . '` l
                       WHERE l.`id_ts_replenishment_request` = r.`id_ts_replenishment_request`)',

            self::SHIPMENT_WITHOUT_LINK =>
                'SELECT s.`id_ts_stock_shipment` AS id, s.`code` AS detail
                 FROM `' . $p . 'ts_stock_shipment` s
                 LEFT JOIN `' . $LK . '` l ON l.`id_ts_stock_shipment` = s.`id_ts_stock_shipment`
                 WHERE s.`external_reference` LIKE "REQ-%" AND l.`id_ts_replenishment_shipment_link` IS NULL',

            /* Closed remainders must stop counting. If one is still outstanding
               after a closure, the shop believes goods are coming that a person
               has already said are not (ADR-143, ADR-146). */
            self::CLOSED_REMAINDER_COUNTED =>
                'SELECT c.`id_ts_stock_shipment_item` AS id, c.`closed_quantity` AS detail
                 FROM `' . $CL . '` c
                 JOIN `' . $p . 'ts_stock_shipment_item` si
                     ON si.`id_ts_stock_shipment_item` = c.`id_ts_stock_shipment_item`
                 WHERE c.`closed_quantity` > si.`expected_quantity`',

            self::CANCELLED_WITH_ACTIVE_SHIPMENT =>
                'SELECT r.`id_ts_replenishment_request` AS id, s.`code` AS detail
                 FROM `' . $RQ . '` r
                 JOIN `' . $LK . '` l ON l.`id_ts_replenishment_request` = r.`id_ts_replenishment_request`
                 JOIN `' . $p . 'ts_stock_shipment` s ON s.`id_ts_stock_shipment` = l.`id_ts_stock_shipment`
                 WHERE r.`request_status` = "cancelled"
                   AND s.`status` IN ("expected", "in_transit", "arrived", "receiving", "partially_received")',

            self::PARTIAL_CONVERSION_UNRECORDED =>
                'SELECT r.`id_ts_replenishment_request` AS id, r.`code` AS detail
                 FROM `' . $RQ . '` r
                 WHERE r.`request_status` = "converted_to_shipment"
                   AND (SELECT COUNT(*) FROM `' . $RI . '` i
                        WHERE i.`id_ts_replenishment_request` = r.`id_ts_replenishment_request`)
                     <> (SELECT COUNT(*) FROM `' . $LK . '` l
                         WHERE l.`id_ts_replenishment_request` = r.`id_ts_replenishment_request`)',
        ];

        foreach ($queries as $code => $sql) {
            $rows = $this->db->executeS($sql . ' LIMIT ' . $limit);

            foreach ((array) $rows as $row) {
                $findings[] = [
                    'code' => $code,
                    'id' => (int) ($row['id'] ?? 0),
                    'detail' => (string) ($row['detail'] ?? ''),
                ];
            }
        }

        /* Two checks the arithmetic cannot express in SQL alone. */
        foreach ($this->staleCountedFindings($limit) as $finding) {
            $findings[] = $finding;
        }

        foreach ($this->approvedWithZeroNeed($limit) as $finding) {
            $findings[] = $finding;
        }

        return $findings;
    }

    /**
     * The two repairs, both idempotent, both bookkeeping rather than judgement.
     *
     * @return array<string, mixed>
     */
    public function repair(int $limit = 50): array
    {
        $now = $this->clock->now();
        $resolved = 0;
        $advanced = 0;

        /* 1. A need whose request line is already linked to a shipment IS
              resolved; the link proves it. Recording that is not a decision. */
        foreach ($this->detect($limit) as $finding) {
            if ($finding['code'] !== self::NEED_UNRESOLVED_AFTER_CONVERSION) {
                continue;
            }

            $shipment = (int) $this->db->getValue(
                'SELECT l.`id_ts_stock_shipment` FROM `' . _DB_PREFIX_ . ReplenishmentRepository::TABLE_LINK . '` l
                 JOIN `' . _DB_PREFIX_ . ReplenishmentRepository::TABLE_REQUEST_ITEM . '` i
                     ON i.`id_ts_replenishment_request_item` = l.`id_ts_replenishment_request_item`
                 WHERE i.`id_ts_replenishment_need` = ' . (int) $finding['id']
            );

            if ($shipment > 0 && $this->repository->resolveNeed(
                (int) $finding['id'], 'converted_to_shipment', $shipment, $now)) {
                ++$resolved;
            }
        }

        /* 2. A request whose every line is linked but whose status never
              advanced — the shape a crash between COMMIT and the next
              statement would leave. */
        $stalled = $this->db->executeS(
            'SELECT r.`id_ts_replenishment_request`, r.`request_status`
             FROM `' . _DB_PREFIX_ . ReplenishmentRepository::TABLE_REQUEST . '` r
             WHERE r.`request_status` IN ("approved", "sent_to_cooperative",
                 "partially_acknowledged", "acknowledged")
               AND (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . ReplenishmentRepository::TABLE_REQUEST_ITEM . '` i
                    WHERE i.`id_ts_replenishment_request` = r.`id_ts_replenishment_request`) > 0
               AND (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . ReplenishmentRepository::TABLE_REQUEST_ITEM . '` i
                    WHERE i.`id_ts_replenishment_request` = r.`id_ts_replenishment_request`)
                 = (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . ReplenishmentRepository::TABLE_LINK . '` l
                    WHERE l.`id_ts_replenishment_request` = r.`id_ts_replenishment_request`)
             LIMIT ' . max(1, min(200, $limit))
        );

        foreach ((array) $stalled as $row) {
            if ($this->repository->transitionRequest(
                (int) $row['id_ts_replenishment_request'],
                (string) $row['request_status'],
                RequestStatus::CONVERTED_TO_SHIPMENT,
                ['updated_at' => $now]
            )) {
                ++$advanced;
            }
        }

        return [
            'needs_resolved' => $resolved,
            'requests_advanced' => $advanced,
            /* Repair never approves, selects, re-quantifies, stocks or pays.
               There is no branch that makes any of these untrue. */
            'approvals_made' => 0,
            'cooperatives_selected' => 0,
            'quantities_changed' => 0,
            'shipments_created' => 0,
            'stock_changed' => false,
            'movement_created' => false,
        ];
    }

    /**
     * Needs whose stored expected inbound included something now stale.
     *
     * @return array<int, array{code: string, id: int, detail: string}>
     */
    private function staleCountedFindings(int $limit): array
    {
        $rows = $this->db->executeS(
            'SELECT n.`id_ts_replenishment_need` AS id, n.`code` AS detail
             FROM `' . _DB_PREFIX_ . ReplenishmentRepository::TABLE_NEED . '` n
             WHERE n.`stale_inbound_snapshot` > 0
               AND n.`expected_inbound_snapshot` > 0
               AND n.`resolved_at` IS NULL
             LIMIT ' . (int) $limit
        );

        $out = [];

        foreach ((array) $rows as $row) {
            $out[] = ['code' => self::STALE_INBOUND_COUNTED, 'id' => (int) $row['id'],
                'detail' => (string) $row['detail']];
        }

        return $out;
    }

    /**
     * Approved requests whose current need has since fallen to zero.
     *
     * A WARNING, not an error: the shelf may have been restocked after a
     * legitimate approval, and cancelling on that basis is a person's call.
     *
     * @return array<int, array{code: string, id: int, detail: string}>
     */
    private function approvedWithZeroNeed(int $limit): array
    {
        $rows = $this->db->executeS(
            'SELECT r.`id_ts_replenishment_request` AS id, r.`code` AS detail
             FROM `' . _DB_PREFIX_ . ReplenishmentRepository::TABLE_REQUEST . '` r
             WHERE r.`request_status` = "approved"
               AND NOT EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . ReplenishmentRepository::TABLE_LINK . '` l
                   WHERE l.`id_ts_replenishment_request` = r.`id_ts_replenishment_request`)
             LIMIT ' . (int) $limit
        );

        $needs = new ReplenishmentNeedService($this->repository, null, $this->clock, $this->db);
        $out = [];

        foreach ((array) $rows as $row) {
            $items = $this->repository->requestItems((int) $row['id']);
            $allZero = $items !== [];

            foreach ($items as $item) {
                $policy = $this->repository->findActivePolicy(
                    (int) $item['id_product'], (int) $item['id_product_attribute'],
                    (int) $this->db->getValue(
                        'SELECT `id_ts_sales_point` FROM `' . _DB_PREFIX_ . ReplenishmentRepository::TABLE_REQUEST . '`
                         WHERE `id_ts_replenishment_request` = ' . (int) $row['id'])
                );

                if ($policy === null) {
                    $allZero = false;
                    break;
                }

                $current = $needs->calculate((int) $policy['id_ts_replenishment_policy']);

                if (empty($current['ok']) || (int) $current['snapshot']['suggested_quantity'] > 0) {
                    $allZero = false;
                    break;
                }
            }

            if ($allZero) {
                $out[] = ['code' => self::APPROVED_WITH_ZERO_NEED, 'id' => (int) $row['id'],
                    'detail' => (string) $row['detail']];
            }
        }

        return $out;
    }

    /** @return string[] every code `detect()` can return */
    public static function codes(): array
    {
        return [
            self::POLICY_INVALID_PRODUCT, self::POLICY_INVALID_COMBINATION,
            self::POLICY_DUPLICATE_ACTIVE, self::POLICY_INVALID_THRESHOLDS,
            self::NEED_ARITHMETIC_MISMATCH, self::NEED_UNRESOLVED_AFTER_CONVERSION,
            self::ITEM_WITHOUT_REQUEST, self::ITEM_APPROVED_WITHOUT_OFFER,
            self::ITEM_INVALID_APPROVED_QUANTITY, self::OFFER_NO_LONGER_ELIGIBLE,
            self::COOPERATIVE_NO_LONGER_ELIGIBLE, self::SNAPSHOT_WITHOUT_EXPLANATION,
            self::REQUEST_CONVERTED_TWICE, self::ITEM_LINKED_TWICE,
            self::SHIPMENT_QUANTITY_MISMATCH, self::CONVERTED_WITHOUT_SHIPMENT,
            self::SHIPMENT_WITHOUT_LINK, self::STALE_INBOUND_COUNTED,
            self::CLOSED_REMAINDER_COUNTED, self::APPROVED_WITH_ZERO_NEED,
            self::CANCELLED_WITH_ACTIVE_SHIPMENT, self::PARTIAL_CONVERSION_UNRECORDED,
        ];
    }
}
