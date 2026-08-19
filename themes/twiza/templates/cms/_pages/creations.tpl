{**
 * TWIZA Clair — « Les créations TWIZA » experience page (CMS id 16)
 *
 * The page for everything TWIZA sold before it had territorial universes: the
 * artisans and cooperatives met along the way, gathered under the marketplace
 * category « Univers du Maroc ». It is reached from the « Univers du Maroc »
 * card of the Nos univers explorer grid and from the footer — not from the top
 * menu, which stays the six flat links it has always been.
 *
 * Self-contained & bilingual (FR / AR + RTL). Static copy lives in the $T
 * dictionary below; the twizacontent module (tab « Les créations TWIZA »)
 * overlays the BO-edited copy AND the live data over it via
 * $twiza_content.creations:
 *   - families   : the craft families = active, non-empty children of the
 *                  category. The chip row is built from them, so it is EMPTY
 *                  until products are classified in BO ▸ Catalogue ▸ Catégories
 *                  and grows on its own afterwards. Nothing here hard-codes the
 *                  seven names.
 *   - fam_active : the selected chip (?fam=<id_category>), 0 for « Tous ».
 *   - products   : best sellers of that family, PRESENTED as a listing presents
 *                  them — which is why the cards below are the theme's own
 *                  tw-product-card.tpl, hearts and add-to-cart included, with
 *                  no special case.
 *   - coops      : CooperativeMaker's eight best-stocked cooperatives.
 *
 * Design system: reuses the homepage primitives (.twiza-home → typography,
 * .section, .wrap, .eyebrow, .section-head, .btn--*). Page-specific components
 * live under `.twiza-creations` in twiza.4.css (incl. RTL).
 *}

{* ---- asset base (child theme) ---- *}
{if isset($urls.child_theme_assets)}
  {assign var=img value="`$urls.child_theme_assets`img/twiza/"}
{else}
  {assign var=img value="`$urls.theme_assets`img/twiza/"}
{/if}
{assign var=isRTL value=($language.iso_code == 'ar')}

{* ---- decorative icons (language-independent, fixed per position) ---- *}
{assign var=DIA value='<path d="M12 3l4 9-4 9-4-9 4-9Z"/>'}
{* transition flow: the artisans met · this page · the universes being built · their future home *}
{assign var=FIC value=[
  '<circle cx="9" cy="8" r="3.2"/><path d="M3 20v-1.4A4.6 4.6 0 0 1 7.6 14h2.8a4.6 4.6 0 0 1 4.6 4.6V20"/><circle cx="17.5" cy="9.5" r="2.4"/><path d="M16 14h1.6A3.4 3.4 0 0 1 21 17.4V19"/>',
  '<rect x="3" y="5" width="18" height="12" rx="2"/><path d="M3 9h18M8 21h8M12 17v4"/><path d="M6.5 12.5h5M6.5 14.6h3"/>',
  '<path d="M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0 1 13 0c0 5.4-6.5 11-6.5 11Z"/><circle cx="12" cy="10" r="2.4"/>',
  '<path d="M12 3.2 15.6 7 20 8.4 18.6 12.8 20 17.2 15.6 18.6 12 22.4 8.4 18.6 4 17.2 5.4 12.8 4 8.4 8.4 7 12 3.2Z"/><path d="M12 8.6 13.9 12l-1.9 3.4L10.1 12 12 8.6Z"/>'
]}

