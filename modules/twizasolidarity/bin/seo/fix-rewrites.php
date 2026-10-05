<?php
/**
 * Product addresses that lost their accented letters — corrected, and the old
 * ones answer 301 (owner, 2026-10-05: « نعم، طبّق التحويل الدائم وصحّح الروابط كلها »).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  WHAT IS BROKEN. An importer turned « é », « è », « ç »… into a dash or │
 * │  into nothing: « Élégance » became « l-gance », « numérique » became   │
 * │  « num-rique ». Others kept the accent in the address, which works but │
 * │  travels percent-encoded. The address is rebuilt from the product's    │
 * │  default-language (French) name exactly as the shop builds one today  │
 * │  (accents folded, then Tools::str2url).                               │
 * │                                                                        │
 * │  WHAT IS TOUCHED — ONLY AN EXACT DAMAGED COPY OF THE NAME: the address │
 * │  is precisely what the faulty import makes of the name (each accented │
 * │  letter turned into a dash, or dropped), or precisely what the shop   │
 * │  makes of it with accents kept. Anything else — a short address        │
 * │  someone chose (« table »), an Arabic one — is left alone. Every      │
 * │  language row that shares the damaged French address gets the new    │
 * │  one; a language with an address of its own keeps it.                 │
 * │                                                                        │
 * │  THE OLD ADDRESSES: a product's URL carries its id, so the shop's own │
 * │  canonical redirect answers the old one — as a 301 once               │
 * │  PS_CANONICAL_REDIRECT = 2, which --apply sets (recorded).            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 *   php modules/twizasolidarity/bin/seo/fix-rewrites.php            dry run (counts + examples)
 *   php modules/twizasolidarity/bin/seo/fix-rewrites.php --apply
 *   php modules/twizasolidarity/bin/seo/fix-rewrites.php --rollback  every address and the setting back
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
require_once dirname(__DIR__, 4) . '/config/config.inc.php';

const MAX_REWRITE = 128;

$apply = in_array('--apply', $argv, true);
$rollback = in_array('--rollback', $argv, true);
$ledgerPath = __DIR__ . '/fix-rewrites.applied.json';
$db = Db::getInstance();
$P = _DB_PREFIX_;
$fr = (int) Configuration::get('PS_LANG_DEFAULT');

if ($rollback) {
    $ledger = is_file($ledgerPath) ? json_decode((string) file_get_contents($ledgerPath), true) : null;
    if (!is_array($ledger)) {
        exit("Nothing to roll back: no ledger.\n");
    }
    foreach ($ledger['rows'] as $r) {
        $db->update('product_lang', ['link_rewrite' => pSQL($r['old'])], 'id_product = ' . (int) $r['product']
            . ' AND id_shop = ' . (int) $r['shop'] . ' AND id_lang = ' . (int) $r['lang'] . " AND link_rewrite = '" . pSQL($r['new']) . "'");
    }
    Configuration::updateValue('PS_CANONICAL_REDIRECT', (string) $ledger['canonical_redirect_before']);
    rename($ledgerPath, $ledgerPath . '.rolled-back-' . date('Ymd-His'));
    printf("Rolled back: %d address row(s), PS_CANONICAL_REDIRECT = %s.\n", count($ledger['rows']), $ledger['canonical_redirect_before']);
    exit(0);
}

if ($apply && is_file($ledgerPath)) {
    exit("Already applied (ledger present). Run --rollback first.\n");
}

/** Is $a (dashes aside) $b with letters missing? */
$subsequence = static function (string $a, string $b): bool {
    $a = str_replace('-', '', $a);
    $b = str_replace('-', '', $b);
    if ($a === '' || strlen($a) >= strlen($b)) {
        return false;
    }
    $i = 0;
    for ($j = 0, $n = strlen($b); $j < $n && $i < strlen($a); $j++) {
        if ($a[$i] === $b[$j]) {
            $i++;
        }
    }
    return $i === strlen($a);
};

$good = static function (string $name): string {
    $slug = (string) Tools::str2url(Tools::replaceAccentedChars($name));
    $slug = (string) preg_replace('/[^a-z0-9-]+/', '', strtolower($slug));
    $slug = trim((string) preg_replace('/-+/', '-', $slug), '-');
    if (strlen($slug) > MAX_REWRITE) {
        $slug = substr($slug, 0, MAX_REWRITE);
        $slug = strpos($slug, '-') !== false ? substr($slug, 0, (int) strrpos($slug, '-')) : $slug;
    }
    return $slug;
};

