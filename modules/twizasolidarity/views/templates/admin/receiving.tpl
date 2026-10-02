{*
 * TWIZA Solidarity — shipments, receiving and quality inspection.
 *
 * Nothing on this page is stock until the receipt is committed. Everything
 * before that is a statement about what is expected or what was counted on the
 * dock, and the interface says so at every step (ADR-073, ADR-074).
 *
 * A committed session offers no edit and no delete anywhere.
 *
 * @license Proprietary
 *}

{* Every rule in admin.css is scoped to this wrapper. Without it the
   ts-* classes below matched nothing, and the badges, filter bar and
   form on this screen rendered as unstyled text. *}
<div class="ts-admin ts-receiving">

<div class="panel">
  <div class="panel-heading">
    <i class="icon-truck"></i> {l s='Shipments' d='Modules.Twizasolidarity.Admin'}
    <span class="badge">{$ts_count|intval}</span>
  </div>

  <p class="help-block">
    {l s='A shipment records what a cooperative is sending and what arrived at the door. It is not stock: stock exists only once a receiving session is committed and receipt movements are posted to the ledger.' d='Modules.Twizasolidarity.Admin'}
  </p>

  <form method="get" action="{$ts_link|escape:'html':'UTF-8'}" class="form-inline ts-filters">
    <input type="hidden" name="controller" value="AdminTsReceiving" />
    <input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}" />

    <input type="text" class="form-control" name="ts_search"
           placeholder="{l s='Code, external reference or cooperative' d='Modules.Twizasolidarity.Admin'}"
           value="{$ts_filters.search|escape:'html':'UTF-8'}" />

    <select class="form-control" name="ts_status">
      <option value="">{l s='Any status' d='Modules.Twizasolidarity.Admin'}</option>
      {foreach from=$ts_statuses item=s}
        <option value="{$s.value|escape:'html':'UTF-8'}"{if $ts_filters.status == $s.value} selected="selected"{/if}>{$s.label|escape:'html':'UTF-8'}</option>
      {/foreach}
    </select>

    <select class="form-control" name="ts_type">
      <option value="">{l s='Any type' d='Modules.Twizasolidarity.Admin'}</option>
      {foreach from=$ts_types item=t}
        <option value="{$t.value|escape:'html':'UTF-8'}"{if $ts_filters.shipment_type == $t.value} selected="selected"{/if}>{$t.label|escape:'html':'UTF-8'}</option>
      {/foreach}
    </select>

    <button type="submit" class="btn btn-default">{l s='Filter' d='Modules.Twizasolidarity.Admin'}</button>
  </form>

  <table class="table">
    <thead>
      <tr>
        <th>{l s='Code' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Cooperative' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Destination' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Expected date' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Items' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Expected' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Received' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Remaining' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Updated' d='Modules.Twizasolidarity.Admin'}</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      {if $ts_shipments|@count == 0}
        <tr><td colspan="11">{l s='No shipment yet.' d='Modules.Twizasolidarity.Admin'}</td></tr>
      {/if}
      {foreach from=$ts_shipments item=s}
        <tr>
          <td><strong>{$s.code|escape:'html':'UTF-8'}</strong></td>
          <td>{if $s.cooperative_name}{$s.cooperative_name|escape:'html':'UTF-8'}{else}—{/if}</td>
          {* The name above the code, the way the cooperative's own
             dispatch table reads since 2026-09-24. This cell showed the
             code alone, and the CELL BESIDE IT has always shown
             `cooperative_name` — the same table answered « which
             partner » with a name and « which place » with a
             reference. `.ts-admin code` already forces LTR, so the
             identifier needs no class here. *}
          <td>
            {if $s.point_name}{$s.point_name|escape:'html':'UTF-8'}<br>{/if}
            {if $s.point_code}<code>{$s.point_code|escape:'html':'UTF-8'}</code>
            {elseif !$s.point_name}—{/if}
          </td>
          <td>{$ts_shipment_status_labels[$s.status]|default:$s.status|escape:'html':'UTF-8'}</td>
          <td>{if $s.expected_at}{$s.expected_at|escape:'html':'UTF-8'}{else}—{/if}</td>
          <td>{$s.item_count|intval}</td>
          <td>{$s.expected_quantity|intval}</td>
          <td>{$s.received_quantity|intval}</td>
          <td><strong>{$s.remaining_quantity|intval}</strong></td>
          <td>{$s.updated_at|escape:'html':'UTF-8'}</td>
          <td>
            <a class="btn btn-default btn-xs"
               href="{$ts_link|escape:'html':'UTF-8'}&amp;view={$s.id_ts_stock_shipment|intval}">
              {l s='Open' d='Modules.Twizasolidarity.Admin'}
            </a>
          </td>
        </tr>
      {/foreach}
    </tbody>
  </table>
