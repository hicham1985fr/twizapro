{*
 * Your sales point — the vendeur exposant's or the exploitant's section.
 *
 * The point(s) whose `operator_partner_id` names this partner: what is
 * sellable on the shelves (AvailabilityService — the one sellability figure,
 * the same the kiosk and the counter read) and how many counter sales it
 * recorded in thirty days. Counts only: what the sales were worth is the
 * commission conversation the owner deferred.
 *}
{if $ts_view.place.points}
  {foreach from=$ts_view.place.points item=pt}
    <div class="ts-space__note">
      <h3 class="ts-space__note-title" dir="auto">{$pt.name|escape:'html':'UTF-8'}</h3>
      <p class="ts-space__footnote">{$pt.code|escape:'html':'UTF-8'}{if $pt.city_name} · {$pt.city_name|escape:'html':'UTF-8'}{/if}</p>
      <div class="ts-space__stats" role="list">
        <div class="ts-space__stat" role="listitem">
          <span class="ts-space__stat-label">{l s='Products on the shelves' d='Modules.Twizasolidarity.Shop'}</span>
          <span class="ts-space__stat-value">{$pt.sellable_products|intval}</span>
        </div>
        <div class="ts-space__stat" role="listitem">
          <span class="ts-space__stat-label">{l s='Units available to sell' d='Modules.Twizasolidarity.Shop'}</span>
          <span class="ts-space__stat-value">{$pt.sellable_units|intval}</span>
        </div>
        <div class="ts-space__stat" role="listitem">
          <span class="ts-space__stat-label">{l s='Counter sales in the last 30 days' d='Modules.Twizasolidarity.Shop'}</span>
          <span class="ts-space__stat-value">{$pt.sales.count|intval}</span>
        </div>
      </div>
      {if $pt.sales.last}
        <p class="ts-space__footnote">{l s='Last sale recorded:' d='Modules.Twizasolidarity.Shop'} {$pt.sales.last|date_format:'%Y-%m-%d'}</p>
      {/if}

      {* ADR-307 — the sales statement: what the till recorded at this point.
         Amounts and commission for owners, like the statements. *}
      <h4 class="ts-space__subtitle-h">{l s='Sales in the last 30 days' d='Modules.Twizasolidarity.Shop'}</h4>
      {if $pt.statement.movements}
        <div class="ts-space__tablewrap">
          <table class="ts-space__table">
            <thead><tr>
              <th scope="col">{l s='Date' d='Modules.Twizasolidarity.Shop'}</th>
              <th scope="col">{l s='Products' d='Modules.Twizasolidarity.Shop'}</th>
              {if $ts_view.place.show_money}
                <th scope="col">{l s='Collected' d='Modules.Twizasolidarity.Shop'}</th>
                <th scope="col">{l s='Your commission' d='Modules.Twizasolidarity.Shop'}</th>
              {/if}
            </tr></thead>
            <tbody>
              {foreach from=$pt.statement.movements item=m}
                <tr>
                  <td class="ts-space__cell-title" data-label="{l s='Date' d='Modules.Twizasolidarity.Shop'}">{$m.occurred_at|date_format:'%Y-%m-%d %H:%M'}{if $m.movement_type == 'refund'} · {l s='refund' d='Modules.Twizasolidarity.Shop'}{/if}</td>
                  <td data-label="{l s='Products' d='Modules.Twizasolidarity.Shop'}">{if !$m.lines}<span class="ts-space__hint">{l s='Products not recorded on this sale' d='Modules.Twizasolidarity.Shop'}</span>{/if}{foreach from=$m.lines item=l name=ls}{$l.name|escape:'html':'UTF-8'} × {$l.quantity|intval}{if !$smarty.foreach.ls.last}<br>{/if}{/foreach}</td>
                  {if $ts_view.place.show_money}
                    <td data-label="{l s='Collected' d='Modules.Twizasolidarity.Shop'}"><span class="ts-money">{$m.amount_text|escape:'html':'UTF-8'}</span></td>
                    <td data-label="{l s='Your commission' d='Modules.Twizasolidarity.Shop'}"><span class="ts-money">{$m.commission_text|escape:'html':'UTF-8'}</span></td>
                  {/if}
                </tr>
              {/foreach}
            </tbody>
          </table>
        </div>
        <p class="ts-space__footnote">
          {l s='Units sold' d='Modules.Twizasolidarity.Shop'}: {$pt.statement.units|intval}{if $ts_view.place.show_money} · {l s='Collected' d='Modules.Twizasolidarity.Shop'}: <span class="ts-money">{$pt.statement.total_text|escape:'html':'UTF-8'}</span> · {l s='Your commission' d='Modules.Twizasolidarity.Shop'}: <span class="ts-money">{$pt.statement.commission_text|escape:'html':'UTF-8'}</span>{/if}
        </p>
      {else}
        <p class="ts-space__empty">{l s='No sale recorded at this point in the last 30 days.' d='Modules.Twizasolidarity.Shop'}</p>
      {/if}

      {if $ts_view.place.may_report && $pt.products}
        {* A BLIND count: the ledger's figure is not shown before counting, so
           the count is what is on the shelf, not what the screen said. *}
        <form class="ts-space__form ts-space__form--block" method="post" action="{$ts_action_url|escape:'html':'UTF-8'}">
          <h4 class="ts-space__subtitle-h">{l s='Count your shelves' d='Modules.Twizasolidarity.Shop'}</h4>
          <p class="ts-space__hint">{l s='Count what is physically on the shelves and in the back room, product by product. Leave a line empty if you did not count it; 0 means none is there.' d='Modules.Twizasolidarity.Shop'}</p>
          <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
          <input type="hidden" name="section" value="place">
          <input type="hidden" name="ts_point" value="{$pt.id|intval}">
          <input type="hidden" name="ts_thread_key" value="{$ts_thread_key|escape:'html':'UTF-8'}">
          {foreach from=$pt.products item=prod}
            <div class="ts-space__field ts-space__field--pair">
              <label for="ts_count_{$pt.id|intval}_{$prod.key|escape:'html':'UTF-8'}" dir="auto">{$prod.name|escape:'html':'UTF-8'}</label>
              <input id="ts_count_{$pt.id|intval}_{$prod.key|escape:'html':'UTF-8'}" name="ts_qty[{$prod.key|escape:'html':'UTF-8'}]" type="number" min="0" max="10000" step="1" inputmode="numeric">
            </div>
          {/foreach}
          <div class="ts-space__field">
            <label for="ts_count_note_{$pt.id|intval}">{l s='A word for TWIZA (optional)' d='Modules.Twizasolidarity.Shop'}</label>
            <textarea id="ts_count_note_{$pt.id|intval}" name="ts_point_note" rows="2" maxlength="1000" dir="auto"></textarea>
          </div>
          <button type="submit" name="ts_revision_action" value="point_count" class="ts-space__button">{l s='Send my count' d='Modules.Twizasolidarity.Shop'}</button>
        </form>

        <form class="ts-space__form ts-space__form--block" method="post" action="{$ts_action_url|escape:'html':'UTF-8'}">
          <h4 class="ts-space__subtitle-h">{l s='Ask for a restock' d='Modules.Twizasolidarity.Shop'}</h4>
          <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
          <input type="hidden" name="section" value="place">
          <input type="hidden" name="ts_point" value="{$pt.id|intval}">
          <input type="hidden" name="ts_thread_key" value="{$ts_thread_key|escape:'html':'UTF-8'}">
          {foreach from=$pt.products item=prod}
            <div class="ts-space__field ts-space__field--pair">
              <label for="ts_restock_{$pt.id|intval}_{$prod.key|escape:'html':'UTF-8'}" dir="auto">{$prod.name|escape:'html':'UTF-8'}</label>
              <input id="ts_restock_{$pt.id|intval}_{$prod.key|escape:'html':'UTF-8'}" name="ts_qty[{$prod.key|escape:'html':'UTF-8'}]" type="number" min="0" max="10000" step="1" inputmode="numeric">
            </div>
          {/foreach}
          <div class="ts-space__field">
            <label for="ts_restock_note_{$pt.id|intval}">{l s='Why, or by when (optional)' d='Modules.Twizasolidarity.Shop'}</label>
            <textarea id="ts_restock_note_{$pt.id|intval}" name="ts_point_note" rows="2" maxlength="1000" dir="auto"></textarea>
          </div>
          <button type="submit" name="ts_revision_action" value="point_restock" class="ts-space__button">{l s='Send the request' d='Modules.Twizasolidarity.Shop'}</button>
        </form>
      {/if}

      {* ADR-322 — opening hours: the week in force, and a proposal TWIZA applies. *}
      <h4 class="ts-space__subtitle-h">{l s='Opening hours' d='Modules.Twizasolidarity.Shop'}</h4>
      {if $pt.hours}
        <ul class="ts-space__proposal-list">
          {foreach from=$ts_view.place.weekdays key=day item=dayName}
            <li>{$dayName|escape:'html':'UTF-8'}: {if isset($pt.hours[$day])}{if $pt.hours[$day].is_closed}{l s='closed' d='Modules.Twizasolidarity.Shop'}{else}<bdi>{$pt.hours[$day].opens_at|truncate:5:''|escape:'html':'UTF-8'} – {$pt.hours[$day].closes_at|truncate:5:''|escape:'html':'UTF-8'}</bdi>{/if}{else}—{/if}</li>
          {/foreach}
        </ul>
      {else}
        <p class="ts-space__empty">{l s='No opening hours recorded for this point yet.' d='Modules.Twizasolidarity.Shop'}</p>
      {/if}
      {if $pt.hours_request}
        <p class="ts-space__card-text">{l s='Your last proposal' d='Modules.Twizasolidarity.Shop'}: <span class="ts-space__state{if $pt.hours_request.status == 'submitted'} ts-space__state--open{elseif $pt.hours_request.status == 'applied'} ts-space__state--done{/if}">{$pt.hours_request.status_label|escape:'html':'UTF-8'}</span>{if $pt.hours_request.decision_reason} — <span dir="auto">{$pt.hours_request.decision_reason|escape:'html':'UTF-8'}</span>{/if}</p>
      {/if}
      {if $ts_view.place.may_report && (!$pt.hours_request || $pt.hours_request.status != 'submitted')}
        <form class="ts-space__form ts-space__form--block" method="post" action="{$ts_action_url|escape:'html':'UTF-8'}">
          <p class="ts-space__hint">{l s='Propose the week of opening hours. TWIZA applies it; until then the hours above stay.' d='Modules.Twizasolidarity.Shop'}</p>
          <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
          <input type="hidden" name="section" value="place">
          <input type="hidden" name="ts_point" value="{$pt.id|intval}">
          <input type="hidden" name="ts_thread_key" value="{$ts_thread_key|escape:'html':'UTF-8'}">
          {foreach from=$ts_view.place.weekdays key=day item=dayName}
            <div class="ts-space__field ts-space__field--pair">
              <span class="ts-space__field-legend">{$dayName|escape:'html':'UTF-8'}</span>
              <label class="ts-space__sublabel" for="ts_h_{$pt.id|intval}_{$day|intval}_o">{l s='from' d='Modules.Twizasolidarity.Shop'}</label>
              <input id="ts_h_{$pt.id|intval}_{$day|intval}_o" name="ts_hours[{$day|intval}][opens]" type="time" value="{if isset($pt.hours[$day]) && !$pt.hours[$day].is_closed}{$pt.hours[$day].opens_at|truncate:5:''|escape:'html':'UTF-8'}{/if}">
              <label class="ts-space__sublabel" for="ts_h_{$pt.id|intval}_{$day|intval}_c">{l s='to' d='Modules.Twizasolidarity.Shop'}</label>
              <input id="ts_h_{$pt.id|intval}_{$day|intval}_c" name="ts_hours[{$day|intval}][closes]" type="time" value="{if isset($pt.hours[$day]) && !$pt.hours[$day].is_closed}{$pt.hours[$day].closes_at|truncate:5:''|escape:'html':'UTF-8'}{/if}">
              <label class="ts-profile__choice"><input type="checkbox" name="ts_hours[{$day|intval}][closed]" value="1"{if isset($pt.hours[$day]) && $pt.hours[$day].is_closed} checked{/if}> {l s='closed' d='Modules.Twizasolidarity.Shop'}</label>
            </div>
          {/foreach}
          <div class="ts-space__field">
            <label for="ts_hours_note_{$pt.id|intval}">{l s='A word for TWIZA (optional)' d='Modules.Twizasolidarity.Shop'}</label>
            <textarea id="ts_hours_note_{$pt.id|intval}" name="ts_point_note" rows="2" maxlength="1000" dir="auto"></textarea>
          </div>
          <button type="submit" name="ts_revision_action" value="point_hours" class="ts-space__button">{l s='Propose these hours' d='Modules.Twizasolidarity.Shop'}</button>
        </form>
      {/if}
    </div>
  {/foreach}
{else}
  <p class="ts-space__empty">{l s='No sales point is assigned to you yet. TWIZA links your point to your account.' d='Modules.Twizasolidarity.Shop'}</p>
{/if}

