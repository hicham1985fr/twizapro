{*
 * TWIZA Solidarity — Back Office: the receipt.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EVERY FIGURE HERE CAME OUT OF THE ORDER. NOTHING IS PRICED AGAIN.     │
 * │                                                                        │
 * │  A receipt reprinted from a quote would put last month's sale on paper │
 * │  at this month's price, and the customer holding the original would be │
 * │  holding a different document with the same number on it.              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE TAX LINE IS PRINTED, NOT OMITTED
 *
 * Owner decision, 2026-09-14. 972 products currently resolve to 0%, recorded
 * as deliberate but TEMPORARY on 2026-09-08, and a receipt that quietly left
 * the rate off would be the document that makes that temporary state
 * permanent by never being questioned. The rate comes off `order_detail`, so
 * a reprint says what applied ON THE DAY rather than what applies now.
 *
 * WHAT IS DELIBERATELY ABSENT: the discount's reason and the name of whoever
 * authorized it. Those are TWIZA's record of its own counters — an internal
 * note handed to a stranger is not a courtesy.
 *}
<div class="ts-admin ts-receipt-page">

{if $ts_receipt_autoprint}
	{* ── THE PORT ASKED FOR THIS ──
	   `tsPrintPort` opens this page in its own window with `pos_print=1`
	   and this is the half that answers: print, and get out of the way.

	   `onload`, not an immediate call — a receipt printed before its own
	   stylesheet has arrived is a receipt with the admin menu on it.

	   The window closes ONLY if the port opened it. A cashier who reached
	   this page by typing the address keeps their tab; `window.close()`
	   on a tab the script did not open is refused anyway, and asking for
	   it would be asking for a browser warning at every sale. *}
	<script type="text/javascript">
		window.addEventListener('load', function () {
			window.print();

			if (window.opener) {
				window.addEventListener('afterprint', function () { window.close(); });
			}
		});
	</script>
{/if}

<div class="ts-receipt-tools">
	<a class="btn btn-default" href="{$ts_form_action|escape:'html':'UTF-8'}&amp;pos_point={$ts_receipt_point|intval}">
		<i class="icon-arrow-left"></i> {l s='Back to the counter' d='Modules.Twizasolidarity.Admin'}
	</a>
	<span class="help-block">
		{l s='Print this page to give it to the customer. Nothing is sent anywhere.' d='Modules.Twizasolidarity.Admin'}
	</span>
</div>

