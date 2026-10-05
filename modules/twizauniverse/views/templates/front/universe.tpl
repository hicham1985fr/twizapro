{**
 * TWIZA Universe — one univers (ADR-331 step 2).
 *
 * The shop's own product-list layout, so sorting, paging and the cards are
 * the shop's; only the header is ours: the photo, the name, its region and
 * line, its story, and the univers that lie inside it. Every word of it is
 * the univers' own, edited in the module; an empty part is not drawn. No
 * maker is named.
 *}
{extends file='catalog/listing/product-list.tpl'}

{block name='product_list_header'}
  <header class="tw-uv-hero{if $ts_universe.image} tw-uv-hero--photo{/if}">
    {if $ts_universe.image}
      <div class="tw-uv-hero__photo"><img src="{$ts_universe.image|escape:'html':'UTF-8'}" alt="" loading="eager"></div>
    {/if}
    <div class="tw-uv-hero__text">
      {if $ts_universe.region}<p class="tw-uv-hero__region">{if $ts_universe.region_url}<a href="{$ts_universe.region_url|escape:'html':'UTF-8'}">{$ts_universe.region|escape:'html':'UTF-8'}</a>{else}{$ts_universe.region|escape:'html':'UTF-8'}{/if}</p>{/if}
      <h1 class="tw-uv-hero__title">{$ts_universe.name|escape:'html':'UTF-8'}</h1>
      {if $ts_universe.tagline}<p class="tw-uv-hero__line">{$ts_universe.tagline|escape:'html':'UTF-8'}</p>{/if}
      <p class="tw-uv-hero__meta">
        {l s='%count% creation(s)' d='Modules.Twizauniverse.Shop' sprintf=['%count%' => $ts_universe.count]}
        · <a href="{$ts_universe_index|escape:'html':'UTF-8'}">{l s='All univers' d='Modules.Twizauniverse.Shop'}</a>
      </p>
    </div>
  </header>

  {if $ts_universe.story}
    <section class="tw-uv-story">
      <h2 class="tw-uv-h2">{l s='The story' d='Modules.Twizauniverse.Shop'}</h2>
      <div class="tw-uv-story__text">{$ts_universe.story nofilter}</div>
    </section>
  {/if}

  {if $ts_universe_inside}
    <section class="tw-uv-inside">
      <h2 class="tw-uv-h2">{l s='Univers inside' d='Modules.Twizauniverse.Shop'}</h2>
      <ul class="tw-uv-cards">
        {foreach from=$ts_universe_inside item=tsU}
          <li>{include file='module:twizauniverse/views/templates/front/_card.tpl' card=$tsU}</li>
        {/foreach}
      </ul>
    </section>
  {/if}
{/block}
