{**
 * TWIZA Clair — "Territoires" hub page (CMS id 14)
 *
 * The entry point to the territory story: what a territory is worth to TWIZA,
 * what TWIZA offers a territory, how a territory is activated, which ones are
 * already on board, and what they sell. Distinct from cms/_pages/territoire.tpl,
 * which is the per-territory experience page (CMS 11 = Khémisset, 12 = Bejaâd)
 * this one links into.
 *
 * Self-contained & bilingual (FR / AR + RTL). Static copy lives in the $T
 * dictionary below, keyed on the active language; the twizacontent module
 * injects the editable copy and the LIVE data over $T via
 * $twiza_content.territoires:
 *   - terr_cards  : one card per configured territory (COOPMAKER_TERRITOIRES),
 *                   linked to its experience page
 *   - terr_rails  : per-territory product rails, built from
 *                   cooperative → id_territoire → assigned products. A territory
 *                   with no products is absent, so the section grows on its own
 *                   as cooperatives are created and products assigned.
 *   - coops       : the cooperatives rail (§6), newest first
 *   - marketplace_url / contact_url : resolved shop links
 *
 * Design system: reuses the homepage primitives (.twiza-home → typography,
 * .section, .wrap, .eyebrow, .section-head, .btn--*) and the `.usel` product
 * rail component, which custom.4.js already wires under `.twiza-home`. Page
 * components live under `.twiza-territoires` (.tx-*) in twiza.4.css (incl. RTL).
 *}

{* CHIFFRES MESURÉS — PublicFiguresService (module twizasolidarity).
   `ts_figures` est posé sur chaque page front par hookDisplayHeader : des
   nombres exacts, donc sans « + », et la valeur écrite en dur ne sert plus
   que de repli si le hook n'a pas tourné.

   LES COMPTEURS « ARTISANS » ONT ÉTÉ RETIRÉS, pas corrigés : rien dans cette
   base ne compte une personne — ni table, ni colonne, ni import — et un
   nombre sans source ne se corrige pas, il se retire. *}
{* ---- asset base (child theme) ---- *}
{if isset($urls.child_theme_assets)}
  {assign var=img value="`$urls.child_theme_assets`img/twiza/"}
{else}
  {assign var=img value="`$urls.theme_assets`img/twiza/"}
{/if}
{assign var=isRTL value=($language.iso_code == 'ar')}

{* ---- decorative marks (language-independent) ---- *}
{assign var=DIA value='<path d="M12 3l4 9-4 9-4-9 4-9Z"/>'}
{assign var=KNOT value='<path d="M12 2.5l2.4 3.6 4.2 1-2.8 3.3.4 4.3-4.2-1.6-4.2 1.6.4-4.3-2.8-3.3 4.2-1L12 2.5Z"/><path d="M12 14.5v7M8.5 18h7"/>'}

{* hero key-figure icons: territoires (pin) · filières (knot) · artisans (people) · produits (bag) *}
{assign var=SIC value=[
  '<path d="M12 21s7-6 7-11a7 7 0 1 0-14 0c0 5 7 11 7 11Z"/><circle cx="12" cy="10" r="2.6"/>',
  '<path d="M12 3l2.2 3.3L18 7.4l-2.5 3 .4 3.9-3.9-1.5-3.9 1.5.4-3.9L6 7.4l3.8-1.1L12 3Z"/><path d="M12 14v7M9 18h6"/>',
  '<circle cx="9" cy="8.5" r="2.8"/><path d="M3.5 19c0-3 2.5-5 5.5-5s5.5 2 5.5 5"/><circle cx="17" cy="9.5" r="2.2"/><path d="M15 14.6c2.8.2 5 2.1 5 4.9"/>',
  '<path d="M6 8h12l1 12H5L6 8Z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>'
]}

{* §2 offer panel icons: votre territoire · vos savoir-faire · vos produits · vos marchés *}
{assign var=OIC value=[
  '<path d="M3 20l6-10 4 6 3-4 5 8H3Z"/><circle cx="17" cy="6" r="2.3"/>',
  '<path d="M12 8.4c-.9-1.9-3.6-1.7-3.6.5 0 1.5 2 2.9 3.6 4 1.6-1.1 3.6-2.5 3.6-4 0-2.2-2.7-2.4-3.6-.5Z"/><path d="M2 14.2 5.5 12l3 2.3v4.2"/><path d="M22 14.2 18.5 12l-3 2.3v4.2"/><path d="M8.5 18.5h7"/>',
  '<path d="M5 9h14v9a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V9Z"/><path d="M5 9l1.5-3.5A2 2 0 0 1 8.3 4h7.4a2 2 0 0 1 1.8 1.5L19 9"/><path d="M9 9V7M15 9V7"/>',
  '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/>'
]}

{* §3 activation step icons: identité · filières · labellisation · digitalisation · commercialisation *}
{assign var=AIC value=[
  '<path d="M3 19l6-9 4 5.5 3-3.5 5 7H3Z"/><circle cx="16.5" cy="6" r="2.2"/>',
  '<circle cx="8" cy="8.5" r="2.6"/><circle cx="16" cy="8.5" r="2.6"/><path d="M3 18.5c0-2.8 2.2-4.6 5-4.6s5 1.8 5 4.6"/><path d="M13.5 14.2c2.5-.6 5.5.9 5.5 4.3"/>',
  '<circle cx="12" cy="9" r="5"/><path d="m9.2 9 2 2 3.6-3.7"/><path d="M8.6 13.4 7 21l5-2.4L17 21l-1.6-7.6"/>',
  '<rect x="3" y="5" width="18" height="11" rx="1.6"/><path d="M2 19h20"/><path d="M7 9h6M7 12h4"/>',
  '<path d="M6 8h12l1 12H5L6 8Z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/><path d="M9.5 12.5c.9 1.1 4.1 1.1 5 0"/>'
]}

