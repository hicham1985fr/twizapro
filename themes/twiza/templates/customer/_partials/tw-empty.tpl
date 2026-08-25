{**
 * TWIZA Clair — the empty state an account page shows when it has nothing.
 *
 * Brief « Modifications UX Compte Client » (13 août 2026) §5: « Afficher un
 * état vide plus clair : "Vous n'avez aucun avoir disponible" + courte
 * explication » and « Continuer mes achats → CTA vers la Marketplace ».
 * Classic printed a one-line grey alert and left the customer at a dead end.
 *
 * Parameters
 *   twTitle  headline, already in the page's language
 *   twText   one sentence saying what would appear here
 *   twIcon   'slip' (avoir) or 'voucher' (bon de réduction)
 *   twRTL    true on the Arabic front
 *
 * The CTA is always the Marketplace, because on every page that includes this
 * the answer to "and now what?" is the same.
 *}
<div class="tw-empty">

  <span class="tw-empty__halo" aria-hidden="true">
    {if $twIcon == 'voucher'}
      <svg class="tw-empty__glyph" viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M40.5 27.5 27.5 40.5a2.6 2.6 0 0 1-3.7 0L8.4 25.1A2.6 2.6 0 0 1 7.6 23.2V9.6A2 2 0 0 1 9.6 7.6h13.6a2.6 2.6 0 0 1 1.9.8l15.4 15.4a2.6 2.6 0 0 1 0 3.7Z"/>
        <circle cx="15.5" cy="15.5" r="2.4"/>
      </svg>
    {else}
      <svg class="tw-empty__glyph" viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M7 18.5V15a2 2 0 0 1 2-2h30a2 2 0 0 1 2 2v3.5a3.5 3.5 0 0 0 0 7V29a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2v-3.5a3.5 3.5 0 0 0 0-7Z"/>
        <path d="M28 13v3M28 21v3M28 28v3" stroke-dasharray="0.1 5"/>
        <path d="m17 24.5 5-5"/>
        <circle cx="17.4" cy="19.6" r="1.1"/>
        <circle cx="21.6" cy="24.4" r="1.1"/>
      </svg>
    {/if}
    <span class="tw-empty__spark tw-empty__spark--a"></span>
    <span class="tw-empty__spark tw-empty__spark--b"></span>
    <span class="tw-empty__spark tw-empty__spark--c"></span>
  </span>

  <p class="tw-empty__title">{$twTitle}</p>
  <p class="tw-empty__text">{$twText}</p>

  <a class="tw-empty__cta" href="{$link->getCategoryLink($twiza_map.marketplace|default:2)}">
    {if $twRTL}متابعة التسوق{else}Continuer mes achats{/if}
  </a>

</div>
