{extends file='page.tpl'}

{**
 * TWIZA — one cooperative.
 *
 * Built in the theme's `.twiza-home` design system (full-bleed bands, eyebrow,
 * .section-head, .btn, .products grid) so the page reads as part of the site
 * rather than as classic's default white panel. Page-specific components live
 * under `.coop-detail` (.cd-*) in views/css/front.css, RTL included.
 *
 * Three bands: 1 identity (cream) · 2 the créations (white) · 3 four other
 * cooperatives (cream).
 *
 * ⚠ THE LOGO IS A 250×250 SQUARE. 186 of the 195 uploaded cooperative images
 * are exactly 250×250 — they are logos, not photographs. The old markup put
 * them in a 720px-wide, 420px-tall frame with object-fit:cover, which upscaled
 * a logo 2.9× and then cropped it to landscape; that is what made this page
 * look broken. The medallion below is 132px (so the 250px file still has 2×
 * density in hand) and uses object-fit:contain on a white ground, so a square
 * logo is never cropped and never invented.
 *
 * ⚠ DO NOT override {block name='page_title'}. It is `{block name='page_title'
 * hide}` in classic's page.tpl — overriding it un-hides classic's own <header>
 * and the page then carries two <h1>. The <h1> here is the band's.
 *}

{* Full-bleed bands of their own — classic's "Accueil / …" crumb bar would sit
   above them in the layout container and reintroduce the boxed look. The band's
   own « Toutes les coopératives » link is the way back; getBreadcrumbLinks()
   still feeds the JSON-LD breadcrumb, so the schema is untouched. *}
{block name='breadcrumb'}{/block}

{block name='page_content'}
{assign var=cd_arrow value='<svg class="cd-arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>'}
{assign var=cd_back value='<svg class="cd-arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>'}
{assign var=cd_pin value='<svg class="cd-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>'}
{assign var=cd_bag value='<svg class="cd-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>'}

