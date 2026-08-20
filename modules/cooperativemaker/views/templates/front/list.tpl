{extends file='page.tpl'}

{* Artisans & Coopératives — landing built in the theme's .twiza-home design system.
   Copy + photos are BO-editable (module Configure); icons are positional here. *}

{* This is a full landing page — suppress the default "Accueil / …" breadcrumb. *}
{block name='breadcrumb'}{/block}

{block name='page_content'}
{assign var=L value=$landing}

{* ---- positional inline icons (Feather, MIT) ---- *}
{assign var=ic_users value='<svg class="cl-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>'}
{assign var=ic_userplus value='<svg class="cl-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/></svg>'}
{assign var=ic_pin value='<svg class="cl-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>'}
{assign var=ic_heart value='<svg class="cl-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.6 1-1a5.5 5.5 0 0 0 0-7.8z"/></svg>'}
{assign var=ic_shuffle value='<svg class="cl-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 3 21 3 21 8"/><line x1="4" y1="20" x2="21" y2="3"/><polyline points="21 16 21 21 16 21"/><line x1="15" y1="15" x2="21" y2="21"/><line x1="4" y1="4" x2="9" y2="9"/></svg>'}
{assign var=ic_up value='<svg class="cl-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>'}
{assign var=ic_truck value='<svg class="cl-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>'}
{assign var=ic_bag value='<svg class="cl-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>'}
{assign var=ic_tag value='<svg class="cl-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41 13.42 20.58a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>'}
{assign var=ic_lock value='<svg class="cl-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>'}
{assign var=ic_down value='<svg class="cl-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 18 13.5 8.5 8.5 13.5 1 6"/><polyline points="17 18 23 18 23 12"/></svg>'}
{assign var=ic_award value='<svg class="cl-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="6"/><path d="M15.5 12.5 17 22l-5-3-5 3 1.5-9.5"/></svg>'}
{assign var=ic_usercheck value='<svg class="cl-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><polyline points="17 11 19 13 23 9"/></svg>'}
{assign var=ic_cart value='<svg class="cl-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>'}
{assign var=ic_share value='<svg class="cl-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>'}
{assign var=ic_bars value='<svg class="cl-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>'}
{assign var=ic_leaf value='<svg class="cl-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10z"/><path d="M2 21c0-3 1.85-5.36 5.08-6"/></svg>'}
{assign var=ic_globe value='<svg class="cl-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>'}
{assign var=ic_arrow value='<svg class="cl-arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>'}
{assign var=ic_play value='<svg class="cl-arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polygon points="10 8 16 12 10 16 10 8"/></svg>'}
{assign var=ic_alert value='<svg class="cl-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>'}

{assign var=stat_icons value=[$ic_users,$ic_userplus,$ic_pin,$ic_heart]}
{assign var=flow_icons value=[$ic_shuffle,$ic_up,$ic_truck,$ic_bag]}
{assign var=prob_icons value=[$ic_tag,$ic_users,$ic_lock,$ic_down]}
{assign var=prob_slots value=['prob0','prob1','prob2','prob3']}
{assign var=pillar_icons value=[$ic_award,$ic_usercheck,$ic_cart,$ic_share,$ic_bars]}
{assign var=trust_icons value=[$ic_leaf,$ic_users,$ic_bag,$ic_globe]}

