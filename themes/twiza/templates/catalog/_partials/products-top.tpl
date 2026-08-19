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
 *}
{assign var=twPtIsRTL value=($language.iso_code == 'ar')}
{assign var=twPtCount value=$listing.pagination.total_items}
<div id="js-product-list-top" class="row products-selection tw-ctrlbar"{if $twPtIsRTL} dir="rtl"{/if}>

  <div class="tw-ctrlbar__count">
    {block name='product_count'}
      <svg class="tw-ctrlbar__ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M3 6h18M6 12h12M10 18h4"/></svg>
      <span class="tw-ctrlbar__n">
        {if $twPtIsRTL}
          {if $twPtCount > 1}{$twPtCount} إبداعاً{elseif $twPtCount == 1}إبداع واحد{else}لا توجد إبداعات{/if}
        {else}
          {if $twPtCount > 1}{$twPtCount} créations{elseif $twPtCount == 1}1 création{else}Aucune création{/if}
        {/if}
      </span>
    {/block}
  </div>

  <div class="tw-ctrlbar__tools">
    {block name='sort_by'}
      {include file='catalog/_partials/sort-orders.tpl' sort_orders=$listing.sort_orders}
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

  <div class="tw-ctrlbar__showing hidden-md-up">
    {l s='Showing %from%-%to% of %total% item(s)' d='Shop.Theme.Catalog' sprintf=[
      '%from%' => $listing.pagination.items_shown_from,
      '%to%'   => $listing.pagination.items_shown_to,
      '%total%'=> $listing.pagination.total_items
    ]}
  </div>
</div>
