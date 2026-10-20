<?php
/**
 * TWIZA Allocation — the fair allocator.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  WHICH PARTNERS COULD HAVE SERVED A REAL ORDER, AND — ONLY WHEN THE    │
 * │  OWNER OPENS THE GATE — WHICH ONE GETS IT.                             │
 * │                                                                        │
 * │  It observes every order line (who could have supplied it, and why    │
 * │  each other partner could not), replays the frozen solidarity policy   │
 * │  in the shadow, simulates, and holds the operational allocator that    │
 * │  stays OFF until the owner decides otherwise.                          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * It left twizasolidarity in October 2026 (ADR-343) with its four tables
 * (names and rows kept), its five settings (values kept) and its scripts.
 * It reads none of the partner core's tables: it asks, through
 * actionTwizaAllocationInputs, and the core asks it back through
 * actionTwizaAllocationEvidence.
 *
 * NOTHING HERE SENDS ANYTHING, AND NOTHING HERE CHANGES AN ORDER.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/config/autoload.php';

use Twiza\Allocation\Application\Allocation\AllocationOpportunityObserver;
use Twiza\Allocation\Application\Allocation\AllocationOutcomeObserver;
use Twiza\Allocation\Application\Allocation\Inputs;
use Twiza\Allocation\Domain\Allocation\ObservationMode;
use Twiza\Allocation\Domain\Allocation\OperationalAllocationGate;
use Twiza\Allocation\Infrastructure\Persistence\AllocationEvidenceRepository;
use Twiza\Allocation\Infrastructure\Persistence\PolicyRepository;

class TwizaAllocation extends Module
{
    public const MODULE_VERSION = '1.3.0';

    public const TAB_CLASS = 'AdminTwizaAllocation';

    /** 1.2.0 (ADR-344 step 3) — TWIZA's own factors, and their values per partner. */
    public const FACTORS_TAB_CLASS = 'AdminTwizaAllocationFactors';

    /** 1.3.0 (ADR-344 step 4) — the policy editor. */
    public const POLICIES_TAB_CLASS = 'AdminTwizaAllocationPolicies';

    /** Its screen stands with the other TWIZA settings. */
    public const PARENT_TABS = ['AdminTsParentSetup', 'AdminTwizaSolidarity'];

    public const TABLES = ['ts_allocation_opportunity', 'ts_allocation_candidate',
        'ts_allocation_shadow', 'ts_allocation_decision',
        /* 1.1.0 (ADR-344) — policies built in the back office, and TWIZA's factors. */
        'ts_allocation_policy', 'ts_allocation_policy_lang', 'ts_allocation_policy_version',
        'ts_allocation_policy_scope', 'ts_allocation_policy_activation',
        'ts_allocation_factor', 'ts_allocation_factor_lang', 'ts_allocation_factor_value',
        /* 1.2.0 — every change to a factor value. */
        'ts_allocation_factor_value_log'];

    public const HOOKS = [
        /* Every order is observed — BEFORE twizasolidarity reserves its
           stock on the same hook (see orderHooks()). */
        'actionValidateOrder',
        /* What became of a demand already observed. */
        'actionOrderStatusPostUpdate',
        /* The partner core asks for the observation log and the checks. */
        'actionTwizaAllocationEvidence',
    ];

    public function __construct()
    {
        $this->name = 'twizaallocation';
        $this->tab = 'administration';
        $this->version = self::MODULE_VERSION;
        $this->author = 'TWIZA';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->dependencies = ['twizasolidarity', 'twizauniverse'];

        parent::__construct();

        $this->displayName = $this->trans('TWIZA Allocation', [], 'Modules.Twizaallocation.Admin');
        $this->description = $this->trans(
            'The fair allocator: which partners could have served each real order, the frozen solidarity policy replayed in the shadow, and the operational allocator, off until the owner opens it.',
            [],
            'Modules.Twizaallocation.Admin'
        );
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => '8.99.99'];
        $this->confirmUninstall = $this->trans(
            'Uninstalling removes the screen and the hooks only: orders are no longer observed. Every observation, recommendation and decision is kept. Continue?',
            [],
            'Modules.Twizaallocation.Admin'
        );
    }

    /* ═══════════════════════════ lifecycle ═══════════════════════════ */

    public function install()
    {
        return parent::install()
            && $this->installTables()
            && $this->seedDefaultPolicy()
            && $this->installConfiguration()
            && $this->installInputsHook()
            && $this->registerHook(self::HOOKS)
            && $this->orderHooks()
            && $this->installTab()
            && $this->installFactorsTab()
            && $this->installPoliciesTab();
    }

    /** The tables are evidence: an uninstall never drops them. */
    public function uninstall()
    {
        foreach ([self::TAB_CLASS, self::FACTORS_TAB_CLASS, self::POLICIES_TAB_CLASS] as $class) {
            $idTab = (int) Tab::getIdFromClassName($class);

            if ($idTab > 0) {
                (new Tab($idTab))->delete();
            }
        }

        return parent::uninstall();
    }

    /** `IF NOT EXISTS`: an installation that already holds the tables keeps them, rows and all. */
    public function installTables(): bool
    {
        $sql = (string) @file_get_contents(__DIR__ . '/sql/install.sql');
        $sql = (string) preg_replace('~/\*.*?\*/~s', '', $sql);
        $sql = str_replace(['PREFIX_', 'ENGINE_TYPE'], [_DB_PREFIX_, _MYSQL_ENGINE_], $sql);

        foreach (preg_split('/;\s*[\r\n]+/', $sql) as $statement) {
            if (trim($statement) === '') {
                continue;
            }

            if (!Db::getInstance()->execute($statement)) {
                $this->_errors[] = 'An allocation table could not be created: ' . Db::getInstance()->getMsgError();

                return false;
            }
        }

        return true;
    }

    /**
     * ADR-344 — SOLIDARITY_V1 as version 1 of the default policy, published
     * and active, because it is the policy in force. Idempotent.
     */
    public function seedDefaultPolicy(): bool
    {
        try {
            (new PolicyRepository())->seedDefault();
        } catch (\Throwable $e) {
            $this->_errors[] = 'The default allocation policy could not be recorded: ' . $e->getMessage();

            return false;
        }

        return true;
    }

    /**
     * Every lock closed, and only where nothing is set: an installation that
     * already observes keeps observing, and nothing here ever opens the
     * operational gate.
     */
    private function installConfiguration(): bool
    {
        $defaults = [
            AllocationOpportunityObserver::CFG_MODE => ObservationMode::OFF,
            AllocationOpportunityObserver::CFG_SHADOW => '0',
        ] + OperationalAllocationGate::safeDefaults();

        foreach ($defaults as $key => $value) {
            if (Configuration::get($key) === false) {
                Configuration::updateValue($key, $value);
            }
        }

        return true;
    }

    /** The hook the partner core answers with an AllocationInputs. */
    public function installInputsHook(): bool
    {
        if ((int) Hook::getIdByName(Inputs::HOOK) > 0) {
            return true;
        }

        $hook = new Hook();
        $hook->name = Inputs::HOOK;
        $hook->title = 'TWIZA Allocation: inputs';
        $hook->description = 'Return a Twiza\\Allocation\\Domain\\Allocation\\Port\\AllocationInputs: the partners, offers, stock and assignments the allocator may not read.';

        return (bool) $hook->add();
    }

    /**
     * BEFORE twizasolidarity on actionValidateOrder.
     *
     * The observer measures each candidate's sellable stock; twizasolidarity,
     * on the same hook, then confirms the reservation and plans the
     * fulfilment, which writes stock movements. Observing after it would
     * record a stock the customer's own order had already taken. Inside one
     * module the order was a line of code; across two it is this position.
     */
    public function orderHooks(): bool
    {
        $idHook = (int) Hook::getIdByName('actionValidateOrder');
        $core = Module::getInstanceByName('twizasolidarity');

        if ($idHook < 1 || !$core || !$core->id) {
            return true;
        }

        $corePosition = (int) Db::getInstance()->getValue('SELECT `position` FROM `' . _DB_PREFIX_ . 'hook_module`
             WHERE `id_hook` = ' . $idHook . ' AND `id_module` = ' . (int) $core->id
            . ' AND `id_shop` = ' . (int) $this->context->shop->id);
        $mine = (int) Db::getInstance()->getValue('SELECT `position` FROM `' . _DB_PREFIX_ . 'hook_module`
             WHERE `id_hook` = ' . $idHook . ' AND `id_module` = ' . (int) $this->id
            . ' AND `id_shop` = ' . (int) $this->context->shop->id);

        if ($corePosition < 1 || $mine < 1 || $mine < $corePosition) {
            return true;
        }

        return (bool) $this->updatePosition($idHook, false, $corePosition);
    }

    public function installTab(): bool
    {
        $idParent = 0;

        foreach (self::PARENT_TABS as $parent) {
            $idParent = (int) Tab::getIdFromClassName($parent);

            if ($idParent > 0) {
                break;
            }
        }

        $idTab = (int) Tab::getIdFromClassName(self::TAB_CLASS);
        $tab = new Tab($idTab > 0 ? $idTab : null);
        $tab->class_name = self::TAB_CLASS;
        $tab->module = $this->name;
        $tab->id_parent = $idParent;
        $tab->active = 1;
        $tab->icon = 'balance';
        $tab->name = [];

        $names = ['fr' => 'Répartiteur équitable', 'ar' => 'الموزّع العادل', 'en' => 'Fair allocator'];

        foreach (Language::getLanguages(false) as $language) {
            $iso = strtolower((string) $language['iso_code']);
            $tab->name[(int) $language['id_lang']] = $names[$iso] ?? $names['en'];
        }

        if (!($idTab > 0 ? $tab->update() : $tab->add())) {
            return false;
        }

        $this->inheritAccess('AdminTwizaSolidarity', self::TAB_CLASS);

        return true;
    }

    /** « Facteurs de répartition », beside « Répartiteur équitable », with the same rights. */
    public function installFactorsTab(): bool
    {
        return $this->installSubTab(self::FACTORS_TAB_CLASS, 'tune',
            ['fr' => 'Facteurs de répartition', 'ar' => 'عوامل التوزيع', 'en' => 'Allocation factors']);
    }

    /** « Politiques de répartition », the policy editor, beside the other two. */
    public function installPoliciesTab(): bool
    {
        return $this->installSubTab(self::POLICIES_TAB_CLASS, 'shuffle',
            ['fr' => 'Politiques de répartition', 'ar' => 'سياسات التوزيع', 'en' => 'Allocation policies']);
    }

    /** @param array<string, string> $names by language iso */
    private function installSubTab(string $class, string $icon, array $names): bool
    {
        $idParent = (int) (new Tab((int) Tab::getIdFromClassName(self::TAB_CLASS)))->id_parent;

        if ($idParent < 1) {
            foreach (self::PARENT_TABS as $parent) {
                $idParent = (int) Tab::getIdFromClassName($parent);

                if ($idParent > 0) {
                    break;
                }
            }
        }

        $idTab = (int) Tab::getIdFromClassName($class);
        $tab = new Tab($idTab > 0 ? $idTab : null);
        $tab->class_name = $class;
        $tab->module = $this->name;
        $tab->id_parent = $idParent;
        $tab->active = 1;
        $tab->icon = $icon;
        $tab->name = [];

        foreach (Language::getLanguages(false) as $language) {
            $iso = strtolower((string) $language['iso_code']);
            $tab->name[(int) $language['id_lang']] = $names[$iso] ?? $names['en'];
        }

        if (!($idTab > 0 ? $tab->update() : $tab->add())) {
            return false;
        }

        $this->inheritAccess('AdminTwizaSolidarity', $class);

        return true;
    }

    /** Whoever could see the panel on the TWIZA screen can see it here. */
    private function inheritAccess(string $fromClass, string $toClass): void
    {
        $db = Db::getInstance();

        foreach (['CREATE', 'READ', 'UPDATE', 'DELETE'] as $right) {
            $from = (int) $db->getValue('SELECT `id_authorization_role` FROM `' . _DB_PREFIX_ . 'authorization_role`
                 WHERE `slug` = \'' . pSQL('ROLE_MOD_TAB_' . strtoupper($fromClass) . '_' . $right) . '\'');
            $to = (int) $db->getValue('SELECT `id_authorization_role` FROM `' . _DB_PREFIX_ . 'authorization_role`
                 WHERE `slug` = \'' . pSQL('ROLE_MOD_TAB_' . strtoupper($toClass) . '_' . $right) . '\'');

            if ($from < 1 || $to < 1) {
                continue;
            }

            $db->execute('INSERT IGNORE INTO `' . _DB_PREFIX_ . 'access` (`id_profile`, `id_authorization_role`)
                SELECT `id_profile`, ' . $to . ' FROM `' . _DB_PREFIX_ . 'access`
                 WHERE `id_authorization_role` = ' . $from);
        }
    }

    public function getContent()
    {
        Tools::redirectAdmin($this->context->link->getAdminLink(self::TAB_CLASS));

        return '';
    }

    public function t(string $id, array $parameters = []): string
    {
        return $this->trans($id, $parameters, 'Modules.Twizaallocation.Admin');
    }

    /* ═══════════════════════════ hooks ═══════════════════════════ */

    /**
     * P17-B — observe every order, first and separately.
     *
     * Its own try/catch, because an observation failure must never reach the
     * reservation and fulfilment that twizasolidarity runs next on this hook:
     * a research record is not worth one broken order (ADR-228).
     *
     * @param array<string, mixed> $params
     */
    public function hookActionValidateOrder($params)
    {
        try {
            $observedOrder = $params['order'] ?? null;

            if (is_object($observedOrder) && (int) $observedOrder->id > 0) {
                (new AllocationOpportunityObserver())->observeOrder((int) $observedOrder->id);
            }
        } catch (\Throwable $observationError) {
            /* Swallowed HERE and logged INSIDE the observer. Rethrowing would
               make the module the reason a paid order failed. */
        }
    }

    /** @param array<string, mixed> $params */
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
     * The partner core asks for the observation log and the allocator's checks.
     *
     * @return \Twiza\Solidarity\Extension\AllocationEvidence[]
     */
    public function hookActionTwizaAllocationEvidence($params)
    {
        if (!interface_exists('\\Twiza\\Solidarity\\Extension\\AllocationEvidence')) {
            return [];
        }

        return [new AllocationEvidenceRepository()];
    }
}
