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
 * Safe to move: #js-product-list-header keeps its id, and the faceted search
 * swaps it BY ID (theme.js ▸ updateProductList), while CategoryController
 * re-renders catalog/_partials/category-header.tpl on its own for that call —
 * neither one cares where the element sits in the page.
 *}
{extends file='catalog/listing/product-list.tpl'}

{block name='notifications'}
    {include file='_partials/notifications.tpl'}
    {include file='catalog/_partials/category-header.tpl' listing=$listing category=$category}
{/block}

{block name='product_list_header'}
    {* §11.1 : sur la page d'entrée seulement, les deux blocs d'accès. Le
       drapeau vient du module, qui compare la catégorie courante à
       PS_HOME_CATEGORY — le thème ne porte aucun identifiant. *}
    {if !empty($ts_is_marketplace)}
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

    {* The main tags placed in THIS category, each opening the tag within it.
       Outside #js-product-list-header on purpose: the faceted search re-renders
       that element without the module's header hook, and the row would vanish
       at the first filter click. *}
    {include file='module:twizasolidarity/views/templates/hook/tag_strip.tpl' tags=$ts_tag_strip|default:[]}
{/block}

{block name='product_list_footer'}
    {include file='catalog/_partials/category-footer.tpl' listing=$listing category=$category}
{/block}
