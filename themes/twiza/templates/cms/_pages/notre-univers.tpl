{**
 * TWIZA Clair — "Notre univers" experience page (CMS id 13)
 *
 * Self-contained & bilingual (FR / AR + RTL). Static copy lives in the $T
 * dictionary below, keyed on the active language. The twizacontent module
 * injects the LIVE data over $T via $twiza_content.univers:
 *   - explorer_cats : active top-level marketplace categories that have products
 *                     (grows automatically as categories are activated/filled)
 *   - selection     : per-category best-seller products (fallback: newest)
 *   - marketplace_url / contact_url : resolved shop links
 *
 * Design system: reuses the homepage primitives (.twiza-home → typography,
 * .section, .wrap, .eyebrow, .section-head, .btn--*). Page-specific components
 * live under `.twiza-univers` in twiza.3.css (incl. RTL).
 *}

{* ---- asset base (child theme) ---- *}
{if isset($urls.child_theme_assets)}
  {assign var=img value="`$urls.child_theme_assets`img/twiza/"}
{else}
  {assign var=img value="`$urls.theme_assets`img/twiza/"}
{/if}
{assign var=isRTL value=($language.iso_code == 'ar')}

{* ---- decorative icons (language-independent) ---- *}
{assign var=DIA value='<path d="M12 3l4 9-4 9-4-9 4-9Z"/>'}
{assign var=HEART value='<path d="M12 20s-6-4.3-6-9a3.4 3.4 0 0 1 6-2 3.4 3.4 0 0 1 6 2c0 4.7-6 9-6 9Z"/>'}
{* vision step icons: territoire / produit / artisans / univers *}
{assign var=VIC value=[
  '<path d="M3 20l5-9 4 6 3-4 6 7H3Z"/><circle cx="17" cy="6" r="2.4"/>',
  '<path d="M8 4h8l-1 3H9L8 4Z"/><path d="M7 7h10l1.5 11a2 2 0 0 1-2 2.3H7.5a2 2 0 0 1-2-2.3L7 7Z"/>',
  '<path d="M12 3a4 4 0 0 1 4 4c0 2-1.5 3-1.5 5h-5C9.5 10 8 9 8 7a4 4 0 0 1 4-4Z"/><path d="M9.5 16h5M10 19h4"/>',
  '<path d="M12 3l3 3 4-1-1 4 3 3-3 3 1 4-4-1-3 3-3-3-4 1 1-4-3-3 3-3-1-4 4 1 3-3Z"/>'
]}
{* rejoignez pillar icons: heart / leaf / globe / bag / community *}
{assign var=PIC value=[
  '<path d="M12 20s-6-4.3-6-9a3.4 3.4 0 0 1 6-2 3.4 3.4 0 0 1 6 2c0 4.7-6 9-6 9Z"/>',
  '<path d="M5 20c0-8 6-14 14-14 0 8-6 14-14 14Z"/><path d="M5 20c3-5 6-8 11-10"/>',
  '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/>',
  '<path d="M6 8h12l1 12H5L6 8Z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>',
  '<circle cx="7" cy="11" r="2.3"/><circle cx="17" cy="8" r="2.3"/><circle cx="16" cy="17" r="2.3"/><path d="M9 11l6-2M9.2 12l5.4 4"/>'
]}
{* trust icons: shield / truck / headset *}
{assign var=TIC value=[
  '<path d="M12 3l7 3v5c0 5-3.5 8-7 10-3.5-2-7-5-7-10V6l7-3Z"/><path d="m9 12 2 2 4-4"/>',
  '<path d="M3 7h11v8H3V7Z"/><path d="M14 10h4l3 3v2h-7v-5Z"/><circle cx="7" cy="17" r="1.8"/><circle cx="17" cy="17" r="1.8"/>',
  '<path d="M4 13v-1a8 8 0 0 1 16 0v1"/><path d="M4 13h3v5H5a1 1 0 0 1-1-1v-4Z"/><path d="M20 13h-3v5h2a1 1 0 0 0 1-1v-4Z"/><path d="M20 17c0 2-2 3-4 3"/>'
]}

