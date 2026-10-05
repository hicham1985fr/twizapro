<?php
/**
 * TWIZA Universe — the products of a region or a city, for the shop's own
 * listing (sorting, paging, cards). Ids only; the shop presents them.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Universe\Infrastructure;

use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchContext;
use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchProviderInterface;
use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchQuery;
use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchResult;
use PrestaShop\PrestaShop\Core\Product\Search\SortOrder;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PlaceProductSearchProvider implements ProductSearchProviderInterface
{
    /** @var PlaceProductsQuery */
    private $query;

    /** @var string */
    private $level;

    /** @var int */
    private $id;

    /** @var SortOrder[] */
    private $sortOrders;

    /** @param SortOrder[] $sortOrders */
    public function __construct(PlaceProductsQuery $query, string $level, int $id, array $sortOrders)
    {
        $this->query = $query;
        $this->level = $level;
        $this->id = $id;
        $this->sortOrders = $sortOrders;
    }

    public function runQuery(ProductSearchContext $context, ProductSearchQuery $query)
    {
        $sort = $query->getSortOrder();
        $perPage = max(1, (int) $query->getResultsPerPage());
        $page = max(1, (int) $query->getPage());

        $ids = $this->query->ids($this->level, $this->id, (string) $sort->getField(), (string) $sort->getDirection(),
            ($page - 1) * $perPage, $perPage, (int) $context->getIdLang());

        $result = new ProductSearchResult();
        $result->setProducts(array_map(static function (int $id): array {
            return ['id_product' => $id];
        }, $ids));
        $result->setTotalProductsCount($this->query->count($this->level, $this->id));
        $result->setAvailableSortOrders($this->sortOrders);

        return $result;
    }
}
