{**
 * TWIZA Clair — the categories menu, as on Etsy (owner, 2026-10-13, step 2)
 *
 * ONE markup, two ways of opening it (custom.4.js ▸ catMenu):
 *   · from 1 024px, « ☰ Catégories » drops it under the header: the trades
 *     in a column, the one under the pointer or the focus shows its
 *     sub-categories beside it, « Voir tout » first;
 *   · below, the burger slides it in from the start side as a 320px drawer
 *     that pushes from level to level (‹ back, the level's name, « Voir
 *     tout »), with the main menu, « Vendre sur Twiza » and the language at
 *     its foot.
 * A dialog either way: Escape, the scrim and « × » close it, the focus stays
 * inside and goes back to the button that opened it.
 *
 * The data, all built before this file runs:
 *   $twiza_catmenu  the 12 trades and their branches (twizacontent, cached)
 *   $st_menu_tags   the header's Super Tags per trade (twizasupertags)
 *   $st_header_bar  every header Super Tag — « Sélections », the featured
 *                   entry (owner, 2026-10-13: the tags move into this menu)
 * Without JavaScript this stays hidden and « Catégories » is a link to the
 * Marketplace.
 *}
{assign var=twcmIsRTL value=($language.iso_code == 'ar')}
{if $twcmIsRTL}
  {assign var=twcmTitle value='تصفّح التصنيفات'}
  {assign var=twcmAll   value='عرض الكل'}
  {assign var=twcmBack  value='رجوع'}
  {assign var=twcmClose value='إغلاق'}
  {assign var=twcmSel   value='مختارات'}
  {assign var=twcmMenu  value='القائمة'}
  {assign var=twcmSell  value='بِع على تويزا'}
{else}
  {assign var=twcmTitle value='Parcourir les catégories'}
  {assign var=twcmAll   value='Voir tout'}
  {assign var=twcmBack  value='Retour'}
  {assign var=twcmClose value='Fermer'}
  {assign var=twcmSel   value='Sélections'}
  {assign var=twcmMenu  value='Menu'}
  {assign var=twcmSell  value='Vendre sur Twiza'}
{/if}
{assign var=twcmTree value=$twiza_catmenu|default:[]}
{assign var=twcmTags value=$st_menu_tags|default:[]}
{assign var=twcmSelTags value=$ts_collection_bar|default:$st_header_bar|default:[]}
{assign var=twcmChev value='<svg class="tw-cats__chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m9 6 6 6-6 6"/></svg>'}

