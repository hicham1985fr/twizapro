{**
 * TWIZA Clair — Product control bar
 *
 * Brief « Améliorations design de la Marketplace », point 5:
 *   « Afficher clairement le nombre de créations, le tri et un bouton
 *     "Afficher les filtres" pour renforcer la lisibilité et préparer le
 *     responsive. »
 *
 * Three differences from classic's products-selection:
 *   - the count reads « N créations », not « Il y a N produits. » — the brief
 *     and the mockup both name the unit « créations » (an artisan marketplace
 *     sells pieces, not SKUs);
 *   - « Afficher les filtres » renders at EVERY breakpoint. Classic hides it
 *     from md up (hidden-md-up) because the sidebar is always open there; here
 *     it collapses the sidebar so the gallery can run full width. It keeps the
 *     js-search-toggler class so classic's own mobile drawer still binds to it;
 *   - the count and the sort sit on one flex row that wraps cleanly instead of
 *     a 5/7 bootstrap split that left a hole at laptop widths.
 *
 * Mockup ex_twiza.jpeg (2026-10-02): the row now opens with the category's name
 * in the heading face, the count under it, and « Trier par » + the filter switch
 * at the far end — one row from tablet up, stacked on a phone.
 *
 * ⚠ ps_facetedsearch replaces this whole element (#js-product-list-top) on every
 * filter click, with this same file rendered by the controller. Anything bound
 * to an element in here must be bound by delegation (see custom.4.js ▸
 * filterToggle), or it dies at the first click.
 *}
{assign var=twPtIsRTL value=($language.iso_code == 'ar')}
{assign var=twPtCount value=$listing.pagination.total_items}
<div id="js-product-list-top" class="row products-selection tw-ctrlbar"{if $twPtIsRTL} dir="rtl"{/if}>

  {* The mockup's one row: the current category's name with its count on the
     start side, sort and the filter switch on the end side. The name is read
     from `$category`, which CategoryController assigns in init() — before the
     faceted search asks for this file again — so it survives a filter click.
     Other listings (search, new products…) have no category: count alone. *}
  <div class="tw-ctrlbar__head">
    {if $page.page_name == 'category' && !empty($category.name)}
      <h2 class="tw-ctrlbar__title">{$category.name}</h2>
    {/if}
    <p class="tw-ctrlbar__count">
    {block name='product_count'}
      <span class="tw-ctrlbar__n">
        {if $twPtIsRTL}
          {if $twPtCount > 1}{$twPtCount} إبداعاً{elseif $twPtCount == 1}إبداع واحد{else}لا توجد إبداعات{/if}
        {else}
          {if $twPtCount > 1}{$twPtCount} créations{elseif $twPtCount == 1}1 création{else}Aucune création{/if}
        {/if}
      </span>
    {/block}
    </p>
  </div>

  <div class="tw-ctrlbar__tools">
    {block name='sort_by'}
      <div class="tw-ctrlbar__sort">
        {include file='catalog/_partials/sort-orders.tpl' sort_orders=$listing.sort_orders}
      </div>
    {/block}

    {if !empty($listing.rendered_facets)}
      <button id="search_filter_toggler"
              class="btn btn-secondary js-search-toggler tw-ctrlbar__filters"
              type="button"
              aria-expanded="true"
              data-label-show="{if $twPtIsRTL}إظهار عوامل التصفية{else}Afficher les filtres{/if}"
              data-label-hide="{if $twPtIsRTL}إخفاء عوامل التصفية{else}Masquer les filtres{/if}">
        <svg class="tw-ctrlbar__ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M3 6h18M6 12h12M10 18h4"/></svg>
        <span class="tw-ctrlbar__filters-label">{if $twPtIsRTL}إظهار عوامل التصفية{else}Afficher les filtres{/if}</span>
      </button>
    {/if}
  </div>

  {* « عرض 1-12 من 934 » — the range is two numbers welded by a hyphen, and in an
     Arabic paragraph that hyphen is an ES separator, which bidi only lets bind to
     EUROPEAN numbers. After an Arabic letter the digits are ARABIC numbers, so the
     hyphen drops out, resolves RTL, and the two halves swap: « 12-1 ». One <bdi>
     around the range restores it; the sentence itself stays RTL. *}
  <div class="tw-ctrlbar__showing hidden-md-up">
    {capture name='twShowing'}{l s='Showing %from%-%to% of %total% item(s)' d='Shop.Theme.Catalog' sprintf=[
      '%from%' => $listing.pagination.items_shown_from,
      '%to%'   => $listing.pagination.items_shown_to,
      '%total%'=> $listing.pagination.total_items
    ]}{/capture}
    {$smarty.capture.twShowing|regex_replace:'/(\d+[-\x{2013}]\d+)/u':'<bdi>$1</bdi>' nofilter}
  </div>
</div>
