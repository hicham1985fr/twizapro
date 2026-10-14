{**
 * TWIZA — the row of collections under the header, as Etsy's row of links
 * under its own (owner, 2026-10-14, ADR-341).
 *
 * Which collections and in what order is chosen in the back office, main tags
 * screen ▸ « Bande sous l'en-tête »; twizatags hands them over as
 * $ts_top_row on the category pages (the Marketplace is one) and the search
 * results. Nothing chosen, or another page: nothing drawn.
 *
 * In the page's flow, not in the fixed header: it scrolls away with the page
 * and the header stays as tall as everywhere else. Centred; on a phone it
 * scrolls sideways.
 *}
{if !empty($ts_top_row)}
  <nav class="tw-toprow" aria-label="{if $language.iso_code == 'ar'}المجموعات{else}Collections{/if}">
    <ul class="tw-toprow__list">
      {foreach from=$ts_top_row item=twTr}
        <li><a class="tw-toprow__link" href="{$twTr.url|escape:'html':'UTF-8'}"{if $twTr.current} aria-current="page"{/if}>{$twTr.name|escape:'html':'UTF-8'}</a></li>
      {/foreach}
    </ul>
  </nav>
{/if}
