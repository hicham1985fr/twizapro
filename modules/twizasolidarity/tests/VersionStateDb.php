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
     * A complete, healthy schema-5 installation.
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

        $db->history = [
            ['schema_version' => '1', 'module_version' => '0.2.0', 'applied_at' => '2026-07-31 17:31:52', 'note' => 'initial install'],
            ['schema_version' => '2', 'module_version' => '0.3.0', 'applied_at' => '2026-07-31 18:10:28', 'note' => 'upgrade 0.2.0 -> 0.3.0'],
            ['schema_version' => '3', 'module_version' => '0.4.0', 'applied_at' => '2026-07-31 22:53:00', 'note' => 'upgrade 0.3.0 -> 0.4.0'],
            ['schema_version' => '4', 'module_version' => '0.5.0', 'applied_at' => '2026-08-01 00:07:09', 'note' => 'P4'],
            ['schema_version' => '5', 'module_version' => '0.6.0', 'applied_at' => '2026-08-01 01:16:50', 'note' => 'P5'],
        ];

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
