{*
 * TWIZA Solidarity — the counter terminal (T1 · the shell, T2 · the grid).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  BUILT FOR SOMEBODY STANDING, WITH A CUSTOMER WAITING AND ONE HAND     │
 * │  ON THE GOODS.                                                         │
 * │                                                                        │
 * │  Three regions that never move: a header that says where you are and   │
 * │  whether the drawer is open, a grid that scrolls, and a basket pane    │
 * │  pinned to the side. The grid is the only thing that ever scrolls.     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE TILES ARE INERT, AND THAT IS DELIBERATE
 *
 * T1 and T2 are a screen. The basket is T3 and the tender pad is T4; until
 * they exist a tile that looked like it sold and did not would be worse than
 * a tile that plainly does not sell yet. The pane says so in as many words.
 *
 * NO SCRIPT IN THIS PHASE. The grid, the search and the counter chooser are
 * all server-rendered, exactly like every other surface in this module. T4 is
 * where that changes and it changes for one reason: a terminal that reloads
 * the page between two articles is not a terminal.
 *}
<div class="ts-terminal" dir="rtl">

	<header class="ts-term-head">
		<div class="ts-term-where">
			{if $ts_point > 0}
				<strong>{$ts_point_name|escape:'html':'UTF-8'}</strong>
			{else}
				<strong>{l s='Choose a showroom' d='Modules.Twizasolidarity.Admin'}</strong>
			{/if}
			<span class="ts-term-who">{$ts_employee|escape:'html':'UTF-8'}</span>
		</div>

		{* ── THE DRAWER, WHERE THE CASHIER CANNOT MISS IT ──
		   A sale goes through without one and is simply not counted (owner
		   decision D-2). That is legal and it is also the thing a cashier
		   most needs to know before they start. *}
		<div class="ts-term-till {if $ts_till.open}is-open{else}is-shut{/if}">
			{if $ts_till.open}
				<span class="ts-term-dot"></span>
				{l s='Drawer open' d='Modules.Twizasolidarity.Admin'}
				<strong>{displayPrice price=$ts_till.expected currency=$ts_currency->id}</strong>
			{else}
				<span class="ts-term-dot"></span>
				{if $ts_till_mandatory}
					{l s='No drawer — selling is blocked' d='Modules.Twizasolidarity.Admin'}
				{else}
					{l s='No drawer — sales will not be counted' d='Modules.Twizasolidarity.Admin'}
				{/if}
			{/if}
		</div>

		<form method="get" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-term-find">
			<input type="hidden" name="controller" value="AdminTsTerminal">
			{* THE CONTROLLER'S OWN TOKEN, NOT `$smarty.get.token`. A GET form's
			   action query string is discarded by the browser, so the token has to
			   travel as a field — and the request's own is EMPTY the first time the
			   page is opened. `AdminTsPos` learned that by logging an employee out. *}
			<input type="hidden" name="token" value="{$ts_token|escape:'html':'UTF-8'}">
			<input type="hidden" name="point" value="{$ts_point|intval}">
			<input type="search" name="q" value="{$ts_search|escape:'html':'UTF-8'}"
			       placeholder="{l s='Search the shelf' d='Modules.Twizasolidarity.Admin'}"
			       autocomplete="off" spellcheck="false">
			<button type="submit">{l s='Find' d='Modules.Twizasolidarity.Admin'}</button>
			{if $ts_search}
				<a class="ts-term-clear" href="{$ts_form_action|escape:'html':'UTF-8'}&amp;point={$ts_point|intval}">
					{l s='Clear' d='Modules.Twizasolidarity.Admin'}
				</a>
			{/if}
		</form>
	</header>

	{* ── A SALE THAT JUST HAPPENED ──────────────────────────────────────
	   The screen a cashier looks at for two seconds while the customer puts
	   their change away. The change is the biggest thing on it, because it is
	   the only number the cashier still has to act on. *}
	{if isset($ts_sold)}
		<div class="ts-term-sold">
			<div class="ts-term-sold-card">
				<strong class="ts-term-sold-total">{displayPrice price=$ts_sold.total currency=$ts_currency->id}</strong>

				{if $ts_sold.change !== null && $ts_sold.change > 0}
					<div class="ts-term-sold-change">
						<span>{l s='Give back' d='Modules.Twizasolidarity.Admin'}</span>
						<strong>{displayPrice price=$ts_sold.change currency=$ts_currency->id}</strong>
					</div>
				{elseif $ts_sold.change !== null}
					<div class="ts-term-sold-exact">{l s='Exact money — no change.' d='Modules.Twizasolidarity.Admin'}</div>
				{/if}

				{if !$ts_sold.counted}
					{* The sale stands; the drawer simply did not take it. Said here
					   rather than discovered on the Z report at closing time. *}
					<p class="ts-term-sold-uncounted">
						{l s='No drawer counted this sale.' d='Modules.Twizasolidarity.Admin'}
					</p>
				{/if}

				<div class="ts-term-sold-acts">
					{if $ts_sold.receipt}
						<a class="ts-term-fallback" href="{$ts_sold.receipt|escape:'html':'UTF-8'}">
							{l s='Print the receipt' d='Modules.Twizasolidarity.Admin'}
						</a>
					{/if}
					<a class="ts-term-next" href="{$ts_form_action|escape:'html':'UTF-8'}&amp;point={$ts_point|intval}">
						{l s='Next customer' d='Modules.Twizasolidarity.Admin'}
					</a>
				</div>
			</div>
		</div>
	{/if}

	<div class="ts-term-body">

		{* ── THE GRID ────────────────────────────────────────────────── *}
		<main class="ts-term-grid-wrap">
			{if $ts_point < 1}
				<div class="ts-term-choose">
					<p>{l s='Which showroom are you standing in?' d='Modules.Twizasolidarity.Admin'}</p>
					<div class="ts-term-points">
						{foreach from=$ts_points item=point}
							<a class="ts-term-point"
							   href="{$ts_form_action|escape:'html':'UTF-8'}&amp;point={$point.id_ts_sales_point|intval}">
								<strong>{if $point.name}{$point.name|escape:'html':'UTF-8'}{else}{$point.code|escape:'html':'UTF-8'}{/if}</strong>
								<span>{$point.code|escape:'html':'UTF-8'}</span>
							</a>
						{/foreach}
					</div>
					{if $ts_points|@count == 0}
						<p class="ts-term-empty">
							{l s='No showroom may open a counter. A place can sell over a counter only when it is active and declares that it sells in store.' d='Modules.Twizasolidarity.Admin'}
						</p>
					{/if}
				</div>
			{elseif $ts_shelf|@count == 0}
				<div class="ts-term-empty">
					{if $ts_search}
						{l s='Nothing on this shelf matches that.' d='Modules.Twizasolidarity.Admin'}
					{else}
						{l s='Nothing on this shelf can be sold right now. Stock that is quarantined, blocked or expired is deliberately not offered.' d='Modules.Twizasolidarity.Admin'}
					{/if}
				</div>
			{else}
				<div class="ts-term-grid">
					{foreach from=$ts_shelf item=line}
						{* THE WHOLE TILE IS THE BUTTON. A cashier is aiming while looking
						   at a customer, not at the screen — a small « add » control in a
						   corner is a control they will miss. *}
						<form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}"
						      class="ts-term-tile{if !$line.sellable_in_catalogue} is-blocked{/if}">
							<input type="hidden" name="point" value="{$ts_point|intval}">
							<input type="hidden" name="id_product" value="{$line.id_product|intval}">
							<input type="hidden" name="id_product_attribute" value="{$line.id_product_attribute|intval}">
							<button type="submit" name="submitTsTermAdd" class="ts-term-tap"
							        {if !$line.sellable_in_catalogue}disabled{/if}>
							<div class="ts-term-shot">
								{if $line.image}
									<img src="{$line.image|escape:'html':'UTF-8'}"
									     alt="{$line.name|escape:'html':'UTF-8'}" loading="lazy">
								{else}
									{* A tile with no photograph is still a tile. An article a
									   cashier cannot find because nobody uploaded a picture is
									   worse than a grey square with its name on it. *}
									<div class="ts-term-noshot" aria-hidden="true"></div>
								{/if}
								<span class="ts-term-left">{$line.sellable|intval}</span>
							</div>

							<div class="ts-term-label">
								<h3>{$line.name|escape:'html':'UTF-8'}</h3>
								{if $line.combination}
									<span class="ts-term-variant">{$line.combination|escape:'html':'UTF-8'}</span>
								{/if}
								<strong class="ts-term-price">
									{if $line.unit !== null}
										{displayPrice price=$line.unit currency=$ts_currency->id}
									{else}
										<span class="ts-term-noprice">{l s='no price' d='Modules.Twizasolidarity.Admin'}</span>
									{/if}
								</strong>
							</div>

							</button>

							{if !$line.sellable_in_catalogue}
								<span class="ts-term-warn">{l s='switched off in the catalogue' d='Modules.Twizasolidarity.Admin'}</span>
							{/if}
						</form>
					{/foreach}
				</div>
			{/if}
		</main>

		{* ── THE BASKET PANE ──────────────────────────────────────────
		   Pinned, and empty until T3. It says what it is rather than
		   pretending: a pane that looked ready and did nothing would send a
		   cashier tapping tiles and wondering what was broken. *}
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
									{else}
										{* At one, « − » removes rather than refusing. A quantity of
										   zero is not a removal to the service, and it should not be
										   a dead button to the cashier either. *}
										<button type="submit" name="submitTsTermRemove" aria-label="{l s='Remove' d='Modules.Twizasolidarity.Admin'}">−</button>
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
	</div>
</div>
