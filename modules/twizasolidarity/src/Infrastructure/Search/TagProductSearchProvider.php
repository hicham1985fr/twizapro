<?php
/**
 * TWIZA Solidarity — the products a main tag holds WITHIN one place.
 *
 * « هدايا » inside « زرابي بجعد » is the intersection of two categories. A
 * PrestaShop category page lists one category; the faceted filter lists the
 * children of the one you are in. Neither can say « what is in both », so this
 * provider does, and hands back product ids only — ProductListingFrontController
 * assembles and presents them exactly as on a category page, so the cards
 * cannot differ from the rest of the shop.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Search;

use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchContext;
use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchProviderInterface;
use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchQuery;
use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchResult;
use PrestaShop\PrestaShop\Core\Product\Search\SortOrder;
use Twiza\Solidarity\Infrastructure\Persistence\TagRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class TagProductSearchProvider implements ProductSearchProviderInterface
{
    /** @var TagRepository */
    private $repository;

    /** @var int */
    private $idTag;

    /** @var int */
    private $idContext;

    /** @var SortOrder[] */
    private $sortOrders;

    /**
     * @param SortOrder[] $sortOrders
     */
    public function __construct(TagRepository $repository, int $idTag, int $idContext, array $sortOrders)
    {
        $this->repository = $repository;
        $this->idTag = $idTag;
        $this->idContext = $idContext;
        $this->sortOrders = $sortOrders;
    }

    public function runQuery(ProductSearchContext $context, ProductSearchQuery $query)
    {
        $sort = $query->getSortOrder();
        $perPage = max(1, (int) $query->getResultsPerPage());
        $page = max(1, (int) $query->getPage());

        $ids = $this->repository->productIdsWithin(
            $this->idTag,
            $this->idContext,
            (string) $sort->getField(),
            (string) $sort->getDirection(),
            ($page - 1) * $perPage,
            $perPage,
            (int) $context->getIdLang()
        );

        $result = new ProductSearchResult();
        $result->setProducts(array_map(static function (int $id): array {
            return ['id_product' => $id];
        }, $ids));
        $result->setTotalProductsCount($this->repository->countWithin($this->idTag, $this->idContext));
        $result->setAvailableSortOrders($this->sortOrders);

        return $result;
    }
}
