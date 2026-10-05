{**
 * TWIZA Universe — a region's or a city's page: the ONE template (ADR-331 §6).
 *
 * Top to bottom: the place (photo, where it lies, name, line, counts), its
 * story, its univers, its crafts and know-how, its creations (the shop's
 * own listing: sorting, paging, cards), then its cities or its neighbours
 * and the regions around. A part with nothing in it is not drawn — and a
 * place with no product shows no empty listing. No partner is named:
 * they are counted.
 *
 * The map of step 5 will take its place under the hero when the SVG comes.
 *}
{extends file='catalog/listing/product-list.tpl'}

{block name='content'}
  <section id="main" class="tw-place">

    <header id="js-product-list-header" class="tw-uv-hero tw-place-hero{if $ts_place.image} tw-uv-hero--photo{/if}">
      {if $ts_place.image}
        <div class="tw-uv-hero__photo"><img src="{$ts_place.image|escape:'html':'UTF-8'}" alt="" loading="eager"></div>
      {/if}
      <div class="tw-uv-hero__text">
        <p class="tw-uv-hero__region">
          {if $ts_place.level == 'region'}{l s='Region' d='Modules.Twizauniverse.Shop'}{else}{$ts_place.where|escape:'html':'UTF-8'}{/if}
        </p>
        <h1 class="tw-uv-hero__title">{$ts_place.name|escape:'html':'UTF-8'}</h1>
        {if $ts_place.tagline}<p class="tw-uv-hero__line">{$ts_place.tagline|escape:'html':'UTF-8'}</p>{/if}
        <ul class="tw-place-counts">
          {if $ts_place.count}<li>{l s='%count% creation(s)' d='Modules.Twizauniverse.Shop' sprintf=['%count%' => $ts_place.count]}</li>{/if}
          {if $ts_place.partners}<li>{l s='Partners: %count%' d='Modules.Twizauniverse.Shop' sprintf=['%count%' => $ts_place.partners]}</li>{/if}
          {if $ts_place.universes}<li>{l s='Univers: %count%' d='Modules.Twizauniverse.Shop' sprintf=['%count%' => $ts_place.universes|@count]}</li>{/if}
        </ul>
        {if $ts_place.parent}
          <p class="tw-uv-hero__meta"><a href="{$ts_place.parent.url|escape:'html':'UTF-8'}">{l s='The region: %name%' d='Modules.Twizauniverse.Shop' sprintf=['%name%' => $ts_place.parent.name]}</a></p>
        {/if}
      </div>
    </header>

    {if $ts_place.story}
      <section class="tw-uv-story">
        <h2 class="tw-uv-h2">{l s='The story' d='Modules.Twizauniverse.Shop'}</h2>
        <div class="tw-uv-story__text">{$ts_place.story nofilter}</div>
      </section>
    {/if}

    {if $ts_place.universes}
      <section class="tw-uv-inside">
        <h2 class="tw-uv-h2">{l s='Its univers' d='Modules.Twizauniverse.Shop'}</h2>
        <ul class="tw-uv-cards">
          {foreach from=$ts_place.universes item=tsU}
            <li>{include file='module:twizauniverse/views/templates/front/_card.tpl' card=$tsU}</li>
          {/foreach}
        </ul>
      </section>
    {/if}

    {if $ts_place.cards}
      <section class="tw-place-crafts">
        <h2 class="tw-uv-h2">{l s='Crafts and know-how' d='Modules.Twizauniverse.Shop'}</h2>
        <ul class="tw-place-crafts__list">
          {foreach from=$ts_place.cards item=tsC}
            <li class="tw-place-craft">
              {if $tsC.image}<span class="tw-place-craft__photo"><img src="{$tsC.image|escape:'html':'UTF-8'}" alt="" loading="lazy"></span>{/if}
              {if $tsC.title}<h3 class="tw-place-craft__title">{$tsC.title|escape:'html':'UTF-8'}</h3>{/if}
              {if $tsC.text}<div class="tw-place-craft__text">{$tsC.text nofilter}</div>{/if}
            </li>
          {/foreach}
        </ul>
      </section>
    {/if}

    {if $listing.products|count}
      <section id="products" class="tw-place-products">
        <h2 class="tw-uv-h2">{l s='Creations of %place%' d='Modules.Twizauniverse.Shop' sprintf=['%place%' => $ts_place.name]}</h2>
        {include file='catalog/_partials/products-top.tpl' listing=$listing}
        {include file='catalog/_partials/products.tpl' listing=$listing productClass="col-xs-12 col-sm-6 col-xl-4"}
        {include file='catalog/_partials/products-bottom.tpl' listing=$listing}
      </section>
    {/if}

    {if $ts_place.cities}
      <section class="tw-place-near">
        <h2 class="tw-uv-h2">{if $ts_place.level == 'region'}{l s='Its towns and villages' d='Modules.Twizauniverse.Shop'}{else}{l s='Nearby' d='Modules.Twizauniverse.Shop'}{/if}</h2>
        <ul class="tw-place-links">
          {foreach from=$ts_place.cities item=tsP}
            <li><a href="{$tsP.url|escape:'html':'UTF-8'}">{$tsP.name|escape:'html':'UTF-8'} <span>{$tsP.count|intval}</span></a></li>
          {/foreach}
        </ul>
      </section>
    {/if}

    {if $ts_place.regions}
      <section class="tw-place-near">
        <h2 class="tw-uv-h2">{l s='The regions around' d='Modules.Twizauniverse.Shop'}</h2>
        <ul class="tw-place-links">
          {foreach from=$ts_place.regions item=tsP}
            <li><a href="{$tsP.url|escape:'html':'UTF-8'}">{$tsP.name|escape:'html':'UTF-8'}</a></li>
          {/foreach}
        </ul>
      </section>
    {/if}

    <p class="tw-place-back"><a href="{$ts_universe_index|escape:'html':'UTF-8'}">{l s='All univers' d='Modules.Twizauniverse.Shop'}</a></p>
  </section>
{/block}