</div>

{* ═══════════════════════════ Create a shipment ═══════════════════════════ *}

<div class="panel">
  <div class="panel-heading">
    <i class="icon-plus"></i> {l s='New shipment' d='Modules.Twizasolidarity.Admin'}
  </div>

  <form method="post" action="{$ts_link|escape:'html':'UTF-8'}" class="form-inline ts-actions">
    <input type="hidden" name="form_nonce" value="{$ts_form_nonce|escape:'html':'UTF-8'}" />

    <input type="text" class="form-control" name="code" required maxlength="64"
           placeholder="{l s='Shipment code' d='Modules.Twizasolidarity.Admin'}" />

    <select class="form-control" name="id_ts_cooperative" required>
      <option value="">{l s='Cooperative' d='Modules.Twizasolidarity.Admin'}</option>
      {foreach from=$ts_cooperatives item=c}
        <option value="{$c.id_ts_cooperative|intval}">{$c.code|escape:'html':'UTF-8'} — {$c.legal_name|escape:'html':'UTF-8'}</option>
      {/foreach}
    </select>

    <select class="form-control" name="id_ts_sales_point" required>
      <option value="">{l s='Destination sales point' d='Modules.Twizasolidarity.Admin'}</option>
      {foreach from=$ts_points item=p}
        {if $p.can_store_stock}
          {* `code — legal_name`, which is exactly how the COOPERATIVE
             select nine lines above this one has always read. An
             operator choosing a destination from a list of bare codes
             is one keystroke from sending goods to the wrong place. *}
          <option value="{$p.id_ts_sales_point|intval}">{$p.code|escape:'html':'UTF-8'}{if $p.legal_name} — {$p.legal_name|escape:'html':'UTF-8'}{/if}</option>
        {/if}
      {/foreach}
    </select>

    <select class="form-control" name="shipment_type">
      {foreach from=$ts_types item=t}
        <option value="{$t.value|escape:'html':'UTF-8'}">{$t.label|escape:'html':'UTF-8'}</option>
      {/foreach}
    </select>

    <input type="text" class="form-control" name="external_reference" maxlength="128"
           placeholder="{l s='Delivery note reference' d='Modules.Twizasolidarity.Admin'}" />
    <input type="date" class="form-control" name="expected_at" />

    <button type="submit" name="submitTsShipment" class="btn btn-default">
      {l s='Create draft shipment' d='Modules.Twizasolidarity.Admin'}
    </button>
  </form>
</div>

{if $ts_view}
{* ═══════════════════════════ One shipment ═══════════════════════════ *}

