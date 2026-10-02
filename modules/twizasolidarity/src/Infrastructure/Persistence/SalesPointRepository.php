<?php
/**
 * TWIZA Solidarity — sales point and storage location persistence.
 *
 * ALL sales-point SQL lives here. Controllers never write SQL.
 *
 * There is no hard delete for a sales point in normal CRUD: `archive()` is the
 * removal operation (ADR-036). A guarded delete exists only for a never-used
 * draft, and is reachable from the fixture-cleanup path.
 *
 * Multi-table writes (point + translations + hours + the MAIN location) run in a
 * single transaction, so a half-created sales point cannot exist.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Geography\DeletionOutcome;
use Twiza\Solidarity\Domain\SalesPoint\Capabilities;
use Twiza\Solidarity\Domain\SalesPoint\LocationType;
use Twiza\Solidarity\Domain\SalesPoint\OpeningHours;
use Twiza\Solidarity\Domain\SalesPoint\SalesPointStatus;

if (!defined('_PS_VERSION_')) {
    exit;
}

class SalesPointRepository
{
    public const TABLE = 'ts_sales_point';
    public const TABLE_LANG = 'ts_sales_point_lang';
    public const TABLE_HOURS = 'ts_sales_point_hours';
    public const TABLE_LOCATION = 'ts_storage_location';
    public const TABLE_LOCATION_LANG = 'ts_storage_location_lang';

    /** The code of the default storage location created with a storage-capable point. */
    public const MAIN_LOCATION_CODE = 'MAIN';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    private function t(string $table): string
    {
        return _DB_PREFIX_ . $table;
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    /**
     * Localised names for the MAIN location, keyed by ISO code.
     *
     * @return array<string, string>
     */
    public static function mainLocationNames(): array
    {
        return [
            'fr' => 'Stock principal',
            'ar' => 'المخزون الرئيسي',
            'en' => 'Main stock',
        ];
    }

    /* ═══════════════════════════ Reads ═══════════════════════════ */

    /**
     * @param array<string, mixed> $filters search, type, region, status, active, capability, default_only
     *
     * @return array<int, array<string, mixed>>
     */
    public function search(int $idLang, array $filters = [], int $defaultPointId = 0): array
    {
        $where = [];

        if (!empty($filters['search'])) {
            $needle = pSQL((string) $filters['search']);
            $where[] = '(sp.`code` LIKE \'%' . $needle . '%\''
                . ' OR sp.`legal_name` LIKE \'%' . $needle . '%\''
                . ' OR spl.`name` LIKE \'%' . $needle . '%\')';
        }
        if (!empty($filters['type'])) {
            $where[] = 'sp.`point_type` = \'' . pSQL((string) $filters['type']) . '\'';
        }
        if (!empty($filters['region'])) {
            $where[] = 'sp.`id_ts_geo_region` = ' . (int) $filters['region'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'sp.`status` = \'' . pSQL((string) $filters['status']) . '\'';
        }
        if (isset($filters['active']) && $filters['active'] !== '' && $filters['active'] !== null
            && $filters['active'] !== false
        ) {
            $where[] = 'sp.`active` = ' . ((int) $filters['active'] ? 1 : 0);
        }
        if (!empty($filters['capability']) && Capabilities::isValid((string) $filters['capability'])) {
            $where[] = 'sp.`' . bqSQL((string) $filters['capability']) . '` = 1';
        }
        if (!empty($filters['default_only'])) {
            $where[] = 'sp.`id_ts_sales_point` = ' . (int) $defaultPointId;
        }

        $sql = 'SELECT sp.*, spl.`name`,
                       rl.`name` AS region_name, pl.`name` AS province_name, ctl.`name` AS city_name,
                       (SELECT COUNT(*) FROM `' . $this->t(self::TABLE_LOCATION) . '` sl
                          WHERE sl.`id_ts_sales_point` = sp.`id_ts_sales_point`) AS location_count
                FROM `' . $this->t(self::TABLE) . '` sp
                LEFT JOIN `' . $this->t(self::TABLE_LANG) . '` spl
                    ON spl.`id_ts_sales_point` = sp.`id_ts_sales_point` AND spl.`id_lang` = ' . (int) $idLang . '
                LEFT JOIN `' . _DB_PREFIX_ . 'ts_geo_region_lang` rl
                    ON rl.`id_ts_geo_region` = sp.`id_ts_geo_region` AND rl.`id_lang` = ' . (int) $idLang . '
                LEFT JOIN `' . _DB_PREFIX_ . 'ts_geo_province_lang` pl
                    ON pl.`id_ts_geo_province` = sp.`id_ts_geo_province` AND pl.`id_lang` = ' . (int) $idLang . '
                LEFT JOIN `' . _DB_PREFIX_ . 'ts_geo_city_lang` ctl
                    ON ctl.`id_ts_geo_city` = sp.`id_ts_geo_city` AND ctl.`id_lang` = ' . (int) $idLang
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY sp.`updated_at` DESC, sp.`id_ts_sales_point` DESC';

        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $row = $this->db->getRow(
            'SELECT * FROM `' . $this->t(self::TABLE) . '` WHERE `id_ts_sales_point` = ' . (int) $id
        );

        return $row ? $row : null;
    }

    /** @return array<int, array{name:string, short_description:string, customer_instructions:string}> */
    public function translations(int $id): array
    {
        $rows = $this->db->executeS(
            'SELECT `id_lang`, `name`, `short_description`, `customer_instructions`
             FROM `' . $this->t(self::TABLE_LANG) . '` WHERE `id_ts_sales_point` = ' . (int) $id
        );

        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[(int) $row['id_lang']] = [
                'name' => (string) $row['name'],
                'short_description' => (string) $row['short_description'],
                'customer_instructions' => (string) $row['customer_instructions'],
            ];
        }

        return $out;
    }

    public function idByCode(string $code): int
    {
        return (int) $this->db->getValue(
            'SELECT `id_ts_sales_point` FROM `' . $this->t(self::TABLE) . '`
             WHERE `code` = \'' . pSQL($code) . '\''
        );
    }

    public function count(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . $this->t(self::TABLE) . '`');
    }

    /* ═══════════════════════════ Write ═══════════════════════════ */

    /**
     * Create or update a sales point, its translations, its hours and — for a
     * storage-capable point — its MAIN location, all in ONE transaction.
     *
     * @param array<string, mixed> $data
     * @param array<int, array{name:string, short_description:string, customer_instructions:string}> $translations
     * @param array<int, array{weekday:int, opens_at:?string, closes_at:?string, is_closed:bool}>|null $hours
     *
     * @return int the id, or 0 on failure
     */
    public function save(int $id, array $data, array $translations, ?array $hours = null): int
    {
        $this->db->execute('START TRANSACTION');

        try {
            $capabilities = Capabilities::fromArray($data);

            $row = [
                'code' => pSQL((string) $data['code']),
                'point_type' => pSQL((string) $data['point_type']),
                'address_line1' => pSQL((string) ($data['address_line1'] ?? '')),
                'id_ts_geo_region' => (int) $data['id_ts_geo_region'],
                'timezone' => pSQL((string) $data['timezone']),
                'status' => pSQL((string) $data['status']),
                'active' => !empty($data['active']) ? 1 : 0,
                'updated_at' => $this->now(),
            ];

            foreach (Capabilities::all() as $capability) {
                $row[$capability] = $capabilities[$capability] ? 1 : 0;
            }

            foreach (['id_ts_geo_province', 'id_ts_geo_city'] as $field) {
                $value = isset($data[$field]) ? (int) $data[$field] : 0;
                $row[$field] = $value > 0 ? $value : null;
            }

            foreach (['legal_name', 'phone', 'email', 'address_line2', 'postal_code'] as $field) {
                $value = isset($data[$field]) ? trim((string) $data[$field]) : '';
                $row[$field] = $value === '' ? null : pSQL($value);
            }

            foreach (['latitude', 'longitude'] as $field) {
                $value = $data[$field] ?? null;
                $row[$field] = ($value === null || $value === '') ? null : (float) $value;
            }

            if ($id > 0) {
                if (!$this->db->update(self::TABLE, $row, '`id_ts_sales_point` = ' . (int) $id, 0, true)) {
                    $this->db->execute('ROLLBACK');

                    return 0;
                }
            } else {
                $row['created_at'] = $this->now();
                if (!$this->db->insert(self::TABLE, $row, true)) {
                    $this->db->execute('ROLLBACK');

                    return 0;
                }
                $id = (int) $this->db->Insert_ID();
            }

            $this->writeTranslations($id, $translations);

            if ($hours !== null) {
                $this->writeHours($id, $hours);
            }

            /* The MAIN location is created with the point, in the same
               transaction, and only for a storage-capable one. */
            if ($capabilities[Capabilities::CAN_STORE_STOCK]) {
                $this->ensureMainLocation($id);
            }

            $this->db->execute('COMMIT');

            return $id;
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return 0;
        }
    }

    /**
     * Create the MAIN storage location once.
     *
     * Idempotent by (sales point, code): if a MAIN row already exists — active,
     * archived or renamed — nothing happens. An administrator who deliberately
     * deactivated it does not get it silently resurrected on the next edit
     * (ADR-038).
     *
     * @return int the location id, or 0 when it already existed
     */
    public function ensureMainLocation(int $idSalesPoint): int
    {
        if ($idSalesPoint <= 0) {
            return 0;
        }

        $existing = (int) $this->db->getValue(
            'SELECT `id_ts_storage_location` FROM `' . $this->t(self::TABLE_LOCATION) . '`
             WHERE `id_ts_sales_point` = ' . (int) $idSalesPoint . '
               AND `code` = \'' . pSQL(self::MAIN_LOCATION_CODE) . '\''
        );

        if ($existing > 0) {
            return 0;
        }

        $names = [];
        foreach (\Language::getLanguages(false) as $language) {
            $iso = strtolower((string) $language['iso_code']);
            $names[(int) $language['id_lang']] = self::mainLocationNames()[$iso]
                ?? self::mainLocationNames()['en'];
        }

        return $this->saveLocation(
            0,
            $idSalesPoint,
            self::MAIN_LOCATION_CODE,
            LocationType::SELLABLE,
            true,
            0,
            $names,
            [],
            false
        );
    }

    /**
     * Archive — the removal operation for a sales point. Always deactivates.
     */
    public function archive(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        return (bool) $this->db->update(
            self::TABLE,
            [
                'status' => pSQL(SalesPointStatus::ARCHIVED),
                'active' => 0,
                'updated_at' => $this->now(),
            ],
            '`id_ts_sales_point` = ' . (int) $id
        );
    }

    /**
     * Change status, enforcing the transition table and the activation
     * invariant. A status that cannot be active forces `active = 0`.
     */
    public function changeStatus(int $id, string $status): bool
    {
        $current = $this->find($id);

        if ($current === null || !SalesPointStatus::isValid($status)) {
            return false;
        }

        if (!SalesPointStatus::canTransition((string) $current['status'], $status)) {
            return false;
        }

        $active = (int) $current['active'];
        if (!SalesPointStatus::canBeActive($status)) {
            $active = 0;
        }

        return (bool) $this->db->update(
            self::TABLE,
            ['status' => pSQL($status), 'active' => $active, 'updated_at' => $this->now()],
            '`id_ts_sales_point` = ' . (int) $id
        );
    }

    /** Toggle activation, refusing when the status does not allow it. */
    public function setActive(int $id, bool $active): bool
    {
        $current = $this->find($id);

        if ($current === null) {
            return false;
        }

        if ($active && !SalesPointStatus::canBeActive((string) $current['status'])) {
            return false;
        }

        return (bool) $this->db->update(
            self::TABLE,
            ['active' => $active ? 1 : 0, 'updated_at' => $this->now()],
            '`id_ts_sales_point` = ' . (int) $id
        );
    }

    /* ═══════════════════════════ Hours ═══════════════════════════ */

    /** @return array<int, array<string, mixed>> keyed by weekday */
    public function hours(int $idSalesPoint): array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE_HOURS) . '`
             WHERE `id_ts_sales_point` = ' . (int) $idSalesPoint . '
             ORDER BY `weekday` ASC'
        );

        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[(int) $row['weekday']] = $row;
        }

        return $out;
    }

    /**
     * Replace the whole week for one sales point, in a transaction.
     *
     * @param array<int, array{weekday:int, opens_at:?string, closes_at:?string, is_closed:bool}> $rows
     */
    public function saveHours(int $idSalesPoint, array $rows): bool
    {
        if ($idSalesPoint <= 0) {
            return false;
        }

        $this->db->execute('START TRANSACTION');

        try {
            $this->writeHours($idSalesPoint, $rows);
            $this->db->execute('COMMIT');

            return true;
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return false;
        }
    }

    /* ═══════════════════════ Storage locations ═══════════════════════ */

    /** @return array<int, array<string, mixed>> */
    public function locations(int $idSalesPoint, int $idLang): array
    {
        $rows = $this->db->executeS(
            'SELECT sl.*, sll.`name`
             FROM `' . $this->t(self::TABLE_LOCATION) . '` sl
             LEFT JOIN `' . $this->t(self::TABLE_LOCATION_LANG) . '` sll
                 ON sll.`id_ts_storage_location` = sl.`id_ts_storage_location`
                 AND sll.`id_lang` = ' . (int) $idLang . '
             WHERE sl.`id_ts_sales_point` = ' . (int) $idSalesPoint . '
             ORDER BY sl.`position` ASC, sl.`id_ts_storage_location` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /** @return array<string, mixed>|null */
    public function findLocation(int $id): ?array
    {
        $row = $this->db->getRow(
            'SELECT * FROM `' . $this->t(self::TABLE_LOCATION) . '`
             WHERE `id_ts_storage_location` = ' . (int) $id
        );

        return $row ? $row : null;
    }

    /** @return array<int, string> */
    public function locationNames(int $id): array
    {
        $rows = $this->db->executeS(
            'SELECT `id_lang`, `name` FROM `' . $this->t(self::TABLE_LOCATION_LANG) . '`
             WHERE `id_ts_storage_location` = ' . (int) $id
        );

        $names = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $names[(int) $row['id_lang']] = (string) $row['name'];
        }

        return $names;
    }

    /** Which location at this point owns this code? 0 when free. */
    public function locationIdByCode(int $idSalesPoint, string $code): int
    {
        return (int) $this->db->getValue(
            'SELECT `id_ts_storage_location` FROM `' . $this->t(self::TABLE_LOCATION) . '`
             WHERE `id_ts_sales_point` = ' . (int) $idSalesPoint . '
               AND `code` = \'' . pSQL($code) . '\''
        );
    }

    /**
     * @param array<int, string>      $namesByLang
     * @param array<int, string>      $descriptionsByLang
     */
    public function saveLocation(
        int $id,
        int $idSalesPoint,
        string $code,
        string $type,
        bool $active,
        int $position,
        array $namesByLang,
        array $descriptionsByLang = [],
        bool $useTransaction = true
    ): int {
        if ($useTransaction) {
            $this->db->execute('START TRANSACTION');
        }

        try {
            $row = [
                'id_ts_sales_point' => (int) $idSalesPoint,
                'code' => pSQL($code),
                'location_type' => pSQL(LocationType::isValid($type) ? $type : LocationType::default()),
                'active' => $active ? 1 : 0,
                'position' => (int) $position,
                'updated_at' => $this->now(),
            ];

            if ($id > 0) {
                if (!$this->db->update(self::TABLE_LOCATION, $row, '`id_ts_storage_location` = ' . (int) $id)) {
                    if ($useTransaction) {
                        $this->db->execute('ROLLBACK');
                    }

                    return 0;
                }
            } else {
                $row['created_at'] = $this->now();
                if (!$this->db->insert(self::TABLE_LOCATION, $row)) {
                    if ($useTransaction) {
                        $this->db->execute('ROLLBACK');
                    }

                    return 0;
                }
                $id = (int) $this->db->Insert_ID();
            }

            /* Only the languages given are rewritten: a hidden language the
               form never drew keeps its row (FormLanguages). */
            $scope = \Twiza\Solidarity\Infrastructure\PrestaShop\FormLanguages::scopeCondition($namesByLang);

            if ($scope !== '') {
                $this->db->delete(self::TABLE_LOCATION_LANG,
                    '`id_ts_storage_location` = ' . (int) $id . ' AND ' . $scope);
            }

            foreach ($namesByLang as $idLang => $name) {
                $name = trim((string) $name);

                if ($name === '') {
                    continue;
                }

                $description = trim((string) ($descriptionsByLang[$idLang] ?? ''));

                $this->db->insert(self::TABLE_LOCATION_LANG, [
                    'id_ts_storage_location' => (int) $id,
                    'id_lang' => (int) $idLang,
                    'name' => pSQL($name),
                    'description' => $description === '' ? null : pSQL($description, true),
                ], true);
            }

            if ($useTransaction) {
                $this->db->execute('COMMIT');
            }

            return $id;
        } catch (\Throwable $e) {
            if ($useTransaction) {
                $this->db->execute('ROLLBACK');
            }

            return 0;
        }
    }

    /**
     * Usages that would block removing a storage location.
     *
     * Empty in P3 — nothing references a location yet. P5 and P6 register their
     * batch and movement counts here, in this one place.
     *
     * @return array<string, int>
     */
    public function locationUsage(int $id): array
    {
        $usage = [];

        $references = [
            /* P5 — a location the ledger ever touched can never be removed,
               EVEN AT A ZERO BALANCE. The movements name it, and deleting it
               would make that history unreadable. */
            'stock_movements' => ['ts_stock_movement', 'id_ts_storage_location'],
            /* P6 — a receiving line names where goods were put or held. The
               line is immutable once committed, so the location must stay
               readable even at a zero balance. */
            'receiving_accepted' => ['ts_receiving_line', 'id_ts_storage_location_accepted'],
            'receiving_quarantine' => ['ts_receiving_line', 'id_ts_storage_location_quarantine'],
            /* P13 — a returned line names where its accepted, quarantined and
               damaged units were put. Removing the location would make a
               committed return unreadable (ADR-176). */
            'return_accepted' => ['ts_customer_return_item', 'id_ts_storage_location_accepted'],
            'return_quarantine' => ['ts_customer_return_item', 'id_ts_storage_location_quarantine'],
            'return_damaged' => ['ts_customer_return_item', 'id_ts_storage_location_damaged'],
        ];

        foreach ($references as $label => [$table, $column]) {
            $full = _DB_PREFIX_ . $table;

            if (!$this->db->executeS('SHOW TABLES LIKE \'' . pSQL($full) . '\'')) {
                continue;
            }

            $usage[$label] = (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . $full . '` WHERE `' . bqSQL($column) . '` = ' . (int) $id
            );
        }

        /* P9: allocations against this location, live and historical.
           A location with allocation history cannot be hard-deleted; the
           allocations record where goods were held, and a dangling location
           id answers no future question (ADR-125). */
        $allocationTable = _DB_PREFIX_ . 'ts_batch_allocation';
        $exists = $this->db->executeS('SHOW TABLES LIKE \'' . pSQL($allocationTable) . '\'');

        if (is_array($exists) && $exists !== []) {
            $usage['batch_allocations'] = (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . $allocationTable . '`
                 WHERE `id_ts_storage_location` = ' . (int) $id
            );
        }

        /* P10: fulfillment allocations name this location as the place goods
           were to be taken from. Kept for the same reason, and counted even
           when the plan was cancelled before any movement. */
        $fulfillmentTable = _DB_PREFIX_ . 'ts_fulfillment_allocation';
        $fulfillmentExists = $this->db->executeS('SHOW TABLES LIKE \'' . pSQL($fulfillmentTable) . '\'');

        if (is_array($fulfillmentExists) && $fulfillmentExists !== []) {
            $usage['fulfillment_allocations'] = (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . $fulfillmentTable . '`
                 WHERE `id_ts_storage_location` = ' . (int) $id
            );
        }

        return $usage;
    }

    /**
     * Usages that would block removing a sales point.
     *
     * @return array<string, int>
     */
    public function salesPointUsage(int $id): array
    {
        $usage = [
            'storage_locations' => (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . $this->t(self::TABLE_LOCATION) . '`
                 WHERE `id_ts_sales_point` = ' . (int) $id
            ),
        ];

        $references = [
            /* P6 — a destination with shipments or receiving sessions behind it
               cannot be removed: both name it, and both are permanent. */
            'shipments' => ['ts_stock_shipment', 'id_ts_sales_point'],
            'receiving_sessions' => ['ts_receiving_session', 'id_ts_sales_point'],
            /* P10 — a fulfillment names the point it was served from. This
               entry sat commented out through P10 itself; the fulfillment
               guards covered batches, locations, contexts, reservations and
               order lines, and nobody noticed the point. */
            'fulfillments' => ['ts_order_fulfillment', 'id_ts_sales_point'],
            /* P11 — a policy is a threshold somebody set FOR this point, and a
               request is stock somebody asked for it. Both name it. */
            'replenishment_policies' => ['ts_replenishment_policy', 'id_ts_sales_point'],
            'replenishment_requests' => ['ts_replenishment_request', 'id_ts_sales_point'],
            /* P13 — a customer return arrived AT this point. The record of
               what came back names where it came back to (ADR-176). */
            'customer_returns' => ['ts_customer_return', 'id_ts_sales_point'],
            // 'stock_batches' => ['ts_stock_batch',      'id_ts_sales_point'],
            /* P18 — a machine standing in this showroom. The entry sat
               COMMENTED OUT from P3 until schema 35 created the table it
               named: fifteen phases in which archiving a sales point would
               have left its kiosks pointing at nothing, had kiosks existed. */
            'kiosk_devices' => ['ts_kiosk_device', 'id_ts_sales_point'],
        ];

        foreach ($references as $label => [$table, $column]) {
            $full = _DB_PREFIX_ . $table;

            if (!$this->db->executeS('SHOW TABLES LIKE \'' . pSQL($full) . '\'')) {
                continue;
            }

            $usage[$label] = (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . $full . '` WHERE `' . bqSQL($column) . '` = ' . (int) $id
            );
        }

        return $usage;
    }

    /**
     * Guarded deletion of an UNUSED storage location.
     *
     * Usage is re-checked inside the transaction, exactly as for geography.
     */
    public function deleteLocation(int $id): DeletionOutcome
    {
        if ($id <= 0) {
            return DeletionOutcome::notFound();
        }

        $this->db->execute('START TRANSACTION');

        try {
            /* executeS() rather than getValue(): PrestaShop appends LIMIT 1 to
               getValue()/getRow(), which is a syntax error after FOR UPDATE. */
            $locked = $this->db->executeS(
                'SELECT `id_ts_storage_location` FROM `' . $this->t(self::TABLE_LOCATION) . '`
                 WHERE `id_ts_storage_location` = ' . (int) $id . ' FOR UPDATE'
            );

            if (!is_array($locked) || $locked === []) {
                $this->db->execute('ROLLBACK');

                return DeletionOutcome::notFound();
            }

            $usage = $this->locationUsage($id);

            foreach ($usage as $count) {
                if ((int) $count > 0) {
                    $this->db->execute('ROLLBACK');

                    return DeletionOutcome::blocked($usage);
                }
            }

            $langOk = $this->db->delete(self::TABLE_LOCATION_LANG, '`id_ts_storage_location` = ' . (int) $id);
            $rowOk = $this->db->delete(self::TABLE_LOCATION, '`id_ts_storage_location` = ' . (int) $id);

            if ($langOk === false || $rowOk === false) {
                $this->db->execute('ROLLBACK');

                return DeletionOutcome::failed('The delete statement failed.');
            }

            $this->db->execute('COMMIT');

            return DeletionOutcome::deleted();
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return DeletionOutcome::failed($e->getMessage());
        }
    }

    /* ═══════════════════════════ Internals ═══════════════════════════ */

    /**
     * @param array<int, array{name:string, short_description:string, customer_instructions:string}> $translations
     */
    private function writeTranslations(int $id, array $translations): void
    {
        /* Only the languages given are rewritten: a hidden language the form
           never drew keeps its row (FormLanguages). */
        $scope = \Twiza\Solidarity\Infrastructure\PrestaShop\FormLanguages::scopeCondition($translations);

        if ($scope === '') {
            return;
        }

        $this->db->delete(self::TABLE_LANG, '`id_ts_sales_point` = ' . (int) $id . ' AND ' . $scope);

        foreach ($translations as $idLang => $values) {
            $name = trim((string) ($values['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $short = trim((string) ($values['short_description'] ?? ''));
            $instructions = trim((string) ($values['customer_instructions'] ?? ''));

            $this->db->insert(self::TABLE_LANG, [
                'id_ts_sales_point' => (int) $id,
                'id_lang' => (int) $idLang,
                'name' => pSQL($name),
                'short_description' => $short === '' ? null : pSQL($short, true),
                'customer_instructions' => $instructions === '' ? null : pSQL($instructions, true),
            ], true);
        }
    }

    /**
     * @param array<int, array{weekday:int, opens_at:?string, closes_at:?string, is_closed:bool}> $rows
     */
    private function writeHours(int $id, array $rows): void
    {
        $this->db->delete(self::TABLE_HOURS, '`id_ts_sales_point` = ' . (int) $id);

        foreach ($rows as $row) {
            $weekday = (int) ($row['weekday'] ?? 0);

            if (!OpeningHours::isValidWeekday($weekday)) {
                continue;
            }

            $isClosed = !empty($row['is_closed']);
            $opens = $isClosed ? null : OpeningHours::normaliseTime($row['opens_at'] ?? null);
            $closes = $isClosed ? null : OpeningHours::normaliseTime($row['closes_at'] ?? null);

            $this->db->insert(self::TABLE_HOURS, [
                'id_ts_sales_point' => (int) $id,
                'weekday' => $weekday,
                'opens_at' => $opens,
                'closes_at' => $closes,
                'is_closed' => $isClosed ? 1 : 0,
                'position' => 0,
            ], true);
        }
    }
}
