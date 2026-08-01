<?php
/**
 * TWIZA Solidarity — the reads behind the availability service.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SELECT ONLY, AND GROUPED.                                              │
 * │                                                                         │
 * │  There is no availability table to write to, and there never will be —  │
 * │  the ledger is the only truth about quantity (ADR-086).                 │
 * │                                                                         │
 * │  One query returns every batch/location row for the whole question, so  │
 * │  a hundred batches cost one round trip rather than a hundred. A query   │
 * │  per batch would be the classic N+1, and a test counts the queries      │
 * │  rather than trusting this comment (ADR-095).                           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Every row carries what the policy needs to judge it: the balance, the
 * location, its type and activity, the sales point and its capabilities, the
 * batch and its status and expiry, the offer and the cooperative. Nothing is
 * fetched again afterwards.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Availability\AvailabilityQuery;
use Twiza\Solidarity\Domain\Offer\OfferEligibility;
use Twiza\Solidarity\Domain\Offer\OfferStatus;

final class AvailabilityRepository
{
    /** @var \Db */
    private $db;

    /** @var int how many queries this instance has run — for the N+1 budget */
    private $queryCount = 0;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance(_PS_USE_SQL_SLAVE_);
    }

    public function queryCount(): int
    {
        return $this->queryCount;
    }

    public function resetQueryCount(): void
    {
        $this->queryCount = 0;
    }

    /**
     * Every batch/location pair holding stock for this query, with its context.
     *
     * ONE query. The balance is `SUM(quantity_delta)` grouped by batch and
     * location — the ledger, as always, with no stored quantity anywhere.
     *
     * `HAVING SUM(...) <> 0` keeps rows that net to zero out of the result,
     * but keeps NEGATIVE ones in: a negative balance is a defect the report
     * must be able to show, not one it should hide by filtering.
     *
     * @return array<int, array<string, mixed>>
     */
    public function balances(AvailabilityQuery $query, int $idLang = 0): array
    {
        if (!$query->isValid()) {
            return [];
        }

        $where = ['bt.`id_product_snapshot` = ' . $query->idProduct()];

        /* Combination specificity (P4 rule 4/5): a question about the whole
           product does NOT sweep up combination-specific batches, and a
           question about one combination does not see another's (ADR-096). */
        $where[] = 'bt.`id_product_attribute_snapshot` = ' . $query->idProductAttribute();

        if ($query->availabilitySalesPointId() > 0) {
            /* WHERE the goods are. Never confused with where they came from. */
            $where[] = 'sl.`id_ts_sales_point` = ' . $query->availabilitySalesPointId();
        }

        if ($query->idCooperative() > 0) {
            /* WHERE the goods came from. */
            $where[] = 'bt.`id_ts_cooperative_snapshot` = ' . $query->idCooperative();
        }

        if ($query->originRegionId() > 0) {
            $where[] = 'c.`id_ts_geo_region` = ' . $query->originRegionId();
        }

        if ($query->originCityId() > 0) {
            $where[] = 'c.`id_ts_geo_city` = ' . $query->originCityId();
        }

        $sql = 'SELECT
                    mv.`id_ts_stock_batch`,
                    mv.`id_ts_storage_location`,
                    SUM(mv.`quantity_delta`) AS `balance`,
                    bt.`code` AS `batch_code`,
                    bt.`status` AS `batch_status`,
                    bt.`expiry_date`,
                    bt.`id_ts_cooperative_product_offer`,
                    bt.`id_ts_cooperative_snapshot`,
                    bt.`id_product_snapshot`,
                    bt.`id_product_attribute_snapshot`,
                    bt.`supply_mode_snapshot`,
                    sl.`code` AS `location_code`,
                    sl.`location_type`,
                    sl.`active` AS `location_active`,
                    sl.`id_ts_sales_point`,
                    sp.`code` AS `point_code`,
                    sp.`status` AS `point_status`,
                    sp.`active` AS `point_active`,
                    sp.`can_store_stock`,
                    c.`legal_name` AS `cooperative_name`,
                    c.`id_ts_geo_region` AS `origin_region_id`,
                    c.`id_ts_geo_city` AS `origin_city_id`,
                    p.`id_product` AS `product_found`,
                    pa.`id_product_attribute` AS `combination_found`,
                    pa.`id_product` AS `combination_product`
                FROM `' . _DB_PREFIX_ . StockRepository::TABLE_MOVEMENT . '` mv
                INNER JOIN `' . _DB_PREFIX_ . StockRepository::TABLE_BATCH . '` bt
                    ON bt.`id_ts_stock_batch` = mv.`id_ts_stock_batch`
                INNER JOIN `' . _DB_PREFIX_ . 'ts_storage_location` sl
                    ON sl.`id_ts_storage_location` = mv.`id_ts_storage_location`
                INNER JOIN `' . _DB_PREFIX_ . 'ts_sales_point` sp
                    ON sp.`id_ts_sales_point` = sl.`id_ts_sales_point`
                LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                    ON c.`id_ts_cooperative` = bt.`id_ts_cooperative_snapshot`
                LEFT JOIN `' . _DB_PREFIX_ . 'product` p
                    ON p.`id_product` = bt.`id_product_snapshot`
                LEFT JOIN `' . _DB_PREFIX_ . 'product_attribute` pa
                    ON pa.`id_product_attribute` = bt.`id_product_attribute_snapshot`
                WHERE ' . implode(' AND ', $where) . '
                GROUP BY mv.`id_ts_stock_batch`, mv.`id_ts_storage_location`
                HAVING SUM(mv.`quantity_delta`) <> 0
                ORDER BY sp.`code` ASC, sl.`code` ASC, bt.`code` ASC';

        ++$this->queryCount;
        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }

    /**
     * Offers that could supply this product, whether or not stock exists.
     *
     * ONE query. Eligibility is the P4 vocabulary, unchanged: the offer must
     * be active, approved and eligible, and its cooperative approved, verified
     * and active. An offer under an ineligible cooperative is not an option,
     * however good the offer looks.
     *
     * @return array<int, array<string, mixed>>
     */
    public function supplyOffers(AvailabilityQuery $query): array
    {
        if (!$query->isValid()) {
            return [];
        }

        $where = [
            'o.`id_product` = ' . $query->idProduct(),
            'o.`active` = 1',
            'o.`status` = \'' . pSQL(OfferStatus::APPROVED) . '\'',
            'o.`eligibility_status` = \'' . pSQL(OfferEligibility::ELIGIBLE) . '\'',
            'c.`active` = 1',
            'c.`status` = \'approved\'',
            'c.`verification_status` = \'verified\'',
        ];

        /* P4 specificity: a combination question is served by an offer for
           that combination, or by the product-level offer. A product question
           is served only by the product-level offer (ADR-096). */
        if ($query->isCombinationSpecific()) {
            $where[] = '(o.`id_product_attribute` = ' . $query->idProductAttribute()
                . ' OR o.`id_product_attribute` = 0)';
        } else {
            $where[] = 'o.`id_product_attribute` = 0';
        }

        if ($query->idCooperative() > 0) {
            $where[] = 'o.`id_ts_cooperative` = ' . $query->idCooperative();
        }

        if ($query->originRegionId() > 0) {
            $where[] = 'c.`id_ts_geo_region` = ' . $query->originRegionId();
        }

        if ($query->originCityId() > 0) {
            $where[] = 'c.`id_ts_geo_city` = ' . $query->originCityId();
        }

        $sql = 'SELECT o.`id_ts_cooperative_product_offer`, o.`code`, o.`id_ts_cooperative`,
                       o.`id_product`, o.`id_product_attribute`, o.`default_supply_mode`,
                       o.`preparation_days_min`, o.`preparation_days_max`,
                       o.`production_capacity_quantity`, o.`production_capacity_period`,
                       c.`legal_name` AS `cooperative_name`,
                       c.`id_ts_geo_region` AS `origin_region_id`,
                       c.`id_ts_geo_city` AS `origin_city_id`
                FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                INNER JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                    ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY o.`id_product_attribute` DESC, o.`code` ASC';

        ++$this->queryCount;
        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }

    /**
     * Balances for MANY products at once, for the administration list.
     *
     * Still one query, whatever the number of products — the whole reason this
     * method exists rather than looping over `balances()`.
     *
     * @param int[] $productIds
     *
     * @return array<int, array<string, mixed>>
     */
    public function balancesForProducts(array $productIds, int $idSalesPoint = 0): array
    {
        $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds))));

        if ($productIds === []) {
            return [];
        }

        $where = ['bt.`id_product_snapshot` IN (' . implode(',', $productIds) . ')'];

        if ($idSalesPoint > 0) {
            $where[] = 'sl.`id_ts_sales_point` = ' . (int) $idSalesPoint;
        }

        $sql = 'SELECT bt.`id_product_snapshot`, bt.`id_product_attribute_snapshot`,
                       bt.`status` AS `batch_status`, bt.`expiry_date`,
                       sl.`location_type`, sl.`active` AS `location_active`,
                       sp.`status` AS `point_status`, sp.`can_store_stock`,
                       SUM(mv.`quantity_delta`) AS `balance`
                FROM `' . _DB_PREFIX_ . StockRepository::TABLE_MOVEMENT . '` mv
                INNER JOIN `' . _DB_PREFIX_ . StockRepository::TABLE_BATCH . '` bt
                    ON bt.`id_ts_stock_batch` = mv.`id_ts_stock_batch`
                INNER JOIN `' . _DB_PREFIX_ . 'ts_storage_location` sl
                    ON sl.`id_ts_storage_location` = mv.`id_ts_storage_location`
                INNER JOIN `' . _DB_PREFIX_ . 'ts_sales_point` sp
                    ON sp.`id_ts_sales_point` = sl.`id_ts_sales_point`
                WHERE ' . implode(' AND ', $where) . '
                GROUP BY bt.`id_product_snapshot`, bt.`id_product_attribute_snapshot`,
                         bt.`id_ts_stock_batch`, sl.`id_ts_storage_location`
                HAVING SUM(mv.`quantity_delta`) <> 0';

        ++$this->queryCount;
        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }

    /**
     * Physical and sellable totals per sales point, for a summary screen.
     *
     * ONE query. The sellable arithmetic is expressed in SQL from the same
     * policy the service applies in PHP; a diagnostic reconciles the two.
     *
     * @return array<int, array<string, mixed>>
     */
    public function salesPointSummary(int $idProduct = 0): array
    {
        $where = ['1'];

        if ($idProduct > 0) {
            $where[] = 'bt.`id_product_snapshot` = ' . (int) $idProduct;
        }

        $sellable = 'CASE WHEN sl.`location_type` = \'sellable\'
                           AND sl.`active` = 1
                           AND sp.`status` = \'active\'
                           AND sp.`can_store_stock` = 1
                           AND bt.`status` = \'open\'
                           AND (bt.`expiry_date` IS NULL OR bt.`expiry_date` >= CURDATE())
                          THEN mv.`quantity_delta` ELSE 0 END';

        $sql = 'SELECT sp.`id_ts_sales_point`, sp.`code` AS `point_code`,
                       SUM(mv.`quantity_delta`) AS `physical`,
                       SUM(' . $sellable . ') AS `sellable`
                FROM `' . _DB_PREFIX_ . StockRepository::TABLE_MOVEMENT . '` mv
                INNER JOIN `' . _DB_PREFIX_ . StockRepository::TABLE_BATCH . '` bt
                    ON bt.`id_ts_stock_batch` = mv.`id_ts_stock_batch`
                INNER JOIN `' . _DB_PREFIX_ . 'ts_storage_location` sl
                    ON sl.`id_ts_storage_location` = mv.`id_ts_storage_location`
                INNER JOIN `' . _DB_PREFIX_ . 'ts_sales_point` sp
                    ON sp.`id_ts_sales_point` = sl.`id_ts_sales_point`
                WHERE ' . implode(' AND ', $where) . '
                GROUP BY sp.`id_ts_sales_point`
                HAVING SUM(mv.`quantity_delta`) <> 0
                ORDER BY sp.`code` ASC';

        ++$this->queryCount;
        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }

    /** Does this product still exist in the catalogue? */
    public function productExists(int $idProduct): bool
    {
        if ($idProduct <= 0) {
            return false;
        }

        ++$this->queryCount;

        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'product` WHERE `id_product` = ' . (int) $idProduct
        ) > 0;
    }

    /** Does this combination exist, and belong to that product? */
    public function combinationBelongsTo(int $idProductAttribute, int $idProduct): bool
    {
        if ($idProductAttribute <= 0) {
            /* The sentinel means "the whole product", which is always sound. */
            return true;
        }

        ++$this->queryCount;

        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'product_attribute`
             WHERE `id_product_attribute` = ' . (int) $idProductAttribute . '
               AND `id_product` = ' . (int) $idProduct
        ) > 0;
    }
}
