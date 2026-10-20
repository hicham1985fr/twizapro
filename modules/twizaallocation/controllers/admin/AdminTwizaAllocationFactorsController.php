<?php
/**
 * TWIZA Allocation — « Facteurs de répartition »: TWIZA's own factors (ADR-344 step 3).
 *
 * What the system cannot know and TWIZA can — a priority, a season's special
 * support, « women's cooperative » — named here, given a value per partner,
 * and then usable by any policy as `factor:<code>`.
 *
 * Every write is POST, permission-checked, logged (each value change in
 * ts_allocation_factor_value_log, each factor change in PrestaShop's log) and
 * answered by a redirect, so a reload never repeats it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Allocation\Application\Allocation\ActivePolicySource;
use Twiza\Allocation\Application\Allocation\Inputs;
use Twiza\Allocation\Application\Allocation\OwnerRule;
use Twiza\Allocation\Domain\Policy\Builder\FactorRules;
use Twiza\Allocation\Infrastructure\Persistence\FactorRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTwizaAllocationFactorsController extends ModuleAdminController
{
    /** The confirmations a redirect may carry, by key: nothing else is ever printed from the URL. */
    private const DONE = [
        'created' => 'Factor created. Now give each partner its value.',
        'saved' => 'Factor saved.',
        'values' => 'Values saved.',
    ];

    /** What FactorRules' keys mean, in words. */
    private const ERRORS = [
        'code_invalid' => 'The code is invalid: 2 to 63 lower-case letters, digits and underscores, starting with a letter.',
        'code_taken' => 'This code is already used by another factor.',
        'type_invalid' => 'Choose a type: a number or yes/no.',
        'name_required' => 'A name is required for the store default language.',
        'bounds_for_number_only' => 'Bounds only apply to a number.',
        'min_not_a_number' => 'The minimum must be a number.',
        'max_not_a_number' => 'The maximum must be a number.',
        'min_above_max' => 'The minimum is above the maximum.',
        'default_not_a_number' => 'The default value must be a number.',
        'default_not_yes_no' => 'The default value must be yes or no.',
        'default_below_min' => 'The default value is below the minimum.',
        'default_above_max' => 'The default value is above the maximum.',
    ];

    /** @var FactorRepository */
    private $factors;

    public function __construct()
    {
        $this->bootstrap = true;
        /* The LITERAL: parent::__construct() runs before the module autoloader. */
        $this->table = 'ts_allocation_factor';
        $this->lang = false;
        parent::__construct();

        $this->factors = new FactorRepository();
    }

    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);
        $this->addCSS(_MODULE_DIR_ . 'twizaallocation/views/css/admin.css');
    }

    /** @param array<string, mixed> $params */
    private function url(array $params = []): string
    {
        return self::$currentIndex . '&token=' . $this->token . ($params === [] ? '' : '&' . http_build_query($params));
    }

    /* ═══════════════════════════ actions ═══════════════════════════ */

    public function postProcess()
    {
        $action = Tools::isSubmit('submitTsFactor') ? 'factor' : (Tools::isSubmit('submitTsFactorValues') ? 'values' : '');

        if ($action === '') {
            return parent::postProcess();
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->errors[] = $this->module->t('This action requires a POST request.');

            return parent::postProcess();
        }

        $id = (int) Tools::getValue('id_ts_allocation_factor');

        if (!$this->access($id > 0 ? 'edit' : 'add')) {
            $this->errors[] = $this->module->t('You do not have permission to edit this.');

            return parent::postProcess();
        }

        $factor = $id > 0 ? $this->factors->get($id) : null;

        if ($id > 0 && $factor === null) {
            $this->errors[] = $this->module->t('This factor does not exist.');

            return parent::postProcess();
        }

        /* A factor a policy in force reads changes that policy's decisions
           without a new activation: the owner's to change (owner, 2026-10-20). */
        if ($factor !== null && $this->inForce((string) $factor['code']) && !OwnerRule::isOwner($this->context->employee)) {
            $this->errors[] = $this->module->t('A policy in force reads this factor: only an owner — a SuperAdmin account — can change it or its values.');
            PrestaShopLogger::addLog('twizaallocation: factor ' . $factor['code'] . ' change refused, read by a policy in force and not an owner',
                2, null, 'TsAllocationFactor', $id, true, (int) $this->context->employee->id);

            return parent::postProcess();
        }

        if ($action === 'factor') {
            $this->processFactor($id, $factor);
        } else {
            $this->processValues($factor);
        }

        return parent::postProcess();
    }

    private function inForce(string $code): bool
    {
        return in_array($code, (new ActivePolicySource())->factorCodesInForce(), true);
    }

    /** @param array<string, mixed>|null $factor */
    private function processFactor(int $id, ?array $factor): void
    {
        $type = $factor === null ? (string) Tools::getValue('value_type') : (string) $factor['value_type'];
        $code = $factor === null ? trim((string) Tools::getValue('code')) : (string) $factor['code'];
        $opt = static function (string $k) use ($type): ?string {
            return FactorRules::normalise($type, (string) Tools::getValue($k, ''));
        };
        $default = $opt('default_value');
        $min = $type === FactorRules::TYPE_NUMBER ? $opt('min_value') : null;
        $max = $type === FactorRules::TYPE_NUMBER ? $opt('max_value') : null;
        $defaultLang = (int) Configuration::get('PS_LANG_DEFAULT');
        $names = [];
        $descriptions = [];

        foreach (Language::getLanguages(false) as $l) {
            $idLang = (int) $l['id_lang'];
            $names[$idLang] = mb_substr(trim((string) Tools::getValue('name_' . $idLang, '')), 0, 128);
            $descriptions[$idLang] = mb_substr(trim((string) Tools::getValue('description_' . $idLang, '')), 0, 2000);
        }

        foreach ($names as $idLang => $name) {
            if ($name === '') {
                $names[$idLang] = $names[$defaultLang] ?? '';
            }
        }

        $errors = FactorRules::errors($code, $type, $default, $min, $max, $names[$defaultLang] ?? '');

        if ($factor === null && FactorRules::codeIsValid($code) && $this->factors->codeExists($code)) {
            $errors[] = 'code_taken';
        }

        if ($errors !== []) {
            foreach ($errors as $e) {
                $this->errors[] = $this->module->t(self::ERRORS[$e] ?? $e);
            }

            return;
        }

        $employee = (int) $this->context->employee->id;

        if ($factor === null) {
            $id = $this->factors->create($code, $type, $default, $min, $max, $names, $descriptions, $employee);
            $done = 'created';
        } else {
            $this->factors->update($id, $default, $min, $max, (bool) Tools::getValue('active'), $names, $descriptions);
            $done = 'saved';
        }

        PrestaShopLogger::addLog('twizaallocation: factor ' . $code . ' ' . $done, 1, null, 'TsAllocationFactor', $id, true, $employee);
        $this->redirect_after = $this->url(['id_ts_allocation_factor' => $id, 'tsdone' => $done]);
    }

    /** @param array<string, mixed>|null $factor */
    private function processValues(?array $factor): void
    {
        if ($factor === null) {
            $this->errors[] = $this->module->t('This factor does not exist.');

            return;
        }

        $raw = (array) Tools::getValue('value', []);
        $values = [];
        $bad = [];

        foreach ($raw as $idPartner => $text) {
            $value = FactorRules::normalise((string) $factor['value_type'], (string) $text);

            if ($value !== null && FactorRepository::accepts($factor, $value) !== null) {
                $bad[] = (int) $idPartner;
                continue;
            }

            $values[(int) $idPartner] = $value;
        }

        if ($bad !== []) {
            $inputs = Inputs::provider();
            $names = [];

            foreach ($inputs === null ? [] : $inputs->partners((int) $this->context->language->id) as $p) {
                $names[$p['id']] = $p['name'];
            }

            $this->errors[] = $this->module->t('Some values were refused (not a number, or outside the bounds), for: %partners%. Nothing was saved.',
                ['%partners%' => implode(', ', array_map(static function (int $id) use ($names): string {
                    return $names[$id] ?? ('#' . $id);
                }, $bad))]);

            return;
        }

        $changed = $this->factors->setValues((int) $factor['id_ts_allocation_factor'], $values, (int) $this->context->employee->id);
        PrestaShopLogger::addLog('twizaallocation: factor ' . $factor['code'] . ' values changed: ' . $changed, 1, null,
            'TsAllocationFactor', (int) $factor['id_ts_allocation_factor'], true, (int) $this->context->employee->id);
        $this->redirect_after = $this->url(['id_ts_allocation_factor' => (int) $factor['id_ts_allocation_factor'], 'tsdone' => 'values']);
    }

    /* ═══════════════════════════ views ═══════════════════════════ */

    public function initContent()
    {
        $idLang = (int) $this->context->language->id;
        $id = (int) Tools::getValue('id_ts_allocation_factor');
        $factor = $id > 0 ? $this->factors->get($id) : null;
        $done = (string) Tools::getValue('tsdone');

        if (isset(self::DONE[$done]) && $this->errors === []) {
            $this->confirmations[] = $this->module->t(self::DONE[$done]);
        }

        $view = $factor !== null ? 'factor' : (Tools::getValue('add') ? 'add' : 'list');
        $languages = [];

        foreach (Language::getLanguages(false) as $l) {
            $languages[] = ['id' => (int) $l['id_lang'], 'iso' => (string) $l['iso_code'], 'name' => (string) $l['name'],
                'rtl' => (int) $l['is_rtl'] === 1];
        }

        $assign = [
            'ts_view' => $view,
            'ts_form_action' => $this->url(),
            'ts_list_url' => $this->url(),
            'ts_add_url' => $this->url(['add' => 1]),
            'ts_languages' => $languages,
            'ts_default_lang' => (int) Configuration::get('PS_LANG_DEFAULT'),
            'ts_current_lang' => $idLang,
            'ts_factors' => $view === 'list' ? $this->listRows($idLang) : [],
            'ts_factor' => $factor,
            'ts_posted' => $view === 'add' || $factor !== null ? $this->posted() : [],
        ];

        if ($factor !== null) {
            $inputs = Inputs::provider();
            $values = $this->factors->values($id);
            $partners = [];

            foreach ($inputs === null ? [] : $inputs->partners($idLang) as $p) {
                $partners[] = $p + ['value' => $values[$p['id']] ?? null];
            }

            $assign += [
                'ts_partners_answered' => $inputs !== null,
                'ts_partners' => $partners,
                'ts_log' => $this->logRows($id, $partners),
                'ts_policy_name' => 'factor:' . $factor['code'],
                'ts_factor_in_force' => $this->inForce((string) $factor['code']),
                'ts_owner' => OwnerRule::isOwner($this->context->employee),
            ];
        }

        $this->context->smarty->assign($assign);
        $this->content .= $this->context->smarty->fetch(_PS_MODULE_DIR_ . 'twizaallocation/views/templates/admin/factors.tpl');

        parent::initContent();
    }

    /** @return array<int, array<string, mixed>> */
    private function listRows(int $idLang): array
    {
        $out = [];

        foreach ($this->factors->all($idLang) as $f) {
            $out[] = $f + ['edit_url' => $this->url(['id_ts_allocation_factor' => (int) $f['id_ts_allocation_factor']])];
        }

        return $out;
    }

    /** @return array<string, string> what a failed submit had typed, so nothing is lost */
    private function posted(): array
    {
        if (!Tools::isSubmit('submitTsFactor')) {
            return [];
        }

        $out = [];

        foreach (array_keys($_POST) as $k) {
            if (is_string($_POST[$k])) {
                $out[$k] = (string) $_POST[$k];
            }
        }

        return $out;
    }

    /**
     * @param array<int, array<string, mixed>> $partners
     *
     * @return array<int, array<string, mixed>>
     */
    private function logRows(int $idFactor, array $partners): array
    {
        $names = [];

        foreach ($partners as $p) {
            $names[$p['id']] = $p['name'];
        }

        $out = [];

        foreach ($this->factors->log($idFactor) as $row) {
            $employee = (int) $row['id_employee'] > 0 ? new Employee((int) $row['id_employee']) : null;
            $out[] = [
                'date' => (string) $row['date_add'],
                'partner' => $names[(int) $row['id_ts_cooperative']] ?? ('#' . (int) $row['id_ts_cooperative']),
                'old' => $row['old_value'],
                'new' => $row['new_value'],
                'employee' => $employee !== null && $employee->id ? trim($employee->firstname . ' ' . $employee->lastname) : '—',
            ];
        }

        return $out;
    }
}
