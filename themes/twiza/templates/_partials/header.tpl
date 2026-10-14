{**
 * TWIZA Clair — Header (fixed), as on Etsy (owner, 2026-10-13, step 1)
 *
 * Two rows on every page:
 *   1 · logo, « Catégories », a wide search pill, then « Se connecter »,
 *       « Vendre sur Twiza », the language, favourites and the cart;
 *   2 · PrestaShop's main menu, every item kept, centred under it.
 * Under 1 024px row 1 is the logo and the action icons, and row 2 is the
 * burger beside a full-width search; the main menu opens from the burger.
 * The pattern is Etsy's; the logo, the colours and the words are TWIZA's.
 *
 * « Catégories » (desktop) and the burger (below 1 024px) open the categories
 * menu, _partials/tw-categories.tpl (step 2), which also holds the Super
 * Tags that used to be a row under the header (owner's choice, 2026-10-13).
 * Composed from real PrestaShop modules via {widget}, as before.
 *}
{* The header's own labels: the core catalogue has no Arabic for them, so the
   same inline dictionary the footer and the custom pages use. *}
{assign var=twhIsRTL value=false}
{if $language.iso_code == 'ar'}{assign var=twhIsRTL value=true}{/if}
{assign var=twhLogged value=(isset($customer.is_logged) && $customer.is_logged)}
{if $twhIsRTL}
  {assign var=twhNav    value='القائمة الرئيسية'}
  {assign var=twhLogin  value='تسجيل الدخول'}
  {assign var=twhAcct   value='حسابي'}
  {assign var=twhWish   value='المفضّلة'}
  {assign var=twhMenu   value='القائمة'}
  {assign var=twhCats   value='التصنيفات'}
  {assign var=twhSell   value='بِع على تويزا'}
{else}
  {assign var=twhNav    value='Menu principal'}
  {assign var=twhLogin  value='Se connecter'}
  {assign var=twhAcct   value='Mon compte'}
  {assign var=twhWish   value='Favoris'}
  {assign var=twhMenu   value='Menu'}
  {assign var=twhCats   value='Catégories'}
  {assign var=twhSell   value='Vendre sur Twiza'}
{/if}
{assign var=twhAcctUrl value=$urls.pages.authentication}
{if $twhLogged}{assign var=twhAcctUrl value=$urls.pages.my_account}{/if}
{assign var=twhSellUrl value=$link->getModuleLink('twizacontent','partner')}

{block name='header_banner'}
  <div class="header-banner">
    {hook h='displayBanner'}
  </div>
{/block}

<header class="tw-header" id="tw-header">
  <div class="tw-header__inner">

    {* Under 1 024px only: opens the categories drawer, the main menu at its foot. *}
    <button class="tw-burger" id="tw-burger" type="button" aria-label="{$twhMenu}" aria-expanded="false" aria-controls="tw-cats" aria-haspopup="dialog">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M4 7h16M4 12h16M4 17h16"></path></svg>
    </button>

    {block name='header_logo'}
      {* renderLogo outputs its own <a>, so this wrapper must NOT be an anchor. *}
      <div class="tw-brand">
        {if $shop.logo_details}
          {if $page.page_name == 'index'}<h1 class="tw-brand__h1">{renderLogo}</h1>{else}{renderLogo}{/if}
        {else}
          <a class="tw-brand__name" href="{$urls.pages.index}">{$shop.name}</a>
        {/if}
      </div>
    {/block}

    {* Desktop only: opens the categories menu; the href is the no-JavaScript
       path, to the Marketplace. *}
    <a class="tw-catbtn" id="tw-catbtn" role="button" aria-expanded="false" aria-controls="tw-cats" aria-haspopup="dialog" href="{$link->getCategoryLink($twiza_map.marketplace|default:2)}">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M4 7h16M4 12h16M4 17h16"></path></svg>
      <span>{$twhCats}</span>
    </a>

    <div class="tw-search" id="tw-search">{widget name='ps_searchbar'}</div>

    {block name='header_actions'}
      <div class="tw-actions">
        {* « Se connecter » as words from 1 024px, a person icon below it. *}
        <a class="tw-signin" href="{$twhAcctUrl}">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="8" r="4"></circle><path d="M4 20c0-3.6 3.6-6 8-6s8 2.4 8 6"></path></svg>
          <span class="tw-signin__txt">{if $twhLogged}{$twhAcct}{else}{$twhLogin}{/if}</span>
        </a>

        <a class="tw-sell" href="{$twhSellUrl}">{$twhSell}</a>

        {block name='header_lang'}
          <div class="tw-lang">{widget name='ps_languageselector'}</div>
        {/block}

        {* The heart opens the favourites drawer over the current page; the href
           stays as the no-JavaScript fallback (custom.4.js takes the click). *}
        <a class="tw-iconbtn tw-iconbtn--fav" id="tw-fav-open"
           href="{$link->getModuleLink('blockwishlist', 'lists')}" aria-label="{$twhWish}">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 20s-7-4.6-7-9.3A3.7 3.7 0 0 1 12 8a3.7 3.7 0 0 1 7-2.3c0 4.7-7 9.3-7 9.3Z"></path></svg>
          <span class="tw-iconbtn__badge" data-fav-badge hidden>0</span>
        </a>

        <div class="tw-cart">{widget name='ps_shoppingcart'}</div>
      </div>
    {/block}
  </div>

  {block name='header_nav'}
    {* Row 2: the main menu, every item kept (owner, 2026-10-13). Under
       1 024px it is not drawn here: its links are copied to the foot of the
       categories drawer. *}
    <nav class="tw-nav" id="tw-nav" aria-label="{$twhNav}">
      {widget name='ps_mainmenu'}
    </nav>
  {/block}

  {* The categories menu (step 2). ADR-330 / ADR-333's row under the header
     — the collections, or the Super Tags of a type — is now its
     « Sélections » entry (owner, 2026-10-13). *}
  {include file='_partials/tw-categories.tpl'}
</header>

{* ADR-341 — the chosen collections, under the header, in the page's flow. *}
{include file='_partials/tw-toprow.tpl'}

{include file='_partials/tw-favorites.tpl'}
