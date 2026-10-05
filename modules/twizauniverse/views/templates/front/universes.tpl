{**
 * TWIZA Universe — every univers, by region (ADR-331 step 2).
 *
 * Until the map of Morocco arrives (step 5): the regions in order, each with
 * the univers drawn in it. « Maroc », the whole country, leads to the
 * Marketplace.
 *}
{extends file='page.tpl'}

{block name='page_content_container'}
  <section id="content" class="page-content tw-uv-index">
    <header class="tw-uv-index__head">
      <h1 class="tw-uv-index__title">{l s='Our univers' d='Modules.Twizauniverse.Shop'}</h1>
      <p class="tw-uv-index__lead">{l s='Each univers is a territory and the craft it is known for. Browse them region by region.' d='Modules.Twizauniverse.Shop'}</p>
      {if $ts_universe_root}
        <a class="tw-uv-index__all" href="{$ts_universe_root.url|escape:'html':'UTF-8'}">{l s='All of Morocco: every creation' d='Modules.Twizauniverse.Shop'}</a>
      {/if}
    </header>

    {if $ts_regions}
      <nav class="tw-uv-regions" aria-label="{l s='The regions' d='Modules.Twizauniverse.Shop'}">
        <h2 class="tw-uv-h2">{l s='The regions' d='Modules.Twizauniverse.Shop'}</h2>
        <ul class="tw-place-links">
          {foreach from=$ts_regions item=tsR}<li><a href="{$tsR.url|escape:'html':'UTF-8'}">{$tsR.name|escape:'html':'UTF-8'}</a></li>{/foreach}
        </ul>
      </nav>
    {/if}

    {foreach from=$ts_universe_groups item=tsG}
      <section class="tw-uv-region">
        <h2 class="tw-uv-h2">{if $tsG.url}<a href="{$tsG.url|escape:'html':'UTF-8'}">{$tsG.name|escape:'html':'UTF-8'}</a>{else}{$tsG.name|escape:'html':'UTF-8'}{/if}</h2>
        <ul class="tw-uv-cards">
          {foreach from=$tsG.universes item=tsU}
            <li>{include file='module:twizauniverse/views/templates/front/_card.tpl' card=$tsU}</li>
          {/foreach}
        </ul>
      </section>
    {foreachelse}
      <p class="tw-uv-index__empty">{l s='The univers are being prepared.' d='Modules.Twizauniverse.Shop'}</p>
    {/foreach}
  </section>
{/block}
