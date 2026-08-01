<?php
/**
 * TWIZA Solidarity — a verification harness that cannot orphan what it makes.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  WHY THIS EXISTS.                                                       │
 * │                                                                         │
 * │  P8's verification was piped through `head`. When `head` closed the     │
 * │  pipe, PHP took SIGPIPE and died — after creating nine orders and       │
 * │  before its cleanup ran. The shop sat at 605 orders instead of 596      │
 * │  until the next run happened to notice.                                 │
 * │                                                                         │
 * │  Relying on a process reaching its last line is not a cleanup strategy. │
 * │  It is a hope (ADR-116).                                                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * So every run writes its identity to disk BEFORE it creates anything, tags
 * every row it creates with that run id, and can be cleaned up afterwards by
 * a separate command that needs nothing from the original process:
 *
 *     php cli/verification-harness.php --list
 *     php cli/verification-harness.php --cleanup-run=<id>
 *     php cli/verification-harness.php --cleanup-all
 *
 * The cleanup REFUSES to touch anything not carrying its exact run id, and
 * refuses again if a real business record points at the row. Never pipe a run
 * through `head` — and there is now no example anywhere that does.
 *
 * @license Proprietary
 */

declare(strict_types=1);

if (!class_exists('P85Harness')) {
    /**
     * One verification run, and everything it made.
     */
    class P85Harness
    {
        /** Rows are marked with this in `payment`, which is ours to write. */
        public const MARKER_PREFIX = 'TS-VERIFY-';

        /** Where a run records itself before it does anything. */
        public const LEDGER_DIR = 'verification-runs';

        /** @var \Db */
        private $db;

        /** @var string */
        private $runId;

        /** @var string */
        private $ledgerFile;

        /** @var array<string, int[]> */
        private $created = ['orders' => [], 'carts' => [], 'contexts' => []];

        /** @var bool */
        private $begun = false;

        public function __construct(\Db $db, string $label = 'run')
        {
            $this->db = $db;
            /* The id is derived from the clock and randomness, and is written
               down before use — so an interrupted run can still be found. */
            $this->runId = preg_replace('/[^a-z0-9]/', '', strtolower($label))
                . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3));
            $this->ledgerFile = self::ledgerDir() . '/' . $this->runId . '.json';
        }

        public function runId(): string
        {
            return $this->runId;
        }

        public function marker(): string
        {
            return self::MARKER_PREFIX . $this->runId;
        }

        /**
         * Announce the run BEFORE creating anything.
         *
         * This ordering is the whole point. A run that dies between its first
         * insert and its first ledger write would leave rows nobody could
         * find; a run that dies right after this leaves an empty ledger entry,
         * which is harmless.
         */
        public function begin(): void
        {
            $dir = self::ledgerDir();

            if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
                throw new \RuntimeException('The verification ledger directory could not be created.');
            }

            $this->persist(['status' => 'open', 'started_at' => date('c')]);
            $this->begun = true;
        }

        /**
         * Create a test cart and order, tagged with this run.
         *
         * @return array{order:int, cart:int}
         */
        public function makeOrder(int $idProduct, int $quantity, int $idAttribute = 0): array
        {
            if (!$this->begun) {
                throw new \LogicException('begin() must run before anything is created.');
            }

            $idCustomer = (int) $this->db->getValue(
                'SELECT id_customer FROM ' . _DB_PREFIX_ . 'customer WHERE deleted = 0 ORDER BY id_customer'
            );
            $idAddress = (int) $this->db->getValue(
                'SELECT id_address FROM ' . _DB_PREFIX_ . 'address WHERE deleted = 0 ORDER BY id_address'
            );
            $now = date('Y-m-d H:i:s');
            $reference = strtoupper(substr(str_replace('-', '', $this->runId), 0, 9));

            /* $null_values = false: these are PrestaShop CORE tables with NOT
               NULL columns and no defaults, and a null would be rejected. */
            $this->db->insert('cart', [
                'id_shop_group' => 1, 'id_shop' => 1,
                'id_carrier' => (int) \Configuration::get('PS_CARRIER_DEFAULT'),
                'delivery_option' => '', 'id_lang' => (int) \Configuration::get('PS_LANG_DEFAULT'),
                'id_address_delivery' => $idAddress, 'id_address_invoice' => $idAddress,
                'id_currency' => (int) \Configuration::get('PS_CURRENCY_DEFAULT'),
                'id_customer' => $idCustomer, 'id_guest' => 1,
                'secure_key' => md5($this->runId), 'recyclable' => 0, 'gift' => 0,
                'mobile_theme' => 0, 'allow_seperated_package' => 0,
                'date_add' => $now, 'date_upd' => $now,
            ], false);
            $idCart = (int) $this->db->Insert_ID();

            /* Recorded the moment it exists, not at the end of the batch. */
            $this->created['carts'][] = $idCart;
            $this->persist(['status' => 'open']);

            $this->db->insert('orders', [
                'reference' => $reference, 'id_shop_group' => 1, 'id_shop' => 1,
                'id_carrier' => (int) \Configuration::get('PS_CARRIER_DEFAULT'),
                'id_lang' => (int) \Configuration::get('PS_LANG_DEFAULT'),
                'id_customer' => $idCustomer, 'id_cart' => $idCart,
                'id_currency' => (int) \Configuration::get('PS_CURRENCY_DEFAULT'),
                'id_address_delivery' => $idAddress, 'id_address_invoice' => $idAddress,
                'current_state' => 1, 'secure_key' => md5($this->runId),
                /* THE MARKER. Cleanup matches on this and nothing else. */
                'payment' => $this->marker(),
                'conversion_rate' => 1, 'module' => 'twizasolidarity',
                'total_paid' => 0, 'total_paid_tax_incl' => 0, 'total_paid_tax_excl' => 0,
                'total_paid_real' => 0, 'total_products' => 0, 'total_products_wt' => 0,
                'total_discounts' => 0, 'total_shipping' => 0, 'total_wrapping' => 0,
                'invoice_number' => 0, 'delivery_number' => 0, 'valid' => 0,
                'date_add' => $now, 'date_upd' => $now,
            ], false);
            $idOrder = (int) $this->db->Insert_ID();

            $this->created['orders'][] = $idOrder;
            $this->persist(['status' => 'open']);

            $this->db->insert('order_detail', [
                'id_order' => $idOrder, 'id_order_invoice' => 0, 'id_warehouse' => 0,
                'id_shop' => 1, 'product_id' => $idProduct, 'product_attribute_id' => $idAttribute,
                'product_name' => 'TS verification', 'product_quantity' => $quantity,
                'product_quantity_in_stock' => $quantity, 'product_price' => 0,
                'total_price_tax_incl' => 0, 'total_price_tax_excl' => 0,
                'unit_price_tax_incl' => 0, 'unit_price_tax_excl' => 0,
                'original_product_price' => 0,
            ], false);

            return ['order' => $idOrder, 'cart' => $idCart];
        }

        /**
         * Claim a cart context as belonging to this run.
         *
         * The harness does not create contexts — the verification script
         * does, through the real service. So ownership has to be DECLARED
         * rather than inferred: cleanup removes only what a run explicitly
         * claimed, never "contexts newer than X", which on a live shop
         * would eventually mean somebody's real quote.
         */
        public function trackContext(int $idContext): void
        {
            if ($idContext > 0 && !in_array($idContext, $this->created['contexts'], true)) {
                $this->created['contexts'][] = $idContext;
                $this->persist(['status' => 'open']);
            }
        }

        /**
         * Remove everything this run made, and nothing else.
         *
         * Idempotent: running it twice removes nothing the second time and
         * reports zero. Safe to call from `finally` AND from the standalone
         * command afterwards.
         *
         * @return array<string, int>
         */
        public function cleanup(): array
        {
            return self::cleanupRun($this->db, $this->runId);
        }

        /**
         * Remove one run by id, needing nothing from the process that made it.
         *
         * @return array<string, int>
         */
        public static function cleanupRun(\Db $db, string $runId): array
        {
            $marker = self::MARKER_PREFIX . $runId;
            $removed = ['orders' => 0, 'carts' => 0, 'details' => 0, 'contexts' => 0,
                'plans' => 0, 'cart_contexts' => 0, 'refused' => 0];

            /* ONLY rows carrying this exact marker. A cleanup that matched a
               prefix, a date range or "recent test-looking orders" would
               eventually delete something real. */
            $rows = $db->executeS(
                'SELECT `id_order`, `id_cart` FROM `' . _DB_PREFIX_ . 'orders`
                 WHERE `payment` = \'' . pSQL($marker) . '\''
            );

            foreach ((array) $rows as $row) {
                $idOrder = (int) $row['id_order'];
                $idCart = (int) $row['id_cart'];

                /* Refuse if anything real points at it. An invoice, a credit
                   slip or a delivery means somebody downstream has already
                   treated this as a genuine order, and deleting it would
                   leave them holding a dangling reference. */
                if (!self::isSafeToRemove($db, $idOrder)) {
                    ++$removed['refused'];
                    continue;
                }

                $removed['details'] += (int) $db->getValue(
                    'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'order_detail` WHERE `id_order` = ' . $idOrder
                );

                $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'order_detail` WHERE `id_order` = ' . $idOrder);
                $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'orders` WHERE `id_order` = ' . $idOrder
                    . ' AND `payment` = \'' . pSQL($marker) . '\'');
                ++$removed['orders'];

                if ($idCart > 0) {
                    $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'cart` WHERE `id_cart` = ' . $idCart
                        . ' AND `secure_key` = \'' . pSQL(md5($runId)) . '\'');
                    $removed['carts'] += (int) $db->Affected_Rows();
                }
            }

            /* Bindings and failures whose order has just gone. Scoped to
               dangling rows only — never "everything in the table", because a
               developer running this on a shop with live contexts must not
               lose them. */
            foreach (['ts_order_context_failure', 'ts_order_context'] as $table) {
                if (self::tableExists($db, $table)) {
                    $db->execute('DELETE FROM `' . _DB_PREFIX_ . $table . '`
                        WHERE `id_order` IS NOT NULL
                          AND `id_order` NOT IN (SELECT `id_order` FROM `' . _DB_PREFIX_ . 'orders`)');
                    $removed['contexts'] += (int) $db->Affected_Rows();
                }
            }

            /* Cart contexts the run CLAIMED, read from the ledger so this
               works without the process that made them. An unclaimed context
               is somebody else's and is left alone. */
            $claimed = self::claimedContexts($runId);

            if ($claimed !== [] && self::tableExists($db, 'ts_cart_context')) {
                $ids = implode(',', array_map('intval', $claimed));

                $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'ts_cart_item_plan`
                    WHERE `id_ts_cart_context` IN (' . $ids . ')');
                $removed['plans'] = (int) $db->Affected_Rows();

                /* Refuses to remove a context an order still points at: that
                   would leave a live binding dangling. */
                $db->execute('DELETE FROM `' . _DB_PREFIX_ . 'ts_cart_context`
                    WHERE `id_ts_cart_context` IN (' . $ids . ')
                      AND `id_ts_cart_context` NOT IN (
                          SELECT `id_ts_cart_context` FROM `' . _DB_PREFIX_ . 'ts_order_context`)');
                $removed['cart_contexts'] = (int) $db->Affected_Rows();
            }

            self::closeLedger($runId, $removed);

            return $removed;
        }

        /**
         * Is it safe to remove this order?
         *
         * Asks the question from the other side: does anything a real business
         * process created point at it?
         */
        private static function isSafeToRemove(\Db $db, int $idOrder): bool
        {
            foreach ([
                'order_invoice' => 'id_order',
                'order_slip' => 'id_order',
                'order_return' => 'id_order',
                'order_payment' => null,
            ] as $table => $column) {
                if ($column === null || !self::tableExists($db, $table)) {
                    continue;
                }

                $n = (int) $db->getValue(
                    'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . $table . '` WHERE `' . $column . '` = ' . $idOrder
                );

                if ($n > 0) {
                    return false;
                }
            }

            return true;
        }

        /** Every run the ledger knows about. @return array<int, array<string, mixed>> */
        public static function listRuns(): array
        {
            $out = [];

            foreach ((array) glob(self::ledgerDir() . '/*.json') as $path) {
                $data = json_decode((string) file_get_contents((string) $path), true);

                if (is_array($data)) {
                    $out[] = $data;
                }
            }

            return $out;
        }

        /** Runs that were never closed — almost certainly interrupted. */
        public static function openRuns(): array
        {
            return array_values(array_filter(self::listRuns(), static function (array $r): bool {
                return ($r['status'] ?? '') === 'open';
            }));
        }

        /** The context ids a run claimed. @return int[] */
        public static function claimedContexts(string $runId): array
        {
            $path = self::ledgerDir() . '/' . $runId . '.json';

            if (!is_file($path)) {
                return [];
            }

            $data = json_decode((string) file_get_contents($path), true);

            return is_array($data) && isset($data['contexts']) && is_array($data['contexts'])
                ? array_map('intval', $data['contexts'])
                : [];
        }

        public static function ledgerDir(): string
        {
            return dirname(__DIR__) . '/var/' . self::LEDGER_DIR;
        }

        /** @param array<string, mixed> $extra */
        private function persist(array $extra): void
        {
            $payload = array_merge([
                'run_id' => $this->runId,
                'marker' => $this->marker(),
                'orders' => $this->created['orders'],
                'carts' => $this->created['carts'],
                'contexts' => $this->created['contexts'],
                'updated_at' => date('c'),
            ], $extra);

            file_put_contents($this->ledgerFile, json_encode($payload, JSON_PRETTY_PRINT));
        }

        /** @param array<string, int> $removed */
        private static function closeLedger(string $runId, array $removed): void
        {
            $path = self::ledgerDir() . '/' . $runId . '.json';

            if (!is_file($path)) {
                return;
            }

            $data = json_decode((string) file_get_contents($path), true);
            $data = is_array($data) ? $data : [];
            $data['status'] = 'closed';
            $data['closed_at'] = date('c');
            $data['removed'] = $removed;

            file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT));
        }

        private static function tableExists(\Db $db, string $table): bool
        {
            $rows = $db->executeS('SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\'');

            return is_array($rows) && $rows !== [];
        }
    }
}

/* ── Command-line entry point ────────────────────────────────────────────── */

if (PHP_SAPI === 'cli' && isset($argv) && basename((string) ($argv[0] ?? '')) === 'verification-harness.php') {
    $root = dirname(__DIR__, 3);

    if (!defined('_PS_ADMIN_DIR_')) {
        foreach ((array) glob($root . '/*/ajax-tab.php') as $probe) {
            define('_PS_ADMIN_DIR_', dirname((string) $probe));
            break;
        }
    }

    require_once $root . '/config/config.inc.php';

    $db = Db::getInstance();
    $arg = $argv[1] ?? '--list';

    if ($arg === '--list') {
        $runs = P85Harness::listRuns();
        printf("  %d verification run(s) recorded\n", count($runs));

        foreach ($runs as $run) {
            printf("    %-34s %-8s orders=%d carts=%d\n",
                $run['run_id'] ?? '?', $run['status'] ?? '?',
                count($run['orders'] ?? []), count($run['carts'] ?? []));
        }

        $open = P85Harness::openRuns();

        if ($open !== []) {
            printf("\n  %d run(s) still OPEN — interrupted, and their rows are still present:\n", count($open));

            foreach ($open as $run) {
                printf("    php cli/verification-harness.php --cleanup-run=%s\n", $run['run_id']);
            }
        }

        exit($open === [] ? 0 : 1);
    }

    if (strpos($arg, '--cleanup-run=') === 0) {
        $runId = substr($arg, strlen('--cleanup-run='));
        $removed = P85Harness::cleanupRun($db, $runId);
        printf("  cleaned run %s: %s\n", $runId, json_encode($removed));
        exit(0);
    }

    if ($arg === '--cleanup-all') {
        foreach (P85Harness::openRuns() as $run) {
            $removed = P85Harness::cleanupRun($db, (string) $run['run_id']);
            printf("  cleaned run %s: %s\n", $run['run_id'], json_encode($removed));
        }
        exit(0);
    }

    fwrite(STDERR, "usage: verification-harness.php [--list | --cleanup-run=<id> | --cleanup-all]\n");
    exit(2);
}
