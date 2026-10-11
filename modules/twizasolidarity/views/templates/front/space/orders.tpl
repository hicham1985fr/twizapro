{*
 * What TWIZA has asked you to supply.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A REQUEST TO SUPPLY, NOT A CUSTOMER'S ORDER.                          │
 * │                                                                        │
 * │  Under `twiza_stock` the cooperative never ships to a buyer: goods go  │
 * │  to a TWIZA sales point and TWIZA fulfils from there. So this table    │
 * │  says what was asked of THEM and nothing about who is waiting for it — │
 * │  no name, no address, no phone, no order number. The reference is the  │
 * │  assignment's own fingerprint, which is not a sequence anyone can walk.│
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The price and the delay are the ones agreed WHEN the line was assigned, not
 * what the offer says today. Showing today's terms would quietly restate what
 * was agreed.
 *}
{if !$ts_view.orders.available}

  <p class="ts-space__empty">
    {l s='Supply requests are not available for your cooperative.' d='Modules.Twizasolidarity.Shop'}
  </p>

{elseif $ts_view.orders.lines|@count == 0}

  <p class="ts-space__empty">
    {l s='Nothing has been asked of you yet. A request appears here the moment TWIZA assigns one of its order lines to you.' d='Modules.Twizasolidarity.Shop'}
  </p>

{else}

  <div class="ts-space__tablewrap">
    <table class="ts-space__table">
      <thead>
        <tr>
          <th scope="col">{l s='Reference' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='Product' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='Quantity' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='Agreed price' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='Agreed delay' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='Asked on' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='State' d='Modules.Twizasolidarity.Shop'}</th>
        </tr>
      </thead>
      <tbody>
        {foreach from=$ts_view.orders.lines item=line}
          <tr>
            <td class="ts-space__cell-title" data-label="{l s='Reference' d='Modules.Twizasolidarity.Shop'}">
              <code class="ts-space__code">{$line.reference|escape:'html':'UTF-8'}</code>
            </td>
            <td data-label="{l s='Product' d='Modules.Twizasolidarity.Shop'}">
              {$line.product|escape:'html':'UTF-8'}
              {if $line.offer_code}
                <br><small>{$line.offer_code|escape:'html':'UTF-8'}</small>
              {/if}
            </td>
            <td data-label="{l s='Quantity' d='Modules.Twizasolidarity.Shop'}">{$line.quantity|intval}</td>
            <td data-label="{l s='Agreed price' d='Modules.Twizasolidarity.Shop'}">
              {if $line.price > 0}
                {$line.price|string_format:'%.2f'} {$line.currency|escape:'html':'UTF-8'}
              {else}
                &mdash;
              {/if}
            </td>
            <td data-label="{l s='Agreed delay' d='Modules.Twizasolidarity.Shop'}">
              {if $line.lead_min === null || $line.lead_max === null}
                &mdash;
              {else}
                {l s='%min% to %max% days' sprintf=['%min%' => $line.lead_min, '%max%' => $line.lead_max] d='Modules.Twizasolidarity.Shop'}
              {/if}
            </td>
            <td data-label="{l s='Asked on' d='Modules.Twizasolidarity.Shop'}">
              {$line.requested_at|substr:0:10|escape:'html':'UTF-8'}
            </td>
            <td data-label="{l s='State' d='Modules.Twizasolidarity.Shop'}">
              {if $line.is_open}
                <span class="ts-space__state ts-space__state--open">{l s='To supply' d='Modules.Twizasolidarity.Shop'}</span>
              {elseif $line.is_done}
                <span class="ts-space__state ts-space__state--done">{l s='Completed' d='Modules.Twizasolidarity.Shop'}</span>
              {else}
                <span class="ts-space__state">{l s='Closed' d='Modules.Twizasolidarity.Shop'}</span>
              {/if}
            </td>
          </tr>
        {/foreach}
      </tbody>
    </table>
  </div>

{/if}

