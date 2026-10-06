<?php
/**
 * Phase 4 — les Super Tags / familles commerciales.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ET LÀ ENCORE, AUCUN OBJET NOUVEAU — APRÈS L'AVOIR PESÉ.               │
 * │                                                                        │
 * │  Le §5 demande : une relation Many-to-Many directe au produit, des     │
 * │  pages d'entrée visibles, et la possibilité d'être un filtre. Une      │
 * │  catégorie PrestaShop est exactement cela, et apporte en plus l'URL,   │
 * │  le SEO, la pagination et la recherche à facettes sans une ligne.      │
 * │                                                                        │
 * │  La séparation que le principe n°2 exige — métier ≠ merchandising —    │
 * │  est structurelle ici : une branche distincte de l'arbre, jamais       │
 * │  sous-catégorie d'un métier, donc jamais mêlée à ses facettes.         │
 * │                                                                        │
 * │  UN VRAI OBJET SE JUSTIFIERA le jour où un Super Tag portera un champ  │
 * │  qu'une catégorie n'a pas : une icône de carte, un ordre de            │
 * │  merchandising indépendant de l'arbre, une règle d'éligibilité.        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * LA CARTOGRAPHIE VIENT DU CPS LUI-MÊME, PAS DE MOI.
 *
 * §5 donne le tableau : « Maison & Décoration → miroirs, vases, paniers,
 * TAPIS » ; « Art de la table → plateaux, bols, services » ; « Mode &
 * Accessoires → sacs, BIJOUX ». On applique ce tableau au Type écrit par la
 * phase 1. Un produit sans Type ne reçoit aucune famille.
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
$ROOT = 2;

$branch = [
    'fr' => 'Familles commerciales', 'ar' => 'العائلات التجارية',
    'en' => 'Commercial families', 'slug' => 'familles-commerciales',
];

/* Les huit du §17, dans son ordre. */
$families = [
    'tapis-textile'    => ['fr' => 'Tapis & Textile',     'ar' => 'الزرابي والنسيج',    'en' => 'Rugs & Textile'],
    'maison-deco'      => ['fr' => 'Maison & Décoration', 'ar' => 'البيت والديكور',      'en' => 'Home & Decoration'],
    'art-de-la-table'  => ['fr' => 'Art de la table',     'ar' => 'فنّ المائدة',          'en' => 'Tableware'],
    'luminaires'       => ['fr' => 'Luminaires',          'ar' => 'الإنارة',              'en' => 'Lighting'],
    'mode-accessoires' => ['fr' => 'Mode & Accessoires',  'ar' => 'الأزياء والإكسسوارات', 'en' => 'Fashion & Accessories'],
    'mobilier'         => ['fr' => 'Mobilier',            'ar' => 'الأثاث',               'en' => 'Furniture'],
    'cadeaux-coffrets' => ['fr' => 'Cadeaux & Coffrets',  'ar' => 'الهدايا والأطقم',     'en' => 'Gifts & Sets'],
    'pieces-signature' => ['fr' => 'Pièces Signature',    'ar' => 'قطع مميّزة',           'en' => 'Signature pieces'],
];

/* Type (phase 1) → familles, d'après le tableau du §5. */
$map = [
    'Tapis'        => ['tapis-textile', 'maison-deco'],
    'Boucherouite' => ['tapis-textile', 'maison-deco'],
    'Théière'      => ['art-de-la-table'],
    'Mug'          => ['art-de-la-table'],
    'Gobelet'      => ['art-de-la-table'],
    'Gourde'       => ['art-de-la-table'],
    'Coffret'      => ['art-de-la-table', 'cadeaux-coffrets'],
    'Bracelet'     => ['mode-accessoires'],
];

$category = static function (array $def, string $slug, int $parent) use ($db, $P, $LANGS, $apply): int {
    $existing = (int) $db->getValue(
        "SELECT c.id_category FROM `{$P}category` c
           JOIN `{$P}category_lang` cl ON cl.id_category = c.id_category AND cl.id_lang = 2
          WHERE cl.link_rewrite = '" . pSQL($slug) . "'");

    if ($existing > 0 || !$apply) {
        return $existing;
    }

    $c = new Category();
    $c->id_parent = $parent;
    $c->active = 1;

    foreach ($LANGS as $idLang => $iso) {
        $c->name[$idLang] = $def[$iso];
        $c->link_rewrite[$idLang] = $slug;
    }

    $c->add();

    return (int) $c->id;
};

$idBranch = $category($branch, $branch['slug'], $ROOT);
printf("branche « العائلات التجارية » : %s\n\n", $idBranch ?: '(à créer)');

$ids = [];

foreach ($families as $slug => $def) {
    $ids[$slug] = $category($def, $slug, $idBranch ?: $ROOT);
}

/* Le Type réellement écrit par la phase 1. */
$types = [];

foreach ((array) $db->executeS(
    "SELECT fp.id_product, vl.value
       FROM `{$P}feature_product` fp
       JOIN `{$P}feature_value_lang` vl
            ON vl.id_feature_value = fp.id_feature_value AND vl.id_lang = 2
      WHERE fp.id_feature = 7") as $row) {
    $types[(int) $row['id_product']] = (string) $row['value'];
}

$linked = 0;
$perFamily = array_fill_keys(array_keys($families), 0);

foreach ($types as $idProduct => $type) {
    foreach ($map[$type] ?? [] as $slug) {
        $id = $ids[$slug] ?? 0;

        if ($id < 1) {
            continue;
        }

        ++$perFamily[$slug];

        $already = (int) $db->getValue(
            "SELECT COUNT(*) FROM `{$P}category_product`
              WHERE id_category = $id AND id_product = " . (int) $idProduct);

        if ($already > 0) {
            continue;
        }

        if ($apply) {
            $position = (int) $db->getValue(
                "SELECT IFNULL(MAX(position), -1) + 1 FROM `{$P}category_product`
                  WHERE id_category = $id");

            $db->insert('category_product', [
                'id_category' => $id,
                'id_product' => (int) $idProduct,
                'position' => $position,
            ]);
        }

        ++$linked;
    }
}

foreach ($families as $slug => $def) {
    printf("  %-18s cat=%-5s %d produit(s)%s\n", $def['fr'], $ids[$slug] ?: '—',
        $perFamily[$slug], $perFamily[$slug] === 0 ? '   ← créée vide, comme le §17 la déclare' : '');
}

printf("\n%s : %d rattachement(s)\n", $apply ? 'ÉCRIT' : 'SIMULATION', $linked);

if ($apply) {
    Category::regenerateEntireNtree();
    echo "arbre régénéré\n";
}
