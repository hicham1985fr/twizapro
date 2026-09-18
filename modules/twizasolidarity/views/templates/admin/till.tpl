{*
 * TWIZA Solidarity — Back Office: the Z report.
 *
 * READ SITTING DOWN. There is not one form on this page that writes: the
 * drawer is opened and closed at the counter, where the cashier is standing
 * with the money. A reconciliation surface that could adjust the thing it
 * reconciles would not be one.
 *
 * THREE THINGS HERE EXIST TO STOP IT READING BETTER THAN THE TRUTH
 *
 *   · the expectation recomputed now, beside the one stored at closing;
 *   · the counter sales no drawer counted, under the sessions that did;
 *   · an open drawer, shown and labelled as not yet counted.
 *}
<div class="ts-admin ts-till">

{include file="$ts_counter_nav"}

<div class="panel">
	<div class="panel-heading">
		<i class="icon-money"></i> {l s='Till report' d='Modules.Twizasolidarity.Admin'}
	</div>

	{if $ts_till_points|@count == 0}
		<p class="alert alert-warning">
			{l s='No counter exists yet, so no drawer has ever been opened.' d='Modules.Twizasolidarity.Admin'}
		</p>
	{else}
		{* A GET form: the browser discards the action's query string and sends
		   the fields instead, so `controller` and `token` travel as hidden
		   inputs — and the token is the controller's own, because the
		   request's is empty the first time this page is opened. *}
		<form method="get" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
			<input type="hidden" name="controller" value="AdminTsTill">
			<input type="hidden" name="token" value="{$ts_till_token|escape:'html':'UTF-8'}">
			<label for="till_point">{l s='Which counter' d='Modules.Twizasolidarity.Admin'}</label>
			<select name="till_point" id="till_point" class="fixed-width-xl" onchange="this.form.submit();">
				<option value="0">{l s='— choose a counter —' d='Modules.Twizasolidarity.Admin'}</option>
				{foreach from=$ts_till_points item=point}
					<option value="{$point.id_ts_sales_point|intval}"{if $ts_till_point == $point.id_ts_sales_point} selected="selected"{/if}>
						{$point.code|escape:'html':'UTF-8'}{if $point.name} — {$point.name|escape:'html':'UTF-8'}{elseif $point.legal_name} — {$point.legal_name|escape:'html':'UTF-8'}{/if}
					</option>
				{/foreach}
			</select>
			<noscript><button type="submit" class="btn btn-default">{l s='Show this counter' d='Modules.Twizasolidarity.Admin'}</button></noscript>
		</form>
	{/if}
</div>

{if $ts_till_point > 0}

	{if $ts_till_sessions|@count == 0}
		<div class="panel">
			<p class="alert alert-info">
				{l s='No drawer has been opened at this counter yet. Open one from the counter or the terminal before a sale, and it will be counted here.' d='Modules.Twizasolidarity.Admin'}
			</p>
		</div>
	{else}

		{* ── THE SESSIONS ─────────────────────────────────────────────── *}
		<div class="panel">
			<div class="panel-heading">
				<i class="icon-list"></i> {l s='Drawers at this counter' d='Modules.Twizasolidarity.Admin'}
				<span class="badge">{$ts_till_sessions|@count}</span>
			</div>
			<div class="table-responsive">
			<table class="table ts-till-sessions">
				<thead><tr>
					<th>{l s='Opened' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Closed at' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='By' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Movements' d='Modules.Twizasolidarity.Admin'}</th>
					<th class="ts-till-money">{l s='Counted' d='Modules.Twizasolidarity.Admin'}</th>
					<th class="ts-till-money">{l s='Difference' d='Modules.Twizasolidarity.Admin'}</th>
					<th></th>
				</tr></thead>
				<tbody>
					{foreach from=$ts_till_sessions item=session}
						<tr{if $session.id_ts_till_session == $ts_till_session_id} class="ts-till-current"{/if}>
							<td>{$session.opened_at|escape:'html':'UTF-8'}</td>
							<td>
								{if $session.session_status == 'open'}
									{* Not a blank cell. A drawer still open is a fact about
									   today, and an empty column would read as missing data. *}
									<span class="badge badge-warning">{l s='still open' d='Modules.Twizasolidarity.Admin'}</span>
								{else}
									{$session.closed_at|escape:'html':'UTF-8'}
								{/if}
							</td>
							<td>
								{$session.opened_by|escape:'html':'UTF-8'}
								{if $session.closed_by && $session.closed_by != $session.opened_by}
									<br><small class="text-muted">→ {$session.closed_by|escape:'html':'UTF-8'}</small>
								{/if}
							</td>
							<td>{$session.movement_count|intval}</td>
							<td class="ts-till-money">
								{if $session.counted_amount !== null}
									{displayPrice price=$session.counted_amount currency=$ts_till_currency->id}
								{else}
									<span class="text-muted">—</span>
								{/if}
							</td>
							<td class="ts-till-money">
								{if $session.difference === null}
									<span class="text-muted">—</span>
								{elseif $session.difference == 0}
									<span class="badge badge-success">{l s='balanced' d='Modules.Twizasolidarity.Admin'}</span>
								{else}
									<strong class="ts-till-off">{displayPrice price=$session.difference currency=$ts_till_currency->id}</strong>
								{/if}
							</td>
							<td>
								<a class="btn btn-default btn-sm"
								   href="{$ts_form_action|escape:'html':'UTF-8'}&amp;till_point={$ts_till_point|intval}&amp;till_session={$session.id_ts_till_session|intval}">
									{l s='Open the report' d='Modules.Twizasolidarity.Admin'}
								</a>
							</td>
						</tr>
					{/foreach}
				</tbody>
			</table>
			</div>
		</div>

		{* ── ONE SESSION ──────────────────────────────────────────────── *}
		{if $ts_till_report.found}
			<div class="panel ts-till-report">
				<div class="panel-heading">
					<i class="icon-file-text-o"></i>
					{l s='The drawer opened %1$s' sprintf=[$ts_till_report.session.opened_at] d='Modules.Twizasolidarity.Admin'}
					{if $ts_till_report.open}
						<span class="badge badge-warning">{l s='not counted yet' d='Modules.Twizasolidarity.Admin'}</span>
					{/if}
				</div>

				{if $ts_till_report.open}
					<p class="alert alert-info">
						{l s='This drawer is still open. The figure below is what should be in it right now, not a closing count.' d='Modules.Twizasolidarity.Admin'}
					</p>
				{/if}

				<table class="table ts-till-figures">
					<tbody>
						<tr>
							<td>{l s='Opening float' d='Modules.Twizasolidarity.Admin'}</td>
							<td class="ts-till-money">{displayPrice price=$ts_till_report.opening_float currency=$ts_till_currency->id}</td>
						</tr>
						{foreach from=$ts_till_report.totals key=type item=total}
							{if $total.count > 0}
								<tr>
									<td>
										{if isset($ts_till_types[$type])}{$ts_till_types[$type]|escape:'html':'UTF-8'}{else}<code>{$type|escape:'html':'UTF-8'}</code>{/if}
										<span class="badge">{$total.count|intval}</span>
										{* The sign lives in the TYPE and in this arrow, never in
										   the figure. A column where some rows must be subtracted
										   is a column nobody can add up. *}
										{* THE DIRECTION OF THE MOVEMENT, NOT A CLAIM ABOUT THE
										   DRAWER. This read « into the drawer » until D-4, and a
										   sale of 500 paid 200 by card put 300 in the drawer —
										   so the old wording was a sentence the row could not
										   support. The card is deducted on its own line below. *}
										<small class="text-muted">{if $total.inward}{l s='sold' d='Modules.Twizasolidarity.Admin'}{else}{l s='given back' d='Modules.Twizasolidarity.Admin'}{/if}</small>
									</td>
									<td class="ts-till-money">{displayPrice price=$total.total currency=$ts_till_currency->id}</td>
								</tr>
							{/if}
						{/foreach}
						{if $ts_till_report.not_in_drawer > 0}
							<tr>
								<td>{l s='Paid a way that never reaches the drawer' d='Modules.Twizasolidarity.Admin'}</td>
								<td class="ts-till-money">− {displayPrice price=$ts_till_report.not_in_drawer currency=$ts_till_currency->id}</td>
							</tr>
						{/if}
						<tr class="ts-till-expected">
							<td><strong>{l s='Should be in the drawer' d='Modules.Twizasolidarity.Admin'}</strong></td>
							<td class="ts-till-money"><strong>{displayPrice price=$ts_till_report.expected currency=$ts_till_currency->id}</strong></td>
						</tr>
						{if !$ts_till_report.open}
							<tr>
								<td>{l s='Counted' d='Modules.Twizasolidarity.Admin'}</td>
								<td class="ts-till-money">
									{if $ts_till_report.counted !== null}
										{displayPrice price=$ts_till_report.counted currency=$ts_till_currency->id}
									{else}
										<span class="text-muted">—</span>
									{/if}
								</td>
							</tr>
							<tr class="ts-till-difference">
								<td><strong>{l s='Difference' d='Modules.Twizasolidarity.Admin'}</strong></td>
								<td class="ts-till-money">
									{if $ts_till_report.difference === null}
										<span class="text-muted">—</span>
									{elseif $ts_till_report.difference == 0}
										<span class="badge badge-success">{l s='balanced' d='Modules.Twizasolidarity.Admin'}</span>
									{else}
										<strong class="ts-till-off">{displayPrice price=$ts_till_report.difference currency=$ts_till_currency->id}</strong>
									{/if}
								</td>
							</tr>
							{if $ts_till_report.difference_reason}
								<tr>
									<td>{l s='Reason given' d='Modules.Twizasolidarity.Admin'}</td>
									<td>{$ts_till_report.difference_reason|escape:'html':'UTF-8'}</td>
								</tr>
							{/if}
						{/if}
					</tbody>
				</table>

				{* ── WHAT THE SESSION TOOK, AND WHAT OF IT IS CASH ──
				   A day's takings and a day's cash are two different numbers
				   the moment a card is accepted. Printing one of them twice is
				   how a report loses the reader's trust in both. *}
				<table class="table ts-till-figures ts-till-taken">
					<tbody>
						{foreach from=$ts_till_report.taken.by_method key=method item=taken}
							{if $taken.count > 0}
								<tr>
									<td>
										{if isset($ts_till_methods[$method])}{$ts_till_methods[$method]|escape:'html':'UTF-8'}{else}<code>{$method|escape:'html':'UTF-8'}</code>{/if}
										<span class="badge">{$taken.count|intval}</span>
										<small class="text-muted">{if $taken.in_drawer}{l s='into the drawer' d='Modules.Twizasolidarity.Admin'}{else}{l s='never touches the drawer' d='Modules.Twizasolidarity.Admin'}{/if}</small>
									</td>
									<td class="ts-till-money">{displayPrice price=$taken.total currency=$ts_till_currency->id}</td>
								</tr>
							{/if}
						{/foreach}
						{if $ts_till_report.taken.legacy.count > 0}
							<tr>
								<td>
									{l s='Recorded before the counter asked how' d='Modules.Twizasolidarity.Admin'}
									<span class="badge">{$ts_till_report.taken.legacy.count|intval}</span>
									<small class="text-muted">{l s='counted as cash, which is what they were' d='Modules.Twizasolidarity.Admin'}</small>
								</td>
								<td class="ts-till-money">{displayPrice price=$ts_till_report.taken.legacy.total currency=$ts_till_currency->id}</td>
							</tr>
						{/if}
					</tbody>
				</table>

				{* ── THE AUDIT LINE ──
				   Silent when the two agree, because a report that announced
				   « nothing was tampered with » on every page would teach its
				   reader to stop looking at that sentence.

				   THE TWO FIGURES ARE UNFORMATTED ON PURPOSE. Everywhere else on
				   this page money is presented; here it is QUOTED — this line
				   exists to be compared against the database by somebody who has
				   opened it, and a rounded, symbol-bearing figure would be the
				   wrong evidence. *}
				{if $ts_till_report.expected_agrees === false}
					<p class="alert alert-danger">
						{l s='The expectation recorded when this drawer was counted was %1$s, and its own movements now come to %2$s. Something was written, changed or removed after the count.' sprintf=[$ts_till_report.expected_recorded, $ts_till_report.expected] d='Modules.Twizasolidarity.Admin'}
					</p>
				{/if}

				{* ── THE MOVEMENTS ─────────────────────────────────────── *}
				{if $ts_till_report.movement_count == 0}
					<p class="alert alert-info">
						{l s='Nothing went through this drawer.' d='Modules.Twizasolidarity.Admin'}
					</p>
				{else}
					<div class="table-responsive">
					<table class="table ts-till-movements">
						<thead><tr>
							<th>{l s='At' d='Modules.Twizasolidarity.Admin'}</th>
							<th>{l s='What' d='Modules.Twizasolidarity.Admin'}</th>
							<th>{l s='Order' d='Modules.Twizasolidarity.Admin'}</th>
							<th class="ts-till-money">{l s='Amount' d='Modules.Twizasolidarity.Admin'}</th>
							<th class="ts-till-money">{l s='Handed over' d='Modules.Twizasolidarity.Admin'}</th>
							<th class="ts-till-money">{l s='Change given' d='Modules.Twizasolidarity.Admin'}</th>
							<th>{l s='Paid with' d='Modules.Twizasolidarity.Admin'}</th>
							<th>{l s='Recorded by' d='Modules.Twizasolidarity.Admin'}</th>
						</tr></thead>
						<tbody>
							{foreach from=$ts_till_report.movements item=movement}
								<tr>
									<td>{$movement.occurred_at|escape:'html':'UTF-8'}</td>
									<td>
										{if isset($ts_till_types[$movement.movement_type])}
											{$ts_till_types[$movement.movement_type]|escape:'html':'UTF-8'}
										{else}
											{* A type the domain does not know is SHOWN, not hidden.
											   `TillPolicy::expectedAmount()` throws on one of these,
											   so a reader looking for why a report is missing must
											   be able to see the row that caused it. *}
											<span class="badge badge-danger">{$movement.movement_type|escape:'html':'UTF-8'}</span>
										{/if}
									</td>
									<td>
										{if $movement.id_order}
											{if $movement.order_url}
												<a href="{$movement.order_url|escape:'html':'UTF-8'}">{if $movement.order_reference}{$movement.order_reference|escape:'html':'UTF-8'}{else}#{$movement.id_order|intval}{/if}</a>
											{else}
												{if $movement.order_reference}{$movement.order_reference|escape:'html':'UTF-8'}{else}#{$movement.id_order|intval}{/if}
											{/if}
										{else}<span class="text-muted">—</span>{/if}
									</td>
									<td class="ts-till-money">{displayPrice price=$movement.amount currency=$ts_till_currency->id}</td>
									<td class="ts-till-money">
										{* ABSENT IS NOT ZERO. A sale rung before anybody typed a
										   tender did not receive nothing. *}
										{if $movement.tender_amount !== null}
											{displayPrice price=$movement.tender_amount currency=$ts_till_currency->id}
										{else}<span class="text-muted">—</span>{/if}
									</td>
									<td class="ts-till-money">
										{if $movement.change_amount !== null}
											{displayPrice price=$movement.change_amount currency=$ts_till_currency->id}
										{else}<span class="text-muted">—</span>{/if}
									</td>
									<td class="ts-till-paid">
										{* ── ABSENT, NOT « CASH » ──
										   A movement written before D-4 has no parts. It WAS
										   cash — the totals below count it as such and say how
										   many — but printing « cash » on the row would turn an
										   assumption into a record. *}
										{if $movement.tenders|@count == 0}
											<span class="text-muted">—</span>
										{else}
											{foreach from=$movement.tenders item=part name=parts}
												{if !$smarty.foreach.parts.first}<br>{/if}
												{if isset($ts_till_methods[$part.payment_method])}{$ts_till_methods[$part.payment_method]|escape:'html':'UTF-8'}{else}<code>{$part.payment_method|escape:'html':'UTF-8'}</code>{/if}
												{displayPrice price=$part.amount currency=$ts_till_currency->id}
												{if $part.reference}<br><small class="text-muted"><code>{$part.reference|escape:'html':'UTF-8'}</code></small>{/if}
											{/foreach}
										{/if}
									</td>
									<td>{if $movement.recorded_by}{$movement.recorded_by|escape:'html':'UTF-8'}{else}<span class="text-muted">#{$movement.recorded_by_employee|intval}</span>{/if}</td>
								</tr>
							{/foreach}
						</tbody>
					</table>
					</div>
				{/if}
			</div>
		{/if}
	{/if}

	{* ── WHAT NO DRAWER COUNTED ────────────────────────────────────────
	   The cost of an advisory session, on the report rather than beside it.
	   A Z report that showed only what a session caught would be flattering,
	   and this is the number that decides owner decision D-2. *}
	<div class="panel ts-till-uncounted">
		<div class="panel-heading">
			<i class="icon-warning-sign"></i>
			{l s='Counter sales no drawer counted' d='Modules.Twizasolidarity.Admin'}
			<span class="badge">{$ts_till_unattached|@count}{if $ts_till_unattached_capped}+{/if}</span>
		</div>

		{if $ts_till_unattached|@count == 0}
			<p class="alert alert-success">
				{l s='Every counter sale at this point was counted against a drawer.' d='Modules.Twizasolidarity.Admin'}
			</p>
		{else}
			<p class="alert alert-warning">
				{if $ts_till_mandatory}
					{l s='These predate the rule that a drawer must be open before a sale. They cannot happen again.' d='Modules.Twizasolidarity.Admin'}
				{else}
					{l s='A drawer is advisory: a sale goes through without one and is simply not counted. These are the sales that were not. When this list stays empty for a month, the drawer can be made compulsory.' d='Modules.Twizasolidarity.Admin'}
				{/if}
			</p>
			<div class="table-responsive">
			<table class="table">
				<thead><tr>
					<th>{l s='Order' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='At' d='Modules.Twizasolidarity.Admin'}</th>
					<th class="ts-till-money">{l s='Value' d='Modules.Twizasolidarity.Admin'}</th>
				</tr></thead>
				<tbody>
					{foreach from=$ts_till_unattached item=order}
						<tr>
							<td>
								{if $order.order_url}
									<a href="{$order.order_url|escape:'html':'UTF-8'}">{$order.reference|escape:'html':'UTF-8'}</a>
								{else}
									{$order.reference|escape:'html':'UTF-8'}
								{/if}
							</td>
							<td>{$order.date_add|escape:'html':'UTF-8'}</td>
							<td class="ts-till-money">{displayPrice price=$order.total_paid currency=$ts_till_currency->id}</td>
						</tr>
					{/foreach}
				</tbody>
			</table>
			</div>
			{if $ts_till_unattached_capped}
				<p class="help-block">
					{l s='Only the most recent are listed. The health screen counts them all.' d='Modules.Twizasolidarity.Admin'}
				</p>
			{/if}
		{/if}
	</div>
{/if}

</div>
