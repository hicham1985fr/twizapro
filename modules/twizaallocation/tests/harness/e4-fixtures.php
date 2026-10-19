<?php
/**
 * TWIZA Solidarity — P17-E4 synthetic development fixtures.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  DEVELOPMENT ONLY. Everything it makes is prefixed TEST-E4- and every  │
 * │  row it makes, it can remove.                                          │
 * │                                                                        │
 * │  php cli/allocation-e4-fixtures.php --create                           │
 * │  php cli/allocation-e4-fixtures.php --status                           │
 * │  php cli/allocation-e4-fixtures.php --destroy                          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY RAW ROWS AND NOT THE PRESTASHOP OBJECT MODEL
 *
 * Creating an Order through PrestaShop fires hooks — mail, WhatsApp
 * notifiers, carrier actions. A fixture that notifies a real customer is not
 * a fixture. These rows are inserted directly so nothing outside the database
 * can observe them, which is the same reason they can be deleted again
 * without compensating for side effects that never happened.
 *
 * The natural production data has exactly one cooperative, so no natural
 * opportunity has ever been competitive. This builds two eligible
 * cooperatives for one line, which is what makes the fairness stages
 * observable at all. It proves ENGINEERING behaviour and is explicitly NOT
 * natural calibration (§44).
 *
 * @license Proprietary
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("This tool is CLI-only.\n");
}

$root = '/home/u811419378/domains/twiza.pro/public_html';

require $root . '/config/config.inc.php';
require_once $root . '/modules/twizasolidarity/twizasolidarity.php';
require_once $root . '/modules/twizaallocation/twizaallocation.php';

use Twiza\Allocation\Application\Allocation\AllocationOpportunityObserver;

const E4_PREFIX = 'TEST-E4-';

/** `orders`.`reference` is CHAR(9), so the order marker has its own short form. */
const E4_REF = 'TE4-';
const E4_STATE = 13;           /* Nouvelle commande — governed, non-terminal */
const E4_PRODUCT = 1240;       /* an active product carrying no real offer */

$db = Db::getInstance();
$p = _DB_PREFIX_;
$opts = getopt('', ['create', 'destroy', 'status', 'coops:', 'quantity:', 'stock:', 'extra-order']);
$now = date('Y-m-d H:i:s');

/* ─────────────────────────── status ─────────────────────────── */

