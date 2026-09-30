{*
 * Partners you referred — the référenceur's section.
 *
 * Profils Twiza.xlsx: « transmettre un dossier exploitable », « éviter les
 * doublons », « enregistrer l'origine du référencement » and « informer le
 * Référenceur de leur validation ou rejet ».
 *
 * ADR-305: the référenceur SENDS a producer's file here. The file creates no
 * partner and records no referral; an employee reads it and decides, and the
 * decision and its reason are shown below. Nothing is sent outward. Then the
 * partners TWIZA recorded as referred by this référenceur, as before — no
 * amount: the bonus is in « What you are owed ».
 *}
{assign var=tsDraft value=$ts_view.referrals.draft}
{if $ts_view.referrals.may_send}
<form class="ts-space__form ts-space__form--block" method="post" action="{$ts_action_url|escape:'html':'UTF-8'}">
  <h3 class="ts-space__subtitle-h">{l s='Send TWIZA a file about a producer' d='Modules.Twizasolidarity.Shop'}</h3>
  <p class="ts-space__hint">{l s='A real artisan or workshop you met. TWIZA calls them back, checks that they are not already known, and answers you here.' d='Modules.Twizasolidarity.Shop'}</p>
  <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
  <input type="hidden" name="section" value="referrals">
  <input type="hidden" name="ts_thread_key" value="{$ts_thread_key|escape:'html':'UTF-8'}">

  <div class="ts-space__field">
    <label for="ts_ref_name">{l s='Name of the producer' d='Modules.Twizasolidarity.Shop'}</label>
    <input id="ts_ref_name" name="ts_ref_name" type="text" maxlength="160" required dir="auto" value="{$tsDraft.name|default:''|escape:'html':'UTF-8'}">
  </div>
  <div class="ts-space__field">
    <label for="ts_ref_kind">{l s='Kind of producer' d='Modules.Twizasolidarity.Shop'}</label>
    <select id="ts_ref_kind" name="ts_ref_kind" required>
      <option value="">—</option>
      {foreach from=$ts_view.referrals.kind_options key=k item=label}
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
{if $ts_view.referrals.files}
  <ul class="ts-space__cards">
    {foreach from=$ts_view.referrals.files item=file}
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
            <input type="hidden" name="section" value="referrals">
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

<h3 class="ts-space__subtitle-h">{l s='Partners recorded from your files' d='Modules.Twizasolidarity.Shop'}</h3>
{if $ts_view.referrals.rows}
  <div class="ts-space__tablewrap">
    <table class="ts-space__table">
      <thead>
        <tr>
          <th>{l s='Partner' d='Modules.Twizasolidarity.Shop'}</th>
          <th>{l s='Role' d='Modules.Twizasolidarity.Shop'}</th>
          <th>{l s='Referred on' d='Modules.Twizasolidarity.Shop'}</th>
          <th>{l s='Participation' d='Modules.Twizasolidarity.Shop'}</th>
          <th>{l s='Verification' d='Modules.Twizasolidarity.Shop'}</th>
          <th>{l s='On sale at TWIZA' d='Modules.Twizasolidarity.Shop'}</th>
        </tr>
      </thead>
      <tbody>
        {foreach from=$ts_view.referrals.rows item=ref}
          <tr>
            <td dir="auto">{$ref.name|escape:'html':'UTF-8'}</td>
            <td>{$ref.kind_label|escape:"html":"UTF-8"}</td>
            <td>{if $ref.referred_at}{$ref.referred_at|date_format:'%Y-%m-%d'}{else}—{/if}</td>
            <td>
              {if $ref.status == 'approved'}{l s='approved' d='Modules.Twizasolidarity.Shop'}
              {elseif $ref.status == 'suspended'}{l s='suspended' d='Modules.Twizasolidarity.Shop'}
              {elseif $ref.status == 'under_review'}{l s='under review' d='Modules.Twizasolidarity.Shop'}
              {elseif $ref.status == 'archived'}{l s='archived' d='Modules.Twizasolidarity.Shop'}
              {else}{l s='draft' d='Modules.Twizasolidarity.Shop'}{/if}
            </td>
            <td>
              {if $ref.verification_status == 'verified'}{l s='verified' d='Modules.Twizasolidarity.Shop'}
              {elseif $ref.verification_status == 'pending'}{l s='pending' d='Modules.Twizasolidarity.Shop'}
              {elseif $ref.verification_status == 'rejected'}{l s='rejected' d='Modules.Twizasolidarity.Shop'}
              {elseif $ref.verification_status == 'expired'}{l s='expired' d='Modules.Twizasolidarity.Shop'}
              {else}{l s='not verified' d='Modules.Twizasolidarity.Shop'}{/if}
            </td>
            <td>{if $ref.live}{l s='Yes' d='Modules.Twizasolidarity.Shop'} ({$ref.approved_offers|intval}){else}{l s='Not yet' d='Modules.Twizasolidarity.Shop'}{/if}</td>
          </tr>
        {/foreach}
      </tbody>
    </table>
  </div>
{else}
  <p class="ts-space__empty">{l s='No partner is recorded as referred by you yet. When TWIZA registers a producer you brought, it appears here.' d='Modules.Twizasolidarity.Shop'}</p>
{/if}
<p class="ts-space__footnote">
  {l s='TWIZA records who referred each partner. Ask your TWIZA contact if a producer you brought is missing.' d='Modules.Twizasolidarity.Shop'}
</p>
