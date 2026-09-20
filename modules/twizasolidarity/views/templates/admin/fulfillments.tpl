{*
 * TWIZA Solidarity — Back Office: fulfillments.
 *
 * Every action is a POST form carrying a FIXED action value. There is no
 * batch picker, no quantity input, no free-form movement form and no delete:
 * a screen that can serve an order from another batch by hand can serve it
 * from the WRONG batch by hand, and that failure is stock promised to the
 * wrong customer.
 *
 * Movement ids are printed so the plan and the ledger can be compared on the
 * screen rather than in a query.
 *}

{* The module's wrapper, so this screen is styled by the same sheet as
   the other seven — and so `<code>` renders LTR inside an RTL page. *}
<div class="ts-admin ts-fulfillments">
<div class="panel">
	<div class="panel-heading">
		<i class="icon-truck"></i> {l s='Fulfillments' d='Modules.Twizasolidarity.Admin'}
		<span class="badge">{$ts_total|intval}</span>
	</div>

	<div class="alert alert-info">
		{l s='A fulfillment records how an order is to be served. Planning and marking an order ready move no stock. Stock leaves the ledger only when somebody confirms that goods physically left our custody.' d='Modules.Twizasolidarity.Admin'}
	</div>

	<form method="get" action="{$ts_current|escape:'html':'UTF-8'}" class="form-inline">
		<input type="hidden" name="controller" value="AdminTsFulfillments" />
		<input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}" />
		<label>{l s='Status' d='Modules.Twizasolidarity.Admin'}</label>
		<select name="ts_status" class="form-control">
			<option value="">{l s='Any status' d='Modules.Twizasolidarity.Admin'}</option>
			{foreach from=$ts_statuses key=code item=label}
				<option value="{$code|escape:'html':'UTF-8'}"{if $ts_filter_status == $code} selected="selected"{/if}>{$label|escape:'html':'UTF-8'}</option>
			{/foreach}
		</select>
		<label>{l s='Order' d='Modules.Twizasolidarity.Admin'}</label>
		<input type="text" name="ts_order" class="form-control" size="8" value="{if $ts_filter_order}{$ts_filter_order|intval}{/if}" />
		<button type="submit" class="btn btn-default">{l s='Filter' d='Modules.Twizasolidarity.Admin'}</button>
	</form>
</div>

{if $ts_reconciliation|@count > 0}
	<div class="panel">
		<div class="panel-heading">
			<i class="icon-warning"></i> {l s='Reconciliation findings' d='Modules.Twizasolidarity.Admin'}
			<span class="badge">{$ts_reconciliation|@count}</span>
		</div>
		<div class="alert alert-warning">
			{l s='These are reported, never repaired here. Nothing on this screen guesses an allocation or posts a movement.' d='Modules.Twizasolidarity.Admin'}
		</div>
		<table class="table">
			<thead>
				<tr>
					<th>{l s='Finding' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Reference' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Detail' d='Modules.Twizasolidarity.Admin'}</th>
				</tr>
			</thead>
			<tbody>
				{foreach from=$ts_reconciliation item=finding}
					<tr>
						<td><code>{$finding.code|escape:'html':'UTF-8'}</code></td>
						<td>{$finding.id|intval}</td>
						<td>{$finding.detail|escape:'html':'UTF-8'}</td>
					</tr>
				{/foreach}
			</tbody>
		</table>
	</div>
{/if}

