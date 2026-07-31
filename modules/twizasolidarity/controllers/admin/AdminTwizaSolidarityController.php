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

use Twiza\Solidarity\Infrastructure\Installation\UninstallPolicy;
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

        return parent::postProcess();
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
