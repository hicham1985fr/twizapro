<?php
/**
 * TWIZA Badges — demonstration badges on partners (development only).
 *
 * The owner, 2026-10-04: « partner badges must show on the partner's public
 * page; give demo data for it … we are in a development environment: apply
 * demo data to as many partners as possible ».
 *
 * Every badge here is a DEMO-* badge and every verification rests on
 * « Données de démonstration »: nothing pretends to be a real certificate, and
 * no real certification badge (ONSSA, BIO) is touched.
 *
 * For every ACTIVE partner that supplies (not a référenceur, an exhibitor or
 * an operator):
 *   · DEMO-COOP-SUPPLIER   « Fournit TWIZA aujourd'hui » — when it has an offer;
 *   · DEMO-PARTNER-HANDMADE « Fait main » — artisans, production units, associations;
 *   · DEMO-COOP-WOMEN       « Porté par des femmes » — about 2 partners in 5;
 *   · DEMO-PARTNER-YOUTH    « Emploie des jeunes » — about 1 in 4;
 *   · DEMO-COOP-VERIFIED    « Partenaire vérifié » — a claim, VERIFIED for about
 *     1 in 3 with an end date: most in 3 to 12 months, a few within 30 days
 *     and two already past, so the expiry panel and the partner's own warning
 *     have something to show.
 * The choice is a hash of the partner's code: the same partners every run.
 *
 *   php modules/twizabadges/bin/demo-partner-badges.php            dry run
 *   php modules/twizabadges/bin/demo-partner-badges.php --apply
 *   php modules/twizabadges/bin/demo-partner-badges.php --rollback  removes exactly what --apply wrote
 *
 * The ledger (demo-partner-badges.applied.json) lists every badge, assignment
 * and verification this script created; --rollback deletes those rows and
 * nothing else. Nothing is sent outward.
 *
 * @license Proprietary
 */

define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
chdir('/home/u811419378/domains/twiza.pro/public_html');
require_once 'config/config.inc.php';
require_once _PS_MODULE_DIR_ . 'twizabadges/config/autoload.php';
require_once _PS_MODULE_DIR_ . 'twizasolidarity/twizasolidarity.php';
Module::getInstanceByName('twizasolidarity');
Module::getInstanceByName('twizabadges');

use Twiza\Badges\Application\BadgeAssignmentService;
use Twiza\Badges\Application\BadgeAttestationService;
use Twiza\Badges\Application\BadgeCatalogueService;
use Twiza\Badges\Application\BadgeDisplayService;
use Twiza\Badges\Domain\BadgeScope;
use Twiza\Badges\Domain\BadgeSemantics;
use Twiza\Badges\Infrastructure\BadgeRepository;

$apply = in_array('--apply', $argv, true);
$rollback = in_array('--rollback', $argv, true);
$ledgerPath = __DIR__ . '/demo-partner-badges.applied.json';
$db = Db::getInstance();
$P = _DB_PREFIX_;
$EMPLOYEE = 1;

if ($rollback) {
    $ledger = is_file($ledgerPath) ? json_decode((string) file_get_contents($ledgerPath), true) : null;

    if (!is_array($ledger)) {
        exit("Nothing to roll back: no ledger.\n");
    }

    $ids = static function (array $list): string {
        return implode(',', array_map('intval', $list ?: [0]));
    };
    $db->execute("DELETE FROM `{$P}ts_badge_attestation` WHERE `id_ts_badge_attestation` IN (" . $ids($ledger['attestations'] ?? []) . ')');
    $db->execute("DELETE FROM `{$P}ts_badge_assignment` WHERE `id_ts_badge_assignment` IN (" . $ids($ledger['assignments'] ?? []) . ')');
    $db->execute("DELETE FROM `{$P}ts_badge_lang` WHERE `id_ts_badge` IN (" . $ids($ledger['badges'] ?? []) . ')');
    $db->execute("DELETE FROM `{$P}ts_badge` WHERE `id_ts_badge` IN (" . $ids($ledger['badges'] ?? []) . ')');
    BadgeDisplayService::forget();
    rename($ledgerPath, $ledgerPath . '.rolled-back-' . date('Ymd-His'));
    printf("Rolled back: %d verification(s), %d assignment(s), %d badge(s).\n",
        count($ledger['attestations'] ?? []), count($ledger['assignments'] ?? []), count($ledger['badges'] ?? []));
    exit(0);
}

