{**
 * TWIZA Universe — every univers, by region (ADR-331 step 2).
 *
 * The map of Morocco when the owner has uploaded one (step 5), the twelve
 * regions with their counts, then the univers region by region. « Maroc », the whole country, leads to the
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
        {if $ts_map}
          {* ADR-331 step 5: the owner's drawing, cleaned twice (on upload, on read); each region a link. *}
          <figure class="tw-map">
            {$ts_map nofilter}
            <figcaption class="tw-map__legend">
              <span class="tw-map__key is-on"></span> {l s='With univers' d='Modules.Twizauniverse.Shop'}
              <span class="tw-map__key is-off"></span> {l s='No univers yet' d='Modules.Twizauniverse.Shop'}
            </figcaption>
          </figure>
        {/if}
        <ul class="tw-place-links">
          {foreach from=$ts_regions item=tsR}<li><a href="{$tsR.url|escape:'html':'UTF-8'}"{if $tsR.universes} class="is-on"{/if}>{$tsR.name|escape:'html':'UTF-8'} <span>{$tsR.products|intval}</span></a></li>{/foreach}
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
