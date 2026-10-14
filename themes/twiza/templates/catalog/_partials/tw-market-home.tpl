{**
 * ADR-329 — the Marketplace page opened as Etsy opens its home.
 *
 * Every section arrives computed from the catalogue (`ts_market`, set by
 * twizatags — MarketplaceShowcase): the hero is the Marketplace category's
 * own name, description and photo, edited in BO ▸ Catalogue ▸ Catégories;
 * the collections, univers, featured block and best sellers are read from
 * what the shop holds and sells. No id and no copy of the catalogue is
 * written here — only the section headings and the three « Qu'est-ce que
 * TWIZA ? » columns, which state the shop's commerce facts (cash on delivery,
 * free delivery, Morocco only).
 *
 * The full listing with its filters follows this block, unchanged.
 * Logical properties throughout: Arabic mirrors by itself.
 *}
{if !empty($ts_market)}
{assign var=tsM value=$ts_market}
<div class="tw-mk container"{if $language.iso_code == 'ar'} dir="rtl"{/if}>

  {* ── 1 · the hero: the Marketplace's own words, and the featured collection ── *}
  <section class="tw-mk-hero">
    <div class="tw-mk-hero__main">
      <div class="tw-mk-hero__text">
        <h1 class="tw-mk-hero__title">{if $tsM.hero.text}{$tsM.hero.text|escape:'html':'UTF-8'}{else}{$tsM.hero.title|escape:'html':'UTF-8'}{/if}</h1>
        <a class="tw-mk-btn tw-mk-btn--light" href="{$tsM.all_url|escape:'html':'UTF-8'}">{l s='Explore the creations' d='Modules.Twizatags.Shop'}</a>
      </div>
      {if $tsM.hero.image}
        <div class="tw-mk-hero__photo"><img src="{$tsM.hero.image|escape:'html':'UTF-8'}" alt="" loading="eager"></div>
      {/if}
    </div>
    {if $tsM.hero.side}
      <a class="tw-mk-hero__side" href="{$tsM.hero.side.url|escape:'html':'UTF-8'}">
        {if $tsM.hero.side.image}<img src="{$tsM.hero.side.image|escape:'html':'UTF-8'}" alt="" loading="eager">{/if}
        <span class="tw-mk-hero__sidetext">
          <strong>{$tsM.hero.side.name|escape:'html':'UTF-8'}</strong>
          <span>{l s='Browse now' d='Modules.Twizatags.Shop'}</span>
        </span>
      </a>
    {/if}
  </section>

  {* ── 1b · recently viewed, as Etsy opens with it for a returning visitor
     (owner, 2026-10-12, Marketplace step 5). Empty and hidden here: filled
     by custom.4.js ▸ recentlyViewed from this browser's own memory of the
     product pages it opened, and left hidden when there is none or without
     JavaScript. « Effacer » forgets them. ── *}
  <section class="tw-mk-sec tw-mk-seen" id="tw-mk-seen" hidden aria-labelledby="tw-mk-seen-h">
    <div class="tw-mk-seen__head">
      <h2 class="tw-mk-h2" id="tw-mk-seen-h">{l s='Recently viewed' d='Modules.Twizatags.Shop'}</h2>
      <button type="button" class="tw-mk-seen__clear">{l s='Clear' d='Modules.Twizatags.Shop'}</button>
    </div>
    <ul class="tw-mk-row"></ul>
  </section>

  {* ── 2 · the collections, as big photos ── *}
  {if $tsM.interests}
    <section class="tw-mk-sec">
      <h2 class="tw-mk-h2">{l s='Our collections in the spotlight' d='Modules.Twizatags.Shop'}</h2>
      <ul class="tw-mk-grid tw-mk-grid--4">
        {foreach from=$tsM.interests item=tsC}
          <li>
            <a class="tw-mk-tile" href="{$tsC.url|escape:'html':'UTF-8'}">
              <span class="tw-mk-tile__photo tw-mk-tile__photo--tall">{if $tsC.image}<img src="{$tsC.image|escape:'html':'UTF-8'}" alt="" loading="lazy">{/if}</span>
              <span class="tw-mk-tile__name">{$tsC.name|escape:'html':'UTF-8'}</span>
            </a>
          </li>
        {/foreach}
      </ul>
    </section>
  {/if}

  {* ── 3 · the univers of the territories — twiza.ma's world cards (white,
     a thin line, name, a second line, the arrow in a cream disc that turns
     orange), rectangles as on twiza.ma, three to a row (owner, 2026-10-14;
     square at first, then the owner chose twiza.ma's shape). The second line is the univers' description, as on
     twiza.ma; without one, the count of creations — Arabic counts take their
     own forms (1, 2, 3–10, 11+). ── *}
  {if $tsM.universes}
    <section class="tw-mk-sec">
      <h2 class="tw-mk-h2">{l s='The univers of our territories' d='Modules.Twizatags.Shop'}</h2>
      <ul class="tw-mk-unis">
        {foreach from=$tsM.universes item=tsU}
          <li>
            <a class="tw-mk-uni" href="{$tsU.url|escape:'html':'UTF-8'}">
              <span class="tw-mk-uni__media">{if $tsU.image}<img src="{$tsU.image|escape:'html':'UTF-8'}" alt="" loading="lazy">{/if}</span>
              <span class="tw-mk-uni__foot">
                <span class="tw-mk-uni__body">
                  <span class="tw-mk-uni__name">{$tsU.name|escape:'html':'UTF-8'}</span>
                  {if !empty($tsU.desc)}
                    <span class="tw-mk-uni__desc">{$tsU.desc|escape:'html':'UTF-8'}</span>
                  {elseif !empty($tsU.count)}
                    <span class="tw-mk-uni__count">{if $tsU.count == 1}{l s='One creation' d='Modules.Twizatags.Shop'}{elseif $tsU.count == 2}{l s='Two creations' d='Modules.Twizatags.Shop'}{elseif $tsU.count <= 10}{l s='%count% creations' sprintf=['%count%' => $tsU.count] d='Modules.Twizatags.Shop'}{else}{l s='%count% creations, eleven or more' sprintf=['%count%' => $tsU.count] d='Modules.Twizatags.Shop'}{/if}</span>
                  {/if}
                </span>
                <span class="tw-mk-uni__go" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></span>
              </span>
            </a>
          </li>
        {/foreach}
      </ul>
    </section>
  {/if}

  {* ── 4 · one collection opened: three Types, six products ── *}
  {if $tsM.featured.tiles || $tsM.featured.products}
    <section class="tw-mk-sec tw-mk-feat">
      <div class="tw-mk-feat__head">
        <h2 class="tw-mk-h2 tw-mk-h2--big">{$tsM.featured.name|escape:'html':'UTF-8'}</h2>
        <a class="tw-mk-btn tw-mk-btn--soft" href="{$tsM.featured.url|escape:'html':'UTF-8'}">{l s='See the whole collection' d='Modules.Twizatags.Shop'}</a>
      </div>
      <ul class="tw-mk-feat__tiles">
        {foreach from=$tsM.featured.tiles item=tsT}
          <li>
            <a class="tw-mk-over" href="{$tsT.url|escape:'html':'UTF-8'}">
              {if $tsT.image}<img src="{$tsT.image|escape:'html':'UTF-8'}" alt="" loading="lazy">{/if}
              <span class="tw-mk-over__label">{$tsT.name|escape:'html':'UTF-8'}</span>
            </a>
          </li>
        {/foreach}
      </ul>
      {if $tsM.featured.products}
        <ul class="tw-mk-thumbs">
          {foreach from=$tsM.featured.products item=tsP}
            <li>
              <a class="tw-mk-thumb" href="{$tsP.url|escape:'html':'UTF-8'}" title="{$tsP.name|escape:'html':'UTF-8'}">
                {if $tsP.image}<img src="{$tsP.image|escape:'html':'UTF-8'}" alt="{$tsP.name|escape:'html':'UTF-8'}" loading="lazy">{/if}
                <span class="tw-mk-price">{$tsP.price|escape:'html':'UTF-8'}</span>
              </a>
            </li>
          {/foreach}
        </ul>
      {/if}
    </section>
  {/if}

  {* ── 5 · the most bought ── *}
  {if $tsM.bestsellers}
    <section class="tw-mk-sec">
      <h2 class="tw-mk-h2">{l s='Most wanted' d='Modules.Twizatags.Shop'}</h2>
      <ul class="tw-mk-row">
        {foreach from=$tsM.bestsellers item=tsP}
          <li>
            <a class="tw-mk-card" href="{$tsP.url|escape:'html':'UTF-8'}">
              <span class="tw-mk-card__photo">{if $tsP.image}<img src="{$tsP.image|escape:'html':'UTF-8'}" alt="" loading="lazy">{/if}</span>
              <span class="tw-mk-card__name">{$tsP.name|escape:'html':'UTF-8'}</span>
              <span class="tw-mk-card__price">
                <strong>{$tsP.price|escape:'html':'UTF-8'}</strong>
                {if $tsP.has_discount}<s>{$tsP.regular_price|escape:'html':'UTF-8'}</s>{/if}
              </span>
            </a>
          </li>
        {/foreach}
      </ul>
    </section>
  {/if}

  {* ── 6 · what TWIZA is: the shop's commerce facts, nothing more ── *}
  <section class="tw-mk-sec tw-mk-why">
    <h2 class="tw-mk-h2 tw-mk-h2--big">{l s='What is TWIZA?' d='Modules.Twizatags.Shop'}</h2>
    <div class="tw-mk-why__cols">
      <div>
        <h3>{l s='Created in Morocco' d='Modules.Twizatags.Shop'}</h3>
        <p>{l s='Every creation comes from Moroccan artisans, cooperatives and production units, and from the know-how of their territories.' d='Modules.Twizatags.Shop'}</p>
      </div>
      <div>
        <h3>{l s='A solidarity model' d='Modules.Twizatags.Shop'}</h3>
        <p>{l s='For each product, TWIZA calls on the artisans and cooperatives of its speciality to supply it, so that the opportunities reach many producers rather than one.' d='Modules.Twizatags.Shop'}</p>
      </div>
      <div>
        <h3>{l s='Delivered across Morocco' d='Modules.Twizatags.Shop'}</h3>
        <p>{l s='Delivery is free everywhere in Morocco, and you pay in cash on delivery.' d='Modules.Twizatags.Shop'}</p>
      </div>
    </div>
  </section>

  <h2 class="tw-mk-h2 tw-mk-all">{l s='All creations' d='Modules.Twizatags.Shop'}</h2>
</div>
{/if}
