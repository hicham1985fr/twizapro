{**
 * TWIZA Clair — the breadcrumb trail, decided ONCE.
 *
 * Both the visible breadcrumb (_partials/breadcrumb.tpl) and its structured
 * data (_partials/microdata/head-jsonld.tpl) include this file and print
 * `$twCrumbs`, so what a search engine reads is what a visitor sees — the same
 * names, the same links, in the same order.
 *
 * THE RULE, per page:
 *
 *   Catalogue (a category below the Marketplace root, a product, or a main tag
 *   within a place — twizasolidarity's tag page, whose page_name is « tag »):
 *     Accueil / Marketplace / <family or rayon or univers> / <shelf> …
 *     - « Accueil » is the site's home page — the Marketplace now has its own
 *       crumb, so the first one no longer has to stand in for it;
 *     - « Marketplace » is inserted after it, linking to the map's
 *       « marketplace » category (PS_HOME_CATEGORY by default);
 *     - a crumb the module lists in `ts_internal_crumbs` is dropped: today that
 *       is « Familles commerciales », a grouping, not a place. The theme
 *       compares URLs, so it names no category id;
 *     - a crumb already pointing at the Marketplace is not repeated.
 *
 *   Everything else (CMS pages, account, contact…): unchanged — the first
 *   crumb keeps linking to the Marketplace, as decided on 2026-07-13.
 *
 *   The Marketplace root itself has one crumb and classic hides a depth-1
 *   breadcrumb, so it is left alone too.
 *
 * Without twizasolidarity nothing is dropped; without twizacontent the
 * Marketplace link falls back to category 2, as everywhere else in the theme.
 *}
{assign var=twCrLinks value=$breadcrumb.links|default:[]}
{assign var=twCrMkUrl value=$link->getCategoryLink($twiza_map.marketplace|default:2)}
{if $language.iso_code == 'ar'}{assign var=twCrMkName value='السوق'}{else}{assign var=twCrMkName value='Marketplace'}{/if}
{assign var=twCrHidden value=$ts_internal_crumbs|default:[]}
{assign var=twCrCatalogue value=(($page.page_name == 'category' || $page.page_name == 'product' || $page.page_name == 'tag') && $twCrLinks|count > 1)}

{assign var=twCrOut value=[]}
{foreach from=$twCrLinks item=twCr name=twCrLoop}
  {if $smarty.foreach.twCrLoop.first}
    {if $twCrCatalogue}
      {append var=twCrOut value=['title' => $twCr.title, 'url' => $twCr.url]}
      {append var=twCrOut value=['title' => $twCrMkName, 'url' => $twCrMkUrl]}
    {else}
      {append var=twCrOut value=['title' => $twCr.title, 'url' => $twCrMkUrl]}
    {/if}
  {elseif $twCrCatalogue && (in_array($twCr.url, $twCrHidden) || $twCr.url == $twCrMkUrl)}
    {continue}
  {else}
    {append var=twCrOut value=['title' => $twCr.title, 'url' => $twCr.url]}
  {/if}
{/foreach}
{assign var=twCrumbs value=$twCrOut scope='parent'}