{* ---- copy dictionary ---- *}
{if $isRTL}
  {assign var=T value=[
    'hero_eyebrow'=>'عوالمنا',
    'hero_h1'=>'كلُّ عالَمٍ يولدُ من <em>حكاية</em>، ويحملُ منطقةً.',
    'hero_p1'=>'في «تويزا»، لا يُختزل العالَم في فئةٍ من المنتجات. إنه لقاءٌ بين <b>الحكاية</b> و<b>المنطقة</b> و<b>المهارة</b> و<b>الحرفيين</b> الذين يمنحونه الحياة.',
    'hero_p2'=>'يجمع كلُّ عالَمٍ أبرزَ إبداعات شُعبةٍ حِرفية للحفاظ على هويتها وفتح آفاقٍ اقتصادية جديدة أمامها.',
    'hero_cta1'=>'استكشف العوالم', 'hero_cta2'=>'اكتشف السوق',
    'sig_title'=>'منتَجٌ مميّز.', 'sig_sub'=>'مهارةٌ عريقة. منطقةٌ فخورة.',
    'sig_text'=>'تُبرز «تويزا» كنوز مناطقنا وتدعم من يصنعونها.',
    'stats'=>[ ['n'=>'+8','l'=>'عوالم'], ['n'=>'+600','l'=>'حرفي'], ['n'=>'+4','l'=>'مناطق'] ],
    'vis_eyebrow'=>'رؤيتنا',
    'vis_h2'=>'حكايةٌ تصبحُ <em>عالَمًا</em>.',
    'vis_p'=>'في «تويزا»، يتجذّر كلُّ عالَمٍ في حكايةٍ حقيقية. يولدُ من <b>منطقةٍ</b> ومن <b>مهارةٍ فريدة</b> ومن <b>نساءٍ ورجالٍ</b> شغوفين. من التقليد إلى الإبداع، نكشفُ ما يصنعُ روحَ المنطقة.',
    'vsteps'=>[
      ['t'=>'منطقة','d'=>'مكانٌ وطبيعةٌ وهويةٌ فريدة.'],
      ['t'=>'منتَجٌ مميّز','d'=>'مهارةٌ فريدة تعكسُ روحَ المنطقة.'],
      ['t'=>'حرفيون','d'=>'نساءٌ ورجالٌ يصونون هذه المهارة ويُبدعونها.'],
      ['t'=>'عالَمُ تويزا','d'=>'عالَمٌ حيٌّ يجمعُ ويُثمّنُ ويُشِعُّ بمنظومةٍ كاملة.']
    ],
    'vis_quote'=>'من ذاكرة المنطقة إلى قوة الجماعة، يخلقُ كلُّ عالَمٍ قيمةً ومعنًى وفُرصًا مستدامة.',
    'exp_eyebrow'=>'استكشف حسب العالَم',
    'exp_h2'=>'اختَر <em>عالَمَك</em>.',
    'exp_p'=>'تصفّح عوالمنا واكتشف إبداعاتٍ فريدة، حاملةً للحكاية <b>والتقليد والمهارة</b>.',
    'card_btn'=>'اكتشف',
    'exp_cta_h'=>'ترغبُ في المزيد؟', 'exp_cta_p'=>'استكشف كلَّ عوالمنا وادعم حرفيي مناطقنا.',
    'cta_market'=>'استكشف السوق كاملًا',
    'sel_eyebrow'=>'تشكيلةٌ استثنائية',
    'sel_h2'=>'المنتجات <em>الأكثر تقديرًا</em>.',
    'sel_p'=>'اكتشف الإبداعات الحرفية المفضّلة لدى مجتمعنا، حسب كل عالَم.',
    'sel_all'=>'شاهد كل العالَم', 'sel_by'=>'',
    'sel_prev'=>'المنتجات السابقة', 'sel_next'=>'المنتجات التالية', 'sel_rail'=>'قائمة المنتجات، قابلة للتمرير أفقيًا',
    'sel_cta_h'=>'ترغبُ في استكشاف كل عوالمنا؟', 'sel_cta_p'=>'آلاف الإبداعات الحرفية بانتظارك على «تويزا».',
    'rej_eyebrow'=>'انضمّ إلى مغامرة تويزا',
    'rej_h1'=>'معًا، لنمنحَ الحياةَ <em>للحكايات</em> وللمناطق.',
    'rej_p'=>'«تويزا» أكثر بكثير من مجرّد سوق. <b>إنها حركةٌ جماعية</b> تُثمّن حرفيينا وتصون مهاراتنا وتخلق أثرًا إيجابيًا ومستدامًا.',
    'rej_badge_1'=>'استهلاكٌ مختلف', 'rej_badge_2'=>'دعمٌ مستدام',
    'pillars'=>[
      ['t'=>'ادعم الحرفيين','d'=>'كلُّ شراءٍ يدعمُ نساءً ورجالًا شغوفين.'],
      ['t'=>'احفظ التراث','d'=>'لنصُن معًا مهاراتنا وتقاليدنا.'],
      ['t'=>'أثّر إيجابًا','d'=>'مشترياتُك تخلقُ قيمةً للمناطق وساكنتها.'],
      ['t'=>'اشترِ بثقة','d'=>'منتجاتٌ أصيلة، منتقاةٌ بعناية.'],
      ['t'=>'انضمّ إلى المجتمع','d'=>'كُن جزءًا من مجتمعٍ ملتزمٍ ومتضامن.']
    ],
    'rej_ban_h1'=>'لكلِّ شراءٍ معنى.', 'rej_ban_h2'=>'كلُّ خطوةٍ تبني الغد.',
    'rej_ban_script'=>'شكرًا لكونك جزءًا من الحكاية.',
    'rej_ban_r_h'=>'مستعدٌّ لإحداث الفرق؟', 'rej_ban_r_p'=>'استكشف، ادعم، شارك.',
    'trust'=>['دفعٌ آمن','توصيلٌ سريع','خدمة عملاء في خدمتك'],
    'hero_img'=>"`$img`univers-zarbia.jpg",
    'rej_img'=>"`$img`teaset-sun.jpg",
    'vstep_img'=>["`$img`zarbia-wall.jpg","`$img`redrug-teaset.jpg","`$img`portrait-man.jpg","`$img`univers-cuivre.jpg"]
  ]}
{else}
  {assign var=T value=[
    'hero_eyebrow'=>'Nos univers',
    'hero_h1'=>"Chaque univers naît d'une <em>histoire</em>, porte un territoire.",
    'hero_p1'=>"Chez TWIZA, un univers ne se résume pas à une catégorie de produits. C'est la rencontre entre <b>l'histoire</b>, <b>un territoire</b>, <b>un savoir-faire</b> et <b>les artisans</b> qui le font vivre.",
    'hero_p2'=>"Chaque univers rassemble les créations phares d'une filière artisanale afin de préserver son identité et de lui ouvrir de nouvelles opportunités économiques.",
    'hero_cta1'=>'Explorer les univers', 'hero_cta2'=>'Découvrir la marketplace',
    'sig_title'=>'Un produit signature.', 'sig_sub'=>'Un savoir-faire ancestral. Un territoire fier.',
    'sig_text'=>'TWIZA met en lumière les trésors de nos régions et soutient ceux qui les créent.',
    'stats'=>[ ['n'=>'8+','l'=>'Univers'], ['n'=>'600+','l'=>'Artisans'], ['n'=>'4+','l'=>'Territoires'] ],
    'vis_eyebrow'=>'Notre vision',
    'vis_h2'=>'Une <em>histoire</em> devient un <em>univers</em>.',
    'vis_p'=>"Chez TWIZA, chaque univers prend racine dans une histoire vraie. Il naît d'un <b>territoire</b>, d'un <b>savoir-faire unique</b> et de <b>femmes et d'hommes</b> passionnés. De la tradition à la création, nous révélons ce qui fait l'âme d'un territoire.",
    'vsteps'=>[
      ['t'=>'Un territoire','d'=>'Un lieu, une nature, une identité unique.'],
      ['t'=>'Un produit signature','d'=>"Un savoir-faire unique qui reflète l'âme du territoire."],
      ['t'=>'Des artisans','d'=>'Des femmes et des hommes qui perpétuent et subliment ce savoir-faire.'],
      ['t'=>'Un univers TWIZA','d'=>'Un univers vivant qui rassemble, valorise et fait rayonner tout un écosystème.']
    ],
    'vis_quote'=>"De la mémoire d'un territoire à la force d'un collectif, chaque univers crée de la valeur, du sens et des opportunités durables.",
    'exp_eyebrow'=>'Explorer par univers',
    'exp_h2'=>'Choisissez <em>votre univers</em>.',
    'exp_p'=>"Parcourez nos univers et découvrez des créations uniques, porteuses d'histoire, <b>de tradition et de savoir-faire</b>.",
    'card_btn'=>'Découvrir',
    'exp_cta_h'=>"Envie d'en voir plus ?", 'exp_cta_p'=>'Explorez tous nos univers et soutenez les artisans de nos régions.',
    'cta_market'=>'Explorer toute la marketplace',
    'sel_eyebrow'=>"Sélection d'exception",
    'sel_h2'=>'Les produits <em>les plus appréciés</em>.',
    'sel_p'=>'Découvrez les créations artisanales préférées de notre communauté, par univers.',
    'sel_all'=>"Voir tout l'univers", 'sel_by'=>'Par',
    'sel_prev'=>'Produits précédents', 'sel_next'=>'Produits suivants', 'sel_rail'=>'Liste de produits, défilement horizontal',
    'sel_cta_h'=>"Envie d'explorer tous nos univers ?", 'sel_cta_p'=>'Des milliers de créations artisanales vous attendent sur TWIZA.',
    'rej_eyebrow'=>"Rejoignez l'aventure TWIZA",
    'rej_h1'=>'Ensemble, donnons vie aux <em>histoires</em> et aux territoires.',
    'rej_p'=>"TWIZA, c'est bien plus qu'une marketplace. <b>C'est un mouvement collectif</b> qui valorise nos artisans, préserve nos savoir-faire et crée un impact positif et durable.",
    'rej_badge_1'=>'Consommer autrement', 'rej_badge_2'=>'Soutenir durablement',
    'pillars'=>[
      ['t'=>'Soutenez les artisans','d'=>'Chaque achat soutient des femmes et des hommes passionnés.'],
      ['t'=>'Préservez le patrimoine','d'=>'Préservons ensemble nos savoir-faire et nos traditions.'],
      ['t'=>'Impactez positivement','d'=>'Vos achats créent de la valeur pour les territoires et leurs habitants.'],
      ['t'=>'Achetez en confiance','d'=>'Des produits authentiques, sélectionnés avec exigence.'],
      ['t'=>'Rejoignez la communauté','d'=>"Faites partie d'une communauté engagée et solidaire."]
    ],
    'rej_ban_h1'=>'Chaque achat a du sens.', 'rej_ban_h2'=>"Chaque geste construit l'avenir.",
    'rej_ban_script'=>"Merci de faire partie de l'histoire.",
    'rej_ban_r_h'=>'Prêt à faire la différence ?', 'rej_ban_r_p'=>'Explorez, soutenez, partagez.',
    'trust'=>['Paiement sécurisé','Livraison rapide','Service client à votre écoute'],
    'hero_img'=>"`$img`univers-zarbia.jpg",
    'rej_img'=>"`$img`teaset-sun.jpg",
    'vstep_img'=>["`$img`zarbia-wall.jpg","`$img`redrug-teaset.jpg","`$img`portrait-man.jpg","`$img`univers-cuivre.jpg"]
  ]}
{/if}

