{**
 * TWIZA Clair — Category listing
 *
 * One thing only differs from classic: the category hero LEAVES #content-wrapper
 * and is drawn as the first child of the listing `.row`, above both columns. It
 * therefore spans the whole band — its gradient scrim runs the full width, from
 * the right edge in Arabic and from the left in French — and the filter sidebar
 * (#search_filters_wrapper) starts UNDER it instead of beside it.
 *
 * Safe to move: #js-product-list-header keeps its id, and the faceted search
 * swaps it BY ID (theme.js ▸ updateProductList), while CategoryController
 * re-renders catalog/_partials/category-header.tpl on its own for that call —
 * neither one cares where the element sits in the page.
 *}
{extends file='catalog/listing/product-list.tpl'}

{block name='left_column'}
    {include file='catalog/_partials/category-header.tpl' listing=$listing category=$category}
    <div id="left-column" class="col-xs-12 col-md-4 col-lg-3">
        {hook h="displayLeftColumn"}
    </div>
{/block}

{block name='product_list_header'}{/block}

{block name='product_list_footer'}
    {include file='catalog/_partials/category-footer.tpl' listing=$listing category=$category}
{/block}
