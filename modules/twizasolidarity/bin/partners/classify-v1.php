<?php
/**
 * THE PARTNER ROLE, WHERE THE PARTNER SAID IT — and only there.
 *
 * 74 partners sat on `unspecified` (2026-09-27). PartnerKind's rule is that a
 * role is a DECLARATION, never an inference: « Coopérative Al Qods » is the
 * partner quoting its own legal form. The same holds for the description the
 * partner wrote about itself: « La coopérative X se spécialise… », « notre
 * atelier-boutique », « un maître artisan » are the partner's words.
 *
 * So `classify-v1.decisions.json` holds 32 rows, each with the quotation that
 * justifies it:
 *   · 29 production units — « coopérative » in their own text, or in the
 *     registered name written with zeros (« C00PERATIVE ARTINA »), which
 *     `declaredByLegalName()` could not read;
 *   · 3 artisans — « notre atelier », « artisane », « maître artisan ».
 *
 * DELIBERATELY NOT APPLIED: « reseller ». Two descriptions read like one
 * (« rassembler… les pépites », « une sélection de produits »), but the
 * reseller kind puts a DUTY on the partner — name the real producer before any
 * offer is approved — and PartnerKind says it plainly: an unknown answered
 * with that duty is an accusation. Those two, and the 40 whose text says
 * nothing, stay `unspecified` for a human (partenaires-a-classer.csv).
 *
 *   php bin/partners/classify-v1.php              aperçu
 *   php bin/partners/classify-v1.php --apply      écrit (seulement sur un partenaire encore `unspecified`)
 *   php bin/partners/classify-v1.php --rollback   remet exactement ce que --apply a changé
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
chdir('/home/u811419378/domains/twiza.pro/public_html');
require_once 'config/config.inc.php';
require_once _PS_MODULE_DIR_ . 'twizasolidarity/config/autoload.php';
while (ob_get_level() > 0) { ob_end_flush(); }

use Twiza\Solidarity\Domain\Cooperative\PartnerKind;

$apply = in_array('--apply', $argv, true);
$rollback = in_array('--rollback', $argv, true);
$db = Db::getInstance();
$ledger = __DIR__ . '/classify-v1.applied.json';

if ($rollback) {
    $done = is_file($ledger) ? (array) json_decode((string) file_get_contents($ledger), true) : [];
    $n = 0;

    foreach ($done as $id => $row) {
        $n += $db->update('ts_cooperative', ['partner_kind' => pSQL((string) $row['from']), 'updated_at' => date('Y-m-d H:i:s')],
            'id_ts_cooperative = ' . (int) $id . " AND partner_kind = '" . pSQL((string) $row['to']) . "'") ? 1 : 0;
    }

    if (is_file($ledger)) {
        rename($ledger, $ledger . '.rolled-back-' . date('Ymd-His'));
    }

    printf("%d partenaire(s) remis à leur rôle d'avant\n", $n);
    exit(0);
}

$decisions = (array) json_decode((string) file_get_contents(__DIR__ . '/classify-v1.decisions.json'), true);
$done = $apply && is_file($ledger) ? (array) json_decode((string) file_get_contents($ledger), true) : [];
$tally = [];

foreach ($decisions as [$id, $kind, $name, $quote]) {
    if (!PartnerKind::isValid($kind) || !in_array($kind, PartnerKind::producing(), true)) {
        fwrite(STDERR, "REFUSÉ $id : « $kind » n'est pas un rôle que ce script peut écrire\n");
        continue;
    }

    $current = (string) $db->getValue('SELECT partner_kind FROM `' . _DB_PREFIX_ . 'ts_cooperative` WHERE id_ts_cooperative = ' . (int) $id);

    /* Only an UNSPECIFIED partner is touched: somebody who has already
       decided is never overwritten by a quotation. */
    if ($current !== PartnerKind::UNSPECIFIED) {
        $tally['déjà classé'] = ($tally['déjà classé'] ?? 0) + 1;
        continue;
    }

    if ($apply) {
        $db->update('ts_cooperative', ['partner_kind' => pSQL($kind), 'updated_at' => date('Y-m-d H:i:s')],
            'id_ts_cooperative = ' . (int) $id);
        $done[(int) $id] = ['from' => $current, 'to' => $kind, 'name' => $name, 'because' => $quote];
    }

    $tally[$kind] = ($tally[$kind] ?? 0) + 1;
}

if ($apply) {
    file_put_contents($ledger, json_encode($done, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n");
}

printf("%s\n", $apply ? 'APPLIQUÉ' : 'APERÇU — rien n\'est écrit (--apply pour écrire)');

foreach ($tally as $kind => $n) {
    printf("  %-16s %d\n", $kind, $n);
}
