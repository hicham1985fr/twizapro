{**
 * TWIZA Clair — "Notre modèle" experience page (CMS id 10)
 *
 * Rebuilt 2026-08-07 from the nine design mockups (shots/notre-modele-section-*).
 * The previous seven-section version (hero / pourquoi / 6 étapes / équipe /
 * responsables / partenaires / vision) is gone: the mockups carry no équipe or
 * responsables band, and that was a content decision, not an oversight.
 *
 * Sections: 1 hero · 2 l'esprit de Twiza · 3 la vente solidaire ·
 *           4 pourquoi Twiza · 5 le modèle intégré · 6 nos univers ·
 *           7 nos partenaires · 8 notre impact · 9 ensemble.
 * Bands alternate cream/white so the page keeps the homepage's rhythm.
 *
 * Fully self-contained & bilingual (FR / AR). All copy lives in the $T
 * dictionary below, keyed by the active shop language, so the same markup
 * renders on /fr/ and /ar/ (with RTL). Proper nouns stay identical.
 *
 * Design system: reuses the homepage primitives by wrapping content in
 * `.twiza-home` (typography, .section full-bleed, .wrap, .bg-*, .eyebrow,
 * .btn--*). Page-specific components live under `.twiza-model` in twiza.4.css.
 *
 * ⚠ THE FOUR DIAGRAMS ARE FLAT ART WITH THEIR LABELS BAKED IN (2026-08-16):
 *   modele-ecosysteme / modele-vente-solidaire / modele-integre / modele-univers.
 *   Two of them now have an Arabic twin (`-ar`, see $dia below); the other two
 *   are still French-only, which is what the paragraph beneath describes.
 *   They replaced the ph/*.svg placeholders. Their labels are pixels, so they do
 *   NOT translate: an Arabic reader sees French inside the frame. The Arabic
 *   `*_dia_alt` strings are the ONLY thing that carries their content on /ar/,
 *   and the same is true for a screen reader or a crawler in either language.
 *   Keep every alt a faithful description of what the artwork actually shows —
 *   two of them were rewritten with this art because the mechanism it draws had
 *   changed (rotation, not least-sold priority; seven crafts, not three).
 *
 * ⚠ THE PHOTOGRAPHS ARE PLACEHOLDERS TOO — borrowed from the existing theme
 *   library so the layout holds. Every slot is listed in the handoff; swap the
 *   *_img values as the real photography arrives.
 *
 * ⚠ EVERY FIGURE IS A PLACEHOLDER taken from the mockups, and the mockups
 *   disagree with each other (30+ vs 12+ territoires, 5 000+ vs 10 000+
 *   artisans). Do not treat these as published numbers until confirmed.
 *}

{* ---- asset base (child theme) ---- *}
{if isset($urls.child_theme_assets)}
  {assign var=img value="`$urls.child_theme_assets`img/twiza/"}
{else}
  {assign var=img value="`$urls.theme_assets`img/twiza/"}
{/if}
{assign var=isRTL value=($language.iso_code == 'ar')}

{* ---- language-twinned artwork ----
   The schémas carry their labels painted into the pixels, so a translated one
   is a second FILE, not a second string: `name.webp` reads in French,
   `name-ar.webp` in Arabic. Only the two below have a twin drawn so far, so
   only they interpolate {$dia} — appending it to a schéma whose `-ar` file does
   not exist would break the image on /ar/ rather than leave it in French. *}
{assign var=dia value=($isRTL) ? '-ar' : ''}

{* ---- redraw stamp ----
   A schéma is redrawn IN PLACE: the shop hands over a new picture, the same
   filename takes the new pixels. But the theme serves its assets with
   `max-age=604800`, so every browser that has already seen the page keeps the
   old drawing for a week and the redraw looks like it never happened. The stamp
   gives the redrawn file a URL nothing has cached. Bump it — the date of the
   redraw — whenever one of the four schémas below is replaced. *}
{assign var=dv value='?v=20260819'}

{* ---- destinations (see §links in the handoff) ---- *}
{assign var=uShop value=$link->getCategoryLink(2)}
{assign var=uUnivers value=$link->getCMSLink(13)}
{* « Devenir partenaire » and « Rejoindre TWIZA » are the same invitation worded
   twice, and the brief TWIZA_Formulaire_Devenir_Partenaire_Redirection forbids
   sending either to the customer-support contact form: both open the dedicated
   page. No CTA on this page reaches the contact form any more — the two that
   used to, « Découvrir nos partenaires » and « Voir notre impact en détail »,
   now open the partner logos below and the cooperatives landing, the two things
   they actually promise. That closes the labelling question this comment used
   to hold open. *}
{assign var=uPartner value=$link->getModuleLink('twizacontent','partner')}
{assign var=uCoops value=$link->getModuleLink('cooperativemaker','list')}
{* $urls.pages.index, never $urls.base_url: base_url has no language segment and
   https://twiza.pro/ 302s to /ar/, so a base_url href sends a French visitor to
   the Arabic home page. The module builds the same destination for §9's cards —
   see twizacontent::getModelContent(), which must stay in step with this. *}
{assign var=uTerr value="`$urls.pages.index`#territoires"}

{* ---- icon set (language-independent, 24×24 stroked) ---- *}
{assign var=IC value=[
  'users'=>'<path d="M16 19v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 17.5V19"/><circle cx="9.5" cy="8" r="3.2"/><path d="M17.2 14.3a3.5 3.5 0 0 1 2.8 3.2V19"/><path d="M15.5 5.2a3.2 3.2 0 0 1 0 5.6"/>',
  'home'=>'<path d="M4 10.5 12 4l8 6.5V19a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-8.5Z"/><path d="M9.5 20v-5.5h5V20"/>',
  'heart'=>'<path d="M12 20.3 4.8 13a4.4 4.4 0 1 1 7.2-4.9A4.4 4.4 0 1 1 19.2 13L12 20.3Z"/>',
  'chart'=>'<path d="M4 20h16"/><path d="M7.5 20v-5M12 20V9.5M16.5 20v-8"/><path d="m5 10 4-4 3.5 3.5L19 3"/>',
  'pin'=>'<path d="M12 21s-6.5-5.4-6.5-10.5a6.5 6.5 0 0 1 13 0C18.5 15.6 12 21 12 21Z"/><circle cx="12" cy="10.5" r="2.4"/>',
  'shield'=>'<path d="m12 3 7 3v5.5c0 4.3-3 7.6-7 9-4-1.4-7-4.7-7-9V6l7-3Z"/><path d="m9 12 2 2 4-4"/>',
  'mountain'=>'<path d="M3 19h18"/><path d="m3 19 5.5-8 3.5 5 2.5-3.5L21 19"/><circle cx="17" cy="6" r="1.9"/>',
  'network'=>'<circle cx="12" cy="12" r="8.4"/><path d="M12 3.6c2.5 2.3 2.5 14.5 0 16.8M12 3.6c-2.5 2.3-2.5 14.5 0 16.8"/><path d="M4.2 9.4h15.6M4.2 14.6h15.6"/>',
  'handshake'=>'<path d="M3 10.5 6.5 7a2 2 0 0 1 2.8 0L12 9.7 14.7 7a2 2 0 0 1 2.8 0L21 10.5"/><path d="M21 10.5v3.2l-3.4 3.4a1.7 1.7 0 0 1-2.4 0L12 13.9l-3.2 3.2a1.7 1.7 0 0 1-2.4 0L3 13.7v-3.2"/>',
  'globe'=>'<circle cx="12" cy="12" r="8.4"/><path d="M3.6 12h16.8"/><path d="M12 3.6c2.4 2.4 2.4 14.4 0 16.8M12 3.6c-2.4 2.4-2.4 14.4 0 16.8"/>',
  'target'=>'<circle cx="12" cy="12" r="8.4"/><circle cx="12" cy="12" r="4.5"/><circle cx="12" cy="12" r="1.1" fill="currentColor" stroke="none"/>',
  'briefcase'=>'<rect x="3" y="7.5" width="18" height="12" rx="2"/><path d="M8.5 7.5V6a2 2 0 0 1 2-2h3a2 2 0 0 1 2 2v1.5"/><path d="M3 12.5h18"/>',
  'expert'=>'<circle cx="9.5" cy="8" r="3.4"/><path d="M3.5 19.5v-1a4 4 0 0 1 4-4h4"/><path d="m17.5 12.5 1.3 2.5 2.7.4-2 1.9.5 2.7-2.5-1.3-2.5 1.3.5-2.7-2-1.9 2.7-.4 1.3-2.5Z"/>',
  'coins'=>'<ellipse cx="12" cy="6" rx="7.4" ry="2.9"/><path d="M4.6 6v12c0 1.6 3.3 2.9 7.4 2.9s7.4-1.3 7.4-2.9V6"/><path d="M4.6 12c0 1.6 3.3 2.9 7.4 2.9s7.4-1.3 7.4-2.9"/>',
  'bag'=>'<path d="M5.5 8h13l1 12.5h-15L5.5 8Z"/><path d="M9 8V6.2a3 3 0 0 1 6 0V8"/>',
  'basket'=>'<path d="M4 9.5h16l-1.4 9a2 2 0 0 1-2 1.7H7.4a2 2 0 0 1-2-1.7L4 9.5Z"/><path d="m8.5 9.5 2.2-5M15.5 9.5l-2.2-5"/><path d="M9.5 13.5v3M14.5 13.5v3"/>',
  'arrow'=>'<path d="M5 12h14M13 6l6 6-6 6"/>'
]}

{* ---- copy dictionary ---- *}
{if $isRTL}
  {assign var=T value=[
    'hero_eyebrow'=>'نموذجنا',
    'hero_h1'=>'ليس المنتج هو ابتكارنا.<br><em>بل النموذج.</em>',
    'hero_p1'=>'الصناعة التقليدية تملك المهارة أصلًا.<br>والمناطق تزخر بالثروات أصلًا.<br>والأسواق قائمة أصلًا.',
    'hero_p2'=>'ابتكار «تويزا» هو ربط هذه الأبعاد الثلاثة داخل <b>نموذجٍ فريد</b> يحوّل المهارات الحرفية إلى <b>فرصٍ اقتصادية مستدامة</b>.',
    'hero_cta'=>'استكشف السوق',
    'hero_dia_alt'=>'رسمٌ توضيحي: الحرفيّون والمناطق والأسواق يجمعها نموذج «تويزا»، ومعها روافع النموذج الخمس — المواكبة، والتثمين، والتسويق، والبيع التضامني، والأثر.',
    'stats'=>[
      ['n'=>'+30','l'=>'مناطق مثمَّنة','s'=>'في كل أنحاء المغرب','img'=>"`$img`hero-souk.jpg"],
      ['n'=>'+5 000','l'=>'حرفيّون مواكَبون','s'=>'بشغفٍ والتزام','img'=>"`$img`market-woman.jpg"],
      ['n'=>'+800','l'=>'تعاونيات شريكة','s'=>'نساءٌ ورجالٌ ملتزمون','img'=>"`$img`zarbia-hall.jpg"],
      ['n'=>'+20 000','l'=>'منتجات مُدرَجة','s'=>'أصيلة وذات جودة','img'=>"`$img`ceramic.jpg"]
    ],

    'soul_eyebrow'=>'روح تويزا',
    'soul_h2'=>'قبل الإنترنت بزمن،<br>كانت «تويزا» توصل<br>المجتمعات ببعضها.',
    'soul_img'=>"`$img`loom-zarbia.jpg",
    'soul_rows'=>[
      ['ic'=>'users','t'=>'في الثقافة الأمازيغية، تدلّ «تويزا» على تقليدٍ عريق قائم على <b>التعاون والتآزر</b>.'],
      ['ic'=>'home','t'=>'كان أفراد المجتمع <b>يوحّدون جهودهم</b> لبناء منزل أو حصاد الحقول أو إعانة أسرة.'],
      ['ic'=>'heart','t'=>'لم يكن أحدٌ ينجح وحده. كان الجميع يتقدّم <b>معًا</b>.']
    ],
    'soul_quote'=>'روح «تويزا» هي الإيمان بأن القيمة تولد حين تتساند المواهب.',
    'soul_cap'=>'قيمٌ أمازيغية، بالأمس واليوم',

    'sol_eyebrow'=>'البيع التضامني',
    'sol_h2'=>'وماذا لو لم يتوقف التضامن<br><em>عند الشراء؟</em>',
    'sol_script'=>'في «تويزا»، نتقاسم أيضًا <em>فرص البيع</em>.',
    'sol_p1'=>'في المنصات التجارية التقليدية، تذهب المبيعات غالبًا إلى البائعين الأكثر ظهورًا.',
    'sol_p2'=>'<b>في «تويزا»، تُوزَّع كل طلبية بإنصاف بفضل خوارزمية البيع التضامني.</b> تمنح الأولوية لمن استفادوا أقل، ليتمكّن كلٌّ من النمو والعيش من مهارته وإشعاع منطقته.',
    'sol_dia_alt'=>'رسمٌ توضيحي: البيع التضامني بالتناوب. تُوزَّع الطلبيات بالتناوب بين حرفيّينا — الطلبية «أ» إلى الحرفي الأول، و«ب» إلى الثاني، و«ج» إلى الثالث، و«د» إلى الرابع — فكل طلبيةٍ تدعم حرفيًّا مختلفًا. والدورة: تمرّ طلبيتك، فتدعم حرفيًّا، ثم تنتقل الطلبية إلى حرفيٍّ آخر، فينمو المجتمع كلّه معًا.',
    'sol_hl'=>'أكثر من مجرّد منصة تجارية، <b>«تويزا» محرّكُ فرصٍ</b> في خدمة <b>تجارةٍ أكثر عدلًا وإنسانية</b>.',
    'sol_change_h'=>'ما الذي يتغيّر',
    'sol_change'=>[
      ['ic'=>'users','t'=>'مزيد من الإنصاف','d'=>'لكلٍّ فرصته في البيع والتقدّم.'],
      ['ic'=>'chart','t'=>'مزيد من الدخل','d'=>'مزيدٌ من الحرفيين والتعاونيات يعيشون من نشاطهم.'],
      ['ic'=>'pin','t'=>'مزيد من المناطق','d'=>'تبقى القيمة وتُخلق في الجهات الأكثر حاجةً إليها.'],
      ['ic'=>'heart','t'=>'مزيد من المعنى','d'=>'يصبح كل شراءٍ فعلًا تضامنيًا ومسؤولًا.'],
      ['ic'=>'shield','t'=>'مزيد من الثقة','d'=>'نظامٌ شفّاف وعادل ومسؤول.']
    ],
    'sol_cta'=>'اجعل من مشترياتك المقبلة فرصة',
    'sol_cta_sub'=>'اكتشف المنتجات التي تمنح المناطق قيمةً أكبر.',

    'terr_eyebrow'=>'لماذا تويزا',
    'terr_h2'=>'لكل منطقة <em>حكاية.</em>',
    'terr_p1'=>'من جبال الأطلس إلى واحات الجنوب، ومن المدن العتيقة إلى أبعد القرى، تزخر كل منطقة مغربية بمهاراتٍ ومواهب وموارد فريدة.',
    'terr_p2'=>'وُجدت «تويزا» لتكشف هذه الثروة وتثمّنها وتفتح لها أبواب الأسواق.',
    'terr_img'=>"`$img`souk-ceramics.jpg",
    'terr_cols'=>[
      ['ic'=>'mountain','t'=>'ثروة محلية','d'=>'مهاراتٌ أصيلة وموارد فريدة.'],
      ['ic'=>'users','t'=>'مواهب محلية','d'=>'نساءٌ ورجالٌ شغوفون يُحيون منطقتهم.'],
      ['ic'=>'network','t'=>'ربطٌ بالأسواق','d'=>'نربط المناطق بفرص اليوم والغد.']
    ],
    'terr_quote'=>'رسالتنا: أن نجعل من كل منطقة <b>فاعلًا اقتصاديًا</b> قويًا ومستدامًا.',
    'terr_stats'=>[
      ['ic'=>'pin','n'=>'+12','l'=>'جهات مغطّاة'],
      ['ic'=>'users','n'=>'+1 000','l'=>'مجتمعات مواكَبة'],
      ['ic'=>'handshake','n'=>'+10 000','l'=>'حرفيّون وتعاونيات مُعبَّؤون'],
      ['ic'=>'globe','n'=>'1','l'=>'هدفٌ واحد — تنمية المناطق عبر الاقتصاد المحلي']
    ],
    'terr_bridge'=>'«تويزا»، الجسر بين المناطق والعالم.',
    'terr_bridge_cta'=>'استكشف السوق',

    'loop_eyebrow'=>'نموذجنا',
    'loop_h2'=>'نموذجٌ متكامل<br>لخلق <em>قيمةٍ أكبر.</em>',
    'loop_p1'=>'تربط «تويزا» الحرفيين والتعاونيات والمناطق والأسواق عبر نموذجٍ متكامل يحوّل كل حلقة من سلسلة القيمة.',
    'loop_p2'=>'من المواكبة إلى التسويق، نبني منظومةً فعّالة وشاملة ومستدامة.',
    'loop_hl'=>'<b>قوتنا: مقاربة 360°</b> تخلق القيمة في كل مرحلة.',
    'loop_dia_alt'=>'رسمٌ توضيحي: مراحل نموذج «تويزا» الست — المواكبة، والتثمين، والتسويق، والبيع التضامني، والتطوير، وتوليد الأثر — في دورةٍ متصلة.',
    'loop_traits'=>[
      ['ic'=>'target','t'=>'متكامل','d'=>'منظومةٌ كاملة تغطي سلسلة القيمة بأكملها.'],
      ['ic'=>'network','t'=>'قابل للتوسّع','d'=>'نموذجٌ قابل للتكرار في كل المناطق والشُّعب.'],
      ['ic'=>'shield','t'=>'مستدام','d'=>'حلولٌ دائمة تُحدث أثرًا حقيقيًا وقابلًا للقياس.'],
      ['ic'=>'users','t'=>'شامل','d'=>'نموذجٌ يضع الإنسان والإنصاف والتضامن في صميم النمو.']
    ],

    'univ_eyebrow'=>'عوالمنا',
    'univ_h2'=>'عوالمنا، مرآةُ<br>مناطقنا<br><em>ومواهبنا.</em>',
    'univ_p1'=>'كل عالمٍ في «تويزا» مُنتقًى بعناية ليمثّل جوهر تراثنا وغنى مهاراتنا وحاجات اليوم.',
    'univ_p2'=>'هذه العوالم هي أعمدتنا. تحكي من نحن وما ندافع عنه.',
    'univ_card'=>'الأصالة والجودة والأثر والاعتزاز المحلي: تلك هي <b>القيم</b> التي توجّه كل عالمٍ من عوالمنا.',
    'univ_cta'=>'اكتشف عوالمنا',
    'univ_cap'=>'اغمر نفسك في تنوّع شُعبنا المميّزة.',
    'univ_dia_alt'=>'تركيبةٌ مصوّرة لعوالمنا الحرفية — النباتات الطبية، والتطريز، والفخار، والزليج، وصناعة الخوص، وصناعة المعادن، والخزف المزخرف — والمناطق التي تأتي منها. وخلف كل عالمٍ نساءٌ ورجالٌ وحكاياتٌ ومناطق، ومستقبلٌ يُبنى.',

    'part_eyebrow'=>'شركاؤنا',
    'part_h2'=>'معًا، <em>نذهب أبعد</em><br>ونصنع أثرًا أكبر.',
    'part_p'=>'تعتمد «تويزا» على منظومة <b>شركاء ملتزمين</b> إلى جانبنا لدعم المقاولين و<b>تثمين المناطق</b> وبناء اقتصادٍ أكثر <b>إنسانية</b> و<b>استدامة</b>.',
    'part_img'=>"`$img`market-man.jpg",
    'part_cols'=>[
      ['ic'=>'users','t'=>'مؤسسات','d'=>'هيئاتٌ عمومية تؤمن بالمقاولة وبتنمية المناطق.'],
      ['ic'=>'handshake','t'=>'منظمات','d'=>'جمعياتٌ ومؤسسات ملتزمة بالإدماج والتكوين والأثر الاجتماعي.'],
      ['ic'=>'briefcase','t'=>'شركات','d'=>'مقاولاتٌ مسؤولة تدعم الابتكار والصنع في المغرب والتشغيل.'],
      ['ic'=>'expert','t'=>'خبراء وشبكة','d'=>'خبراءُ ومرشدون يتقاسمون تجربتهم ويفتحون فرصًا جديدة.']
    ],
    'part_quote'=>'شبكةُ ثقةٍ في خدمة رسالةٍ مشتركة:<br><b>تثمين الإنسان وبناء غدٍ أفضل.</b>',
    'part_bar'=>'لا قيمة لنموذجٍ ما لم يجمع<br><b>من يؤمنون به.</b>',
    'part_cta'=>'اكتشف شركاءنا',
    'part_cap'=>'اطّلع على جميع شركائنا والتزاماتهم',
    'part_logos_h'=>'يمنحوننا ثقتهم',
    'partners'=>[
      ['n'=>'Station A','s'=>'حاضنة وابتكار'],
      ['n'=>'ONSSA','s'=>'شريك مؤسساتي'],
      ['n'=>'Maroc PME','s'=>'شريك مؤسساتي'],
      ['n'=>'ANAPEC','s'=>'شريك التشغيل'],
      ['n'=>'Enabel','s'=>'التعاون البلجيكي'],
      ['n'=>'USAID','s'=>'شريك التنمية']
    ],

    'imp_eyebrow'=>'أثرنا',
    'imp_h2'=>'آثارٌ ملموسة،<br>وحياةٌ <em>تتغيّر.</em>',
    'imp_p'=>'كل فعلٍ على «تويزا» يولّد أثرًا إيجابيًا على الإنسان والمناطق والاقتصاد المحلي. وكل يومٍ يكبر هذا الأثر.',
    'imp_img'=>"`$img`woman-street.jpg",
    'imp_stats'=>[
      ['ic'=>'users','n'=>'+12 000','u'=>'','l'=>'أشخاص مواكَبون'],
      ['ic'=>'briefcase','n'=>'+2 000','u'=>'','l'=>'مقاولون مموَّلون'],
      ['ic'=>'chart','n'=>'+3 000','u'=>'','l'=>'مناصب شغل مُحدَثة'],
      ['ic'=>'coins','n'=>'+150','u'=>'مليون درهم','l'=>'أغلفة مالية مُعبَّأة'],
      ['ic'=>'heart','n'=>'+200','u'=>'مليون درهم','l'=>'رقم معاملات حقّقه مجتمعنا'],
      ['ic'=>'pin','n'=>'+12','u'=>'','l'=>'أقاليم مشمولة']
    ],
    'imp_more'=>'اطّلع على أثرنا بالتفصيل',
    'imp_more_sub'=>'استكشف نتائجنا وحكاياتنا والتغييرات التي نبنيها معًا.',

    'tog_eyebrow'=>'معًا',
    'tog_h2'=>'نؤمن بأن أجمل<br>الثروات هي تلك<br><em>التي تُتقاسَم.</em>',
    'tog_p'=>'وماذا لو كانت الحكاية القادمة التي نرويها هي حكاية <em>منطقتك</em>؟',
    'tog_img'=>"`$img`teaset-sun.jpg",
    'tog_paths'=>[
      ['ic'=>'bag','t'=>'استكشف','s'=>'السوق','u'=>$uShop],
      ['ic'=>'mountain','t'=>'اكتشف','s'=>'المناطق','u'=>$uTerr],
      ['ic'=>'handshake','t'=>'كن','s'=>'شريكًا','u'=>$uPartner],
      ['ic'=>'basket','t'=>'انضمّ إلى','s'=>'تويزا','u'=>$uPartner]
    ]
  ]}
{else}
  {assign var=T value=[
    'hero_eyebrow'=>'Notre modèle',
    'hero_h1'=>"Le produit n’est pas notre innovation.<br><em>Le modèle l’est.</em>",
    'hero_p1'=>"L’artisanat possède déjà le talent.<br>Les territoires possèdent déjà les richesses.<br>Les marchés existent déjà.",
    'hero_p2'=>"L’innovation de TWIZA est de connecter ces trois dimensions au sein d’un <b>modèle unique</b> qui transforme les savoir-faire artisanaux en <b>opportunités économiques durables</b>.",
    'hero_cta'=>'Explorer la marketplace',
    'hero_dia_alt'=>"Schéma : les artisans, les territoires et les marchés reliés par le modèle TWIZA, et les cinq leviers du modèle — accompagnement, valorisation, commercialisation, vente solidaire, impact.",
    'stats'=>[
      ['n'=>'30+','l'=>'Territoires valorisés','s'=>'Partout au Maroc','img'=>"`$img`hero-souk.jpg"],
      ['n'=>'5 000+','l'=>'Artisans accompagnés','s'=>'Avec passion et engagement','img'=>"`$img`market-woman.jpg"],
      ['n'=>'800+','l'=>'Coopératives partenaires','s'=>'Des femmes et des hommes engagés','img'=>"`$img`zarbia-hall.jpg"],
      ['n'=>'20 000+','l'=>'Produits référencés','s'=>'Authentiques et de qualité','img'=>"`$img`ceramic.jpg"]
    ],

    'soul_eyebrow'=>"L’esprit de TWIZA",
    'soul_h2'=>'Bien avant Internet,<br>TWIZA connectait<br>déjà les communautés.',
    'soul_img'=>"`$img`loom-zarbia.jpg",
    'soul_rows'=>[
      ['ic'=>'users','t'=>"Dans la culture amazighe, Twiza désigne une tradition ancestrale fondée sur <b>l’entraide et la coopération</b>."],
      ['ic'=>'home','t'=>"Les membres d’une communauté <b>unissaient leurs forces</b> pour construire une maison, récolter les champs ou soutenir une famille."],
      ['ic'=>'heart','t'=>'Personne ne réussissait seul. Tout le monde avançait <b>ensemble</b>.']
    ],
    'soul_quote'=>"L’esprit de Twiza, c’est croire que la valeur naît quand les talents se soutiennent.",
    'soul_cap'=>"Valeurs amazighes, hier comme aujourd’hui",

    'sol_eyebrow'=>'La vente solidaire',
    'sol_h2'=>"Et si la solidarité ne s’arrêtait plus<br><em>à l’achat ?</em>",
    'sol_script'=>'Chez TWIZA, nous partageons aussi <em>les opportunités de vente</em>.',
    'sol_p1'=>'Dans les marketplaces traditionnelles, les ventes profitent souvent aux vendeurs les plus visibles.',
    'sol_p2'=>"<b>Chez TWIZA, chaque commande est répartie équitablement grâce à notre algorithme de vente solidaire.</b> Il donne la priorité à ceux qui en ont le moins bénéficié, pour que chacun puisse grandir, vivre de son savoir-faire et faire rayonner son territoire.",
    'sol_dia_alt'=>"Schéma : la vente solidaire rotative. Les commandes sont distribuées à tour de rôle entre nos artisans — la commande A à l’artisan 1, la B à l’artisan 2, la C à l’artisan 3, la D à l’artisan 4 — et chaque commande soutient un artisan différent. Le cycle : vous passez votre commande, vous soutenez un artisan, la commande passe à un autre artisan, toute la communauté grandit ensemble.",
    'sol_hl'=>"Plus qu’une marketplace, <b>TWIZA est un moteur d’opportunités</b> au service <b>d’un commerce plus juste et plus humain</b>.",
    'sol_change_h'=>'Ce que cela change',
    'sol_change'=>[
      ['ic'=>'users','t'=>"Plus d’équité",'d'=>'Chacun a sa chance de vendre et de progresser.'],
      ['ic'=>'chart','t'=>'Plus de revenus','d'=>"Plus d’artisans et de coopératives peuvent vivre de leur activité."],
      ['ic'=>'pin','t'=>'Plus de territoires','d'=>'La valeur reste et se crée dans les régions qui en ont le plus besoin.'],
      ['ic'=>'heart','t'=>'Plus de sens','d'=>'Chaque achat devient un acte solidaire et responsable.'],
      ['ic'=>'shield','t'=>'Plus de confiance','d'=>'Un système transparent, juste et responsable.']
    ],
    'sol_cta'=>'Faire de mon prochain achat une opportunité',
    'sol_cta_sub'=>'Découvrez les produits qui donnent plus de valeur aux territoires.',

    'terr_eyebrow'=>'Pourquoi TWIZA',
    'terr_h2'=>'Chaque territoire possède <em>une histoire.</em>',
    'terr_p1'=>"Des montagnes de l’Atlas aux oasis du Sud, des médinas aux villages les plus reculés, chaque territoire marocain regorge de savoir-faire, de talents et de ressources uniques.",
    'terr_p2'=>'TWIZA existe pour révéler cette richesse, la valoriser et lui ouvrir les portes des marchés.',
    'terr_img'=>"`$img`souk-ceramics.jpg",
    'terr_cols'=>[
      ['ic'=>'mountain','t'=>'Richesse locale','d'=>'Des savoir-faire authentiques et des ressources uniques.'],
      ['ic'=>'users','t'=>'Talents locaux','d'=>'Des femmes et des hommes passionnés qui font vivre leur territoire.'],
      ['ic'=>'network','t'=>'Connexion aux marchés','d'=>"Nous connectons les territoires aux opportunités d’aujourd’hui et de demain."]
    ],
    'terr_quote'=>'Notre mission : faire de chaque territoire <b>un acteur économique</b> fort et durable.',
    'terr_stats'=>[
      ['ic'=>'pin','n'=>'12+','l'=>'régions couvertes'],
      ['ic'=>'users','n'=>'1 000+','l'=>'communautés accompagnées'],
      ['ic'=>'handshake','n'=>'10 000+','l'=>'artisans et coopératives mobilisés'],
      ['ic'=>'globe','n'=>'1','l'=>"objectif — développer les territoires par l’économie locale"]
    ],
    'terr_bridge'=>'<b>TWIZA</b>, le pont entre les territoires et le monde.',
    'terr_bridge_cta'=>'Explorer la marketplace',

    'loop_eyebrow'=>'Notre modèle',
    'loop_h2'=>'Un modèle intégré<br>pour créer<br><em>plus de valeur.</em>',
    'loop_p1'=>'TWIZA connecte les artisans, les coopératives, les territoires et les marchés à travers un modèle intégré qui transforme chaque maillon de la chaîne de valeur.',
    'loop_p2'=>"De l’accompagnement à la commercialisation, nous construisons un écosystème performant, inclusif et durable.",
    'loop_hl'=>'<b>Notre force : une approche 360°</b> qui crée de la valeur à chaque étape.',
    'loop_dia_alt'=>"Schéma : les six étapes du modèle TWIZA — accompagner, valoriser, commercialiser, vendre solidaire, développer, générer l’impact — en boucle continue.",
    'loop_traits'=>[
      ['ic'=>'target','t'=>'Intégré','d'=>'Un écosystème complet qui couvre toute la chaîne de valeur.'],
      ['ic'=>'network','t'=>'Scalable','d'=>'Un modèle réplicable sur tous les territoires et filières.'],
      ['ic'=>'shield','t'=>'Durable','d'=>'Des solutions pérennes qui créent un impact réel et mesurable.'],
      ['ic'=>'users','t'=>'Inclusif','d'=>"Un modèle qui place l’humain, l’équité et la solidarité au cœur de la croissance."]
    ],

    'univ_eyebrow'=>'Nos univers',
    'univ_h2'=>'Nos univers,<br>reflets de nos territoires<br><em>et de nos talents.</em>',
    'univ_p1'=>"Chaque univers TWIZA est soigneusement choisi pour représenter l’essence de notre patrimoine, la richesse de nos savoir-faire et les besoins d’aujourd’hui.",
    'univ_p2'=>'Ces univers sont nos piliers. Ils racontent qui nous sommes et ce que nous défendons.',
    'univ_card'=>'Authenticité, qualité, impact et fierté locale : voilà les <b>valeurs</b> qui guident chacun de nos univers.',
    'univ_cta'=>'Découvrir nos univers',
    'univ_cap'=>'Plongez dans la diversité de nos filières emblématiques.',
    'univ_dia_alt'=>"Composition photographique de nos univers artisanaux — plantes médicinales, broderie, poterie, zellige, vannerie, travail du métal, céramique décorative — et des territoires dont ils viennent. Derrière chaque univers, il y a des femmes et des hommes, des histoires, des territoires. Et un avenir à construire.",

    'part_eyebrow'=>'Nos partenaires',
    'part_h2'=>'Ensemble, <em>nous allons plus loin</em><br>et créons plus d’impact.',
    'part_p'=>"TWIZA s’appuie sur un écosystème de <b>partenaires engagés</b> à nos côtés pour soutenir les entrepreneurs, <b>valoriser les territoires</b> et bâtir une économie plus <b>humaine</b> et <b>durable</b>.",
    'part_img'=>"`$img`market-man.jpg",
    'part_cols'=>[
      ['ic'=>'users','t'=>'Institutions','d'=>"Des organismes publics qui croient en l’entrepreneuriat et au développement des territoires."],
      ['ic'=>'handshake','t'=>'Organisations','d'=>"Des ONG et fondations engagées pour l’inclusion, la formation et l’impact social."],
      ['ic'=>'briefcase','t'=>'Entreprises','d'=>"Des entreprises responsables qui soutiennent l’innovation, le Made in Morocco et l’emploi."],
      ['ic'=>'expert','t'=>'Experts & réseau','d'=>'Des experts et mentors qui partagent leur expérience et ouvrent de nouvelles opportunités.']
    ],
    'part_quote'=>"Un réseau de confiance au service d’une mission commune :<br><b>valoriser l’humain et construire un avenir meilleur.</b>",
    'part_bar'=>"Un modèle n’a de valeur que lorsqu’il rassemble<br><b>celles et ceux qui croient en lui.</b>",
    'part_cta'=>'Découvrir nos partenaires',
    'part_cap'=>'Voir tous nos partenaires et leurs engagements',
    'part_logos_h'=>'Ils nous font confiance',
    'partners'=>[
      ['n'=>'Station A','s'=>'Incubateur & Innovation'],
      ['n'=>'ONSSA','s'=>'Partenaire institutionnel'],
      ['n'=>'Maroc PME','s'=>'Partenaire institutionnel'],
      ['n'=>'ANAPEC','s'=>'Partenaire emploi'],
      ['n'=>'Enabel','s'=>'Coopération belge'],
      ['n'=>'USAID','s'=>'Partenaire développement']
    ],

    'imp_eyebrow'=>'Notre impact',
    'imp_h2'=>'Des impacts concrets,<br>des vies <em>transformées.</em>',
    'imp_p'=>"Chaque action sur TWIZA génère un impact positif sur l’humain, les territoires et l’économie locale. Et chaque jour, ces impacts grandissent.",
    'imp_img'=>"`$img`woman-street.jpg",
    'imp_stats'=>[
      ['ic'=>'users','n'=>'12 000+','u'=>'','l'=>'Personnes accompagnées'],
      ['ic'=>'briefcase','n'=>'2 000+','u'=>'','l'=>'Entrepreneurs financés'],
      ['ic'=>'chart','n'=>'3 000+','u'=>'','l'=>'Emplois créés'],
      ['ic'=>'coins','n'=>'150','u'=>'MDH+','l'=>'Enveloppes mobilisées'],
      ['ic'=>'heart','n'=>'200','u'=>'MDH+','l'=>'CA généré par notre communauté'],
      ['ic'=>'pin','n'=>'12+','u'=>'','l'=>'Provinces impactées']
    ],
    'imp_more'=>'Voir notre impact en détail',
    'imp_more_sub'=>'Explorez nos résultats, nos histoires et les changements que nous construisons ensemble.',

    'tog_eyebrow'=>'Ensemble',
    'tog_h2'=>'Nous croyons que<br>les plus belles richesses<br>sont celles qui<br><em>se partagent.</em>',
    'tog_p'=>'Et si la prochaine histoire que nous racontions était celle de <em>votre territoire</em> ?',
    'tog_img'=>"`$img`teaset-sun.jpg",
    'tog_paths'=>[
      ['ic'=>'bag','t'=>'Explorer','s'=>'la marketplace','u'=>$uShop],
      ['ic'=>'mountain','t'=>'Découvrir','s'=>'les territoires','u'=>$uTerr],
      ['ic'=>'handshake','t'=>'Devenir','s'=>'partenaire','u'=>$uPartner],
      ['ic'=>'basket','t'=>'Rejoindre','s'=>'TWIZA','u'=>$uPartner]
    ]
  ]}
{/if}

{* ---- BO override (twizacontent, CMS id 10) ----
   MERGE, never replace. `$T|array_merge:` lets the module's keys win where it
   has them and leaves every other key standing, so a template-only key added
   here still renders on a shop that has saved BO content. The previous editor
   assigned over $T wholesale, which is what blanked the page when this template
   was rebuilt with a different key set.
   The module mirrors this dictionary in modelDefaults(); if you add a key here,
   add it there too or the BO form will not offer it. *}
{if isset($twiza_content.model) && $twiza_content.model}
  {assign var=T value=$T|array_merge:$twiza_content.model}
{/if}

<section id="content" class="page-cms page-cms-10 twiza-home twiza-model"{if $isRTL} dir="rtl"{/if}>

  {* ============================ 1 · HERO ============================ *}
  <section class="section bg-cream mhero">
    <div class="wrap-wide">
      <div class="mhero__grid">
        <div class="mhero__text">
          <span class="eyebrow">{$T.hero_eyebrow}</span>
          <h1>{$T.hero_h1 nofilter}</h1>
          <span class="orn" aria-hidden="true"><span></span></span>
          <p class="mlead">{$T.hero_p1 nofilter}</p>
          <p class="mbody">{$T.hero_p2 nofilter}</p>
          <a class="btn btn--solid mcta" href="{$uShop}">
            <svg class="arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC.arrow nofilter}</svg>
            <span>{$T.hero_cta}</span>
          </a>
        </div>
        <figure class="mfig mfig--eco">
          <img src="{$img}modele-ecosysteme{$dia}.webp{$dv}" alt="{$T.hero_dia_alt}" width="1254" height="1254" loading="eager">
        </figure>
      </div>

      <div class="mstats">
        {foreach $T.stats as $s}
          <div class="mstat">
            <span class="mstat__ph"><img src="{$s.img}" alt="" loading="lazy"></span>
            <div class="mstat__body">
              <div class="mstat__n">{$s.n}</div>
              <div class="mstat__l">{$s.l}</div>
              <div class="mstat__s">{$s.s}</div>
            </div>
          </div>
        {/foreach}
      </div>
    </div>
  </section>

  {* ============================ 2 · L'ESPRIT DE TWIZA ============================ *}
  <section class="section bg-white msoul">
    <div class="wrap-wide msoul__grid">
      <figure class="msoul__media">
        <img src="{$T.soul_img}" alt="" loading="lazy">
      </figure>
      <div class="msoul__text">
        <span class="eyebrow">{$T.soul_eyebrow}</span>
        <h2>{$T.soul_h2 nofilter}</h2>
        <span class="orn" aria-hidden="true"><span></span></span>
        <ul class="mrows">
          {foreach $T.soul_rows as $r}
            <li>
              <span class="mrows__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC[$r.ic] nofilter}</svg></span>
              <p>{$r.t nofilter}</p>
            </li>
          {/foreach}
        </ul>
        <blockquote class="mquote">
          <p>{$T.soul_quote}</p>
          <cite>{$T.soul_cap}</cite>
        </blockquote>
      </div>
    </div>
  </section>

  {* ============================ 3 · LA VENTE SOLIDAIRE ============================ *}
  <section class="section bg-cream msolid">
    <div class="wrap-wide">
      <div class="msolid__grid">
        <div class="msolid__text">
          <span class="eyebrow eyebrow--dia">{$T.sol_eyebrow}</span>
          <h2>{$T.sol_h2 nofilter}</h2>
          <p class="mscript">{$T.sol_script nofilter}</p>
          <p class="mbody">{$T.sol_p1 nofilter}</p>
          <p class="mbody">{$T.sol_p2 nofilter}</p>
        </div>
        <figure class="mfig mfig--engine">
          <img src="{$img}modele-vente-solidaire.webp{$dv}" alt="{$T.sol_dia_alt}" width="1400" height="933" loading="lazy">
        </figure>
      </div>

      <div class="msolid__after">
        <aside class="mhl mhl--soft">
          <span class="mhl__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC.heart nofilter}</svg></span>
          <p>{$T.sol_hl nofilter}</p>
        </aside>
        <div class="mchange">
          <h3 class="mchange__h">{$T.sol_change_h}</h3>
          <ul class="mchange__grid">
            {foreach $T.sol_change as $c}
              <li>
                <span class="mchange__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC[$c.ic] nofilter}</svg></span>
                <h4>{$c.t}</h4>
                <p>{$c.d}</p>
              </li>
            {/foreach}
          </ul>
        </div>
      </div>

      <a class="mbar mbar--accent" href="{$uShop}">
        <span class="mbar__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC.bag nofilter}</svg></span>
        <span class="mbar__t">{$T.sol_cta}</span>
        <svg class="arr mbar__arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC.arrow nofilter}</svg>
        <span class="mbar__s">{$T.sol_cta_sub}</span>
      </a>
    </div>
  </section>

  {* ============================ 4 · POURQUOI TWIZA ============================ *}
  <section class="section bg-white mterr">
    <div class="wrap-wide">
      <div class="mterr__grid">
        <div class="mterr__text">
          <span class="eyebrow">{$T.terr_eyebrow}</span>
          <h2>{$T.terr_h2 nofilter}</h2>
          <p class="mbody">{$T.terr_p1 nofilter}</p>
          <p class="mbody">{$T.terr_p2 nofilter}</p>
          <ul class="mcols mcols--3">
            {foreach $T.terr_cols as $c}
              <li>
                <span class="mcols__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC[$c.ic] nofilter}</svg></span>
                <h3>{$c.t}</h3>
                <p>{$c.d}</p>
              </li>
            {/foreach}
          </ul>
          <aside class="mhl mhl--soft mhl--quote">
            <p>{$T.terr_quote nofilter}</p>
          </aside>
        </div>
        <figure class="mterr__media">
          <img src="{$T.terr_img}" alt="" loading="lazy">
          <div class="mpanel">
            {foreach $T.terr_stats as $s}
              <div class="mpanel__row">
                <span class="mpanel__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC[$s.ic] nofilter}</svg></span>
                <div><strong>{$s.n}</strong><span>{$s.l}</span></div>
              </div>
            {/foreach}
          </div>
        </figure>
      </div>

      <div class="mbridge">
        <span class="mbridge__dia" aria-hidden="true"></span>
        <p>{$T.terr_bridge nofilter}</p>
        <a class="tlink" href="{$uShop}">{$T.terr_bridge_cta}
          <svg class="arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC.arrow nofilter}</svg></a>
      </div>
    </div>
  </section>

  {* ============================ 5 · UN MODÈLE INTÉGRÉ ============================ *}
  <section class="section bg-cream mloop">
    <div class="wrap-wide">
      <div class="mloop__grid">
        <div class="mloop__text">
          <span class="eyebrow">{$T.loop_eyebrow}</span>
          <h2>{$T.loop_h2 nofilter}</h2>
          <p class="mbody">{$T.loop_p1 nofilter}</p>
          <p class="mbody">{$T.loop_p2 nofilter}</p>
          <span class="orn" aria-hidden="true"><span></span></span>
          <aside class="mhl mhl--green">
            <span class="mhl__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC.chart nofilter}</svg></span>
            <p>{$T.loop_hl nofilter}</p>
          </aside>
        </div>
        <figure class="mfig mfig--wheel">
          <img src="{$img}modele-integre{$dia}.webp{$dv}" alt="{$T.loop_dia_alt}" width="1400" height="1050" loading="lazy">
        </figure>
      </div>

      <ul class="mtraits">
        {foreach $T.loop_traits as $t}
          <li>
            <span class="mtraits__ic mtraits__ic--{$t@iteration}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC[$t.ic] nofilter}</svg></span>
            <div><h3>{$t.t}</h3><p>{$t.d}</p></div>
          </li>
        {/foreach}
      </ul>
    </div>
  </section>

  {* ============================ 6 · NOS UNIVERS ============================ *}
  <section class="section bg-white muniv">
    <div class="wrap-wide muniv__grid">
      <div class="muniv__text">
        <span class="eyebrow eyebrow--dia">{$T.univ_eyebrow}</span>
        <h2>{$T.univ_h2 nofilter}</h2>
        <span class="orn" aria-hidden="true"><span></span></span>
        <p class="mbody">{$T.univ_p1 nofilter}</p>
        <p class="mbody">{$T.univ_p2 nofilter}</p>
        <aside class="mhl mhl--soft">
          <span class="mhl__ic mhl__ic--dia" aria-hidden="true"></span>
          <p>{$T.univ_card nofilter}</p>
        </aside>
        <a class="btn btn--solid mcta" href="{$uUnivers}">
          <span>{$T.univ_cta}</span>
          <svg class="arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC.arrow nofilter}</svg>
        </a>
        <p class="mcap">{$T.univ_cap}</p>
      </div>
      <figure class="mfig mfig--collage">
        <img src="{$img}modele-univers.webp{$dv}" alt="{$T.univ_dia_alt}" width="1400" height="934" loading="lazy">
      </figure>
    </div>
  </section>

  {* ============================ 7 · NOS PARTENAIRES ============================ *}
  <section class="section bg-cream mpart">
    <div class="wrap-wide">
      <div class="mpart__grid">
        <div class="mpart__text">
          <span class="eyebrow eyebrow--dia">{$T.part_eyebrow}</span>
          <h2>{$T.part_h2 nofilter}</h2>
          <span class="orn" aria-hidden="true"><span></span></span>
          <p class="mbody">{$T.part_p nofilter}</p>
          <ul class="mcols mcols--4">
            {foreach $T.part_cols as $c}
              <li>
                <span class="mcols__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC[$c.ic] nofilter}</svg></span>
                <h3>{$c.t}</h3>
                <p>{$c.d}</p>
              </li>
            {/foreach}
          </ul>
        </div>
        {* No panel over this photograph. `part_quote` is still a back-office
           field and still lives in the $T dictionary below, but nothing renders
           it any more — restore the blockquote here if the card is ever wanted
           back. *}
        <figure class="mpart__media">
          <img src="{$T.part_img}" alt="" loading="lazy">
        </figure>
      </div>

      <div class="mbar mbar--soft">
        <span class="mbar__q" aria-hidden="true">&ldquo;</span>
        <p class="mbar__t">{$T.part_bar nofilter}</p>
        <div class="mbar__end">
          {* « Découvrir nos partenaires » opens the logo wall a few hundred pixels
             below, not the contact form: the partners it promises are named on this
             very page, and there is no partners page to send anyone to. Same
             in-page-anchor pattern as #explorer, #creations and #coop-createurs. *}
          <a class="btn btn--solid" href="#partenaires">
            <span>{$T.part_cta}</span>
            <svg class="arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC.arrow nofilter}</svg>
          </a>
          <p class="mcap">{$T.part_cap}</p>
        </div>
      </div>

      {* The mockup draws a strip of real logos we do not have. Until they land this
         keeps the named cards the previous page carried — readable, translatable,
         and honest about being names rather than pretending to be artwork. *}
      <div class="mlogos" id="partenaires">
        <h3 class="mlogos__h">{$T.part_logos_h}</h3>
        <div class="partners">
          {foreach $T.partners as $p}
            <div class="plogo">
              {if isset($p.img) && $p.img}
                <img class="plogo__img" src="{$p.img}" alt="{$p.n}" loading="lazy">
              {else}
                <div class="plogo__name">{$p.n}<small>{$p.s}</small></div>
              {/if}
            </div>
          {/foreach}
        </div>
      </div>
    </div>
  </section>

  {* ============================ 8 · NOTRE IMPACT ============================ *}
  <section class="section bg-white mimpact">
    <div class="wrap-wide">
      <div class="mimpact__grid">
        <div class="mimpact__text">
          <span class="eyebrow eyebrow--dia">{$T.imp_eyebrow}</span>
          <h2>{$T.imp_h2 nofilter}</h2>
          <span class="orn" aria-hidden="true"><span></span></span>
          <p class="mbody">{$T.imp_p nofilter}</p>
        </div>
        <figure class="mimpact__media">
          <img src="{$T.imp_img}" alt="" loading="lazy">
        </figure>
      </div>

      <ul class="mfigures">
        {foreach $T.imp_stats as $s}
          <li>
            <span class="mfigures__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC[$s.ic] nofilter}</svg></span>
            <div class="mfigures__n"><span class="mfigures__v">{$s.n}</span>{if $s.u} <span class="mfigures__u">{$s.u}</span>{/if}</div>
            <div class="mfigures__l">{$s.l}</div>
          </li>
        {/foreach}
      </ul>

      {* « Voir notre impact en détail » opens the Artisans & Coopératives landing,
         not the contact form. Its own promise — « nos résultats, nos histoires et
         les changements que nous construisons ensemble » — is what that page is:
         stat tiles, the 150→800 DH value chain, and the live cooperatives grid.
         A form answers none of it. *}
      <a class="mmore" href="{$uCoops}">
        <span class="mmore__ic"><svg class="arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC.arrow nofilter}</svg></span>
        <span class="mmore__body">
          <strong>{$T.imp_more}</strong>
          <small>{$T.imp_more_sub}</small>
        </span>
      </a>
    </div>
  </section>

  {* ============================ 9 · ENSEMBLE ============================ *}
  <section class="mtogether">
    <img class="mtogether__bg" src="{$T.tog_img}" alt="" loading="lazy">
    <div class="mtogether__inner wrap-wide">
      <span class="eyebrow eyebrow--stack">{$T.tog_eyebrow}</span>
      <h2>{$T.tog_h2 nofilter}</h2>
      <span class="mtogether__rule" aria-hidden="true"></span>
      <p class="mbody">{$T.tog_p nofilter}</p>
      <ul class="mpaths">
        {foreach $T.tog_paths as $p}
          <li>
            <a href="{$p.u}">
              <span class="mpaths__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC[$p.ic] nofilter}</svg></span>
              <span class="mpaths__t">{$p.t}</span>
              <span class="mpaths__s">{$p.s}</span>
              <svg class="arr mpaths__arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC.arrow nofilter}</svg>
            </a>
          </li>
        {/foreach}
      </ul>
    </div>
  </section>

</section>
