<?php
/**
 * TWIZA Solidarity — preserve the 908 cooperative↔product links as draft offers.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT PRESERVES A LINK. IT DOES NOT INVENT A COMMERCIAL TERM.            │
 * │                                                                        │
 * │  cooperativemaker knows WHO makes WHAT. It does not know at what       │
 * │  price TWIZA buys it, how long the cooperative needs, or who ships to  │
 * │  the customer. Those are negotiations, and none of them exists         │
 * │  anywhere in the data.                                                 │
 * │                                                                        │
 * │  So every offer arrives DRAFT / UNCHECKED / INACTIVE, with its         │
 * │  missing terms named in `notes_internal` rather than filled in.        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 *   php tests/migration/migrate-cooperativemaker-offers.php --dry-run
 *   php tests/migration/migrate-cooperativemaker-offers.php --commit --employee=<id>
 *   php tests/migration/migrate-cooperativemaker-offers.php --rollback
 *
 * WHY PRICE ZERO IS TOLERABLE HERE AND NOWHERE ELSE
 *
 * `purchase_price` is NOT NULL with a default of 0, so "unknown" cannot be
 * stored as such. The module's own rules draw the line in exactly the right
 * place: `offer_price_zero_or_wrong_currency` fires only for an ACTIVE offer.
 * A draft at zero is an incomplete record; an active one at zero is a claim
 * that TWIZA buys for nothing. These offers are draft, and the note on each
 * one says the price was never negotiated.
 *
 * The opening price-history row is written for the same reason — the
 * `offer_missing_initial_price_history` check has no status filter — and it
 * carries the same explicit reason, so nobody reads a zero as a negotiated
 * figure.
 *
 * WHAT IS DELIBERATELY LEFT NULL
 *
 * `preparation_days_min`/`max` and `fulfilment_execution_mode` stay NULL,
 * because undeclared is a real state the domain models and a guessed lead
 * time would become a delivery promise. That is safe as of the P17-E5 fix to
 * AvailabilityService; before it, a null lead time threw.
 *
 * Lives under `tests/` for the reason in ADR-285: it writes and deletes
 * business rows, which shipped module code may not do.
 *
 * @license Proprietary
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("This tool is CLI-only.\n");
}

require dirname(__DIR__, 4) . '/config/config.inc.php';
require_once dirname(__DIR__, 2) . '/twizasolidarity.php';

const SOURCE = 'cooperativemaker';
const NOT_NEGOTIATED = 'Migré de cooperativemaker. PRIX NON NÉGOCIÉ : 0 est un marqueur, '
    . 'pas un prix. Délai de préparation et mode d\'exécution non déclarés. '
    . 'À compléter avant approbation.';

$opts = getopt('', ['commit', 'dry-run', 'rollback', 'employee:', 'limit:']);
$commit = isset($opts['commit']) && !isset($opts['dry-run']);
$db = Db::getInstance();
$p = _DB_PREFIX_;
$now = date('Y-m-d H:i:s');

/* ── rollback ────────────────────────────────────────────────────────────── */

