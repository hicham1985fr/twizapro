<?php
/**
 * TWIZA Solidarity — what the counter screen needs to read, and nothing else.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS DOES NOT DECIDE WHAT IS SELLABLE.                                │
 * │                                                                        │
 * │  `AvailabilityService::sellableTotals()` already answers that, against │
 * │  one evaluation instant, through the eligibility policy, with          │
 * │  quarantined and expired stock excluded. Writing a second SQL          │
 * │  definition of « sellable » for a screen is how two numbers for the    │
 * │  same word end up on two pages.                                        │
 * │                                                                        │
 * │  So this supplies LABELS for ids the availability service has already  │
 * │  classified, and reads back sales that already happened.               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Fulfillment\FulfillmentType;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentStatus;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PosRepository
{
    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * Names, references and prices for product/combination pairs.
     *
     * One query for the whole shelf, not one per line: a counter screen is
     * opened all day and a per-row lookup would be a query storm on the one
     * page that has to feel instant.
     *
     * NO PRICE. The first version of this method called
     * `Product::getPriceStatic()` to put a price on the counter screen, and
     * the module's own boundary check refused it: this module computes no
     * customer price and no tax, and reading the catalogue price is the first
     * step towards recomputing it (SSP boundaries; the guard has now caught
     * this nine times).
     *
     * The cashier is not left guessing. PrestaShop prices the cart, and the
     * order created by the sale carries the amount — which the history table
     * on the same screen reads back from `orders.total_paid`, a recorded fact
     * rather than a computation of ours.
     *
     * @param array<int, array{id_product:int, id_product_attribute:int}> $pairs
     *
     * @return array<string, array{name:string, reference:string, active:int,
     *                             combination:string}>
     */
    public function labels(array $pairs, int $idLang): array
    {
        if ($pairs === []) {
            return [];
        }

        $productIds = [];

        foreach ($pairs as $pair) {
            $productIds[(int) $pair['id_product']] = true;
        }

        $rows = $this->db->executeS(
            'SELECT p.`id_product`, p.`reference`, p.`active`, pl.`name`
               FROM `' . _DB_PREFIX_ . 'product` p
               LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                 ON pl.`id_product` = p.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
              WHERE p.`id_product` IN (' . implode(',', array_map('intval', array_keys($productIds))) . ')'
        );

        $byProduct = [];

        foreach ((array) $rows as $row) {
            $byProduct[(int) $row['id_product']] = $row;
        }

        $out = [];

        foreach ($pairs as $pair) {
            $idProduct = (int) $pair['id_product'];
            $idAttribute = (int) $pair['id_product_attribute'];
            $key = $idProduct . ':' . $idAttribute;
            $row = $byProduct[$idProduct] ?? null;

            $out[$key] = [
                /* A product that is gone leaves its stock behind. The ledger
                   snapshots the id, so the shelf can still hold units of
                   something the catalogue no longer has — say so rather than
                   print an empty cell. */
                'name' => $row === null
                    ? '#' . $idProduct . ' — not in the catalogue'
                    : (string) ($row['name'] ?? ('#' . $idProduct)),
                'reference' => $row === null ? '' : (string) $row['reference'],
                'active' => $row === null ? 0 : (int) $row['active'],
                'combination' => $idAttribute > 0 ? $this->combinationName($idAttribute, $idLang) : '',
            ];
        }

        return $out;
    }

    /**
     * The group each product belongs to, as the catalogue itself says.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  THE DEEPEST CATEGORY, NOT THE DEFAULT ONE.                        │
     * │                                                                    │
     * │  `id_category_default` on this shop points four of the fifteen     │
     * │  showroom products at « السوق » — the root, which is to say « no   │
     * │  category at all ». The deepest real category is what a person     │
     * │  would call the group: فن المعادن for the copper, فن المغرب for    │
     * │  the rest.                                                         │
     * │                                                                    │
     * │  THE RESULT IS THIN, AND THE SCREEN SHOWS IT THIN. Ten of the      │
     * │  fifteen land in one group that mixes jellabas with cosmetics.     │
     * │  That is the catalogue's own state; inventing a better taxonomy    │
     * │  here would hide it from the person best placed to fix it.         │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * The root and the home category are excluded by depth, not by id: a shop
     * that renumbered them would otherwise start grouping everything under
     * « the shop ».
     *
     * @param array<int, int> $productIds
     *
     * @return array<int, array{id:int, name:string}>
     */
    public function groupsFor(array $productIds, int $idLang): array
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));

        if ($productIds === []) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT cp.`id_product`, c.`id_category`, c.`level_depth`, cl.`name`
               FROM `' . _DB_PREFIX_ . 'category_product` cp
               INNER JOIN `' . _DB_PREFIX_ . 'category` c ON c.`id_category` = cp.`id_category`
               LEFT JOIN `' . _DB_PREFIX_ . 'category_lang` cl
                 ON cl.`id_category` = c.`id_category` AND cl.`id_lang` = ' . (int) $idLang . '
              WHERE cp.`id_product` IN (' . implode(',', $productIds) . ')
                AND c.`level_depth` >= 2
              ORDER BY cp.`id_product`, c.`level_depth` DESC, c.`id_category`'
        );

        $out = [];

        foreach ((array) $rows as $row) {
            $idProduct = (int) $row['id_product'];

            /* The first row per product wins: the ORDER BY has already put the
               deepest first, and a tie is broken by the lower id so the same
               shelf groups the same way every time it is opened. */
            if (isset($out[$idProduct])) {
                continue;
            }

            $out[$idProduct] = [
                'id' => (int) $row['id_category'],
                'name' => (string) ($row['name'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * Which cooperatives' goods are on this shelf, per article.
     *
     * A showroom visitor's first question is « who made this? », and the
     * ledger has always known: every batch carries `id_ts_cooperative_snapshot`.
     * Two cooperatives can supply the same article — product 1253 on this shop
     * is stocked by both the pilot cooperative and Soufiane Bronze — so the
     * answer is a list, not a name.
     *
     * Only batches with units left are counted. A cooperative whose stock has
     * all been sold is not standing behind what is on the shelf now.
     *
     * @return array<string, array<int, string>> "product:combination" => names
     */
    public function suppliersFor(int $idSalesPoint): array
    {
        $rows = $this->db->executeS(
            'SELECT b.`id_product_snapshot`, b.`id_product_attribute_snapshot`,
                    c.`legal_name`, c.`partner_kind`,
                    COALESCE(SUM(m.`quantity_delta`), 0) AS `balance`
               FROM `' . _DB_PREFIX_ . 'ts_stock_batch` b
               INNER JOIN `' . _DB_PREFIX_ . 'ts_stock_movement` m
                 ON m.`id_ts_stock_batch` = b.`id_ts_stock_batch`
               INNER JOIN `' . _DB_PREFIX_ . 'ts_storage_location` sl
                 ON sl.`id_ts_storage_location` = m.`id_ts_storage_location`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                 ON c.`id_ts_cooperative` = b.`id_ts_cooperative_snapshot`
              WHERE sl.`id_ts_sales_point` = ' . (int) $idSalesPoint . '
              GROUP BY b.`id_ts_stock_batch`, b.`id_product_snapshot`,
                       b.`id_product_attribute_snapshot`, c.`legal_name`, c.`partner_kind`
             HAVING `balance` > 0'
        );

        $out = [];

        foreach ((array) $rows as $row) {
            $key = (int) $row['id_product_snapshot'] . ':' . (int) $row['id_product_attribute_snapshot'];
            $name = trim((string) ($row['legal_name'] ?? ''));

            if ($name === '') {
                continue;
            }

            if (!isset($out[$key]) || !in_array($name, $out[$key], true)) {
                $out[$key][] = $name;
            }
        }

        return $out;
    }
    /** The attribute names of one combination, joined for display. */
    private function combinationName(int $idProductAttribute, int $idLang): string
    {
        $rows = $this->db->executeS(
            'SELECT al.`name`
               FROM `' . _DB_PREFIX_ . 'product_attribute_combination` pac
               INNER JOIN `' . _DB_PREFIX_ . 'attribute_lang` al
                 ON al.`id_attribute` = pac.`id_attribute` AND al.`id_lang` = ' . (int) $idLang . '
              WHERE pac.`id_product_attribute` = ' . (int) $idProductAttribute
        );

        $names = [];

        foreach ((array) $rows as $row) {
            $names[] = (string) $row['name'];
        }

        return implode(' / ', $names);
    }

    /**
     * What this showroom's REGION makes, that is not on its shelves.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  A SHOWROOM IS NOT ONLY ITS STOCKROOM.                             │
     * │                                                                    │
     * │  « معرض » means a place that SHOWS. What stands on the shelf can   │
     * │  be carried out today; what the region's cooperatives make is the  │
     * │  reason somebody walked in. The two are different promises and     │
     * │  are never mixed into one list.                                    │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * APPROVED OFFERS ONLY, and on cooperatives that are themselves approved
     * and active. A draft offer is a cooperative's unpublished price — showing
     * it to a visitor publishes it, and nobody agreed to that.
     *
     * WHAT IS EXCLUDED, AND WHY BY PRODUCT
     *
     * Anything already on the shelf. The exclusion is by product rather than
     * by product-and-combination on purpose: an article whose 250 ml bottle is
     * in stock does not belong in « what you could order » because of its 1 L
     * one. A visitor reads the object, not the SKU.
     *
     * THE REGION IS THE SALES POINT'S OWN. A showroom shows its own territory;
     * a kiosk that listed the whole country would be a website with a keyboard.
     *
     * @param array<int, int> $onShelfProductIds
     *
     * @return array<int, array<string, mixed>>
     */
    public function regionCatalogue(
        int $idSalesPoint,
        int $idLang,
        array $onShelfProductIds = [],
        int $limit = 60
    ): array {
        $region = $this->regionOf($idSalesPoint);

        if ($region < 1) {
            return [];
        }

        return $this->catalogue($region, $idLang, $onShelfProductIds, $limit);
    }

    /**
     * Which region a showroom stands in.
     *
     * Public because the terminal needs it to say « another region » on a
     * national tile, and a controller may hold no SQL — the rule that
     * caught the first draft of this, correctly.
     */
    public function regionOf(int $idSalesPoint): int
    {
        if ($idSalesPoint < 1) {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT `id_ts_geo_region` FROM `' . _DB_PREFIX_ . 'ts_sales_point`
              WHERE `id_ts_sales_point` = ' . (int) $idSalesPoint
        );
    }

    /**
     * What the WHOLE COUNTRY makes, that this shelf does not hold.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  A SHOWROOM IN A REGION THAT MAKES NOTHING IS NOT A DEAD END.  │
     * │                                                                │
     * │  Measured 2026-09-18: every approved offer on this shop comes  │
     * │  from region 7. Casablanca's own region has NONE, so its        │
     * │  regional grid is empty and its national grid holds all 35 —   │
     * │  which is exactly the case the national scope exists for.      │
     * └────────────────────────────────────────────────────────────────┘
     *
     * Same shape as `regionCatalogue()`, same exclusions, no region filter.
     *
     * @param array<int, int> $onShelfProductIds
     *
     * @return array<int, array<string, mixed>>
     */
    public function nationalCatalogue(
        int $idLang,
        array $onShelfProductIds = [],
        int $limit = 60
    ): array {
        return $this->catalogue(null, $idLang, $onShelfProductIds, $limit);
    }

    /**
     * The one query both scopes ask, with or without a region.
     *
     * Written once because the two differ in a single WHERE clause, and two
     * copies of an approval filter is two chances to publish an offer a
     * cooperative has not had approved.
     *
     * @param array<int, int> $onShelfProductIds
     *
     * @return array<int, array<string, mixed>>
     */
    private function catalogue(
        ?int $region,
        int $idLang,
        array $onShelfProductIds,
        int $limit
    ): array {
        $excluded = array_values(array_unique(array_map('intval', $onShelfProductIds)));
        $notOnShelf = $excluded === []
            ? ''
            : ' AND o.`id_product` NOT IN (' . implode(',', $excluded) . ')';

        $inRegion = $region === null
            ? ''
            : ' AND c.`id_ts_geo_region` = ' . (int) $region;

        $rows = $this->db->executeS(
            'SELECT o.`id_product`, c.`id_ts_cooperative`, c.`legal_name`, c.`partner_kind`,
                    c.`id_ts_geo_region`,
                    pl.`name` AS `product_name`, pl.`link_rewrite`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
               INNER JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                 ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
               INNER JOIN `' . _DB_PREFIX_ . 'product` pr ON pr.`id_product` = o.`id_product`
               LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                 ON pl.`id_product` = o.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
              WHERE c.`active` = 1' . \Twiza\Solidarity\Domain\Cooperative\PublicVisibility::notDemoSql('c') . ' AND c.`status` = \'approved\'
                AND o.`status` = \'approved\' AND o.`active` = 1
                AND pr.`active` = 1' . $inRegion . $notOnShelf . '
              GROUP BY o.`id_product`, c.`id_ts_cooperative`
              ORDER BY c.`legal_name`, pl.`name`
              LIMIT ' . max(1, min(200, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * The cover image of many products, in ONE read.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  THE KIOSK ASKS ONCE PER PRODUCT. A TERMINAL CANNOT.           │
     * │                                                                │
     * │  `kiosk.php::imageUrl()` calls `Product::getCover()` and then  │
     * │  reads `link_rewrite` — two queries per card. That is fine for │
     * │  a visitor browsing a handful and wrong for a grid a cashier   │
     * │  scrolls: sixty cards would be a hundred and twenty queries    │
     * │  before the first tile appeared.                               │
     * └────────────────────────────────────────────────────────────────┘
     *
     * Returns `[id_product => ['id_image' => int, 'rewrite' => string]]`,
     * and the CALLER builds the URL — `Link::getImageLink()` needs a context
     * this repository does not have and must not acquire.
     *
     * @param array<int, int> $productIds
     *
     * @return array<int, array{id_image: int, rewrite: string}>
     */
    public function coverImagesFor(array $productIds, int $idLang): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds))));

        if ($ids === [] || $idLang < 1) {
            return [];
        }

        /* `image_shop.cover` is the authority, not `image.cover`: a product
           may carry a different cover per shop, and reading the wrong one
           would put another shop's photograph on this counter's tile. */
        $rows = $this->db->executeS(
            'SELECT i.`id_product`, i.`id_image`, pl.`link_rewrite`
               FROM `' . _DB_PREFIX_ . 'image` i
               JOIN `' . _DB_PREFIX_ . 'image_shop` ish
                 ON ish.`id_image` = i.`id_image` AND ish.`cover` = 1
               JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                 ON pl.`id_product` = i.`id_product`
                AND pl.`id_lang` = ' . $idLang . '
                AND pl.`id_shop` = ish.`id_shop`
              WHERE i.`id_product` IN (' . implode(',', $ids) . ')'
        );

        $byProduct = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $byProduct[(int) $row['id_product']] = [
                'id_image' => (int) $row['id_image'],
                'rewrite' => (string) $row['link_rewrite'],
            ];
        }

        return $byProduct;
    }

    /**
     * Counter sales already made at one point, newest first.
     *
     * Identified by what they ARE — an `immediate_store` fulfilment whose
     * order context was opened on the `pos_counter` channel — and not by a
     * flag somebody would have had to remember to set.
     *
     * @return array<int, array<string, mixed>>
     */
    public function recentSales(int $idSalesPoint, int $limit = 20): array
    {
        $rows = $this->db->executeS(
            'SELECT f.`id_ts_order_fulfillment`, f.`code`, f.`id_order`, f.`fulfillment_status`,
                    f.`completed_at`, f.`created_at`, f.`created_by_actor_id`,
                    oc.`sales_channel`, o.`total_paid` AS `order_total`, o.`reference` AS `order_reference`,
                    e.`firstname` AS `employee_firstname`, e.`lastname` AS `employee_lastname`
               FROM `' . _DB_PREFIX_ . 'ts_order_fulfillment` f
               INNER JOIN `' . _DB_PREFIX_ . 'ts_order_context` oc
                 ON oc.`id_ts_order_context` = f.`id_ts_order_context`
               LEFT JOIN `' . _DB_PREFIX_ . 'orders` o ON o.`id_order` = f.`id_order`
               LEFT JOIN `' . _DB_PREFIX_ . 'employee` e ON e.`id_employee` = f.`created_by_actor_id`
              WHERE f.`id_ts_sales_point` = ' . (int) $idSalesPoint . '
                AND oc.`sales_channel` = \'pos_counter\'
              ORDER BY f.`id_ts_order_fulfillment` DESC
              LIMIT ' . max(1, min(100, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * How many counter sales this point completed today, and their total.
     *
     * Today by `completed_at`, because that is the moment the goods left — a
     * sale started before midnight and handed over after it belongs to the day
     * the customer walked out with it.
     *
     * @return array{count:int, total:float}
     */
    public function todayAt(int $idSalesPoint): array
    {
        $row = $this->db->getRow(
            'SELECT COUNT(*) AS `n`, COALESCE(SUM(o.`total_paid`), 0) AS `total`
               FROM `' . _DB_PREFIX_ . 'ts_order_fulfillment` f
               INNER JOIN `' . _DB_PREFIX_ . 'ts_order_context` oc
                 ON oc.`id_ts_order_context` = f.`id_ts_order_context`
               LEFT JOIN `' . _DB_PREFIX_ . 'orders` o ON o.`id_order` = f.`id_order`
              WHERE f.`id_ts_sales_point` = ' . (int) $idSalesPoint . '
                AND oc.`sales_channel` = \'pos_counter\'
                AND f.`completed_at` IS NOT NULL
                AND DATE(f.`completed_at`) = CURDATE()'
        );

        return ['count' => (int) ($row['n'] ?? 0), 'total' => (float) ($row['total'] ?? 0)];
    }

    /**
     * The points a counter may be opened at.
     *
     * The same three conditions `PosSaleService` enforces, so the screen never
     * offers a point the service would refuse. The list is the convenience;
     * the service is the rule (both, deliberately).
     *
     * @return array<int, array<string, mixed>>
     */
    public function counterPoints(int $idLang): array
    {
        $rows = $this->db->executeS(
            'SELECT sp.`id_ts_sales_point`, sp.`code`, sp.`legal_name`, sp.`point_type`, spl.`name`
               FROM `' . _DB_PREFIX_ . 'ts_sales_point` sp
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point_lang` spl
                 ON spl.`id_ts_sales_point` = sp.`id_ts_sales_point` AND spl.`id_lang` = ' . (int) $idLang . '
              WHERE sp.`active` = 1 AND sp.`status` = \'active\' AND sp.`can_sell_in_store` = 1
              ORDER BY sp.`code`'
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Points that hold stock but may not sell it over a counter.
     *
     * Shown when the counter list is empty, because « no sales point » and
     * « seven warehouses, none of them a shop » are different problems with
     * different answers, and a blank screen says neither.
     *
     * @return array<int, array<string, mixed>>
     */
    public function nonCounterPoints(int $idLang): array
    {
        $rows = $this->db->executeS(
            'SELECT sp.`id_ts_sales_point`, sp.`code`, sp.`legal_name`, sp.`point_type`,
                    sp.`active`, sp.`status`, sp.`can_sell_in_store`, spl.`name`
               FROM `' . _DB_PREFIX_ . 'ts_sales_point` sp
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point_lang` spl
                 ON spl.`id_ts_sales_point` = sp.`id_ts_sales_point` AND spl.`id_lang` = ' . (int) $idLang . '
              WHERE sp.`can_sell_in_store` = 0 OR sp.`active` = 0 OR sp.`status` <> \'active\'
              ORDER BY sp.`code`'
        );

        return is_array($rows) ? $rows : [];
    }
    /**
     * The orders waiting to be collected at one counter.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  THE COUNTER THAT TOOK IT, NOT THE SHELF THAT HOLDS IT.        │
     * │                                                                │
     * │  A pickup fulfilment's own `id_ts_sales_point` is where the    │
     * │  goods ARE — Marrakech. The customer comes back to where they  │
     * │  asked — Casablanca — and that is `origin_sales_point_id` on   │
     * │  the cart context (ADR-093). Reading the fulfilment's point    │
     * │  would list every order at the town the customer is not in.    │
     * └────────────────────────────────────────────────────────────────┘
     *
     * Only what is still waiting: `completed`, `cancelled` and `failed`
     * are answers, not queues.
     *
     * @return array<int, array<string, mixed>>
     */
    public function pickupsWaitingAt(int $idSalesPoint, int $limit = 50): array
    {
        if ($idSalesPoint < 1) {
            return [];
        }

        $waiting = [
            FulfillmentStatus::PLANNED,
            FulfillmentStatus::PREPARING,
            FulfillmentStatus::READY,
        ];

        $rows = $this->db->executeS(
            'SELECT f.`id_ts_order_fulfillment`, f.`code`, f.`id_order`,
                    f.`fulfillment_status`, f.`created_at`,
                    f.`id_ts_sales_point` AS `held_at`,
                    held.`code` AS `held_at_code`,
                    o.`reference`, o.`total_paid`,
                    CONCAT(cu.`firstname`, \' \', cu.`lastname`) AS `customer`
               FROM `' . _DB_PREFIX_ . 'ts_order_fulfillment` f
               INNER JOIN `' . _DB_PREFIX_ . 'ts_order_context` oc
                  ON oc.`id_ts_order_context` = f.`id_ts_order_context`
               INNER JOIN `' . _DB_PREFIX_ . 'ts_cart_context` cc
                  ON cc.`id_ts_cart_context` = oc.`id_ts_cart_context`
               INNER JOIN `' . _DB_PREFIX_ . 'orders` o ON o.`id_order` = f.`id_order`
               LEFT JOIN `' . _DB_PREFIX_ . 'customer` cu ON cu.`id_customer` = o.`id_customer`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point` held
                  ON held.`id_ts_sales_point` = f.`id_ts_sales_point`
              WHERE f.`fulfillment_type` = "' . pSQL(FulfillmentType::STORE_PICKUP) . '"
                AND cc.`origin_sales_point_id` = ' . (int) $idSalesPoint . '
                AND f.`fulfillment_status` IN ("' . implode('","', array_map('pSQL', $waiting)) . '")
              ORDER BY f.`created_at` ASC
              LIMIT ' . max(1, min(200, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * What one waiting order is for.
     *
     * @return array<int, array<string, mixed>>
     */
    public function pickupLines(int $idFulfillment, int $idLang): array
    {
        if ($idFulfillment < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT i.`id_product_snapshot` AS `id_product`,
                    i.`id_product_attribute_snapshot` AS `id_product_attribute`,
                    i.`planned_quantity`,
                    pl.`name`
               FROM `' . _DB_PREFIX_ . 'ts_fulfillment_item` i
               LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                 ON pl.`id_product` = i.`id_product_snapshot`
                AND pl.`id_lang` = ' . (int) $idLang . '
              WHERE i.`id_ts_order_fulfillment` = ' . (int) $idFulfillment
        );

        return is_array($rows) ? $rows : [];
    }
}
