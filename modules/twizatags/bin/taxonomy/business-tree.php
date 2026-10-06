<?php
/**
 * The business tree — « what the product IS » — under the shop's home
 * category (`PS_HOME_CATEGORY`, the Marketplace).
 *
 * ROOT. Applied on 2026-10-06 under « Art du Maroc » (186); the same day the
 * owner made its twelve trades top categories and switched 186 off (ADR-334:
 * « قم بجعل جميع التصنيفات الفرعية في التصنيف Art du Maroc تصنيفات عليا »),
 * then had this script take the home category as its root (« عدّل سكربت
 * الشجرة المهنية ليعتبر التصنيف الرئيسي جذراً »). The root is read from the
 * shop's setting, never written: it is not renamed, and it is the Marketplace.
 *
 * Owner, 2026-10-06: « نعم، أوافق على القرارات الأربعة كما أوصيت », i.e.
 *   1. eleven parent categories (the six trades of the 2026-09-26 split, the
 *      CPS's Art du Textile / Art du Métal / Art de la Terre, Art du Bois,
 *      Vannerie, Décoration & objets), each with its categories;
 *   2. the product's `Type` stays a characteristic: the tree stops at the
 *      category, it does not repeat the 801 Types already entered;
 *   3. a placed product's DEFAULT category becomes its business category —
 *      its canonical address moves; the old one answers 301 (PS_CANONICAL_
 *      REDIRECT = 2 since 2026-10-05; the product id is in every address);
 *   4. « Univers du Maroc » is called « Art du Maroc » in French, as it is in
 *      Arabic (« فن المغرب ») and in its address (art-du-maroc).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  HOW A PRODUCT IS PLACED — READ, NEVER GUESSED.                         │
 * │   · by its `Type` (feature 7), as entered;                             │
 * │   · a Type two trades share (Huile, Poudre, Plantes séchées, Ceinture) │
 * │     by the trade the product is already in (211 cosmetic oil, 192     │
 * │     food oil — the 2026-09-26 split decided that from the names);      │
 * │   · a craft object whose Type says nothing of its matter (Plateau,     │
 * │     Mug, Tajine, Lampe, Boîte) by its `Matière` (feature 4): copper,   │
 * │     brass or silver is dinanderie; ceramic or terracotta is pottery;  │
 * │     zellige is zellige; leather is leatherwork.                        │
 * │  What none of these decides keeps its default category, unchanged,   │
 * │  and is listed: no Type (105 on 2026-10-06), a Coffret    │
 * │  (several trades), a Plateau or a Lampe with no matter.              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * ADDITIVE. A product gains a link to its category; no link is removed
 * (« Artisanat & Objets », 213, keeps its 134 until its last unplaced
 * product is decided). Categories reused before created: the empty 187, 188,
 * 189, 193; 133 and 134 move under the tree as « Art du Métal » and
 * « Tapis » — their Arabic names already said so.
 *
 *   php modules/twizatags/bin/taxonomy/business-tree.php            dry run
 *   php modules/twizatags/bin/taxonomy/business-tree.php --apply
 *   php modules/twizatags/bin/taxonomy/business-tree.php --rollback  everything back, in reverse order
 *
 * The rollback undoes THIS script's ledger only. It does not undo ADR-334:
 * the trades that were already children of 186 before the tree (Beauté &
 * Soin, Habillement, Terroir, Cuir, Bijoux, Artisanat & Objets and the
 * reused 187, 188, 189, 193) stay under the home category, and 186 stays
 * off — their state before ADR-334 is in
 * twiza-tools/backups/art-du-maroc-flatten-2026-10-06.json.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once dirname(__DIR__, 4) . '/config/config.inc.php';
while (ob_get_level() > 0) { ob_end_flush(); }

define('ROOT', (int) Configuration::get('PS_HOME_CATEGORY'));
if (ROOT <= 0) {
    exit("STOPPED: PS_HOME_CATEGORY is not set.\n");
}
const F_TYPE = 7;
const F_MATTER = 4;
const LANG_FR = 2;

$apply = in_array('--apply', $argv, true);
$rollback = in_array('--rollback', $argv, true);
$ledgerPath = __DIR__ . '/business-tree.applied.json';
$db = Db::getInstance();
$P = _DB_PREFIX_;

/* ── the tree ───────────────────────────────────────────────────────────────
   parents: key => [existing id or 0, fr, ar, en, slug]; a parent with no
   category under it is its own category. */
