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

use Twiza\Solidarity\Application\Cart\CartPlanPreValidator;
use Twiza\Solidarity\Application\Reservation\ReservationLifecycleService;
use Twiza\Solidarity\Application\Reservation\ReservationService;
use Twiza\Solidarity\Domain\Reservation\ReleaseReason;
use Twiza\Solidarity\Application\Cart\CartPlanService;
use Twiza\Solidarity\Application\Cart\OrderAttachmentService;
use Twiza\Solidarity\Application\Fulfillment\FulfillmentPlanningService;
use Twiza\Solidarity\Domain\Cart\FulfillmentMode;
use Twiza\Solidarity\Domain\Cart\FulfillmentPolicy;
use Twiza\Solidarity\Domain\Cart\SalesChannel;
use Twiza\Solidarity\Infrastructure\Installation\ConfigurationInstaller;
use Twiza\Solidarity\Infrastructure\Installation\Installer;
use Twiza\Solidarity\Infrastructure\Installation\TabInstaller;
use Twiza\Solidarity\Application\Access\CooperativeContextService;
use Twiza\Solidarity\Application\Allocation\AllocationOpportunityObserver;
use Twiza\Solidarity\Application\Allocation\AllocationOutcomeObserver;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;
use Twiza\Solidarity\Infrastructure\PrestaShop\PlanTokenChannel;

class TwizaSolidarity extends Module
{
    /**
     * Module version — the shipped code revision.
     * Kept deliberately separate from SCHEMA_VERSION: code can change without
     * the database changing, and vice versa.
     */
    public const MODULE_VERSION = '1.71.0';