{* §3 measurable-impact icons: filières · artisans · produits · opportunités · CA *}
{assign var=MIC value=[
  '<path d="M5 20c0-8 6-14 14-14 0 8-6 14-14 14Z"/><path d="M5 20c3-5 6-8 11-10"/>',
  '<circle cx="9" cy="8.5" r="2.8"/><path d="M3.5 19c0-3 2.5-5 5.5-5s5.5 2 5.5 5"/><circle cx="17" cy="9.5" r="2.2"/><path d="M15 14.6c2.8.2 5 2.1 5 4.9"/>',
  '<path d="M11 3h7a3 3 0 0 1 3 3v7l-9 9-10-10 9-9Z"/><circle cx="16.5" cy="7.5" r="1.4"/>',
  '<path d="M4 19h16"/><path d="M7 16v-4M12 16v-7M17 16v-5"/><path d="M14 4h3.5v3.5"/><path d="M17.5 4 12 9.5"/>',
  '<ellipse cx="12" cy="6.5" rx="7" ry="2.6"/><path d="M5 6.5v5c0 1.4 3.1 2.6 7 2.6s7-1.2 7-2.6v-5"/><path d="M5 11.5v5c0 1.4 3.1 2.6 7 2.6s7-1.2 7-2.6v-5"/>'
]}

{* §7 final benefit icons: rayonnement · opportunités · impact *}
{assign var=FIC value=[
  '<path d="M4 19h16"/><path d="M7 16v-4M12 16v-7M17 16v-5"/><path d="M14 4h3.5v3.5"/><path d="M17.5 4 12 9.5"/>',
  '<circle cx="9" cy="8.5" r="2.8"/><path d="M3.5 19c0-3 2.5-5 5.5-5s5.5 2 5.5 5"/><circle cx="17" cy="9.5" r="2.2"/><path d="M15 14.6c2.8.2 5 2.1 5 4.9"/>',
  '<circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="4.5"/><circle cx="12" cy="12" r="1.2"/>'
]}

{* reassurance strip icons: solidaire · labellisé · sécurisé · livraison · service *}
{assign var=RIC value=[
  '<path d="M12 20s-6-4.3-6-9a3.4 3.4 0 0 1 6-2 3.4 3.4 0 0 1 6 2c0 4.7-6 9-6 9Z"/>',
  '<circle cx="12" cy="9" r="5"/><path d="m9.2 9 2 2 3.6-3.7"/><path d="M8.6 13.4 7 21l5-2.4L17 21l-1.6-7.6"/>',
  '<rect x="4.5" y="10" width="15" height="10" rx="1.6"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>',
  '<path d="M3 7h11v8H3V7Z"/><path d="M14 10h4l3 3v2h-7v-5Z"/><circle cx="7" cy="17" r="1.8"/><circle cx="17" cy="17" r="1.8"/>',
  '<path d="M4 13v-1a8 8 0 0 1 16 0v1"/><path d="M4 13h3v5H5a1 1 0 0 1-1-1v-4Z"/><path d="M20 13h-3v5h2a1 1 0 0 0 1-1v-4Z"/><path d="M20 17c0 2-2 3-4 3"/>'
]}

{* institution banner icon *}
{assign var=INSTIC value='<path d="M3 10 12 4l9 6"/><path d="M5 10v9M9.5 10v9M14.5 10v9M19 10v9"/><path d="M3 21h18"/>'}
{assign var=HANDSHAKE value='<path d="m3 12 3-3 4 3.5 2-1.5 2 1.5L18 9l3 3"/><path d="M9 15.5 11 17l2-1.5 2 1.5 2-1.5"/><path d="M3 12v3.5L8 20h8l5-4.5V12"/>'}
{assign var=CHATIC value='<path d="M20 14a3 3 0 0 1-3 3H9l-4 3v-3H7a3 3 0 0 1-3-3V7a3 3 0 0 1 3-3h10a3 3 0 0 1 3 3v7Z"/>'}

