<?php
/**
 * « Tapis & Textile » (203) cesse d'être une étagère unique de 45 pièces.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  LA RÉPARTITION EST LUE, PAS INVENTÉE.                                  │
 * │                                                                        │
 * │  Chaque produit porte déjà une caractéristique `Type` (id 7) saisie     │
 * │  par un humain. C'est elle qui décide, et rien d'autre : pas le nom du  │
 * │  produit, pas sa photo, pas une ressemblance. Un produit dont le Type   │
 * │  n'est pas dans la table ci-dessous N'EST PAS DÉPLACÉ.                  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * CE QUI N'EST PAS CRÉÉ, ET POURQUOI
 *
 * La maquette montre sept onglets. Deux — « Poufs » et « Tentures murales » —
 * ne correspondent à AUCUN produit du catalogue. Une étagère vide est pire que
 * pas d'étagère : c'est la phrase que `search.tpl` porte déjà, et la raison
 * pour laquelle `branchChildren()` exclut les branches vides. Elles seront
 * créées le jour où un produit s'y range.
 *
 * Et « Accessoires textiles » devient « Tissus » : les cinq produits concernés
 * sont des COUPONS DE TISSU (« Tissu chaara en lin », « Tissu soussdi pour
 * hommes »), pas des accessoires. Nommer l'étagère d'après ce qu'elle porte.
 *
 * LE PRODUIT 1930 N'EST PAS DÉPLACÉ. « Tapis en cuir et peau naturelle » est
 * déjà une question ouverte chez le propriétaire (quel rayon : Cuir ou Tapis ?).
 * Un script ne tranche pas une question posée à quelqu'un d'autre.
 *
 * LES PRODUITS RESTENT AUSSI DANS 203. Une sous-catégorie ajoute une étagère,
 * elle ne retire pas le produit de la famille : la page famille doit continuer
 * à tout montrer.
 *
 * REVERSIBLE. `rollback-tapis-textile.json` enregistre chaque catégorie créée
 * et chaque lien ajouté, avant que quoi que ce soit ne soit écrit.
 *
 * Usage :
 *   php modules/twizasolidarity/bin/catalog/split-tapis-textile.php          (simulation)
 *   php modules/twizasolidarity/bin/catalog/split-tapis-textile.php --apply  (écrit)
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once 'config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

register_shutdown_function(static function (): void {
    $e = error_get_last();

    if ($e !== null && in_array($e['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR], true)) {
        fwrite(STDERR, sprintf("FATALE : %s — %s:%d\n", $e['message'], $e['file'], $e['line']));
    }
});

$apply = in_array('--apply', $argv, true);
$db = Db::getInstance();
$P = _DB_PREFIX_;

const PARENT = 203;
const FEATURE_TYPE = 7;

/* Les langues installées. L'anglais est installé et éteint : une catégorie
   sans nom dans une langue installée s'affiche vide si on l'allume un jour. */
$langs = [];

foreach (Language::getLanguages(false) as $l) {
    $langs[(int) $l['id_lang']] = (string) $l['iso_code'];
}

/**
 * Les étagères, et le Type qui y range.
 *
 * `types` est une liste de valeurs de la caractéristique `Type` TELLES QU'ELLES
 * SONT SAISIES. Pas de normalisation approximative : si une valeur change de
 * casse en base, ce script doit cesser de la reconnaître plutôt que de deviner.
 */
$shelves = [
    'tapis' => [
        'types' => ['Zerbia', 'Tapis', 'Hanbel', 'Boucherouite'],
        'name' => ['fr' => 'Tapis', 'ar' => 'الزرابي', 'en' => 'Rugs'],
    ],
    'coussins' => [
        'types' => ['Coussin'],
        'name' => ['fr' => 'Coussins', 'ar' => 'الوسائد', 'en' => 'Cushions'],
    ],
    'plaids' => [
        'types' => ['Couverture'],
        'name' => ['fr' => 'Plaids & couvertures', 'ar' => 'الأغطية والأردية', 'en' => 'Throws & blankets'],
    ],
    'tapis-de-table' => [
        'types' => ['Nappe'],
        'name' => ['fr' => 'Tapis de table', 'ar' => 'مفارش الطاولة', 'en' => 'Table linen'],
    ],
    'tissus' => [
        'types' => ['Tissu'],
        'name' => ['fr' => 'Tissus', 'ar' => 'الأقمشة', 'en' => 'Fabrics'],
    ],

    /* ── LES DEUX ÉTAGÈRES VIDES, PAR DÉCISION DU PROPRIÉTAIRE (2026-10-02) ──

       Ce script refusait de les créer, et la raison tient toujours : aucun
       des 45 produits ne s'y range, `search.tpl` porte déjà la phrase
       « proposer une étagère sans rien dessus est pire que ne rien
       proposer », et `branchChildren()` exclut les branches vides.

       Le propriétaire a tranché après avoir lu cette objection. Elles sont
       donc créées, et `allow_empty` dit que leur vacuité est voulue plutôt
       que subie — une étagère sans `allow_empty` et sans produit reste une
       erreur que ce script refuse.

       CE QUE CELA NE FAIT PAS APPARAÎTRE. `ps_facetedsearch` masque toute
       valeur à zéro produit (règle R6 du CPS), et le thème n'a pas de bande
       de sous-catégories. Ces deux rayons existeront, seront atteignables
       par leur URL, et ne s'afficheront nulle part dans la navigation tant
       qu'un produit ne s'y rangera pas. */
    'poufs' => [
        'types' => [],
        'allow_empty' => true,
        'name' => ['fr' => 'Poufs', 'ar' => 'المقاعد والبوف', 'en' => 'Poufs'],
    ],
    'tentures-murales' => [
        'types' => [],
        'allow_empty' => true,
        'name' => ['fr' => 'Tentures murales', 'ar' => 'المعلّقات الجدارية', 'en' => 'Wall hangings'],
    ],
];

