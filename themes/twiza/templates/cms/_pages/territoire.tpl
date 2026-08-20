{**
 * TWIZA Clair — "Territoire" experience page (CMS id 11 = Khémisset, id 12 = Bejaâd)
 *
 * One parametric, fully bilingual (FR / AR) template that renders either
 * territory. The router (cms/page.tpl) sets {$terr} to 'bejaad' or 'khemisset'
 * from the CMS id. All copy lives in the $ALL dictionary keyed by language +
 * territory; layout config (images, icons, accent filière) is language-neutral.
 *
 * Design system: reuses the homepage primitives via `.twiza-home` (.section
 * full-bleed, .wrap, .eyebrow) + a dedicated editorial "earth" register under
 * `.twiza-territory` (.tp-*) living in twiza.3.css. RTL handled there too.
 * Adapted from Abouhtak/Twiza-new-pages (territory-page.css + i18n.js).
 *}

{* ---- asset base (child theme) ---- *}
{if isset($urls.child_theme_assets)}
  {assign var=img value="`$urls.child_theme_assets`img/twiza/"}
{else}
  {assign var=img value="`$urls.theme_assets`img/twiza/"}
{/if}
{assign var=isRTL value=($language.iso_code == 'ar')}
{if $isRTL}{assign var=lang value='ar'}{else}{assign var=lang value='fr'}{/if}
{if !isset($terr) || ($terr != 'bejaad' && $terr != 'khemisset')}{assign var=terr value='bejaad'}{/if}

{* ---- layout config (language-neutral): images + accent filière index ---- *}
{assign var=CFG value=[
  'bejaad'=>['hero'=>'zarbia-store.jpg','fig'=>'loom-zarbia.jpg','feat'=>'redrug-teaset.jpg','accent'=>0,
    'gal'=>['zarbia-shop.jpg','zarbia-hall.jpg','zarbia-wall.jpg','woman-street.jpg'],
    'steps'=>['zarbia-store.jpg','loom-zarbia.jpg','zarbia-shop.jpg','zarbia-hall.jpg','zarbia-wall.jpg'],'banner'=>'redrug-teaset.jpg',
    'arth'=>'loom-zarbia.jpg','fc'=>['zarbia-wall.jpg','ceramic.jpg','univers-cuivre.jpg','woman-street.jpg']],
  'khemisset'=>['hero'=>'zarbia-wall.jpg','fig'=>'loom-zarbia.jpg','feat'=>'zarbia-hall.jpg','accent'=>1,
    'gal'=>['zarbia-store.jpg','redrug-teaset.jpg','zarbia-shop.jpg','woman-street.jpg'],
    'steps'=>['redrug-teaset.jpg','loom-zarbia.jpg','zarbia-hall.jpg','zarbia-wall.jpg','zarbia-shop.jpg'],'banner'=>'zarbia-store.jpg',
    'fil'=>['loom-zarbia.jpg','zarbia-wall.jpg','woman-street.jpg','market-woman.jpg','lantern-gold.jpg','ceramic.jpg','souk-ceramics.jpg','teaset-sun.jpg']]
]}
{assign var=C value=$CFG[$terr]}

{* ---- filière icons (svg path innerHTML), per territory ---- *}
{assign var=FIC value=[
  'bejaad'=>[
    '<rect x="4" y="4" width="16" height="14" rx="1"/><path d="M12 7.5l2.6 3.5L12 14.5 9.4 11 12 7.5Z"/><path d="M5 18l-1 2.5M9 18l-.5 2.5M12 18v2.5M15 18l.5 2.5M19 18l1 2.5"/>',
    '<path d="M4 20 14.5 9.5"/><path d="M14.5 9.5 18 6"/><path d="M18 6a2.2 2.2 0 1 0-2.2-2.2"/><path d="M14.8 5.6c1.4 1 1.5 2.6.4 4"/>',
    '<path d="M5 9h14v9a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V9Z"/><path d="M5 9l1.5-3.5A2 2 0 0 1 8.3 4h7.4a2 2 0 0 1 1.8 1.5L19 9"/><path d="M9 9V7M15 9V7"/><path d="M10.5 13.5h3"/>',
    '<path d="M8.5 3.5h7"/><path d="M9.5 3.5c0 2-2.5 3.2-2.5 6.5a5 5 0 0 0 10 0c0-3.3-2.5-4.5-2.5-6.5"/><path d="M7.2 12.5h9.6"/>',
    '<path d="M4 9h16l-1.4 9.6a1.2 1.2 0 0 1-1.2 1H6.6a1.2 1.2 0 0 1-1.2-1L4 9Z"/><path d="M4.4 9c1.6-3.2 13.6-3.2 15.2 0"/><path d="M8.5 12v6M12 12v6M15.5 12v6"/><path d="M4.9 14h14.2M5.4 17h13.2"/>',
    '<circle cx="12" cy="12" r="8.5"/><path d="M5 10c4 0 9 3 11.5 8"/><path d="M8 4.5c3.5 2 7 6.5 7.8 12.5"/><path d="M4 14c3.5.5 7.5 3 9.5 6.8"/>',
    '<path d="M12 3v2"/><path d="M9 5h6l1.2 2H7.8L9 5Z"/><path d="M8 7c-1 2-1.5 4-1.5 6.5 0 2 .8 3.5 5.5 3.5s5.5-1.5 5.5-3.5C17.5 11 17 9 16 7"/><path d="M9.5 20.5h5"/><path d="M12 17v3.5"/>'
  ],
  'khemisset'=>[
    '<path d="M6 3v18M12 3v18M18 3v18"/><path d="M3 8h18M3 16h18"/>',
    '<rect x="4" y="4" width="16" height="14" rx="1"/><path d="M12 7.5l2.6 3.5L12 14.5 9.4 11 12 7.5Z"/><path d="M5 18l-1 2.5M9 18l-.5 2.5M12 18v2.5M15 18l.5 2.5M19 18l1 2.5"/>',
    '<path d="M4 20 14.5 9.5"/><path d="M14.5 9.5 18 6"/><path d="M18 6a2.2 2.2 0 1 0-2.2-2.2"/><path d="M14.8 5.6c1.4 1 1.5 2.6.4 4"/>',
    '<circle cx="6.5" cy="6.5" r="2.3"/><circle cx="6.5" cy="17.5" r="2.3"/><path d="M8.5 8 20 17M8.5 16 20 7"/>',
    '<ellipse cx="12" cy="6" rx="6.5" ry="2.3"/><path d="M5.5 6v9.5c0 1.3 2.9 2.3 6.5 2.3s6.5-1 6.5-2.3V6"/><path d="M9 6.2v11.4M15 6.2v11.4"/>',
    '<path d="M8.5 3.5h7"/><path d="M9.5 3.5c0 2-2.5 3.2-2.5 6.5a5 5 0 0 0 10 0c0-3.3-2.5-4.5-2.5-6.5"/><path d="M7.2 12.5h9.6"/>',
    '<path d="M4 9h16l-1.4 9.6a1.2 1.2 0 0 1-1.2 1H6.6a1.2 1.2 0 0 1-1.2-1L4 9Z"/><path d="M4.4 9c1.6-3.2 13.6-3.2 15.2 0"/><path d="M8.5 12v6M12 12v6M15.5 12v6"/><path d="M4.9 14h14.2M5.4 17h13.2"/>',
    '<path d="M12 21V8"/><path d="M12 12c0-3-2-5-5.5-5C6.5 10.5 9 12 12 12Z"/><path d="M12 16c0-3 2-5 5.5-5C17.5 14.5 15 16 12 16Z"/><path d="M12 8c0-2.5 1.5-4 4-4 0 2.5-1.5 4-4 4Z"/>'
  ]
]}
{assign var=FICONS value=$FIC[$terr]}

