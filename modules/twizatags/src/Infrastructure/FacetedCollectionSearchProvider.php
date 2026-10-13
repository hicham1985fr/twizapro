<?php
/**
 * TWIZA Tags — the collection search, when the search page has filters
 * (ADR-340, owner 2026-10-13).
 *
 * PrestaShop draws a listing's filters with the provider's own templates only
 * when the provider says it can (FacetsRendererInterface); otherwise it falls
 * back to the core's, which is classic's markup and not the theme's
 * ps_facetedsearch facets.tpl. This hands the search to the collection search
 * and the drawing to ps_facetedsearch's provider, unchanged.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Tags\Infrastructure;

use PrestaShop\PrestaShop\Core\Product\Search\FacetsRendererInterface;
use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchContext;
use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchProviderInterface;
use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchQuery;
use PrestaShop\PrestaShop\Core\Product\Search\ProductSearchResult;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class FacetedCollectionSearchProvider implements ProductSearchProviderInterface, FacetsRendererInterface
{
    /** @var CollectionSearchProvider */
    private $search;

    /** @var FacetsRendererInterface */
    private $renderer;

    public function __construct(CollectionSearchProvider $search, FacetsRendererInterface $renderer)
    {
        $this->search = $search;
        $this->renderer = $renderer;
    }

    public function runQuery(ProductSearchContext $context, ProductSearchQuery $query)
    {
        return $this->search->runQuery($context, $query);
    }

    public function renderFacets(ProductSearchContext $context, ProductSearchResult $result)
    {
        return $result->getFacetCollection() === null ? '' : $this->renderer->renderFacets($context, $result);
    }

    public function renderActiveFilters(ProductSearchContext $context, ProductSearchResult $result)
    {
        return $result->getFacetCollection() === null ? '' : $this->renderer->renderActiveFilters($context, $result);
    }
}
