<?php
/**
 * TWIZA Solidarity — Back Office: production units' workshops and floor
 * prices (ADR-314).
 *
 * Two queues, waiting first. A workshop declaration is CHECKED — the note
 * says how TWIZA saw it — or not accepted with a reason. A floor proposal is
 * APPLIED to the offer (refused when the price in force is below it) or not,
 * with a reason. Nothing is sent.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Application\ProductionUnit\ProductionUnitReviewService;
use Twiza\Solidarity\Domain\ProductionUnit\ProductionUnitRules;
use Twiza\Solidarity\Infrastructure\Persistence\ProductionUnitRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsProductionUnitsController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        /* The LITERAL: the module autoloader is not registered until the
           parent has run (ADR-204). */
        $this->table = 'ts_partner_workplace_declaration';
        $this->lang = false;
        parent::__construct();
    }

    public function initContent()
    {
        $this->handleActions();

        $repo = new ProductionUnitRepository();
        $workshops = $repo->workshopQueue();
        $floors = $repo->floorQueue((int) $this->context->language->id);
        $ws = ProductionUnitRules::workshopStatusLabels();
        $fs = ProductionUnitRules::floorStatusLabels();
        $pr = ProductionUnitRules::premisesLabels();

        foreach ($workshops as $i => $w) {
            $workshops[$i]['status_label'] = $this->module->t($ws[(string) $w['status']] ?? (string) $w['status']);
            $workshops[$i]['premises_label'] = $this->module->t($pr[(string) $w['premises']] ?? (string) $w['premises']);
        }

        foreach ($floors as $i => $f) {
            $floors[$i]['status_label'] = $this->module->t($fs[(string) $f['status']] ?? (string) $f['status']);
        }

        $this->context->smarty->assign([
            'ts_workshops' => $workshops,
            'ts_floors' => $floors,
            'ts_open' => $repo->openCount(),
            'ts_can_edit' => $this->access('edit'),
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
        ]);

        $this->content .= $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/production_units.tpl');

        parent::initContent();
    }

    private function handleActions(): void
    {
        if (!Tools::isSubmit('submitTsUnit') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        if (!$this->access('edit')) {
            $this->errors[] = $this->module->t('You do not have permission to do that here.');

            return;
        }

        $service = new ProductionUnitReviewService();
        $employee = (int) $this->context->employee->id;
        $id = (int) Tools::getValue('ts_declaration');
        $text = (string) Tools::getValue('ts_text');

        switch ((string) Tools::getValue('ts_action')) {
            case 'verify':
                $result = $service->verifyWorkshop($employee, $id, $text);
                break;
            case 'reject_workshop':
                $result = $service->rejectWorkshop($employee, $id, $text);
                break;
            case 'apply_floor':
                $result = $service->applyFloor($employee, $id, $text);
                break;
            case 'reject_floor':
                $result = $service->rejectFloor($employee, $id, $text);
                break;
            default:
                $this->errors[] = $this->module->t('That action is not available.');

                return;
        }

        $result['ok'] ? $this->confirmations[] = $this->module->t($result['message']) : $this->errors[] = $this->module->t($result['message']);
    }
}
