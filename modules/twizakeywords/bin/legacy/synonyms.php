<?php
/**
 * Phase 2 — la couche de recherche invisible, avec les tags natifs.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  AUCUNE TABLE NOUVELLE. `ps_tag` EXISTE ET ÉTAIT VIDE : 0 LIGNE.       │
 * │                                                                        │
 * │  Le CPS demande des synonymes multilingues indexés mais jamais         │
 * │  affichés (§6, R9, T05, T06). Les tags PrestaShop sont exactement      │
 * │  cela ici : mesuré, le thème `twiza` ne les rend nulle part — zéro     │
 * │  occurrence dans ses gabarits. Ce n'est pas une promesse, c'est un     │
 * │  fait vérifiable sur le thème.                                         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * LES SYNONYMES VIENNENT DES CARACTÉRISTIQUES, PAS DE L'INSPIRATION.
 *
 * Chaque produit reçoit les variantes des valeurs que la phase 1 lui a
 * réellement attribuées — son Origine, son Type, sa Matière, sa Technique.
 * Un produit sans Origine ne reçoit aucun synonyme d'origine. La couche
 * invisible ne peut donc rien affirmer que la couche structurée n'affirme
 * déjà.
 *
 * ET RIEN QUE LE CPS SUGGÈRE MAIS QUE LES DONNÉES NE PORTENT PAS.
 * « Hanbel », « flatweave » et « Fez copper » sont dans le CPS ; aucun
 * produit ici n'est un Hanbel ni ne vient de Fès. Les ajouter rendrait
 * trouvables des produits qui ne le sont pas.
 *
 * `--apply` pour écrire.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

$apply = in_array('--apply', $argv, true);
$db = Db::getInstance();
$P = _DB_PREFIX_;

/* Toutes les variantes vont dans TOUTES les langues : un visiteur du site
   arabe tape parfois en latin, et l'index de recherche est par langue. */
$LANGS = [1, 2, 3];

/** Valeur de caractéristique (libellé français) => ses variantes. */
$synonyms = [
    /* Origine — translittérations courantes, latines et arabes */
    'Boujaad'          => ['Boujaad', 'Boujad', 'Bouajaad', 'Boujâd', 'بجعد', 'بوجعد'],
    'Khémisset'        => ['Khemisset', 'Khémisset', 'Khmisset', 'الخميسات', 'خميسات', 'Zemmour', 'زمور'],
    'Azilal'           => ['Azilal', 'Azilale', 'أزيلال'],
    'Beni Ouarain'     => ['Beni Ouarain', 'Beni Ourain', 'Béni Ouarain', 'Beniourain', 'بني وارين', 'بني ورين'],
    'Taznakht'         => ['Taznakht', 'Taznaght', 'Tazenakht', 'تازناخت'],

    /* Type */
    'Tapis'            => ['tapis', 'zerbia', 'زربية', 'rug', 'carpet', 'Moroccan rug'],
    'Boucherouite'     => ['Boucherouite', 'Boucharouite', 'Bouchrouit', 'بوشرويط'],
    'Théière'          => ['théière', 'theiere', 'cafetière', 'إبريق', 'براد', 'teapot'],
    'Bracelet'         => ['bracelet', 'سوار', 'cuff bracelet'],
    'Mug'              => ['mug', 'tasse', 'كوب', 'كأس'],
    'Gobelet'          => ['gobelet', 'قدح', 'cup'],
    'Gourde'           => ['gourde', 'bouteille', 'قنينة', 'قارورة', 'flask', 'water bottle'],
    'Coffret'          => ['coffret', 'طقم', 'gift set'],

    /* Matière */
    'Cuivre'           => ['cuivre', 'نحاس', 'copper', 'dinanderie'],
    'Textile recyclé'  => ['tissus recyclés', 'نسيج معاد تدويره', 'recycled textile'],

    /* Technique */
    'Martelé'          => ['martelé', 'martelee', 'مطروق', 'hammered'],
    'Tissé à la main'  => ['tissé à la main', 'منسوج يدويا', 'hand woven', 'handwoven'],
];

/* Ce que la phase 1 a réellement attribué, relu depuis la base. */
$rows = (array) $db->executeS(
    "SELECT fp.id_product, vl.value
       FROM `{$P}feature_product` fp
       JOIN `{$P}feature_value_lang` vl
            ON vl.id_feature_value = fp.id_feature_value AND vl.id_lang = 2
      WHERE fp.id_feature IN (4, 5, 6, 7)
      ORDER BY fp.id_product");

$byProduct = [];

foreach ($rows as $row) {
    $value = (string) $row['value'];

    if (!isset($synonyms[$value])) {
        printf("  ⚠ aucune liste de synonymes pour « %s »\n", $value);

        continue;
    }

    foreach ($synonyms[$value] as $word) {
        $byProduct[(int) $row['id_product']][$word] = $word;
    }
}

printf("%d produit(s) concernés\n\n", count($byProduct));

$written = 0;
$already = 0;

foreach ($byProduct as $idProduct => $words) {
    $words = array_values($words);
    $existing = (int) $db->getValue(
        "SELECT COUNT(*) FROM `{$P}product_tag` WHERE id_product = " . (int) $idProduct);

    printf("  %-5s %2d synonyme(s) %s : %s\n", $idProduct, count($words),
        $existing > 0 ? '(déjà ' . $existing . ' tag(s))' : '',
        implode(' · ', array_slice($words, 0, 6)) . (count($words) > 6 ? ' …' : ''));

    if ($existing > 0) {
        $already += $existing;

        continue;
    }

    if (!$apply) {
        $written += count($words) * count($LANGS);

        continue;
    }

    foreach ($LANGS as $idLang) {
        /* `addTags` crée le tag s'il manque et fait la liaison. Il ne
           duplique pas une liaison déjà présente. */
        Tag::addTags($idLang, (int) $idProduct, $words, ',');
    }

    $written += count($words) * count($LANGS);
}

printf("\n%s : %d liaison(s) %s, %d déjà en place\n",
    $apply ? 'ÉCRIT' : 'SIMULATION', $written,
    $apply ? 'écrites' : 'à écrire', $already);
