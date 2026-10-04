<?php
/**
 * TWIZA Solidarity — cooperative administration.
 *
 * Listing, create, view, edit, activate/deactivate and archive.
 *
 * There is NO hard delete (ADR-027): archiving is the removal operation, because
 * a cooperative will carry stock batches from P5 and settlements from P12, and
 * deleting one would orphan financial history.
 *
 * The controller holds no SQL — every read and write goes through
 * CooperativeRepository and GeographyRepository (P2.7).
 *
 * @license Proprietary
 */

use Twiza\Solidarity\Domain\Cooperative\CooperativeStatus;
use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Domain\Cooperative\CooperativeValidator;
use Twiza\Solidarity\Domain\Cooperative\ExternalLink;
use Twiza\Solidarity\Domain\Cooperative\VerificationStatus;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeRepository;
use Twiza\Solidarity\Infrastructure\Persistence\GeographyRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\FormLanguages;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Twiza\Solidarity\Application\Capability\CapabilityAdministrationService;
use Twiza\Solidarity\Application\Facts\SellerFactPanel;
use Twiza\Solidarity\Domain\Capability\CapabilityOverride;
use Twiza\Solidarity\Domain\Facts\FactWindow;

class AdminTsCooperativesController extends ModuleAdminController
{
    /** @var CooperativeRepository */
    private $repository;

    /** @var GeographyRepository */
    private $geography;

    /** @var int */
    private $defaultLangId;

    public function __construct()
    {
        $this->bootstrap = true;
        $this->display = 'view';
        $this->table = 'configuration';
        $this->lang = false;

        parent::__construct();

        $this->repository = new CooperativeRepository();
        $this->geography = new GeographyRepository();
        $this->defaultLangId = (int) Configuration::get('PS_LANG_DEFAULT');
        $this->meta_title = $this->module->t('Cooperatives');
    }

    /** How many cooperatives one page of the list holds. */
    private const PAGE_SIZE = 50;

    public function initPageHeaderToolbar()
    {
        $this->page_header_toolbar_btn = [];

        /* `display = 'view'` titles the page after the ACTION it performs —
           the heading read "Afficher". The screen names itself. */
        $this->page_header_toolbar_title = $this->module->t('Cooperatives');

        parent::initPageHeaderToolbar();
    }

    public function initToolbar()
    {
        $this->toolbar_btn = [];
    }

    /* ═══════════════════════════ Actions ═══════════════════════════ */

    public function postProcess()
    {
        $isWrite = Tools::isSubmit('submitTsCooperative')
            || Tools::isSubmit('submitTsCooperativeToggle')
            || Tools::isSubmit('submitTsCooperativeArchive')
            || Tools::isSubmit('submitTsCapability')
            || Tools::isSubmit('submitTsPartnerRole');

        if ($isWrite) {
            if (!$this->viewAccess() || !$this->access('edit')) {
                $this->errors[] = $this->module->t('You do not have permission to edit this.');

                return parent::postProcess();
            }

            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $this->errors[] = $this->module->t('This action requires a POST request.');

                return parent::postProcess();
            }
        }

        if (Tools::isSubmit('submitTsCooperative')) {
            $this->processTsCooperativeSave();
        } elseif (Tools::isSubmit('submitTsCooperativeToggle')) {
            $this->processToggle();
        } elseif (Tools::isSubmit('submitTsCooperativeArchive')) {
            $this->processArchive();
        } elseif (Tools::isSubmit('submitTsCapability')) {
            $this->processCapabilityOverride();
        } elseif (Tools::isSubmit('submitTsPartnerRole')) {
            $this->processPartnerRole();
        }