{* ---- filière-card icons for the Bejaâd photo-card grid (tapis · poterie · métal · matières) ---- *}
{assign var=FIC2 value=[
  '<rect x="4" y="4" width="16" height="14" rx="1"/><path d="M12 7.5l2.6 3.5L12 14.5 9.4 11 12 7.5Z"/><path d="M5 18l-1 2.5M9 18l-.5 2.5M12 18v2.5M15 18l.5 2.5M19 18l1 2.5"/>',
  '<path d="M8.5 3.5h7"/><path d="M9.5 3.5c0 2-2.5 3.2-2.5 6.5a5 5 0 0 0 10 0c0-3.3-2.5-4.5-2.5-6.5"/><path d="M7.2 12.5h9.6"/>',
  '<path d="m15 12-8.4 8.4a1 1 0 1 1-3-3L12 9"/><path d="m18 15 4-4"/><path d="M14 4.5 19.5 10l1.4-1.4a2 2 0 0 0 0-2.8l-2.7-2.7a2 2 0 0 0-2.8 0L14 4.5Z"/>',
  '<path d="M12 21V9"/><path d="M12 9C12 6.5 10 4.5 7.5 4.5 7.5 7 9.5 9 12 9Z"/><path d="M12 14c0-2.5-2-4.5-4.5-4.5C7.5 12 9.5 14 12 14Z"/><path d="M12 9c0-2.5 2-4.5 4.5-4.5C16.5 7 14.5 9 12 9Z"/><path d="M12 14c0-2.5 2-4.5 4.5-4.5C16.5 12 14.5 14 12 14Z"/>'
]}
{assign var=HANDSIC value='<path d="M12 8.4c-.9-1.9-3.6-1.7-3.6.5 0 1.5 2 2.9 3.6 4 1.6-1.1 3.6-2.5 3.6-4 0-2.2-2.7-2.4-3.6-.5Z"/><path d="M2 14.2 5.5 12l3 2.3v4.2"/><path d="M22 14.2 18.5 12l-3 2.3v4.2"/><path d="M8.5 18.5h7"/>'}

{* ---- impact icons (shared) + badge / arrow ---- *}
{assign var=IIC value=[
  '<path d="M12 3l7 2.5v5c0 4.5-3 7.8-7 9.5-4-1.7-7-5-7-9.5v-5L12 3Z"/><path d="m9 12 2 2 4-4.2"/>',
  '<circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="6" r="2.5"/><circle cx="18" cy="18" r="2.5"/><path d="M8.3 10.8 15.7 7.2M8.3 13.2l7.4 3.6"/>',
  '<path d="M4 19h16"/><path d="M7 16v-4M12 16v-7M17 16v-5"/><path d="M14 4h3.5v3.5"/><path d="M17.5 4 12 9.5"/>'
]}
{assign var=BADGEIC value='<path d="M12 3l2 1.5 2.4-.3.9 2.3 2.1 1.3-.7 2.4.7 2.4-2.1 1.3-.9 2.3-2.4-.3L12 21l-2-1.5-2.4.3-.9-2.3-2.1-1.3.7-2.4-.7-2.4 2.1-1.3.9-2.3 2.4.3L12 3Z"/><path d="m9.2 12 1.9 1.9 3.7-3.8"/>'}
{assign var=GALCLS value=['g-a','g-b','g-c','g-d']}

{* ---- création steps (offline fallback; module overrides via $twiza_content) ---- *}
{assign var=STEPSFR value=[
  ['t'=>'La matière première','d'=>'La laine naturelle est sélectionnée avec soin pour sa qualité et sa résistance.'],
  ['t'=>'Teinture naturelle','d'=>'Les fils sont teints avec des pigments naturels pour des couleurs authentiques et durables.'],
  ['t'=>'Le tissage à la main','d'=>'Le tapis est tissé manuellement sur un métier traditionnel selon des gestes précis et maîtrisés.'],
  ['t'=>'Les motifs & couleurs','d'=>'Chaque motif et chaque couleur traduisent une histoire, une tradition, une identité.'],
  ['t'=>'Les finitions','d'=>'Les finitions sont réalisées avec soin pour garantir la qualité et la beauté de chaque pièce.']
]}
{assign var=STEPSAR value=[
  ['t'=>'المادة الأولية','d'=>'يُنتقى الصوف الطبيعي بعناية لجودته ومتانته.'],
  ['t'=>'الصباغة الطبيعية','d'=>'تُصبغ الخيوط بأصباغ طبيعية للحصول على ألوان أصيلة ودائمة.'],
  ['t'=>'النسج اليدوي','d'=>'تُنسج الزربية يدويًا على منوال تقليدي وفق حركات دقيقة ومتقنة.'],
  ['t'=>'الزخارف والألوان','d'=>'كل زخرفة وكل لون يحكيان قصة وتقليدًا وهوية.'],
  ['t'=>'اللمسات الأخيرة','d'=>'تُنجز اللمسات الأخيرة بعناية لضمان جودة وجمال كل قطعة.']
]}

