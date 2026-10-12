{**
 * TWIZA Clair — Header (fixed): the main bar, and the collection bar under it (ADR-330)
 * Composed from real PrestaShop modules via {widget}.
 *}
{* The header's own labels are screen-reader text, and the core catalogue
   translations have no Arabic for them — {l s=} rendered them in English on the
   Arabic site. Same inline dictionary the footer and the custom pages use; the
   XLF migration is still deferred, so don't wait for it. *}
{assign var=twhIsRTL value=false}
{if $language.iso_code == 'ar'}{assign var=twhIsRTL value=true}{/if}
{if $twhIsRTL}
  {assign var=twhNav   value='القائمة الرئيسية'}
  {assign var=twhLogin value='تسجيل الدخول'}
  {assign var=twhWish  value='قائمة الرغبات'}
  {assign var=twhMenu  value='القائمة'}
  {assign var=twhSearch value='بحث'}
{else}
  {assign var=twhNav   value={l s='Main menu' d='Shop.Theme.Global'}}
  {assign var=twhLogin value={l s='Sign in' d='Shop.Theme.Actions'}}
  {assign var=twhWish  value={l s='Wishlist' d='Modules.Blockwishlist.Shop'}}
  {assign var=twhMenu  value={l s='Menu' d='Shop.Theme.Global'}}
  {assign var=twhSearch value='Rechercher'}
{/if}

{block name='header_banner'}
  <div class="header-banner">
    {hook h='displayBanner'}
  </div>
{/block}

<header class="tw-header" id="tw-header">
  <div class="tw-header__inner">

    {block name='header_logo'}
      {* renderLogo outputs its own <a>, so this wrapper must NOT be an anchor
         (nested <a> is invalid and the parser would split it into an extra grid child). *}
      <div class="tw-brand">
        {if $shop.logo_details}
          {if $page.page_name == 'index'}<h1 class="tw-brand__h1">{renderLogo}</h1>{else}{renderLogo}{/if}
        {else}
          <a class="tw-brand__name" href="{$urls.pages.index}">{$shop.name}</a>
        {/if}
      </div>
    {/block}

    {block name='header_nav'}
      <nav class="tw-nav" aria-label="{$twhNav}">
        {widget name='ps_mainmenu'}
        {* mobile-only language switcher, lives at the foot of the burger drawer
           (the top-bar copy is hidden on mobile to free space — see twiza.3.css) *}
        <div class="tw-nav__lang">{widget name='ps_languageselector'}</div>
      </nav>
    {/block}

    {block name='header_actions'}
      <div class="tw-actions">
        {block name='header_lang'}
          <div class="tw-lang">{widget name='ps_languageselector'}</div>
        {/block}

        <div class="tw-search" id="tw-search">{widget name='ps_searchbar'}</div>

        {* Below 1 240px the box has no room in the bar (it was simply hidden
           before 2026-10-12): this button opens it as a row under the header,
           the way Etsy keeps search one tap away on a phone. *}
        <button class="tw-iconbtn tw-search-open" id="tw-search-open" type="button" aria-label="{$twhSearch}" aria-controls="tw-search" aria-expanded="false">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg>
        </button>

        <a class="tw-iconbtn" href="{if isset($customer.is_logged) && $customer.is_logged}{$urls.pages.my_account}{else}{$urls.pages.authentication}{/if}" aria-label="{$twhLogin}">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"></circle><path d="M4 20c0-3.6 3.6-6 8-6s8 2.4 8 6"></path></svg>
        </a>

        {* The heart opens the favourites drawer over the current page rather
           than navigating to the wishlist — the 13 August UX report is explicit
           about that. The href stays as the no-JavaScript fallback; custom.4.js
           takes the click when it can do better. *}
        <a class="tw-iconbtn tw-iconbtn--fav" id="tw-fav-open"
           href="{$link->getModuleLink('blockwishlist', 'lists')}" aria-label="{$twhWish}">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20s-7-4.6-7-9.3A3.7 3.7 0 0 1 12 8a3.7 3.7 0 0 1 7-2.3c0 4.7-7 9.3-7 9.3Z"></path></svg>
          <span class="tw-iconbtn__badge" data-fav-badge hidden>0</span>
        </a>

        <div class="tw-cart">{widget name='ps_shoppingcart'}</div>

        <button class="tw-burger" id="tw-burger" type="button" aria-label="{$twhMenu}" aria-expanded="false">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"></path></svg>
        </button>
      </div>
    {/block}

  </div>

  {* ADR-330 — the collections, as Etsy lists its sections under its header:
     a second row INSIDE the fixed header, under PrestaShop's main menu,
     which stays as it is. Set by twizatags; absent, nothing is drawn and the
     page keeps its old offset (see --tw-top in twiza.4.css). *}
  {include file='module:twizatags/views/templates/hook/collection_bar.tpl' collections=$ts_collection_bar|default:[]}
  {* ADR-333 — the Super Tags of a type shown « under the header », set by
     twizasupertags, in the same row and classes. Never two rows: the old
     bar wins if twizatags is ever switched back on. *}
  {if empty($ts_collection_bar)}
    {include file='module:twizasupertags/views/templates/hook/header_bar.tpl' bar=$st_header_bar|default:[]}
  {/if}
</header>

{include file='_partials/tw-favorites.tpl'}
