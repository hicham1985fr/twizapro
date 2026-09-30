<?php
/**
 * TWIZA Solidarity — the cooperative offers a customer may be shown.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  READ ONLY, AND ONE QUERY.                                             │
 * │                                                                        │
 * │  A merchandising surface runs on every page view it decorates, so the  │
 * │  shape that matters is "one query for the whole list", never one per   │
 * │  offer to fetch its cooperative's region.                              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT "PUBLISHABLE" MEANS HERE, AND WHAT IT DOES NOT
 *
 * Four conditions, all of them existing state rather than a new policy: the
 * offer is active and approved, and so is the cooperative, and the product is
 * active. That is a DISPLAY bar.
 *
 * It is deliberately NOT the allocation eligibility bar. Allocation asks
 * whether this cooperative can serve a specific quantity to a specific
 * address, which needs a reservation-aware stock reading. A page listing
 * "products from your region" is not promising anybody that a particular
 * cooperative will fulfil their order, and applying the stricter test here
 * would hide products the shop can perfectly well sell.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

final class PublishableOfferRepository
{
    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?? \Db::getInstance();
    }

    /**
     * Every offer a customer may be shown, with its cooperative's region.
     *
     * The region may be NULL: a cooperative that has not declared one is
     * still selling, and `OfferProximity` orders it last rather than hiding
     * it (GEO-2B — incomplete geography costs precision, never eligibility).
     *
     * @param int $limit a hard ceiling, because this decorates a page
     *
     * @return array<int,array<string,mixed>>
     */
    public function publishable(int $limit = 60): array
    {
        $limit = max(1, min(200, $limit));

        $sql = 'SELECT o.`id_ts_cooperative_product_offer` AS `id_offer`,
                       o.`id_product`,
                       o.`id_ts_cooperative`,
                       c.`id_ts_geo_region` AS `region`,
                       c.`id_ts_geo_province` AS `province`,
                       c.`id_ts_geo_city` AS `city`
                  FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
            INNER JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                    ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
            INNER JOIN `' . _DB_PREFIX_ . 'product` p
                    ON p.`id_product` = o.`id_product`
                 WHERE o.`active` = 1
                   AND o.`status` = \'approved\'
                   AND c.`active` = 1' . \Twiza\Solidarity\Domain\Cooperative\PublicVisibility::notDemoSql('c') . '
                   AND c.`status` = \'approved\'
                   AND p.`active` = 1
              ORDER BY o.`id_ts_cooperative_product_offer` ASC
                 LIMIT ' . (int) $limit;

        $rows = (array) $this->db->executeS($sql);
        $out = [];

        foreach ($rows as $row) {
            $out[] = [
                'id_offer' => (int) $row['id_offer'],
                'id_product' => (int) $row['id_product'],
                'id_cooperative' => (int) $row['id_ts_cooperative'],
                /* Null stays null. Casting an absent region to 0 would make it
                   look like a region id and rank it against real ones. */
                'region' => $row['region'] === null ? null : (int) $row['region'],
                'province' => $row['province'] === null ? null : (int) $row['province'],
                'city' => $row['city'] === null ? null : (int) $row['city'],
            ];
        }

        return $out;
    }
}