    /**
     * Schema version — the database structure revision.
     * Incremented ONLY when a migration changes the schema. Recorded in
     * ts_schema_version (authoritative) and mirrored in TS_SCHEMA_VERSION
     * configuration (fallback). See ADR-022.
     */
    public const SCHEMA_VERSION = '62';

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
        return $this->translateMessage($id, $parameters, 'Modules.Twizasolidarity.Admin');
    }

    /**
     * The same, for a string a VISITOR reads.
     *
     * `t()` looks in the Admin catalogue, which is right for every screen
     * this module had until the kiosk — the first surface a customer stands
     * in front of. A visitor-facing message resolved against the admin
     * catalogue silently falls back to English on an Arabic page.
     */
    public function tShop(string $id, array $parameters = []): string
    {
        return $this->translateMessage($id, $parameters, 'Modules.Twizasolidarity.Shop');
    }

    /** @var array<string, string[]> domain => sprintf-format sources of the context catalogue */
    private $formatSources = [];

    /**
     * Translate $id — and when it has no unit of its own, recognise it as a
     * sentence a service FILLED IN before handing it over.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  A SERVICE MESSAGE IS OFTEN BUILT WITH sprintf() BEFORE IT REACHES │
     * │  t(), AND A FILLED-IN SENTENCE HAS NO UNIT.                        │
     * │                                                                    │
     * │  « Asked for 3; 1 free. » is `sprintf('Asked for %d; %d free.')`.  │
     * │  When the exact sentence has no unit, FormattedMessage finds the   │
     * │  catalogue format it came from; the format is translated and the   │
     * │  values are put back, each value translated too when it has a      │
     * │  unit of its own (a role label, a refusal nested in « Line #%d:    │
     * │  %s »). One level of nesting, no more. Nothing changes for a       │
     * │  string that has a unit, or for a call that passes parameters.     │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * Topic 1021.
     */
    private function translateMessage(string $id, array $parameters, string $domain, int $depth = 0): string
    {
        $translated = $this->trans($id, $parameters, $domain);

        if ($parameters !== [] || $depth > 1 || $id === '' || strpos($id, ' ') === false) {
            return $translated;
        }

        try {
            $catalogue = $this->getTranslator()->getCatalogue();
            $normalized = str_replace('.', '', $domain);

            if ($catalogue->has($id, $normalized)) {
                return $translated;
            }

            if (!isset($this->formatSources[$normalized])) {
                $this->formatSources[$normalized] = array_values(array_filter(
                    array_keys($catalogue->all($normalized)),
                    static function ($source): bool {
                        return \Twiza\Solidarity\Infrastructure\PrestaShop\FormattedMessage::isFormat((string) $source);
                    }
                ));
            }

            $match = \Twiza\Solidarity\Infrastructure\PrestaShop\FormattedMessage::match(
                $id, $this->formatSources[$normalized]);
        } catch (\Throwable $e) {
            return $translated;
        }

        if ($match === null) {
            return $translated;
        }

        $arguments = [];

        foreach ($match[1] as $argument) {
            $arguments[] = is_numeric($argument)
                ? $argument
                : $this->translateMessage($argument, [], $domain, $depth + 1);
        }

        $format = $this->trans($match[0], [], $domain);
        try {
            $filled = vsprintf($format, $arguments);
        } catch (\Throwable $e) {
            /* A target that lost a placeholder: the English is still true. */
            return $translated;
        }

        return is_string($filled) && $filled !== '' ? $filled : $translated;
    }

    /**
     * A URL for one of this module's own asset files, stamped with its mtime.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  THE STAMP MUST CHANGE WHEN THE FILE DOES — NOT WHEN THE MODULE     │
     * │  IS RELEASED.                                                       │
     * │                                                                     │
     * │  The host answers these files with `max-age=604800` and caches a    │
     * │  separate compressed body per Accept-Encoding, so an edited         │
     * │  stylesheet keeps being served for a week. Stamping the module      │
     * │  version fixed nothing: two edits inside one release share it, and  │
     * │  the second was invisible for as long as the first was cached.      │
     * │  The file's own modification time changes exactly when it does.     │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * @param string $relative path under the module directory, e.g. 'views/css/admin.css'
     */
    public function assetUri(string $relative): string
    {
        $uri = $this->getPathUri() . ltrim($relative, '/');
        $file = _PS_MODULE_DIR_ . $this->name . '/' . ltrim($relative, '/');

        /* A missing file is a bug elsewhere; returning the bare URL lets the
           404 say so instead of hiding it behind a made-up stamp. */
        $stamp = @filemtime($file);

        return $stamp === false ? $uri : $uri . '?v=' . $stamp;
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
    /**
     * The module's Configure screen: the artisan directory's editable content.
     *
     * It used to redirect straight to the TWIZA Solidarité tab, because there
     * was nothing here to configure. There is now — the landing copy and the
     * eight image slots for the public directory page, moved here when
     * cooperativemaker was retired. The tab is still one click away in the
     * menu, and the page itself is linked from the panel.
     */
    public function getContent()
    {
        $directory = new \Twiza\Solidarity\Application\Directory\CooperativeDirectoryService();
        $output = '';

        if (Tools::isSubmit('submitCoopLanding')) {
            $message = $directory->saveLanding();
            $output .= $message === '' ? '' : $this->displayConfirmation($message);
        }

        return $output . $this->renderDirectoryContentForm($directory);
    }

    /**
     * The editable-content panel.
     *
     * Rendering stays here because `display()` is the module's; every decision
     * behind it — which fields exist, which images, what is already stored —
     * belongs to the directory service and is asked for, not duplicated.
     */
    private function renderDirectoryContentForm($directory)
    {
        /* The ACTIVE languages, through the one helper every form uses. */
        $langs = \Twiza\Solidarity\Infrastructure\PrestaShop\FormLanguages::active();
        $perLang = [];

        foreach ($langs as $l) {
            $perLang[(int) $l['id_lang']] = $directory->getLandingStored((int) $l['id_lang']);
        }

        $groups = $directory->landingFormGroups();
        $imgMeta = $directory->landingImageMeta();
        /* Cast: Configuration::get() returns FALSE for an absent key, and
           json_decode(false) is a TypeError in PHP 8. */
        $imgMap = json_decode((string) Configuration::get(
            \Twiza\Solidarity\Application\Directory\CooperativeDirectoryService::CONFIG_LANDING_IMG),
            true) ?: [];
        $slots = \Twiza\Solidarity\Application\Directory\CooperativeDirectoryService::LANDING_IMG_SLOTS;

        foreach ($groups as &$g) {
            $imgs = [];

            foreach ($g['images'] as $slot) {
                $imgs[] = $directory->landingBoImageField(
                    $slot,
                    isset($imgMeta[$slot]) ? $imgMeta[$slot] : $slot,
                    isset($slots[$slot]) ? $slots[$slot] : '',
                    $imgMap);
            }

            $g['images'] = $imgs;
        }

        unset($g);

        $this->context->smarty->assign([
            'tw_action' => AdminController::$currentIndex . '&configure=' . $this->name
                . '&token=' . Tools::getAdminTokenLite('AdminModules'),
            'tw_langs' => $langs,
            'tw_ref_lang' => (int) $langs[0]['id_lang'],
            'tw_groups' => $groups,
            'tw_values' => $perLang,
            'tw_page_url' => $directory->getListUrl(),
            'tw_panel_title' => $this->t('Page « Artisans & Partenaires »'),
            'tw_submit_name' => 'submitCoopLanding',
        ]);

        return $this->display(__FILE__, 'views/templates/admin/directory_content.tpl');
    }

    /**
     * Render the quick-order contract block on a product page.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  OFF BY DEFAULT, AND IT PUBLISHES NO AVAILABILITY.                  │
     * │                                                                     │
     * │  Nothing renders unless `TS_CONTRACT_ENTRY_POINT` is switched on,   │
     * │  so every product page on this live shop behaves exactly as it did  │
     * │  before P8.5 until somebody deliberately turns it on (ADR-114).     │
     * │                                                                     │
     * │  When it IS on, it emits one hidden input and one listener. No      │
     * │  stock figure, no badge, no "only 3 left" — a quote is not a        │
     * │  promise, and that is what a number on a product page would read    │
     * │  as (ADR-102).                                                      │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * A quote per product view is real work, so the switch matters for more
     * than caution: it is also the throttle.
     *
     * @param array<string, mixed> $params
     *
     * @return string
     */
    public function hookDisplayProductAdditionalInfo($params)
    {
        try {
            if (!Configuration::get('TS_CONTRACT_ENTRY_POINT')) {
                return '';
            }

            $product = $params['product'] ?? null;
            $idProduct = 0;

            if (is_array($product)) {
                $idProduct = (int) ($product['id_product'] ?? 0);
            } elseif (is_object($product)) {
                $idProduct = (int) ($product->id ?? 0);
            }

            if ($idProduct < 1) {
                return '';
            }

            $service = new CartPlanService();
            $quote = $service->quote([
                'id_product' => $idProduct,
                'id_product_attribute' => (int) Tools::getValue('id_product_attribute', 0),
                'quantity' => 1,
                'sales_channel' => SalesChannel::ONLINE_WEB,
                'fulfillment_mode' => FulfillmentMode::HOME_DELIVERY,
                'fulfillment_policy' => FulfillmentPolicy::IMMEDIATE_ONLY,
            ]);

            if (empty($quote['accepted']) || empty($quote['token'])) {
                /* A refused quote renders nothing at all. Rendering an empty
                   contract block would declare the contract required and then
                   fail to honour it. */
                return '';
            }

            /* Still written, so a page cached before this deploy — or any
               caller that has not migrated — keeps working. It is never the
               preferred source; the POST field below is (ADR-113). */
            PlanTokenChannel::remember($quote['token'], SalesChannel::ONLINE_WEB);

            $this->context->smarty->assign([
                'ts_plan_token' => $quote['token'],
                'ts_contract_required' => (bool) Configuration::get('TS_CONTRACT_REQUIRED'),
            ]);

            return $this->fetch('module:twizasolidarity/views/templates/hook/contract.tpl');
        } catch (\Throwable $e) {
            /* A product page must render even when we cannot quote. A
               storefront that 500s because our bookkeeping failed would be a
               far worse outcome than a missing contract block. */
            try {
                (new Logger())->error('Contract block failed to render', [
                    'exception' => get_class($e),
                    'message' => substr($e->getMessage(), 0, 200),
                ]);
            } catch (\Throwable $ignored) {
            }

            return '';
        }
    }

    /**
     * The last moment before an order exists. Refuse here, or not at all.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  THE ONLY PLACE A REFUSAL IS CHEAP.                                 │
     * │                                                                     │
     * │  After `validateOrder()` the order exists, has been counted, and    │
     * │  may already have sent a notification. A problem found THEN can     │
     * │  only be recorded (ADR-106). A problem found here costs the         │
     * │  customer a message and nothing else.                               │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * It refuses ONLY when the submission came from a contract-required
     * entry point. Legacy traffic — which is all of this shop's traffic
     * today — is never blocked by TWIZA, whatever it does or does not carry
     * (ADR-114).
     *
     * It reserves nothing, allocates nothing and moves no stock. It reads.
     *
     * @param array<string, mixed> $params
     *
     * @return string empty to proceed, a message to refuse
     */
    public function hookActionQuickOrderBeforeValidateOrder($params)
    {
        try {
            /* Not our contract, not our business. This is the branch that
               keeps every existing product page working exactly as before. */
            if (!PlanTokenChannel::contractRequired()) {
                return '';
            }

            $resolved = PlanTokenChannel::resolve();
            $token = $resolved['token'];

            if ($token === null) {
                return $this->tShop('This order could not be prepared. Please reload the page and try again.');
            }

            $service = new CartPlanPreValidator();
            $verdict = $service->check($token);

            if ($verdict['ok']) {
                /* ── P9: hold the stock BEFORE the order exists ──────────
                
                   This is the only moment a refusal is still cheap. After
                   validateOrder() the order exists and can only be recorded
                   (ADR-106) — so if the stock is gone, the customer must
                   find out here, not from a support ticket next week.
                
                   The reservation is created before the order deliberately.
                   Reservation and validateOrder() cannot share a transaction,
                   so one of them has to go first, and the one that can be
                   safely UNDONE is this one (ADR-121). */
                $reservation = (new ReservationService())->reserve(
                    (int) $verdict['id_ts_cart_context']
                );

                if (!$reservation['granted']) {
                    /* Out of stock, at the last honest moment. */
                    return $this->tShop('That is no longer available in the quantity requested. Please reload the page.');
                }

                return '';
            }

            /* The customer is told to retry, never WHY in detail: an expired
               token and an unknown one are different findings for us and the
               same instruction for them, and spelling out which is which
               would tell an attacker whether a token existed (ADR-109). */
            return $this->tShop('This order could not be prepared. Please reload the page and try again.');
        } catch (\Throwable $e) {
            /* An error in OUR pre-check must not cost the customer a sale.
               The order proceeds, and `actionValidateOrder` will record
               whatever it finds. */
            try {
                (new Logger())->error('Pre-validation failed; the order was allowed to proceed', [
                    'exception' => get_class($e),
                    'message' => substr($e->getMessage(), 0, 200),
                ]);
            } catch (\Throwable $ignored) {
            }

            return '';
        }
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
        /* ── P17-B: OBSERVE, FIRST AND SEPARATELY ────────────────────────

           Its own try/catch, before anything else, because it must run for
           EVERY order — including the overwhelming majority that carry no
           TWIZA plan token and return below. And because an observation
           failure must never be able to reach the reservation and
           fulfilment logic that follows: a research record is not worth one
           broken order (ADR-228). */
        try {
            $observedOrder = $params['order'] ?? null;

            if (is_object($observedOrder) && (int) $observedOrder->id > 0) {
                (new AllocationOpportunityObserver())->observeOrder((int) $observedOrder->id);
            }
        } catch (\Throwable $observationError) {
            /* Swallowed HERE and logged INSIDE the observer. Rethrowing would
               make the module the reason a paid order failed. */
        }

        /* ADR-315 — the order keeps the revendeur's code the customer
           followed, if one is remembered and still live. Its own try/catch,
           for the same reason as above. */
        try {
            $attributed = $params['order'] ?? null;

            if (is_object($attributed) && (int) $attributed->id > 0 && isset($this->context->cookie)) {
                (new \Twiza\Solidarity\Application\SellerLink\SellerAttributionService())->attribute(
                    (int) $attributed->id, (int) $attributed->id_customer, $this->context->cookie, time());
            }
        } catch (\Throwable $attributionError) {
            /* A commission is not worth a broken order. */
        }

        try {
            $order = $params['order'] ?? null;
            $cart = $params['cart'] ?? null;

            $idOrder = is_object($order) ? (int) $order->id : 0;
            $idCart = is_object($cart) ? (int) $cart->id : 0;

            if ($idOrder <= 0) {
                return;
            }

            /* POST first, cookie only as a deprecated fallback, and the
               resolution says WHICH — because a migration off the cookie
               that nobody can count is one nobody can finish (ADR-112). */
            $resolved = PlanTokenChannel::resolve();
            $token = $resolved['token'];
            $contractRequired = PlanTokenChannel::contractRequired();

            /* The overwhelmingly common case on this shop today: an ordinary
               order from someone who never saw a TWIZA quote. Returning here
               keeps the failure log about real problems rather than about
               normal business (ADR-106).

               A contract-required submission is the exception: TWIZA rendered
               that page and issued a token, so its absence is a fault worth
               recording rather than ordinary traffic (ADR-114). */
            if ($token === null && !$contractRequired) {
                return;
            }

            $channel = PlanTokenChannel::readChannel();

            $service = new OrderAttachmentService();
            $attachment = $service->attach(
                $token,
                $idOrder,
                $idCart,
                $channel,
                $resolved['transport'],
                $contractRequired,
                $resolved['mismatch']
            );

            /* ── P9: the order now owns the reservation ──────────────────
            
               Only after attachment, and only when it succeeded: confirming
               against an order context that does not exist would leave a
               confirmed claim pointing at nothing (ADR-121).
            
               Confirmed is NOT consumed. The stock is still on the shelf and
               still held back from everybody else; it leaves when a sale_out
               movement is posted, which is P10 (ADR-118). */
            if (!empty($attachment['attached']) && (int) $attachment['id_ts_cart_context'] > 0) {
                $confirmation = (new ReservationLifecycleService())->confirm(
                    (int) $attachment['id_ts_cart_context'],
                    (int) $attachment['id_ts_order_context']
                );

                /* ── P10: write down HOW the order will be served ─────────

                   Only after the reservation is confirmed, because planning
                   copies allocations a confirmed reservation owns.

                   NO MOVEMENT HAPPENS HERE. Planning is bookkeeping: it
                   records which batch serves which line and stops. Stock
                   leaves when a person confirms it physically left, and this
                   hook is not a person (ADR-131).

                   A planning failure MUST NOT break the order. The order
                   exists, the customer has committed, and an unplanned
                   fulfillment is a reconciliation task — the reservation is
                   still confirmed and still holding the stock, so nothing has
                   been given away (ADR-136). */
                if (!empty($confirmation['ok']) && (int) $attachment['id_ts_order_context'] > 0) {
                    $planning = (new FulfillmentPlanningService())->plan(
                        (int) $attachment['id_ts_order_context']
                    );

                    if (empty($planning['ok'])) {
                        (new Logger())->error('fulfillment_planning_failed', [
                            'id_ts_order_context' => (int) $attachment['id_ts_order_context'],
                            'code' => (string) ($planning['code'] ?? 'unknown'),
                        ]);
                    }
                }
            } elseif ((int) $attachment['id_ts_cart_context'] > 0) {
                /* The order exists but TWIZA could not attach it. Releasing
                   the reservation NOW rather than waiting for its TTL: the
                   failure is already known, and ten minutes of sterilised
                   stock helps nobody (ADR-121). The order is untouched. */
                (new ReservationLifecycleService())->releaseForContext(
                    (int) $attachment['id_ts_cart_context'],
                    ReleaseReason::ORDER_CREATION_FAILED
                );
            }

            /* Spent either way, and cleared whenever it disagreed with the
               POST. A token left behind would be presented again by this
               customer's next order and refused as already-consumed, filling
               the log with our own housekeeping. */
            if ($resolved['cookie_present']) {
                PlanTokenChannel::forget();
            }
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
     * P17-B — the shop tells us what became of the demand.
     *
     * READ-ONLY with respect to the order. It fills an outcome timestamp on
     * an opportunity and nothing else; it names no cooperative, because none
     * was ever chosen.
     */
    /**
     * P17-B.1RU — the operator's capture panel, on the order page.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  A PRESTASHOP-PROVIDED MODULE HOOK. NO CORE FILE AND NO THIRD-PARTY │
     * │  MODULE IS TOUCHED TO PUT THIS ON THE SCREEN.                       │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * It renders on the order page regardless of HOW the order got to its
     * state — the native status dropdown, the workflow module's transition
     * screen, or a SuperAdmin bypassing that module's enforcement. All three
     * write the same `order_history` event, and this reads events.
     *
     * It NEVER blocks anything. The transition has already happened by the
     * time this is drawn; the panel only asks for what the system could not
     * know, and says so quietly when nothing is needed.
     */
    public function hookDisplayAdminOrderMainBottom($params)
    {
        try {
            $idOrder = (int) ($params['id_order'] ?? 0);

            if ($idOrder <= 0) {
                return '';
            }

            /* P17-D0 — the seller assignment panel, drawn first because it is
               about what should happen; the evidence panel below is about what
               already did. */
            $output = $this->renderAssignmentPanel($idOrder);

            $service = new \Twiza\Solidarity\Application\Outcome\CancellationDecisionService();
            $events = $service->eventsForOrder($idOrder);

            /* Nothing governed ever happened to this order: draw no evidence
               panel rather than an empty one that trains people to ignore the
               area it occupies. The assignment panel above stands on its own. */
            if ($events === []) {
                return $output;
            }

            $names = (new \Twiza\Solidarity\Infrastructure\Persistence\OrderOutcomeRepository())
                ->orderStateNames((int) $this->context->language->id);

            $reasons = [];

            /* The choices come from the canonical taxonomy. Copying them into
               the template would be a second source of truth that nobody would
               remember to update. */
            foreach (\Twiza\Solidarity\Domain\Reason\CancellationReason::all() as $code) {
                $reasons[] = [
                    'code' => $code,
                    'label' => $this->reasonLabel($code),
                    'requires_note' => \Twiza\Solidarity\Domain\Reason\CancellationReason::requiresNote($code),
                ];
            }

            $kinds = [];

            foreach (\Twiza\Solidarity\Domain\Reason\ReasonEvidenceKind::all() as $kind) {
                $kinds[] = ['code' => $kind, 'label' => $this->evidenceLabel($kind)];
            }

            $this->context->smarty->assign([
                'ts_capture_events' => $events,
                'ts_capture_state_names' => $names,
                'ts_capture_reasons' => $reasons,
                'ts_capture_kinds' => $kinds,
                'ts_capture_action' => $this->context->link->getAdminLink('AdminTsOrderOutcomes'),
                'ts_capture_activated_at' => $service->activatedAt(),
            ]);

            return $output . $this->context->smarty->fetch(
                _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/ordercapture.tpl');
        } catch (\Throwable $e) {
            /* An order page must never fail to render because a research panel
               could not be drawn. */
            return '';
        }
    }

    /**
     * P17-D0 — which cooperative is to serve each line of this order.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  THE CANDIDATE LIST IS NOT RANKED, SORTED OR RECOMMENDED.          │
     * │                                                                    │
     * │  It arrives in the order the canonical eligibility query produced  │
     * │  and is rendered in that order. Putting a "best" one first would   │
     * │  be an allocator wearing a list's clothing, and P17-D is not       │
     * │  approved.                                                         │
     * └────────────────────────────────────────────────────────────────────┘
     */
    private function renderAssignmentPanel(int $idOrder): string
    {
        $assignments = new \Twiza\Solidarity\Infrastructure\Persistence\OrderLineAssignmentRepository();

        if (!$assignments->tableExists()) {
            return '';
        }

        $service = new \Twiza\Solidarity\Application\Assignment\OrderLineAssignmentService();
        $db = \Db::getInstance();

        $lines = (array) $db->executeS(
            'SELECT `id_order_detail`, `product_id`, `product_attribute_id`,
                    `product_name`, `product_quantity`
               FROM `' . _DB_PREFIX_ . 'order_detail`
              WHERE `id_order` = ' . (int) $idOrder . '
              ORDER BY `id_order_detail` ASC');

        if ($lines === []) {
            return '';
        }

        $rows = [];

        foreach ($lines as $line) {
            $idLine = (int) $line['id_order_detail'];
            $active = $assignments->activeForLine($idLine);

            $candidates = [];
            $history = $assignments->historyForLine($idLine);

            /* ADR-313 — a supplier that already DECLINED this line (ADR-306)
               stays a possible choice — the employee decides, as ADR-311 left
               every manual assignment — but it is said beside its name and
               listed last, so « I cannot » is not answered by asking again. */
            $declinedOn = [];

            foreach ($history as $h) {
                if ((string) $h['assignment_status'] === \Twiza\Solidarity\Domain\Assignment\AssignmentStatus::DECLINED) {
                    $declinedOn[(int) $h['id_ts_cooperative']] = substr((string) ($h['updated_at'] ?: $h['created_at']), 0, 10);
                }
            }

            /* Candidates are only fetched for a line that needs one. Listing
               alternatives beside a settled assignment invites reassignment
               as a default rather than as a decision. */
            if ($active === null) {
                foreach ($service->eligibleCandidates($idLine) as $candidate) {
                    $candidates[] = [
                        'id_offer' => (int) $candidate['id_ts_cooperative_product_offer'],
                        'id_cooperative' => (int) $candidate['id_ts_cooperative'],
                        'cooperative' => (string) ($candidate['cooperative_code'] ?? ''),
                        /* Real facts only. Lead time and capacity come from the
                           offer itself; nothing here is computed or scored. */
                        'lead_min' => (int) ($candidate['preparation_days_min'] ?? 0),
                        'lead_max' => (int) ($candidate['preparation_days_max'] ?? 0),
                        'capacity' => (int) ($candidate['production_capacity_quantity'] ?? 0),
                        'declined_on' => $declinedOn[(int) $candidate['id_ts_cooperative']] ?? '',
                    ];
                }

                /* Stable: the eligibility order is kept within each group. */
                $candidates = array_merge(
                    array_values(array_filter($candidates, static function (array $c): bool { return $c['declined_on'] === ''; })),
                    array_values(array_filter($candidates, static function (array $c): bool { return $c['declined_on'] !== ''; }))
                );
            }

            $rows[] = [
                'id_order_detail' => $idLine,
                'product_name' => (string) $line['product_name'],
                'quantity' => (int) $line['product_quantity'],
                'assigned_quantity' => $assignments->assignedQuantity($idLine),
                'active' => $active,

                /* P17-D2 — what the offer said WHEN THIS LINE WAS ASSIGNED.
                   Read out of the assignment row already loaded above, so the
                   panel costs no extra query, and never out of the offer,
                   which may have changed since. */
                'terms' => $active === null ? null : $this->assignmentTermsForDisplay($active),

                /* ADR-306 — the supplier's latest answer on the active assignment,
                   in words, for the employee who applies it. */
                'answer' => $active === null ? null : $this->supplyAnswerForDisplay((int) $active['id_ts_order_line_assignment']),

                'candidates' => $candidates,
                'history_count' => count($history),
                'cooperative_names' => $this->cooperativeNames(),
            ];
        }

        $this->context->smarty->assign([
            'ts_assign_rows' => $rows,
            /* The vocabulary, named. Printing the stored word in the column
               an operator reads first is how `assigned` ends up on a French
               order page. */
            'ts_assign_status_labels' => $this->assignmentStatusLabels(),
            'ts_assign_action' => $this->context->link->getAdminLink('AdminTsOrderOutcomes'),
        ]);

        return $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/orderassignment.tpl');
    }

    /** @return array<int,string> id_ts_cooperative => code */
    /**
     * P17-D2 — the assignment-time terms, phrased for an operator.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  DESCRIBES ONE PAST DECISION. IT DOES NOT ASSESS A COOPERATIVE.    │
     * │                                                                    │
     * │  No score, no rank, no "preferred", no colour standing for         │
     * │  quality. Where an observation is missing the row says so in       │
     * │  words, because a blank cell beside a number reads as zero.        │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * @param array<string,mixed> $assignment the row already loaded
     *
     * @return array<string,mixed>
     */
    /** @return array<string, string>|null */
    private function supplyAnswerForDisplay(int $idAssignment): ?array
    {
        $answer = (new \Twiza\Solidarity\Infrastructure\Persistence\AssignmentResponseRepository())->latestFor([$idAssignment])[$idAssignment] ?? null;

        if ($answer === null) {
            return null;
        }

        $responses = \Twiza\Solidarity\Domain\Assignment\SupplyResponse::responseLabels();
        $reasons = \Twiza\Solidarity\Domain\Assignment\SupplyResponse::reasonLabels();

        return [
            'id_assignment' => (string) $idAssignment,
            'response' => $this->t($responses[(string) $answer['response']] ?? (string) $answer['response']),
            'ready_by' => (string) ($answer['ready_by'] ?? ''),
            'reason' => ($answer['reason_code'] ?? '') === '' ? '' : $this->t($reasons[(string) $answer['reason_code']] ?? ''),
            'note' => (string) ($answer['note'] ?? ''),
            'at' => (string) $answer['responded_at'],
            'applied' => (string) ($answer['applied_outcome'] ?? ''),
        ];
    }

    private function assignmentTermsForDisplay(array $assignment): array
    {
        $capacityQuantity = $assignment['capacity_quantity_snapshot'] === null
            ? null : (int) $assignment['capacity_quantity_snapshot'];
        $capacityPeriod = $assignment['capacity_period_snapshot'] === null
            ? null : (string) $assignment['capacity_period_snapshot'];
        $min = $assignment['preparation_days_min_snapshot'] === null
            ? null : (int) $assignment['preparation_days_min_snapshot'];
        $max = $assignment['preparation_days_max_snapshot'] === null
            ? null : (int) $assignment['preparation_days_max_snapshot'];

        $snapshot = \Twiza\Solidarity\Domain\Assignment\AssignmentTermsSnapshot::class;

        return [
            'recorded' => !$snapshot::isEmpty($capacityQuantity, $capacityPeriod, $min, $max),
            'capacity_known' => $snapshot::isReadableCapacity($capacityQuantity, $capacityPeriod),
            'capacity_quantity' => $capacityQuantity,
            'capacity_period' => $capacityPeriod,
            'lead_known' => $snapshot::isTrustworthyLeadTime($min, $max),
            'lead_min' => $min,
            'lead_max' => $max,
        ];
    }

    /**
     * The assignment vocabulary, named for the reader.
     *
     * @return array<string, string>
     */
    private function assignmentStatusLabels(): array
    {
        $out = [];

        foreach (\Twiza\Solidarity\Domain\Assignment\AssignmentStatus::labels() as $value => $label) {
            $out[$value] = $this->t($label);
        }

        return $out;
    }

    private function cooperativeNames(): array
    {
        $names = [];

        foreach ((array) \Db::getInstance()->executeS(
            'SELECT `id_ts_cooperative`, `code` FROM `' . _DB_PREFIX_ . 'ts_cooperative`') as $row) {
            $names[(int) $row['id_ts_cooperative']] = (string) $row['code'];
        }

        return $names;
    }

    /** Operator-facing label for a governed reason code. */
    private function reasonLabel(string $code): string
    {
        $labels = [
            'customer_unreachable' => 'Client injoignable',
            'customer_refused' => 'Client a refusé',
            'invalid_contact' => 'Coordonnées inutilisables',
            'duplicate_order' => 'Commande en double',
            'delivery_failed' => 'Livraison non aboutie',
            'other' => 'Autre (préciser)',
        ];

        return $this->t($labels[$code] ?? $code);
    }

    /** Operator-facing label for how the fact was learned. */
    private function evidenceLabel(string $kind): string
    {
        $labels = [
            'operator_observation' => 'Constat de l\'opérateur',
            'customer_statement' => 'Déclaration du client',
            'system_fact' => 'Fait établi par le système',
            'workflow_fact' => 'Fait établi par l\'historique',
        ];

        return $this->t($labels[$kind] ?? $kind);
    }

    public function hookActionOrderStatusPostUpdate($params)
    {
        try {
            $order = $params['id_order'] ?? null;
            $status = $params['newOrderStatus'] ?? null;

            $idOrder = (int) (is_object($order) ? $order->id : $order);
            $idState = is_object($status) ? (int) $status->id : 0;

            if ($idOrder > 0 && $idState > 0) {
                (new AllocationOutcomeObserver())->observeStateChange($idOrder, $idState);
            }
        } catch (\Throwable $e) {
            /* An order state change must never fail because a research record
               could not be written. */
        }
    }

    /**
     * The cooperative's way in, shown only to somebody who has one.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  AN ORDINARY BUYER SEES NOTHING AT ALL — NOT A DISABLED LINK, NOT  │
     * │  A HINT THAT SUCH AN AREA EXISTS. RETURNS '' FOR EVERYONE WHOSE     │
     * │  CONTEXT DOES NOT RESOLVE.                                          │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * Being a cooperative user does not change what being a customer means.
     * The account page keeps every block it had; this adds one more, and only
     * for the handful of people it belongs to (SSP-2 §13).
     *
     * This hook resolves a context on the account page, which is a page a
     * logged-in customer loads often. `CooperativeContextService` memoises per
     * request, and the audit service records a resolution rather than a page
     * view, so this does not turn the trail into a traffic log.
     *
     * It renders. It reads no request value, writes no business row, and
     * catches everything: a fault in a cooperative feature must never take
     * down an ordinary customer's account page.
     *
     * @param array<string, mixed> $params
     *
     * @return string
     */
    /* ═══════════════ The public artisan directory (moved from cooperativemaker) ═══════════ */

    /**
     * The directory's own stylesheet.
     *
     * Emitted by hand rather than through registerStylesheet: the asset sits
     * behind a seven-day CDN cache and registerStylesheet produces a
     * query-less URL, so the CDN keeps serving stale CSS after an edit. The
     * mtime in the query string makes every change a new cache key.
     */
    public function hookDisplayHeader()
    {
        /* ADR-315 — a visitor who followed a revendeur's link « ?tw=CODE »:
           its code (and only its code) is remembered in the shop's cookie.
           Never allowed to break a page. */
        try {
            $followed = (string) Tools::getValue(\Twiza\Solidarity\Domain\SellerLink\SellerLinkRules::PARAM, '');

            if ($followed !== '' && isset($this->context->cookie)) {
                (new \Twiza\Solidarity\Application\SellerLink\SellerAttributionService())
                    ->remember($followed, $this->context->cookie, time());
            }
        } catch (\Throwable $sellerLinkError) {
            /* A commission is not worth a broken page. */
        }

        $this->assignCategoryBadges();
        $this->assignPublicFigures();
        $this->assignCommercialFamilies();
        $this->assignTagStrip();

        $file = _PS_MODULE_DIR_ . $this->name . '/views/css/directory.css';
        $href = $this->getPathUri() . 'views/css/directory.css?v=' . (int) @filemtime($file);

        return '<link rel="stylesheet" href="'
            . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" media="all">';
    }

    /**
     * The figures the storefront may state, measured, on every page.
     *
     * They were typed by hand in five places and disagreed with each other and
     * with the database: « 25+ coopératives » on the home page, « 800+ » on the
     * model page, « 600+ artisans » on three pages. One variable now answers
     * for all of them, and a template that wants a number asks for it instead
     * of remembering one.
     *
     * Assigned even when it fails: a missing figure makes a template fall back
     * to what it used to print, which is wrong but not broken. A front page
     * must not 500 over a marketing counter.
     */
    protected function assignPublicFigures()
    {
        try {
            $this->context->smarty->assign(
                'ts_figures',
                (new \Twiza\Solidarity\Application\Directory\PublicFiguresService())->figures()
            );
        } catch (\Throwable $e) {
            /* silence: see the docblock */
        }
    }

    /**
     * The main tags (أوسمة) offered on this page, as a row of doors.
     *
     * Home page: the tags placed on the home page, each opening the tag's own
     * category page. A category page: the tags placed THERE, each opening the
     * tag within that category (« هدايا » inside « زرابي بجعد »). A tag holding
     * nothing in a place is not offered there — see TagRepository::stripFor().
     *
     * Silent on failure: a row of links is not worth a 500.
     */
    protected function assignTagStrip()
    {
        try {
            $controller = (string) Tools::getValue('controller');
            $idContext = -1;

            if ($controller === 'index') {
                $idContext = 0;
            } elseif ($controller === 'category') {
                $idContext = (int) Tools::getValue('id_category');
            }

            $this->context->smarty->assign('ts_tag_strip',
                $idContext >= 0 ? $this->tagStripFor($idContext) : []);
        } catch (\Throwable $e) {
            /* silence: see the docblock */
        }
    }

    /**
     * @return array<int, array{id: int, name: string, url: string, products: int, current: bool}>
     */
    public function tagStripFor(int $idContext, int $currentTag = 0): array
    {
        $idLang = (int) $this->context->language->id;
        $link = $this->context->link;
        $out = [];

        foreach ((new \Twiza\Solidarity\Infrastructure\Persistence\TagRepository())
                     ->stripFor($idContext, $idLang) as $row) {
            $idTag = (int) $row['id_category_tag'];
            $out[] = [
                'id' => $idTag,
                'name' => (string) $row['name'],
                'products' => (int) $row['products'],
                'current' => $idTag === $currentTag,
                'url' => $idContext === 0
                    ? $link->getCategoryLink($idTag, (string) $row['link_rewrite'], $idLang)
                    : $link->getModuleLink($this->name, 'tag',
                        ['id_tag' => $idTag, 'id_context' => $idContext], null, $idLang),
            ];
        }

        return $out;
    }

    /**
     * The commercial families, for any page that needs to offer a way out.
     *
     * Branch 202 — the §5 families — with the empty ones left out: offering a
     * customer a shelf with nothing on it is worse than offering nothing. The
     * search page uses it when a query matches nothing, and it is the same
     * list the Marketplace page will show.
     *
     * Silent on failure, like the figures: a page must not fall over a list of
     * links.
     */
    /** La branche des familles commerciales (§11.1). Lue ici et par la bande. */
    const FAMILIES_ROOT = 202;

    protected function assignCommercialFamilies()
    {
        try {
            $idLang = (int) $this->context->language->id;

            /* La page d'entrée du §11.1 : la racine de la boutique. Le thème ne
               connaît aucun identifiant en dur — il lit ce drapeau. */
            $this->context->smarty->assign('ts_is_marketplace',
                (int) Tools::getValue('id_category') === (int) Configuration::get('PS_HOME_CATEGORY')
                && Tools::getValue('controller') === 'category');

            $this->context->smarty->assign('ts_universes',
                $this->branchChildren(194, $idLang));
            $this->context->smarty->assign('ts_families', $this->branchChildren(202, $idLang));
            $this->context->smarty->assign('ts_shelf_strip', $this->shelfStrip($idLang));

            /* « Familles commerciales » groups the families for the catalogue;
               it is not a place a visitor goes, and its name means nothing to
               one. The theme's breadcrumb drops any crumb listed here and puts
               « Marketplace » in its stead. Handed over as URLs, so the theme
               compares links and names no category id. */
            $this->context->smarty->assign('ts_internal_crumbs', [
                $this->context->link->getCategoryLink(self::FAMILIES_ROOT, null, $idLang),
            ]);
        } catch (\Throwable $e) {
            /* silence: a list of links is not worth a 500 */
        }
    }

    /**
     * The shelves of a commercial family, for the strip under the hero.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  IT KEEPS THE EMPTY ONES, AND `branchChildren()` DOES NOT.          │
     * │                                                                    │
     * │  That method excludes a branch with no products on purpose: a CARD  │
     * │  leading nowhere is worse than no card, and TWIZA Design and TWIZA   │
     * │  Gift exist with nothing in them. Its two callers depend on that, so │
     * │  it is left alone.                                                  │
     * │                                                                    │
     * │  This strip is the opposite case. « Poufs » and « Tentures murales » │
     * │  were created EMPTY on the owner's decision of 2026-10-02, precisely │
     * │  so the family's shape is visible before it is filled. Hiding them   │
     * │  here would undo that decision in a SELECT.                         │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * WHERE IT APPEARS, AND NOWHERE ELSE. On a commercial family (a child of
     * 202) it lists that family's shelves. On a shelf it lists its SIBLINGS,
     * with itself marked — which is what the mockup draws: you are inside
     * « Tapis » and the other six are still one click away. Anywhere else it
     * returns an empty array and the theme renders nothing; a strip on every
     * category in the shop is not what was asked for.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function shelfStrip(int $idLang): array
    {
        if (Tools::getValue('controller') !== 'category') {
            return [];
        }

        $current = (int) Tools::getValue('id_category');

        if ($current < 1) {
            return [];
        }

        $db = \Db::getInstance();

        $parent = (int) $db->getValue(
            'SELECT `id_parent` FROM `' . _DB_PREFIX_ . 'category`
              WHERE `id_category` = ' . $current);

        /* On a family: its own shelves. On a shelf: the family's shelves.
           Anything else: nothing. FAMILIES_ROOT is 202, the branch this module
           already reads for `ts_families` two lines above. */
        if ($parent === self::FAMILIES_ROOT) {
            $branch = $current;
            $active = 0;
        } elseif ((int) $db->getValue(
            'SELECT `id_parent` FROM `' . _DB_PREFIX_ . 'category`
              WHERE `id_category` = ' . $parent) === self::FAMILIES_ROOT) {
            $branch = $parent;
            $active = $current;
        } else {
            return [];
        }

        /* LEFT JOIN, so a shelf with nothing on it still has a tile. */
        $rows = $db->executeS(
            'SELECT c.`id_category`, cl.`name`, cl.`link_rewrite`,
                    COUNT(DISTINCT p.`id_product`) AS total
               FROM `' . _DB_PREFIX_ . 'category` c
               JOIN `' . _DB_PREFIX_ . 'category_lang` cl
                    ON cl.`id_category` = c.`id_category` AND cl.`id_lang` = ' . $idLang . '
               LEFT JOIN `' . _DB_PREFIX_ . 'category_product` cp
                    ON cp.`id_category` = c.`id_category`
               LEFT JOIN `' . _DB_PREFIX_ . 'product` p
                    ON p.`id_product` = cp.`id_product` AND p.`active` = 1
              WHERE c.`id_parent` = ' . (int) $branch . ' AND c.`active` = 1
              GROUP BY c.`id_category`, cl.`name`, cl.`link_rewrite`
              ORDER BY total DESC, cl.`name` ASC');

        $out = [];

        foreach ((array) $rows as $row) {
            $out[] = [
                'id' => (int) $row['id_category'],
                'name' => (string) $row['name'],
                /* The icon is keyed on this, not on the translated name: the
                   Arabic site must draw the same pictures as the French one. */
                'slug' => (string) $row['link_rewrite'],
                'count' => (int) $row['total'],
                'active' => (int) $row['id_category'] === $active,
                'url' => $this->context->link->getCategoryLink(
                    (int) $row['id_category'], (string) $row['link_rewrite'], $idLang),
            ];
        }

        return $out;
    }
    /**
     * The non-empty, active children of a branch, with their counts and links.
     *
     * Used for both §11.1 blocks: the commercial families (202) and « Nos
     * Univers » (194). EMPTY ONES ARE LEFT OUT — TWIZA Design and TWIZA Gift
     * exist on purpose with nothing in them yet, and a card leading to an
     * empty shelf is worse than no card.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function branchChildren(int $idParent, int $idLang): array
    {
        $rows = \Db::getInstance()->executeS(
            'SELECT c.`id_category`, cl.`name`, cl.`link_rewrite`,
                    COUNT(DISTINCT cp.`id_product`) AS total
               FROM `' . _DB_PREFIX_ . 'category` c
               JOIN `' . _DB_PREFIX_ . 'category_lang` cl
                    ON cl.`id_category` = c.`id_category` AND cl.`id_lang` = ' . (int) $idLang . '
               JOIN `' . _DB_PREFIX_ . 'category_product` cp ON cp.`id_category` = c.`id_category`
               JOIN `' . _DB_PREFIX_ . 'product` p
                    ON p.`id_product` = cp.`id_product` AND p.`active` = 1
              WHERE c.`id_parent` = ' . (int) $idParent . ' AND c.`active` = 1
              GROUP BY c.`id_category`
              ORDER BY total DESC');

        $out = [];

        foreach ((array) $rows as $row) {
            $out[] = [
                'id' => (int) $row['id_category'],
                'name' => (string) $row['name'],
                'count' => (int) $row['total'],
                'url' => $this->context->link->getCategoryLink(
                    (int) $row['id_category'], (string) $row['link_rewrite'], $idLang),
            ];
        }

        return $out;
    }

    /**
     * A category's own badges, for the category header.
     *
     * Assigned from `displayHeader` because that is the one hook this module
     * already holds that runs before the content templates do, and a category
     * page has no hook of its own that carries the category. Registering a
     * new hook for one variable would mean a template nobody can move and a
     * position an administrator can drag away.
     *
     * IT SAYS SOMETHING ABOUT THE CATEGORY, AND STOPS THERE. Nothing reads
     * this down onto the products inside it: « منتجات موسمية » on a shelf is
     * a statement about the shelf, and repeated on a jar it becomes a
     * statement about the jar that nobody checked.
     */
    protected function assignCategoryBadges()
    {
        try {
            if (!($this->context->controller instanceof CategoryController)) {
                return;
            }

            $idCategory = (int) Tools::getValue('id_category');

            if ($idCategory < 1) {
                return;
            }

            $badges = (new \Twiza\Solidarity\Application\Badge\BadgeDisplayService())->forEntity(
                \Twiza\Solidarity\Domain\Badge\BadgeEntityType::CATEGORY,
                $idCategory,
                (int) $this->context->language->id
            );

            if ($badges === []) {
                return;
            }

            $this->context->smarty->assign('ts_category_badges', $badges);
        } catch (\Throwable $e) {
            /* A category page must render. */
        }
    }

    /**
     * The cooperatives block on the homepage.
     *
     * Ordered by how much each one actually offers, and cut to six. Ordering
     * rather than filtering: a cooperative with nothing published is still
     * worth showing, but a card reading "0 products" invites a click onto an
     * empty shelf, so it goes last rather than nowhere.
     */
    public function hookDisplayCooperativesHome($params)
    {
        $directory = new \Twiza\Solidarity\Application\Directory\CooperativeDirectoryService();

        $cooperatives = $directory->prepareCooperatives(
            $directory->all((int) $this->context->language->id));

        usort($cooperatives, static function ($a, $b) {
            return (int) $b['products_count'] <=> (int) $a['products_count'];
        });

        $this->context->smarty->assign([
            'cooperatives' => array_slice($cooperatives, 0, 6),
            'fallback_cooperatives' => isset($params['fallback']) ? $params['fallback'] : [],
            'fallback_img' => isset($params['fallback_img']) ? $params['fallback_img'] : '',
            'pin' => isset($params['pin']) ? $params['pin'] : '',
            'hide_territoire' => true,
        ]);

        return $this->display(__FILE__, 'views/templates/hook/home_cooperatives.tpl');
    }

    /**
     * One query for a whole page of badges, before anything asks for one.
     *
     * `actionPresentProductListing` fires once per product, so reading badges
     * there would be twelve queries on a category page. This hook fires with
     * the whole result set BEFORE any of them, so the twelve that follow are
     * answered from memory.
     *
     * Priming is an optimisation and never a requirement. A surface that does
     * not reach this hook still shows exactly the same badges, one query at a
     * time — nothing READS differently because of it.
     */
    public function hookActionProductSearchProviderRunQueryAfter($params)
    {
        try {
            $result = $params['result'] ?? null;

            if (!is_object($result) || !method_exists($result, 'getProducts')) {
                return;
            }

            $ids = [];

            foreach ((array) $result->getProducts() as $product) {
                $id = 0;

                if (is_array($product)) {
                    $id = (int) ($product['id_product'] ?? $product['id'] ?? 0);
                } elseif (is_object($product)) {
                    $id = (int) ($product->id_product ?? $product->id ?? 0);
                }

                if ($id > 0) {
                    $ids[$id] = $id;
                }
            }

            if ($ids === []) {
                return;
            }

            (new \Twiza\Solidarity\Application\Badge\BadgeDisplayService())->prime(
                \Twiza\Solidarity\Domain\Badge\BadgeEntityType::PRODUCT,
                $ids,
                (int) $this->context->language->id
            );
        } catch (\Throwable $e) {
            /* A listing must render. The badges will simply be read one at a
               time, which is slower and identical. */
        }
    }

    /**
     * A product saved on the Symfony product page — the one this shop uses
     * (`product_page_v2` is on). Its main tags inherited from a rayon follow
     * it (ADR-323).
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  WHY THIS HOOK. FormHandler::handleFormUpdate() fires it AFTER     │
     * │  `dataHandler->update()` has run every command of the form —       │
     * │  SetAssociatedProductCategoriesCommand among them — so the         │
     * │  categories it reads are the ones just saved. `actionProductUpdate`│
     * │  fires from Product::update(), which on the legacy path runs       │
     * │  BEFORE the categories are written.                                │
     * └────────────────────────────────────────────────────────────────────┘
     */
    public function hookActionAfterUpdateProductFormHandler($params)
    {
        $this->reconcileProductTags((int) ($params['id'] ?? 0));
    }

    /**
     * A product saved by the legacy controller. AdminController fires
     * `action<Class>SaveAfter` once processSave() has returned, and
     * processUpdate() calls updateCategories() inside it.
     */
    public function hookActionAdminProductsControllerSaveAfter($params)
    {
        $product = $params['return'] ?? null;

        if (!is_object($product) && isset($params['controller']) && is_object($params['controller'])) {
            $product = $params['controller']->object ?? null;
        }

        $this->reconcileProductTags(is_object($product) ? (int) ($product->id ?? 0) : 0);
    }

    /**
     * NOTHING A TAG DOES MAY BREAK SAVING A PRODUCT. Every error stops here
     * and is logged; the product is saved whatever happens to its tags, and
     * the CLI (`cli/tag-inheritance.php`) puts any product right later.
     */
    private function reconcileProductTags(int $idProduct): void
    {
        if ($idProduct < 1) {
            return;
        }

        try {
            if (\Twiza\Solidarity\Application\Tag\TagInheritanceService::isRunning()) {
                return;
            }

            (new \Twiza\Solidarity\Application\Tag\TagInheritanceService())->reconcileProduct($idProduct);
        } catch (\Throwable $e) {
            try {
                $this->getLogger()->error('tag inheritance on the save of product ' . $idProduct
                    . ' failed: ' . $e->getMessage());
            } catch (\Throwable $ignored) {
                /* Not even the log may stop the save. */
            }
        }
    }

    public function hookActionPresentProductListing($params)
    {
        $this->addCooperativeToPresentedProduct($params);
        $this->addBadgesToPresentedProduct($params);
    }

    public function hookActionPresentProduct($params)
    {
        $this->addCooperativeToPresentedProduct($params);
        $this->addBadgesToPresentedProduct($params);
    }

    /**
     * The badges assigned TO THIS PRODUCT, and to nothing else.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  NOT THE CATEGORY'S, AND NOT THE COOPERATIVE'S.                    │
     * │                                                                    │
     * │  The line directly above this one attaches a LIST of cooperatives  │
     * │  to the product, because a product here can have more than one.    │
     * │  That is exactly why a cooperative's badge cannot ride along: one  │
     * │  « تعاونية موثَّقة » beside a price would have to pick one of them   │
     * │  and would be wrong either way — and even with a single supplier   │
     * │  it says « this product is verified », which is a different claim  │
     * │  and one nobody made. TWIZA is the seller; the cooperative is a    │
     * │  supplier shown by name.                                           │
     * │                                                                    │
     * │  A cooperative's badges render where the COOPERATIVE is.           │
     * └────────────────────────────────────────────────────────────────────┘
     */
    protected function addBadgesToPresentedProduct(&$params)
    {
        if (empty($params['presentedProduct'])) {
            return;
        }

        $idProduct = (int) ($params['presentedProduct']['id_product']
            ?? $params['presentedProduct']['id'] ?? 0);

        if ($idProduct < 1) {
            return;
        }

        try {
            $badges = (new \Twiza\Solidarity\Application\Badge\BadgeDisplayService())->forEntity(
                \Twiza\Solidarity\Domain\Badge\BadgeEntityType::PRODUCT,
                $idProduct,
                (int) $this->context->language->id
            );
        } catch (\Throwable $e) {
            return;
        }

        if ($badges === []) {
            return;
        }

        /* DEUX listes, et la différence est le sujet de T10 : la fiche montre
           tout, la carte au plus CARD_MAX. Le découpage est fait ici, en PHP,
           parce que les quatre surfaces incluent le même partial — une limite
           écrite dans un gabarit est une limite que les trois autres n'ont pas. */
        $params['presentedProduct']['ts_badges'] = $badges;
        $params['presentedProduct']['ts_badges_card'] =
            (new \Twiza\Solidarity\Application\Badge\BadgeDisplayService())->forCard($badges);
    }

    /**
     * Name the cooperative that supplies a product, wherever it is presented.
     *
     * Reads offers, so a product shows the cooperative that actually publishes
     * it. This is presentation only: it names a supplier, it does not choose
     * one — choosing is the allocator's job and happens nowhere near a
     * template.
     */
    protected function addCooperativeToPresentedProduct(&$params)
    {
        if (empty($params['presentedProduct'])) {
            return;
        }

        $idProduct = 0;

        if (isset($params['presentedProduct']['id_product'])) {
            $idProduct = (int) $params['presentedProduct']['id_product'];
        } elseif (isset($params['presentedProduct']['id'])) {
            $idProduct = (int) $params['presentedProduct']['id'];
        }

        if (!$idProduct) {
            return;
        }

        $directory = new \Twiza\Solidarity\Application\Directory\CooperativeDirectoryService();
        $rows = $directory->suppliersOf($idProduct, (int) $this->context->language->id);

        if (!$rows) {
            return;
        }

        $cooperatives = [];

        foreach ($rows as $row) {
            $cooperatives[] = [
                'id_cooperative' => (int) $row['id_cooperative'],
                'name' => $row['name'],
                'url' => $directory->getCooperativeUrl($row),
            ];
        }

        /* The full list for templates that show every supplier, plus a single
           entry for card badges that expect one. */
        $params['presentedProduct']['cooperatives'] = $cooperatives;
        $params['presentedProduct']['cooperative'] = $cooperatives[0];
    }
    public function hookDisplayCustomerAccount($params)
    {
        try {
            $context = (new CooperativeContextService())->resolve();

            if (!$context->isGranted()) {
                return '';
            }

            $this->context->smarty->assign([
                'ts_space_url' => $this->context->link->getModuleLink(
                    'twizasolidarity', 'cooperativespace', [], true),
            ]);

            return $this->display(__FILE__, 'views/templates/hook/customer_account.tpl');
        } catch (\Throwable $e) {
            try {
                (new Logger())->error('displayCustomerAccount failed', [
                    'message' => substr($e->getMessage(), 0, 200),
                ]);
            } catch (\Throwable $ignored) {
                /* Even the logging is allowed to fail. */
            }

            return '';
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
