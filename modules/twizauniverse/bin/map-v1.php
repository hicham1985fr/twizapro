<?php
/**
 * ADR-331 step 5 — the map of Morocco on /univers (owner, 2026-10-05: « في
 * صفحة العوالم يجب إضافة قسم يظهر خارطة المغرب »).
 *
 * Installs views/img/map/regions-du-maroc-2016.svg (Abdelmajid FETTAH,
 * CC BY-SA 4.0, via Wikimedia Commons) as the map — cleaned by RegionMapSvg
 * into img/twizauniverse/ — and the credit the licence requires.
 *
 *   php modules/twizauniverse/bin/map-v1.php            dry run
 *   php modules/twizauniverse/bin/map-v1.php --apply
 *   php modules/twizauniverse/bin/map-v1.php --rollback  puts the previous map (or none) and credit back
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
chdir('/home/u811419378/domains/twiza.pro/public_html');
require_once 'config/config.inc.php';
Module::getInstanceByName('twizauniverse');

use Twiza\Universe\Universe\Application\RegionMap;
use Twiza\Universe\Universe\Domain\RegionMapSvg;

const SOURCE = _PS_MODULE_DIR_ . 'twizauniverse/views/img/map/regions-du-maroc-2016.svg';
const CREDIT = 'Carte : « Régions du Maroc 2016 », Abdelmajid FETTAH, CC BY-SA 4.0, via Wikimedia Commons (couleurs adaptées)';
const CREDIT_URL = 'https://commons.wikimedia.org/wiki/File:R%C3%A9gions_du_Maroc_2016.svg';

$apply = in_array('--apply', $argv, true);
$rollback = in_array('--rollback', $argv, true);
$ledgerPath = __DIR__ . '/map-v1.applied.json';
$map = new RegionMap();

if ($rollback) {
    $ledger = is_file($ledgerPath) ? json_decode((string) file_get_contents($ledgerPath), true) : null;

    if (!is_array($ledger)) {
        exit("Nothing to roll back: no ledger.\n");
    }

    if ($ledger['previous_map'] === null) {
        $map->delete();
    } else {
        file_put_contents($map->path(), base64_decode($ledger['previous_map']));
    }

    Configuration::updateValue(RegionMap::CFG_CREDIT, (string) $ledger['previous_credit']);
    Configuration::updateValue(RegionMap::CFG_CREDIT_URL, (string) $ledger['previous_credit_url']);
    rename($ledgerPath, $ledgerPath . '.rolled-back-' . date('Ymd-His'));
    exit("Rolled back: the previous map and credit are back.\n");
}

if ($apply && is_file($ledgerPath)) {
    exit("Already applied (ledger present). Run --rollback first.\n");
}

$clean = RegionMapSvg::clean((string) @file_get_contents(SOURCE));
printf("%s\n  source: %s\n  regions found: %d, missing: %s, error: %s\n  credit: %s\n", $apply ? 'APPLYING' : 'DRY RUN (add --apply)',
    basename(SOURCE), count($clean['found']), $clean['missing'] === [] ? 'none' : implode(', ', $clean['missing']), $clean['error'] ?: 'none', CREDIT);

if (!$apply || !$clean['ok']) {
    exit($clean['ok'] ? 0 : 1);
}

file_put_contents($ledgerPath, json_encode([
    'applied_at' => date('Y-m-d H:i:s'),
    'previous_map' => $map->exists() ? base64_encode((string) file_get_contents($map->path())) : null,
    'previous_credit' => (string) Configuration::get(RegionMap::CFG_CREDIT),
    'previous_credit_url' => (string) Configuration::get(RegionMap::CFG_CREDIT_URL),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

$stored = $map->store((string) file_get_contents(SOURCE));

if (!$stored['ok']) {
    exit('  Stopped: ' . $stored['error'] . "\n");
}

RegionMap::setCredit(CREDIT, CREDIT_URL);
printf("  APPLIED. Ledger: %s\n", basename($ledgerPath));
