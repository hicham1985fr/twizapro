{*
 * Advances (ADR-312).
 *
 * « Acompte possible pour une commande personnalisée ou nécessitant l'achat
 * de matières premières » (Profils Twiza.xlsx). An artisan or a production
 * unit asks against what TWIZA asked it for; TWIZA decides, pays by hand and
 * deducts the advance from a later statement. Owners only: an advance is
 * money, like the statements. What is still to deduct is read from the
 * requests, never kept as a balance.
 *}
{if !$ts_view.advances.may_view}
  <p class="ts-space__empty">{l s='Advances are handled by the owners of this space.' d='Modules.Twizasolidarity.Shop'}</p>
{else}
  {if $ts_view.advances.to_deduct_text}
    <p class="ts-space__card-text"><strong>{l s='Paid to you and still to be deducted' d='Modules.Twizasolidarity.Shop'}:</strong> <span class="ts-money">{$ts_view.advances.to_deduct_text|escape:'html':'UTF-8'}</span></p>
  {/if}

  {if $ts_view.advances.rows}
    <ul class="ts-space__cards">
      {foreach from=$ts_view.advances.rows item=a}
        <li class="ts-space__card">
          <div class="ts-space__card-head">
            <h3 class="ts-space__card-title"><span class="ts-money">{$a.asked_text|escape:'html':'UTF-8'}</span></h3>
            <bdi class="ts-space__card-code">{$a.code|escape:'html':'UTF-8'}</bdi>
            <span class="ts-space__state{if $a.status == 'submitted' || $a.status == 'approved'} ts-space__state--open{elseif $a.status == 'paid' || $a.status == 'deducted'} ts-space__state--done{/if}">{$a.status_label|escape:'html':'UTF-8'}</span>
          </div>
          <ul class="ts-space__proposal-list">
            <li>{l s='What the advance is for' d='Modules.Twizasolidarity.Shop'}: {$a.purpose_label|escape:'html':'UTF-8'}</li>
            <li>{l s='Against' d='Modules.Twizasolidarity.Shop'}: <bdi style="white-space:nowrap">{$a.against_code|escape:'html':'UTF-8'}</bdi> · <span dir="auto">{$a.product_name|escape:'html':'UTF-8'}</span></li>
            {if $a.granted_text}<li>{l s='Granted by TWIZA' d='Modules.Twizasolidarity.Shop'}: <span class="ts-money">{$a.granted_text|escape:'html':'UTF-8'}</span></li>{/if}
            {if $a.paid_on}<li>{l s='Paid on' d='Modules.Twizasolidarity.Shop'} <bdi>{$a.paid_on|escape:'html':'UTF-8'}</bdi></li>{/if}
            {if $a.statement_code}<li>{l s='Deducted on statement' d='Modules.Twizasolidarity.Shop'} <bdi style="white-space:nowrap">{$a.statement_code|escape:'html':'UTF-8'}</bdi></li>{/if}
          </ul>
          {if $a.decision_reason}<p class="ts-space__card-text" dir="auto"><strong>{l s='TWIZA' d='Modules.Twizasolidarity.Shop'}:</strong> {$a.decision_reason|escape:'html':'UTF-8'}</p>{/if}
          {if $a.status == 'submitted' && $ts_view.advances.may_ask}
            <form class="ts-space__form" method="post" action="{$ts_action_url|escape:'html':'UTF-8'}">
              <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
              <input type="hidden" name="section" value="advances">
              <input type="hidden" name="ts_advance" value="{$a.id_ts_advance_request|intval}">
              <button type="submit" name="ts_revision_action" value="advance_withdraw" class="ts-space__button ts-space__button--quiet">{l s='Withdraw my request' d='Modules.Twizasolidarity.Shop'}</button>
            </form>
          {/if}
        </li>
      {/foreach}
    </ul>
  {/if}

  {if $ts_view.advances.may_ask}
    {if $ts_view.advances.bases}
      <form class="ts-space__form ts-space__form--block" method="post" action="{$ts_action_url|escape:'html':'UTF-8'}">
        <h4 class="ts-space__subtitle-h">{l s='Ask for an advance' d='Modules.Twizasolidarity.Shop'}</h4>
        <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
        <input type="hidden" name="section" value="advances">
        <input type="hidden" name="ts_thread_key" value="{$ts_thread_key|escape:'html':'UTF-8'}">
        <div class="ts-space__field">
          <label for="ts_advance_basis">{l s='What TWIZA asked you for' d='Modules.Twizasolidarity.Shop'}</label>
          <select id="ts_advance_basis" name="ts_advance_basis" required dir="auto">
            {foreach from=$ts_view.advances.bases key=k item=b}<option value="{$k|escape:'html':'UTF-8'}">{$b.text|escape:'html':'UTF-8'}</option>{/foreach}
          </select>
        </div>
        <div class="ts-space__field">
          <label for="ts_advance_purpose">{l s='What the advance is for' d='Modules.Twizasolidarity.Shop'}</label>
          <select id="ts_advance_purpose" name="ts_advance_purpose" required>
            {foreach from=$ts_view.advances.purposes key=k item=p}<option value="{$k|escape:'html':'UTF-8'}">{$p|escape:'html':'UTF-8'}</option>{/foreach}
          </select>
        </div>
        <div class="ts-space__field">
          <label for="ts_advance_amount">{l s='Amount you ask (MAD)' d='Modules.Twizasolidarity.Shop'}</label>
          <input id="ts_advance_amount" name="ts_advance_amount" type="text" inputmode="decimal" required dir="ltr">
        </div>
        <div class="ts-space__field">
          <label for="ts_advance_note">{l s='A word for TWIZA (optional)' d='Modules.Twizasolidarity.Shop'}</label>
          <textarea id="ts_advance_note" name="ts_advance_note" rows="2" maxlength="1000" dir="auto"></textarea>
        </div>
        <button type="submit" name="ts_revision_action" value="advance_request" class="ts-space__button">{l s='Send my request' d='Modules.Twizasolidarity.Shop'}</button>
      </form>
    {elseif !$ts_view.advances.rows}
      <p class="ts-space__empty">{l s='An advance is asked against something TWIZA asked you for: an accepted answer to a product put out to you, or a supply request. You have none open yet.' d='Modules.Twizasolidarity.Shop'}</p>
    {/if}
  {/if}
  <p class="ts-space__footnote">{l s='TWIZA pays an approved advance by hand, then deducts it from one of your next statements. It is not a loan account: nothing else is added to it.' d='Modules.Twizasolidarity.Shop'}</p>
{/if}
