<?php
/**
 * Owner 2026-10-14 — « Attribue le badge ONSSA aux produits de terroir ».
 *
 * CERT-ONSSA goes on every active product of « Terroir » (the trade category,
 * same products as the « Produits du terroir » collection), through
 * BadgeAssignmentService like a click in the badges screen. It is a CLAIM:
 * each assignment stays INVISIBLE to customers until somebody records a
 * verification with the real ONSSA certificate (number, dates). This script
 * records none — no certificate is invented.
 *
 *   php modules/twizabadges/bin/onssa-terroir.php            dry run
 *   php modules/twizabadges/bin/onssa-terroir.php --apply    write + ledger
 *   php modules/twizabadges/bin/onssa-terroir.php --rollback removes exactly the assignments --apply wrote
 *                                                           (refused by the service for one verified since)
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
chdir('/home/u811419378/domains/twiza.pro/public_html');
require_once 'config/config.inc.php';
require_once _PS_MODULE_DIR_ . 'twizabadges/config/autoload.php';
Module::getInstanceByName('twizabadges');

use Twiza\Badges\Application\BadgeAssignmentService;

const LEDGER = __DIR__ . '/onssa-terroir.applied.json';
const TERROIR = 192;
const EMPLOYEE = 1;
const NOTE = 'Produit de terroir — attribué à la demande du propriétaire le 2026-10-14 ; certificat ONSSA à vérifier';

$db = Db::getInstance();
$P = _DB_PREFIX_;
$service = new BadgeAssignmentService();
$idBadge = (int) $db->getValue("SELECT `id_ts_badge` FROM `{$P}ts_badge` WHERE `code` = 'CERT-ONSSA'");
if ($idBadge < 1) {
    exit("No CERT-ONSSA badge.\n");
}

if (in_array('--rollback', $argv, true)) {
    $ledger = is_file(LEDGER) ? json_decode((string) file_get_contents(LEDGER), true) : null;
    if (!is_array($ledger)) {
        exit("Nothing to roll back: no ledger.\n");
    }
    $kept = 0;
    foreach ($ledger['assignments'] as $id) {
        $r = $service->remove((int) $id);
        $kept += $r['ok'] ? 0 : 1;
    }
    rename(LEDGER, LEDGER . '.rolled-back-' . date('Ymd-His'));
    exit(sprintf("Removed %d assignment(s); %d kept (verified since).\n", count($ledger['assignments']) - $kept, $kept));
}

$apply = in_array('--apply', $argv, true);
if ($apply && is_file(LEDGER)) {
    exit("Already applied (ledger exists). Roll back first.\n");
}

$products = array_map('intval', array_column($db->executeS("SELECT DISTINCT cp.`id_product` FROM `{$P}category_product` cp
    JOIN `{$P}product` p ON p.`id_product` = cp.`id_product` AND p.`active` = 1
    WHERE cp.`id_category` = " . TERROIR . ' ORDER BY cp.`id_product`'), 'id_product'));

$ledger = ['applied_at' => date('c'), 'badge' => $idBadge, 'assignments' => []];
$refused = [];
foreach ($products as $idProduct) {
    if (!$apply) {
        continue;
    }
    $r = $service->assign($idBadge, 'product', $idProduct, NOTE, EMPLOYEE);
    if ($r['ok']) {
        $ledger['assignments'][] = (int) $r['id'];
    } else {
        $refused[$idProduct] = $r['message'];
    }
}

printf("%s: %d active terroir product(s)\n", $apply ? 'APPLIED' : 'DRY RUN (add --apply)', count($products));
if ($apply) {
    file_put_contents(LEDGER, json_encode($ledger, JSON_PRETTY_PRINT));
    printf("Assigned %d, refused %d%s\n", count($ledger['assignments']), count($refused),
        $refused ? ': ' . json_encode($refused, JSON_UNESCAPED_UNICODE) : '');
}
