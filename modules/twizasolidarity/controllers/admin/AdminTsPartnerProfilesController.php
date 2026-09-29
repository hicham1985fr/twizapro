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
        $this->handleActions();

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
