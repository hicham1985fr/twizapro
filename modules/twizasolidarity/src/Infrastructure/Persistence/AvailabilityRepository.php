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
use Twiza\Solidarity\Domain\Offer\OfferSupplyEligibility;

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
     * The columns of a factual row — the input `AvailabilityEligibilityPolicy`
     * classifies.
     *
     * Defined ONCE, and used by every query that feeds the policy. When the
     * detailed query and the summary query each wrote their own SELECT list,
     * the summary's list was shorter, and the missing columns became missing
     * rules: it counted stock whose product snapshot no longer resolved,
     * because it never selected `product_found` to check (ADR-098).
     *
     * The policy names what it needs in `requiredFields()`; a test asserts this
     * list satisfies it, so a column removed here fails loudly rather than
     * silently disabling a rule.
     */
    private static function factualColumns(): string
    {
        return 'mv.`id_ts_stock_batch`,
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
                    pa.`id_product` AS `combination_product`';
    }

    /**
     * The joins those columns come from.
     *
     * The catalogue joins are LEFT on purpose: a batch whose product was
     * deleted must still appear, with `product_found` null, so the policy can
     * exclude it explicitly. An INNER join would make the stock vanish from
     * the report instead — the physical total would silently shrink, and the
     * defect would be invisible exactly when it mattered.
     */
    private static function factualJoins(): string
    {
        return 'INNER JOIN `' . _DB_PREFIX_ . StockRepository::TABLE_BATCH . '` bt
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
                    ON pa.`id_product_attribute` = bt.`id_product_attribute_snapshot`';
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

        $sql = 'SELECT ' . self::factualColumns() . '
                FROM `' . _DB_PREFIX_ . StockRepository::TABLE_MOVEMENT . '` mv
                ' . self::factualJoins() . '
                WHERE ' . implode(' AND ', $where) . '
                GROUP BY bt.`id_ts_stock_batch`, sl.`id_ts_storage_location`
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

        /* SCOPING only. The eligibility conditions that used to live here —
           offer active/approved/eligible, cooperative active/approved/verified
           — moved into `OfferSupplyEligibility`, which also checks the one
           this query never had: whether the catalogue product is still active
           (ADR-208).

           They were correct as far as they went, and that was the problem:
           four readers each carried their own copy, three of them without
           `product.active`, and nothing made them agree. SQL now fetches
           facts; the policy decides. */
        $where = [
            'o.`id_product` = ' . $query->idProduct(),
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

        /* Every column `OfferSupplyEligibility::requiredFields()` names, under
           exactly those names, plus what the caller renders. A LEFT JOIN to
           `product`, so a missing product arrives as NULL and is refused as
           `product_missing` rather than vanishing from the result set with no
           explanation. */
        $sql = 'SELECT o.`id_ts_cooperative_product_offer`, o.`code`, o.`id_ts_cooperative`,
                       o.`id_product`, o.`id_product_attribute`, o.`default_supply_mode`,
                       o.`preparation_days_min`, o.`preparation_days_max`,
                       o.`production_capacity_quantity`, o.`production_capacity_period`,
                       c.`legal_name` AS `cooperative_name`,
                       c.`id_ts_geo_region` AS `origin_region_id`,
                       c.`id_ts_geo_city` AS `origin_city_id`,
                       o.`active` AS `offer_active`,
                       o.`status` AS `offer_status`,
                       o.`eligibility_status` AS `offer_eligibility_status`,
                       c.`active` AS `cooperative_active`,
                       c.`status` AS `cooperative_status`,
                       c.`verification_status` AS `cooperative_verification_status`,
                       p.`id_product` AS `product_found`,
                       p.`active` AS `product_active`
                FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                INNER JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                    ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
                LEFT JOIN `' . _DB_PREFIX_ . 'product` p
                    ON p.`id_product` = o.`id_product`
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY o.`id_product_attribute` DESC, o.`code` ASC';

        ++$this->queryCount;
        $rows = $this->db->executeS($sql);

        return OfferSupplyEligibility::filter(is_array($rows) ? $rows : []);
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
    /**
     * Factual rows for EVERY product the ledger holds, with no id list.
     *
     * Added in P15 so the coexistence comparison can reach the same policy the
     * rest of the module reaches. P14 wrote its own SQL instead, deciding
     * sellability from four columns where the policy decides it from thirteen
     * — and a sales point that was deactivated, suspended or stripped of its
     * storage capability was still counted sellable by that query. It was
     * about to be published (ADR-189).
     *
     * EXACTLY the columns `balances()` returns, from EXACTLY the same joins,
     * because the same policy classifies all of them. A reduced row here is
     * how the summary came to ignore the snapshot rules in P7A (ADR-098), and
     * how the parity figure came to ignore the sales point in P14.
     *
     * @return array<int, array<string, mixed>>
     */
    public function allTrackedBalances(int $idSalesPoint = 0): array
    {
        $where = ['1'];

        if ($idSalesPoint > 0) {
            $where[] = 'sl.`id_ts_sales_point` = ' . (int) $idSalesPoint;
        }

        $sql = 'SELECT ' . self::factualColumns() . '
                FROM `' . _DB_PREFIX_ . StockRepository::TABLE_MOVEMENT . '` mv
                ' . self::factualJoins() . '
                WHERE ' . implode(' AND ', $where) . '
                GROUP BY bt.`id_ts_stock_batch`, sl.`id_ts_storage_location`
                HAVING SUM(mv.`quantity_delta`) <> 0
                ORDER BY bt.`id_product_snapshot` ASC, bt.`id_product_attribute_snapshot` ASC';

        ++$this->queryCount;
        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }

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

        /* EXACTLY the columns balances() returns, because the same policy
           classifies both. A reduced row here is how the summary came to
           ignore the snapshot rules in P7A (ADR-098). */
        $sql = 'SELECT ' . self::factualColumns() . '
                FROM `' . _DB_PREFIX_ . StockRepository::TABLE_MOVEMENT . '` mv
                ' . self::factualJoins() . '
                WHERE ' . implode(' AND ', $where) . '
                GROUP BY bt.`id_ts_stock_batch`, sl.`id_ts_storage_location`
                HAVING SUM(mv.`quantity_delta`) <> 0
                ORDER BY bt.`id_product_snapshot` ASC, bt.`id_product_attribute_snapshot` ASC';

        ++$this->queryCount;
        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }

    /**
     * Factual rows for the per-sales-point summary.
     *
     * ONE query, and NO arithmetic. This method used to compute `sellable`
     * itself, in a SQL `CASE WHEN` ending `bt.expiry_date >= CURDATE()`. That
     * one function call was a whole second policy: it read the database
     * server's calendar instead of the instant the request chose, so with the
     * clock frozen at 2026-07-01 the detailed answer counted 13 units sellable
     * and this one counted 0 (ADR-100).
     *
     * SQL now returns facts. PHP decides. The rows come back in the same shape
     * every other read returns, and the application service totals them
     * through the policy like everything else.
     *
     * @return array<int, array<string, mixed>>
     */
    public function salesPointRows(int $idProduct = 0): array
    {
        $where = ['1'];

        if ($idProduct > 0) {
            $where[] = 'bt.`id_product_snapshot` = ' . (int) $idProduct;
        }

        $sql = 'SELECT ' . self::factualColumns() . '
                FROM `' . _DB_PREFIX_ . StockRepository::TABLE_MOVEMENT . '` mv
                ' . self::factualJoins() . '
                WHERE ' . implode(' AND ', $where) . '
                GROUP BY bt.`id_ts_stock_batch`, sl.`id_ts_storage_location`
                HAVING SUM(mv.`quantity_delta`) <> 0
                ORDER BY sp.`code` ASC, sl.`code` ASC';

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
