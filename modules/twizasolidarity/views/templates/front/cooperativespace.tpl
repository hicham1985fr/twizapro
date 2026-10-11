{*
 * TWIZA Solidarity — the cooperative space: the shell.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE PAGE BECAME SEVEN SECTIONS, AND THIS FILE IS WHAT THEY SHARE.     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT CHANGED, AND WHY
 *
 * This was 627 lines that rendered every panel on every load. Measured on a
 * cooperative with 36 offers, that cost 83 queries and 22 217 bytes of view —
 * of which the offers panel was 94%, built whether or not the visitor had come
 * to look at their stock. The overview now costs 5 queries.
 *
 * The section is decided in PHP: `SpaceSection::normalise()` turns anything a
 * query string can hold into a routable key or into the overview. This file
 * includes ONE partial and never chooses which by itself.
 *
 * A SECTION IS NOT A TAB IN A JAVASCRIPT SENSE. Each is its own URL, each is
 * bookmarkable, each is reachable without scripting, and the browser's back
 * button does what it looks like it does.
 *
 * No business logic here — that rule predates the split and survives it.
 * "Can this offer supply today" and "may this person submit" are decided in
 * PHP and arrive as booleans; the template only chooses words for them.
 *
 * A control the user may not use is NOT rendered disabled. A greyed-out
 * button is a promise; a sentence is a fact.
 *}
{extends file='page.tpl'}

{block name='page_title'}
  {l s='Cooperative area' d='Modules.Twizasolidarity.Shop'}
{/block}

