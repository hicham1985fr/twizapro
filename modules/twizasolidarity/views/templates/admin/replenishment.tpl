{*
 * TWIZA Solidarity — Back Office: replenishment planning.
 *
 * Three sections: policies, needs, requests. Every action is a POST form with
 * a fixed action value. There is no stock adjustment, no receipt commit, no
 * supplier payment, and no way to approve without pressing approve.
 *}

{* The module's wrapper, so this screen is styled by the same sheet as
   the other seven — and so `<code>` renders LTR inside an RTL page. *}
<div class="ts-admin ts-replenishment">
<div class="panel">
	<div class="panel-heading">
		<i class="icon-refresh"></i> {l s='Replenishment' d='Modules.Twizasolidarity.Admin'}
	</div>
	<div class="alert alert-info">
		{l s='A replenishment request asks a cooperative to supply something in future. It is not stock, not a purchase order, and not a payment. Goods become stock only when a receiving session is committed.' d='Modules.Twizasolidarity.Admin'}
	</div>
	<p>
		<span class="badge">{$ts_counts.policies|intval}</span> {l s='policies' d='Modules.Twizasolidarity.Admin'}
		&nbsp;<span class="badge">{$ts_counts.needs|intval}</span> {l s='needs' d='Modules.Twizasolidarity.Admin'}
		&nbsp;<span class="badge">{$ts_counts.requests|intval}</span> {l s='requests' d='Modules.Twizasolidarity.Admin'}
	</p>
</div>

{if $ts_reconciliation|@count > 0}
	<div class="panel">
		<div class="panel-heading">
			<i class="icon-warning"></i> {l s='Reconciliation findings' d='Modules.Twizasolidarity.Admin'}
			<span class="badge">{$ts_reconciliation|@count}</span>
		</div>
		<div class="alert alert-warning">
			{l s='Reported, never decided. Nothing here approves a request, picks a cooperative, changes a quantity or creates stock.' d='Modules.Twizasolidarity.Admin'}
		</div>
		<table class="table">
			<thead><tr>
				<th>{l s='Finding' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Reference' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Detail' d='Modules.Twizasolidarity.Admin'}</th>
			</tr></thead>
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
		<i class="icon-sliders"></i> {l s='Policies' d='Modules.Twizasolidarity.Admin'}
	</div>
	{if $ts_policies|@count == 0}
		<p class="alert alert-info">{l s='No replenishment policy yet.' d='Modules.Twizasolidarity.Admin'}</p>
	{else}
		<table class="table">
			<thead><tr>
				<th>{l s='Code' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Product / combination' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Sales point' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Reorder point' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Target' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Min / max order' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Latest suggestion' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Calculated at' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Actions' d='Modules.Twizasolidarity.Admin'}</th>
			</tr></thead>
			<tbody>
				{foreach from=$ts_policies item=p}
					<tr>
						<td><code>{$p.code|escape:'html':'UTF-8'}</code></td>
						<td>{$p.id_product|intval}{if $p.id_product_attribute} / {$p.id_product_attribute|intval}{/if}</td>
						<td>{$p.sales_point_code|escape:'html':'UTF-8'}</td>
						<td>{$p.reorder_point|intval}</td>
						<td>{$p.target_stock_level|intval}</td>
						<td>{$p.minimum_order_quantity|intval}{if $p.maximum_order_quantity} / {$p.maximum_order_quantity|intval}{else} / &mdash;{/if}</td>
						<td>
							{$p.policy_status|escape:'html':'UTF-8'}
							{if $p.active}<span class="label label-success">{l s='active' d='Modules.Twizasolidarity.Admin'}</span>{/if}
						</td>
						<td>{if $p.latest_suggested !== null}{$p.latest_suggested|intval}{else}&mdash;{/if}</td>
						<td>{if $p.latest_calculated_at}{$p.latest_calculated_at|escape:'html':'UTF-8'}{else}&mdash;{/if}</td>
						<td>
							<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" style="display:inline">
								<input type="hidden" name="ts_id" value="{$p.id_ts_replenishment_policy|intval}" />
								<input type="hidden" name="ts_action" value="calculate" />
								<button type="submit" name="submitTsReplenishmentAction" value="1" class="btn btn-default btn-xs">{l s='Calculate need' d='Modules.Twizasolidarity.Admin'}</button>
							</form>
							<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" style="display:inline">
								<input type="hidden" name="ts_id" value="{$p.id_ts_replenishment_policy|intval}" />
								<input type="hidden" name="ts_action" value="toggle_policy" />
								<button type="submit" name="submitTsReplenishmentAction" value="1" class="btn btn-default btn-xs">
									{if $p.active}{l s='Deactivate' d='Modules.Twizasolidarity.Admin'}{else}{l s='Activate' d='Modules.Twizasolidarity.Admin'}{/if}
								</button>
							</form>
						</td>
					</tr>
				{/foreach}
			</tbody>
		</table>
	{/if}