{* ADR-306 — the supplier's answer, per open request. It is a document:
   TWIZA applies it to the request (accepted, or released to another
   supplier). A later answer replaces an earlier one until then. *}
{if $ts_view.orders.lines}
  {foreach from=$ts_view.orders.lines item=line}
    {if $line.answer || $line.may_answer}
      <div class="ts-space__card">
        <div class="ts-space__card-head">
          <h4 class="ts-space__card-title">{$line.product|escape:'html':'UTF-8'} × {$line.quantity|intval}</h4>
          <span class="ts-space__card-code">{$line.reference|escape:'html':'UTF-8'}</span>
        </div>
        {if $line.answer}
          <p class="ts-space__card-text">
            <strong>{l s='Your answer' d='Modules.Twizasolidarity.Shop'}:</strong> {$line.answer.response_label|escape:'html':'UTF-8'}{if $line.answer.ready_by} — {l s='by' d='Modules.Twizasolidarity.Shop'} {$line.answer.ready_by|escape:'html':'UTF-8'}{/if}{if $line.answer.reason_label} — {$line.answer.reason_label|escape:'html':'UTF-8'}{/if}{if $line.answer.note}: <span dir="auto">{$line.answer.note|escape:'html':'UTF-8'}</span>{/if}
            <br><span class="ts-space__state{if !$line.answer.applied} ts-space__state--open{else} ts-space__state--done{/if}">{$line.answer.applied_label|escape:'html':'UTF-8'}</span>
          </p>
        {/if}
        {if $line.may_answer}
          <form class="ts-space__form ts-space__form--block" method="post" action="{$ts_action_url|escape:'html':'UTF-8'}">
            <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
            <input type="hidden" name="section" value="orders">
            <input type="hidden" name="ts_thread_key" value="{$ts_thread_key|escape:'html':'UTF-8'}">
            <input type="hidden" name="ts_supply_ref" value="{$line.answer_key|escape:'html':'UTF-8'}">
            <div class="ts-space__field">
              <span class="ts-space__field-legend">{if $line.answer}{l s='Change your answer' d='Modules.Twizasolidarity.Shop'}{else}{l s='Answer TWIZA' d='Modules.Twizasolidarity.Shop'}{/if}</span>
              {foreach from=$ts_view.orders.answer_options key=k item=label}
                <label class="ts-profile__choice"><input type="radio" name="ts_supply_response" value="{$k|escape:'html':'UTF-8'}" required> {$label|escape:'html':'UTF-8'}</label>
              {/foreach}
            </div>
            <div class="ts-space__field">
              <label for="ts_supply_ready_by_{$line.reference|escape:'html':'UTF-8'}">{l s='If by another date: which one' d='Modules.Twizasolidarity.Shop'}</label>
              <input id="ts_supply_ready_by_{$line.reference|escape:'html':'UTF-8'}" name="ts_supply_ready_by" type="date" dir="ltr">
            </div>
            <div class="ts-space__field">
              <label for="ts_supply_reason_{$line.reference|escape:'html':'UTF-8'}">{l s='If you cannot: why' d='Modules.Twizasolidarity.Shop'}</label>
              <select id="ts_supply_reason_{$line.reference|escape:'html':'UTF-8'}" name="ts_supply_reason">
                <option value="">—</option>
                {foreach from=$ts_view.orders.reason_options key=k item=label}<option value="{$k|escape:'html':'UTF-8'}">{$label|escape:'html':'UTF-8'}</option>{/foreach}
              </select>
            </div>
            <div class="ts-space__field">
              <label for="ts_supply_note_{$line.reference|escape:'html':'UTF-8'}">{l s='A word for TWIZA (optional)' d='Modules.Twizasolidarity.Shop'}</label>
              <textarea id="ts_supply_note_{$line.reference|escape:'html':'UTF-8'}" name="ts_supply_note" rows="2" maxlength="1000" dir="auto"></textarea>
            </div>
            <button type="submit" name="ts_revision_action" value="supply_respond" class="ts-space__button">{l s='Send my answer' d='Modules.Twizasolidarity.Shop'}</button>
          </form>
        {/if}
      </div>
    {/if}
  {/foreach}
{/if}

<p class="ts-space__footnote">
  {l s='You send the goods to TWIZA, not to the customer. This page never shows who ordered — that stays with TWIZA.' d='Modules.Twizasolidarity.Shop'}
</p>
