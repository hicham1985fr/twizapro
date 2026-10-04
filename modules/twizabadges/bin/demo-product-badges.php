<?php
/**
 * TWIZA Badges — demonstration badges on products (development only).
 *
 * The owner, 2026-10-04: « I need demo data to show badges on products too ».
 *
 * Before this, 590 of 906 active products drew a pill, every one of them a
 * DESCRIPTION (material, technique, style). No product drew a CLAIM: the
 * three product claims (Fait main, Série limitée, ONSSA/BIO) had no
 * verification, so the verified tone, the expiry and the hidden-when-lapsed
 * rule had nothing to show on a product.
 *
 * Every badge here is a DEMO-* badge and every verification rests on
 * « Données de démonstration »:
 *   · DEMO-PROD-QUALITY    « Qualité contrôlée » — a CLAIM, verified on about
 *     1 product in 4, with an end date: most in 3 to 12 months, five within
 *     30 days and three already past (so hidden — the rule a customer never
 *     sees is the one most worth seeing work);
 *   · DEMO-LIMITED         « Série limitée » — its 12 existing assignments get
 *     a verification, six months;
 *   · DEMO-PROD-BESTSELLER « Très demandé » — the most sold 15 % (order_detail);
 *   · DEMO-PROD-NEW        « Nouveauté » — added in the last 90 days;
 *   · DEMO-PROD-MOROCCO    « Fait au Maroc » — every product that would
 *     otherwise draw no pill at all.
 *
 * NOT TOUCHED: CERT-ONSSA and CERT-BIO (no real certificate is recorded
 * without its real number), and the 40 « Fait main » (DEMO-HANDMADE)
 * assignments, which wait for the owner's decision in review-handmade.csv.
 * The choice is a hash of the product id: the same products every run.
 *
 *   php modules/twizabadges/bin/demo-product-badges.php            dry run
 *   php modules/twizabadges/bin/demo-product-badges.php --apply
 *   php modules/twizabadges/bin/demo-product-badges.php --rollback  removes exactly what --apply wrote
 *
 * The ledger (demo-product-badges.applied.json) lists every badge, assignment
 * and verification this script created; --rollback deletes those rows and
 * nothing else. Nothing is sent outward.
 *
 * @license Proprietary
 */

define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
chdir('/home/u811419378/domains/twiza.pro/public_html');
require_once 'config/config.inc.php';
require_once _PS_MODULE_DIR_ . 'twizabadges/config/autoload.php';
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
$ledgerPath = __DIR__ . '/demo-product-badges.applied.json';
$db = Db::getInstance();
$P = _DB_PREFIX_;
$EMPLOYEE = 1;
$BASIS = 'Données de démonstration — environnement de développement';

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

/* The badges, created when missing. Position sets the card's order: the
   verified claim first, then « Très demandé » and « Nouveauté » ahead of the
   descriptions, « Fait au Maroc » last. */
