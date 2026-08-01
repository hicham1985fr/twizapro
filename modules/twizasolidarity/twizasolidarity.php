<?php
/**
 * TWIZA Solidarity — multi-channel solidarity marketplace for Moroccan cooperatives.
 *
 * ┌──────────────────────────────────────────────────────────────────────────┐
 * │  P3 — SALES POINTS AND STORAGE LOCATIONS                                 │
 * │                                                                          │
 * │  Provides: a safe module lifecycle, a schema/version framework, four      │
 * │  Back Office tabs, a health page, geography (region / province /          │
 * │  prefecture / city), cooperatives, and the physical sales-point network   │
 * │  with its storage locations and weekly opening hours.                     │
 * │                                                                          │
 * │  Implements NO: product offers, purchase prices, ownership modes, stock   │
 * │  quantities, batches, movements, receiving, reservations, availability,   │
 * │  orders, fulfilment, replenishment, settlements, badges or kiosk.         │
 * │  No front-office output. No quick-order integration. Zero hooks.          │
 * │                                                                          │
 * │  Cooperative product offers begin at P4. See docs/ROADMAP.md.             │
 * └──────────────────────────────────────────────────────────────────────────┘
 *
 * Responsibility boundary (docs/PROJECT_CONTEXT.md):
 *   quickorder        → customer identity, address, carrier, payment, PS Order
 *   twizasolidarity   → cooperatives, sales points, batch stock ledger,
 *                       availability, reservation, allocation, fulfilment,
 *                       replenishment, settlements
 *
 * @author  TWIZA / Station A
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/config/autoload.php';

use Twiza\Solidarity\Application\Cart\OrderAttachmentService;
use Twiza\Solidarity\Infrastructure\Installation\ConfigurationInstaller;
use Twiza\Solidarity\Infrastructure\Installation\Installer;
use Twiza\Solidarity\Infrastructure\Installation\TabInstaller;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;
use Twiza\Solidarity\Infrastructure\PrestaShop\PlanTokenChannel;

class TwizaSolidarity extends Module
{
    /**
     * Module version — the shipped code revision.
     * Kept deliberately separate from SCHEMA_VERSION: code can change without
     * the database changing, and vice versa.
     */
    public const MODULE_VERSION = '0.8.0';

    /**
     * Schema version — the database structure revision.
     * Incremented ONLY when a migration changes the schema. Recorded in
     * ts_schema_version (authoritative) and mirrored in TS_SCHEMA_VERSION
     * configuration (fallback). See ADR-022.
     */
    public const SCHEMA_VERSION = '7';

    /** @var Installer|null */
    private $installer;

    /** @var Logger|null */
    private $logger;

    public function __construct()
    {
        $this->name = 'twizasolidarity';
        $this->tab = 'administration';
        $this->version = self::MODULE_VERSION;
        $this->author = 'TWIZA';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->trans('TWIZA Solidarity', [], 'Modules.Twizasolidarity.Admin');
        $this->description = $this->trans(
            'Cooperatives, geography and the physical sales-point network for the TWIZA solidarity marketplace. Administrative records only: no product offers, no stock quantities and no order behaviour yet.',
            [],
            'Modules.Twizasolidarity.Admin'
        );

        $this->ps_versions_compliancy = [
            'min' => '8.0.0',
            'max' => '8.99.99',
        ];

        $this->confirmUninstall = $this->trans(
            'Standard uninstall removes this module\'s technical registrations only. Business data and the schema registry are retained. Continue?',
            [],
            'Modules.Twizasolidarity.Admin'
        );
    }

    /* ══════════════════════════ Services ══════════════════════════ */

    public function getInstaller(): Installer
    {
        if ($this->installer === null) {
            $this->installer = new Installer($this);
        }

        return $this->installer;
    }

    public function getLogger(): Logger
    {
        if ($this->logger === null) {
            $this->logger = new Logger();
        }

        return $this->logger;
    }

    /**
     * Public translation helper for this module's admin domain.
     *
     * ModuleCore::trans() is protected, so collaborators outside the class
     * (the admin controller, the diagnostics service) cannot call it directly.
     * This exposes it once, with the domain fixed in a single place.
     */
    public function t(string $id, array $parameters = []): string
    {
        return $this->trans($id, $parameters, 'Modules.Twizasolidarity.Admin');
    }

    /**
     * Record an error raised by an upgrade script.
     *
     * `ModuleCore::$_errors` is **protected** in PrestaShop 8, so the common
     * `$module->_errors[] = '…'` idiom found in older upgrade files is a fatal
     * Error when executed from an `upgrade_module_*()` function, which lives
     * outside the class. That fatal would replace the very message it was
     * trying to report, so the failure path becomes unreadable exactly when it
     * matters. This public method is the supported way in.
     */
    public function addUpgradeError(string $message): void
    {
        $message = trim($message);

        if ($message === '') {
            return;
        }

        /* Deduplicate. A failing step reports its errors, and the rollback it
           triggers reports the installer's errors again — so the operator
           would otherwise read the same sentence twice and wonder whether two
           things went wrong. */
        if (in_array($message, $this->_errors, true)) {
            return;
        }

        $this->_errors[] = $message;
    }

    /* ══════════════════════════ Lifecycle ══════════════════════════ */

    /**
     * Install.
     *
     * PrestaShop's parent::install() runs first so the module row exists before
     * a Tab can reference it. If any of our own steps then fails, the installer
     * rolls back only what it created and we return false — PrestaShop removes
     * the module row itself.
     *
     * P1 registers NO hook. See docs/P1_MODULE_LIFECYCLE.md for why.
     */
    public function install()
    {
        /**
         * parent::install() can THROW rather than return false — it registers
         * the module row first and only later calls enable(), which needs the
         * Symfony container. If it throws after writing the row, an orphan row
         * survives and every later install is refused with "already installed".
         * Catching it here keeps the failed-install rollback promise intact.
         */
        try {
            $baseInstalled = parent::install();
        } catch (\Throwable $e) {
            $this->_errors[] = $this->trans(
                'PrestaShop base installation failed: %error%',
                ['%error%' => $e->getMessage()],
                'Modules.Twizasolidarity.Admin'
            );

            /* Remove the partially-written module row, if one was created. */
            try {
                parent::uninstall();
            } catch (\Throwable $cleanup) {
                $this->_errors[] = $this->trans(
                    'Cleanup after a failed base installation also failed: %error%',
                    ['%error%' => $cleanup->getMessage()],
                    'Modules.Twizasolidarity.Admin'
                );
            }

            return false;
        }

        if (!$baseInstalled) {
            $this->_errors[] = $this->trans(
                'PrestaShop refused the base module installation.',
                [],
                'Modules.Twizasolidarity.Admin'
            );

            return false;
        }

        $installer = $this->getInstaller();

        if (!$installer->install(self::MODULE_VERSION, self::SCHEMA_VERSION)) {
            foreach ($installer->getErrors() as $error) {
                $this->_errors[] = $error;
            }

            if ($this->_errors === []) {
                $this->_errors[] = $this->trans(
                    'Installation failed for an unreported reason.',
                    [],
                    'Modules.Twizasolidarity.Admin'
                );
            }

            /* Undo the base install too, so no orphan module row survives. */
            parent::uninstall();

            return false;
        }

        return true;
    }

    /**
     * Standard uninstall — ADR-021 level 2.
     *
     * Removes technical registrations only. Business tables, business rows and
     * the schema registry are retained. There is no destructive purge here and
     * no code path that reaches one.
     */
    public function uninstall()
    {
        $installer = $this->getInstaller();

        if (!$installer->uninstallStandard()) {
            foreach ($installer->getErrors() as $error) {
                $this->_errors[] = $error;
            }

            return false;
        }

        return parent::uninstall();
    }

    /**
     * Disable — ADR-021 level 1. Removes nothing.
     *
     * $force_all is left to PrestaShop; we only log and delegate. The tab is
     * deliberately NOT removed: PrestaShop hides a disabled module's tab on its
     * own, and deleting it here would drop employee permission rows.
     */
    public function enable($force_all = false)
    {
        $result = parent::enable($force_all);

        if ($result) {
            $this->getLogger()->info('Module enabled');
        }

        return $result;
    }

    public function disable($force_all = false)
    {
        $result = parent::disable($force_all);

        if ($result) {
            $this->getLogger()->info('Module disabled — no data removed');
        }

        return $result;
    }

    /* ══════════════════════════ Back Office ══════════════════════════ */

    /**
     * "Configure" in the module list redirects to the health page rather than
     * rendering a second, divergent configuration screen.
     */
    public function getContent()
    {
        $link = $this->context->link->getAdminLink(TabInstaller::PARENT_TAB_CLASS);

        Tools::redirectAdmin($link);

        return '';
    }

    /**
     * A PrestaShop order has just been created. Bind it to its quote, if it has one.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  NOTHING MAY ESCAPE THIS METHOD.                                    │
     * │                                                                     │
     * │  `actionValidateOrder` fires from INSIDE                            │
     * │  `PaymentModule::validateOrder()`, after the order row exists and   │
     * │  while PrestaShop is still finishing it. An exception thrown here   │
     * │  does not "fail the attachment" — it tears through the middle of    │
     * │  order creation for an order the customer has already placed.       │
     * │                                                                     │
     * │  So the whole body is wrapped, and the catch does nothing but note  │
     * │  the problem. There is no failure of ours worth breaking a          │
     * │  customer's order over (ADR-106).                                   │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * It moves no stock. It writes no movement, no batch and no
     * `stock_available` row, and it does not reserve anything — it records
     * WHICH QUOTE this order came from, and stops (ADR-102).
     *
     * @param array<string, mixed> $params
     */
    public function hookActionValidateOrder($params)
    {
        try {
            $order = $params['order'] ?? null;
            $cart = $params['cart'] ?? null;

            $idOrder = is_object($order) ? (int) $order->id : 0;
            $idCart = is_object($cart) ? (int) $cart->id : 0;

            if ($idOrder <= 0) {
                return;
            }

            $token = PlanTokenChannel::read();

            /* The overwhelmingly common case on this shop today: an ordinary
               order from someone who never saw a TWIZA quote. Returning here
               keeps the failure log about real problems rather than about
               normal business (ADR-106). */
            if ($token === null) {
                return;
            }

            $channel = PlanTokenChannel::readChannel();

            $service = new OrderAttachmentService();
            $service->attach($token, $idOrder, $idCart, $channel);

            /* Spent either way. A token left behind would be presented again
               by this customer's next order and refused as already-consumed,
               filling the log with our own housekeeping. */
            PlanTokenChannel::forget();
        } catch (\Throwable $e) {
            /* Swallowed ON PURPOSE. See the box above. */
            try {
                (new Logger())->error('Attachment hook failed; the order is unaffected', [
                    'exception' => get_class($e),
                    'message' => substr($e->getMessage(), 0, 200),
                ]);
            } catch (\Throwable $ignored) {
                /* Even the logging is allowed to fail. */
            }
        }
    }

    /**
     * Convenience accessor used by the admin controller and the tests.
     *
     * @return string[]
     */
    public static function configurationKeys(): array
    {
        return ConfigurationInstaller::keys();
    }
}