</div>

<div class="panel">
	<div class="panel-heading">
		<i class="icon-bar-chart"></i> {l s='Unresolved needs' d='Modules.Twizasolidarity.Admin'}
	</div>
	{if $ts_needs|@count == 0}
		<p class="alert alert-info">{l s='No unresolved need.' d='Modules.Twizasolidarity.Admin'}</p>
	{else}
		<table class="table">
			<thead><tr>
				<th>{l s='Code' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Product / combination' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Sales point' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Sellable' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Reserved' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Free' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Expected inbound' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Stale inbound' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Projected supply' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Suggested' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Calculated at' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Policy version' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Actions' d='Modules.Twizasolidarity.Admin'}</th>
			</tr></thead>
			<tbody>
				{foreach from=$ts_needs item=n}
					<tr>
						<td><code>{$n.code|escape:'html':'UTF-8'}</code></td>
						<td>{$n.id_product|intval}{if $n.id_product_attribute} / {$n.id_product_attribute|intval}{/if}</td>
						<td>{$n.sales_point_code|escape:'html':'UTF-8'}</td>
						<td>{$n.sellable_candidate_snapshot|intval}</td>
						<td>{$n.active_reserved_snapshot|intval}</td>
						<td>{$n.free_to_reserve_snapshot|intval}</td>
						<td>{$n.expected_inbound_snapshot|intval}</td>
						<td>
							{if $n.stale_inbound_snapshot > 0}
								<span class="label label-warning">{$n.stale_inbound_snapshot|intval}</span>
								<br /><small>{l s='not counted as supply' d='Modules.Twizasolidarity.Admin'}</small>
							{else}0{/if}
						</td>
						<td>{$n.projected_supply_snapshot|intval}</td>
						<td><strong>{$n.suggested_quantity|intval}</strong></td>
						<td>{$n.calculated_at|escape:'html':'UTF-8'}</td>
						<td><small>{$n.policy_version|escape:'html':'UTF-8'}</small></td>
						<td>
							{if $n.suggested_quantity > 0}
								<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" style="display:inline">
									<input type="hidden" name="ts_id" value="{$n.id_ts_replenishment_need|intval}" />
									<input type="hidden" name="ts_action" value="draft_from_need" />
									<button type="submit" name="submitTsReplenishmentAction" value="1" class="btn btn-default btn-xs">{l s='Create draft request' d='Modules.Twizasolidarity.Admin'}</button>
								</form>
							{/if}
						</td>
					</tr>
				{/foreach}
			</tbody>
		</table>
	{/if}
</div>

<div class="panel">
	<div class="panel-heading">
		<i class="icon-truck"></i> {l s='Expected inbound' d='Modules.Twizasolidarity.Admin'}
		<span class="badge">{$ts_inbound|@count}</span>
	</div>
	<div class="alert alert-info">
		{l s='Age is measured from when the goods were expected, shipped or arrived — never from when the record was last edited. Adding a note to a shipment does not make it fresh again.' d='Modules.Twizasolidarity.Admin'}
	</div>

	{if $ts_inbound|@count == 0}
		<p class="alert alert-info">{l s='No outstanding expected inbound.' d='Modules.Twizasolidarity.Admin'}</p>
	{else}
		<table class="table">
			<thead><tr>
				<th>{l s='Shipment' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Sales point' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Remaining' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Reference date' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Reference source' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Age' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Freshness' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Counts as supply' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Closed' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Reason' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Last edited (audit only)' d='Modules.Twizasolidarity.Admin'}</th>
			</tr></thead>
			<tbody>
				{foreach from=$ts_inbound item=i}
					<tr>
						<td><code>{$i.shipment_code|escape:'html':'UTF-8'}</code></td>
						<td>{$i.sales_point_code|escape:'html':'UTF-8'}</td>
						<td>{$i.status|escape:'html':'UTF-8'}</td>
						<td>{$i.remaining|intval}</td>
						<td>{if $i.reference_date}{$i.reference_date|escape:'html':'UTF-8'}{else}&mdash;{/if}</td>
						<td>
							<small>{$i.reference_source|escape:'html':'UTF-8'}</small>
							{if $i.uses_created_at_fallback}
								<br /><span class="label label-warning">{l s='no operational date' d='Modules.Twizasolidarity.Admin'}</span>
							{/if}
						</td>
						<td>
							{if $i.days_until_expected !== null}
								{l s='due in' d='Modules.Twizasolidarity.Admin'} {$i.days_until_expected|intval} {l s='days' d='Modules.Twizasolidarity.Admin'}
							{elseif $i.age_days !== null}
								{$i.age_days|intval} {l s='days' d='Modules.Twizasolidarity.Admin'}
							{else}&mdash;{/if}
						</td>
						<td>
							{if $i.freshness_status == 'stale'}
								<span class="label label-warning">{$i.freshness_status|escape:'html':'UTF-8'}</span>
							{else}
								{$i.freshness_status|escape:'html':'UTF-8'}
							{/if}
						</td>
						<td>
							{if $i.counts_as_projected_supply}
								{l s='included' d='Modules.Twizasolidarity.Admin'}
							{else}
								<strong>{l s='excluded' d='Modules.Twizasolidarity.Admin'}</strong>
							{/if}
						</td>
						<td>{if $i.closed_quantity}{$i.closed_quantity|intval}{else}&mdash;{/if}</td>
						<td><small>{$i.reason|escape:'html':'UTF-8'}</small></td>
						<td><small>{$i.updated_at|escape:'html':'UTF-8'}</small></td>
					</tr>
				{/foreach}
			</tbody>
		</table>
		<p class="alert alert-warning">
			{l s='Acknowledgement statuses are operator-recorded. TWIZA sends nothing to cooperatives and receives nothing back; a status says what somebody entered, not what a cooperative confirmed.' d='Modules.Twizasolidarity.Admin'}
		</p>
	{/if}
