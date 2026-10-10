<?php
/**
 * TWIZA Universe — geography administration.
 *
 * Regions, provinces/prefectures and cities. No map, no geocoding, no external
 * API (P2.10).
 *
 * Deletion is **guarded**, not absent (ADR-030, refining ADR-026): a record can
 * be deleted only when nothing references it, seeded regions never, and the
 * usage count is re-checked inside the deletion transaction. A referenced record
 * can still only be deactivated.
 *
 * The controller holds no SQL — every read and write goes through
 * GeographyRepository (P2.7).
 *
 * @license Proprietary
 */

use Twiza\Universe\Extension\Partners;
use Twiza\Universe\Geography\Domain\AreaType;
use Twiza\Universe\Geography\Domain\DeletionOutcome;
use Twiza\Universe\Geography\Domain\GeographyValidator;
use Twiza\Universe\Geography\Infrastructure\RegionSeeder;
use Twiza\Universe\Geography\Infrastructure\GeographyRepository;
use Twiza\Universe\Geography\Domain\LocalityKind;
use Twiza\Universe\Geography\Infrastructure\LocalityRepository;
use Twiza\Universe\Infrastructure\FormLanguages;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTwizaGeographyController extends ModuleAdminController
{
    /** @var GeographyRepository */
    private $repository;

    /** @var int */
    private $defaultLangId;

    public function __construct()
    {
        $this->bootstrap = true;
        $this->display = 'view';
        $this->table = 'configuration';
        $this->lang = false;

        parent::__construct();

        $this->repository = new GeographyRepository();
        $this->defaultLangId = (int) Configuration::get('PS_LANG_DEFAULT');
        $this->meta_title = $this->module->t('Geography');
    }

    /** How many cities one page of the list holds. */
    private const CITY_PAGE_SIZE = 50;

    public function initPageHeaderToolbar()
    {
        /* `display = 'view'` titles the page after the ACTION it performs —
           the heading read "Afficher". The screen names itself. */
        $this->page_header_toolbar_title = $this->module->t('Geography');

        $this->page_header_toolbar_btn = [];
        parent::initPageHeaderToolbar();
    }

    public function initToolbar()
    {
        $this->toolbar_btn = [];
    }

    /* ═══════════════════════════ Actions ═══════════════════════════ */

    /**
     * All write actions are POST-only and permission-checked. PrestaShop's
     * AdminController validates the admin token before postProcess() runs.
     */
    public function postProcess()
    {
        $isWrite = Tools::isSubmit('submitTsRegion')
            || Tools::isSubmit('submitTsProvince')
            || Tools::isSubmit('submitTsCity')
            || Tools::isSubmit('submitTsLocality')
            || Tools::isSubmit('submitTsToggle');

        $isDelete = Tools::isSubmit('submitTsDelete');

        if ($isWrite || $isDelete) {
            if (!$this->viewAccess() || !$this->access('edit')) {
                $this->errors[] = $this->module->t('You do not have permission to edit this.');

                return parent::postProcess();
            }

            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $this->errors[] = $this->module->t('This action requires a POST request.');

                return parent::postProcess();
            }
        }

        /* Deletion additionally requires the delete permission and an explicit
           typed confirmation, not merely the edit right. */
        if ($isDelete) {
            if (!$this->access('delete')) {
                $this->errors[] = $this->module->t('You do not have permission to delete this.');

                return parent::postProcess();
            }

            if ((string) Tools::getValue('confirm_delete') !== '1') {
                $this->errors[] = $this->module->t('Deletion was not confirmed.');

                return parent::postProcess();
            }
        }

        if (Tools::isSubmit('submitTsRegion')) {
            $this->processRegion();
        } elseif (Tools::isSubmit('submitTsProvince')) {
            $this->processProvince();
        } elseif (Tools::isSubmit('submitTsCity')) {
            $this->processCity();
        } elseif (Tools::isSubmit('submitTsLocality')) {
            $this->processLocality();
        } elseif (Tools::isSubmit('submitTsToggle')) {
            $this->processToggle();
        } elseif ($isDelete) {
            $this->processTsGeographyDelete();
        }

        return parent::postProcess();
    }

    /**
     * The names the form drew — the ACTIVE languages only. A NEW record also
     * gets the hidden languages, carrying the default language's name; an
     * update leaves them exactly as stored (FormLanguages).
     *
     * @return array<int, string> id_lang => submitted name
     */
    private function submittedNames(string $prefix, bool $isNew = false): array
    {
        $names = [];

        foreach (FormLanguages::activeIds() as $idLang) {
            $names[$idLang] = trim((string) Tools::getValue($prefix . '_' . $idLang, ''));
        }

        return $isNew ? FormLanguages::completeNewRecord($names, $this->defaultLangId) : $names;
    }

    private function processRegion(): void
    {
        $id = (int) Tools::getValue('id_ts_geo_region');
        $code = strtoupper(trim((string) Tools::getValue('code')));
        $names = $this->submittedNames('region_name', $id <= 0);

        if (!GeographyValidator::isValidCode($code)) {
            $this->errors[] = $this->module->t('The region code is invalid. Use 2 to 32 characters: A-Z, 0-9, dash or underscore.');
        }

        if (!GeographyValidator::hasDefaultLanguageName($names, $this->defaultLangId)) {
            $this->errors[] = $this->module->t('A name is required for the store default language.');
        }

        $owner = $this->repository->regionIdByCode($code);
        if ($owner > 0 && $owner !== $id) {
            $this->errors[] = $this->module->t('This code is already used by another region.');
        }

        if ($this->errors !== []) {
            return;
        }

        $saved = $this->repository->saveRegion(
            $id,
            $code,
            (bool) Tools::getValue('active'),
            (int) Tools::getValue('position'),
            $names
        );

        if ($saved <= 0) {
            $this->errors[] = $this->module->t('The region could not be saved.');

            return;
        }

        $this->confirmations[] = $this->module->t('Region saved.');
    }

    private function processProvince(): void
    {
        $id = (int) Tools::getValue('id_ts_geo_province');
        $idRegion = (int) Tools::getValue('id_ts_geo_region');
        $code = strtoupper(trim((string) Tools::getValue('code')));
        $areaType = (string) Tools::getValue('area_type');
        $names = $this->submittedNames('province_name', $id <= 0);

        if (!GeographyValidator::isValidCode($code)) {
            $this->errors[] = $this->module->t('The province code is invalid. Use 2 to 32 characters: A-Z, 0-9, dash or underscore.');
        }

        if (!AreaType::isValid($areaType)) {
            $this->errors[] = $this->module->t('Choose whether this is a province or a prefecture.');
        }

        if (!GeographyValidator::hasDefaultLanguageName($names, $this->defaultLangId)) {
            $this->errors[] = $this->module->t('A name is required for the store default language.');
        }

        foreach (GeographyValidator::validateProvince($idRegion, $this->repository->existingRegionIds()) as $error) {
            $this->errors[] = $this->module->t($error);
        }

        if ($this->errors !== []) {
            return;
        }

        $saved = $this->repository->saveProvince(
            $id,
            $idRegion,
            $code,
            $areaType,
            (bool) Tools::getValue('active'),
            (int) Tools::getValue('position'),
            $names
        );

        if ($saved <= 0) {
            $this->errors[] = $this->module->t('The province could not be saved.');

            return;
        }

        $this->confirmations[] = $this->module->t('Province saved.');
    }

    private function processCity(): void
    {
        $id = (int) Tools::getValue('id_ts_geo_city');
        $idRegion = (int) Tools::getValue('id_ts_geo_region');
        $idProvince = (int) Tools::getValue('id_ts_geo_province');
        $names = $this->submittedNames('city_name', $id <= 0);

        if (!GeographyValidator::hasDefaultLanguageName($names, $this->defaultLangId)) {
            $this->errors[] = $this->module->t('A name is required for the store default language.');
        }

        $provinceRegionId = $idProvince > 0 ? $this->repository->provinceRegionId($idProvince) : null;

        foreach (GeographyValidator::validateCity(
            $idRegion,
            $idProvince > 0 ? $idProvince : null,
            $this->repository->existingRegionIds(),
            $provinceRegionId !== null && $provinceRegionId > 0 ? $provinceRegionId : null
        ) as $error) {
            $this->errors[] = $this->module->t($error);
        }

        $latitude = Tools::getValue('latitude');
        $longitude = Tools::getValue('longitude');

        foreach (GeographyValidator::validateCoordinates($latitude, $longitude) as $error) {
            $this->errors[] = $this->module->t($error);
        }

        if ($this->errors !== []) {
            return;
        }

        $saved = $this->repository->saveCity(
            $id,
            $idRegion,
            $idProvince > 0 ? $idProvince : null,
            (bool) Tools::getValue('active'),
            (int) Tools::getValue('position'),
            $names,
            [
                'code' => Tools::getValue('code'),
                'postal_code' => Tools::getValue('postal_code'),
                'latitude' => $latitude,
                'longitude' => $longitude,
            ]
        );

        if ($saved <= 0) {
            $this->errors[] = $this->module->t('The city could not be saved.');

            return;
        }

        $this->confirmations[] = $this->module->t('City saved.');
    }

    /**
     * ADR-331 — a locality (douar, village, ksar, quarter) under a city.
     */
    private function processLocality(): void
    {
        $id = (int) Tools::getValue('id_ts_geo_locality');
        $idCity = (int) Tools::getValue('loc_city');
        $kind = (string) Tools::getValue('loc_kind');
        $names = $this->submittedNames('locality_name', $id <= 0);
        $localities = new LocalityRepository();

        if (!GeographyValidator::hasDefaultLanguageName($names, $this->defaultLangId)) {
            $this->errors[] = $this->module->t('A name is required for the store default language.');
        }

        if ($idCity < 1 || !$localities->cityExists($idCity)) {
            $this->errors[] = $this->module->t('Choose the city or commune the locality belongs to.');
        }

        if (!LocalityKind::isValid($kind)) {
            $this->errors[] = $this->module->t('Choose what kind of place it is.');
        }

        $latitude = Tools::getValue('loc_latitude');
        $longitude = Tools::getValue('loc_longitude');

        foreach (GeographyValidator::validateCoordinates($latitude, $longitude) as $error) {
            $this->errors[] = $this->module->t($error);
        }

        if ($this->errors !== []) {
            return;
        }

        $saved = $localities->saveLocality($id, $idCity, $kind, (bool) Tools::getValue('loc_active'),
            (int) Tools::getValue('loc_position'), $names,
            $latitude === false ? null : (string) $latitude, $longitude === false ? null : (string) $longitude);

        if ($saved <= 0) {
            $this->errors[] = $this->module->t('The locality could not be saved.');

            return;
        }

        $this->confirmations[] = $this->module->t('Locality saved.');
    }

    /**
     * Enable or disable a geography row.
     *
     * This is the ONLY removal-like operation offered. Disabling a row that is
     * still referenced is allowed and surfaces as a diagnostic warning; deleting
     * it is not offered at all.
     */
    private function processToggle(): void
    {
        $kind = (string) Tools::getValue('kind');
        $id = (int) Tools::getValue('id');
        $active = (bool) Tools::getValue('active');

        if ($id <= 0) {
            $this->errors[] = $this->module->t('Nothing to update.');

            return;
        }

        switch ($kind) {
            case 'region':
                $row = $this->repository->getRegion($id);
                if ($row === null) {
                    $this->errors[] = $this->module->t('This region does not exist.');

                    return;
                }
                $usage = $this->repository->regionUsage($id);
                $ok = $this->repository->saveRegion(
                    $id,
                    (string) $row['code'],
                    $active,
                    (int) $row['position'],
                    $this->repository->getRegionNames($id)
                ) > 0;
                break;

            case 'province':
                $row = $this->repository->getProvince($id);
                if ($row === null) {
                    $this->errors[] = $this->module->t('This province does not exist.');

                    return;
                }
                $usage = $this->repository->provinceUsage($id);
                $ok = $this->repository->saveProvince(
                    $id,
                    (int) $row['id_ts_geo_region'],
                    (string) $row['code'],
                    (string) $row['area_type'],
                    $active,
                    (int) $row['position'],
                    $this->repository->getProvinceNames($id)
                ) > 0;
                break;

            case 'city':
                $row = $this->repository->getCity($id);
                if ($row === null) {
                    $this->errors[] = $this->module->t('This city does not exist.');

                    return;
                }
                $usage = $this->repository->cityUsage($id);
                $ok = $this->repository->saveCity(
                    $id,
                    (int) $row['id_ts_geo_region'],
                    $row['id_ts_geo_province'] !== null ? (int) $row['id_ts_geo_province'] : null,
                    $active,
                    (int) $row['position'],
                    $this->repository->getCityNames($id),
                    [
                        'code' => $row['code'],
                        'postal_code' => $row['postal_code'],
                        'latitude' => $row['latitude'],
                        'longitude' => $row['longitude'],
                    ]
                ) > 0;
                break;

            case 'locality':
                /* ADR-331 — nothing stands on a locality yet. */
                $ok = (new LocalityRepository())->setActive($id, $active);
                $usage = [];
                break;

            default:
                $this->errors[] = $this->module->t('Unknown record type.');

                return;
        }

        if (!$ok) {
            $this->errors[] = $this->module->t('The record could not be updated.');

            return;
        }

        if (!$active && GeographyRepository::isUsed($usage)) {
            $this->warnings[] = $this->module->t('This record is disabled but still referenced. It was not deleted — nothing referencing it was changed.');
        }

        $this->confirmations[] = $active
            ? $this->module->t('Record enabled.')
            : $this->module->t('Record disabled.');
    }

    /**
     * Guarded deletion of an UNUSED reference record (ADR-030).
     *
     * The controller decides nothing about safety — it delegates to the
     * repository, which re-checks usage inside the deletion transaction and
     * reports which of the four outcomes occurred. All this method does is
     * translate that outcome into a message.
     */
    private function processTsGeographyDelete(): void
    {
        $kind = (string) Tools::getValue('kind');
        $id = (int) Tools::getValue('id');

        switch ($kind) {
            case 'province':
                $outcome = $this->repository->deleteProvince($id);
                $label = $this->module->t('Province');
                break;

            case 'city':
                $outcome = $this->repository->deleteCity($id);
                $label = $this->module->t('City');
                break;

            case 'locality':
                /* ADR-331 — nothing references a locality yet: it goes, with its names. */
                if ((new LocalityRepository())->deleteLocality($id)) {
                    $this->confirmations[] = $this->module->t('Locality deleted.');
                } else {
                    $this->errors[] = $this->module->t('This locality does not exist.');
                }

                return;

            case 'region':
                $outcome = $this->repository->deleteRegion($id, RegionSeeder::protectedCodes());
                $label = $this->module->t('Region');
                break;

            default:
                $this->errors[] = $this->module->t('Unknown record type.');

                return;
        }

        switch ($outcome->status()) {
            case DeletionOutcome::DELETED:
                $this->confirmations[] = sprintf(
                    $this->module->t('%s deleted. It was not referenced by anything.'),
                    $label
                );
                break;

            case DeletionOutcome::BLOCKED_IN_USE:
                $parts = [];
                /* « label (count) »: an Arabic count never stands before its noun.
                   A partner module that did not answer has no count to give. */
                foreach ($outcome->blockingDependencies() as $dependency => $count) {
                    $parts[] = $dependency === Partners::UNANSWERED
                        ? $this->module->t($dependency)
                        : $this->module->t($dependency) . ' (' . (int) $count . ')';
                }
                $this->errors[] = sprintf(
                    $this->module->t('%s cannot be deleted: it is still referenced by %s. Disable it instead.'),
                    $label,
                    implode(', ', $parts)
                );
                break;

            case DeletionOutcome::PROTECTED_SEED:
                $this->errors[] = sprintf(
                    $this->module->t('%s "%s" is seeded reference data and cannot be deleted.'),
                    $label,
                    $outcome->detail()
                );
                break;

            case DeletionOutcome::NOT_FOUND:
                $this->errors[] = sprintf($this->module->t('%s not found.'), $label);
                break;

            default:
                $this->errors[] = sprintf(
                    $this->module->t('%s could not be deleted: %s'),
                    $label,
                    $this->module->t($outcome->detail())
                );
        }
    }

    /* ═══════════════════════════ Rendering ═══════════════════════════ */

    public function renderView()
    {
        $idLang = (int) $this->context->language->id;
        $filterRegion = (int) Tools::getValue('filter_region');
        $filterProvince = (int) Tools::getValue('filter_province');

        /* The ACTIVE languages: no box for the switched-off English. */
        $languages = FormLanguages::forTemplate($this->defaultLangId);

        $regions = $this->repository->listRegions($idLang);
        foreach ($regions as &$region) {
            $region['usage'] = $this->repository->regionUsage((int) $region['id_ts_geo_region']);
            $region['is_used'] = GeographyRepository::isUsed($region['usage']);
            $region['names'] = $this->repository->getRegionNames((int) $region['id_ts_geo_region']);
        }
        unset($region);

        $provinces = $this->repository->listProvinces($idLang, $filterRegion);
        foreach ($provinces as &$province) {
            $province['usage'] = $this->repository->provinceUsage((int) $province['id_ts_geo_province']);
            $province['is_used'] = GeographyRepository::isUsed($province['usage']);
        }
        unset($province);

        /* ┌──────────────────────────────────────────────────────────────┐
           │  ONE THOUSAND EIGHT HUNDRED CITIES WERE ARRIVING AT ONCE.     │
           │                                                              │
           │  Sixty thousand pixels of table, no way to search it, and     │
           │  two usage COUNT queries per row — three thousand six hundred │
           │  of them on every load. A page of fifty answers the same      │
           │  questions and asks a hundred.                               │
           └──────────────────────────────────────────────────────────────┘ */
        $citySearch = trim((string) Tools::getValue('filter_city'));
        $cityTotal = $this->repository->countCities(
            $idLang, $filterRegion, $filterProvince, false, $citySearch);
        $cityPages = max(1, (int) ceil($cityTotal / self::CITY_PAGE_SIZE));

        /* Out of range is corrected, not refused: narrowing the filter while
           page 12 sits in the URL must still show cities. */
        $cityPage = min($cityPages, max(1, (int) Tools::getValue('city_page', 1)));

        $cities = $this->repository->listCities(
            $idLang,
            $filterRegion,
            $filterProvince,
            false,
            $citySearch,
            self::CITY_PAGE_SIZE,
            ($cityPage - 1) * self::CITY_PAGE_SIZE
        );

        foreach ($cities as &$city) {
            $city['usage'] = $this->repository->cityUsage((int) $city['id_ts_geo_city']);
            $city['is_used'] = GeographyRepository::isUsed($city['usage']);
        }
        unset($city);

        $areaTypes = [];
        foreach (AreaType::labels() as $value => $label) {
            $areaTypes[] = ['value' => $value, 'label' => $this->module->t($label)];
        }

        $editRegion = null;
        if (($id = (int) Tools::getValue('edit_region')) > 0) {
            $editRegion = $this->repository->getRegion($id);
            if ($editRegion !== null) {
                $editRegion['names'] = $this->repository->getRegionNames($id);
            }
        }

        $editProvince = null;
        if (($id = (int) Tools::getValue('edit_province')) > 0) {
            $editProvince = $this->repository->getProvince($id);
            if ($editProvince !== null) {
                $editProvince['names'] = $this->repository->getProvinceNames($id);
            }
        }

        $editCity = null;
        if (($id = (int) Tools::getValue('edit_city')) > 0) {
            $editCity = $this->repository->getCity($id);
            if ($editCity !== null) {
                $editCity['names'] = $this->repository->getCityNames($id);
            }
        }

        /* ADR-331 — the localities of the province the filter names (all of
           them, up to two hundred, when none is chosen). The form offers the
           cities of that province: a locality is placed after its province. */
        $localities = new LocalityRepository();
        $localityKinds = [];
        foreach (LocalityKind::labels() as $value => $label) {
            $localityKinds[$value] = $this->module->t($label);
        }
        $localityRows = $localities->listLocalities($idLang, $filterProvince);
        foreach ($localityRows as &$row) {
            $row['kind_label'] = $localityKinds[$row['kind']] ?? $row['kind'];
        }
        unset($row);
        $editLocality = null;
        if (($id = (int) Tools::getValue('edit_locality')) > 0) {
            $editLocality = $localities->getLocality($id);
            if ($editLocality !== null) {
                $editLocality['names'] = $localities->getLocalityNames($id);
            }
        }
        $localityProvince = $filterProvince;
        if ($editLocality !== null && $localityProvince < 1) {
            $localityProvince = (int) Db::getInstance()->getValue('SELECT `id_ts_geo_province` FROM `' . _DB_PREFIX_
                . 'ts_geo_city` WHERE `id_ts_geo_city` = ' . (int) $editLocality['id_ts_geo_city']);
        }

        $this->context->smarty->assign([
            'ts_localities' => $localityRows,
            'ts_locality_total' => $localities->countLocalities(),
            'ts_locality_kinds' => $localityKinds,
            'ts_locality_cities' => $localities->citiesOfProvince($localityProvince, $idLang),
            'ts_edit_locality' => $editLocality,
        ]);

        $this->context->smarty->assign([
            /* THE CONTROLLER'S OWN TOKEN, never `$smarty.get.token`.
               A GET form must carry it as a field, and the request's echo
               of it is EMPTY whenever the page was not reached with one in
               the URL — which posts an empty token and drops the employee
               on the invalid-token page. */
            'ts_token' => $this->token,
            'ts_languages' => $languages,
            'ts_default_lang' => $this->defaultLangId,
            'ts_regions' => $regions,
            'ts_provinces' => $provinces,
            'ts_cities' => $cities,
            'ts_city_total' => $cityTotal,
            'ts_city_shown' => count($cities),
            'ts_city_page' => $cityPage,
            'ts_city_pages' => $cityPages,
            'ts_city_page_size' => self::CITY_PAGE_SIZE,
            'ts_city_search' => $citySearch,
            'ts_city_page_url' => $this->cityPageUrl($filterRegion, $filterProvince, $citySearch),
            'ts_area_types' => $areaTypes,
            'ts_filter_region' => $filterRegion,
            'ts_filter_province' => $filterProvince,
            /* 2026-10-10 (« تحسن احترافي »): one filter for the whole screen —
               every province in it, whatever the region chosen, so changing the
               region in the bar narrows the provinces without a reload */
            'ts_all_provinces' => $this->repository->listProvinces($idLang),
            'ts_filter_qs' => http_build_query(array_filter([
                'filter_region' => $filterRegion ?: null,
                'filter_province' => $filterProvince ?: null,
                'filter_city' => $citySearch !== '' ? $citySearch : null,
            ])),
            /* a form opens by itself when it edits a record, or when its save was refused */
            'ts_open' => [
                'region' => $editRegion !== null || (Tools::isSubmit('submitTsRegion') && $this->errors !== []),
                'province' => $editProvince !== null || (Tools::isSubmit('submitTsProvince') && $this->errors !== []),
                'city' => $editCity !== null || (Tools::isSubmit('submitTsCity') && $this->errors !== []),
                'locality' => $editLocality !== null || (Tools::isSubmit('submitTsLocality') && $this->errors !== []),
            ],
            'ts_edit_region' => $editRegion,
            'ts_edit_province' => $editProvince,
            'ts_edit_city' => $editCity,
            'ts_can_edit' => (bool) $this->access('edit'),
            'ts_can_delete' => !!$this->access('delete'),
            'ts_protected_region_codes' => RegionSeeder::protectedCodes(),
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
        ]);

        return $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizauniverse/views/templates/admin/geography.tpl'
        );
    }

    /**
     * The screen's URL with the city filters kept, ready for a page number.
     *
     * A pager that drops the filters returns the reader to page 1 of all
     * 1 803 cities — the one place they had just escaped.
     */
    private function cityPageUrl(int $idRegion, int $idProvince, string $search): string
    {
        $url = self::$currentIndex . '&token=' . $this->token;

        if ($idRegion > 0) {
            $url .= '&filter_region=' . $idRegion;
        }

        if ($idProvince > 0) {
            $url .= '&filter_province=' . $idProvince;
        }

        if ($search !== '') {
            $url .= '&filter_city=' . urlencode($search);
        }

        return $url;
    }

    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);
        $this->addCSS($this->module->assetUri('views/css/admin.css'));
        $this->addJS($this->module->assetUri('views/js/admin-geography.js'));
    }
}