        return parent::postProcess();
    }

    /**
     * SSP-2B — set or clear ONE capability override for ONE cooperative.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  ONE CAPABILITY PER SUBMISSION. There is deliberately no         │
     * │  grant-all, no "super vendor" preset and no bulk form: a         │
     * │  permission that can be handed over in one click is a permission │
     * │  nobody weighed (ADR-231).                                        │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * The employee comes from PrestaShop's authenticated context, never from
     * the request — the same rule the cooperative side has followed since
     * SSP-1, applied to the side that grants.
     */
    private function processCapabilityOverride(): void
    {
        $idCooperative = (int) Tools::getValue('id_ts_cooperative');
        $capability = (string) Tools::getValue('ts_capability');
        $state = (string) Tools::getValue('ts_override_state');
        $reason = trim((string) Tools::getValue('ts_override_reason'));

        $idEmployee = (int) (isset($this->context->employee) ? $this->context->employee->id : 0);

        if ($idEmployee <= 0) {
            $this->errors[] = $this->module->t('No authenticated employee.');

            return;
        }

        $result = (new CapabilityAdministrationService())->set(
            $idEmployee, $idCooperative, $capability, $state, $reason === '' ? null : $reason);

        if (!$result['ok']) {
            /* The repository answers with a code so a caller can branch; the
               employee reads the sentence. An unknown code prints as itself. */
            $reasons = [
                'no_cooperative' => 'This partner no longer exists.',
                'no_employee' => 'No authenticated employee.',
                'unknown_capability' => 'This capability does not exist.',
                'invalid_state' => 'That state is not one a capability can take.',
                'capability_not_delegable' => 'This capability cannot be granted to a partner one by one.',
                'write_failed' => 'The change could not be saved.',
                'exception' => 'The change could not be saved.',
            ];
            $code = (string) $result['reason'];
            $this->errors[] = $this->module->t('The capability was not changed: %s',
                [isset($reasons[$code]) ? $this->module->t($reasons[$code]) : $code]);

            return;
        }

        $this->confirmations[] = $this->module->t('Capability updated.');
    }

    /**
     * The two facts that make the roles supplying nothing readable: who
     * referred this partner, and — for a vendeur exposant or an exploitant —
     * which sales point it runs. One field per submission, like capabilities.
     */
    private function processPartnerRole(): void
    {
        $idPartner = (int) Tools::getValue('id_ts_cooperative');
        $service = new \Twiza\Solidarity\Application\Partner\PartnerRoleService();

        if (Tools::getIsset('ts_referred_by')) {
            $result = $service->setReferrer($idPartner, (int) Tools::getValue('ts_referred_by'));
        } else {
            $idPoint = (int) Tools::getValue('ts_point');
            $result = $service->setPointOperator($idPoint,
                Tools::getValue('ts_point_action') === 'release' ? 0 : $idPartner);
        }

        if ($result['ok']) {
            $this->confirmations[] = $this->module->t($result['message']);
        } else {
            $this->errors[] = $this->module->t($result['message']);
        }
    }

    /**
     * What the role panel shows for one partner.
     *
     * @return array<string, mixed>
     */
    private function rolePanel(int $idPartner): array
    {
        if ($idPartner <= 0) {
            return ['available' => false];
        }

        $repository = new \Twiza\Solidarity\Infrastructure\Persistence\PartnerRoleRepository();
        $idLang = (int) $this->context->language->id;
        $kind = $repository->kindOf($idPartner);
        $referrer = $repository->referrerOf($idPartner);

        return [
            'available' => true,
            'id_ts_cooperative' => $idPartner,
            'kind' => $kind,
            'kind_label' => $this->module->t(PartnerKind::label($kind)),
            'referred_by' => $referrer['id'],
            'referred_at' => $referrer['at'],
            'referrers' => array_values(array_filter(
                $repository->partnersOfKinds([PartnerKind::REFERRER], $idLang),
                static function (array $row) use ($idPartner): bool {
                    return (int) $row['id'] !== $idPartner;
                })),
            'is_referrer' => $kind === PartnerKind::REFERRER,
            'referrals' => $kind === PartnerKind::REFERRER ? $repository->countReferrals($idPartner) : 0,
            'runs_a_place' => PartnerKind::runsAPlace($kind),
            'points' => PartnerKind::runsAPlace($kind) ? $repository->salesPoints($idLang) : [],
            'supplies' => PartnerKind::supplies($kind),
        ];
    }

    /**
     * Everything an employee needs to judge one cooperative's permissions.
     *
     * @return array<string, mixed>
     */
    /**
     * P17-D1 — the cooperative's measured facts, read-only.
     *
     * Lives on this tab rather than behind a new one: the facts are ABOUT a
     * cooperative, this is where an employee already goes to look at one, and
     * a new tab would mean a migration for a screen that stores nothing.
     *
     * Nothing here judges the cooperative. The panel is a read model over
     * canonical evidence and writes nothing, so opening it cannot change a
     * single number it shows.
     *
     * @return array<string,mixed>
     */
    private function factsPanel(int $idCooperative): array
    {
        return (new SellerFactPanel())->forCooperative(
            $idCooperative,
            (string) Tools::getValue('ts_fact_window', FactWindow::LIFETIME)
        );
    }

    private function capabilityPanel(int $idCooperative): array
    {
        if ($idCooperative <= 0) {
            return ['available' => false, 'rows' => [], 'id_ts_cooperative' => 0];
        }

        return [
            'available' => true,
            'id_ts_cooperative' => $idCooperative,
            'rows' => (new CapabilityAdministrationService())->describeFor($idCooperative),
            'states' => $this->labelMap(CapabilityOverride::labels()),
        ];
    }

    private function processTsCooperativeSave(): void
    {
        $id = (int) Tools::getValue('id_ts_cooperative');

        $data = [
            'code' => strtoupper(trim((string) Tools::getValue('code'))),
            'legal_name' => trim((string) Tools::getValue('legal_name')),
            'display_name_fallback' => trim((string) Tools::getValue('display_name_fallback')),
            'registration_number' => Tools::getValue('registration_number'),
            'tax_identifier' => Tools::getValue('tax_identifier'),
            'ice' => Tools::getValue('ice'),
            'phone' => Tools::getValue('phone'),
            'email' => Tools::getValue('email'),
            'website' => Tools::getValue('website'),
            'address_line1' => Tools::getValue('address_line1'),
            'address_line2' => Tools::getValue('address_line2'),
            'postal_code' => Tools::getValue('postal_code'),
            'id_ts_geo_region' => (int) Tools::getValue('id_ts_geo_region'),
            'id_ts_geo_province' => (int) Tools::getValue('id_ts_geo_province'),
            'id_ts_geo_city' => (int) Tools::getValue('id_ts_geo_city'),
            'latitude' => Tools::getValue('latitude'),
            'longitude' => Tools::getValue('longitude'),
            'status' => (string) Tools::getValue('status'),
            'verification_status' => (string) Tools::getValue('verification_status'),
            'partner_kind' => (string) Tools::getValue('partner_kind', PartnerKind::UNSPECIFIED),
            'active' => (bool) Tools::getValue('active'),
            'external_source' => Tools::getValue('external_source'),
            'external_id' => Tools::getValue('external_id'),
        ];

        /* Scope guard: refuse anything that belongs to a later phase. */
        $forbidden = CooperativeValidator::detectForbiddenFields($data);
        if ($forbidden !== []) {
            $this->errors[] = $this->module->t('Unsupported fields were submitted and rejected.')
                . ' (' . implode(', ', $forbidden) . ')';

            return;
        }

        /* The languages the form drew — the ACTIVE ones. An update rewrites
           only those; a new partner also gets the hidden ones, carrying the
           default language's text (FormLanguages). */
        $translations = [];
        $namesByLang = [];
        foreach (FormLanguages::activeIds() as $idLang) {
            $name = trim((string) Tools::getValue('display_name_' . $idLang, ''));
            $namesByLang[$idLang] = $name;
            $translations[$idLang] = [
                'display_name' => $name,
                'short_description' => trim((string) Tools::getValue('short_description_' . $idLang, '')),
            ];
        }

        $idProvince = (int) $data['id_ts_geo_province'];
        $idCity = (int) $data['id_ts_geo_city'];
        $cityGeography = $idCity > 0 ? $this->geography->cityGeography($idCity) : null;

        $context = [
            'id' => $id,
            'code_taken_by' => $this->repository->idByCode((string) $data['code']),
            'region_exists' => in_array(
                (int) $data['id_ts_geo_region'],
                $this->geography->existingRegionIds(),
                true
            ),
            'province_region_id' => $idProvince > 0 ? $this->geography->provinceRegionId($idProvince) : 0,
            'city_region_id' => $cityGeography !== null ? $cityGeography['region'] : 0,
            'city_province_id' => $cityGeography !== null ? $cityGeography['province'] : 0,
        ];

        foreach (CooperativeValidator::validate($data, $namesByLang, $this->defaultLangId, $context) as $error) {
            $this->errors[] = $this->module->t($error);
        }

        /* External-link uniqueness, reported before the insert fails on the
           unique index so the operator learns WHICH record already claims it. */
        $linkOwner = $this->repository->idByExternalLink($data['external_source'], $data['external_id']);
        if ($linkOwner > 0 && $linkOwner !== $id) {
            $owner = $this->repository->find($linkOwner);
            $this->errors[] = $this->module->t('This external link is already used by partner « %s ».',
                [$owner !== null ? (string) $owner['code'] : ('#' . $linkOwner)]);
        }

        /* Status transitions are checked only when editing an existing record. */
        if ($id > 0) {
            $current = $this->repository->find($id);
            if ($current !== null
                && !CooperativeStatus::canTransition((string) $current['status'], (string) $data['status'])) {
                $this->errors[] = $this->module->t('This status change is not allowed.');
            }
        }

        if ($this->errors !== []) {
            return;
        }

        if ($id <= 0) {
            $translations = FormLanguages::completeNewRecord($translations, $this->defaultLangId);
        }

        $saved = $this->repository->save($id, $data, $translations);

        if ($saved <= 0) {
            $this->errors[] = $this->module->t('The cooperative could not be saved.');

            return;
        }

        $this->confirmations[] = $this->module->t('Cooperative saved.');
    }

    private function processToggle(): void
    {
        $id = (int) Tools::getValue('id_ts_cooperative');
        $active = (bool) Tools::getValue('active');

        if (!$this->repository->setActive($id, $active)) {
            $this->errors[] = $active
                ? $this->module->t('Only an approved cooperative can be activated.')
                : $this->module->t('The cooperative could not be updated.');

            return;
        }

        $this->confirmations[] = $active
            ? $this->module->t('Cooperative activated.')
            : $this->module->t('Cooperative deactivated.');
    }

    /**
     * Archive — this project's replacement for deletion.
     */
    private function processArchive(): void
    {
        $id = (int) Tools::getValue('id_ts_cooperative');
        $current = $this->repository->find($id);

        if ($current === null) {
            $this->errors[] = $this->module->t('This cooperative does not exist.');

            return;
        }

        if (!CooperativeStatus::canTransition((string) $current['status'], CooperativeStatus::ARCHIVED)) {
            $this->errors[] = $this->module->t('This cooperative cannot be archived from its current status.');

            return;
        }

        if (!$this->repository->archive($id)) {
            $this->errors[] = $this->module->t('The cooperative could not be archived.');

            return;
        }

        $this->confirmations[] = $this->module->t('Cooperative archived. No data was deleted.');
    }

    /* ═══════════════════════════ Rendering ═══════════════════════════ */

    public function renderView()
    {
        $idLang = (int) $this->context->language->id;

        $filters = [
            'search' => trim((string) Tools::getValue('filter_search')),
            'region' => (int) Tools::getValue('filter_region'),
            'status' => (string) Tools::getValue('filter_status'),
            'verification' => (string) Tools::getValue('filter_verification'),
            'active' => Tools::getValue('filter_active'),
            'broken_link' => (bool) Tools::getValue('filter_broken_link'),
        ];

        /* One hundred and ninety-six rows arrived in a single table. The
           filters above them were already here; what was missing was a
           floor under the list. */
        $total = $this->repository->countMatching($idLang, $filters);
        $pageCount = max(1, (int) ceil($total / self::PAGE_SIZE));

        /* Out of range is corrected, not refused: a filter that narrows the
           result while page 4 sits in the URL must still show rows. */
        $page = min($pageCount, max(1, (int) Tools::getValue('coop_page', 1)));

        $rows = $this->repository->search(
            $idLang,
            $filters,
            self::PAGE_SIZE,
            ($page - 1) * self::PAGE_SIZE
        );

        /* Each partner's public page — and, for a demonstration partner, an
           employee's preview of the page a visitor may not open (ADR-303). */
        $idEmployee = (int) $this->context->employee->id;

        foreach ($rows as &$row) {
            $idPartner = (int) $row['id_ts_cooperative'];
            $row['is_demo'] = (string) ($row['external_source'] ?? '') === \Twiza\Solidarity\Domain\Cooperative\PublicVisibility::DEMO_MARKER;
            $row['public_url'] = $this->context->link->getModuleLink('twizasolidarity', 'cooperative',
                ['id_cooperative' => $idPartner] + ($row['is_demo']
                    ? \Twiza\Solidarity\Infrastructure\PrestaShop\PartnerPreview::params($idPartner, $idEmployee) : []));
        }
        unset($row);

        /* The ACTIVE languages: no box for the switched-off English. */
        $languages = FormLanguages::forTemplate($this->defaultLangId);

        /* Edit form data */
        $edit = null;
        $editTranslations = [];
        $editLink = ['state' => 'not_linked', 'legacy_name' => ''];
        $editId = (int) Tools::getValue('edit');
        if ($editId > 0) {
            $edit = $this->repository->find($editId);
            if ($edit !== null) {
                $editTranslations = $this->repository->translations($editId);
                $editLink = $this->repository->resolveExternalLink(
                    $edit['external_source'],
                    $edit['external_id']
                );
            }
        }

        $statuses = [];
        foreach (CooperativeStatus::labels() as $value => $label) {
            $statuses[] = ['value' => $value, 'label' => $this->module->t($label)];
        }

        $verifications = [];
        foreach (VerificationStatus::labels() as $value => $label) {
            $verifications[] = ['value' => $value, 'label' => $this->module->t($label)];
        }

        /* The kind is a DECLARATION, so the list opens on the value that says
           nobody has made one — a partner nobody classified must not silently
           acquire a legal form from a dropdown's first entry. */
        $kinds = [];
        foreach (PartnerKind::labels() as $value => $label) {
            $kinds[] = ['value' => $value, 'label' => $this->module->t($label)];
        }

        $sources = [];
        foreach (ExternalLink::knownSources() as $source) {
            $sources[] = ['value' => $source, 'label' => $source];
        }

        $this->context->smarty->assign([
            'ts_cooperatives' => $rows,
            /* SSP-2B — capability administration. Employee-only, one
               capability per submission, and no bulk grant anywhere. */
            'ts_capabilities' => $this->capabilityPanel((int) Tools::getValue('id_ts_cooperative')),
            'ts_role' => $this->rolePanel((int) Tools::getValue('id_ts_cooperative')),
            'ts_facts' => $this->factsPanel((int) Tools::getValue('id_ts_cooperative')),
            'ts_count' => $total,
            'ts_shown' => count($rows),
            'ts_page' => $page,
            'ts_page_count' => $pageCount,
            'ts_page_size' => self::PAGE_SIZE,
            'ts_page_url' => $this->pageUrl($filters),

            /* The table printed `draft` and `unverified` — the words the
               database stores. The catalogues that already fill the filter
               dropdowns can name them, keyed by code so a row can look one
               up and the two can never disagree. */
            'ts_status_labels' => $this->labelMap(CooperativeStatus::labels()),
            'ts_verification_labels' => $this->labelMap(VerificationStatus::labels()),
            'ts_languages' => $languages,
            'ts_default_lang' => $this->defaultLangId,
            'ts_regions' => $this->geography->listRegions($idLang),
            'ts_provinces' => $this->geography->listProvinces($idLang),
            'ts_cities' => $this->geography->listCities($idLang),
            'ts_statuses' => $statuses,
            'ts_verifications' => $verifications,
            'ts_kinds' => $kinds,
            'ts_sources' => $sources,
            'ts_filters' => $filters,
            'ts_edit' => $edit,
            'ts_edit_translations' => $editTranslations,
            'ts_edit_link' => $editLink,
            'ts_show_form' => $edit !== null || Tools::getValue('add') !== false,
            'ts_can_edit' => (bool) $this->access('edit'),
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
            'ts_default_status' => CooperativeStatus::default(),
            'ts_default_verification' => VerificationStatus::default(),
            'ts_default_kind' => PartnerKind::UNSPECIFIED,
        ]);

        return $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/cooperatives.tpl'
        );
    }

    /**
     * A catalogue keyed by code, for a table cell that looks one value up.
     *
     * @param array<string, string> $labels
     *
     * @return array<string, string>
     */
    private function labelMap(array $labels): array
    {
        $out = [];

        foreach ($labels as $value => $label) {
            $out[$value] = $this->module->t($label);
        }

        return $out;
    }

    /**
     * The list URL with every active filter kept, ready for a page number.
     *
     * @param array<string, mixed> $filters
     */
    private function pageUrl(array $filters): string
    {
        $url = self::$currentIndex . '&token=' . $this->token;

        foreach ($filters as $key => $value) {
            /* Only absence is dropped. "0" on the active filter means
               "inactive only", and treating it as empty would silently
               widen the reader's search on the second page. */
            if ($value === '' || $value === null || $value === false) {
                continue;
            }

            $url .= '&filter_' . $key . '=' . urlencode((string) $value);
        }

        return $url;
    }

    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);
        $this->addCSS($this->module->assetUri('views/css/admin.css'));
    }
}
