{**
 * TWIZA Clair — « sélection par univers »
 *
 * One row per univers: a label column (icon, name, excerpt, "voir tout") beside
 * a horizontal rail of that univers' products. Extracted from the Univers page
 * (CMS 13, §4 « Sélection d'exception ») on 2026-08-16 so the homepage §4 can
 * render the same component from the same data instead of a flat featured rail.
 *
 * The component is styled and wired under `.twiza-home`, which BOTH pages carry
 * (the Univers page wrapper is `twiza-home twiza-univers`), so it needs no
 * per-page CSS or JS.
 *
 * Params — every one is required, and the labels are passed in rather than read
 * from a $T dictionary because the two callers keep their own copy:
 *   usel_rows : array of {name, url, desc, products[{name,url,img,price,brand}]}
 *   usel_all  : "voir tout l'univers" link label
 *   usel_by   : brand prefix ("Par"); pass '' to print the brand bare
 *   usel_rail : accessible name for the scrollable track
 *   usel_prev / usel_next : accessible names for the two nav buttons
 *}
{assign var=uselDia value='<path d="M12 3l4 9-4 9-4-9 4-9Z"/>'}

<div class="usel">
  {foreach $usel_rows as $u}
    <div class="usel__row">
      <div class="usel__label">
        <span class="usel__ic"><svg viewBox="0 0 24 24" fill="currentColor">{$uselDia nofilter}</svg></span>
        <h3 class="usel__name">{$u.name}</h3>
        {if $u.desc}<p class="usel__desc">{$u.desc}</p>{/if}
        <a class="usel__all" href="{$u.url}">{$usel_all} {include file='_partials/tw-arrow.tpl'}</a>
      </div>
      {* The rail hides its scrollbar and is driven by the two buttons; it stays
         focusable and keyboard-scrollable so hiding the bar costs no access, and
         the buttons only appear once custom.4.js has wired them (.is-ready), so
         they are never dead controls. *}
      <div class="usel__rail">
        <div class="usel__track" tabindex="0" role="group" aria-label="{$u.name|escape:'html':'UTF-8'} — {$usel_rail}">
          {foreach $u.products as $p}
            <a class="uprod" href="{$p.url}">
              <span class="uprod__media"><img src="{$p.img}" alt="{$p.name}" loading="lazy"></span>
              <span class="uprod__body">
                <span class="uprod__name">{$p.name}</span>
                {if $p.brand}<span class="uprod__brand">{$usel_by} {$p.brand}</span>{/if}
                <span class="uprod__price">{$p.price nofilter}</span>
              </span>
            </a>
          {/foreach}
        </div>
        <button class="usel__nav usel__nav--prev" type="button" data-usel-dir="-1" aria-label="{$usel_prev}">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 5-7 7 7 7"/></svg>
        </button>
        <button class="usel__nav usel__nav--next" type="button" data-usel-dir="1" aria-label="{$usel_next}">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>
        </button>
      </div>
    </div>
  {/foreach}
</div>
