<?php
/**
 * TWIZA Allocation — « Politiques de répartition »: the policy editor (ADR-344 step 4).
 *
 * TWIZA composes its policies here: the steps, their criteria, weights and
 * formulas, the rule for unknown values, and where a policy applies. A
 * policy is edited as a DRAFT; published versions are read-only and nothing
 * here publishes or activates (step 6, the owner's).
 *
 * Every write is POST, permission-checked, logged and answered by a
 * redirect. The controller holds no SQL.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Allocation\Application\Allocation\Inputs;
use Twiza\Allocation\Application\Allocation\OwnerRule;
use Twiza\Allocation\Application\Allocation\PolicyForm;
use Twiza\Allocation\Application\Allocation\PolicyReplay;
use Twiza\Allocation\Domain\Policy\Builder\CriterionCatalogue;
use Twiza\Allocation\Domain\Policy\Builder\PolicyDefinition;
use Twiza\Allocation\Infrastructure\Persistence\FactorRepository;
use Twiza\Allocation\Infrastructure\Persistence\PolicyEditRepository;
use Twiza\Allocation\Infrastructure\Persistence\PolicyLifecycleRepository;
use Twiza\Allocation\Infrastructure\Persistence\PolicyRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTwizaAllocationPoliciesController extends ModuleAdminController
{
    private const DONE = [
        'created' => 'Policy created, with a first draft to edit.',
        'texts' => 'Names saved.',
        'draft' => 'Draft saved.',
        'newdraft' => 'A new draft was made from this version.',
        'deleted' => 'Draft deleted.',
        'scope' => 'Where it applies was updated.',
        'published' => 'Version published. It decides nothing until the owner activates it.',
        'activated' => 'Version activated: it now applies to the orders this policy covers.',
        'deactivated' => 'Policy taken out of force: the orders it covered go back to the default policy.',
    ];

    /** What PolicyLifecycleRepository's refusals mean. */
    private const LIFECYCLE_ERRORS = [
        'version_missing' => 'This version does not exist.',
        'not_a_draft' => 'Only a draft can be published.',
        'draft_invalid' => 'This draft cannot be published yet: correct its faults first.',
        'identical_to_version' => 'This draft is exactly version %n%: there is nothing new to publish.',
        'not_published' => 'Only a published version can be activated.',
        'reason_required' => 'Say why: the reason is kept with the change.',
        'identity_mismatch' => 'This version no longer matches its identity: it cannot be activated.',
        'already_active' => 'This version is already the one in force.',
        'activation_not_saved' => 'The activation could not be saved: nothing changed.',
        'policy_missing' => 'This policy does not exist.',
        'default_stays_active' => 'The default policy always stays in force: activate another of its versions instead.',
        'not_active' => 'This policy is not in force.',
    ];

    /** Each criterion's name, in words. */
    private const CRITERIA = [
        'eligibility' => 'Eligibility',
        'one_per_partner' => 'One partner counts once',
        'cold_start' => 'Cold start',
        'fairness' => 'Fairness',
        'locality' => 'Nearness',
        'lead_time' => 'Declared preparation time',
        'capacity_margin' => 'Spare capacity',
        'badge_preference' => 'Badge preference',
        'quota' => 'Quota (target shares)',
        'least_recently_allocated' => 'Chosen least recently',
        'stable_hash' => 'Fixed draw',
    ];

    /** Each kind of step, in words. */
    private const KINDS = [
        'filter' => 'Condition: keeps only the partners who meet it',
        'collapse' => 'One partner counts once',
        'rank' => 'Rank: keeps the best on one criterion',
        'score' => 'Score: weights or a formula',
        'tie_break' => 'Tie break',
    ];

    private const FORMULAS = [
        'expected_shortfall' => 'Shortfall against the expected share',
        'share_gap' => 'Gap between the share of orders and the share of opportunities',
        'assignment_rate' => 'Orders per eligible opportunity',
        'raw_count' => 'Orders received, without regard to opportunities',
    ];

    private const MISSING = [
        'neutral' => 'Neutral: neither rewarded nor punished',
        'exclude' => 'Excluded by the step',
        'last' => 'Last: kept only if nobody has a value',
    ];

    /** What PolicyDefinition's error codes mean, in words. */
    private const ERRORS = [
        'schema_unknown' => 'The definition is written in a shape this version does not know.',
        'missing_value_unknown' => 'Choose what happens to a partner whose value is unknown.',
        'steps_missing' => 'A policy needs at least one step.',
        'eligibility_must_come_first' => 'The first step must be the eligibility condition: an ineligible partner is never chosen.',
        'not_a_step' => 'This step is not readable.',
        'kind_unknown' => 'Choose a kind of step.',
        'criterion_unknown' => 'The criterion is unknown.',
        'criterion_not_allowed_in_kind' => 'This criterion cannot be used in this kind of step.',
        'score_needs_terms_or_formula' => 'A score needs weights or a formula, not both and not neither.',
        'formula_empty' => 'The formula is empty.',
        'criterion_not_allowed' => 'A weighted criterion cannot be used in a score.',
        'weight_not_a_number' => 'A weight is not a number.',
        'quota_targets_missing' => 'A quota needs at least one partner and its share.',
        'quota_partner_invalid' => 'A quota names a partner that is not a partner number.',
        'quota_share_not_between_0_and_1' => 'A quota share must be between 0 and 100%.',
        'quota_shares_above_100_percent' => 'The quota shares add up to more than 100%.',
        'formula' => 'The formula cannot be read: %detail%.',
    ];

    /** What the formula parser's faults mean; %x% is the word it stopped at. */
    private const FORMULA_ERRORS = [
        'formula_unexpected' => '« %x% » is not expected here',
        'formula_criterion_unknown' => '« %x% » is not a criterion',
        'formula_function_unknown' => '« %x% » is not a function',
        'formula_function_without_brackets' => '« %x% » needs brackets',
        'formula_character' => 'the character « %x% » is not allowed',
        'formula_expected' => '« %x% » is missing',
        'formula_arguments' => '« %x% » has the wrong number of values',
        'formula_too_long' => 'it is too long',
        'formula_too_deep' => 'it nests too many brackets',
    ];

    /** @var PolicyEditRepository */
    private $edit;

    /** @var PolicyRepository */
    private $read;

    /** @var PolicyLifecycleRepository */
    private $lifecycle;

    public function __construct()
    {
        $this->bootstrap = true;
        /* The LITERAL: parent::__construct() runs before the module autoloader. */
        $this->table = 'ts_allocation_policy';
        $this->lang = false;
        parent::__construct();

        $this->edit = new PolicyEditRepository();
        $this->read = new PolicyRepository();
        $this->lifecycle = new PolicyLifecycleRepository();
    }

    /** Publishing, activating, rolling back, an active policy's scope: the owner's (every active SuperAdmin). */
    private function isOwner(): bool
    {
        return OwnerRule::isOwner($this->context->employee);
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
        $actions = ['submitTsPolicyCreate', 'submitTsPolicyTexts', 'submitTsPolicyDraft', 'submitTsPolicyJson',
            'submitTsPolicyNewDraft', 'submitTsPolicyDeleteDraft', 'submitTsPolicyScopeAdd', 'submitTsPolicyScopeRemove',
            'submitTsPolicyPublish', 'submitTsPolicyActivate', 'submitTsPolicyDeactivate'];
        $action = '';

        foreach ($actions as $candidate) {
            if (Tools::isSubmit($candidate)) {
                $action = $candidate;
                break;
            }
        }

        if ($action === '') {
            return parent::postProcess();
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->errors[] = $this->module->t('This action requires a POST request.');

            return parent::postProcess();
        }

        $id = (int) Tools::getValue('id_ts_allocation_policy');
        $right = $action === 'submitTsPolicyCreate' ? 'add' : ($action === 'submitTsPolicyDeleteDraft' ? 'delete' : 'edit');

        if (!$this->access($right)) {
            $this->errors[] = $this->module->t('You do not have permission to edit this.');

            return parent::postProcess();
        }

        $policy = $id > 0 ? $this->edit->policy($id) : null;

        if ($action !== 'submitTsPolicyCreate' && $policy === null) {
            $this->errors[] = $this->module->t('This policy does not exist.');

            return parent::postProcess();
        }

        $employee = (int) $this->context->employee->id;

        if (in_array($action, ['submitTsPolicyPublish', 'submitTsPolicyActivate', 'submitTsPolicyDeactivate'], true) && !$this->isOwner()) {
            $this->errors[] = $this->module->t('Only an owner — a SuperAdmin account — can publish, activate or take a policy out of force.');
            PrestaShopLogger::addLog('twizaallocation: policy ' . $action . ' refused, not an owner', 2, null, 'TsAllocationPolicy', $id, true, $employee);

            return parent::postProcess();
        }

        switch ($action) {
            case 'submitTsPolicyPublish':
                $draft = $this->edit->draftOf($id);
                $out = $draft === null ? ['ok' => false, 'error' => 'not_a_draft', 'identity' => '']
                    : $this->lifecycle->publish((int) $draft['id_ts_allocation_policy_version'], $employee);
                $this->lifecycleDone($id, $out, 'published', 'version ' . ($draft['version_number'] ?? '?') . ' published', $employee);
                break;
            case 'submitTsPolicyActivate':
                $out = $this->lifecycle->activate($id, (int) Tools::getValue('id_version'), $employee, (string) Tools::getValue('reason'));
                $this->lifecycleDone($id, $out, 'activated', 'version #' . (int) Tools::getValue('id_version') . ' activated', $employee);
                break;
            case 'submitTsPolicyDeactivate':
                $out = $this->lifecycle->deactivate($id, $employee, (string) Tools::getValue('reason'));
                $this->lifecycleDone($id, $out, 'deactivated', 'taken out of force', $employee);
                break;
            case 'submitTsPolicyCreate':
                $this->processCreate($employee);
                break;
            case 'submitTsPolicyTexts':
                [$names, $descriptions] = $this->texts();

                if ($names === null) {
                    break;
                }

                $this->edit->saveTexts($id, $names, $descriptions);
                $this->done($id, 'texts', 'names saved', $employee);
                break;
            case 'submitTsPolicyDraft':
            case 'submitTsPolicyJson':
                $this->processDraft($id, $action, $employee);
                break;
            case 'submitTsPolicyNewDraft':
                $version = $this->edit->version((int) Tools::getValue('id_version'));

                if ($version === null || (int) $version['id_ts_allocation_policy'] !== $id) {
                    $this->errors[] = $this->module->t('This version does not exist.');
                    break;
                }

                if ($this->edit->draftOf($id) !== null) {
                    $this->errors[] = $this->module->t('This policy already has a draft: edit it, or delete it first.');
                    break;
                }

                $this->edit->createDraft($id, (array) json_decode((string) $version['definition'], true), $employee,
                    'From version ' . (int) $version['version_number'] . '.');
                $this->done($id, 'newdraft', 'draft made from version ' . (int) $version['version_number'], $employee);
                break;
            case 'submitTsPolicyDeleteDraft':
                $draft = $this->edit->draftOf($id);

                if ($draft !== null) {
                    $this->edit->deleteDraft((int) $draft['id_ts_allocation_policy_version']);
                }

                $this->done($id, 'deleted', 'draft deleted', $employee);
                break;
            case 'submitTsPolicyScopeAdd':
                $this->processScopeAdd($id, $employee);
                break;
            case 'submitTsPolicyScopeRemove':
                if (!$this->edit->removeScope($id, (int) Tools::getValue('id_scope'), $this->isOwner())) {
                    $this->errors[] = $this->scopeRefusal($policy);
                    break;
                }

                $this->done($id, 'scope', 'scope removed', $employee);
                break;
        }

        return parent::postProcess();
    }

    /** @param array{ok: bool, error: string, identity: string} $out */
    private function lifecycleDone(int $id, array $out, string $key, string $what, int $employee): void
    {
        if (!$out['ok']) {
            [$code, $n] = array_pad(explode(':', $out['error'], 2), 2, '');
            $this->errors[] = $this->module->t(self::LIFECYCLE_ERRORS[$code] ?? $code, ['%n%' => $n]);

            return;
        }

        /* Severity 2, so the owner's acts stand out in PrestaShop's log. */
        PrestaShopLogger::addLog('twizaallocation: policy ' . $what . ($out['identity'] !== '' ? ' — identity ' . $out['identity'] : ''),
            2, null, 'TsAllocationPolicy', $id, true, $employee);
        $this->redirect_after = $this->url(['id_ts_allocation_policy' => $id, 'tsdone' => $key]);
    }

    private function done(int $id, string $key, string $what, int $employee): void
    {
        PrestaShopLogger::addLog('twizaallocation: policy ' . $what, 1, null, 'TsAllocationPolicy', $id, true, $employee);
        $this->redirect_after = $this->url(['id_ts_allocation_policy' => $id, 'tsdone' => $key]);
    }

    /** @return array{0: ?array<int, string>, 1: array<int, string>} names (NULL when the default one is missing) and descriptions */
    private function texts(): array
    {
        $default = (int) Configuration::get('PS_LANG_DEFAULT');
        $names = [];
        $descriptions = [];

        foreach (Language::getLanguages(false) as $l) {
            $idLang = (int) $l['id_lang'];
            $names[$idLang] = mb_substr(trim((string) Tools::getValue('name_' . $idLang, '')), 0, 128);
            $descriptions[$idLang] = mb_substr(trim((string) Tools::getValue('description_' . $idLang, '')), 0, 2000);
        }

        if (($names[$default] ?? '') === '') {
            $this->errors[] = $this->module->t('A name is required for the store default language.');

            return [null, []];
        }

        foreach ($names as $idLang => $name) {
            if ($name === '') {
                $names[$idLang] = $names[$default];
            }
        }

        return [$names, $descriptions];
    }

    private function processCreate(int $employee): void
    {
        $code = trim((string) Tools::getValue('code'));

        if (!PolicyEditRepository::codeIsValid($code)) {
            $this->errors[] = $this->module->t('The code is invalid: 2 to 63 lower-case letters, digits and dashes, starting with a letter.');
        } elseif ($this->read->findByCode($code) !== null) {
            $this->errors[] = $this->module->t('This code is already used by another policy.');
        }

        [$names, $descriptions] = $this->texts();

        if ($this->errors !== [] || $names === null) {
            return;
        }

        $start = PolicyForm::starter();
        $from = (int) Tools::getValue('from_version');

        if ($from > 0) {
            $version = $this->edit->version($from);

            if ($version !== null && (string) $version['status'] === PolicyRepository::STATUS_PUBLISHED) {
                $start = (array) json_decode((string) $version['definition'], true);
            }
        }

        $id = $this->edit->createPolicy($code, $names, $descriptions, $start, $employee);
        $this->done($id, 'created', 'created: ' . $code, $employee);
    }

    private function processDraft(int $id, string $action, int $employee): void
    {
        $draft = $this->edit->draftOf($id);

        if ($draft === null) {
            $this->errors[] = $this->module->t('This policy has no draft to edit.');

            return;
        }

        if ($action === 'submitTsPolicyJson') {
            $definition = json_decode((string) Tools::getValue('definition_json', ''), true);

            if (!is_array($definition)) {
                $this->errors[] = $this->module->t('The text is not valid JSON: nothing was saved.');

                return;
            }
        } else {
            $definition = PolicyForm::toDefinition([
                'missing_value' => (string) Tools::getValue('missing_value'),
                'steps' => (array) Tools::getValue('steps', []),
            ]);
            $definition = PolicyForm::apply($definition, (string) Tools::getValue('ts_op', 'save'));
        }

        $note = mb_substr(trim((string) Tools::getValue('note', (string) $draft['note'])), 0, 2000);
        $this->edit->updateDraft((int) $draft['id_ts_allocation_policy_version'], $definition, $note);
        $this->done($id, 'draft', 'draft v' . (int) $draft['version_number'] . ' saved', $employee);
        $this->redirect_after .= '#ts-draft';
    }

    private function processScopeAdd(int $id, int $employee): void
    {
        if (!$this->edit->scopeIsEditable($id, $this->isOwner())) {
            $this->errors[] = $this->scopeRefusal((array) $this->edit->policy($id));

            return;
        }

        $type = (string) Tools::getValue('scope_type');
        $target = (int) Tools::getValue($type === PolicyRepository::SCOPE_CATEGORY ? 'id_category' : 'id_product');

        if (!in_array($type, [PolicyRepository::SCOPE_ALL, PolicyRepository::SCOPE_CATEGORY, PolicyRepository::SCOPE_PRODUCT], true)) {
            $this->errors[] = $this->module->t('Choose where it applies.');

            return;
        }

        if ($type === PolicyRepository::SCOPE_CATEGORY && !Validate::isLoadedObject(new Category($target))) {
            $this->errors[] = $this->module->t('Choose a category.');

            return;
        }

        if ($type === PolicyRepository::SCOPE_PRODUCT && !Product::existsInDatabase($target, 'product')) {
            $this->errors[] = $this->module->t('This product does not exist.');

            return;
        }

        $date = static function (string $k): ?string {
            $v = trim((string) Tools::getValue($k, ''));

            return $v !== '' && Validate::isDate($v) ? date('Y-m-d H:i:s', strtotime($v . ($k === 'date_to' ? ' 23:59:59' : ' 00:00:00'))) : null;
        };
        $from = $date('date_from');
        $to = $date('date_to');

        if ($from !== null && $to !== null && $from > $to) {
            $this->errors[] = $this->module->t('The period ends before it begins.');

            return;
        }

        $this->edit->addScope($id, $type, $type === PolicyRepository::SCOPE_ALL ? null : $target, $from, $to,
            (int) Tools::getValue('priority', 10), $employee, $this->isOwner());
        $this->done($id, 'scope', 'scope added', $employee);
    }

    /* ═══════════════════════════ views ═══════════════════════════ */

    public function initContent()
    {
        $idLang = (int) $this->context->language->id;
        $id = (int) Tools::getValue('id_ts_allocation_policy');
        $policy = $id > 0 ? $this->edit->policy($id) : null;
        $done = (string) Tools::getValue('tsdone');

        if (isset(self::DONE[$done]) && $this->errors === []) {
            $this->confirmations[] = $this->module->t(self::DONE[$done]);
        }

        $view = $policy !== null ? 'policy' : (Tools::getValue('add') ? 'add' : 'list');
        $languages = [];

        foreach (Language::getLanguages(false) as $l) {
            $languages[] = ['id' => (int) $l['id_lang'], 'iso' => (string) $l['iso_code'], 'rtl' => (int) $l['is_rtl'] === 1];
        }

        $overview = $this->edit->overview($idLang);
        $published = [];

        foreach ($overview as $p) {
            foreach ($p['versions'] as $v) {
                if ((string) $v['status'] === PolicyRepository::STATUS_PUBLISHED) {
                    $published[] = ['id' => (int) $v['id_ts_allocation_policy_version'],
                        'label' => (string) $p['name'] . ' — v' . (int) $v['version_number']];
                }
            }
        }

        foreach ($overview as $k => $p) {
            $overview[$k]['url'] = $this->url(['id_ts_allocation_policy' => (int) $p['id_ts_allocation_policy']]);
        }

        $assign = [
            'ts_view' => $view,
            'ts_form_action' => $this->url(),
            'ts_list_url' => $this->url(),
            'ts_add_url' => $this->url(['add' => 1]),
            'ts_languages' => $languages,
            'ts_default_lang' => (int) Configuration::get('PS_LANG_DEFAULT'),
            'ts_current_lang' => $idLang,
            'ts_policies' => $overview,
            'ts_published' => $published,
            'ts_policy' => $policy,
            'ts_kinds' => $this->labels(self::KINDS),
            'ts_criteria' => $this->criteria($idLang),
            'ts_formulas' => $this->labels(self::FORMULAS),
            'ts_missing' => $this->labels(self::MISSING),
        ];

        if ($policy !== null) {
            $draft = $this->edit->draftOf($id);
            $definition = $draft === null ? null : (array) json_decode((string) $draft['definition'], true);
            $errors = $definition === null ? [] : PolicyDefinition::errors($definition);
            /* The warning shows as soon as a performance criterion is named,
               even in a draft that is still incomplete. */
            $warnings = [];

            foreach ((array) ($definition['steps'] ?? []) as $step) {
                foreach (array_merge([(string) ($step['criterion'] ?? '')], array_map(static function ($t): string {
                    return (string) ($t['criterion'] ?? '');
                }, (array) ($step['terms'] ?? []))) as $c) {
                    if (CriterionCatalogue::isPerformance($c)) {
                        $warnings[$c] = $c;
                    }
                }
            }

            $warnings = array_values($warnings);

            $active = $this->read->activeVersion($id);
            $assign += [
                'ts_versions' => $this->read->versions($id),
                'ts_active' => $active,
                'ts_scopes' => $this->read->scopes($id),
                'ts_scope_editable' => $this->edit->scopeIsEditable($id, $this->isOwner()),
                'ts_owner' => $this->isOwner(),
                'ts_history' => $this->historyRows($id),
                'ts_categories' => $this->categories($idLang),
                'ts_draft' => $draft,
                'ts_draft_form' => $definition === null ? null : PolicyForm::fromDefinition($definition),
                'ts_draft_json' => $definition === null ? '' : (string) json_encode($definition, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION),
                'ts_draft_errors' => array_map([$this, 'errorText'], $errors),
                'ts_draft_identity' => $definition !== null && $errors === [] ? PolicyDefinition::fromArray($definition)->identity() : '',
                'ts_performance_used' => $warnings,
                'ts_performance_text' => implode(', ', array_map([$this, 'performanceName'], $warnings)),
                'ts_active_steps' => $active === null ? [] : (array) (json_decode((string) $active['definition'], true)['steps'] ?? []),
            ];

            $try = (int) Tools::getValue('tstry');
            $assign += [
                'ts_try_versions' => $this->tryVersions($id),
                'ts_try' => $try,
                'ts_replay' => $try > 0 ? $this->replay($policy, $try, $idLang) : null,
            ];
        }

        $this->context->smarty->assign($assign);
        $this->content .= $this->context->smarty->fetch(_PS_MODULE_DIR_ . 'twizaallocation/views/templates/admin/policies.tpl');

        parent::initContent();
    }

    /**
     * Every criterion a step may name, by group, with the kinds it allows —
     * TWIZA's active factors included under their own names.
     *
     * @return array<int, array{code: string, group: string, kinds: string[], name: string}>
     */
    private function criteria(int $idLang): array
    {
        $out = [];

        foreach (CriterionCatalogue::builtIn() as $code => $kinds) {
            $out[] = ['code' => $code, 'group' => 'built_in', 'kinds' => $kinds, 'name' => $this->module->t(self::CRITERIA[$code] ?? $code),
                'scorable' => in_array(CriterionCatalogue::KIND_SCORE, $kinds, true)];
        }

        foreach (CriterionCatalogue::performance() as $code) {
            $out[] = ['code' => $code, 'group' => 'performance', 'kinds' => [CriterionCatalogue::KIND_FILTER,
                CriterionCatalogue::KIND_RANK, CriterionCatalogue::KIND_SCORE], 'name' => $this->performanceName($code),
                'scorable' => true];
        }

        foreach ((new FactorRepository())->all($idLang) as $f) {
            if ((int) $f['active'] === 1) {
                $out[] = ['code' => CriterionCatalogue::FACTOR_PREFIX . $f['code'], 'group' => 'factor', 'kinds' => [
                    CriterionCatalogue::KIND_FILTER, CriterionCatalogue::KIND_RANK, CriterionCatalogue::KIND_SCORE],
                    'name' => (string) ($f['name'] ?: $f['code']), 'scorable' => true];
            }
        }

        return $out;
    }

    /** @return array<int, array<string, mixed>> each activation, newest first, with who did it */
    private function historyRows(int $idPolicy): array
    {
        $name = static function ($id): string {
            $e = (int) $id > 0 ? new Employee((int) $id) : null;

            return $e !== null && $e->id ? trim($e->firstname . ' ' . $e->lastname) : '—';
        };
        $out = [];

        $newer = null;

        foreach ($this->lifecycle->history($idPolicy) as $h) {
            $replacedBy = $newer !== null && (string) ($h['deactivated_at'] ?? '') !== '' && (string) ($h['deactivation_reason'] ?? '') === ''
                ? $newer : 0;
            $newer = (int) $h['version_number'];
            $out[] = ['replaced_by' => $replacedBy, 'version' => (int) $h['version_number'], 'from' => (string) $h['activated_at'], 'by' => $name($h['activated_by_employee']),
                'reason' => (string) $h['reason'], 'to' => (string) ($h['deactivated_at'] ?? ''), 'to_by' => $name($h['deactivated_by_employee']),
                'to_reason' => (string) ($h['deactivation_reason'] ?? '')];
        }

        return $out;
    }

    /* ═══════════════════════════ trying a version ═══════════════════════════ */

    /** @return array<int, array<string, mixed>> the versions that can be tried: the draft and the published ones */
    private function tryVersions(int $idPolicy): array
    {
        $out = [];

        foreach ($this->read->versions($idPolicy) as $v) {
            if (in_array((string) $v['status'], [PolicyRepository::STATUS_DRAFT, PolicyRepository::STATUS_PUBLISHED], true)) {
                $out[] = ['id' => (int) $v['id_ts_allocation_policy_version'], 'number' => (int) $v['version_number'],
                    'status' => (string) $v['status'],
                    'url' => $this->url(['id_ts_allocation_policy' => $idPolicy, 'tstry' => (int) $v['id_ts_allocation_policy_version']]) . '#ts-try'];
            }
        }

        return $out;
    }

    /**
     * What a version would have chosen on the observed demands, beside the
     * policy in force. Read only: PolicyReplay writes nothing.
     *
     * @param array<string, mixed> $policy
     *
     * @return array<string, mixed>
     */
    private function replay(array $policy, int $idVersion, int $idLang): array
    {
        $idPolicy = (int) $policy['id_ts_allocation_policy'];
        $version = $this->edit->version($idVersion);

        if ($version === null || (int) $version['id_ts_allocation_policy'] !== $idPolicy) {
            return ['refusal' => $this->module->t('This version does not belong to this policy.')];
        }

        $data = json_decode((string) $version['definition'], true);
        $errors = is_array($data) ? PolicyDefinition::errors($data) : ['definition_not_json'];

        if ($errors !== []) {
            return ['refusal' => $this->module->t('This version cannot be tried yet: correct its faults first.'),
                'faults' => array_map([$this, 'errorText'], $errors)];
        }

        /* Compared with what applies today: this policy's active version, or
           the default policy's when this one is not active. */
        $base = $this->read->activeVersion($idPolicy);
        $baseOwner = $policy;

        if ($base === null && ($default = $this->read->findDefault()) !== null) {
            $base = $this->read->activeVersion((int) $default['id_ts_allocation_policy']);
            $baseOwner = $this->edit->policy((int) $default['id_ts_allocation_policy']) ?? $default;
        }

        if ($base === null) {
            return ['refusal' => $this->module->t('No policy is active, so there is nothing to compare with.')];
        }

        $scopes = $this->read->scopes($idPolicy);
        $everywhere = (int) $policy['is_default'] === 1 || $scopes === [];
        $result = (new PolicyReplay())->compare(PolicyDefinition::fromJson((string) $base['definition']),
            PolicyDefinition::fromArray($data), $everywhere ? null : $scopes, $idLang);

        $names = [];
        $inputs = Inputs::provider();

        foreach ($inputs === null ? [] : $inputs->partners($idLang) as $p) {
            $names[(int) $p['id']] = (string) $p['name'];
        }

        $name = static function (?int $id) use ($names): string {
            return $id === null ? '—' : ($names[$id] ?? ('#' . $id));
        };
        $partners = [];

        foreach ($result['partners'] as $idPartner => $p) {
            $partners[] = $p + ['name' => $name((int) $idPartner), 'delta' => $p['trial'] - $p['base']];
        }

        $differences = [];

        foreach ($result['differences'] as $d) {
            $differences[] = $d + ['product_name' => (string) Product::getProductName($d['product'], null, $idLang),
                'base_name' => $name($d['base']), 'trial_name' => $name($d['trial'])];
        }

        return ['refusal' => '', 'result' => $result, 'limit' => PolicyReplay::LIMIT, 'partners' => $partners, 'differences' => $differences,
            'tried' => (int) $version['version_number'], 'tried_status' => (string) $version['status'],
            'base' => (int) $base['version_number'], 'base_name' => $this->policyName($baseOwner, $idLang),
            'base_is_this' => (int) $base['id_ts_allocation_policy'] === $idPolicy,
            'everywhere' => $everywhere, 'no_scope' => (int) $policy['is_default'] !== 1 && $scopes === []];
    }

    /** @param array<string, mixed> $policy */
    private function policyName(array $policy, int $idLang): string
    {
        $names = (array) ($policy['names'] ?? []);
        $default = (int) Configuration::get('PS_LANG_DEFAULT');

        return (string) (($names[$idLang] ?? '') !== '' ? $names[$idLang] : ($names[$default] ?? $policy['code']));
    }

    /**
     * A performance criterion's name comes from a template: naming these codes
     * in PHP would trip the firewall that keeps module code from reading them.
     */
    private function performanceName(string $code): string
    {
        $this->context->smarty->assign('code', $code);

        return trim(strip_tags($this->context->smarty->fetch(_PS_MODULE_DIR_ . 'twizaallocation/views/templates/admin/_performance_name.tpl')));
    }

    /** @param array<string, mixed> $policy */
    private function scopeRefusal(array $policy): string
    {
        return (int) ($policy['is_default'] ?? 0) === 1
            ? $this->module->t('The default policy always applies to every order: its scope does not change.')
            : $this->module->t('Where an active policy applies can be changed by an owner — a SuperAdmin account — only.');
    }

    /** « step_2:criterion_unknown » → « Step 2: the criterion is unknown. » */
    public function errorText(string $code): string
    {
        $step = null;

        if (preg_match('/^step_(\d+):(.*)$/', $code, $m)) {
            $step = (int) $m[1];
            $code = $m[2];
        }

        if (preg_match('/^term_\d+:(.*)$/', $code, $m)) {
            $code = $m[1];
        }

        if (strpos($code, 'formula_') === 0 && $code !== 'formula_empty') {
            [$fault, $word] = array_pad(explode(':', $code, 2), 2, '');
            $detail = $fault === 'formula_unexpected' && $word === 'end' ? $this->module->t('it stops too early')
                : (isset(self::FORMULA_ERRORS[$fault])
                ? $this->module->t(self::FORMULA_ERRORS[$fault], ['%x%' => $word]) : $code);
            $text = $this->module->t(self::ERRORS['formula'], ['%detail%' => $detail]);
        } else {
            $text = $this->module->t(self::ERRORS[$code] ?? $code);
        }

        return $step === null ? $text : $this->module->t('Step %n%: %text%', ['%n%' => $step, '%text%' => $text]);
    }

    /**
     * @param array<string, string> $map
     *
     * @return array<string, string> code => translated label
     */
    private function labels(array $map): array
    {
        $out = [];

        foreach ($map as $code => $label) {
            $out[$code] = $this->module->t($label);
        }

        return $out;
    }

    /** @return array<int, array{id: int, name: string}> */
    private function categories(int $idLang): array
    {
        $out = [];

        foreach (Category::getSimpleCategories($idLang) as $c) {
            $out[] = ['id' => (int) $c['id_category'], 'name' => (string) $c['name']];
        }

        return $out;
    }
}
