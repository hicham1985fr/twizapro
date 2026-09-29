<?php
/**
 * TWIZA Solidarity — Back Office: the documents TWIZA gives its partners
 * (ADR-301).
 *
 * Publish a file for every partner, one role, or one partner (its contract).
 * The file is checked — extension AND the type it really is, 10 MB at most —
 * and stored where the web server cannot serve it; partners get it through
 * their space only. Withdraw hides it; nothing is deleted. Nothing is sent.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Application\PartnerSpace\PartnerDocumentService;
use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Domain\PartnerSpace\PartnerDocumentRules;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerDocumentRepository;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerRoleRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsPartnerDocumentsController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        /* The LITERAL: the module autoloader is not registered until the
           parent has run (ADR-204). */
        $this->table = 'ts_partner_document';
        $this->lang = false;
        parent::__construct();
    }

    public function initContent()
    {
        $this->handleActions();

        $idLang = (int) $this->context->language->id;
        $kinds = [];

        foreach (PartnerKind::all() as $kind) {
            $kinds[$kind] = $this->module->l(PartnerKind::label($kind), 'cooperativedirectoryservice');
        }

        $categories = [];

        foreach (PartnerDocumentRules::categoryLabels() as $key => $label) {
            $categories[$key] = $this->module->t($label);
        }

        $documents = (new PartnerDocumentRepository())->all($idLang);

        foreach ($documents as $i => $doc) {
            $documents[$i]['size_kb'] = (int) ceil((int) $doc['size_bytes'] / 1024);
        }

        $this->context->smarty->assign([
            'ts_documents' => $documents,
            'ts_kinds' => $kinds,
            'ts_categories' => $categories,
            'ts_partners' => (new PartnerRoleRepository())->partnersOfKinds(PartnerKind::all(), $idLang),
            'ts_max_mb' => (int) (PartnerDocumentRules::MAX_BYTES / 1048576),
            'ts_types' => implode(', ', array_keys(PartnerDocumentRules::TYPES)),
            'ts_can_edit' => $this->access('edit'),
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
        ]);

        $this->content .= $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/partner_documents.tpl');

        parent::initContent();
    }

    private function handleActions(): void
    {
        if (!Tools::isSubmit('submitTsDocument') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        if (!$this->access('edit')) {
            $this->errors[] = $this->module->t('You do not have permission to do that here.');

            return;
        }

        $service = new PartnerDocumentService();
        $employee = (int) $this->context->employee->id;

        switch ((string) Tools::getValue('ts_action')) {
            case 'publish':
                $file = $_FILES['ts_file'] ?? null;

                if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
                    || !is_uploaded_file((string) $file['tmp_name'])) {
                    $this->errors[] = $this->module->t('Choose a file to publish.');

                    return;
                }

                $result = $service->publish($employee, [
                    'title' => (string) Tools::getValue('ts_title'),
                    'description' => (string) Tools::getValue('ts_description'),
                    'category' => (string) Tools::getValue('ts_category'),
                    'audience' => (string) Tools::getValue('ts_audience'),
                    'audience_kind' => (string) Tools::getValue('ts_audience_kind'),
                    'id_ts_cooperative' => (int) Tools::getValue('ts_partner'),
                ], (string) $file['tmp_name'], (string) $file['name']);

                if ($result['ok']) {
                    $this->confirmations[] = $this->module->t('Published: the partners it is addressed to find it in their space.');

                    return;
                }

                $messages = [
                    PartnerDocumentRules::REFUSED_TYPE => 'This kind of file is not accepted. Use PDF, JPG, PNG, DOCX or XLSX.',
                    PartnerDocumentRules::REFUSED_SIZE => 'The file is too large (10 MB at most).',
                    PartnerDocumentRules::REFUSED_TITLE => 'Give the document a title of 3 to 160 characters.',
                    PartnerDocumentRules::REFUSED_AUDIENCE => 'Choose who the document is for.',
                ];
                $this->errors[] = $this->module->t($messages[$result['reason']] ?? 'The file could not be stored.');

                return;

            case 'withdraw':
            case 'restore':
                $active = Tools::getValue('ts_action') === 'restore';

                if ($service->setActive($employee, (int) Tools::getValue('ts_document'), $active)) {
                    $this->confirmations[] = $this->module->t($active
                        ? 'The document is visible again.'
                        : 'The document is withdrawn: partners no longer see it.');
                } else {
                    $this->errors[] = $this->module->t('That document could not be changed.');
                }

                return;
        }

        $this->errors[] = $this->module->t('That action is not available.');
    }
}
