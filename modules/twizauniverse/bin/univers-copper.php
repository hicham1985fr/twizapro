<?php
/**
 * Owner 2026-10-14 — « add the other copper products to the Cuivre de Fès page ».
 *
 * Every active product whose Matière is Cuivre joins the univers Cuivre de Fès
 * (manual row, so the rule never takes it out) and its category page #286.
 * The owner's choice: they join although their partners are not in Fès.
 * Left out: #1247 (inactive), #1760 (hair dye, « cuivré » is a colour),
 * #1462 (mejdoul choker — a braided cord, copper only by its tag).
 *
 *   php modules/twizauniverse/bin/univers-copper.php            dry run
 *   php modules/twizauniverse/bin/univers-copper.php --apply    write + ledger
 *   php modules/twizauniverse/bin/univers-copper.php --rollback undo exactly what --apply wrote
 */
chdir('/home/u811419378/domains/twiza.pro/public_html');
require_once 'config/config.inc.php';
Module::getInstanceByName('twizauniverse');

use Twiza\Universe\Universe\Infrastructure\OriginSync;
use Twiza\Universe\Universe\Infrastructure\UniverseRepository;

const LEDGER = __DIR__ . '/univers-copper.applied.json';
const CATEGORY = 286;
const PRODUCTS = [1240, 1242, 1248, 1252, 1253, 1254, 1255, 1258, 1260, 2135, 2137];

$opt = getopt('', ['apply', 'rollback']);
$repo = new UniverseRepository();
$idUniverse = $repo->idByCode('cuivre-de-fes');
$db = Db::getInstance();

if (isset($opt['rollback'])) {
    if (!is_file(LEDGER)) {
        exit("No ledger: nothing to undo.\n");
    }
    $ledger = json_decode((string) file_get_contents(LEDGER), true);
    foreach ($ledger['universe_rows'] as $id) {
        $repo->removeProduct($idUniverse, (int) $id);
    }
    foreach ($ledger['category_links'] as $id) {
        (new Product((int) $id))->deleteCategory(CATEGORY);
    }
    (new OriginSync())->sync();
    OriginSync::invalidateFacets();
    rename(LEDGER, LEDGER . '.rolled-back-' . date('Ymd-His'));
    exit(sprintf("Undone: %d univers row(s), %d category link(s).\n", count($ledger['universe_rows']), count($ledger['category_links'])));
}

if (isset($opt['apply']) && is_file(LEDGER)) {
    exit("Already applied (ledger exists). Roll back first.\n");
}

$apply = isset($opt['apply']);
$have = array_map('intval', array_column($repo->products($idUniverse), 'id_product'));
$ledger = ['applied_at' => date('c'), 'universe_rows' => [], 'category_links' => []];
echo $apply ? "APPLYING\n" : "DRY RUN (add --apply)\n";

foreach (PRODUCTS as $idProduct) {
    $p = new Product($idProduct, false, 2);
    if (!Validate::isLoadedObject($p) || !$p->active) {
        exit("#$idProduct missing or inactive.\n");
    }
    $inUniverse = in_array($idProduct, $have, true);
    $inCategory = (bool) $db->getValue('SELECT 1 FROM `' . _DB_PREFIX_ . 'category_product` WHERE `id_category` = ' . CATEGORY
        . ' AND `id_product` = ' . $idProduct);
    printf("  %s%s #%d %s\n", $inUniverse ? '=' : '+', $inCategory ? '=' : '+', $idProduct, mb_substr($p->name, 0, 60));

    if (!$apply) {
        continue;
    }
    if (!$inUniverse) {
        $repo->addProduct($idUniverse, $idProduct, 'manual', 0);
        $ledger['universe_rows'][] = $idProduct;
    }
    if (!$inCategory) {
        $p->addToCategories([CATEGORY]);
        $ledger['category_links'][] = $idProduct;
    }
}

if ($apply) {
    file_put_contents(LEDGER, json_encode($ledger, JSON_PRETTY_PRINT));
    $sync = (new OriginSync())->sync();
    OriginSync::invalidateFacets();
    printf("Written: %d univers row(s), %d category link(s); Origine +%d -%d.\n", count($ledger['universe_rows']),
        count($ledger['category_links']), $sync['added'], $sync['removed']);
}
