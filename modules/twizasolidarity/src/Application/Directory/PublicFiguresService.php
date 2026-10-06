<?php
/**
 * TWIZA Solidarity — the figures the storefront is allowed to state.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE DEFINITION PER NUMBER, AND THE DEFINITION IS THE POINT.            │
 * │                                                                        │
 * │  Before this class the shop stated « 25+ coopératives » on the home     │
 * │  page, « 800+ » on the model page, « 600+ artisans » on three pages     │
 * │  and « 4+ territoires » — five different answers to two questions, all  │
 * │  of them typed by hand into templates and module defaults.              │
 * │                                                                        │
 * │  What it counts, and why that and not something flattering:             │
 * │                                                                        │
 * │  cooperatives  those with AT LEAST ONE ACTIVE OFFER. 196 cooperatives   │
 * │                are registered, but 875 of their offers carry purchase   │
 * │                price 0 — the migration's marker for « never            │
 * │                negotiated » — and a supplier with nothing a customer    │
 * │                can buy is not a partner the shop should count in        │
 * │                public. The registered figure is the kinder number and   │
 * │                the wrong one.                                          │
 * │  territories   the PROVINCES of those cooperatives. « Régions » is the  │
 * │                administrative tier above, and it answers 1, which is    │
 * │                true and tells a visitor nothing. Provinces answer 8.    │
 * │  products      active products in the catalogue.                        │
 * │  trades        the craft rayons that actually hold products.            │
 * │                                                                        │
 * │  ARTISANS ARE NOT HERE. Nothing in this database counts a person: no    │
 * │  table, no column, no import. « 600+ » and « 5 000+ » were written from │
 * │  ambition, and a number with no source cannot be corrected, only        │
 * │  removed. If a measured source ever exists, it belongs here.            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Directory;

class PublicFiguresService
{
    /** Computed once per request: four counts on a page that renders dozens. */
    private static $cache;

    /**
     * @return array{cooperatives: int, territories: int, regions: int, products: int, trades: int, universes: int}
     */
    public function figures(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $db = \Db::getInstance();
        $prefix = _DB_PREFIX_;

        /* Une seule requête pour les trois chiffres qui viennent des
           coopératives : la même jointure répondait trois fois. */
        $row = $db->getRow(
            'SELECT COUNT(DISTINCT c.`id_ts_cooperative`) AS cooperatives,
                    COUNT(DISTINCT NULLIF(c.`id_ts_geo_province`, 0)) AS territories,
                    COUNT(DISTINCT NULLIF(c.`id_ts_geo_region`, 0)) AS regions
               FROM `' . $prefix . 'ts_cooperative` c
               INNER JOIN `' . $prefix . 'ts_cooperative_product_offer` o
                       ON o.`id_ts_cooperative` = c.`id_ts_cooperative`
                      AND o.`active` = 1
              WHERE c.`active` = 1' . \Twiza\Solidarity\Domain\Cooperative\PublicVisibility::notDemoSql('c'));

        $products = (int) $db->getValue(
            'SELECT COUNT(*) FROM `' . $prefix . 'product` WHERE `active` = 1');

        /* Les métiers : les catégories de tête de la boutique qui portent
           vraiment des produits actifs. Un rayon vide n'est pas une filière.
           Jusqu'au 2026-10-06 c'étaient les enfants de « Art du Maroc »
           (186) ; le propriétaire les a remontés sous l'accueil et a désactivé
           186. « Nos Univers » (194, désactivée) et « Familles commerciales »
           (202, sans produit propre) ne comptent pas, par les mêmes conditions. */
        $trades = (int) $db->getValue(
            'SELECT COUNT(*) FROM (
                SELECT cp.`id_category`
                  FROM `' . $prefix . 'category_product` cp
                  INNER JOIN `' . $prefix . 'category` c
                          ON c.`id_category` = cp.`id_category` AND c.`id_parent` = ' . (int) \Configuration::get('PS_HOME_CATEGORY') . ' AND c.`active` = 1
                  INNER JOIN `' . $prefix . 'product` p
                          ON p.`id_product` = cp.`id_product` AND p.`active` = 1
                 GROUP BY cp.`id_category`
             ) AS trades_with_products');

        /* Les « univers » : les enfants actifs de la branche 194. Un univers vide
           compte quand même : la page parle des entrées que la boutique PROPOSE,
           pas de ce qui est déjà rempli. Depuis ADR-328 (2026-10-04), TWIZA Gift
           et TWIZA Design ne sont plus des univers mais des collections : cinq. */
        /* ADR-331 (2026-10-05): the univers are twizauniverse's entities now —
           the territorial ones, « Maroc » not counted. */
        $universes = class_exists('\\Twiza\\Universe\\Universe\\Application\\UniverseDirectory')
            && \Twiza\Universe\Universe\Application\UniverseDirectory::available()
            ? (new \Twiza\Universe\Universe\Application\UniverseDirectory())->count()
            : (int) $db->getValue('SELECT COUNT(*) FROM `' . $prefix . 'category` WHERE `id_parent` = 194 AND `active` = 1');

        return self::$cache = [
            'cooperatives' => (int) ($row['cooperatives'] ?? 0),
            'territories' => (int) ($row['territories'] ?? 0),
            'regions' => (int) ($row['regions'] ?? 0),
            'products' => $products,
            'trades' => $trades,
            'universes' => $universes,
        ];
    }

    /** For tests and for a long-running process that changed the data. */
    public static function forget(): void
    {
        self::$cache = null;
    }
}