$status = static function () use ($db, $p): void {
    $coops = (array) $db->executeS('SELECT `id_ts_cooperative` id, `code`
        FROM `' . $p . 'ts_cooperative` WHERE `code` LIKE "' . E4_PREFIX . '%" ORDER BY id');
    $offers = (array) $db->executeS('SELECT `id_ts_cooperative_product_offer` id, `code`
        FROM `' . $p . 'ts_cooperative_product_offer` WHERE `code` LIKE "' . E4_PREFIX . '%" ORDER BY id');
    $orders = (array) $db->executeS('SELECT `id_order`, `reference`, `current_state`
        FROM `' . $p . 'orders` WHERE `reference` LIKE "' . E4_REF . '%" ORDER BY `id_order`');

    printf("cooperatives: %d  %s\n", count($coops),
        implode(', ', array_map(static function ($c) { return $c['code'] . '#' . $c['id']; }, $coops)));
    printf("offers      : %d  %s\n", count($offers),
        implode(', ', array_map(static function ($o) { return $o['code'] . '#' . $o['id']; }, $offers)));

    foreach ($orders as $o) {
        $lines = (array) $db->executeS('SELECT `id_order_detail` FROM `' . $p . 'order_detail`
            WHERE `id_order` = ' . (int) $o['id_order']);
        $opp = (array) $db->executeS('SELECT `id_ts_allocation_opportunity` id, `eligible_count`
            FROM `' . $p . 'ts_allocation_opportunity` WHERE `id_order` = ' . (int) $o['id_order']);
        printf("order       : %d (%s) state %s · lines %d · opportunities %s\n",
            $o['id_order'], $o['reference'], $o['current_state'], count($lines),
            implode(',', array_map(static function ($x) {
                return $x['id'] . '(elig ' . $x['eligible_count'] . ')'; }, $opp)));
    }

    printf("assignments : %d\n", (int) $db->getValue(
        'SELECT COUNT(*) FROM `' . $p . 'ts_order_line_assignment`'));
    printf("decisions   : %d\n", (int) $db->getValue(
        'SELECT COUNT(*) FROM `' . $p . 'ts_allocation_decision`'));
};

/* ─────────────────────────── destroy ─────────────────────────── */

$destroy = static function () use ($db, $p): void {
    $orders = array_column((array) $db->executeS('SELECT `id_order` FROM `' . $p . 'orders`
        WHERE `reference` LIKE "' . E4_REF . '%"'), 'id_order');
    $coops = array_column((array) $db->executeS('SELECT `id_ts_cooperative` FROM `' . $p . 'ts_cooperative`
        WHERE `code` LIKE "' . E4_PREFIX . '%"'), 'id_ts_cooperative');

    $removed = [];

    if ($orders !== []) {
        $in = implode(',', array_map('intval', $orders));
        $opps = array_column((array) $db->executeS('SELECT `id_ts_allocation_opportunity` id
            FROM `' . $p . 'ts_allocation_opportunity` WHERE `id_order` IN (' . $in . ')'), 'id');

        if ($opps !== []) {
            $oin = implode(',', array_map('intval', $opps));
            $removed['candidates'] = $db->execute('DELETE FROM `' . $p . 'ts_allocation_candidate`
                WHERE `id_ts_allocation_opportunity` IN (' . $oin . ')');
            $removed['shadow'] = $db->execute('DELETE FROM `' . $p . 'ts_allocation_shadow`
                WHERE `id_ts_allocation_opportunity` IN (' . $oin . ')');
            $removed['decisions'] = $db->execute('DELETE FROM `' . $p . 'ts_allocation_decision`
                WHERE `id_ts_allocation_opportunity` IN (' . $oin . ')');
            $removed['opportunities'] = $db->execute('DELETE FROM `' . $p . 'ts_allocation_opportunity`
                WHERE `id_ts_allocation_opportunity` IN (' . $oin . ')');
        }

        $removed['assignments'] = $db->execute('DELETE FROM `' . $p . 'ts_order_line_assignment`
            WHERE `id_order` IN (' . $in . ')');
        $removed['order_detail'] = $db->execute('DELETE FROM `' . $p . 'order_detail`
            WHERE `id_order` IN (' . $in . ')');
        $removed['orders'] = $db->execute('DELETE FROM `' . $p . 'orders`
            WHERE `id_order` IN (' . $in . ')');
    }

    if ($coops !== []) {
        $cin = implode(',', array_map('intval', $coops));

        $batches = array_column((array) $db->executeS('SELECT `id_ts_stock_batch` id
            FROM `' . $p . 'ts_stock_batch` WHERE `id_ts_cooperative_snapshot` IN (' . $cin . ')'), 'id');

        if ($batches !== []) {
            $bin = implode(',', array_map('intval', $batches));
            $removed['movements'] = $db->execute('DELETE FROM `' . $p . 'ts_stock_movement`
                WHERE `id_ts_stock_batch` IN (' . $bin . ')');
            $removed['batches'] = $db->execute('DELETE FROM `' . $p . 'ts_stock_batch`
                WHERE `id_ts_stock_batch` IN (' . $bin . ')');
        }

        /* Price history first: deleting the offer out from under it leaves
           orphan rows, and a diagnostic counts those as a real defect. */
        $removed['price_history'] = $db->execute('DELETE FROM `' . $p . 'ts_offer_price_history`
            WHERE `id_ts_cooperative_product_offer` IN (SELECT * FROM (
                SELECT `id_ts_cooperative_product_offer`
                  FROM `' . $p . 'ts_cooperative_product_offer`
                 WHERE `id_ts_cooperative` IN (' . $cin . ')) x)');

        $removed['offers'] = $db->execute('DELETE FROM `' . $p . 'ts_cooperative_product_offer`
            WHERE `id_ts_cooperative` IN (' . $cin . ')');
        $removed['coop_lang'] = $db->execute('DELETE FROM `' . $p . 'ts_cooperative_lang`
            WHERE `id_ts_cooperative` IN (' . $cin . ')');
        $removed['cooperatives'] = $db->execute('DELETE FROM `' . $p . 'ts_cooperative`
            WHERE `id_ts_cooperative` IN (' . $cin . ')');
    }

    printf("removed: %s\n", json_encode($removed));
};

/* ─────────────────────────── create ─────────────────────────── */

$create = static function (int $howMany, int $quantity, int $stock) use ($db, $p, $now): void {
    $template = $db->getRow('SELECT `id_customer`, `id_address_delivery`, `id_address_invoice`,
        `id_cart`, `id_currency`, `id_carrier`, `id_shop`, `id_lang`
        FROM `' . $p . 'orders` ORDER BY `id_order` DESC');

    if (!is_array($template) || $template === []) {
        exit("No order to take a customer and address from.\n");
    }

    /* Cooperatives in DIFFERENT regions, so locality has something to say
       once fairness has finished speaking. */
    $regions = array_column((array) $db->executeS('SELECT `id_ts_geo_region`
        FROM `' . $p . 'ts_geo_region` ORDER BY `id_ts_geo_region` LIMIT ' . $howMany), 'id_ts_geo_region');

    $coops = [];

    for ($i = 0; $i < $howMany; $i++) {
        /* Letters while they last, then numbers — a hundred cooperatives is a
           performance measurement, and chr(65 + 30) is not a name. */
        $letter = $i < 26 ? chr(65 + $i) : 'N' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);
        $code = E4_PREFIX . 'COOP-' . $letter;

        $db->insert('ts_cooperative', [
            'code' => pSQL($code),
            'legal_name' => pSQL('Synthetic Cooperative ' . $letter . ' (P17-E4 fixture)'),
            'id_ts_geo_region' => (int) ($regions[$i] ?? $regions[0] ?? 1),
            'active' => 1,
            'status' => 'approved',
            'verification_status' => 'verified',
            'created_at' => pSQL($now),
            'updated_at' => pSQL($now),
        ], true);

        $id = (int) $db->Insert_ID();
        $coops[$letter] = $id;

        $db->insert('ts_cooperative_product_offer', [
            'code' => pSQL(E4_PREFIX . 'OFFER-' . $letter),
            'id_ts_cooperative' => $id,
            'id_product' => E4_PRODUCT,
            'id_product_attribute' => 0,
            'purchase_price' => 10.0 + $i,
            'currency_iso' => 'MAD',
            'default_supply_mode' => 'consignment',

            /* Declared, because an undeclared mode is refused rather than
               assumed — the fixture must exercise the allowed path. */
            'fulfilment_execution_mode' => 'twiza_stock',

            /* Declared, because an offer that leaves them null breaks the
               availability service outright — PreparationEstimate takes int,
               not ?int. A fixture standing in for a real published offer has
               to carry what a real one carries. */
            'preparation_days_min' => 1,
            'preparation_days_max' => 3,
            'production_capacity_quantity' => 100,
            'production_capacity_period' => 'month',
            'minimum_quantity' => 1,
            'active' => 1,
            'status' => 'approved',
            'eligibility_status' => 'eligible',
            'created_at' => pSQL($now),
            'updated_at' => pSQL($now),
        ], true);

        $idOffer = (int) $db->Insert_ID();

        /* A cooperative with no display name in the default language, and an
           offer with no opening price row, both trip real diagnostics. A
           fixture that leaves them out is not standing in for a published
           offer — it is standing in for a broken one. */
        foreach ((array) $db->executeS('SELECT `id_lang` FROM `' . $p . 'lang`
            WHERE `active` = 1') as $lang) {
            $db->insert('ts_cooperative_lang', [
                'id_ts_cooperative' => $id,
                'id_lang' => (int) $lang['id_lang'],
                'display_name' => pSQL('Cooperative ' . $letter . ' (P17-E4)'),
            ], false);
        }

        $db->insert('ts_offer_price_history', [
            'id_ts_cooperative_product_offer' => $idOffer,
            'old_price' => null,
            'new_price' => 10.0 + $i,
            'currency_iso' => 'MAD',
            'changed_by_employee' => 1,
            'reason' => 'P17-E4 fixture opening price',
            'changed_at' => pSQL($now),
        ], true);

        /* ── STOCK, because "unknown" is not "available" ──────────────────
           E2 refuses a candidate whose sellable quantity is unmeasured, and
           it is right to: availability is hard eligibility, and an unmeasured
           fact must never be read as either zero or plenty. For a
           `twiza_stock` offer that means real governed stock — a batch at an
           active sellable location — not a number invented by the fixture.

           The quantity is deliberately per-cooperative so a scarcity test can
           ask for the last unit. */
        $sellable = $db->getRow('SELECT sl.`id_ts_storage_location`
            FROM `' . $p . 'ts_storage_location` sl
            INNER JOIN `' . $p . 'ts_sales_point` sp
                ON sp.`id_ts_sales_point` = sl.`id_ts_sales_point`
               AND sp.`active` = 1 AND sp.`status` = "active"
            WHERE sl.`location_type` = "sellable" AND sl.`active` = 1
            ORDER BY sl.`id_ts_storage_location`');

        if (!is_array($sellable) || $sellable === []) {
            exit("No active sellable storage location to stock the fixture into.\n");
        }

        $db->insert('ts_stock_batch', [
            'code' => pSQL(E4_PREFIX . 'BATCH-' . $letter),
            'id_ts_cooperative_product_offer' => $idOffer,
            'id_ts_cooperative_snapshot' => $id,
            'id_product_snapshot' => E4_PRODUCT,
            'id_product_attribute_snapshot' => 0,
            'purchase_price_snapshot' => 10.0 + $i,
            'currency_iso_snapshot' => 'MAD',
            'supply_mode_snapshot' => 'consignment',
            'status' => 'open',
            'created_by_employee' => 1,
            'created_at' => pSQL($now),
            'updated_at' => pSQL($now),
        ], false);

        $idBatch = (int) $db->Insert_ID();
        $key = E4_PREFIX . 'OPEN-' . $letter;

        $db->insert('ts_stock_movement', [
            'id_ts_stock_batch' => $idBatch,
            'id_ts_storage_location' => (int) $sellable['id_ts_storage_location'],
            'movement_type' => 'opening_in',
            'quantity_delta' => $stock,
            'idempotency_key' => pSQL($key),
            'payload_fingerprint' => pSQL(hash('sha256', $key)),
            'reference_type' => 'opening',
            'reason_note' => 'P17-E4 synthetic development fixture',
            'actor_type' => 'employee',
            'actor_id' => 1,
            'occurred_at' => pSQL($now),
            'created_at' => pSQL($now),
        ], false);

        printf("cooperative %s = %d  offer = %d  region %s  batch %d stock %d\n",
            $letter, $id, $idOffer, $regions[$i] ?? '?', $idBatch, $stock);
    }

    $reference = E4_REF . strtoupper(substr(md5((string) microtime(true)), 0, 5));

    $db->insert('orders', [
        'reference' => pSQL($reference),
        'id_shop_group' => 1,
        'id_shop' => (int) $template['id_shop'],
        'id_carrier' => (int) $template['id_carrier'],
        'id_lang' => (int) $template['id_lang'],
        'id_customer' => (int) $template['id_customer'],
        'id_cart' => (int) $template['id_cart'],
        'id_currency' => (int) $template['id_currency'],
        'id_address_delivery' => (int) $template['id_address_delivery'],
        'id_address_invoice' => (int) $template['id_address_invoice'],
        'current_state' => E4_STATE,
        'payment' => 'Synthetic P17-E4 fixture',
        'module' => 'twizasolidarity',
        'total_paid' => 0,
        'total_paid_tax_incl' => 0,
        'total_paid_tax_excl' => 0,
        'total_paid_real' => 0,
        'total_products' => 0,
        'total_products_wt' => 0,
        'conversion_rate' => 1,
        'invoice_date' => '0000-00-00 00:00:00',
        'delivery_date' => '0000-00-00 00:00:00',
        'date_add' => pSQL($now),
        'date_upd' => pSQL($now),
    ], true);

    $idOrder = (int) $db->Insert_ID();

    $db->insert('order_detail', [
        'id_order' => $idOrder,
        'id_shop' => (int) $template['id_shop'],
        'product_id' => E4_PRODUCT,
        'product_attribute_id' => 0,
        'product_name' => pSQL('Synthetic P17-E4 line'),
        'product_quantity' => $quantity,
        'product_price' => 20.0,
        'total_price_tax_excl' => 20.0 * $quantity,
        'total_price_tax_incl' => 20.0 * $quantity,
        'unit_price_tax_excl' => 20.0,
        'unit_price_tax_incl' => 20.0,
        'product_weight' => 0,
        'tax_name' => '',
    ], false);

    $idOrderDetail = (int) $db->Insert_ID();

    printf("order %d (%s) state %d · line %d qty %d\n",
        $idOrder, $reference, E4_STATE, $idOrderDetail, $quantity);

    /* Observed through the REAL path, so the opportunity and its candidates
       are produced by the code that will run in production, not by the
       fixture's own idea of what they should look like. */
    $previous = Configuration::get(AllocationOpportunityObserver::CFG_MODE);
    Configuration::updateValue(AllocationOpportunityObserver::CFG_MODE, 'observe');

    $observed = (new AllocationOpportunityObserver())->observeOrder($idOrder);

    Configuration::updateValue(AllocationOpportunityObserver::CFG_MODE,
        $previous === false ? 'off' : $previous);

    printf("observer: %s\n", json_encode($observed));

    foreach ((array) $db->executeS('SELECT `id_ts_allocation_opportunity` id, `candidate_count`,
        `eligible_count` FROM `' . $p . 'ts_allocation_opportunity`
        WHERE `id_order` = ' . $idOrder) as $o) {
        printf("opportunity %d: %d candidates, %d eligible\n",
            $o['id'], $o['candidate_count'], $o['eligible_count']);
    }
};

/**
 * One more order line against the cooperatives that already exist.
 *
 * A scarcity race needs two DIFFERENT lines competing for the same last unit.
 * Two attempts on ONE line can never both win — the unique active-line index
 * settles that — so re-using a single line would prove nothing about stock.
 */
$extraOrder = static function (int $quantity) use ($db, $p, $now): void {
    $template = $db->getRow('SELECT `id_customer`, `id_address_delivery`, `id_address_invoice`,
        `id_cart`, `id_currency`, `id_carrier`, `id_shop`, `id_lang`
        FROM `' . $p . 'orders` ORDER BY `id_order` DESC');

    $reference = E4_REF . strtoupper(substr(md5((string) microtime(true)), 0, 5));

    $db->insert('orders', [
        'reference' => pSQL($reference), 'id_shop_group' => 1,
        'id_shop' => (int) $template['id_shop'], 'id_carrier' => (int) $template['id_carrier'],
        'id_lang' => (int) $template['id_lang'], 'id_customer' => (int) $template['id_customer'],
        'id_cart' => (int) $template['id_cart'], 'id_currency' => (int) $template['id_currency'],
        'id_address_delivery' => (int) $template['id_address_delivery'],
        'id_address_invoice' => (int) $template['id_address_invoice'],
        'current_state' => E4_STATE, 'payment' => 'Synthetic P17-E4 fixture',
        'module' => 'twizasolidarity', 'total_paid' => 0, 'total_paid_tax_incl' => 0,
        'total_paid_tax_excl' => 0, 'total_paid_real' => 0, 'total_products' => 0,
        'total_products_wt' => 0, 'conversion_rate' => 1,
        'invoice_date' => '0000-00-00 00:00:00', 'delivery_date' => '0000-00-00 00:00:00',
        'date_add' => pSQL($now), 'date_upd' => pSQL($now),
    ], true);

    $idOrder = (int) $db->Insert_ID();

    $db->insert('order_detail', [
        'id_order' => $idOrder, 'id_shop' => (int) $template['id_shop'],
        'product_id' => E4_PRODUCT, 'product_attribute_id' => 0,
        'product_name' => pSQL('Synthetic P17-E4 line'), 'product_quantity' => $quantity,
        'product_price' => 20.0, 'total_price_tax_excl' => 20.0 * $quantity,
        'total_price_tax_incl' => 20.0 * $quantity, 'unit_price_tax_excl' => 20.0,
        'unit_price_tax_incl' => 20.0, 'product_weight' => 0, 'tax_name' => '',
    ], false);

    printf("extra order %d (%s) line %d qty %d\n",
        $idOrder, $reference, (int) $db->Insert_ID(), $quantity);

    $previous = Configuration::get(AllocationOpportunityObserver::CFG_MODE);
    Configuration::updateValue(AllocationOpportunityObserver::CFG_MODE, 'observe');
    (new AllocationOpportunityObserver())->observeOrder($idOrder);
    Configuration::updateValue(AllocationOpportunityObserver::CFG_MODE,
        $previous === false ? 'off' : $previous);

    foreach ((array) $db->executeS('SELECT `id_ts_allocation_opportunity` id, `eligible_count`
        FROM `' . $p . 'ts_allocation_opportunity` WHERE `id_order` = ' . $idOrder) as $o) {
        printf("opportunity %d: %d eligible\n", $o['id'], $o['eligible_count']);
    }
};

if (isset($opts['extra-order'])) {
    $extraOrder(max(1, (int) ($opts['quantity'] ?? 1)));
    echo "\n";
    $status();
    exit(0);
}
if (isset($opts['destroy'])) { $destroy(); $status(); exit(0); }
if (isset($opts['create'])) {
    $create(max(1, (int) ($opts['coops'] ?? 2)),
        max(1, (int) ($opts['quantity'] ?? 1)),
        max(1, (int) ($opts['stock'] ?? 5)));
    echo "\n";
    $status();
    exit(0);
}

$status();
exit(0);
