<?php
/**
 * ADR-331 step 2 — the first univers: « Maroc » and six territorial ones.
 *
 * The owner, 2026-10-04: « العوالم الأولى الخمسة الحالية و أيضا Cuivre de
 * Fès »; « العالم الافتراضي الأول هو عالم المغرب ». Each is created with its
 * names (FR, AR; EN from the category where it had one), its scope, the
 * categories it admits, and — so no page empties — the products its old
 * category held, as MANUAL members. The engine (step 3) adds the rest.
 *
 *   php modules/twizauniverse/bin/univers-v1.php            dry run
 *   php modules/twizauniverse/bin/univers-v1.php --apply
 *   php modules/twizauniverse/bin/univers-v1.php --rollback  removes exactly the univers --apply created
 *
 * The categories under « Nos Univers » are not touched here (step 2b
 * redirects them). Nothing is sent outward; no price is read.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
chdir('/home/u811419378/domains/twiza.pro/public_html');
require_once 'config/config.inc.php';
Module::getInstanceByName('twizauniverse');

use Twiza\Universe\Universe\Domain\Scope;
use Twiza\Universe\Universe\Infrastructure\UniverseRepository;

$apply = in_array('--apply', $argv, true);
$rollback = in_array('--rollback', $argv, true);
$ledgerPath = __DIR__ . '/univers-v1.applied.json';
$repo = new UniverseRepository();
$db = Db::getInstance();
$P = _DB_PREFIX_;
$EMPLOYEE = 1;

if ($rollback) {
    $ledger = is_file($ledgerPath) ? json_decode((string) file_get_contents($ledgerPath), true) : null;

    if (!is_array($ledger)) {
        exit("Nothing to roll back: no ledger.\n");
    }

    foreach ($ledger['universes'] as $id) {
        $repo->purge((int) $id);
    }

    rename($ledgerPath, $ledgerPath . '.rolled-back-' . date('Ymd-His'));
    printf("Rolled back: %d univers removed.\n", count($ledger['universes']));
    exit(0);
}

if ($apply && is_file($ledgerPath)) {
    exit("Already applied (ledger present). Run --rollback first.\n");
}

$langs = [];

foreach (Language::getLanguages(false) as $l) {
    $langs[strtolower($l['iso_code'])] = (int) $l['id_lang'];
}

$home = (int) Configuration::get('PS_HOME_CATEGORY');
$rugs = 134;   /* « Univers du Tapis » */
$copper = 133; /* « Univers du Cuivre » */

/* code => [names, rewrite, places, categories, old category whose products become members] */
$wanted = [
    'maroc' => [['fr' => 'Maroc', 'ar' => 'المغرب', 'en' => 'Morocco'], 'maroc',
        [[Scope::COUNTRY, 0]], [$home], 0, true],
    'tapis-de-boujaad' => [['fr' => 'Tapis de Boujaad', 'ar' => 'زرابي بجعد', 'en' => 'Boujaad rugs'], 'tapis-de-boujaad',
        [[Scope::PROVINCE, 131]], [$rugs], 195, false],
    'tissage-zemmour-khemisset' => [['fr' => 'Tissage Zemmour – Khémisset', 'ar' => 'نسيج زمّور – الخميسات', 'en' => 'Zemmour – Khemisset weaving'], 'tissage-zemmour-khemisset',
        [[Scope::PROVINCE, 129]], [$rugs], 196, false],
    'tapis-d-azilal' => [['fr' => 'Tapis d’Azilal', 'ar' => 'زرابي أزيلال', 'en' => 'Azilal rugs'], 'tapis-d-azilal',
        [[Scope::PROVINCE, 98]], [$rugs], 197, false],
    'tapis-beni-ouarain' => [['fr' => 'Tapis Beni Ouarain', 'ar' => 'زرابي بني وارين', 'en' => 'Beni Ouarain rugs'], 'tapis-beni-ouarain',
        [[Scope::PROVINCE, 105], [Scope::PROVINCE, 166]], [$rugs], 198, false],
    'tapis-de-taznakht' => [['fr' => 'Tapis de Taznakht', 'ar' => 'زرابي تازناخت', 'en' => 'Taznakht rugs'], 'tapis-de-taznakht',
        [[Scope::CITY, 3421]], [$rugs], 199, false],
    'cuivre-de-fes' => [['fr' => 'Cuivre de Fès', 'ar' => 'نحاس فاس', 'en' => 'Fez copper'], 'cuivre-de-fes',
        [[Scope::CITY, 2431]], [$copper], 0, false],
];

$ledger = ['applied_at' => date('Y-m-d H:i:s'), 'universes' => []];
$position = 0;

printf("%s\n", $apply ? 'APPLYING' : 'DRY RUN (add --apply)');

foreach ($wanted as $code => [$names, $rewrite, $places, $categories, $oldCategory, $isRoot]) {
    if ($repo->idByCode($code) > 0) {
        printf("  %-28s already there\n", $code);
        continue;
    }

    $members = $oldCategory > 0 ? array_map('intval', array_column((array) $db->executeS(
        "SELECT cp.`id_product` FROM `{$P}category_product` cp
           JOIN `{$P}product` p ON p.`id_product` = cp.`id_product` AND p.`active` = 1
          WHERE cp.`id_category` = " . (int) $oldCategory), 'id_product')) : [];

    printf("  %-28s scope %-28s categories %-6s members %d\n", $code,
        implode(' + ', array_map(static function ($p) { return $p[0] . ':' . $p[1]; }, $places)),
        implode(',', $categories), count($members));

    if (!$apply) {
        continue;
    }

    $translations = [];

    foreach ($names as $iso => $name) {
        if (isset($langs[$iso])) {
            $translations[$langs[$iso]] = ['name' => $name, 'link_rewrite' => $rewrite];
        }
    }

    $id = $repo->save(0, ['code' => $code, 'is_root' => $isRoot, 'active' => true, 'position' => $position++], $translations, $EMPLOYEE);

    if ($id < 1) {
        file_put_contents($ledgerPath, json_encode($ledger, JSON_PRETTY_PRINT));
        exit("Stopped: $code could not be created. The ledger is written: --rollback undoes the rest.\n");
    }

    $ledger['universes'][] = $id;
    $repo->setPlaces($id, array_map(static function ($p) { return ['level' => $p[0], 'id_place' => (int) $p[1]]; }, $places));
    $repo->setCategories($id, $categories);

    foreach ($members as $idProduct) {
        $repo->addProduct($id, $idProduct, 'manual', $EMPLOYEE);
    }
}

if ($apply) {
    file_put_contents($ledgerPath, json_encode($ledger, JSON_PRETTY_PRINT));
    printf("  APPLIED: %d univers. Ledger: %s\n", count($ledger['universes']), basename($ledgerPath));
}