if ($apply && is_file($ledgerPath)) {
    exit("Already applied (ledger present). Run --rollback first.\n");
}

$catalogue = new BadgeCatalogueService();
$assignments = new BadgeAssignmentService();
$attestations = new BadgeAttestationService();
$repo = new BadgeRepository();
$ledger = ['applied_at' => date('Y-m-d H:i:s'), 'badges' => [], 'assignments' => [], 'attestations' => []];
$langs = [];

foreach (Language::getLanguages(false) as $l) {
    $langs[strtolower($l['iso_code'])] = (int) $l['id_lang'];
}

/* The badges, created when missing. */
$wanted = [
    'DEMO-COOP-SUPPLIER' => null,
    'DEMO-COOP-WOMEN' => null,
    'DEMO-COOP-VERIFIED' => null,
    'DEMO-PARTNER-HANDMADE' => ['tone' => 'craft', 'icon' => 'hand',
        'fr' => 'Fait main', 'ar' => 'صنع يدوي', 'en' => 'Handmade',
        'fr_d' => 'Ce partenaire fabrique à la main (données de démonstration).',
        'ar_d' => 'يصنع هذا الشريك بيديه (بيانات تجريبية).'],
    'DEMO-PARTNER-YOUTH' => ['tone' => 'craft', 'icon' => 'group',
        'fr' => 'Emploie des jeunes', 'ar' => 'يشغّل الشباب', 'en' => 'Employs young people',
        'fr_d' => 'Ce partenaire emploie des jeunes de sa région (données de démonstration).',
        'ar_d' => 'يشغّل هذا الشريك شباباً من منطقته (بيانات تجريبية).'],
];
$badgeIds = [];

foreach ($wanted as $code => $spec) {
    $row = $repo->byCode($code);

    if ($row !== null) {
        $badgeIds[$code] = (int) $row['id_ts_badge'];
        continue;
    }

    if ($spec === null) {
        exit("Missing badge $code — run the demo seeder first.\n");
    }

    if (!$apply) {
        printf("  would create badge %s\n", $code);
        $badgeIds[$code] = 0;
        continue;
    }

    $translations = [];

    foreach (['fr', 'ar', 'en'] as $iso) {
        if (isset($langs[$iso])) {
            $translations[$langs[$iso]] = ['name' => $spec[$iso],
                'short_description' => $spec[$iso . '_d'] ?? $spec['fr_d']];
        }
    }

    $made = $catalogue->create(['code' => $code, 'entity_scope' => BadgeScope::COOPERATIVE,
        'semantics' => BadgeSemantics::DESCRIPTIVE, 'display_tone' => $spec['tone'],
        'display_icon' => $spec['icon'], 'position' => 60, 'active' => true,
        'translations' => $translations], $EMPLOYEE);

    if (empty($made['ok'])) {
        exit('Badge ' . $code . ' could not be created: ' . $made['message'] . "\n");
    }

    $badgeIds[$code] = (int) $made['id'];
    $ledger['badges'][] = (int) $made['id'];
}