{if $ts_view.place.counts}
  <h3 class="ts-space__subtitle-h">{l s='Your counts' d='Modules.Twizasolidarity.Shop'}</h3>
  <ul class="ts-space__cards">
    {foreach from=$ts_view.place.counts item=c}
      <li class="ts-space__card">
        <div class="ts-space__card-head">
          <h4 class="ts-space__card-title">{$c.counted_at|date_format:'%Y-%m-%d %H:%M'}</h4>
          <span class="ts-space__card-code">{$c.code|escape:'html':'UTF-8'}</span>
          <span class="ts-space__state{if $c.status == 'submitted'} ts-space__state--open{else} ts-space__state--done{/if}">{$c.status_label|escape:'html':'UTF-8'}</span>
        </div>
        <ul class="ts-space__proposal-list">
          {foreach from=$c.lines item=l}
            <li><span dir="auto">{$l.product_name|escape:'html':'UTF-8'}</span>: {l s='counted' d='Modules.Twizasolidarity.Shop'} {$l.counted_quantity|intval} · {l s='ledger' d='Modules.Twizasolidarity.Shop'} {$l.system_quantity|intval}{if $l.counted_quantity != $l.system_quantity} · <strong>{l s='difference' d='Modules.Twizasolidarity.Shop'} {$l.counted_quantity-$l.system_quantity}</strong>{/if}</li>
          {/foreach}
          {if $c.review_note}<li>{l s='Answer from TWIZA' d='Modules.Twizasolidarity.Shop'}: <span dir="auto">{$c.review_note|escape:'html':'UTF-8'}</span></li>{/if}
        </ul>
      </li>
    {/foreach}
  </ul>
{/if}

