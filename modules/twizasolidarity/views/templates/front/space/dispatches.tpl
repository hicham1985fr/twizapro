{*
 * Dispatches toward TWIZA (P17-D7.1).
 *
 * DECLARED IS NOT RECEIVED. Every quantity here is what the cooperative SAID
 * it sent. None of it is added to the stock figure, and nothing here calls a
 * unit available. It becomes stock when somebody at TWIZA opens the box,
 * counts it, and approves a receiving session — not before.
 *}
{if !$ts_view.dispatches.available}

  <p class="ts-space__empty">
    {l s='Declaring a dispatch is not available for your cooperative.' d='Modules.Twizasolidarity.Shop'}
  </p>

{else}

  {if $ts_view.dispatches.count == 0}
    <p class="ts-space__empty">
      {l s='You have not declared any dispatch yet.' d='Modules.Twizasolidarity.Shop'}
    </p>
  {else}
    <div class="ts-space__tablewrap">
      <table class="ts-space__table">
        <thead>
          <tr>
            <th scope="col">{l s='Reference' d='Modules.Twizasolidarity.Shop'}</th>
            <th scope="col">{l s='Destination' d='Modules.Twizasolidarity.Shop'}</th>
            <th scope="col">{l s='Declared on' d='Modules.Twizasolidarity.Shop'}</th>
            <th scope="col">{l s='State' d='Modules.Twizasolidarity.Shop'}</th>
          </tr>
        </thead>
        <tbody>
          {foreach from=$ts_view.dispatches.rows item=row}
            <tr>
              {* `point_code` is what `ShipmentRepository::search()` aliases
                 `p.code` to, and this table read `sales_point_code` — the name
                 three OTHER repositories use. The column was blank on every
                 shipment a cooperative had ever declared, and `|default:''` is
                 why nobody saw it: a missing field printed as an empty cell
                 instead of announcing itself. *}
              <td class="ts-space__cell-title" data-label="{l s='Reference' d='Modules.Twizasolidarity.Shop'}">
                <code class="ts-space__code">{$row.code|escape:'html':'UTF-8'}</code>
              </td>
              {* The NAME, with the code beneath it. This cell showed the
                 code alone until 2026-09-24 — « PILOT-SP-001 » to a
                 cooperative asking where its goods went. The code stays
                 because it is what both sides quote on paper; it is no
                 longer the whole answer. A facility with no name falls
                 back to its code rather than to an empty cell. *}
              <td data-label="{l s='Destination' d='Modules.Twizasolidarity.Shop'}">
                {if $row.point_name}
                  {$row.point_name|escape:'html':'UTF-8'}
                  {if $row.point_code}<br><code class="ts-space__code">{$row.point_code|escape:'html':'UTF-8'}</code>{/if}
                {elseif $row.point_code}<code class="ts-space__code">{$row.point_code|escape:'html':'UTF-8'}</code>
                {else}&mdash;{/if}
              </td>
              <td data-label="{l s='Declared on' d='Modules.Twizasolidarity.Shop'}">
                {if $row.created_at}{$row.created_at|escape:'html':'UTF-8'}{else}&mdash;{/if}
              </td>
              {* The nine states of `ShipmentStatus`, said as the COOPERATIVE
                 experiences them rather than as the ledger names them. This
                 cell printed `$row.status` raw until 2026-09-24, so a
                 cooperative read « completed » in a page that is otherwise
                 entirely in Arabic. The two sibling tables — offers and
                 proposals — had each already been written this way; nothing
                 checked the third. *}
              <td data-label="{l s='State' d='Modules.Twizasolidarity.Shop'}">
                {if $row.status == 'draft'}{l s='Draft — not yet declared to TWIZA' d='Modules.Twizasolidarity.Shop'}
                {elseif $row.status == 'expected'}{l s='Declared — TWIZA is expecting it' d='Modules.Twizasolidarity.Shop'}
                {elseif $row.status == 'in_transit'}{l s='On its way' d='Modules.Twizasolidarity.Shop'}
                {elseif $row.status == 'arrived'}{l s='Arrived at TWIZA, not yet counted' d='Modules.Twizasolidarity.Shop'}
                {elseif $row.status == 'receiving'}{l s='TWIZA is counting it' d='Modules.Twizasolidarity.Shop'}
                {elseif $row.status == 'partially_received'}{l s='Counted in part' d='Modules.Twizasolidarity.Shop'}
                {elseif $row.status == 'completed'}{l s='Received and counted in full' d='Modules.Twizasolidarity.Shop'}
                {elseif $row.status == 'cancelled'}{l s='Cancelled' d='Modules.Twizasolidarity.Shop'}
                {elseif $row.status == 'archived'}{l s='Archived' d='Modules.Twizasolidarity.Shop'}
                {elseif $row.status}{l s='State not recognised' d='Modules.Twizasolidarity.Shop'}
                {else}&mdash;{/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    </div>
  {/if}

  <p class="ts-space__footnote">
    {l s='A declared dispatch is what you told TWIZA you sent. It becomes stock only once TWIZA has received and counted it.' d='Modules.Twizasolidarity.Shop'}
  </p>

  {* What TWIZA counted and found once a dispatch was received and approved.
     The findings' descriptions are written by TWIZA for the supplier; the
     employee's internal notes never reach this page. *}
  {if $ts_view.dispatches.quality}
    <h3 class="ts-space__subtitle-h">{l s='What TWIZA found on receipt' d='Modules.Twizasolidarity.Shop'}</h3>
    <ul class="ts-space__cards">
      {foreach from=$ts_view.dispatches.quality item=q}
        <li class="ts-space__card">
          <div class="ts-space__card-head">
            <h4 class="ts-space__card-title"><code class="ts-space__code">{$q.dispatch_code|escape:'html':'UTF-8'}</code></h4>
            <span class="ts-space__card-code">{l s='Counted on' d='Modules.Twizasolidarity.Shop'} {$q.completed_at|date_format:'%Y-%m-%d'}</span>
          </div>
          {foreach from=$q.lines item=line}
            <p class="ts-space__card-text"><strong>{$line.product_name|escape:'html':'UTF-8'}</strong>{if $line.decision_label} — <span class="ts-space__state{if $line.overall_decision != 'accept'} ts-space__state--open{else} ts-space__state--done{/if}">{$line.decision_label|escape:'html':'UTF-8'}</span>{/if}</p>
            <ul class="ts-space__proposal-list">
              <li>{l s='Declared' d='Modules.Twizasolidarity.Shop'}: {$line.expected_quantity|intval} · {l s='Received' d='Modules.Twizasolidarity.Shop'}: {$line.received_quantity|intval} · {l s='Accepted' d='Modules.Twizasolidarity.Shop'}: {$line.accepted_quantity|intval}{if $line.quarantined_quantity > 0} · {l s='Set aside' d='Modules.Twizasolidarity.Shop'}: {$line.quarantined_quantity|intval}{/if}{if $line.rejected_quantity > 0} · {l s='Refused' d='Modules.Twizasolidarity.Shop'}: {$line.rejected_quantity|intval}{/if}</li>
              {if $line.shortage_quantity > 0}<li>{l s='Missing from the box' d='Modules.Twizasolidarity.Shop'}: {$line.shortage_quantity|intval}</li>{/if}
              {if $line.excess_quantity > 0}<li>{l s='More than declared' d='Modules.Twizasolidarity.Shop'}: {$line.excess_quantity|intval}</li>{/if}
              {if $line.lot}<li>{l s='Your lot' d='Modules.Twizasolidarity.Shop'}: {$line.lot|escape:'html':'UTF-8'}</li>{/if}
              {foreach from=$line.findings item=f}
                <li>{$f.code_label|escape:'html':'UTF-8'}{if $f.severity_label} ({$f.severity_label|escape:'html':'UTF-8'}){/if}{if $f.quantity_affected > 0} × {$f.quantity_affected|intval}{/if}{if $f.description}: <span dir="auto">{$f.description|escape:'html':'UTF-8'}</span>{/if}</li>
              {/foreach}
            </ul>
          {/foreach}
        </li>
      {/foreach}
    </ul>
    <p class="ts-space__footnote">{l s='Only what is accepted becomes stock and is paid for. A question about a result is a message to TWIZA.' d='Modules.Twizasolidarity.Shop'}</p>
  {/if}

  {* The form is hidden without the capability as a courtesy. The service
     re-asks on every submit, so hiding it is never the protection. *}
  {if $ts_view.dispatches.may_declare}
    <form class="ts-space__form ts-space__form--block" method="post"
          action="{$ts_action_url|escape:'html':'UTF-8'}">
      <h3 class="ts-space__subtitle-h">{l s='Declare a dispatch' d='Modules.Twizasolidarity.Shop'}</h3>

      <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
      {* Minted once per rendered page and carried in the form. A key generated
         at submit time would be new on every retry, and a double click would
         become two dispatches. *}
      <input type="hidden" name="ts_dispatch_key" value="{$ts_dispatch_key|escape:'html':'UTF-8'}">

      <div class="ts-space__field">
        <label for="ts_dispatch_offer_id">{l s='Product' d='Modules.Twizasolidarity.Shop'}</label>
        <select id="ts_dispatch_offer_id" name="ts_dispatch_offer_id" required>
          {foreach from=$ts_dispatch_offers item=offer}
            <option value="{$offer.id_ts_cooperative_product_offer|intval}">
              {$offer.product_name|default:$offer.code|escape:'html':'UTF-8'}
            </option>
          {/foreach}
        </select>
      </div>

      <div class="ts-space__field">
        <label for="ts_dispatch_point_id">{l s='TWIZA destination' d='Modules.Twizasolidarity.Shop'}</label>
        <select id="ts_dispatch_point_id" name="ts_dispatch_point_id" required>
          {foreach from=$ts_dispatch_points item=point}
            <option value="{$point.id_ts_sales_point|intval}">
              {$point.code|escape:'html':'UTF-8'}
            </option>
          {/foreach}
        </select>
      </div>

      <div class="ts-space__field">
        <label for="ts_dispatch_quantity">{l s='Quantity sent' d='Modules.Twizasolidarity.Shop'}</label>
        <input id="ts_dispatch_quantity" name="ts_dispatch_quantity" type="number"
               min="1" step="1" required>
      </div>

      <button type="submit" name="ts_revision_action" value="dispatch_create"
              class="ts-space__button">
        {l s='Declare this dispatch' d='Modules.Twizasolidarity.Shop'}
      </button>
    </form>
  {/if}

{/if}
