<?php
/**
 * TWIZA Solidarity — Back Office: put a product out to producers, compare
 * their answers, accept some (ADR-310).
 *
 * Step 1: the product — the screen suggests the suppliers that declared its
 * speciality or already supply its category. Step 2: choose whom to ask
 * (suggested, and any other supplier), the closing date and the brief. Then
 * the answers side by side — price to TWIZA, time, capacity, quantity,
 * facility — and for each: accept (a DRAFT offer is created with those
 * terms) or not retained, with a reason. Nothing is sent.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Application\SupplyCall\SupplyCallService;
use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Domain\SupplyCall\SupplyCallRules;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerRoleRepository;
use Twiza\Solidarity\Infrastructure\Persistence\SupplyCallRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsSupplyCallsController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        /* The LITERAL: the module autoloader is not registered until the
           parent has run (ADR-204). */
        $this->table = 'ts_supply_call';
        $this->lang = false;
        parent::__construct();
    }

    public function initContent()
    {
        $this->handleActions();

        $idLang = (int) $this->context->language->id;
        $repo = new SupplyCallRepository();
        $idProduct = (int) Tools::getValue('ts_product');
        $candidates = $idProduct > 0 ? $repo->candidates($idProduct, $idLang) : [];
        $reasonWords = SupplyCallRules::reasonLabels();

        foreach ($candidates as $i => $c) {
            $candidates[$i]['reason_label'] = $this->module->t($reasonWords[(string) $c['reason']] ?? '');
            $candidates[$i]['kind_label'] = $this->module->l(PartnerKind::label((string) $c['kind']), 'cooperativedirectoryservice');
        }

        $calls = $repo->all($idLang);
        $callWords = SupplyCallRules::callLabels();

        foreach ($calls as $i => $c) {
            $calls[$i]['status_label'] = $this->module->t($callWords[(string) $c['status']] ?? (string) $c['status']);
        }

        $idCall = (int) Tools::getValue('ts_view');
        $answers = $idCall > 0 ? $repo->answersTo($idCall, $idLang) : [];
        $answerWords = SupplyCallRules::answerLabels();

        foreach ($answers as $i => $a) {
            $answers[$i]['status_label'] = $this->module->t($answerWords[(string) $a['status']] ?? (string) $a['status']);
        }

        $suppliers = (new PartnerRoleRepository())->partnersOfKinds(
            array_values(array_filter(PartnerKind::all(), [PartnerKind::class, 'supplies'])), $idLang);

        /* ADR-318 — who is asked outside its approved specialities: said, not
           refused (owner, 2026-10-01). */
        $outside = $idProduct > 0 ? (new \Twiza\Solidarity\Infrastructure\Persistence\SpecialityRepository())->outside($idProduct,
            array_merge(array_column($candidates, 'id'), array_column($suppliers, 'id'))) : [];

        foreach ($candidates as $i => $c) {
            $candidates[$i]['outside'] = in_array((int) $c['id'], $outside, true);
        }

        foreach ($suppliers as $i => $s) {
            $suppliers[$i]['outside'] = in_array((int) $s['id'], $outside, true);
        }

        $this->context->smarty->assign([
            'ts_product' => $idProduct,
            'ts_product_name' => $idProduct > 0 ? (string) Product::getProductName($idProduct, null, $idLang) : '',
            'ts_candidates' => $candidates,
            'ts_suppliers' => $suppliers,
            'ts_calls' => $calls,
            'ts_call' => $idCall > 0 ? $repo->findCall($idCall) : null,
            'ts_recipients' => $idCall > 0 ? $repo->recipientsOf($idCall, $idLang) : [],
            'ts_answers' => $answers,
            'ts_open_answers' => $repo->openCount(),
            'ts_can_edit' => $this->access('edit'),
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
            'ts_token' => $this->token,
            'ts_default_close' => date('Y-m-d', strtotime('+14 days')),
        ]);

        $this->content .= $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/supply_calls.tpl');

        parent::initContent();
    }

    private function handleActions(): void
    {
        if (!Tools::isSubmit('submitTsCall') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        if (!$this->access('edit')) {
            $this->errors[] = $this->module->t('You do not have permission to do that here.');

            return;
        }

        $service = new SupplyCallService();
        $employee = (int) $this->context->employee->id;

        switch ((string) Tools::getValue('ts_action')) {
            case 'open':
                $recipients = [];

                foreach ((array) Tools::getValue('ts_suggested', []) as $id => $reason) {
                    $recipients[(int) $id] = (string) $reason;
                }

                foreach ((array) Tools::getValue('ts_invite', []) as $id) {
                    $recipients[(int) $id] = $recipients[(int) $id] ?? SupplyCallRules::BY_INVITATION;
                }

                $quantity = trim((string) Tools::getValue('ts_quantity'));
                $result = $service->open($employee, (int) Tools::getValue('ts_product'), (string) Tools::getValue('ts_title'),
                    (string) Tools::getValue('ts_brief'), $quantity === '' ? null : (int) $quantity,
                    (string) Tools::getValue('ts_closes_on'), $recipients);

                /* ADR-318 — said after the fact too: how many were asked outside
                   their approved specialities. */
                if ($result['ok']) {
                    $outside = count((new \Twiza\Solidarity\Infrastructure\Persistence\SpecialityRepository())
                        ->outside((int) Tools::getValue('ts_product'), array_keys($recipients)));

                    if ($outside > 0) {
                        $this->warnings[] = sprintf($this->module->t('%d producer(s) were asked outside their approved specialities.'), $outside);
                    }
                }
                break;
            case 'close':
            case 'cancel':
                $result = $service->close($employee, (int) Tools::getValue('ts_call'), Tools::getValue('ts_action') === 'cancel');
                break;
            case 'accept':
                $result = $service->accept($employee, (int) Tools::getValue('ts_answer'));
                break;
            case 'decline':
                $result = $service->decline($employee, (int) Tools::getValue('ts_answer'), (string) Tools::getValue('ts_reason'));
                break;
            default:
                $this->errors[] = $this->module->t('That action is not available.');

                return;
        }

        $result['ok'] ? $this->confirmations[] = $this->module->t($result['message']) : $this->errors[] = $this->module->t($result['message']);
    }
}