/* What the faulty import made of a name: each non-ASCII letter → a dash (or nothing). */
$damaged = static function (string $name, bool $dash): string {
    $s = mb_strtolower($name, 'UTF-8');
    $s = (string) preg_replace('/[^\x00-\x7f]/u', $dash ? '-' : '', $s);
    $s = (string) preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim((string) preg_replace('/-+/', '-', $s), '-');
};

$rows = [];
$kinds = ['lost' => 0, 'accent' => 0];
$examples = [];
$skippedOwn = 0;

foreach ((array) $db->executeS("SELECT id_product, id_shop, name, link_rewrite FROM `{$P}product_lang` WHERE id_lang = {$fr}") as $p) {
    $old = (string) $p['link_rewrite'];
    $new = $good((string) $p['name']);
    if ($new === '' || $old === $new) {
        continue;
    }
    /* Latin accented letters only: an Arabic address is a choice, not a defect. */
    $accent = preg_match('/[\x{00C0}-\x{024F}]/u', $old) === 1 && preg_match('/[\x{0600}-\x{06FF}]/u', $old) !== 1
        && $old === (string) Tools::str2url((string) $p['name']);
    $lost = !$accent && preg_match('/[^\x00-\x7f]/', (string) $p['name']) === 1
        && preg_match('/[\x{0600}-\x{06FF}]/u', (string) $p['name']) !== 1
        && ($old === $damaged((string) $p['name'], true) || $old === $damaged((string) $p['name'], false));
    if (!$accent && !$lost) {
        $skippedOwn++;
        continue;
    }
    $kinds[$accent ? 'accent' : 'lost']++;
    if (count($examples) < 10) {
        $examples[] = sprintf('%d: %s → %s', $p['id_product'], $old, $new);
    }
    /* every language row of this product and shop that shares the damaged address */
    foreach ((array) $db->executeS("SELECT id_lang FROM `{$P}product_lang` WHERE id_product = " . (int) $p['id_product']
        . ' AND id_shop = ' . (int) $p['id_shop'] . " AND link_rewrite = '" . pSQL($old) . "'") as $l) {
        $rows[] = ['product' => (int) $p['id_product'], 'shop' => (int) $p['id_shop'], 'lang' => (int) $l['id_lang'], 'old' => $old, 'new' => $new];
    }
}

$products = count(array_unique(array_column($rows, 'product')));
printf("%s\n  products: %d (letters lost: %d, accent kept: %d) — %d language row(s)\n  addresses that differ from the name for another reason, left alone: %d\n  PS_CANONICAL_REDIRECT: %s → 2 (301)\n  examples:\n    %s\n",
    $apply ? 'APPLYING' : 'DRY RUN (add --apply)', $products, $kinds['lost'], $kinds['accent'], count($rows), $skippedOwn,
    Configuration::get('PS_CANONICAL_REDIRECT'), implode("\n    ", $examples));

if (!$apply) {
    exit(0);
}

$ledger = ['applied_at' => date('Y-m-d H:i:s'), 'canonical_redirect_before' => (string) Configuration::get('PS_CANONICAL_REDIRECT'), 'rows' => $rows];
if (file_put_contents($ledgerPath, json_encode($ledger, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) === false) {
    exit("STOPPED: the ledger could not be written; nothing was changed.\n");
}

/* The 301 first: from the moment an address changes, its old form must answer permanently. */
Configuration::updateValue('PS_CANONICAL_REDIRECT', '2');

$done = 0;
foreach ($rows as $r) {
    if ($db->update('product_lang', ['link_rewrite' => pSQL($r['new'])], 'id_product = ' . $r['product'] . ' AND id_shop = ' . $r['shop']
        . ' AND id_lang = ' . $r['lang'] . " AND link_rewrite = '" . pSQL($r['old']) . "'")) {
        $done += (int) $db->Affected_Rows();
    }
}

printf("  APPLIED: %d row(s) changed, PS_CANONICAL_REDIRECT = 2. Ledger: %s\n", $done, basename($ledgerPath));
