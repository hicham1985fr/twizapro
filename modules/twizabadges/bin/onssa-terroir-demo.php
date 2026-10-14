<?php
/**
 * Owner 2026-10-14 — « Ajoute une vérification de démo pour afficher la médaille ».
 *
 * Each CERT-ONSSA assignment written by onssa-terroir.php gets a DEMONSTRATION
 * verification, through BadgeAttestationService like the « Vérifier » button:
 * basis « Données de démonstration », reference DEMO-ONSSA-<product id> (never
 * a real ONSSA number), six months. The medal then hangs on the photo.
 * Development only (twiza.pro) — nothing of this goes to twiza.ma.
 *
 *   php modules/twizabadges/bin/onssa-terroir-demo.php            dry run
 *   php modules/twizabadges/bin/onssa-terroir-demo.php --apply    write + ledger
 *   php modules/twizabadges/bin/onssa-terroir-demo.php --rollback deletes exactly the verifications --apply wrote
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
chdir('/home/u811419378/domains/twiza.pro/public_html');
require_once 'config/config.inc.php';
require_once _PS_MODULE_DIR_ . 'twizabadges/config/autoload.php';
Module::getInstanceByName('twizabadges');

use Twiza\Badges\Application\BadgeAttestationService;
use Twiza\Badges\Application\BadgeDisplayService;

const LEDGER = __DIR__ . '/onssa-terroir-demo.applied.json';
const ASSIGNMENTS = __DIR__ . '/onssa-terroir.applied.json';
const EMPLOYEE = 1;
const BASIS = 'Données de démonstration — environnement de développement';

$db = Db::getInstance();
$P = _DB_PREFIX_;

if (in_array('--rollback', $argv, true)) {
    $ledger = is_file(LEDGER) ? json_decode((string) file_get_contents(LEDGER), true) : null;
    if (!is_array($ledger)) {
        exit("Nothing to roll back: no ledger.\n");
    }
    $db->execute("DELETE FROM `{$P}ts_badge_attestation` WHERE `id_ts_badge_attestation` IN ("
        . implode(',', array_map('intval', $ledger['attestations'] ?: [0])) . ')');
    BadgeDisplayService::forget();
    rename(LEDGER, LEDGER . '.rolled-back-' . date('Ymd-His'));
    exit(sprintf("Deleted %d demo verification(s).\n", count($ledger['attestations'])));
}

$apply = in_array('--apply', $argv, true);
if ($apply && is_file(LEDGER)) {
    exit("Already applied (ledger exists). Roll back first.\n");
}
$source = is_file(ASSIGNMENTS) ? json_decode((string) file_get_contents(ASSIGNMENTS), true) : null;
if (!is_array($source)) {
    exit("Run onssa-terroir.php --apply first.\n");
}

$service = new BadgeAttestationService();
$ends = date('Y-m-d', strtotime('+6 months')) . ' 23:59:59';
$ledger = ['applied_at' => date('c'), 'attestations' => []];
$refused = [];
foreach ($source['assignments'] as $idAssignment) {
    $idProduct = (int) $db->getValue("SELECT `entity_id` FROM `{$P}ts_badge_assignment` WHERE `id_ts_badge_assignment` = " . (int) $idAssignment);
    if ($idProduct < 1) {
        continue;
    }
    if (!$apply) {
        $why = $service->refuseApproval((int) $idAssignment, BASIS, $ends, EMPLOYEE, 'DEMO-ONSSA-' . $idProduct);
        if ($why !== '') {
            $refused[$idProduct] = $why;
        }
        continue;
    }
    $r = $service->approve((int) $idAssignment, BASIS, 'DEMO-ONSSA-' . $idProduct, $ends, EMPLOYEE);
    if ($r['ok']) {
        $ledger['attestations'][] = (int) $r['id'];
    } else {
        $refused[$idProduct] = $r['message'];
    }
}

printf("%s: %d assignment(s), ends %s; refused %d%s\n", $apply ? 'APPLIED' : 'DRY RUN (add --apply)', count($source['assignments']),
    $ends, count($refused), $refused ? ' ' . json_encode(array_slice($refused, 0, 3, true), JSON_UNESCAPED_UNICODE) : '');
if ($apply) {
    file_put_contents(LEDGER, json_encode($ledger, JSON_PRETTY_PRINT));
    printf("Verified %d.\n", count($ledger['attestations']));
}
