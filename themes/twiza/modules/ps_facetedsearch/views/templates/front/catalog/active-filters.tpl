{**
 * TWIZA Clair — active filters (ps_facetedsearch override)
 *
 * The owner's mockup ex_twiza.jpeg (2026-10-02): a row of chips above the grid,
 * each with a ✕, and « Tout effacer » at the far end. Classic printed a grey
 * band titled « Filtres actifs » with « Type : Hanbel » entries.
 *
 * The module renders this file again at every filter click and the theme
 * swaps it in BY ID (#js-active-search-filters), so the id and the two hooks
 * classic's script listens to stay: `.js-search-link` (each chip is one —
 * following it removes that value) and `.js-search-filters-clear-all` with
 * its data-search-url. Nothing here needs a script of its own.
 *
 * A chip shows the value alone, as drawn; the facet's name is in its accessible
 * label, so « Hanbel » is still « remove the Type filter Hanbel » to a reader.
 *}
{assign var=twAfRTL value=($language.iso_code == 'ar')}
<section id="js-active-search-filters" class="{if $activeFilters|count}active_filters tw-chips{else}hide{/if}"{if $twAfRTL} dir="rtl"{/if}
         aria-label="{if $twAfRTL}عوامل التصفية النشطة{else}Filtres actifs{/if}">
  {if $activeFilters|count}
    <ul class="tw-chips__list">
      {foreach from=$activeFilters item="filter"}
        {block name='active_filters_item'}
          <li class="filter-block tw-chips__item">
            <a class="js-search-link tw-chip" href="{$filter.nextEncodedFacetsURL}" rel="nofollow"
               aria-label="{if $twAfRTL}إزالة عامل التصفية {$filter.facetLabel} : {$filter.label}{else}Retirer le filtre {$filter.facetLabel} : {$filter.label}{/if}">
              <span class="tw-chip__label">{$filter.label}</span>
              <svg class="tw-chip__x" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18"/></svg>
            </a>
          </li>
        {/block}
      {/foreach}
    </ul>
    <button type="button" class="js-search-filters-clear-all tw-chips__clear" data-search-url="{$clear_all_link}">
      {if $twAfRTL}مسح الكل{else}Tout effacer{/if}
    </button>
  {/if}
</section>