/* ── 1 · ce que porte 203 aujourd'hui ─────────────────────────────────────── */
$products = (array) $db->executeS(
    "SELECT cp.id_product,
            (SELECT fvl.value
               FROM `{$P}feature_product` fp
               JOIN `{$P}feature_value_lang` fvl
                 ON fvl.id_feature_value = fp.id_feature_value AND fvl.id_lang = 2
              WHERE fp.id_product = cp.id_product AND fp.id_feature = " . FEATURE_TYPE . "
              LIMIT 1) AS type
       FROM `{$P}category_product` cp
      WHERE cp.id_category = " . PARENT);

$byShelf = [];
$unplaced = [];

foreach ($products as $row) {
    $type = (string) $row['type'];
    $placed = false;

    foreach ($shelves as $slug => $shelf) {
        if (in_array($type, $shelf['types'], true)) {
            $byShelf[$slug][] = (int) $row['id_product'];
            $placed = true;

            break;
        }
    }

    if (!$placed) {
        $unplaced[] = ['id' => (int) $row['id_product'], 'type' => $type === '' ? '(aucun)' : $type];
    }
}

printf("%d produit(s) sur la famille %d\n\n", count($products), PARENT);

foreach ($shelves as $slug => $shelf) {
    printf("  %-22s %2d produit(s)  ← %s\n",
        $shelf['name']['fr'], count($byShelf[$slug] ?? []),
        $shelf['types'] === []
            ? 'vide par décision du propriétaire (2026-10-02)'
            : 'Type : ' . implode(' · ', $shelf['types']));
}

printf("\n  NON DÉPLACÉ%s :\n", count($unplaced) === 1 ? '' : 'S');

foreach ($unplaced as $u) {
    printf("    %4d  Type « %s »\n", $u['id'], $u['type']);
}

$total = array_sum(array_map('count', $byShelf));
printf("\n  total rangé : %d · non rangé : %d · somme : %d\n",
    $total, count($unplaced), $total + count($unplaced));

if ($total + count($unplaced) !== count($products)) {
    exit("\nARRÊT : la somme ne retombe pas sur le nombre de produits.\n");
}

if (!$apply) {
    echo "\nSIMULATION — rien n'est écrit. Ajouter --apply.\n";

    exit;
}

/* ── 2 · le registre de retour en arrière, AVANT toute écriture ───────────── */
$ledgerPath = __DIR__ . '/rollback-tapis-textile.json';

/* ┌────────────────────────────────────────────────────────────────────────┐
   │  IL S'ACCUMULE. LA PREMIÈRE VERSION L'ÉCRASAIT.                         │
   │                                                                        │
   │  Le premier passage avait inscrit 5 catégories et 44 liens ; le second, │
   │  lancé pour créer deux rayons de plus, a réécrit le fichier avec ses    │
   │  propres 2 catégories et 0 lien — et le moyen de défaire le premier     │
   │  passage avait disparu, alors que les catégories, elles, étaient        │
   │  toujours là. Un registre qui ne survit pas au script suivant n'est pas │
   │  un registre.                                                          │
   └────────────────────────────────────────────────────────────────────────┘ */
$ledger = ['parent' => PARENT, 'runs' => [], 'categories' => [], 'links' => []];

if (is_file($ledgerPath)) {
    $previous = json_decode((string) file_get_contents($ledgerPath), true);

    if (is_array($previous)) {
        $ledger['runs'] = (array) ($previous['runs'] ?? []);
        $ledger['categories'] = (array) ($previous['categories'] ?? []);
        $ledger['links'] = (array) ($previous['links'] ?? []);
    }
}

$ledger['runs'][] = date('c');

/* ── 3 · les catégories, par l'objet PrestaShop ───────────────────────────── */
/* JAMAIS un INSERT à la main : `ps_category` est un arbre imbriqué (nleft,
   nright, level_depth). Une ligne posée à la main casse tout le catalogue. */
foreach ($shelves as $slug => $shelf) {
    if (($byShelf[$slug] ?? []) === [] && empty($shelf['allow_empty'])) {
        printf("  %-22s ignorée : aucune pièce\n", $shelf['name']['fr']);

        continue;
    }

    $existing = (int) $db->getValue(
        "SELECT c.id_category FROM `{$P}category` c
           JOIN `{$P}category_lang` cl ON cl.id_category = c.id_category AND cl.id_lang = 2
          WHERE c.id_parent = " . PARENT . " AND cl.link_rewrite = '" . pSQL($slug) . "'");

    if ($existing > 0) {
        printf("  %-22s existe déjà (%d)\n", $shelf['name']['fr'], $existing);
        $shelves[$slug]['id'] = $existing;

        continue;
    }

    $category = new Category();
    $category->id_parent = PARENT;
    $category->active = true;
    $category->id_shop_default = (int) Configuration::get('PS_SHOP_DEFAULT');

    foreach ($langs as $idLang => $iso) {
        $label = $shelf['name'][$iso] ?? $shelf['name']['fr'];
        $category->name[$idLang] = $label;
        $category->link_rewrite[$idLang] = $slug;
        $category->description[$idLang] = '';
    }

    if (!$category->add()) {
        fwrite(STDERR, "  ÉCHEC création : " . $shelf['name']['fr'] . "\n");

        continue;
    }

    $shelves[$slug]['id'] = (int) $category->id;
    $ledger['categories'][] = (int) $category->id;
    printf("  %-22s créée (%d)\n", $shelf['name']['fr'], (int) $category->id);
}

/* ── 4 · les rattachements ────────────────────────────────────────────────── */
$linked = 0;

foreach ($shelves as $slug => $shelf) {
    if (!isset($shelf['id'])) {
        continue;
    }

    $idCategory = (int) $shelf['id'];

    foreach ($byShelf[$slug] ?? [] as $idProduct) {
        $already = (int) $db->getValue(
            "SELECT COUNT(*) FROM `{$P}category_product`
              WHERE id_category = {$idCategory} AND id_product = {$idProduct}");

        if ($already > 0) {
            continue;
        }

        $position = (int) $db->getValue(
            "SELECT IFNULL(MAX(position), -1) + 1 FROM `{$P}category_product`
              WHERE id_category = {$idCategory}");

        if ($db->insert('category_product', [
            'id_category' => $idCategory,
            'id_product' => $idProduct,
            'position' => $position,
        ], false)) {
            $ledger['links'][] = ['category' => $idCategory, 'product' => $idProduct];
            ++$linked;
        }
    }
}

$ledger['categories'] = array_values(array_unique($ledger['categories']));
$ledger['links'] = array_values(array_map('json_decode',
    array_unique(array_map('json_encode', $ledger['links'])), array_fill(0, count(array_unique(array_map('json_encode', $ledger['links']))), true)));

file_put_contents($ledgerPath, json_encode($ledger, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

printf("\nRATTACHÉS : %d lien(s). Registre : %s\n", $linked, basename($ledgerPath));

/* ── 5 · relu depuis la base, jamais supposé ──────────────────────────────── */
echo "\nrelecture :\n";

foreach ((array) $db->executeS(
    "SELECT c.id_category, cl.name,
            (SELECT COUNT(*) FROM `{$P}category_product` cp WHERE cp.id_category = c.id_category) n
       FROM `{$P}category` c
       JOIN `{$P}category_lang` cl ON cl.id_category = c.id_category AND cl.id_lang = 2
      WHERE c.id_parent = " . PARENT . " ORDER BY c.id_category") as $row) {
    printf("  %4d %-24s %d produit(s)\n", $row['id_category'], $row['name'], $row['n']);
}

printf("  %4d %-24s %d produit(s) (la famille, inchangée)\n", PARENT, 'Tapis & Textile',
    (int) $db->getValue("SELECT COUNT(*) FROM `{$P}category_product` WHERE id_category = " . PARENT));

/* L'arbre imbriqué doit rester cohérent : une seule racine, pas de chevauchement. */
Category::regenerateEntireNtree();
echo "\narbre imbriqué régénéré.\n";
