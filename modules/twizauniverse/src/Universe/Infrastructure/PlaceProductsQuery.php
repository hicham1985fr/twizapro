<?php
/**
 * TWIZA Universe — the products of a place (ADR-331 step 4). Read-only.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  « Products of the place » are those offered by a partner standing in │
 * │  it, from the SAME answer as the membership rule (Partners::supply(): │
 * │  which partner is public and which offer counts are the partner       │
 * │  module's rules) — and here, a product the shop shows (active,        │
 * │  visible in the catalogue). No category condition: a place shows all  │
 * │  it makes. No full answer from the partners: an empty place, never a  │
 * │  broken page.                                                          │
 * │                                                                        │
 * │  The partner stays internal: the page counts partners, never names    │
 * │  one, and no product is labelled with its maker.                      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Universe\Infrastructure;

use Db;
use Twiza\Universe\Extension\Partners;
use Twiza\Universe\Universe\Domain\Scope;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PlaceProductsQuery
{
    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /** A place's scope, as the membership rule reads one. The country is not a place page. */
    private static function scope(string $level, int $id): array
    {
        return $level === Scope::COUNTRY ? [] : [['level' => $level, 'id_place' => $id]];
    }

    /**
     * The products offered from this place, before the shop's own conditions:
     * id_product => [id_city of each partner that offers it].
     *
     * @return array<int, int[]>
     */
    private function offered(string $level, int $id): array
    {
        $scope = self::scope($level, $id);
        $out = [];

        foreach ($scope === [] ? [] : (Partners::supply() ?? []) as $r) {
            if (Partners::standsIn($r, $scope)) {
                $out[$r['id_product']][] = $r['id_city'];
            }
        }

        return $out;
    }

    /** WHERE for the products the shop shows, among these. */
    private static function shown(array $ids): string
    {
        return $ids === [] ? '0' : 'p.`active` = 1 AND p.`visibility` IN (\'both\', \'catalog\')
               AND p.`id_product` IN (' . implode(', ', array_map('intval', $ids)) . ')';
    }

    public function count(string $level, int $id): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'product` p
             WHERE ' . self::shown(array_keys($this->offered($level, $id))));
    }

    public function partners(string $level, int $id): int
    {
        $scope = self::scope($level, $id);
        $n = 0;

        foreach ($scope === [] ? [] : (Partners::partners() ?? []) as $r) {
            $n += Partners::standsIn($r, $scope) ? 1 : 0;
        }

        return $n;
    }

    /** @return int[] one page of the listing */
    public function ids(string $level, int $id, string $orderBy, string $orderWay, int $offset, int $limit, int $idLang): array
    {
        $order = ['name' => 'pl.`name`', 'date_add' => 'p.`date_add`'][$orderBy] ?? 'p.`date_add`';
        $way = strtoupper($orderWay) === 'ASC' ? 'ASC' : 'DESC';

        $rows = $this->db->executeS('SELECT p.`id_product`
              FROM `' . _DB_PREFIX_ . 'product` p
              LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON pl.`id_product` = p.`id_product` AND pl.`id_lang` = ' . $idLang . '
                   AND pl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
             WHERE ' . self::shown(array_keys($this->offered($level, $id))) . '
             ORDER BY ' . $order . ' ' . $way . ', p.`id_product` DESC
             LIMIT ' . max(0, $offset) . ', ' . max(1, $limit));

        return array_map('intval', array_column(is_array($rows) ? $rows : [], 'id_product'));
    }

    /**
     * The cities of a province that hold products — a city page's
     * neighbours, and a region page's cities. Most products first.
     *
     * @return array<int, int> id_ts_geo_city => products
     */
    public function citiesWithProducts(string $level, int $id, int $limit): array
    {
        $offered = $this->offered($level, $id);
        $rows = $this->db->executeS('SELECT p.`id_product` FROM `' . _DB_PREFIX_ . 'product` p
             WHERE ' . self::shown(array_keys($offered)));

        $byCity = [];

        foreach (is_array($rows) ? $rows : [] as $r) {
            foreach (array_unique($offered[(int) $r['id_product']]) as $city) {
                if ($city > 0) {
                    $byCity[$city] = ($byCity[$city] ?? 0) + 1;
                }
            }
        }

        uksort($byCity, static function (int $a, int $b) use ($byCity): int {
            return [$byCity[$b], $a] <=> [$byCity[$a], $b];
        });

        return array_slice($byCity, 0, max(0, $limit), true);
    }
}