{* ---- copy dictionary (fallback; the BO tab overlays it) ---- *}
{if $isRTL}
  {assign var=T value=[
    'hero_eyebrow'=>'عالم المغرب',
    'hero_h1a'=>'إبداعات', 'hero_h1b'=>'تويزا',
    'hero_h2'=>'مهاراتٌ التقيناها على امتداد حكايتنا.',
    'hero_p1'=>'قبل أن تبني «تويزا» عوالمها الترابية، واكبت وعملت مع حرفيين وتعاونيات من مختلف جهات المغرب.',
    'hero_p2'=>'يجمع هذا الفضاء إبداعاتهم ويواصل منحها الظهور الذي تستحقه، في انتظار اندماجها التدريجي في عوالم «تويزا» المقبلة.',
    'hero_script1'=>'نموذجنا الجديد لا يمحو حكايتنا.', 'hero_script2'=>'بل يُطيلها.',
    'hero_cta1'=>'اكتشف إبداعاتهم', 'hero_cta2'=>'شاهد التعاونيات',
    'tr_h1'=>'كانوا بالفعل جزءًا من تويزا.', 'tr_h2'=>'ويواصلون المغامرة معنا.',
    'tr_p1'=>'على امتداد برامجنا وأعمالنا في المناطق، التقينا وواكبنا وأدمجنا في «تويزا» تعاونياتٍ وحرفيين بمهاراتٍ متعددة.',
    'tr_p2'=>'اليوم، تتطوّر «تويزا» نحو نموذجٍ منظَّمٍ حول المناطق والشُّعب الرمزية والعوالم المهيكلة.',
    'tr_p3'=>'وقد اخترنا الحفاظ على ظهور هؤلاء الشركاء التاريخيين ومواصلة تثمين إبداعاتهم خلال هذه المرحلة الانتقالية.',
    'tr_link'=>'اعرف المزيد عن نموذجنا',
    'steps'=>[
      ['t'=>'حرفيون وتعاونيات تمّت مواكبتهم في كل أنحاء المغرب'],
      ['t'=>'فضاء <b>إبداعات تويزا</b> من أجل ظهورهم'],
      ['t'=>'بناءٌ تدريجيٌّ <b>لعوالم جديدة</b>'],
      ['t'=>'الاندماج في عالَمهم الترابي أو في شُعبتهم']
    ],
    'cr_eyebrow'=>'الأكثر مبيعًا',
    'cr_h'=>'اكتشف <em>إبداعاتهم</em>', 'cr_all'=>'الكل', 'cr_cta'=>'شاهد كل الإبداعات',
    'cr_empty'=>'لا توجد إبداعات متاحة في هذه الفئة حاليًا.',
    'co_eyebrow'=>'شركاؤنا',
    'co_h'=>'اكتشف <em>التعاونيات</em>',
    'co_p'=>'خلف كل إبداعٍ نساءٌ ورجالٌ ومهارات.',
    'co_badge'=>'شريك تويزا', 'co_count'=>'منتجًا متاحًا',
    'co_link'=>'اكتشف التعاونية', 'co_cta'=>'شاهد كل التعاونيات',
    'fu_eyebrow'=>'انتقالٌ نحو', 'fu_h'=>'عوالم <em>تويزا</em> المقبلة',
    'fu_p'=>'مع <b>تفعيل المناطق والشُّعب</b>، سينضمّ هؤلاء الحرفيون والتعاونيات <b>تدريجيًا</b> إلى العوالم الموافقة لمنطقتهم ومهارتهم.',
    'fu_strong'=>'حكايتهم مستمرّة. معًا.', 'fu_cta'=>'اكتشف عوالمنا',
    'hero_img'=>"`$img`creations-hero.jpg", 'final_img'=>"`$img`hero-souk.jpg"
  ]}
{else}
  {assign var=T value=[
    'hero_eyebrow'=>'Univers du Maroc',
    'hero_h1a'=>'Les créations', 'hero_h1b'=>'TWIZA',
    'hero_h2'=>'Des savoir-faire rencontrés au fil de notre histoire.',
    'hero_p1'=>"Avant de construire ses univers territoriaux, TWIZA a accompagné et travaillé avec des artisans et coopératives issus de différentes régions du Maroc.",
    'hero_p2'=>"Cet espace rassemble leurs créations et continue de leur offrir la visibilité qu'elles méritent, en attendant leur intégration progressive dans les futurs univers TWIZA.",
    'hero_script1'=>"Notre nouveau modèle n'efface pas notre histoire.", 'hero_script2'=>'Il la prolonge.',
    'hero_cta1'=>'Découvrir leurs créations', 'hero_cta2'=>'Voir les coopératives',
    'tr_h1'=>'Ils faisaient déjà partie de TWIZA.', 'tr_h2'=>"Ils continuent l'aventure avec nous.",
    'tr_p1'=>"Au fil de nos programmes et de nos actions sur les territoires, nous avons rencontré, accompagné et intégré à TWIZA des coopératives et artisans aux savoir-faire multiples.",
    'tr_p2'=>"Aujourd'hui, TWIZA évolue vers un modèle organisé autour des territoires, des filières emblématiques et d'univers structurés.",
    'tr_p3'=>"Nous avons choisi de préserver la visibilité de ces partenaires historiques et de continuer à valoriser leurs créations pendant cette transition.",
    'tr_link'=>'En savoir plus sur notre modèle',
    'steps'=>[
      ['t'=>'Artisans et coopératives accompagnés partout au Maroc'],
      ['t'=>'Espace <b>Les créations TWIZA</b> pour leur visibilité'],
      ['t'=>'Construction progressive des <b>nouveaux univers</b>'],
      ['t'=>'Intégration dans leur univers territorial ou filière']
    ],
    'cr_eyebrow'=>'Meilleures ventes',
    'cr_h'=>'Découvrez <em>leurs créations</em>', 'cr_all'=>'Tous', 'cr_cta'=>'Voir toutes les créations',
    'cr_empty'=>"Aucune création disponible dans cette famille pour le moment.",
    'co_eyebrow'=>'Nos partenaires',
    'co_h'=>'Découvrez les <em>coopératives</em>',
    'co_p'=>'Derrière chaque création, des femmes, des hommes et des savoir-faire.',
    'co_badge'=>'Partenaire TWIZA', 'co_count'=>'produits disponibles',
    'co_link'=>'Découvrir la coopérative', 'co_cta'=>'Voir toutes les coopératives',
    'fu_eyebrow'=>'Une transition vers', 'fu_h'=>'Les futurs <em>univers TWIZA</em>',
    'fu_p'=>"Au fur et à mesure de <b>l'activation des territoires et des filières</b>, ces coopératives et artisans <b>rejoindront progressivement</b> les univers correspondant à leur territoire et à leur savoir-faire.",
    'fu_strong'=>'Leur histoire continue. Ensemble.', 'fu_cta'=>'Découvrir nos univers',
    'hero_img'=>"`$img`creations-hero.jpg", 'final_img'=>"`$img`hero-souk.jpg"
  ]}
{/if}

