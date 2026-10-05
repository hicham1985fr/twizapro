<?php
/**
 * TWIZA Universe — the products the membership rule finds for one univers
 * (ADR-331 step 3). Read-only.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A PARTNER COUNTS WHEN IT IS: approved and active, and NOT a           │
 * │  demonstration partner (`external_source` = the demo marker) — a        │
 * │  univers page is public, and a demo partner never is (ADR-303).        │
 * │                                                                        │
 * │  AN OFFER COUNTS WHEN IT IS: approved or draft (§4). Archived,         │
 * │  suspended and under-review offers do not.                             │
 * │                                                                        │
 * │  WHERE A PARTNER STANDS: its city, and the province and region that    │
 * │  CITY belongs to — the partner's own province/region columns only     │
 * │  when it has no city. Partners have no locality: a scope made only of  │
 * │  localities finds no partner, until partners are placed in one.       │
 * │                                                                        │
 * │  WHAT IT IS: in an admitted category's subtree, OR of an admitted      │
 * │  product type (a feature value: « Type » Zerbia, « Matière » Cuivre — │
 * │  owner's option 1, 2026-10-05: « زرابي أزيلال يقبل نوع زربية فقط »).    │
 * │  The product side stays with the geographic one: no scope, or neither │
 * │  a category nor a type, no product. The root « Maroc » is the          │
 * │  Marketplace and is never run.                                         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Universe\Infrastructure;

use Db;
use Twiza\Universe\Universe\Domain\Scope;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class MembershipRuleQuery
{
    /** The demonstration partners' marker — the same string as twizasolidarity's PublicVisibility::DEMO_MARKER. */
    public const DEMO_MARKER = 'TWIZA-DEMO-2026';

    /** The offer states that count. */
    public const OFFER_STATES = ['approved', 'draft'];

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /**
     * The SQL condition « the partner stands inside one of these places », or
     * '' when none can hold a partner.
     *
     * @param array<int, array{level: string, id_place: int}> $places
     */
    public static function placeCondition(array $places): string
    {
        $or = [];

        foreach ($places as $p) {
            $id = (int) $p['id_place'];

            switch ((string) $p['level']) {
                case Scope::COUNTRY:
                    $or[] = '1';
                    break;
                case Scope::REGION:
                    $or[] = 'COALESCE(gc.`id_ts_geo_region`, co.`id_ts_geo_region`) = ' . $id;
                    break;
                case Scope::PROVINCE:
                    $or[] = 'COALESCE(gc.`id_ts_geo_province`, co.`id_ts_geo_province`) = ' . $id;
                    break;
                case Scope::CITY:
                    $or[] = 'co.`id_ts_geo_city` = ' . $id;
                    break;
            }
        }

        return $or === [] ? '' : '(' . implode(' OR ', array_unique($or)) . ')';
    }

    /**
     * The SQL condition « the product (o.id_product) is in an admitted
     * category's subtree OR of an admitted type », or '' when the univers
     * admits neither.
     *
     * @param int[] $categories
     * @param int[] $types
     */
    public static function productCondition(array $categories, array $types): string
    {
        $positive = static function (array $ids): array {
            return array_values(array_unique(array_filter(array_map('intval', $ids), static function (int $id): bool {
                return $id > 0;
            })));
        };
        $categories = $positive($categories);
        $types = $positive($types);
        $P = _DB_PREFIX_;
        $or = [];

        if ($categories !== []) {
            $or[] = 'EXISTS (SELECT 1 FROM `' . $P . 'category_product` cp
                              JOIN `' . $P . 'category` cc ON cc.`id_category` = cp.`id_category`
                              JOIN `' . $P . 'category` ra ON ra.`id_category` IN (' . implode(', ', $categories) . ')
                             WHERE cp.`id_product` = o.`id_product`
                               AND cc.`nleft` >= ra.`nleft` AND cc.`nright` <= ra.`nright`)';
        }

        if ($types !== []) {
            $or[] = 'EXISTS (SELECT 1 FROM `' . $P . 'feature_product` fp
                             WHERE fp.`id_product` = o.`id_product` AND fp.`id_feature_value` IN (' . implode(', ', $types) . '))';
        }

        return $or === [] ? '' : '(' . implode(' OR ', $or) . ')';
    }

    /**
     * What the rule finds, with its evidence: id_product => the partners
     * (id => display name) whose offer brought it in.
     *
     * @param array<int, array{level: string, id_place: int}> $places
     * @param int[]                                          $categories
     * @param int[]                                          $types      admitted feature values
     *
     * @return array<int, array<int, string>>
     */
    public function find(array $places, array $categories, array $types = []): array
    {
        $where = self::placeCondition($places);
        $what = self::productCondition($categories, $types);

        if ($where === '' || $what === '') {
            return [];
        }

        $P = _DB_PREFIX_;
        $states = implode(', ', array_map(static function (string $s): string {
            return '\'' . pSQL($s) . '\'';
        }, self::OFFER_STATES));

        $rows = $this->db->executeS(
            'SELECT DISTINCT o.`id_product`, co.`id_ts_cooperative`,
                    COALESCE(NULLIF(co.`display_name_fallback`, \'\'), co.`legal_name`, co.`code`) AS partner
               FROM `' . $P . 'ts_cooperative_product_offer` o
               JOIN `' . $P . 'ts_cooperative` co ON co.`id_ts_cooperative` = o.`id_ts_cooperative`
               JOIN `' . $P . 'product` p ON p.`id_product` = o.`id_product`
               LEFT JOIN `' . $P . 'ts_geo_city` gc ON gc.`id_ts_geo_city` = co.`id_ts_geo_city`
              WHERE o.`status` IN (' . $states . ')
                AND co.`active` = 1 AND co.`status` = \'approved\'
                AND IFNULL(co.`external_source`, \'\') <> \'' . pSQL(self::DEMO_MARKER) . '\'
                AND ' . $where . '
                AND ' . $what . '
              ORDER BY o.`id_product`');

        $out = [];

        foreach (is_array($rows) ? $rows : [] as $r) {
            $out[(int) $r['id_product']][(int) $r['id_ts_cooperative']] = (string) $r['partner'];
        }

        return $out;
    }
}