<div class="panel">
  <div class="panel-heading">
    <i class="icon-truck"></i>
    {l s='Shipment' d='Modules.Twizasolidarity.Admin'} {$ts_view.code|escape:'html':'UTF-8'}
    <span class="badge">{$ts_shipment_status_labels[$ts_view.status]|default:$ts_view.status|escape:'html':'UTF-8'}</span>
  </div>

  <table class="table">
    <tbody>
      <tr>
        <th>{l s='Type' d='Modules.Twizasolidarity.Admin'}</th><td>{$ts_view.shipment_type|escape:'html':'UTF-8'}</td>
        <th>{l s='External reference' d='Modules.Twizasolidarity.Admin'}</th>
        <td>{if $ts_view.external_reference}{$ts_view.external_reference|escape:'html':'UTF-8'}{else}—{/if}</td>
      </tr>
      <tr>
        <th>{l s='Expected' d='Modules.Twizasolidarity.Admin'}</th>
        <td>{if $ts_view.expected_at}{$ts_view.expected_at|escape:'html':'UTF-8'}{else}—{/if}</td>
        <th>{l s='Arrived' d='Modules.Twizasolidarity.Admin'}</th>
        <td>{if $ts_view.arrived_at}{$ts_view.arrived_at|escape:'html':'UTF-8'}{else}—{/if}</td>
      </tr>
    </tbody>
  </table>

  {* Status transitions. Only what the lifecycle actually permits is offered. *}
  <form method="post" action="{$ts_link|escape:'html':'UTF-8'}" class="form-inline ts-actions">
    <input type="hidden" name="id_ts_stock_shipment" value="{$ts_view.id_ts_stock_shipment|intval}" />
    <input type="hidden" name="form_nonce" value="{$ts_form_nonce|escape:'html':'UTF-8'}" />
    <select class="form-control" name="new_status">
      {foreach from=$ts_statuses item=s}
        <option value="{$s.value|escape:'html':'UTF-8'}">{$s.label|escape:'html':'UTF-8'}</option>
      {/foreach}
    </select>
    <button type="submit" name="submitTsShipmentStatus" class="btn btn-default">
      {l s='Change status' d='Modules.Twizasolidarity.Admin'}
    </button>
  </form>

  <h4>{l s='Expected items' d='Modules.Twizasolidarity.Admin'}</h4>

  <table class="table">
    <thead>
      <tr>
        <th>{l s='Offer' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Product' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Expected' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Received' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Remaining' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Lot' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Expiry' d='Modules.Twizasolidarity.Admin'}</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      {if $ts_items|@count == 0}
        <tr><td colspan="8">{l s='This shipment lists nothing yet.' d='Modules.Twizasolidarity.Admin'}</td></tr>
      {/if}
      {foreach from=$ts_items item=i}
        <tr>
          <td>{$i.offer_code|escape:'html':'UTF-8'}</td>
          <td>{if $i.product_name}{$i.product_name|escape:'html':'UTF-8'}{else}—{/if}</td>
          <td>{$i.expected_quantity|intval}</td>
          <td>{$i.received_quantity|intval}</td>
          <td><strong>{$i.remaining_quantity|intval}</strong></td>
          <td>{if $i.supplier_lot_reference}{$i.supplier_lot_reference|escape:'html':'UTF-8'}{else}—{/if}</td>
          <td>{if $i.expiry_date}{$i.expiry_date|escape:'html':'UTF-8'}{else}—{/if}</td>
          <td>
            {if $i.received_quantity == 0}
              <form method="post" action="{$ts_link|escape:'html':'UTF-8'}" class="ts-inline"
                    onsubmit="return confirm('{l s='Remove this expected item?' d='Modules.Twizasolidarity.Admin' js=1}');">
                <input type="hidden" name="id_ts_stock_shipment_item" value="{$i.id_ts_stock_shipment_item|intval}" />
                <input type="hidden" name="form_nonce" value="{$ts_form_nonce|escape:'html':'UTF-8'}" />
                <button type="submit" name="submitTsDeleteItem" class="btn btn-default btn-xs">
                  {l s='Remove' d='Modules.Twizasolidarity.Admin'}
                </button>
              </form>
            {else}
              <span class="help-block">{l s='Received — permanent' d='Modules.Twizasolidarity.Admin'}</span>
            {/if}
          </td>
        </tr>
      {/foreach}
    </tbody>
  </table>

  <form method="post" action="{$ts_link|escape:'html':'UTF-8'}" class="form-inline ts-actions">
    <input type="hidden" name="id_ts_stock_shipment" value="{$ts_view.id_ts_stock_shipment|intval}" />
    <input type="hidden" name="form_nonce" value="{$ts_form_nonce|escape:'html':'UTF-8'}" />

    <select class="form-control" name="id_ts_cooperative_product_offer" required>
      <option value="">{l s='Offer' d='Modules.Twizasolidarity.Admin'}</option>
      {foreach from=$ts_offers item=o}
        {if $o.id_ts_cooperative == $ts_view.id_ts_cooperative}
          <option value="{$o.id_ts_cooperative_product_offer|intval}">{$o.code|escape:'html':'UTF-8'}</option>
        {/if}
      {/foreach}
    </select>

    <input type="number" min="1" class="form-control" name="expected_quantity" required
           placeholder="{l s='Expected quantity' d='Modules.Twizasolidarity.Admin'}" />
    <input type="text" class="form-control" name="supplier_lot_reference" maxlength="64"
           placeholder="{l s='Supplier lot' d='Modules.Twizasolidarity.Admin'}" />
    <input type="date" class="form-control" name="production_date" />
    <input type="date" class="form-control" name="expiry_date" />

    <button type="submit" name="submitTsShipmentItem" class="btn btn-default">
      {l s='Add expected item' d='Modules.Twizasolidarity.Admin'}
    </button>
  </form>

  <h4>{l s='Receiving sessions' d='Modules.Twizasolidarity.Admin'}</h4>

  <table class="table">
    <thead>
      <tr>
        <th>{l s='Session' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Lines' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Started' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Committed' d='Modules.Twizasolidarity.Admin'}</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      {if $ts_sessions|@count == 0}
        <tr><td colspan="6">{l s='No receiving session on this shipment yet.' d='Modules.Twizasolidarity.Admin'}</td></tr>
      {/if}
      {foreach from=$ts_sessions item=rs}
        <tr>
          <td><strong>{$rs.code|escape:'html':'UTF-8'}</strong></td>
          <td>{$ts_session_status_labels[$rs.status]|default:$rs.status|escape:'html':'UTF-8'}</td>
          <td>{$rs.line_count|intval}</td>
          <td>{$rs.started_at|escape:'html':'UTF-8'}</td>
          <td>{if $rs.completed_at}{$rs.completed_at|escape:'html':'UTF-8'}{else}—{/if}</td>
          <td>
            <a class="btn btn-default btn-xs"
               href="{$ts_link|escape:'html':'UTF-8'}&amp;view={$ts_view.id_ts_stock_shipment|intval}&amp;session={$rs.id_ts_receiving_session|intval}">
              {l s='Open' d='Modules.Twizasolidarity.Admin'}
            </a>
          </td>
        </tr>
      {/foreach}
    </tbody>
  </table>

  <form method="post" action="{$ts_link|escape:'html':'UTF-8'}" class="form-inline ts-actions">
    <input type="hidden" name="id_ts_stock_shipment" value="{$ts_view.id_ts_stock_shipment|intval}" />
    <input type="hidden" name="form_nonce" value="{$ts_form_nonce|escape:'html':'UTF-8'}" />
    <input type="text" class="form-control" name="notes_internal"
           placeholder="{l s='Note (optional)' d='Modules.Twizasolidarity.Admin'}" />
    <button type="submit" name="submitTsStartReceiving" class="btn btn-default">
      {l s='Start receiving' d='Modules.Twizasolidarity.Admin'}
    </button>
  </form>
</div>
{/if}

{if $ts_session}
{* ═══════════════════════════ One receiving session ═══════════════════════ *}

<div class="panel">
  <div class="panel-heading">
    <i class="icon-check-square-o"></i>
    {l s='Receiving session' d='Modules.Twizasolidarity.Admin'} {$ts_session.code|escape:'html':'UTF-8'}
    <span class="badge">{$ts_session_status_labels[$ts_session.status]|default:$ts_session.status|escape:'html':'UTF-8'}</span>
  </div>

  {if $ts_session.status == 'committed'}
    <p class="help-block">
      {l s='This session is committed. Its counts, inspections and findings are permanent and cannot be edited. A mistake is corrected by a compensating ledger movement, not by rewriting what was counted.' d='Modules.Twizasolidarity.Admin'}
    </p>
  {elseif $ts_session_editable}
    <p class="help-block">
      {l s='Nothing recorded here is stock. The ledger learns of this delivery only when the receipt is committed, and then all at once.' d='Modules.Twizasolidarity.Admin'}
    </p>
  {else}
    <p class="help-block">
      {l s='This session is ready to commit. Committing it creates stock in the ledger and makes everything recorded here permanent.' d='Modules.Twizasolidarity.Admin'}
    </p>
  {/if}

  <table class="table">
    <thead>
      <tr>
        <th>{l s='Offer' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Expected' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Received' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Accepted' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Quarantined' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Rejected' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Shortage' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Excess' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Lot / expiry' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Inspection' d='Modules.Twizasolidarity.Admin'}</th>
        <th>{l s='Findings' d='Modules.Twizasolidarity.Admin'}</th>
      </tr>
    </thead>
    <tbody>
      {if $ts_lines|@count == 0}
        <tr><td colspan="11">{l s='Nothing counted yet.' d='Modules.Twizasolidarity.Admin'}</td></tr>
      {/if}
      {foreach from=$ts_lines item=l}
        <tr>
          <td>{$l.offer_code|escape:'html':'UTF-8'}</td>
          <td>{$l.expected_quantity|intval}</td>
          <td><strong>{$l.received_quantity|intval}</strong></td>
          <td>{$l.accepted_quantity|intval}</td>
          <td>{$l.quarantined_quantity|intval}</td>
          <td>{$l.rejected_quantity|intval}</td>
          <td>{$l.shortage_quantity|intval}</td>
          <td>{$l.excess_quantity|intval}</td>
          <td>
            {if $l.supplier_lot_reference_snapshot}{$l.supplier_lot_reference_snapshot|escape:'html':'UTF-8'}{else}—{/if}
            {if $l.expiry_date_snapshot} / {$l.expiry_date_snapshot|escape:'html':'UTF-8'}{/if}
          </td>
          <td>
            {if $l.inspection_status}{$l.inspection_status|escape:'html':'UTF-8'}{else}{l s='none' d='Modules.Twizasolidarity.Admin'}{/if}
            {if $l.overall_decision} — {$l.overall_decision|escape:'html':'UTF-8'}{/if}
            {if !$l.balances}
              <br /><span class="badge">{l s='dispositions do not add up' d='Modules.Twizasolidarity.Admin'}</span>
            {/if}
          </td>
          <td>
            {if $l.findings|@count == 0}—{/if}
            {foreach from=$l.findings item=fd}
              <div>{$fd.severity|escape:'html':'UTF-8'}: {$fd.finding_code|escape:'html':'UTF-8'}
                {if $fd.quantity_affected} ({$fd.quantity_affected|intval}){/if}</div>
            {/foreach}
            {if $l.has_critical}
              <span class="badge">{l s='critical' d='Modules.Twizasolidarity.Admin'}</span>
            {/if}
          </td>
        </tr>

        {if $ts_session_editable}
          <tr>
            <td colspan="11">
              {* Counting *}
              <form method="post" action="{$ts_link|escape:'html':'UTF-8'}" class="form-inline ts-actions">
                <input type="hidden" name="id_ts_receiving_session" value="{$ts_session.id_ts_receiving_session|intval}" />
                <input type="hidden" name="id_ts_stock_shipment_item" value="{$l.id_ts_stock_shipment_item|intval}" />
                <input type="hidden" name="form_nonce" value="{$ts_form_nonce|escape:'html':'UTF-8'}" />

                <input type="number" min="0" class="form-control" name="received_quantity"
                       value="{$l.received_quantity|intval}" title="{l s='Received' d='Modules.Twizasolidarity.Admin'}" />
                <input type="number" min="0" class="form-control" name="accepted_quantity"
                       value="{$l.accepted_quantity|intval}" title="{l s='Accepted' d='Modules.Twizasolidarity.Admin'}" />
                <input type="number" min="0" class="form-control" name="quarantined_quantity"
                       value="{$l.quarantined_quantity|intval}" title="{l s='Quarantined' d='Modules.Twizasolidarity.Admin'}" />
                <input type="number" min="0" class="form-control" name="rejected_quantity"
                       value="{$l.rejected_quantity|intval}" title="{l s='Rejected' d='Modules.Twizasolidarity.Admin'}" />

                <select class="form-control" name="id_ts_storage_location_accepted">
                  <option value="0">{l s='Accepted location' d='Modules.Twizasolidarity.Admin'}</option>
                  {foreach from=$ts_accepted_locations item=loc}
                    <option value="{$loc.id_ts_storage_location|intval}"{if $l.id_ts_storage_location_accepted == $loc.id_ts_storage_location} selected="selected"{/if}>{$loc.label|escape:'html':'UTF-8'}</option>
                  {/foreach}
                </select>

                <select class="form-control" name="id_ts_storage_location_quarantine">
                  <option value="0">{l s='Quarantine location' d='Modules.Twizasolidarity.Admin'}</option>
                  {foreach from=$ts_quarantine_locations item=loc}
                    <option value="{$loc.id_ts_storage_location|intval}"{if $l.id_ts_storage_location_quarantine == $loc.id_ts_storage_location} selected="selected"{/if}>{$loc.label|escape:'html':'UTF-8'}</option>
                  {/foreach}
                </select>

                <input type="text" class="form-control" name="supplier_lot_reference_snapshot" maxlength="64"
                       value="{$l.supplier_lot_reference_snapshot|escape:'html':'UTF-8'}"
                       placeholder="{l s='Lot received' d='Modules.Twizasolidarity.Admin'}" />
                <input type="date" class="form-control" name="expiry_date_snapshot"
                       value="{$l.expiry_date_snapshot|escape:'html':'UTF-8'}" />
                <input type="text" class="form-control" name="line_notes"
                       value="{$l.notes_internal|escape:'html':'UTF-8'}"
                       placeholder="{l s='Note — required if more arrived than expected' d='Modules.Twizasolidarity.Admin'}" />

                <button type="submit" name="submitTsCount" class="btn btn-default btn-xs">
                  {l s='Save count' d='Modules.Twizasolidarity.Admin'}
                </button>
              </form>

              {* Findings and inspection *}
              <form method="post" action="{$ts_link|escape:'html':'UTF-8'}" class="form-inline ts-actions">
                <input type="hidden" name="id_ts_receiving_line" value="{$l.id_ts_receiving_line|intval}" />
                <input type="hidden" name="form_nonce" value="{$ts_form_nonce|escape:'html':'UTF-8'}" />

                <select class="form-control" name="finding_code">
                  {foreach from=$ts_finding_codes item=fc}
                    <option value="{$fc.value|escape:'html':'UTF-8'}">{$fc.label|escape:'html':'UTF-8'}</option>
                  {/foreach}
                </select>
                <select class="form-control" name="severity">
                  {foreach from=$ts_severities item=sv}
                    <option value="{$sv.value|escape:'html':'UTF-8'}">{$sv.label|escape:'html':'UTF-8'}</option>
                  {/foreach}
                </select>
                <input type="number" min="1" class="form-control" name="quantity_affected"
                       placeholder="{l s='Units affected' d='Modules.Twizasolidarity.Admin'}" />
                <input type="text" class="form-control" name="description" maxlength="255"
                       placeholder="{l s='What was found' d='Modules.Twizasolidarity.Admin'}" />
                <button type="submit" name="submitTsFinding" class="btn btn-default btn-xs">
                  {l s='Add finding' d='Modules.Twizasolidarity.Admin'}
                </button>
              </form>

              <form method="post" action="{$ts_link|escape:'html':'UTF-8'}" class="form-inline ts-actions">
                <input type="hidden" name="id_ts_receiving_line" value="{$l.id_ts_receiving_line|intval}" />
                <input type="hidden" name="form_nonce" value="{$ts_form_nonce|escape:'html':'UTF-8'}" />
                <input type="hidden" name="inspection_status" value="completed" />

                <select class="form-control" name="overall_decision">
                  {foreach from=$ts_decisions item=d}
                    <option value="{$d.value|escape:'html':'UTF-8'}"{if $l.suggested_decision == $d.value} selected="selected"{/if}>{$d.label|escape:'html':'UTF-8'}</option>
                  {/foreach}
                </select>
                <input type="text" class="form-control" name="inspection_notes" maxlength="255"
                       placeholder="{l s='Inspection note' d='Modules.Twizasolidarity.Admin'}" />
                <button type="submit" name="submitTsInspection" class="btn btn-default btn-xs">
                  {l s='Complete inspection' d='Modules.Twizasolidarity.Admin'}
                </button>
                {if $l.suggested_decision}
                  <span class="help-block">
                    {l s='The recorded quantities describe:' d='Modules.Twizasolidarity.Admin'} {$l.suggested_decision|escape:'html':'UTF-8'}
                  </span>
                {/if}
              </form>
            </td>
          </tr>
        {/if}
      {/foreach}
    </tbody>
  </table>

  {if $ts_readiness|@count > 0}
    <div class="alert alert-warning">
      <strong>{l s='Not ready to commit:' d='Modules.Twizasolidarity.Admin'}</strong>
      <ul>
        {foreach from=$ts_readiness item=problem}
          <li>{$problem|escape:'html':'UTF-8'}</li>
        {/foreach}
      </ul>
    </div>
  {/if}

  {if $ts_session_editable}
    <form method="post" action="{$ts_link|escape:'html':'UTF-8'}" class="form-inline ts-actions">
      <input type="hidden" name="id_ts_receiving_session" value="{$ts_session.id_ts_receiving_session|intval}" />
      <input type="hidden" name="form_nonce" value="{$ts_form_nonce|escape:'html':'UTF-8'}" />
      <select class="form-control" name="new_status">
        {foreach from=$ts_session_statuses item=ss}
          <option value="{$ss.value|escape:'html':'UTF-8'}">{$ss.label|escape:'html':'UTF-8'}</option>
        {/foreach}
      </select>
      <button type="submit" name="submitTsSessionStatus" class="btn btn-default">
        {l s='Change session status' d='Modules.Twizasolidarity.Admin'}
      </button>
    </form>
  {/if}

  {if $ts_can_commit}
    {* The one action on this page that writes to the ledger. *}
    <form method="post" action="{$ts_link|escape:'html':'UTF-8'}" class="form-inline ts-actions"
          onsubmit="return confirm('{l s='Commit this receipt? Stock will be created in the ledger, and the counts, inspections and findings become permanent.' d='Modules.Twizasolidarity.Admin' js=1}');">
      <input type="hidden" name="id_ts_receiving_session" value="{$ts_session.id_ts_receiving_session|intval}" />
      <input type="hidden" name="form_nonce" value="{$ts_form_nonce|escape:'html':'UTF-8'}" />
      <label class="ts-confirm">
        <input type="checkbox" name="commit_confirm" value="1" required />
        {l s='I confirm this receipt creates stock and cannot be edited afterwards.' d='Modules.Twizasolidarity.Admin'}
      </label>
      <button type="submit" name="submitTsCommit" class="btn btn-primary">
        {l s='Commit receipt' d='Modules.Twizasolidarity.Admin'}
      </button>
    </form>
  {/if}
</div>
{/if}

</div>