/* The partners: active, and supplying. */
$partners = $db->executeS("SELECT c.`id_ts_cooperative` AS id, c.`code`, c.`partner_kind` AS kind,
        (SELECT COUNT(*) FROM `{$P}ts_cooperative_product_offer` o
          WHERE o.`id_ts_cooperative` = c.`id_ts_cooperative` AND o.`status` <> 'archived') AS offers
   FROM `{$P}ts_cooperative` c
  WHERE c.`active` = 1 AND c.`partner_kind` NOT IN ('referrer', 'exhibitor', 'operator')
  ORDER BY c.`id_ts_cooperative`");

$count = ['DEMO-COOP-SUPPLIER' => 0, 'DEMO-PARTNER-HANDMADE' => 0, 'DEMO-COOP-WOMEN' => 0,
    'DEMO-PARTNER-YOUTH' => 0, 'DEMO-COOP-VERIFIED' => 0, 'verified' => 0, 'ending' => 0, 'ended' => 0];
$verifiedRank = 0;

foreach ((array) $partners as $p) {
    $id = (int) $p['id'];
    $h = crc32((string) $p['code']);
    $give = [];

    if ((int) $p['offers'] > 0) {
        $give[] = 'DEMO-COOP-SUPPLIER';
    }

    if (in_array($p['kind'], ['artisan', 'production_unit', 'association'], true)) {
        $give[] = 'DEMO-PARTNER-HANDMADE';
    }

    if ($h % 5 < 2) {
        $give[] = 'DEMO-COOP-WOMEN';
    }

    if (($h >> 3) % 4 === 0) {
        $give[] = 'DEMO-PARTNER-YOUTH';
    }

    $verify = ($h >> 6) % 3 === 0;

    if ($verify) {
        $give[] = 'DEMO-COOP-VERIFIED';
    }

    foreach ($give as $code) {
        $idBadge = $badgeIds[$code];
        $existing = $idBadge > 0 ? $repo->assignmentOf($idBadge, 'cooperative', $id) : null;
        $idAssignment = $existing === null ? 0 : (int) $existing['id_ts_badge_assignment'];

        if ($idAssignment === 0) {
            ++$count[$code];

            if ($apply) {
                $done = $assignments->assign($idBadge, 'cooperative', $id, 'Données de démonstration', $EMPLOYEE);

                if (empty($done['ok'])) {
                    printf("  %s on %s refused: %s\n", $code, $p['code'], $done['message']);
                    continue;
                }

                $idAssignment = (int) $repo->assignmentOf($idBadge, 'cooperative', $id)['id_ts_badge_assignment'];
                $ledger['assignments'][] = $idAssignment;
            }
        }

        /* The claim: verified, with an end date spread over the year — a
           few soon, two already past (written then dated back, as a lapsed
           certificate would stand). */
        if ($code !== 'DEMO-COOP-VERIFIED' || ($apply && $repo->liveAttestationFor($idAssignment) !== null)) {
            continue;
        }

        ++$verifiedRank;
        $days = $verifiedRank <= 2 ? -10 * $verifiedRank : ($verifiedRank <= 6 ? 5 * ($verifiedRank - 2) + 3 : 90 + ($h % 270));
        $ends = date('Y-m-d', time() + $days * 86400) . ' 23:59:59';
        ++$count['verified'];

        if ($days < 0) {
            ++$count['ended'];
        } elseif ($days <= 30) {
            ++$count['ending'];
        }

        if (!$apply || $idAssignment < 1) {
            continue;
        }

        $made = $attestations->approve($idAssignment, 'Données de démonstration — environnement de développement',
            'DEMO-' . $p['code'], $days < 0 ? date('Y-m-d', time() + 86400) . ' 23:59:59' : $ends, $EMPLOYEE);

        if (empty($made['ok'])) {
            printf("  verification of %s refused: %s\n", $p['code'], $made['message']);
            continue;
        }

        $ledger['attestations'][] = (int) $made['id'];

        if ($days < 0) {
            $db->update('ts_badge_attestation', ['expires_at' => pSQL($ends)],
                '`id_ts_badge_attestation` = ' . (int) $made['id']);
        }
    }
}

BadgeDisplayService::forget();

printf("%s — %d partners\n", $apply ? 'APPLIED' : 'DRY RUN (add --apply)', count((array) $partners));

foreach (['DEMO-COOP-SUPPLIER', 'DEMO-PARTNER-HANDMADE', 'DEMO-COOP-WOMEN', 'DEMO-PARTNER-YOUTH', 'DEMO-COOP-VERIFIED'] as $code) {
    printf("  %-22s +%d assignment(s)\n", $code, $count[$code]);
}

printf("  verified: %d, of which %d end within 30 days and %d have ended\n",
    $count['verified'], $count['ending'], $count['ended']);

if ($apply) {
    file_put_contents($ledgerPath, json_encode($ledger, JSON_PRETTY_PRINT));
    printf("  ledger: %s (%d badges, %d assignments, %d verifications)\n", basename($ledgerPath),
        count($ledger['badges']), count($ledger['assignments']), count($ledger['attestations']));
}
