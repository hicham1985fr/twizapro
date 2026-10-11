{*
 * Your badges (owner, 2026-10-11).
 *
 * « يختار الشريك الشارة من مكان ما في مساحته الخاصة مخصصة لإرسال طلب الحصول
 * عليها ». Three parts: the badges TWIZA put on this partner and where each
 * stands; the badges it may ask for, from the list TWIZA keeps; its requests
 * and what TWIZA decided. Asking publishes nothing — TWIZA checks and decides.
 *
 * A badge is chosen by a link (`?badge=`), and its form shows the four boxes
 * every request carries, then the badge's own. A refused request comes back
 * with what was typed, and each box says what it needs.
 *}
{assign var=tsB value=$ts_view.badge_requests}
{if !$tsB.available}
  <p class="ts-space__empty">{l s='Badges are not available at the moment.' d='Modules.Twizasolidarity.Shop'}</p>
{else}

  {* ─────────────── what TWIZA says about you ─────────────── *}
  <h3 class="ts-space__subtitle-h">{l s='Your badges' d='Modules.Twizasolidarity.Shop'}</h3>
  {if $tsB.held}
    <ul class="ts-space__badgelist">
      {foreach from=$tsB.held item="tsb"}
        <li class="ts-space__badgerow">
          <span class="tw-badge {$tsb.tone_class|escape:'html':'UTF-8'} {$tsb.pending_class|escape:'html':'UTF-8'}">{if $tsb.icon_class}<span class="tw-badge__icon {$tsb.icon_class|escape:'html':'UTF-8'}" aria-hidden="true"></span>{/if}{$tsb.name|escape:'html':'UTF-8'}</span>
          <span class="ts-space__badgestate{if $tsb.published} is-ok{/if}">{$ts_badge_states[$tsb.status]|escape:'html':'UTF-8'}</span>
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
  {else}
    <p class="ts-space__empty">{l s='TWIZA has not given you a badge yet.' d='Modules.Twizasolidarity.Shop'}</p>
  {/if}

  {* ─────────────── ask for one ─────────────── *}
  <h3 class="ts-space__subtitle-h">{l s='Ask TWIZA for a badge' d='Modules.Twizasolidarity.Shop'}</h3>
  {if !$tsB.requestable}
    <p class="ts-space__empty">{l s='No badge can be asked for at the moment.' d='Modules.Twizasolidarity.Shop'}</p>
  {else}
    <p class="ts-space__hint">{l s='Choose a badge from the list TWIZA keeps and fill in what it asks for. TWIZA checks your answers and your documents, then grants or refuses it; nothing is shown to customers before that.' d='Modules.Twizasolidarity.Shop'}</p>
    <ul class="ts-space__cards ts-badgeask">
      {foreach from=$tsB.requestable item=b}
        <li class="ts-space__card{if $tsB.chosen && $tsB.chosen.id_ts_badge == $b.id_ts_badge} is-chosen{/if}">
          <div class="ts-space__card-head">
            <h4 class="ts-space__card-title">{$b.name|escape:'html':'UTF-8'}</h4>
            {if $b.state == 'pending'}<span class="ts-space__state ts-space__state--open">{l s='Your request is waiting for TWIZA' d='Modules.Twizasolidarity.Shop'}</span>
            {elseif $b.state == 'held'}<span class="ts-space__state ts-space__state--done">{l s='You hold it' d='Modules.Twizasolidarity.Shop'}</span>{/if}
          </div>
          {if $b.short_description}<p class="ts-space__card-text" dir="auto">{$b.short_description|escape:'html':'UTF-8'}</p>{/if}
          {if $b.needs_certificate}<p class="ts-space__hint">{l s='TWIZA asks for the certificate: its number and the date it ends.' d='Modules.Twizasolidarity.Shop'}</p>{/if}
          {if $b.state == 'open' && $tsB.may_ask && !($tsB.chosen && $tsB.chosen.id_ts_badge == $b.id_ts_badge)}
            <a class="ts-space__button ts-space__button--quiet" href="{$b.ask_url|escape:'html':'UTF-8'}">{l s='Ask for this badge' d='Modules.Twizasolidarity.Shop'}</a>
          {/if}
        </li>
      {/foreach}
    </ul>
    {if !$tsB.may_ask}
      <p class="ts-space__footnote">{l s='Only a member who may change your profile can ask for a badge in your name.' d='Modules.Twizasolidarity.Shop'}</p>
    {/if}
  {/if}

  {* ─────────────── the chosen badge's form ─────────────── *}
  {if $tsB.chosen && $tsB.may_ask}
    {assign var=tsC value=$tsB.chosen}
    {assign var=tsP value=$tsB.posted}
    {assign var=tsE value=$tsB.errors}
    <form id="ts-badge-form" class="ts-space__form ts-space__form--block" method="post" enctype="multipart/form-data" action="{$ts_action_url|escape:'html':'UTF-8'}">
      <h4 class="ts-space__subtitle-h">{l s='Ask for « %name% »' d='Modules.Twizasolidarity.Shop' sprintf=['%name%' => $tsC.name]}</h4>
      <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
      <input type="hidden" name="section" value="badges">
      <input type="hidden" name="badge" value="{$tsC.id_ts_badge|intval}">

      <fieldset class="ts-badgeform__group">
        <legend>{l s='The certificate' d='Modules.Twizasolidarity.Shop'}</legend>
        <div class="ts-space__field{if isset($tsE['box:reference'])} is-invalid{/if}">
          <label for="ts_badge_reference">{l s='Certificate number or reference' d='Modules.Twizasolidarity.Shop'}{if $tsC.needs_certificate} *{/if}</label>
          <input id="ts_badge_reference" name="ts_badge_reference" type="text" maxlength="128" dir="ltr"{if $tsC.needs_certificate} required{/if} value="{$tsP.common.reference|default:''|escape:'html':'UTF-8'}">
          {if isset($tsE['box:reference'])}<span class="ts-space__field-error">{$tsE['box:reference']|escape:'html':'UTF-8'}</span>{/if}
        </div>
        <div class="ts-space__field{if isset($tsE['box:issuer'])} is-invalid{/if}">
          <label for="ts_badge_issuer">{l s='Issued by' d='Modules.Twizasolidarity.Shop'}</label>
          <input id="ts_badge_issuer" name="ts_badge_issuer" type="text" maxlength="128" dir="auto" value="{$tsP.common.issuer|default:''|escape:'html':'UTF-8'}">
          <span class="ts-space__hint">{l s='The body that delivered it: ONSSA, Ecocert, a ministry…' d='Modules.Twizasolidarity.Shop'}</span>
          {if isset($tsE['box:issuer'])}<span class="ts-space__field-error">{$tsE['box:issuer']|escape:'html':'UTF-8'}</span>{/if}
        </div>
        <div class="ts-space__field{if isset($tsE['box:expires_on'])} is-invalid{/if}">
          <label for="ts_badge_expires_on">{l s='Valid until' d='Modules.Twizasolidarity.Shop'}{if $tsC.needs_certificate} *{/if}</label>
          <input id="ts_badge_expires_on" name="ts_badge_expires_on" type="date" min="{$tsB.today|escape:'html':'UTF-8'}"{if $tsC.needs_certificate} required{/if} value="{$tsP.common.expires_on|default:''|escape:'html':'UTF-8'}">
          {if isset($tsE['box:expires_on'])}<span class="ts-space__field-error">{$tsE['box:expires_on']|escape:'html':'UTF-8'}</span>{/if}
        </div>
      </fieldset>

      {if $tsC.fields}
        <fieldset class="ts-badgeform__group">
          <legend>{l s='What this badge asks for' d='Modules.Twizasolidarity.Shop'}</legend>
          {foreach from=$tsC.fields item=f}
            {assign var=tsK value="field:`$f.id_ts_badge_field`"}
            {assign var=tsId value="ts_badge_f`$f.id_ts_badge_field`"}
            <div class="ts-space__field{if isset($tsE[$tsK])} is-invalid{/if}">
              <label for="{$tsId|escape:'html':'UTF-8'}" dir="auto">{$f.label|escape:'html':'UTF-8'}{if $f.required} *{/if}</label>
              {if $f.field_type == 'file'}
                <input id="{$tsId|escape:'html':'UTF-8'}" name="ts_badge_file[{$f.id_ts_badge_field|intval}]" type="file" accept=".pdf,.jpg,.jpeg,.png"{if $f.required} required{/if}>
                <span class="ts-space__hint">{l s='PDF, JPG or PNG, 10 MB at most.' d='Modules.Twizasolidarity.Shop'}</span>
              {elseif $f.field_type == 'choice'}
                <select id="{$tsId|escape:'html':'UTF-8'}" name="ts_badge_value[{$f.id_ts_badge_field|intval}]"{if $f.required} required{/if} dir="auto">
                  <option value="">—</option>
                  {foreach from=$f.choices key=k item=option}
                    <option value="{$k+1|intval}"{if isset($tsP.values[$f.id_ts_badge_field]) && $tsP.values[$f.id_ts_badge_field] == $k+1} selected{/if}>{$option|escape:'html':'UTF-8'}</option>
                  {/foreach}
                </select>
              {elseif $f.field_type == 'date'}
                <input id="{$tsId|escape:'html':'UTF-8'}" name="ts_badge_value[{$f.id_ts_badge_field|intval}]" type="date"{if $f.required} required{/if} value="{$tsP.values[$f.id_ts_badge_field]|default:''|escape:'html':'UTF-8'}">
              {elseif $f.field_type == 'number'}
                <input id="{$tsId|escape:'html':'UTF-8'}" name="ts_badge_value[{$f.id_ts_badge_field|intval}]" type="text" inputmode="decimal" dir="ltr"{if $f.required} required{/if} value="{$tsP.values[$f.id_ts_badge_field]|default:''|escape:'html':'UTF-8'}">
              {else}
                <input id="{$tsId|escape:'html':'UTF-8'}" name="ts_badge_value[{$f.id_ts_badge_field|intval}]" type="text" maxlength="255" dir="auto"{if $f.required} required{/if} value="{$tsP.values[$f.id_ts_badge_field]|default:''|escape:'html':'UTF-8'}">
              {/if}
              {if $f.help}<span class="ts-space__hint" dir="auto">{$f.help|escape:'html':'UTF-8'}</span>{/if}
              {if isset($tsE[$tsK])}<span class="ts-space__field-error">{$tsE[$tsK]|escape:'html':'UTF-8'}</span>{/if}
            </div>
          {/foreach}
        </fieldset>
      {/if}

      <div class="ts-space__field{if isset($tsE['box:note'])} is-invalid{/if}">
        <label for="ts_badge_note">{l s='A word for TWIZA (optional)' d='Modules.Twizasolidarity.Shop'}</label>
        <textarea id="ts_badge_note" name="ts_badge_note" rows="2" maxlength="1000" dir="auto">{$tsP.common.note|default:''|escape:'html':'UTF-8'}</textarea>
        {if isset($tsE['box:note'])}<span class="ts-space__field-error">{$tsE['box:note']|escape:'html':'UTF-8'}</span>{/if}
      </div>
      <p class="ts-space__hint">{l s='Boxes marked * are required.' d='Modules.Twizasolidarity.Shop'}</p>
      <button type="submit" name="ts_revision_action" value="badge_request" class="ts-space__button">{l s='Send my request' d='Modules.Twizasolidarity.Shop'}</button>
      <a class="ts-space__button ts-space__button--quiet" href="{$tsB.list_url|escape:'html':'UTF-8'}">{l s='Cancel' d='Modules.Twizasolidarity.Shop'}</a>
    </form>
  {/if}

  {* ─────────────── its requests ─────────────── *}
  {if $tsB.requests}
    <h3 class="ts-space__subtitle-h">{l s='Your requests' d='Modules.Twizasolidarity.Shop'}</h3>
    <ul class="ts-space__cards">
      {foreach from=$tsB.requests item=r}
        <li class="ts-space__card">
          <div class="ts-space__card-head">
            <h4 class="ts-space__card-title">{$r.badge_name|escape:'html':'UTF-8'}</h4>
            <bdi class="ts-space__card-code">BRQ-{$r.id_ts_badge_request|intval}</bdi>
            <span class="ts-space__state{if $r.status == 'pending'} ts-space__state--open{elseif $r.status == 'approved'} ts-space__state--done{/if}">{$r.status_label|escape:'html':'UTF-8'}</span>
          </div>
          <ul class="ts-space__proposal-list">
            <li>{l s='Sent on' d='Modules.Twizasolidarity.Shop'} <bdi>{$r.sent_on|escape:'html':'UTF-8'}</bdi></li>
            {if $r.evidence_reference}<li>{l s='Certificate number or reference' d='Modules.Twizasolidarity.Shop'}: <bdi>{$r.evidence_reference|escape:'html':'UTF-8'}</bdi></li>{/if}
            {if $r.issuer}<li>{l s='Issued by' d='Modules.Twizasolidarity.Shop'}: <span dir="auto">{$r.issuer|escape:'html':'UTF-8'}</span></li>{/if}
            {if $r.expires_on}<li>{l s='Valid until' d='Modules.Twizasolidarity.Shop'} <bdi>{$r.expires_on|escape:'html':'UTF-8'}</bdi></li>{/if}
            {foreach from=$r.answers item=a}
              <li><span dir="auto">{$a.label|escape:'html':'UTF-8'}</span>: <span dir="auto">{$a.text|escape:'html':'UTF-8'}</span></li>
            {/foreach}
            {if $r.decided_on}<li>{l s='Decided on' d='Modules.Twizasolidarity.Shop'} <bdi>{$r.decided_on|escape:'html':'UTF-8'}</bdi></li>{/if}
          </ul>
          {if $r.decision_note}<p class="ts-space__card-text" dir="auto"><strong>{l s='TWIZA' d='Modules.Twizasolidarity.Shop'}:</strong> {$r.decision_note|escape:'html':'UTF-8'}</p>{/if}
          {if $r.status == 'pending' && $tsB.may_ask}
            <form class="ts-space__form" method="post" action="{$ts_action_url|escape:'html':'UTF-8'}">
              <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
              <input type="hidden" name="section" value="badges">
              <input type="hidden" name="ts_badge_request" value="{$r.id_ts_badge_request|intval}">
              <button type="submit" name="ts_revision_action" value="badge_request_withdraw" class="ts-space__button ts-space__button--quiet">{l s='Withdraw my request' d='Modules.Twizasolidarity.Shop'}</button>
            </form>
          {/if}
        </li>
      {/foreach}
    </ul>
  {/if}
{/if}
