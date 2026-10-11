{*
 * The overview — the landing section.
 *
 * Four figures and what is not here yet. Every figure comes from the shell, so
 * this section costs nothing beyond the page it sits on: five queries, against
 * the eighty-three every load used to cost.
 *
 * The three « not available yet » lines were four, and three of them announced
 * as unavailable things the space had since gained. A page that tells a
 * cooperative it cannot do what it can do is worse than a silent one.
 *}
{* ─────────────── What is waiting (ADR-300) ───────────────
 *
 * Two columns: what waits on the partner, what waits on TWIZA. Counts only,
 * each leading to the section that holds it; a line with nothing in it is not
 * shown. Every role has this — the lines differ, the question does not. *}
{if $ts_view.agenda.loaded}
<div class="ts-agenda">
  <div class="ts-agenda__col">
    <h3 class="ts-agenda__title">{l s='Waiting for you' d='Modules.Twizasolidarity.Shop'}</h3>
    {if $ts_view.agenda.yours}
      <ul class="ts-agenda__list">
        {foreach from=$ts_view.agenda.yours item=line}
          <li><a class="ts-agenda__link is-yours" href="{$line.url|escape:'html':'UTF-8'}"><span class="ts-agenda__label">{if $line.count == 1}{$ts_messaging.agenda_one[$line.key]|escape:'html':'UTF-8'}{else}{$ts_messaging.agenda[$line.key]|escape:'html':'UTF-8'}{/if}</span> <span class="ts-agenda__count">{$line.count|intval}</span></a></li>
        {/foreach}
      </ul>
    {else}
      <p class="ts-agenda__none">{l s='Nothing is waiting for you.' d='Modules.Twizasolidarity.Shop'}</p>
    {/if}
  </div>
  <div class="ts-agenda__col">
    <h3 class="ts-agenda__title">{l s='Waiting for TWIZA' d='Modules.Twizasolidarity.Shop'}</h3>
    {if $ts_view.agenda.twiza}
      <ul class="ts-agenda__list">
        {foreach from=$ts_view.agenda.twiza item=line}
          <li><a class="ts-agenda__link" href="{$line.url|escape:'html':'UTF-8'}"><span class="ts-agenda__label">{if $line.count == 1}{$ts_messaging.agenda_one[$line.key]|escape:'html':'UTF-8'}{else}{$ts_messaging.agenda[$line.key]|escape:'html':'UTF-8'}{/if}</span> <span class="ts-agenda__count">{$line.count|intval}</span></a></li>
        {/foreach}
      </ul>
    {else}
      <p class="ts-agenda__none">{l s='Nothing of yours is waiting for TWIZA.' d='Modules.Twizasolidarity.Shop'}</p>
    {/if}
  </div>
</div>

<div class="ts-space__note">
  <h3 class="ts-space__note-title">{l s='Latest news from TWIZA' d='Modules.Twizasolidarity.Shop'}</h3>
  {include file='module:twizasolidarity/views/templates/front/space/_news.tpl' tsNewsItems=$ts_view.news.latest}
  <p class="ts-agenda__actions">
    <a class="ts-space__link" href="{$ts_view.news.url|escape:'html':'UTF-8'}">{l s='All the news' d='Modules.Twizasolidarity.Shop'}</a>
    · <a class="ts-space__link" href="{$ts_view.news.messages_url|escape:'html':'UTF-8'}">{l s='Write to TWIZA' d='Modules.Twizasolidarity.Shop'}</a>
    · <a class="ts-space__link" href="{$ts_view.news.reports_url|escape:'html':'UTF-8'}">{l s='Report a problem' d='Modules.Twizasolidarity.Shop'}</a>
  </p>
</div>
{/if}

{* A partner that supplies nothing (référenceur, vendeur exposant,
   exploitant) is not shown supply figures that are always zero: it is told
   what its space is for, and the navigation holds its own section. *}
{if !$ts_view.supplies}
<div class="ts-space__note">
  <h3 class="ts-space__note-title">{l s='Your role at TWIZA' d='Modules.Twizasolidarity.Shop'}</h3>
  <p>
    {if $ts_view.kind == 'referrer'}
      {l s='As a référenceur, you bring TWIZA real producers. The section « Partners you referred » lists them and where each one stands.' d='Modules.Twizasolidarity.Shop'}
    {else}
      {l s='You run a sales point where TWIZA products are shown and sold. The section « Your sales point » shows what is on its shelves and the sales it recorded.' d='Modules.Twizasolidarity.Shop'}
    {/if}
  </p>
</div>
{else}
{if $ts_view.intermediary}
<div class="ts-space__note">
  <h3 class="ts-space__note-title">{l s='Your role at TWIZA' d='Modules.Twizasolidarity.Shop'}</h3>
  <p>
    {if $ts_view.kind == 'aggregator'}
      {l s='As an agrégateur, you supply TWIZA with goods made by producers in your network. Each product names the producer who made it, never you; a producer is not replaced without TWIZA agreeing.' d='Modules.Twizasolidarity.Shop'}
    {else}
      {l s='As a revendeur, you sell TWIZA goods made by others. Each product names the workshop that made it, never you: customers are told who the maker is.' d='Modules.Twizasolidarity.Shop'}
    {/if}
  </p>
