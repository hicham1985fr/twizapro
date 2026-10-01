{*
 * Products put out to you (ADR-310).
 *
 * TWIZA puts a catalogue product to the producers of its speciality; each
 * answers with its price to TWIZA, production time, capacity, the quantity it
 * can make and the TWIZA facility it would send to. A producer reads ITS OWN
 * answer — never another's (owner, 2026-09-30). An accepted answer becomes a
 * draft offer, which TWIZA then approves; orders are later shared among the
 * producers of a product by TWIZA's fair allocation.
 *}
{if $ts_view.calls.rows}
  <ul class="ts-space__cards">
    {foreach from=$ts_view.calls.rows item=c}
      <li class="ts-space__card">
        <div class="ts-space__card-head">
          <h3 class="ts-space__card-title" dir="auto">{$c.title|escape:'html':'UTF-8'}</h3>
          <span class="ts-space__card-code">{$c.code|escape:'html':'UTF-8'}</span>
          <span class="ts-space__state{if $c.status == 'open'} ts-space__state--open{/if}">{$c.status_label|escape:'html':'UTF-8'}</span>
        </div>
        <ul class="ts-space__proposal-list">
          <li>{l s='Product' d='Modules.Twizasolidarity.Shop'}: {$c.product_name|escape:'html':'UTF-8'}</li>
          {if $c.quantity_wanted}<li>{l s='Quantity TWIZA is looking for' d='Modules.Twizasolidarity.Shop'}: {$c.quantity_wanted|intval}</li>{/if}
          <li>{l s='Answers until' d='Modules.Twizasolidarity.Shop'} {$c.closes_on|escape:'html':'UTF-8'}</li>
        </ul>
        {if $c.brief}<p class="ts-space__card-text" dir="auto">{$c.brief|escape:'html':'UTF-8'|nl2br nofilter}</p>{/if}

        {if $c.answer_status}
          <p class="ts-space__card-text">
            <strong>{l s='Your answer' d='Modules.Twizasolidarity.Shop'}:</strong>
            <span class="ts-money">{$c.price_text|escape:'html':'UTF-8'}</span> ·
            {l s='%min% to %max% days' sprintf=['%min%' => $c.preparation_days_min|intval, '%max%' => $c.preparation_days_max|intval] d='Modules.Twizasolidarity.Shop'} ·
            {l s='Quantity' d='Modules.Twizasolidarity.Shop'} {$c.quantity_offered|intval}{if $c.point_code} → {$c.point_code|escape:'html':'UTF-8'}{/if}
            <br><span class="ts-space__state{if $c.answer_status == 'submitted'} ts-space__state--open{elseif $c.answer_status == 'accepted'} ts-space__state--done{/if}">{$c.answer_label|escape:'html':'UTF-8'}</span>
            {if $c.received_via}<br><small>{l s='Recorded by TWIZA from what you told it on %date%' sprintf=['%date%' => $c.received_on] d='Modules.Twizasolidarity.Shop'}</small>{/if}
            {if $c.decision_reason}<br><span dir="auto">{$c.decision_reason|escape:'html':'UTF-8'}</span>{/if}
          </p>
          {if $c.may_withdraw}
            <form class="ts-space__form" method="post" action="{$ts_action_url|escape:'html':'UTF-8'}">
              <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
              <input type="hidden" name="section" value="calls">
              <input type="hidden" name="ts_answer" value="{$c.answer_id|intval}">
              <button type="submit" name="ts_revision_action" value="call_withdraw" class="ts-space__button ts-space__button--quiet">{l s='Withdraw my answer' d='Modules.Twizasolidarity.Shop'}</button>
            </form>
          {/if}
        {/if}

        {if $c.may_answer}
          <form class="ts-space__form ts-space__form--block" method="post" action="{$ts_action_url|escape:'html':'UTF-8'}">
            <h4 class="ts-space__subtitle-h">{l s='Your terms for this product' d='Modules.Twizasolidarity.Shop'}</h4>
            <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
            <input type="hidden" name="section" value="calls">
            <input type="hidden" name="ts_thread_key" value="{$ts_thread_key|escape:'html':'UTF-8'}">
            <input type="hidden" name="ts_call" value="{$c.id_ts_supply_call|intval}">
            <div class="ts-space__field">
              <label for="ts_call_price_{$c.id_ts_supply_call|intval}">{l s='Your price to TWIZA, per unit (MAD)' d='Modules.Twizasolidarity.Shop'}</label>
              <input id="ts_call_price_{$c.id_ts_supply_call|intval}" name="ts_call_price" type="text" inputmode="decimal" required dir="ltr">
            </div>
            <div class="ts-space__field ts-space__field--pair">
              <span class="ts-space__field-legend">{l s='Production time, in days' d='Modules.Twizasolidarity.Shop'}</span>
              <label class="ts-space__sublabel" for="ts_call_lead_min_{$c.id_ts_supply_call|intval}">{l s='from' d='Modules.Twizasolidarity.Shop'}</label>
              <input id="ts_call_lead_min_{$c.id_ts_supply_call|intval}" name="ts_call_lead_min" type="number" min="0" max="365" step="1" required>
              <label class="ts-space__sublabel" for="ts_call_lead_max_{$c.id_ts_supply_call|intval}">{l s='to' d='Modules.Twizasolidarity.Shop'}</label>
              <input id="ts_call_lead_max_{$c.id_ts_supply_call|intval}" name="ts_call_lead_max" type="number" min="0" max="365" step="1" required>
            </div>
            <div class="ts-space__field ts-space__field--pair">
              <span class="ts-space__field-legend">{l s='Production capacity (optional)' d='Modules.Twizasolidarity.Shop'}</span>
              <label class="ts-space__sublabel" for="ts_call_capacity_{$c.id_ts_supply_call|intval}">{l s='how many' d='Modules.Twizasolidarity.Shop'}</label>
              <input id="ts_call_capacity_{$c.id_ts_supply_call|intval}" name="ts_call_capacity" type="number" min="1" step="1">
              <label class="ts-space__sublabel" for="ts_call_period_{$c.id_ts_supply_call|intval}">{l s='per' d='Modules.Twizasolidarity.Shop'}</label>
              <select id="ts_call_period_{$c.id_ts_supply_call|intval}" name="ts_call_period">
                <option value="day">{l s='day' d='Modules.Twizasolidarity.Shop'}</option>
                <option value="week" selected>{l s='week' d='Modules.Twizasolidarity.Shop'}</option>
                <option value="month">{l s='month' d='Modules.Twizasolidarity.Shop'}</option>
              </select>
            </div>
            <div class="ts-space__field">
              <label for="ts_call_quantity_{$c.id_ts_supply_call|intval}">{l s='Quantity you can make and send' d='Modules.Twizasolidarity.Shop'}</label>
              <input id="ts_call_quantity_{$c.id_ts_supply_call|intval}" name="ts_call_quantity" type="number" min="1" step="1" required>
            </div>
            <div class="ts-space__field">
              <label for="ts_call_point_{$c.id_ts_supply_call|intval}">{l s='TWIZA facility you would send to' d='Modules.Twizasolidarity.Shop'}</label>
              <select id="ts_call_point_{$c.id_ts_supply_call|intval}" name="ts_call_point" required>
                {foreach from=$ts_view.calls.points item=pt}<option value="{$pt.id_ts_sales_point|intval}">{$pt.code|escape:'html':'UTF-8'}</option>{/foreach}
              </select>
            </div>
            <div class="ts-space__field">
              <label for="ts_call_note_{$c.id_ts_supply_call|intval}">{l s='A word for TWIZA (optional)' d='Modules.Twizasolidarity.Shop'}</label>
              <textarea id="ts_call_note_{$c.id_ts_supply_call|intval}" name="ts_call_note" rows="2" maxlength="1000" dir="auto"></textarea>
            </div>
            <button type="submit" name="ts_revision_action" value="call_answer" class="ts-space__button">{l s='Send my answer' d='Modules.Twizasolidarity.Shop'}</button>
          </form>
        {/if}
      </li>
    {/foreach}
  </ul>
{else}
  <p class="ts-space__empty">{l s='No product has been put out to you yet. When TWIZA looks for makers of a product in your speciality, it appears here.' d='Modules.Twizasolidarity.Shop'}</p>
{/if}
<p class="ts-space__footnote">{l s='Your answer is read by TWIZA only; no other producer sees it. An accepted answer becomes an offer, and orders for the product are then shared fairly among its makers.' d='Modules.Twizasolidarity.Shop'}</p>
