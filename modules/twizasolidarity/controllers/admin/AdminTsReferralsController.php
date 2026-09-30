<?php
/**
 * TWIZA Solidarity — Back Office: the producer files référenceurs send
 * (ADR-305).
 *
 * Open files first, oldest first. An employee opens a file, calls the
 * producer, then: ACCEPTS it by naming the partner it became (created in the
 * partner screen, or already there) — which records the referral and, once
 * that partner is activated, the référenceur's fixed bonus; REFUSES it with a
 * reason the référenceur reads; or marks it ALREADY KNOWN. A match the system
 * found (same phone, same name) is shown here, and only here. Nothing is sent.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Application\Referral\ReferralReviewService;
use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Domain\Referral\ReferralStatus;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerRoleRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ReferralSubmissionRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsReferralsController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        /* The LITERAL: the module autoloader is not registered until the
           parent has run (ADR-204). */
        $this->table = 'ts_referral_submission';
        $this->lang = false;
        parent::__construct();
    }

    public function initContent()
    {
        $this->handleActions();

        $idLang = (int) $this->context->language->id;
        $statusLabels = ReferralStatus::labels();
        $files = (new ReferralSubmissionRepository())->queue();

        foreach ($files as $i => $file) {
            $status = (string) $file['status'];
            $files[$i]['status_label'] = $this->module->t($statusLabels[$status] ?? $status);
            $files[$i]['kind_label'] = $this->module->l(PartnerKind::label((string) $file['producer_kind']), 'cooperativedirectoryservice');
            $files[$i]['is_open'] = ReferralStatus::isOpen($status);
            $files[$i]['may_start'] = $status === ReferralStatus::SUBMITTED;
            $files[$i]['hint_text'] = $this->hintText((string) ($file['duplicate_hint'] ?? ''));
            /* ADR-308 — what an acceptance records depends on who sent it. */
            $files[$i]['purpose_label'] = (string) ($file['purpose'] ?? '') === \Twiza\Solidarity\Domain\Referral\ReferralRules::PURPOSE_NETWORK
                ? $this->module->t('For its network') : $this->module->t('Referral');
        }

        $this->context->smarty->assign([
            'ts_files' => $files,
            'ts_open' => (new ReferralSubmissionRepository())->openCount(),
            'ts_network' => (new \Twiza\Solidarity\Infrastructure\Persistence\PartnerNetworkRepository())->all($idLang),
            /* Who a file may become: a partner that MAKES — the kinds a
               référenceur brings (ReferralRules::kinds()). */
            'ts_partners' => (new PartnerRoleRepository())->partnersOfKinds(
                \Twiza\Solidarity\Domain\Referral\ReferralRules::kinds(), $idLang),
            'ts_can_edit' => $this->access('edit'),
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
        ]);

        $this->content .= $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/referrals.tpl');

        parent::initContent();
    }

    private function handleActions(): void
    {
        if (!Tools::isSubmit('submitTsReferral') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        if (!$this->access('edit')) {
            $this->errors[] = $this->module->t('You do not have permission to do that here.');

            return;
        }

        $service = new ReferralReviewService();
        $employee = (int) $this->context->employee->id;
        $id = (int) Tools::getValue('ts_file');
        $reason = (string) Tools::getValue('ts_reason');

        switch ((string) Tools::getValue('ts_action')) {
            case 'start':
                $result = $service->startReview($employee, $id);
                $done = 'The file is marked as being studied; the référenceur sees it.';
                break;

            case 'accept':
                $result = $service->accept($employee, $id, (int) Tools::getValue('ts_partner'));
                $done = 'Accepted: the partner is recorded as referred by this référenceur.';
                break;

            case 'reject':
                $result = $service->reject($employee, $id, $reason);
                $done = 'Not accepted: the référenceur reads your reason in its space.';
                break;

            case 'end_link':
                $result = $service->endNetworkLink($employee, (int) Tools::getValue('ts_link'), $reason);
                $done = 'The producer has left this network.';
                break;

            case 'duplicate':
                $result = $service->markDuplicate($employee, $id, $reason);
                $done = 'Marked as already known.';
                break;

            default:
                $this->errors[] = $this->module->t('That action is not available.');

                return;
        }

        $result['ok']
            ? $this->confirmations[] = $this->module->t($done)
            : $this->errors[] = $this->module->t($result['message']);
    }

    /** What the system matched, in words — for the employee only. */
    private function hintText(string $hint): string
    {
        if ($hint === '') {
            return '';
        }

        $parts = explode(':', $hint);
        $by = ($parts[2] ?? '') === 'phone' ? $this->module->t('same phone') : $this->module->t('same name');

        if ($parts[0] === 'partner') {
            $name = (new ReferralSubmissionRepository())->partnerLabel((int) ($parts[1] ?? 0));

            return sprintf($this->module->t('Possibly already a partner: %s (%s)'), $name, $by);
        }

        return sprintf($this->module->t('Possibly the same producer as file %s (%s)'), (string) ($parts[1] ?? ''), $by);
    }
}