const PARENTS = [
    'beaute' => [211, 'Beauté & Soin', 'العناية والجمال', 'Beauty & Care', 'beaute-soin'],
    'habillement' => [212, 'Habillement traditionnel', 'الأزياء التقليدية', 'Traditional clothing', 'habillement-traditionnel'],
    'terroir' => [192, 'Terroir', 'المنتجات المجالية', 'Local produce', 'terroir'],
    'textile' => [188, 'Art du Textile', 'فن النسيج', 'Textile arts', 'art-du-textile'],
    'cuir' => [190, 'Cuir', 'الجلد', 'Leather', 'cuir-artisanal'],
    'bijoux' => [191, 'Bijoux', 'المجوهرات', 'Jewellery', 'bijoux-artisanaux'],
    'decoration' => [193, 'Décoration & objets', 'الزينة والتحف', 'Decoration & objects', 'decoration-objets'],
    'bois' => [0, 'Art du Bois', 'فن الخشب', 'Woodcraft', 'art-du-bois'],
    'metal' => [133, 'Art du Métal', 'فن المعادن', 'Metal arts', 'art-du-metal'],
    'vannerie' => [189, 'Vannerie', 'الخوص والسلال', 'Basketry', 'vannerie'],
    'terre' => [187, 'Art de la Terre', 'فن الطين والخزف', 'Clay arts', 'art-de-la-terre'],
];

