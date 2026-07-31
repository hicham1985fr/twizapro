{**
 * TWIZA Clair — Header (single-tier, sticky)
 * Composed from real PrestaShop modules via {widget}.
 *}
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
          <a class="tw-brand__name" href="{$urls.base_url}">{$shop.name}</a>
        {/if}
      </div>
    {/block}

    {block name='header_nav'}
      <nav class="tw-nav" aria-label="{l s='Main menu' d='Shop.Theme.Global'}">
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

        <div class="tw-search">{widget name='ps_searchbar'}</div>

        <a class="tw-iconbtn" href="{if isset($customer.is_logged) && $customer.is_logged}{$urls.pages.my_account}{else}{$urls.pages.authentication}{/if}" aria-label="{l s='Sign in' d='Shop.Theme.Actions'}">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"></circle><path d="M4 20c0-3.6 3.6-6 8-6s8 2.4 8 6"></path></svg>
        </a>

        <a class="tw-iconbtn" href="{$link->getModuleLink('blockwishlist', 'lists')}" aria-label="{l s='Wishlist' d='Modules.Blockwishlist.Shop'}">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20s-7-4.6-7-9.3A3.7 3.7 0 0 1 12 8a3.7 3.7 0 0 1 7-2.3c0 4.7-7 9.3-7 9.3Z"></path></svg>
        </a>

        <div class="tw-cart">{widget name='ps_shoppingcart'}</div>

        <button class="tw-burger" id="tw-burger" type="button" aria-label="{l s='Menu' d='Shop.Theme.Global'}" aria-expanded="false">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"></path></svg>
        </button>
      </div>
    {/block}

  </div>
</header>
