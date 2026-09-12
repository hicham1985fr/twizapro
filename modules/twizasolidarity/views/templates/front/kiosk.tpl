{*
 * TWIZA Solidarity — the kiosk, front office.
 *
 * Built for a finger, not a mouse: large targets, one action per card, and no
 * step that needs a keyboard except the optional search.
 *
 * It says twice what it is — a LIST, not a reservation — because the one thing
 * a visitor could reasonably misunderstand here is whether the goods are being
 * held for them. They are not.
 *}
{extends file='page.tpl'}

{block name='page_content_container'}
<div class="ts-kiosk">

	{if !$ts_kiosk_ready}
		<div class="ts-kiosk-problem">
			<h1>{l s='This kiosk is not ready' d='Modules.Twizasolidarity.Shop'}</h1>
			<p>{$ts_kiosk_problem|escape:'html':'UTF-8'}</p>
			<p class="ts-kiosk-hint">
				{l s='A member of staff can register or re-activate this machine on the sales point page in the back office.' d='Modules.Twizasolidarity.Shop'}
			</p>
		</div>
	{else}

		<header class="ts-kiosk-head">
			<h1>{$ts_kiosk_point|escape:'html':'UTF-8'}</h1>
			<p>{l s='Choose what you like. Take the code to the counter to pay and collect.' d='Modules.Twizasolidarity.Shop'}</p>
		</header>

		{if $ts_kiosk_reference}
			{* The end of the journey, shown before everything else: a visitor
			   holding a code has finished and needs only to read it. *}
			<section class="ts-kiosk-done">
				<h2>{l s='Your list is ready' d='Modules.Twizasolidarity.Shop'}</h2>
				<p class="ts-kiosk-code">{$ts_kiosk_reference|escape:'html':'UTF-8'}</p>
				<p>{l s='Show this code at the counter. Nothing has been set aside — the articles are still on the shelf for other visitors until you pay.' d='Modules.Twizasolidarity.Shop'}</p>
				<form method="post" action="{$ts_kiosk_action|escape:'html':'UTF-8'}">
					<button type="submit" name="ts_kiosk_clear" class="ts-kiosk-btn ts-kiosk-btn-quiet">
						{l s='Start a new list' d='Modules.Twizasolidarity.Shop'}
					</button>
				</form>
			</section>
		{/if}

		{if $ts_kiosk_list.count > 0}
			<section class="ts-kiosk-list">
				<h2>
					{l s='Your list' d='Modules.Twizasolidarity.Shop'}
					<span class="ts-kiosk-count">{$ts_kiosk_list.units|intval}</span>
				</h2>
				<ul>
					{foreach from=$ts_kiosk_list.lines item=line}
						<li>
							<span class="ts-kiosk-qty">{$line.quantity|intval}×</span>
							{$line.name|escape:'html':'UTF-8'}
							{if $line.combination}<small>{$line.combination|escape:'html':'UTF-8'}</small>{/if}
						</li>
					{/foreach}
				</ul>
				<p class="ts-kiosk-warning">
					{l s='This is a list, not a reservation. The articles stay on the shelf until you pay at the counter.' d='Modules.Twizasolidarity.Shop'}
				</p>
				<form method="post" action="{$ts_kiosk_action|escape:'html':'UTF-8'}" class="ts-kiosk-actions">
					<button type="submit" name="ts_kiosk_submit" class="ts-kiosk-btn">
						{l s='Finish and get my code' d='Modules.Twizasolidarity.Shop'}
					</button>
					<button type="submit" name="ts_kiosk_clear" class="ts-kiosk-btn ts-kiosk-btn-quiet">
						{l s='Empty the list' d='Modules.Twizasolidarity.Shop'}
					</button>
				</form>
			</section>
		{/if}

		<form method="get" action="{$ts_kiosk_action|escape:'html':'UTF-8'}" class="ts-kiosk-search">
			<input type="hidden" name="device" value="{$ts_kiosk_device.device_key|escape:'html':'UTF-8'}">
			<input type="search" name="q" value="{$ts_kiosk_search|escape:'html':'UTF-8'}"
			       placeholder="{l s='Search the showroom' d='Modules.Twizasolidarity.Shop'}"
			       aria-label="{l s='Search the showroom' d='Modules.Twizasolidarity.Shop'}">
			<button type="submit" class="ts-kiosk-btn ts-kiosk-btn-quiet">
				{l s='Search' d='Modules.Twizasolidarity.Shop'}
			</button>
			{if $ts_kiosk_search}
				<a class="ts-kiosk-btn ts-kiosk-btn-quiet" href="{$ts_kiosk_action|escape:'html':'UTF-8'}">
					{l s='Show everything' d='Modules.Twizasolidarity.Shop'}
				</a>
				<span class="ts-kiosk-matches">
					{l s='%1$d of %2$d' sprintf=[$ts_kiosk_matches, $ts_kiosk_total] d='Modules.Twizasolidarity.Shop'}
				</span>
			{/if}
		</form>

		{if $ts_kiosk_groups|@count == 0}
			<p class="ts-kiosk-empty">
				{if $ts_kiosk_search}
					{l s='Nothing here matches that.' d='Modules.Twizasolidarity.Shop'}
				{else}
					{l s='This showroom has nothing on its shelves today.' d='Modules.Twizasolidarity.Shop'}
				{/if}
			</p>
		{else}
			{foreach from=$ts_kiosk_groups item=group}
				<section class="ts-kiosk-group">
					<h2>{$group.name|escape:'html':'UTF-8'}</h2>
					<div class="ts-kiosk-grid">
						{foreach from=$group.lines item=line}
							<article class="ts-kiosk-card">
								{if $line.image}
									<img src="{$line.image|escape:'html':'UTF-8'}" alt="{$line.name|escape:'html':'UTF-8'}" loading="lazy">
								{else}
									<div class="ts-kiosk-noimage" aria-hidden="true"></div>
								{/if}
								<h3>{$line.name|escape:'html':'UTF-8'}</h3>
								{if $line.combination}
									<p class="ts-kiosk-combination">{$line.combination|escape:'html':'UTF-8'}</p>
								{/if}
								{if $line.suppliers}
									<p class="ts-kiosk-maker">
										{foreach from=$line.suppliers item=supplier name=mk}
											{if !$smarty.foreach.mk.first} · {/if}{$supplier|escape:'html':'UTF-8'}
										{/foreach}
									</p>
								{/if}
								<form method="post" action="{$ts_kiosk_action|escape:'html':'UTF-8'}">
									<input type="hidden" name="id_product" value="{$line.id_product|intval}">
									<input type="hidden" name="id_product_attribute" value="{$line.id_product_attribute|intval}">
									<label class="ts-kiosk-qty-label">
										{l s='How many' d='Modules.Twizasolidarity.Shop'}
										<select name="quantity">
											{foreach from=$line.choices item=n}
												<option value="{$n|intval}">{$n|intval}</option>
											{/foreach}
										</select>
									</label>
									<button type="submit" name="ts_kiosk_add" class="ts-kiosk-btn">
										{l s='Add' d='Modules.Twizasolidarity.Shop'}
									</button>
								</form>
							</article>
						{/foreach}
					</div>
				</section>
			{/foreach}
		{/if}

		{* ── WHAT THE REGION MAKES ──
		   The second half of a showroom. Deliberately after the shelf, visibly
		   different, and with no « Add » button: the module promises immediate
		   handover only, so anything not in the room cannot be promised at
		   all. Saying « ask at the counter » is the whole of what is true. *}
		{if $ts_kiosk_region|@count > 0 && !$ts_kiosk_search}
			<section class="ts-kiosk-region">
				<h2>{l s='Also made around here' d='Modules.Twizasolidarity.Shop'}</h2>
				<p class="ts-kiosk-region-note">
					{l s='These are not on the shelf today. Ask at the counter if one of them interests you.' d='Modules.Twizasolidarity.Shop'}
				</p>

				{foreach from=$ts_kiosk_region item=maker}
					<article class="ts-kiosk-maker-block">
						<h3>
							{$maker.name|escape:'html':'UTF-8'}
							<span class="ts-kiosk-maker-count">{$maker.products|@count}</span>
						</h3>
						<div class="ts-kiosk-region-grid">
							{foreach from=$maker.products item=product}
								<div class="ts-kiosk-region-card">
									{if $product.image}
										<img src="{$product.image|escape:'html':'UTF-8'}" alt="{$product.name|escape:'html':'UTF-8'}" loading="lazy">
									{else}
										<div class="ts-kiosk-noimage" aria-hidden="true"></div>
									{/if}
									<p>{$product.name|escape:'html':'UTF-8'}</p>
								</div>
							{/foreach}
						</div>
					</article>
				{/foreach}
			</section>
		{/if}

	{/if}

</div>
{/block}