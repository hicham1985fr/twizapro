{**
 * TWIZA Super Tags — the filter beside a tag's products (phase 4).
 *
 * The theme's own panel markup (themes/twiza/modules/ps_facetedsearch/…/
 * facets.tpl): #search_filters, .tw-facets, .tw-facet accordions with a
 * <button> title, and the link rows of .tw-facet__nav — so it looks and folds
 * like a category page's. Every value is a LINK (add / remove it); nothing
 * posts, so it works without JavaScript and an address can be shared.
 *}
{assign var=stRtl value=($language.is_rtl|default:0)}
<div id="search_filters" class="tw-facets tw-stag-facets"{if $stRtl} dir="rtl"{/if}>
  <div class="tw-facets__head">
    <span class="tw-facets__title">
      <svg class="tw-facets__ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M3 6h18M6 12h12M10 18h4"/></svg>
      {l s='Filters' d='Modules.Twizasupertags.Shop'}
    </span>
    {if $st_facets.any}
      <a class="tw-facets__reset" href="{$st_facets.clear_url|escape:'html':'UTF-8'}" rel="nofollow">{l s='Clear all' d='Modules.Twizasupertags.Shop'}</a>
    {else}
      <span class="tw-facets__reset tw-facets__reset--off" aria-hidden="true">{l s='Clear all' d='Modules.Twizasupertags.Shop'}</span>
    {/if}
  </div>

  {* what is active shows above the products, as on a category page: active-filters.tpl *}
  {foreach from=$st_facets.facets item=stF}
    <section class="facet clearfix tw-facet is-open{if $stF.active} has-active{/if}" data-type="feature" data-name="{$stF.key|escape:'html':'UTF-8'}">
      <h3 class="tw-facet__title">
        <button type="button" class="tw-facet__toggle" id="st_facet_btn_{$stF.key|escape:'html':'UTF-8'}" aria-expanded="true" aria-controls="st_facet_{$stF.key|escape:'html':'UTF-8'}">
          <span class="h6 facet-title">{$stF.label|escape:'html':'UTF-8'}</span>
          <svg class="tw-facet__chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M6 9l6 6 6-6"/></svg>
        </button>
      </h3>
      <ul id="st_facet_{$stF.key|escape:'html':'UTF-8'}" class="tw-facet__list" aria-labelledby="st_facet_btn_{$stF.key|escape:'html':'UTF-8'}">
        {foreach from=$stF.values item=stV}
          <li>
            <a class="facet-label tw-facet__nav{if $stV.active} active{/if}" href="{$stV.url|escape:'html':'UTF-8'}" rel="nofollow"{if $stV.active} aria-current="true"{/if}>
              <span class="custom-checkbox" aria-hidden="true"><input type="checkbox" tabindex="-1"{if $stV.active} checked{/if} disabled><span><i class="material-icons rtl-no-flip checkbox-checked">&#xE5CA;</i></span></span>
              <span class="tw-facet__navname">{$stV.name|escape:'html':'UTF-8'}</span>
              <span class="magnitude">({$stV.count|intval})</span>
            </a>
          </li>
        {/foreach}
      </ul>
    </section>
  {/foreach}

  {if $st_facets.price}
    <section class="facet clearfix tw-facet is-open{if $st_facets.price.active} has-active{/if}" data-type="price" data-name="price">
      <h3 class="tw-facet__title">
        <button type="button" class="tw-facet__toggle" id="st_facet_btn_price" aria-expanded="true" aria-controls="st_facet_price">
          <span class="h6 facet-title">{$st_facets.price.label|escape:'html':'UTF-8'}</span>
          <svg class="tw-facet__chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M6 9l6 6 6-6"/></svg>
        </button>
      </h3>
      <div id="st_facet_price" class="tw-facet__list">
        <form method="get" action="{$st_facets.price.action|escape:'html':'UTF-8'}" class="tw-stag-price">
          {foreach from=$st_facets.price.keep key=stK item=stVal}
            <input type="hidden" name="{$stK|escape:'html':'UTF-8'}" value="{$stVal|escape:'html':'UTF-8'}">
          {/foreach}
          <label class="tw-stag-price__field">
            <span>{l s='From' d='Modules.Twizasupertags.Shop'}</span>
            <input type="number" name="prix_min" min="{$st_facets.price.lo|intval}" max="{$st_facets.price.hi|intval}" step="1" value="{$st_facets.price.min|intval}" inputmode="numeric">
          </label>
          <label class="tw-stag-price__field">
            <span>{l s='To' d='Modules.Twizasupertags.Shop'}</span>
            <input type="number" name="prix_max" min="{$st_facets.price.lo|intval}" max="{$st_facets.price.hi|intval}" step="1" value="{$st_facets.price.max|intval}" inputmode="numeric">
          </label>
          <button type="submit" class="btn btn-secondary tw-stag-price__go">{l s='Apply' d='Modules.Twizasupertags.Shop'}</button>
        </form>
        <p class="tw-stag-price__range">{l s='Prices on this page: %from% – %to%' d='Modules.Twizasupertags.Shop' sprintf=['%from%' => $st_facets.price.lo, '%to%' => $st_facets.price.hi]}</p>
      </div>
    </section>
  {/if}
</div>
