{*
 * TWIZA Solidarity — the terminal's basket pane.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  RENDERED TWICE, WRITTEN ONCE.                                         │
 * │                                                                        │
 * │  The full page includes this, and so does the AJAX endpoint that       │
 * │  answers a tap. The server keeps the markup: a basket rebuilt in       │
 * │  JavaScript would be a second copy of this file, and the two would     │
 * │  disagree the first time either changed.                               │
 * └────────────────────────────────────────────────────────────────────────┘
 *}
		<aside class="ts-term-basket">
			<h2>
				{l s='This sale' d='Modules.Twizasolidarity.Admin'}
				{if $ts_basket|@count > 0}<span class="ts-term-count">{$ts_basket|@count}</span>{/if}
			</h2>

			{if $ts_basket|@count == 0}
				<div class="ts-term-basket-empty">
					<p>{l s='Tap an article to start a sale.' d='Modules.Twizasolidarity.Admin'}</p>
				</div>
			{else}
				<ul class="ts-term-lines">
					{foreach from=$ts_basket item=line}
						<li class="ts-term-line">
							<div class="ts-term-line-shot">
								{if $line.image}
									<img src="{$line.image|escape:'html':'UTF-8'}" alt="" loading="lazy">
								{else}
									<div class="ts-term-noshot" aria-hidden="true"></div>
								{/if}
							</div>

							<div class="ts-term-line-what">
								<strong>{$line.name|escape:'html':'UTF-8'}</strong>
								{if $line.combination}<span>{$line.combination|escape:'html':'UTF-8'}</span>{/if}
								<span class="ts-term-line-unit">
									{if $line.unit !== null}{displayPrice price=$line.unit currency=$ts_currency->id}{else}—{/if}
								</span>
							</div>

							{* − AND + ARE TWO FORMS, NOT A NUMBER FIELD. A finger changes a
							   quantity by one; a keyboard is not on this counter. Each posts
							   the TOTAL it wants, and the service re-quotes it. *}
							<div class="ts-term-qty">
								<form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
									<input type="hidden" name="point" value="{$ts_point|intval}">
									<input type="hidden" name="id_product" value="{$line.id_product|intval}">
									<input type="hidden" name="id_product_attribute" value="{$line.id_product_attribute|intval}">
									{if $line.quantity > 1}
										<input type="hidden" name="quantity" value="{$line.quantity - 1|intval}">
										<button type="submit" name="submitTsTermQuantity" aria-label="{l s='One fewer' d='Modules.Twizasolidarity.Admin'}">−</button>
									{elseif $ts_basket|@count > 1}
										{* At one, « − » removes rather than refusing. A quantity of
										   zero is not a removal to the service, and it should not be
										   a dead button to the cashier either. *}
										<button type="submit" name="submitTsTermRemove" aria-label="{l s='Remove' d='Modules.Twizasolidarity.Admin'}">−</button>
									{else}
										{* One article, one of it: « − » here means the basket is
										   over. The service REFUSES to remove a last line — an empty
										   context is an orphan — and clearing is what the cashier
										   meant anyway, so the button posts that and the gesture is
										   unchanged. *}
										<button type="submit" name="submitTsTermClear" aria-label="{l s='Clear the sale' d='Modules.Twizasolidarity.Admin'}">−</button>
									{/if}
								</form>

								<span class="ts-term-qty-n">{$line.quantity|intval}</span>

								<form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
									<input type="hidden" name="point" value="{$ts_point|intval}">
									<input type="hidden" name="id_product" value="{$line.id_product|intval}">
									<input type="hidden" name="id_product_attribute" value="{$line.id_product_attribute|intval}">
									<input type="hidden" name="quantity" value="{$line.quantity + 1|intval}">
									<button type="submit" name="submitTsTermQuantity" aria-label="{l s='One more' d='Modules.Twizasolidarity.Admin'}">+</button>
								</form>
							</div>

							<strong class="ts-term-line-total">
								{if $line.line !== null}{displayPrice price=$line.line currency=$ts_currency->id}{else}—{/if}
							</strong>
						</li>
					{/foreach}
				</ul>

				<div class="ts-term-sum">
					<span>{l s='To collect' d='Modules.Twizasolidarity.Admin'}</span>
					<strong>{displayPrice price=$ts_basket_total currency=$ts_currency->id}</strong>
				</div>

				{if !$ts_basket_priced}
					<p class="ts-term-short">
						{l s='PrestaShop could not price every line. The lines marked — are not in this total, so do not collect it as it stands.' d='Modules.Twizasolidarity.Admin'}
					</p>
				{/if}

				{* ── THE TENDER PAD ─────────────────────────────────────────
				   Three fields and a keypad. The keypad fills whichever field was
				   last touched, and the quick amounts are the notes a Moroccan
				   customer actually hands over — a cashier should not have to type
				   « 200 » when a 200 note is the commonest thing in the drawer.

				   WITHOUT SCRIPT THE FIELDS STILL WORK. The keypad is an
				   enhancement, not the mechanism: every button below is a plain
				   input a finger or a keyboard can fill, and the sale is a POST. *}
				<form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-term-pad"
				      data-due="{$ts_basket_total|escape:'html':'UTF-8'}">
					<input type="hidden" name="point" value="{$ts_point|intval}">

					{if $ts_till.open}
						<div class="ts-term-fields">
							<label>
								<span>{l s='Cash' d='Modules.Twizasolidarity.Admin'}</span>
								<input type="text" name="tender_cash" inputmode="decimal"
								       autocomplete="off" data-tender>
							</label>
							<label>
								<span>{l s='Card' d='Modules.Twizasolidarity.Admin'}</span>
								<input type="text" name="tender_card" inputmode="decimal"
								       autocomplete="off" data-tender>
							</label>
							<label class="ts-term-slip">
								<span>{l s='Slip no.' d='Modules.Twizasolidarity.Admin'}</span>
								<input type="text" name="tender_reference" autocomplete="off" spellcheck="false">
							</label>
						</div>

						<div class="ts-term-quick" data-quick hidden>
							<button type="button" data-amount="exact">{l s='Exact' d='Modules.Twizasolidarity.Admin'}</button>
							<button type="button" data-amount="20">20</button>
							<button type="button" data-amount="50">50</button>
							<button type="button" data-amount="100">100</button>
							<button type="button" data-amount="200">200</button>
						</div>

						{* The words come from the catalogue, not from the script: a
						   string built in JavaScript is a string no translator sees. *}
						<div class="ts-term-change" data-change hidden
						     data-give="{l s='Give back' d='Modules.Twizasolidarity.Admin'}"
						     data-short="{l s='Not enough yet' d='Modules.Twizasolidarity.Admin'}"></div>
					{else}
						{* No drawer, no tender boxes — the same rule the counter obeys:
						   a field that records nothing teaches people the screen is
						   broken. The sale still goes through and is simply not
						   counted (owner decision D-2). *}
						<p class="ts-term-nodrawer">
							{l s='No drawer is open, so nothing is asked about payment. The sale will go through and will not be counted against a till.' d='Modules.Twizasolidarity.Admin'}
						</p>
					{/if}

					<button type="submit" name="submitTsTermSell" class="ts-term-sell">
						{l s='Complete the sale' d='Modules.Twizasolidarity.Admin'}
					</button>
				</form>

				<form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-term-clear-form">
					<input type="hidden" name="point" value="{$ts_point|intval}">
					<button type="submit" name="submitTsTermClear" class="ts-term-clear-btn">
						{l s='Clear the sale' d='Modules.Twizasolidarity.Admin'}
					</button>
				</form>
			{/if}
		</aside>
