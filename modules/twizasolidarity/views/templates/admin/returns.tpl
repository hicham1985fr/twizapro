{*
 * TWIZA Solidarity — Back Office: cancellations, returns and credits.
 *
 * There is NO control here that edits a sale_out, edits a settlement line,
 * changes a purchase price, deletes financial history, or refunds anybody.
 * Original records are rendered as TEXT, beside the records that explain what
 * happened afterwards.
 *
 * Every action is a POST form with a fixed action value and the admin token.
 *}

{* The module's wrapper, so this screen is styled by the same sheet as
   the other seven — and so `<code>` renders LTR inside an RTL page. *}
<div class="ts-admin ts-returns">
<div class="panel">
	<div class="panel-heading">
		<i class="icon-reply"></i> {l s='Cancellations and returns' d='Modules.Twizasolidarity.Admin'}
	</div>
	<div class="alert alert-info">
		<strong>{l s='A reversal never erases the original event.' d='Modules.Twizasolidarity.Admin'}</strong>
		{$ts_immutability_notice|escape:'html':'UTF-8'}
	</div>
	<div class="alert alert-warning">
		<strong>{l s='No refund is executed here.' d='Modules.Twizasolidarity.Admin'}</strong>
		{$ts_refund_notice|escape:'html':'UTF-8'}
	</div>
	<p>
		<span class="badge">{$ts_counts.cases|intval}</span> {l s='cases' d='Modules.Twizasolidarity.Admin'}
		&nbsp;<span class="badge">{$ts_counts.authorizations|intval}</span> {l s='authorizations' d='Modules.Twizasolidarity.Admin'}
		&nbsp;<span class="badge">{$ts_counts.returns|intval}</span> {l s='returns' d='Modules.Twizasolidarity.Admin'}
		&nbsp;<span class="badge">{$ts_counts.reversals|intval}</span> {l s='credits' d='Modules.Twizasolidarity.Admin'}
		&nbsp;<code>{$ts_policy_describe.version|escape:'html':'UTF-8'}</code>
	</p>
	{if !$ts_can_edit}
		<p class="alert alert-info">
			{l s='You can read cancellations and returns but not change them.' d='Modules.Twizasolidarity.Admin'}
		</p>
	{/if}
</div>

{if $ts_reconciliation|@count > 0}
	<div class="panel">
		<div class="panel-heading">
			<i class="icon-warning"></i> {l s='Reconciliation findings' d='Modules.Twizasolidarity.Admin'}
			<span class="badge">{$ts_reconciliation|@count}</span>
		</div>
		<div class="alert alert-warning">
			{l s='Reported, never decided. Nothing here posts a movement, approves a credit, executes a refund, alters an order, or decides how many units came back. Where a repair is offered it only recomputes a derived status.' d='Modules.Twizasolidarity.Admin'}
		</div>
		<table class="table">
			<thead><tr>
				<th>{l s='Finding' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Severity' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Entity' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Expected' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Actual' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Explanation' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Safe repair' d='Modules.Twizasolidarity.Admin'}</th>
			</tr></thead>
			<tbody>
				{foreach from=$ts_reconciliation item=finding}
					<tr>
						<td><code>{$finding.issue_code|escape:'html':'UTF-8'}</code></td>
						<td>
							{if $finding.severity == 'error'}
								<span class="badge badge-danger">{l s='Error' d='Modules.Twizasolidarity.Admin'}</span>
							{else}
								<span class="badge badge-warning">{l s='Warning' d='Modules.Twizasolidarity.Admin'}</span>
							{/if}
						</td>
						<td>{$finding.entity_type|escape:'html':'UTF-8'} #{$finding.entity_id|intval}</td>
						<td>{$finding.expected|escape:'html':'UTF-8'}</td>
						<td>{$finding.actual|escape:'html':'UTF-8'}</td>
						<td>{$finding.explanation|escape:'html':'UTF-8'}</td>
						<td>
							{if $finding.safe_action_available && $ts_can_edit}
								<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}">
									<input type="hidden" name="ts_action" value="reconcile" />
									<input type="hidden" name="ts_safe_action" value="{$finding.safe_action|escape:'html':'UTF-8'}" />
									<input type="hidden" name="ts_id" value="{$finding.entity_id|intval}" />
									<button type="submit" name="submitTsReturnAction" class="btn btn-default btn-sm">
										{l s='Recompute derived status' d='Modules.Twizasolidarity.Admin'}
									</button>
								</form>
							{else}
								<span class="text-muted">{l s='An operator must decide' d='Modules.Twizasolidarity.Admin'}</span>
							{/if}
						</td>
					</tr>
				{/foreach}
			</tbody>
		</table>
	</div>
{/if}