</div>

<div class="panel">
	<div class="panel-heading">
		<i class="icon-shopping-cart"></i> {l s='Requests' d='Modules.Twizasolidarity.Admin'}
	</div>
	{if $ts_requests|@count == 0}
		<p class="alert alert-info">{l s='No replenishment request yet.' d='Modules.Twizasolidarity.Admin'}</p>
	{else}
		<table class="table">
			<thead><tr>
				<th>{l s='Code' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Destination' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Source' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Priority' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Lines' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Requested by' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Approved by' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Linked shipments' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Actions' d='Modules.Twizasolidarity.Admin'}</th>
			</tr></thead>
			<tbody>
				{foreach from=$ts_requests item=r}
					<tr>
						<td><code>{$r.code|escape:'html':'UTF-8'}</code></td>
						<td>{$r.sales_point_code|escape:'html':'UTF-8'}</td>
						<td>{if isset($ts_request_statuses[$r.request_status])}{$ts_request_statuses[$r.request_status]|escape:'html':'UTF-8'}{else}{$r.request_status|escape:'html':'UTF-8'}{/if}</td>
						<td><small>{if isset($ts_request_sources[$r.request_source])}{$ts_request_sources[$r.request_source]|escape:'html':'UTF-8'}{else}{$r.request_source|escape:'html':'UTF-8'}{/if}</small></td>
						<td>{$r.priority|escape:'html':'UTF-8'}</td>
						<td>{$r.item_count|intval}</td>
						<td>{$r.requested_by_employee|intval}<br /><small>{$r.requested_at|escape:'html':'UTF-8'}</small></td>
						<td>
							{if $r.approved_by_employee}
								{$r.approved_by_employee|intval}<br /><small>{$r.approved_at|escape:'html':'UTF-8'}</small>
							{else}&mdash;{/if}
						</td>
						<td>
							{foreach from=$r.links item=l}
								<code>{$l.shipment_code|escape:'html':'UTF-8'}</code>
								<small>({$l.shipment_status|escape:'html':'UTF-8'})</small><br />
							{foreachelse}&mdash;{/foreach}
						</td>
						<td>
							{if $r.can_approve}
								<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" style="display:inline">
									<input type="hidden" name="ts_id" value="{$r.id_ts_replenishment_request|intval}" />
									<input type="hidden" name="ts_action" value="approve" />
									<button type="submit" name="submitTsReplenishmentAction" value="1" class="btn btn-primary btn-xs"
										title="{l s='This commits TWIZA to asking the cooperative. It freezes the price and preparation terms.' d='Modules.Twizasolidarity.Admin'}">
										{l s='Approve' d='Modules.Twizasolidarity.Admin'}
									</button>
								</form>
							{/if}
							{if $r.can_convert}
								<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" style="display:inline">
									<input type="hidden" name="ts_id" value="{$r.id_ts_replenishment_request|intval}" />
									<input type="hidden" name="ts_action" value="convert" />
									<button type="submit" name="submitTsReplenishmentAction" value="1" class="btn btn-default btn-xs"
										title="{l s='Creates an expected shipment. It does not create stock.' d='Modules.Twizasolidarity.Admin'}">
										{l s='Convert to shipment' d='Modules.Twizasolidarity.Admin'}
									</button>
								</form>
							{/if}
							{if $r.can_cancel}
								<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" style="display:inline">
									<input type="hidden" name="ts_id" value="{$r.id_ts_replenishment_request|intval}" />
									<input type="hidden" name="ts_action" value="cancel" />
									<input type="text" name="ts_reason" size="14" placeholder="{l s='reason' d='Modules.Twizasolidarity.Admin'}" />
									<button type="submit" name="submitTsReplenishmentAction" value="1" class="btn btn-warning btn-xs">{l s='Cancel' d='Modules.Twizasolidarity.Admin'}</button>
								</form>
							{/if}
						</td>
					</tr>
					<tr>
						<td colspan="10">
							<table class="table" style="margin-bottom:0">
								<thead><tr>
									<th>{l s='Product / combination' d='Modules.Twizasolidarity.Admin'}</th>
									<th>{l s='Requested' d='Modules.Twizasolidarity.Admin'}</th>
									<th>{l s='Approved' d='Modules.Twizasolidarity.Admin'}</th>
									<th>{l s='Cooperative' d='Modules.Twizasolidarity.Admin'}</th>
									<th>{l s='Offer' d='Modules.Twizasolidarity.Admin'}</th>
									<th>{l s='Quoted price' d='Modules.Twizasolidarity.Admin'}</th>
									<th>{l s='Supply mode' d='Modules.Twizasolidarity.Admin'}</th>
									<th>{l s='Preparation' d='Modules.Twizasolidarity.Admin'}</th>
									<th>{l s='Selection reason' d='Modules.Twizasolidarity.Admin'}</th>
									<th>{l s='Line status' d='Modules.Twizasolidarity.Admin'}</th>
								</tr></thead>
								<tbody>
									{foreach from=$r.items item=i}
										<tr>
											<td>{$i.id_product|intval}{if $i.id_product_attribute} / {$i.id_product_attribute|intval}{/if}</td>
											<td>{$i.requested_quantity|intval}</td>
											<td>{if $i.approved_quantity !== null}{$i.approved_quantity|intval}{else}&mdash;{/if}</td>
											<td>{if $i.cooperative_code}<code>{$i.cooperative_code|escape:'html':'UTF-8'}</code>{else}&mdash;{/if}</td>
											<td>{if $i.offer_code}<code>{$i.offer_code|escape:'html':'UTF-8'}</code>{else}&mdash;{/if}</td>
											<td>
												{if $i.quoted_purchase_price !== null}
													{$i.quoted_purchase_price_display|escape:'html':'UTF-8'} {$i.quoted_currency_iso|escape:'html':'UTF-8'}
													<br /><small>{l s='frozen at approval' d='Modules.Twizasolidarity.Admin'}</small>
												{else}&mdash;{/if}
											</td>
											<td>{if $i.quoted_supply_mode}{$ts_supply_mode_labels[$i.quoted_supply_mode]|default:$i.quoted_supply_mode|escape:'html':'UTF-8'}{else}&mdash;{/if}</td>
											<td>
												{if $i.quoted_preparation_days_max !== null}
													{$i.quoted_preparation_days_min|intval}&ndash;{$i.quoted_preparation_days_max|intval} {l s='days' d='Modules.Twizasolidarity.Admin'}
												{else}&mdash;{/if}
											</td>
											<td><small>{if $i.selection_reason}{$i.selection_reason|escape:'html':'UTF-8'}{else}&mdash;{/if}</small></td>
											<td>{$i.item_status|escape:'html':'UTF-8'}</td>
										</tr>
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
		<i class="icon-info"></i> {l s='How a need and a supplier are decided' d='Modules.Twizasolidarity.Admin'}
	</div>
	<details class="ts-details ts-policy-notes">
		<summary>{l s='The technical rule behind this screen (English)' d='Modules.Twizasolidarity.Admin'}</summary>
	<table class="table">
		<tbody>
			{foreach from=$ts_policy_describe key=k item=v}
				<tr><th style="width:22%">{$k|escape:'html':'UTF-8'}</th><td>{$v|escape:'html':'UTF-8'}</td></tr>
			{/foreach}
			{foreach from=$ts_selection_describe key=k item=v}
				<tr><th>{$k|escape:'html':'UTF-8'}</th><td>{$v|escape:'html':'UTF-8'}</td></tr>
			{/foreach}
		</tbody>
	</table>
	</details>
</div>

</div>
