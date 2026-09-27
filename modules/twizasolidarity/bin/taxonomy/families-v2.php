<?php
/**
 * LES HUIT ÉTIQUETTES PRINCIPALES (Super Tags, CPS §5) SUR LE CATALOGUE D'AUJOURD'HUI.
 *
 * Phase 4 (`supertags.php`) a créé les huit familles sous « Familles
 * commerciales » (202) et y a rangé les produits par Type — mais sa table ne
 * connaissait que les 8 Types des 16 produits de l'époque. À 910 produits et
 * 64 Types, « Tapis & Textile » en comptait 6 et « Cadeaux & Coffrets » 2.
 *
 * Ce script refait la cartographie sur les 64 Types, et applique la règle
 * « Cadeaux » que le propriétaire a déléguée (2026-09-27 : « قرر أنت ما يصلح
 * هدية »). Il n'ÉCRIT QUE des rattachements `category_product` ; il n'en retire
 * aucun, et note chacun de ceux qu'il crée dans `families-v2.applied.json`.
 *
 * LA RÈGLE CADEAU, ET POURQUOI
 *   un cadeau s'offre sans connaître la taille, le goût alimentaire ni la
 *   pièce de l'autre, et se transporte :
 *     · tout Coffret, et tout produit dont le NOM dit coffret, pack, kit,
 *       boîte ou cadeau — le vendeur l'a composé pour être offert — dans la
 *       même fourchette de prix (« Pack Céréales » à 20 DH est un consommable) ;
 *     · bijoux, parfums, foulards, babouches, pochettes et sacs ;
 *     · les objets d'art de la table et de décoration qui tiennent dans une
 *       main : théière, mug, gobelet, gourde, bol, plateau, panier,
 *       sculpture, poterie, lampe, coussin ;
 *     · et seulement entre 50 et 1 500 DH — sous 50 DH l'objet est un
 *       consommable, au-dessus c'est un achat pour soi ou une pièce.
 *   Exclus exprès : les vêtements (taille), les tapis (pièce, prix), les
 *   denrées de base. Un produit que la règle manque se rattache à la main,
 *   depuis l'écran des étiquettes.
 *
 * PIÈCES SIGNATURE : seulement Style = Vintage, qui est une donnée. « Pièce
 * unique » ou « édition limitée » sont des affirmations, et ne se déduisent
 * pas d'un prix.
 *
 * MOBILIER : aucun Type du catalogue n'en est. L'étiquette reste vide, et un
 * bandeau ne montre jamais une étiquette vide.
 *
 *   php bin/taxonomy/families-v2.php              aperçu
 *   php bin/taxonomy/families-v2.php --apply      écrit
 *   php bin/taxonomy/families-v2.php --rollback   retire exactement ce que --apply a écrit
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
chdir('/home/u811419378/domains/twiza.pro/public_html');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

$apply = in_array('--apply', $argv, true);
$rollback = in_array('--rollback', $argv, true);
$db = Db::getInstance();
$P = _DB_PREFIX_;
$ledger = __DIR__ . '/families-v2.applied.json';

const TYPE_FEATURE = 7;
const STYLE_FEATURE_NAME = 'Style';

$family = [
    'tapis-textile' => 203, 'maison-deco' => 204, 'art-de-la-table' => 205, 'luminaires' => 206,
    'mode-accessoires' => 207, 'mobilier' => 208, 'cadeaux-coffrets' => 209, 'pieces-signature' => 210,
];

if ($rollback) {
    $done = is_file($ledger) ? (array) json_decode((string) file_get_contents($ledger), true) : [];
    $n = 0;

    foreach ((array) ($done['links'] ?? []) as [$idCategory, $idProduct]) {
        $n += $db->delete('category_product',
            'id_category = ' . (int) $idCategory . ' AND id_product = ' . (int) $idProduct) ? 1 : 0;
    }

    if (is_file($ledger)) {
        rename($ledger, $ledger . '.rolled-back-' . date('Ymd-His'));
    }

    printf("%d rattachement(s) retiré(s)\n", $n);
    exit(0);
}

/* Type → familles, d'après le tableau du §5 appliqué aux 64 Types réels. */
$map = [
    'tapis-textile' => ['Tapis', 'Boucherouite', 'Couverture', 'Coussin', 'Nappe', 'Tissu'],
    'maison-deco' => ['Tapis', 'Boucherouite', 'Coussin', 'Couverture', 'Panier', 'Sculpture', 'Poterie', 'Lampe'],
    'art-de-la-table' => ['Théière', 'Mug', 'Gobelet', 'Gourde', 'Plateau', 'Bol', 'Nappe'],
    'luminaires' => ['Lampe'],
    'mode-accessoires' => ['Djellaba', 'Caftan', 'Ensemble', 'Robe', 'Veste', 'Gandoura', 'Kimono', 'Takchita',
        'Qamis', 'Foulard', 'Babouche', 'Ceinture', 'Sac', 'Pochette', 'Collier', 'Bracelet', 'Bijou', 'Chaîne',
        'Bague', 'Hayk', 'Pyjama'],
];

