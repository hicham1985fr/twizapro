<?php
/**
 * TWIZA Solidarity — Back Office: advances asked by producers (ADR-312).
 *
 * Waiting requests first. For each: what TWIZA had asked the producer for
 * and what that order was worth, the amount asked and why. Then, one step at
 * a time: approve (an amount up to the one asked) or decline with a reason;
 * record that TWIZA paid it by hand; deduct it on one of the producer's
 * statements not yet approved. Nothing is sent and nothing is paid from here.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Application\Advance\AdvanceReviewService;
use Twiza\Solidarity\Domain\Advance\AdvanceRules;
use Twiza\Solidarity\Infrastructure\Persistence\AdvanceRequestRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsAdvancesController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        /* The LITERAL: the module autoloader is not registered until the
           parent has run (ADR-204). */
        $this->table = 'ts_advance_request';
        $this->lang = false;
        parent::__construct();
    }

    public function initContent()
    {
        $this->handleActions();

        $repo = new AdvanceRequestRepository();
        $rows = $repo->queue((int) $this->context->language->id);
        $status = AdvanceRules::statusLabels();
        $purpose = AdvanceRules::purposeLabels();
        $statements = [];

        foreach ($rows as $i => $r) {
            $rows[$i]['status_label'] = $this->module->t($status[(string) $r['status']] ?? (string) $r['status']);
            $rows[$i]['purpose_label'] = $this->module->t($purpose[(string) $r['purpose']] ?? (string) $r['purpose']);
            /* The label and the code apart: the template isolates the code,
               or an Arabic line prints « CALL-… » backwards. */
            $byCall = (string) $r['basis_type'] === AdvanceRules::BASIS_CALL_ANSWER;
            $rows[$i]['basis_label'] = $this->module->t($byCall ? 'Accepted answer to' : 'Supply request');
            $rows[$i]['basis_code'] = $byCall ? (string) $r['call_code'] : 'ASG-' . (int) $r['basis_id'];

            if ((string) $r['status'] === AdvanceRules::PAID) {
                $idPartner = (int) $r['id_ts_cooperative'];
                $statements[$idPartner] = $statements[$idPartner] ?? $repo->openStatementsOf($idPartner);
                $rows[$i]['statements'] = $statements[$idPartner];
            }
        }

        $this->context->smarty->assign([
            'ts_rows' => $rows,
            'ts_open' => $repo->openCount(),
            'ts_can_edit' => $this->access('edit'),
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
            'ts_today' => date('Y-m-d'),
        ]);

        $this->content .= $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/advances.tpl');

        parent::initContent();
    }

    private function handleActions(): void
    {
        if (!Tools::isSubmit('submitTsAdvance') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        if (!$this->access('edit')) {
            $this->errors[] = $this->module->t('You do not have permission to do that here.');

            return;
        }

        $service = new AdvanceReviewService();
        $employee = (int) $this->context->employee->id;
        $id = (int) Tools::getValue('ts_advance');

        switch ((string) Tools::getValue('ts_action')) {
            case 'approve':
                $result = $service->approve($employee, $id, (string) Tools::getValue('ts_amount'), (string) Tools::getValue('ts_note'));
                break;
            case 'decline':
                $result = $service->decline($employee, $id, (string) Tools::getValue('ts_reason'));
                break;
            case 'paid':
                $result = $service->recordPayment($employee, $id, (string) Tools::getValue('ts_paid_on'), (string) Tools::getValue('ts_reference'));
                break;
            case 'deduct':
                $result = $service->deduct($employee, $id, (int) Tools::getValue('ts_statement'));
                break;
            default:
                $this->errors[] = $this->module->t('That action is not available.');

                return;
        }

        $result['ok'] ? $this->confirmations[] = $this->module->t($result['message']) : $this->errors[] = $this->module->t($result['message']);
    }
}
