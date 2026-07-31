{**
 * TWIZA Clair — "Notre modèle" experience page (CMS id 10)
 *
 * Fully self-contained & bilingual (FR / AR). All copy lives in the $T
 * dictionary below, keyed by the active shop language, so the same markup
 * renders correctly on /fr/ and /ar/ (with RTL). Names of partners / people
 * are proper nouns and stay identical across languages.
 *
 * Design system: reuses the homepage primitives by wrapping content in
 * `.twiza-home` (typography, .section full-bleed, .wrap, .bg-*, .eyebrow,
 * .section-head, .btn--*). Page-specific components (.mhero, .why4, .timeline,
 * .profiles, .partners, .vision) + RTL live under `.twiza-model` in twiza.3.css.
 *
 * To translate via the Back Office instead, the strings can later be migrated
 * to {l s='…' d='Shop.Theme.Twiza'} — kept inline here for reliability.
 *}

{* ---- asset base (child theme) ---- *}
{if isset($urls.child_theme_assets)}
  {assign var=img value="`$urls.child_theme_assets`img/twiza/"}
{else}
  {assign var=img value="`$urls.theme_assets`img/twiza/"}
{/if}
{assign var=isRTL value=($language.iso_code == 'ar')}

{* ---- icon paths (language-independent) ---- *}
{assign var=WIC value=[
  '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M5.6 5.6l2.8 2.8M15.6 15.6l2.8 2.8M18.4 5.6l-2.8 2.8M8.4 15.6l-2.8 2.8"/>',
  '<path d="M3 18v-3a9 9 0 0 1 18 0v3"/><path d="M3 18h4v-4M21 18h-4v-4M12 6V3"/>',
  '<path d="M12 21s-7-4.6-7-9.3A3.7 3.7 0 0 1 12 8a3.7 3.7 0 0 1 7-2.3c0 4.7-7 9.3-7 9.3Z"/>',
  '<path d="M3 21h18"/><path d="M7 21V11M12 21V7M17 21v-6"/><path d="M5 11l4-4 3 3 6-6"/>'
]}
{assign var=SIC value=[
  '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
  '<path d="M3 8l9-4 9 4-9 4-9-4Z"/><path d="M7 10.5V15c0 1.4 2.2 2.5 5 2.5s5-1.1 5-2.5v-4.5"/><path d="M21 8v5"/>',
  '<path d="M12 3l2.4 1.6 2.9-.2.9 2.7 2.4 1.6-1 2.7 1 2.7-2.4 1.6-.9 2.7-2.9-.2L12 21l-2.4-1.5-2.9.2-.9-2.7L2.5 14l1-2.7-1-2.7 2.4-1.6.9-2.7 2.9.2L12 3Z"/><path d="m9 12 2 2 4-4"/>',
  '<path d="M12 2l2.5 5 5.5.8-4 3.9.9 5.5L12 14.5 7.1 17.2 8 11.7l-4-3.9L9.5 7 12 2Z"/>',
  '<path d="M5 8h14l-1 11H6L5 8Z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/>',
  '<circle cx="6" cy="12" r="2.2"/><circle cx="18" cy="6" r="2.2"/><circle cx="18" cy="18" r="2.2"/><path d="M8 11l8-4M8 13l8 4"/>'
]}
{assign var=PIN value='<path d="M12 21s-6-5.2-6-10a6 6 0 0 1 12 0c0 4.8-6 10-6 10Z"/><circle cx="12" cy="11" r="2.2"/>'}