$giftTypes = ['Collier', 'Bracelet', 'Bijou', 'Chaîne', 'Bague', 'Parfum', 'Foulard', 'Babouche', 'Pochette', 'Sac',
    'Théière', 'Mug', 'Gobelet', 'Gourde', 'Bol', 'Plateau', 'Panier', 'Sculpture', 'Poterie', 'Lampe', 'Coussin'];
const GIFT_MIN = 50;
const GIFT_MAX = 1500;
const GIFT_NAME = '/\b(coffret|pack|kit|bo[iî]te|cadeau)\b/iu';

$products = (array) $db->executeS(
    "SELECT p.id_product, p.price, pl.name,
            (SELECT vl.value FROM `{$P}feature_product` fp
               JOIN `{$P}feature_value_lang` vl ON vl.id_feature_value = fp.id_feature_value AND vl.id_lang = 2
              WHERE fp.id_product = p.id_product AND fp.id_feature = " . TYPE_FEATURE . " LIMIT 1) AS type,
            (SELECT vl.value FROM `{$P}feature_product` fp
               JOIN `{$P}feature_lang` fl ON fl.id_feature = fp.id_feature AND fl.id_lang = 2 AND fl.name = '" . STYLE_FEATURE_NAME . "'
               JOIN `{$P}feature_value_lang` vl ON vl.id_feature_value = fp.id_feature_value AND vl.id_lang = 2
              WHERE fp.id_product = p.id_product LIMIT 1) AS style
       FROM `{$P}product` p
       JOIN `{$P}product_lang` pl ON pl.id_product = p.id_product AND pl.id_lang = 2 AND pl.id_shop = 1
      WHERE p.active = 1");

$wanted = [];
$why = [];

foreach ($products as $row) {
    $id = (int) $row['id_product'];
    $type = (string) $row['type'];
    $price = (float) $row['price'];

    foreach ($map as $slug => $types) {
        if (in_array($type, $types, true)) {
            $wanted[$family[$slug]][$id] = true;
        }
    }

    $inRange = $price >= GIFT_MIN && $price <= GIFT_MAX;
    $namedGift = $inRange && preg_match(GIFT_NAME, (string) $row['name']) === 1;

    if ($type === 'Coffret' || $namedGift
        || (in_array($type, $giftTypes, true) && $inRange)) {
        $wanted[$family['cadeaux-coffrets']][$id] = true;
        $why[$id] = $type === 'Coffret' ? 'coffret' : ($namedGift ? 'nom' : 'type+prix');
    }

    if ((string) $row['style'] === 'Vintage') {
        $wanted[$family['pieces-signature']][$id] = true;
    }
}

$done = ['links' => []];

if ($apply && is_file($ledger)) {
    $done = (array) json_decode((string) file_get_contents($ledger), true) + $done;
}

$names = array_flip($family);
printf("%s\n\n", $apply ? 'APPLIQUÉ' : 'APERÇU — rien n\'est écrit (--apply pour écrire)');

foreach ($family as $slug => $idCategory) {
    $targets = array_keys($wanted[$idCategory] ?? []);
    $existing = array_map('intval', array_column((array) $db->executeS(
        "SELECT id_product FROM `{$P}category_product` WHERE id_category = $idCategory"), 'id_product'));
    $new = array_values(array_diff($targets, $existing));

    if ($apply) {
        $position = (int) $db->getValue(
            "SELECT IFNULL(MAX(position), -1) + 1 FROM `{$P}category_product` WHERE id_category = $idCategory");

        foreach ($new as $idProduct) {
            $db->insert('category_product', [
                'id_category' => $idCategory, 'id_product' => $idProduct, 'position' => $position++,
            ]);
            $done['links'][] = [$idCategory, $idProduct];
        }
    }

    printf("  %-18s cat=%d  déjà %4d  règle %4d  %s %4d\n", $slug, $idCategory,
        count($existing), count($targets), $apply ? 'ajoutés' : 'à ajouter', count($new));
}

$reasons = array_count_values($why);
printf("\ncadeaux : %d par Type Coffret, %d par le nom, %d par Type et prix (%d–%d DH)\n",
    $reasons['coffret'] ?? 0, $reasons['nom'] ?? 0, $reasons['type+prix'] ?? 0, GIFT_MIN, GIFT_MAX);

if ($apply) {
    file_put_contents($ledger, json_encode($done) . "\n");
    Category::regenerateEntireNtree();
    Hook::exec('actionCategoryUpdate', ['category' => new Category($family['cadeaux-coffrets'])]);
    echo "arbre régénéré ; ledger : $ledger\n";
}
