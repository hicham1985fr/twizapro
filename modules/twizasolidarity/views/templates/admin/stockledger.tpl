{*
 * TWIZA Solidarity — stock batches and the append-only ledger.
 *
 * There is no edit and no delete for a movement. A mistake is corrected by
 * posting a compensating movement that references the original.
 *
 * @license Proprietary
 *}

{* Every rule in admin.css is scoped to this wrapper. Without it the
   ts-* classes below matched nothing, and the badges, filter bar and
   form on this screen rendered as unstyled text. *}
<div class="ts-admin ts-ledger">

<div class="panel">
  <div class="panel-heading">
    <i class="icon-archive"></i> {l s='Stock batches' d='Modules.Twizasolidarity.Admin'}
    <span class="badge">{$ts_count|intval}</span>
  </div>

  <p class="help-block">
    {l s='A batch is a quantity of goods received under one offer, with its purchase price and supply mode frozen at creation. Its quantity is the sum of its ledger movements: there is no editable stock figure anywhere.' d='Modules.Twizasolidarity.Admin'}
  </p>

  <form method="get" action="{$ts_link|escape:'html':'UTF-8'}" class="form-inline ts-filters">
    <input type="hidden" name="controller" value="AdminTsStockLedger" />
    <input type="hidden" name="token" value="{$smarty.get.token|escape:'html':'UTF-8'}" />

    <input type="text" class="form-control" name="ts_search" placeholder="{l s='Batch, lot, offer or product' d='Modules.Twizasolidarity.Admin'}"
           value="{$ts_filters.search|escape:'html':'UTF-8'}" />

    <select class="form-control" name="ts_status">
      <option value="">{l s='Any status' d='Modules.Twizasolidarity.Admin'}</option>
      {foreach from=$ts_statuses item=s}
        <option value="{$s.value|escape:'html':'UTF-8'}"{if $ts_filters.status == $s.value} selected="selected"{/if}>{$s.label|escape:'html':'UTF-8'}</option>
      {/foreach}
    </select>

    <select class="form-control" name="ts_supply_mode">
      <option value="">{l s='Any supply mode' d='Modules.Twizasolidarity.Admin'}</option>
      {foreach from=$ts_supply_modes item=m}
        <option value="{$m.value|escape:'html':'UTF-8'}"{if $ts_filters.supply_mode == $m.value} selected="selected"{/if}>{$m.label|escape:'html':'UTF-8'}</option>
      {/foreach}
    </select>

    <label class="ts-checkbox"><input type="checkbox" name="ts_expired" value="1"{if $ts_filters.expired} checked="checked"{/if} /> {l s='Expired only' d='Modules.Twizasolidarity.Admin'}</label>
    <label class="ts-checkbox"><input type="checkbox" name="ts_has_balance" value="1"{if $ts_filters.has_balance} checked="checked"{/if} /> {l s='With stock' d='Modules.Twizasolidarity.Admin'}</label>
    <label class="ts-checkbox"><input type="checkbox" name="ts_zero_balance" value="1"{if $ts_filters.zero_balance} checked="checked"{/if} /> {l s='Empty only' d='Modules.Twizasolidarity.Admin'}</label>

    <button type="submit" class="btn btn-default"><i class="icon-search"></i> {l s='Filter' d='Modules.Twizasolidarity.Admin'}</button>
  </form>

  <table class="table ts-table">
    <thead>
      <tr>
        <th>{l s='Code' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Cooperative' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Product' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Combination' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Purchase price' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Supply mode' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Production' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Expiry' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Ledger balance' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Locations' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Created' d='Modules.Twizasolidarity.Admin'}</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      {if $ts_count == 0}
        <tr><td colspan="13">{l s='No batch matches these filters.' d='Modules.Twizasolidarity.Admin'}</td></tr>
      {/if}
      {foreach from=$ts_batches item=b}
        <tr>
          <td><code>{$b.code|escape:'html':'UTF-8'}</code></td>
          <td>{if $b.cooperative_name}{$b.cooperative_name|escape:'html':'UTF-8'}{else}<span class="ts-badge ts-error">{l s='missing' d='Modules.Twizasolidarity.Admin'}</span>{/if}</td>
          <td>{if $b.product_found}#{$b.id_product_snapshot|intval} {$b.product_name|escape:'html':'UTF-8'}{else}<span class="ts-badge ts-error">{l s='product missing' d='Modules.Twizasolidarity.Admin'}</span>{/if}</td>
          <td>{if $b.id_product_attribute_snapshot == 0}<span class="ts-badge ts-info">{l s='Whole product' d='Modules.Twizasolidarity.Admin'}</span>{else}#{$b.id_product_attribute_snapshot|intval}{/if}</td>
          <td>{$b.purchase_price_snapshot|escape:'html':'UTF-8'} {$b.currency_iso_snapshot|escape:'html':'UTF-8'}</td>
          <td>{$ts_supply_mode_labels[$b.supply_mode_snapshot]|default:$b.supply_mode_snapshot|escape:'html':'UTF-8'}</td>
          <td>{if $b.production_date}{$b.production_date|escape:'html':'UTF-8'}{else}—{/if}</td>
          <td>{if $b.expiry_date}{$b.expiry_date|escape:'html':'UTF-8'}{else}—{/if}</td>
          <td>{$ts_batch_status_labels[$b.status]|default:$b.status|escape:'html':'UTF-8'}</td>
          <td><strong>{$b.ledger_balance|intval}</strong></td>
          <td>{$b.location_count|intval}</td>
          <td>{$b.created_at|escape:'html':'UTF-8'}</td>
          <td>
            <a class="btn btn-default btn-xs" href="{$ts_link|escape:'html':'UTF-8'}&amp;view={$b.id_ts_stock_batch|intval}">
              <i class="icon-search"></i> {l s='View movements' d='Modules.Twizasolidarity.Admin'}
            </a>
          </td>
        </tr>
      {/foreach}
    </tbody>
  </table>

  <p class="help-block">
    {l s='There is no delete action for a batch or a movement. The ledger is append-only: a mistake is corrected by posting a compensating movement.' d='Modules.Twizasolidarity.Admin'}
  </p>