if (isset($opts['rollback'])) {
    $ids = array_column((array) $db->executeS('SELECT `id_ts_cooperative_product_offer` id
        FROM `' . $p . 'ts_cooperative_product_offer` WHERE `code` LIKE "CM-O-%"'), 'id');

    if ($ids === []) {
        exit("No migrated offers to remove.\n");
    }

    $in = implode(',', array_map('intval', $ids));
    $db->execute('DELETE FROM `' . $p . 'ts_offer_price_history`
        WHERE `id_ts_cooperative_product_offer` IN (' . $in . ')');
    $db->execute('DELETE FROM `' . $p . 'ts_cooperative_product_offer`
        WHERE `id_ts_cooperative_product_offer` IN (' . $in . ')');

    printf("removed %d migrated offers and their price history\n", count($ids));

    exit(0);
}

/* ── the mapping ─────────────────────────────────────────────────────────── */

$map = [];

foreach ((array) $db->executeS('SELECT `id_ts_cooperative` AS id, `external_id` AS ext
    FROM `' . $p . 'ts_cooperative` WHERE `external_source` = "' . pSQL(SOURCE) . '"') as $row) {
    $map[(int) $row['ext']] = (int) $row['id'];
}

if ($map === []) {
    exit("No cooperatives imported from " . SOURCE . " yet. Run migrate-cooperativemaker.php first.\n");
}

$employee = isset($opts['employee']) ? (int) $opts['employee'] : 0;

if ($commit && !$db->getValue('SELECT `id_employee` FROM `' . $p . 'employee`
        WHERE `id_employee` = ' . $employee . ' AND `active` = 1')) {
    exit("--employee=<id> must name an active employee.\n");
}

$limit = isset($opts['limit']) ? ' LIMIT ' . (int) $opts['limit'] : '';

$links = (array) $db->executeS('SELECT cp.`id_cooperative`, cp.`id_product`, pr.`active` AS product_active
    FROM `' . $p . 'cooperative_product` cp
    INNER JOIN `' . $p . 'product` pr ON pr.`id_product` = cp.`id_product`
    ORDER BY cp.`id_cooperative`, cp.`id_product`' . $limit);

printf("\n%s  %d links from %s\n\n",
    $commit ? '=== COMMIT ===' : '--- DRY RUN ---', count($links), SOURCE);

$made = 0; $history = 0; $inactiveProduct = 0;
$skipped = ['no cooperative' => 0, 'already migrated' => 0, 'offer exists' => 0];

foreach ($links as $link) {
    $ext = (int) $link['id_cooperative'];
    $idProduct = (int) $link['id_product'];

    if (!isset($map[$ext])) { $skipped['no cooperative']++; continue; }

    $idCooperative = $map[$ext];
    $code = 'CM-O-' . $ext . '-' . $idProduct;

    if ((int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_cooperative_product_offer`
        WHERE `code` = "' . pSQL($code) . '"') > 0) {
        $skipped['already migrated']++;
        continue;
    }

    /* The unique key is (cooperative, product, attribute). A hand-made offer
       for the same pair already means somebody has done this properly, and
       overwriting their terms with a blank would be the worst outcome here. */
    if ((int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_cooperative_product_offer`
        WHERE `id_ts_cooperative` = ' . $idCooperative . '
          AND `id_product` = ' . $idProduct . ' AND `id_product_attribute` = 0') > 0) {
        $skipped['offer exists']++;
        continue;
    }

    if ((int) $link['product_active'] !== 1) { $inactiveProduct++; }

    if (!$commit) { $made++; continue; }

    $db->insert('ts_cooperative_product_offer', [
        'code' => pSQL($code),
        'id_ts_cooperative' => $idCooperative,
        'id_product' => $idProduct,
        'id_product_attribute' => 0,

        /* Zero, and said so in the note. See the docblock. */
        'purchase_price' => 0,
        'currency_iso' => 'MAD',
        'minimum_quantity' => 1,

        /* Left NULL on purpose: undeclared is a state the domain models, and a
           guessed lead time becomes a delivery promise. */
        'preparation_days_min' => null,
        'preparation_days_max' => null,
        'fulfilment_execution_mode' => null,

        /* The schema's own default. Whether these cooperatives supply on
           consignment or are bought from is a commercial arrangement nobody
           has recorded, and the draft status is what says so. */
        'default_supply_mode' => 'consignment',

        'status' => 'draft',
        'eligibility_status' => 'unchecked',
        'active' => 0,
        'notes_internal' => pSQL(NOT_NEGOTIATED),
        'created_at' => pSQL($now),
        'updated_at' => pSQL($now),
    ], true);

    $idOffer = (int) $db->Insert_ID();
    $made++;

    /* Required by offer_missing_initial_price_history, which has no status
       filter. The reason column carries the truth the number cannot. */
    $db->insert('ts_offer_price_history', [
        'id_ts_cooperative_product_offer' => $idOffer,
        'old_price' => null,
        'new_price' => 0,
        'currency_iso' => 'MAD',
        'changed_by_employee' => $employee,
        'reason' => pSQL('Migration ' . SOURCE . ' — prix non négocié'),
        'changed_at' => pSQL($now),
    ], true);

    $history++;
}

printf("offers        : %d\nprice history : %d\n", $made, $history);
printf("(of which the product is inactive: %d)\n", $inactiveProduct);

foreach ($skipped as $why => $n) {
    if ($n > 0) { printf("skipped, %-18s: %d\n", $why, $n); }
}

if (!$commit) {
    printf("\nDry run. Nothing written. Add --commit --employee=<id> to proceed.\n");
}

printf("\nEvery offer is draft, unchecked and inactive: none can be allocated to,\n"
    . "and each names in its own notes what still has to be negotiated.\n");

exit(0);