<div class="twiza-home coop-detail">

  {* An employee's preview of a partner a visitor may not see (ADR-303). *}
  {if !empty($ts_partner_preview)}
    <p class="cd-preview" role="status">{l s='Preview for TWIZA staff: this demonstration partner is not public, and visitors cannot open this page.' d='Modules.Twizasolidarity.Shop'}</p>
  {/if}

  {* ============ 1 · IDENTITÉ ============ *}
  <section class="section bg-cream cd-id">
    <div class="wrap">

      <a class="tlink cd-id__back" href="{$list_url|escape:'html':'UTF-8'}">
        {$cd_back nofilter}<span>{l s='Tous les partenaires' mod='twizasolidarity'}</span>
      </a>

      <div class="cd-id__grid">

        <aside class="cd-id__card">
          <img class="cd-id__logo"
               src="{$cooperative.image_url|escape:'html':'UTF-8'}"
               alt="{$cooperative.name|escape:'html':'UTF-8'}"
               width="132" height="132" loading="eager">
          <span class="cd-id__count">
            <b>{$products_count|intval}</b>
            <span>{if $cooperative.partner_makes_it}{if $products_count == 1}{l s='création en vente' mod='twizasolidarity'}{else}{l s='créations en vente' mod='twizasolidarity'}{/if}{else}{if $products_count == 1}{l s='produit en vente' mod='twizasolidarity'}{else}{l s='produits en vente' mod='twizasolidarity'}{/if}{/if}</span>
          </span>
        </aside>

        <div class="cd-id__text">
          {* « cette coopérative » was a literal here too, and for the one
             reseller in the directory it was simply false. Since 2026-09-27
             every partner is « ce partenaire » (owner, Profils Twiza.xlsx), so
             the two branches this used to need are one. Assigned once, because
             the include takes it twice. *}
          {assign var=ts_partner_badge_heading value={l s='Ce que TWIZA dit de ce partenaire' d='Modules.Twizasolidarity.Shop'}}
          {* The eyebrow used to be this literal, on all 196 pages. 76 of those
             partners never declared they were a cooperative — the label now
             follows what the record says, and says nothing when nobody has. *}
          <span class="eyebrow cd-diamond">{$cooperative.partner_label|escape:'html':'UTF-8'}</span>
          <h1>{$cooperative.name|escape:'html':'UTF-8'}</h1>

          {* F6 — WHO MADE IT, when this partner did not.

             Printed only for a declared intermediary with a producer on
             record. A partner that makes its own goods never reaches here:
             « fabriqué par » under a cooperative that made the thing itself
             would suggest somebody else was involved.

             And an intermediary with NOTHING on record prints nothing —
             which is the honest state, and the one ADR-291 now stops from
             reaching an approved offer in the first place. *}
          {if !empty($cooperative.partner_producer_name)}
            <p class="cd-id__maker">
              {l s='Produits fabriqués par' mod='twizasolidarity'}
              <strong>{$cooperative.partner_producer_name|escape:'html':'UTF-8'}</strong>
            </p>
          {/if}

          {if !empty($cooperative.territoire_name)}
            <span class="cd-chip">{$cd_pin nofilter}{$cooperative.territoire_name|escape:'html':'UTF-8'}</span>
          {/if}

          {* TWIZA badges FOR THIS COOPERATIVE — the one surface where a
             cooperative badge describes the thing it is standing next to.
             Introduced in words, because « تعاونية موثَّقة » on its own does
             not say WHO verified it, and the answer is TWIZA rather than the
             cooperative: nobody here can publish a claim about themselves.

             THE HEADING NAMES THE SPEAKER, NOT THE ACT. « Vérifié par TWIZA »
             was written here first and was wrong: this list also carries
             DESCRIPTIONS — « coopérative féminine » is a fact, not something
             anybody certified — and one heading over both would have turned
             every description into a claim of verification. Whether a
             particular badge was verified is `BadgePublication`'s answer and
             is already why it is on the page at all. *}
          {include file='module:twizabadges/views/templates/hook/badges.tpl'
                   badges=$ts_cooperative_badges|default:[]
                   heading=$ts_partner_badge_heading
                   label=$ts_partner_badge_heading}

          {if !empty($cooperative.description)}
            <div class="cd-id__prose">{$cooperative.description nofilter}</div>
          {/if}

          <div class="cd-id__cta">
            {if $products_count}
              <a class="btn btn--solid" href="#cd-creations">{$cd_bag nofilter}<span>{if $cooperative.partner_makes_it}{l s='Voir ses créations' mod='twizasolidarity'}{else}{l s='Voir ses produits' mod='twizasolidarity'}{/if}</span></a>
            {/if}
            <a class="btn btn--ghost" href="{$list_url|escape:'html':'UTF-8'}"><span>{l s='Tous les partenaires' mod='twizasolidarity'}</span>{$cd_arrow nofilter}</a>
          </div>
        </div>

      </div>
    </div>
  </section>

  {* ============ 2 · SES CRÉATIONS ============ *}
  <section class="section bg-white cd-prod" id="cd-creations">
    <div class="wrap">

      <div class="section-head center">
        <span class="eyebrow cd-diamond center">{l s='Son savoir-faire' mod='twizasolidarity'}</span>
        <h2>{if $cooperative.partner_makes_it}{l s='Ses créations' mod='twizasolidarity'}{else}{l s='Ses produits' mod='twizasolidarity'}{/if}</h2>
        {if $products_count}
          <p>{if $cooperative.partner_makes_it}{l s='Les pièces que ce partenaire crée et propose aujourd\'hui sur TWIZA.' mod='twizasolidarity'}{else}{l s='Les pièces que ce partenaire propose aujourd\'hui sur TWIZA.' mod='twizasolidarity'}{/if}</p>
        {/if}
      </div>

      {if !empty($products)}
        {* The SAME partial every other listing on the site renders, so this grid
           cannot disagree with the Marketplace about what a product looks like:
           price, promo flag, Favoris heart and a real add-to-cart form. *}
        <div class="products cd-prod__grid">
          {foreach from=$products item=product}
            {include file='_partials/tw-product-card.tpl' product=$product}
          {/foreach}
        </div>
      {else}
        <div class="cd-empty">
          {$cd_bag nofilter}
          <p>{l s='Aucun produit assigné pour le moment.' mod='twizasolidarity'}</p>
          <a class="btn btn--ghost" href="{$list_url|escape:'html':'UTF-8'}"><span>{if $cooperative.partner_makes_it}{l s='Découvrir les autres partenaires' mod='twizasolidarity'}{else}{l s='Découvrir nos partenaires' mod='twizasolidarity'}{/if}</span>{$cd_arrow nofilter}</a>
        </div>
      {/if}

    </div>
  </section>

  {* ============ 3 · D'AUTRES COOPÉRATIVES ============ *}
  {if !empty($related_coops)}
    <section class="section bg-cream cd-more">
      <div class="wrap">

        <div class="cd-more__head">
          <div class="section-head">
            <span class="eyebrow cd-diamond">{l s='Continuer' mod='twizasolidarity'}</span>
            <h2>{if $cooperative.partner_makes_it}{l s='D\'autres partenaires' mod='twizasolidarity'}{else}{l s='Nos partenaires' mod='twizasolidarity'}{/if}</h2>
          </div>
          <a class="tlink" href="{$list_url|escape:'html':'UTF-8'}">
            <span>{l s='Voir tous les partenaires' mod='twizasolidarity'}</span>{$cd_arrow nofilter}
          </a>
        </div>

        <div class="cd-more__grid">
          {foreach from=$related_coops item=coop}
            <a class="cd-coop" href="{$coop.url|escape:'html':'UTF-8'}">
              <img class="cd-coop__logo" src="{$coop.image_url|escape:'html':'UTF-8'}"
                   alt="{$coop.name|escape:'html':'UTF-8'}" width="72" height="72" loading="lazy">
              <span class="cd-coop__name">{$coop.name|escape:'html':'UTF-8'}</span>
              <span class="cd-coop__n">{$coop.products_count|intval} {if $coop.products_count == 1}{l s='création' mod='twizasolidarity'}{else}{l s='créations' mod='twizasolidarity'}{/if}</span>
            </a>
          {/foreach}
        </div>

      </div>
    </section>
  {/if}

</div>
{/block}
