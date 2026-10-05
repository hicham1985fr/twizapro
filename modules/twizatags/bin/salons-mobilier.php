<?php
/**
 * The salons join the collection « Mobilier » (208) — owner, 2026-10-05:
 * « أضف الصالونات إلى Mobilier ». « Mobilier » had no product; with them it
 * shows in the collection bar and gets its page.
 *
 * The salons are the products whose Type is « Salon » (written by
 * types-maison-deco.php): found by their Type, never by a list of ids. Only
 * the salons: the armchair, the pouf and the dining sets were asked about in
 * the same question and are not part of the answer.
 *
 * Through TagCatalogueService::tagProducts — what the tags screen does.
 *
 *   php modules/twizatags/bin/salons-mobilier.php            dry run
 *   php modules/twizatags/bin/salons-mobilier.php --apply
 *   php modules/twizatags/bin/salons-mobilier.php --rollback  takes out exactly what --apply put in
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
chdir('/home/u811419378/domains/twiza.pro/public_html');
require_once 'config/config.inc.php';
Module::getInstanceByName('twizatags');

use Twiza\Tags\Application\TagCatalogueService;

$apply = in_array('--apply', $argv, true);
$rollback = in_array('--rollback', $argv, true);
$ledgerPath = __DIR__ . '/salons-mobilier.applied.json';
$db = Db::getInstance();
$P = _DB_PREFIX_;
$service = new TagCatalogueService();

$mobilier = (int) $db->getValue("SELECT c.id_category FROM `{$P}category` c
    JOIN `{$P}category_lang` cl ON cl.id_category = c.id_category AND cl.id_lang = 2
   WHERE c.id_parent = 202 AND cl.link_rewrite = 'mobilier'");

if ($mobilier < 1) {
    exit("Stopped: no collection « mobilier » under « Familles commerciales ».\n");
}

if ($rollback) {
    $ledger = is_file($ledgerPath) ? json_decode((string) file_get_contents($ledgerPath), true) : null;

    if (!is_array($ledger)) {
        exit("Nothing to roll back: no ledger.\n");
    }

    $r = $service->tagProducts((int) $ledger['collection'], array_map('intval', $ledger['added']), false);
    rename($ledgerPath, $ledgerPath . '.rolled-back-' . date('Ymd-His'));
    printf("Rolled back: %d product(s) taken out of the collection.\n", (int) $r['changed']);
    exit(0);
}

if ($apply && is_file($ledgerPath)) {
    exit("Already applied (ledger present). Run --rollback first.\n");
}

$salons = (array) $db->executeS("SELECT fp.id_product, pl.name,
        (SELECT COUNT(*) FROM `{$P}category_product` cp WHERE cp.id_product = fp.id_product AND cp.id_category = {$mobilier}) AS already
      FROM `{$P}feature_product` fp
      JOIN `{$P}feature_value_lang` l ON l.id_feature_value = fp.id_feature_value AND l.id_lang = 2 AND l.value = 'Salon'
      JOIN `{$P}product_lang` pl ON pl.id_product = fp.id_product AND pl.id_lang = 2 AND pl.id_shop = 1
     WHERE fp.id_feature = 7 ORDER BY fp.id_product");

$todo = [];
printf("%s — « Mobilier » (%d)\n", $apply ? 'APPLYING' : 'DRY RUN (add --apply)', $mobilier);

foreach ($salons as $s) {
    printf("  %d %s%s\n", $s['id_product'], $s['name'], (int) $s['already'] ? '  (already there)' : '');

    if (!(int) $s['already']) {
        $todo[] = (int) $s['id_product'];
    }
}

if (!$apply || $todo === []) {
    exit($todo === [] ? "  Nothing to add.\n" : 0);
}

file_put_contents($ledgerPath, json_encode(['applied_at' => date('Y-m-d H:i:s'), 'collection' => $mobilier, 'added' => $todo], JSON_PRETTY_PRINT));
$r = $service->tagProducts($mobilier, $todo, true);
printf("  APPLIED: %d product(s) added. Ledger: %s\n", (int) $r['changed'], basename($ledgerPath));