/* categories: key => [parent key, existing id or 0, fr, ar, en, slug] */
const CATEGORIES = [
    'huiles' => ['beaute', 0, 'Huiles', 'الزيوت', 'Oils', 'huiles'],
    'cremes-serums' => ['beaute', 0, 'Crèmes & sérums', 'الكريمات والسيرومات', 'Creams & serums', 'cremes-serums'],
    'savons-gommages' => ['beaute', 0, 'Savons & gommages', 'الصابون والمقشِّرات', 'Soaps & scrubs', 'savons-gommages'],
    'eaux-florales' => ['beaute', 0, 'Eaux florales', 'المياه الزهرية', 'Floral waters', 'eaux-florales'],
    'cheveux' => ['beaute', 0, 'Cheveux', 'العناية بالشعر', 'Hair', 'cheveux'],
    'parfums' => ['beaute', 0, 'Parfums', 'العطور', 'Fragrances', 'parfums'],
    'poudres-plantes' => ['beaute', 0, 'Poudres & plantes', 'المساحيق والأعشاب', 'Powders & herbs', 'poudres-plantes'],
    'djellabas-gandouras' => ['habillement', 0, 'Djellabas & gandouras', 'الجلابيب والقنادر', 'Djellabas & gandouras', 'djellabas-gandouras'],
    'caftans-takchitas' => ['habillement', 0, 'Caftans & takchitas', 'القفاطين والتكاشط', 'Caftans & takchitas', 'caftans-takchitas'],
    'robes-ensembles' => ['habillement', 0, 'Robes & ensembles', 'الفساتين والأطقم', 'Dresses & sets', 'robes-ensembles'],
    'vestes-kimonos' => ['habillement', 0, 'Vestes & kimonos', 'السترات والكيمونو', 'Jackets & kimonos', 'vestes-kimonos'],
    'accessoires-mode' => ['habillement', 0, 'Accessoires', 'الإكسسوارات', 'Accessories', 'accessoires-mode'],
    'miel' => ['terroir', 0, 'Miel', 'العسل', 'Honey', 'miel'],
    'epices' => ['terroir', 0, 'Épices', 'التوابل', 'Spices', 'epices'],
    'couscous-cereales' => ['terroir', 0, 'Couscous & céréales', 'الكسكس والحبوب', 'Couscous & grains', 'couscous-cereales'],
    'pates-confitures' => ['terroir', 0, 'Pâtes à tartiner & confitures', 'المعاجين والمربّيات', 'Spreads & jams', 'pates-confitures'],
    'thes-infusions' => ['terroir', 0, 'Thés & infusions', 'الشاي والمنقوعات', 'Teas & infusions', 'thes-infusions'],
    'huiles-vinaigres' => ['terroir', 0, 'Huiles & vinaigres', 'الزيوت والخل', 'Oils & vinegars', 'huiles-vinaigres'],
    'dattes-cafe' => ['terroir', 0, 'Dattes & café', 'التمور والقهوة', 'Dates & coffee', 'dattes-cafe'],
    'tapis' => ['textile', 134, 'Tapis', 'الزرابي', 'Rugs', 'tapis'],
    'linge-maison' => ['textile', 0, 'Linge de maison', 'مفروشات البيت', 'Home linen', 'linge-de-maison'],
    'tissus' => ['textile', 0, 'Tissus', 'الأقمشة', 'Fabrics', 'tissus'],
    'maroquinerie' => ['cuir', 0, 'Maroquinerie', 'المصنوعات الجلدية', 'Leather goods', 'maroquinerie'],
    'mobilier' => ['bois', 0, 'Mobilier', 'الأثاث', 'Furniture', 'mobilier-bois'],
    'objets-bois' => ['bois', 0, 'Objets en bois', 'المصنوعات الخشبية', 'Wooden objects', 'objets-en-bois'],
    'dinanderie' => ['metal', 0, 'Dinanderie', 'النحاسيات', 'Copperware', 'dinanderie'],
    'ceramique' => ['terre', 0, 'Céramique & poterie', 'الخزف والفخار', 'Ceramics & pottery', 'ceramique-poterie'],
    'zellige' => ['terre', 0, 'Zellige', 'الزليج', 'Zellige', 'zellige'],
];

