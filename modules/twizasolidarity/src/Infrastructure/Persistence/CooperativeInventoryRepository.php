<?php
/**
 * TWIZA Solidarity — what a cooperative's goods amount to, and where they are.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT STORES NOTHING. EVERY NUMBER IS DERIVED.                           │
 * │                                                                        │
 * │  Physical quantity is `SUM(quantity_delta)` over the append-only        │
 * │  ledger, grouped up through the same chain P17-D5 pinned:              │
 * │                                                                        │
 * │    batch (provenance)                                                  │
 * │      → movement (quantity, location)                                   │
 * │        → storage location                                              │
 * │          → sales point                                                 │
 * │                                                                        │
 * │  A stored per-cooperative balance would be a second inventory truth,   │
 * │  and the day it disagreed with the ledger there would be no arbiter    │
 * │  (ADR-259).                                                            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE COOPERATIVE IS PART OF THE KEY
 *
 * Two cooperatives supplying the same product hold two separate quantities,
 * because provenance is on the BATCH. Grouping by product alone would merge
 * them and show each cooperative the other's goods.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Receiving\ShipmentStatus;

final class CooperativeInventoryRepository
{
    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?? \Db::getInstance();
    }

    /**
     * Physical stock this cooperative has at TWIZA, per product and per point.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  NO CLAMP. A negative balance is REPORTED, not hidden.         │
     * │                                                                │
     * │  `GREATEST(0, …)` here would turn a ledger integrity problem   │
     * │  into a tidy zero on the one screen somebody might have        │
     * │  noticed it on (§31).                                          │
     * └────────────────────────────────────────────────────────────────┘
     *
     * The tenant predicate is on the BATCH's provenance snapshot and is
     * applied in SQL, so no row for another cooperative is ever fetched.
     *
     * @return array<int,array<string,mixed>>
     */
    public function physicalByPoint(int $idCooperative, int $idLang): array
    {
        if ($idCooperative <= 0) {
            return [];
        }

        $rows = (array) $this->db->executeS(
            'SELECT b.`id_ts_cooperative_snapshot` AS `id_ts_cooperative`,
                    o.`id_ts_cooperative_product_offer`,
                    o.`id_product`, o.`id_product_attribute`,
                    pl.`name` AS `product_name`,
                    sp.`id_ts_sales_point`, sp.`code` AS `sales_point_code`,
                    SUM(m.`quantity_delta`) AS `physical_quantity`
               FROM `' . _DB_PREFIX_ . 'ts_stock_movement` m
               INNER JOIN `' . _DB_PREFIX_ . 'ts_stock_batch` b
                       ON b.`id_ts_stock_batch` = m.`id_ts_stock_batch`
               INNER JOIN `' . _DB_PREFIX_ . 'ts_storage_location` l
                       ON l.`id_ts_storage_location` = m.`id_ts_storage_location`
               INNER JOIN `' . _DB_PREFIX_ . 'ts_sales_point` sp
                       ON sp.`id_ts_sales_point` = l.`id_ts_sales_point`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                      ON o.`id_ts_cooperative_product_offer` = b.`id_ts_cooperative_product_offer`
               LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                      ON pl.`id_product` = o.`id_product`
                     AND pl.`id_lang` = ' . (int) $idLang . '
                     AND pl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
              WHERE b.`id_ts_cooperative_snapshot` = ' . (int) $idCooperative . '
              GROUP BY b.`id_ts_cooperative_snapshot`, o.`id_ts_cooperative_product_offer`,
                       o.`id_product`, o.`id_product_attribute`, pl.`name`,
                       sp.`id_ts_sales_point`, sp.`code`
              ORDER BY pl.`name` ASC, sp.`code` ASC');

        $out = [];

        foreach ($rows as $row) {
            $out[] = [
                'id_ts_cooperative_product_offer' => (int) $row['id_ts_cooperative_product_offer'],
                'id_product' => (int) $row['id_product'],
                'id_product_attribute' => (int) $row['id_product_attribute'],
                'product_name' => (string) $row['product_name'],
                'id_ts_sales_point' => (int) $row['id_ts_sales_point'],
                'sales_point_code' => (string) $row['sales_point_code'],

                /* Cast, never clamped. */
                'physical_quantity' => (int) $row['physical_quantity'],
            ];
        }

        return $out;
    }

    /**
     * What this cooperative has declared as sent and TWIZA has not received.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  IN TRANSIT IS NOT PHYSICAL, AND IS NEVER ADDED TO IT.         │
     * │                                                                │
     * │  It is read from the SHIPMENT documents, not from the ledger,  │
     * │  because goods nobody has counted have no ledger entry. A      │
     * │  dispatched shipment creates no stock at its destination —     │
     * │  the destination is where the goods are ADDRESSED, not where   │
     * │  they are (§8).                                                │
     * └────────────────────────────────────────────────────────────────┘
     *
     * Statuses that still owe goods only. A COMPLETED, CANCELLED or ARCHIVED
     * shipment owes nothing, and counting it would leave phantom units in
     * transit forever.
     *
     * @return array<int,array<string,mixed>>
     */
    public function inTransitByPoint(int $idCooperative, int $idLang): array
    {
        if ($idCooperative <= 0) {
            return [];
        }

        $open = [];

        foreach ([ShipmentStatus::DRAFT, ShipmentStatus::EXPECTED,
            ShipmentStatus::IN_TRANSIT, ShipmentStatus::ARRIVED,
            ShipmentStatus::RECEIVING, ShipmentStatus::PARTIALLY_RECEIVED] as $status) {
            $open[] = '\'' . pSQL($status) . '\'';
        }

        $rows = (array) $this->db->executeS(
            'SELECT o.`id_ts_cooperative_product_offer`, o.`id_product`,
                    o.`id_product_attribute`, pl.`name` AS `product_name`,
                    sp.`id_ts_sales_point`, sp.`code` AS `sales_point_code`,
                    SUM(i.`expected_quantity`) AS `declared_quantity`,
                    COUNT(DISTINCT s.`id_ts_stock_shipment`) AS `shipment_count`
               FROM `' . _DB_PREFIX_ . 'ts_stock_shipment` s
               INNER JOIN `' . _DB_PREFIX_ . 'ts_stock_shipment_item` i
                       ON i.`id_ts_stock_shipment` = s.`id_ts_stock_shipment`
               INNER JOIN `' . _DB_PREFIX_ . 'ts_sales_point` sp
                       ON sp.`id_ts_sales_point` = s.`id_ts_sales_point`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                      ON o.`id_ts_cooperative_product_offer` = i.`id_ts_cooperative_product_offer`
               LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                      ON pl.`id_product` = o.`id_product`
                     AND pl.`id_lang` = ' . (int) $idLang . '
                     AND pl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
              WHERE s.`id_ts_cooperative` = ' . (int) $idCooperative . '
                AND s.`status` IN (' . implode(', ', $open) . ')
              GROUP BY o.`id_ts_cooperative_product_offer`, o.`id_product`,
                       o.`id_product_attribute`, pl.`name`,
                       sp.`id_ts_sales_point`, sp.`code`
              ORDER BY pl.`name` ASC, sp.`code` ASC');

        $out = [];

        foreach ($rows as $row) {
            $out[] = [
                'id_ts_cooperative_product_offer' => (int) $row['id_ts_cooperative_product_offer'],
                'id_product' => (int) $row['id_product'],
                'id_product_attribute' => (int) $row['id_product_attribute'],
                'product_name' => (string) $row['product_name'],
                'id_ts_sales_point' => (int) $row['id_ts_sales_point'],
                'sales_point_code' => (string) $row['sales_point_code'],
                'declared_quantity' => (int) $row['declared_quantity'],
                'shipment_count' => (int) $row['shipment_count'],
            ];
        }

        return $out;
    }

    /**
     * What of this cooperative's stock is still gettable by the next customer.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  THE FORMULA IS NOT NEW, AND DELIBERATELY NOT REWRITTEN.       │
     * │                                                                │
     * │    free = SUM(quantity_delta) − SUM(allocated of HOLDING)      │
     * │                                                                │
     * │  It is P9's, expressed in `ReservationRepository::candidates()`│
     * │  per batch and location. This groups the same arithmetic for   │
     * │  one cooperative, and reuses `holdingCondition()` rather than  │
     * │  restating which reservation states hold — one place decides   │
     * │  that, or the two answers drift and nobody notices which is    │
     * │  wrong.                                                        │
     * │                                                                │
     * │  ALLOCATION IS NOT SUBTRACTED SEPARATELY. `ts_batch_allocation`│
     * │  IS the concrete decomposition of a reservation; subtracting   │
     * │  both would count every held unit twice.                       │
     * └────────────────────────────────────────────────────────────────┘
     *
     * The eligibility filter is the same one P9 applies — sellable location,
     * active point that stores stock, open unexpired batch — so a unit this
     * reports as free is a unit the reservation path would actually hand out.
     *
     * @return array<int,array<string,mixed>>
     */
    public function sellableByPoint(int $idCooperative, int $idLang, ?string $now = null): array
    {
        if ($idCooperative <= 0) {
            return [];
        }

        $now = $now ?? (new \Twiza\Solidarity\Domain\Availability\Clock())->now();

        $rows = (array) $this->db->executeS(
            'SELECT o.`id_ts_cooperative_product_offer`, o.`id_product`,
                    o.`id_product_attribute`, pl.`name` AS `product_name`,
                    sp.`id_ts_sales_point`, sp.`code` AS `sales_point_code`,
                    SUM(mv.`quantity_delta`) AS `physical`,
                    COALESCE(SUM(res.`reserved`), 0) AS `reserved`
               FROM `' . _DB_PREFIX_ . 'ts_stock_movement` mv
               INNER JOIN `' . _DB_PREFIX_ . 'ts_stock_batch` bt
                       ON bt.`id_ts_stock_batch` = mv.`id_ts_stock_batch`
               INNER JOIN `' . _DB_PREFIX_ . 'ts_storage_location` sl
                       ON sl.`id_ts_storage_location` = mv.`id_ts_storage_location`
               INNER JOIN `' . _DB_PREFIX_ . 'ts_sales_point` sp
                       ON sp.`id_ts_sales_point` = sl.`id_ts_sales_point`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                      ON o.`id_ts_cooperative_product_offer` = bt.`id_ts_cooperative_product_offer`
               LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                      ON pl.`id_product` = o.`id_product`
                     AND pl.`id_lang` = ' . (int) $idLang . '
                     AND pl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
               LEFT JOIN (
                    SELECT al.`id_ts_stock_batch`, al.`id_ts_storage_location`,
                           SUM(al.`allocated_quantity`) AS `reserved`
                      FROM `' . _DB_PREFIX_ . ReservationRepository::TABLE_ALLOCATION . '` al
                      INNER JOIN `' . _DB_PREFIX_ . ReservationRepository::TABLE_RESERVATION . '` r
                              ON r.`id_ts_stock_reservation` = al.`id_ts_stock_reservation`
                     WHERE ' . ReservationRepository::holdingCondition('r', $now) . '
                     GROUP BY al.`id_ts_stock_batch`, al.`id_ts_storage_location`
               ) res
                      ON res.`id_ts_stock_batch` = mv.`id_ts_stock_batch`
                     AND res.`id_ts_storage_location` = mv.`id_ts_storage_location`
              WHERE bt.`id_ts_cooperative_snapshot` = ' . (int) $idCooperative . '
                AND sl.`location_type` = \'sellable\'
                AND sl.`active` = 1
                AND sp.`status` = \'active\'
                AND sp.`active` = 1
                AND sp.`can_store_stock` = 1
                AND bt.`status` = \'open\'
                AND (bt.`expiry_date` IS NULL OR bt.`expiry_date` >= \'' . pSQL(substr($now, 0, 10)) . '\')
              GROUP BY o.`id_ts_cooperative_product_offer`, o.`id_product`,
                       o.`id_product_attribute`, pl.`name`,
                       sp.`id_ts_sales_point`, sp.`code`
              ORDER BY pl.`name` ASC, sp.`code` ASC');

        $out = [];

        foreach ($rows as $row) {
            $physical = (int) $row['physical'];
            $reserved = (int) $row['reserved'];

            $out[] = [
                'id_ts_cooperative_product_offer' => (int) $row['id_ts_cooperative_product_offer'],
                'id_product' => (int) $row['id_product'],
                'id_product_attribute' => (int) $row['id_product_attribute'],
                'product_name' => (string) $row['product_name'],
                'id_ts_sales_point' => (int) $row['id_ts_sales_point'],
                'sales_point_code' => (string) $row['sales_point_code'],

                /* Eligible physical — already excludes quarantine, closed and
                   expired batches, and non-sellable locations. It is therefore
                   NOT the same number as physicalByPoint()'s, on purpose. */
                'eligible_physical' => $physical,
                'actively_reserved' => $reserved,

                /* RAW keeps the sign. A cooperative whose stock is over-reserved
                   has a real problem, and rounding it to zero here would delete
                   the only number that says so. */
                'raw_sellable' => $physical - $reserved,

                /* PUBLIC is what a shop could offer. Floored, because a
                   customer cannot buy minus two. Both are kept because they
                   answer different questions (§9). */
                'public_sellable' => max(0, $physical - $reserved),
            ];
        }

        return $out;
    }
    /**
     * Physical stock AT one sales point, whoever supplied it.
     *
     * For an authorized operator (P17-D6). Provenance is shown because the
     * operator needs to know whose goods they are handling; nothing
     * commercial is — no price, no terms, no offer status (§13).
     *
     * @return array<int,array<string,mixed>>
     */
    public function physicalAtPoint(int $idSalesPoint, int $idLang): array
    {
        if ($idSalesPoint <= 0) {
            return [];
        }

        $rows = (array) $this->db->executeS(
            'SELECT b.`id_ts_cooperative_snapshot` AS `id_ts_cooperative`,
                    c.`code` AS `cooperative_code`,
                    o.`id_product`, o.`id_product_attribute`,
                    pl.`name` AS `product_name`,
                    l.`id_ts_storage_location`, l.`code` AS `location_code`,
                    SUM(m.`quantity_delta`) AS `physical_quantity`
               FROM `' . _DB_PREFIX_ . 'ts_stock_movement` m
               INNER JOIN `' . _DB_PREFIX_ . 'ts_stock_batch` b
                       ON b.`id_ts_stock_batch` = m.`id_ts_stock_batch`
               INNER JOIN `' . _DB_PREFIX_ . 'ts_storage_location` l
                       ON l.`id_ts_storage_location` = m.`id_ts_storage_location`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                      ON c.`id_ts_cooperative` = b.`id_ts_cooperative_snapshot`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                      ON o.`id_ts_cooperative_product_offer` = b.`id_ts_cooperative_product_offer`
               LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                      ON pl.`id_product` = o.`id_product`
                     AND pl.`id_lang` = ' . (int) $idLang . '
                     AND pl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
              WHERE l.`id_ts_sales_point` = ' . (int) $idSalesPoint . '
              GROUP BY b.`id_ts_cooperative_snapshot`, c.`code`, o.`id_product`,
                       o.`id_product_attribute`, pl.`name`,
                       l.`id_ts_storage_location`, l.`code`
              ORDER BY pl.`name` ASC, c.`code` ASC');

        $out = [];

        foreach ($rows as $row) {
            /* UNKNOWN IS NOT ZERO AND NOT "the current offer owner".
               A batch whose provenance snapshot no longer resolves to a
               cooperative row is reported as unknown, never reassigned to
               whoever owns the offer today (§32). */
            $id = (int) $row['id_ts_cooperative'];
            $code = (string) $row['cooperative_code'];

            $out[] = [
                'id_ts_cooperative' => $id,
                'cooperative_code' => $code === '' ? null : $code,
                'provenance_known' => $id > 0 && $code !== '',
                'id_product' => (int) $row['id_product'],
                'id_product_attribute' => (int) $row['id_product_attribute'],
                'product_name' => (string) $row['product_name'],
                'id_ts_storage_location' => (int) $row['id_ts_storage_location'],
                'location_code' => (string) $row['location_code'],
                'physical_quantity' => (int) $row['physical_quantity'],
            ];
        }

        return $out;
    }
}