<div class="panel">
	<div class="panel-heading">
		<i class="icon-ban"></i> {l s='Cancellation cases' d='Modules.Twizasolidarity.Admin'}
	</div>

	{if $ts_can_edit}
		<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" class="form-inline">
			<input type="hidden" name="ts_action" value="open_case" />
			<input type="text" name="ts_order" class="form-control" required="required"
			       placeholder="{l s='Order id' d='Modules.Twizasolidarity.Admin'}" />
			<select name="ts_type" class="form-control">
				{foreach from=$ts_cancellation_types key=code item=label}
					<option value="{$code|escape:'html':'UTF-8'}">{$label|escape:'html':'UTF-8'}</option>
				{/foreach}
			</select>
			<input type="text" name="ts_fulfillment" class="form-control"
			       placeholder="{l s='Fulfillment id' d='Modules.Twizasolidarity.Admin'}" />
			<input type="text" name="ts_reason_code" class="form-control" required="required"
			       placeholder="{l s='Reason code' d='Modules.Twizasolidarity.Admin'}" />
			<button type="submit" name="submitTsReturnAction" class="btn btn-primary">
				{l s='Open case' d='Modules.Twizasolidarity.Admin'}
			</button>
			<p class="help-block">
				{l s='Opening a case moves no stock and no money. It records that somebody asked.' d='Modules.Twizasolidarity.Admin'}
			</p>
		</form>
	{/if}

	{if $ts_cases|@count == 0}
		<p class="alert alert-info">{l s='No cancellation case yet.' d='Modules.Twizasolidarity.Admin'}</p>
	{else}
		<table class="table">
			<thead><tr>
				<th>{l s='Code' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Order' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Context' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Reservation' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Fulfillment' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Type' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Reason' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Approved by' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Physical effect' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Financial effect' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Actions' d='Modules.Twizasolidarity.Admin'}</th>
			</tr></thead>
			<tbody>
				{foreach from=$ts_cases item=case}
					<tr>
						<td><code>{$case.code|escape:'html':'UTF-8'}</code></td>
						<td>#{$case.id_order|intval}</td>
						<td>{if $case.id_ts_order_context}#{$case.id_ts_order_context|intval}{else}&mdash;{/if}</td>
						<td>{if $case.id_ts_stock_reservation}#{$case.id_ts_stock_reservation|intval}{else}&mdash;{/if}</td>
						<td>{if $case.id_ts_order_fulfillment}#{$case.id_ts_order_fulfillment|intval}{else}&mdash;{/if}</td>
						<td>
							{if isset($ts_cancellation_types[$case.cancellation_type])}
								{$ts_cancellation_types[$case.cancellation_type]|escape:'html':'UTF-8'}
							{else}
								{$case.cancellation_type|escape:'html':'UTF-8'}
							{/if}
						</td>
						<td><code>{$case.reason_code|escape:'html':'UTF-8'}</code></td>
						<td>
							{if isset($ts_case_statuses[$case.case_status])}
								{$ts_case_statuses[$case.case_status]|escape:'html':'UTF-8'}
							{else}
								{$case.case_status|escape:'html':'UTF-8'}
							{/if}
							{if $case.has_payload}
								<br /><code>{$case.payload_short|escape:'html':'UTF-8'}</code>
							{/if}
						</td>
						<td>
							{if $case.approved_by_employee}
								#{$case.approved_by_employee|intval}
							{else}
								<span class="text-muted">{l s='not approved yet' d='Modules.Twizasolidarity.Admin'}</span>
							{/if}
						</td>
						<td><small>{$case.physical_effect|escape:'html':'UTF-8'}</small></td>
						<td><small>{$case.financial_effect|escape:'html':'UTF-8'}</small></td>
						<td>
							{if $ts_can_edit}
								{if $case.can_review}
									<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" class="form-inline">
										<input type="hidden" name="ts_action" value="submit_review" />
										<input type="hidden" name="ts_id" value="{$case.id_ts_cancellation_case|intval}" />
										<button type="submit" name="submitTsReturnAction" class="btn btn-default btn-sm">
											{l s='Send for review' d='Modules.Twizasolidarity.Admin'}
										</button>
									</form>
								{/if}
								{if $case.can_approve}
									<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" class="form-inline">
										<input type="hidden" name="ts_action" value="approve_case" />
										<input type="hidden" name="ts_id" value="{$case.id_ts_cancellation_case|intval}" />
										<button type="submit" name="submitTsReturnAction" class="btn btn-primary btn-sm">
											{l s='Approve' d='Modules.Twizasolidarity.Admin'}
										</button>
									</form>
								{/if}
								{if $case.can_reject}
									<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" class="form-inline">
										<input type="hidden" name="ts_action" value="reject_case" />
										<input type="hidden" name="ts_id" value="{$case.id_ts_cancellation_case|intval}" />
										<input type="text" name="ts_reason" class="form-control" required="required"
										       placeholder="{l s='Reason' d='Modules.Twizasolidarity.Admin'}" />
										<button type="submit" name="submitTsReturnAction" class="btn btn-default btn-sm">
											{l s='Reject' d='Modules.Twizasolidarity.Admin'}
										</button>
									</form>
								{/if}
								{if $case.can_execute}
									<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" class="form-inline">
										<input type="hidden" name="ts_action" value="execute_pre_consumption" />
										<input type="hidden" name="ts_id" value="{$case.id_ts_cancellation_case|intval}" />
										<button type="submit" name="submitTsReturnAction" class="btn btn-default btn-sm">
											{l s='Release without movement' d='Modules.Twizasolidarity.Admin'}
										</button>
									</form>
								{/if}
								{if $case.can_authorize}
									<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" class="form-inline">
										<input type="hidden" name="ts_action" value="authorize_return" />
										<input type="hidden" name="ts_id" value="{$case.id_ts_cancellation_case|intval}" />
										<input type="text" name="ts_item" class="form-control" required="required"
										       placeholder="{l s='Fulfillment line id' d='Modules.Twizasolidarity.Admin'}" />
										<input type="text" name="ts_quantity" class="form-control" required="required"
										       placeholder="{l s='Quantity' d='Modules.Twizasolidarity.Admin'}" />
										<button type="submit" name="submitTsReturnAction" class="btn btn-default btn-sm">
											{l s='Authorize a return' d='Modules.Twizasolidarity.Admin'}
										</button>
									</form>
								{/if}
								{if $case.is_post_consumption}
									<small class="text-muted">
										{l s='Goods already left. They come back through a return, or not at all.' d='Modules.Twizasolidarity.Admin'}
									</small>
								{/if}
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
		<i class="icon-inbox"></i> {l s='Customer returns' d='Modules.Twizasolidarity.Admin'}
	</div>
	<div class="alert alert-info">
		{$ts_inspection_notice|escape:'html':'UTF-8'}
	</div>

	{if $ts_returns|@count == 0}
		<p class="alert alert-info">{l s='No customer return yet.' d='Modules.Twizasolidarity.Admin'}</p>
	{else}
		<table class="table">
			<thead><tr>
				<th>{l s='Code' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Authorization' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Order' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Fulfillment' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Sales point' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Authorized' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Returned' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Lines' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Received by' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Actions' d='Modules.Twizasolidarity.Admin'}</th>
			</tr></thead>
			<tbody>
				{foreach from=$ts_returns item=return}
					<tr>
						<td><code>{$return.code|escape:'html':'UTF-8'}</code></td>
						<td>{$return.authorization_code|escape:'html':'UTF-8'}</td>
						<td>#{$return.id_order|intval}</td>
						<td>#{$return.id_ts_order_fulfillment|intval}</td>
						<td>{$return.sales_point_code|escape:'html':'UTF-8'}</td>
						<td>{$return.authorized_quantity|intval}</td>
						<td>{$return.returned_quantity|intval}</td>
						<td>{$return.item_count|intval}</td>
						<td>
							{if isset($ts_return_statuses[$return.return_status])}
								{$ts_return_statuses[$return.return_status]|escape:'html':'UTF-8'}
							{else}
								{$return.return_status|escape:'html':'UTF-8'}
							{/if}
						</td>
						<td>{if $return.received_by_employee}#{$return.received_by_employee|intval}{else}&mdash;{/if}</td>
						<td>
							<a class="btn btn-default btn-sm"
							   href="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}&amp;ts_return={$return.id_ts_customer_return|intval}">
								{l s='Open' d='Modules.Twizasolidarity.Admin'}
							</a>
							{if $ts_can_edit && $return.can_commit}
								<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" class="form-inline">
									<input type="hidden" name="ts_action" value="commit_return" />
									<input type="hidden" name="ts_id" value="{$return.id_ts_customer_return|intval}" />
									<button type="submit" name="submitTsReturnAction" class="btn btn-primary btn-sm">
										{l s='Commit to stock' d='Modules.Twizasolidarity.Admin'}
									</button>
								</form>
							{/if}
						</td>
					</tr>
				{/foreach}
			</tbody>
		</table>
	{/if}
</div>

{if $ts_detail}
	<div class="panel">
		<div class="panel-heading">
			<i class="icon-list"></i> {l s='Return detail' d='Modules.Twizasolidarity.Admin'}
			<code>{$ts_detail.return.code|escape:'html':'UTF-8'}</code>
		</div>
		<div class="alert alert-info">
			{l s='Read-only. The original allocation, batch and price below are what the goods left on. Nothing here changes them.' d='Modules.Twizasolidarity.Admin'}
		</div>

		<table class="table">
			<thead><tr>
				<th>{l s='Line' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Allocation' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Batch' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Product' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Left' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Returned' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Unit purchase price' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Accepted' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Quarantined' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Damaged' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Refused' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Balance' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Inspection' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Movements' d='Modules.Twizasolidarity.Admin'}</th>
			</tr></thead>
			<tbody>
				{foreach from=$ts_detail.lines item=line}
					<tr>
						<td>#{$line.id_ts_customer_return_item|intval}</td>
						<td>#{$line.id_ts_fulfillment_allocation|intval}</td>
						<td>
							{if $line.allocation}
								{$line.allocation.batch_code|escape:'html':'UTF-8'}
							{else}
								&mdash;
							{/if}
						</td>
						<td>
							{if $line.allocation}
								#{$line.allocation.id_product_snapshot|intval}
								{if $line.allocation.id_product_attribute_snapshot}
									/ {$line.allocation.id_product_attribute_snapshot|intval}
								{/if}
							{/if}
						</td>
						<td>{$line.consumed_quantity|intval}</td>
						<td><strong>{$line.returned_quantity|intval}</strong></td>
						<td>{$line.unit_display|escape:'html':'UTF-8'} {$ts_currency|escape:'html':'UTF-8'}</td>
						<td>{$line.accepted_quantity|intval}</td>
						<td>{$line.quarantined_quantity|intval}</td>
						<td>{$line.damaged_quantity|intval}</td>
						<td>{$line.rejected_quantity|intval}</td>
						<td>
							{if $line.dispositions_balance}
								<span class="badge badge-success">{l s='balances' d='Modules.Twizasolidarity.Admin'}</span>
							{else}
								<span class="badge badge-danger">
									{$line.disposition_sum|intval} &ne; {$line.returned_quantity|intval}
								</span>
							{/if}
						</td>
						<td>
							{if $line.is_inspected}
								{if isset($ts_decisions[$line.inspection.decision])}
									{$ts_decisions[$line.inspection.decision]|escape:'html':'UTF-8'}
								{else}
									{$line.inspection.decision|escape:'html':'UTF-8'}
								{/if}
								{foreach from=$line.findings item=finding}
									<br /><small>{$ts_finding_codes[$finding.finding_code]|default:$finding.finding_code|escape:'html':'UTF-8'}</small>
								{/foreach}
							{else}
								<span class="text-muted">{l s='not inspected' d='Modules.Twizasolidarity.Admin'}</span>
							{/if}
						</td>
						<td>
							{foreach from=$line.movements item=movement}
								<small>
									#{$movement.id_ts_stock_movement|intval}
									{$movement.movement_type|escape:'html':'UTF-8'}
									+{$movement.quantity_delta|intval}
								</small><br />
							{foreachelse}
								<span class="text-muted">{l s='none yet' d='Modules.Twizasolidarity.Admin'}</span>
							{/foreach}
						</td>
					</tr>
				{/foreach}
			</tbody>
		</table>

		{if $ts_can_edit && $ts_detail.return.can_inspect}
			<h4>{l s='Inspect a line' d='Modules.Twizasolidarity.Admin'}</h4>
			<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" class="form-inline">
				<input type="hidden" name="ts_action" value="inspect" />
				<input type="text" name="ts_id" class="form-control" required="required"
				       placeholder="{l s='Return line id' d='Modules.Twizasolidarity.Admin'}" />
				<select name="ts_decision" class="form-control">
					{foreach from=$ts_decisions key=code item=label}
						<option value="{$code|escape:'html':'UTF-8'}">{$label|escape:'html':'UTF-8'}</option>
					{/foreach}
				</select>
				<input type="text" name="ts_accepted" class="form-control"
				       placeholder="{l s='Accepted' d='Modules.Twizasolidarity.Admin'}" />
				<input type="text" name="ts_location_accepted" class="form-control"
				       placeholder="{l s='Accepted location id' d='Modules.Twizasolidarity.Admin'}" />
				<input type="text" name="ts_quarantined" class="form-control"
				       placeholder="{l s='Quarantined' d='Modules.Twizasolidarity.Admin'}" />
				<input type="text" name="ts_location_quarantine" class="form-control"
				       placeholder="{l s='Quarantine location id' d='Modules.Twizasolidarity.Admin'}" />
				<input type="text" name="ts_damaged" class="form-control"
				       placeholder="{l s='Damaged' d='Modules.Twizasolidarity.Admin'}" />
				<input type="text" name="ts_location_damaged" class="form-control"
				       placeholder="{l s='Damaged location id' d='Modules.Twizasolidarity.Admin'}" />
				<input type="text" name="ts_rejected" class="form-control"
				       placeholder="{l s='Refused' d='Modules.Twizasolidarity.Admin'}" />
				<select name="ts_findings[]" class="form-control" multiple="multiple">
					{foreach from=$ts_finding_codes key=code item=label}
						<option value="{$code|escape:'html':'UTF-8'}">{$label|escape:'html':'UTF-8'}</option>
					{/foreach}
				</select>
				<button type="submit" name="submitTsReturnAction" class="btn btn-default">
					{l s='Record the inspection' d='Modules.Twizasolidarity.Admin'}
				</button>
				<p class="help-block">
					{l s='Accepted plus quarantined plus damaged plus refused must equal what came back. A critical finding blocks putting units back on sale.' d='Modules.Twizasolidarity.Admin'}
				</p>
			</form>
		{/if}
	</div>
{/if}

<div class="panel">
	<div class="panel-heading">
		<i class="icon-undo"></i> {l s='Financial credits' d='Modules.Twizasolidarity.Admin'}
	</div>
	<div class="alert alert-warning">
		<strong>{l s='A credit is a record, not a payment.' d='Modules.Twizasolidarity.Admin'}</strong>
		{$ts_refund_notice|escape:'html':'UTF-8'}
	</div>

	{if $ts_reversals|@count == 0}
		<p class="alert alert-info">{l s='No credit yet.' d='Modules.Twizasolidarity.Admin'}</p>
	{else}
		<table class="table">
			<thead><tr>
				<th>{l s='Code' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Original line' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Original quantity' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Original price' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Credited quantity' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Credited price' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Credit amount' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Source' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Type' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Approved by' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Settled on' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Actions' d='Modules.Twizasolidarity.Admin'}</th>
			</tr></thead>
			<tbody>
				{foreach from=$ts_reversals item=reversal}
					<tr>
						<td><code>{$reversal.code|escape:'html':'UTF-8'}</code></td>
						<td>
							#{$reversal.id_ts_settlement_line|intval}
							{if $reversal.statement_code}
								<br /><small>{$reversal.statement_code|escape:'html':'UTF-8'}</small>
								{if $reversal.statement_is_paid}
									<span class="badge badge-success">{l s='paid' d='Modules.Twizasolidarity.Admin'}</span>
								{/if}
							{/if}
						</td>
						<td>{$reversal.line_quantity|intval}</td>
						<td>{$reversal.line_unit_display|escape:'html':'UTF-8'}</td>
						<td>{$reversal.quantity|intval}</td>
						<td>
							{$reversal.unit_display|escape:'html':'UTF-8'}
							{if $reversal.price_matches_line}
								<span class="badge badge-success" title="{l s='Priced from the original line.' d='Modules.Twizasolidarity.Admin'}">=</span>
							{else}
								<span class="badge badge-danger" title="{l s='This is not the original line price.' d='Modules.Twizasolidarity.Admin'}">!</span>
							{/if}
						</td>
						<td><strong>{$reversal.amount_display|escape:'html':'UTF-8'} {$reversal.currency_iso|escape:'html':'UTF-8'}</strong></td>
						<td>
							{if $reversal.return_code}{$reversal.return_code|escape:'html':'UTF-8'}<br />{/if}
							{if $reversal.case_code}<small>{$reversal.case_code|escape:'html':'UTF-8'}</small>{/if}
							{if $reversal.id_ts_stock_movement_return}
								<br /><small>{l s='movement' d='Modules.Twizasolidarity.Admin'}
								#{$reversal.id_ts_stock_movement_return|intval}</small>
							{/if}
						</td>
						<td>
							{if isset($ts_reversal_types[$reversal.reversal_type])}
								{$ts_reversal_types[$reversal.reversal_type]|escape:'html':'UTF-8'}
							{else}
								{$reversal.reversal_type|escape:'html':'UTF-8'}
							{/if}
						</td>
						<td>
							{if isset($ts_reversal_statuses[$reversal.reversal_status])}
								{$ts_reversal_statuses[$reversal.reversal_status]|escape:'html':'UTF-8'}
							{else}
								{$reversal.reversal_status|escape:'html':'UTF-8'}
							{/if}
						</td>
						<td>{if $reversal.approved_by_employee}#{$reversal.approved_by_employee|intval}{else}&mdash;{/if}</td>
						<td>
							{if $reversal.id_ts_settlement_statement_credit}
								#{$reversal.id_ts_settlement_statement_credit|intval}
							{else}
								<span class="text-muted">{l s='not directed yet' d='Modules.Twizasolidarity.Admin'}</span>
							{/if}
						</td>
						<td>
							{if $ts_can_edit}
								{if $reversal.can_approve}
									<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" class="form-inline">
										<input type="hidden" name="ts_action" value="approve_reversal" />
										<input type="hidden" name="ts_id" value="{$reversal.id_ts_settlement_reversal|intval}" />
										<button type="submit" name="submitTsReturnAction" class="btn btn-primary btn-sm">
											{l s='Approve credit' d='Modules.Twizasolidarity.Admin'}
										</button>
									</form>
								{/if}
								{if $reversal.can_direct}
									<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" class="form-inline">
										<input type="hidden" name="ts_action" value="direct_reversal" />
										<input type="hidden" name="ts_id" value="{$reversal.id_ts_settlement_reversal|intval}" />
										<input type="text" name="ts_statement" class="form-control" required="required"
										       placeholder="{l s='Statement id' d='Modules.Twizasolidarity.Admin'}" />
										<button type="submit" name="submitTsReturnAction" class="btn btn-default btn-sm">
											{l s='Settle on a statement' d='Modules.Twizasolidarity.Admin'}
										</button>
									</form>
									<small class="text-muted">
										{l s='Never the statement it reverses. A paid statement is not reduced.' d='Modules.Twizasolidarity.Admin'}
									</small>
								{/if}
							{/if}
						</td>
					</tr>
				{/foreach}
			</tbody>
		</table>
	{/if}

	{if $ts_can_edit}
		<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" class="form-inline">
			<input type="hidden" name="ts_action" value="create_reversal" />
			<input type="text" name="ts_id" class="form-control" required="required"
			       placeholder="{l s='Settlement line id' d='Modules.Twizasolidarity.Admin'}" />
			<select name="ts_reversal_type" class="form-control">
				{foreach from=$ts_reversal_types key=code item=label}
					<option value="{$code|escape:'html':'UTF-8'}">{$label|escape:'html':'UTF-8'}</option>
				{/foreach}
			</select>
			<input type="text" name="ts_quantity" class="form-control" required="required"
			       placeholder="{l s='Quantity' d='Modules.Twizasolidarity.Admin'}" />
			<input type="text" name="ts_case" class="form-control" required="required"
			       placeholder="{l s='Case id' d='Modules.Twizasolidarity.Admin'}" />
			<input type="text" name="ts_movement" class="form-control"
			       placeholder="{l s='Return movement id' d='Modules.Twizasolidarity.Admin'}" />
			<input type="text" name="ts_customer_return" class="form-control"
			       placeholder="{l s='Return id' d='Modules.Twizasolidarity.Admin'}" />
			<input type="text" name="ts_reason_code" class="form-control" required="required"
			       placeholder="{l s='Reason code' d='Modules.Twizasolidarity.Admin'}" />
			<button type="submit" name="submitTsReturnAction" class="btn btn-default">
				{l s='Create a credit' d='Modules.Twizasolidarity.Admin'}
			</button>
			<p class="help-block">
				{l s='The amount is computed from the original line price. There is no field for it, because it is not somebody typing a number.' d='Modules.Twizasolidarity.Admin'}
			</p>
		</form>
	{/if}
</div>

</div>