{if $twcmTree || $twcmSelTags}
<div class="tw-cats" id="tw-cats" hidden>
  <div class="tw-cats__scrim" data-cats-close></div>
  <div class="tw-cats__dialog" role="dialog" aria-modal="true" aria-labelledby="tw-cats-title">
    <div class="tw-cats__head">
      <div class="tw-cats__logo">{if $shop.logo_details}{renderLogo}{else}<a href="{$urls.pages.index}">{$shop.name}</a>{/if}</div>
      <button type="button" class="tw-cats__close" data-cats-close aria-label="{$twcmClose}">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6 6 18"/></svg>
      </button>
    </div>

    <div class="tw-cats__body">
      {* level 1 — the trades *}
      <div class="tw-cats__level tw-cats__root" data-level="1">
        <h2 class="tw-cats__h" id="tw-cats-title">{$twcmTitle}</h2>
        <ul class="tw-cats__list">
          {if $twcmSelTags}
            <li><button type="button" class="tw-cats__item tw-cats__item--featured" aria-expanded="false" aria-controls="tw-cats-p-sel">
              <span>{$twcmSel}</span>{$twcmChev nofilter}</button></li>
          {/if}
          {foreach from=$twcmTree item=tc}
            <li>
              {if $tc.children || !empty($twcmTags[$tc.id])}
                <button type="button" class="tw-cats__item" aria-expanded="false" aria-controls="tw-cats-p-{$tc.id|intval}">
                  <span>{$tc.name|escape:'html':'UTF-8'}</span>{$twcmChev nofilter}</button>
              {else}
                <a class="tw-cats__item" href="{$tc.url|escape:'html':'UTF-8'}"><span>{$tc.name|escape:'html':'UTF-8'}</span></a>
              {/if}
            </li>
          {/foreach}
        </ul>

        {* the foot, under 1 024px only: the main menu (copied in by catMenu
           from row 2 — never a second ps_mainmenu, whose ids would clash),
           « Vendre sur Twiza », the language *}
        <div class="tw-cats__foot">
          <p class="tw-cats__h tw-cats__h--sm">{$twcmMenu}</p>
          <ul class="tw-cats__menu" data-cats-menu></ul>
          <a class="tw-sell tw-cats__sell" href="{$link->getModuleLink('twizacontent','partner')}">{$twcmSell}</a>
          <div class="tw-cats__lang">{widget name='ps_languageselector'}</div>
        </div>
      </div>

      {* level 2 — « Sélections » *}
      {if $twcmSelTags}
        <section class="tw-cats__level tw-cats__panel" id="tw-cats-p-sel" data-level="2" hidden aria-labelledby="tw-cats-p-sel-h">
          <div class="tw-cats__phead">
            <button type="button" class="tw-cats__back" data-cats-back aria-label="{$twcmBack}">{$twcmChev nofilter}</button>
            <h3 class="tw-cats__ptitle" id="tw-cats-p-sel-h">{$twcmSel}</h3>
          </div>
          <ul class="tw-cats__cols">
            {foreach from=$twcmSelTags item=tg}
              <li><a class="tw-cats__sub" href="{$tg.url|escape:'html':'UTF-8'}">{$tg.name|escape:'html':'UTF-8'}</a></li>
            {/foreach}
          </ul>
        </section>
      {/if}

      {* level 2 — a trade: « Voir tout », its sub-categories, its tags *}
      {foreach from=$twcmTree item=tc}
        {if $tc.children || !empty($twcmTags[$tc.id])}
          <section class="tw-cats__level tw-cats__panel" id="tw-cats-p-{$tc.id|intval}" data-level="2" hidden aria-labelledby="tw-cats-p-{$tc.id|intval}-h">
            <div class="tw-cats__phead">
              <button type="button" class="tw-cats__back" data-cats-back aria-label="{$twcmBack}">{$twcmChev nofilter}</button>
              <h3 class="tw-cats__ptitle" id="tw-cats-p-{$tc.id|intval}-h">{$tc.name|escape:'html':'UTF-8'}</h3>
            </div>
            <a class="tw-cats__all" href="{$tc.url|escape:'html':'UTF-8'}">{$twcmAll}</a>
            {if $tc.children}
              <ul class="tw-cats__cols">
                {foreach from=$tc.children item=ts}
                  <li class="tw-cats__col">
                    {if $ts.children}
                      {* desktop: the sub-category and its own children in a
                         column; a phone: a level of its own *}
                      <a class="tw-cats__sub tw-cats__sub--head" href="{$ts.url|escape:'html':'UTF-8'}">{$ts.name|escape:'html':'UTF-8'}</a>
                      <button type="button" class="tw-cats__item tw-cats__item--sub" aria-expanded="false" aria-controls="tw-cats-p-{$ts.id|intval}">
                        <span>{$ts.name|escape:'html':'UTF-8'}</span>{$twcmChev nofilter}</button>
                      <ul class="tw-cats__subsub">
                        {foreach from=$ts.children item=tss}
                          <li><a class="tw-cats__sub" href="{$tss.url|escape:'html':'UTF-8'}">{$tss.name|escape:'html':'UTF-8'}</a></li>
                        {/foreach}
                      </ul>
                    {else}
                      <a class="tw-cats__sub" href="{$ts.url|escape:'html':'UTF-8'}">{$ts.name|escape:'html':'UTF-8'}</a>
                    {/if}
                  </li>
                {/foreach}
              </ul>
            {/if}
            {if !empty($twcmTags[$tc.id])}
              <p class="tw-cats__h tw-cats__h--sm">{$twcmSel}</p>
              <ul class="tw-cats__tags">
                {foreach from=$twcmTags[$tc.id] item=tg}
                  <li><a class="tw-cats__tag" href="{$tg.url|escape:'html':'UTF-8'}">{$tg.name|escape:'html':'UTF-8'}</a></li>
                {/foreach}
              </ul>
            {/if}
          </section>

          {* level 3 — a phone only: a sub-category with children of its own *}
          {foreach from=$tc.children item=ts}
            {if $ts.children}
              <section class="tw-cats__level tw-cats__panel tw-cats__panel--l3" id="tw-cats-p-{$ts.id|intval}" data-level="3" data-parent="tw-cats-p-{$tc.id|intval}" hidden aria-labelledby="tw-cats-p-{$ts.id|intval}-h">
                <div class="tw-cats__phead">
                  <button type="button" class="tw-cats__back" data-cats-back aria-label="{$twcmBack}">{$twcmChev nofilter}</button>
                  <h3 class="tw-cats__ptitle" id="tw-cats-p-{$ts.id|intval}-h">{$ts.name|escape:'html':'UTF-8'}</h3>
                </div>
                <a class="tw-cats__all" href="{$ts.url|escape:'html':'UTF-8'}">{$twcmAll}</a>
                <ul class="tw-cats__cols">
                  {foreach from=$ts.children item=tss}
                    <li><a class="tw-cats__sub" href="{$tss.url|escape:'html':'UTF-8'}">{$tss.name|escape:'html':'UTF-8'}</a></li>
                  {/foreach}
                </ul>
              </section>
            {/if}
          {/foreach}
        {/if}
      {/foreach}
    </div>
  </div>
</div>
{/if}
