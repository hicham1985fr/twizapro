<?php
/**
 * Phase 8 — LES DEUX FAMILLES QUE LE CPS N'A PAS.
 *
 * Le §17 énumère huit familles commerciales, et toutes les huit sont des
 * familles d'ARTISANAT. Mesuré sur le catalogue réel : les deux plus gros
 * blocs de la boutique sont « العناية والجمال » (253 produits) et
 * « المنتجات المجالية » (200). Aucune des huit ne les accueille.
 *
 * Ce n'est donc pas un écart d'implémentation, c'est un trou dans le cahier —
 * documenté dans TAXONOMY_CATALOGUE_REALITY.md, et refermé ici.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  RAYON ≠ FAMILLE, ET C'EST TOUT L'INTÉRÊT.                             │
 * │  211 et 192 existent déjà comme RAYONS, sous « فن المغرب » : c'est le   │
 * │  classement métier. Ce que ce script ajoute, c'est leur existence       │
 * │  comme FAMILLES COMMERCIALES, dans la branche 202 — une branche qui     │
 * │  n'est sous aucun métier, donc jamais mêlée aux facettes d'un métier.   │
 * │  Le même produit est dans les deux, et les deux disent autre chose.     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * LA CARTOGRAPHIE VIENT DE DEUX MESURES, PAS D'UNE INTUITION
 *   · d'abord le Type écrit par la phase 5, comme le §5 le fait pour les huit ;
 *   · un Type qui appartient aux DEUX rayons (Huile, Poudre, Coffret,
 *     Plantes séchées) ne décide rien : c'est alors le RAYON du produit qui
 *     tranche, et s'il ne dit ni l'un ni l'autre, le produit reste dehors.
 *
 * `--apply` pour écrire.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

$apply = in_array('--apply', $argv, true);
$V = require __DIR__ . '/vocabulary.php';
$db = Db::getInstance();
$P = _DB_PREFIX_;
$LANGS = [1 => 'en', 2 => 'fr', 3 => 'ar'];

const BRANCHE_FAMILLES = 202;
const RAYON_BEAUTE = 211;
const RAYON_TERROIR = 192;

/* Les noms sont ceux du rayon — on nomme la chose ce qu'elle est. Le slug, lui,
   est préfixé `famille-` pour que l'URL dise dans quelle branche on se trouve. */
$familles = [
    'famille-beaute-soin' => [
        'fr' => 'Beauté & Soin', 'ar' => 'العناية والجمال', 'en' => 'Beauty & Care',
        'rayon' => RAYON_BEAUTE,
    ],
    'famille-terroir' => [
        'fr' => 'Produits du terroir', 'ar' => 'المنتجات المجالية', 'en' => 'Local produce',
        'rayon' => RAYON_TERROIR,
    ],
];

/* Les Types revendiqués par les DEUX rayons : ils ne décident rien seuls. */
$ambigus = array_values(array_intersect(
    $V['category_schema'][RAYON_BEAUTE]['types'],
    $V['category_schema'][RAYON_TERROIR]['types']));

printf("Types revendiqués par les deux rayons — ils ne décident rien : %s\n\n",
    implode(' · ', $ambigus));

/* ── 1 · les deux catégories ───────────────────────────────────────────── */
$ids = [];

