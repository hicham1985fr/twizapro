<?php
/**
 * TWIZA Solidarity — sales point administration.
 *
 * Sales points, their capabilities, geography, weekly opening hours, storage
 * locations, and the default fulfilment configuration.
 *
 * There is **no delete button for a sales point** — archiving is the removal
 * operation (ADR-036). An unused storage location may be guarded-deleted.
 *
 * The controller holds no SQL: every read and write goes through
 * SalesPointRepository, GeographyRepository and DefaultFulfilmentService.
 *
 * @license Proprietary
 */

use Twiza\Solidarity\Application\SalesPoint\DefaultFulfilmentService;
use Twiza\Solidarity\Domain\Geography\DeletionOutcome;
use Twiza\Solidarity\Domain\Kiosk\KioskDeviceStatus;
use Twiza\Solidarity\Domain\SalesPoint\Capabilities;
use Twiza\Solidarity\Domain\SalesPoint\LocationType;
use Twiza\Solidarity\Domain\SalesPoint\OpeningHours;
use Twiza\Solidarity\Domain\SalesPoint\PointType;
use Twiza\Solidarity\Domain\SalesPoint\SalesPointStatus;
use Twiza\Solidarity\Domain\SalesPoint\SalesPointValidator;
use Twiza\Solidarity\Domain\SalesPoint\SellableEligibility;
use Twiza\Solidarity\Infrastructure\Persistence\GeographyRepository;
use Twiza\Solidarity\Infrastructure\Persistence\KioskDeviceRepository;
use Twiza\Solidarity\Domain\SalesPoint\SalesPointAuthorization;
use Twiza\Solidarity\Infrastructure\Persistence\SalesPointAuthorizationRepository;
use Twiza\Solidarity\Infrastructure\Persistence\SalesPointRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\FormLanguages;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsSalesPointsController extends ModuleAdminController
{
    /** @var SalesPointRepository */
    private $repository;

    /** @var GeographyRepository */
    private $geography;

    /** @var DefaultFulfilmentService */
    private $defaults;

    /** @var int */
    private $defaultLangId;

    public function __construct()
    {
        $this->bootstrap = true;
        $this->display = 'view';
        $this->table = 'configuration';
        $this->lang = false;

        parent::__construct();

        $this->repository = new SalesPointRepository();
        $this->geography = new GeographyRepository();
        $this->defaults = new DefaultFulfilmentService($this->repository);
        $this->defaultLangId = (int) Configuration::get('PS_LANG_DEFAULT');
        $this->meta_title = $this->module->t('Sales points');
    }

    public function initPageHeaderToolbar()
    {
        $this->page_header_toolbar_btn = [];

        /* `display = 'view'` titles the page after the ACTION it performs —
           the heading read "Afficher". The screen names itself. */
        $this->page_header_toolbar_title = $this->module->t('Sales points');

        parent::initPageHeaderToolbar();
    }

    public function initToolbar()
    {
        $this->toolbar_btn = [];
    }

    /* ═══════════════════════════ Actions ═══════════════════════════ */

    public function postProcess()
    {
        $writeActions = [
            'submitTsSalesPoint',
            'submitTsSalesPointToggle',
            'submitTsSalesPointStatus',
            'submitTsSalesPointArchive',
            'submitTsSalesPointHours',
            'submitTsLocation',
            'submitTsLocationToggle',
            'submitTsDefaultFulfilment',
            'submitTsKioskDevice',
            'submitTsKioskDeviceStatus',
            'submitTsSalesPointGrant',
            'submitTsSalesPointRevoke',
        ];

        $isWrite = false;
        foreach ($writeActions as $action) {
            if (Tools::isSubmit($action)) {
                $isWrite = true;
                break;
            }
        }

        $isDelete = Tools::isSubmit('submitTsLocationDelete');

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

        if (Tools::isSubmit('submitTsSalesPoint')) {
            $this->processTsSalesPointSave();
        } elseif (Tools::isSubmit('submitTsSalesPointToggle')) {
            $this->processToggle();
        } elseif (Tools::isSubmit('submitTsSalesPointStatus')) {
            $this->processTsSalesPointStatus();
        } elseif (Tools::isSubmit('submitTsSalesPointArchive')) {
            $this->processArchive();
        } elseif (Tools::isSubmit('submitTsSalesPointHours')) {
            $this->processHours();
        } elseif (Tools::isSubmit('submitTsLocation')) {
            $this->processLocation();
        } elseif (Tools::isSubmit('submitTsLocationToggle')) {
            $this->processLocationToggle();
        } elseif ($isDelete) {
            $this->processLocationDelete();
        } elseif (Tools::isSubmit('submitTsDefaultFulfilment')) {
            $this->processDefaultFulfilment();
        } elseif (Tools::isSubmit('submitTsKioskDevice')) {
            $this->processKioskDevice();
        } elseif (Tools::isSubmit('submitTsKioskDeviceStatus')) {
            $this->processKioskDeviceStatus();
        } elseif (Tools::isSubmit('submitTsSalesPointGrant')) {
            $this->processSalesPointGrant();
        } elseif (Tools::isSubmit('submitTsSalesPointRevoke')) {
            $this->processSalesPointRevoke();
        }

        return parent::postProcess();
    }

    private function processTsSalesPointSave(): void
    {
        $id = (int) Tools::getValue('id_ts_sales_point');

        $data = [
            'code' => strtoupper(trim((string) Tools::getValue('code'))),
            'point_type' => (string) Tools::getValue('point_type'),
            'legal_name' => Tools::getValue('legal_name'),
            'phone' => Tools::getValue('phone'),
            'email' => Tools::getValue('email'),
            'address_line1' => Tools::getValue('address_line1'),
            'address_line2' => Tools::getValue('address_line2'),
            'postal_code' => Tools::getValue('postal_code'),
            'id_ts_geo_region' => (int) Tools::getValue('id_ts_geo_region'),
            'id_ts_geo_province' => (int) Tools::getValue('id_ts_geo_province'),
            'id_ts_geo_city' => (int) Tools::getValue('id_ts_geo_city'),
            'latitude' => Tools::getValue('latitude'),
            'longitude' => Tools::getValue('longitude'),
            'timezone' => trim((string) Tools::getValue('timezone')),
            'status' => (string) Tools::getValue('status'),
            'active' => (bool) Tools::getValue('active'),
        ];

        foreach (Capabilities::all() as $capability) {
            $data[$capability] = (bool) Tools::getValue($capability);
        }

        $forbidden = SalesPointValidator::detectForbiddenFields($data);
        if ($forbidden !== []) {
            $this->errors[] = $this->module->t('Unsupported fields were submitted and rejected.')
                . ' (' . implode(', ', $forbidden) . ')';

            return;
        }

        /* The languages the form drew — the ACTIVE ones. An update rewrites
           only those; a new point also gets the hidden ones, carrying the
           default language's text (FormLanguages). */
        $translations = [];
        $namesByLang = [];
        foreach (FormLanguages::activeIds() as $idLang) {
            $name = trim((string) Tools::getValue('name_' . $idLang, ''));
            $namesByLang[$idLang] = $name;
            $translations[$idLang] = [
                'name' => $name,
                'short_description' => trim((string) Tools::getValue('short_description_' . $idLang, '')),
                'customer_instructions' => trim((string) Tools::getValue('customer_instructions_' . $idLang, '')),
            ];
        }

        if ($id <= 0) {
            $translations = FormLanguages::completeNewRecord($translations, $this->defaultLangId);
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

        foreach (SalesPointValidator::validate($data, $namesByLang, $this->defaultLangId, $context) as $error) {
            $this->errors[] = $this->module->t($error);
        }

        if ($id > 0) {
            $current = $this->repository->find($id);

            if ($current !== null
                && !SalesPointStatus::canTransition((string) $current['status'], (string) $data['status'])) {
                $this->errors[] = $this->module->t('This status change is not allowed.');
            }

            /* Losing can_store_stock while locations exist would orphan them. */
            if ($current !== null
                && (int) $current[Capabilities::CAN_STORE_STOCK] === 1
                && empty($data[Capabilities::CAN_STORE_STOCK])) {
                $usage = $this->repository->salesPointUsage($id);
                if ((int) $usage['storage_locations'] > 0) {
                    $this->errors[] = sprintf(
                        $this->module->t('Storage capability cannot be removed: %d storage location(s) still exist. Remove them first.'),
                        (int) $usage['storage_locations']
                    );
                }
            }

            /* The configured default must not silently stop being valid. */
            if ($this->defaults->isDefault($id)) {
                $wouldBeActive = !empty($data['active']) && SalesPointStatus::canBeActive((string) $data['status']);
                if (!$wouldBeActive || empty($data[Capabilities::CAN_FULFILL_ORDERS])) {
                    $this->errors[] = $this->module->t('This sales point is the default fulfilment point. Choose another default, or clear the setting, before changing this.');
                }
            }
        }

        if ($this->errors !== []) {
            return;
        }

        $saved = $this->repository->save($id, $data, $translations);

        if ($saved <= 0) {
            $this->errors[] = $this->module->t('The sales point could not be saved.');

            return;
        }

        $this->confirmations[] = $this->module->t('Sales point saved.');
    }

    private function processToggle(): void
    {
        $id = (int) Tools::getValue('id_ts_sales_point');
        $active = (bool) Tools::getValue('active');

        if (!$active && $this->defaults->blocksStatusChange($id)) {
            $this->errors[] = $this->module->t('This sales point is the default fulfilment point. Choose another default, or clear the setting, before deactivating it.');

            return;
        }

        if (!$this->repository->setActive($id, $active)) {
            $this->errors[] = $active
                ? $this->module->t('Only a sales point whose status is "active" may be activated.')
                : $this->module->t('The sales point could not be updated.');

            return;
        }

        $this->confirmations[] = $active
            ? $this->module->t('Sales point activated.')
            : $this->module->t('Sales point deactivated.');
    }

    private function processTsSalesPointStatus(): void
    {
        $id = (int) Tools::getValue('id_ts_sales_point');
        $status = (string) Tools::getValue('status');

        if ($status !== SalesPointStatus::ACTIVE && $this->defaults->blocksStatusChange($id)) {
            $this->errors[] = $this->module->t('This sales point is the default fulfilment point. Choose another default, or clear the setting, before changing its status.');

            return;
        }

        if (!$this->repository->changeStatus($id, $status)) {
            $this->errors[] = $this->module->t('This status change is not allowed.');

            return;
        }

        $this->confirmations[] = $this->module->t('Status updated.');
    }

    private function processArchive(): void
    {
        $id = (int) Tools::getValue('id_ts_sales_point');
        $current = $this->repository->find($id);

        if ($current === null) {
            $this->errors[] = $this->module->t('This sales point does not exist.');

            return;
        }

        if ($this->defaults->blocksStatusChange($id)) {
            $this->errors[] = $this->module->t('This sales point is the default fulfilment point. Choose another default, or clear the setting, before archiving it.');

            return;
        }

        if (!SalesPointStatus::canTransition((string) $current['status'], SalesPointStatus::ARCHIVED)) {
            $this->errors[] = $this->module->t('This sales point cannot be archived from its current status.');

            return;
        }

        if (!$this->repository->archive($id)) {
            $this->errors[] = $this->module->t('The sales point could not be archived.');

            return;
        }

        $this->confirmations[] = $this->module->t('Sales point archived. No data was deleted.');
    }

    private function processHours(): void
    {
        $id = (int) Tools::getValue('id_ts_sales_point');

        if ($this->repository->find($id) === null) {
            $this->errors[] = $this->module->t('This sales point does not exist.');

            return;
        }

        $rows = [];
        foreach (OpeningHours::weekdays() as $weekday) {
            $rows[] = [
                'weekday' => $weekday,
                'is_closed' => (bool) Tools::getValue('closed_' . $weekday),
                'opens_at' => trim((string) Tools::getValue('opens_' . $weekday, '')) ?: null,
                'closes_at' => trim((string) Tools::getValue('closes_' . $weekday, '')) ?: null,
            ];
        }

        foreach (OpeningHours::validateWeek($rows) as $error) {
            $this->errors[] = $this->module->t($error);
        }

        if ($this->errors !== []) {
            return;
        }

        if (!$this->repository->saveHours($id, $rows)) {
            $this->errors[] = $this->module->t('The opening hours could not be saved.');

            return;
        }

        $this->confirmations[] = $this->module->t('Opening hours saved.');
    }

    /**
     * Register a machine, or correct one already registered.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  THE KEY IS WRITTEN ONCE AND NEVER REWRITTEN.                      │
     * │                                                                    │
     * │  A cart context stores the device KEY. Renaming it would silently  │
     * │  detach every context that machine ever served from the row that   │
     * │  explains it — the edit would look like a tidy-up and behave like  │
     * │  a deletion. So an existing device's key is not read from the      │
     * │  form at all; the field is shown disabled and ignored if posted.   │
     * └────────────────────────────────────────────────────────────────────┘
     */
    private function processKioskDevice(): void
    {
        $id = (int) Tools::getValue('id_ts_kiosk_device');
        $idSalesPoint = (int) Tools::getValue('device_id_ts_sales_point');
        $label = trim((string) Tools::getValue('device_label'));

        if ($idSalesPoint < 1) {
            $this->errors[] = $this->module->t('A kiosk must stand in a sales point.');

            return;
        }

        if ($label === '') {
            $this->errors[] = $this->module->t('A kiosk needs a name somebody can say out loud.');

            return;
        }

        $data = [
            'id_ts_sales_point' => $idSalesPoint,
            'label' => $label,
            'device_status' => (string) Tools::getValue('device_status', KioskDeviceStatus::default()),
            'active' => (int) Tools::getValue('device_active', 0),
        ];

        if ($id < 1) {
            /* ── THE KEY IS GENERATED, NOT TYPED ──
               A human-chosen key becomes « kiosk1 » in two showrooms, and the
               second one silently fails the unique index — or worse, succeeds
               somewhere the check is missing and two machines share an
               identity on the contexts they served. */
            $key = 'KD-' . strtoupper(bin2hex(random_bytes(8)));
            $data['device_key'] = $key;
        }

        $devices = new KioskDeviceRepository();
        $saved = $devices->save($id, $data);

        if ($saved < 1) {
            $this->errors[] = $this->module->t('The kiosk could not be saved.');

            return;
        }

        $this->confirmations[] = $id < 1
            ? sprintf($this->module->t('Kiosk registered. Its key is %1$s — set it on the machine itself.'),
                (string) $data['device_key'])
            : $this->module->t('Kiosk updated.');
    }

    /**
     * Put a machine into service, take it out, or retire it.
     *
     * Separate from the save, because it is a different act: editing a label
     * is housekeeping and changing a status stops or starts a machine selling.
     * A screen that did both behind one button would make the second happen by
     * accident.
     *
     * RETIRING IS NOT DELETING. The row stays so that every context the
     * machine ever served keeps resolving to something that explains it.
     */
    private function processKioskDeviceStatus(): void
    {
        $id = (int) Tools::getValue('id_ts_kiosk_device');
        $status = (string) Tools::getValue('device_status');

        if (!KioskDeviceStatus::isValid($status)) {
            $this->errors[] = $this->module->t('That kiosk status does not exist.');

            return;
        }

        $devices = new KioskDeviceRepository();
        $device = $devices->findById($id);

        if ($device === null) {
            $this->errors[] = $this->module->t('No such kiosk.');

            return;
        }

        $saved = $devices->save($id, [
            'id_ts_sales_point' => (int) $device['id_ts_sales_point'],
            'label' => (string) $device['label'],
            'device_status' => $status,
            /* Only `active` may carry active = 1, and the repository enforces
               it again: a suspended machine that stayed flagged active is two
               answers to one question. */
            'active' => KioskDeviceStatus::canBeActive($status) ? 1 : 0,
        ]);

        if ($saved < 1) {
            $this->errors[] = $this->module->t('The kiosk status could not be changed.');

            return;
        }

        $this->confirmations[] = $this->module->t('Kiosk status changed.');
    }
    private function processLocation(): void
    {
        $id = (int) Tools::getValue('id_ts_storage_location');
        $idPoint = (int) Tools::getValue('id_ts_sales_point');
        $point = $this->repository->find($idPoint);

        if ($point === null) {
            $this->errors[] = $this->module->t('This sales point does not exist.');

            return;
        }

        $data = [
            'code' => strtoupper(trim((string) Tools::getValue('location_code'))),
            'location_type' => (string) Tools::getValue('location_type'),
            'active' => (bool) Tools::getValue('location_active'),
        ];

        $forbidden = SalesPointValidator::detectForbiddenFields($data);
        if ($forbidden !== []) {
            $this->errors[] = $this->module->t('Unsupported fields were submitted and rejected.');

            return;
        }

        /* The ACTIVE languages, as drawn; the hidden ones only on creation,
           from the default language (FormLanguages). */
        $names = [];
        $descriptions = [];
        foreach (FormLanguages::activeIds() as $idLang) {
            $names[$idLang] = trim((string) Tools::getValue('location_name_' . $idLang, ''));
            $descriptions[$idLang] = trim((string) Tools::getValue('location_description_' . $idLang, ''));
        }

        if ($id <= 0) {
            $names = FormLanguages::completeNewRecord($names, $this->defaultLangId);
            $descriptions = FormLanguages::completeNewRecord($descriptions, $this->defaultLangId);
        }

        $context = [
            'id' => $id,
            'code_taken_by' => $this->repository->locationIdByCode($idPoint, (string) $data['code']),
            'point_can_store_stock' => (int) $point[Capabilities::CAN_STORE_STOCK] === 1,
            'point_is_archived' => SalesPointStatus::isArchived((string) $point['status']),
        ];

        foreach (SalesPointValidator::validateLocation($data, $names, $this->defaultLangId, $context) as $error) {
            $this->errors[] = $this->module->t($error);
        }

        if ($this->errors !== []) {
            return;
        }

        $saved = $this->repository->saveLocation(
            $id,
            $idPoint,
            (string) $data['code'],
            (string) $data['location_type'],
            (bool) $data['active'],
            (int) Tools::getValue('location_position'),
            $names,
            $descriptions
        );

        if ($saved <= 0) {
            $this->errors[] = $this->module->t('The storage location could not be saved.');

            return;
        }

        $this->confirmations[] = $this->module->t('Storage location saved.');
    }

    private function processLocationToggle(): void
    {
        $id = (int) Tools::getValue('id_ts_storage_location');
        $location = $this->repository->findLocation($id);

        if ($location === null) {
            $this->errors[] = $this->module->t('This storage location does not exist.');

            return;
        }

        $active = (bool) Tools::getValue('location_active');

        $saved = $this->repository->saveLocation(
            $id,
            (int) $location['id_ts_sales_point'],
            (string) $location['code'],
            (string) $location['location_type'],
            $active,
            (int) $location['position'],
            $this->repository->locationNames($id)
        );

        if ($saved <= 0) {
            $this->errors[] = $this->module->t('The storage location could not be updated.');

            return;
        }

        $this->confirmations[] = $active
            ? $this->module->t('Record enabled.')
            : $this->module->t('Record disabled.');
    }

    private function processLocationDelete(): void
    {
        $id = (int) Tools::getValue('id_ts_storage_location');
        $outcome = $this->repository->deleteLocation($id);

        switch ($outcome->status()) {
            case DeletionOutcome::DELETED:
                $this->confirmations[] = $this->module->t('Storage location deleted. It was not referenced by anything.');
                break;

            case DeletionOutcome::BLOCKED_IN_USE:
                $parts = [];
                foreach ($outcome->blockingDependencies() as $dependency => $count) {
                    $parts[] = $count . ' ' . $this->module->t($dependency);
                }
                $this->errors[] = sprintf(
                    $this->module->t('Storage location cannot be deleted: it is still referenced by %s. Disable it instead.'),
                    implode(', ', $parts)
                );
                break;

            case DeletionOutcome::NOT_FOUND:
                $this->errors[] = $this->module->t('This storage location does not exist.');
                break;

            default:
                $this->errors[] = sprintf(
                    $this->module->t('The storage location could not be deleted: %s'),
                    $outcome->detail()
                );
        }
    }

    private function processDefaultFulfilment(): void
    {
        $id = (int) Tools::getValue('default_sales_point');

        if ($id <= 0) {
            $this->defaults->clear();
            $this->confirmations[] = $this->module->t('Default fulfilment point cleared.');

            return;
        }

        switch ($this->defaults->set($id)) {
            case DefaultFulfilmentService::OK:
                $this->confirmations[] = $this->module->t('Default fulfilment point updated.');
                break;

            case DefaultFulfilmentService::NOT_FOUND:
                $this->errors[] = $this->module->t('This sales point does not exist.');
                break;

            case DefaultFulfilmentService::NOT_ACTIVE:
                $this->errors[] = $this->module->t('The default fulfilment point must be active.');
                break;

            case DefaultFulfilmentService::CANNOT_FULFIL:
                $this->errors[] = $this->module->t('The default fulfilment point must be able to fulfil orders.');
                break;

            default:
                $this->errors[] = $this->module->t('The default fulfilment point could not be set.');
        }
    }

    /* ═══════════════════════════ Rendering ═══════════════════════════ */

    /**
     * Give somebody the right to work in this building.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  UNTIL THIS SCREEN EXISTED, THE ONLY WAY WAS A COMMAND LINE.     │
     * │                                                                  │
     * │  The table, the repository, the domain rules and four integrity  │
     * │  checks all shipped with P17-D6. The screen did not — so every   │
     * │  grant had to be written by somebody with shell access, and the  │
     * │  `granted_by_employee` column recorded whoever that was.         │
     * │                                                                  │
     * │  Closing the selling gate made that untenable: every counter now │
     * │  needs a grant before its first sale.                            │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * GRANTING IS AN ADMINISTRATIVE ACT, so it needs an administrative
     * profile — never a sales-point authorization of one's own, which would
     * let an operator widen their own reach. `mayAdminister()` is the domain's
     * word for that, asked here rather than re-derived.
     */
    private function processSalesPointGrant(): void
    {
        if (!$this->maySeeAndAdministerAuthorizations()) {
            $this->errors[] = $this->module->t('Your profile cannot administer sales-point access.');

            return;
        }

        $idPoint = (int) Tools::getValue('id_ts_sales_point');
        $idEmployee = (int) Tools::getValue('grant_id_employee');

        if ($idPoint < 1 || $idEmployee < 1) {
            $this->errors[] = $this->module->t('Choose both a sales point and an employee.');

            return;
        }

        $authorizations = new SalesPointAuthorizationRepository();

        if ($authorizations->isAuthorized($idEmployee, $idPoint)) {
            $this->errors[] = $this->module->t('That employee is already authorized here.');

            return;
        }

        /* The grantor is the signed-in employee, taken from the context and
           never from the form: a request that could name its own grantor is a
           request that can forge the only column this table exists to keep. */
        $grantedBy = (int) $this->context->employee->id;

        $id = $authorizations->grant($idEmployee, $idPoint, $grantedBy,
            trim((string) Tools::getValue('grant_note')));

        if ($id < 1) {
            $this->errors[] = $this->module->t('The authorization could not be saved.');

            return;
        }

        $this->confirmations[] = $this->module->t('Authorization granted.');
    }

    /**
     * Take it back, with a reason and a named revoker.
     *
     * The row is not deleted. `revoked_at`, `revoked_by_employee` and
     * `revoke_reason` are what make a withdrawal answerable later, and a
     * deleted row answers nothing.
     */
    private function processSalesPointRevoke(): void
    {
        if (!$this->maySeeAndAdministerAuthorizations()) {
            $this->errors[] = $this->module->t('Your profile cannot administer sales-point access.');

            return;
        }

        /* The PAIR, not a row id: `revoke()` finds the live row through
           `active_pair_key`, which is the same index that makes a second
           live grant impossible. Naming a row id here would let a stale
           form withdraw a grant that had already been replaced. */
        $idPoint = (int) Tools::getValue('id_ts_sales_point');
        $idEmployee = (int) Tools::getValue('revoke_id_employee');
        $reason = trim((string) Tools::getValue('revoke_reason'));

        if ($idPoint < 1 || $idEmployee < 1) {
            $this->errors[] = $this->module->t('No authorization was named.');

            return;
        }

        if ($reason === '') {
            $this->errors[] = $this->module->t('Say why the access is being withdrawn.');

            return;
        }

        $done = (new SalesPointAuthorizationRepository())->revoke(
            $idEmployee, $idPoint, (int) $this->context->employee->id, $reason);

        if (!$done) {
            $this->errors[] = $this->module->t('The authorization could not be withdrawn.');

            return;
        }

        $this->confirmations[] = $this->module->t('Authorization withdrawn.');
    }

    /**
     * May the signed-in employee administer authorizations at all?
     *
     * `edit` on this tab is the capability, so an employee who may change a
     * sales point may also say who works in it — and one who may only read
     * the screen may do neither.
     */
    private function maySeeAndAdministerAuthorizations(): bool
    {
        return SalesPointAuthorization::mayAdminister(
            (bool) $this->context->employee->isSuperAdmin(),
            (bool) $this->access('edit')
        );
    }

    public function renderView()
    {
        $idLang = (int) $this->context->language->id;

        $filters = [
            'search' => trim((string) Tools::getValue('filter_search')),
            'type' => (string) Tools::getValue('filter_type'),
            'region' => (int) Tools::getValue('filter_region'),
            'status' => (string) Tools::getValue('filter_status'),
            'active' => Tools::getValue('filter_active'),
            'capability' => (string) Tools::getValue('filter_capability'),
            'default_only' => (bool) Tools::getValue('filter_default_only'),
        ];

        $defaultId = $this->defaults->currentId();
        $rows = $this->repository->search($idLang, $filters, $defaultId);

        foreach ($rows as &$row) {
            $row['is_default'] = (int) $row['id_ts_sales_point'] === $defaultId;
            $enabled = [];
            foreach (Capabilities::all() as $capability) {
                if ((int) $row[$capability] === 1) {
                    $enabled[] = $this->module->t(Capabilities::labels()[$capability]);
                }
            }
            $row['capability_summary'] = implode(' · ', $enabled);
        }
        unset($row);

        /* The ACTIVE languages: no box for the switched-off English. */
        $languages = FormLanguages::forTemplate($this->defaultLangId);

        $edit = null;
        $editTranslations = [];
        $editHours = [];
        $editLocations = [];
        $editId = (int) Tools::getValue('edit');
        if ($editId > 0) {
            $edit = $this->repository->find($editId);
            if ($edit !== null) {
                $editTranslations = $this->repository->translations($editId);
                $editHours = $this->repository->hours($editId);
                $editLocations = $this->repository->locations($editId, $idLang);
                foreach ($editLocations as &$location) {
                    $location['usage'] = $this->repository->locationUsage((int) $location['id_ts_storage_location']);
                    $location['is_used'] = GeographyRepository::isUsed($location['usage']);

                    /* Both keys are DERIVED for display. Neither is stored:
                       there is no is_sellable column (ADR-035, ADR-040).
                       They are named apart because they answer different
                       questions — see SellableEligibility. */
                    $location['sellable_by_type'] = LocationType::isSellable((string) $location['location_type']);
                    $location['sellable_eligible_now'] = SellableEligibility::isEligible(
                        (string) $location['location_type'],
                        (int) $location['active'] === 1,
                        (int) $edit['active'] === 1,
                        (int) $edit[Capabilities::CAN_STORE_STOCK] === 1
                    );
                }
                unset($location);
            }
        }

        $editLocation = null;
        $editLocationId = (int) Tools::getValue('edit_location');
        if ($editLocationId > 0) {
            $editLocation = $this->repository->findLocation($editLocationId);
            if ($editLocation !== null) {
                $editLocation['names'] = $this->repository->locationNames($editLocationId);
            }
        }

        $this->context->smarty->assign([
            'ts_sales_points' => $rows,
            'ts_count' => count($rows),
            'ts_languages' => $languages,
            'ts_default_lang' => $this->defaultLangId,
            'ts_regions' => $this->geography->listRegions($idLang),
            'ts_provinces' => $this->geography->listProvinces($idLang),
            'ts_cities' => $this->geography->listCities($idLang),
            'ts_point_types' => $this->options(PointType::labels()),
            'ts_statuses' => $this->options(SalesPointStatus::labels()),
            /* The SAME words the pickers above the table use. The table
               was printing the stored value — `shop`, `depot`, `active` —
               two inches under a filter that already said «معرض» and
               «مفعَّل», so the screen taught one vocabulary and listed
               another. A dictionary, because a row looks its own value
               up; the list stays for the pickers, which iterate. */
            'ts_point_type_labels' => $this->translated(PointType::labels()),
            'ts_status_labels' => $this->translated(SalesPointStatus::labels()),
            'ts_location_types' => $this->options(LocationType::labels()),
            'ts_capabilities' => $this->options(Capabilities::labels()),
            'ts_capability_dependencies' => Capabilities::dependencies(),
            /* Form presets only. Passed to the browser so the create form can
               tick boxes on request; never read when deciding what a saved
               point may do (ADR-034, ADR-040). */
            'ts_type_presets' => $this->typePresets(),
            'ts_weekdays' => $this->options(OpeningHours::labels()),
            'ts_filters' => $filters,
            'ts_edit' => $edit,
            'ts_edit_translations' => $editTranslations,
            'ts_edit_hours' => $editHours,
            'ts_edit_locations' => $editLocations,
            /* P18 — the machines standing in the point being edited. Only
               when one IS being edited: a kiosk belongs to a showroom, and
               a flat list of every device in the country is a page nobody
               opens to do anything. */
            'ts_edit_devices' => $edit === null ? [] : (new KioskDeviceRepository())
                ->search((int) $edit['id_ts_sales_point']),
            'ts_device_statuses' => $this->options(KioskDeviceStatus::labels()),
            /* A flat map as well as the option list: the table prints one
               status and a list of {value,label} pairs cannot be indexed
               by value in Smarty, which is how the badge shipped reading
               `retired` in an Arabic page. */
            'ts_device_status_labels' => array_map(function (string $label): string {
                return $this->module->t($label);
            }, KioskDeviceStatus::labels()),
            'ts_device_default_status' => KioskDeviceStatus::default(),
            /* ── WHO MAY WORK IN THE POINT BEING EDITED (P17-D6) ──
               Loaded only when one IS being edited, like the kiosks above: an
               authorization belongs to a building, and a national list of
               every grant is a page nobody opens to do anything.

               `operators` is the LIVE grants with the employee's name beside
               them; `candidates` is every active employee, so the form can
               offer a choice without the screen having to know what a
               profile means. */
            'ts_edit_operators' => $edit === null ? [] : (new SalesPointAuthorizationRepository())
                ->operatorsFor((int) $edit['id_ts_sales_point']),
            'ts_grant_candidates' => $edit === null ? [] : (new SalesPointAuthorizationRepository())
                ->grantCandidatesFor((int) $edit['id_ts_sales_point']),
            'ts_may_administer_access' => $this->maySeeAndAdministerAuthorizations(),
            'ts_edit_location' => $editLocation,
            'ts_show_form' => $edit !== null || Tools::getValue('add') !== false,
            'ts_default_id' => $defaultId,
            'ts_default_point' => $this->defaults->current(),
            'ts_default_status' => SalesPointStatus::default(),
            'ts_default_type' => PointType::default(),
            'ts_main_code' => SalesPointRepository::MAIN_LOCATION_CODE,
            'ts_can_edit' => (bool) $this->access('edit'),
            'ts_can_delete' => !!$this->access('delete'),
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
        ]);

        return $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/salespoints.tpl'
        );
    }

    /**
     * @param array<string|int, string> $labels
     *
     * @return array<int, array{value:string|int, label:string}>
     */
    /**
     * The same labels, keyed by the value a row carries.
     *
     * A caller that is drawing ONE value cannot iterate a list of pairs
     * to find it. Kept beside `options()` and fed from the same
     * `labels()` source, so the picker and the row can never disagree.
     *
     * @param array<string, string> $labels
     *
     * @return array<string, string>
     */
    private function translated(array $labels): array
    {
        $out = [];

        foreach ($labels as $value => $label) {
            $out[(string) $value] = $this->module->t($label);
        }

        return $out;
    }

    private function options(array $labels): array
    {
        $out = [];

        foreach ($labels as $value => $label) {
            $out[] = ['value' => $value, 'label' => $this->module->t($label)];
        }

        return $out;
    }

    /**
     * Capability presets, by point type, for the create form only.
     *
     * This is the *only* place the module reads a point type alongside
     * capabilities, and it is a convenience for the operator filling the form.
     * The value never reaches a decision: `processTsSalesPointSave()` builds the capability
     * set from the submitted checkboxes via `Capabilities::fromArray($data)`,
     * and nothing re-consults the type afterwards (ADR-034, ADR-040).
     *
     * @return array<string, array<string, bool>>
     */
    private function typePresets(): array
    {
        $presets = [];

        foreach (PointType::all() as $type) {
            $presets[$type] = PointType::suggestedCapabilities($type);
        }

        return $presets;
    }

    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);
        $this->addCSS($this->module->assetUri('views/css/admin.css'));
    }
}