{* ---- copy dictionary ---- *}
{if $isRTL}
  {assign var=T value=[
    'hero_eyebrow'=>'نموذجنا',
    'hero_h1'=>'نموذجٌ في خدمة <em>المناطق</em> والنساء.',
    'hero_sub'=>'تُحوِّل «تويزا»، التي طوّرتها Station A، المهارات المحلية إلى فرصٍ اقتصادية مستدامة عبر سلاسل قيمةٍ شاملة ومسؤولة.',
    'hero_init'=>'مبادرة من', 'hero_cta1'=>'اكتشف منتجاتنا', 'hero_cta2'=>'تعرّف على نموذجنا',
    'why_eyebrow'=>'غايتنا', 'why_h2'=>'لماذا وُجدت «تويزا»',
    'why_p'=>'نموذجٌ صُمِّم لإطلاق الإمكانات الاقتصادية للمناطق ومواهبها.',
    'steps_eyebrow'=>'كيف نعمل', 'steps_h2'=>'نموذجنا في 6 مراحل',
    'steps_p'=>'نواكب التعاونيات بشكلٍ متكامل لبناء سلاسل قيمةٍ مستدامة وتنافسية.',
    'team_eyebrow'=>'فريق تويزا', 'team_h2'=>'فريقٌ متعدد التخصصات في خدمة الأثر',
    'team_p'=>'خبراءُ في التنمية المجالية والتجارة الإلكترونية والتسويق والجودة واللوجستيك ومواكبة التعاونيات، نعمل كل يومٍ لتعظيم الأثر الاقتصادي والاجتماعي لـ«تويزا».',
    'team_s1l'=>'خبيرًا ملتزمًا', 'team_s2l'=>'أقطاب كفاءات', 'team_s3l'=>'رسالة مشتركة',
    'team_cta'=>'تعرّف على الفريق',
    'resp_eyebrow'=>'مسؤولو المشاريع', 'resp_h2'=>'مسؤولون مخصّصون لكل سلسلة قيمة',
    'resp_p'=>'يتابع كلَّ مشروعٍ مسؤولٌ مخصّص يعمل مباشرة مع التعاونيات والشركاء المحليين لضمان الجودة والأداء والأثر.',
    'part_eyebrow'=>'شركاؤنا', 'part_h2'=>'يرافقوننا لنذهب أبعد',
    'vision_eyebrow'=>'رؤيتنا', 'vision_h2'=>'معًا، لنصنع مزيدًا من الفرص في المناطق.',
    'vision_p'=>'نؤمن بأن تثمين المهارات ومواكبة التعاونيات وتيسير الولوج إلى الأسواق يتيح بناء اقتصادٍ أكثر شمولًا وأكثر خلقًا للقيمة للنساء والشابات والمناطق المغربية.',
    'vision_cta'=>'انضمّ إلينا',
    'hero_img'=>"`$img`notre-modele-hero.jpg",'team_img'=>"`$img`zarbia-store.jpg",'vision_img'=>"`$img`teaset-sun.jpg",
    'cards'=>[
      ['t'=>'لماذا تويزا؟','d'=>'تزخر العديد من المناطق بالمهارات والمواهب لكنها لا تزال تفتقر إلى الفرص الاقتصادية، خصوصًا للنساء القرويات والشابات الحاصلات على شهادات.'],
      ['t'=>'رسالتنا','d'=>'بناء جسورٍ بين التعاونيات والمنتِجين والأسواق لتوليد مزيدٍ من الدخل والفرص المستدامة.'],
      ['t'=>'التزامنا','d'=>'نموذجٌ تضامني وشفّاف يضع الإنسان والإنصاف والجودة في صميم كل مرحلة من سلسلة القيمة.'],
      ['t'=>'أثرنا','d'=>'مزيدٌ من فرص العمل والدخل والآفاق للنساء والتعاونيات في المناطق المغربية.']
    ],
    'steps'=>[
      ['t'=>'التعريف','d'=>'نحدّد الشُّعب والمهارات ذات الإمكانات العالية.'],
      ['t'=>'المواكبة','d'=>'نواكب التعاونيات عبر التكوين وتعزيز القدرات.'],
      ['t'=>'الهيكلة والجودة','d'=>'نساعد على تحسين معايير الإنتاج والجودة.'],
      ['t'=>'التثمين','d'=>'نبتكر عوالم علاماتٍ تجارية ونُبرِز المنتجات وحكايات المنتِجين.'],
      ['t'=>'التسويق','d'=>'نسوّق المنتجات تحت علامة «تويزا» عبر منصتنا للتجارة الإلكترونية وشركائنا.'],
      ['t'=>'التوزيع العادل','d'=>'تُوزَّع الفرص بين التعاونيات وفق معايير واضحة للجودة والإنصاف.']
    ],
    'profiles'=>[
      ['name'=>'Badre Said','img'=>"`$img`resp-badre-said.jpg",'role'=>'مسؤول','spec'=>'الصناعة التقليدية والعافية'],
      ['name'=>'Oumaima Yahyai','img'=>"`$img`resp-oumaima-yahyai.jpg",'role'=>'مسؤولة','spec'=>'منتجات الأرض'],
      ['name'=>'Redouane Agoudal','img'=>"`$img`resp-redouane-agoudal.jpg",'role'=>'مسؤول','spec'=>'التنمية المجالية'],
      ['name'=>'Siham Bouklata','img'=>"`$img`resp-siham-bouklata.jpg",'role'=>'مسؤولة','spec'=>'الجودة والإنتاج']
    ],
    'partners'=>[
      ['n'=>'Station A','s'=>'حاضنة وابتكار'],
      ['n'=>'ONSSA','s'=>'شريك مؤسساتي'],
      ['n'=>'Maroc PME','s'=>'شريك مؤسساتي'],
      ['n'=>'ANAPEC','s'=>'شريك التشغيل'],
      ['n'=>'Enabel','s'=>'التعاون البلجيكي'],
      ['n'=>'USAID','s'=>'شريك التنمية']
    ]
  ]}
{else}
  {assign var=T value=[
    'hero_eyebrow'=>'Notre modèle',
    'hero_h1'=>'Un modèle au service des <em>territoires</em> et des femmes.',
    'hero_sub'=>'TWIZA, développée par Station A, transforme les savoir-faire locaux en opportunités économiques durables à travers des chaînes de valeur inclusives et responsables.',
    'hero_init'=>'Une initiative', 'hero_cta1'=>'Découvrir nos produits', 'hero_cta2'=>'Voir notre modèle',
    'why_eyebrow'=>"Notre raison d'être", 'why_h2'=>'Pourquoi TWIZA existe',
    'why_p'=>'Un modèle pensé pour révéler le potentiel économique des territoires et de leurs talents.',
    'steps_eyebrow'=>'Comment nous opérons', 'steps_h2'=>'Notre modèle en 6 étapes',
    'steps_p'=>'Nous accompagnons les coopératives de manière complète afin de construire des chaînes de valeur durables et compétitives.',
    'team_eyebrow'=>"L'équipe TWIZA", 'team_h2'=>"Une équipe pluridisciplinaire au service de l'impact",
    'team_p'=>"Experts en développement territorial, e-commerce, marketing, qualité, logistique et accompagnement des coopératives, nous travaillons chaque jour pour maximiser l'impact économique et social de TWIZA.",
    'team_s1l'=>'experts engagés', 'team_s2l'=>'pôles de compétences', 'team_s3l'=>'mission commune',
    'team_cta'=>"Découvrir l'équipe",
    'resp_eyebrow'=>'Responsables de projets', 'resp_h2'=>'Des responsables dédiés à chaque chaîne de valeur',
    'resp_p'=>"Chaque projet est suivi par un responsable dédié qui travaille directement avec les coopératives et les partenaires locaux afin de garantir la qualité, la performance et l'impact.",
    'part_eyebrow'=>'Nos partenaires', 'part_h2'=>'Ils nous accompagnent pour aller plus loin',
    'vision_eyebrow'=>'Notre vision', 'vision_h2'=>"Ensemble, créons plus d'opportunités dans les territoires.",
    'vision_p'=>"Nous croyons qu'en valorisant les savoir-faire, en accompagnant les coopératives et en facilitant l'accès aux marchés, il est possible de construire une économie plus inclusive et plus créatrice de valeur pour les femmes, les jeunes femmes et les territoires marocains.",
    'vision_cta'=>'Nous rejoindre',
    'hero_img'=>"`$img`notre-modele-hero.jpg",'team_img'=>"`$img`zarbia-store.jpg",'vision_img'=>"`$img`teaset-sun.jpg",
    'cards'=>[
      ['t'=>'Pourquoi TWIZA ?','d'=>"De nombreux territoires regorgent de savoir-faire et de talents mais manquent encore d'opportunités économiques, particulièrement pour les femmes rurales et les jeunes femmes diplômées."],
      ['t'=>'Notre mission','d'=>"Créer des ponts entre les coopératives, les producteurs et les marchés afin de générer plus de revenus et d'opportunités durables."],
      ['t'=>'Notre engagement','d'=>"Un modèle solidaire et transparent qui place l'humain, l'équité et la qualité au cœur de chaque étape de la chaîne de valeur."],
      ['t'=>'Notre impact','d'=>"Plus d'emplois, plus de revenus et plus d'opportunités pour les femmes et les coopératives dans les territoires marocains."]
    ],
    'steps'=>[
      ['t'=>'Identification','d'=>'Nous identifions les filières et savoir-faire à fort potentiel.'],
      ['t'=>'Accompagnement','d'=>'Nous accompagnons les coopératives à travers la formation et le renforcement des capacités.'],
      ['t'=>'Structuration & Qualité','d'=>'Nous aidons à améliorer les standards de production et la qualité.'],
      ['t'=>'Valorisation','d'=>'Nous créons des univers de marque et mettons en valeur les produits et les histoires des producteurs.'],
      ['t'=>'Commercialisation','d'=>'Nous commercialisons les produits sous la marque TWIZA via notre plateforme e-commerce et nos partenaires.'],
      ['t'=>'Répartition équitable','d'=>"Les opportunités sont réparties entre les coopératives selon des critères clairs de qualité et d'équité."]
    ],
    'profiles'=>[
      ['name'=>'Badre Said','img'=>"`$img`resp-badre-said.jpg",'role'=>'Responsable','spec'=>'Artisanat & Bien-être'],
      ['name'=>'Oumaima Yahyai','img'=>"`$img`resp-oumaima-yahyai.jpg",'role'=>'Responsable','spec'=>'Produits du terroir'],
      ['name'=>'Redouane Agoudal','img'=>"`$img`resp-redouane-agoudal.jpg",'role'=>'Responsable','spec'=>'Développement territorial'],
      ['name'=>'Siham Bouklata','img'=>"`$img`resp-siham-bouklata.jpg",'role'=>'Responsable','spec'=>'Qualité & Production']
    ],
    'partners'=>[
      ['n'=>'Station A','s'=>'Incubateur & Innovation'],
      ['n'=>'ONSSA','s'=>'Partenaire institutionnel'],
      ['n'=>'Maroc PME','s'=>'Partenaire institutionnel'],
      ['n'=>'ANAPEC','s'=>'Partenaire emploi'],
      ['n'=>'Enabel','s'=>'Coopération belge'],
      ['n'=>'USAID','s'=>'Partenaire développement']
    ]
  ]}
{/if}