/* ── the placement rules ──────────────────────────────────────────────────── */
const TRADES = [211 => 'beaute', 212 => 'habillement', 192 => 'terroir', 190 => 'cuir', 191 => 'bijoux'];
const BY_TRADE = [
    'habillement' => ['Djellaba' => 'djellabas-gandouras', 'Gandoura' => 'djellabas-gandouras', 'Qamis' => 'djellabas-gandouras',
        'Caftan' => 'caftans-takchitas', 'Takchita' => 'caftans-takchitas', 'Robe' => 'robes-ensembles', 'Ensemble' => 'robes-ensembles',
        'Pyjama' => 'robes-ensembles', 'Veste' => 'vestes-kimonos', 'Kimono' => 'vestes-kimonos', 'Hayk' => 'vestes-kimonos',
        'Foulard' => 'accessoires-mode', 'Babouche' => 'accessoires-mode', 'Ceinture' => 'accessoires-mode'],
    'beaute' => ['Huile' => 'huiles', 'Eau florale' => 'eaux-florales', 'Savon' => 'savons-gommages', 'Gommage' => 'savons-gommages',
        'Crème' => 'cremes-serums', 'Sérum' => 'cremes-serums', 'Masque' => 'cremes-serums', 'Baume' => 'cremes-serums', 'Gel' => 'cremes-serums',
        'Shampoing' => 'cheveux', 'Henné' => 'cheveux', 'Parfum' => 'parfums', 'Déodorant' => 'parfums', 'Spray' => 'parfums',
        'Poudre' => 'poudres-plantes', 'Plantes séchées' => 'poudres-plantes'],
    'terroir' => ['Miel' => 'miel', 'Couscous' => 'couscous-cereales', 'Céréales' => 'couscous-cereales', 'Épices' => 'epices', 'Poudre' => 'epices',
        'Thé' => 'thes-infusions', 'Plantes séchées' => 'thes-infusions', 'Pâte à tartiner' => 'pates-confitures', 'Confiture' => 'pates-confitures',
        'Huile' => 'huiles-vinaigres', 'Vinaigre' => 'huiles-vinaigres', 'Dattes' => 'dattes-cafe', 'Café' => 'dattes-cafe'],
    'bijoux' => ['Collier' => 'bijoux', 'Bracelet' => 'bijoux', 'Bague' => 'bijoux', 'Chaîne' => 'bijoux', 'Bijou' => 'bijoux'],
    'cuir' => ['Sac' => 'maroquinerie', 'Pochette' => 'maroquinerie', 'Ceinture' => 'maroquinerie'],
];
/* Craft objects, whatever their trade today; '?' = decided by the matter. */
const BY_TYPE = [
    'Zerbia' => 'tapis', 'Tapis' => 'tapis', 'Hanbel' => 'tapis', 'Boucherouite' => 'tapis',
    'Coussin' => 'linge-maison', 'Couverture' => 'linge-maison', 'Nappe' => 'linge-maison', 'Tissu' => 'tissus',
    'Théière' => 'dinanderie', 'Gourde' => 'dinanderie', 'Gobelet' => 'dinanderie',
    'Plateau' => '?', 'Mug' => '?', 'Tajine' => '?', 'Lampe' => '?', 'Boîte' => '?',
    'Bol' => 'ceramique', 'Poterie' => 'ceramique', 'Revêtement' => 'zellige', 'Banc' => 'zellige',
    'Salon' => 'mobilier', 'Fauteuil' => 'mobilier', 'Salle à manger' => 'mobilier', 'Table' => 'mobilier',
    'Sculpture' => 'objets-bois', 'Ustensile' => 'objets-bois', 'Panier' => 'vannerie',
    'Tableau' => 'decoration', 'Bougie' => 'decoration',
    'Porte-menu' => 'maroquinerie', 'Pouf' => 'maroquinerie', 'Tapis en cuir' => 'maroquinerie',
];

function byMatter(string $type, array $matters): ?string
{
    if (array_intersect($matters, ['Cuivre', 'Laiton', 'Argent'])) {
        return 'dinanderie';
    }
    if (array_intersect($matters, ['Céramique', 'Terre cuite'])) {
        return 'ceramique';
    }
    if (in_array('Zellige', $matters, true)) {
        return 'zellige';
    }
    if (in_array('Cuir', $matters, true)) {
        return 'maroquinerie';
    }

    return $type === 'Boîte' ? 'decoration' : null;
}

/* The default category lives in two rows, `product` and its shop copy, and
   PrestaShop reads the shop copy for the breadcrumb and the canonical URL.
   This is the only place the script names the shop table, and the only
   column it writes there is id_category_default — never a price (test 637). */
/**
 * A category moved under another parent, its access groups KEPT:
 * Category::update() rewrites them from `groupBox`, and an empty groupBox
 * means the three default groups — a category open to fewer would open up.
 */
function moveCategory(int $id, int $parent): bool
{
    $c = new Category($id);
    $c->groupBox = array_map('intval', array_column((array) Db::getInstance()->executeS(
        'SELECT id_group FROM `' . _DB_PREFIX_ . 'category_group` WHERE id_category = ' . $id), 'id_group'));
    $c->id_parent = $parent;

    return (bool) $c->update();
}

function setDefaultCategory(Db $db, int $idProduct, int $idCategory): void
{
    foreach (['product', 'product_shop'] as $t) {
        $db->update($t, ['id_category_default' => $idCategory], 'id_product = ' . $idProduct);
    }
}

