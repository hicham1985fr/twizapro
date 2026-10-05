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
      {* ADR-331 step 5 — explore by region: the regions and the univers of each, beside the map
         (the owner's drawing, cleaned on upload and on read; each region a link to its page). *}
      <section class="tw-explore{if $ts_map} tw-explore--map{/if}" aria-labelledby="tw-explore-title">
        <div class="tw-explore__text">
          <h2 class="tw-uv-h2" id="tw-explore-title">{l s='Explore Morocco region by region' d='Modules.Twizauniverse.Shop'}</h2>
          <p class="tw-explore__lead">{l s='Choose a region on the map or in the list: its page gathers its univers, its crafts and its creations.' d='Modules.Twizauniverse.Shop'}</p>
          <ul class="tw-explore__list">
            {foreach from=$ts_regions item=tsR}
              <li class="tw-explore__region{if $tsR.universes} is-on{/if}" data-region="{$tsR.code|escape:'html':'UTF-8'}">
                <a class="tw-explore__name" href="{$tsR.url|escape:'html':'UTF-8'}">{$tsR.name|escape:'html':'UTF-8'}</a>
                <span class="tw-explore__count">{l s='%count% creation(s)' d='Modules.Twizauniverse.Shop' sprintf=['%count%' => $tsR.products]}</span>
                {if $tsR.links}
                  <ul class="tw-explore__univers">
                    {foreach from=$tsR.links item=tsL}<li><a href="{$tsL.url|escape:'html':'UTF-8'}">{$tsL.name|escape:'html':'UTF-8'}</a></li>{/foreach}
                  </ul>
                {/if}
              </li>
            {/foreach}
          </ul>
        </div>
        {if $ts_map}
          <figure class="tw-map" data-tw-map>
            {$ts_map nofilter}
            <figcaption class="tw-map__legend">
              <span><span class="tw-map__key is-on"></span> {l s='With univers' d='Modules.Twizauniverse.Shop'}</span>
              <span><span class="tw-map__key is-off"></span> {l s='No univers yet' d='Modules.Twizauniverse.Shop'}</span>
            </figcaption>
            {if $ts_map_credit.text}
              <p class="tw-map__credit">{if $ts_map_credit.url}<a href="{$ts_map_credit.url|escape:'html':'UTF-8'}" rel="noopener license" target="_blank">{$ts_map_credit.text|escape:'html':'UTF-8'}</a>{else}{$ts_map_credit.text|escape:'html':'UTF-8'}{/if}</p>
            {/if}
            <div class="tw-map__tip" aria-hidden="true" hidden></div>
          </figure>
        {/if}
      </section>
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
