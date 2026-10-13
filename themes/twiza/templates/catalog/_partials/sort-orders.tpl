{**
 * TWIZA — the sort, as Etsy offers it (owner, 2026-10-12, Marketplace step 2).
 *
 * Five choices, in Etsy's order and words: Pertinence, Prix le plus bas,
 * Prix le plus élevé, Plus récents, Meilleures ventes. Name A→Z and the two
 * « Référence » sorts are dropped: a buyer does not shop by SKU.
 *
 * Every choice except « Plus récents » is one the listing already offered
 * ($listing.sort_orders), so its URL is the provider's own. ps_facetedsearch
 * only lists the date sort on « new products » but honours it everywhere, as
 * does the core search (measured: /2-accueil?order=product.date_add.desc
 * returns the four newest products first). Its URL is therefore the price
 * sort's with the order swapped — the same page, the same filters, the same
 * `js-search-link` the faceted script follows by ajax.
 *
 * A listing that does not offer a sort keeps it out. The search page offers
 * all five since it has filters (ps_facetedsearch's list, 2026-10-13); the
 * core search alone had no « Ventes ».
 *
 * Kept from classic for ps_facetedsearch and theme.js: .products-sort-order,
 * .select-title (data-toggle="dropdown"), .select-list.js-search-link.
 *}
{assign var=twSoRTL value=($language.iso_code == 'ar')}
{if $twSoRTL}
  {assign var=twSoNames value=['position' => 'الأكثر صلة', 'price.asc' => 'السعر تصاعديًا', 'price.desc' => 'السعر تنازليًا', 'date_add.desc' => 'الأحدث', 'sales.desc' => 'الأكثر مبيعاً']}
{else}
  {assign var=twSoNames value=['position' => 'Le plus pertinent', 'price.asc' => 'Prix croissant', 'price.desc' => 'Prix décroissant', 'date_add.desc' => 'Plus récents', 'sales.desc' => 'Meilleures ventes']}
{/if}

{assign var=twSoBy value=[]}
{assign var=twSoCurrent value=''}
{foreach from=$sort_orders item=twSo}
  {if $twSo.field == 'position'}{assign var=twSoKey value='position'}{else}{assign var=twSoKey value=$twSo.field|cat:'.'|cat:$twSo.direction}{/if}
  {if isset($twSoNames[$twSoKey])}
    {$twSoBy[$twSoKey] = ['url' => $twSo.url, 'current' => $twSo.current]}
    {if $twSo.current}{assign var=twSoCurrent value=$twSoKey}{/if}
  {/if}
{/foreach}

{if isset($twSoBy['price.asc']) && !isset($twSoBy['date_add.desc'])}
  {assign var=twSoNewest value=$twSoBy['price.asc'].url|regex_replace:'/([?&]order=)[^&#]*/':'${1}product.date_add.desc'}
  {assign var=twSoIsNewest value=(isset($smarty.get.order) && $smarty.get.order == 'product.date_add.desc')}
  {$twSoBy['date_add.desc'] = ['url' => $twSoNewest, 'current' => $twSoIsNewest]}
  {if $twSoIsNewest}{assign var=twSoCurrent value='date_add.desc'}{/if}
{/if}

<span class="sort-by">{if $twSoRTL}ترتيب حسب:{else}Trier par :{/if}</span>
<div class="products-sort-order dropdown">
  <button class="btn-unstyle select-title" rel="nofollow" data-toggle="dropdown"
          aria-label="{if $twSoRTL}اختيار الترتيب{else}Choisir le tri{/if}" aria-haspopup="true" aria-expanded="false">
    {if $twSoCurrent}{$twSoNames[$twSoCurrent]}{else}{$twSoNames['position']}{/if}
    <i class="material-icons float-xs-right">&#xE5C5;</i>
  </button>
  <div class="dropdown-menu">
    {foreach from=['position', 'price.asc', 'price.desc', 'date_add.desc', 'sales.desc'] item=twSoKey}
      {if isset($twSoBy[$twSoKey])}
        <a rel="nofollow" href="{$twSoBy[$twSoKey].url}" class="select-list js-search-link{if $twSoBy[$twSoKey].current} current{/if}">{$twSoNames[$twSoKey]}</a>
      {/if}
    {/foreach}
  </div>
</div>