/* ── rollback ─────────────────────────────────────────────────────────────── */
if ($rollback) {
    $L = is_file($ledgerPath) ? json_decode((string) file_get_contents($ledgerPath), true) : null;
    if (!is_array($L)) {
        exit("Nothing to roll back: no ledger.\n");
    }
    foreach ($L['defaults'] as $d) {
        setDefaultCategory($db, (int) $d['product'], (int) $d['old']);
    }
    foreach ($L['links'] as $k) {
        $db->delete('category_product', 'id_category = ' . (int) $k['category'] . ' AND id_product = ' . (int) $k['product']);
    }
    foreach ($L['layered'] as $id) {
        $db->delete('layered_category', 'id_layered_category = ' . (int) $id);
    }
    foreach (array_reverse($L['created']) as $id) {
        $c = new Category((int) $id);
        if (Validate::isLoadedObject($c)) {
            $c->delete();
        }
    }
    foreach (array_reverse($L['moved']) as $m) {
        moveCategory((int) $m['id'], (int) $m['parent']);
    }
    foreach ($L['positions'] ?? [] as $p) {
        $db->update('category', ['position' => (int) $p['position']], 'id_category = ' . (int) $p['id_category']);
        if ($p['id_shop'] !== null) {
            $db->update('category_shop', ['position' => (int) $p['shop_position']], 'id_category = ' . (int) $p['id_category'] . ' AND id_shop = ' . (int) $p['id_shop']);
        }
    }
    foreach ($L['renamed'] as $r) {
        $db->update('category_lang', ['name' => pSQL($r['name']), 'link_rewrite' => pSQL($r['link_rewrite'])],
            'id_category = ' . (int) $r['id'] . ' AND id_lang = ' . (int) $r['lang'] . ' AND id_shop = ' . (int) $r['shop']);
    }
    Category::regenerateEntireNtree();
    try { Module::getInstanceByName('ps_facetedsearch')->invalidateLayeredFilterBlockCache(); } catch (\Throwable $e) {}
    rename($ledgerPath, $ledgerPath . '.rolled-back-' . date('Ymd-His'));
    printf("Rolled back: %d default(s), %d link(s), %d filter row(s), %d categor(y/ies) deleted, %d moved back, %d name row(s).\n",
        count($L['defaults']), count($L['links']), count($L['layered']), count($L['created']), count($L['moved']), count($L['renamed']));
    exit(0);
}

if ($apply && is_file($ledgerPath)) {
    exit("Already applied (ledger present). Run --rollback first.\n");
}

