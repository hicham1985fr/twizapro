{*
 * TWIZA Solidarity — Back Office: cooperative settlements.
 *
 * There is NO editable price and NO editable quantity anywhere on this screen,
 * in any state. Amounts are rendered as text. Corrections are adjustments,
 * which are signed and attributed, never overwrites of the original figure.
 *
 * Every action is a POST form with a fixed action value. Nothing here
 * transfers money; the banner at the top says so, and the payment panel says
 * so again beside the button.
 *}

{* The module's wrapper, so this screen is styled by the same sheet as
   the other seven — and so `<code>` renders LTR inside an RTL page. *}
<div class="ts-admin ts-settlements">
<div class="panel">
	<div class="panel-heading">
		<i class="icon-money"></i> {l s='Cooperative settlements' d='Modules.Twizasolidarity.Admin'}
	</div>
	<div class="alert alert-warning">
		<strong>{l s='Recording a payment is not paying.' d='Modules.Twizasolidarity.Admin'}</strong>
		{$ts_recording_notice|escape:'html':'UTF-8'}
	</div>
	<div class="alert alert-info">
		{$ts_immutability_notice|escape:'html':'UTF-8'}
	</div>
	<p>
		<span class="badge">{$ts_counts.periods|intval}</span> {l s='periods' d='Modules.Twizasolidarity.Admin'}
		&nbsp;<span class="badge">{$ts_counts.statements|intval}</span> {l s='statements' d='Modules.Twizasolidarity.Admin'}
		&nbsp;<span class="badge">{$ts_counts.lines|intval}</span> {l s='settled movements' d='Modules.Twizasolidarity.Admin'}
		&nbsp;<code>{$ts_policy_describe.version|escape:'html':'UTF-8'}</code>
		<code>{$ts_currency|escape:'html':'UTF-8'}</code>
	</p>
	{if !$ts_can_edit}
		<p class="alert alert-info">
			{l s='You can read settlements but not change them.' d='Modules.Twizasolidarity.Admin'}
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
			{l s='Reported, never decided. Nothing here creates a payment, approves a statement, changes a price or a quantity, or deletes a line. Where a repair is offered it only recomputes a derived value from rows that already exist.' d='Modules.Twizasolidarity.Admin'}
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
									<button type="submit" name="submitTsSettlementAction" class="btn btn-default btn-sm">
										{l s='Recompute derived value' d='Modules.Twizasolidarity.Admin'}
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
		<i class="icon-calendar"></i> {l s='Settlement periods' d='Modules.Twizasolidarity.Admin'}
	</div>

	{if $ts_can_edit}
		<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" class="form-inline">
			<input type="hidden" name="ts_action" value="open_period" />
			<label>{l s='From' d='Modules.Twizasolidarity.Admin'}</label>
			<input type="text" name="ts_start" class="form-control" placeholder="YYYY-MM-DD 00:00:00" />
			<label>{l s='Until (excluded)' d='Modules.Twizasolidarity.Admin'}</label>
			<input type="text" name="ts_end" class="form-control" placeholder="YYYY-MM-DD 00:00:00" />
			<button type="submit" name="submitTsSettlementAction" class="btn btn-primary">
				{l s='Open period' d='Modules.Twizasolidarity.Admin'}
			</button>
			<button type="submit" name="submitTsSettlementAction" class="btn btn-default"
			        onclick="this.form.ts_action.value='draft_period';">
				{l s='Create draft period' d='Modules.Twizasolidarity.Admin'}
			</button>
			<p class="help-block">
				{l s='The end is excluded: a sale at midnight belongs to exactly one period and never to both.' d='Modules.Twizasolidarity.Admin'}
			</p>
		</form>
	{/if}

	{if $ts_periods|@count == 0}
		<p class="alert alert-info">{l s='No settlement period yet.' d='Modules.Twizasolidarity.Admin'}</p>
	{else}
		<table class="table">
			<thead><tr>
				<th>{l s='Code' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Window' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Policy version' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Eligible movements' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Unsettled movements' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Cooperatives' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Statements' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Gross' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Net' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Opened' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Closed' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Actions' d='Modules.Twizasolidarity.Admin'}</th>
			</tr></thead>
			<tbody>
				{foreach from=$ts_periods item=period}
					<tr>
						<td><code>{$period.code|escape:'html':'UTF-8'}</code></td>
						<td>
							{$period.period_start|escape:'html':'UTF-8'}
							&rarr; {$period.period_end|escape:'html':'UTF-8'}
						</td>
						<td>
							{if isset($ts_period_statuses[$period.period_status])}
								{$ts_period_statuses[$period.period_status]|escape:'html':'UTF-8'}
							{else}
								{$period.period_status|escape:'html':'UTF-8'}
							{/if}
						</td>
						<td><code>{$period.policy_version|escape:'html':'UTF-8'}</code></td>
						<td>{$period.eligible_movements|intval}</td>
						<td>
							{$period.unsettled_movements|intval}
							{if $period.unsettled_movements > 0 && $period.is_final}
								<span class="badge badge-warning"
								      title="{l s='These happened inside a period that is already closed. They are not appended; they wait for the next open period.' d='Modules.Twizasolidarity.Admin'}">
									{l s='late' d='Modules.Twizasolidarity.Admin'}
								</span>
							{/if}
						</td>
						<td>{$period.cooperative_count|intval}</td>
						<td>{$period.statement_count|intval}</td>
						<td>{$period.gross_display|escape:'html':'UTF-8'} {$ts_currency|escape:'html':'UTF-8'}</td>
						<td>{$period.net_display|escape:'html':'UTF-8'} {$ts_currency|escape:'html':'UTF-8'}</td>
						<td>
							{if $period.period_status == 'draft'}
								&mdash;
							{else}
								{$period.opened_at|escape:'html':'UTF-8'}
							{/if}
						</td>
						<td>{$period.closed_at|escape:'html':'UTF-8'}</td>
						<td>
							<a class="btn btn-default btn-sm"
							   href="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}&amp;ts_period={$period.id_ts_settlement_period|intval}">
								{l s='View statements' d='Modules.Twizasolidarity.Admin'}
							</a>
							{if $ts_can_edit}
								{if $period.can_open}
									<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" class="form-inline">
										<input type="hidden" name="ts_action" value="open" />
										<input type="hidden" name="ts_id" value="{$period.id_ts_settlement_period|intval}" />
										<button type="submit" name="submitTsSettlementAction" class="btn btn-default btn-sm">
											{l s='Open' d='Modules.Twizasolidarity.Admin'}
										</button>
									</form>
								{/if}
								{if $period.can_calculate}
									<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" class="form-inline">
										<input type="hidden" name="ts_action" value="calculate" />
										<input type="hidden" name="ts_id" value="{$period.id_ts_settlement_period|intval}" />
										<button type="submit" name="submitTsSettlementAction" class="btn btn-default btn-sm">
											{l s='Calculate' d='Modules.Twizasolidarity.Admin'}
										</button>
									</form>
								{/if}
								{if $period.can_review}
									<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" class="form-inline">
										<input type="hidden" name="ts_action" value="ready_for_review" />
										<input type="hidden" name="ts_id" value="{$period.id_ts_settlement_period|intval}" />
										<button type="submit" name="submitTsSettlementAction" class="btn btn-default btn-sm">
											{l s='Submit for review' d='Modules.Twizasolidarity.Admin'}
										</button>
									</form>
								{/if}
								{if $period.can_approve}
									<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" class="form-inline">
										<input type="hidden" name="ts_action" value="approve_period" />
										<input type="hidden" name="ts_id" value="{$period.id_ts_settlement_period|intval}" />
										<button type="submit" name="submitTsSettlementAction" class="btn btn-primary btn-sm">
											{l s='Approve period' d='Modules.Twizasolidarity.Admin'}
										</button>
									</form>
								{/if}
								{if $period.can_lock}
									<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" class="form-inline">
										<input type="hidden" name="ts_action" value="lock_period" />
										<input type="hidden" name="ts_id" value="{$period.id_ts_settlement_period|intval}" />
										<button type="submit" name="submitTsSettlementAction" class="btn btn-default btn-sm">
											{l s='Lock' d='Modules.Twizasolidarity.Admin'}
										</button>
									</form>
								{/if}
								{if $period.can_cancel}
									<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" class="form-inline">
										<input type="hidden" name="ts_action" value="cancel_period" />
										<input type="hidden" name="ts_id" value="{$period.id_ts_settlement_period|intval}" />
										<input type="text" name="ts_reason" class="form-control" required="required"
										       placeholder="{l s='Reason' d='Modules.Twizasolidarity.Admin'}" />
										<button type="submit" name="submitTsSettlementAction" class="btn btn-default btn-sm">
											{l s='Cancel empty period' d='Modules.Twizasolidarity.Admin'}
										</button>
									</form>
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
		<i class="icon-file-text"></i> {l s='Statements' d='Modules.Twizasolidarity.Admin'}
		{if $ts_filter_period > 0}
			<span class="badge">{l s='filtered by period' d='Modules.Twizasolidarity.Admin'}</span>
			<a href="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}">
				{l s='Show all' d='Modules.Twizasolidarity.Admin'}
			</a>
		{/if}
	</div>

	{if $ts_statements|@count == 0}
		<p class="alert alert-info">{l s='No statement yet.' d='Modules.Twizasolidarity.Admin'}</p>
	{else}
		<table class="table">
			<thead><tr>
				<th>{l s='Code' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Cooperative' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Period' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Currency' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Quantity' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Lines' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Gross' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Adjustments' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Net' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Recorded as paid' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Remaining payable' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Payment status' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Payload hash' d='Modules.Twizasolidarity.Admin'}</th>
				<th>{l s='Actions' d='Modules.Twizasolidarity.Admin'}</th>
			</tr></thead>
			<tbody>
				{foreach from=$ts_statements item=statement}
					<tr>
						<td><code>{$statement.code|escape:'html':'UTF-8'}</code></td>
						<td>
							{if $statement.cooperative_code}
								{$statement.cooperative_code|escape:'html':'UTF-8'}
							{else}
								#{$statement.id_ts_cooperative_snapshot|intval}
							{/if}
						</td>
						<td>{$statement.period_code|escape:'html':'UTF-8'}</td>
						<td>
							{if isset($ts_statement_statuses[$statement.statement_status])}
								{$ts_statement_statuses[$statement.statement_status]|escape:'html':'UTF-8'}
							{else}
								{$statement.statement_status|escape:'html':'UTF-8'}
							{/if}
						</td>
						<td>{$statement.currency_iso|escape:'html':'UTF-8'}</td>
						<td>{$statement.total_quantity|intval}</td>
						<td>{$statement.line_count|intval}</td>
						<td>{$statement.gross_display|escape:'html':'UTF-8'}</td>
						<td>
							{$statement.adjustment_display|escape:'html':'UTF-8'}
							{if $statement.adjustment_count > 0}
								<span class="badge">{$statement.adjustment_count|intval}</span>
							{/if}
						</td>
						<td><strong>{$statement.net_display|escape:'html':'UTF-8'}</strong></td>
						<td>{$statement.paid_display|escape:'html':'UTF-8'}</td>
						<td>{$statement.remaining_display|escape:'html':'UTF-8'}</td>
						<td>
							{if isset($ts_payment_statuses[$statement.payment_status])}
								{$ts_payment_statuses[$statement.payment_status]|escape:'html':'UTF-8'}
							{else}
								{$statement.payment_status|escape:'html':'UTF-8'}
							{/if}
							{if $statement.payment_status != $statement.payment_status_derived}
								<span class="badge badge-danger"
								      title="{l s='The stored status disagrees with the payments recorded.' d='Modules.Twizasolidarity.Admin'}">!</span>
							{/if}
						</td>
						<td>
							{if $statement.has_payload}
								<code>{$statement.payload_short|escape:'html':'UTF-8'}</code>
							{else}
								<span class="text-muted">{l s='not approved yet' d='Modules.Twizasolidarity.Admin'}</span>
							{/if}
						</td>
						<td>
							<a class="btn btn-default btn-sm"
							   href="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}&amp;ts_statement={$statement.id_ts_settlement_statement|intval}">
								{l s='View lines' d='Modules.Twizasolidarity.Admin'}
							</a>
							{if $ts_can_edit}
								{if $statement.can_submit}
									<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" class="form-inline">
										<input type="hidden" name="ts_action" value="submit_review" />
										<input type="hidden" name="ts_id" value="{$statement.id_ts_settlement_statement|intval}" />
										<button type="submit" name="submitTsSettlementAction" class="btn btn-default btn-sm">
											{l s='Begin review' d='Modules.Twizasolidarity.Admin'}
										</button>
									</form>
								{/if}
								{if $statement.can_approve}
									<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" class="form-inline">
										<input type="hidden" name="ts_action" value="approve" />
										<input type="hidden" name="ts_id" value="{$statement.id_ts_settlement_statement|intval}" />
										<button type="submit" name="submitTsSettlementAction" class="btn btn-primary btn-sm">
											{l s='Approve' d='Modules.Twizasolidarity.Admin'}
										</button>
									</form>
								{/if}
								{if $statement.can_dispute}
									<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" class="form-inline">
										<input type="hidden" name="ts_action" value="dispute" />
										<input type="hidden" name="ts_id" value="{$statement.id_ts_settlement_statement|intval}" />
										<input type="text" name="ts_reason" class="form-control" required="required"
										       placeholder="{l s='Reason' d='Modules.Twizasolidarity.Admin'}" />
										<button type="submit" name="submitTsSettlementAction" class="btn btn-default btn-sm">
											{l s='Mark disputed' d='Modules.Twizasolidarity.Admin'}
										</button>
									</form>
								{/if}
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
			<i class="icon-list"></i> {l s='Statement detail' d='Modules.Twizasolidarity.Admin'}
			<code>{$ts_detail.statement.code|escape:'html':'UTF-8'}</code>
		</div>

		<div class="alert alert-info">
			{l s='Read-only. Every line below is priced from the batch snapshot recorded when the goods were received. There is no field here that changes a price or a quantity.' d='Modules.Twizasolidarity.Admin'}
		</div>

		<h4>{l s='Settled movements' d='Modules.Twizasolidarity.Admin'}</h4>
		{if $ts_detail.lines|@count == 0}
			<p class="alert alert-info">{l s='This statement has no lines.' d='Modules.Twizasolidarity.Admin'}</p>
		{else}
			<table class="table">
				<thead><tr>
					<th>{l s='Movement' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Batch' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Fulfillment' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Order' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Product' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Quantity' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Unit purchase price' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Line amount' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Supply mode' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Eligibility reason' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Occurred at' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Arithmetic' d='Modules.Twizasolidarity.Admin'}</th>
				</tr></thead>
				<tbody>
					{foreach from=$ts_detail.lines item=line}
						<tr>
							<td>#{$line.id_ts_stock_movement|intval}</td>
							<td>#{$line.id_ts_stock_batch|intval}</td>
							<td>
								{if $line.id_ts_order_fulfillment}
									#{$line.id_ts_order_fulfillment|intval}
								{else}
									&mdash;
								{/if}
							</td>
							<td>
								{if $line.id_order}
									#{$line.id_order|intval}
									{if $line.id_order_detail}/ {$line.id_order_detail|intval}{/if}
								{else}
									&mdash;
								{/if}
							</td>
							<td>
								#{$line.id_product|intval}
								{if $line.id_product_attribute}/ {$line.id_product_attribute|intval}{/if}
							</td>
							<td>{$line.quantity|intval}</td>
							<td>{$line.unit_display|escape:'html':'UTF-8'} {$line.currency_iso|escape:'html':'UTF-8'}</td>
							<td>{$line.amount_display|escape:'html':'UTF-8'} {$line.currency_iso|escape:'html':'UTF-8'}</td>
							<td>{$line.supply_mode_snapshot|escape:'html':'UTF-8'}</td>
							<td><code>{$line.eligibility_reason|escape:'html':'UTF-8'}</code></td>
							<td>{$line.movement_occurred_at|escape:'html':'UTF-8'}</td>
							<td>
								{if $line.arithmetic_ok}
									<span class="badge badge-success">{l s='checks out' d='Modules.Twizasolidarity.Admin'}</span>
								{else}
									<span class="badge badge-danger">
										{l s='expected' d='Modules.Twizasolidarity.Admin'}
										{$line.recomputed|escape:'html':'UTF-8'}
									</span>
								{/if}
							</td>
						</tr>
					{/foreach}
				</tbody>
			</table>
		{/if}

		<h4>{l s='Adjustments' d='Modules.Twizasolidarity.Admin'}</h4>
		<p class="help-block">
			{l s='An adjustment never replaces a line. It is added beside it, with a sign carried by its type, a reason, and the employee who made it.' d='Modules.Twizasolidarity.Admin'}
		</p>
		{if $ts_detail.adjustments|@count > 0}
			<table class="table">
				<thead><tr>
					<th>{l s='Type' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Signed amount' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Reason' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Recorded by' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Recorded at' d='Modules.Twizasolidarity.Admin'}</th>
				</tr></thead>
				<tbody>
					{foreach from=$ts_detail.adjustments item=adjustment}
						<tr>
							<td>
								{if isset($ts_adjustment_types[$adjustment.adjustment_type])}
									{$ts_adjustment_types[$adjustment.adjustment_type]|escape:'html':'UTF-8'}
								{else}
									{$adjustment.adjustment_type|escape:'html':'UTF-8'}
								{/if}
							</td>
							<td>{$adjustment.signed_display|escape:'html':'UTF-8'} {$ts_currency|escape:'html':'UTF-8'}</td>
							<td>{$adjustment.reason_code|escape:'html':'UTF-8'}</td>
							<td>#{$adjustment.created_by_employee|intval}</td>
							<td>{$adjustment.created_at|escape:'html':'UTF-8'}</td>
						</tr>
					{/foreach}
				</tbody>
			</table>
		{/if}

		{if $ts_can_edit && $ts_detail.statement.can_adjust}
			<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" class="form-inline">
				<input type="hidden" name="ts_action" value="add_adjustment" />
				<input type="hidden" name="ts_id" value="{$ts_detail.statement.id_ts_settlement_statement|intval}" />
				<select name="ts_type" class="form-control">
					{foreach from=$ts_adjustment_types key=code item=label}
						<option value="{$code|escape:'html':'UTF-8'}">{$label|escape:'html':'UTF-8'}</option>
					{/foreach}
				</select>
				<input type="text" name="ts_amount" class="form-control" required="required"
				       placeholder="{l s='Amount (always positive)' d='Modules.Twizasolidarity.Admin'}" />
				<input type="text" name="ts_reason_code" class="form-control" required="required"
				       placeholder="{l s='Reason code' d='Modules.Twizasolidarity.Admin'}" />
				<input type="text" name="ts_note" class="form-control"
				       placeholder="{l s='Internal note' d='Modules.Twizasolidarity.Admin'}" />
				<button type="submit" name="submitTsSettlementAction" class="btn btn-default">
					{l s='Add adjustment' d='Modules.Twizasolidarity.Admin'}
				</button>
				<p class="help-block">
					{l s='The amount is always positive; the type carries the sign. A negative amount on a credit would silently become a debit.' d='Modules.Twizasolidarity.Admin'}
				</p>
			</form>
		{else}
			<p class="alert alert-info">
				{l s='This statement can no longer be adjusted. Once approved the figure has been agreed, and a later adjustment would move an agreed number.' d='Modules.Twizasolidarity.Admin'}
			</p>
		{/if}

		<h4>{l s='Recorded payments' d='Modules.Twizasolidarity.Admin'}</h4>
		<div class="alert alert-warning">
			<strong>{l s='These are records, not transfers.' d='Modules.Twizasolidarity.Admin'}</strong>
			{$ts_recording_notice|escape:'html':'UTF-8'}
		</div>
		{if $ts_detail.payments|@count > 0}
			<table class="table">
				<thead><tr>
					<th>{l s='Amount' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Method' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Reference' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Paid at' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Recorded by' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Note' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Cumulative recorded' d='Modules.Twizasolidarity.Admin'}</th>
				</tr></thead>
				<tbody>
					{foreach from=$ts_detail.payments item=payment}
						<tr>
							<td>{$payment.amount_display|escape:'html':'UTF-8'} {$payment.currency_iso|escape:'html':'UTF-8'}</td>
							<td>{$ts_payment_methods[$payment.payment_method]|default:$payment.payment_method|escape:'html':'UTF-8'}</td>
							<td>{$payment.payment_reference|escape:'html':'UTF-8'}</td>
							<td>{$payment.paid_at|escape:'html':'UTF-8'}</td>
							<td>#{$payment.recorded_by_employee|intval}</td>
							<td>{$payment.notes_internal|escape:'html':'UTF-8'}</td>
							<td>{$payment.cumulative_display|escape:'html':'UTF-8'}</td>
						</tr>
					{/foreach}
				</tbody>
			</table>
			<p>
				{l s='Recorded in total' d='Modules.Twizasolidarity.Admin'}:
				<strong>{$ts_detail.statement.paid_display|escape:'html':'UTF-8'} {$ts_currency|escape:'html':'UTF-8'}</strong>
				&nbsp;{l s='Remaining payable' d='Modules.Twizasolidarity.Admin'}:
				<strong>{$ts_detail.statement.remaining_display|escape:'html':'UTF-8'} {$ts_currency|escape:'html':'UTF-8'}</strong>
			</p>
		{/if}

		{if $ts_can_edit && $ts_detail.statement.accepts_payment}
			<form method="post" action="{$ts_current|escape:'html':'UTF-8'}&amp;token={$ts_token|escape:'html':'UTF-8'}" class="form-inline">
				<input type="hidden" name="ts_action" value="record_payment" />
				<input type="hidden" name="ts_id" value="{$ts_detail.statement.id_ts_settlement_statement|intval}" />
				<input type="text" name="ts_amount" class="form-control" required="required"
				       placeholder="{l s='Amount' d='Modules.Twizasolidarity.Admin'}" />
				<select name="ts_method" class="form-control">
					{foreach from=$ts_payment_methods key=code item=label}
						<option value="{$code|escape:'html':'UTF-8'}">{$label|escape:'html':'UTF-8'}</option>
					{/foreach}
				</select>
				<input type="text" name="ts_reference" class="form-control"
				       placeholder="{l s='External reference' d='Modules.Twizasolidarity.Admin'}" />
				<input type="text" name="ts_note" class="form-control"
				       placeholder="{l s='Internal note' d='Modules.Twizasolidarity.Admin'}" />
				<button type="submit" name="submitTsSettlementAction" class="btn btn-default">
					{l s='Record a payment made elsewhere' d='Modules.Twizasolidarity.Admin'}
				</button>
				<p class="help-block">
					{l s='More than the remaining amount is refused, not warned about. An overpayment would make a cooperative appear to owe TWIZA money, and nothing in this module can resolve that.' d='Modules.Twizasolidarity.Admin'}
				</p>
			</form>
		{else}
			<p class="alert alert-info">
				{l s='A payment can only be recorded against an approved statement. Paying an unapproved figure would pay a number nobody agreed.' d='Modules.Twizasolidarity.Admin'}
			</p>
		{/if}
	</div>
{/if}

</div>