</div>
{/if}
<div class="ts-space__stats" role="list">
  <div class="ts-space__stat" role="listitem">
    <span class="ts-space__stat-label">{l s='Your product offers' d='Modules.Twizasolidarity.Shop'}</span>
    <span class="ts-space__stat-value">{$ts_view.offers.total|intval}</span>
  </div>
  <div class="ts-space__stat" role="listitem">
    <span class="ts-space__stat-label">{l s='Ready to supply today' d='Modules.Twizasolidarity.Shop'}</span>
    <span class="ts-space__stat-value">{$ts_view.offers.supply_ready|intval}</span>
  </div>
  <div class="ts-space__stat" role="listitem">
    <span class="ts-space__stat-label">{l s='Units recorded in the TWIZA ledger' d='Modules.Twizasolidarity.Shop'}</span>
    <span class="ts-space__stat-value">{$ts_view.stock.units|intval}</span>
  </div>
  <div class="ts-space__stat" role="listitem">
    <span class="ts-space__stat-label">{l s='Open supply requests' d='Modules.Twizasolidarity.Shop'}</span>
    <span class="ts-space__stat-value">{$ts_view.orders.open|intval}</span>
  </div>
</div>

<p class="ts-space__footnote">
  {l s='"Ready to supply today" counts your offers that could serve a customer right now. It is not a stock figure, and production capacity is never counted as stock.' d='Modules.Twizasolidarity.Shop'}
</p>
{/if}

{* ─────────────── What TWIZA says about you ───────────────
 *
 * Read-only, and complete: the claims nobody has verified yet are here too,
 * named as waiting. Hiding them would mean the only honest answer to « why
 * is my badge not on my page » lived in an employee's screen.
 *
 * There is no button, and the paragraph says why rather than leaving the
 * absence to be read as a feature somebody forgot. *}
{if $ts_view.badges.loaded && $ts_view.badges.total > 0}
  <div class="ts-space__note">
    <h3 class="ts-space__note-title">{l s='What TWIZA says about your cooperative' d='Modules.Twizasolidarity.Shop'}</h3>
    <ul class="ts-space__badgelist">
      {foreach from=$ts_view.badges.rows item="tsb"}
        <li class="ts-space__badgerow">
          <span class="tw-badge {$tsb.tone_class|escape:'html':'UTF-8'} {$tsb.pending_class|escape:'html':'UTF-8'}">{if $tsb.icon_class}<span class="tw-badge__icon {$tsb.icon_class|escape:'html':'UTF-8'}" aria-hidden="true"></span>{/if}{$tsb.name|escape:'html':'UTF-8'}</span>
          <span class="ts-space__badgestate{if $tsb.published} is-ok{/if}">{$ts_badge_states[$tsb.status]|escape:'html':'UTF-8'}</span>
          {if $tsb.description}<span class="ts-space__badgedesc">{$tsb.description|escape:'html':'UTF-8'}</span>{/if}
          {* ADR-327 §2 — a certificate's end, seen coming. *}
          {if $tsb.expires_on}
            <span class="ts-space__badgeexpiry{if $tsb.needs_renewal} is-warn{/if}">
              {if $tsb.expiry_state == 'expired'}
                {l s='Certificate ended on %date%. Send TWIZA your renewed certificate.' d='Modules.Twizasolidarity.Shop' sprintf=['%date%' => $tsb.expires_on]}
              {elseif $tsb.expiry_state == 'expiring'}
                {l s='Certificate ends on %date%, in %days% day(s). Send TWIZA your renewed certificate before then.' d='Modules.Twizasolidarity.Shop' sprintf=['%date%' => $tsb.expires_on, '%days%' => $tsb.days_left]}
              {else}
                {l s='Certificate valid until %date%' d='Modules.Twizasolidarity.Shop' sprintf=['%date%' => $tsb.expires_on]}
              {/if}
            </span>
          {/if}
        </li>
      {/foreach}
    </ul>
    <p class="ts-space__footnote">
      {l s='These are set by TWIZA. A badge that makes a claim is only shown to customers once TWIZA has verified it and recorded what that verification rests on — ask your TWIZA contact.' d='Modules.Twizasolidarity.Shop'}
    </p>
    {* 2026-10-11 — asking is a section of its own now. *}
    <a class="ts-space__button ts-space__button--quiet" href="{$ts_badges_url|escape:'html':'UTF-8'}">{l s='Ask TWIZA for a badge' d='Modules.Twizasolidarity.Shop'}</a>
  </div>
{/if}

<div class="ts-space__note ts-space__note--muted">
  <h3 class="ts-space__note-title">{l s='What you can do here' d='Modules.Twizasolidarity.Shop'}</h3>
  <p>{l s='For anything else, write to TWIZA from « Messages with TWIZA ».' d='Modules.Twizasolidarity.Shop'}</p>
  <ul class="ts-space__todo">
    <li>{l s='Accepting or declining a request yourself — not available yet.' d='Modules.Twizasolidarity.Shop'}</li>
  </ul>
</div>