</div>

<div class="panel">
  <div class="panel-heading"><i class="icon-plus"></i> {l s='New batch' d='Modules.Twizasolidarity.Admin'}</div>
  <p class="help-block">
    {l s='A new batch is created as a draft and holds no stock. Its purchase price and supply mode are copied from the offer at this moment and never change afterwards, even if the offer is later edited.' d='Modules.Twizasolidarity.Admin'}
  </p>
  <form method="post" action="{$ts_link|escape:'html':'UTF-8'}" class="ts-form">
    <div class="row">
      <div class="col-lg-3">
        <label>{l s='Code' d='Modules.Twizasolidarity.Admin'} <sup class="ts-required">*</sup></label>
        <input type="text" class="form-control" name="code" required />
      </div>
      <div class="col-lg-4">
        <label>{l s='Offer' d='Modules.Twizasolidarity.Admin'} <sup class="ts-required">*</sup></label>
        <select class="form-control" name="id_ts_cooperative_product_offer" required>
          <option value="">—</option>
          {foreach from=$ts_offers item=o}
            <option value="{$o.id_ts_cooperative_product_offer|intval}">{$o.code|escape:'html':'UTF-8'} — {$o.purchase_price|escape:'html':'UTF-8'} {$o.currency_iso|escape:'html':'UTF-8'}</option>
          {/foreach}
        </select>
      </div>
      <div class="col-lg-2">
        <label>{l s='Supplier lot' d='Modules.Twizasolidarity.Admin'}</label>
        <input type="text" class="form-control" name="supplier_lot_reference" />
      </div>
      <div class="col-lg-3">
        <label>{l s='Production date' d='Modules.Twizasolidarity.Admin'}</label>
        <input type="date" class="form-control" name="production_date" />
        <label>{l s='Expiry date' d='Modules.Twizasolidarity.Admin'}</label>
        <input type="date" class="form-control" name="expiry_date" />
      </div>
    </div>
    <button type="submit" name="submitTsBatch" class="btn btn-primary"><i class="icon-save"></i> {l s='Create draft batch' d='Modules.Twizasolidarity.Admin'}</button>
  </form>
</div>