{* ---- copy dictionary [lang][territory] ---- *}
{assign var=ALL value=[
'fr'=>[
  'bejaad'=>[
    'loc'=>'Province de Khouribga · Maroc','eyebrow'=>'Territoire','title'=>'Bejaâd',
    'sub'=>'Le territoire du tapis Boujaâd',
    'desc'=>'Une tradition artisanale au croisement du patrimoine et de la création.',
    'scroll'=>'Découvrir',
    's1_kicker'=>'Histoire du territoire','s1_h2'=>'Une ville de savoir et de transmission',
    's1_p1'=>"Située dans la province de Khouribga, Bejaâd est une ville historique reconnue pour son héritage culturel, spirituel et artisanal. Fondée autour de grandes zaouïas et de centres de savoir, elle a longtemps joué un rôle important dans les échanges commerciaux et culturels entre les différentes régions du Maroc.",
    's1_p2'=>"Au fil du temps, Bejaâd a développé une identité singulière fondée sur la transmission des savoirs, la vie communautaire et les métiers artisanaux. Les activités liées à l'élevage, à l'agriculture et au travail de la laine ont profondément marqué l'histoire économique et sociale du territoire.",
    's1_p3'=>"Parmi les savoir-faire les plus représentatifs de la région figure le tapis Boujaâd, reconnu pour ses couleurs vibrantes, ses motifs spontanés et son authenticité. Véritable expression de la créativité des artisanes locales, il constitue aujourd'hui un symbole fort du patrimoine culturel de Bejaâd.",
    's1_cap'=>'Le tapis Boujaâd, expression vibrante de la créativité des artisanes locales.',
    'sa_kicker'=>"Histoire de l'artisanat",'sa_h2'=>"L'histoire de l'artisanat à Bejaâd",
    'sa_p1'=>"L'artisanat à Bejaâd est l'expression d'un savoir-faire ancestral transmis de génération en génération. Il reflète l'âme du territoire, son histoire et la richesse de ses traditions.",
    'sa_p2'=>"Tissé, sculpté, ciselé ou façonné, chaque objet raconte le lien profond entre l'homme, la matière et la terre. Les artisanes et artisans de Bejaâd perpétuent des gestes précis et des techniques authentiques qui donnent naissance à des créations uniques.",
    'sa_p3'=>"Aujourd'hui encore, l'artisanat demeure un pilier culturel et économique essentiel pour le territoire, porteur d'identité, de fierté et d'avenir.",
    's2_kicker'=>'Savoir-faire','s2_h2'=>'Les filières artisanales de Bejaâd',
    's2_lead'=>'Bejaâd est un territoire riche de savoir-faire ancestraux transmis de génération en génération. Découvrez les principales filières artisanales qui font la renommée du territoire.',
    'f'=>['Tapis Boujaâd','Broderie traditionnelle','Travail du cuir','Poterie artisanale','Vannerie',"Produits issus de l'élevage",'Artisanat décoratif'],
    'f_tag'=>'Accompagné par Twiza',
    'fc'=>[
      ['t'=>'Le tapis de Bejaâd','d'=>"Symbole du territoire, le tapis de Bejaâd est tissé à la main avec des motifs ancestraux et une laine de qualité exceptionnelle.",'u'=>''],
      ['t'=>'La poterie','d'=>"Des pièces façonnées et décorées à la main, héritées d'un savoir-faire authentique qui allie utilité, esthétique et tradition.",'u'=>''],
      ['t'=>'Le travail du métal','d'=>"Cuivre, laiton, fer forgé… des créations ciselées et gravées qui témoignent d'un art raffiné et d'un savoir-faire transmis depuis des siècles.",'u'=>''],
      ['t'=>'Matières naturelles','d'=>"La laine, le bois, le palmier et d'autres matières locales sont transformés avec respect et créativité pour donner vie à des pièces uniques.",'u'=>'']
    ],
    'fc_link'=>'Découvrir cette filière',
    'fb_p1'=>"Chaque filière incarne l'identité de Bejaâd et la passion de ses artisans.",
    'fb_p2'=>'En choisissant ces créations, vous soutenez un savoir-faire vivant et durable.',
    'fb_btn'=>'Découvrir toutes les filières','fb_url'=>'',
    's3_kicker'=>'La filière accompagnée par Twiza','s3_h2'=>'Le tapis Boujaâd','s3_badge'=>'Filière accompagnée',
    's3_p1'=>"À Bejaâd, Twiza accompagne la filière du tapis Boujaâd, l'un des savoir-faire les plus emblématiques du territoire.",
    's3_p2'=>"Tissé à la main selon des techniques transmises depuis plusieurs générations, le tapis Boujaâd se distingue par sa richesse créative, ses couleurs expressives et son caractère unique.",
    's3_p3'=>"À travers cette démarche, Twiza contribue à préserver un patrimoine artisanal exceptionnel, à renforcer les capacités des artisanes et à créer de nouvelles perspectives économiques pour les communautés locales.",
    's3_quote'=>"Chaque pièce raconte une histoire et reflète l'identité culturelle de celles qui la fabriquent.",
    's3b_h2'=>"Les étapes de création d'un tapis Boujaâd",'st'=>$STEPSFR,
    's3c_h2'=>'Découvrez nos tapis Boujaâd','s3c_p'=>'Des pièces uniques disponibles sur la marketplace TWIZA.','s3c_btn'=>'Voir les produits','s3c_url'=>'',
    's4_kicker'=>'Impact territorial','s4_h2'=>'Préserver, transmettre, créer de la valeur',
    'imp'=>[['Préserver',"Sauvegarde d'un patrimoine textile unique."],['Transmettre','Transmission des savoir-faire aux nouvelles générations.'],['Créer de la valeur',"Développement d'opportunités économiques durables pour les artisanes."]],
    's5_kicker'=>'Collections','s5_h2'=>'Les produits',
    'g'=>['Tapis Boujaâd traditionnel','Tapis Boujaâd contemporain','Pièces uniques','Collections signatures'],
    'cta_line'=>'Un patrimoine textile unique, façonné main au cœur de Bejaâd.','cta_btn'=>'Découvrir le savoir-faire'
  ],
  'khemisset'=>[
    'loc'=>'Pays Zemmour · Maroc','eyebrow'=>'Territoire','title'=>'Khémisset',
    'sub'=>'Le territoire du tapis Zemmour',
    'desc'=>'Au cœur du pays Zemmour, un savoir-faire ancestral transmis de génération en génération.',
    'scroll'=>'Découvrir',
    's1_kicker'=>'Histoire du territoire','s1_h2'=>'Un héritage amazigh vivant',
    's1_p1'=>"Khémisset est l'un des territoires historiques du pays Zemmour, situé entre Rabat et Meknès. Depuis des siècles, cette région constitue un espace de rencontre entre les communautés amazighes, les activités agricoles et les échanges commerciaux qui ont façonné son identité.",
    's1_p2'=>"Le territoire s'est développé autour de l'agriculture, de l'élevage et de l'artisanat, activités qui ont longtemps constitué le cœur de son économie. Parmi les savoir-faire transmis de génération en génération, le travail de la laine occupe une place centrale dans la vie des familles et des communautés rurales.",
    's1_p3'=>"Aujourd'hui encore, Khémisset est reconnue pour son riche patrimoine artisanal, notamment à travers le tapis Zemmour, véritable symbole de l'identité culturelle du territoire. Les artisanes perpétuent des techniques ancestrales de tissage qui racontent l'histoire, les traditions et les symboles du pays Zemmour.",
    's1_cap'=>'Le travail de la laine, geste fondateur des communautés du pays Zemmour.',
    's2_kicker'=>'Savoir-faire','s2_h2'=>'Les filières du territoire',
    's2_lead'=>'Huit savoir-faire qui font vivre Khémisset, de la laine à la terre.',
    'f'=>['Tissage de laine','Tapis Zemmour','Broderie traditionnelle','Couture artisanale','Travail du bois','Poterie','Vannerie','Produits du terroir'],
    'f_tag'=>'Accompagné par Twiza',
    's3_kicker'=>'La filière accompagnée par Twiza','s3_h2'=>'Le tapis Zemmour','s3_badge'=>'Filière accompagnée',
    's3_p1'=>"Parmi les différentes filières artisanales du territoire, Twiza accompagne le développement du tapis Zemmour, un savoir-faire emblématique profondément ancré dans l'histoire de Khémisset.",
    's3_p2'=>"Réalisé à la main à partir de laine locale, le tapis Zemmour est l'expression d'un patrimoine vivant transmis par les artisanes du territoire.",
    's3_p3'=>"À travers cette filière, Twiza contribue à préserver ce savoir-faire ancestral, à soutenir les artisanes et à renforcer l'attractivité économique et culturelle du territoire.",
    's3_quote'=>"Chaque pièce porte les motifs, les couleurs et les symboles qui racontent l'identité culturelle de la région.",
    's3b_h2'=>"Les étapes de création d'un tapis Zemmour",'st'=>$STEPSFR,
    's3c_h2'=>'Découvrez nos tapis Zemmour','s3c_p'=>'Des pièces uniques disponibles sur la marketplace TWIZA.','s3c_btn'=>'Voir les produits','s3c_url'=>'',
    's4_kicker'=>'Impact territorial','s4_h2'=>'Préserver, valoriser, développer',
    'imp'=>[['Préserver','Préservation des techniques traditionnelles de tissage.'],['Valoriser','Promotion du patrimoine artisanal local.'],['Développer',"Création d'opportunités économiques durables pour les artisanes."]],
    's5_kicker'=>'Collections','s5_h2'=>'Les produits',
    'g'=>['Tapis Zemmour traditionnel','Tapis Zemmour contemporain',"Pièces d'exception",'Collections artisanales'],
    'cta_line'=>'Un patrimoine vivant, façonné main au cœur du pays Zemmour.','cta_btn'=>'Découvrir le savoir-faire'
  ]
],
'ar'=>[
  'bejaad'=>[
    'loc'=>'إقليم خريبكة · المغرب','eyebrow'=>'منطقة','title'=>'بجعد',
    'sub'=>'أرض زربية بوجعد',
    'desc'=>'تقليدٌ حرفيٌّ يلتقي فيه التراث بالإبداع.',
    'scroll'=>'اكتشف',
    's1_kicker'=>'تاريخ المنطقة','s1_h2'=>'مدينةُ علمٍ ونقلِ معرفة',
    's1_p1'=>'تقع بجعد بإقليم خريبكة، وهي مدينةٌ تاريخية معروفة بإرثها الثقافي والروحي والحرفي. تأسّست حول زواياها الكبرى ومراكز العلم، ولعبت طويلاً دورًا مهمًّا في المبادلات التجارية والثقافية بين مختلف جهات المغرب.',
    's1_p2'=>'ومع مرور الزمن، طوّرت بجعد هويةً متفرّدة قائمة على نقل المعارف والحياة المجتمعية والحِرف التقليدية. وقد طبعت أنشطةُ تربية الماشية والفلاحة وشغل الصوف تاريخها الاقتصادي والاجتماعي بعمق.',
    's1_p3'=>'ومن أبرز المهارات الممثّلة للمنطقة زربية بوجعد، المعروفة بألوانها الزاهية ونقوشها العفوية وأصالتها. وهي تعبيرٌ حقيقي عن إبداع الحرفيات المحليات، وتشكّل اليوم رمزًا قويًّا للتراث الثقافي لبجعد.',
    's1_cap'=>'زربية بوجعد، تعبيرٌ نابضٌ عن إبداع الحرفيات المحليات.',
    'sa_kicker'=>'تاريخ الصناعة التقليدية','sa_h2'=>'تاريخ الصناعة التقليدية ببجعد',
    'sa_p1'=>'تُعدّ الصناعة التقليدية ببجعد تعبيرًا عن مهارةٍ عريقة تتوارثها الأجيال، تعكس روح المنطقة وتاريخها وغنى تقاليدها.',
    'sa_p2'=>'نسجًا أو نحتًا أو نقشًا أو تشكيلًا، تحكي كل قطعةٍ عن الصلة العميقة بين الإنسان والمادة والأرض. يواصل حرفيّو وحرفيات بجعد إحياء حركاتٍ دقيقة وتقنياتٍ أصيلة تُنتج أعمالًا فريدة.',
    'sa_p3'=>'وما تزال الصناعة التقليدية إلى اليوم ركيزةً ثقافية واقتصادية أساسية للمنطقة، حاملةً للهوية والفخر والمستقبل.',
    's2_kicker'=>'مهارات','s2_h2'=>'الحرف التقليدية ببجعد',
    's2_lead'=>'بجعد منطقةٌ غنيةٌ بمهاراتٍ عريقة تتوارثها الأجيال. اكتشف أبرز الحرف التقليدية التي تصنع شهرة المنطقة.',
    'f'=>['زربية بوجعد','التطريز التقليدي','صناعة الجلد','الفخار التقليدي','صناعة الخوص','منتجات تربية الماشية','الصناعة التزيينية'],
    'f_tag'=>'مواكَب من تويزا',
    'fc'=>[
      ['t'=>'زربية بوجعد','d'=>'رمز المنطقة، تُنسج زربية بوجعد يدويًا بزخارف عريقة وصوفٍ ذي جودة استثنائية.','u'=>''],
      ['t'=>'الفخار','d'=>'قطعٌ مُشكّلة ومُزخرفة يدويًا، موروثةٌ عن مهارةٍ أصيلة تجمع بين المنفعة والجمال والتقاليد.','u'=>''],
      ['t'=>'شغل المعدن','d'=>'نحاسٌ وصُفرٌ وحديدٌ مطروق… إبداعاتٌ منقوشة ومحفورة تشهد على فنٍّ راقٍ ومهارةٍ متوارثة منذ قرون.','u'=>''],
      ['t'=>'المواد الطبيعية','d'=>'الصوف والخشب والدوم وغيرها من المواد المحلية تُحوَّل باحترامٍ وإبداع لتمنح الحياة لقطعٍ فريدة.','u'=>'']
    ],
    'fc_link'=>'اكتشف هذه الحرفة',
    'fb_p1'=>'كل حرفةٍ تجسّد هوية بجعد وشغف حرفييها.',
    'fb_p2'=>'باختيارك هذه الإبداعات، تدعم مهارةً حيّةً ومستدامة.',
    'fb_btn'=>'اكتشف جميع الحرف','fb_url'=>'',
    's3_kicker'=>'الحرفة التي تواكبها تويزا','s3_h2'=>'زربية بوجعد','s3_badge'=>'حرفة مواكَبة',
    's3_p1'=>'في بجعد، تواكب تويزا حرفة زربية بوجعد، إحدى أكثر المهارات رمزيةً في المنطقة.',
    's3_p2'=>'تُنسج يدويًا وفق تقنياتٍ متوارثة منذ أجيال، وتتميّز زربية بوجعد بغناها الإبداعي وألوانها المعبّرة وطابعها الفريد.',
    's3_p3'=>'من خلال هذه المقاربة، تساهم تويزا في صون تراثٍ حرفيٍّ استثنائي، وتعزيز قدرات الحرفيات، وخلق آفاقٍ اقتصادية جديدة للمجتمعات المحلية.',
    's3_quote'=>'كل قطعةٍ تحكي حكاية وتعكس الهوية الثقافية لصانعاتها.',
    's3b_h2'=>'مراحل صناعة زربية بوجعد','st'=>$STEPSAR,
    's3c_h2'=>'اكتشف زرابي بوجعد','s3c_p'=>'قطعٌ فريدة متوفّرة على منصة تويزا.','s3c_btn'=>'عرض المنتجات','s3c_url'=>'',
    's4_kicker'=>'الأثر الترابي','s4_h2'=>'الصون، النقل، خلق القيمة',
    'imp'=>[['الصون','صون تراثٍ نسيجيٍّ فريد.'],['النقل','نقل المهارات إلى الأجيال الجديدة.'],['خلق القيمة','تنمية فرصٍ اقتصادية مستدامة للحرفيات.']],
    's5_kicker'=>'تشكيلات','s5_h2'=>'المنتجات',
    'g'=>['زربية بوجعد تقليدية','زربية بوجعد معاصرة','قطعٌ فريدة','تشكيلات مميّزة'],
    'cta_line'=>'تراثٌ نسيجيٌّ فريد، يُصنع باليد في قلب بجعد.','cta_btn'=>'اكتشف المهارة'
  ],
  'khemisset'=>[
    'loc'=>'بلاد زمّور · المغرب','eyebrow'=>'منطقة','title'=>'الخميسات',
    'sub'=>'أرض زربية زمّور',
    'desc'=>'في قلب بلاد زمّور، مهارةٌ عريقة تتوارثها الأجيال.',
    'scroll'=>'اكتشف',
    's1_kicker'=>'تاريخ المنطقة','s1_h2'=>'إرثٌ أمازيغيٌّ حيّ',
    's1_p1'=>'الخميسات إحدى المناطق التاريخية لبلاد زمّور، تقع بين الرباط ومكناس. منذ قرون، تشكّل هذه الجهة فضاءً للقاء بين القبائل الأمازيغية والأنشطة الفلاحية والمبادلات التجارية التي صاغت هويتها.',
    's1_p2'=>'تطوّرت المنطقة حول الفلاحة وتربية الماشية والصناعة التقليدية، وهي أنشطة شكّلت طويلاً قلب اقتصادها. ومن بين المهارات المتوارثة جيلاً عن جيل، يحتل شغل الصوف مكانةً مركزية في حياة العائلات والمجتمعات القروية.',
    's1_p3'=>'وما تزال الخميسات إلى اليوم معروفةً بتراثها الحرفي الغني، خاصةً عبر زربية زمّور، رمزِ الهوية الثقافية للمنطقة. تواصل النساء الحرفيات إحياء تقنيات النسج العريقة التي تروي تاريخ بلاد زمّور وتقاليدها ورموزها.',
    's1_cap'=>'شغل الصوف، الحركة المؤسِّسة لمجتمعات بلاد زمّور.',
    's2_kicker'=>'مهارات','s2_h2'=>'حِرَف المنطقة',
    's2_lead'=>'ثماني مهارات تُحيي الخميسات، من الصوف إلى الطين.',
    'f'=>['نسج الصوف','زربية زمّور','التطريز التقليدي','الخياطة الحرفية','صناعة الخشب','الفخار','صناعة الخوص','منتجات الأرض'],
    'f_tag'=>'مواكَب من تويزا',
    's3_kicker'=>'الحرفة التي تواكبها تويزا','s3_h2'=>'زربية زمّور','s3_badge'=>'حرفة مواكَبة',
    's3_p1'=>'من بين مختلف الحرف التقليدية بالمنطقة، تواكب تويزا تطوير زربية زمّور، وهي مهارةٌ رمزية ضاربة في تاريخ الخميسات.',
    's3_p2'=>'تُنسج زربية زمّور يدويًا من صوفٍ محلي، وهي تعبيرٌ عن تراثٍ حيّ تتوارثه حرفيات المنطقة.',
    's3_p3'=>'من خلال هذه الحرفة، تساهم تويزا في صون هذه المهارة العريقة، ودعم الحرفيات، وتعزيز الجاذبية الاقتصادية والثقافية للمنطقة.',
    's3_quote'=>'كل قطعةٍ تحمل الزخارف والألوان والرموز التي تروي الهوية الثقافية للمنطقة.',
    's3b_h2'=>'مراحل صناعة زربية زمّور','st'=>$STEPSAR,
    's3c_h2'=>'اكتشف زرابي زمّور','s3c_p'=>'قطعٌ فريدة متوفّرة على منصة تويزا.','s3c_btn'=>'عرض المنتجات','s3c_url'=>'',
    's4_kicker'=>'الأثر الترابي','s4_h2'=>'الصون، التثمين، التنمية',
    'imp'=>[['الصون','صون تقنيات النسج التقليدية.'],['التثمين','التعريف بالتراث الحرفي المحلي وتثمينه.'],['التنمية','خلق فرصٍ اقتصادية مستدامة للحرفيات.']],
    's5_kicker'=>'تشكيلات','s5_h2'=>'المنتجات',
    'g'=>['زربية زمّور تقليدية','زربية زمّور معاصرة','قطعٌ استثنائية','تشكيلات حرفية'],
    'cta_line'=>'تراثٌ حيّ، يُصنع باليد في قلب بلاد زمّور.','cta_btn'=>'اكتشف المهارة'
  ]
]
]}
{assign var=T value=$ALL[$lang][$terr]}

