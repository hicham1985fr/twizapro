<?php
/**
 * ADR-331 step 2b — the univers categories give way to the univers pages.
 *
 *   · « Nos Univers » (194) and its five univers categories (195–199) are
 *     switched off — never deleted, their product links kept;
 *   · their addresses answer 301: 194 → /univers, each univers category → its
 *     univers page (TS_UNIVERSE_REDIRECTS, read by actionDispatcher);
 *   · the main menu's « Univers » link (ps_mainmenu) points at /univers.
 *
 *   php modules/twizauniverse/bin/univers-redirects.php            dry run
 *   php modules/twizauniverse/bin/univers-redirects.php --apply
 *   php modules/twizauniverse/bin/univers-redirects.php --rollback  puts back exactly what --apply changed
 *
 * Nothing is sent outward; no price is read.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
chdir('/home/u811419378/domains/twiza.pro/public_html');
require_once 'config/config.inc.php';
Module::getInstanceByName('twizauniverse');

use Twiza\Universe\Universe\Infrastructure\UniverseRepository;

$apply = in_array('--apply', $argv, true);
$rollback = in_array('--rollback', $argv, true);
$ledgerPath = __DIR__ . '/univers-redirects.applied.json';
$db = Db::getInstance();
$P = _DB_PREFIX_;
$repo = new UniverseRepository();

if ($rollback) {
    $ledger = is_file($ledgerPath) ? json_decode((string) file_get_contents($ledgerPath), true) : null;

    if (!is_array($ledger)) {
        exit("Nothing to roll back: no ledger.\n");
    }

    foreach ($ledger['active'] as $idCategory => $active) {
        $category = new Category((int) $idCategory);
        $category->active = (int) $active;
        $category->update();
    }

    Configuration::updateValue(TwizaUniverse::CFG_REDIRECTS, (string) $ledger['redirects_before']);

    foreach ($ledger['menu'] as $row) {
        $db->update('linksmenutop_lang', ['link' => pSQL($row['link'])],
            '`id_linksmenutop` = ' . (int) $row['id_linksmenutop'] . ' AND `id_lang` = ' . (int) $row['id_lang']);
    }

    rename($ledgerPath, $ledgerPath . '.rolled-back-' . date('Ymd-His'));
    printf("Rolled back: %d categories, the redirects and %d menu link(s).\n", count($ledger['active']), count($ledger['menu']));
    exit(0);
}

if ($apply && is_file($ledgerPath)) {
    exit("Already applied (ledger present). Run --rollback first.\n");
}

$map = [
    194 => 0,
    195 => $repo->idByCode('tapis-de-boujaad'),
    196 => $repo->idByCode('tissage-zemmour-khemisset'),
    197 => $repo->idByCode('tapis-d-azilal'),
    198 => $repo->idByCode('tapis-beni-ouarain'),
    199 => $repo->idByCode('tapis-de-taznakht'),
];

foreach ($map as $idCategory => $idUniverse) {
    if ($idCategory !== 194 && $idUniverse < 1) {
        exit("Stopped: the univers for category $idCategory does not exist — run univers-v1.php first.\n");
    }
}

$menu = (array) $db->executeS("SELECT `id_linksmenutop`, `id_lang`, `link` FROM `{$P}linksmenutop_lang`
    WHERE `link` LIKE '%/194-nos-univers%'");

printf("%s\n", $apply ? 'APPLYING' : 'DRY RUN (add --apply)');

foreach ($map as $idCategory => $idUniverse) {
    printf("  category %d (active=%d) → %s\n", $idCategory, (int) (new Category($idCategory))->active,
        $idUniverse > 0 ? 'univers ' . $idUniverse : 'the univers index');
}

printf("  %d menu link(s) to « Nos Univers » → /univers\n", count($menu));

if (!$apply) {
    exit(0);
}

$ledger = ['applied_at' => date('Y-m-d H:i:s'), 'active' => [],
    'redirects_before' => (string) Configuration::get(TwizaUniverse::CFG_REDIRECTS), 'menu' => $menu];

foreach (array_keys($map) as $idCategory) {
    $ledger['active'][$idCategory] = (int) (new Category($idCategory))->active;
}

file_put_contents($ledgerPath, json_encode($ledger, JSON_PRETTY_PRINT));

Configuration::updateValue(TwizaUniverse::CFG_REDIRECTS, json_encode(array_map('intval', $map)));

foreach (array_keys($map) as $idCategory) {
    $category = new Category($idCategory);
    $category->active = 0;
    $category->update();
}

foreach ($menu as $row) {
    $url = Context::getContext()->link->getModuleLink('twizauniverse', 'universes', [], null, (int) $row['id_lang']);
    $path = (string) parse_url($url, PHP_URL_PATH);
    $db->update('linksmenutop_lang', ['link' => pSQL($path)],
        '`id_linksmenutop` = ' . (int) $row['id_linksmenutop'] . ' AND `id_lang` = ' . (int) $row['id_lang']);
}

printf("  APPLIED. Ledger: %s\n", basename($ledgerPath));
