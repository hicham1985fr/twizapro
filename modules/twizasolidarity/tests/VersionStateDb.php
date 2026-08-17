<?php
/**
 * TWIZA Solidarity — a scriptable `Db` for version-state tests.
 *
 * The version checks are about disagreement between four places, and every
 * interesting case is a state the live database is not in and must never be
 * put into. So the state is described here instead: a healthy installation by
 * default, with named mutations for each defect under test.
 *
 * It answers only the queries `ModuleVersionReconciler` and
 * `VersionIntegrityRepository` actually issue. Anything else returns an empty
 * result, which is how a missing case shows up as a failing test rather than a
 * silently passing one.
 *
 * @license Proprietary
 */

declare(strict_types=1);

final class VersionStateDb extends Db
{
    /** @var string[] tables that exist, without the prefix */
    public $tables = [];

    /** @var array<string, string[]> table => column names */
    public $columns = [];

    /** @var array<string, string[]> table => columns carrying a UNIQUE index */
    public $uniqueIndexes = [];

    /** @var array<string, mixed>|null the module row, or null when absent */
    public $moduleRow = ['id_module' => 229, 'name' => 'twizasolidarity', 'version' => '0.6.0', 'active' => 1];

    /** @var array<int, array<string, string>> schema history, oldest first */
    public $history = [];

    /**
     * The shops the module is enabled for — what `Module::isEnabled()` reads.
     *
     * A healthy single-shop installation is associated with shop 1. Emptying
     * this while `moduleRow['active']` stays 1 reproduces the P17-D5.0 state:
     * installed, hooked, tabbed, and silently switched off.
     *
     * @var array<int, array<string, int>>
     */
    public $moduleShops = [['id_shop' => 1]];

    /**
     * Which module version introduced each schema version.
     *
     * The real history says exactly this; the double must agree with it or
     * every check that compares the two becomes meaningless.
     */
    public const MODULE_VERSION_BY_SCHEMA = [
        '1' => '0.2.0',
        '2' => '0.3.0',
        '3' => '0.4.0',
        '4' => '0.5.0',
        '5' => '0.6.0',
        '6' => '0.7.0',
    ];

    /**
     * A complete, healthy installation of whatever schema the code declares.
     */
    public static function healthy(): self
    {
        $db = new self();

        $db->tables = \Twiza\Solidarity\Infrastructure\Installation\SchemaInstaller::OWNED_TABLES;

        foreach (\Twiza\Solidarity\Infrastructure\Installation\ModuleVersionReconciler::REQUIRED_COLUMNS as $table => $columns) {
            $db->columns[$table] = $columns;
        }

        foreach (\Twiza\Solidarity\Infrastructure\Installation\ModuleVersionReconciler::REQUIRED_INDEXES as $table => $columns) {
            $db->uniqueIndexes[$table] = $columns;
        }

        /* Built from the schema map and the module versions that introduced
           each one, so the double follows the code instead of going stale at
           every version bump. */
        $modules = self::MODULE_VERSION_BY_SCHEMA;

        foreach (\Twiza\Solidarity\Infrastructure\Installation\ModuleVersionReconciler::EXPECTED_SCHEMA_VERSIONS as $index => $schema) {
            $db->history[] = [
                'schema_version' => $schema,
                'module_version' => $modules[$schema] ?? '0.0.0',
                'applied_at' => '2026-07-31 12:00:0' . min(9, $index),
                'note' => 'schema ' . $schema,
            ];
        }

        $db->moduleRow['version'] = \TwizaSolidarity::MODULE_VERSION;

        return $db;
    }

    /** The state P5.75 actually found: everything applied, the row left behind. */
    public static function staleModuleRow(): self
    {
        $db = self::healthy();
        $db->moduleRow['version'] = '0.4.0';

        return $db;
    }

    public function withoutTable(string $table): self
    {
        $this->tables = array_values(array_filter(
            $this->tables,
            static function (string $t) use ($table) {
                return $t !== $table;
            }
        ));

        return $this;
    }

    /* ═══════════════════════════ Db surface ═══════════════════════════ */

    public function executeS($sql)
    {
        $sql = (string) $sql;

        if (strpos($sql, 'SHOW TABLES LIKE') !== false) {
            foreach ($this->tables as $table) {
                if (strpos($sql, '\'' . _DB_PREFIX_ . $table . '\'') !== false) {
                    return [[0 => _DB_PREFIX_ . $table]];
                }
            }

            return [];
        }

        if (strpos($sql, 'SHOW COLUMNS FROM') !== false) {
            $rows = [];

            foreach ($this->columns[$this->tableIn($sql)] ?? [] as $column) {
                $rows[] = ['Field' => $column];
            }

            return $rows;
        }

        if (strpos($sql, 'SHOW INDEX FROM') !== false) {
            $rows = [];

            foreach ($this->uniqueIndexes[$this->tableIn($sql)] ?? [] as $column) {
                $rows[] = ['Column_name' => $column, 'Non_unique' => 0, 'Seq_in_index' => 1];
            }

            return $rows;
        }

        /* BEFORE the module branch, deliberately: `qb0j_module` is a prefix of
           `qb0j_module_shop`, so testing for the shorter name first would hand
           the enablement check a module row and quietly answer the wrong
           question. */
        if (strpos($sql, _DB_PREFIX_ . 'module_shop') !== false) {
            return $this->moduleShops;
        }

        if (strpos($sql, _DB_PREFIX_ . 'module') !== false) {
            return $this->moduleRow === null ? [] : [$this->moduleRow];
        }

        if (strpos($sql, 'ts_schema_version') !== false) {
            return $this->history;
        }

        return [];
    }

    public function getValue($sql)
    {
        $sql = (string) $sql;

        /* SchemaVersionRepository::currentVersion() — newest row first. */
        if (strpos($sql, 'schema_version') !== false && strpos($sql, 'DESC') !== false) {
            if ($this->history === []) {
                return false;
            }

            $last = end($this->history);

            return $last['schema_version'];
        }

        return false;
    }

    private function tableIn(string $sql): string
    {
        if (preg_match('/`' . preg_quote(_DB_PREFIX_, '/') . '([a-z_]+)`/', $sql, $m) === 1) {
            return $m[1];
        }

        return '';
    }
}
