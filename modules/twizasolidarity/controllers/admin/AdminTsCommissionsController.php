<?php
/**
 * TWIZA Solidarity — Back Office: commission agreements and what they owe.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  RECORDED, NEVER PAID BY CODE (ADR-292).                               │
 * │                                                                        │
 * │  An employee drafts terms, signs them (after which they cannot move),  │
 * │  and runs the pass that turns real events into entitlements. The       │
 * │  entitlements ride on the partner's next settlement statement as their │
 * │  own category, and an employee pays by hand, as for purchase lines.    │
 * │  There is no balance and no withdrawal, on this screen or anywhere.    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * NOTHING HERE SENDS ANYTHING.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Application\Commission\CommissionAccrualPass;
use Twiza\Solidarity\Application\Commission\CommissionAgreementService;
use Twiza\Solidarity\Domain\Commission\AccrualEvent;
use Twiza\Solidarity\Domain\Commission\AgreementStatus;
use Twiza\Solidarity\Domain\Commission\CommissionRule;
use Twiza\Solidarity\Domain\Commission\CommissionScope;
use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Infrastructure\Persistence\CommissionAccrualRepository;
use Twiza\Solidarity\Infrastructure\Persistence\CommissionAgreementRepository;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerRoleRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsCommissionsController extends ModuleAdminController
{
    /** @var array<string, int>|null */
    private $passReport;

    /** @var bool */
    private $passWritten = false;

    public function __construct()
    {
        $this->bootstrap = true;
        /* The LITERAL: the module autoloader is not registered until the
           parent has run (ADR-204). */
        $this->table = 'ts_commission_agreement';
        $this->lang = false;
        parent::__construct();
    }

    public function initContent()
    {
        $this->handleActions();

        $idLang = (int) $this->context->language->id;
        $roles = new PartnerRoleRepository();
        $accruals = new CommissionAccrualRepository();

        $this->context->smarty->assign([
            'ts_agreements' => (new CommissionAgreementRepository())->all($idLang),
            'ts_accruals' => $accruals->recent($idLang, 0, 100),
            'ts_totals' => $accruals->totals(),
            'ts_partners' => $roles->partnersOfKinds([PartnerKind::REFERRER, PartnerKind::AGGREGATOR,
                PartnerKind::EXHIBITOR, PartnerKind::OPERATOR], $idLang),
            'ts_points' => $roles->salesPoints($idLang),
            'ts_rules' => $this->translated(CommissionRule::labels()),
            'ts_scopes' => $this->translated(CommissionScope::labels()),
            'ts_statuses' => $this->translated(AgreementStatus::labels()),
            'ts_events' => $this->translated(AccrualEvent::labels()),
            'ts_pass' => $this->passReport,
            'ts_pass_written' => $this->passWritten,
            'ts_can_edit' => $this->access('edit'),
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
            'ts_today' => date('Y-m-d'),
        ]);

        $this->content .= $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/commissions.tpl');

        parent::initContent();
    }

    private function handleActions(): void
    {
        if (!Tools::isSubmit('submitTsCommission') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        if (!$this->access('edit')) {
            $this->errors[] = $this->module->t('You do not have permission to do that here.');

            return;
        }

        $employee = (int) $this->context->employee->id;
        $service = new CommissionAgreementService();
        $id = (int) Tools::getValue('ts_agreement');

        switch ((string) Tools::getValue('ts_action')) {
            case 'draft':
                $result = $service->draft([
                    'id_ts_cooperative' => (int) Tools::getValue('ts_partner'),
                    'rule' => (string) Tools::getValue('ts_rule'),
                    'rate_percent' => (string) Tools::getValue('ts_rate'),
                    'fixed_amount' => (string) Tools::getValue('ts_fixed'),
                    'scope_type' => (string) Tools::getValue('ts_scope'),
                    'scope_id_ts_sales_point' => (int) Tools::getValue('ts_point'),
                    'scope_sales_channel' => (string) Tools::getValue('ts_channel'),
                    'valid_from' => (string) Tools::getValue('ts_valid_from'),
                    'notes_internal' => (string) Tools::getValue('ts_notes'),
                ], $employee);
                break;

            case 'sign':
                $result = $service->sign($id, $employee);
                break;

            case 'terminate':
                $result = $service->terminate($id, (string) Tools::getValue('ts_reason'));
                break;

            case 'discard':
                $result = $service->discard($id);
                break;

            case 'preview':
            case 'run':
                $this->passWritten = Tools::getValue('ts_action') === 'run';
                $this->passReport = (new CommissionAccrualPass())->run($this->passWritten);
                $result = ['ok' => true, 'message' => $this->passWritten
                    ? 'The pass ran. Every event is recorded once, whatever ran before.'
                    : 'Preview only — nothing was written.'];
                break;

            default:
                $result = ['ok' => false, 'message' => 'That action is not available.'];
        }

        if ($result['ok']) {
            $this->confirmations[] = $this->module->t($result['message']);
        } else {
            $this->errors[] = $this->module->t($result['message']);
        }
    }

    /**
     * @param array<string, string> $labels
     *
     * @return array<string, string>
     */
    private function translated(array $labels): array
    {
        foreach ($labels as $key => $label) {
            $labels[$key] = $this->module->t($label);
        }

        return $labels;
    }
}
