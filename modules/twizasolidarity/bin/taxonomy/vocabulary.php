<?php
/**
 * LE VOCABULAIRE, EN UN SEUL ENDROIT — lu par `extract-all.php` (qui mesure)
 * et par `features-all.php` (qui écrit). Deux copies d'une même liste, c'est
 * deux réponses à une même question.
 *
 * Rien ici n'est inventé : chaque motif a été compté sur les 910 produits
 * actifs par `vocab.php`, et les motifs trompeurs ont été retirés APRÈS avoir
 * lu leur contexte réel. Ce qui a été écarté, et pourquoi, est en bas du
 * fichier — c'est la partie la plus utile à relire avant d'ajouter un motif.
 */

return [
    /* ── les libellés, dans les trois langues installées ───────────────── */
    'features' => [
        'Matière'   => ['fr' => 'Matière',   'ar' => 'المادّة', 'en' => 'Material'],
        'Technique' => ['fr' => 'Technique', 'ar' => 'التقنية', 'en' => 'Technique'],
        'Origine'   => ['fr' => 'Origine',   'ar' => 'المنشأ',   'en' => 'Origin'],
        'Type'      => ['fr' => 'Type',      'ar' => 'النوع',    'en' => 'Type'],
        'Style'     => ['fr' => 'Style',     'ar' => 'النمط',    'en' => 'Style'],
    ],

    /* ── d'où on lit ───────────────────────────────────────────────────────
       `name` : le nom seul. C'est ce qui a sauvé le Type : « vos plats »,
       « à votre table », « poches à rabat » vivent dans les descriptions et
       ne désignent jamais l'objet vendu.
       `all`  : nom + descriptions, ar et fr. */
    'source' => [
        'Type' => 'name', 'Matière' => 'all', 'Technique' => 'all',
        'Origine' => 'all', 'Style' => 'all',
    ],

    /* ── que faire quand plusieurs motifs répondent ─────────────────────
       `first`  : le premier de la liste gagne — la liste va du précis au
                  général, donc « savon à l'huile d'argan » est un savon.
       `unique` : deux motifs = AUCUNE écriture. Un sac en cuir doublé coton
                  a deux matières et la boutique n'en affichera pas une
                  fausse. 30 produits sont dans ce cas et restent vides. */
    'policy' => [
        'Type' => 'first', 'Matière' => 'unique', 'Technique' => 'first',
        'Origine' => 'first', 'Style' => 'style',
    ],

    'values' => [
        /* Matière */
        'Cuir'             => ['fr' => 'Cuir',             'ar' => 'جلد',                 'en' => 'Leather'],
        'Laine'            => ['fr' => 'Laine',            'ar' => 'صوف',                 'en' => 'Wool'],
        'Coton'            => ['fr' => 'Coton',            'ar' => 'قطن',                 'en' => 'Cotton'],
        'Soie'             => ['fr' => 'Soie',             'ar' => 'حرير',                'en' => 'Silk'],
        'Lin'              => ['fr' => 'Lin',              'ar' => 'كتان',                'en' => 'Linen'],
        'Cuivre'           => ['fr' => 'Cuivre',           'ar' => 'نحاس',                'en' => 'Copper'],
        'Laiton'           => ['fr' => 'Laiton',           'ar' => 'نحاس أصفر',           'en' => 'Brass'],
        'Argent'           => ['fr' => 'Argent',           'ar' => 'فضّة',                'en' => 'Silver'],
        'Bois'             => ['fr' => 'Bois',             'ar' => 'خشب',                 'en' => 'Wood'],
        'Céramique'        => ['fr' => 'Céramique',        'ar' => 'خزف',                 'en' => 'Ceramic'],
        'Terre cuite'      => ['fr' => 'Terre cuite',      'ar' => 'طين مشويّ',           'en' => 'Terracotta'],
        'Verre'            => ['fr' => 'Verre',            'ar' => 'زجاج',                'en' => 'Glass'],
        'Zellige'          => ['fr' => 'Zellige',          'ar' => 'زليج',                'en' => 'Zellige'],
        'Fibre végétale'   => ['fr' => 'Fibre végétale',   'ar' => 'ألياف نباتية',        'en' => 'Plant fibre'],
        'Textile recyclé'  => ['fr' => 'Textile recyclé',  'ar' => 'نسيج مُعاد تدويره',   'en' => 'Recycled textile'],

        /* Technique */
        'Martelé'          => ['fr' => 'Martelé',          'ar' => 'مطروق',               'en' => 'Hammered'],
        'Ciselé'           => ['fr' => 'Ciselé',           'ar' => 'منقوش',               'en' => 'Chiselled'],
        'Gravé'            => ['fr' => 'Gravé',            'ar' => 'محفور',               'en' => 'Engraved'],
        'Brodé'            => ['fr' => 'Brodé',            'ar' => 'مطرَّز',              'en' => 'Embroidered'],
        'Tissé à la main'  => ['fr' => 'Tissé à la main',  'ar' => 'منسوج يدويًّا',        'en' => 'Hand-woven'],
        'Tissé'            => ['fr' => 'Tissé',            'ar' => 'منسوج',               'en' => 'Woven'],
        'Tressé'           => ['fr' => 'Tressé',           'ar' => 'مضفور',               'en' => 'Braided'],
        'Sculpté'          => ['fr' => 'Sculpté',          'ar' => 'منحوت',               'en' => 'Carved'],
        'Peint à la main'  => ['fr' => 'Peint à la main',  'ar' => 'مرسوم يدويًّا',        'en' => 'Hand-painted'],
        'Tanné'            => ['fr' => 'Tanné',            'ar' => 'مدبوغ',               'en' => 'Tanned'],
        'Cousu à la main'  => ['fr' => 'Cousu à la main',  'ar' => 'مخيط يدويًّا',         'en' => 'Hand-stitched'],
        'Fait main'        => ['fr' => 'Fait main',        'ar' => 'صناعة يدوية',         'en' => 'Handmade'],

        /* Origine */
        'Boujaad'          => ['fr' => 'Boujaad',          'ar' => 'بجعد',                'en' => 'Boujaad'],
        'Khémisset'        => ['fr' => 'Khémisset',        'ar' => 'الخميسات',            'en' => 'Khemisset'],
        'Azilal'           => ['fr' => 'Azilal',           'ar' => 'أزيلال',              'en' => 'Azilal'],
        'Beni Ouarain'     => ['fr' => 'Beni Ouarain',     'ar' => 'بني وارين',           'en' => 'Beni Ouarain'],
        'Taznakht'         => ['fr' => 'Taznakht',         'ar' => 'تازناخت',             'en' => 'Taznakht'],

        /* Style — les valeurs du §17, moins celle que le catalogue ne dit pas */
        'Traditionnel'     => ['fr' => 'Traditionnel',     'ar' => 'تقليديّ',             'en' => 'Traditional'],
        'Contemporain'     => ['fr' => 'Contemporain',     'ar' => 'عصريّ',               'en' => 'Contemporary'],
        'Vintage'          => ['fr' => 'Vintage',          'ar' => 'عتيق',                'en' => 'Vintage'],

        /* Type */
        'Boucherouite'     => ['fr' => 'Boucherouite',     'ar' => 'بوشرويط',             'en' => 'Boucherouite'],
        'Tapis'            => ['fr' => 'Tapis',            'ar' => 'زربية',               'en' => 'Rug'],
        /* Le type de tapis (rug-types-v1) : la technique, lue sur la photo. */
        'Hanbel'           => ['fr' => 'Hanbel',           'ar' => 'حنبل',                'en' => 'Hanbel (flatweave)'],
        'Zerbia'           => ['fr' => 'Zerbia',           'ar' => 'زربية معقودة',        'en' => 'Knotted rug'],
        'Tapis en cuir'    => ['fr' => 'Tapis en cuir',    'ar' => 'زربية من الجلد',      'en' => 'Leather rug'],
        'Coussin'          => ['fr' => 'Coussin',          'ar' => 'وسادة',               'en' => 'Cushion'],
        'Couverture'       => ['fr' => 'Couverture',       'ar' => 'غطاء',                'en' => 'Blanket'],
        'Tissu'            => ['fr' => 'Tissu',            'ar' => 'قماش',                'en' => 'Fabric'],
        'Théière'          => ['fr' => 'Théière',          'ar' => 'إبريق',               'en' => 'Teapot'],
        'Plateau'          => ['fr' => 'Plateau',          'ar' => 'صينية',               'en' => 'Tray'],
        'Miroir'           => ['fr' => 'Miroir',           'ar' => 'مرآة',                'en' => 'Mirror'],
        'Lampe'            => ['fr' => 'Lampe',            'ar' => 'مصباح',               'en' => 'Lamp'],
        'Applique'         => ['fr' => 'Applique',         'ar' => 'مصباح حائطي',         'en' => 'Wall light'],
        'Mug'              => ['fr' => 'Mug',              'ar' => 'كوب',                 'en' => 'Mug'],
        'Gobelet'          => ['fr' => 'Gobelet',          'ar' => 'قدح',                 'en' => 'Cup'],
        'Gourde'           => ['fr' => 'Gourde',           'ar' => 'قنينة',               'en' => 'Flask'],
        'Bol'              => ['fr' => 'Bol',              'ar' => 'زبدية',               'en' => 'Bowl'],
        'Poterie'          => ['fr' => 'Poterie',          'ar' => 'فخار',                'en' => 'Pottery'],
        'Sculpture'        => ['fr' => 'Sculpture',        'ar' => 'منحوتة',              'en' => 'Sculpture'],
        'Panier'           => ['fr' => 'Panier',           'ar' => 'سلة',                 'en' => 'Basket'],
        'Coffret'          => ['fr' => 'Coffret',          'ar' => 'طقم',                 'en' => 'Gift set'],
        'Bracelet'         => ['fr' => 'Bracelet',         'ar' => 'سوار',                'en' => 'Bracelet'],
        'Collier'          => ['fr' => 'Collier',          'ar' => 'عقد',                 'en' => 'Necklace'],
        'Bague'            => ['fr' => 'Bague',            'ar' => 'خاتم',                'en' => 'Ring'],
        'Boucles d’oreilles' => ['fr' => 'Boucles d’oreilles', 'ar' => 'أقراط',           'en' => 'Earrings'],
        'Bijou'            => ['fr' => 'Bijou',            'ar' => 'حِلية',               'en' => 'Jewellery'],
        'Djellaba'         => ['fr' => 'Djellaba',         'ar' => 'جلابة',               'en' => 'Djellaba'],
        'Caftan'           => ['fr' => 'Caftan',           'ar' => 'قفطان',               'en' => 'Caftan'],
        'Robe'             => ['fr' => 'Robe',             'ar' => 'فستان',               'en' => 'Dress'],
        'Kimono'           => ['fr' => 'Kimono',           'ar' => 'كيمونو',              'en' => 'Kimono'],
        'Veste'            => ['fr' => 'Veste',            'ar' => 'سترة',                'en' => 'Jacket'],
        'Ensemble'         => ['fr' => 'Ensemble',         'ar' => 'طقم ملابس',           'en' => 'Outfit'],
        'Foulard'          => ['fr' => 'Foulard',          'ar' => 'وشاح',                'en' => 'Scarf'],
        'Babouche'         => ['fr' => 'Babouche',         'ar' => 'بلغة',                'en' => 'Babouche'],
        'Sac'              => ['fr' => 'Sac',              'ar' => 'حقيبة',               'en' => 'Bag'],
        'Pochette'         => ['fr' => 'Pochette',         'ar' => 'محفظة',               'en' => 'Pouch'],
        'Ceinture'         => ['fr' => 'Ceinture',         'ar' => 'حزام',                'en' => 'Belt'],
        'Savon'            => ['fr' => 'Savon',            'ar' => 'صابون',               'en' => 'Soap'],
        'Crème'            => ['fr' => 'Crème',            'ar' => 'كريم',                'en' => 'Cream'],
        'Sérum'            => ['fr' => 'Sérum',            'ar' => 'سيروم',               'en' => 'Serum'],
        'Shampoing'        => ['fr' => 'Shampoing',        'ar' => 'شامبو',               'en' => 'Shampoo'],
        'Masque'           => ['fr' => 'Masque',           'ar' => 'قناع',                'en' => 'Mask'],
        'Gommage'          => ['fr' => 'Gommage',          'ar' => 'مقشِّر',               'en' => 'Scrub'],
        'Baume'            => ['fr' => 'Baume',            'ar' => 'بلسم',                'en' => 'Balm'],
        'Gel'              => ['fr' => 'Gel',              'ar' => 'جل',                  'en' => 'Gel'],
        'Déodorant'        => ['fr' => 'Déodorant',        'ar' => 'مزيل للعرق',          'en' => 'Deodorant'],
        'Parfum'           => ['fr' => 'Parfum',           'ar' => 'عطر',                 'en' => 'Perfume'],
        'Eau florale'      => ['fr' => 'Eau florale',      'ar' => 'ماء الورد',           'en' => 'Floral water'],
        'Poudre'           => ['fr' => 'Poudre',           'ar' => 'مسحوق',               'en' => 'Powder'],
        'Huile'            => ['fr' => 'Huile',            'ar' => 'زيت',                 'en' => 'Oil'],
        'Miel'             => ['fr' => 'Miel',             'ar' => 'عسل',                 'en' => 'Honey'],
        'Épices'           => ['fr' => 'Épices',           'ar' => 'توابل',               'en' => 'Spices'],
        'Couscous'         => ['fr' => 'Couscous',         'ar' => 'كسكس',                'en' => 'Couscous'],
        'Confiture'        => ['fr' => 'Confiture',        'ar' => 'مربّى',               'en' => 'Jam'],
        'Vinaigre'         => ['fr' => 'Vinaigre',         'ar' => 'خلّ',                 'en' => 'Vinegar'],
        'Thé'              => ['fr' => 'Thé',              'ar' => 'شاي',                 'en' => 'Tea'],
        'Gandoura'         => ['fr' => 'Gandoura',         'ar' => 'قندورة',              'en' => 'Gandoura'],
        'Hayk'             => ['fr' => 'Hayk',             'ar' => 'حايك',                'en' => 'Hayk'],
        'Takchita'         => ['fr' => 'Takchita',         'ar' => 'تكشيطة',              'en' => 'Takchita'],
        'Qamis'            => ['fr' => 'Qamis',            'ar' => 'قميص',                'en' => 'Qamis'],
        'Nappe'            => ['fr' => 'Nappe',            'ar' => 'مفرش طاولة',          'en' => 'Tablecloth'],
        'Chaîne'           => ['fr' => 'Chaîne',           'ar' => 'سلسلة',               'en' => 'Chain'],
        'Spray'            => ['fr' => 'Spray',            'ar' => 'بخّاخ',               'en' => 'Spray'],
        'Henné'            => ['fr' => 'Henné',            'ar' => 'حنّاء',               'en' => 'Henna'],
        'Pâte à tartiner'  => ['fr' => 'Pâte à tartiner',  'ar' => 'معجون للتحلية',       'en' => 'Spread'],
        'Céréales'         => ['fr' => 'Céréales',         'ar' => 'حبوب',                'en' => 'Cereals'],
        'Café'             => ['fr' => 'Café',             'ar' => 'قهوة',                'en' => 'Coffee'],
        'Dattes'           => ['fr' => 'Dattes',           'ar' => 'تمر',                 'en' => 'Dates'],
        'Pyjama'           => ['fr' => 'Pyjama',           'ar' => 'بيجامة',               'en' => 'Pyjamas'],
        'Plantes séchées'  => ['fr' => 'Plantes séchées',  'ar' => 'نباتات مجفَّفة',      'en' => 'Dried plants'],
    ],

    /* ── les règles, DU PLUS PRÉCIS AU PLUS GÉNÉRAL ────────────────────── */
    'rules' => [
        'Matière' => [
            'Cuir'            => ['cuir', 'جلد'],
            'Laine'           => ['laine', 'صوف'],
            'Soie'            => ['soie', 'حرير'],
            'Coton'           => ['coton', 'قطن'],
            /* « en lin », pas « lin » : « Huile de Lin » n'est pas un textile. */
            'Lin'             => ['en lin', '100% lin', 'كتان'],
            'Cuivre'          => ['cuivre', 'نحاس'],
            'Laiton'          => ['laiton'],
            'Argent'          => ['argent', 'فضة'],
            'Bois'            => ['en bois', 'thuya', 'cèdre', 'خشب'],
            'Céramique'       => ['céramique', 'خزف'],
            'Terre cuite'     => ['terre cuite', 'argile', 'طين'],
            'Verre'           => ['en verre', 'زجاج'],
            /* « en zellige », pas « zellige » : « style zellige » est un motif. */
            'Zellige'         => ['en zellige'],
            'Fibre végétale'  => ['doum', 'raphia', 'osier', 'jonc', 'feuille de palmier', 'دوم'],
            'Textile recyclé' => ['tissus recyclés', 'textile recyclé'],
        ],

        'Technique' => [
            'Tissé à la main' => ['tissé à la main', 'tissée à la main', 'tissées à la main'],
            'Peint à la main' => ['peint à la main', 'peints à la main', 'peintes à la main'],
            'Cousu à la main' => ['cousu à la main', 'cousue à la main'],
            'Martelé'         => ['martelé', 'martelée', 'مطروق'],
            'Ciselé'          => ['ciselé', 'ciselée', 'منقوش'],
            'Gravé'           => ['gravé', 'gravée', 'محفور'],
            'Brodé'           => ['brodé', 'brodée', 'brodées', 'broderie', 'broderies', 'مطرز'],
            'Sculpté'         => ['sculpté', 'sculptée', 'منحوت'],
            'Tanné'           => ['tanné', 'tannage', 'مدبوغ'],
            'Tressé'          => ['tressé', 'tressée', 'مضفور'],
            'Tissé'           => ['tissé', 'tissée', 'tissées', 'منسوج'],
            'Fait main'       => ['fait main', 'fait à la main', 'faite à la main',
                                  'façonné à la main', 'façonnée à la main',
                                  'confectionné à la main', 'confectionnée à la main',
                                  'مصنوع يدويا', 'يدويا'],
        ],

        'Origine' => [
            'Boujaad'      => ['boujaad', 'boujad', 'بجعد'],
            'Khémisset'    => ['khemisset', 'khémisset', 'الخميسات'],
            'Azilal'       => ['azilal', 'أزيلال'],
            'Beni Ouarain' => ['beni ouarain', 'béni ouarain', 'بني وارين'],
            'Taznakht'     => ['taznakht', 'تازناخت'],
        ],

        'Style' => [
            'Vintage'      => ['vintage'],
            'Traditionnel' => ['traditionnel', 'traditionnelle', 'تقليدي', 'تقليدية'],
            'Contemporain' => ['contemporain', 'contemporaine', 'moderne', 'عصري', 'حديث'],
        ],

        /* Type — lu sur le NOM seul, DU PLUS DÉTERMINANT AU MOINS.
           Deux ordres ont été corrigés après lecture du résultat réel :
             · les formes cosmétiques avant « huile » — un savon à l'huile
               d'argan est un savon ;
             · « tissu » EN DERNIER — « Djellaba en tissu crêpe » et « Sac en
               tissu » étaient devenus des tissus, alors que la matière du
               vêtement n'est pas l'objet vendu. */
        'Type' => [
            'Boucherouite'        => ['boucherouite'],
            'Théière'             => ['théière', 'cafetière', 'إبريق'],
            'Boucles d’oreilles'  => ['boucles', 'أقراط'],
            'Eau florale'         => ['eau de rose', 'eau florale', 'distillat', 'distillée', 'ماء الورد'],
            'Déodorant'           => ['déodorant', 'deodorant', 'مزيل'],
            'Shampoing'           => ['shampoing', 'shampooing', 'شامبو'],
            'Savon'               => ['savon', 'صابون'],
            'Crème'               => ['crème', 'creme', 'كريم'],
            'Sérum'               => ['sérum', 'serum', 'سيروم'],
            'Masque'              => ['masque', 'قناع'],
            'Gommage'             => ['gommage', 'exfoliant', 'مقشر'],
            'Baume'               => ['baume', 'بلسم'],
            'Gel'                 => ['gel', 'جل'],
            'Spray'               => ['spray', 'بخاخ'],
            'Parfum'              => ['parfum', 'عطر'],
            'Henné'               => ['henné', 'henne', 'حناء'],
            'Poudre'              => ['poudre', 'ghassoul', 'مسحوق', 'غاسول'],
            'Confiture'           => ['confiture', 'مربى'],
            'Pâte à tartiner'     => ['amlou', 'pâte à tartiner', 'tartiner'],
            'Vinaigre'            => ['vinaigre', 'خل'],
            'Couscous'            => ['couscous', 'berkoukes', 'belboula', 'كسكس'],
            'Céréales'            => ['granola', 'céréales', 'semoule', 'حبوب'],
            'Épices'              => ['épices', 'safran', 'thym', 'cumin', 'piment', 'زعفران', 'زعتر', 'توابل'],
            'Miel'                => ['miel', 'عسل'],
            'Thé'                 => ['thé', 'tisane', 'شاي'],
            'Café'                => ['café', 'قهوة'],
            'Huile'               => ['huile', 'زيت'],
            'Dattes'              => ['dattes', 'datte', 'تمر'],
            'Plantes séchées'     => ['roses séchées', 'bouton de rose', 'boutons de roses',
                                      'boutons de rose', 'armoise', 'plantes séchées'],
            'Tapis'               => ['tapis', 'kilim', 'زربية'],
            'Coussin'             => ['coussin', 'وسادة'],
            'Couverture'          => ['couverture', 'plaid', 'غطاء'],
            'Nappe'               => ['nappe', 'مفرش'],
            'Plateau'             => ['plateau', 'صينية'],
            'Miroir'              => ['miroir', 'مرآة'],
            'Applique'            => ['applique'],
            'Lampe'               => ['lampe', 'lanterne', 'مصباح', 'فانوس'],
            'Mug'                 => ['mug', 'tasse', 'كوب'],
            'Gobelet'             => ['gobelet'],
            'Gourde'              => ['gourde', 'bouteille', 'قنينة'],
            'Bol'                 => ['bol', 'bols', 'زبدية'],
            'Poterie'             => ['poterie', 'tajine', 'طاجين', 'فخار'],
            'Sculpture'           => ['sculpture', 'منحوتة'],
            'Panier'              => ['panier', 'corbeille', 'سلة'],
            'Babouche'            => ['babouche', 'بلغة'],
            'Pochette'            => ['pochette'],
            'Sac'                 => ['sac', 'cartable', 'حقيبة'],
            'Ceinture'            => ['ceinture', 'حزام'],
            'Bracelet'            => ['bracelet', 'bracelets', 'سوار'],
            'Collier'             => ['collier', 'colliers', 'choker', 'عقد'],
            'Chaîne'              => ['chaîne', 'chaine', 'سلسلة'],
            'Bague'               => ['bague', 'خاتم'],
            'Bijou'               => ['bijou', 'bijoux', 'parure', 'مجوهرات'],
            /* « alaba » : le catalogue lui-même écrit « alaba Rouge Passion »
               sans le J. Le produit est une jalaba ; le motif suit le texte. */
            'Djellaba'            => ['djellaba', 'jellaba', 'jalaba', 'jalabas', 'alaba', 'جلابة'],
            'Caftan'              => ['caftan', 'kaftan', 'قفطان'],
            'Takchita'            => ['takchita', 'تكشيطة'],
            'Gandoura'            => ['gandoura', 'قندورة'],
            'Hayk'                => ['hayk', 'haïk', 'حايك'],
            'Qamis'               => ['qamis', 'quemisse', 'قميص'],
            'Kimono'              => ['kimono', 'كيمونو'],
            'Robe'                => ['robe', 'فستان'],
            'Veste'               => ['veste', 'manteau', 'سترة'],
            'Foulard'             => ['foulard', 'châle', 'chale', 'écharpe', 'وشاح'],
            'Coffret'             => ['coffret', 'set', 'pack'],
            'Ensemble'            => ['ensemble', 'tenue', 'طقم'],
            'Pyjama'              => ['pyjama', 'منامة'],
            'Tissu'               => ['tissu', 'tissus', 'قماش'],
        ],
    ],


    /* ── LES SYNONYMES INVISIBLES (§6, R9, T05, T06) ─────────────────────
       Une liste par VALEUR de caractéristique, et seulement là où le mot que
       tape le client peut différer de celui que porte la fiche. Une valeur
       dont le synonyme ne ferait que répéter le mot n'en a pas : elle est
       déjà trouvable, et un tag de plus n'est pas un tag utile.

       Mesuré et à retenir : l'index de recherche de PrestaShop TRANSLITTÈRE
       l'arabe (بجعد devient `bjʿd`, zéro caractère arabe dans tout l'index).
       Les variantes arabes sont donc écrites — elles ne coûtent rien et
       servent l'export — mais c'est la variante LATINE qui fait trouver le
       produit à un visiteur du site arabe. */
    'synonyms' => [
        /* Origine — translittérations, latines et arabes */
        'Boujaad'          => ['Boujaad', 'Boujad', 'Bouajaad', 'Boujâd', 'بجعد', 'بوجعد'],
        'Khémisset'        => ['Khemisset', 'Khémisset', 'Khmisset', 'الخميسات', 'خميسات', 'Zemmour', 'زمور'],
        'Azilal'           => ['Azilal', 'Azilale', 'أزيلال'],
        'Beni Ouarain'     => ['Beni Ouarain', 'Beni Ourain', 'Béni Ouarain', 'Beniourain', 'بني وارين', 'بني ورين'],
        'Taznakht'         => ['Taznakht', 'Taznaght', 'Tazenakht', 'تازناخت'],

        /* Type — vêtement */
        'Djellaba'         => ['djellaba', 'jellaba', 'jelaba', 'jalaba', 'djelaba', 'جلابة', 'جلابية'],
        'Caftan'           => ['caftan', 'kaftan', 'qaftan', 'قفطان'],
        'Takchita'         => ['takchita', 'takshita', 'tekchita', 'تكشيطة'],
        'Gandoura'         => ['gandoura', 'gandora', 'قندورة', 'gandoura marocaine'],
        'Hayk'             => ['hayk', 'haik', 'haïk', 'حايك', 'حايك أمازيغي'],
        'Qamis'            => ['qamis', 'quemisse', 'kamis', 'قميص'],
        'Babouche'         => ['babouche', 'babouches', 'balgha', 'belgha', 'بلغة', 'slippers'],
        'Foulard'          => ['foulard', 'châle', 'chale', 'écharpe', 'وشاح', 'شال', 'scarf'],
        'Kimono'           => ['kimono', 'كيمونو', 'caftan kimono'],
        'Ensemble'         => ['ensemble', 'tenue', 'طقم', 'outfit'],
        'Ceinture'         => ['ceinture', 'mdamma', 'حزام', 'belt'],

        /* Type — maison et table */
        'Tapis'            => ['tapis', 'zerbia', 'zarbia', 'زربية', 'rug', 'carpet', 'Moroccan rug'],
        'Boucherouite'     => ['Boucherouite', 'Boucharouite', 'Bouchrouit', 'بوشرويط'],
        /* Un hanbel, une zerbia restent des tapis : le mot général suit. */
        'Hanbel'           => ['hanbel', 'hanbal', 'hambel', 'حنبل', 'flatweave', 'flat woven rug', 'tissage plat', 'tapis', 'rug', 'Moroccan rug', 'زربية'],
        'Zerbia'           => ['zerbia', 'zarbia', 'زربية', 'tapis noué', 'knotted rug', 'hand-knotted', 'pile rug', 'tapis', 'rug', 'carpet', 'Moroccan rug'],
        'Tapis en cuir'    => ['tapis en cuir', 'leather rug', 'patchwork cuir', 'زربية جلدية', 'tapis', 'rug'],
        'Coussin'          => ['coussin', 'وسادة', 'مخدة', 'cushion'],
        /* « hanbal » est l'exemple du T06 lui-même : le client tape une
           translittération que la fiche ne porte pas. Il était trouvé par le
           moteur approximatif ; il est maintenant INDEXÉ, ce qui permet
           d'éteindre l'approximatif sans perdre le test. */
        'Couverture'       => ['couverture', 'plaid', 'hanbel', 'hanbal', 'hambel', 'غطاء', 'حنبل', 'blanket'],
        'Nappe'            => ['nappe', 'مفرش', 'مفرش طاولة', 'tablecloth'],
        'Théière'          => ['théière', 'theiere', 'cafetière', 'براد', 'إبريق', 'teapot'],
        'Plateau'          => ['plateau', 'صينية', 'tray', 'plateau marocain'],
        'Miroir'           => ['miroir', 'مرآة', 'mirror'],
        'Lampe'            => ['lampe', 'lanterne', 'fanar', 'مصباح', 'فانوس', 'lantern'],
        'Mug'              => ['mug', 'tasse', 'كوب', 'كأس'],
        'Gobelet'          => ['gobelet', 'قدح', 'cup'],
        'Gourde'           => ['gourde', 'bouteille', 'قنينة', 'قارورة', 'flask', 'water bottle'],
        'Bol'              => ['bol', 'زبدية', 'bowl'],
        'Poterie'          => ['poterie', 'tajine', 'طاجين', 'فخار', 'pottery'],
        'Panier'           => ['panier', 'couffin', 'سلة', 'قفة', 'basket'],
        'Sculpture'        => ['sculpture', 'منحوتة', 'carving'],
        'Coffret'          => ['coffret', 'set', 'pack', 'طقم', 'gift set'],

        /* Type — bijoux et maroquinerie */
        'Bracelet'         => ['bracelet', 'سوار', 'cuff bracelet'],
        'Collier'          => ['collier', 'choker', 'عقد', 'necklace'],
        'Chaîne'           => ['chaîne', 'chaine', 'سلسلة', 'chain'],
        'Bague'            => ['bague', 'خاتم', 'ring'],
        'Boucles d’oreilles' => ['boucles d’oreilles', 'boucles d oreilles', 'أقراط', 'earrings'],
        'Bijou'            => ['bijou', 'bijoux', 'parure', 'مجوهرات', 'jewellery', 'jewelry'],
        'Sac'              => ['sac', 'حقيبة', 'bag', 'sac marocain'],
        'Pochette'         => ['pochette', 'محفظة', 'pouch', 'clutch'],

        /* Type — beauté */
        'Savon'            => ['savon', 'savon beldi', 'beldi', 'صابون', 'صابون بلدي', 'soap', 'black soap'],
        'Gommage'          => ['gommage', 'exfoliant', 'kessa', 'مقشر', 'كيس', 'scrub'],
        /* « argan » et « أركان » ONT ÉTÉ RETIRÉS d'ici, et c'était mon erreur.
           Ce sont des synonymes du TYPE « Huile », donc ils tombaient sur les
           56 huiles du catalogue : une huile de coco devenait trouvable comme
           argan, et chercher « argan » rendait les huiles de noyau d'abricot
           avant les vraies. 28 produits seulement disent argan dans leur nom.
           Un ingrédient n'est pas un type, et un tag qui affirme un
           ingrédient que le produit ne contient pas est la même faute que la
           vague A a passé sa journée à retirer. */
        'Huile'            => ['huile', 'زيت', 'oil'],
        'Crème'            => ['crème', 'creme', 'كريم', 'cream'],
        'Sérum'            => ['sérum', 'serum', 'سيروم'],
        'Shampoing'        => ['shampoing', 'shampooing', 'شامبو', 'shampoo'],
        'Masque'           => ['masque', 'قناع', 'ماسك', 'mask'],
        'Baume'            => ['baume', 'بلسم', 'balm'],
        'Poudre'           => ['poudre', 'ghassoul', 'rhassoul', 'مسحوق', 'غاسول', 'powder'],
        'Henné'            => ['henné', 'henne', 'henna', 'حناء'],
        'Eau florale'      => ['eau florale', 'eau de rose', 'ماء الورد', 'ماء الزهر', 'rose water'],
        'Parfum'           => ['parfum', 'عطر', 'perfume', 'musc', 'مسك'],
        'Déodorant'        => ['déodorant', 'deodorant', 'مزيل العرق'],

        /* Type — terroir */
        'Miel'             => ['miel', 'عسل', 'honey', 'miel beldi'],
        'Couscous'         => ['couscous', 'kesksou', 'berkoukes', 'belboula', 'كسكس', 'بركوكس'],
        'Épices'           => ['épices', 'safran', 'زعفران', 'توابل', 'spices', 'saffron'],
        'Pâte à tartiner'  => ['amlou', 'أملو', 'pâte à tartiner', 'spread'],
        'Dattes'           => ['dattes', 'تمر', 'dates', 'deglet nour'],
        'Thé'              => ['thé', 'tisane', 'شاي', 'أتاي', 'tea'],
        'Café'             => ['café', 'قهوة', 'coffee'],
        'Confiture'        => ['confiture', 'مربى', 'jam'],
        'Vinaigre'         => ['vinaigre', 'خل', 'vinegar'],
        'Céréales'         => ['céréales', 'granola', 'semoule', 'حبوب', 'cereals'],
        'Plantes séchées'  => ['plantes séchées', 'roses séchées', 'armoise', 'شيبة', 'نباتات مجففة'],

        /* Matière */
        'Cuivre'           => ['cuivre', 'نحاس', 'copper', 'dinanderie'],
        'Laiton'           => ['laiton', 'نحاس أصفر', 'brass'],
        'Argent'           => ['argent', 'فضة', 'silver', 'argent 925'],
        'Cuir'             => ['cuir', 'جلد', 'leather'],
        'Laine'            => ['laine', 'صوف', 'wool'],
        'Coton'            => ['coton', 'قطن', 'cotton'],
        'Soie'             => ['soie', 'حرير', 'silk', 'sabra'],
        'Lin'              => ['lin', 'كتان', 'linen'],
        'Bois'             => ['bois', 'thuya', 'خشب', 'عرعار', 'wood'],
        'Céramique'        => ['céramique', 'خزف', 'ceramic'],
        'Terre cuite'      => ['terre cuite', 'argile', 'طين', 'terracotta'],
        'Verre'            => ['verre', 'زجاج', 'glass'],
        'Zellige'          => ['zellige', 'zelige', 'زليج', 'mosaic'],
        'Fibre végétale'   => ['doum', 'raphia', 'osier', 'دوم', 'palm leaf', 'vannerie'],
        'Textile recyclé'  => ['tissus recyclés', 'نسيج معاد تدويره', 'recycled textile'],

        /* Technique */
        'Martelé'          => ['martelé', 'martelee', 'مطروق', 'hammered'],
        'Ciselé'           => ['ciselé', 'منقوش', 'chiselled'],
        'Gravé'            => ['gravé', 'محفور', 'engraved'],
        'Brodé'            => ['brodé', 'broderie', 'randa', 'مطرز', 'طرز', 'embroidered'],
        'Tissé à la main'  => ['tissé à la main', 'منسوج يدويا', 'hand woven', 'handwoven'],
        'Tissé'            => ['tissé', 'منسوج', 'woven'],
        'Tressé'           => ['tressé', 'مضفور', 'braided', 'vannerie'],
        'Sculpté'          => ['sculpté', 'منحوت', 'carved'],
        'Peint à la main'  => ['peint à la main', 'مرسوم يدويا', 'hand painted'],
        'Tanné'            => ['tanné', 'مدبوغ', 'tanned'],
        'Cousu à la main'  => ['cousu à la main', 'مخيط يدويا', 'hand stitched'],
        'Fait main'        => ['fait main', 'صناعة يدوية', 'handmade', 'artisanal'],

        /* Valeurs dont le mot français EST le mot cherché : seules les
           variantes arabe et anglaise ajoutent quelque chose. */
        'Robe'             => ['robe', 'فستان', 'dress'],
        'Veste'            => ['veste', 'manteau', 'سترة', 'jacket'],
        'Gel'              => ['gel', 'جل'],
        'Tissu'            => ['tissu', 'قماش', 'fabric'],
        'Spray'            => ['spray', 'بخاخ'],
        'Pyjama'           => ['pyjama', 'بيجامة', 'pyjamas'],

        /* Style */
        'Traditionnel'     => ['traditionnel', 'تقليدي', 'traditional', 'beldi'],
        'Contemporain'     => ['contemporain', 'moderne', 'عصري', 'contemporary', 'modern'],
        'Vintage'          => ['vintage', 'عتيق', 'ancien'],
    ],


    /* ── SYNONYMES DÉRIVÉS DU NOM (D4) ──────────────────────────────────
       Une matière première n'est pas un type. « argan » vivait dans les
       synonymes du type « Huile » et tombait donc sur les 56 huiles du
       catalogue : une huile de coco était trouvable comme argan, et chercher
       « argan » rendait des noyaux d'abricot avant les vraies. Retiré.

       Mais un client arabophone tape « أركان », que l'index translittère en
       `arkan`, quand la fiche s'appelle « Huile d'Argan » — donc `argan`. Deux
       chaînes différentes pour le même produit, et zéro résultat.

       D'où cette source : la clé doit apparaître DANS LE NOM du produit, à
       limites de mot, et alors seulement les mots de la liste lui sont
       attachés. C'est la même règle que l'extraction des caractéristiques —
       n'écrire que ce que le produit dit de lui-même — appliquée à la couche
       invisible.

       UNE SEULE ENTRÉE POUR L'INSTANT, et c'est délibéré : le motif est écrit,
       et chaque ajout demande de vérifier ce qu'il ramasse. */
    'name_synonyms' => [
        'argan' => ['argan', 'arkan', 'أركان', 'argane'],
    ],
    /* ── L'HÉRITAGE PAR CATÉGORIE (§7, R4) ──────────────────────────────
       Les synonymes d'une catégorie descendent sur ses produits. C'est le
       niveau « Category / Universe / SuperTag » de l'héritage du CPS, et
       c'est la seule chose que la couche produit ne pouvait pas dire.

       RIEN QUI AFFIRME. Pas de « bio », pas de « naturel », pas d'« équitable » :
       un mot qu'un client cherche n'est pas un mot qu'on peut promettre. Ces
       listes ne contiennent que des noms de rayon et leurs équivalents. */
    'category_synonyms' => [
        /* les six métiers */
        211 => ['cosmétique', 'soin', 'beauté', 'مستحضرات', 'عناية', 'تجميل', 'cosmetics', 'skincare'],
        212 => ['habillement', 'vêtement traditionnel', 'ملابس', 'لباس تقليدي', 'traditional clothing'],
        213 => ['artisanat', 'objet artisanal', 'صناعة تقليدية', 'حرف', 'handicraft'],
        192 => ['terroir', 'produit du terroir', 'alimentaire', 'منتجات مجالية', 'أغذية', 'food'],
        190 => ['maroquinerie', 'cuir', 'جلد', 'جلدية', 'leather goods'],
        191 => ['bijouterie', 'bijou', 'مجوهرات', 'حلي', 'jewellery'],

        /* les deux catégories de lancement du §17 */
        133 => ['dinanderie', 'métal', 'cuivre', 'نحاس', 'معادن', 'metalwork'],
        134 => ['tapis', 'zerbia', 'زربية', 'زرابي', 'rug', 'carpet'],

        /* les univers territoriaux — le lieu descend sur ses produits */
        195 => ['Boujaad', 'Boujad', 'بجعد', 'tapis de Bejaad'],
        196 => ['Zemmour', 'Khemisset', 'الخميسات', 'زمور'],
        197 => ['Azilal', 'أزيلال'],
        198 => ['Beni Ouarain', 'Beni Ourain', 'بني وارين'],
        199 => ['Taznakht', 'Taznaght', 'تازناخت'],

        /* les deux familles que le §17 n'a pas — phase 8 */
        214 => ['bain', 'hammam', 'حمّام', 'bath'],
        215 => ['épicerie', 'saveurs', 'مأكولات', 'أطعمة', 'grocery'],

        /* les familles commerciales du §5 */
        203 => ['tapis & textile', 'textile', 'نسيج', 'زرابي'],
        204 => ['maison', 'décoration', 'بيت', 'ديكور', 'home decor'],
        205 => ['art de la table', 'فن المائدة', 'tableware'],
        206 => ['luminaire', 'إنارة', 'lighting'],
        207 => ['mode', 'accessoire', 'أزياء', 'إكسسوارات', 'fashion'],
        208 => ['mobilier', 'أثاث', 'furniture'],
        209 => ['cadeau', 'coffret', 'هدايا', 'gift'],
        210 => ['pièce signature', 'قطع مميزة', 'signature piece'],
    ],

    /* ── EXCLUSIONS D'HÉRITAGE (R8) ─────────────────────────────────────
       Un mot que ce produit précis ne doit PAS recevoir, quoi qu'en dise sa
       catégorie ou ses valeurs. Vide aujourd'hui : le mécanisme existe parce
       que le CPS le demande, et se remplit quand un cas réel se présente.
       `id_product => [mots]`. */
    'inherit_exclude' => [
    ],

    /* ── LE SCHÉMA D'ATTRIBUTS PAR CATÉGORIE (R7, §16-5, §13 étape 2) ────
       « La catégorie choisie détermine les attributs proposés. » Déclaré ici,
       et pas dans une table : une table vide est une dette, et ce schéma est
       du référentiel, pas de la donnée client.

       `features` : les caractéristiques qui ont un sens dans ce rayon.
       `types`    : les valeurs de Type qui y appartiennent.

       Ce que ça achète tout de suite : `audit-schema.php` lit le catalogue
       contre ce schéma et sort la liste des produits dont le Type n'appartient
       pas à leur rayon — c'est-à-dire les erreurs de classement, trouvées par
       recoupement de deux mesures indépendantes. */
    'category_schema' => [
        211 => [ /* العناية والجمال — Beauté & Soin */
            'features' => ['Type'],
            'types' => ['Savon', 'Crème', 'Sérum', 'Shampoing', 'Masque', 'Baume', 'Gel',
                        'Gommage', 'Spray', 'Parfum', 'Déodorant', 'Poudre', 'Henné',
                        'Eau florale', 'Huile', 'Coffret', 'Plantes séchées'],
        ],
        192 => [ /* المنتجات المجالية — Terroir */
            'features' => ['Type'],
            /* Poudre est ici ET en beauté : « Gingembre en poudre » et le
               ghassoul sont deux poudres, et aucun rayon ne ment. */
            'types' => ['Miel', 'Huile', 'Épices', 'Couscous', 'Céréales', 'Dattes', 'Thé',
                        'Café', 'Confiture', 'Vinaigre', 'Pâte à tartiner', 'Plantes séchées',
                        'Poudre', 'Coffret'],
        ],
        212 => [ /* الأزياء التقليدية — Habillement traditionnel */
            'features' => ['Type', 'Matière', 'Technique', 'Style'],
            'types' => ['Djellaba', 'Caftan', 'Takchita', 'Gandoura', 'Hayk', 'Qamis',
                        'Kimono', 'Robe', 'Veste', 'Foulard', 'Babouche', 'Ensemble',
                        'Pyjama', 'Tissu', 'Ceinture'],
        ],
        190 => [ /* الجلد — Cuir */
            'features' => ['Type', 'Matière', 'Technique', 'Style'],
            'types' => ['Sac', 'Pochette', 'Ceinture', 'Babouche', 'Coffret'],
        ],
        191 => [ /* المجوهرات — Bijoux */
            'features' => ['Type', 'Matière', 'Technique', 'Style'],
            'types' => ['Bracelet', 'Collier', 'Chaîne', 'Bague', 'Boucles d’oreilles', 'Bijou'],
        ],
        213 => [ /* صناعة تقليدية — Artisanat & Objets */
            'features' => ['Type', 'Matière', 'Technique', 'Style', 'Origine'],
            'types' => ['Tapis', 'Hanbel', 'Zerbia', 'Boucherouite', 'Tapis en cuir', 'Coussin', 'Couverture', 'Nappe', 'Plateau',
                        'Miroir', 'Lampe', 'Applique', 'Mug', 'Gobelet', 'Gourde', 'Bol',
                        'Poterie', 'Sculpture', 'Panier', 'Théière', 'Coffret'],
        ],
        /* les deux catégories de lancement du §17 */
        133 => [ /* فن المعادن — Dinanderie */
            'features' => ['Type', 'Matière', 'Technique', 'Origine', 'Style'],
            'types' => ['Théière', 'Plateau', 'Mug', 'Gobelet', 'Gourde', 'Miroir', 'Lampe',
                        'Applique', 'Bol', 'Coffret', 'Bracelet'],
        ],
        134 => [ /* فن الزربية — Tapis */
            'features' => ['Type', 'Matière', 'Technique', 'Origine', 'Style'],
            'types' => ['Tapis', 'Hanbel', 'Zerbia', 'Boucherouite', 'Tapis en cuir', 'Couverture', 'Coussin'],
        ],
    ],
    /* ── ÉCARTÉS, ET POURQUOI. À relire avant d'ajouter un motif. ────────
       `or`          16 produits, tous « doré à l'or », « plaqué or »,
                     « particules d'or ». Écrire Matière = Or sur un argent
                     doré, c'est une affirmation fausse sur la fiche.
       `table`       37 produits, tous « à votre table », « table d'appoint »,
                     « nappe de table ». Jamais l'objet vendu.
       `plat`        4 produits, tous « vos plats », « plat principal ».
       `artisanal`   297 produits — c'est un adjectif de qualité, pas une
                     technique. En déduire « Fait main » serait déduire une
                     affirmation d'un mot de vente.
       `rabat`       3 sur 4 sont « poches à rabat », « fermeture à rabat ».
                     Exactement le piège de `set` dans « Khemisset ».
       `atlas`       « Magie de l'Atlas », « montagnes de l'Atlas » : un nom
       `sahara`      commercial ou un paysage, pas un lieu de fabrication.
       `amande`      « Huile d'Amande », « Jellaba Vert Amande », « Caftan
       `abricot`     couleur abricot » : le même mot est un produit, un
                     ingrédient et une couleur. La valeur « Fruits secs » a
                     été retirée après lecture de ses 14 produits — 11 étaient
                     faux. Le doute reste doute.
       `olive`       « Huile de Romarin & Olive », « Jellaba Vert Olive » :
                     2 faux sur 3. La valeur a été retirée — un seul produit
                     réel ne paie pas une règle qui étiquette une jellaba.
       ordre food    « Huile de noyaux de dattes » était devenue des Dattes,
                     et « Gommage au Café » un café. Huile passe avant Dattes,
                     Gommage avant Café. Lu, pas supposé.
       `signature`   2 produits : « couleur signature », « signature secrète ».
                     Le §17 la demande ; le catalogue ne la dit pas. Non écrite.
       `berbère`     65 produits, mais c'est un autre axe que Traditionnel /
                     Contemporain, et une caractéristique ne porte qu'une
                     valeur. Laissé à l'arbitrage du propriétaire. */
];