{block name='page_content'}
<div class="ts-space{if $ts_is_rtl} ts-space--rtl{/if}">

  {if !$ts_granted}

    {* ─────────── Refused, and told why ─────────── *}
    <div class="ts-space__notice ts-space__notice--denied" role="status">
      <p>{$ts_denied_message|escape:'html':'UTF-8'}</p>
      <p>
        <a class="ts-space__link" href="{$ts_account_url|escape:'html':'UTF-8'}">
          {l s='Back to your account' d='Modules.Twizasolidarity.Shop'}
        </a>
      </p>
    </div>

  {else}

    {assign var=ident value=$ts_view.identity}

    {* 2.4.1 — straight to the section, past the header and the navigation. *}
    <a class="ts-skip" href="#ts-space-main">{l s='Skip to the section' d='Modules.Twizasolidarity.Shop'}</a>

    {* ─────────── Who you are here ─────────── *}
    <header class="ts-space__header">
      <div class="ts-space__identity">
        <span class="ts-space__avatar" aria-hidden="true">{$ident.name|truncate:1:''|escape:'html':'UTF-8'}</span>
        <div>
          <h1 class="ts-space__title">{$ident.name|escape:'html':'UTF-8'}</h1>
          <p class="ts-space__subtitle">
            <span class="ts-space__code">{$ident.code|escape:'html':'UTF-8'}</span>
            {if $ident.city}<span class="ts-space__place">{$ident.city|escape:'html':'UTF-8'}</span>{/if}
            {if $ident.region}<span class="ts-space__place">{$ident.region|escape:'html':'UTF-8'}</span>{/if}
          </p>
        </div>
      </div>

      <ul class="ts-space__badges" aria-label="{l s='Your standing with TWIZA' d='Modules.Twizasolidarity.Shop'}">
        <li class="ts-space__badge{if $ident.status == 'approved'} is-ok{elseif $ident.status == 'pending_review' || $ident.status == 'suspended'} is-warn{/if}">
          {l s='Participation' d='Modules.Twizasolidarity.Shop'}:
          {if $ident.status == 'approved'}{l s='approved' d='Modules.Twizasolidarity.Shop'}
          {elseif $ident.status == 'suspended'}{l s='suspended' d='Modules.Twizasolidarity.Shop'}
          {elseif $ident.status == 'pending_review'}{l s='under review' d='Modules.Twizasolidarity.Shop'}
          {elseif $ident.status == 'draft'}{l s='draft' d='Modules.Twizasolidarity.Shop'}
          {else}{l s='archived' d='Modules.Twizasolidarity.Shop'}{/if}
        </li>
        <li class="ts-space__badge{if $ident.verification_status == 'verified'} is-ok{elseif $ident.verification_status == 'pending' || $ident.verification_status == 'expired'} is-warn{/if}">
          {l s='Verification' d='Modules.Twizasolidarity.Shop'}:
          {if $ident.verification_status == 'verified'}{l s='verified' d='Modules.Twizasolidarity.Shop'}
          {elseif $ident.verification_status == 'pending'}{l s='pending' d='Modules.Twizasolidarity.Shop'}
          {elseif $ident.verification_status == 'rejected'}{l s='rejected' d='Modules.Twizasolidarity.Shop'}
          {elseif $ident.verification_status == 'expired'}{l s='expired' d='Modules.Twizasolidarity.Shop'}
          {else}{l s='not verified' d='Modules.Twizasolidarity.Shop'}{/if}
        </li>
        <li class="ts-space__badge ts-space__badge--role">
          {if $ts_view.membership.is_owner}
            {l s='Your role: owner' d='Modules.Twizasolidarity.Shop'}
          {else}
            {l s='Your role: operator' d='Modules.Twizasolidarity.Shop'}
          {/if}
        </li>
      </ul>
    </header>

    <div class="ts-space__layout">

      {* ─────────── Where you are ───────────
         Real links, not buttons: a section is a URL. Grouped by task
         (SpaceSection::GROUPS). A wide screen shows them beside the section;
         a narrow one folds them into ONE « Menu » that names where you are,
         so the section comes first. Only one of the two is ever displayed,
         and `display: none` takes the other out of the accessibility tree.
         The count beside a label is shown only where the shell already knew
         it — never 0, so « nothing » and « not counted » stay apart. *}
      {capture name=tsNavGroups}
        {foreach from=$ts_nav_groups item=group}
          <div class="ts-space__nav-group">
            <p class="ts-space__nav-heading" id="ts-nav-{$group.key|escape:'html':'UTF-8'}-%s">{$group.label|escape:'html':'UTF-8'}</p>
            <ul class="ts-space__nav-list" aria-labelledby="ts-nav-{$group.key|escape:'html':'UTF-8'}-%s">
              {foreach from=$group.links item=entry}
                <li>
                  <a class="ts-space__nav-link{if $entry.active} is-active{/if}"
                     href="{$entry.url|escape:'html':'UTF-8'}"
                     {if $entry.active}aria-current="page"{/if}
                     title="{$entry.description|escape:'html':'UTF-8'}">
                    <span>{$entry.label|escape:'html':'UTF-8'}</span>
                    {if $entry.count !== null && $entry.count > 0}<span class="ts-space__nav-count">{$entry.count|intval}</span>{/if}
                  </a>
                </li>
              {/foreach}
            </ul>
          </div>
        {/foreach}
      {/capture}

      <nav class="ts-space__side" aria-label="{l s='Sections' d='Modules.Twizasolidarity.Shop'}">
        {$smarty.capture.tsNavGroups|replace:'-%s"':'-side"' nofilter}
      </nav>

      <div class="ts-space__main">
        <details class="ts-space__menu">
          <summary>
            <span class="ts-space__menu-icon" aria-hidden="true"></span>
            <span class="ts-space__menu-label">{l s='Menu' d='Modules.Twizasolidarity.Shop'}</span>
            <span class="ts-space__menu-current">{$ts_section.label|escape:'html':'UTF-8'}</span>
            <span class="ts-space__menu-chevron" aria-hidden="true"></span>
          </summary>
          <nav class="ts-space__menu-body" aria-label="{l s='Sections' d='Modules.Twizasolidarity.Shop'}">
            {$smarty.capture.tsNavGroups|replace:'-%s"':'-menu"' nofilter}
          </nav>
        </details>

    <section class="ts-space__section" id="ts-space-main" tabindex="-1" aria-labelledby="ts-space-section-title">
      <div class="ts-space__section-head">
        <h2 class="ts-space__section-title" id="ts-space-section-title">
          {$ts_section.label|escape:'html':'UTF-8'}
        </h2>
        <p class="ts-space__section-lede">{$ts_section.description|escape:'html':'UTF-8'}</p>
      </div>
      {if $ts_section.key == 'offers'}
        {include file='module:twizasolidarity/views/templates/front/space/offers.tpl'}
      {elseif $ts_section.key == 'proposals'}
        {include file='module:twizasolidarity/views/templates/front/space/proposals.tpl'}
      {elseif $ts_section.key == 'stock'}
        {include file='module:twizasolidarity/views/templates/front/space/stock.tpl'}
      {elseif $ts_section.key == 'dispatches'}
        {include file='module:twizasolidarity/views/templates/front/space/dispatches.tpl'}
      {elseif $ts_section.key == 'orders'}
        {include file='module:twizasolidarity/views/templates/front/space/orders.tpl'}
      {elseif $ts_section.key == 'selling'}
        {include file='module:twizasolidarity/views/templates/front/space/selling.tpl'}
      {elseif $ts_section.key == 'workshop'}
        {include file='module:twizasolidarity/views/templates/front/space/workshop.tpl'}
      {elseif $ts_section.key == 'badges'}
        {include file='module:twizasolidarity/views/templates/front/space/badges.tpl'}
      {elseif $ts_section.key == 'advances'}
        {include file='module:twizasolidarity/views/templates/front/space/advances.tpl'}
      {elseif $ts_section.key == 'calls'}
        {include file='module:twizasolidarity/views/templates/front/space/calls.tpl'}
      {elseif $ts_section.key == 'network'}
        {include file='module:twizasolidarity/views/templates/front/space/network.tpl'}
      {elseif $ts_section.key == 'referrals'}
        {include file='module:twizasolidarity/views/templates/front/space/referrals.tpl'}
      {elseif $ts_section.key == 'place'}
        {include file='module:twizasolidarity/views/templates/front/space/place.tpl'}
      {elseif $ts_section.key == 'notices'}
        {include file='module:twizasolidarity/views/templates/front/space/notices.tpl'}
      {elseif $ts_section.key == 'messages'}
        {include file='module:twizasolidarity/views/templates/front/space/messages.tpl'}
      {elseif $ts_section.key == 'reports'}
        {include file='module:twizasolidarity/views/templates/front/space/reports.tpl'}
      {elseif $ts_section.key == 'agreement'}
        {include file='module:twizasolidarity/views/templates/front/space/agreement.tpl'}
      {elseif $ts_section.key == 'settlements'}
        {include file='module:twizasolidarity/views/templates/front/space/settlements.tpl'}
      {elseif $ts_section.key == 'profile'}
        {include file='module:twizasolidarity/views/templates/front/space/profile.tpl'}
      {elseif $ts_section.key == 'documents'}
        {include file='module:twizasolidarity/views/templates/front/space/documents.tpl'}
      {elseif $ts_section.key == 'activity'}
        {include file='module:twizasolidarity/views/templates/front/space/activity.tpl'}
      {elseif $ts_section.key == 'team'}
        {include file='module:twizasolidarity/views/templates/front/space/team.tpl'}
      {else}
        {include file='module:twizasolidarity/views/templates/front/space/overview.tpl'}
      {/if}

      {include file='module:twizasolidarity/views/templates/front/space/_pager.tpl'}
    </section>
      </div>
    </div>

    <p class="ts-space__back">
      <a class="ts-space__link" href="{$ts_account_url|escape:'html':'UTF-8'}">
        {l s='Back to your account' d='Modules.Twizasolidarity.Shop'}
      </a>
    </p>

  {/if}

</div>
{/block}
