<?php
/**
 * TWIZA Tags — a search narrowed by collection, as Etsy refines a search
 * (ADR-328 §6).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE SEARCH IS THE SHOP'S OWN. This wraps PrestaShop's                │
 * │  SearchProductSearchProvider: it asks it for every match, in the       │
 * │  order the visitor chose, then                                        │
 * │    · counts the matches per collection — the row of chips above the   │
 * │      results (`ts_search_collections`), each keeping the words typed; │
 * │    · keeps, when one is chosen (`tw_c`), only that collection's;      │
 * │    · cuts the page asked for.                                         │
 * │  On any failure it answers exactly as the shop would have.            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * No price is read here: the core provider sorts, this one only filters.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Tags\Infrastructure;

use PrestaShop\PrestaShop\Adapter\Search\SearchProductSearchProvider;
use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchContext;
use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchProviderInterface;
use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchQuery;
use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchResult;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class CollectionSearchProvider implements ProductSearchProviderInterface
{
    /** The URL parameter that names the chosen collection. */
    public const PARAM = 'tw_c';

    /** Every match is asked for at once; the catalogue is under a thousand products. */
    public const ALL = 5000;

    /** @var SearchProductSearchProvider */
    private $core;

    /** @var TagRepository */
    private $tags;

    /** @var int */
    private $chosen;

    public function __construct(SearchProductSearchProvider $core, TagRepository $tags, int $chosen)
    {
        $this->core = $core;
        $this->tags = $tags;
        $this->chosen = $chosen;
    }

    public function runQuery(ProductSearchContext $context, ProductSearchQuery $query)
    {
        try {
            return $this->narrowed($context, $query);
        } catch (\Throwable $e) {
            return $this->core->runQuery($context, $query);
        }
    }

    private function narrowed(ProductSearchContext $context, ProductSearchQuery $query): ProductSearchResult
    {
        $page = max(1, (int) $query->getPage());
        $perPage = max(1, (int) $query->getResultsPerPage());

        $all = clone $query;
        $all->setPage(1)->setResultsPerPage(self::ALL);
        $full = $this->core->runQuery($context, $all);
        $products = array_values((array) $full->getProducts());

        $idLang = (int) $context->getIdLang();
        $collections = [];

        foreach ($this->tags->tags($idLang, true) as $tag) {
            $collections[(int) $tag['id_category']] = (string) $tag['name'];
        }

        $ids = array_map(static function ($row): int {
            return (int) (is_array($row) ? ($row['id_product'] ?? 0) : 0);
        }, $products);
        $membership = $this->tags->membership(array_keys($collections), $ids);

        $counts = [];

        foreach ($membership as $idProduct => $in) {
            foreach (array_keys($in) as $idCollection) {
                $counts[$idCollection] = ($counts[$idCollection] ?? 0) + 1;
            }
        }

        $chosen = isset($collections[$this->chosen]) ? $this->chosen : 0;

        if ($chosen > 0) {
            $products = array_values(array_filter($products, static function ($row) use ($membership, $chosen): bool {
                return !empty($membership[(int) ($row['id_product'] ?? 0)][$chosen]);
            }));
        }

        $this->assignChips($collections, $counts, $chosen, count($ids), $query, $idLang);

        $result = new ProductSearchResult();
        $result->setProducts(array_slice($products, ($page - 1) * $perPage, $perPage));
        $result->setTotalProductsCount(count($products));
        $result->setAvailableSortOrders($full->getAvailableSortOrders());

        return $result;
    }

    /**
     * The row above the results: « All » and each collection with matches,
     * most first. Each link keeps the words typed and drops the page number.
     *
     * @param array<int, string> $collections
     * @param array<int, int>    $counts
     */
    private function assignChips(array $collections, array $counts, int $chosen, int $total, ProductSearchQuery $query, int $idLang): void
    {
        arsort($counts);

        if (count($counts) < 1 || ($chosen === 0 && count($counts) < 2 && reset($counts) === $total)) {
            /* Every match in one collection: nothing to narrow. */
            \Context::getContext()->smarty->assign('ts_search_collections', []);

            return;
        }

        $link = \Context::getContext()->link;
        $params = ['s' => (string) $query->getSearchString()];

        if ((string) \Tools::getValue('order') !== '') {
            $params['order'] = (string) \Tools::getValue('order');
        }

        $chips = [[
            'id' => 0,
            'name' => \Context::getContext()->getTranslator()->trans('All', [], 'Modules.Twizatags.Shop'),
            'products' => $total,
            'current' => $chosen === 0,
            'url' => $link->getPageLink('search', null, $idLang, $params),
        ]];

        foreach ($counts as $idCollection => $count) {
            $chips[] = [
                'id' => $idCollection,
                'name' => $collections[$idCollection],
                'products' => $count,
                'current' => $idCollection === $chosen,
                'url' => $link->getPageLink('search', null, $idLang, $params + [self::PARAM => $idCollection]),
            ];
        }

        \Context::getContext()->smarty->assign('ts_search_collections', $chips);
    }
}