<div class="panel">
	<div class="panel-heading">
		<i class="icon-list"></i> {l s='Fulfillments and their allocations' d='Modules.Twizasolidarity.Admin'}
	</div>

	{if $ts_fulfillments|@count == 0}
		<p class="alert alert-info">{l s='No fulfillment yet.' d='Modules.Twizasolidarity.Admin'}</p>
	{else}
		<table class="table">
			<thead>
				<tr>
					<th>{l s='Code' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Order' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Channel' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Delivery mode' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Sales point' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Reservation' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Planned' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Consumed' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Ready at' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Completed at' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Movement IDs' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Failure' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Actions' d='Modules.Twizasolidarity.Admin'}</th>
				</tr>
			</thead>
			<tbody>
				{foreach from=$ts_fulfillments item=f}
					<tr>
						<td><code>{$f.code|escape:'html':'UTF-8'}</code></td>
						<td>{$f.id_order|intval}</td>
						<td>{$ts_channel_labels[$f.sales_channel]|default:$f.sales_channel|escape:'html':'UTF-8'}</td>
						<td>
							{$f.delivery_mode|escape:'html':'UTF-8'}
							<br /><small>{if isset($ts_types[$f.fulfillment_type])}{$ts_types[$f.fulfillment_type]|escape:'html':'UTF-8'}{else}{$f.fulfillment_type|escape:'html':'UTF-8'}{/if}</small>
						</td>
						<td>
							{$f.sales_point_code|escape:'html':'UTF-8'}

							{* ── THE MOVE NOBODY HAS MADE ──
							   Said here and nowhere else, because this column is where
							   a manager reads « which building ». The arrow is not a
							   promise that anything travelled: ADR-060 keeps the ledger
							   honest about where goods physically are, so the stock is
							   STILL on the left of it until somebody carries it. *}
							{if $f.needs_moving}
								<span class="ts-move-owed">
									→ {$f.needed_at_code|escape:'html':'UTF-8'}
								</span>
								<br />
								<small class="ts-move-note">
									{l s='Waiting to be carried. Press « ready » once it has arrived — nothing here moves it.' d='Modules.Twizasolidarity.Admin'}
								</small>
							{elseif $f.needed_at_code && $f.needed_at != $f.id_ts_sales_point}
								<span class="ts-move-done">→ {$f.needed_at_code|escape:'html':'UTF-8'}</span>
							{/if}
						</td>
						<td>
							<code>{$f.reservation_code|escape:'html':'UTF-8'}</code>
							<br /><small>{$ts_reservation_labels[$f.reservation_status]|default:$f.reservation_status|escape:'html':'UTF-8'}</small>
						</td>
						<td>{$f.planned_total|intval}</td>
						<td>{$f.consumed_total|intval}</td>
						<td>{if isset($ts_statuses[$f.fulfillment_status])}{$ts_statuses[$f.fulfillment_status]|escape:'html':'UTF-8'}{else}{$f.fulfillment_status|escape:'html':'UTF-8'}{/if}</td>
						<td>{if $f.ready_at}{$f.ready_at|escape:'html':'UTF-8'}{else}&mdash;{/if}</td>
						<td>{if $f.completed_at}{$f.completed_at|escape:'html':'UTF-8'}{else}&mdash;{/if}</td>
						<td>
							{if $f.movement_count > 0}
								<small>{$f.movement_ids|escape:'html':'UTF-8'}</small>
							{else}
								<span class="label label-default">{l s='none' d='Modules.Twizasolidarity.Admin'}</span>
							{/if}
						</td>
						<td>
							{if $f.failure_code}
								<code>{$f.failure_code|escape:'html':'UTF-8'}</code>
								<br /><small>{$f.failure_label|escape:'html':'UTF-8'}</small>
							{else}&mdash;{/if}
						</td>
						{* Every other cell in this row writes an em dash when it has nothing
						   to say. This one wrote an empty cell, which on a finished
						   fulfilment — where no action remains — reads like a column that
						   failed to render rather than one with nothing left to offer. *}
						<td>
							{if !$f.can_prepare && !$f.can_ready && !$f.can_cancel && !($f.can_consume && $f.completing_transition)}
								&mdash;
							{/if}
							{if $f.can_prepare}
								<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" style="display:inline">
									<input type="hidden" name="id_ts_order_fulfillment" value="{$f.id_ts_order_fulfillment|intval}" />
									<input type="hidden" name="ts_action" value="preparing" />
									<button type="submit" name="submitTsFulfillmentAction" value="1" class="btn btn-default btn-xs">{l s='Preparing' d='Modules.Twizasolidarity.Admin'}</button>
								</form>
							{/if}
							{if $f.can_ready}
								<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" style="display:inline">
									<input type="hidden" name="id_ts_order_fulfillment" value="{$f.id_ts_order_fulfillment|intval}" />
									<input type="hidden" name="ts_action" value="ready" />
									<button type="submit" name="submitTsFulfillmentAction" value="1" class="btn btn-default btn-xs">{l s='Ready' d='Modules.Twizasolidarity.Admin'}</button>
								</form>
							{/if}
							{if $f.can_consume && $f.completing_transition}
								<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" style="display:inline">
									<input type="hidden" name="id_ts_order_fulfillment" value="{$f.id_ts_order_fulfillment|intval}" />
									<input type="hidden" name="ts_action" value="{$f.completing_transition|escape:'html':'UTF-8'}" />
									<button type="submit" name="submitTsFulfillmentAction" value="1" class="btn btn-primary btn-xs"
										title="{l s='This posts the sale movements. It says the goods physically left.' d='Modules.Twizasolidarity.Admin'}">
										{if isset($ts_transitions[$f.completing_transition])}{$ts_transitions[$f.completing_transition]|escape:'html':'UTF-8'}{else}{$f.completing_transition|escape:'html':'UTF-8'}{/if}
									</button>
								</form>
							{/if}
							{if $f.can_cancel}
								<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" style="display:inline">
									<input type="hidden" name="id_ts_order_fulfillment" value="{$f.id_ts_order_fulfillment|intval}" />
									<input type="hidden" name="ts_action" value="cancel" />
									<button type="submit" name="submitTsFulfillmentAction" value="1" class="btn btn-warning btn-xs"
										title="{l s='The reservation stays confirmed and keeps holding the stock.' d='Modules.Twizasolidarity.Admin'}">
										{l s='Cancel' d='Modules.Twizasolidarity.Admin'}
									</button>
								</form>
							{/if}
						</td>
					</tr>
					<tr>
						<td colspan="14">
							<table class="table" style="margin-bottom:0">
								<thead>
									<tr>
										<th>{l s='Order line' d='Modules.Twizasolidarity.Admin'}</th>
										<th>{l s='Product / combination' d='Modules.Twizasolidarity.Admin'}</th>
										<th>{l s='Requested' d='Modules.Twizasolidarity.Admin'}</th>
										<th>{l s='Planned' d='Modules.Twizasolidarity.Admin'}</th>
										<th>{l s='Consumed' d='Modules.Twizasolidarity.Admin'}</th>
										<th>{l s='Item status' d='Modules.Twizasolidarity.Admin'}</th>
										<th>{l s='Rank' d='Modules.Twizasolidarity.Admin'}</th>
										<th>{l s='Batch' d='Modules.Twizasolidarity.Admin'}</th>
										<th>{l s='Location' d='Modules.Twizasolidarity.Admin'}</th>
										<th>{l s='Allocated' d='Modules.Twizasolidarity.Admin'}</th>
										<th>{l s='Allocation reason' d='Modules.Twizasolidarity.Admin'}</th>
									</tr>
								</thead>
								<tbody>
									{foreach from=$f.items item=item}
										{foreach from=$item.allocations item=a}
											<tr>
												<td>{$item.id_order_detail|intval}</td>
												<td>{$item.id_product_snapshot|intval}{if $item.id_product_attribute_snapshot} / {$item.id_product_attribute_snapshot|intval}{/if}</td>
												<td>{$item.requested_quantity|intval}</td>
												<td>{$item.planned_quantity|intval}</td>
												<td>{$item.consumed_quantity|intval}</td>
												<td>{if isset($ts_item_statuses[$item.item_status])}{$ts_item_statuses[$item.item_status]|escape:'html':'UTF-8'}{else}{$item.item_status|escape:'html':'UTF-8'}{/if}</td>
												<td>{$a.allocation_rank|intval}</td>
												<td><code>{$a.batch_code|escape:'html':'UTF-8'}</code></td>
												<td><code>{$a.location_code|escape:'html':'UTF-8'}</code></td>
												<td>{$a.allocated_quantity|intval}</td>
												<td><small>{$a.allocation_reason|escape:'html':'UTF-8'}</small></td>
											</tr>
										{foreachelse}
											<tr>
												<td>{$item.id_order_detail|intval}</td>
												<td colspan="10">{l s='This item has no allocation.' d='Modules.Twizasolidarity.Admin'}</td>
											</tr>
										{/foreach}
									{/foreach}
								</tbody>
							</table>
						</td>
					</tr>
				{/foreach}
			</tbody>
		</table>
	{/if}
</div>

<div class="panel">
	<div class="panel-heading">
		<i class="icon-info"></i> {l s='How a sale is written' d='Modules.Twizasolidarity.Admin'}
	</div>
	<details class="ts-details ts-policy-notes">
		<summary>{l s='The technical rule behind this screen (English)' d='Modules.Twizasolidarity.Admin'}</summary>
	<table class="table">
		<tbody>
			{foreach from=$ts_sale_policy key=k item=v}
				<tr>
					<th style="width:22%">{$k|escape:'html':'UTF-8'}</th>
					<td>{$v|escape:'html':'UTF-8'}</td>
				</tr>
			{/foreach}
		</tbody>
	</table>
	</details>
</div>

</div>