$wanted = [
    'DEMO-LIMITED' => null,
    'DEMO-PROD-QUALITY' => ['semantics' => BadgeSemantics::CLAIM, 'tone' => 'verified', 'icon' => 'check', 'position' => 3,
        'fr' => 'Qualité contrôlée', 'ar' => 'جودة مراقَبة', 'en' => 'Quality checked',
        'fr_d' => 'La qualité de ce produit a été contrôlée (données de démonstration).',
        'ar_d' => 'رُوقبت جودة هذا المنتج (بيانات تجريبية).'],
    'DEMO-PROD-BESTSELLER' => ['semantics' => BadgeSemantics::DESCRIPTIVE, 'tone' => 'seasonal', 'icon' => '', 'position' => 8,
        'fr' => 'Très demandé', 'ar' => 'الأكثر طلباً', 'en' => 'In demand',
        'fr_d' => 'Parmi les produits les plus commandés (données de démonstration).',
        'ar_d' => 'من أكثر المنتجات طلباً (بيانات تجريبية).'],
    'DEMO-PROD-NEW' => ['semantics' => BadgeSemantics::DESCRIPTIVE, 'tone' => 'seasonal', 'icon' => 'clock', 'position' => 9,
        'fr' => 'Nouveauté', 'ar' => 'جديد', 'en' => 'New',
        'fr_d' => 'Arrivé au catalogue ces trois derniers mois (données de démonstration).',
        'ar_d' => 'أُضيف إلى الكتالوج في الأشهر الثلاثة الأخيرة (بيانات تجريبية).'],
    'DEMO-PROD-MOROCCO' => ['semantics' => BadgeSemantics::DESCRIPTIVE, 'tone' => 'neutral', 'icon' => '', 'position' => 55,
        'fr' => 'Fait au Maroc', 'ar' => 'صنع في المغرب', 'en' => 'Made in Morocco',
        'fr_d' => 'Fabriqué au Maroc (données de démonstration).',
        'ar_d' => 'صُنع في المغرب (بيانات تجريبية).'],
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

    $made = $catalogue->create(['code' => $code, 'entity_scope' => BadgeScope::PRODUCT,
        'semantics' => $spec['semantics'], 'display_tone' => $spec['tone'],
        'display_icon' => $spec['icon'], 'position' => $spec['position'], 'active' => true,
        'translations' => $translations], $EMPLOYEE);

    if (empty($made['ok'])) {
        exit('Badge ' . $code . ' could not be created: ' . $made['message'] . "\n");
    }

    $badgeIds[$code] = (int) $made['id'];
    $ledger['badges'][] = (int) $made['id'];
}

