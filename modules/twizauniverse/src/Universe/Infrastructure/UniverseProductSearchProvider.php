<?php
/**
 * TWIZA Universe — the products of one univers, for the shop's own listing.
 *
 * Product ids only; PrestaShop's presenter draws the cards, prices included.
 * No price sort: this module never reads a selling price.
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

final class UniverseProductSearchProvider implements ProductSearchProviderInterface
{
    /** @var UniverseRepository */
    private $repository;

    /** @var int */
    private $idUniverse;

    /** @var SortOrder[] */
    private $sortOrders;

    /** @param SortOrder[] $sortOrders */
    public function __construct(UniverseRepository $repository, int $idUniverse, array $sortOrders)
    {
        $this->repository = $repository;
        $this->idUniverse = $idUniverse;
        $this->sortOrders = $sortOrders;
    }

    public function runQuery(ProductSearchContext $context, ProductSearchQuery $query)
    {
        $sort = $query->getSortOrder();
        $perPage = max(1, (int) $query->getResultsPerPage());
        $page = max(1, (int) $query->getPage());

        $ids = $this->repository->productIds($this->idUniverse, (string) $sort->getField(),
            (string) $sort->getDirection(), ($page - 1) * $perPage, $perPage, (int) $context->getIdLang());

        $result = new ProductSearchResult();
        $result->setProducts(array_map(static function (int $id): array {
            return ['id_product' => $id];
        }, $ids));
        $result->setTotalProductsCount($this->repository->countProducts($this->idUniverse));
        $result->setAvailableSortOrders($this->sortOrders);

        return $result;
    }
}
