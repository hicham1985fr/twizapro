<?php
/**
 * TWIZA Solidarity — telling the faceted search its filter blocks are stale.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A MAIN TAG IS A CATEGORY, AND THE FILTERS COUNT ITS PRODUCTS.         │
 * │                                                                        │
 * │  ps_facetedsearch caches every filter block it draws, counts           │
 * │  included, and drops that cache on `actionProductSave`. A link         │
 * │  written by `Product::addToCategories()` or `deleteCategory()` fires   │
 * │  no hook at all — only `Cache::clean()` on the product's own category │
 * │  list — so a tag that gained fourteen products kept the old counts     │
 * │  until something unrelated saved a product.                           │
 * │                                                                        │
 * │  ONCE PER WRITING RUN, NEVER PER PRODUCT, NEVER ON A DRY RUN. The      │
 * │  module owns its cache and exposes the call; this asks it, rather than │
 * │  truncating a table that belongs to somebody else.                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\PrestaShop;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class FacetCache
{
    /**
     * Ask ps_facetedsearch to drop its filter blocks.
     *
     * False when the module is absent or offers no such call — then there is
     * no cache to be stale. Never throws: a stale count is not worth a failed
     * save.
     */
    public static function invalidate(): bool
    {
        try {
            $faceted = \Module::getInstanceByName('ps_facetedsearch');

            if ($faceted === false || !method_exists($faceted, 'invalidateLayeredFilterBlockCache')) {
                return false;
            }

            return (bool) $faceted->invalidateLayeredFilterBlockCache();
        } catch (\Throwable $e) {
            (new Logger())->warning('facet cache: could not be invalidated — ' . $e->getMessage());

            return false;
        }
    }
}
