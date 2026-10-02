<?php
/**
 * Une famille commerciale devient des étagères — la méthode de « Tapis &
 * Textile » (split-tapis-textile.php), appliquée à 207, 214 et 215.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  LA RÉPARTITION EST LUE, PAS INVENTÉE.                                  │
 * │                                                                        │
 * │  Chaque produit porte une caractéristique `Type` (id 7) saisie par un   │
 * │  humain. C'est elle qui décide, et rien d'autre : pas le nom, pas la    │
 * │  photo, pas une ressemblance. Un produit dont le Type n'est dans aucune │
 * │  étagère, ou qui n'a pas de Type, N'EST PAS RANGÉ.                      │
 * │                                                                        │
 * │  La seule autre entrée est `--extra=fichier.csv` : une liste APPROUVÉE  │
 * │  par le propriétaire (id_product,family,shelf,reason) pour les produits │
 * │  SANS Type. Une ligne qui vise un produit portant un Type est refusée : │
 * │  la liste complète le Type, elle ne le contredit jamais.                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * LES DÉCISIONS QUI NE SONT PAS DANS LA LISTE APPROUVÉE (2026-10-02)
 *
 * Beauté & Soin — « Poudre » (9) ne va sur aucune des six étagères : ce sont
 * des poudres de soin (rose, nila, sidr, ghassoul, akkar fassi), une poudre
 * capillaire et deux poudres pour les dents. Les mettre dans « Crèmes &
 * Sérums » serait mentir sur ce qu'elles sont. Elles ont leur étagère,
 * « Poudres & plantes », avec le seul « Plantes séchées » de la famille (1293,
 * boutons de rose pour soin et infusion) — nommée d'après ce qu'elle porte,
 * comme « Tissus » l'a été sur 203.
 *
 * « Coffret » (1845 dans 214, 2046 dans 215) n'est rangé NULLE PART : un
 * coffret contient huile, savon, crème, sérum (ou miel, amlou, huile) — il
 * appartient à plusieurs étagères, donc à aucune. Il reste sur la page de la
 * famille et dans « Cadeaux & Coffrets » (209), qu'il porte déjà tous les deux.
 *
 * LES PRODUITS RESTENT DANS LA FAMILLE. Une étagère est un lien de plus ; la
 * famille garde le sien, et la catégorie par défaut ne bouge pas.
 *
 * REVERSIBLE. `rollback-family-<id>.json` enregistre chaque catégorie créée et
 * chaque lien ajouté AVANT toute écriture, et s'accumule d'un passage à l'autre.
 *
 * LES ORPHELINS. Un produit que l'héritage des tags retire plus tard de la
 * famille garde son lien d'étagère (Product::deleteCategory ne retire qu'une
 * catégorie). Ce script les signale à chaque passage ; il ne les retire pas.
 *
 * Usage :
 *   php modules/twizasolidarity/bin/catalog/split-family.php --family=207           (simulation)
 *   php modules/twizasolidarity/bin/catalog/split-family.php --family=207 --apply   (écrit)
 *   php modules/twizasolidarity/bin/catalog/split-family.php --family=214 --extra=approuve.csv [--apply]
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once dirname(__DIR__, 4) . '/config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

register_shutdown_function(static function (): void {
    $e = error_get_last();

    if ($e !== null && in_array($e['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR], true)) {
        fwrite(STDERR, sprintf("FATALE : %s — %s:%d\n", $e['message'], $e['file'], $e['line']));
    }
});

const FEATURE_TYPE = 7;
const FAMILIES_ROOT = 202;
const LANG_FR = 2;

$apply = in_array('--apply', $argv, true);
$family = 0;
$extraPath = '';

foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--family=') === 0) {
        $family = (int) substr($arg, 9);
    } elseif (strpos($arg, '--extra=') === 0) {
        $extraPath = (string) substr($arg, 8);
    }
}

/**
 * Les étagères de chaque famille, et les valeurs du Type qui y rangent — TELLES
 * QU'ELLES SONT SAISIES (français, id_lang 2). Pas de normalisation : si une
 * valeur change en base, ce script doit cesser de la reconnaître plutôt que de
 * deviner. Le slug est aussi la clé de l'icône de la bande.
 */