{* Live data + BO copy from the twizacontent module. MERGE, never assign. *}
{if isset($twiza_content.creations) && $twiza_content.creations}
  {assign var=T value=$T|array_merge:$twiza_content.creations}
{/if}
{assign var=pageUrl value=($T.page_url|default:'')}
{assign var=famUrl  value=($T.fam_url|default:'')}
{assign var=famOn   value=($T.fam_active|default:0)}

<section id="content" class="page-cms page-cms-16 twiza-home twiza-creations"{if $isRTL} dir="rtl"{/if}>

  {* ============================ 1 · HERO ============================ *}
  {* Built like the Univers and Territoires heroes — eyebrow, rule, copy, two
     buttons, and the photograph filling its half of the wider box — so the
     page the « Univers du Maroc » card opens is recognisably one of ours.
     The slanted cream panel and its breadcrumb are gone with it: no other
     experience page carries a breadcrumb, and the theme hides the shop's own
     on this id.

     The mosaic keeps its OWN ratio (see .chero__media): it is one photograph
     already cut into eight tiles, and a cover crop against the copy's height
     ate the outer column and the bottom row of them. *}
  <section class="chero">
    <div class="wrap-wide chero__grid">
      <div class="chero__text">
        <span class="eyebrow"><svg class="dia" viewBox="0 0 24 24" fill="currentColor">{$DIA nofilter}</svg>{$T.hero_eyebrow}</span>
        <h1 class="chero__h1">{$T.hero_h1a} <em>{$T.hero_h1b}</em></h1>
        <div class="chero__rule"><i></i><svg viewBox="0 0 24 24" fill="currentColor">{$DIA nofilter}</svg><i class="o"></i></div>
        <p class="chero__lead">{$T.hero_h2}</p>
        <p class="chero__p">{$T.hero_p1 nofilter}</p>
        <p class="chero__p">{$T.hero_p2 nofilter}</p>
        <div class="chero__cta">
          <a class="btn btn--solid" href="#creations">{$T.hero_cta1} {include file='_partials/tw-arrow.tpl'}</a>
          {if !empty($T.coops_url)}
            <a class="btn btn--ghost" href="{$T.coops_url}">{$T.hero_cta2} {include file='_partials/tw-arrow.tpl'}</a>
          {/if}
        </div>
      </div>

      <div class="chero__media">
        <span class="chero__frame"><img src="{$T.hero_img}" alt="{$T.hero_eyebrow|escape:'html':'UTF-8'}" loading="eager"></span>

        {* The mockup sets these two lines in a hand face. The house has none —
           same call as .twiza-model .mscript: Playfair italic in accent, with a
           drawn swash under the second line instead of a font trick. They sign
           the photograph now that the panel that held them is gone. *}
        <div class="chero__script">
          <span>{$T.hero_script1}</span>
          <span class="chero__swash">{$T.hero_script2}
            <svg viewBox="0 0 120 10" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><path d="M2 6c22-5 46-5 68-1 14 2 32 3 48-1"/></svg>
          </span>
        </div>
      </div>
    </div>
  </section>

  {* ============================ 2 · LA TRANSITION ============================ *}
  <section class="section bg-cream ctrans">
    <div class="wrap ctrans__grid">
      <div class="ctrans__text">
        <h2 class="ctrans__h"><b>{$T.tr_h1}</b><b class="o">{$T.tr_h2}</b></h2>
        <p>{$T.tr_p1}</p>
        <p>{$T.tr_p2}</p>
        <p>{$T.tr_p3}</p>
        {if !empty($T.model_url)}
          <a class="ctrans__link" href="{$T.model_url}">{$T.tr_link} {include file='_partials/tw-arrow.tpl'}</a>
        {/if}
      </div>

      <ol class="cflow">
        {foreach $T.steps as $s}
          <li class="cflow__i">
            <span class="cflow__ic">
              {if !$s@first}
                <span class="cflow__arr" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></span>
              {/if}
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round">{$FIC[$s@index] nofilter}</svg>
            </span>
            <span class="cflow__ax" aria-hidden="true"></span>
            <span class="cflow__t">{$s.t nofilter}</span>
          </li>
        {/foreach}
      </ol>
    </div>
  </section>

  {* ============================ 3 · DÉCOUVREZ LEURS CRÉATIONS ============================ *}
  <section class="section bg-white ccrea" id="creations">
    <div class="wrap">
      <div class="section-head center">
        <span class="eyebrow center">{$T.cr_eyebrow}</span>
        <h2>{$T.cr_h nofilter}</h2>
      </div>

      {* One chip per craft family that actually holds products. Links, not
         script: a chip is a real URL, so it survives no-JS, back/forward and a
         shared link. `#creations` lands the reader on the grid it just filtered
         rather than back at the top of the page. *}
      {if !empty($T.families)}
        <div class="cchips" role="list">
          <a class="cchip{if !$famOn} is-on{/if}" role="listitem" href="{$pageUrl}#creations">{$T.cr_all}</a>
          {foreach $T.families as $f}
            <a class="cchip{if $famOn == $f.id} is-on{/if}" role="listitem" href="{$famUrl}{$f.id}#creations">{$f.name}</a>
          {/foreach}
        </div>
      {/if}

      {if !empty($T.products)}
        <div class="cgrid">
          {foreach $T.products as $product}
            {include file='_partials/tw-product-card.tpl' product=$product}
          {/foreach}
        </div>
        <div class="ccrea__cta">
          <a class="btn btn--ghost" href="{$T.all_url}">{$T.cr_cta} {include file='_partials/tw-arrow.tpl'}</a>
        </div>
      {else}
        <p class="cempty">{$T.cr_empty}</p>
      {/if}
    </div>
  </section>

  {* ============================ 4 · DÉCOUVREZ LES COOPÉRATIVES ============================ *}
  {if !empty($T.coops)}
  <section class="section bg-cream ccoop">
    <div class="wrap">
      <div class="section-head center">
        <span class="eyebrow center">{$T.co_eyebrow}</span>
        <h2>{$T.co_h nofilter}</h2>
        <p>{$T.co_p}</p>
      </div>

      <div class="ccoops">
        {foreach $T.coops as $c}
          <a class="ccoop-card" href="{$c.url|escape:'html':'UTF-8'}">
            <span class="ccoop-card__media">
              <img src="{$c.img|escape:'html':'UTF-8'}" alt="{$c.name|escape:'html':'UTF-8'}" loading="lazy">
              <span class="ccoop-card__ribbon">{$T.co_badge}</span>
            </span>
            <span class="ccoop-card__body">
              <span class="ccoop-card__n" dir="auto">{$c.name|escape:'html':'UTF-8'}</span>
              {* The count is the sellable one: a cooperative whose products are
                 all disabled must not advertise a catalogue nobody can reach. *}
              <span class="ccoop-card__c">{$c.n} {$T.co_count}</span>
              <span class="ccoop-card__go">{$T.co_link} {include file='_partials/tw-arrow.tpl'}</span>
            </span>
          </a>
        {/foreach}
      </div>

      {if !empty($T.coops_url)}
        <div class="ccoop__cta">
          <a class="btn btn--ghost" href="{$T.coops_url}">{$T.co_cta} {include file='_partials/tw-arrow.tpl'}</a>
        </div>
      {/if}
    </div>
  </section>
  {/if}

  {* ============================ 5 · LES FUTURS UNIVERS ============================ *}
  <section class="cfut">
    <div class="cfut__grid">
      <div class="cfut__media"><img src="{$T.final_img}" alt="{$T.fu_eyebrow|escape:'html':'UTF-8'}" loading="lazy"></div>

      <div class="cfut__body">
        <span class="eyebrow center">{$T.fu_eyebrow}</span>
        <h2 class="cfut__h">{$T.fu_h nofilter}</h2>
        <p class="cfut__p">{$T.fu_p nofilter}</p>
        <p class="cfut__strong">{$T.fu_strong}</p>
        {if !empty($T.univers_url)}
          <a class="btn btn--solid" href="{$T.univers_url}">{$T.fu_cta} {include file='_partials/tw-arrow.tpl'}</a>
        {/if}
      </div>

      {* Morocco, Western Sahara included. The outline is plotted from real
         coordinates — the Mediterranean and Atlantic coasts, the Algerian
         border, and the two straight Saharan lines — scaled 9.8 units per
         degree of longitude against 11.1 per degree of latitude, which is the
         ratio the two hold at this latitude. The hand-drawn shape it replaces
         was neither Morocco nor a decoration: too narrow, and its east border
         ran the wrong way. Filled softly rather than stroked alone, so it
         reads as a country at the size the band gives it.

         The khatem markers stand where the universes are being built. *}
      <div class="cfut__map" aria-hidden="true">
        <svg viewBox="-4 -4 167 172" fill="none" stroke="currentColor" stroke-width="2.4"
             stroke-linejoin="round" stroke-linecap="round">
          <path class="cfut__ml" d="M109.6 2.1L114.9 0.7L115.8 4.4L122.5 6.2L129.1 8.1L135.2 9.1L138.9 7.8L143.9 9.4L147.2 9.9L150 13.7L151.1 20.9L152.4 29.7L155.8 38.1L157.7 43.3L152.9 48.6L143.1 51.4L135.2 59.7L129.9 64.2L121.5 70.8L112.7 76.9L103.9 81.9L95.1 87.5L82.6 92.4L82.6 96.5L50 140.7L40.2 162.6L1 162.6L9.3 153.5L7.8 143L11.4 136.1L11.8 126.3L19.6 115.2L25.5 109.3L32.3 103L38.4 98L40.9 89.2L50 86.9L56.4 83L63.7 78L67.8 73.3L71.1 68L73.5 61.7L73.5 55.3L71.8 49.6L77 40.8L84.3 30.3L93.1 26.4L100.6 21.8L105.4 15.3L107.3 8.7Z"/>
          {* Khémisset and Bejaâd are 12 units apart at this scale, so the halos
             are 5.6: any wider and the two territories print as one blot. *}
          <g class="cfut__mx" fill="currentColor" stroke="none">
            <path d="M108.1 19.8L110.9 24L108.1 28.2L105.3 24Z"/>
            <path d="M104.9 31.4L107.7 35.6L104.9 39.8L102.1 35.6Z"/>
            <path d="M77.4 55.5L80.2 59.7L77.4 63.9L74.6 59.7Z"/>
          </g>
          <g class="cfut__mr" stroke-width="1">
            <circle cx="108.1" cy="24" r="5.6"/>
            <circle cx="104.9" cy="35.6" r="5.6"/>
            <circle cx="77.4" cy="59.7" r="5.6"/>
          </g>
        </svg>
      </div>
    </div>
  </section>

</section>
