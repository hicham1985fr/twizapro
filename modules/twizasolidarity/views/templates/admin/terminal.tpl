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
<div class="ts-terminal" dir="{$ts_dir|default:'rtl'|escape:'html':'UTF-8'}"
     data-endpoint="{$ts_form_action|escape:'html':'UTF-8'}"
     data-point="{$ts_point|intval}">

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
		<details class="ts-term-till ts-term-drawer {if $ts_till.open}is-open{else}is-shut{/if}">
			<summary>
				<span class="ts-term-dot"></span>
				{if $ts_till.open}
					{l s='Drawer open' d='Modules.Twizasolidarity.Admin'}
					<strong>{displayPrice price=$ts_till.expected currency=$ts_currency->id}</strong>
				{elseif $ts_till_mandatory}
					{l s='No drawer — selling is blocked' d='Modules.Twizasolidarity.Admin'}
				{else}
					{l s='No drawer — sales will not be counted' d='Modules.Twizasolidarity.Admin'}
				{/if}
			</summary>

			{if $ts_point > 0}
				<form method="post" class="ts-term-drawer-form"
				      action="{$ts_form_action|escape:'html':'UTF-8'}">
					<input type="hidden" name="point" value="{$ts_point|intval}">

					{if $ts_till.open}
						{* THE EXPECTATION IS NOT POSTED. The service recomputes it
						   from the session's own movements; a screen that sent back
						   the figure it displayed would be checking itself. *}
						<label for="ts-term-counted">{l s='Counted in the drawer' d='Modules.Twizasolidarity.Admin'}</label>
						<input type="text" id="ts-term-counted" name="till_counted"
						       inputmode="decimal" autocomplete="off" spellcheck="false">

						{* Only needed when the count differs, and the refusal says by
						   how much before it asks — nobody can explain a difference
						   they have not been shown. *}
						<label for="ts-term-reason">{l s='Reason, if it differs' d='Modules.Twizasolidarity.Admin'}</label>
						<input type="text" id="ts-term-reason" name="till_reason"
						       autocomplete="off">

						<button type="submit" name="submitTsTermTillClose">
							{l s='Close the drawer' d='Modules.Twizasolidarity.Admin'}
						</button>
					{else}
						<label for="ts-term-float">{l s='Cash in the drawer now' d='Modules.Twizasolidarity.Admin'}</label>
						<input type="text" id="ts-term-float" name="till_opening_float"
						       inputmode="decimal" autocomplete="off" spellcheck="false">

						<button type="submit" name="submitTsTermTillOpen">
							{l s='Open the drawer' d='Modules.Twizasolidarity.Admin'}
						</button>
					{/if}
				</form>
			{/if}
		</details>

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

		{* ── THE WAY OUT ──
		   This page renders with no admin chrome: no menu, no breadcrumb, no
		   back button of any kind. `ts_back` was assigned by the controller
		   and used by NOTHING, so a cashier who opened the terminal could
		   only leave it by editing the address bar.

		   The links carry the showroom, in whatever each screen calls it —
		   `CounterNavigation` knows, and nothing here has to. *}
		{if isset($ts_screens)}
			<nav class="ts-term-exit" aria-label="{l s='Other screens' d='Modules.Twizasolidarity.Admin'}">
				{foreach from=$ts_screens item=screen}
					{if !$screen.current}
						<a href="{$screen.url|escape:'html':'UTF-8'}">{$screen.label|escape:'html':'UTF-8'}</a>
					{/if}
				{/foreach}
			</nav>
		{/if}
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
						{* A LINK, and it stays one. `data-print-receipt` is what the
						   script looks for; with no script the browser follows the
						   href and the cashier prints the page. The enhancement is
						   that the terminal does not go anywhere. *}
						<a class="ts-term-fallback" data-print-receipt
						   data-order="{$ts_sold.id_order|intval}"
						   href="{$ts_sold.receipt|escape:'html':'UTF-8'}">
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

	<div class="ts-term-shout" data-shout hidden role="status" aria-live="polite"></div>

	<div class="ts-term-body">

		{* ── THE GRID ────────────────────────────────────────────────── *}
		<main class="ts-term-grid-wrap">
			{if $ts_point > 0}
				{* ── WHAT THE CASHIER IS LOOKING AT ──
				   Links, not a script: each scope is a real address a machine at
				   the counter can be left sitting on. The search travels with the
				   scope, because a cashier who typed a word and switched grids was
				   looking for the same thing somewhere else. *}
				<nav class="ts-term-scopes" aria-label="{l s='What to show' d='Modules.Twizasolidarity.Admin'}">
					{foreach from=['shelf', 'region', 'country', 'waiting'] item=scope}
						<a class="ts-term-scope{if $ts_scope == $scope} is-on{/if}"
						   {if $ts_scope == $scope}aria-current="page"{/if}
						   href="{$ts_form_action|escape:'html':'UTF-8'}&amp;point={$ts_point|intval}&amp;scope={$scope|escape:'html':'UTF-8'}{if $ts_search}&amp;q={$ts_search|escape:'url'}{/if}">
							{if $scope == 'shelf'}{l s='On this shelf' d='Modules.Twizasolidarity.Admin'}
							{elseif $scope == 'region'}{l s='In this region' d='Modules.Twizasolidarity.Admin'}
							{elseif $scope == 'country'}{l s='Across Morocco' d='Modules.Twizasolidarity.Admin'}
							{else}{l s='Waiting to be collected' d='Modules.Twizasolidarity.Admin'}{/if}
							{* THE WAITING COUNT SHOWS ON EVERY TAB, and the others only on
							   their own: a customer standing there whose order came in is
							   the one number a cashier must see without clicking. *}
							{if $scope == 'waiting'}
								{if $ts_waiting|@count > 0}
									<span class="ts-term-scope-n is-waiting">{$ts_waiting|@count}</span>
								{/if}
							{elseif $ts_scope == $scope}
								<span class="ts-term-scope-n">{if $scope == 'shelf'}{$ts_shelf|@count}{else}{$ts_browse_count|intval}{/if}</span>
							{/if}
						</a>
					{/foreach}
				</nav>
			{/if}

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
			{elseif $ts_scope == 'waiting'}
				{* ── PAID ON COLLECTION (D-T5) ──
				   Nothing was taken when the order was placed, so the money is
				   taken here — through the same three boxes the tender pad uses,
				   read by the same `PostedTender`. A second way of reading what
				   a customer handed over is a second way of being wrong. *}
				{if $ts_waiting|@count == 0}
					<div class="ts-term-empty">
						{l s='Nothing is waiting to be collected here.' d='Modules.Twizasolidarity.Admin'}
					</div>
				{else}
					<div class="ts-term-queue">
						{foreach from=$ts_waiting item=order}
							<article class="ts-term-held">
								<header>
									<strong>{$order.code|escape:'html':'UTF-8'}</strong>
									<span class="ts-term-held-when">{$order.created_at|escape:'html':'UTF-8'}</span>
								</header>

								<ul class="ts-term-held-lines">
									{foreach from=$order.lines item=line}
										<li>{$line.planned_quantity|intval} × {$line.name|escape:'html':'UTF-8'}</li>
									{/foreach}
								</ul>

								{* WHERE THE GOODS ARE, said plainly: until somebody moves
								   them the cashier has nothing to hand over, and the screen
								   must not let them find that out with a customer waiting. *}
								<p class="ts-term-held-where">
									{l s='Held at' d='Modules.Twizasolidarity.Admin'}
									<code>{$order.held_at_code|escape:'html':'UTF-8'}</code>
								</p>

								<form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}"
								      class="ts-term-collect">
									<input type="hidden" name="point" value="{$ts_point|intval}">
									<input type="hidden" name="scope" value="waiting">
									<input type="hidden" name="id_ts_order_fulfillment"
									       value="{$order.id_ts_order_fulfillment|intval}">

									<label>{l s='Cash' d='Modules.Twizasolidarity.Admin'}
										<input type="text" name="tender_cash" inputmode="decimal"
										       autocomplete="off" spellcheck="false">
									</label>
									<label>{l s='Card' d='Modules.Twizasolidarity.Admin'}
										<input type="text" name="tender_card" inputmode="decimal"
										       autocomplete="off" spellcheck="false">
									</label>

									<button type="submit" name="submitTsTermCollect">
										{l s='Hand it over' d='Modules.Twizasolidarity.Admin'}
									</button>
								</form>
							</article>
						{/foreach}
					</div>
				{/if}
			{elseif $ts_scope != 'shelf'}
				{* ── BROWSE ONLY (D-T2) ──
				   A counter hands over what is in the room. These tiles are NOT
				   forms and carry no button, because a control that looks tappable
				   and refuses is worse than no control: the cashier taps it in
				   front of a customer. Selling one of these is an order collected
				   later, which is T7 and does not exist yet. *}
				<p class="ts-term-browse-note">
					{if $ts_scope == 'region'}
						{l s='Made in this region and not in this room. You cannot hand these over here — what you can tell the customer is who makes them.' d='Modules.Twizasolidarity.Admin'}
					{else}
						{l s='Made somewhere in Morocco and not in this room. You cannot hand these over here — what you can tell the customer is who makes them.' d='Modules.Twizasolidarity.Admin'}
					{/if}
				</p>

				{if $ts_browse|@count == 0}
					<div class="ts-term-empty">
						{if $ts_search}
							{l s='Nothing here matches that.' d='Modules.Twizasolidarity.Admin'}
						{elseif $ts_scope == 'region'}
							{* Casablanca's own region has no approved offer at all, so
							   this is a real state and not a failure. *}
							{l s='No cooperative in this region has anything approved yet. Try across Morocco.' d='Modules.Twizasolidarity.Admin'}
						{else}
							{l s='Nothing is approved anywhere yet beyond what is already on this shelf.' d='Modules.Twizasolidarity.Admin'}
						{/if}
					</div>
				{else}
					<div class="ts-term-grid">
						{foreach from=$ts_browse item=line}
							<article class="ts-term-tile is-browse">
								<div class="ts-term-shot">
									{if $line.image}
										<img src="{$line.image|escape:'html':'UTF-8'}"
										     alt="{$line.name|escape:'html':'UTF-8'}" loading="lazy">
									{else}
										<div class="ts-term-noshot" aria-hidden="true"></div>
									{/if}
								</div>

								<div class="ts-term-label">
									<h3>{$line.name|escape:'html':'UTF-8'}</h3>
									{if $line.maker}
										<span class="ts-term-maker">{$line.maker|escape:'html':'UTF-8'}</span>
									{/if}
									{if $line.elsewhere}
										<span class="ts-term-elsewhere">{l s='another region' d='Modules.Twizasolidarity.Admin'}</span>
									{/if}
								</div>

								{* ── ORDER IT, ONLY IF SOMEBODY HAS ONE (D-T4) ──
								   An approved offer means a cooperative CAN supply it, not
								   that a unit exists. Twenty of the thirty-five a Casablanca
								   cashier can point at exist nowhere, and a button on those
								   would promise what nobody has.

								   The tile is still an <article>: the FORM sits inside it and
								   holds one named button, so what is tappable is the button
								   and not the picture. The shelf's tiles are the opposite on
								   purpose — there the whole tile sells, because a cashier is
								   aiming at speed; here they are making a promise. *}
								{if $line.orderable}
									<form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}"
									      class="ts-term-order">
										<input type="hidden" name="point" value="{$ts_point|intval}">
										<input type="hidden" name="id_product" value="{$line.id_product|intval}">
										<input type="hidden" name="id_product_attribute" value="0">
										<button type="submit" name="submitTsTermPickup">
											{l s='Order for collection' d='Modules.Twizasolidarity.Admin'}
										</button>
									</form>
								{else}
									<span class="ts-term-nowhere">
										{l s='nobody has one yet' d='Modules.Twizasolidarity.Admin'}
									</span>
								{/if}
							</article>
						{/foreach}
					</div>
				{/if}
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
		{* One markup, two renders — the page and the AJAX answer. *}
		{include file="$ts_basket_partial"}
	</div>
</div>