{* ---- image URLs: theme defaults, overridden by BO content (twizacontent) ---- *}
{assign var=heroImg value="`$img``$C.hero`"}
{assign var=figImg value="`$img``$C.fig`"}
{assign var=featImg value="`$img``$C.feat`"}
{assign var=galImg value=[]}
{foreach $C.gal as $gg}{append var=galImg value="`$img``$gg`"}{/foreach}
{assign var=stepImg value=[]}
{foreach $C.steps as $ss}{append var=stepImg value="`$img``$ss`"}{/foreach}
{assign var=bannerImg value="`$img``$C.banner`"}
{if isset($C.arth)}{assign var=arthImg value="`$img``$C.arth`"}{else}{assign var=arthImg value="`$img``$C.fig`"}{/if}
{assign var=fcImg value=[]}
{if isset($C.fc)}{foreach $C.fc as $ff}{append var=fcImg value="`$img``$ff`"}{/foreach}{/if}
{assign var=filImg value=[]}
{if isset($C.fil)}{foreach $C.fil as $fl}{append var=filImg value="`$img``$fl`"}{/foreach}{/if}

{* ---- swap in Back-Office content when the module provides it (id 11/12) ---- *}
{if isset($twiza_content.territoire) && $twiza_content.territoire}
  {assign var=T value=$twiza_content.territoire}
  {assign var=heroImg value=$T.hero_img}
  {assign var=figImg value=$T.fig_img}
  {assign var=featImg value=$T.feat_img}
  {assign var=galImg value=$T.gal_img}
  {assign var=stepImg value=$T.step_img}
  {assign var=bannerImg value=$T.banner_img}
  {if isset($T.arth_img)}{assign var=arthImg value=$T.arth_img}{/if}
  {if isset($T.fc_img)}{assign var=fcImg value=$T.fc_img}{/if}
  {if isset($T.fil_img)}{assign var=filImg value=$T.fil_img}{/if}
{/if}