{if !$ts_receipt.found}
	<p class="alert alert-warning">
		{l s='No counter sale with that number. A receipt can only be printed for a sale rung at a counter.' d='Modules.Twizasolidarity.Admin'}
	</p>
{else}
	<div class="ts-receipt">

		<div class="ts-receipt-head">
			<strong class="ts-receipt-shop">{$ts_receipt.shop.name|escape:'html':'UTF-8'}</strong>
			{if $ts_receipt.point}
				{* THE REGISTERED NAME, THEN THE ONE PEOPLE KNOW IT BY, THEN ITS
				   CODE. Found by printing a receipt for a point that had no
				   legal name: the line where the shop's identity belongs came
				   out blank. A name a customer recognises beats a blank line,
				   and neither is a substitute for the registered one. *}
				<div>
					{if $ts_receipt.point.legal_name}{$ts_receipt.point.legal_name|escape:'html':'UTF-8'}
					{elseif $ts_receipt.point.display_name}{$ts_receipt.point.display_name|escape:'html':'UTF-8'}
					{else}{$ts_receipt.point.code|escape:'html':'UTF-8'}{/if}
				</div>
				{if $ts_receipt.point.address_line1}
					<div>{$ts_receipt.point.address_line1|escape:'html':'UTF-8'}{if $ts_receipt.point.postal_code} · {$ts_receipt.point.postal_code|escape:'html':'UTF-8'}{/if}</div>
				{/if}
			{/if}
		</div>

		<div class="ts-receipt-meta">
			<div>{l s='Receipt' d='Modules.Twizasolidarity.Admin'} <strong>{$ts_receipt.order.reference|escape:'html':'UTF-8'}</strong></div>
			<div>{$ts_receipt.order.date_add|escape:'html':'UTF-8'}</div>
			{if $ts_receipt.order.sold_by}
				<div>{l s='Served by' d='Modules.Twizasolidarity.Admin'} {$ts_receipt.order.sold_by|escape:'html':'UTF-8'}</div>
			{/if}
		</div>

		<table class="ts-receipt-lines">
			<tbody>
				{foreach from=$ts_receipt.lines item=line}
					<tr>
						<td class="ts-receipt-what">
							{$line.product_name|escape:'html':'UTF-8'}
							<div class="ts-receipt-small">
								{$line.product_quantity|intval} × {displayPrice price=$line.unit_price_tax_incl currency=$ts_receipt_currency->id}
								{if $line.product_reference} · {$line.product_reference|escape:'html':'UTF-8'}{/if}
							</div>
						</td>
						<td class="ts-receipt-amount">{displayPrice price=$line.total_price_tax_incl currency=$ts_receipt_currency->id}</td>
					</tr>
				{/foreach}
			</tbody>
		</table>

		<table class="ts-receipt-totals">
			<tbody>
				{if $ts_receipt.discount}
					<tr>
						<td>{l s='Goods' d='Modules.Twizasolidarity.Admin'}</td>
						<td class="ts-receipt-amount">{displayPrice price=$ts_receipt.order.total_products_wt currency=$ts_receipt_currency->id}</td>
					</tr>
					<tr>
						<td>{l s='Discount' d='Modules.Twizasolidarity.Admin'}</td>
						{* The reason and the authorizer are read but NOT printed:
						   they are TWIZA's record of its own counters. *}
						<td class="ts-receipt-amount">− {displayPrice price=$ts_receipt.order.total_discounts currency=$ts_receipt_currency->id}</td>
					</tr>
				{/if}
				<tr class="ts-receipt-total">
					<td><strong>{l s='Total' d='Modules.Twizasolidarity.Admin'}</strong></td>
					<td class="ts-receipt-amount"><strong>{displayPrice price=$ts_receipt.order.total_paid currency=$ts_receipt_currency->id}</strong></td>
				</tr>

				{* ── THE RATE, STATED ──
				   One row per distinct rate: a basket may mix tax groups, and a
				   receipt claiming one rate for a sale that carried two would be
				   wrong on paper in a way nothing later could correct. *}
				{foreach from=$ts_receipt.taxes item=tax}
					<tr class="ts-receipt-tax">
						<td>
							{if $tax.tax_name}{$tax.tax_name|escape:'html':'UTF-8'}{else}{l s='VAT' d='Modules.Twizasolidarity.Admin'}{/if}
							{* NO BASE IS CLAIMED. A discount reduces what is taxed and by
							   how much is PrestaShop's arithmetic; a base printed here
							   would be a fourth figure this module invented. The goods,
							   the discount and the total are already above. *}
							({$tax.tax_rate|string_format:"%.2f"|regex_replace:"/\.?0+$/":""}%)
						</td>
						<td class="ts-receipt-amount">{displayPrice price=$tax.tax currency=$ts_receipt_currency->id}</td>
					</tr>
				{/foreach}
			</tbody>
		</table>

		{* ── WHAT WAS HANDED OVER ──
		   Absent when no drawer was open. The sale is real and the receipt is
		   real; the payment block simply has nothing to say, and printing
		   « paid in cash » for a sale nobody counted would be exactly the claim
		   this module spent 1.27.0 learning not to make. *}
		{if $ts_receipt.payment}
			<table class="ts-receipt-totals ts-receipt-paid">
				<tbody>
					{if $ts_receipt.payment.tenders|@count > 0}
						{foreach from=$ts_receipt.payment.tenders item=part}
							<tr>
								<td>
									{if isset($ts_receipt_methods[$part.payment_method])}{$ts_receipt_methods[$part.payment_method]|escape:'html':'UTF-8'}{else}{$part.payment_method|escape:'html':'UTF-8'}{/if}
									{if $part.reference}<span class="ts-receipt-small">{$part.reference|escape:'html':'UTF-8'}</span>{/if}
								</td>
								<td class="ts-receipt-amount">{displayPrice price=$part.amount currency=$ts_receipt_currency->id}</td>
							</tr>
						{/foreach}
					{elseif $ts_receipt.payment.tender_amount !== null}
						<tr>
							<td>{l s='Handed over' d='Modules.Twizasolidarity.Admin'}</td>
							<td class="ts-receipt-amount">{displayPrice price=$ts_receipt.payment.tender_amount currency=$ts_receipt_currency->id}</td>
						</tr>
					{/if}
					{* A CHANGE OF ZERO IS NOISE ON PAPER. On the cashier's screen
					   « exact money » is worth saying, because silence there would
					   read as « nothing was recorded ». On a receipt the customer
					   already knows they got nothing back. *}
					{if $ts_receipt.payment.change_amount !== null && $ts_receipt.payment.change_amount > 0}
						<tr>
							<td>{l s='Change given' d='Modules.Twizasolidarity.Admin'}</td>
							<td class="ts-receipt-amount">{displayPrice price=$ts_receipt.payment.change_amount currency=$ts_receipt_currency->id}</td>
						</tr>
					{/if}
				</tbody>
			</table>
		{/if}

		<div class="ts-receipt-foot">
			{l s='Thank you. Goods bought at the counter are handed over on the spot.' d='Modules.Twizasolidarity.Admin'}
			{if $ts_receipt.shop.email}
				<div class="ts-receipt-small">{$ts_receipt.shop.email|escape:'html':'UTF-8'}</div>
			{/if}
		</div>
	</div>
{/if}

</div>