/* The products: active ones, with what each one sold. */
$products = (array) $db->executeS("SELECT p.`id_product` AS id, p.`date_add`,
        COALESCE((SELECT SUM(od.`product_quantity`) FROM `{$P}order_detail` od
                   WHERE od.`product_id` = p.`id_product`), 0) AS sold
   FROM `{$P}product` p
  WHERE p.`active` = 1
  ORDER BY p.`id_product`");

/* « Très demandé »: the sold quantity at the 85th percentile, among products that sold. */
$soldList = array_values(array_filter(array_map(static function ($p) { return (int) $p['sold']; }, $products)));
rsort($soldList);
$bestFrom = $soldList === [] ? PHP_INT_MAX : max(1, $soldList[(int) floor(count($soldList) * 0.15)]);
$newFrom = date('Y-m-d H:i:s', time() - 90 * 86400);

/* What a product already draws, so « Fait au Maroc » goes only where nothing would. */
$display = new BadgeDisplayService();
$display->prime('product', array_map('intval', array_column($products, 'id')), (int) $langs['fr']);

$count = ['DEMO-PROD-QUALITY' => 0, 'DEMO-PROD-BESTSELLER' => 0, 'DEMO-PROD-NEW' => 0,
    'DEMO-PROD-MOROCCO' => 0, 'verified' => 0, 'ending' => 0, 'ended' => 0, 'limited' => 0];
$verifiedRank = 0;

$assign = static function (string $code, int $idProduct) use ($apply, $badgeIds, $repo, $assignments, &$ledger, &$count, $EMPLOYEE): int {
    $idBadge = $badgeIds[$code];
    $existing = $idBadge > 0 ? $repo->assignmentOf($idBadge, 'product', $idProduct) : null;

    if ($existing !== null) {
        return (int) $existing['id_ts_badge_assignment'];
    }

    ++$count[$code];

    if (!$apply) {
        return 0;
    }

    $done = $assignments->assign($idBadge, 'product', $idProduct, 'Données de démonstration', $EMPLOYEE);

    if (empty($done['ok'])) {
        printf("  %s on product %d refused: %s\n", $code, $idProduct, $done['message']);

        return 0;
    }

    $id = (int) $repo->assignmentOf($idBadge, 'product', $idProduct)['id_ts_badge_assignment'];
    $ledger['assignments'][] = $id;

    return $id;
};

/* A verification with an end date; one already past is written valid, then dated back. */
$verify = static function (int $idAssignment, string $reference, int $days) use ($apply, $attestations, $db, &$ledger, $BASIS, $EMPLOYEE): void {
    if (!$apply || $idAssignment < 1) {
        return;
    }

    $ends = date('Y-m-d', time() + $days * 86400) . ' 23:59:59';
    $made = $attestations->approve($idAssignment, $BASIS, $reference,
        $days < 0 ? date('Y-m-d', time() + 86400) . ' 23:59:59' : $ends, $EMPLOYEE);

    if (empty($made['ok'])) {
        printf("  verification %s refused: %s\n", $reference, $made['message']);

        return;
    }

    $ledger['attestations'][] = (int) $made['id'];

    if ($days < 0) {
        $db->update('ts_badge_attestation', ['expires_at' => pSQL($ends)],
            '`id_ts_badge_attestation` = ' . (int) $made['id']);
    }
};

foreach ($products as $p) {
    $id = (int) $p['id'];
    $h = crc32('product-' . $id);
    $draws = $display->forEntity('product', $id, (int) $langs['fr']) !== [];

    if ($h % 4 === 0) {
        $idAssignment = $assign('DEMO-PROD-QUALITY', $id);

        if (!$apply || $repo->liveAttestationFor($idAssignment) === null) {
            ++$verifiedRank;
            $days = $verifiedRank <= 3 ? -7 * $verifiedRank
                : ($verifiedRank <= 8 ? 5 * ($verifiedRank - 3) + 2 : 90 + ($h >> 3) % 270);
            ++$count['verified'];

            if ($days < 0) {
                ++$count['ended'];
            } else {
                $draws = true;
                $count['ending'] += $days <= 30 ? 1 : 0;
            }

            $verify($idAssignment, 'DEMO-QC-' . $id, $days);
        }
    }

    if ((int) $p['sold'] >= $bestFrom) {
        $assign('DEMO-PROD-BESTSELLER', $id);
        $draws = true;
    }

    if ((string) $p['date_add'] >= $newFrom) {
        $assign('DEMO-PROD-NEW', $id);
        $draws = true;
    }

    if (!$draws) {
        $assign('DEMO-PROD-MOROCCO', $id);
    }
}

/* « Série limitée »: its existing assignments, verified for six months. */
foreach ((array) $db->executeS("SELECT a.`id_ts_badge_assignment` AS id, a.`entity_id`
        FROM `{$P}ts_badge_assignment` a
       WHERE a.`id_ts_badge` = " . (int) $badgeIds['DEMO-LIMITED'] . " AND a.`entity_type` = 'product'") as $a) {
    if ($repo->liveAttestationFor((int) $a['id']) !== null) {
        continue;
    }

    ++$count['limited'];
    $verify((int) $a['id'], 'DEMO-SL-' . (int) $a['entity_id'], 180);
}

BadgeDisplayService::forget();

printf("%s — %d active products (« Très demandé » from %d sold, « Nouveauté » since %s)\n",
    $apply ? 'APPLIED' : 'DRY RUN (add --apply)', count($products), $bestFrom, substr($newFrom, 0, 10));

foreach (['DEMO-PROD-QUALITY', 'DEMO-PROD-BESTSELLER', 'DEMO-PROD-NEW', 'DEMO-PROD-MOROCCO'] as $code) {
    printf("  %-22s +%d assignment(s)\n", $code, $count[$code]);
}

printf("  Qualité contrôlée verified: %d, of which %d end within 30 days and %d have ended\n",
    $count['verified'], $count['ending'], $count['ended']);
printf("  Série limitée verified: %d\n", $count['limited']);

if ($apply) {
    file_put_contents($ledgerPath, json_encode($ledger, JSON_PRETTY_PRINT));
    printf("  ledger: %s (%d badges, %d assignments, %d verifications)\n", basename($ledgerPath),
        count($ledger['badges']), count($ledger['assignments']), count($ledger['attestations']));
}