{* ---- Collections/filières link → Art du Textile marketplace category (134); fallback #selection if $link missing ---- *}
{if isset($link)}
  {assign var=collLink value=$link->getCategoryLink(134)}
{else}
  {assign var=collLink value="`$urls.pages.index`#selection"}
{/if}

<section id="content" class="page-cms page-cms-{$cms.id} twiza-home twiza-territory terr--{$terr}"{if $isRTL} dir="rtl"{/if}>

  {* running section counter (numbered heads self-number → inserting a section renumbers the rest) *}
  {assign var=snum value=0}

  {* ============================ 1 · HERO ============================ *}
  <section class="tp-hero" id="top">
    <img class="tp-hero__img" src="{$heroImg}" alt="{$T.title}" loading="eager">
    <div class="tp-hero__top">
      <span class="tp-hero__loc">{$T.loc}</span>
      <span class="rule"></span>
    </div>
    <div class="tp-hero__inner">
      <span class="tp-hero__eyebrow">{$T.eyebrow}</span>
      <h1>{$T.title}</h1>
      <p class="tp-hero__sub">{$T.sub}</p>
      <p class="tp-hero__desc">{$T.desc}</p>
      <a class="tp-scroll" href="#histoire"><span class="ln"></span><span>{$T.scroll}</span></a>
    </div>
  </section>

  {* ============================ 2 · HISTOIRE ============================ *}
  {assign var=snum value=$snum+1}
  <section class="section tp-history" id="histoire">
    <div class="wrap">
      <div class="tp-head reveal-up"><span class="tp-num">{if $snum<10}0{/if}{$snum}</span><span class="tp-kicker">{$T.s1_kicker}</span></div>
      <h2 class="tp-h2 reveal-up">{$T.s1_h2}</h2>
      <div class="tp-history__grid">
        <div class="tp-prose reveal-up">
          <p>{$T.s1_p1}</p>
          <p>{$T.s1_p2}</p>
          <p>{$T.s1_p3}</p>
        </div>
        <figure class="tp-figure reveal-up">
          <div class="tp-figure__media"><img src="{$figImg}" alt="{$T.s1_h2}" loading="lazy"></div>
          <figcaption class="tp-figure__cap">{$T.s1_cap}</figcaption>
        </figure>
      </div>
    </div>
  </section>

  {* =============== 2b · HISTOIRE DE L'ARTISANAT (Bejaâd only) =============== *}
  {if $terr == 'bejaad' && isset($T.sa_h2) && $T.sa_h2 != ''}
  {assign var=snum value=$snum+1}
  <section class="section tp-arthist" id="artisanat">
    <div class="wrap">
      <div class="tp-head reveal-up"><span class="tp-num">{if $snum<10}0{/if}{$snum}</span><span class="tp-kicker">{$T.sa_kicker}</span></div>
      <h2 class="tp-h2 reveal-up">{$T.sa_h2}</h2>
      <div class="tp-arthist__grid">
        <div class="tp-arthist__prose reveal-up">
          {if isset($T.sa_p1) && $T.sa_p1 != ''}<p>{$T.sa_p1}</p>{/if}
          {if isset($T.sa_p2) && $T.sa_p2 != ''}<p>{$T.sa_p2}</p>{/if}
          {if isset($T.sa_p3) && $T.sa_p3 != ''}<p>{$T.sa_p3}</p>{/if}
        </div>
        <div class="tp-arthist__media reveal-up"><img src="{$arthImg}" alt="{$T.sa_h2}" loading="lazy"></div>
      </div>
    </div>
  </section>
  {/if}

  {* ============================ 3 · FILIÈRES ============================ *}
  {assign var=snum value=$snum+1}
  {if $terr == 'bejaad'}
  {* Bejaâd — photo-card grid + engagement banner (adapted from Filière-artisanal-bejaad-section) *}
  <section class="section tp-filieres tp-filieres--cards">
    <div class="wrap">
      <div class="tp-fil2head reveal-up">
        <div class="tp-head tp-head--center"><span class="tp-num">{if $snum<10}0{/if}{$snum}</span><span class="tp-kicker">{$T.s2_kicker}</span></div>
        <h2 class="tp-h2 tp-h2--center">{$T.s2_h2}</h2>
        <p class="tp-lead tp-lead--center">{$T.s2_lead}</p>
      </div>
      <div class="tp-fil2grid">
        {foreach $fcImg as $fsrc}
          {assign var=fi value=$fsrc@index}
          {if isset($T.fc[$fi]) && $T.fc[$fi].t != ''}
            {assign var=furl value=$T.fc[$fi].u}
            {if $furl == ''}{assign var=furl value=$collLink}{/if}
            <article class="tp-fil2c reveal-up">
              <div class="tp-fil2c__media">
                <img src="{$fsrc}" alt="{$T.fc[$fi].t}" loading="lazy">
              </div>
              <div class="tp-fil2c__body">
                <span class="tp-fil2c__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">{if isset($FIC2[$fi])}{$FIC2[$fi] nofilter}{/if}</svg></span>
                <h3>{$T.fc[$fi].t}</h3>
                <span class="tp-fil2c__rule" aria-hidden="true"></span>
                <p>{$T.fc[$fi].d}</p>
                {if isset($T.fc_link) && $T.fc_link != ''}<a class="tp-fil2c__link" href="{$furl}"><span>{$T.fc_link}</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"></path></svg></a>{/if}
              </div>
            </article>
          {/if}
        {/foreach}
      </div>

      {if (isset($T.fb_p1) && $T.fb_p1 != '') || (isset($T.fb_p2) && $T.fb_p2 != '')}
        {* This banner's button is about filières, plural — Bejaâd's reads
           « Découvrir toutes les filières » — so it falls back to Nos univers
           (CMS 13), which presents them one by one, and NOT to $collLink: that
           is category 134 alone, and « toutes les filières » pointing at a
           single one is the mismatch the CTA audit caught. A BO fb_url still
           wins, for a territory that wants its own destination. *}
        {assign var=filBtnUrl value=$T.fb_url}
        {if $filBtnUrl == ''}
          {if isset($link)}{assign var=filBtnUrl value=$link->getCMSLink(13)}{else}{assign var=filBtnUrl value=$collLink}{/if}
        {/if}
        <aside class="tp-fil2banner reveal-up">
          <span class="tp-fil2banner__deco" aria-hidden="true"></span>
          <span class="tp-fil2banner__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">{$HANDSIC nofilter}</svg></span>
          <div class="tp-fil2banner__txt">
            {if isset($T.fb_p1) && $T.fb_p1 != ''}<p>{$T.fb_p1}</p>{/if}
            {if isset($T.fb_p2) && $T.fb_p2 != ''}<p class="strong">{$T.fb_p2}</p>{/if}
          </div>
          {if isset($T.fb_btn) && $T.fb_btn != ''}<a class="tp-btn" href="{$filBtnUrl}"><span>{$T.fb_btn}</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"></path></svg></a>{/if}
        </aside>
      {/if}
    </div>
  </section>
  {else}
  <section class="section tp-filieres">
    <div class="wrap">
      <div class="tp-head reveal-up"><span class="tp-num">{if $snum<10}0{/if}{$snum}</span><span class="tp-kicker">{$T.s2_kicker}</span></div>
      <h2 class="tp-h2 reveal-up">{$T.s2_h2}</h2>
      <p class="tp-lead reveal-up">{$T.s2_lead}</p>
      <div class="tp-fgrid">
        {foreach $FICONS as $ic}
          {assign var=isAccent value=($ic@index == $C.accent)}
          {assign var=fi value=$ic@index}
          <article class="tp-fcard tp-fcard--photo reveal-up{if $isAccent} tp-fcard--accent{/if}">
            {if isset($filImg[$fi]) && $filImg[$fi] != ''}
              <div class="tp-fcard__photo"><img src="{$filImg[$fi]}" alt="{$T.f[$fi]}" loading="lazy"></div>
            {/if}
            <div class="tp-fcard__body">
              <span class="tp-fcard__idx">{if $ic@iteration < 10}0{/if}{$ic@iteration}</span>
              <div class="tp-fcard__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">{$ic nofilter}</svg></div>
              <h3>{$T.f[$fi]}</h3>
              {if $isAccent}<span class="tp-fcard__tag">{$T.f_tag}</span>{/if}
            </div>
          </article>
        {/foreach}
      </div>
    </div>
  </section>
  {/if}

  {* ============================ 4 · FILIÈRE ACCOMPAGNÉE ============================ *}
  {assign var=snum value=$snum+1}
  <section class="tp-feature">
    <div class="tp-feature__grid">
      <div class="tp-feature__media"><img src="{$featImg}" alt="{$T.s3_h2}" loading="lazy"></div>
      <div class="tp-feature__body">
        <div class="tp-head reveal-up"><span class="tp-num">{if $snum<10}0{/if}{$snum}</span><span class="tp-kicker">{$T.s3_kicker}</span></div>
        <h2 class="tp-feature__h2 reveal-up">{$T.s3_h2}</h2>
        <span class="tp-feature__badge reveal-up"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">{$BADGEIC nofilter}</svg><span>{$T.s3_badge}</span></span>
        <div class="tp-feature__p reveal-up">
          <p>{$T.s3_p1}</p>
          <p>{$T.s3_p2}</p>
          <p>{$T.s3_p3}</p>
        </div>
        <blockquote class="tp-feature__quote reveal-up">{$T.s3_quote}</blockquote>
      </div>
    </div>
  </section>

  {* =============== 4b · ÉTAPES DE CRÉATION + BANNIÈRE BOUTIQUE (Khémisset only) =============== *}
  {if $terr == 'khemisset'}
  <section class="section tp-craft">
    <div class="wrap">
      <div class="tp-craft__head reveal-up"><h2 class="tp-craft__h2">{$T.s3b_h2}</h2></div>
      <div class="tp-steps">
        {foreach $stepImg as $simg}
          {assign var=si value=$simg@index}
          {if isset($T.st[$si]) && $T.st[$si].t != ''}
            <article class="tp-step reveal-up">
              <div class="tp-step__media"><img src="{$simg}" alt="{$T.st[$si].t}" loading="lazy"><span class="tp-step__n">0{$si+1}</span></div>
              <h3 class="tp-step__t">{$T.st[$si].t}</h3>
              <p class="tp-step__d">{$T.st[$si].d}</p>
            </article>
          {/if}
        {/foreach}
      </div>

      {assign var=shopUrl value=$T.s3c_url}
      {if $shopUrl == ''}
        {if isset($link)}{assign var=shopUrl value=$link->getCategoryLink(134)}{else}{assign var=shopUrl value=$urls.pages.index}{/if}
      {/if}
      <aside class="tp-shopcta reveal-up">
        <div class="tp-shopcta__media"><img src="{$bannerImg}" alt="{$T.s3c_h2}" loading="lazy"></div>
        <div class="tp-shopcta__body">
          <h3 class="tp-shopcta__h3">{$T.s3c_h2}</h3>
          <p class="tp-shopcta__p">{$T.s3c_p}</p>
          <a class="tp-btn" href="{$shopUrl}"><span>{$T.s3c_btn}</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"></path></svg></a>
        </div>
      </aside>
    </div>
  </section>
  {/if}

  {* ============================ GALERIE + CTA ============================ *}
  {assign var=snum value=$snum+1}
  <section class="section tp-gallery">
    <div class="wrap">
      <div class="tp-head reveal-up"><span class="tp-num">{if $snum<10}0{/if}{$snum}</span><span class="tp-kicker">{$T.s5_kicker}</span></div>
      <h2 class="tp-h2 reveal-up">{$T.s5_h2}</h2>
      <div class="tp-ggrid">
        {foreach $galImg as $gsrc}
          <a class="tp-gcard {$GALCLS[$gsrc@index]} reveal-up" href="{$collLink}">
            <img src="{$gsrc}" alt="{$T.g[$gsrc@index]}" loading="lazy">
            <div class="tp-gcard__body"><span class="tp-gcard__title">{$T.g[$gsrc@index]}</span></div>
          </a>
        {/foreach}
      </div>
      <div class="tp-cta reveal-up">
        <p>{$T.cta_line}</p>
        <a class="tp-btn" href="{$collLink}"><span>{$T.cta_btn}</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"></path></svg></a>
      </div>
    </div>
  </section>

</section>
