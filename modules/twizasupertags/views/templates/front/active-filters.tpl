{**
 * TWIZA Super Tags — what narrows a tag's page, above its products (phase 4).
 *
 * The theme's chips (active-filters.tpl of ps_facetedsearch): the value alone,
 * the facet in the accessible name, a × that removes it, and « clear all ».
 * Links, not buttons: nothing here needs JavaScript.
 *}
{if $st_facets.active|default:[]}
  <section id="js-active-search-filters" class="active_filters tw-chips"{if $language.is_rtl|default:0} dir="rtl"{/if}
           aria-label="{l s='Active filters' d='Modules.Twizasupertags.Shop'}">
    <ul class="tw-chips__list">
      {foreach from=$st_facets.active item=stA}
        <li class="filter-block tw-chips__item">
          <a class="tw-chip" href="{$stA.url|escape:'html':'UTF-8'}" rel="nofollow"
             aria-label="{l s='Remove the filter %facet%: %value%' d='Modules.Twizasupertags.Shop' sprintf=['%facet%' => $stA.facet, '%value%' => $stA.label]}">
            <span class="tw-chip__label">{$stA.label|escape:'html':'UTF-8'}</span>
            <svg class="tw-chip__x" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18"/></svg>
          </a>
        </li>
      {/foreach}
    </ul>
    <a class="tw-chips__clear" href="{$st_facets.clear_url|escape:'html':'UTF-8'}" rel="nofollow">{l s='Clear all' d='Modules.Twizasupertags.Shop'}</a>
  </section>
{else}
  <section id="js-active-search-filters" class="hide"></section>
{/if}