{if $ts_view.place.restocks}
  <h3 class="ts-space__subtitle-h">{l s='Your restock requests' d='Modules.Twizasolidarity.Shop'}</h3>
  <ul class="ts-space__cards">
    {foreach from=$ts_view.place.restocks item=rq}
      <li class="ts-space__card">
        <div class="ts-space__card-head">
          <h4 class="ts-space__card-title">{$rq.requested_at|date_format:'%Y-%m-%d %H:%M'}</h4>
          <span class="ts-space__card-code">{$rq.code|escape:'html':'UTF-8'}</span>
          <span class="ts-space__state{if $rq.status == 'submitted'} ts-space__state--open{else} ts-space__state--done{/if}">{$rq.status_label|escape:'html':'UTF-8'}</span>
        </div>
        <ul class="ts-space__proposal-list">
          {foreach from=$rq.lines item=l}<li><span dir="auto">{$l.product_name|escape:'html':'UTF-8'}</span> × {$l.quantity|intval}</li>{/foreach}
          {if $rq.replenishment_code}<li>{l s='TWIZA replenishment' d='Modules.Twizasolidarity.Shop'}: <code class="ts-space__code">{$rq.replenishment_code|escape:'html':'UTF-8'}</code></li>{/if}
          {if $rq.decision_reason}<li>{l s='Answer from TWIZA' d='Modules.Twizasolidarity.Shop'}: <span dir="auto">{$rq.decision_reason|escape:'html':'UTF-8'}</span></li>{/if}
        </ul>
      </li>
    {/foreach}
  </ul>
{/if}
