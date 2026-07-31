<?php
/**
 * TWIZA Solidarity — schema version registry.
 *
 * The registry is an APPEND-ONLY history: every install and every future
 * migration adds one row. The most recent row is the current state.
 *
 * Why a table rather than a Configuration key alone (see ADR-022):
 *   - a Configuration key holds one value, so it cannot express migration
 *     ordering or history;
 *   - Configuration is removed by an over-eager uninstall, whereas retained
 *     business schema must stay detectable;
 *   - the table itself IS the retained-schema signal: if it exists, a previous
 *     installation left structures behind.
 *
 * A Configuration mirror (TS_SCHEMA_VERSION) is kept as a fallback for the case
 * where the table is missing but configuration survived. Behaviour when BOTH are
 * missing is defined explicitly: the installation is treated as fresh.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Infrastructure\Persistence;

if (!defined('_PS_VERSION_')) {
    exit;
}

class SchemaVersionRepository
{
    /** Table name WITHOUT prefix. The prefix is always applied dynamically. */
    public const TABLE = 'ts_schema_version';

    /** Configuration mirror, used only as a fallback. */
    public const CFG_SCHEMA_VERSION = 'TS_SCHEMA_VERSION';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /** Fully-qualified, prefixed table name. */
    public function tableName(): string
    {
        return _DB_PREFIX_ . self::TABLE;
    }

    /**
     * Does the registry table physically exist?
     * This is the primary retained-schema signal.
     */
    public function tableExists(): bool
    {
        $sql = 'SHOW TABLES LIKE \'' . pSQL($this->tableName()) . '\'';

        return (bool) $this->db->executeS($sql);
    }

    /**
     * The currently applied schema version, or null when nothing is installed.
     *
     * Resolution order:
     *   1. newest row in the registry table (authoritative);
     *   2. TS_SCHEMA_VERSION configuration mirror (fallback);
     *   3. null — treated as a fresh installation.
     */
    public function currentVersion(): ?string
    {
        if ($this->tableExists()) {
            $value = $this->db->getValue(
                'SELECT `schema_version` FROM `' . $this->tableName() . '`'
                . ' ORDER BY `id_ts_schema_version` DESC'
            );

            if ($value !== false && $value !== null && $value !== '') {
                return (string) $value;
            }
        }

        if (class_exists('\Configuration')) {
            $mirror = \Configuration::get(self::CFG_SCHEMA_VERSION);

            if ($mirror !== false && $mirror !== null && $mirror !== '') {
                return (string) $mirror;
            }
        }

        return null;
    }

    /**
     * Record an applied schema version. Idempotent by (schema_version): calling
     * it twice for the same version does not add a second row.
     *
     * @return bool true when the state is correct afterwards, whether or not a
     *              row was actually inserted
     */
    public function record(string $schemaVersion, string $moduleVersion, string $note = ''): bool
    {
        if (!$this->tableExists()) {
            return false;
        }

        if ($this->hasVersion($schemaVersion)) {
            return true;
        }

        return (bool) $this->db->insert(
            self::TABLE,
            [
                'schema_version' => pSQL($schemaVersion),
                'module_version' => pSQL($moduleVersion),
                'applied_at' => date('Y-m-d H:i:s'),
                'note' => pSQL($note),
            ],
            false,
            true,
            \Db::INSERT_IGNORE
        );
    }

    public function hasVersion(string $schemaVersion): bool
    {
        if (!$this->tableExists()) {
            return false;
        }

        return (bool) $this->db->getValue(
            'SELECT `id_ts_schema_version` FROM `' . $this->tableName() . '`'
            . ' WHERE `schema_version` = \'' . pSQL($schemaVersion) . '\''
        );
    }

    /** Full applied history, oldest first. Used by the health page. */
    public function history(): array
    {
        if (!$this->tableExists()) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT `schema_version`, `module_version`, `applied_at`, `note`'
            . ' FROM `' . $this->tableName() . '`'
            . ' ORDER BY `id_ts_schema_version` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    public function rowCount(): int
    {
        if (!$this->tableExists()) {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . $this->tableName() . '`'
        );
    }
}
