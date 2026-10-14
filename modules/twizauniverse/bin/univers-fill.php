<?php
/**
 * Owner 2026-10-14 — « the univers hold no products: put products in them from
 * the data we have, assigned intelligently ».
 *
 * The rule (partner located in the scope) finds almost nothing, so every
 * placement below is a person's choice, written as a MANUAL row (the rule never
 * takes it out) and mirrored in the univers' category under « Nos univers » 194,
 * which is what the shop shows today. The « Origine » filter follows by OriginSync.
 *
 * Evidence, strongest first:
 *   partner  — the partner offering it sits in the univers' territory
 *   style    — read from the photo: the weave's known look (Beni Ouarain = black
 *              lines on cream or the reverse; Azilal = bright motifs on cream;
 *              Taznakht = saffron runner; Boujaad = red/pink ground)
 *   type     — Hanbel (flat weave) beside a Middle-Atlas partner
 * Each product goes in ONE univers. Left out on purpose: Boucherouite 1250/1396
 * (recycled cloth, no territory of its own), 1440 (no sign), leather rug 1930,
 * copper not made in Fès.
 *
 *   php modules/twizauniverse/bin/univers-fill.php            dry run
 *   php modules/twizauniverse/bin/univers-fill.php --apply    write + ledger
 *   php modules/twizauniverse/bin/univers-fill.php --rollback undo exactly what --apply wrote
 */
chdir('/home/u811419378/domains/twiza.pro/public_html');
require_once 'config/config.inc.php';
Module::getInstanceByName('twizauniverse');

use Twiza\Universe\Universe\Infrastructure\MembershipRepository;
use Twiza\Universe\Universe\Infrastructure\OriginSync;
use Twiza\Universe\Universe\Infrastructure\UniverseRepository;

const LEDGER = __DIR__ . '/univers-fill.applied.json';

/* univers code => [category under 194 (0 = none yet), [product => evidence]] */
$plan = [
    'tapis-d-azilal' => [197, [
        2021 => 'partner: NASAGAT ALACHICHAT, Afourer (Azilal)',
        2022 => 'partner: NASAGAT ALACHICHAT, Afourer (Azilal)',
        2023 => 'partner: NASAGAT ALACHICHAT, Afourer (Azilal)',
        2024 => 'partner: NASAGAT ALACHICHAT, Afourer (Azilal)',
        2025 => 'partner: NASAGAT ALACHICHAT, Afourer (Azilal)',
        1263 => 'style: bright diamonds on a light pile',
        1266 => 'style: sparse green and red motifs on cream',
        1264 => 'style: coloured bars on a cream pile',
    ]],
    'tapis-beni-ouarain' => [198, [
        1265 => 'style: black lattice on cream',
        1262 => 'style: white lattice on navy (reversed Beni Ouarain)',
        1948 => 'style: plain cream wool in relief',
        1949 => 'style: black Amazigh signs on cream',
    ]],
    'tapis-de-boujaad' => [195, [
        1267 => 'style: deep red ground, white lines',
    ]],
    'tissage-zemmour-khemisset' => [196, [
        1302 => 'type Hanbel + partner TOUNAAIMTE, El Hajeb (beside Khémisset)',
        1303 => 'type Hanbel + partner TOUNAAIMTE, El Hajeb (beside Khémisset)',
    ]],
    'tapis-de-taznakht' => [199, [
        1261 => 'style: saffron and black runner',
    ]],
    'cuivre-de-fes' => [0, [
        1249 => 'partner: Dar Tijara Fès, maker « ورشة الصفّارين » (Fès coppersmiths)',
    ]],
];

$opt = getopt('', ['apply', 'rollback']);
$repo = new UniverseRepository();
$db = Db::getInstance();

if (isset($opt['rollback'])) {
    if (!is_file(LEDGER)) {
        exit("No ledger: nothing to undo.\n");
    }
    $ledger = json_decode((string) file_get_contents(LEDGER), true);
    foreach ($ledger['universe_rows'] as $r) {
        $repo->removeProduct((int) $r[0], (int) $r[1]);
    }
    foreach ($ledger['category_links'] as $r) {
        $p = new Product((int) $r[1]);
        $p->deleteCategory((int) $r[0]);
    }
    printf("Undone: %d univers row(s), %d category link(s).\n", count($ledger['universe_rows']), count($ledger['category_links']));
    print_r((new OriginSync())->sync());
    OriginSync::invalidateFacets();
    rename(LEDGER, LEDGER . '.rolled-back-' . date('Ymd-His'));
    exit(0);
}

if (isset($opt['apply']) && is_file(LEDGER)) {
    exit("Already applied (ledger exists). Roll back first.\n");
}

$apply = isset($opt['apply']);
$ledger = ['applied_at' => date('c'), 'universe_rows' => [], 'category_links' => []];
echo $apply ? "APPLYING\n" : "DRY RUN (add --apply)\n";

foreach ($plan as $code => [$idCategory, $products]) {
    $id = $repo->idByCode($code);
    if ($id < 1) {
        exit("No univers « $code ».\n");
    }
    $have = array_map('intval', array_column($repo->products($id), 'id_product'));
    printf("\n%s (#%d, category %s)\n", $code, $id, $idCategory ?: '—');

    foreach ($products as $idProduct => $why) {
        $p = new Product($idProduct, false, 2);
        if (!Validate::isLoadedObject($p) || !$p->active) {
            exit("#$idProduct missing or inactive.\n");
        }
        $inUniverse = in_array($idProduct, $have, true);
        $inCategory = $idCategory > 0 && (bool) $db->getValue('SELECT 1 FROM `' . _DB_PREFIX_ . 'category_product` WHERE `id_category` = '
            . $idCategory . ' AND `id_product` = ' . $idProduct);
        printf("  %s%s #%d %s — %s\n", $inUniverse ? '=' : '+', $idCategory === 0 || $inCategory ? '=' : '+', $idProduct,
            mb_substr($p->name, 0, 50), $why);

        if (!$apply) {
            continue;
        }
        if (!$inUniverse) {
            (new MembershipRepository())->lift($id, $idProduct);
            $repo->addProduct($id, $idProduct, 'manual', 0);
            $ledger['universe_rows'][] = [$id, $idProduct];
        }
        if ($idCategory > 0 && !$inCategory) {
            $p->addToCategories([$idCategory]);
            $ledger['category_links'][] = [$idCategory, $idProduct];
        }
    }
}

if ($apply) {
    file_put_contents(LEDGER, json_encode($ledger, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    printf("\nWritten: %d univers row(s), %d category link(s). Ledger %s\n", count($ledger['universe_rows']),
        count($ledger['category_links']), basename(LEDGER));
    print_r((new OriginSync())->sync());
    OriginSync::invalidateFacets();
}
