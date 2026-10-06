<?php
/**
 * TWIZA Universe — the products the membership rule finds for one univers
 * (ADR-331 step 3). Read-only.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  WHICH PARTNER AND WHICH OFFER COUNT, AND WHERE A PARTNER STANDS,     │
 * │  are the partner module's rules: it applies them and answers through │
 * │  Partners (actionTwizaUniversePartners). This module no longer reads  │
 * │  a partner table. No full answer is NULL, never « nobody »: the       │
 * │  engine does not run on it (Partners).                                │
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
use Twiza\Universe\Extension\Partners;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class MembershipRuleQuery
{
    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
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
     * (id => display name) whose offer brought it in. NULL when the partners
     * could not be asked in full — not the same as finding nothing.
     *
     * @param array<int, array{level: string, id_place: int}> $places
     * @param int[]                                          $categories
     * @param int[]                                          $types      admitted feature values
     *
     * @return array<int, array<int, string>>|null
     */
    public function find(array $places, array $categories, array $types = []): ?array
    {
        $supply = Partners::supply();

        if ($supply === null) {
            return null;
        }

        $what = self::productCondition($categories, $types);

        if ($places === [] || $what === '') {
            return [];
        }

        $evidence = [];

        foreach ($supply as $r) {
            if (Partners::standsIn($r, $places)) {
                $evidence[$r['id_product']][$r['id_partner']] = $r['partner'];
            }
        }

        if ($evidence === []) {
            return [];
        }

        $rows = $this->db->executeS('SELECT o.`id_product` FROM `' . _DB_PREFIX_ . 'product` o
             WHERE o.`id_product` IN (' . implode(', ', array_map('intval', array_keys($evidence))) . ')
               AND ' . $what . '
             ORDER BY o.`id_product`');

        $out = [];

        foreach (is_array($rows) ? $rows : [] as $r) {
            $out[(int) $r['id_product']] = $evidence[(int) $r['id_product']];
        }

        return $out;
    }
}
