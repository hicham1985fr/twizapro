{**
 * TWIZA Clair — search override: clean pill with inline SVG magnifier.
 *
 * The placeholder and the label are inline-bilingual: the core catalogue has no
 * Arabic for these strings, so {l s=} printed the French « Rechercher… » on the
 * Arabic site — the one bit of French left in the Arabic header.
 *
 * 2026-10-12 — AS ON ETSY (owner, Marketplace step 4):
 *   · a submit button at the end of the pill, the way Etsy's orange one is;
 *   · suggestions while typing — words, categories, products — from
 *     twizakeywords' `suggest` endpoint, drawn by custom.4.js ▸ searchSuggest
 *     as an ARIA 1.2 combobox (the input owns a listbox, arrows move, Enter
 *     opens, Escape closes). The words it needs travel on data-* in the page's
 *     language. Without JavaScript the form is a plain GET to the search page;
 *   · the input is type="search", not "text": ps_searchbar's own jQuery UI
 *     autocomplete binds `#search_widget input[type=text]`, and two dropdowns
 *     under one box is what that would draw.
 *}
{assign var=twsIsRTL value=false}
{if $language.iso_code == 'ar'}{assign var=twsIsRTL value=true}{/if}
{if $twsIsRTL}
  {assign var=twsPlaceholder value='ابحث عن منتج، صنف، عالم…'}
  {assign var=twsLabel value='بحث'}
{else}
  {assign var=twsPlaceholder value='Rechercher une création, un savoir-faire…'}
  {assign var=twsLabel value={l s='Search' d='Shop.Theme.Catalog'}}
{/if}
<div id="search_widget" class="search-widgets tw-searchbar" data-search-controller-url="{$search_controller_url}"
     data-suggest-url="{$link->getModuleLink('twizakeywords', 'suggest')|escape:'html':'UTF-8'}"
     data-t-words="{if $twsIsRTL}عمليات بحث مقترحة{else}Recherches suggérées{/if}"
     data-t-categories="{if $twsIsRTL}الأصناف{else}Catégories{/if}"
     data-t-products="{if $twsIsRTL}منتجات{else}Créations{/if}"
     data-t-all="{if $twsIsRTL}عرض كل النتائج (%n%) لـ «%q%»{else}Voir les %n% résultats pour « %q% »{/if}"
     data-t-none="{if $twsIsRTL}لا اقتراحات. اضغط Enter للبحث عن «%q%».{else}Aucune suggestion. Appuyez sur Entrée pour chercher « %q% ».{/if}">
  <form method="get" action="{$search_controller_url}" role="search">
    <input type="hidden" name="controller" value="search">
    <svg class="tw-search-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg>
    <input type="search" name="s" value="{$search_string}" placeholder="{$twsPlaceholder}" aria-label="{$twsLabel}"
           autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="search">
    {* 2026-10-13 — « × » empties the box, shown only while it holds text
       (custom.4.js ▸ searchClear). *}
    <button type="button" class="tw-search-clear" aria-label="{if $twsIsRTL}مسح البحث{else}Effacer la recherche{/if}"{if !$search_string} hidden{/if}>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M7 7l10 10M17 7 7 17"></path></svg>
    </button>
    <button type="submit" class="tw-search-go" aria-label="{$twsLabel}">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="6.5"></circle><path d="m20 20-4-4"></path></svg>
    </button>
  </form>
</div>