{if $ts_view}
<div class="panel">
  <div class="panel-heading">
    <i class="icon-list"></i> {l s='Ledger' d='Modules.Twizasolidarity.Admin'} — <code>{$ts_view.code|escape:'html':'UTF-8'}</code>
    <span class="badge">{$ts_view_balance|intval}</span>
  </div>

  <table class="table ts-table">
    <thead>
      <tr>
        <th>{l s='Location' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Balance' d='Modules.Twizasolidarity.Admin'}</th>
      </tr>
    </thead>
    <tbody>
      {foreach from=$ts_balances item=bal}
        <tr><td>#{$bal.id_ts_storage_location|intval}</td><td><strong>{$bal.balance|intval}</strong></td></tr>
      {/foreach}
    </tbody>
  </table>

  <table class="table ts-table">
    <thead>
      <tr>
        <th>{l s='ID' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Type' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Quantity' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Location' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Running balance' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Correlation' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Reference' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Reverses' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Actor' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Reason' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Occurred at' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Recorded at' d='Modules.Twizasolidarity.Admin'}</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      {if $ts_movements|@count == 0}
        <tr><td colspan="13">{l s='This batch has no movements yet.' d='Modules.Twizasolidarity.Admin'}</td></tr>
      {/if}
      {foreach from=$ts_movements item=m}
        <tr>
          <td>#{$m.id_ts_stock_movement|intval}</td>
          <td>{$ts_movement_type_labels[$m.movement_type]|default:$m.movement_type|escape:'html':'UTF-8'}</td>
          <td><strong>{if $m.quantity_delta > 0}+{/if}{$m.quantity_delta|intval}</strong></td>
          <td>#{$m.id_ts_storage_location|intval}</td>
          <td>{$m.running_balance|intval}</td>
          <td>{if $m.correlation_key}{$m.correlation_key|escape:'html':'UTF-8'}{else}—{/if}</td>
          <td>{if $m.reference_type}{$m.reference_type|escape:'html':'UTF-8'}{else}—{/if}</td>
          <td>{if $m.reverses_movement_id}#{$m.reverses_movement_id|intval}{else}—{/if}</td>
          <td>{$m.actor_type|escape:'html':'UTF-8'}{if $m.actor_id} #{$m.actor_id|intval}{/if}</td>
          <td>{if $m.reason_note}{$m.reason_note|escape:'html':'UTF-8'}{else}—{/if}</td>
          <td>{$m.occurred_at|escape:'html':'UTF-8'}</td>
          <td>{$m.created_at|escape:'html':'UTF-8'}</td>
          <td>
            {if !$m.reverses_movement_id && !$m.already_corrected}
              {if $m.is_transfer_side}
                {* A transfer is one operation of two movements. The confirmation
                   names both sides, because both will be reversed (ADR-064). *}
                {capture name='ts_pair_warning'}{l s='Correct this transfer? Both sides are reversed together: %1$d unit(s) go back from location #%2$d to location #%3$d. The original movements stay in the ledger. Correlation: %4$s' d='Modules.Twizasolidarity.Admin' sprintf=[$m.pair_quantity, $m.pair_destination, $m.pair_source, $m.correlation_key] js=1}{/capture}
                <form method="post" action="{$ts_link|escape:'html':'UTF-8'}" class="ts-inline"
                      onsubmit="return confirm('{$smarty.capture.ts_pair_warning}');">
                  <input type="hidden" name="id_ts_stock_movement" value="{$m.id_ts_stock_movement|intval}" />
                  <input type="hidden" name="form_nonce" value="{$ts_form_nonce|escape:'html':'UTF-8'}" />
                  <input type="hidden" name="correction_confirm" value="1" />
                  <input type="text" name="reason_note" required placeholder="{l s='Reason' d='Modules.Twizasolidarity.Admin'}" />
                  <button type="submit" name="submitTsTransferCorrection" class="btn btn-default btn-xs">{l s='Correct transfer' d='Modules.Twizasolidarity.Admin'}</button>
                </form>
              {else}
                <form method="post" action="{$ts_link|escape:'html':'UTF-8'}" class="ts-inline"
                      onsubmit="return confirm('{l s='Post a compensating movement that reverses this one? The original stays in the ledger.' d='Modules.Twizasolidarity.Admin' js=1}');">
                  <input type="hidden" name="id_ts_stock_movement" value="{$m.id_ts_stock_movement|intval}" />
                  <input type="hidden" name="form_nonce" value="{$ts_form_nonce|escape:'html':'UTF-8'}" />
                  <input type="text" name="reason_note" required placeholder="{l s='Reason' d='Modules.Twizasolidarity.Admin'}" />
                  <button type="submit" name="submitTsCorrection" class="btn btn-default btn-xs">{l s='Correct' d='Modules.Twizasolidarity.Admin'}</button>
                </form>
              {/if}
            {/if}
          </td>
        </tr>
      {/foreach}
    </tbody>
  </table>

  <p class="help-block">
    {l s='Movements are never edited or deleted. Correcting one posts a new compensating movement that references it.' d='Modules.Twizasolidarity.Admin'}
  </p>

  <h4>{l s='Administrative opening balance' d='Modules.Twizasolidarity.Admin'}</h4>

  {if $ts_has_opening}
    <p class="help-block">
      {l s='This batch already has its opening balance. A batch has exactly one, and it is never replaced. Use an adjustment or a correction instead.' d='Modules.Twizasolidarity.Admin'}
    </p>
  {else}
    <p class="help-block">
      {l s='An opening balance is not a receipt from a cooperative. It declares stock that already exists — for verification, migration, or administratively-authorised opening stock. Real receiving arrives in a later phase.' d='Modules.Twizasolidarity.Admin'}
    </p>

    <form method="post" action="{$ts_link|escape:'html':'UTF-8'}" class="form-inline ts-actions"
          onsubmit="return confirm('{l s='Declare this opening balance? A batch may have only one, and it cannot be undone except by a correction.' d='Modules.Twizasolidarity.Admin' js=1}');">
      <input type="hidden" name="id_ts_stock_batch" value="{$ts_view.id_ts_stock_batch|intval}" />
      <input type="hidden" name="form_nonce" value="{$ts_form_nonce|escape:'html':'UTF-8'}" />
      <select class="form-control" name="id_ts_storage_location" required>
        <option value="">{l s='Storage location' d='Modules.Twizasolidarity.Admin'}</option>
        {foreach from=$ts_locations item=l}
          <option value="{$l.id_ts_storage_location|intval}">{$l.label|escape:'html':'UTF-8'}</option>
        {/foreach}
      </select>
      <input type="number" min="1" class="form-control" name="quantity" required placeholder="{l s='Quantity' d='Modules.Twizasolidarity.Admin'}" />
      <input type="text" class="form-control" name="reason_note" required placeholder="{l s='Reason' d='Modules.Twizasolidarity.Admin'}" />
      <label class="ts-confirm">
        <input type="checkbox" name="opening_confirm" value="1" required />
        {l s='I confirm this is an administrative declaration of existing stock, not a receipt of goods.' d='Modules.Twizasolidarity.Admin'}
      </label>
      <button type="submit" name="submitTsOpening" class="btn btn-default">{l s='Declare opening balance' d='Modules.Twizasolidarity.Admin'}</button>
    </form>
  {/if}

  <h4>{l s='Post a movement' d='Modules.Twizasolidarity.Admin'}</h4>

  <form method="post" action="{$ts_link|escape:'html':'UTF-8'}" class="form-inline ts-actions">
    <input type="hidden" name="id_ts_stock_batch" value="{$ts_view.id_ts_stock_batch|intval}" />
    <input type="hidden" name="form_nonce" value="{$ts_form_nonce|escape:'html':'UTF-8'}" />
    <select class="form-control" name="id_ts_storage_location" required>
      <option value="">{l s='Storage location' d='Modules.Twizasolidarity.Admin'}</option>
      {foreach from=$ts_locations item=l}
        <option value="{$l.id_ts_storage_location|intval}">{$l.label|escape:'html':'UTF-8'}</option>
      {/foreach}
    </select>
    <input type="number" min="1" class="form-control" name="quantity" required placeholder="{l s='Quantity' d='Modules.Twizasolidarity.Admin'}" />
    <input type="text" class="form-control" name="reason_note" required placeholder="{l s='Reason' d='Modules.Twizasolidarity.Admin'}" />
    <select class="form-control" name="direction">
      <option value="in">{l s='In' d='Modules.Twizasolidarity.Admin'}</option>
      <option value="out">{l s='Out' d='Modules.Twizasolidarity.Admin'}</option>
    </select>
    <button type="submit" name="submitTsAdjustment" class="btn btn-default">{l s='Post adjustment' d='Modules.Twizasolidarity.Admin'}</button>
  </form>

  <form method="post" action="{$ts_link|escape:'html':'UTF-8'}" class="form-inline ts-actions">
    <input type="hidden" name="id_ts_stock_batch" value="{$ts_view.id_ts_stock_batch|intval}" />
    <input type="hidden" name="form_nonce" value="{$ts_form_nonce|escape:'html':'UTF-8'}" />
    <select class="form-control" name="id_from_location" required>
      <option value="">{l s='From' d='Modules.Twizasolidarity.Admin'}</option>
      {foreach from=$ts_locations item=l}<option value="{$l.id_ts_storage_location|intval}">{$l.label|escape:'html':'UTF-8'}</option>{/foreach}
    </select>
    <select class="form-control" name="id_to_location" required>
      <option value="">{l s='To' d='Modules.Twizasolidarity.Admin'}</option>
      {foreach from=$ts_locations item=l}<option value="{$l.id_ts_storage_location|intval}">{$l.label|escape:'html':'UTF-8'}</option>{/foreach}
    </select>
    <input type="number" min="1" class="form-control" name="quantity" required placeholder="{l s='Quantity' d='Modules.Twizasolidarity.Admin'}" />
    <input type="text" class="form-control" name="reason_note" required placeholder="{l s='Reason' d='Modules.Twizasolidarity.Admin'}" />
    <button type="submit" name="submitTsTransfer" class="btn btn-default">{l s='Transfer between locations' d='Modules.Twizasolidarity.Admin'}</button>
  </form>
  <p class="help-block">
    {l s='A transfer moves stock between two storage locations of the same sales point. Moving goods between distant sales points is not instantaneous and needs a shipment workflow, which this version does not implement.' d='Modules.Twizasolidarity.Admin'}
  </p>

  <form method="post" action="{$ts_link|escape:'html':'UTF-8'}" class="form-inline ts-actions">
    <input type="hidden" name="id_ts_stock_batch" value="{$ts_view.id_ts_stock_batch|intval}" />
    <input type="hidden" name="form_nonce" value="{$ts_form_nonce|escape:'html':'UTF-8'}" />
    <select class="form-control" name="new_status">
      {foreach from=$ts_statuses item=s}
        <option value="{$s.value|escape:'html':'UTF-8'}"{if $ts_view.status == $s.value} selected="selected"{/if}>{$s.label|escape:'html':'UTF-8'}</option>
      {/foreach}
    </select>
    <input type="text" class="form-control" name="block_reason" placeholder="{l s='Block reason' d='Modules.Twizasolidarity.Admin'}" />
    <button type="submit" name="submitTsBatchStatus" class="btn btn-default">{l s='Change batch status' d='Modules.Twizasolidarity.Admin'}</button>
  </form>
</div>
{/if}

{* ═══════════════════════ P7A — Availability preview ═══════════════════════
   Read-only. Nothing on this panel writes, synchronises or reserves anything,
   and no part of PrestaShop consults these numbers (ADR-094).
   ═══════════════════════════════════════════════════════════════════════════ *}

<div class="panel">
  <div class="panel-heading">
    <i class="icon-search"></i> {l s='Availability preview' d='Modules.Twizasolidarity.Admin'}
    <span class="badge">{$ts_availability_policy|escape:'html':'UTF-8'}</span>
  </div>

  <div class="alert alert-warning">
    <strong>{l s='Preview only.' d='Modules.Twizasolidarity.Admin'}</strong>
    {l s='These figures are derived from the TWIZA ledger. They are not synchronized with PrestaShop stock, are not used by checkout, and reserve nothing.' d='Modules.Twizasolidarity.Admin'}
  </div>

  <ul class="help-block">
    {foreach from=$ts_availability_policy_notes item=note}
      <li>{$note|escape:'html':'UTF-8'}</li>
    {/foreach}
  </ul>

  <form method="get" action="{$ts_link|escape:'html':'UTF-8'}" class="form-inline ts-filters">
    <input type="hidden" name="controller" value="AdminTsStockLedger" />
    <input type="hidden" name="token" value="{$smarty.get.token|escape:'html':'UTF-8'}" />

    <input type="number" min="1" class="form-control" name="ts_av_product" required
           value="{$smarty.get.ts_av_product|intval}"
           placeholder="{l s='Product ID' d='Modules.Twizasolidarity.Admin'}" />
    <input type="number" min="0" class="form-control" name="ts_av_combination"
           value="{$smarty.get.ts_av_combination|intval}"
           placeholder="{l s='Combination ID (0 = whole product)' d='Modules.Twizasolidarity.Admin'}" />

    <select class="form-control" name="ts_av_point">
      <option value="0">{l s='Any sales point' d='Modules.Twizasolidarity.Admin'}</option>
      {foreach from=$ts_points item=p}
        <option value="{$p.id_ts_sales_point|intval}"{if $smarty.get.ts_av_point == $p.id_ts_sales_point} selected="selected"{/if}>{$p.code|escape:'html':'UTF-8'}</option>
      {/foreach}
    </select>

    <input type="number" min="0" class="form-control" name="ts_av_quantity"
           value="{$smarty.get.ts_av_quantity|intval}"
           placeholder="{l s='Requested quantity' d='Modules.Twizasolidarity.Admin'}" />

    <button type="submit" class="btn btn-default">{l s='Preview availability' d='Modules.Twizasolidarity.Admin'}</button>
  </form>

  {if $ts_availability}
    {assign var='av' value=$ts_availability.result}

    <table class="table">
      <tbody>
        <tr>
          <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
          <td colspan="3"><strong>{$av.status|escape:'html':'UTF-8'}</strong>
            {if $av.requested_quantity > 0}
              — {l s='requested' d='Modules.Twizasolidarity.Admin'} {$av.requested_quantity|intval}
            {/if}
          </td>
        </tr>
        <tr>
          <th>{l s='Physical on hand' d='Modules.Twizasolidarity.Admin'}</th><td>{$av.physical_on_hand|intval}</td>
          <th>{l s='Sellable candidate' d='Modules.Twizasolidarity.Admin'}</th>
          <td><strong>{$av.sellable_candidate|intval}</strong></td>
        </tr>
        <tr>
          <th>{l s='Quarantined' d='Modules.Twizasolidarity.Admin'}</th><td>{$av.quarantined_on_hand|intval}</td>
          <th>{l s='On display' d='Modules.Twizasolidarity.Admin'}</th><td>{$av.display_on_hand|intval}</td>
        </tr>
        <tr>
          <th>{l s='Damaged' d='Modules.Twizasolidarity.Admin'}</th><td>{$av.damaged_on_hand|intval}</td>
          <th>{l s='Returns' d='Modules.Twizasolidarity.Admin'}</th><td>{$av.returns_on_hand|intval}</td>
        </tr>
        <tr>
          <th>{l s='General storage' d='Modules.Twizasolidarity.Admin'}</th><td>{$av.general_on_hand|intval}</td>
          <th>{l s='Receiving area' d='Modules.Twizasolidarity.Admin'}</th><td>{$av.receiving_on_hand|intval}</td>
        </tr>
        <tr>
          <th>{l s='Blocked' d='Modules.Twizasolidarity.Admin'}</th><td>{$av.blocked_quantity|intval}</td>
          <th>{l s='Expired' d='Modules.Twizasolidarity.Admin'}</th><td>{$av.expired_quantity|intval}</td>
        </tr>
        <tr>
          <th>{l s='Evaluated for' d='Modules.Twizasolidarity.Admin'}</th><td>{$av.evaluated_for_date|escape:'html':'UTF-8'}</td>
          <th>{l s='Reconciles' d='Modules.Twizasolidarity.Admin'}</th>
          <td>{if $av.reconciles}{l s='Yes' d='Modules.Twizasolidarity.Admin'}{else}<strong>{l s='NO' d='Modules.Twizasolidarity.Admin'}</strong>{/if}</td>
        </tr>
      </tbody>
    </table>

    <h4>{l s='Why quantities are not sellable' d='Modules.Twizasolidarity.Admin'}</h4>
    <table class="table">
      <thead><tr>
        <th>{l s='Reason' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Quantity' d='Modules.Twizasolidarity.Admin'}</th>
      </tr></thead>
      <tbody>
        {if $av.breakdown.excluded_by_reason|@count == 0}
          <tr><td colspan="2">{l s='Nothing is excluded.' d='Modules.Twizasolidarity.Admin'}</td></tr>
        {/if}
        {foreach from=$av.breakdown.excluded_by_reason key=reason item=qty}
          <tr>
            <td>{if isset($ts_availability_reasons[$reason])}{$ts_availability_reasons[$reason]|escape:'html':'UTF-8'}{else}{$reason|escape:'html':'UTF-8'}{/if}</td>
            <td>{$qty|intval}</td>
          </tr>
        {/foreach}
      </tbody>
    </table>

    <h4>{l s='By sales point' d='Modules.Twizasolidarity.Admin'}</h4>
    <table class="table">
      <thead><tr>
        <th>{l s='Sales point' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Physical' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Sellable' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Excluded' d='Modules.Twizasolidarity.Admin'}</th>
      </tr></thead>
      <tbody>
        {if $ts_availability.other_points|@count == 0}
          <tr><td colspan="4">{l s='No stock at any sales point.' d='Modules.Twizasolidarity.Admin'}</td></tr>
        {/if}
        {foreach from=$ts_availability.other_points item=sp}
          <tr>
            <td>{$sp.point_code|escape:'html':'UTF-8'}</td>
            <td>{$sp.physical|intval}</td>
            <td>{$sp.sellable|intval}</td>
            <td>{$sp.excluded|intval}</td>
          </tr>
        {/foreach}
      </tbody>
    </table>

    <h4>{l s='Future supply' d='Modules.Twizasolidarity.Admin'}</h4>
    {if $av.supply_options|@count == 0}
      <p class="help-block">{l s='No eligible offer could supply this product.' d='Modules.Twizasolidarity.Admin'}</p>
    {else}
      <table class="table">
        <thead><tr>
          <th>{l s='Offer' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Cooperative' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Kind' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Preparation' d='Modules.Twizasolidarity.Admin'}</th>
        </tr></thead>
        <tbody>
          {foreach from=$av.supply_options item=o}
            <tr>
              <td>{$o.offer_code|escape:'html':'UTF-8'}</td>
              <td>{$o.cooperative_name|escape:'html':'UTF-8'}</td>
              <td>
                {$o.type|escape:'html':'UTF-8'}
                {if $o.product_level_fallback}
                  <span class="badge badge-warning">{l s='Product-level offer — not guaranteed for this combination' d='Modules.Twizasolidarity.Admin'}</span>
                {/if}
              </td>
              <td>{$o.preparation.description|escape:'html':'UTF-8'}</td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {/if}

    {if $av.notes|@count > 0}
      <ul class="help-block">
        {foreach from=$av.notes item=note}<li>{$note|escape:'html':'UTF-8'}</li>{/foreach}
      </ul>
    {/if}
  {/if}
</div>

{* ═══════════════════════════════════════════════════════════════════════════
   P8 — Cart and order contexts.

   READ-ONLY, like the availability panel above it. There is no attach button,
   no repair button and no retry button, because every one of those would be a
   write, and a screen that can bind an order to a quote by hand can bind it to
   the WRONG quote by hand (ADR-110).

   The token appears only as a twelve-character fingerprint of its hash. That
   is enough to match a row against a log line by eye and far too little to
   reverse or replay (ADR-109).
   ═══════════════════════════════════════════════════════════════════════════ *}
<div class="panel">
  <div class="panel-heading">
    <i class="icon-link"></i>
    {l s='Cart and order contexts' d='Modules.Twizasolidarity.Admin'}
    <span class="badge">{$ts_contexts.total|intval}</span>
  </div>

  <p class="alert alert-info">
    {l s='Read-only. A context records what a customer was quoted and which order it became. It reserves no stock and moves none.' d='Modules.Twizasolidarity.Admin'}
  </p>

  <form method="get" action="{$ts_link|escape:'html':'UTF-8'}" class="form-inline">
    <input type="hidden" name="controller" value="AdminTsStockLedger">
    <select name="ts_ctx_status" class="fixed-width-lg">
      <option value="">{l s='Any status' d='Modules.Twizasolidarity.Admin'}</option>
      {foreach from=$ts_context_statuses item=opt}
        <option value="{$opt.id|escape:'html':'UTF-8'}"{if $ts_context_filters.status == $opt.id} selected{/if}>{$opt.name|escape:'html':'UTF-8'}</option>
      {/foreach}
    </select>
    <select name="ts_ctx_channel" class="fixed-width-lg">
      <option value="">{l s='Any channel' d='Modules.Twizasolidarity.Admin'}</option>
      {foreach from=$ts_context_channels item=opt}
        <option value="{$opt.id|escape:'html':'UTF-8'}"{if $ts_context_filters.sales_channel == $opt.id} selected{/if}>{$opt.name|escape:'html':'UTF-8'}</option>
      {/foreach}
    </select>
    <label class="checkbox-inline"><input type="checkbox" name="ts_ctx_expired" value="1"{if $ts_context_filters.expired} checked{/if}> {l s='Expired' d='Modules.Twizasolidarity.Admin'}</label>
    <label class="checkbox-inline"><input type="checkbox" name="ts_ctx_consumed" value="1"{if $ts_context_filters.consumed} checked{/if}> {l s='Consumed' d='Modules.Twizasolidarity.Admin'}</label>
    <label class="checkbox-inline"><input type="checkbox" name="ts_ctx_unattached" value="1"{if $ts_context_filters.unattached} checked{/if}> {l s='Unattached' d='Modules.Twizasolidarity.Admin'}</label>
    <button type="submit" class="btn btn-default">{l s='Filter' d='Modules.Twizasolidarity.Admin'}</button>
  </form>

  <table class="table">
    <thead><tr>
      <th>{l s='Context' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Token' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Product' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Quantity' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Quoted' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Channel' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Fulfilment' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Cart' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Order' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Expires' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Consumed' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Attachment' d='Modules.Twizasolidarity.Admin'}</th>
    </tr></thead>
    <tbody>
      {if $ts_contexts.rows|@count == 0}
        <tr><td colspan="13">{l s='No cart context has been created yet.' d='Modules.Twizasolidarity.Admin'}</td></tr>
      {/if}
      {foreach from=$ts_contexts.rows item=c}
        <tr>
          <td>{$c.id_ts_cart_context|intval}</td>
          {* The FINGERPRINT. Never the token, never the whole hash. *}
          <td><code>{$c.token_fingerprint|escape:'html':'UTF-8'}</code></td>
          <td>{$c.id_product|intval}{if $c.id_product_attribute > 0} / {$c.id_product_attribute|intval}{/if}</td>
          <td>{$c.requested_quantity|intval}</td>
          <td>{$c.quoted_status|escape:'html':'UTF-8'} ({$c.quoted_sellable_candidate|intval})</td>
          <td>{$ts_channel_labels[$c.sales_channel]|default:$c.sales_channel|escape:'html':'UTF-8'}</td>
          <td>{$c.fulfillment_mode|escape:'html':'UTF-8'} / {$c.fulfillment_policy|escape:'html':'UTF-8'}</td>
          <td>{if $c.id_cart > 0}{$c.id_cart|intval}{else}—{/if}</td>
          <td>{if $c.id_order > 0}{$c.id_order|intval}{else}—{/if}</td>
          <td>{$ts_context_status_labels[$c.context_status]|default:$c.context_status|escape:'html':'UTF-8'}</td>
          <td>{$c.expires_at|escape:'html':'UTF-8'}</td>
          <td>{if $c.consumed_at}{$c.consumed_at|escape:'html':'UTF-8'}{else}—{/if}</td>
          <td>{if $c.attachment_status}{$ts_attachment_labels[$c.attachment_status]|default:$c.attachment_status|escape:'html':'UTF-8'}{else}—{/if}</td>
        </tr>
      {/foreach}
    </tbody>
  </table>

  <h4>{l s='Attachment failures' d='Modules.Twizasolidarity.Admin'}</h4>
  <p class="help-block">
    {l s='An order that could not be bound to a quote still exists and is still a real order. These rows explain why the binding did not happen.' d='Modules.Twizasolidarity.Admin'}
  </p>
  <table class="table">
    <thead><tr>
      <th>{l s='Order' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Token' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Reason' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Detail' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='When' d='Modules.Twizasolidarity.Admin'}</th>
    </tr></thead>
    <tbody>
      {if $ts_contexts.failures|@count == 0}
        <tr><td colspan="5">{l s='No attachment failure has been recorded.' d='Modules.Twizasolidarity.Admin'}</td></tr>
      {/if}
      {foreach from=$ts_contexts.failures item=f}
        <tr>
          <td>{if $f.id_order}{$f.id_order|intval}{else}—{/if}</td>
          <td><code>{if $f.token_fingerprint}{$f.token_fingerprint|escape:'html':'UTF-8'}{else}—{/if}</code></td>
          <td>{if isset($ts_context_failures[$f.failure_code])}{$ts_context_failures[$f.failure_code]|escape:'html':'UTF-8'}{else}{$f.failure_code|escape:'html':'UTF-8'}{/if}</td>
          <td>{$f.detail|escape:'html':'UTF-8'}</td>
          <td>{$f.created_at|escape:'html':'UTF-8'}</td>
        </tr>
      {/foreach}
    </tbody>
  </table>
</div>

{* ═══════════════════════════════════════════════════════════════════════════
   P9 — Reservations and allocations.

   READ-ONLY in this phase. There is no attach button, no batch change, no
   quantity edit, no release control and no delete — every one of those would
   be a write, and a screen that can move a customer's claim to another batch
   by hand can move it to the WRONG batch by hand (ADR-125).

   Expiry and release DO exist, but as a CLI command and a typed service call,
   where an operator has to say which reservation and why. Putting them behind
   a button here would make the most consequential action in the phase the
   easiest one to click by accident.
   ═══════════════════════════════════════════════════════════════════════════ *}
<div class="panel">
  <div class="panel-heading">
    <i class="icon-lock"></i>
    {l s='Reservations and allocations' d='Modules.Twizasolidarity.Admin'}
    <span class="badge">{$ts_reservations.total|intval}</span>
  </div>

  <p class="alert alert-info">
    {l s='A reservation holds stock back from other customers. It moves no stock, changes no ledger balance, and never writes to the shop stock figure.' d='Modules.Twizasolidarity.Admin'}
  </p>

  <table class="table">
    <thead><tr>
      <th>{l s='Reservation' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Context' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Cart' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Order' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Product' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Requested' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Reserved' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Unreserved' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Expires' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Channel' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Release reason' d='Modules.Twizasolidarity.Admin'}</th>
      <th>{l s='Policy' d='Modules.Twizasolidarity.Admin'}</th>
    </tr></thead>
    <tbody>
      {if $ts_reservations.rows|@count == 0}
        <tr><td colspan="13">{l s='No reservation has been created yet.' d='Modules.Twizasolidarity.Admin'}</td></tr>
      {/if}
      {foreach from=$ts_reservations.rows item=rv}
        <tr>
          <td><code>{$rv.code|escape:'html':'UTF-8'}</code></td>
          <td>{$rv.id_ts_cart_context|intval}</td>
          <td>{if $rv.id_cart > 0}{$rv.id_cart|intval}{else}—{/if}</td>
          <td>{if $rv.id_order > 0}{$rv.id_order|intval}{else}—{/if}</td>
          <td>{$rv.id_product|intval}{if $rv.id_product_attribute > 0} / {$rv.id_product_attribute|intval}{/if}</td>
          <td>{$rv.requested_quantity|intval}</td>
          <td><strong>{$rv.reserved_quantity|intval}</strong></td>
          <td>{$rv.unreserved_quantity|intval}</td>
          <td>
            {if isset($ts_reservation_statuses[$rv.reservation_status])}
              {$ts_reservation_statuses[$rv.reservation_status]|escape:'html':'UTF-8'}
            {else}{$rv.reservation_status|escape:'html':'UTF-8'}{/if}
            {if $rv.is_past_due}
              <span class="badge badge-warning">{l s='past due' d='Modules.Twizasolidarity.Admin'}</span>
            {/if}
          </td>
          <td>{$rv.expires_at|escape:'html':'UTF-8'}</td>
          <td>{$ts_channel_labels[$rv.sales_channel]|default:$rv.sales_channel|escape:'html':'UTF-8'}</td>
          <td>
            {if $rv.release_reason}
              {if isset($ts_release_reasons[$rv.release_reason])}
                {$ts_release_reasons[$rv.release_reason]|escape:'html':'UTF-8'}
              {else}{$rv.release_reason|escape:'html':'UTF-8'}{/if}
            {else}—{/if}
          </td>
          <td><small>{$rv.allocation_policy_version|escape:'html':'UTF-8'}</small></td>
        </tr>
        {if $rv.allocations|@count > 0}
          <tr>
            <td colspan="13">
              <small>
                {l s='Allocated from:' d='Modules.Twizasolidarity.Admin'}
                {foreach from=$rv.allocations item=al name=alloc}
                  {if !$smarty.foreach.alloc.first} · {/if}
                  #{$al.allocation_rank|intval}
                  {$al.batch_code|escape:'html':'UTF-8'} /
                  {$al.location_code|escape:'html':'UTF-8'}
                  &times;{$al.allocated_quantity|intval}
                  ({$al.allocation_reason|escape:'html':'UTF-8'})
                {/foreach}
              </small>
            </td>
          </tr>
        {/if}
      {/foreach}
    </tbody>
  </table>

  <p class="help-block">
    {l s='Read-only. Expiry runs from the command line and release requires an explicit reason, because a reservation moved by accident is stock promised to the wrong customer.' d='Modules.Twizasolidarity.Admin'}
  </p>
</div>

</div>