/* ── 1 · the placement, computed ──────────────────────────────────────────── */
$rows = (array) $db->executeS("SELECT p.id_product, p.id_category_default,
    (SELECT fvl.value FROM `{$P}feature_product` fp JOIN `{$P}feature_value_lang` fvl ON fvl.id_feature_value = fp.id_feature_value AND fvl.id_lang = " . LANG_FR . "
      WHERE fp.id_product = p.id_product AND fp.id_feature = " . F_TYPE . " LIMIT 1) AS t,
    (SELECT GROUP_CONCAT(fvl.value) FROM `{$P}feature_product` fp JOIN `{$P}feature_value_lang` fvl ON fvl.id_feature_value = fp.id_feature_value AND fvl.id_lang = " . LANG_FR . "
      WHERE fp.id_product = p.id_product AND fp.id_feature = " . F_MATTER . ") AS m,
    (SELECT GROUP_CONCAT(cp.id_category) FROM `{$P}category_product` cp WHERE cp.id_product = p.id_product AND cp.id_category IN (" . implode(',', array_keys(TRADES)) . ")) AS tr
   FROM `{$P}product` p WHERE p.active = 1");

$place = [];
$unplaced = [];
foreach ($rows as $r) {
    $type = (string) $r['t'];
    $matters = array_values(array_filter(explode(',', (string) $r['m'])));
    $trades = array_map(static function ($c) { return TRADES[(int) $c]; }, array_filter(explode(',', (string) $r['tr'])));
    $leaf = null;
    foreach (['habillement', 'beaute', 'terroir', 'bijoux', 'cuir'] as $trade) {
        if (in_array($trade, $trades, true) && isset(BY_TRADE[$trade][$type])) {
            $leaf = BY_TRADE[$trade][$type];
            break;
        }
    }
    if ($leaf === null && isset(BY_TYPE[$type])) {
        $leaf = BY_TYPE[$type] === '?' ? byMatter($type, $matters) : BY_TYPE[$type];
    }
    if ($leaf === null) {
        $unplaced[$type === '' ? '(no Type)' : $type][] = (int) $r['id_product'];
        continue;
    }
    $place[(int) $r['id_product']] = ['leaf' => $leaf, 'default' => (int) $r['id_category_default']];
}

$count = [];
foreach ($place as $p) {
    $count[$p['leaf']] = ($count[$p['leaf']] ?? 0) + 1;
}

printf("%s\n", $apply ? 'APPLYING' : 'DRY RUN (add --apply)');
foreach (PARENTS as $key => [$id, $fr]) {
    $leaves = array_keys(array_filter(CATEGORIES, static function ($c) use ($key) { return $c[0] === $key; }));
    $n = isset($count[$key]) ? $count[$key] : 0;
    foreach ($leaves as $l) {
        $n += $count[$l] ?? 0;
    }
    printf("  %-26s %4d %s\n", $fr, $n, $id > 0 ? "(reuses $id)" : '(new)');
    foreach ($leaves as $l) {
        printf("      %-28s %4d %s\n", CATEGORIES[$l][2], $count[$l] ?? 0, CATEGORIES[$l][1] > 0 ? '(reuses ' . CATEGORIES[$l][1] . ')' : '');
    }
}
printf("  placed: %d of %d active · not placed: %d\n", count($place), count($rows), array_sum(array_map('count', $unplaced)));
foreach ($unplaced as $t => $ids) {
    printf("    not placed — %s: %d\n", $t, count($ids));
}

if (!$apply) {
    exit(0);
}

/* ── 2 · the ledger, before any write ─────────────────────────────────────── */
$L = ['applied_at' => date('Y-m-d H:i:s'), 'renamed' => [], 'moved' => [], 'created' => [], 'links' => [], 'defaults' => [], 'layered' => [], 'unplaced' => $unplaced];
$save = static function () use (&$L, $ledgerPath): void {
    if (file_put_contents($ledgerPath, json_encode($L, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) === false) {
        exit("STOPPED: the ledger could not be written.\n");
    }
};
$L['positions'] = (array) $db->executeS("SELECT c.id_category, c.position, cs.id_shop, cs.position AS shop_position
    FROM `{$P}category` c LEFT JOIN `{$P}category_shop` cs ON cs.id_category = c.id_category");
$save();

$langIds = [];
foreach (Language::getLanguages(false) as $l) {
    $langIds[strtolower((string) $l['iso_code'])] = (int) $l['id_lang'];
}

$rename = static function (int $id, string $fr, string $ar, string $en, string $slug) use ($db, $P, $langIds, &$L, $save): void {
    $words = ['fr' => $fr, 'ar' => $ar, 'en' => $en];
    foreach ((array) $db->executeS("SELECT id_lang, id_shop, name, link_rewrite FROM `{$P}category_lang` WHERE id_category = {$id}") as $row) {
        $iso = (string) array_search((int) $row['id_lang'], $langIds, true);
        $new = $words[$iso] ?? $fr;
        if ($row['name'] === $new && $row['link_rewrite'] === $slug) {
            continue;
        }
        $L['renamed'][] = ['id' => $id, 'lang' => (int) $row['id_lang'], 'shop' => (int) $row['id_shop'], 'name' => $row['name'], 'link_rewrite' => $row['link_rewrite']];
        $save();
        $db->update('category_lang', ['name' => pSQL($new), 'link_rewrite' => pSQL($slug)],
            "id_category = {$id} AND id_lang = " . (int) $row['id_lang'] . ' AND id_shop = ' . (int) $row['id_shop']);
    }
};

$create = static function (int $parent, string $fr, string $ar, string $en, string $slug) use ($langIds, &$L, $save): int {
    $c = new Category();
    $c->id_parent = $parent;
    $c->active = 1;
    $c->id_shop_default = (int) Configuration::get('PS_SHOP_DEFAULT');
    $words = ['fr' => $fr, 'ar' => $ar, 'en' => $en];
    foreach ($langIds as $iso => $idLang) {
        $c->name[$idLang] = $words[$iso] ?? $fr;
        $c->link_rewrite[$idLang] = $slug;
        $c->description[$idLang] = '';
    }
    if (!$c->add()) {
        exit("STOPPED: « $fr » could not be created. The ledger holds what was done (--rollback).\n");
    }
    $L['created'][] = (int) $c->id;
    $save();

    return (int) $c->id;
};

/* Through the object: it recomputes level_depth for the category and its
   children (a direct UPDATE leaves them stale). It also renumbers siblings —
   hence the snapshot of every position in the ledger, restored on rollback. */
$move = static function (int $id, int $parent) use ($db, &$L, $save): void {
    $old = (int) $db->getValue('SELECT id_parent FROM `' . _DB_PREFIX_ . "category` WHERE id_category = {$id}");
    if ($old === $parent) {
        return;
    }
    $L['moved'][] = ['id' => $id, 'parent' => $old];
    $save();
    if (!moveCategory($id, $parent)) {
        exit("STOPPED: category $id could not be moved. The ledger holds what was done (--rollback).\n");
    }
};

/* ── 3 · the categories ───────────────────────────────────────────────────── */
/* The root is the home category: never renamed (on 2026-10-06 the first run
   renamed « Univers du Maroc » 186 « Art du Maroc » — the ledger keeps it). */

$ids = [];
foreach (PARENTS as $key => [$id, $fr, $ar, $en, $slug]) {
    if ($id > 0) {
        $move($id, ROOT);
        $rename($id, $fr, $ar, $en, $slug);
        $ids[$key] = $id;
    } else {
        $ids[$key] = $create(ROOT, $fr, $ar, $en, $slug);
    }
}
Category::regenerateEntireNtree();

foreach (CATEGORIES as $key => [$parentKey, $id, $fr, $ar, $en, $slug]) {
    if (($count[$key] ?? 0) === 0) {
        continue;
    }
    if ($id > 0) {
        $move($id, $ids[$parentKey]);
        $rename($id, $fr, $ar, $en, $slug);
        $ids[$key] = $id;
    } else {
        $ids[$key] = $create($ids[$parentKey], $fr, $ar, $en, $slug);
    }
}
Category::regenerateEntireNtree();

/* ── 4 · the links and the default category ──────────────────────────────── */
foreach ($place as $idProduct => $p) {
    $target = $ids[$p['leaf']];
    if ((int) $db->getValue("SELECT COUNT(*) FROM `{$P}category_product` WHERE id_category = {$target} AND id_product = {$idProduct}") === 0) {
        $L['links'][] = ['category' => $target, 'product' => $idProduct];
        $save();
        $pos = (int) $db->getValue("SELECT IFNULL(MAX(position), -1) + 1 FROM `{$P}category_product` WHERE id_category = {$target}");
        $db->insert('category_product', ['id_category' => $target, 'id_product' => $idProduct, 'position' => $pos], false, true, Db::INSERT_IGNORE);
    }
    if ($p['default'] !== $target) {
        $L['defaults'][] = ['product' => $idProduct, 'old' => $p['default'], 'new' => $target];
        $save();
        setDefaultCategory($db, $idProduct, $target);
    }
}

/* ── 5 · the filters: a page with no row in layered_category has none ────────
   The rule of the taxonomy phases: a filter where it filters something — at
   least 5 active products carrying it and 2 distinct values. A parent gets
   « Catégories » first (its children). Price wherever 2 products. */
$features = [7, 8, 4, 5];
$facetRows = static function (int $idCat) use ($db, $P, $features): array {
    $b = $db->getRow("SELECT nleft, nright FROM `{$P}category` WHERE id_category = {$idCat}");
    $in = "SELECT DISTINCT cp.id_product FROM `{$P}category_product` cp JOIN `{$P}category` c ON c.id_category = cp.id_category
            JOIN `{$P}product` p ON p.id_product = cp.id_product AND p.active = 1
           WHERE c.nleft >= " . (int) $b['nleft'] . ' AND c.nright <= ' . (int) $b['nright'];
    $out = [];
    if ((int) $db->getValue("SELECT COUNT(*) FROM `{$P}category` WHERE id_parent = {$idCat} AND active = 1") >= 2) {
        $out[] = ['type' => 'category', 'id_value' => 0];
    }
    foreach ($features as $f) {
        $r = $db->getRow("SELECT COUNT(DISTINCT fp.id_product) n, COUNT(DISTINCT fp.id_feature_value) v FROM `{$P}feature_product` fp
                           WHERE fp.id_feature = {$f} AND fp.id_product IN ({$in})");
        if ((int) $r['n'] >= 5 && (int) $r['v'] >= 2) {
            $out[] = ['type' => 'id_feature', 'id_value' => $f];
        }
    }
    if ((int) $db->getValue("SELECT COUNT(*) FROM ({$in}) x") >= 2) {
        $out[] = ['type' => 'price', 'id_value' => 0];
    }

    return $out;
};
$shop = (int) Context::getContext()->shop->id;
foreach ($ids as $key => $idCat) {
    if ((int) $db->getValue("SELECT COUNT(*) FROM `{$P}layered_category` WHERE id_category = {$idCat}") > 0) {
        continue;
    }
    $pos = 0;
    foreach ($facetRows($idCat) as $f) {
        $db->insert('layered_category', ['id_shop' => $shop, 'controller' => 'category', 'id_category' => $idCat, 'id_value' => $f['id_value'],
            'type' => pSQL($f['type']), 'position' => $pos++, 'filter_type' => 0, 'filter_show_limit' => 0]);
        $L['layered'][] = (int) $db->Insert_ID();
    }
    $save();
}
/* The root itself (the Marketplace): « Catégories » first, if it has none. */
if ((int) $db->getValue("SELECT COUNT(*) FROM `{$P}layered_category` WHERE id_category = " . ROOT . " AND type = 'category'") === 0) {
    $db->insert('layered_category', ['id_shop' => $shop, 'controller' => 'category', 'id_category' => ROOT, 'id_value' => 0,
        'type' => 'category', 'position' => 0, 'filter_type' => 0, 'filter_show_limit' => 0]);
    $L['layered'][] = (int) $db->Insert_ID();
    $save();
}
try { Module::getInstanceByName('ps_facetedsearch')->invalidateLayeredFilterBlockCache(); } catch (\Throwable $e) {}

/* ── 6 · the nested tree, regenerated THEN checked ────────────────────────── */
Category::regenerateEntireNtree();
$broken = (int) $db->getValue("SELECT COUNT(*) FROM `{$P}category` WHERE nleft >= nright");
$outside = (int) $db->getValue("SELECT COUNT(*) FROM `{$P}category` c JOIN `{$P}category` p ON p.id_category = c.id_parent
      WHERE c.id_parent > 0 AND (c.nleft <= p.nleft OR c.nright >= p.nright OR c.level_depth <> p.level_depth + 1)");
printf("  APPLIED: %d categor(y/ies) created, %d moved, %d name row(s), %d link(s), %d default(s), %d filter row(s). Tree: %d inverted, %d outside its parent. Ledger: %s\n",
    count($L['created']), count($L['moved']), count($L['renamed']), count($L['links']), count($L['defaults']), count($L['layered']),
    $broken, $outside, basename($ledgerPath));
