<?php
/**
 * TWIZA Solidarity — geography persistence.
 *
 * ALL geography SQL lives here. Controllers never write SQL (P2.7).
 *
 * Deletion is intentionally guarded rather than cascading: a region, province or
 * city that is referenced by anything can only be deactivated, never removed
 * (ADR-026). There is no ON DELETE CASCADE anywhere in this module.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Geography\AreaType;
use Twiza\Solidarity\Domain\Geography\DeletionOutcome;
use Twiza\Solidarity\Infrastructure\PrestaShop\FormLanguages;

if (!defined('_PS_VERSION_')) {
    exit;
}

class GeographyRepository
{
    public const TABLE_REGION = 'ts_geo_region';
    public const TABLE_REGION_LANG = 'ts_geo_region_lang';
    public const TABLE_PROVINCE = 'ts_geo_province';
    public const TABLE_PROVINCE_LANG = 'ts_geo_province_lang';
    public const TABLE_CITY = 'ts_geo_city';
    public const TABLE_CITY_LANG = 'ts_geo_city_lang';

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

    /* ═══════════════════════════ Regions ═══════════════════════════ */

    /** @return array<int, array<string, mixed>> */
    public function listRegions(int $idLang, bool $onlyActive = false): array
    {
        $sql = 'SELECT r.*, rl.`name`
                FROM `' . $this->t(self::TABLE_REGION) . '` r
                LEFT JOIN `' . $this->t(self::TABLE_REGION_LANG) . '` rl
                    ON rl.`id_ts_geo_region` = r.`id_ts_geo_region` AND rl.`id_lang` = ' . (int) $idLang
            . ($onlyActive ? ' WHERE r.`active` = 1' : '')
            . ' ORDER BY r.`position` ASC, r.`id_ts_geo_region` ASC';

        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }

    /** @return array<string, mixed>|null */
    public function getRegion(int $id): ?array
    {
        $row = $this->db->getRow(
            'SELECT * FROM `' . $this->t(self::TABLE_REGION) . '` WHERE `id_ts_geo_region` = ' . (int) $id
        );

        return $row ? $row : null;
    }

    /** @return array<int, string> id_lang => name */
    public function getRegionNames(int $id): array
    {
        $rows = $this->db->executeS(
            'SELECT `id_lang`, `name` FROM `' . $this->t(self::TABLE_REGION_LANG) . '`
             WHERE `id_ts_geo_region` = ' . (int) $id
        );

        $names = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $names[(int) $row['id_lang']] = (string) $row['name'];
        }

        return $names;
    }

    /** @return int[] */
    public function existingRegionIds(): array
    {
        $rows = $this->db->executeS(
            'SELECT `id_ts_geo_region` FROM `' . $this->t(self::TABLE_REGION) . '`'
        );

        return array_map(
            static function (array $row) {
                return (int) $row['id_ts_geo_region'];
            },
            is_array($rows) ? $rows : []
        );
    }

    public function regionIdByCode(string $code): int
    {
        return (int) $this->db->getValue(
            'SELECT `id_ts_geo_region` FROM `' . $this->t(self::TABLE_REGION) . '`
             WHERE `code` = \'' . pSQL($code) . '\''
        );
    }

    /**
     * Insert or update a region with its translations.
     *
     * @param array<int, string> $namesByLang
     *
     * @return int the region id, or 0 on failure
     */
    public function saveRegion(int $id, string $code, bool $active, int $position, array $namesByLang): int
    {
        $data = [
            'code' => pSQL($code),
            'active' => $active ? 1 : 0,
            'position' => (int) $position,
            'updated_at' => $this->now(),
        ];

        if ($id > 0) {
            if (!$this->db->update(self::TABLE_REGION, $data, '`id_ts_geo_region` = ' . (int) $id)) {
                return 0;
            }
        } else {
            $data['created_at'] = $this->now();
            if (!$this->db->insert(self::TABLE_REGION, $data)) {
                return 0;
            }
            $id = (int) $this->db->Insert_ID();
        }

        $this->saveTranslations(self::TABLE_REGION_LANG, 'id_ts_geo_region', $id, 'name', $namesByLang);

        return $id;
    }

    /* ═══════════════════════════ Provinces ═══════════════════════════ */

    /** @return array<int, array<string, mixed>> */
    public function listProvinces(int $idLang, int $idRegion = 0, bool $onlyActive = false): array
    {
        $where = [];
        if ($idRegion > 0) {
            $where[] = 'p.`id_ts_geo_region` = ' . (int) $idRegion;
        }
        if ($onlyActive) {
            $where[] = 'p.`active` = 1';
        }

        $sql = 'SELECT p.*, pl.`name`, rl.`name` AS region_name
                FROM `' . $this->t(self::TABLE_PROVINCE) . '` p
                LEFT JOIN `' . $this->t(self::TABLE_PROVINCE_LANG) . '` pl
                    ON pl.`id_ts_geo_province` = p.`id_ts_geo_province` AND pl.`id_lang` = ' . (int) $idLang . '
                LEFT JOIN `' . $this->t(self::TABLE_REGION_LANG) . '` rl
                    ON rl.`id_ts_geo_region` = p.`id_ts_geo_region` AND rl.`id_lang` = ' . (int) $idLang
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY p.`position` ASC, p.`id_ts_geo_province` ASC';

        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }

    /** @return array<string, mixed>|null */
    public function getProvince(int $id): ?array
    {
        $row = $this->db->getRow(
            'SELECT * FROM `' . $this->t(self::TABLE_PROVINCE) . '` WHERE `id_ts_geo_province` = ' . (int) $id
        );

        return $row ? $row : null;
    }

    /** @return array<int, string> */
    public function getProvinceNames(int $id): array
    {
        $rows = $this->db->executeS(
            'SELECT `id_lang`, `name` FROM `' . $this->t(self::TABLE_PROVINCE_LANG) . '`
             WHERE `id_ts_geo_province` = ' . (int) $id
        );

        $names = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $names[(int) $row['id_lang']] = (string) $row['name'];
        }

        return $names;
    }

    /** Which region does this province belong to? 0 when it does not exist. */
    public function provinceRegionId(int $idProvince): int
    {
        if ($idProvince <= 0) {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT `id_ts_geo_region` FROM `' . $this->t(self::TABLE_PROVINCE) . '`
             WHERE `id_ts_geo_province` = ' . (int) $idProvince
        );
    }

    /** @param array<int, string> $namesByLang */
    public function saveProvince(
        int $id,
        int $idRegion,
        string $code,
        string $areaType,
        bool $active,
        int $position,
        array $namesByLang
    ): int {
        $data = [
            'id_ts_geo_region' => (int) $idRegion,
            'code' => pSQL($code),
            'area_type' => pSQL(AreaType::isValid($areaType) ? $areaType : AreaType::default()),
            'active' => $active ? 1 : 0,
            'position' => (int) $position,
            'updated_at' => $this->now(),
        ];

        if ($id > 0) {
            if (!$this->db->update(self::TABLE_PROVINCE, $data, '`id_ts_geo_province` = ' . (int) $id)) {
                return 0;
            }
        } else {
            $data['created_at'] = $this->now();
            if (!$this->db->insert(self::TABLE_PROVINCE, $data)) {
                return 0;
            }
            $id = (int) $this->db->Insert_ID();
        }

        $this->saveTranslations(self::TABLE_PROVINCE_LANG, 'id_ts_geo_province', $id, 'name', $namesByLang);

        return $id;
    }

    /* ═══════════════════════════ Cities ═══════════════════════════ */

    /** @return array<int, array<string, mixed>> */
    /**
     * The WHERE clauses a city filter set produces.
     *
     * Shared by the listing and by the count beneath its pager, so the two
     * can never disagree about how many cities the reader is looking at.
     *
     * @return string[]
     */
    private function cityWhere(int $idRegion, int $idProvince, bool $onlyActive, string $search): array
    {
        $where = [];

        if ($idRegion > 0) {
            $where[] = 'c.`id_ts_geo_region` = ' . (int) $idRegion;
        }

        if ($idProvince > 0) {
            $where[] = 'c.`id_ts_geo_province` = ' . (int) $idProvince;
        }

        if ($onlyActive) {
            $where[] = 'c.`active` = 1';
        }

        /* The name is searched in the language being read AND in every other
           one: a Moroccan city is looked up by whichever of its names comes
           to mind, and an operator reading the French back office still types
           the Arabic name they were given on the phone. */
        if ($search !== '') {
            $term = pSQL($search);
            $where[] = '(cl.`name` LIKE \'%' . $term . '%\''
                . ' OR EXISTS (SELECT 1 FROM `' . $this->t(self::TABLE_CITY_LANG) . '` s'
                . ' WHERE s.`id_ts_geo_city` = c.`id_ts_geo_city`'
                . ' AND s.`name` LIKE \'%' . $term . '%\'))';
        }

        return $where;
    }

    /** How many cities match, without reading them. */
    public function countCities(
        int $idLang,
        int $idRegion = 0,
        int $idProvince = 0,
        bool $onlyActive = false,
        string $search = ''
    ): int {
        $where = $this->cityWhere($idRegion, $idProvince, $onlyActive, $search);

        return (int) $this->db->getValue(
            'SELECT COUNT(*)
             FROM `' . $this->t(self::TABLE_CITY) . '` c
             LEFT JOIN `' . $this->t(self::TABLE_CITY_LANG) . '` cl
                 ON cl.`id_ts_geo_city` = c.`id_ts_geo_city` AND cl.`id_lang` = ' . (int) $idLang
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        );
    }

    public function listCities(
        int $idLang,
        int $idRegion = 0,
        int $idProvince = 0,
        bool $onlyActive = false,
        string $search = '',
        int $limit = 0,
        int $offset = 0
    ): array {
        $where = $this->cityWhere($idRegion, $idProvince, $onlyActive, $search);

        $sql = 'SELECT c.*, cl.`name`, rl.`name` AS region_name, pl.`name` AS province_name
                FROM `' . $this->t(self::TABLE_CITY) . '` c
                LEFT JOIN `' . $this->t(self::TABLE_CITY_LANG) . '` cl
                    ON cl.`id_ts_geo_city` = c.`id_ts_geo_city` AND cl.`id_lang` = ' . (int) $idLang . '
                LEFT JOIN `' . $this->t(self::TABLE_REGION_LANG) . '` rl
                    ON rl.`id_ts_geo_region` = c.`id_ts_geo_region` AND rl.`id_lang` = ' . (int) $idLang . '
                LEFT JOIN `' . $this->t(self::TABLE_PROVINCE_LANG) . '` pl
                    ON pl.`id_ts_geo_province` = c.`id_ts_geo_province` AND pl.`id_lang` = ' . (int) $idLang
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY c.`position` ASC, c.`id_ts_geo_city` ASC'
            . ($limit > 0 ? ' LIMIT ' . (int) $limit . ' OFFSET ' . max(0, (int) $offset) : '');

        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }

    /** @return array<string, mixed>|null */
    public function getCity(int $id): ?array
    {
        $row = $this->db->getRow(
            'SELECT * FROM `' . $this->t(self::TABLE_CITY) . '` WHERE `id_ts_geo_city` = ' . (int) $id
        );

        return $row ? $row : null;
    }

    /** @return array<int, string> */
    public function getCityNames(int $id): array
    {
        $rows = $this->db->executeS(
            'SELECT `id_lang`, `name` FROM `' . $this->t(self::TABLE_CITY_LANG) . '`
             WHERE `id_ts_geo_city` = ' . (int) $id
        );

        $names = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $names[(int) $row['id_lang']] = (string) $row['name'];
        }

        return $names;
    }

    /** @return array{region:int, province:int}|null */
    public function cityGeography(int $idCity): ?array
    {
        if ($idCity <= 0) {
            return null;
        }

        $row = $this->db->getRow(
            'SELECT `id_ts_geo_region`, `id_ts_geo_province` FROM `' . $this->t(self::TABLE_CITY) . '`
             WHERE `id_ts_geo_city` = ' . (int) $idCity
        );

        if (!$row) {
            return null;
        }

        return [
            'region' => (int) $row['id_ts_geo_region'],
            'province' => (int) $row['id_ts_geo_province'],
        ];
    }

    /**
     * @param array<int, string>   $namesByLang
     * @param array<string, mixed> $optional     code, postal_code, latitude, longitude
     */
    public function saveCity(
        int $id,
        int $idRegion,
        ?int $idProvince,
        bool $active,
        int $position,
        array $namesByLang,
        array $optional = []
    ): int {
        $data = [
            'id_ts_geo_region' => (int) $idRegion,
            'active' => $active ? 1 : 0,
            'position' => (int) $position,
            'updated_at' => $this->now(),
        ];

        $data['id_ts_geo_province'] = ($idProvince !== null && $idProvince > 0) ? (int) $idProvince : null;

        foreach (['code', 'postal_code'] as $field) {
            $value = isset($optional[$field]) ? trim((string) $optional[$field]) : '';
            $data[$field] = $value === '' ? null : pSQL($value);
        }

        foreach (['latitude', 'longitude'] as $field) {
            $value = $optional[$field] ?? null;
            $data[$field] = ($value === null || $value === '') ? null : (float) $value;
        }

        if ($id > 0) {
            if (!$this->db->update(self::TABLE_CITY, $data, '`id_ts_geo_city` = ' . (int) $id, 0, true)) {
                return 0;
            }
        } else {
            $data['created_at'] = $this->now();
            if (!$this->db->insert(self::TABLE_CITY, $data, true)) {
                return 0;
            }
            $id = (int) $this->db->Insert_ID();
        }

        $this->saveTranslations(self::TABLE_CITY_LANG, 'id_ts_geo_city', $id, 'name', $namesByLang);

        return $id;
    }

    /* ═══════════════════════════ Usage guards ═══════════════════════════ */

    /**
     * How many records depend on this geography row?
     *
     * Used to refuse deletion. As P3+ adds sales points, this method gains their
     * counts — the guard is the single place that has to change.
     *
     * @return array<string, int> dependency label => count
     */
    public function regionUsage(int $idRegion): array
    {
        return [
            'cooperatives' => $this->countReferences('ts_cooperative', 'id_ts_geo_region', $idRegion),
            'provinces' => $this->countReferences(self::TABLE_PROVINCE, 'id_ts_geo_region', $idRegion),
            'cities' => $this->countReferences(self::TABLE_CITY, 'id_ts_geo_region', $idRegion),
            /* Registered in P3. Omitting it would let a region be deleted out
               from under a sales point — a test asserts this key is present. */
            'sales_points' => $this->countReferences('ts_sales_point', 'id_ts_geo_region', $idRegion),
        ];
    }

    /** @return array<string, int> */
    public function provinceUsage(int $idProvince): array
    {
        return [
            'cooperatives' => $this->countReferences('ts_cooperative', 'id_ts_geo_province', $idProvince),
            'cities' => $this->countReferences(self::TABLE_CITY, 'id_ts_geo_province', $idProvince),
            'sales_points' => $this->countReferences('ts_sales_point', 'id_ts_geo_province', $idProvince),
        ];
    }

    /** @return array<string, int> */
    public function cityUsage(int $idCity): array
    {
        return [
            'cooperatives' => $this->countReferences('ts_cooperative', 'id_ts_geo_city', $idCity),
            'sales_points' => $this->countReferences('ts_sales_point', 'id_ts_geo_city', $idCity),
        ];
    }

    /**
     * Count rows in a module table referencing this geography id.
     *
     * The table-existence check matters during an upgrade: the guard is called
     * while schema 3 tables may not exist yet, and an absent table means zero
     * references, not an error.
     */
    private function countReferences(string $table, string $column, int $id): int
    {
        if ($id <= 0) {
            return 0;
        }

        $full = $this->t($table);

        if (!$this->db->executeS('SHOW TABLES LIKE \'' . pSQL($full) . '\'')) {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . $full . '` WHERE `' . bqSQL($column) . '` = ' . (int) $id
        );
    }

    public static function isUsed(array $usage): bool
    {
        foreach ($usage as $count) {
            if ((int) $count > 0) {
                return true;
            }
        }

        return false;
    }

    /* ═══════════════════════ Guarded deletion (P2.5) ═══════════════════════ */

    /**
     * Delete a province ONLY when nothing references it.
     *
     * The usage count is re-checked **inside the transaction**, not just before
     * it: between an operator reading the screen and clicking delete, someone
     * else can attach a city or a cooperative. Re-checking under the same
     * transaction that performs the delete is what closes that window.
     *
     * There is no cascade. If anything references the row, nothing is deleted.
     */
    public function deleteProvince(int $id): DeletionOutcome
    {
        return $this->guardedDelete(
            self::TABLE_PROVINCE,
            self::TABLE_PROVINCE_LANG,
            'id_ts_geo_province',
            $id,
            function (int $id) {
                return $this->provinceUsage($id);
            }
        );
    }

    /**
     * Delete a city ONLY when no cooperative references it.
     */
    public function deleteCity(int $id): DeletionOutcome
    {
        return $this->guardedDelete(
            self::TABLE_CITY,
            self::TABLE_CITY_LANG,
            'id_ts_geo_city',
            $id,
            function (int $id) {
                return $this->cityUsage($id);
            }
        );
    }

    /**
     * Delete a region ONLY when it is not seeded reference data AND nothing
     * references it.
     *
     * The 12 Moroccan regions are protected unconditionally: they are the
     * official reference set, other records depend on their stability, and an
     * operator has no legitimate reason to remove one from a back-office screen
     * (ADR-030).
     *
     * @param string[] $protectedCodes seeded codes that may never be deleted
     */
    public function deleteRegion(int $id, array $protectedCodes): DeletionOutcome
    {
        $region = $this->getRegion($id);

        if ($region === null) {
            return DeletionOutcome::notFound();
        }

        $code = (string) $region['code'];

        if (in_array($code, $protectedCodes, true)) {
            return DeletionOutcome::protectedSeed($code);
        }

        return $this->guardedDelete(
            self::TABLE_REGION,
            self::TABLE_REGION_LANG,
            'id_ts_geo_region',
            $id,
            function (int $id) {
                return $this->regionUsage($id);
            },
            $protectedCodes
        );
    }

    /**
     * The shared, transactional deletion path.
     *
     * Order matters: the row is verified to exist, usage is re-checked under the
     * transaction, then translations are removed and finally the record itself.
     * Any failure rolls the whole thing back, so a half-deleted record with
     * orphan translations cannot exist.
     *
     * @param callable(int): array<string,int> $usageResolver
     * @param string[]                         $protectedCodes
     */
    private function guardedDelete(
        string $table,
        string $langTable,
        string $primaryKey,
        int $id,
        callable $usageResolver,
        array $protectedCodes = []
    ): DeletionOutcome {
        if ($id <= 0) {
            return DeletionOutcome::notFound();
        }

        /* Only tables this class owns may ever be passed here. */
        $owned = [
            self::TABLE_REGION => self::TABLE_REGION_LANG,
            self::TABLE_PROVINCE => self::TABLE_PROVINCE_LANG,
            self::TABLE_CITY => self::TABLE_CITY_LANG,
        ];

        if (!isset($owned[$table]) || $owned[$table] !== $langTable) {
            /* Worded without the words "delete from" on purpose: the destructive-SQL
               scanner looks for that phrase, and an error message should not read
               like a statement. */
            return DeletionOutcome::failed('Refused: that table is not managed by this repository.');
        }

        $this->db->execute('START TRANSACTION');

        try {
            /* Re-read under the transaction — the row may have vanished.
               executeS() is used rather than getValue()/getRow(): PrestaShop
               appends "LIMIT 1" to those, which is a syntax error after
               FOR UPDATE. */
            $locked = $this->db->executeS(
                'SELECT `' . bqSQL($primaryKey) . '` FROM `' . $this->t($table) . '`'
                . ' WHERE `' . bqSQL($primaryKey) . '` = ' . (int) $id . ' FOR UPDATE'
            );

            $exists = is_array($locked) ? count($locked) : 0;

            if ($exists === 0) {
                $this->db->execute('ROLLBACK');

                return DeletionOutcome::notFound();
            }

            /* Protection is re-verified here too: a caller could pass an id whose
               code is seeded without going through deleteRegion(). */
            if ($protectedCodes !== []) {
                $code = (string) $this->db->getValue(
                    'SELECT `code` FROM `' . $this->t($table) . '`'
                    . ' WHERE `' . bqSQL($primaryKey) . '` = ' . (int) $id
                );

                if (in_array($code, $protectedCodes, true)) {
                    $this->db->execute('ROLLBACK');

                    return DeletionOutcome::protectedSeed($code);
                }
            }

            /* THE guard: usage re-checked inside the transaction. */
            $usage = $usageResolver($id);

            if (self::isUsed($usage)) {
                $this->db->execute('ROLLBACK');

                return DeletionOutcome::blocked($usage);
            }

            $langDeleted = $this->db->delete($langTable, '`' . bqSQL($primaryKey) . '` = ' . (int) $id);
            $rowDeleted = $this->db->delete($table, '`' . bqSQL($primaryKey) . '` = ' . (int) $id);

            if ($langDeleted === false || $rowDeleted === false) {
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

    /* ═══════════════════════ Integrity support ═══════════════════════ */

    /**
     * Translation rows whose parent record no longer exists.
     * Read-only; used by diagnostics to prove deletion left nothing behind.
     */
    public function orphanTranslationCount(): int
    {
        $total = 0;

        foreach ([
            [self::TABLE_REGION_LANG, self::TABLE_REGION, 'id_ts_geo_region'],
            [self::TABLE_PROVINCE_LANG, self::TABLE_PROVINCE, 'id_ts_geo_province'],
            [self::TABLE_CITY_LANG, self::TABLE_CITY, 'id_ts_geo_city'],
        ] as [$langTable, $table, $key]) {
            $total += (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . $this->t($langTable) . '` l'
                . ' LEFT JOIN `' . $this->t($table) . '` p ON p.`' . bqSQL($key) . '` = l.`' . bqSQL($key) . '`'
                . ' WHERE p.`' . bqSQL($key) . '` IS NULL'
            );
        }

        return $total;
    }

    /* ═══════════════════════════ Internals ═══════════════════════════ */

    /**
     * Replace the translation rows for one record, IN THE LANGUAGES GIVEN.
     *
     * Scoped to a single primary key, so this is not wildcard deletion — it is
     * how a multilang row is rewritten. Empty values are skipped rather than
     * stored, so a blank optional language falls back instead of masking.
     *
     * A language absent from `$valuesByLang` keeps its row: the forms no
     * longer post the installed-but-inactive English, and its name must not
     * vanish because a screen stopped drawing it (FormLanguages).
     *
     * @param array<int, string> $valuesByLang
     */
    private function saveTranslations(
        string $table,
        string $keyColumn,
        int $id,
        string $valueColumn,
        array $valuesByLang
    ): void {
        $scope = FormLanguages::scopeCondition($valuesByLang);

        if ($id <= 0 || $scope === '') {
            return;
        }

        $this->db->delete($table, '`' . bqSQL($keyColumn) . '` = ' . (int) $id . ' AND ' . $scope);

        foreach ($valuesByLang as $idLang => $value) {
            $value = trim((string) $value);

            if ($value === '') {
                continue;
            }

            $this->db->insert($table, [
                $keyColumn => (int) $id,
                'id_lang' => (int) $idLang,
                $valueColumn => pSQL($value),
            ]);
        }
    }
}