$families = [
    207 => [
        'djellabas-gandouras' => ['types' => ['Djellaba', 'Gandoura', 'Qamis'],
            'name' => ['fr' => 'Djellabas & Gandouras', 'ar' => 'الجلابيب والقنادر', 'en' => 'Djellabas & gandouras']],
        'caftans-takchitas' => ['types' => ['Caftan', 'Takchita'],
            'name' => ['fr' => 'Caftans & Takchitas', 'ar' => 'القفاطين والتكاشط', 'en' => 'Caftans & takchitas']],
        'robes-ensembles' => ['types' => ['Robe', 'Ensemble', 'Pyjama'],
            'name' => ['fr' => 'Robes & Ensembles', 'ar' => 'الفساتين والأطقم', 'en' => 'Dresses & sets']],
        'vestes-kimonos' => ['types' => ['Veste', 'Kimono', 'Hayk'],
            'name' => ['fr' => 'Vestes & Kimonos', 'ar' => 'السترات والكيمونو', 'en' => 'Jackets & kimonos']],
        'sacs-pochettes' => ['types' => ['Sac', 'Pochette'],
            'name' => ['fr' => 'Sacs & Pochettes', 'ar' => 'الحقائب والمحافظ', 'en' => 'Bags & clutches']],
        'bijoux' => ['types' => ['Collier', 'Bracelet', 'Bijou', 'Chaîne', 'Bague'],
            'name' => ['fr' => 'Bijoux', 'ar' => 'المجوهرات', 'en' => 'Jewellery']],
        'accessoires' => ['types' => ['Ceinture', 'Foulard', 'Babouche'],
            'name' => ['fr' => 'Accessoires', 'ar' => 'الإكسسوارات', 'en' => 'Accessories']],
    ],
    214 => [
        'huiles' => ['types' => ['Huile'],
            'name' => ['fr' => 'Huiles', 'ar' => 'الزيوت', 'en' => 'Oils']],
        'eaux-florales' => ['types' => ['Eau florale'],
            'name' => ['fr' => 'Eaux florales', 'ar' => 'المياه الزهرية', 'en' => 'Floral waters']],
        'savons-gommages' => ['types' => ['Savon', 'Gommage'],
            'name' => ['fr' => 'Savons & Gommages', 'ar' => 'الصابون والمقشِّرات', 'en' => 'Soaps & scrubs']],
        'cremes-serums' => ['types' => ['Crème', 'Sérum', 'Masque', 'Baume', 'Gel'],
            'name' => ['fr' => 'Crèmes & Sérums', 'ar' => 'الكريمات والسيرومات', 'en' => 'Creams & serums']],
        'cheveux' => ['types' => ['Shampoing', 'Henné'],
            'name' => ['fr' => 'Cheveux', 'ar' => 'العناية بالشعر', 'en' => 'Hair']],
        'parfums' => ['types' => ['Parfum', 'Déodorant', 'Spray'],
            'name' => ['fr' => 'Parfums', 'ar' => 'العطور', 'en' => 'Fragrances']],
        /* Décision de ce passage, pas de la liste approuvée — voir l'en-tête. */
        'poudres-plantes' => ['types' => ['Poudre', 'Plantes séchées'],
            'name' => ['fr' => 'Poudres & plantes', 'ar' => 'المساحيق والأعشاب', 'en' => 'Powders & herbs']],
        /* 2026-10-02, owner: « وافق على القائمة مع رفّ Maquillage ». No product carries
           the Type yet: the seven blushes and tints come from the approved --extra list. */
        'maquillage' => ['types' => ['Maquillage'],
            'name' => ['fr' => 'Maquillage', 'ar' => 'المكياج', 'en' => 'Make-up']],
        /* « Coffret » : volontairement absent. */
    ],
    215 => [
        'miel' => ['types' => ['Miel'],
            'name' => ['fr' => 'Miel', 'ar' => 'العسل', 'en' => 'Honey']],
        'couscous-cereales' => ['types' => ['Couscous', 'Céréales'],
            'name' => ['fr' => 'Couscous & Céréales', 'ar' => 'الكسكس والحبوب', 'en' => 'Couscous & grains']],
        'epices' => ['types' => ['Épices', 'Poudre'],
            'name' => ['fr' => 'Épices', 'ar' => 'التوابل', 'en' => 'Spices']],
        'thes-infusions' => ['types' => ['Thé', 'Plantes séchées'],
            'name' => ['fr' => 'Thés & Infusions', 'ar' => 'الشاي والمنقوعات', 'en' => 'Teas & infusions']],
        'pates-a-tartiner-confitures' => ['types' => ['Pâte à tartiner', 'Confiture'],
            'name' => ['fr' => 'Pâtes à tartiner & Confitures', 'ar' => 'المعاجين والمربّيات', 'en' => 'Spreads & jams']],
        'huiles-vinaigres' => ['types' => ['Huile', 'Vinaigre'],
            'name' => ['fr' => 'Huiles & Vinaigres', 'ar' => 'الزيوت والخل', 'en' => 'Oils & vinegars']],
        'dattes-cafe' => ['types' => ['Dattes', 'Café'],
            'name' => ['fr' => 'Dattes & Café', 'ar' => 'التمور والقهوة', 'en' => 'Dates & coffee']],
        /* « Coffret » : volontairement absent. */
    ],
];

