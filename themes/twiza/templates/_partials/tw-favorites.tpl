{**
 * TWIZA Clair — the favourites drawer.
 *
 * Rendered once per page from the header, empty. Its body arrives from
 * twizacontent's `favorites` controller the first time it is opened, so the
 * markup here is only the shell: backdrop, panel, title, close button.
 *
 * The 13 August UX report: clicking the header heart must NOT go to a wishlist
 * page — it opens this, over the page, and closes on the X, on a click
 * outside, or on Escape, with no reload. The header link keeps its href all
 * the same, so the page still works with JavaScript off; custom.4.js
 * intercepts it when it can do better.
 *
 * Both endpoints the JS needs travel as data attributes rather than a global,
 * because a global would have to be printed on every page whether or not the
 * drawer is used.
 *}
{assign var=twfIsRTL value=false}
{if $language.iso_code == 'ar'}{assign var=twfIsRTL value=true}{/if}

{if $twfIsRTL}
  {assign var=twfTitle value='المفضلة'}
  {assign var=twfClose value='إغلاق'}
  {assign var=twfWait  value='جارٍ التحميل…'}
{else}
  {assign var=twfTitle value='Mes favoris'}
  {assign var=twfClose value='Fermer'}
  {assign var=twfWait  value='Chargement…'}
{/if}

<div class="tw-fav" id="tw-fav" hidden
     data-fav-url="{$link->getModuleLink('twizacontent', 'favorites')|escape:'html':'UTF-8'}"
     data-fav-token="{$static_token}">

  <div class="tw-fav__backdrop" data-fav-close></div>

  <aside class="tw-fav__panel" role="dialog" aria-modal="true" aria-labelledby="tw-fav-title">
    <header class="tw-fav__head">
      <h2 class="tw-fav__title" id="tw-fav-title">
        {$twfTitle}
        <span class="tw-fav__count" data-fav-count hidden>0</span>
      </h2>
      <button class="tw-fav__close" type="button" data-fav-close aria-label="{$twfClose}">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"></path></svg>
      </button>
    </header>

    <div class="tw-fav__body" data-fav-body>
      <p class="tw-fav__loading">{$twfWait}</p>
    </div>
  </aside>
</div>
