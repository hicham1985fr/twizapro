{*
 * TWIZA Solidarity — Back Office: the counter.
 *
 * Built for somebody standing up. The shelf is a table grouped by category,
 * each row is one POST, the quantity defaults to 1 and there is no second
 * confirmation step: a counter sale is already confirmed by the customer
 * standing there.
 *
 * WHAT THIS SCREEN MAY SAY ABOUT MONEY, AND WHEN
 *
 * Until POS-CASH-1 it said nothing, because it recorded nothing. It now
 * records a tender against an open drawer, so it may say so — but ONLY in the
 * case where that is true. Every sentence about money on this page is inside
 * `{if $ts_till.open}` or names the two cases explicitly. A screen that
 * claimed a payment in the case where no drawer was open would be back to
 * being the most misleading page in the module.
 *}
{* Wrapped, at last. Every other admin template in this module carries
   `ts-admin`; this one shipped without it, so `views/css/admin.css` was
   loaded on the page and could match nothing in it. *}
<div class="ts-admin ts-pos">

{include file="$ts_counter_nav"}

<div class="panel">
	<div class="panel-heading">
		<i class="icon-shopping-cart"></i> {l s='Counter' d='Modules.Twizasolidarity.Admin'}
	</div>
	<div class="alert alert-info">
		{l s='Sell one line to a customer standing at the counter. The goods are handed over immediately and the stock leaves the shelf the moment you press Sell. What the customer hands over is recorded only while a drawer is open at this counter.' d='Modules.Twizasolidarity.Admin'}
	</div>

	{if $ts_pos_points|@count == 0}
		<p class="alert alert-warning">
			{l s='No sales point may open a counter. A point can sell over a counter only when it is active, its status is active, and it declares "can sell in store".' d='Modules.Twizasolidarity.Admin'}
		</p>
		{if $ts_pos_blocked_points|@count > 0}
			<table class="table">
				<thead><tr>
					<th>{l s='Code' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Name' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Type' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Why not' d='Modules.Twizasolidarity.Admin'}</th>
				</tr></thead>
				<tbody>
					{foreach from=$ts_pos_blocked_points item=point}
						<tr>
							<td><code>{$point.code|escape:'html':'UTF-8'}</code></td>
							<td>{if $point.name}{$point.name|escape:'html':'UTF-8'}{else}{$point.legal_name|escape:'html':'UTF-8'}{/if}</td>
							<td>{if isset($ts_pos_point_types[$point.point_type])}{$ts_pos_point_types[$point.point_type]|escape:'html':'UTF-8'}{else}<code>{$point.point_type|escape:'html':'UTF-8'}</code>{/if}</td>
							<td>
								{if $point.can_sell_in_store|intval != 1}
									<span class="badge badge-warning">{l s='does not sell in store' d='Modules.Twizasolidarity.Admin'}</span>
								{/if}
								{if $point.active|intval != 1}
									<span class="badge badge-warning">{l s='inactive' d='Modules.Twizasolidarity.Admin'}</span>
								{/if}
								{if $point.status != 'active'}
									<span class="badge badge-warning">{$point.status|escape:'html':'UTF-8'}</span>
								{/if}
							</td>
						</tr>
					{/foreach}
				</tbody>
			</table>
			<p class="help-block">
				{l s='These points hold stock but are not shops. Granting "can sell in store" is a decision about the place, taken on its own page, not here.' d='Modules.Twizasolidarity.Admin'}
			</p>
		{/if}
	{else}
		{* A GET form. The browser throws away the action's query string and
		   sends the fields instead, so `controller` and `token` travel as
		   hidden inputs — and the token is the controller's, because the
		   request's own is empty the first time this page is opened. *}
		<form method="get" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
			<input type="hidden" name="controller" value="AdminTsPos">
			<input type="hidden" name="token" value="{$ts_pos_token|escape:'html':'UTF-8'}">
			<label for="pos_point">{l s='Which counter' d='Modules.Twizasolidarity.Admin'}</label>
			<select name="pos_point" id="pos_point" class="fixed-width-xl" onchange="this.form.submit();">
				<option value="0">{l s='— choose a counter —' d='Modules.Twizasolidarity.Admin'}</option>
				{foreach from=$ts_pos_points item=point}
					<option value="{$point.id_ts_sales_point|intval}"{if $ts_pos_point == $point.id_ts_sales_point} selected="selected"{/if}>
						{$point.code|escape:'html':'UTF-8'}{if $point.name} — {$point.name|escape:'html':'UTF-8'}{elseif $point.legal_name} — {$point.legal_name|escape:'html':'UTF-8'}{/if}
					</option>
				{/foreach}
			</select>
			<noscript><button type="submit" class="btn btn-default">{l s='Show this counter' d='Modules.Twizasolidarity.Admin'}</button></noscript>
		</form>
	{/if}
</div>

{if $ts_pos_point > 0}
	<div class="panel">
		<div class="panel-heading">
			<i class="icon-inbox"></i> {l s='On the shelf' d='Modules.Twizasolidarity.Admin'}
			<span class="badge">{$ts_pos_shelf|@count}</span>
		</div>

		{if !$ts_pos_can_edit}
			<p class="alert alert-warning">{l s='You may look at this counter but not sell from it.' d='Modules.Twizasolidarity.Admin'}</p>
		{/if}

		{* ── THE DRAWER (POS-CASH-1) ──
		   A till is ADVISORY: a counter with no open drawer still sells, and
		   the sale is simply not counted against one. The panel says which of
		   those two situations the cashier is in, because the difference only
		   shows up at the end of the day otherwise. *}
		{if $ts_pos_point > 0}
			<div class="panel ts-pos-till">
				<div class="panel-heading">
					<i class="icon-money"></i> {l s='The drawer' d='Modules.Twizasolidarity.Admin'}
				</div>

				{if !$ts_till.open}
					<p class="alert alert-warning">
						{if $ts_till_mandatory}
							{l s='No drawer is open at this counter, and a sale cannot be rung without one.' d='Modules.Twizasolidarity.Admin'}
						{else}
							{l s='No drawer is open. A sale will still go through, and simply will not be counted against a till.' d='Modules.Twizasolidarity.Admin'}
						{/if}
					</p>

					{if $ts_pos_can_edit}
						<form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
							<input type="hidden" name="pos_id_sales_point" value="{$ts_pos_point|intval}">
							<input type="hidden" name="pos_point" value="{$ts_pos_point|intval}">
							<label for="till_opening_float">{l s='Cash in the drawer now' d='Modules.Twizasolidarity.Admin'}</label>
							<input id="till_opening_float" name="till_opening_float" type="text"
							       class="form-control" inputmode="decimal" value="0" required>
							<button type="submit" name="submitTsTillOpen" class="btn btn-primary">
								{l s='Open the drawer' d='Modules.Twizasolidarity.Admin'}
							</button>
						</form>
					{/if}
				{else}
					<table class="table ts-table">
						<tbody>
							<tr>
								<th>{l s='Opened' d='Modules.Twizasolidarity.Admin'}</th>
								<td>{$ts_till.opened_at|escape:'html':'UTF-8'}</td>
							</tr>
							<tr>
								<th>{l s='Opening float' d='Modules.Twizasolidarity.Admin'}</th>
								<td><bdi>{$ts_till.opening_float|escape:'html':'UTF-8'}</bdi></td>
							</tr>
							<tr>
								<th>{l s='Sales counted' d='Modules.Twizasolidarity.Admin'}</th>
								<td>{$ts_till.movement_count|intval}</td>
							</tr>
							<tr>
								<th>{l s='Should be in the drawer' d='Modules.Twizasolidarity.Admin'}</th>
								<td><strong><bdi>{$ts_till.expected|escape:'html':'UTF-8'}</bdi></strong></td>
							</tr>
						</tbody>
					</table>

					{if $ts_pos_can_edit}
						{* The expectation is NOT posted back. The service recomputes it
						   from the session's own movements — a screen returning the
						   figure it displayed would be reconciling against itself. *}
						<form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
							<input type="hidden" name="pos_id_sales_point" value="{$ts_pos_point|intval}">
							<input type="hidden" name="pos_point" value="{$ts_pos_point|intval}">

							<div class="form-group">
								<label for="till_counted">{l s='What you counted' d='Modules.Twizasolidarity.Admin'}</label>
								<input id="till_counted" name="till_counted" type="text"
								       class="form-control" inputmode="decimal" required>
							</div>

							<div class="form-group">
								<label for="till_reason">{l s='If it does not match, why' d='Modules.Twizasolidarity.Admin'}</label>
								<input id="till_reason" name="till_reason" type="text"
								       class="form-control" maxlength="255">
								<p class="help-block">
									{l s='Needed for any difference, short or over. An over is not good news either: it means something was rung wrong.' d='Modules.Twizasolidarity.Admin'}
								</p>
							</div>

							<button type="submit" name="submitTsTillClose" class="btn btn-default">
								{l s='Count it and close' d='Modules.Twizasolidarity.Admin'}
							</button>
						</form>
					{/if}
				{/if}
			</div>
		{/if}

		{* ── GOODS COMING BACK ──────────────────────────────────────────
		   NOTHING LEAVES THE DRAWER HERE. A `customer_return` is
		   post-consumption, so P13 requires an approval and an inspection
		   before anything moves — paying at the counter would be paying for
		   goods nobody has looked at (owner decision, 2026-09-14).

		   The cashier's two acts are: take the bag, open the case. The panel
		   says so before they press anything, because a customer standing
		   there will ask about the money first. *}
		<details class="panel ts-pos-return ts-pos-fold"{if $ts_pos_return_found !== null} open{/if}>
			<summary class="panel-heading">
				<i class="icon-reply"></i> {l s='Something coming back' d='Modules.Twizasolidarity.Admin'}
			</summary>

			<p class="alert alert-info">
				{l s='Take the goods and open a case. No money is given back at the counter: what came back has to be inspected first, and the refund is settled after that.' d='Modules.Twizasolidarity.Admin'}
			</p>

			{* A GET: looking a sale up is a reading, and taking it back is a
			   separate POST the cashier has to press. *}
			<form method="get" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
				<input type="hidden" name="controller" value="AdminTsPos">
				<input type="hidden" name="token" value="{$ts_pos_token|escape:'html':'UTF-8'}">
				<input type="hidden" name="pos_point" value="{$ts_pos_point|intval}">
				<label for="pos_return_sale">{l s='Receipt or order number' d='Modules.Twizasolidarity.Admin'}</label>
				<input type="text" id="pos_return_sale" name="pos_return_sale" class="form-control ts-pos-code"
				       value="{$ts_pos_return|escape:'html':'UTF-8'}"
				       autocomplete="off" spellcheck="false">
				<button type="submit" class="btn btn-default">
					{l s='Find the sale' d='Modules.Twizasolidarity.Admin'}
				</button>
			</form>

			{if $ts_pos_return_found !== null}
				{if !$ts_pos_return_found.found}
					<p class="alert alert-warning">
						{* AT THIS COUNTER, not any counter: a showroom cannot take
						   back what a different showroom sold, or the units would
						   go into a shelf that never held them. *}
						{l s='No sale with that number was rung at this counter.' d='Modules.Twizasolidarity.Admin'}
					</p>
				{else}
					<table class="table">
						<thead><tr>
							<th>{l s='Article' d='Modules.Twizasolidarity.Admin'}</th>
							<th>{l s='Quantity' d='Modules.Twizasolidarity.Admin'}</th>
							<th class="ts-pos-money">{l s='Line total' d='Modules.Twizasolidarity.Admin'}</th>
						</tr></thead>
						<tbody>
							{foreach from=$ts_pos_return_found.lines item=line}
								<tr>
									<td>{$line.product_name|escape:'html':'UTF-8'}</td>
									<td>{$line.product_quantity|intval}</td>
									<td class="ts-pos-money">{displayPrice price=$line.total_price_tax_incl currency=$ts_pos_currency->id}</td>
								</tr>
							{/foreach}
						</tbody>
					</table>

					{if $ts_pos_return_found.cases|@count > 0}
						{* So a cashier does not open a second case for a bag that
						   is already halfway through the back office. *}
						<p class="alert alert-warning">
							{l s='A case is already open against this sale.' d='Modules.Twizasolidarity.Admin'}
							{foreach from=$ts_pos_return_found.cases item=case name=cases}
								{if !$smarty.foreach.cases.first} · {/if}
								<code>{$case.code|escape:'html':'UTF-8'}</code>
								<span class="badge">{$case.case_status|escape:'html':'UTF-8'}</span>
							{/foreach}
						</p>
					{/if}

					{if $ts_pos_can_edit}
						<form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
							<input type="hidden" name="pos_id_sales_point" value="{$ts_pos_point|intval}">
							<input type="hidden" name="pos_point" value="{$ts_pos_point|intval}">
							<input type="hidden" name="pos_return_sale" value="{$ts_pos_return|escape:'html':'UTF-8'}">
							<input type="text" name="pos_return_note" class="form-control ts-pos-why" maxlength="255"
							       placeholder="{l s='What the customer said' d='Modules.Twizasolidarity.Admin'}"
							       title="{l s='Required. « The customer brought it back » is why every one of these exists and says nothing — an inspector needs to know what they said about it.' d='Modules.Twizasolidarity.Admin'}">
							<button type="submit" name="submitTsPosReturn" class="btn btn-primary">
								<i class="icon-reply"></i> {l s='Take it back' d='Modules.Twizasolidarity.Admin'}
							</button>
						</form>
					{/if}
				{/if}
			{/if}
		</details>

		{* ── The sale being built ──
		   Shown only when it has something in it: a counter screen with an
		   empty basket permanently on it is a counter screen with less room
		   for the shelf. *}
		{if $ts_pos_basket|@count > 0}
			<div class="panel ts-pos-basket">
				<div class="panel-heading">
					<i class="icon-shopping-cart"></i> {l s='This sale' d='Modules.Twizasolidarity.Admin'}
					<span class="badge">{$ts_pos_basket|@count}</span>
				</div>
				<table class="table">
					<tbody>
						{foreach from=$ts_pos_basket item=line}
							<tr>
								<td><strong>{$line.quantity|intval}×</strong></td>
								<td>
									{$line.name|escape:'html':'UTF-8'}
									{if $line.combination}<span class="badge">{$line.combination|escape:'html':'UTF-8'}</span>{/if}
								</td>
								<td class="ts-pos-money">{if $line.unit !== null}{displayPrice price=$line.unit currency=$ts_pos_currency->id}{else}<span class="text-muted">—</span>{/if}</td>
								<td class="ts-pos-money"><strong>{if $line.line !== null}{displayPrice price=$line.line currency=$ts_pos_currency->id}{else}<span class="text-muted">—</span>{/if}</strong></td>
							</tr>
						{/foreach}
					</tbody>
					{* THE RUNNING TOTAL. In a <tfoot> and not a last row, so a
					   cashier's eye finds it in the same place whatever the
					   basket holds. *}
					<tfoot>
						<tr class="ts-pos-due">
							<td colspan="3">{l s='To collect' d='Modules.Twizasolidarity.Admin'}</td>
							<td class="ts-pos-money"><strong>{displayPrice price=$ts_pos_basket_total currency=$ts_pos_currency->id}</strong></td>
						</tr>
					</tfoot>
				</table>
				{if !$ts_pos_basket_priced}
					{* An unpriced line is shown as « — » and left OUT of the
					   total rather than counted as zero. Zero is a price, and a
					   cashier collecting this figure would be short by whatever
					   that article actually costs. *}
					<p class="alert alert-warning">
						{l s='PrestaShop could not price every line. The lines marked — are not in this total, so do not collect it as it stands.' d='Modules.Twizasolidarity.Admin'}
					</p>
				{/if}
				{if $ts_pos_can_edit}
					<form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
						<input type="hidden" name="pos_id_sales_point" value="{$ts_pos_point|intval}">
						<input type="hidden" name="pos_point" value="{$ts_pos_point|intval}">

						{* ── A DISCOUNT, ON THE SALE BEING BUILT AND NOWHERE ELSE ──
						   Not on a shelf row: that form already holds a quantity, a
						   cash box, a card box and a slip number, and three more
						   fields would make it unusable. A cashier who must discount
						   rings the articles into the basket first — one press.

						   Three fields that travel together. « No ceiling » (owner
						   decision D-5) only works if every discount can be read
						   afterwards, so the reason and the name are not optional
						   and the service refuses without them. *}
						{if $ts_pos_authorizers|@count > 0}
							<div class="ts-pos-discount">
								<input type="text" name="pos_discount" class="form-control ts-pos-off"
								       inputmode="decimal" placeholder="{l s='Take off' d='Modules.Twizasolidarity.Admin'}"
								       title="{l s='Leave empty for no discount. There is no maximum — the person who authorizes it is the limit.' d='Modules.Twizasolidarity.Admin'}">
								<input type="text" name="pos_discount_reason" class="form-control ts-pos-why"
								       placeholder="{l s='Why' d='Modules.Twizasolidarity.Admin'}" maxlength="255"
								       title="{l s='Required with any discount. A column of amounts with no sentences beside them is not something anybody reviews.' d='Modules.Twizasolidarity.Admin'}">
								<select name="pos_discount_authorizer" class="form-control ts-pos-who"
								        title="{l s='Who authorized it. Only people with a live grant at this counter are offered.' d='Modules.Twizasolidarity.Admin'}">
									<option value="0">{l s='— authorized by —' d='Modules.Twizasolidarity.Admin'}</option>
									{foreach from=$ts_pos_authorizers item=person}
										<option value="{$person.id_employee|intval}">{$person.who|escape:'html':'UTF-8'}</option>
									{/foreach}
								</select>
							</div>
						{else}
							<p class="help-block">
								{l s='No discount can be given here: nobody holds a grant at this counter to authorize one.' d='Modules.Twizasolidarity.Admin'}
							</p>
						{/if}

						{if $ts_till.open}<span class="ts-pos-due-inline">{l s='To collect' d='Modules.Twizasolidarity.Admin'} <strong>{displayPrice price=$ts_pos_basket_total currency=$ts_pos_currency->id}</strong></span>
										<span class="ts-pos-tenders">
										       <input type="text" name="pos_tender_cash" class="form-control ts-pos-tender"
										              inputmode="decimal" placeholder="{l s='Cash' d='Modules.Twizasolidarity.Admin'}"
										              title="{l s='Cash the customer handed you. Leave empty if none.' d='Modules.Twizasolidarity.Admin'}">
										       <input type="text" name="pos_tender_card" class="form-control ts-pos-tender"
										              inputmode="decimal" placeholder="{l s='Card' d='Modules.Twizasolidarity.Admin'}"
										              title="{l s='Put on a card. A card gives no change, so it may not exceed the amount due.' d='Modules.Twizasolidarity.Admin'}">
										       <input type="text" name="pos_tender_reference" class="form-control ts-pos-reference"
										              placeholder="{l s='Slip no.' d='Modules.Twizasolidarity.Admin'}"
										              autocomplete="off" spellcheck="false"
										              title="{l s='From the terminal\'s own slip. Nothing here checks it — it is what lets a person match this sale against the terminal\'s end-of-day list.' d='Modules.Twizasolidarity.Admin'}">
										       </span>{/if}
										<button type="submit" name="submitTsPosBasket" class="btn btn-primary">
							<i class="icon-check"></i> {l s='Complete this sale' d='Modules.Twizasolidarity.Admin'}
						</button>
						<button type="submit" name="submitTsPosBasketCancel" class="btn btn-default">
							{l s='Clear it' d='Modules.Twizasolidarity.Admin'}
						</button>
					</form>
				{/if}
			</div>
		{/if}

		{* ── A code from the kiosk ──
		   The cashier types it, sees what is in it, and only then sells it.
		   Two steps on purpose: pressing a button whose effect you cannot see
		   is how the wrong list gets served to the right person. *}
		<details class="panel ts-pos-fold"{if $ts_pos_list} open{/if}>
			<summary class="panel-heading">
				<i class="icon-qrcode"></i> {l s='A list booked at the kiosk' d='Modules.Twizasolidarity.Admin'}
			</summary>

		<form method="get" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline ts-pos-code-form">
			<input type="hidden" name="controller" value="AdminTsPos">
			<input type="hidden" name="token" value="{$ts_pos_token|escape:'html':'UTF-8'}">
			<input type="hidden" name="pos_point" value="{$ts_pos_point|intval}">
			<label for="pos_code">{l s='Kiosk code' d='Modules.Twizasolidarity.Admin'}</label>
			<input type="text" id="pos_code" name="pos_code" class="form-control ts-pos-code"
			       value="{$ts_pos_code|escape:'html':'UTF-8'}" placeholder="K-00000"
			       autocomplete="off" spellcheck="false">
			<button type="submit" class="btn btn-default">
				{l s='Look it up' d='Modules.Twizasolidarity.Admin'}
			</button>
		</form>

		{if $ts_pos_list}
			{if !$ts_pos_list.ok}
				<p class="alert alert-warning">{$ts_pos_list.message|escape:'html':'UTF-8'}</p>
			{else}
				<div class="panel ts-pos-list">
					<div class="panel-heading">
						<i class="icon-list-alt"></i> {$ts_pos_list.code|escape:'html':'UTF-8'}
						<span class="badge">{$ts_pos_list.described|@count}</span>
					</div>
					<table class="table">
						<thead><tr>
							<th>{l s='Article' d='Modules.Twizasolidarity.Admin'}</th>
							<th>{l s='Quantity' d='Modules.Twizasolidarity.Admin'}</th>
							<th>{l s='Each' d='Modules.Twizasolidarity.Admin'}</th>
							<th>{l s='Line total' d='Modules.Twizasolidarity.Admin'}</th>
						</tr></thead>
						<tbody>
							{foreach from=$ts_pos_list.described item=line}
								<tr>
									<td>
										{$line.name|escape:'html':'UTF-8'}
										{if $line.combination}<span class="badge">{$line.combination|escape:'html':'UTF-8'}</span>{/if}
									</td>
									<td><strong>{$line.quantity|intval}</strong></td>
									<td class="ts-pos-money">{if $line.unit !== null}{displayPrice price=$line.unit currency=$ts_pos_currency->id}{else}<span class="text-muted">—</span>{/if}</td>
									<td class="ts-pos-money"><strong>{if $line.line !== null}{displayPrice price=$line.line currency=$ts_pos_currency->id}{else}<span class="text-muted">—</span>{/if}</strong></td>
								</tr>
							{/foreach}
						</tbody>
						<tfoot>
							<tr class="ts-pos-due">
								<td colspan="3">{l s='To collect' d='Modules.Twizasolidarity.Admin'}</td>
								<td class="ts-pos-money"><strong>{displayPrice price=$ts_pos_list.total currency=$ts_pos_currency->id}</strong></td>
							</tr>
						</tfoot>
					</table>
					{if !$ts_pos_list.priced}
						<p class="alert alert-warning">
							{l s='PrestaShop could not price every line. The lines marked — are not in this total, so do not collect it as it stands.' d='Modules.Twizasolidarity.Admin'}
						</p>
					{/if}
					<p class="help-block">
						{l s='The visitor chose this at the kiosk. Nothing was held for them, so the shelf is checked again now — a line that has since sold out will refuse here.' d='Modules.Twizasolidarity.Admin'}
					</p>
					{if $ts_pos_can_edit}
						<form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
							<input type="hidden" name="pos_id_sales_point" value="{$ts_pos_point|intval}">
							<input type="hidden" name="pos_code" value="{$ts_pos_list.code|escape:'html':'UTF-8'}">
							<input type="hidden" name="pos_point" value="{$ts_pos_point|intval}">
							{if $ts_till.open}<span class="ts-pos-due-inline">{l s='To collect' d='Modules.Twizasolidarity.Admin'} <strong>{displayPrice price=$ts_pos_list.total currency=$ts_pos_currency->id}</strong></span>
										<span class="ts-pos-tenders">
										       <input type="text" name="pos_tender_cash" class="form-control ts-pos-tender"
										              inputmode="decimal" placeholder="{l s='Cash' d='Modules.Twizasolidarity.Admin'}"
										              title="{l s='Cash the customer handed you. Leave empty if none.' d='Modules.Twizasolidarity.Admin'}">
										       <input type="text" name="pos_tender_card" class="form-control ts-pos-tender"
										              inputmode="decimal" placeholder="{l s='Card' d='Modules.Twizasolidarity.Admin'}"
										              title="{l s='Put on a card. A card gives no change, so it may not exceed the amount due.' d='Modules.Twizasolidarity.Admin'}">
										       <input type="text" name="pos_tender_reference" class="form-control ts-pos-reference"
										              placeholder="{l s='Slip no.' d='Modules.Twizasolidarity.Admin'}"
										              autocomplete="off" spellcheck="false"
										              title="{l s='From the terminal\'s own slip. Nothing here checks it — it is what lets a person match this sale against the terminal\'s end-of-day list.' d='Modules.Twizasolidarity.Admin'}">
										       </span>{/if}
										<button type="submit" name="submitTsPosList" class="btn btn-primary">
								<i class="icon-check"></i> {l s='Serve this list' d='Modules.Twizasolidarity.Admin'}
							</button>
						</form>
					{/if}
				</div>
			{/if}
		{/if}
		</details>

		{* The search runs over the shelf, never over the availability query:
		   what may be sold must not depend on what somebody typed. *}
		<form method="get" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
			<input type="hidden" name="controller" value="AdminTsPos">
			<input type="hidden" name="token" value="{$ts_pos_token|escape:'html':'UTF-8'}">
			<input type="hidden" name="pos_point" value="{$ts_pos_point|intval}">
			<label for="pos_q">{l s='Find' d='Modules.Twizasolidarity.Admin'}</label>
			<input type="search" id="pos_q" name="pos_q" class="form-control fixed-width-xl"
			       value="{$ts_pos_search|escape:'html':'UTF-8'}"
			       placeholder="{l s='name, reference, cooperative…' d='Modules.Twizasolidarity.Admin'}">
			<button type="submit" class="btn btn-default"><i class="icon-search"></i></button>
			{if $ts_pos_search}
				<a class="btn btn-default" href="{$ts_form_action|escape:'html':'UTF-8'}&amp;pos_point={$ts_pos_point|intval}">
					{l s='Clear' d='Modules.Twizasolidarity.Admin'}
				</a>
				<span class="help-block">
					{l s='%1$d of %2$d articles match.' sprintf=[$ts_pos_shelf|@count, $ts_pos_shelf_total] d='Modules.Twizasolidarity.Admin'}
				</span>
			{/if}
		</form>

		{if $ts_pos_shelf|@count == 0}
			<p class="alert alert-info">
				{if $ts_pos_search}
					{l s='Nothing on this shelf matches that.' d='Modules.Twizasolidarity.Admin'}
				{else}
					{l s='Nothing at this counter can be sold right now. Stock that is quarantined, blocked or expired is deliberately not offered here.' d='Modules.Twizasolidarity.Admin'}
				{/if}
			</p>
		{else}
			{foreach from=$ts_pos_groups item=group}
			<table class="table ts-pos-shelf">
				<thead>
					<tr class="ts-pos-group">
						<th colspan="4">
							<i class="icon-folder-open"></i>
							{$group.name|escape:'html':'UTF-8'}
							<span class="badge">{$group.lines|@count}</span>
							<small class="text-muted">
								{l s='%1$d available' sprintf=[$group.units] d='Modules.Twizasolidarity.Admin'}
							</small>
						</th>
					</tr>
					<tr>
					<th>{l s='Article' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Available' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Each' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Sell' d='Modules.Twizasolidarity.Admin'}</th>
				</tr></thead>
				<tbody>
					{foreach from=$group.lines item=line}
						<tr>
							<td>
								<strong>{$line.name|escape:'html':'UTF-8'}</strong>
								{if $line.combination} <span class="badge">{$line.combination|escape:'html':'UTF-8'}</span>{/if}
								<br>
								<small class="text-muted">
									#{$line.id_product|intval}{if $line.id_product_attribute > 0}/{$line.id_product_attribute|intval}{/if}
									{if $line.reference} · <code>{$line.reference|escape:'html':'UTF-8'}</code>{/if}
								</small>
								{* A showroom visitor asks « who made this? » before anything
								   else, and the ledger has always known. Two cooperatives can
								   stock the same article. *}
								{if $line.suppliers}
									<br>
									<small class="ts-pos-supplier">
										{foreach from=$line.suppliers item=supplier name=sup}
											{if !$smarty.foreach.sup.first} · {/if}{$supplier|escape:'html':'UTF-8'}
										{/foreach}
									</small>
								{/if}
								{if !$line.sellable_in_catalogue}
									<br><span class="badge badge-warning">{l s='switched off in the catalogue — the cart will refuse it' d='Modules.Twizasolidarity.Admin'}</span>
								{/if}
							</td>
							<td>
								<span class="badge badge-success">{$line.sellable|intval}</span>
								{if $line.excluded > 0}
									{* One sentence, one string: split into « of » + « on hand » + « not
									   sellable » it cannot be put into Arabic, where the word order is
									   not the English one. *}
									<br><small class="text-muted">
										{l s='of %1$d on hand; %2$d not sellable' sprintf=[$line.physical, $line.excluded] d='Modules.Twizasolidarity.Admin'}
									</small>
								{/if}
							</td>
							<td class="ts-pos-money">
								{if $line.unit !== null}
									<strong>{displayPrice price=$line.unit currency=$ts_pos_currency->id}</strong>
								{else}
									{* Not zero. An article PrestaShop will not price is one the
									   cashier must not guess at. *}
									<span class="text-muted" title="{l s='PrestaShop returned no price for this article.' d='Modules.Twizasolidarity.Admin'}">—</span>
								{/if}
							</td>
							<td>
								{if $ts_pos_can_edit && $line.sellable_in_catalogue}
									<form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
										<input type="hidden" name="pos_id_sales_point" value="{$ts_pos_point|intval}">
										<input type="hidden" name="pos_id_product" value="{$line.id_product|intval}">
										<input type="hidden" name="pos_id_product_attribute" value="{$line.id_product_attribute|intval}">
										<input type="hidden" name="pos_point" value="{$ts_pos_point|intval}">
										<input type="number" name="pos_quantity" value="1" min="1" max="{$line.sellable|intval}"
									       class="form-control ts-pos-qty" inputmode="numeric"
									       aria-label="{l s='Quantity' d='Modules.Twizasolidarity.Admin'}" required>
										{* « Sell » stays one press, because one article is the
										   common case and making it two would be a tax on every
										   sale to serve the rarer one. « + » opens a basket for
										   the customer who wants three things. *}
										{if $ts_till.open}<span class="ts-pos-tenders">
										       <input type="text" name="pos_tender_cash" class="form-control ts-pos-tender"
										              inputmode="decimal" placeholder="{l s='Cash' d='Modules.Twizasolidarity.Admin'}"
										              title="{l s='Cash the customer handed you. The price beside this row is for one — multiply it by the quantity you are selling.' d='Modules.Twizasolidarity.Admin'}">
										       <input type="text" name="pos_tender_card" class="form-control ts-pos-tender"
										              inputmode="decimal" placeholder="{l s='Card' d='Modules.Twizasolidarity.Admin'}"
										              title="{l s='Put on a card. A card gives no change, so it may not exceed the amount due.' d='Modules.Twizasolidarity.Admin'}">
										       <input type="text" name="pos_tender_reference" class="form-control ts-pos-reference"
										              placeholder="{l s='Slip no.' d='Modules.Twizasolidarity.Admin'}"
										              autocomplete="off" spellcheck="false"
										              title="{l s='From the terminal\'s own slip. Nothing here checks it — it is what lets a person match this sale against the terminal\'s end-of-day list.' d='Modules.Twizasolidarity.Admin'}">
										       </span>{/if}
										<button type="submit" name="submitTsPosSale" class="btn btn-primary">
											<i class="icon-check"></i> {l s='Sell' d='Modules.Twizasolidarity.Admin'}
										</button>
										<button type="submit" name="submitTsPosAdd" class="btn btn-default ts-pos-add"
										        title="{l s='Add to the sale' d='Modules.Twizasolidarity.Admin'}">
											<i class="icon-plus"></i>
										</button>
									</form>
								{else}
									<span class="text-muted">—</span>
								{/if}
							</td>
						</tr>
					{/foreach}
				</tbody>
			</table>
			{/foreach}
			<details class="ts-details">
				<summary>{l s='What « available » and « each » mean here' d='Modules.Twizasolidarity.Admin'}</summary>
				<p class="help-block">
					{l s='Prices come from PrestaShop, for one article, tax included. This module computes no price and no tax — it asks, and shows the answer.' d='Modules.Twizasolidarity.Admin'}
				</p>
				<p class="help-block">
					{l s='"Available" is what the availability policy says may be sold today, not what is physically in the room. The difference is stock in quarantine, blocked, or past its date.' d='Modules.Twizasolidarity.Admin'}
				</p>
			</details>
		{/if}

		{* ── What the region makes, that this shelf does not hold ──
		   Informational. Nothing here can be sold: the module promises
		   immediate handover only, so an article that is not in the room
		   cannot be promised at all. What the cashier can do is name the
		   cooperative that makes it, which is the whole of what is true. *}
		{if $ts_pos_region|@count > 0}
			<details class="panel ts-pos-region ts-pos-fold">
				<summary class="panel-heading">
					<i class="icon-map-marker"></i>
					{l s='Also made in this region' d='Modules.Twizasolidarity.Admin'}
					<span class="badge">{$ts_pos_region|@count}</span>
				</summary>
				<p class="help-block">
					{l s='Not on this shelf and not sellable here — the module hands over only what is in the room. What you can tell the customer is who makes it.' d='Modules.Twizasolidarity.Admin'}
				</p>
				<table class="table">
					<thead><tr>
						<th>{l s='Cooperative' d='Modules.Twizasolidarity.Admin'}</th>
						<th>{l s='What they make' d='Modules.Twizasolidarity.Admin'}</th>
					</tr></thead>
					<tbody>
						{foreach from=$ts_pos_region item=maker}
							<tr>
								<td><strong>{$maker.name|escape:'html':'UTF-8'}</strong></td>
								<td>
									{foreach from=$maker.products item=product name=pr}
										{if !$smarty.foreach.pr.first} · {/if}{$product.name|escape:'html':'UTF-8'}
									{/foreach}
								</td>
							</tr>
						{/foreach}
					</tbody>
				</table>
			</details>
		{/if}
	</div>

	<details class="panel ts-pos-fold">
		<summary class="panel-heading">
			<i class="icon-list"></i> {l s='Sold at this counter' d='Modules.Twizasolidarity.Admin'}
			<span class="badge">{$ts_pos_today.count|intval}</span> {l s='sold today' d='Modules.Twizasolidarity.Admin'}
		</summary>

		{if $ts_pos_recent|@count == 0}
			<p class="alert alert-info">{l s='No counter sale has been recorded at this point yet.' d='Modules.Twizasolidarity.Admin'}</p>
		{else}
			<table class="table">
				<thead><tr>
					<th>{l s='Fulfilment' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Order' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Value' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Handed over' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='By' d='Modules.Twizasolidarity.Admin'}</th>
					<th>{l s='Receipt' d='Modules.Twizasolidarity.Admin'}</th>
				</tr></thead>
				<tbody>
					{foreach from=$ts_pos_recent item=sale}
						<tr>
							<td><code>{$sale.code|escape:'html':'UTF-8'}</code></td>
							<td>
								{if $sale.id_order|intval > 0}
									{assign var=ts_ref value=$sale.order_reference|default:"#`$sale.id_order`"}
									{if $sale.order_url}
										<a href="{$sale.order_url|escape:'html':'UTF-8'}">{$ts_ref|escape:'html':'UTF-8'}</a>
									{else}
										{$ts_ref|escape:'html':'UTF-8'}
									{/if}
								{else}—{/if}
							</td>
							<td>{displayPrice price=$sale.order_total currency=$ts_pos_currency->id}</td>
							<td>
								{assign var=ts_status value=$ts_pos_statuses[$sale.fulfillment_status]|default:$sale.fulfillment_status}
								{if $sale.fulfillment_status == 'completed'}
									<span class="badge badge-success">{$ts_status|escape:'html':'UTF-8'}</span>
								{else}
									<span class="badge">{$ts_status|escape:'html':'UTF-8'}</span>
								{/if}
							</td>
							<td>{if $sale.completed_at}{$sale.completed_at|escape:'html':'UTF-8'}{else}—{/if}</td>
							<td>
								{if $sale.employee_firstname || $sale.employee_lastname}
									{$sale.employee_firstname|escape:'html':'UTF-8'} {$sale.employee_lastname|escape:'html':'UTF-8'}
								{else}
									{l s='employee #%1$d' sprintf=[$sale.created_by_actor_id] d='Modules.Twizasolidarity.Admin'}
								{/if}
							</td>
							<td>
								{* A REPRINT, NOT A SECOND RECEIPT. The same figures come
								   off the same order however many times this is pressed —
								   nothing here is re-priced. *}
								{if $sale.id_order|intval > 0}
									<a class="btn btn-default btn-sm"
									   href="{$ts_form_action|escape:'html':'UTF-8'}&amp;pos_receipt={$sale.id_order|intval}&amp;pos_point={$ts_pos_point|intval}">
										{l s='Receipt' d='Modules.Twizasolidarity.Admin'}
									</a>
								{else}<span class="text-muted">—</span>{/if}
							</td>
						</tr>
					{/foreach}
				</tbody>
			</table>
			<p class="help-block">
				{l s='"Value" is the order total, not a receipt. A sale is counted against a drawer only when one was open as it was rung — the drawer panel above says which of those two you are in.' d='Modules.Twizasolidarity.Admin'}
			</p>
		{/if}
	</details>
{/if}

</div>