if (!isset($families[$family])) {
    exit("Préciser --family=" . implode('|', array_keys($families)) . "\n");
}

$db = Db::getInstance();
$P = _DB_PREFIX_;
$shelves = $families[$family];

/* La famille doit être un enfant direct de 202 : une étagère d'étagère n'existe pas. */
if ((int) $db->getValue("SELECT id_parent FROM `{$P}category` WHERE id_category = {$family}") !== FAMILIES_ROOT) {
    exit("ARRÊT : {$family} n'est pas une famille commerciale (enfant de " . FAMILIES_ROOT . ").\n");
}

/* Un Type ne range que sur UNE étagère, sinon la répartition dépend de l'ordre du tableau. */
$seen = [];

foreach ($shelves as $slug => $shelf) {
    foreach ($shelf['types'] as $t) {
        if (isset($seen[$t])) {
            exit("ARRÊT : le Type « {$t} » range sur {$seen[$t]} et sur {$slug}.\n");
        }

        $seen[$t] = $slug;
    }
}

$langs = [];

foreach (Language::getLanguages(false) as $l) {
    $langs[(int) $l['id_lang']] = (string) $l['iso_code'];
}

/* ── 1 · ce que porte la famille aujourd'hui ─────────────────────────────── */
$products = (array) $db->executeS(
    "SELECT cp.id_product,
            (SELECT fvl.value
               FROM `{$P}feature_product` fp
               JOIN `{$P}feature_value_lang` fvl
                 ON fvl.id_feature_value = fp.id_feature_value AND fvl.id_lang = " . LANG_FR . "
              WHERE fp.id_product = cp.id_product AND fp.id_feature = " . FEATURE_TYPE . "
              LIMIT 1) AS type
       FROM `{$P}category_product` cp
      WHERE cp.id_category = {$family}");

$typeOf = [];

foreach ($products as $row) {
    $typeOf[(int) $row['id_product']] = (string) $row['type'];
}

/* La liste approuvée, pour les produits sans Type seulement. */
$extra = [];

if ($extraPath !== '') {
    if (!is_readable($extraPath)) {
        exit("ARRÊT : --extra illisible : {$extraPath}\n");
    }

    $fh = fopen($extraPath, 'r');
    $header = fgetcsv($fh);

    if ($header === false || array_slice(array_map('trim', $header), 0, 3) !== ['id_product', 'family', 'shelf']) {
        exit("ARRÊT : --extra doit commencer par l'en-tête id_product,family,shelf[,…]\n");
    }

    while (($line = fgetcsv($fh)) !== false) {
        $id = (int) ($line[0] ?? 0);
        $fam = (int) ($line[1] ?? 0);
        $slug = trim((string) ($line[2] ?? ''));

        if ($id < 1 || $fam !== $family || $slug === '' || $slug === 'none') {
            continue;
        }

        if (!isset($shelves[$slug])) {
            exit("ARRÊT : --extra vise l'étagère inconnue « {$slug} » (produit {$id}).\n");
        }

        if (!array_key_exists($id, $typeOf)) {
            printf("  --extra : %d n'est plus dans la famille %d, ignoré\n", $id, $family);

            continue;
        }

        if ($typeOf[$id] !== '') {
            printf("  --extra : %d porte le Type « %s », la liste ne le contredit pas — ignoré\n", $id, $typeOf[$id]);

            continue;
        }

        $extra[$id] = $slug;
    }

    fclose($fh);
}

$byShelf = [];
$unplaced = [];

foreach ($typeOf as $idProduct => $type) {
    $slug = $seen[$type] ?? ($extra[$idProduct] ?? null);

    if ($slug !== null) {
        $byShelf[$slug][] = $idProduct;
    } else {
        $unplaced[] = ['id' => $idProduct, 'type' => $type === '' ? '(aucun)' : $type];
    }
}

printf("%d produit(s) sur la famille %d\n\n", count($typeOf), $family);

foreach ($shelves as $slug => $shelf) {
    printf("  %-30s %3d produit(s)  ← Type : %s\n",
        $shelf['name']['fr'], count($byShelf[$slug] ?? []), implode(' · ', $shelf['types']));
}

if ($extra !== []) {
    printf("\n  dont %d par la liste approuvée %s\n", count($extra), basename($extraPath));
}

$unplacedByType = [];

foreach ($unplaced as $u) {
    $unplacedByType[$u['type']][] = $u['id'];
}

printf("\n  NON RANGÉS : %d\n", count($unplaced));

foreach ($unplacedByType as $type => $ids) {
    printf("    Type « %s » (%d) : %s\n", $type, count($ids), implode(', ', $ids));
}

$total = array_sum(array_map('count', $byShelf));
printf("\n  total rangé : %d · non rangé : %d · somme : %d · famille : %d\n",
    $total, count($unplaced), $total + count($unplaced), count($typeOf));

if ($total + count($unplaced) !== count($typeOf)) {
    exit("\nARRÊT : la somme ne retombe pas sur le nombre de produits.\n");
}

/* Les orphelins : sur une étagère de la famille, plus sur la famille. */
$orphans = (array) $db->executeS(
    "SELECT cp.id_category, cp.id_product
       FROM `{$P}category_product` cp
       JOIN `{$P}category` c ON c.id_category = cp.id_category AND c.id_parent = {$family}
      WHERE NOT EXISTS (SELECT 1 FROM `{$P}category_product` f
                         WHERE f.id_category = {$family} AND f.id_product = cp.id_product)");

printf("  orphelins (sur une étagère, plus sur la famille) : %d%s\n", count($orphans),
    $orphans === [] ? '' : ' — ' . implode(', ', array_map(static function ($o) {
        return $o['id_product'] . '@' . $o['id_category'];
    }, $orphans)));

if (!$apply) {
    echo "\nSIMULATION — rien n'est écrit. Ajouter --apply.\n";

    exit;
}

/* ── 2 · le registre de retour en arrière, AVANT toute écriture ───────────── */
$ledgerPath = __DIR__ . '/rollback-family-' . $family . '.json';
$ledger = ['parent' => $family, 'runs' => [], 'categories' => [], 'links' => []];

if (is_file($ledgerPath)) {
    $previous = json_decode((string) file_get_contents($ledgerPath), true);

    if (!is_array($previous)) {
        exit("ARRÊT : registre illisible, rien n'est écrit : {$ledgerPath}\n");
    }

    $ledger['runs'] = (array) ($previous['runs'] ?? []);
    $ledger['categories'] = (array) ($previous['categories'] ?? []);
    $ledger['links'] = (array) ($previous['links'] ?? []);
}

$ledger['runs'][] = date('c');

$saveLedger = static function () use (&$ledger, $ledgerPath): void {
    $ledger['categories'] = array_values(array_unique(array_map('intval', $ledger['categories'])));
    $unique = [];

    foreach ($ledger['links'] as $link) {
        $unique[(int) $link['category'] . ':' . (int) $link['product']] =
            ['category' => (int) $link['category'], 'product' => (int) $link['product']];
    }

    $ledger['links'] = array_values($unique);

    if (file_put_contents($ledgerPath, json_encode($ledger, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) === false) {
        exit("ARRÊT : le registre n'a pas pu être écrit, rien d'autre ne le sera : {$ledgerPath}\n");
    }
};

/* Le passage est inscrit avant la première écriture : s'il s'arrête au milieu,
   le registre dit qu'il a commencé. */
$saveLedger();

/* ── 3 · les catégories, par l'objet PrestaShop ───────────────────────────── */
/* JAMAIS un INSERT à la main : `ps_category` est un arbre imbriqué. */
foreach ($shelves as $slug => $shelf) {
    if (($byShelf[$slug] ?? []) === []) {
        printf("  %-30s ignorée : aucune pièce\n", $shelf['name']['fr']);

        continue;
    }

    $existing = (int) $db->getValue(
        "SELECT c.id_category FROM `{$P}category` c
           JOIN `{$P}category_lang` cl ON cl.id_category = c.id_category AND cl.id_lang = " . LANG_FR . "
          WHERE c.id_parent = {$family} AND cl.link_rewrite = '" . pSQL($slug) . "'");

    if ($existing > 0) {
        printf("  %-30s existe déjà (%d)\n", $shelf['name']['fr'], $existing);
        $shelves[$slug]['id'] = $existing;

        continue;
    }

    $category = new Category();
    $category->id_parent = $family;
    $category->active = true;
    $category->id_shop_default = (int) Configuration::get('PS_SHOP_DEFAULT');

    foreach ($langs as $idLang => $iso) {
        $category->name[$idLang] = $shelf['name'][$iso] ?? $shelf['name']['fr'];
        $category->link_rewrite[$idLang] = $slug;
        $category->description[$idLang] = '';
    }

    if (!$category->add()) {
        fwrite(STDERR, "  ÉCHEC création : " . $shelf['name']['fr'] . "\n");

        continue;
    }

    $shelves[$slug]['id'] = (int) $category->id;
    $ledger['categories'][] = (int) $category->id;
    $saveLedger();
    printf("  %-30s créée (%d)\n", $shelf['name']['fr'], (int) $category->id);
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

        /* Inscrit d'abord, écrit ensuite : un lien dans le registre qui n'existe
           pas se retire sans dommage ; l'inverse est un lien qu'on ne retrouve plus. */
        $ledger['links'][] = ['category' => $idCategory, 'product' => $idProduct];

        if ($db->insert('category_product', [
            'id_category' => $idCategory,
            'id_product' => $idProduct,
            'position' => $position,
        ], false)) {
            ++$linked;
        }
    }
}

$saveLedger();

printf("\nRATTACHÉS : %d lien(s). Registre : %s\n", $linked, basename($ledgerPath));

/* ── 5 · relu depuis la base, jamais supposé ──────────────────────────────── */
echo "\nrelecture :\n";

foreach ((array) $db->executeS(
    "SELECT c.id_category, cl.name, cla.name AS ar,
            (SELECT COUNT(*) FROM `{$P}category_product` cp WHERE cp.id_category = c.id_category) n
       FROM `{$P}category` c
       JOIN `{$P}category_lang` cl ON cl.id_category = c.id_category AND cl.id_lang = " . LANG_FR . "
       LEFT JOIN `{$P}category_lang` cla ON cla.id_category = c.id_category AND cla.id_lang = 3
      WHERE c.id_parent = {$family} ORDER BY c.id_category") as $row) {
    printf("  %4d %-30s %-24s %d produit(s)\n", $row['id_category'], $row['name'], $row['ar'], $row['n']);
}

printf("  %4d (la famille, inchangée) %d produit(s)\n", $family,
    (int) $db->getValue("SELECT COUNT(*) FROM `{$P}category_product` WHERE id_category = {$family}"));

/* ── 6 · l'arbre imbriqué, régénéré PUIS vérifié ──────────────────────────── */
Category::regenerateEntireNtree();

$broken = (int) $db->getValue("SELECT COUNT(*) FROM `{$P}category` WHERE nleft >= nright");
$dupes = (int) $db->getValue(
    "SELECT COUNT(*) FROM (SELECT nleft FROM `{$P}category` GROUP BY nleft HAVING COUNT(*) > 1) d");
$outside = (int) $db->getValue(
    "SELECT COUNT(*) FROM `{$P}category` c JOIN `{$P}category` p ON p.id_category = c.id_parent
      WHERE c.id_parent > 0 AND (c.nleft <= p.nleft OR c.nright >= p.nright
                                 OR c.level_depth <> p.level_depth + 1)");

printf("\narbre imbriqué régénéré : %d nœud(s) inversé(s), %d nleft en double, %d enfant(s) hors de son parent.\n",
    $broken, $dupes, $outside);

if ($broken + $dupes + $outside > 0) {
    fwrite(STDERR, "ARBRE INCOHÉRENT — voir ci-dessus, et le registre pour revenir en arrière.\n");
    exit(1);
}
