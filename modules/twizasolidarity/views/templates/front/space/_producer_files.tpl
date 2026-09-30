{*
 * A producer file — the form and the files sent. Shared by the référenceur's
 * section (a referral) and the agrégateur's (its network, ADR-308): one form,
 * one table, one review screen; what an acceptance records depends on who sent it.
 *
 * @param array  tsRef      the section's view: may_send, files, kind_options, draft
 * @param string tsSection  where the form returns: referrals | network
 *}
{assign var=tsDraft value=$tsRef.draft}
{if $tsRef.may_send}
<form class="ts-space__form ts-space__form--block" method="post" action="{$ts_action_url|escape:'html':'UTF-8'}">
  <h3 class="ts-space__subtitle-h">{l s='Send TWIZA a file about a producer' d='Modules.Twizasolidarity.Shop'}</h3>
  <p class="ts-space__hint">{l s='A real artisan or workshop you met. TWIZA calls them back, checks that they are not already known, and answers you here.' d='Modules.Twizasolidarity.Shop'}</p>
  <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
  <input type="hidden" name="section" value="{$tsSection|escape:'html':'UTF-8'}">
  <input type="hidden" name="ts_thread_key" value="{$ts_thread_key|escape:'html':'UTF-8'}">

  <div class="ts-space__field">
    <label for="ts_ref_name">{l s='Name of the producer' d='Modules.Twizasolidarity.Shop'}</label>
    <input id="ts_ref_name" name="ts_ref_name" type="text" maxlength="160" required dir="auto" value="{$tsDraft.name|default:''|escape:'html':'UTF-8'}">
  </div>
  <div class="ts-space__field">
    <label for="ts_ref_kind">{l s='Kind of producer' d='Modules.Twizasolidarity.Shop'}</label>
    <select id="ts_ref_kind" name="ts_ref_kind" required>
      <option value="">—</option>
      {foreach from=$tsRef.kind_options key=k item=label}
        <option value="{$k|escape:'html':'UTF-8'}"{if $tsDraft.kind|default:'' == $k} selected{/if}>{$label|escape:'html':'UTF-8'}</option>
      {/foreach}
    </select>
  </div>
  <div class="ts-space__field">
    <label for="ts_ref_craft">{l s='What they make' d='Modules.Twizasolidarity.Shop'}</label>
    <input id="ts_ref_craft" name="ts_ref_craft" type="text" maxlength="160" required dir="auto" value="{$tsDraft.craft|default:''|escape:'html':'UTF-8'}">
  </div>
  <div class="ts-space__field">
    <label for="ts_ref_locality">{l s='Where they work (town, village or souk)' d='Modules.Twizasolidarity.Shop'}</label>
    <input id="ts_ref_locality" name="ts_ref_locality" type="text" maxlength="120" required dir="auto" value="{$tsDraft.locality|default:''|escape:'html':'UTF-8'}">
  </div>
  <div class="ts-space__field">
    <label for="ts_ref_phone">{l s='Their phone' d='Modules.Twizasolidarity.Shop'}</label>
    <input id="ts_ref_phone" name="ts_ref_phone" type="tel" maxlength="32" required dir="ltr" inputmode="tel" value="{$tsDraft.phone|default:''|escape:'html':'UTF-8'}">
    <small class="ts-space__hint">{l s='A Moroccan number: 06…, 07… or 05…. It is also how TWIZA recognises a producer already known.' d='Modules.Twizasolidarity.Shop'}</small>
  </div>
  <div class="ts-space__field">
    <label for="ts_ref_contact">{l s='Person to ask for (optional)' d='Modules.Twizasolidarity.Shop'}</label>
    <input id="ts_ref_contact" name="ts_ref_contact" type="text" maxlength="120" dir="auto" value="{$tsDraft.contact|default:''|escape:'html':'UTF-8'}">
  </div>
  <div class="ts-space__field">
    <label for="ts_ref_note">{l s='What TWIZA should know (optional)' d='Modules.Twizasolidarity.Shop'}</label>
    <textarea id="ts_ref_note" name="ts_ref_note" rows="3" maxlength="2000" dir="auto">{$tsDraft.note|default:''|escape:'html':'UTF-8'}</textarea>
  </div>
  <div class="ts-space__field">
    <label class="ts-profile__choice"><input type="checkbox" name="ts_ref_consent" value="1" required> {l s='The producer agreed to be introduced to TWIZA.' d='Modules.Twizasolidarity.Shop'}</label>
    <label class="ts-profile__choice"><input type="checkbox" name="ts_ref_no_promise" value="1" required> {l s='I promised them neither a listing nor an order.' d='Modules.Twizasolidarity.Shop'}</label>
  </div>
  <button type="submit" name="ts_revision_action" value="referral_submit" class="ts-space__button">{l s='Send the file to TWIZA' d='Modules.Twizasolidarity.Shop'}</button>
</form>
{/if}

<h3 class="ts-space__subtitle-h">{l s='Files you sent' d='Modules.Twizasolidarity.Shop'}</h3>
{if $tsRef.files}
  <ul class="ts-space__cards">
    {foreach from=$tsRef.files item=file}
      <li class="ts-space__card">
        <div class="ts-space__card-head">
          <h4 class="ts-space__card-title" dir="auto">{$file.producer_name|escape:'html':'UTF-8'}</h4>
          <span class="ts-space__card-code">{$file.code|escape:'html':'UTF-8'}</span>
          <span class="ts-space__state{if $file.is_open} ts-space__state--open{/if}">{$file.status_label|escape:'html':'UTF-8'}</span>
        </div>
        <ul class="ts-space__proposal-list">
          <li>{$file.kind_label|escape:'html':'UTF-8'} · <span dir="auto">{$file.craft|escape:'html':'UTF-8'}</span> · <span dir="auto">{$file.locality|escape:'html':'UTF-8'}</span></li>
          <li>{l s='Sent on' d='Modules.Twizasolidarity.Shop'} {$file.submitted_at|date_format:'%Y-%m-%d'}</li>
          {if $file.review_reason}<li>{l s='Answer from TWIZA' d='Modules.Twizasolidarity.Shop'}: <span dir="auto">{$file.review_reason|escape:'html':'UTF-8'}</span></li>{/if}
          {if $file.is_open && $file.duplicate_suspected}<li>{l s='This producer may already be known to TWIZA; it checks before answering.' d='Modules.Twizasolidarity.Shop'}</li>{/if}
        </ul>
        {if $file.may_withdraw}
          <form class="ts-space__form" method="post" action="{$ts_action_url|escape:'html':'UTF-8'}">
            <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
            <input type="hidden" name="section" value="{$tsSection|escape:'html':'UTF-8'}">
            <input type="hidden" name="ts_referral_id" value="{$file.id_ts_referral_submission|intval}">
            <button type="submit" name="ts_revision_action" value="referral_withdraw" class="ts-space__button ts-space__button--quiet">{l s='Withdraw this file' d='Modules.Twizasolidarity.Shop'}</button>
          </form>
        {/if}
      </li>
    {/foreach}
  </ul>
{else}
  <p class="ts-space__empty">{l s='You have not sent any file yet.' d='Modules.Twizasolidarity.Shop'}</p>
{/if}

