<?php
/**
 * Owner 2026-10-14 — « create a category page for the univers Cuivre de Fès ».
 *
 * The five rug univers each have a category under « Nos univers » 194
 * (195–199); Cuivre de Fès had none. This makes one beside them, named like the
 * univers in its three languages, and puts in it what the univers holds (#1249,
 * placed by univers-fill.php).
 *
 *   php modules/twizauniverse/bin/univers-category-fes.php            dry run
 *   php modules/twizauniverse/bin/univers-category-fes.php --apply    write + ledger
 *   php modules/twizauniverse/bin/univers-category-fes.php --rollback delete the category again
 */
chdir('/home/u811419378/domains/twiza.pro/public_html');
require_once 'config/config.inc.php';
Module::getInstanceByName('twizauniverse');

use Twiza\Universe\Universe\Infrastructure\OriginSync;
use Twiza\Universe\Universe\Infrastructure\UniverseRepository;

const LEDGER = __DIR__ . '/univers-category-fes.applied.json';
const PARENT = 194;
const REWRITE = 'univers-cuivre-de-fes';

$opt = getopt('', ['apply', 'rollback']);

if (isset($opt['rollback'])) {
    if (!is_file(LEDGER)) {
        exit("No ledger: nothing to undo.\n");
    }
    $ledger = json_decode((string) file_get_contents(LEDGER), true);
    $category = new Category((int) $ledger['id_category']);
    if (!Validate::isLoadedObject($category) || !$category->delete()) {
        exit("Category #{$ledger['id_category']} could not be deleted.\n");
    }
    OriginSync::invalidateFacets();
    rename(LEDGER, LEDGER . '.rolled-back-' . date('Ymd-His'));
    exit("Category #{$ledger['id_category']} deleted (its product links went with it).\n");
}

if (is_file(LEDGER)) {
    exit("Already applied (ledger exists). Roll back first.\n");
}

$db = Db::getInstance();
if ($db->getValue('SELECT `id_category` FROM `' . _DB_PREFIX_ . 'category_lang` WHERE `link_rewrite` = \'' . pSQL(REWRITE) . '\'')) {
    exit("A category « " . REWRITE . " » already exists.\n");
}

$repo = new UniverseRepository();
$idUniverse = $repo->idByCode('cuivre-de-fes');
$names = array_column($db->executeS('SELECT `id_lang`, `name` FROM `' . _DB_PREFIX_ . 'ts_universe_lang` WHERE `id_ts_universe` = ' . $idUniverse), 'name', 'id_lang');
$products = array_map('intval', array_column($repo->products($idUniverse), 'id_product'));

echo isset($opt['apply']) ? "APPLYING\n" : "DRY RUN (add --apply)\n";
printf("New category under « Nos univers » %d, address %s\n", PARENT, REWRITE);
foreach (Language::getLanguages(false) as $l) {
    printf("  %s: %s\n", $l['iso_code'], $names[$l['id_lang']] ?? $names[2]);
}
printf("Products: %s\n", implode(', ', array_map(static fn ($id) => '#' . $id, $products)));

if (!isset($opt['apply'])) {
    exit(0);
}

$category = new Category();
$category->id_parent = PARENT;
$category->active = 1;
foreach (Language::getLanguages(false) as $l) {
    $category->name[$l['id_lang']] = $names[$l['id_lang']] ?? $names[2];
    $category->link_rewrite[$l['id_lang']] = REWRITE;
}
if (!$category->add()) {
    exit("Category not created.\n");
}
/* Category::add() already gives it every customer group, as its siblings have. */

foreach ($products as $idProduct) {
    (new Product($idProduct))->addToCategories([(int) $category->id]);
}

file_put_contents(LEDGER, json_encode(['applied_at' => date('c'), 'id_category' => (int) $category->id, 'products' => $products], JSON_PRETTY_PRINT));
OriginSync::invalidateFacets();
printf("Category #%d created, %d product(s) linked.\n", $category->id, count($products));