{* If the "Twiza Content" module is active, its BO-editable content (same shape,
   already merged with these defaults + resolved photo URLs) overrides $T. *}
{if isset($twiza_content.model) && $twiza_content.model}
  {assign var=T value=$twiza_content.model}
{/if}

<section id="content" class="page-cms page-cms-10 twiza-home twiza-model"{if $isRTL} dir="rtl"{/if}>

  {* ============================ 1 · HERO ============================ *}
  <section class="mhero">
    <div class="mhero__grid">
      <div class="mhero__text">
        <span class="eyebrow">{$T.hero_eyebrow}</span>
        <h1>{$T.hero_h1 nofilter}</h1>
        <p class="mhero__sub">{$T.hero_sub}</p>
        <div class="mhero__by"><span>{$T.hero_init}</span> <span class="chip"><i></i>Station A</span></div>
        <div class="mhero__cta">
          <a class="btn btn--solid" href="{$urls.base_url}#selection">{$T.hero_cta1}</a>
          <a class="btn btn--ghost" href="#modele">{$T.hero_cta2}</a>
        </div>
      </div>
      <div class="mhero__media">
        <img src="{$T.hero_img}" alt="{$T.hero_eyebrow}" loading="eager">
      </div>
    </div>
  </section>

  {* ============================ 2 · POURQUOI TWIZA ============================ *}
  <section class="section bg-white">
    <div class="wrap">
      <div class="section-head center" style="margin-bottom:48px">
        <span class="eyebrow center">{$T.why_eyebrow}</span>
        <h2>{$T.why_h2}</h2>
        <p>{$T.why_p}</p>
      </div>
      <div class="why4">
        {foreach $T.cards as $c}
          <article class="wcard">
            <div class="wcard__num">0{$c@iteration}</div>
            <div class="wcard__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">{$WIC[$c@index] nofilter}</svg></div>
            <h3>{$c.t}</h3>
            <p>{$c.d}</p>
          </article>
        {/foreach}
      </div>
    </div>
  </section>

  {* ============================ 3 · 6 ÉTAPES ============================ *}
  <section class="section bg-cream" id="modele">
    <div class="wrap">
      <div class="section-head center" style="margin-bottom:52px">
        <span class="eyebrow center">{$T.steps_eyebrow}</span>
        <h2>{$T.steps_h2}</h2>
        <p>{$T.steps_p}</p>
      </div>
      <div class="timeline">
        {foreach $T.steps as $s}
          <div class="tstep">
            <div class="tstep__dot"><span class="tstep__n">{$s@iteration}</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">{$SIC[$s@index] nofilter}</svg></div>
            <div class="tstep__body"><h3>{$s.t}</h3><p>{$s.d}</p></div>
          </div>
        {/foreach}
      </div>
    </div>
  </section>

  {* ============================ 4 · ÉQUIPE ============================ *}
  <section class="section bg-white">
    <div class="wrap team__grid">
      <div>
        <span class="eyebrow">{$T.team_eyebrow}</span>
        <h2 style="font-size:clamp(28px,3.2vw,42px);margin-top:16px">{$T.team_h2}</h2>
        <p style="color:var(--muted);margin-top:18px;font-size:17.5px">{$T.team_p}</p>
        <div class="team__stats">
          <div class="tstat"><div class="tstat__n">60+</div><div class="tstat__l">{$T.team_s1l}</div></div>
          <div class="tstat"><div class="tstat__n">5</div><div class="tstat__l">{$T.team_s2l}</div></div>
          <div class="tstat"><div class="tstat__n">1</div><div class="tstat__l">{$T.team_s3l}</div></div>
        </div>
        <a class="btn btn--green" href="#responsables">{$T.team_cta}</a>
      </div>
      <div class="team__media">
        <img src="{$T.team_img}" alt="{$T.team_eyebrow}" loading="lazy">
        <div class="pat"></div>
      </div>
    </div>
  </section>

  {* ============================ 5 · RESPONSABLES ============================ *}
  <section class="section bg-cream" id="responsables">
    <div class="wrap">
      <div class="section-head" style="margin-bottom:44px">
        <span class="eyebrow">{$T.resp_eyebrow}</span>
        <h2>{$T.resp_h2}</h2>
        <p>{$T.resp_p}</p>
      </div>
      <div class="profiles">
        {foreach $T.profiles as $p}
          <article class="profile">
            <div class="profile__media"><img src="{$p.img}" alt="{$p.name}" loading="lazy"></div>
            <div class="profile__body">
              <div class="profile__name">{$p.name}</div>
              <div class="profile__role">{$p.role}</div>
              <div class="profile__spec"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">{$PIN nofilter}</svg>{$p.spec}</div>
            </div>
          </article>
        {/foreach}
      </div>
    </div>
  </section>

  {* ============================ 6 · PARTENAIRES ============================ *}
  <section class="section bg-white">
    <div class="wrap">
      <div class="section-head center" style="margin-bottom:44px">
        <span class="eyebrow center">{$T.part_eyebrow}</span>
        <h2>{$T.part_h2}</h2>
      </div>
      <div class="partners">
        {foreach $T.partners as $p}
          <div class="plogo">
            {if $p.img}
              <img class="plogo__img" src="{$p.img}" alt="{$p.n}" loading="lazy">
            {else}
              <div class="plogo__name">{$p.n}<small>{$p.s}</small></div>
            {/if}
          </div>
        {/foreach}
      </div>
    </div>
  </section>

  {* ============================ 7 · VISION ============================ *}
  <section class="section bg-cream">
    <div class="wrap">
      <div class="vision vision--light">
        <img src="{$T.vision_img}" alt="{$T.vision_eyebrow}" loading="lazy">
        <div class="vision__body">
          <span class="eyebrow">{$T.vision_eyebrow}</span>
          <h2>{$T.vision_h2}</h2>
          <p>{$T.vision_p}</p>
          <a class="btn btn--green" href="{$urls.pages.contact}">{$T.vision_cta}</a>
        </div>
      </div>
    </div>
  </section>

</section>