{* ---- copy dictionary ---- *}
{if $isRTL}
  {assign var=T value=[
    'hero_eyebrow'=>'مناطقنا، ثروتنا',
    'hero_h1'=>'المغربُ كما ترويه <em>مناطقُه.</em>',
    'hero_p'=>'تمتلكُ كلُّ منطقةٍ حكايةً وهويةً ومهاراتٍ فريدة.<br>مع «تويزا»، انطلق في اكتشاف النساء والرجال الذين يمنحون الحياة للمنتجات الرمزية لجهتهم.',
    'hero_quote'=>'قبل أن تكون منتجًا، كلُّ إبداعٍ هو تعبيرٌ عن منطقة.',
    'hero_cta1'=>'استكشف المناطق', 'hero_cta2'=>'اكتشف الشُّعَب',
    'hero_map_alt'=>'خريطةُ المغرب مؤلَّفةٌ من صورِ مناظرَ ومنتجاتٍ حرفية من كل منطقة.',
    'stats'=>[
      ['n'=>$ts_figures.territories|default:'4', 'l'=>'منطقةً شريكة'],
      ['n'=>$ts_figures.trades|default:'12', 'l'=>'شُعبةً حِرفية'],
      ['n'=>$ts_figures.products|default:'500', 'l'=>'منتَجًا مُدرَجًا']
    ],

    'off_num'=>'02', 'off_eyebrow'=>'عرضُنا للمناطق',
    'off_h2'=>'لمنطقتِك حكاية.<br><em>فلنجعلها تُشِعّ.</em>',
    'off_p1'=>'تمتلكُ كلُّ منطقةٍ منتجاتٍ رمزيةً ومهاراتٍ ونساءً ورجالًا يروون هويتها.',
    'off_p2'=>'تُحوّلُ «تويزا» هذه الثروة إلى رافعةٍ <b>للتسويق الترابي والتثمين الاقتصادي والنفاذ إلى الأسواق</b>.',
    'off_p3'=>'نروي حكاية منطقتِك من خلال منتجاتها، ونُثمّنُ من يصنعونها، ونربطهم بفرصٍ جديدة.',
    'off_kick1'=>'تعهدون إلينا بشُعبةٍ رمزية.',
    'off_kick2'=>'ومعًا، نُحوّلها إلى فرصٍ لمنطقتِكم.',
    'off_cta'=>'ثمِّن منطقتي مع تويزا',
    'off_badge'=>'منطقتُك<br><b>حكايةٌ تستحقُّ أن تُشِعّ.</b>',
    'off_panels'=>[
      ['t'=>'منطقتُكم','d'=>'هويةٌ فريدة'],
      ['t'=>'مهاراتُكم','d'=>'إرثٌ حيّ'],
      ['t'=>'منتجاتُكم','d'=>'كنوزٌ تُثمَّن'],
      ['t'=>'أسواقُكم','d'=>'فرصٌ تُغتنم']
    ],

    'act_num'=>'03', 'act_eyebrow'=>'نموذجُ التفعيل لدى تويزا',
    'act_h2'=>'من الهوية الترابية <em>إلى السوق</em>',
    'act_sub'=>'حلٌّ متكاملٌ لتحويل مهارةٍ محلية إلى فرصٍ اقتصادية.',
    'act_note1'=>'تتدخّلُ «تويزا» على امتداد سلسلة التثمين: من تحديد ثروات المنطقة إلى نفاذها إلى السوق.',
    'act_note2'=>'والهدف: أن تُشِعَّ المنطقة مع خلق <b>قيمةٍ أكبر</b> لمن يُحيون مهاراتها.',
    'steps'=>[
      ['t'=>'الهوية والسرد','g'=>'نكشفُ ونروي.','d'=>'نُحدّدُ المنتجات والمهارات الرمزية، ونبني الحكاية والهوية والمضامين التي تسمحُ للمنطقة بالتميّز والإشعاع.','c'=>['منطقة','حكاية','هوية']],
      ['t'=>'تفعيلُ الشُّعَب','g'=>'نُحدّدُ ونجمع.','d'=>'نُعبّئُ الحرفيين ووحدات الإنتاج والفاعلين المحليين لبناء منظومةٍ حول شُعبٍ واعدة.','c'=>['شُعبة','حرفيون','منظومة']],
      ['t'=>'المواكبة والعلامة','g'=>'نُهيكلُ ونُطوّر.','d'=>'نواكبُ الحرفيين في تحسين منتجاتهم وتنظيمهم وقدرتهم التجارية، عبر مسارٍ تدريجي لمنح علامة «تويزا».','c'=>['مواكبة','تحسين','علامة']],
      ['t'=>'الرقمنة والسوق','g'=>'نجعلها مرئيةً ومتاحة.','d'=>'نُنتجُ المضامين، ونُرقمنُ الكتالوجات، وندمجُ الحرفيين وحكاياتهم ومنتجاتهم في المنظومة الرقمية لـ«تويزا».','c'=>['مضمون','كتالوج','سوق']],
      ['t'=>'التسويق المندمج','g'=>'نربطُ بالأسواق.','d'=>'سوقٌ إلكترونية وتظاهراتٌ ومعارضُ ونقاطُ بيعٍ قريبة وتوزيعٌ تربطُ منتجات المنطقة بزبناءَ وأسواقٍ جديدة.','c'=>['منتَج','سوق','فرصة']]
    ],
    'imp_title'=>'أثرٌ ترابيٌّ قابلٌ للقياس',
    'impacts'=>[
      ['t'=>'شُعبٌ مُفعَّلة','d'=>'هيكلةُ الإمكانات'],
      ['t'=>'حرفيون ووحداتُ إنتاجٍ مُواكَبة','d'=>'تقويةُ المنظومة'],
      ['t'=>'منتجاتٌ مُثمَّنة','d'=>'إبرازُ المهارة'],
      ['t'=>'فرصٌ تجاريةٌ مُحدَثة','d'=>'خلقُ منافذ'],
      ['t'=>'رقمُ معاملاتٍ للحرفيين','d'=>'خلقُ القيمة محليًّا']
    ],
    'act_quote'=>'إشعاعُ منطقةٍ يُقاسُ كذلك <em>بالقيمة المُحدَثة</em> لمن يُحيونها.',

    'tr_num'=>'04',
    'tr_h2'=>'مناطقُ <em>وثِقت بنا.</em>',
    'tr_p1'=>'معًا، نكشفُ الحكايات ونُثمّنُ المهارات ونخلقُ فرصًا جديدة للحرفيين ووحدات الإنتاج.',
    'tr_p2'=>'اكتشف أولى المناطق التي اختارت «تويزا» لإشعاع هويتها عبر منتجاتها الرمزية.',
    'tr_quote'=>'اختَر منطقةً. واكتشف الحكايات التي تحملُها.',
    'tr_card_cta'=>'اكتشف', 'tr_soon_t'=>'المنطقةُ القادمة',
    'tr_soon_d'=>'حكايةٌ جديدة تصلُ قريبًا.', 'tr_soon_cta'=>'قريبًا',
    'tr_cta'=>'شاهد كل المناطق',

    'mk_num'=>'05', 'mk_eyebrow'=>'سوقُ المناطق',
    'mk_h2'=>'لكلِّ منطقةٍ <em>إبداعاتُها.</em>',
    'mk_p'=>'تمتلكُ كلُّ منطقةٍ إبداعاتٍ رمزيةً تحملُ حكايتها ومهاراتها. اكتشف تشكيلتنا مباشرةً لدى الحرفيين ووحدات الإنتاج التي تُحييها.',
    'mk_all'=>'كل المناطق', 'mk_disc'=>'اكتشف', 'mk_see'=>'شاهد كل منتجات',
    'mk_by'=>'', 'mk_rail'=>'قائمة المنتجات، تمريرٌ أفقي',
    'mk_prev'=>'المنتجات السابقة', 'mk_next'=>'المنتجات التالية',

    'co_num'=>'06', 'co_h2'=>'وراء كلِّ إبداعٍ نساءٌ ورجالٌ <em>شغوفون.</em>',
    'co_p'=>'تعرّف على الشركاء والحرفيين الذين يُحيون مهارات مناطقنا.',
    'co_cta'=>'شاهد كل الشركاء', 'co_badge'=>'موثَّقٌ من تويزا', 'co_disc'=>'اكتشف حكايته',

    'fin_h2'=>'وماذا لو كانت الحكايةُ القادمة هي حكايةَ <em>منطقتِكم</em>؟',
    'fin_sub'=>'معًا، لنُحيِ هذه الحكاية ونجعلها تُشِعّ.',
    'fin_p1'=>'حرفيوكم يمتلكون المهارة.<br>منتجاتُكم تحملُ هوية.<br>ومنطقتُكم تمتلكُ حكايةً فريدة.',
    'fin_p2'=>'تُواكبُكم <b>«تويزا»</b> لتحويل هذا التراث إلى حضورٍ وفرصٍ اقتصاديةٍ وأثرٍ مستدامٍ لمنطقتِكم.',
    'fin_flag'=>'تويزا<br>المغرب، حكاياتُنا.',
    'fin_cards'=>[
      ['t'=>'إشعاعٌ ترابي','d'=>'تثمينُ هوية منطقتكم ومهاراتها والتعريفُ بها أبعد.'],
      ['t'=>'فرصٌ اقتصادية','d'=>'خلقُ منافذَ جديدة للحرفيين ووحدات الإنتاج وتحفيزُ الاقتصاد المحلي.'],
      ['t'=>'أثرٌ قابلٌ للقياس','d'=>'تتبّعُ القيمة الاقتصادية والاجتماعية المُحدَثة وقياسُ الأثر على منطقتكم.']
    ],
    'fin_cta1'=>'فعِّل منطقتي مع تويزا', 'fin_cta2'=>'تحدَّث مع فريقنا',
    'fin_inst_t'=>'هل أنتم مؤسسةٌ أو جماعةٌ ترابية أو وكالةُ تنمية؟',
    'fin_inst_d'=>'تقترحُ «تويزا» <b>شراكاتٍ على المقاس</b> لتثمين مناطقكم وتعبئة المواهب المحلية وخلق أثرٍ مستدام.',
    'reassure'=>[
      ['t'=>'شراءٌ تضامني','d'=>'نموذجُنا يُوزّعُ الفرص بإنصافٍ بين الحرفيين.'],
      ['t'=>'حرفيون بعلامة','d'=>'حرفيون ووحداتُ إنتاجٍ مُقيَّمون وفق ثلاثة مستويات للجودة.'],
      ['t'=>'أداءٌ آمن','d'=>'معاملاتُكم مؤمَّنةٌ بنسبة 100%.'],
      ['t'=>'توصيلٌ بعناية','d'=>'في كل المغرب وإلى الخارج.'],
      ['t'=>'خدمةُ العملاء','d'=>'فريقٌ في خدمتكم قبل الشراء وبعده.']
    ]
  ]}
{else}
  {assign var=T value=[
    'hero_eyebrow'=>'Nos territoires, notre richesse',
    'hero_h1'=>'Le Maroc raconté par <em>ses territoires.</em>',
    'hero_p'=>"Chaque territoire possède une histoire, une identité et des savoir-faire uniques.<br>À travers TWIZA, partez à la découverte des femmes et des hommes qui donnent vie aux produits emblématiques de leur région.",
    'hero_quote'=>"Avant d'être un produit, chaque création est l'expression d'un territoire.",
    'hero_cta1'=>'Explorer les territoires', 'hero_cta2'=>'Découvrir les filières',
    'hero_map_alt'=>'Carte du Maroc composée de photographies de paysages et de créations artisanales de chaque territoire.',
    'stats'=>[
      ['n'=>$ts_figures.territories|default:'4', 'l'=>'Territoires partenaires'],
      ['n'=>$ts_figures.trades|default:'12', 'l'=>'Filières artisanales'],
      ['n'=>$ts_figures.products|default:'500', 'l'=>'Produits référencés']
    ],

    'off_num'=>'02', 'off_eyebrow'=>'Notre offre aux territoires',
    'off_h2'=>'Votre territoire a une histoire.<br><em>Faisons-la rayonner.</em>',
    'off_p1'=>"Chaque territoire possède des produits emblématiques, des savoir-faire et des femmes et des hommes qui racontent son identité.",
    'off_p2'=>"TWIZA transforme cette richesse en un levier de <b>marketing territorial, de valorisation économique et d'accès aux marchés</b>.",
    'off_p3'=>"Nous racontons l'histoire de votre territoire à travers ses produits, valorisons celles et ceux qui les créent et les connectons à de nouvelles opportunités.",
    'off_kick1'=>'Vous nous confiez une filière emblématique.',
    'off_kick2'=>'Ensemble, nous la transformons en opportunités pour votre territoire.',
    'off_cta'=>'Valoriser mon territoire avec TWIZA',
    'off_badge'=>'Votre territoire<br><b>Une histoire à faire rayonner.</b>',
    'off_panels'=>[
      ['t'=>'Votre territoire','d'=>'Une identité unique'],
      ['t'=>'Vos savoir-faire','d'=>'Un héritage vivant'],
      ['t'=>'Vos produits','d'=>'Des trésors à valoriser'],
      ['t'=>'Vos marchés','d'=>'Des opportunités à saisir']
    ],

    'act_num'=>'03', 'act_eyebrow'=>"Le modèle d'activation TWIZA",
    'act_h2'=>"De l'identité territoriale <em>au marché</em>",
    'act_sub'=>'Une solution intégrée pour transformer un savoir-faire local en opportunités économiques.',
    'act_note1'=>"TWIZA intervient sur toute la chaîne de valorisation : de l'identification des richesses du territoire jusqu'à leur accès au marché.",
    'act_note2'=>"L'objectif : faire rayonner le territoire tout en créant <b>davantage de valeur</b> pour celles et ceux qui font vivre ses savoir-faire.",
    'steps'=>[
      ['t'=>'Identité & storytelling','g'=>'Révéler et raconter.','d'=>"Nous identifions les produits et savoir-faire emblématiques et construisons l'histoire, l'identité et les contenus qui permettent au territoire de se différencier et de rayonner.",'c'=>['Territoire','Histoire','Identité']],
      ['t'=>'Activation des filières','g'=>'Identifier et fédérer.','d'=>"Nous mobilisons les artisans, unités de production et acteurs locaux afin de structurer un écosystème autour des filières à potentiel.",'c'=>['Filière','Artisans','Écosystème']],
      ['t'=>'Accompagnement & labellisation','g'=>'Structurer et faire progresser.','d'=>"Nous accompagnons les artisans dans l'amélioration de leurs produits, de leur organisation et de leur capacité commerciale, avec un parcours progressif de labellisation TWIZA.",'c'=>['Accompagner','Améliorer','Labelliser']],
      ['t'=>'Digitalisation & marketplace','g'=>'Rendre visible et accessible.','d'=>"Nous créons les contenus, digitalisons les catalogues et intégrons les artisans, leurs histoires et leurs produits dans l'écosystème digital TWIZA.",'c'=>['Contenu','Catalogue','Marketplace']],
      ['t'=>'Commercialisation phygitale','g'=>'Connecter aux marchés.','d'=>"Marketplace, événements, expositions, points de vente de proximité et distribution permettent de connecter les produits du territoire à de nouveaux clients et marchés.",'c'=>['Produit','Marché','Opportunité']]
    ],
    'imp_title'=>'Un impact territorial mesurable',
    'impacts'=>[
      ['t'=>'Filières activées','d'=>'Structurer le potentiel'],
      ['t'=>'Artisans & unités de production accompagnés','d'=>"Renforcer l'écosystème"],
      ['t'=>'Produits valorisés','d'=>'Révéler les savoir-faire'],
      ['t'=>'Opportunités commerciales générées','d'=>'Créer des débouchés'],
      ['t'=>'CA généré pour les artisans','d'=>'Créer de la valeur locale']
    ],
    'act_quote'=>"Le rayonnement d'un territoire se mesure aussi à la <em>valeur créée</em> pour celles et ceux qui le font vivre.",

    'tr_num'=>'04',
    'tr_h2'=>'Des territoires <em>qui nous font confiance.</em>',
    'tr_p1'=>'Ensemble, nous révélons les histoires, valorisons les savoir-faire et créons de nouvelles opportunités pour les artisans et les unités de production.',
    'tr_p2'=>"Découvrez les premiers territoires qui ont choisi TWIZA pour faire rayonner leur identité à travers leurs produits emblématiques.",
    'tr_quote'=>"Choisissez un territoire. Découvrez les histoires qu'il porte.",
    'tr_card_cta'=>'Découvrir', 'tr_soon_t'=>'Prochain territoire',
    'tr_soon_d'=>'Une nouvelle histoire arrive bientôt.', 'tr_soon_cta'=>'Prochainement',
    'tr_cta'=>'Voir tous les territoires',

    'mk_num'=>'05', 'mk_eyebrow'=>'La marketplace des territoires',
    'mk_h2'=>'À chaque territoire, <em>ses créations.</em>',
    'mk_p'=>"Chaque territoire possède des créations emblématiques façonnées par son histoire et ses savoir-faire. Découvrez notre sélection directement auprès des artisans et unités de production qui les font vivre.",
    'mk_all'=>'Tous les territoires', 'mk_disc'=>'Découvrir', 'mk_see'=>'Voir tous les produits de',
    'mk_by'=>'Par', 'mk_rail'=>'Liste de produits, défilement horizontal',
    'mk_prev'=>'Produits précédents', 'mk_next'=>'Produits suivants',

    'co_num'=>'06', 'co_h2'=>'Derrière chaque création, des femmes et des hommes <em>passionnés.</em>',
    'co_p'=>'Rencontrez les partenaires et les artisans qui perpétuent les savoir-faire de nos territoires.',
    'co_cta'=>'Voir tous les partenaires', 'co_badge'=>'TWIZA certifié', 'co_disc'=>'Découvrir son histoire',

    'fin_h2'=>"Et si la prochaine histoire était celle de <em>votre territoire</em> ?",
    'fin_sub'=>'Ensemble, faisons vivre et rayonner cette histoire.',
    'fin_p1'=>"Vos artisans ont le savoir-faire.<br>Vos produits portent une identité.<br>Votre territoire possède une histoire unique.",
    'fin_p2'=>"<b>TWIZA</b> vous accompagne pour transformer ce patrimoine en visibilité, en opportunités économiques et en impact durable pour votre territoire.",
    'fin_flag'=>'TWIZA<br>Le Maroc, nos histoires.',
    'fin_cards'=>[
      ['t'=>'Rayonnement territorial','d'=>"Valoriser l'identité et les savoir-faire de votre territoire et les faire connaître plus loin."],
      ['t'=>'Opportunités économiques','d'=>"Créer de nouveaux débouchés pour les artisans et unités de production et stimuler l'économie locale."],
      ['t'=>'Impact mesurable','d'=>"Suivre la valeur économique et sociale générée et mesurer l'impact sur votre territoire."]
    ],
    'fin_cta1'=>'Activer mon territoire avec TWIZA', 'fin_cta2'=>'Échanger avec notre équipe',
    'fin_inst_t'=>'Vous êtes une institution, une collectivité ou une agence de développement ?',
    'fin_inst_d'=>"TWIZA propose des <b>partenariats sur mesure</b> pour valoriser vos territoires, mobiliser les talents locaux et générer un impact durable.",
    'reassure'=>[
      ['t'=>'Achat solidaire','d'=>'Notre modèle favorise une répartition équitable des opportunités entre artisans.'],
      ['t'=>'Artisans labellisés','d'=>'Des artisans et unités de production évalués selon trois niveaux de qualité.'],
      ['t'=>'Paiement sécurisé','d'=>'Vos transactions sont 100% sécurisées.'],
      ['t'=>'Livraison soignée','d'=>"Partout au Maroc et à l'international."],
      ['t'=>'Service client','d'=>'Une équipe à votre écoute avant et après votre achat.']
    ]
  ]}
{/if}