foreach ($familles as $slug => $def) {
    $existing = (int) $db->getValue(
        "SELECT c.id_category FROM `{$P}category` c
           JOIN `{$P}category_lang` cl ON cl.id_category = c.id_category AND cl.id_lang = 2
          WHERE cl.link_rewrite = '" . pSQL($slug) . "'");

    if ($existing > 0) {
        $ids[$slug] = $existing;
        printf("  %-22s cat=%-5s déjà en place\n", $def['fr'], $existing);

        continue;
    }

    if (!$apply) {
        $ids[$slug] = 0;
        printf("  %-22s (à créer sous %d)\n", $def['fr'], BRANCHE_FAMILLES);

        continue;
    }

    $c = new Category();
    $c->id_parent = BRANCHE_FAMILLES;
    $c->active = 1;

    foreach ($LANGS as $idLang => $iso) {
        $c->name[$idLang] = $def[$iso];
        $c->link_rewrite[$idLang] = $slug;
    }

    $c->add();
    $ids[$slug] = (int) $c->id;
    printf("  %-22s cat=%-5s CRÉÉE\n", $def['fr'], $c->id);
}

/* ── 2 · qui entre, et pourquoi ────────────────────────────────────────── */
$typeOf = [];

foreach ((array) $db->executeS(
    "SELECT fp.id_product, vl.value
       FROM `{$P}feature_product` fp
       JOIN `{$P}feature_value_lang` vl ON vl.id_feature_value = fp.id_feature_value AND vl.id_lang = 2
       JOIN `{$P}product` p ON p.id_product = fp.id_product AND p.active = 1
      WHERE fp.id_feature = (SELECT f.id_feature FROM `{$P}feature` f
                               JOIN `{$P}feature_lang` fl ON fl.id_feature = f.id_feature AND fl.id_lang = 2
                              WHERE fl.name = 'Type')") as $row) {
    $typeOf[(int) $row['id_product']] = (string) $row['value'];
}

$rayonOf = [];

foreach ((array) $db->executeS(
    "SELECT cp.id_product, cp.id_category
       FROM `{$P}category_product` cp
       JOIN `{$P}product` p ON p.id_product = cp.id_product AND p.active = 1
      WHERE cp.id_category IN (" . RAYON_BEAUTE . ', ' . RAYON_TERROIR . ')') as $row) {
    $rayonOf[(int) $row['id_product']][(int) $row['id_category']] = true;
}

$choix = [];
$par = ['famille-beaute-soin' => 0, 'famille-terroir' => 0];
$raison = ['type' => 0, 'rayon' => 0, 'sans-type' => 0];
$dehors = [];

foreach ($familles as $slug => $def) {
    $propres = array_values(array_diff($V['category_schema'][$def['rayon']]['types'], $ambigus));

    foreach ($typeOf as $idProduct => $type) {
        if (!in_array($type, $propres, true)) {
            continue;
        }

        $choix[$idProduct][$slug] = 'type';
        ++$par[$slug];
        ++$raison['type'];
    }
}

/* Les ambigus, ET les produits SANS Type : c'est le rayon qui tranche.
   Le §5 fait dériver les huit familles du Type seul, parce que pour un objet
   d'artisanat c'est le Type qui dit le rayon commercial — un tapis va en
   « Maison & Décoration ». Ici c'est l'inverse : le rayon EST le sens de la
   famille. Refuser 51 produits de beauté à l'étagère « beauté » au motif que
   leur Type n'a pas été extrait ferait une étagère fausse, alors que le rayon,
   lui, a été mesuré. */
$parRayon = static function (int $idProduct) use ($rayonOf): ?string {
    $dansBeaute = isset($rayonOf[$idProduct][RAYON_BEAUTE]);
    $dansTerroir = isset($rayonOf[$idProduct][RAYON_TERROIR]);

    if ($dansBeaute === $dansTerroir) {
        return null;   /* les deux ou aucun : le catalogue ne tranche pas */
    }

    return $dansBeaute ? 'famille-beaute-soin' : 'famille-terroir';
};

foreach ($typeOf as $idProduct => $type) {
    if (!in_array($type, $ambigus, true)) {
        continue;
    }

    $slug = $parRayon($idProduct);

    if ($slug === null) {
        $dehors[$idProduct] = $type;

        continue;
    }

    $choix[$idProduct][$slug] = 'rayon';
    ++$par[$slug];
    ++$raison['rayon'];
}

/* Les produits d'un de ces deux rayons auxquels la phase 5 n'a pas su donner
   de Type : le rayon suffit. Un produit dont le Type appartient à l'AUTRE
   rayon reste dehors — c'est une contradiction, et `audit-schema.php` la liste
   déjà ; une famille n'est pas l'endroit où on la cache. */
foreach (array_keys($rayonOf) as $idProduct) {
    if (isset($typeOf[$idProduct])) {
        continue;
    }

    $slug = $parRayon($idProduct);

    if ($slug === null) {
        continue;
    }

    $choix[$idProduct][$slug] = 'rayon-sans-type';
    ++$par[$slug];
    ++$raison['sans-type'];
}

printf("\n  par le Type          : %d rattachement(s)\n  par le rayon (ambigu): %d\n"
     . "  par le rayon (sans Type) : %d\n  laissés dehors       : %d\n",
    $raison['type'], $raison['rayon'], $raison['sans-type'], count($dehors));

foreach ($par as $slug => $n) {
    printf("  %-22s %d produit(s)\n", $familles[$slug]['fr'], $n);
}

/* ── 3 · écriture ──────────────────────────────────────────────────────── */
$écrits = 0;
$déjà = 0;

foreach ($choix as $idProduct => $slugs) {
    foreach (array_keys($slugs) as $slug) {
        $id = $ids[$slug] ?? 0;

        if ($id < 1) {
            continue;
        }

        $has = (int) $db->getValue(
            "SELECT COUNT(*) FROM `{$P}category_product`
              WHERE id_category = $id AND id_product = " . (int) $idProduct);

        if ($has > 0) {
            ++$déjà;

            continue;
        }

        if ($apply) {
            $position = (int) $db->getValue(
                "SELECT IFNULL(MAX(position), -1) + 1 FROM `{$P}category_product` WHERE id_category = $id");
            $db->insert('category_product', [
                'id_category' => $id,
                'id_product' => (int) $idProduct,
                'position' => $position,
            ]);
        }

        ++$écrits;
    }
}

printf("\n%s : %d rattachement(s) %s · %d déjà en place\n",
    $apply ? 'ÉCRIT' : 'SIMULATION', $écrits, $apply ? 'écrits' : 'à écrire', $déjà);

if ($apply) {
    Category::regenerateEntireNtree();
    echo "arbre régénéré\n";
}

/* ── 4 · relu depuis la base ───────────────────────────────────────────── */
echo "\nRELECTURE — la branche 202 en entier\n";

foreach ((array) $db->executeS(
    "SELECT c.id_category, cl.name, cl.link_rewrite,
            (SELECT COUNT(*) FROM `{$P}category_product` cp
               JOIN `{$P}product` p ON p.id_product = cp.id_product AND p.active = 1
              WHERE cp.id_category = c.id_category) n
       FROM `{$P}category` c
       JOIN `{$P}category_lang` cl ON cl.id_category = c.id_category AND cl.id_lang = 3
      WHERE c.id_parent = " . BRANCHE_FAMILLES . '
      ORDER BY n DESC') as $row) {
    printf("  %-5s %-26s %-22s %d\n",
        $row['id_category'], $row['name'], $row['link_rewrite'], $row['n']);
}
