<?php
/**
 * TWIZA Super Tags — the filter beside a tag's products (phase 4, owner:
 * « اوكي » to Univers, Type, Matière, Prix; « Catégorie » first, owner
 * 2026-10-06: « نعم، أضف عامل التصنيف »).
 *
 * The same facets a category page shows, in its order and with its names,
 * read from the same places: the univers from the feature « Origine » that
 * twizauniverse keeps in step with its membership, the Type and the Matière
 * features, the price from ps_facetedsearch's own price index. Every value
 * is a link that adds or removes it; a value counts with the OTHER filters
 * applied; a value with no product left is not offered.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\SuperTags\Application;

use Twiza\SuperTags\Domain\TagFilters;
use Twiza\SuperTags\Infrastructure\TagProductsQuery;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class TagFacets
{
    /** facet key in the address => id_feature, in the category page's order. */
    public const FACETS = ['univers' => 6, 'type' => 7, 'matiere' => 4];

    /** @var TagProductsQuery */
    private $query;

    /** @var TagPages */
    private $pages;

    public function __construct(?TagProductsQuery $query = null, ?TagPages $pages = null)
    {
        $this->query = $query ?: new TagProductsQuery();
        $this->pages = $pages ?: new TagPages();
    }

    /** The filters of the address, keeping only values the page can offer. */
    public function filters(array $get, int $idTag, int $idChip, int $idLang): TagFilters
    {
        $f = TagFilters::fromQuery($get, self::FACETS);
        $known = [TagFilters::CATEGORY => array_keys($this->query->categoryValues($idTag, $idChip, [], $idLang))];

        foreach (self::FACETS as $key => $idFeature) {
            $known[$key] = array_keys($this->query->featureValues($idFeature, $idTag, $idChip, [], $idLang));
        }

        return $f->keepOnly($known);
    }

    /**
     * The panel: facets with their values, the price, what is active, and
     * the way back to none.
     *
     * @param array<string, string> $labels facet key (and « price ») => the name a visitor reads
     *
     * @return array<string, mixed>
     */
    public function view(int $idTag, int $idChip, TagFilters $filters, int $idLang, array $labels, string $order): array
    {
        $url = function (TagFilters $f) use ($idTag, $idChip, $idLang, $order): string {
            $base = $this->pages->link($idTag, $idLang, $idChip);
            $params = $f->toQuery() + ($order !== '' ? ['order' => $order] : []);

            return $params === [] ? $base : $base . (strpos($base, '?') === false ? '?' : '&') . http_build_query($params);
        };
        $facets = [];
        $active = [];
        $applied = $filters->forQuery(self::FACETS);
        /* the tag's categories first, as a category page puts « Catégorie » first */
        $lists = [TagFilters::CATEGORY => $this->query->categoryValues($idTag, $idChip, $applied, $idLang)];

        foreach (self::FACETS as $key => $idFeature) {
            $lists[$key] = $this->query->featureValues($idFeature, $idTag, $idChip, $applied, $idLang);
        }

        foreach ($lists as $key => $list) {
            $values = [];

            foreach ($list as $id => $v) {
                $on = $filters->has($key, $id);
                $values[] = ['id' => $id, 'name' => $v['name'], 'count' => $v['count'], 'active' => $on, 'url' => $url($filters->toggled($key, $id))];

                if ($on) {
                    $active[] = ['label' => $v['name'], 'facet' => $labels[$key], 'url' => $url($filters->toggled($key, $id))];
                }
            }

            /* a facet with one value and nothing ticked narrows nothing — except
               « Catégorie », which also says where the page's products come from
               (owner, 2026-10-06: a chip can leave one category, and the facet
               vanished) */
            if (count($values) > 1 || $filters->values($key) !== [] || ($key === TagFilters::CATEGORY && $values !== [])) {
                $facets[] = ['key' => $key, 'label' => $labels[$key], 'values' => $values, 'active' => $filters->values($key) !== []];
            }
        }

        $range = $this->query->priceRange($idTag, $idChip, $applied);
        $price = null;

        if ($range !== null && ($range[1] > $range[0] || $filters->price() !== null)) {
            $chosen = $filters->price();
            $price = [
                'label' => $labels['price'],
                'lo' => (int) floor($range[0]),
                'hi' => (int) ceil($range[1]),
                'min' => $chosen ? (int) floor($chosen[0]) : (int) floor($range[0]),
                'max' => $chosen ? (int) ceil($chosen[1]) : (int) ceil($range[1]),
                'active' => $chosen !== null,
                /* a GET form drops its action's own query: the chip travels as a field */
                'action' => $this->pages->link($idTag, $idLang),
                'keep' => $filters->withPrice(null)->toQuery() + ($order !== '' ? ['order' => $order] : [])
                    + ($idChip > 0 ? ['chip' => (string) $idChip] : []),
            ];

            if ($chosen !== null) {
                $active[] = ['label' => (int) floor($chosen[0]) . ' – ' . (int) ceil($chosen[1]), 'facet' => $labels['price'],
                    'url' => $url($filters->withPrice(null))];
            }
        }

        return [
            'facets' => $facets,
            'price' => $price,
            'active' => $active,
            'clear_url' => $url(TagFilters::fromQuery([], self::FACETS)),
            'any' => !$filters->isEmpty(),
        ];
    }
}
