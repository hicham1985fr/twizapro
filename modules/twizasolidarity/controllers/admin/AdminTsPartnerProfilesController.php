<?php
/**
 * TWIZA Solidarity — Back Office: the profile changes partners proposed, and
 * what they declared (ADR-301).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE ONE PLACE AN ACCOUNT NUMBER IS SHOWN WHOLE.                       │
 * │                                                                        │
 * │  Checking a RIB against the bank document IS the job here, so the      │
 * │  employee sees it in full. Everywhere a partner reads it, it is masked.│
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Approving writes a REVIEWED field and nothing else; rejecting needs a
 * reason the partner will read. Both land in the partner's activity log.
 * Nothing here sends anything.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Application\PartnerSpace\ProfileChangeReviewService;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerDeclarationRepository;
use Twiza\Solidarity\Infrastructure\Persistence\VendorProfileRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsPartnerProfilesController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        /* The LITERAL: the module autoloader is not registered until the
           parent has run (ADR-204). */
        $this->table = 'ts_cooperative_profile_change';
        $this->lang = false;
        parent::__construct();
    }

    public function initContent()
    {
        /* ADR-309 — an intermediary's proof of provenance, streamed to an
           employee with view access, and audited; never linked from a shop page. */
        if ((int) Tools::getValue('ts_proof') > 0 && $this->access('view')) {
            $this->sendProof((int) Tools::getValue('ts_proof'));
        }

        $this->handleActions();
        $this->handleMakerActions();
        $this->handleSpecialityActions();

        $idLang = (int) $this->context->language->id;
        $queue = (new VendorProfileRepository())->pendingQueue($idLang);

        foreach ($queue as $i => $row) {
            $queue[$i]['field_label'] = $this->module->t(self::fieldLabels()[$row['field']] ?? $row['field']);
            $queue[$i]['kind_label'] = $this->module->l(
                \Twiza\Solidarity\Domain\Cooperative\PartnerKind::label((string) $row['partner_kind']),
                'cooperativedirectoryservice');
        }

        $this->context->smarty->assign([
            'ts_queue' => $queue,
            'ts_declarations' => (new PartnerDeclarationRepository())->recent($idLang),
            'ts_makers' => $this->makerRows($idLang),
            'ts_makers_open' => (new \Twiza\Solidarity\Infrastructure\Persistence\OfferMakerRepository())->openCount(),
            /* ADR-318 — specialities declared by producers. */
            'ts_specialities' => $this->specialityRows($idLang),
            'ts_specialities_open' => (new \Twiza\Solidarity\Infrastructure\Persistence\SpecialityRepository())->openCount(),
            'ts_can_edit' => $this->access('edit'),
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
        ]);

        $this->content .= $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/partner_profiles.tpl');

        parent::initContent();
    }

    private function handleActions(): void
    {
        if (!Tools::isSubmit('submitTsProfile') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        if (!$this->access('edit')) {
            $this->errors[] = $this->module->t('You do not have permission to do that here.');

            return;
        }

        $service = new ProfileChangeReviewService();
        $employee = (int) $this->context->employee->id;
        $id = (int) Tools::getValue('ts_change');

        if (Tools::getValue('ts_action') === 'approve') {
            if ($service->approve($employee, $id)) {
                $this->confirmations[] = $this->module->t('Approved: the partner\'s profile now carries the new value.');
            } else {
                $this->errors[] = $this->module->t('That change could not be approved. It may have been answered already.');
            }

            return;
        }

        if (Tools::getValue('ts_action') === 'reject') {
            if ($service->reject($employee, $id, (string) Tools::getValue('ts_reason'))) {
                $this->confirmations[] = $this->module->t('Rejected: the partner will read your reason in its profile.');
            } else {
                $this->errors[] = $this->module->t('Give a reason the partner can read (3 characters at least).');
            }

            return;
        }

        $this->errors[] = $this->module->t('That action is not available.');
    }

    /** @return array<string, string> */
    /** @return array<int, array<string, mixed>> */
    private function makerRows(int $idLang): array
    {
        $types = \Twiza\Solidarity\Domain\Offer\MakerDeclaration::typeLabels();
        $statuses = \Twiza\Solidarity\Domain\Offer\MakerDeclaration::statusLabels();
        $rows = (new \Twiza\Solidarity\Infrastructure\Persistence\OfferMakerRepository())->queue($idLang);

        foreach ($rows as $i => $row) {
            $rows[$i]['type_label'] = $this->module->t($types[(string) $row['production_type']] ?? (string) $row['production_type']);
            $rows[$i]['status_label'] = $this->module->t($statuses[(string) $row['status']] ?? (string) $row['status']);
            $rows[$i]['proof_url'] = self::$currentIndex . '&token=' . $this->token . '&ts_proof=' . (int) $row['id_ts_offer_maker_declaration'];
        }

        return $rows;
    }

    /** @return array<int, array<string, mixed>> */
    private function specialityRows(int $idLang): array
    {
        $rows = (new \Twiza\Solidarity\Infrastructure\Persistence\SpecialityRepository())->queue($idLang);
        $status = \Twiza\Solidarity\Domain\Speciality\SpecialityRules::statusLabels();
        $action = \Twiza\Solidarity\Domain\Speciality\SpecialityRules::actionLabels();

        foreach ($rows as $i => $r) {
            $rows[$i]['status_label'] = $this->module->t($status[(string) $r['status']] ?? (string) $r['status']);
            $rows[$i]['action_label'] = $this->module->t($action[(string) $r['action']] ?? (string) $r['action']);
        }

        return $rows;
    }

    private function handleSpecialityActions(): void
    {
        if (!Tools::isSubmit('submitTsSpeciality') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        if (!$this->access('edit')) {
            $this->errors[] = $this->module->t('You do not have permission to do that here.');

            return;
        }

        $service = new \Twiza\Solidarity\Application\Speciality\SpecialityService();
        $employee = (int) $this->context->employee->id;
        $id = (int) Tools::getValue('ts_speciality');
        $result = (string) Tools::getValue('ts_action') === 'approve'
            ? $service->approve($employee, $id)
            : $service->reject($employee, $id, (string) Tools::getValue('ts_reason'));

        $result['ok'] ? $this->confirmations[] = $this->module->t($result['message']) : $this->errors[] = $this->module->t($result['message']);
    }

    private function handleMakerActions(): void
    {
        if (!Tools::isSubmit('submitTsMaker') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        if (!$this->access('edit')) {
            $this->errors[] = $this->module->t('You do not have permission to do that here.');

            return;
        }

        $service = new \Twiza\Solidarity\Application\Offer\OfferMakerReviewService();
        $employee = (int) $this->context->employee->id;
        $id = (int) Tools::getValue('ts_maker');
        $result = Tools::getValue('ts_action') === 'approve'
            ? $service->approve($employee, $id)
            : $service->reject($employee, $id, (string) Tools::getValue('ts_reason'));

        $result['ok'] ? $this->confirmations[] = $this->module->t($result['message']) : $this->errors[] = $this->module->t($result['message']);
    }

    private function sendProof(int $id): void
    {
        $file = (new \Twiza\Solidarity\Application\Offer\OfferMakerReviewService())->proof((int) $this->context->employee->id, $id);

        if (!$file['ok']) {
            header('HTTP/1.1 404 Not Found');
            exit;
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $name = str_replace(['"', "\r", "\n"], '', $file['name']);
        header('Content-Type: ' . $file['mime']);
        header('Content-Length: ' . (string) filesize($file['path']));
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($file['path']);
        exit;
    }

    private static function fieldLabels(): array
    {
        return [
            'legal_name' => 'Legal name',
            'ice' => 'ICE',
            'registration_number' => 'Trade register number',
            'tax_identifier' => 'Tax identifier',
            'id_ts_geo_region' => 'Region',
            'id_ts_geo_province' => 'Province',
            'id_ts_geo_city' => 'City',
            'bank_holder' => 'Account holder',
            'bank_name' => 'Bank',
            'bank_rib' => 'RIB',
        ];
    }
}
