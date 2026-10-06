{**
 * TWIZA Clair — Category listing
 *
 * One thing only differs from classic: the category hero LEAVES the container
 * entirely and is drawn as a direct child of #wrapper, above the breadcrumb and
 * both columns. The band is therefore full-bleed — edge to edge of the document
 * — its gradient scrim running the whole way across, from the right edge in
 * Arabic and from the left in French, while #search_filters_wrapper and the
 * product grid start UNDER it.
 *
 * Why the `notifications` block: it is the only inheritance block the layout
 * puts inside <section id="wrapper"> but OUTSIDE <div class="container">, which
 * is exactly the full-width slot we need. Going full-bleed from inside the
 * container would mean a 100vw breakout, and 100vw counts the scrollbar — it
 * overshoots and adds a horizontal scrollbar. This costs nothing and is exact.
 *
 * Since 2026-10-02 (owner's mockup ex_twiza.jpeg) that full-bleed band is the
 * Marketplace root's only. Below the root the same slot holds a page-width
 * container with the breadcrumb FIRST and the hero under it as a rounded card;
 * the layout's own breadcrumb, further down, then prints nothing
 * (_partials/breadcrumb.tpl). The block named 'breadcrumb' is deliberately NOT
 * overridden here: _partials/breadcrumb.tpl declares a block of that name
 * inside itself, and a child override of it recursed until PHP segfaulted.
 *
 * Safe to move: #js-product-list-header keeps its id, and the faceted search
 * swaps it BY ID (theme.js ▸ updateProductList), while CategoryController
 * re-renders catalog/_partials/category-header.tpl on its own for that call —
 * neither one cares where the element sits in the page.
 *}
{extends file='catalog/listing/product-list.tpl'}

{block name='notifications'}
    {include file='_partials/notifications.tpl'}
    {* The Marketplace root keeps its full-bleed photo band. Every category
       below it draws the hero as a rounded card INSIDE the page width, with the
       breadcrumb above it — the owner's mockup (ex_twiza.jpeg, 2026-10-02).
       `is_root_category` is the core's own flag for that root, so the theme
       names no id, and it is still there when the faceted search re-renders
       the header, where no module variable is. *}
    {* ADR-329 — the Marketplace opened as Etsy opens its home: on its first,
       unfiltered page the module sets `ts_market` and the showcase takes the
       photo band's place; otherwise the band, as before. *}
    {if !empty($category.is_root_category) && !empty($ts_market)}
        {include file='catalog/_partials/tw-market-home.tpl'}
    {elseif !empty($category.is_root_category)}
        {include file='catalog/_partials/category-header.tpl' listing=$listing category=$category}
    {else}
        <div class="container tw-cat-top">
            {include file='_partials/breadcrumb.tpl' twBcTop=true}
            {include file='catalog/_partials/category-header.tpl' listing=$listing category=$category}
        </div>
    {/if}
{/block}

{block name='product_list_header'}
    {* §11.1 : sur la page d'entrée seulement, les deux blocs d'accès. Le
       drapeau vient du module, qui compare la catégorie courante à
       PS_HOME_CATEGORY — le thème ne porte aucun identifiant. *}
    {* Not under the showcase (ADR-329): its collections and univers already lead there. *}
    {if !empty($ts_is_marketplace) && empty($ts_market)}
        {include file='catalog/_partials/tw-entry-blocks.tpl'}
    {/if}
    {* La bande des étagères, sous le héros. HORS de #js-product-list-header
       pour la même raison que la rangée de vosums juste en dessous : la
       recherche à facettes réécrit cet élément sans repasser par le hook du
       module, et la bande disparaîtrait au premier clic sur un filtre.

       Aucune condition ici : le module ne pose `ts_shelf_strip` que sur une
       famille ou une de ses étagères, et le partial ne rend rien si la
       variable est vide. *}
    {include file='catalog/_partials/tw-shelf-strip.tpl'}

    {* ADR-328 §6 — « Parcourir par type »: round photos on a collection with
       no shelves, each opening this page filtered by that Type. Outside
       #js-product-list-header for the same reason as the strip above. *}
    {include file='module:twizatags/views/templates/hook/type_circles.tpl' circles=$ts_type_circles|default:[]}

    {* The main tags placed in THIS category, each opening the tag within it.
       Outside #js-product-list-header on purpose: the faceted search re-renders
       that element without the module's header hook, and the row would vanish
       at the first filter click. *}
    {include file='module:twizatags/views/templates/hook/tag_strip.tpl' tags=$ts_tag_strip|default:[]}
{/block}

{* « Sous-catégories » repeated what the page already offers, twice:
     - on a commercial family or one of its shelves the strip above lists the
       very same shelves (`ts_shelf_strip` is set there and nowhere else);
     - on the Marketplace root the family and universe chips are the way in.
   Everywhere else — « Univers du Maroc » and its rayons, « Nos Univers » — the
   list is the only door to the children, and it stays. Without the module both
   variables are absent and the list renders, exactly as before. *}
{block name='subcategory_list'}
    {assign var=twScByStrip value=(!empty($ts_shelf_strip))}
    {assign var=twScByChips value=(!empty($ts_is_marketplace) && (!empty($ts_families) || !empty($st_marketplace) || !empty($ts_universes)))}
    {if !$twScByStrip && !$twScByChips}
        {$smarty.block.parent}
    {/if}
{/block}

{* The active-filter chips show at every width — classic hid them below 768px,
   where a visitor most needs to see what is narrowing the list. *}
{block name='product_list_active_filters'}
    <div class="tw-chips-wrap">
        {$listing.rendered_active_filters nofilter}
    </div>
{/block}

{block name='product_list_footer'}
    {include file='catalog/_partials/category-footer.tpl' listing=$listing category=$category}
{/block}
