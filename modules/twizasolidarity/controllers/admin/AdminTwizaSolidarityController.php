<?php
/**
 * TWIZA Solidarity — health and configuration controller.
 *
 * Read-only by design. The single action it exposes ("Run non-destructive
 * diagnostics") recomputes the report and writes nothing to the database.
 *
 * Security posture:
 *   - ModuleAdminController enforces employee authentication;
 *   - viewAccess() gates on the tab's own PrestaShop permission;
 *   - the action is POST-only and CSRF-checked against the admin token;
 *   - no destructive action is offered, because none exists (UninstallPolicy).
 *
 * @license Proprietary
 */

use Twiza\Solidarity\Application\Coexistence\StockParityService;
use Twiza\Solidarity\Application\Coexistence\StockPublicationService;
use Twiza\Solidarity\Domain\Coexistence\CoexistenceMode;
use Twiza\Solidarity\Domain\Coexistence\ParityClassification;
use Twiza\Solidarity\Domain\Coexistence\StockAvailableCoexistencePolicy;
use Twiza\Solidarity\Domain\Coexistence\PublicationRecoveryPolicy;
use Twiza\Solidarity\Domain\Coexistence\StockPublicationPolicy;
use Twiza\Solidarity\Domain\Coexistence\StockPublicationStatus;
use Twiza\Solidarity\Application\Allocation\AllocationOpportunityObserver;
use Twiza\Solidarity\Domain\Allocation\ObservationMode;
use Twiza\Solidarity\Infrastructure\Persistence\AllocationOpportunityRepository;
use Twiza\Solidarity\Infrastructure\Installation\UninstallPolicy;
use Twiza\Solidarity\Infrastructure\Persistence\StockParityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\StockPublicationRepository;
use Twiza\Solidarity\Service\DiagnosticsService;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTwizaSolidarityController extends ModuleAdminController
{
    /** @var DiagnosticsService|null */
    private $diagnostics;

    public function __construct()
    {
        $this->bootstrap = true;
        $this->display = 'view';
        /* No ObjectModel is listed or edited by this controller. */
        $this->table = 'configuration';
        $this->lang = false;

        parent::__construct();

        $this->meta_title = $this->trans('TWIZA Solidarity', [], 'Modules.Twizasolidarity.Admin');
    }

    /** No "Add new" button — this controller creates nothing. */
    public function initPageHeaderToolbar()
    {
        $this->page_header_toolbar_btn = [];

        /* `display = 'view'` makes PrestaShop title the page after the ACTION
           it is performing — the heading read "Afficher". That is right for a
           record being viewed and wrong for a screen that is not viewing one.
           The parent only fills this in when it is still empty, so naming the
           screen here wins without touching the rest of its behaviour. */
        $this->page_header_toolbar_title = $this->module->t('TWIZA Solidarity — Health');

        parent::initPageHeaderToolbar();
    }

    public function initToolbar()
    {
        $this->toolbar_btn = [];
    }

    private function diagnostics(): DiagnosticsService
    {
        if ($this->diagnostics === null) {
            $module = $this->module;

            /* ModuleCore::trans() is protected — go through the module's public
               helper rather than reaching into it from controller scope. */
            $this->diagnostics = new DiagnosticsService(
                $module,
                $module->getInstaller(),
                static function ($id) use ($module) {
                    return $module->t((string) $id);
                }
            );
        }

        return $this->diagnostics;
    }

    /**
     * Handle the diagnostics action.
     *
     * POST-only: a GET cannot trigger it, so the action cannot be embedded in a
     * link, an image tag or a bookmark. The admin token is validated by
     * AdminController::checkToken(), which parent::postProcess() enforces.
     */
    public function postProcess()
    {
        if (Tools::isSubmit('submitTsRunDiagnostics')) {
            if (!$this->viewAccess()) {
                $this->errors[] = $this->trans(
                    'You do not have permission to view this page.',
                    [],
                    'Modules.Twizasolidarity.Admin'
                );

                return parent::postProcess();
            }

            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $this->errors[] = $this->trans(
                    'This action requires a POST request.',
                    [],
                    'Modules.Twizasolidarity.Admin'
                );

                return parent::postProcess();
            }

            /* Nothing is written. The report below is simply recomputed. */
            $this->confirmations[] = $this->trans(
                'Diagnostics completed. No change was made to the database.',
                [],
                'Modules.Twizasolidarity.Admin'
            );
        }

        if (Tools::isSubmit('submitTsMeasureParity') || Tools::isSubmit('submitTsCoexistenceMode')) {
            if (!$this->viewAccess() || !$this->access('edit')) {
                $this->errors[] = $this->trans(
                    'You do not have permission to change this.', [], 'Modules.Twizasolidarity.Admin');

                return parent::postProcess();
            }

            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $this->errors[] = $this->trans(
                    'This action requires a POST request.', [], 'Modules.Twizasolidarity.Admin');

                return parent::postProcess();
            }

            /* From the session, never the form. */
            $employee = (int) $this->context->employee->id;
            $parity = new StockParityService();

            $result = Tools::isSubmit('submitTsCoexistenceMode')
                ? $parity->setMode((string) Tools::getValue('ts_mode'), $employee)
                : $parity->measure($employee, 0, (bool) Tools::getValue('ts_divergent_only'));

            if (!empty($result['ok'])) {
                $this->confirmations[] = $this->module->t((string) $result['message']);
                /* Said again after the fact. A green "Measurement recorded" is
                   where somebody would assume the two systems had been made to
                   agree (ADR-186). */
                $this->warnings[] = $this->trans(
                    'Nothing was synchronised. PrestaShop stock quantities are unchanged.',
                    [], 'Modules.Twizasolidarity.Admin');
            } else {
                $this->errors[] = $this->module->t((string) $result['message']);
            }
        }

        $publicationActions = [
            'submitTsPlanPublication' => 'plan',
            'submitTsApprovePublication' => 'approve',
            'submitTsApplyPublication' => 'apply',
            'submitTsRevertPublication' => 'revert',
            'submitTsCancelPublication' => 'cancel',
            'submitTsVerifyPublication' => 'verify',
            'submitTsRecoverPublication' => 'recover',
        ];

        foreach ($publicationActions as $submit => $action) {
            if (!Tools::isSubmit($submit)) {
                continue;
            }

            if (!$this->viewAccess() || !$this->access('edit')) {
                $this->errors[] = $this->trans(
                    'You do not have permission to change this.', [], 'Modules.Twizasolidarity.Admin');

                return parent::postProcess();
            }

            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $this->errors[] = $this->trans(
                    'This action requires a POST request.', [], 'Modules.Twizasolidarity.Admin');

                return parent::postProcess();
            }

            /* From the session, never the form. The employee recorded against a
               change to a customer-facing quantity must be the one who is
               logged in, not the one a hidden field says. */
            $employee = (int) $this->context->employee->id;
            $code = (string) Tools::getValue('ts_publication_code');
            $service = new StockPublicationService();

            if ($action === 'plan') {
                $result = $service->plan($employee, 0, (string) Tools::getValue('ts_publication_note'));
            } elseif ($action === 'approve') {
                $result = $service->approve($code, $employee);
            } elseif ($action === 'apply') {
                /* Typed, not clicked. The one action in this module that changes
                   what a customer is offered asks the operator to confirm in a
                   way a stray double-click cannot produce. */
                if ((string) Tools::getValue('ts_confirm') !== 'APPLY') {
                    $this->errors[] = $this->trans(
                        'To publish, type APPLY in the confirmation box.',
                        [], 'Modules.Twizasolidarity.Admin');

                    return parent::postProcess();
                }

                $result = $service->apply($code, $employee);
            } elseif ($action === 'revert') {
                $result = $service->revert($code, $employee,
                    (string) Tools::getValue('ts_publication_note'));
            } elseif ($action === 'cancel') {
                $result = $service->cancel($code, $employee);
            } elseif ($action === 'recover') {
                /* Recovery writes quantities, so it asks for the same typed
                   word applying does. It is the more dangerous of the two if
                   anything: the operator is acting on a publication whose
                   state nobody fully saw. */
                if ((string) Tools::getValue('ts_confirm') !== 'RECOVER') {
                    $this->errors[] = $this->trans(
                        'To recover a publication, type RECOVER in the confirmation box.',
                        [], 'Modules.Twizasolidarity.Admin');

                    return parent::postProcess();
                }

                $result = $service->recover($code, $employee,
                    (string) Tools::getValue('ts_publication_note'));
            } else {
                $result = $service->verify($code, $employee);
            }

            if (!empty($result['ok'])) {
                $this->confirmations[] = $this->module->t((string) $result['message']);

                if (!empty($result['stock_available_written'])) {
                    /* Said out loud, every time. A green message is exactly
                       where somebody stops reading, and this is the one action
                       in the module whose effect a customer can see. */
                    /* ONE literal, not a concatenation. A `trans()` argument
                       assembled from two pieces is invisible to every string
                       extractor, PrestaShop's included, and would ship
                       untranslated in both catalogues. */
                    $this->warnings[] = sprintf($this->trans(
                        'PrestaShop stock quantities were changed on %d row(s). This publication can be reverted.',
                        [], 'Modules.Twizasolidarity.Admin'),
                        (int) $result['stock_available_rows_changed']);
                }
            } else {
                $this->errors[] = $this->module->t((string) $result['message']);
            }

            break;
        }

        return parent::postProcess();
    }

    /**
     * What the two stock systems currently say, and what may be done about it.
     *
     * READ-ONLY. `compare()` writes nothing — not `stock_available`, and not a
     * snapshot either. Rendering this panel changes nothing at all (ADR-186).
     *
     * @return array<string, mixed>
     */
    private function coexistencePanel(): array
    {
        $parity = new StockParityService();
        $repository = new StockParityRepository();
        $comparison = $parity->compare();
        $permit = $parity->permitWrite();
        $mode = (string) $comparison['mode'];

        /* The divergent rows only, biggest first. A panel listing every
           untracked product would be five hundred lines nobody reads
           (ADR-187). */
        $divergent = [];

        foreach ((array) $comparison['rows'] as $row) {
            if (!StockAvailableCoexistencePolicy::countsAsDivergence((string) $row['classification'])) {
                continue;
            }

            $row['classification_label'] = $this->module->t(
                ParityClassification::labels()[(string) $row['classification']]
                    ?? (string) $row['classification']);
            $divergent[] = $row;
        }

        usort($divergent, static function (array $a, array $b): int {
            /* A TOTAL comparator: usort is not stable in PHP, so ties fall
               back to the product id rather than to whatever order the rows
               happened to arrive in (ADR-118). */
            return [$b['divergence_magnitude'], $a['id_product'], $a['id_product_attribute']]
                <=> [$a['divergence_magnitude'], $b['id_product'], $b['id_product_attribute']];
        });

        $counts = [];

        foreach (ParityClassification::all() as $classification) {
            $counts[] = [
                'code' => $classification,
                'label' => $this->module->t(ParityClassification::labels()[$classification]),
                'count' => (int) ($comparison['summary'][$classification] ?? 0),
                'is_divergence' => ParityClassification::isDivergent($classification),
            ];
        }

        return [
            'mode' => $mode,
            'mode_label' => $this->module->t(CoexistenceMode::labels()[$mode] ?? $mode),
            'modes' => $this->translatedModes(),
            'implemented' => CoexistenceMode::implemented(),
            'write_allowed' => (bool) $permit['allowed'],
            'write_reason' => $this->module->t((string) $permit['message']),
            'describe' => StockAvailableCoexistencePolicy::describe(),
            'ownership' => array_map([$this->module, 't'], StockAvailableCoexistencePolicy::ownership()),
            'summary' => $comparison['summary'],
            'counts' => $counts,
            'divergent' => array_slice($divergent, 0, 50),
            'divergent_total' => count($divergent),
            'runs' => $repository->runs(10),
            'snapshots' => $repository->countSnapshots(),
            'policy_version' => (string) $comparison['policy_version'],
        ];
    }

    /**
     * The publication an operator can act on, and the ones already acted on.
     *
     * READ-ONLY. Rendering this panel plans nothing and writes nothing; every
     * one of the four acts is a POST with its own button (ADR-192).
     *
     * @return array<string, mixed>
     */
    private function publicationPanel(): array
    {
        $service = new StockPublicationService();
        $repository = new StockPublicationRepository();
        $open = $service->openPlan();

        $lines = [];
        $openCode = '';

        if ($open !== null) {
            $openCode = (string) $open['code'];

            foreach ($service->lines($openCode, 200) as $line) {
                /* The reason is translated HERE and not in the template. A
                   `.tpl` cannot be scanned for translatable strings the way a
                   controller can, and P10 lost a whole catalogue to that
                   (ADR-168). */
                $line['reason_label'] = $this->module->t(
                    StockPublicationPolicy::reasonLabels()[(string) $line['reason']]
                        ?? (string) $line['reason']);
                $line['decision_label'] = $line['decision'] === StockPublicationPolicy::DECISION_APPLY
                    ? $this->module->t('Publish') : $this->module->t('Leave alone');
                $lines[] = $line;
            }
        }

        $history = [];

        foreach ($repository->recent(10) as $row) {
            $row['status_label'] = $this->module->t(
                StockPublicationStatus::labels()[(string) $row['status']] ?? (string) $row['status']);
            $row['has_written'] = StockPublicationStatus::hasWritten((string) $row['status']);
            $row['is_revertible'] = StockPublicationStatus::isRevertible((string) $row['status']);
            $row['is_recoverable'] = PublicationRecoveryPolicy::isRecoverable((string) $row['status']);
            $history[] = $row;
        }

        /* P16 — the publications that stopped, and what has been tried on
           them. Listed separately from the history because they are the only
           rows on this screen that need somebody to do something. */
        $stuck = [];

        foreach ($repository->recoverable(20) as $row) {
            $code = (string) $row['code'];
            $timing = PublicationRecoveryPolicy::mayRecoverYet(
                (string) $row['status'],
                $row['claimed_at'] === null ? null : (string) $row['claimed_at'],
                date('Y-m-d H:i:s'),
                $service->claimGraceSeconds()
            );

            $attempts = [];

            foreach ($repository->recoveries((int) $row['id_ts_stock_publication']) as $attempt) {
                $attempt['outcome_label'] = $this->module->t(
                    PublicationRecoveryPolicy::outcomeLabels()[(string) $attempt['outcome']]
                        ?? (string) $attempt['outcome']);
                $attempts[] = $attempt;
            }

            $stuck[] = array_merge($row, [
                'status_label' => $this->module->t(
                    StockPublicationStatus::labels()[(string) $row['status']] ?? (string) $row['status']),
                'may_recover' => (bool) $timing['ok'],
                'wait_seconds' => (int) $timing['wait'],
                'claim_age' => $timing['age'],
                'attempts' => $attempts,
                'code' => $code,
            ]);
        }

        $mode = (new StockParityService())->mode();
        $permit = StockAvailableCoexistencePolicy::permitWrite($mode);

        return [
            'write_allowed' => (bool) $permit['allowed'],
            'write_reason' => $this->module->t((string) $permit['message']),
            'open' => $open,
            'open_code' => $openCode,
            'open_status' => $open === null ? '' : (string) $open['status'],
            'open_status_label' => $open === null ? '' : $this->module->t(
                StockPublicationStatus::labels()[(string) $open['status']] ?? (string) $open['status']),
            'can_approve' => $open !== null
                && StockPublicationStatus::allowedFrom((string) $open['status'],
                    StockPublicationStatus::APPROVED),
            'can_apply' => $open !== null
                && StockPublicationStatus::isApplicable((string) $open['status']),
            'lines' => $lines,
            'lines_total' => $open === null ? 0 : (int) $open['planned_lines'],
            'history' => $history,
            'stuck' => $stuck,
            'stuck_total' => count($stuck),
            'grace_seconds' => $service->claimGraceSeconds(),
            'recovery_policy_version' => PublicationRecoveryPolicy::VERSION,
            'recoveries' => $repository->countRecoveries(),
            'publications' => $repository->countPublications(),
            'policy_version' => StockPublicationPolicy::VERSION,
            'describe' => StockPublicationPolicy::describe(),
            'max_line_delta' => $service->maxLineDelta(),
        ];
    }

    /**
     * The uninstall scope is two lists of sentences an employee reads before
     * uninstalling; each one goes through the catalogue.
     *
     * @param array<string, string[]> $scope
     *
     * @return array<string, string[]>
     */
    private function translatedScope(array $scope): array
    {
        foreach ($scope as $side => $lines) {
            $scope[$side] = array_map([$this->module, 't'], (array) $lines);
        }

        return $scope;
    }

    /**
     * The coexistence modes, translated, each carrying whether it is built.
     *
     * @return array<int, array<string, mixed>>
     */
    private function translatedModes(): array
    {
        $out = [];

        foreach (CoexistenceMode::labels() as $code => $label) {
            $out[] = [
                'code' => $code,
                'label' => $this->module->t($label),
                'implemented' => CoexistenceMode::isImplemented($code),
                'would_write' => CoexistenceMode::wouldWriteStockAvailable($code),
            ];
        }

        return $out;
    }

    /**
     * P17-B — the most recent real allocation opportunities.
     *
     * ┌──────────────────────────────────────────────────────────────┐
     * │  READ-ONLY, AND DELIBERATELY WITHOUT A SINGLE ACTION.        │
     * │                                                              │
     * │  There is no button to assign the recommended seller, because │
     * │  nothing here recommends one operationally. An operator can   │
     * │  see what was observed; they cannot act on it (ADR-226).      │
     * └──────────────────────────────────────────────────────────────┘
     *
     * @return array<string, mixed>
     */
    private function opportunityPanel(): array
    {
        $repository = new AllocationOpportunityRepository();

        if (!$repository->tableExists()) {
            return ['available' => false, 'mode' => ObservationMode::OFF, 'rows' => []];
        }

        $rows = [];

        foreach ($repository->recent(20) as $opportunity) {
            $id = (int) $opportunity['id_ts_allocation_opportunity'];
            $candidates = $repository->candidatesFor($id);
            $excluded = [];

            foreach ($candidates as $candidate) {
                if ((int) $candidate['is_eligible'] === 1) {
                    continue;
                }

                /* The reason, verbatim from SSP-3A. An operator asking
                   "why not that cooperative" gets the rule's own word. */
                $excluded[] = (int) $candidate['id_ts_cooperative']
                    . ': ' . (string) $candidate['eligibility_reason'];
            }

            $rows[] = [
                'id' => $id,
                'source' => (string) $opportunity['source_type'],
                'id_order' => (int) $opportunity['id_order'],
                'id_order_detail' => (int) $opportunity['id_order_detail'],
                'id_product' => (int) $opportunity['id_product'],
                'quantity' => (int) $opportunity['requested_quantity'],
                'candidates' => (int) $opportunity['candidate_count'],
                'eligible' => (int) $opportunity['eligible_count'],
                'serveable' => (int) $opportunity['serveable_count'],
                'excluded' => implode(', ', $excluded),
                'locality' => (string) $opportunity['locality_resolution'],
                'stage' => (string) $opportunity['stage'],
                'seen_at' => (string) $opportunity['demand_seen_at'],
                'confirmed_at' => (string) $opportunity['confirmed_at'],
                'shadow' => count($repository->shadowsFor($id)),
            ];
        }

        return [
            'available' => true,
            'mode' => ObservationMode::normalise((string) \Configuration::get(
                AllocationOpportunityObserver::CFG_MODE)),
            'rows' => $rows,
        ];
    }

    /**
     * How many checks found nothing.
     *
     * The count matters to the template, which hides those rows behind a
     * disclosure: a number is the only honest way to say "and 807 more that
     * are fine" without printing 807 rows to prove it.
     *
     * @param array<int,array<string,mixed>> $checks
     */
    private function cleanCheckCount(array $checks): int
    {
        $clean = 0;

        foreach ($checks as $check) {
            if ((int) $check['count'] === 0) {
                ++$clean;
            }
        }

        return $clean;
    }

    /**
     * Human names for the "Fix in" column.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  A CLASS NAME IS NOT AN ANSWER TO "WHERE DO I FIX THIS?"           │
     * │                                                                    │
     * │  The column printed `AdminTsCooperativeUsers`, which is the name   │
     * │  of a file. An operator navigates by the menu label, so that is    │
     * │  what is shown — and a check naming a screen that has no tab is    │
     * │  reported as having none rather than linking nowhere.              │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * @param array<int,array<string,mixed>> $checks
     *
     * @return array<string,array{name:string,exists:bool}>
     */
    private function targetLabels(array $checks): array
    {
        $out = [];
        $idLang = (int) $this->context->language->id;

        foreach ($checks as $check) {
            $class = (string) $check['target'];

            if ($class === '' || isset($out[$class])) {
                continue;
            }

            $idTab = (int) Tab::getIdFromClassName($class);

            if ($idTab <= 0) {
                $out[$class] = ['name' => $class, 'exists' => false];

                continue;
            }

            $tab = new Tab($idTab);
            $name = is_array($tab->name)
                ? (string) ($tab->name[$idLang] ?? reset($tab->name))
                : (string) $tab->name;

            $out[$class] = ['name' => $name !== '' ? $name : $class, 'exists' => true];
        }

        return $out;
    }

    public function renderView()
    {
        $diagnostics = $this->diagnostics();
        $module = $this->module;

        $hooks = $diagnostics->registeredHooks();
        $integrity = $diagnostics->integrityChecks();

        $this->context->smarty->assign([
            'ts_integrity' => $integrity,
            'ts_integrity_problems' => $diagnostics->integrityProblemCount($integrity),
            'ts_integrity_clean' => $this->cleanCheckCount($integrity),
            'ts_targets' => $this->targetLabels($integrity),
            'link' => $this->context->link,
            'ts_environment' => $diagnostics->environment(),
            'ts_installation' => $diagnostics->installationState(),
            'ts_checks' => $diagnostics->environmentChecks(),
            'ts_risks' => $diagnostics->knownRisks(),
            'ts_configuration' => $diagnostics->configurationInventory(),
            'ts_hooks' => $hooks,
            'ts_hooks_count' => count($hooks),
            'ts_schema_history' => $module->getInstaller()->getSchemaVersionRepository()->history(),
            'ts_uninstall_scope' => $this->translatedScope(UninstallPolicy::standardUninstallScope()),
            'ts_purge_available' => UninstallPolicy::PURGE_IMPLEMENTED,
            'ts_purge_reason' => $this->module->t(UninstallPolicy::purgeUnavailableReason()),
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
            'ts_module_dir' => $this->module->getPathUri(),
            /* P14 — stock coexistence. Read-only: the comparison below writes
               nothing, to either system. */
            'ts_coexistence' => $this->coexistencePanel(),
            'ts_publication' => $this->publicationPanel(),
            /* P17-B — observed allocation opportunities. Read-only,
               and with no action of any kind. */
            'ts_opportunities' => $this->opportunityPanel(),
        ]);

        return $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/health.tpl'
        );
    }

    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);

        /* Stamped with the file's mtime — see TwizaSolidarity::assetUri(). */
        $this->addCSS($this->module->assetUri('views/css/admin.css'));
    }
}