<div class="twiza-home coop-landing">

  {* ============ 1 · HÉRO ============ *}
  <section class="hero cl-hero">
    <div class="cl-hero__grid">
      <div class="cl-hero__text">
        <span class="eyebrow cl-diamond">{$L.h_eyebrow|escape:'html':'UTF-8'}</span>
        <h1>{$L.h_h1|nl2br nofilter}</h1>
        <div class="cl-hero__prose">
          <p>{$L.h_p1 nofilter}</p>
          <p>{$L.h_p2 nofilter}</p>
        </div>
        <div class="cl-hero__cta">
          <a class="btn btn--solid" href="{$L.partner_url|escape:'html':'UTF-8'}">{$L.h_cta1|escape:'html':'UTF-8'} {$ic_arrow nofilter}</a>
          <a class="btn btn--ghost" href="{$L.anchor_coops|escape:'html':'UTF-8'}">{$ic_play nofilter} {$L.h_cta2|escape:'html':'UTF-8'}</a>
        </div>
      </div>
      <div class="cl-hero__media">
        <img src="{$L.img.hero|escape:'html':'UTF-8'}" alt="{$L.h_eyebrow|escape:'html':'UTF-8'}" loading="eager">
        <div class="cl-hero__stats">
          {foreach $L.stats as $s}
            <div class="cl-stat">
              <span class="cl-stat__ic">{$stat_icons[$s@index] nofilter}</span>
              <b>{$s.n|escape:'html':'UTF-8'}</b>
              <span class="cl-stat__l">{$s.l|escape:'html':'UTF-8'}</span>
            </div>
          {/foreach}
        </div>
      </div>
    </div>
  </section>

  {* ============ 2 · POURQUOI INVENTER TWIZA ============ *}
  <section class="section bg-cream cl-why">
    <div class="wrap-wide">
      <div class="section-head center">
        <span class="eyebrow center cl-diamond">{$L.q_eyebrow|escape:'html':'UTF-8'}</span>
        <h2>{$L.q_h2|nl2br nofilter}</h2>
        <p>{$L.q_sub}</p>
      </div>

      {* value-chain band *}
      <div class="cl-band" style="--band:url('{$L.img.band|escape:'html':'UTF-8'}')">
        <div class="cl-band__side cl-band__side--l">
          <span class="cl-band__label">{$L.q_band_l_label|escape:'html':'UTF-8'}</span>
          <p class="cl-band__sub">{$L.q_band_l_sub|nl2br nofilter}</p>
          <div class="cl-band__amount">{$L.q_band_l_amount|escape:'html':'UTF-8'}</div>
          <span class="cl-band__note">{$L.q_band_l_note|escape:'html':'UTF-8'}</span>
        </div>
        <div class="cl-band__center">
          <span class="cl-band__ctitle">{$L.q_band_c_title|escape:'html':'UTF-8'}</span>
          <div class="cl-flow">
            {foreach $L.q_flow as $f}
              {if $f@index > 0}<span class="cl-flow__arr">{$ic_arrow nofilter}</span>{/if}
              <div class="cl-flow__step">
                <span class="cl-flow__ic">{$flow_icons[$f@index] nofilter}</span>
                <span class="cl-flow__t">{$f.t|escape:'html':'UTF-8'}</span>
              </div>
            {/foreach}
          </div>
          <div class="cl-band__cnote">
            <span>{$L.q_band_c_note1|escape:'html':'UTF-8'}</span>
            <strong>{$L.q_band_c_note2|escape:'html':'UTF-8'}</strong>
          </div>
        </div>
        <div class="cl-band__side cl-band__side--r">
          <span class="cl-band__label">{$L.q_band_r_label|escape:'html':'UTF-8'}</span>
          <div class="cl-band__amount cl-band__amount--big">{$L.q_band_r_amount|escape:'html':'UTF-8'}</div>
          <span class="cl-band__note">{$L.q_band_r_note|escape:'html':'UTF-8'}</span>
          <p class="cl-band__sub">{$L.q_band_r_sub|nl2br nofilter}</p>
        </div>
      </div>

      <h3 class="cl-why__cardshead">{$L.q_cards_head nofilter}</h3>
      <div class="cl-probs">
        {foreach $L.q_cards as $c}
          <article class="cl-prob">
            <div class="cl-prob__head">
              <span class="cl-prob__ic">{$prob_icons[$c@index] nofilter}</span>
              <h4>{$c.t|escape:'html':'UTF-8'}</h4>
            </div>
            <p>{$c.d|escape:'html':'UTF-8'}</p>
            <div class="cl-prob__photo"><img src="{$L.img[$prob_slots[$c@index]]|escape:'html':'UTF-8'}" alt="{$c.t|escape:'html':'UTF-8'}" loading="lazy"></div>
          </article>
        {/foreach}
      </div>

      <div class="cl-whyban">
        <div class="cl-whyban__pill">
          <span class="cl-whyban__pilic">{$ic_alert nofilter}</span>
          <span>{$L.q_ban_pill1|escape:'html':'UTF-8'} <em>{$L.q_ban_pill2|escape:'html':'UTF-8'}</em></span>
        </div>
        <p class="cl-whyban__txt"><span class="cl-whyban__hic">{$ic_heart nofilter}</span>{$L.q_ban_text|escape:'html':'UTF-8'}</p>
        <a class="btn btn--solid tm-cta" href="{$L.anchor_reponse|escape:'html':'UTF-8'}"><span>{$L.q_ban_cta|escape:'html':'UTF-8'}</span> {$ic_arrow nofilter}</a>
      </div>
    </div>
  </section>

  {* ============ 3 · NOTRE RÉPONSE ============ *}
  <section class="section cl-rep" id="coop-reponse">
    <div class="wrap-wide">
      <div class="section-head center">
        <span class="eyebrow center cl-diamond">{$L.r_eyebrow|escape:'html':'UTF-8'}</span>
        <h2 class="cl-rep__h">{$L.r_h1 nofilter}</h2>
        <p class="cl-rep__sub">{$L.r_sub|escape:'html':'UTF-8'}</p>
        <p class="cl-rep__p">{$L.r_p nofilter}</p>
      </div>

      {* Optional, and empty by default: a language that has no picture for
         this section keeps the section it had. The alt repeats the subtitle
         rather than describing the artwork twice. *}
      {if $L.img.resp}
        <figure class="cl-rep__art"><img src="{$L.img.resp|escape:'html':'UTF-8'}" alt="{$L.r_sub|escape:'html':'UTF-8'}" loading="lazy"></figure>
      {/if}

      <div class="cl-pillars">
        {foreach $L.r_pillars as $p}
          <div class="cl-pillar">
            <span class="cl-pillar__ic">{$pillar_icons[$p@index] nofilter}</span>
            <h4>{$p.t|escape:'html':'UTF-8'}</h4>
            <p>{$p.d|escape:'html':'UTF-8'}</p>
          </div>
        {/foreach}
      </div>

      <div class="cl-repfoot">
        {assign var=trust_split value=($L.r_trust|@count)/2}
        <div class="cl-repfoot__col">
          {foreach $L.r_trust as $t}{if $t@index < $trust_split}
            <div class="cl-mini"><span class="cl-mini__ic">{$trust_icons[$t@index] nofilter}</span><span>{$t|escape:'html':'UTF-8'}</span></div>
          {/if}{/foreach}
        </div>
        <a class="btn btn--solid tm-cta cl-repfoot__cta" href="{$L.contact_url|escape:'html':'UTF-8'}"><span>{$L.r_cta|escape:'html':'UTF-8'}</span> {$ic_arrow nofilter}</a>
        <div class="cl-repfoot__col">
          {foreach $L.r_trust as $t}{if $t@index >= $trust_split}
            <div class="cl-mini"><span class="cl-mini__ic">{$trust_icons[$t@index] nofilter}</span><span>{$t|escape:'html':'UTF-8'}</span></div>
          {/if}{/foreach}
        </div>
      </div>
    </div>
  </section>

  {* ============ 4 · NOS CRÉATEURS (chapeau) + liste ============ *}
  <section class="section bg-cream cl-crea" id="coop-createurs">
    <div class="wrap">
      <div class="section-head center">
        <span class="eyebrow center cl-diamond">{$L.c_eyebrow|escape:'html':'UTF-8'}</span>
        <h2>{$L.c_h2|nl2br nofilter}</h2>
        <p>{$L.c_sub nofilter}</p>
      </div>
      {if $L.img.crea}
        <figure class="cl-crea__art"><img src="{$L.img.crea|escape:'html':'UTF-8'}" alt="{$L.c_eyebrow|escape:'html':'UTF-8'}" loading="lazy"></figure>
      {/if}
    </div>

    <div class="wrap-wide cl-crea__list">
      {if !empty($cooperatives)}
        <div class="cooperativemaker-grid">
          {foreach from=$cooperatives item=cooperative}
            <article class="cooperativemaker-card">
              <a class="cooperativemaker-card__media" href="{$cooperative.url|escape:'html':'UTF-8'}" tabindex="-1" aria-hidden="true">
                <img src="{$cooperative.image_url|escape:'html':'UTF-8'}" alt="" loading="lazy">
              </a>
              <div class="cooperativemaker-card__body">
                {if !empty($cooperative.territoire_name)}<span class="cooperativemaker-territoire">{$cooperative.territoire_name|escape:'html':'UTF-8'}</span>{/if}
                <h2><a href="{$cooperative.url|escape:'html':'UTF-8'}">{$cooperative.name|escape:'html':'UTF-8'}</a></h2>
                {* Descriptions run from nothing to six hundred characters. This
                   truncate is only a DOM guard — the visible cut is the
                   three-line clamp in the stylesheet, and the reserved height
                   next to it is what keeps every card the same size. *}
                <p class="cooperativemaker-card__desc">{$cooperative.description|strip_tags|truncate:240:''}</p>
                <span class="cooperativemaker-card__more"><span>{l s='Lire la suite' mod='cooperativemaker'}</span> {$ic_arrow nofilter}</span>
              </div>
            </article>
          {/foreach}
        </div>

        {if $pager.pages > 1}
          <nav class="cl-pager" aria-label="{l s='Pagination des coopératives' mod='cooperativemaker'}">
            {if $pager.prev}
              <a class="cl-pager__nav cl-pager__nav--prev" rel="prev" href="{$pager.prev|escape:'html':'UTF-8'}">{$ic_arrow nofilter} <span>{l s='Précédent' mod='cooperativemaker'}</span></a>
            {else}
              <span class="cl-pager__nav cl-pager__nav--prev is-off" aria-hidden="true">{$ic_arrow nofilter} <span>{l s='Précédent' mod='cooperativemaker'}</span></span>
            {/if}

            <ol class="cl-pager__pages">
              {foreach $pager.links as $lnk}
                {if $lnk.gap}
                  <li class="cl-pager__gap" aria-hidden="true">…</li>
                {elseif $lnk.current}
                  <li><span class="cl-pager__p is-current" aria-current="page">{$lnk.page|escape:'html':'UTF-8'}</span></li>
                {else}
                  <li><a class="cl-pager__p" href="{$lnk.url|escape:'html':'UTF-8'}" aria-label="{l s='Page %n%' sprintf=['%n%' => $lnk.page] mod='cooperativemaker'}">{$lnk.page|escape:'html':'UTF-8'}</a></li>
                {/if}
              {/foreach}
            </ol>

            {if $pager.next}
              <a class="cl-pager__nav cl-pager__nav--next" rel="next" href="{$pager.next|escape:'html':'UTF-8'}"><span>{l s='Suivant' mod='cooperativemaker'}</span> {$ic_arrow nofilter}</a>
            {else}
              <span class="cl-pager__nav cl-pager__nav--next is-off" aria-hidden="true"><span>{l s='Suivant' mod='cooperativemaker'}</span> {$ic_arrow nofilter}</span>
            {/if}
          </nav>

          {* The range is wrapped in <bdi> on purpose: in Arabic the hyphen
             between two Arabic-Indic numbers is a neutral, the two halves swap
             around it and the range prints « 12-1 ». Same repair as the theme
             pager in _partials/pagination.tpl. *}
          {capture name='clPagerCount'}{l s='Coopératives %from%-%to% sur %total%' sprintf=['%from%' => $pager.from, '%to%' => $pager.to, '%total%' => $pager.total] mod='cooperativemaker'}{/capture}
          <p class="cl-pager__count">{$smarty.capture.clPagerCount|regex_replace:'/(\d+[-\x{2013}]\d+)/u':'<bdi>$1</bdi>' nofilter}</p>
        {/if}
      {else}
        <p class="cl-crea__empty">{l s='Aucune coopérative active pour le moment.' mod='cooperativemaker'}</p>
      {/if}
    </div>
  </section>

</div>
{/block}
