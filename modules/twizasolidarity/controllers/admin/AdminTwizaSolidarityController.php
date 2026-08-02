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
use Twiza\Solidarity\Domain\Coexistence\CoexistenceMode;
use Twiza\Solidarity\Domain\Coexistence\ParityClassification;
use Twiza\Solidarity\Domain\Coexistence\StockAvailableCoexistencePolicy;
use Twiza\Solidarity\Infrastructure\Installation\UninstallPolicy;
use Twiza\Solidarity\Infrastructure\Persistence\StockParityRepository;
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
                $this->confirmations[] = (string) $result['message'];
                /* Said again after the fact. A green "Measurement recorded" is
                   where somebody would assume the two systems had been made to
                   agree (ADR-186). */
                $this->warnings[] = $this->trans(
                    'Nothing was synchronised. PrestaShop stock quantities are unchanged.',
                    [], 'Modules.Twizasolidarity.Admin');
            } else {
                $this->errors[] = (string) $result['message'];
            }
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

            $row['classification_label'] = $this->l(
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
                'label' => $this->l(ParityClassification::labels()[$classification]),
                'count' => (int) ($comparison['summary'][$classification] ?? 0),
                'is_divergence' => ParityClassification::isDivergent($classification),
            ];
        }

        return [
            'mode' => $mode,
            'mode_label' => $this->l(CoexistenceMode::labels()[$mode] ?? $mode),
            'modes' => $this->translatedModes(),
            'implemented' => CoexistenceMode::implemented(),
            'write_allowed' => (bool) $permit['allowed'],
            'write_reason' => (string) $permit['message'],
            'describe' => StockAvailableCoexistencePolicy::describe(),
            'ownership' => StockAvailableCoexistencePolicy::ownership(),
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
                'label' => $this->l($label),
                'implemented' => CoexistenceMode::isImplemented($code),
                'would_write' => CoexistenceMode::wouldWriteStockAvailable($code),
            ];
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
            'link' => $this->context->link,
            'ts_environment' => $diagnostics->environment(),
            'ts_installation' => $diagnostics->installationState(),
            'ts_checks' => $diagnostics->environmentChecks(),
            'ts_risks' => $diagnostics->knownRisks(),
            'ts_configuration' => $diagnostics->configurationInventory(),
            'ts_hooks' => $hooks,
            'ts_hooks_count' => count($hooks),
            'ts_schema_history' => $module->getInstaller()->getSchemaVersionRepository()->history(),
            'ts_uninstall_scope' => UninstallPolicy::standardUninstallScope(),
            'ts_purge_available' => UninstallPolicy::PURGE_IMPLEMENTED,
            'ts_purge_reason' => UninstallPolicy::purgeUnavailableReason(),
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
            'ts_module_dir' => $this->module->getPathUri(),
            /* P14 — stock coexistence. Read-only: the comparison below writes
               nothing, to either system. */
            'ts_coexistence' => $this->coexistencePanel(),
        ]);

        return $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/health.tpl'
        );
    }

    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);

        $this->addCSS($this->module->getPathUri() . 'views/css/admin.css');
    }
}
