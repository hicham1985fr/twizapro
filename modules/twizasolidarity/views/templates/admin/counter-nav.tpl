{**
 * The three counter screens, with the showroom carried across.
 *
 * ONE PARTIAL, because the bar is the same statement on every screen: these
 * are the three places this معرض is worked from, and this is the one you are
 * standing in. Two copies of it would drift the first time one gained a
 * screen.
 *
 * `$ts_screens` is built by `CounterNavigation`, which is also the only thing
 * that knows what each screen calls the chosen showroom.
 *
 * The terminal does NOT include this: it renders with no admin chrome and no
 * bootstrap, and draws its own bar in its own stylesheet.
 *}
{if isset($ts_screens) && $ts_screens|@count > 1}
	<ul class="nav nav-tabs ts-counter-nav">
		{foreach from=$ts_screens item=screen}
			<li{if $screen.current} class="active"{/if}>
				{if $screen.current}
					{* The screen you are on is not a link. A tab that reloads the
					   page you are already reading is a promise it cannot keep. *}
					<a href="#" onclick="return false;" aria-current="page">{$screen.label|escape:'html':'UTF-8'}</a>
				{else}
					<a href="{$screen.url|escape:'html':'UTF-8'}">{$screen.label|escape:'html':'UTF-8'}</a>
				{/if}
			</li>
		{/foreach}
	</ul>
{/if}
