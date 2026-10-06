<?php
/**
 * Phase 3 — les Univers, comme branche de l'arbre des catégories.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  PRESTASHOP IMPLÉMENTE DÉJÀ LA RELATION QUE DEMANDE LE §9.             │
 * │                                                                        │
 * │  « 1 Univers principal + 0..N Univers secondaires » EST                │
 * │  `id_category_default` + `category_product`. Aucun objet nouveau n'est │
 * │  nécessaire pour la forme ; seulement des catégories et une règle.     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * CE SCRIPT NE TOUCHE PAS `id_category_default`, DÉLIBÉRÉMENT.
 *
 * Le rendre égal à l'Univers territorial serait exactement ce que le CPS
 * appelle `primary_universe` — et cela déplacerait l'URL canonique et le fil
 * d'Ariane de chaque produit d'une boutique en ligne. C'est une décision de
 * propriétaire, pas un effet de bord de script. Les Univers sont donc
 * ajoutés en catégories SECONDAIRES : le produit apparaît dans son Univers,
 * son adresse ne bouge pas.
 *
 * LES UNIVERS TERRITORIAUX VIENNENT DE LA PHASE 1. Chaque valeur « Origine »
 * réellement attribuée devient un Univers, et le produit qui la porte y
 * entre. Aucun produit n'est rangé dans un Univers que ses données ne
 * désignent pas.
 *
 * LES UNIVERS TRANSVERSAUX SONT CRÉÉS VIDES. « TWIZA Design » et
 * « TWIZA Gift » sont de la curation : décider qu'un tapis est « Design »
 * est un jugement commercial que ce script n'a pas à rendre.
 *
 * `--apply` pour écrire.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

$apply = in_array('--apply', $argv, true);
$db = Db::getInstance();
$P = _DB_PREFIX_;
$LANGS = [1 => 'en', 2 => 'fr', 3 => 'ar'];

/* La branche s'accroche à « السوق » (2), la racine marchande de la boutique. */
$ROOT = 2;

$branch = [
    'name' => ['fr' => 'Nos Univers', 'ar' => 'عوالمنا', 'en' => 'Our Universes'],
    'slug' => 'nos-univers',
];

/* Territoriaux : la clé est la valeur « Origine » écrite par la phase 1. */
$territorial = [
    'Boujaad'      => ['fr' => 'Tapis de Boujaad',       'ar' => 'زرابي بجعد',          'en' => 'Boujaad rugs',       'slug' => 'univers-boujaad'],
    'Khémisset'    => ['fr' => 'Tissage Zemmour – Khémisset', 'ar' => 'نسيج زمّور – الخميسات', 'en' => 'Zemmour – Khemisset weaving', 'slug' => 'univers-zemmour-khemisset'],
    'Azilal'       => ['fr' => 'Tapis d’Azilal',         'ar' => 'زرابي أزيلال',        'en' => 'Azilal rugs',        'slug' => 'univers-azilal'],
    'Beni Ouarain' => ['fr' => 'Tapis Beni Ouarain',     'ar' => 'زرابي بني وارين',    'en' => 'Beni Ouarain rugs',  'slug' => 'univers-beni-ouarain'],
    'Taznakht'     => ['fr' => 'Tapis de Taznakht',      'ar' => 'زرابي تازناخت',      'en' => 'Taznakht rugs',      'slug' => 'univers-taznakht'],
];

/* Transversaux : créés, et laissés vides. */
$transversal = [
    ['fr' => 'TWIZA Design', 'ar' => 'تويزا ديزاين', 'en' => 'TWIZA Design', 'slug' => 'twiza-design'],
    ['fr' => 'TWIZA Gift',   'ar' => 'تويزا للهدايا', 'en' => 'TWIZA Gift',   'slug' => 'twiza-gift'],
];

/** Crée la catégorie si son slug français n'existe pas déjà. */
$category = static function (array $def, int $parent) use ($db, $P, $LANGS, $apply): int {
    $existing = (int) $db->getValue(
        "SELECT c.id_category FROM `{$P}category` c
           JOIN `{$P}category_lang` cl ON cl.id_category = c.id_category AND cl.id_lang = 2
          WHERE cl.link_rewrite = '" . pSQL($def['slug']) . "'");

    if ($existing > 0) {
        return $existing;
    }

    if (!$apply) {
        return 0;
    }

    $c = new Category();
    $c->id_parent = $parent;
    $c->active = 1;

    foreach ($LANGS as $idLang => $iso) {
        $c->name[$idLang] = $def[$iso] ?? $def['fr'];
        $c->link_rewrite[$idLang] = $def['slug'];
    }

    $c->add();

    return (int) $c->id;
};

$idBranch = $category($branch + ['fr' => $branch['name']['fr'], 'ar' => $branch['name']['ar'], 'en' => $branch['name']['en']], $ROOT);
printf("branche « عوالمنا » : %s\n\n", $idBranch ?: '(à créer)');

/* Quels produits portent quelle Origine — relu depuis la base. */
$origins = [];

foreach ((array) $db->executeS(
    "SELECT fp.id_product, vl.value
       FROM `{$P}feature_product` fp
       JOIN `{$P}feature_value_lang` vl
            ON vl.id_feature_value = fp.id_feature_value AND vl.id_lang = 2
      WHERE fp.id_feature = 6") as $row) {
    $origins[(string) $row['value']][] = (int) $row['id_product'];
}

$made = 0;
$linked = 0;

foreach ($territorial as $origin => $def) {
    $id = $category($def, $idBranch ?: $ROOT);
    $products = $origins[$origin] ?? [];

    printf("  %-14s cat=%-5s %d produit(s) : %s\n", $origin, $id ?: '—',
        count($products), implode(', ', $products));

    if ($id > 0) { ++$made; }

    foreach ($products as $idProduct) {
        $already = (int) $db->getValue(
            "SELECT COUNT(*) FROM `{$P}category_product`
              WHERE id_category = $id AND id_product = $idProduct");

        if ($already > 0 || $id < 1) {
            continue;
        }

        if ($apply) {
            $position = (int) $db->getValue(
                "SELECT IFNULL(MAX(position), -1) + 1 FROM `{$P}category_product`
                  WHERE id_category = $id");

            $db->insert('category_product', [
                'id_category' => $id,
                'id_product' => $idProduct,
                'position' => $position,
            ]);
        }

        ++$linked;
    }
}

echo "\n  transversaux (créés vides — la curation est une décision) :\n";

foreach ($transversal as $def) {
    $id = $category($def, $idBranch ?: $ROOT);
    printf("    %-16s cat=%s\n", $def['fr'], $id ?: '(à créer)');
}

printf("\n%s : %d univers territoriaux, %d rattachement(s) produit\n",
    $apply ? 'ÉCRIT' : 'SIMULATION', $made, $linked);

if ($apply) {
    Category::regenerateEntireNtree();
    echo "arbre des catégories régénéré\n";
}