{* Live data (categories, best-sellers, resolved URLs) from the twizacontent module. *}
{if isset($twiza_content.univers) && $twiza_content.univers}
  {assign var=T value=$T|array_merge:$twiza_content.univers}
{/if}
{assign var=marketUrl value=($T.marketplace_url|default:$urls.base_url)}

<section id="content" class="page-cms page-cms-13 twiza-home twiza-univers"{if $isRTL} dir="rtl"{/if}>

  {* ============================ 1 · HERO ============================ *}
  <section class="uhero">
    <div class="wrap uhero__grid">
      <div class="uhero__text">
        <span class="eyebrow"><svg class="dia" viewBox="0 0 24 24" fill="currentColor">{$DIA nofilter}</svg>{$T.hero_eyebrow}</span>
        <h1 class="uhero__h1">{$T.hero_h1 nofilter}<svg class="hd" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6">{$HEART nofilter}</svg></h1>
        <div class="uhero__rule"><i></i><svg viewBox="0 0 24 24" fill="currentColor">{$DIA nofilter}</svg><i class="o"></i></div>
        <p class="uhero__p">{$T.hero_p1 nofilter}</p>
        <p class="uhero__p">{$T.hero_p2 nofilter}</p>
        <div class="uhero__cta">
          <a class="btn btn--solid" href="#explorer">{$T.hero_cta1} <span class="ar">&rarr;</span></a>
          <a class="btn btn--ghost" href="{$marketUrl}">{$T.hero_cta2} <span class="ar">&rarr;</span></a>
        </div>
      </div>
      <div class="uhero__media">
        <div class="uhero__circle"><img src="{$T.hero_img}" alt="{$T.hero_eyebrow}" loading="eager"></div>
        <span class="uhero__dot"></span>
        <svg class="uhero__leaf" viewBox="0 0 120 160" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M60 150C60 90 90 40 110 20 M60 150C60 100 40 60 20 44"/><path d="M60 120c14-8 26-22 34-40M60 100C48 92 38 78 32 62"/></svg>
      </div>
    </div>

    <div class="wrap uhero__foot">
      <div class="ustats">
        {foreach $T.stats as $s}
          <div class="ustat">
            <div class="ustat__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">{$VIC[$s@index] nofilter}</svg></div>
            <div class="ustat__n">{$s.n}</div>
            <div class="ustat__l">{$s.l}</div>
          </div>
        {/foreach}
      </div>
      <div class="usig">
        <svg class="usig__ic" viewBox="0 0 24 24" fill="currentColor">{$DIA nofilter}</svg>
        <div class="usig__body">
          <div class="usig__t">{$T.sig_title}</div>
          <div class="usig__s">{$T.sig_sub}</div>
        </div>
        <p class="usig__x">{$T.sig_text}</p>
      </div>
    </div>
  </section>

  {* ============================ 2 · NOTRE VISION ============================ *}
  <section class="section bg-white">
    <div class="wrap">
      <div class="section-head center uvis__head">
        <span class="eyebrow center flank">{$T.vis_eyebrow}</span>
        <h2>{$T.vis_h2 nofilter}<svg class="hd" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6">{$HEART nofilter}</svg></h2>
        <p>{$T.vis_p nofilter}</p>
      </div>
      <div class="uflow">
        {foreach $T.vsteps as $v}
          <div class="uflow__step">
            <div class="uflow__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">{$VIC[$v@index] nofilter}</svg><span class="uflow__n">{$v@iteration}</span></div>
            <h3 class="uflow__t">{$v.t}</h3>
            <p class="uflow__d">{$v.d}</p>
            <div class="uflow__media"><img src="{$T.vstep_img[$v@index]}" alt="{$v.t}" loading="lazy"></div>
          </div>
        {/foreach}
      </div>
      <div class="uquote">
        <svg class="uquote__leaf" viewBox="0 0 60 80" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M30 76C30 40 44 16 56 6M30 76C30 50 20 30 6 20"/></svg>
        <p>{$T.vis_quote}</p>
        <svg class="hd" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6">{$HEART nofilter}</svg>
      </div>
    </div>
  </section>

  {* ============================ 3 · EXPLORER PAR UNIVERS ============================ *}
  <section class="section bg-cream" id="explorer">
    <div class="wrap">
      <div class="section-head center">
        <span class="eyebrow center flank">{$T.exp_eyebrow}</span>
        <h2>{$T.exp_h2 nofilter}<svg class="hd" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6">{$HEART nofilter}</svg></h2>
        <p>{$T.exp_p nofilter}</p>
      </div>

      {if !empty($T.explorer_cats)}
        <div class="ucards">
          {foreach $T.explorer_cats as $c}
            <a class="ucard" href="{$c.url}" style="--bg:url('{$c.img}')">
              <span class="ucard__ovl"></span>
              <span class="ucard__ic"><svg viewBox="0 0 24 24" fill="currentColor">{$DIA nofilter}</svg></span>
              <span class="ucard__body">
                <span class="ucard__t">{$c.name}</span>
                {if $c.desc}<span class="ucard__d">{$c.desc}</span>{/if}
                <span class="ucard__btn">{$T.card_btn} <span class="ar">&rarr;</span></span>
              </span>
            </a>
          {/foreach}
        </div>
      {/if}

      <div class="uband">
        <svg class="uband__ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8h12l1 12H5L6 8Z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/></svg>
        <div class="uband__txt"><b>{$T.exp_cta_h}</b><span>{$T.exp_cta_p}</span></div>
        <a class="btn btn--solid" href="{$marketUrl}">{$T.cta_market} <span class="ar">&rarr;</span></a>
      </div>
    </div>
  </section>

  {* ============================ 4 · SÉLECTION D'EXCEPTION ============================ *}
  {if !empty($T.selection)}
  <section class="section bg-white">
    <div class="wrap">
      <div class="section-head center">
        <span class="eyebrow center flank">{$T.sel_eyebrow}</span>
        <h2>{$T.sel_h2 nofilter}<svg class="hd" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6">{$HEART nofilter}</svg></h2>
        <p>{$T.sel_p}</p>
      </div>

      <div class="usel">
        {foreach $T.selection as $u}
          <div class="usel__row">
            <div class="usel__label">
              <span class="usel__ic"><svg viewBox="0 0 24 24" fill="currentColor">{$DIA nofilter}</svg></span>
              <h3 class="usel__name">{$u.name}</h3>
              {if $u.desc}<p class="usel__desc">{$u.desc}</p>{/if}
              <a class="usel__all" href="{$u.url}">{$T.sel_all} <span class="ar">&rarr;</span></a>
            </div>
            {* The rail hides its scrollbar and is driven by the two buttons; it stays
               focusable and keyboard-scrollable so hiding the bar costs no access, and
               the buttons only appear once custom.4.js has wired them (.is-ready), so
               they are never dead controls. *}
            <div class="usel__rail">
              <div class="usel__track" tabindex="0" role="group" aria-label="{$u.name|escape:'html':'UTF-8'} — {$T.sel_rail}">
                {foreach $u.products as $p}
                  <a class="uprod" href="{$p.url}">
                    <span class="uprod__media"><img src="{$p.img}" alt="{$p.name}" loading="lazy"></span>
                    <span class="uprod__body">
                      <span class="uprod__name">{$p.name}</span>
                      {if $p.brand}<span class="uprod__brand">{$T.sel_by} {$p.brand}</span>{/if}
                      <span class="uprod__price">{$p.price nofilter}</span>
                    </span>
                  </a>
                {/foreach}
              </div>
              <button class="usel__nav usel__nav--prev" type="button" data-usel-dir="-1" aria-label="{$T.sel_prev}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 5-7 7 7 7"/></svg>
              </button>
              <button class="usel__nav usel__nav--next" type="button" data-usel-dir="1" aria-label="{$T.sel_next}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>
              </button>
            </div>
          </div>
        {/foreach}
      </div>

      <div class="uband uband--soft">
        <svg class="uband__ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8h12l1 12H5L6 8Z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/></svg>
        <div class="uband__txt"><b>{$T.sel_cta_h}</b><span>{$T.sel_cta_p}</span></div>
        <a class="btn btn--solid" href="{$marketUrl}">{$T.cta_market} <span class="ar">&rarr;</span></a>
      </div>
    </div>
  </section>
  {/if}

  {* ============================ 5 · REJOIGNEZ-NOUS ============================ *}
  <section class="section bg-cream urej">
    <div class="wrap urej__grid">
      <div class="urej__text">
        <span class="eyebrow flank-start">{$T.rej_eyebrow}</span>
        <h2 class="urej__h1">{$T.rej_h1 nofilter}<svg class="hd" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6">{$HEART nofilter}</svg></h2>
        <p class="urej__p">{$T.rej_p nofilter}</p>
      </div>
      <div class="urej__media">
        <div class="urej__circle"><img src="{$T.rej_img}" alt="{$T.rej_eyebrow}" loading="lazy"></div>
        <div class="urej__stamp">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20s-6-4.3-6-9a3.4 3.4 0 0 1 6-2 3.4 3.4 0 0 1 6 2c0 4.7-6 9-6 9Z"/><path d="M4 13a8 8 0 0 1 8-4M20 13a8 8 0 0 0-8-4"/></svg>
          <span>{$T.rej_badge_1}<br>{$T.rej_badge_2}</span>
        </div>
      </div>
    </div>

    <div class="wrap">
      <div class="upillars">
        {foreach $T.pillars as $p}
          <div class="upillar">
            <div class="upillar__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">{$PIC[$p@index] nofilter}</svg></div>
            <div class="upillar__t">{$p.t}</div>
            <div class="upillar__d">{$p.d}</div>
          </div>
        {/foreach}
      </div>

      <div class="ufinal">
        <div class="ufinal__l">
          <svg class="ufinal__map" viewBox="0 0 60 70" fill="currentColor"><path d="M10 12l14-4 8 3 10-2 6 8-3 12 4 10-8 8-10-3-9 6-6-10 3-14-3-8 3-12Z" opacity=".16"/></svg>
          <div class="ufinal__lx">
            <div class="ufinal__h"><b>{$T.rej_ban_h1}</b><b class="o">{$T.rej_ban_h2}</b></div>
            <div class="ufinal__script">{$T.rej_ban_script}</div>
          </div>
        </div>
        <div class="ufinal__r">
          <div class="ufinal__rh">{$T.rej_ban_r_h}</div>
          <div class="ufinal__rp">{$T.rej_ban_r_p}</div>
          <a class="btn btn--solid" href="{$marketUrl}">{$T.cta_market} <span class="ar">&rarr;</span></a>
        </div>
      </div>

      <div class="utrust">
        {foreach $T.trust as $t}
          <div class="utrust__i"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">{$TIC[$t@index] nofilter}</svg>{$t}</div>
        {/foreach}
      </div>
    </div>
  </section>

</section>
