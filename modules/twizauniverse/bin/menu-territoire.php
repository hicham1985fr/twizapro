<?php
/**
 * The main menu's « Territoire » / « المناطق » link leads to /univers, where
 * the twelve regions now are (owner, 2026-10-05: « وجّه رابط المناطق إلى
 * /univers »). It used to open the CMS page « Territoires » (14), which is
 * kept, untouched.
 *
 * The link is found by where it pointed, never by its id.
 *
 *   php modules/twizauniverse/bin/menu-territoire.php            dry run
 *   php modules/twizauniverse/bin/menu-territoire.php --apply
 *   php modules/twizauniverse/bin/menu-territoire.php --rollback  puts the old addresses back
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
chdir('/home/u811419378/domains/twiza.pro/public_html');
require_once 'config/config.inc.php';
Module::getInstanceByName('twizauniverse');

$apply = in_array('--apply', $argv, true);
$rollback = in_array('--rollback', $argv, true);
$ledgerPath = __DIR__ . '/menu-territoire.applied.json';
$db = Db::getInstance();

$clearMenuCache = static function (): void {
    /* One folder per shop (ps_mainmenu/1/…json): the files are a level down. */
    foreach (array_merge(glob(_PS_CACHE_DIR_ . 'ps_mainmenu/*.json') ?: [], glob(_PS_CACHE_DIR_ . 'ps_mainmenu/*/*.json') ?: []) as $file) {
        @unlink($file);
    }
};

if ($rollback) {
    $ledger = is_file($ledgerPath) ? json_decode((string) file_get_contents($ledgerPath), true) : null;

    if (!is_array($ledger)) {
        exit("Nothing to roll back: no ledger.\n");
    }

    foreach ($ledger['menu'] as $row) {
        $db->update('linksmenutop_lang', ['link' => pSQL($row['link'])], '`id_linksmenutop` = ' . (int) $row['id_linksmenutop']
            . ' AND `id_lang` = ' . (int) $row['id_lang'] . ' AND `id_shop` = ' . (int) $row['id_shop']);
    }

    $clearMenuCache();
    rename($ledgerPath, $ledgerPath . '.rolled-back-' . date('Ymd-His'));
    printf("Rolled back: %d link(s) lead to « Territoires » again.\n", count($ledger['menu']));
    exit(0);
}

if ($apply && is_file($ledgerPath)) {
    exit("Already applied (ledger present). Run --rollback first.\n");
}

$menu = (array) $db->executeS('SELECT `id_linksmenutop`, `id_lang`, `id_shop`, `label`, `link` FROM `' . _DB_PREFIX_ . 'linksmenutop_lang`
    WHERE `link` LIKE \'%/content/14-territoires%\'');

printf("%s\n", $apply ? 'APPLYING' : 'DRY RUN (add --apply)');

$targets = [];

foreach ($menu as $row) {
    $url = Context::getContext()->link->getModuleLink('twizauniverse', 'universes', [], null, (int) $row['id_lang']);
    $path = (string) parse_url($url, PHP_URL_PATH);

    /* A switched-off language (English) has no routes loaded: its link is built as the others come out. */
    if (substr($path, -strlen('/univers')) !== '/univers') {
        $path = '/' . Language::getIsoById((int) $row['id_lang']) . '/univers';
    }

    $targets[] = $path;
    printf("  « %s » [%d]: %s → %s\n", $row['label'], $row['id_lang'], $row['link'], end($targets));
}

if (!$apply || $menu === []) {
    exit($menu === [] ? "  No link to « Territoires » found.\n" : 0);
}

file_put_contents($ledgerPath, json_encode(['applied_at' => date('Y-m-d H:i:s'), 'menu' => $menu], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

foreach ($menu as $i => $row) {
    $db->update('linksmenutop_lang', ['link' => pSQL($targets[$i])], '`id_linksmenutop` = ' . (int) $row['id_linksmenutop']
        . ' AND `id_lang` = ' . (int) $row['id_lang'] . ' AND `id_shop` = ' . (int) $row['id_shop']);
}

$clearMenuCache();
printf("  APPLIED. Ledger: %s\n", basename($ledgerPath));
