{*
 * The overview — the landing section, as a dashboard (2026-10-11, owner:
 * « ابدأ بالنظرة العامة »).
 *
 * Read in the order a partner acts:
 *   1. what waits on YOU — the one card that asks for something, first;
 *      when nothing does, it says « all up to date » rather than « nothing »;
 *   2. the figures, each a link to the section that holds it;
 *   3. what TWIZA said lately, beside what waits on TWIZA and your badges
 *      in short (their detail is the « Your badges » section's);
 *   4. shortcuts to what a partner does most.
 * The line « accepting a request yourself — not available yet » is gone: a
 * dashboard lists what one CAN do (Nielsen 8, minimalist design).
 *
 * Every figure still comes from the shell — no query is added here.
 *}
{assign var=tsU value=$ts_section_urls|default:[]}

{if $ts_view.agenda.loaded}
  {* ─────────────── 1 · what waits on you ─────────────── *}
  <section class="ts-dash__todo{if !$ts_view.agenda.yours} is-clear{/if}" aria-labelledby="ts-dash-todo">
    <h3 class="ts-dash__h" id="ts-dash-todo">
      {if $ts_view.agenda.yours}
        {l s='Waiting for you' d='Modules.Twizasolidarity.Shop'}
      {else}
        <span class="ts-dash__check" aria-hidden="true"></span>{l s='You are up to date' d='Modules.Twizasolidarity.Shop'}
      {/if}
    </h3>
    {if $ts_view.agenda.yours}
      <ul class="ts-dash__tasks">
        {foreach from=$ts_view.agenda.yours item=line}
          <li>
            <a class="ts-dash__task" href="{$line.url|escape:'html':'UTF-8'}">
              <span class="ts-dash__task-count">{$line.count|intval}</span>
              <span class="ts-dash__task-label">{if $line.count == 1}{$ts_messaging.agenda_one[$line.key]|escape:'html':'UTF-8'}{else}{$ts_messaging.agenda[$line.key]|escape:'html':'UTF-8'}{/if}</span>
              <span class="ts-dash__go" aria-hidden="true"></span>
            </a>
          </li>
        {/foreach}
      </ul>
    {else}
      <p class="ts-dash__clear">{l s='Nothing is waiting for you. TWIZA tells you here when something needs your answer.' d='Modules.Twizasolidarity.Shop'}</p>
    {/if}
  </section>
{/if}

{* ─────────────── 2 · the figures ─────────────── *}
{if $ts_view.supplies}
  {if $ts_view.intermediary}
    <p class="ts-dash__role">
      {if $ts_view.kind == 'aggregator'}
        {l s='As an agrégateur, you supply TWIZA with goods made by producers in your network. Each product names the producer who made it, never you; a producer is not replaced without TWIZA agreeing.' d='Modules.Twizasolidarity.Shop'}
      {else}
        {l s='As a revendeur, you sell TWIZA goods made by others. Each product names the workshop that made it, never you: customers are told who the maker is.' d='Modules.Twizasolidarity.Shop'}
      {/if}
    </p>
  {/if}
  <ul class="ts-dash__kpis" aria-label="{l s='Your figures' d='Modules.Twizasolidarity.Shop'}">
    <li>
      <a class="ts-dash__kpi" href="{$tsU.offers|default:'#'|escape:'html':'UTF-8'}">
        <span class="ts-dash__kpi-label">{l s='Your product offers' d='Modules.Twizasolidarity.Shop'}</span>
        <span class="ts-dash__kpi-value">{$ts_view.offers.total|intval}</span>
      </a>
    </li>
    <li>
      <a class="ts-dash__kpi" href="{$tsU.offers|default:'#'|escape:'html':'UTF-8'}" aria-describedby="ts-dash-ready-hint">
        <span class="ts-dash__kpi-label">{l s='Ready to supply today' d='Modules.Twizasolidarity.Shop'}</span>
        <span class="ts-dash__kpi-value">{$ts_view.offers.supply_ready|intval}</span>
        <span class="ts-dash__kpi-hint" id="ts-dash-ready-hint">{l s='Offers that could serve a customer now — not a stock figure.' d='Modules.Twizasolidarity.Shop'}</span>
      </a>
    </li>
    <li>
      <a class="ts-dash__kpi" href="{$tsU.stock|default:'#'|escape:'html':'UTF-8'}">
        <span class="ts-dash__kpi-label">{l s='Units recorded in the TWIZA ledger' d='Modules.Twizasolidarity.Shop'}</span>
        <span class="ts-dash__kpi-value">{$ts_view.stock.units|intval}</span>
      </a>
    </li>
    <li>
      <a class="ts-dash__kpi" href="{$tsU.orders|default:'#'|escape:'html':'UTF-8'}">
        <span class="ts-dash__kpi-label">{l s='Open supply requests' d='Modules.Twizasolidarity.Shop'}</span>
        <span class="ts-dash__kpi-value">{$ts_view.orders.open|intval}</span>
      </a>
    </li>
  </ul>
{else}
  {* A partner that supplies nothing is not shown figures that are always
     zero: it is told what its space is for. *}
  <p class="ts-dash__role">
    {if $ts_view.kind == 'referrer'}
      {l s='As a référenceur, you bring TWIZA real producers. The section « Partners you referred » lists them and where each one stands.' d='Modules.Twizasolidarity.Shop'}
    {else}
      {l s='You run a sales point where TWIZA products are shown and sold. The section « Your sales point » shows what is on its shelves and the sales it recorded.' d='Modules.Twizasolidarity.Shop'}
    {/if}
  </p>
{/if}

{* ─────────────── 3 · news, and what waits on TWIZA ─────────────── *}
{if $ts_view.agenda.loaded}
  <div class="ts-dash__grid">
    <section class="ts-dash__card" aria-labelledby="ts-dash-news">
      <div class="ts-dash__card-head">
        <h3 class="ts-dash__h" id="ts-dash-news">{l s='Latest news from TWIZA' d='Modules.Twizasolidarity.Shop'}</h3>
        <a class="ts-space__link" href="{$ts_view.news.url|escape:'html':'UTF-8'}">{l s='All the news' d='Modules.Twizasolidarity.Shop'}</a>
      </div>
      {include file='module:twizasolidarity/views/templates/front/space/_news.tpl' tsNewsItems=$ts_view.news.latest}
    </section>

    <div class="ts-dash__side">
      <section class="ts-dash__card" aria-labelledby="ts-dash-twiza">
        <h3 class="ts-dash__h" id="ts-dash-twiza">{l s='Waiting for TWIZA' d='Modules.Twizasolidarity.Shop'}</h3>
        {if $ts_view.agenda.twiza}
          <ul class="ts-dash__lines">
            {foreach from=$ts_view.agenda.twiza item=line}
              <li><a href="{$line.url|escape:'html':'UTF-8'}"><span>{if $line.count == 1}{$ts_messaging.agenda_one[$line.key]|escape:'html':'UTF-8'}{else}{$ts_messaging.agenda[$line.key]|escape:'html':'UTF-8'}{/if}</span> <span class="ts-dash__pill">{$line.count|intval}</span></a></li>
            {/foreach}
          </ul>
        {else}
          <p class="ts-dash__muted">{l s='Nothing of yours is waiting for TWIZA.' d='Modules.Twizasolidarity.Shop'}</p>
        {/if}
      </section>

      {if $ts_view.badges.loaded}
        <section class="ts-dash__card" aria-labelledby="ts-dash-badges">
          <div class="ts-dash__card-head">
            <h3 class="ts-dash__h" id="ts-dash-badges">{l s='Your badges' d='Modules.Twizasolidarity.Shop'}</h3>
            {if isset($tsU.badges)}<a class="ts-space__link" href="{$tsU.badges|escape:'html':'UTF-8'}">{l s='See them' d='Modules.Twizasolidarity.Shop'}</a>{/if}
          </div>
          {if $ts_view.badges.total > 0}
            <ul class="ts-dash__chips">
              {foreach from=$ts_view.badges.rows item="tsb"}
                <li><span class="tw-badge {$tsb.tone_class|escape:'html':'UTF-8'} {$tsb.pending_class|escape:'html':'UTF-8'}" title="{$ts_badge_states[$tsb.status]|escape:'html':'UTF-8'}">{if $tsb.icon_class}<span class="tw-badge__icon {$tsb.icon_class|escape:'html':'UTF-8'}" aria-hidden="true"></span>{/if}{$tsb.name|escape:'html':'UTF-8'}</span>{if $tsb.needs_renewal} <span class="ts-dash__warn">{l s='renew' d='Modules.Twizasolidarity.Shop'}</span>{/if}</li>
              {/foreach}
            </ul>
            <p class="ts-dash__muted">{l s='%shown% of %total% shown to customers.' d='Modules.Twizasolidarity.Shop' sprintf=['%shown%' => $ts_view.badges.published, '%total%' => $ts_view.badges.total]}</p>
          {else}
            <p class="ts-dash__muted">{l s='TWIZA has not given you a badge yet.' d='Modules.Twizasolidarity.Shop'}</p>
          {/if}
        </section>
      {/if}
    </div>
  </div>

  {* ─────────────── 4 · shortcuts ─────────────── *}
  <nav class="ts-dash__shortcuts" aria-label="{l s='Shortcuts' d='Modules.Twizasolidarity.Shop'}">
    <a class="ts-dash__shortcut" href="{$ts_view.news.messages_url|escape:'html':'UTF-8'}"><span class="ts-dash__shortcut-icon ts-dash__shortcut-icon--write" aria-hidden="true"></span>{l s='Write to TWIZA' d='Modules.Twizasolidarity.Shop'}</a>
    <a class="ts-dash__shortcut" href="{$ts_view.news.reports_url|escape:'html':'UTF-8'}"><span class="ts-dash__shortcut-icon ts-dash__shortcut-icon--alert" aria-hidden="true"></span>{l s='Report a problem' d='Modules.Twizasolidarity.Shop'}</a>
    {if isset($tsU.badges)}<a class="ts-dash__shortcut" href="{$tsU.badges|escape:'html':'UTF-8'}"><span class="ts-dash__shortcut-icon ts-dash__shortcut-icon--badge" aria-hidden="true"></span>{l s='Ask TWIZA for a badge' d='Modules.Twizasolidarity.Shop'}</a>{/if}
    {if isset($tsU.profile)}<a class="ts-dash__shortcut" href="{$tsU.profile|escape:'html':'UTF-8'}"><span class="ts-dash__shortcut-icon ts-dash__shortcut-icon--profile" aria-hidden="true"></span>{l s='Update your profile' d='Modules.Twizasolidarity.Shop'}</a>{/if}
  </nav>
{/if}