{* Editable copy, resolved images and live data from the twizacontent module. *}
{if isset($twiza_content.territoires) && $twiza_content.territoires}
  {assign var=T value=$T|array_merge:$twiza_content.territoires}
{/if}
{assign var=marketUrl value=($T.marketplace_url|default:$urls.pages.index)}
{assign var=contactUrl value=($T.contact_url|default:$urls.pages.index)}
{* The two « mon territoire » CTAs are a commune offering to work with TWIZA, so
   they open the partnership form on its « Territoire / Institution » profile
   rather than the customer-support form — see the brief
   TWIZA_Formulaire_Devenir_Partenaire_Redirection. « Échanger avec notre équipe »
   beside the second one is a real support question and keeps $contactUrl.
   The module resolves this; the fallback only covers a stale render. *}
{assign var=partnerUrl value=$T.partner_url|default:''}
{if $partnerUrl == ''}{assign var=partnerUrl value=$link->getModuleLink('twizacontent','partner',['profil'=>'territoire'])}{/if}
{assign var=heroMap value=($T.map_img|default:"`$img`hero-souk.jpg")}

<section id="content" class="page-cms page-cms-14 twiza-home twiza-territoires"{if $isRTL} dir="rtl"{/if}>

  {* ============================ 1 · HÉRO ============================ *}
  <section class="txhero">
    <div class="wrap txhero__grid">
      <div class="txhero__text">
        <span class="eyebrow"><svg class="dia" viewBox="0 0 24 24" fill="currentColor">{$DIA nofilter}</svg>{$T.hero_eyebrow}</span>
        <h1 class="txhero__h1">{$T.hero_h1 nofilter}</h1>
        <div class="txhero__rule"><i></i><svg viewBox="0 0 24 24" fill="currentColor">{$DIA nofilter}</svg><i class="o"></i></div>
        <p class="txhero__p">{$T.hero_p nofilter}</p>
        <blockquote class="txhero__quote">{$T.hero_quote}</blockquote>
        <div class="txhero__cta">
          <a class="btn btn--solid" href="#territoires">{$T.hero_cta1} {include file='_partials/tw-arrow.tpl'}</a>
          <a class="btn btn--ghost" href="{$marketUrl}">{$T.hero_cta2} {include file='_partials/tw-arrow.tpl'}</a>
        </div>
      </div>
      <div class="txhero__media">
        <img src="{$heroMap}" alt="{$T.hero_map_alt|escape:'html':'UTF-8'}" loading="eager">
      </div>
    </div>

    <div class="wrap">
      <div class="txstats">
        {foreach $T.stats as $s}
          <div class="txstat">
            <span class="txstat__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">{$SIC[$s@index] nofilter}</svg></span>
            <span class="txstat__body">
              <b class="txstat__n">{$s.n}</b>
              <span class="txstat__l">{$s.l}</span>
            </span>
          </div>
        {/foreach}
      </div>
    </div>
  </section>

  {* ==================== 2 · NOTRE OFFRE AUX TERRITOIRES ==================== *}
  <section class="section bg-white txoffer">
    <div class="wrap txoffer__grid">
      <div class="txoffer__text">
        <div class="txnum">{$T.off_num}<i></i></div>
        <span class="eyebrow flank-start">{$T.off_eyebrow}</span>
        <h2 class="txoffer__h2">{$T.off_h2 nofilter}</h2>
        <p class="txoffer__p">{$T.off_p1 nofilter}</p>
        <p class="txoffer__p">{$T.off_p2 nofilter}</p>
        <p class="txoffer__p">{$T.off_p3 nofilter}</p>
        <div class="txoffer__sep"><i></i><svg viewBox="0 0 24 24" fill="currentColor">{$DIA nofilter}</svg><i></i></div>
        <p class="txoffer__kick"><b>{$T.off_kick1}</b><em>{$T.off_kick2}</em></p>
        <a class="btn btn--solid txoffer__cta" href="{$partnerUrl}">{$T.off_cta} {include file='_partials/tw-arrow.tpl'}</a>
      </div>

      {* The four panels and the médaillon are HTML because their words are the
         section's words: they translate, they are editable, and a screen reader
         reads them. `offer_img` is the same composition drawn as one picture —
         when the shop supplies it for a language, it stands in for the whole
         block THERE and the HTML keeps serving every other language. The alt
         carries the four labels so the artwork is not a dead end. *}
      <div class="txoffer__media">
        {if $T.offer_img}
          <div class="txoffer__art">
            <img src="{$T.offer_img}" alt="{foreach $T.off_panels as $p}{$p.t|strip_tags|escape:'html':'UTF-8'} — {$p.d|strip_tags|escape:'html':'UTF-8'}{if !$p@last} · {/if}{/foreach}" loading="lazy">
          </div>
        {else}
          <div class="txpanels">
            {foreach $T.off_panels as $p}
              <div class="txpanel" style="--bg:url('{$T.panel_img[$p@index]|default:$heroMap}')">
                <span class="txpanel__ovl"></span>
                <span class="txpanel__body">
                  <svg class="txpanel__ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">{$OIC[$p@index] nofilter}</svg>
                  <span class="txpanel__t">{$p.t}</span>
                  <span class="txpanel__d">{$p.d}</span>
                </span>
              </div>
            {/foreach}
          </div>
          <div class="txoffer__badge"><span>{$T.off_badge nofilter}</span></div>
        {/if}
      </div>
    </div>
  </section>

  {* ==================== 3 · LE MODÈLE D'ACTIVATION ==================== *}
  <section class="section bg-cream txact">
    <div class="wrap">
      <div class="txact__head">
        <div class="txact__headl">
          <div class="txnum">{$T.act_num}<i></i></div>
          <span class="eyebrow flank-start">{$T.act_eyebrow}</span>
          <h2 class="txact__h2">{$T.act_h2 nofilter}</h2>
          <p class="txact__sub">{$T.act_sub}</p>
        </div>
        <div class="txact__headr">
          <p>{$T.act_note1 nofilter}</p>
          <p class="txact__note2">{$T.act_note2 nofilter}</p>
        </div>
      </div>

      <ol class="txsteps">
        {foreach $T.steps as $s}
          <li class="txstep">
            <div class="txstep__top">
              <span class="txstep__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">{$AIC[$s@index] nofilter}</svg></span>
              <span class="txstep__n">0{$s@iteration}</span>
            </div>
            <h3 class="txstep__t">{$s.t}</h3>
            <div class="txstep__g">{$s.g}</div>
            <p class="txstep__d">{$s.d}</p>
            <div class="txstep__media"><img src="{$T.step_img[$s@index]|default:$heroMap}" alt="{$s.t|escape:'html':'UTF-8'}" loading="lazy"></div>
            <div class="txchips">
              {foreach $s.c as $c}
                <span class="txchip">{$c}</span>{if !$c@last}<svg class="txchip__ar" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>{/if}
              {/foreach}
            </div>
          </li>
        {/foreach}
      </ol>

      <div class="tximpact">
        <div class="tximpact__t">{$T.imp_title}</div>
        <div class="tximpact__grid">
          {foreach $T.impacts as $i}
            <div class="tximpact__i">
              <span class="tximpact__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">{$MIC[$i@index] nofilter}</svg></span>
              <span class="tximpact__b"><b>{$i.t}</b><span>{$i.d}</span></span>
            </div>
          {/foreach}
        </div>
      </div>

      <blockquote class="txquote">
        <svg class="txquote__m" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M9 6c-3 1.4-5 4-5 7.5V18h6v-6H6.6C6.9 9.9 7.7 8.4 9.6 7.4L9 6Zm10 0c-3 1.4-5 4-5 7.5V18h6v-6h-3.4c.3-2.1 1.1-3.6 3-4.6L19 6Z"/></svg>
        <p>{$T.act_quote nofilter}</p>
      </blockquote>
    </div>
  </section>

  {* ============ 4 · DES TERRITOIRES QUI NOUS FONT CONFIANCE ============ *}
  <section class="section bg-white txtrust" id="territoires">
    <div class="wrap">
      <div class="txtrust__head">
        <div class="txtrust__headl">
          <div class="txnum">{$T.tr_num}<i></i></div>
          <h2 class="txtrust__h2">{$T.tr_h2 nofilter}</h2>
          <p>{$T.tr_p1}</p>
          <p>{$T.tr_p2}</p>
        </div>
        <blockquote class="txtrust__quote">{$T.tr_quote}<i></i></blockquote>
      </div>

      <div class="txcards">
        {foreach $T.terr_cards|default:[] as $c}
          <a class="txcard" href="{$c.url}">
            <span class="txcard__media"><img src="{$c.img}" alt="{$c.name|escape:'html':'UTF-8'}" loading="lazy"></span>
            <span class="txcard__body">
              <span class="txcard__h">
                <svg class="txcard__ic" viewBox="0 0 24 24" fill="currentColor">{$KNOT nofilter}</svg>
                <span class="txcard__t">{$c.name}</span>
              </span>
              {if $c.tags}<span class="txcard__tags">{foreach $c.tags as $g}<span>{$g}</span>{/foreach}</span>{/if}
              {if $c.desc}<span class="txcard__d">{$c.desc}</span>{/if}
              <span class="txcard__cta">{$T.tr_card_cta} {$c.name} {include file='_partials/tw-arrow.tpl'}</span>
            </span>
          </a>
        {/foreach}

        <div class="txcard txcard--soon">
          <span class="txcard__media"><span class="txcard__pat"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.1">{$KNOT nofilter}</svg></span></span>
          <span class="txcard__body">
            <span class="txcard__h">
              <svg class="txcard__ic" viewBox="0 0 24 24" fill="currentColor">{$KNOT nofilter}</svg>
              <span class="txcard__t">{$T.tr_soon_t}</span>
            </span>
            <span class="txcard__d">{$T.tr_soon_d}</span>
            <span class="txcard__cta is-soon">{$T.tr_soon_cta}</span>
          </span>
        </div>
      </div>

      <div class="txtrust__foot">
        <div class="txoffer__sep"><i></i><svg viewBox="0 0 24 24" fill="currentColor">{$DIA nofilter}</svg><i></i></div>
        <a class="btn btn--ghost" href="#marketplace">{$T.tr_cta} {include file='_partials/tw-arrow.tpl'}</a>
      </div>
    </div>
  </section>

  {* ============ 5 · LA MARKETPLACE DES TERRITOIRES ============ *}
  {if !empty($T.terr_rails)}
  <section class="section bg-cream txmk" id="marketplace">
    <div class="wrap">
      <div class="txmk__head">
        <div class="txnum">{$T.mk_num}<i></i></div>
        <span class="eyebrow flank-start">{$T.mk_eyebrow}</span>
        <h2 class="txmk__h2">{$T.mk_h2 nofilter}</h2>
        <p class="txmk__p">{$T.mk_p}</p>
      </div>

      {* The chip row is a set of in-page anchors, not a filter: with one rail per
         territory already on the page there is nothing to hide, and anchors work
         without JS. It only earns its place once there are several rails. *}
      {if $T.terr_rails|count > 1}
        <div class="txchipbar">
          <span class="txchipbar__all">{$T.mk_all}</span>
          {foreach $T.terr_rails as $r}
            <a class="txchipbar__c" href="#terr-{$r.id}">{$r.name}</a>
          {/foreach}
        </div>
      {/if}

      {foreach $T.terr_rails as $r}
        <div class="txrail" id="terr-{$r.id}">
          <div class="txrail__head">
            <span class="txrail__ic"><svg viewBox="0 0 24 24" fill="currentColor">{$KNOT nofilter}</svg></span>
            <div class="txrail__body">
              <h3 class="txrail__t">{$r.name}</h3>
              {if $r.desc}<p class="txrail__d">{$r.desc}</p>{/if}
            </div>
            <a class="txrail__all" href="{$r.url}">{$T.mk_disc} {$r.name} {include file='_partials/tw-arrow.tpl'}</a>
          </div>

          {include file='_partials/tw-usel.tpl'
            usel_rows=[$r]
            usel_all="`$T.mk_see` `$r.name`"
            usel_by=$T.mk_by
            usel_rail=$T.mk_rail
            usel_prev=$T.mk_prev
            usel_next=$T.mk_next}
        </div>
      {/foreach}
    </div>
  </section>
  {/if}

  {* ============ 6 · LES COOPÉRATIVES PAR TERRITOIRE ============ *}
  {if !empty($T.coops)}
  <section class="section bg-white txco">
    <div class="wrap">
      <div class="txco__head">
        <div class="txnum">{$T.co_num}<i></i></div>
        <h2 class="txco__h2">{$T.co_h2 nofilter}</h2>
        <p class="txco__p">{$T.co_p}</p>
      </div>

      <div class="txco__grid">
        {foreach $T.coops as $c}
          <a class="txcoop" href="{$c.url}">
            <span class="txcoop__media">
              <img src="{$c.img}" alt="{$c.name|escape:'html':'UTF-8'}" loading="lazy">
              <span class="txcoop__badge"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="9" r="5"/><path d="m9.2 9 2 2 3.6-3.7"/><path d="M8.6 13.4 7 21l5-2.4L17 21l-1.6-7.6"/></svg>{$T.co_badge}</span>
            </span>
            <span class="txcoop__body">
              <span class="txcoop__t">{$c.name}</span>
              {if $c.territoire}<span class="txcoop__terr"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s6-5.2 6-9.5a6 6 0 1 0-12 0C6 15.8 12 21 12 21Z"/><circle cx="12" cy="11" r="2.2"/></svg>{$c.territoire}</span>{/if}
              {if $c.desc}<span class="txcoop__d">{$c.desc}</span>{/if}
              <span class="txcoop__cta">{$T.co_disc} {include file='_partials/tw-arrow.tpl'}</span>
            </span>
          </a>
        {/foreach}
      </div>

      {if $T.coops_url}
        <div class="txco__foot"><a class="btn btn--ghost" href="{$T.coops_url}">{$T.co_cta} {include file='_partials/tw-arrow.tpl'}</a></div>
      {/if}
    </div>
  </section>
  {/if}

  {* ============ 7 · ET SI LA PROCHAINE HISTOIRE ÉTAIT LA VÔTRE ? ============ *}
  <section class="txfinal">
    <div class="txfinal__grid">
      <div class="txfinal__media">
        <img src="{$T.final_img|default:$heroMap}" alt="{$T.fin_h2|strip_tags|escape:'html':'UTF-8'}" loading="lazy">
        <div class="txfinal__flag">
          <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">{$KNOT nofilter}</svg>
          <span>{$T.fin_flag nofilter}</span>
        </div>
      </div>

      <div class="txfinal__text">
        <h2 class="txfinal__h2">{$T.fin_h2 nofilter}</h2>
        <p class="txfinal__sub">{$T.fin_sub}</p>
        <div class="txoffer__sep"><i></i><svg viewBox="0 0 24 24" fill="currentColor">{$DIA nofilter}</svg><i></i></div>
        <p class="txfinal__p">{$T.fin_p1 nofilter}</p>
        <p class="txfinal__p">{$T.fin_p2 nofilter}</p>

        <div class="txfinal__cards">
          {foreach $T.fin_cards as $f}
            <div class="txfcard">
              <span class="txfcard__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">{$FIC[$f@index] nofilter}</svg></span>
              <b class="txfcard__t">{$f.t}</b>
              <span class="txfcard__d">{$f.d}</span>
            </div>
          {/foreach}
        </div>

        <div class="txfinal__cta">
          <a class="btn btn--solid" href="{$partnerUrl}">
            <svg class="btn__ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$HANDSHAKE nofilter}</svg>
            {$T.fin_cta1} {include file='_partials/tw-arrow.tpl'}
          </a>
          <a class="btn btn--ghost" href="{$contactUrl}">
            <svg class="btn__ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$CHATIC nofilter}</svg>
            {$T.fin_cta2} {include file='_partials/tw-arrow.tpl'}
          </a>
        </div>

        <div class="txinst">
          <svg class="txinst__ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">{$INSTIC nofilter}</svg>
          <div class="txinst__b"><b>{$T.fin_inst_t}</b><span>{$T.fin_inst_d nofilter}</span></div>
        </div>
      </div>
    </div>

    <div class="wrap">
      <div class="txreassure">
        {foreach $T.reassure as $r}
          <div class="txreassure__i">
            <span class="txreassure__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">{$RIC[$r@index] nofilter}</svg></span>
            <span class="txreassure__b"><b>{$r.t}</b><span>{$r.d}</span></span>
          </div>
        {/foreach}
      </div>
    </div>
  </section>

</section>
