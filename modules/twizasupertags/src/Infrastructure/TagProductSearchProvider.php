<?php
/**
 * TWIZA Super Tags — a tag's products for the shop's own listing (sorting,
 * paging, cards). Ids only; the shop presents them.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\SuperTags\Infrastructure;

use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchContext;
use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchProviderInterface;
use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchQuery;
use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchResult;
use PrestaShop\PrestaShop\Core\Product\Search\SortOrder;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class TagProductSearchProvider implements ProductSearchProviderInterface
{
    /** @var TagProductsQuery */
    private $query;

    /** @var int */
    private $idTag;

    /** @var int */
    private $idChip;

    /** @var SortOrder[] */
    private $sortOrders;

    /** @var array{features?: array<int, int[]>, price?: array{0: float, 1: float}|null} */
    private $filters;

    /** @param SortOrder[] $sortOrders */
    public function __construct(TagProductsQuery $query, int $idTag, int $idChip, array $sortOrders, array $filters = [])
    {
        $this->query = $query;
        $this->idTag = $idTag;
        $this->idChip = $idChip;
        $this->sortOrders = $sortOrders;
        $this->filters = $filters;
    }

    public function runQuery(ProductSearchContext $context, ProductSearchQuery $query)
    {
        $sort = $query->getSortOrder();
        $perPage = max(1, (int) $query->getResultsPerPage());
        $page = max(1, (int) $query->getPage());
        $ids = $this->query->ids($this->idTag, $this->idChip, (string) $sort->getField(), (string) $sort->getDirection(),
            ($page - 1) * $perPage, $perPage, (int) $context->getIdLang(), $this->filters);

        $result = new ProductSearchResult();
        $result->setProducts(array_map(static function (int $id): array {
            return ['id_product' => $id];
        }, $ids));
        $result->setTotalProductsCount($this->query->count($this->idTag, $this->idChip, $this->filters));
        $result->setAvailableSortOrders($this->sortOrders);

        return $result;
    }
}
