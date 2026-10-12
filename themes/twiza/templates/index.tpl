{**
 * TWIZA Clair — Homepage (bilingual FR/AR)
 * All visible copy lives in the $T dictionary (keyed by active language) so the
 * same markup renders on /fr/ and /ar/. RTL handled globally via body.lang-rtl.
 * Images via {$urls.child_theme_assets}img/twiza/.
 *}
{extends file='page.tpl'}

{block name='page_content_container'}
{if isset($urls.child_theme_assets)}
  {assign var=img value="`$urls.child_theme_assets`img/twiza/"}
{else}
  {assign var=img value="`$urls.theme_assets`img/twiza/"}
{/if}
{assign var=isRTL value=($language.iso_code == 'ar')}
{* « 25+ » in French, « +25 » in Arabic — the sign leads the figure there, the
   same rule twizacontent applies to the Territoires page's shared numbers. *}
{if $isRTL}{assign var=nPre value='+'}{assign var=nSuf value=''}
{else}{assign var=nPre value=''}{assign var=nSuf value='+'}{/if}

{if $isRTL}
  {assign var=T value=[
    'hero_eyebrow'=>'تجارة تضامنية مغربية',
    'hero_h1'=>'الصناعة التقليدية المغربية التي تخلق قيمةً أكبر <em>للمناطق</em>.',
    'hero_sub'=>'تكشف «تويزا» غنى المناطق عبر تثمين المهارات الحِرفية، ومواكبة الحِرفيين والحِرفيات، وخلق مزيدٍ من الفرص الاقتصادية بفضل نموذجٍ مبتكر للتسويق والبيع التضامني.',
    'hero_cta1'=>'اكتشف نموذجنا', 'hero_cta2'=>'استكشف منتجاتنا',
    'hero_cta_shop'=>'تسوّق الآن',
    're_t1'=>'الدفع عند الاستلام', 're_d1'=>'تؤدّي الثمن عند وصول طلبك.',
    're_t2'=>'التوصيل إلى كل المغرب', 're_d2'=>'شحن سريع ومتابَع.',
    're_t3'=>'صناعة يدوية أصيلة', 're_d3'=>'قطع موقّعة من شركائنا.',
    'shop_eyebrow'=>'تسوّق حسب الصنف', 'shop_h2'=>'اختر عالمك',
    'shop_card_btn'=>'اكتشف', 'shop_link'=>'كل الأصناف',
    'trust1'=>'شريك', 'trust2'=>'حِرفي', 'trust3'=>'مناطق',
    'badge_t'=>'100% تضامني', 'badge_d'=>'كل عملية شراءٍ تدعم شريكًا بشكل مباشر.',
    'model_eyebrow'=>'نموذجنا', 'model_title'=>'شراؤك تضامني.<br>وطريقتنا في البيع كذلك.',
    'model_desc'=>'تحديد غنى المنطقة، ومواكبة الحِرفيين المنتِجين، وتثمين مهاراتهم، وربطهم بشكلٍ مستدام بالأسواق لتوليد أثرٍ اقتصادي شامل.',
    'model_link'=>'اعرف المزيد عن نموذجنا', 'model_cta_shop'=>'اكتشف إبداعاتنا',
    'hub_eyebrow'=>'من أجل المناطق', 'hub_h2'=>'لِمنطقتكم حكاية. ونساعدها على خلق قيمةٍ أكبر.',
    'hub_nodes'=>[
      ['t'=>'الحِرفيون','d'=>'مهاراتٌ حيّة'],
      ['t'=>'المنتجات','d'=>'إبداعاتٌ تحمل روح المنطقة'],
      ['t'=>'وحدات الإنتاج','d'=>'نساءٌ ورجالٌ ملتزمون'],
      ['t'=>'المتجر الرقمي','d'=>'واجهةٌ رقمية وأسواقٌ مفتوحة'],
      ['t'=>'المنطقة','d'=>'هويةٌ وتراث'],
      ['t'=>'الزبناء','d'=>'مشترون واعون وملتزمون']
    ],
    'hub_b1'=>'مزيدٌ من الظهور', 'hub_b2'=>'مزيدٌ من المداخيل', 'hub_b3'=>'أثرٌ أكبر للمنطقة',
    'hub_p1'=>'لديكم حِرفيون ووحدات إنتاج ومهاراتٌ فريدة ومنتجاتٌ تحمل هوية منطقتكم. ما ينقص أحيانًا ليس الإمكانات.',
    'hub_p2'=>'بل نموذجٌ قادرٌ على الكشف عن هذه الثروات وتثمينها وربطها بشكلٍ مستدام بالأسواق.',
    'hub_p3'=>'«تويزا» صُمِّمت لهذا الغرض.',
    'hub_cta'=>'اكتشف كيف يمكننا مساعدتكم على إبراز منطقتكم',
    'hub_note'=>'الكنوز ليست دائمًا مخفية… أحيانًا تنتظر فقط من يكشفها.',
    'vs_pill'=>'البيع التضامني', 'vs_h2'=>'البيع التضامني هو طريقتنا في البيع بشكلٍ مختلف.',
    'vs_p1'=>'في «تويزا»، تُوزَّع الطلبات بالتناوب لمنح الفرصة لجميع الحِرفيين، خاصةً الأكثر حاجةً إليها.',
    'vs_p2'=>'وهكذا، تساهم كل عملية بيعٍ في نموّ مزيدٍ من الحِرفيين ووحدات الإنتاج والمناطق.',
    'vs_cta'=>'اكتشف الإبداعات وادعم منطقةً بأكملها', 'vs_url'=>'',
    'vs_note'=>'هنا، كل طلبٍ هو مصافحةٌ بين زبونٍ وحِرفيٍّ ومنطقة.',
    'vs_info_h'=>'كيف يعمل البيع التضامني في «تويزا»؟', 'vs_sales_lbl'=>'عملية بيع',
    'vs_imp_h'=>'لشرائك أثر.', 'vs_imp_p'=>'فهو يدعم الحِرفيين ووحدات الإنتاج، ويساهم في توزيعٍ أكثر إنصافًا للفرص الاقتصادية.',
    'steps'=>[
      ['t'=>'المنطقة','s'=>'الكشف عن الإمكانات','d'=>'نكشف الإمكانات الاقتصادية للمناطق عبر شُعَبها الحِرفية الأكثر رمزية.'],
      ['t'=>'المواكبة','s'=>'تعزيز الفاعلين','d'=>'نواكب الحِرفيين ووحدات الإنتاج لتعزيز كفاءاتهم وتطوير أنشطتهم.'],
      ['t'=>'التثمين','s'=>'خلق القيمة','d'=>'نثمّن المهارات عبر التصميم والسرد وهوية علامةٍ قوية.'],
      ['t'=>'التوسيم','s'=>'بناء الثقة','d'=>'نعزّز الثقة عبر معايير الجودة والأصالة والتتبّع.'],
      ['t'=>'التطوير','s'=>'فتح الأسواق','d'=>'نربط الحِرفيين بالأسواق عبر شبكة تسويقٍ ماديّة-رقمية.'],
      ['t'=>'البيع التضامني','s'=>'تقاسم الفرص','d'=>'نوزّع الطلبات بشكلٍ أكثر إنصافًا لخلق مزيدٍ من الفرص للحِرفيين ووحدات الإنتاج.']
    ],
    'vsflow'=>[ ['t'=>'استلام الطلب'],['t'=>'تحليل مستوى نشاط البائعين'],['t'=>'توزيعٌ عادلٌ وتناوبي'],['t'=>'مزيدٌ من الفرص للجميع'] ],
    'vsart'=>[ ['n'=>'حِرفي أ','c'=>'120','s'=>'أولوية أقل'],['n'=>'حِرفي ب','c'=>'12','s'=>'أولوية ممنوحة'],['n'=>'حِرفي ج','c'=>'45','s'=>'أولوية متوسطة'] ],
    'uni_eyebrow'=>'استكشف حسب الصنف', 'uni_h2'=>'حِرفٌ فنية، ونفس مستوى الإتقان',
    'uni1_kick'=>'فن النسيج', 'uni1_title'=>'الزربية الزمّورية', 'uni1_sub'=>'زرابي معقودة يدويًا من الصوف المندوف، بزخارف عريقة من هضاب الخميسات.',
    'uni2_kick'=>'فن المعادن', 'uni2_title'=>'منتجات نحاسية', 'uni2_sub'=>'أباريق وصواني ومصابيح مطروقة ومحفورة يدويًا على يد معلّمي النحاس.',
    'uni_link'=>'استكشف الصنف',
    'sel_eyebrow'=>'مختارات تويزا', 'sel_h2'=>'قطعٌ موقّعة من شركائنا', 'sel_link'=>'عرض كل المنتجات', 'sel_cta'=>'عرض كل المنتجات',
    'sel_all'=>'شاهد كل العالَم', 'sel_by'=>'',
    'sel_prev'=>'المنتجات السابقة', 'sel_next'=>'المنتجات التالية', 'sel_rail'=>'قائمة المنتجات، قابلة للتمرير أفقيًا',
    'ban1_t'=>'تشكيلة موقّعة', 'ban1_d'=>'قطعٌ أصيلة مختارة بعناية.', 'ban1_cta'=>'اكتشف التشكيلة', 'ban1_url'=>'',
    'ban2_t'=>'الأكثر مبيعاً', 'ban2_d'=>'ما يفضّله زبناؤنا.', 'ban2_cta'=>'شاهد الأكثر مبيعاً', 'ban2_url'=>'',
    'ban3_t'=>'وصل حديثاً', 'ban3_d'=>'آخر إبداعات حِرفيينا.', 'ban3_cta'=>'اكتشف الجديد', 'ban3_url'=>'',
    'promo_eyebrow'=>'عروض', 'promo_h2'=>'تخفيضات هذا الأسبوع', 'promo_link'=>'كل العروض', 'promo_cta'=>'شاهد كل العروض',
    'best_eyebrow'=>'الأكثر مبيعاً', 'best_h2'=>'القطع التي يفضّلها زبناؤنا', 'best_link'=>'كل الأكثر مبيعاً', 'best_cta'=>'شاهد الأكثر مبيعاً',
    'new_eyebrow'=>'وصل حديثاً', 'new_h2'=>'آخر إبداعات حِرفيينا', 'new_link'=>'كل الجديد', 'new_cta'=>'اكتشف الجديد',
    'story_eyebrow'=>'مهارة حيّة', 'story_h2'=>'وراء كل إبداع، مهارةٌ حيّة.',
    'story_p'=>'نساءٌ ورجالٌ يحافظون على مهاراتٍ فريدة عبر جهات المغرب. رسالتنا تحويل هذه المهارات إلى فرصٍ مستدامة عبر المواكبة والهيكلة والولوج إلى السوق.',
    'story_quote'=>'ما تُتقنه يداي صار له اليوم قيمةٌ حقيقية.',
    'story_by'=>'خديجة وحِرفيات الخميسات', 'story_role'=>'وحدة النسيج', 'story_cta'=>'اكتشف رسالتنا',
    'makers_eyebrow'=>'تسوّق حسب الصانع', 'makers_h2'=>'شركاء وحِرفيون وراء كل قطعة', 'makers_link'=>'كل الشركاء', 'makers_cta'=>'تصفّح كل الشركاء',
    'coops_eyebrow'=>'الشركاء', 'coops_h2'=>'الشركاء الذين يمنحون الحياة لمنتجات «تويزا»', 'coops_link'=>'كل الشركاء',
    'coops'=>[
      ['name'=>'تعاونية تيفاوين','terr'=>'الخميسات','spec'=>'الزربية الزمّورية','txt'=>'خمس عشرة نسّاجة يُحيين النسج التقليدي لصوف هضاب زمّور.','img'=>'market-woman.jpg'],
      ['name'=>'تعاونية النور','terr'=>'بجعد','spec'=>'نحاس محفور','txt'=>'معلّمو النحاس يصوغون الصواني والأباريق بالمطرقة والإزميل.','img'=>'market-man.jpg'],
      ['name'=>'تعاونية الصفّارين','terr'=>'فاس','spec'=>'صناعة النحاس','txt'=>'ورشة تاريخية بالمدينة العتيقة، حارسة لصنعة النحاس الفاسي.','img'=>'portrait-man.jpg']
    ],
    'coops_cta'=>'اكتشف كل الشركاء',
    'terr_eyebrow'=>'استكشف حسب المنطقة', 'terr_h2'=>'كل منتجٍ يحكي جهة', 'terr_region'=>'منطقة',
    'terr1_name'=>'الخميسات', 'terr1_sub'=>'الزربية الزمّورية — نسيج الصوف',
    'terr2_name'=>'بجعد', 'terr2_sub'=>'صناعة النحاس المطروق',
    'terr_soon'=>'مناطق أخرى قريبًا', 'terr_cta'=>'استكشف كل المناطق', 'terr_cta_shop'=>'تسوّق منتجات المناطق',
    'why_eyebrow'=>'لماذا تختار «تويزا»', 'why_h2'=>'تجارةٌ تفي بوعودها',
    'values'=>[
      ['t'=>'شركاء مُواكَبون','d'=>'متابعة ميدانية مستمرة: هيكلة، وتكوين، ومطابقة للمعايير.'],
      ['t'=>'جودة مراقَبة','d'=>'تُفحَص كل قطعة وتُوسَم قبل عرضها للبيع.'],
      ['t'=>'منتجات قابلة للتتبّع','d'=>'المصدر والحِرفي والمنطقة موثّقون لكل طلب.'],
      ['t'=>'توزيع عادل','d'=>'حصة عادلة تُمنح للحِرفيين، دون وسطاء غامضين.']
    ],
    'impact_p'=>'خلف الأرقام، ورشاتٌ تشتغل ومداخيلُ تبقى في البلد.',
    'impact_l1'=>'شركاء مُواكَبون', 'impact_l2'=>'حِرفيون مشاركون', 'impact_l3'=>'مناطق ممثَّلة', 'impact_l4'=>'منتجات مُثمَّنة',
    'final_h2'=>'تسوّق بشكلٍ مختلف. ثمّن بشكلٍ مستدام.',
    'final_p'=>'باختيارك «تويزا»، تدعم نموذجًا يواكب الشركاء، ويثمّن المهارات، ويخلق مزيدًا من الفرص للمناطق.',
    'final_cta'=>'استكشف منتجاتنا'
  ]}
{else}
  {assign var=T value=[
    'hero_eyebrow'=>'Commerce solidaire marocain',
    'hero_h1'=>"L'artisanat marocain qui crée plus de valeur pour les <em>territoires</em>.",
    'hero_sub'=>"TWIZA révèle les richesses des territoires en valorisant les savoir-faire artisanaux, en accompagnant les artisans et artisanes et en créant davantage d'opportunités économiques grâce à un modèle innovant de commercialisation et de vente solidaire.",
    'hero_cta1'=>'Découvrir notre modèle', 'hero_cta2'=>'Explorer nos produits',
    'hero_cta_shop'=>'Acheter maintenant',
    're_t1'=>'Paiement à la livraison', 're_d1'=>'Vous payez à réception de votre commande.',
    're_t2'=>'Livraison partout au Maroc', 're_d2'=>'Expédition rapide et suivie.',
    're_t3'=>'Artisanat authentique', 're_d3'=>'Des pièces signées par nos partenaires.',
    'shop_eyebrow'=>'Acheter par univers', 'shop_h2'=>'Choisissez votre univers',
    'shop_card_btn'=>'Découvrir', 'shop_link'=>'Tous les univers',
    'trust1'=>'partenaires', 'trust2'=>'artisans', 'trust3'=>'territoires',
    'badge_t'=>'100% solidaire', 'badge_d'=>'Chaque achat soutient directement un partenaire.',
    'model_eyebrow'=>'Notre modèle', 'model_title'=>"Votre achat est solidaire.<br>Notre façon de vendre l'est aussi.",
    'model_desc'=>"Identifier les richesses d'un territoire, accompagner les artisans producteurs, valoriser leurs savoir-faire et les connecter durablement aux marchés pour générer un impact économique inclusif.",
    'model_link'=>'En savoir plus sur notre modèle', 'model_cta_shop'=>'Découvrir nos créations',
    'hub_eyebrow'=>'Pour les territoires', 'hub_h2'=>"Votre territoire a une histoire. Nous l'aidons à créer plus de valeur.",
    'hub_nodes'=>[
      ['t'=>'Artisans','d'=>'Des savoir-faire vivants'],
      ['t'=>'Produits','d'=>"Des créations qui portent l'âme du territoire"],
      ['t'=>'Unités de production','d'=>'Des femmes et des hommes engagés'],
      ['t'=>'Marketplace','d'=>'Une vitrine digitale et des marchés ouverts'],
      ['t'=>'Territoire','d'=>'Une identité, un patrimoine'],
      ['t'=>'Clients','d'=>'Des acheteurs sensibles et engagés']
    ],
    'hub_b1'=>'Plus de visibilité', 'hub_b2'=>'Plus de revenus', 'hub_b3'=>"Plus d'impact pour le territoire",
    'hub_p1'=>"Vous avez des artisans, des unités de production, des savoir-faire uniques et des produits qui portent l'identité de votre région. Ce qui manque parfois, ce n'est pas le potentiel.",
    'hub_p2'=>"C'est un modèle capable de révéler ces richesses, de les valoriser et de les connecter durablement aux marchés.",
    'hub_p3'=>'TWIZA est conçu pour cela.',
    'hub_cta'=>'Découvrez comment nous pouvons vous aider à faire rayonner votre territoire',
    'hub_note'=>"Les trésors ne sont pas toujours cachés… parfois, ils attendent simplement d'être révélés.",
    'vs_pill'=>'Vente solidaire', 'vs_h2'=>"La vente solidaire, c'est notre façon de vendre autrement.",
    'vs_p1'=>"Chez TWIZA, les commandes sont réparties de manière tournante pour donner leur chance à tous les artisans, surtout ceux qui en ont le plus besoin.",
    'vs_p2'=>"Ainsi, chaque vente contribue à faire grandir plus d'artisans, plus d'unités de production et plus de territoires.",
    'vs_cta'=>'Découvrez les créations et soutenez tout un territoire', 'vs_url'=>'',
    'vs_note'=>"Ici, chaque commande est une poignée de main entre un client, un artisan et un territoire.",
    'vs_info_h'=>'Comment fonctionne la vente solidaire TWIZA ?', 'vs_sales_lbl'=>'ventes réalisées',
    'vs_imp_h'=>'Votre achat a un impact.', 'vs_imp_p'=>"Il soutient les artisans et unités de production, et contribue à une répartition plus juste des opportunités économiques.",
    'steps'=>[
      ['t'=>'Territoire','s'=>'Révéler le potentiel','d'=>'Nous révélons le potentiel économique des territoires à travers leurs filières artisanales les plus emblématiques.'],
      ['t'=>'Accompagnement','s'=>'Renforcer les acteurs','d'=>'Nous accompagnons les artisans et les unités de production pour renforcer leurs compétences et développer leurs activités.'],
      ['t'=>'Valorisation','s'=>'Créer de la valeur','d'=>'Nous valorisons les savoir-faire grâce au design, au storytelling et à une identité de marque forte.'],
      ['t'=>'Labellisation','s'=>'Inspirer confiance','d'=>"Nous renforçons la confiance grâce à des standards de qualité, d'authenticité et de traçabilité."],
      ['t'=>'Développement','s'=>'Ouvrir les marchés','d'=>'Nous connectons les artisans aux marchés grâce à un réseau de commercialisation phygital.'],
      ['t'=>'Vente solidaire','s'=>'Partager les opportunités','d'=>"Nous répartissons les commandes de manière plus équitable afin de créer davantage d'opportunités pour les artisans et les unités de production."]
    ],
    'vsflow'=>[ ['t'=>'Commande reçue'],['t'=>"Analyse du niveau d'activité des vendeurs"],['t'=>'Répartition équitable et tournante'],['t'=>"Plus d'opportunités pour tous"] ],
    'vsart'=>[ ['n'=>'Artisan A','c'=>'120','s'=>'Moins prioritaire'],['n'=>'Artisan B','c'=>'12','s'=>'Priorité donnée'],['n'=>'Artisan C','c'=>'45','s'=>'Priorité moyenne'] ],
    'uni_eyebrow'=>'Explorer par univers', 'uni_h2'=>"Des métiers d'art, une même exigence",
    'uni1_kick'=>'Art Textile', 'uni1_title'=>'Zarbia Zemmouria', 'uni1_sub'=>'Tapis noués main en laine cardée, motifs ancestraux des plateaux de Khémisset.',
    'uni2_kick'=>'Art du Métal', 'uni2_title'=>'Produits en cuivre', 'uni2_sub'=>'Théières, plateaux et lampes martelés et gravés à la main par les maâlems du cuivre.',
    'uni_link'=>"Explorer l'univers",
    'sel_eyebrow'=>'Sélection TWIZA', 'sel_h2'=>'Pièces signées par nos partenaires', 'sel_link'=>'Voir tous les produits', 'sel_cta'=>'Voir tous les produits',
    'sel_all'=>"Voir tout l'univers", 'sel_by'=>'Par',
    'sel_prev'=>'Produits précédents', 'sel_next'=>'Produits suivants', 'sel_rail'=>'Liste de produits, défilement horizontal',
    'ban1_t'=>'Collection Signature', 'ban1_d'=>'Des créations authentiques sélectionnées avec soin.', 'ban1_cta'=>'Découvrir la collection', 'ban1_url'=>'',
    'ban2_t'=>'Meilleures ventes', 'ban2_d'=>'Les pièces préférées de notre communauté.', 'ban2_cta'=>'Voir les best-sellers', 'ban2_url'=>'',
    'ban3_t'=>'Nouveautés', 'ban3_d'=>'Les dernières créations de nos artisans.', 'ban3_cta'=>'Voir les nouveautés', 'ban3_url'=>'',
    'promo_eyebrow'=>'Offres', 'promo_h2'=>'Les promotions du moment', 'promo_link'=>'Toutes les offres', 'promo_cta'=>'Voir toutes les offres',
    'best_eyebrow'=>'Meilleures ventes', 'best_h2'=>'Les pièces préférées de nos clients', 'best_link'=>'Tout le classement', 'best_cta'=>'Voir les meilleures ventes',
    'new_eyebrow'=>'Nouveautés', 'new_h2'=>'Les dernières créations de nos artisans', 'new_link'=>'Toutes les nouveautés', 'new_cta'=>'Découvrir les nouveautés',
    'story_eyebrow'=>'Savoir-faire vivant', 'story_h2'=>'Derrière chaque création, un savoir-faire vivant.',
    'story_p'=>"Des femmes et des hommes perpétuent des savoir-faire uniques à travers les régions du Maroc. Notre mission est de transformer ces savoir-faire en opportunités durables grâce à l'accompagnement, la structuration et l'accès au marché.",
    'story_quote'=>"Ce que mes mains savent faire a aujourd'hui une vraie valeur.",
    'story_by'=>'Khadija & les artisanes de Khémisset', 'story_role'=>'Unité de tissage', 'story_cta'=>'Découvrir notre mission',
    'makers_eyebrow'=>'Acheter par partenaire & artisans', 'makers_h2'=>'Les mains derrière chaque pièce', 'makers_link'=>'Tous les partenaires', 'makers_cta'=>'Parcourir les partenaires',
    'coops_eyebrow'=>'Les partenaires', 'coops_h2'=>'Les partenaires qui donnent vie aux produits TWIZA', 'coops_link'=>'Tous les partenaires',
    'coops'=>[
      ['name'=>'Coopérative Tifawine','terr'=>'Khémisset','spec'=>'Zarbia Zemmouria','txt'=>'Quinze tisseuses perpétuant le nouage traditionnel de la laine des plateaux Zemmour.','img'=>'market-woman.jpg'],
      ['name'=>'Coopérative Annour','terr'=>'Bejaâd','spec'=>'Cuivre gravé','txt'=>'Maâlems du cuivre façonnant plateaux et théières au marteau et au ciselet.','img'=>'market-man.jpg'],
      ['name'=>'Coopérative Seffarine','terr'=>'Fès','spec'=>'Dinanderie','txt'=>'Un atelier historique de la médina, gardien du geste de la dinanderie fassie.','img'=>'portrait-man.jpg']
    ],
    'coops_cta'=>'Découvrir tous les partenaires',
    'terr_eyebrow'=>'Explorer par territoire', 'terr_h2'=>'Chaque produit raconte une région', 'terr_region'=>'Région',
    'terr1_name'=>'Khémisset', 'terr1_sub'=>'Zarbia Zemmouria — tissage de laine',
    'terr2_name'=>'Bejaâd', 'terr2_sub'=>'Artisanat du cuivre martelé',
    'terr_soon'=>"Bientôt d'autres territoires", 'terr_cta'=>'Explorer tous les territoires', 'terr_cta_shop'=>'Acheter les produits des territoires',
    'why_eyebrow'=>'Pourquoi choisir TWIZA', 'why_h2'=>'Un commerce qui tient ses promesses',
    'values'=>[
      ['t'=>'Partenaires accompagnés','d'=>'Un suivi de terrain continu : structuration, formation et mise aux normes.'],
      ['t'=>'Qualité contrôlée','d'=>'Chaque pièce est inspectée et labellisée avant sa mise en vente.'],
      ['t'=>'Produits traçables','d'=>'Origine, artisan et territoire documentés pour chaque commande.'],
      ['t'=>'Répartition équitable','d'=>'Une part juste reversée aux artisans, sans intermédiaires opaques.']
    ],
    'impact_p'=>'Derrière les chiffres, des ateliers qui tournent et des revenus qui restent au pays.',
    'impact_l1'=>'Partenaires accompagnés', 'impact_l2'=>'Artisans impliqués', 'impact_l3'=>'Territoires représentés', 'impact_l4'=>'Produits valorisés',
    'final_h2'=>'Acheter autrement. Valoriser durablement.',
    'final_p'=>"En choisissant TWIZA, vous soutenez un modèle qui accompagne les partenaires, valorise les savoir-faire et crée davantage d'opportunités pour les territoires.",
    'final_cta'=>'Explorer nos produits'
  ]}
{/if}

{* the diamond that marks an univers card, same glyph the Univers page uses *}
{assign var=DIA value='<path d="M12 3l4 9-4 9-4-9 4-9Z"/>'}

{* ---- image URLs: theme defaults, overridden by BO content (twizacontent) ---- *}
{assign var=heroImg1 value="`$img`hero-slide-1.jpg"}
{assign var=heroImg2 value="`$img`hero-slide-2.jpg"}
{assign var=heroImg3 value="`$img`hero-slide-3.jpg"}
{assign var=uniImg1 value="`$img`univers-zarbia.jpg"}
{assign var=uniImg2 value="`$img`univers-cuivre.jpg"}
{assign var=storyImg value="`$img`savoir-faire.webp"}
{assign var=storyAvImg value="`$img`portrait-man.jpg"}
{assign var=terrImg1 value="`$img`zarbia-wall.jpg"}
{assign var=terrImg2 value="`$img`teapot-cards.jpg"}
{assign var=hubImg value="`$img`notre-modele-ecosystem.jpg"}
{assign var=ban1Img value="`$img`zarbia-shop.jpg"}
{assign var=ban2Img value="`$img`teapot-tray.jpg"}
{assign var=ban3Img value="`$img`lantern-gold.jpg"}
{assign var=vsartImg value=["`$img`market-woman.jpg", "`$img`market-woman.jpg", "`$img`market-man.jpg"]}

{* ---- swap in Back-Office content when the module provides it (index controller) ---- *}
{* BO overlay (Twiza — Contenu ▸ Accueil). MERGE, never assign: a wholesale
   {assign var=T value=$twiza_content.home} blanks any key added to the dict
   above but not yet in the module's homeDefaults() — the failure that took out
   « Notre modèle », and the reason footer.tpl chose array_merge. Merging costs
   nothing: getHomeContent() already returns every key it knows, cleared fields
   included as empty strings, so staff can still empty a field. *}
{if isset($twiza_content.home) && $twiza_content.home}
  {assign var=T value=$T|array_merge:$twiza_content.home}
  {assign var=heroImg1 value=$T.hero1_img}
  {assign var=heroImg2 value=$T.hero2_img}
  {assign var=heroImg3 value=$T.hero3_img}
  {assign var=uniImg1 value=$T.uni1_img}
  {assign var=uniImg2 value=$T.uni2_img}
  {assign var=storyImg value=$T.story_img}
  {assign var=storyAvImg value=$T.story_av_img}
  {assign var=terrImg1 value=$T.terr1_img}
  {assign var=terrImg2 value=$T.terr2_img}
  {assign var=hubImg value=$T.hub_img}
  {assign var=ban1Img value=$T.ban1_img}
  {assign var=ban2Img value=$T.ban2_img}
  {assign var=ban3Img value=$T.ban3_img}
  {assign var=vsartImg value=[$T.vsart0_img, $T.vsart1_img, $T.vsart2_img]}
{/if}

{* Only the module can resolve the marketplace URL; keep the shop CTAs working
   when it is disabled. *}
{if empty($T.marketplace_url)}
  {assign var=T value=$T|array_merge:['marketplace_url' => $link->getCategoryLink($twiza_map.marketplace|default:2)]}
{/if}

{* fixed value-chain step icons (language-independent) — 1 territoire · 2 accompagnement · 3 valorisation · 4 labellisation · 5 développement · 6 vente solidaire *}
{assign var=STEPIC value=[
  '<circle cx="7" cy="7" r="2"></circle><path d="M3 20h18"></path><path d="M3 20l5-8 4 5 3-4 6 7"></path>',
  '<circle cx="9" cy="8" r="3"></circle><path d="M3.5 20c0-3 2.5-5 5.5-5s5.5 2 5.5 5"></path><circle cx="17.5" cy="9.5" r="2.2"></circle><path d="M16 15c2.5 0 4.5 1.8 4.5 4.5"></path>',
  '<path d="M8.5 4h7"></path><path d="M9.5 4c0 2-2.5 3.2-2.5 6.5a5 5 0 0 0 10 0C17 7.2 14.5 6 14.5 4"></path><path d="M7.5 20h9"></path><path d="M10 13.5V20M14 13.5V20"></path>',
  '<path d="M4 12.5 12.5 4H20v7.5L11.5 20 4 12.5Z"></path><circle cx="16" cy="8" r="1.3"></circle>',
  '<path d="M4 10h16"></path><path d="M4 10 5.5 5h13L20 10"></path><path d="M5 10v9h14v-9"></path><path d="M9 19v-4h6v4"></path>',
  '<path d="M12 8.4c-.9-1.9-3.6-1.7-3.6.5 0 1.5 2 2.9 3.6 4 1.6-1.1 3.6-2.5 3.6-4 0-2.2-2.7-2.4-3.6-.5Z"></path><path d="M2 14.2 5.5 12l3 2.3v4.2"></path><path d="M22 14.2 18.5 12l-3 2.3v4.2"></path><path d="M8.5 18.5h7"></path>'
]}
{* fixed « vente solidaire » flow icons (4): 1 commande · 2 analyse · 3 répartition · 4 opportunités *}
{assign var=VSFLOWIC value=[
  '<path d="M6 8h12l-1 11H7L6 8Z"></path><path d="M9 8V6.5a3 3 0 0 1 6 0V8"></path>',
  '<path d="M4 20V6"></path><path d="M4 20h16"></path><path d="M8 20v-5M12 20v-9M16 20v-3"></path>',
  '<path d="M20 12a8 8 0 1 1-2.3-5.6"></path><path d="M20 4v4h-4"></path>',
  '<circle cx="12" cy="8" r="3.4"></circle><path d="M5.5 20c0-3.6 2.9-6.2 6.5-6.2s6.5 2.6 6.5 6.2"></path>'
]}
{assign var=CROWNIC value='<path d="M4 18h16"></path><path d="M4 18 3 7l5 4 4-7 4 7 5-4-1 11"></path>'}
{assign var=HANDHEARTIC value='<path d="M15 8c-.7-1.5-2.9-1.3-2.9.4 0 1.2 1.6 2.3 2.9 3.1 1.3-.8 2.9-1.9 2.9-3.1 0-1.7-2.2-1.9-2.9-.4Z"></path><path d="M11 13.4 8.7 11.1a1.6 1.6 0 0 0-2.2 2.3l3.6 3.6a3 3 0 0 0 2.1.9H18a2 2 0 0 0 0-4h-4"></path>'}
{assign var=ARROWIC value='<path d="M5 12h13M13 6l6 6-6 6"></path>'}
{assign var=VALIC value=[
  '<circle cx="9" cy="8" r="3"></circle><path d="M3.5 20c0-3 2.5-5 5.5-5s5.5 2 5.5 5"></path><circle cx="17.5" cy="9.5" r="2.2"></circle><path d="M16 15c2.5 0 4.5 1.8 4.5 4.5"></path>',
  '<path d="M12 3l2.4 1.6 2.9-.2.9 2.7 2.4 1.6-1 2.7 1 2.7-2.4 1.6-.9 2.7-2.9-.2L12 21l-2.4-1.5-2.9.2-.9-2.7L2.5 14l1-2.7-1-2.7 2.4-1.6.9-2.7 2.9.2L12 3Z"></path><path d="m9 12 2 2 4-4"></path>',
  '<circle cx="6" cy="6" r="2.4"></circle><circle cx="18" cy="18" r="2.4"></circle><path d="M8 6h7a3 3 0 0 1 3 3v6"></path><path d="m13 4-2 2 2 2"></path>',
  '<path d="M12 4v16"></path><path d="M6 8h12"></path><path d="M6 8l-3 5a3 3 0 0 0 6 0L6 8Z"></path><path d="M18 8l-3 5a3 3 0 0 0 6 0l-3-5Z"></path><path d="M8 20h8"></path>'
]}

{* fixed ecosystem-hub node icons (6, language-independent) — order = hub_nodes order *}
{assign var=HUBIC value=[
  '<circle cx="9" cy="8" r="3"></circle><path d="M3.5 20c0-3 2.5-5 5.5-5s5.5 2 5.5 5"></path><circle cx="17.5" cy="9.5" r="2.2"></circle><path d="M16 15c2.5 0 4.5 1.8 4.5 4.5"></path>',
  '<path d="M8.5 8c-1.2 1.3-2 3.3-2 5.5A5.5 5.5 0 0 0 17.5 13.5c0-2.2-.8-4.2-2-5.5"></path><path d="M8 8h8"></path><path d="M9.5 8V5.5A1.5 1.5 0 0 1 11 4h2a1.5 1.5 0 0 1 1.5 1.5V8"></path><path d="M10 20h4"></path>',
  '<circle cx="12" cy="7" r="2.6"></circle><path d="M7.5 14.5c0-2.2 2-4 4.5-4s4.5 1.8 4.5 4"></path><circle cx="5" cy="10" r="2"></circle><circle cx="19" cy="10" r="2"></circle><path d="M2.5 17c0-1.8 1.3-3.2 3-3.4M18.5 13.6c1.7.2 3 1.6 3 3.4"></path>',
  '<path d="M6 8h12l-1 11H7L6 8Z"></path><path d="M9 8V6.5a3 3 0 0 1 6 0V8"></path>',
  '<path d="M12 21s6.5-5 6.5-10.5A6.5 6.5 0 0 0 5.5 10.5C5.5 16 12 21 12 21Z"></path><circle cx="12" cy="10" r="2.3"></circle>',
  '<circle cx="12" cy="8" r="3.4"></circle><path d="M5.5 20c0-3.6 2.9-6.2 6.5-6.2s6.5 2.6 6.5 6.2"></path>'
]}
{* fixed benefit-bar icons (3) — order = hub_b1, hub_b2, hub_b3 *}
{assign var=BENIC value=[
  '<path d="M12 20.5l-1.3-1.2C6 15 3.5 12.6 3.5 9.3 3.5 6.9 5.4 5 7.7 5c1.4 0 2.7.65 3.5 1.7L12 7.6l.8-.9C13.6 5.65 14.9 5 16.3 5 18.6 5 20.5 6.9 20.5 9.3c0 3.3-2.5 5.7-7.2 10L12 20.5Z"></path>',
  '<path d="M4 19V13"></path><path d="M9 19V9"></path><path d="M14 19v-4"></path><path d="M19 19V6"></path><path d="M3 21h18"></path>',
  '<circle cx="9" cy="8" r="3"></circle><path d="M3.5 20c0-3 2.5-5 5.5-5s5.5 2 5.5 5"></path><circle cx="17.5" cy="9.5" r="2.2"></circle><path d="M16 15c2.5 0 4.5 1.8 4.5 4.5"></path>'
]}
{assign var=hubL value=[0,2,4]}
{assign var=hubR value=[1,3,5]}

{* reassurance strip: fixed icons by position (paiement · livraison · authenticité),
   the copy beside each is BO-editable. An item is skipped if its title is empty. *}
{assign var=REASSURE value=[
  ['t' => 're_t1', 'd' => 're_d1', 'ic' => '<rect x="2.5" y="6" width="19" height="12" rx="2"></rect><circle cx="12" cy="12" r="2.6"></circle><path d="M6 10v4M18 10v4"></path>'],
  ['t' => 're_t2', 'd' => 're_d2', 'ic' => '<path d="M2.5 7.5h10v9h-10z"></path><path d="M12.5 11h4l3 3v2.5h-7z"></path><circle cx="6.5" cy="18" r="1.7"></circle><circle cx="16.5" cy="18" r="1.7"></circle>'],
  ['t' => 're_t3', 'd' => 're_d3', 'ic' => '<path d="M12 3l7 3v5.5c0 4.2-2.9 7.6-7 8.5-4.1-.9-7-4.3-7-8.5V6l7-3Z"></path><path d="m9 12 2 2 4-4"></path>']
]}

<section id="content" class="page-home twiza-home">

  {* ============================ 1 · HERO ============================ *}
  {* hero--full: the photo under the whole hero (owner, 2026-10-12). Set by
     twizacontent only once all three slides are landscape and ≥1920px wide —
     see TwizaContent::heroFullFrame(). Until then, the hero as it was. *}
  <section class="hero bg-cream{if !empty($T.hero_full)} hero--full{/if}">
    <div class="hero__grid">
      <div class="hero__text">
        <span class="eyebrow">{$T.hero_eyebrow}</span>
        <h1>{$T.hero_h1 nofilter}</h1>
        <p class="hero__sub">{$T.hero_sub}</p>
        {* The primary button sells: it goes to the marketplace, not down the page.
           « Découvrir notre modèle » keeps its place as the secondary. *}
        <div class="hero__cta">
          <a class="btn btn--solid" href="{$link->getCategoryLink($twiza_map.marketplace|default:2)}">{$T.hero_cta_shop}</a>
          <a class="btn btn--ghost" href="{$link->getCMSLink($twiza_map.modele|default:10)}">{$T.hero_cta1}</a>
        </div>
        {* LES CHIFFRES SONT MESURÉS, DONC EXACTS, DONC SANS « + ».
           `ts_figures` vient de PublicFiguresService : coopératives ayant au
           moins une offre active, et les provinces de ces coopératives. Le
           « + » et la valeur saisie à la main ne servent plus que de repli si
           le hook n'a pas tourné.

           LE COMPTEUR « ARTISANS » A ÉTÉ RETIRÉ, pas corrigé : rien dans cette
           base ne compte une personne — ni table, ni colonne, ni import. Un
           nombre sans source ne se corrige pas, il se retire. *}
        <div class="hero__trust">
          <div class="t"><b>{if isset($ts_figures.cooperatives)}{$ts_figures.cooperatives}{else}{$nPre}{$T.n_coops}{$nSuf}{/if}</b> {$T.trust1}</div>
          <span class="sep"></span>
          <div class="t"><b>{if isset($ts_figures.territories)}{$ts_figures.territories}{else}{$nPre}{$T.n_territoires}{$nSuf}{/if}</b> {$T.trust3}</div>
        </div>
      </div>
      <div class="hero__media">
        <div class="hero__slider" id="tw-hero-slider">
          <img class="hero__slide is-active" src="{$heroImg1}" alt="{$T.hero_eyebrow}" loading="eager">
          <img class="hero__slide" src="{$heroImg2}" alt="{$T.hero_eyebrow}" loading="lazy">
          <img class="hero__slide" src="{$heroImg3}" alt="{$T.hero_eyebrow}" loading="lazy">
        </div>
        <div class="hero__dots" id="tw-hero-dots">
          <button class="hero__dot is-active" type="button" aria-label="1"></button>
          <button class="hero__dot" type="button" aria-label="2"></button>
          <button class="hero__dot" type="button" aria-label="3"></button>
        </div>
        <div class="hero__badge">
          <div class="dot"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-6-4-6-9a3.2 3.2 0 0 1 6-1.6A3.2 3.2 0 0 1 18 12c0 5-6 9-6 9Z"></path></svg></div>
          <div class="l"><b>{$T.badge_t}</b>{$T.badge_d}</div>
        </div>
      </div>
    </div>
  </section>

  {* ==================== 1b · RÉASSURANCE ====================
     The strongest "this is a shop" signal available in the first screen:
     how you pay, how it ships, what you are buying. *}
  <div class="section tw-reassure bg-white">
    <div class="wrap">
      <ul class="tw-reassure__grid">
        {foreach $REASSURE as $re}
          {if $T[$re.t]}
            <li class="tw-reassure__item">
              <span class="tw-reassure__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$re.ic nofilter}</svg></span>
              <div class="tw-reassure__txt">
                <b>{$T[$re.t]}</b>
                {if $T[$re.d]}<span>{$T[$re.d]}</span>{/if}
              </div>
            </li>
          {/if}
        {/foreach}
      </ul>
    </div>
  </div>

  {* ============================ 2 · MODÈLE ============================
     This section opens the page, straight after the hero and its réassurance
     strip: the visitor is told what TWIZA is and how it works before being
     shown anything to buy. It used to sit sixth, below the univers, the
     sélection and the bannières. *}
  <section class="section bg-cream" id="modele">

    {* ---- Band 1 opens the section: the message, then « vente solidaire »
         explained — prose on one side, the flow diagram and the three artisan
         cards on the other.

         THE ONE-SECTION RULE: #modele carries exactly one .eyebrow, here on
         the opening head. .eyebrow is the theme's section-opening marker (it
         draws the accent dash), so every band below labels itself with a
         .tm-pill instead. Three eyebrows in a row is what made these bands
         read as separate sections before. Keep it at one. ---- *}
    <div class="wrap">
      <div class="section-head center">
        <span class="eyebrow center">{$T.model_eyebrow}</span>
        <h2>{$T.model_title nofilter}</h2>
      </div>
      {if $T.model_desc}<p class="tm-lead">{$T.model_desc}</p>{/if}
    </div>

    <div class="wrap tm-vs">
      <div class="tm-vs__text">
        {if $T.vs_pill}<span class="tm-pill">{$T.vs_pill}</span>{/if}
        <h2 class="tm-vs__title">{$T.vs_h2}</h2>
        {if $T.vs_p1}<p>{$T.vs_p1}</p>{/if}
        {if $T.vs_p2}<p>{$T.vs_p2}</p>{/if}
        {assign var=vsUrl value=$T.vs_url}
        {if $vsUrl == ''}{assign var=vsUrl value=$T.marketplace_url}{/if}
        {if $T.vs_cta}<a class="btn btn--solid tm-cta" href="{$vsUrl}"><span>{$T.vs_cta}</span> <svg class="arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$ARROWIC nofilter}</svg></a>{/if}
        {if $T.vs_note}<p class="tm-note tm-note--green">{$T.vs_note}</p>{/if}
      </div>

      <div class="tm-vs__info">
        {if $T.vs_info_h}<h3 class="tm-info__title">{$T.vs_info_h}</h3>{/if}

        <div class="tm-flow">
          {foreach $T.vsflow as $f}
          <div class="tm-flow__step">
            <span class="tm-flow__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{if isset($VSFLOWIC[$f@index])}{$VSFLOWIC[$f@index] nofilter}{/if}</svg><span class="tm-flow__n">{$f@iteration}</span></span>
            <span class="tm-flow__t">{$f.t}</span>
          </div>
          {if !$f@last}<span class="tm-flow__sep" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">{$ARROWIC nofilter}</svg></span>{/if}
          {/foreach}
        </div>

        <div class="tm-artists">
          {foreach $T.vsart as $a}
          <article class="tm-artist{if $a@index == 1} is-top{/if}">
            {if $a@index == 1}<span class="tm-artist__crown" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">{$CROWNIC nofilter}</svg></span>{/if}
            <div class="tm-artist__media">
              <img src="{if isset($vsartImg[$a@index])}{$vsartImg[$a@index]}{/if}" alt="{$a.n}" loading="lazy">
              <span class="tm-artist__count"><b>{$a.c}</b><i>{$T.vs_sales_lbl}</i></span>
            </div>
            <div class="tm-artist__foot">
              <span class="tm-artist__name">{$a.n}</span>
              {if $a.s}<span class="tm-artist__status">{$a.s}</span>{/if}
            </div>
          </article>
          {/foreach}
        </div>

        {if $T.vs_imp_h || $T.vs_imp_p}
        <div class="tm-impact">
          <span class="tm-impact__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$HANDHEARTIC nofilter}</svg></span>
          <div class="tm-impact__txt">{if $T.vs_imp_h}<b>{$T.vs_imp_h}</b>{/if}{if $T.vs_imp_p}<p>{$T.vs_imp_p}</p>{/if}</div>
        </div>
        {/if}
      </div>
    </div>

    {* ---- Band 2: « Pour les territoires » — texte + schéma écosystème (image BO) ---- *}
    <div class="wrap tm-terr">
      <div class="tm-terr__text">
        {* sub-label, not an eyebrow — see the one-section rule on Band 1 *}
        <span class="tm-pill tm-pill--lead">{$T.hub_eyebrow}</span>
        <h2 class="tm-terr__title">{$T.hub_h2}</h2>
        <div class="tm-terr__prose">
          {if $T.hub_p1}<p>{$T.hub_p1}</p>{/if}
          {if $T.hub_p2}<p>{$T.hub_p2}</p>{/if}
          {if $T.hub_p3}<p class="tm-terr__strong">{$T.hub_p3}</p>{/if}
        </div>
        {if $T.hub_cta}<a class="btn btn--solid tm-cta" href="{$link->getCMSLink($twiza_map.modele|default:10)}"><span>{$T.hub_cta}</span> <svg class="arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$ARROWIC nofilter}</svg></a>{/if}
        {if $T.hub_note}<p class="tm-note">{$T.hub_note}</p>{/if}
      </div>
      <div class="tm-terr__media">
        <img src="{$hubImg}" alt="{$T.hub_h2}" loading="lazy">
      </div>
    </div>

    {* ---- Band 3: the six value-chain steps as a compact strip, then the two
         ways out — buy, or read the whole model on its own page. ---- *}
    <div class="wrap">
      <ul class="tm-strip">
        {foreach $T.steps as $s}
          <li class="tm-strip__item">
            <span class="tm-strip__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{if isset($STEPIC[$s@index])}{$STEPIC[$s@index] nofilter}{/if}</svg></span>
            <b class="tm-strip__t">{$s.t}</b>
            {if $s.s}<span class="tm-strip__s">{$s.s}</span>{/if}
          </li>
        {/foreach}
      </ul>

      <div class="tm-actions">
        <a class="btn btn--solid" href="{$T.marketplace_url}">{$T.model_cta_shop}</a>
        <a class="btn btn--ghost" href="{$link->getCMSLink($twiza_map.modele|default:10)}">{$T.model_link}</a>
      </div>
    </div>
    {* ---- Band 4: « Explorer par territoire » — cartes régions (déplacé de l'ancienne §7) ---- *}
    <div class="wrap tm-explore" id="territoires">
      <div class="section-head" style="margin-bottom:36px">
        {* sub-label, not an eyebrow: #modele carries one eyebrow only, on Band 1 *}
        <span class="tm-pill tm-pill--lead">{$T.terr_eyebrow}</span>
        <h2>{$T.terr_h2}</h2>
      </div>
      <div class="terr">
        <a class="tcard" href="{$link->getCMSLink($twiza_map.khemisset|default:11)}">
          <img src="{$terrImg1}" alt="{$T.terr1_name}" loading="lazy">
          <div class="tcard__body">
            <div class="reg">{$T.terr_region}</div>
            <h3>{$T.terr1_name}</h3>
            <p>{$T.terr1_sub}</p>
          </div>
        </a>
        <a class="tcard" href="{$link->getCMSLink($twiza_map.bejaad|default:12)}">
          <img src="{$terrImg2}" alt="{$T.terr2_name}" loading="lazy">
          <div class="tcard__body">
            <div class="reg">{$T.terr_region}</div>
            <h3>{$T.terr2_name}</h3>
            <p>{$T.terr2_sub}</p>
          </div>
        </a>
        <div class="tcard tcard--soon">
          <div class="tcard__body">
            <div class="pat"></div>
            <h3>{$T.terr_soon}</h3>
          </div>
        </div>
      </div>
      {* This button used to be href="#territoires" — the id on the wrapper it
         sits inside, so it scrolled nowhere — and then the whole shop, which
         drops the territory the visitor was reading about. It goes to the
         Territoires hub (CMS 14), straight to the section that sells by
         territory, which is what its label promises. *}
      <div class="terr__cta"><a class="btn btn--ghost" href="{$link->getCMSLink($twiza_map.territoires|default:14)}#marketplace">{$T.terr_cta_shop}</a></div>
    </div>

  </section>

  {* ==================== 3 · ACHETER PAR UNIVERS ====================
     Live from the catalogue: every active Marketplace category holding at
     least one active product. Replaces the two hand-wired cards that
     hardcoded category ids 133/134 — this grows on its own. *}
  {if !empty($T.shop_cats)}
  <section class="section bg-white" id="univers">
    <div class="wrap">
      <div class="sel__head">
        <div class="section-head">
          <span class="eyebrow">{$T.shop_eyebrow}</span>
          <h2>{$T.shop_h2}</h2>
        </div>
        {if $T.shop_link}
          <a class="tlink" href="{$T.marketplace_url}">{$T.shop_link}
            <svg class="arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"></path></svg>
          </a>
        {/if}
      </div>
      {* The very same card the Univers page shows in its « Explorer par univers »
         (.ucards / .ucard, styled once in twiza.4.css for both pages) — one
         component, so a category cannot be drawn two ways on two pages. It
         replaces the round tiles AND the ≤2 editorial fallback they needed:
         the grid is auto-fit, so it composes at any count on its own. *}
      <div class="ucards">
        {foreach $T.shop_cats as $sc}
          <a class="ucard" href="{$sc.url}" style="--bg:url('{$sc.img}')">
            <span class="ucard__ovl"></span>
            <span class="ucard__ic"><svg viewBox="0 0 24 24" fill="currentColor">{$DIA nofilter}</svg></span>
            <span class="ucard__body">
              <span class="ucard__t">{$sc.name}</span>
              {if $sc.desc}<span class="ucard__d">{$sc.desc}</span>{/if}
              <span class="ucard__btn">{$T.shop_card_btn} {include file='_partials/tw-arrow.tpl'}</span>
            </span>
          </a>
        {/foreach}
      </div>
      {* The main tags (أوسمة) placed on the home page — doors across every
         rayon, where the cards above are doors into one. The module decides
         which (placement, non-empty), the partial draws them. *}
      {include file='module:twizatags/views/templates/hook/tag_strip.tpl' tags=$ts_tag_strip|default:[]}
    </div>
  </section>
  {/if}

  {* ============================ 4 · SÉLECTION ============================
     Both CTAs used to point at prices_drop (the promos page) rather than the
     shop. They go to the Marketplace now.

     2026-08-16: the flat {widget name='ps_featuredproducts'} grid was replaced
     by the per-univers rails of the Univers page §4 « Sélection d'exception »
     (_partials/tw-usel.tpl), fed by $T.selection — the SAME rows that page
     renders, so the two can never disagree. Note this section no longer honours
     the "Accueil" featured flag in the back office: what shows is now each
     univers' best-sellers, newest first when nothing has sold yet.

     Still routed through tw-rail.tpl so the heading, the link, the CTA, the
     cream band and the #selection anchor are untouched — and the {if} inside
     the capture keeps the auto-hide honest: no univers with products means an
     empty capture, which means no band at all rather than a bare heading. *}
  {capture name='railSelection'}
    {if !empty($T.selection)}
      {include file='_partials/tw-usel.tpl'
        usel_rows=$T.selection
        usel_all=$T.sel_all
        usel_by=$T.sel_by
        usel_rail=$T.sel_rail
        usel_prev=$T.sel_prev
        usel_next=$T.sel_next}
    {/if}
  {/capture}
  {include file='_partials/tw-rail.tpl'
    rail_html=$smarty.capture.railSelection
    rail_id='selection'
    rail_bg='bg-cream'
    rail_eyebrow=$T.sel_eyebrow
    rail_title=$T.sel_h2
    rail_link_url=$T.marketplace_url
    rail_link_label=$T.sel_link
    rail_cta_url=$T.marketplace_url
    rail_cta_label=$T.sel_cta}

  {* ==================== BANNIÈRES COMMERCIALES ====================
     One wide banner and two stacked beside it. Each renders only if it has a
     title, and an empty link falls back to the Marketplace. *}
  {assign var=BANNERS value=[
    ['t' => $T.ban1_t, 'd' => $T.ban1_d, 'cta' => $T.ban1_cta, 'url' => $T.ban1_url, 'img' => $ban1Img, 'cls' => 'tw-banner--wide'],
    ['t' => $T.ban2_t, 'd' => $T.ban2_d, 'cta' => $T.ban2_cta, 'url' => $T.ban2_url, 'img' => $ban2Img, 'cls' => ''],
    ['t' => $T.ban3_t, 'd' => $T.ban3_d, 'cta' => $T.ban3_cta, 'url' => $T.ban3_url, 'img' => $ban3Img, 'cls' => '']
  ]}
  {if $T.ban1_t || $T.ban2_t || $T.ban3_t}
  <section class="section bg-white">
    <div class="wrap">
      <div class="tw-banners">
        {foreach $BANNERS as $bn}
          {if $bn.t}
            {assign var=bnUrl value=$bn.url}
            {if $bnUrl == ''}{assign var=bnUrl value=$T.marketplace_url}{/if}
            <a class="tw-banner {$bn.cls}" href="{$bnUrl}">
              <img class="tw-banner__img" src="{$bn.img}" alt="{$bn.t|escape:'html':'UTF-8'}" loading="lazy">
              <span class="tw-banner__scrim" aria-hidden="true"></span>
              <span class="tw-banner__body">
                <b class="tw-banner__t">{$bn.t}</b>
                {if $bn.d}<span class="tw-banner__d">{$bn.d}</span>{/if}
                {if $bn.cta}<span class="tw-banner__cta">{$bn.cta}</span>{/if}
              </span>
            </a>
          {/if}
        {/foreach}
      </div>
    </div>
  </section>
  {/if}

  {* ============================ PROMOS ============================
     ps_specials. Three discounted products today; the rail hides itself if
     a promo ends and none are left. *}
  {capture name='railPromo'}{widget name='ps_specials'}{/capture}
  {include file='_partials/tw-rail.tpl'
    rail_html=$smarty.capture.railPromo
    rail_id='promos'
    rail_bg='bg-cream'
    rail_eyebrow=$T.promo_eyebrow
    rail_title=$T.promo_h2
    rail_link_url=$urls.pages.prices_drop
    rail_link_label=$T.promo_link
    rail_cta_url=$urls.pages.prices_drop
    rail_cta_label=$T.promo_cta}

  {* ======================= MEILLEURES VENTES =======================
     ps_bestsellers. Renders nothing today: product_sale only holds rows for
     the retired test catalogue, so no ACTIVE product has a sale against it.
     It appears on its own once real orders exist. *}
  {capture name='railBest'}{widget name='ps_bestsellers'}{/capture}
  {include file='_partials/tw-rail.tpl'
    rail_html=$smarty.capture.railBest
    rail_id='meilleures-ventes'
    rail_bg='bg-white'
    rail_eyebrow=$T.best_eyebrow
    rail_title=$T.best_h2
    rail_link_url=$urls.pages.best_sales
    rail_link_label=$T.best_link
    rail_cta_url=$urls.pages.best_sales
    rail_cta_label=$T.best_cta}

  {* ============================ 5 · HUMAN STORY ============================
     NOTE ON BANDING: the page alternates cream/white from the hero to the
     footer. Two rails above are hidden for lack of data (meilleures ventes,
     nouveautés); when either starts rendering it inserts a band and flips the
     alternation from that point down, so the bg-* classes below it — and the
     rail_bg of the rails themselves — need flipping too. *}
  <section class="section bg-white">
    <div class="wrap story__grid">
      <div class="story__media">
        <img src="{$storyImg}" alt="{$T.story_eyebrow}" loading="lazy">
        <div class="pat"></div>
      </div>
      <div>
        <span class="eyebrow">{$T.story_eyebrow}</span>
        <h2 class="section-head" style="font-size:clamp(28px,3.2vw,42px);margin-top:16px">{$T.story_h2}</h2>
        <p style="color:var(--muted);margin-top:18px;font-size:17.5px">{$T.story_p}</p>
        <p class="story__quote"><span class="mark">«</span> {$T.story_quote} <span class="mark">»</span></p>
        <div class="story__by">
          <img class="av" src="{$storyAvImg}" alt="" loading="lazy">
          <div><b>{$T.story_by}</b><small>{$T.story_role}</small></div>
        </div>
        {* « Découvrir notre mission » is an invitation, so it opens the one page
           that lets a visitor act on it: the « Devenir partenaire » form. It used
           to jump to the #cooperatives section immediately below, which answered
           someone ready to join by asking them to keep scrolling. The brief
           TWIZA_Formulaire_Devenir_Partenaire_Redirection reserves that dedicated
           page for every join CTA, wherever on the site it sits. *}
        <a class="btn btn--green" href="{$link->getModuleLink('twizacontent','partner')}">{$T.story_cta}</a>
      </div>
    </div>
  </section>

  {* ============================ 6 · COOPÉRATIVES ============================ *}
  <section class="section bg-cream" id="cooperatives">
    <div class="wrap">
      <div class="coops__head">
        {* Shop-by-maker entry point. It runs off the nine real cooperatives;
           the wording already covers artisans so individual makers can join
           the same grid later without restructuring the section. *}
        <div class="section-head">
          <span class="eyebrow">{$T.makers_eyebrow}</span>
          <h2>{$T.makers_h2}</h2>
        </div>
        {* Artisan directory (twizasolidarity): route cooperative CTAs to the module listing instead of the manufacturer/brand page. *}
        <a class="tlink" href="{$link->getModuleLink('twizasolidarity','cooperatives')}">{$T.makers_link} <svg class="arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"></path></svg></a>
      </div>
      <div class="coops">
        {assign var=pin value='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-6-5.2-6-10a6 6 0 0 1 12 0c0 4.8-6 10-6 10Z"></path><circle cx="12" cy="11" r="2.2"></circle></svg>'}
        {* Artisan directory: homepage cooperatives come from twizasolidarity; static entries stay as fallback. *}
        {hook h='displayCooperativesHome' fallback=$T.coops fallback_img=$img pin=$pin}
      </div>
      {* Artisan directory (twizasolidarity): route cooperative CTAs to the module listing instead of the manufacturer/brand page. *}
      <div class="coops__cta"><a class="btn btn--ghost" href="{$link->getModuleLink('twizasolidarity','cooperatives')}">{$T.makers_cta}</a></div>
    </div>
  </section>

  {* ============================ NOUVEAUTÉS ============================
     ps_newproducts. Empty at the current 20-day window (the newest products
     are 20-30 days old), so it renders nothing until stock is added — or
     until PS_NB_DAYS_NEW_PRODUCT is widened in the back office. *}
  {capture name='railNew'}{widget name='ps_newproducts'}{/capture}
  {include file='_partials/tw-rail.tpl'
    rail_html=$smarty.capture.railNew
    rail_id='nouveautes'
    rail_bg='bg-white'
    rail_eyebrow=$T.new_eyebrow
    rail_title=$T.new_h2
    rail_link_url=$urls.pages.new_products
    rail_link_label=$T.new_link
    rail_cta_url=$urls.pages.new_products
    rail_cta_label=$T.new_cta}

  {* ==================== 8 · POURQUOI + IMPACT ====================
     One band. These were two full brand sections back to back — the four
     promises, then the four counters — which is exactly the run of
     storytelling the page is trying not to have. One eyebrow, so it reads
     as one section; impact_p introduces the counters in its place. *}
  <section class="section bg-white impact">
    <div class="wrap">
      <div class="section-head center" style="margin-bottom:50px">
        <span class="eyebrow center">{$T.why_eyebrow}</span>
        <h2>{$T.why_h2}</h2>
      </div>
      <div class="why">
        {foreach $T.values as $v}
        <div class="value"><div class="value__ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round">{$VALIC[$v@index] nofilter}</svg></div><h3>{$v.t}</h3><p>{$v.d}</p></div>
        {/foreach}
      </div>
      <div class="impact__card tw-impact-inline">
        {if $T.impact_p}<p class="impact__lead">{$T.impact_p}</p>{/if}
        <div class="stats">
          {* Mesurés : pas de « + », et le compteur animé part du vrai nombre. *}
          {assign var=fCoops value=$ts_figures.cooperatives|default:null}
          {assign var=fTerr value=$ts_figures.territories|default:null}
          {assign var=fProd value=$ts_figures.products|default:null}
          <div class="stat"><div class="stat__n" data-count="{if $fCoops !== null}{$fCoops}{else}{$T.n_coops}{/if}" data-prefix="{if $fCoops !== null}{else}{$nPre}{/if}" data-suffix="{if $fCoops !== null}{else}{$nSuf}{/if}">{if $fCoops !== null}{$fCoops}{else}{$nPre}{$T.n_coops}{$nSuf}{/if}</div><div class="stat__l">{$T.impact_l1}</div></div>
          <div class="stat"><div class="stat__n" data-count="{if $fTerr !== null}{$fTerr}{else}{$T.n_territoires}{/if}" data-prefix="{if $fTerr !== null}{else}{$nPre}{/if}" data-suffix="{if $fTerr !== null}{else}{$nSuf}{/if}">{if $fTerr !== null}{$fTerr}{else}{$nPre}{$T.n_territoires}{$nSuf}{/if}</div><div class="stat__l">{$T.impact_l3}</div></div>
          <div class="stat"><div class="stat__n" data-count="{if $fProd !== null}{$fProd}{else}{$T.n_products}{/if}" data-prefix="{if $fProd !== null}{else}{$nPre}{/if}" data-suffix="{if $fProd !== null}{else}{$nSuf}{/if}">{if $fProd !== null}{$fProd}{else}{$nPre}{$T.n_products}{$nSuf}{/if}</div><div class="stat__l">{$T.impact_l4}</div></div>
        </div>
      </div>
    </div>
  </section>

  {* ============================ 10 · CTA FINAL ============================ *}
  <section class="section bg-cream">
    <div class="wrap">
      <div class="final__card">
        <h2>{$T.final_h2}</h2>
        <p>{$T.final_p}</p>
        <a class="btn btn--solid" href="{$T.marketplace_url}">{$T.final_cta}</a>
      </div>
    </div>
  </section>

</section>
{/block}
