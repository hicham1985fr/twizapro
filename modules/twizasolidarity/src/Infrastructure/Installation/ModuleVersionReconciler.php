<?php
/**
 * TWIZA Solidarity — module version-state reconciliation.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS IS NOT AN UPGRADE PATH, AND IT MUST NEVER BECOME ONE.             │
 * │                                                                         │
 * │  It writes exactly two pieces of METADATA — `PREFIX_module`.`version`   │
 * │  and `TS_MODULE_VERSION` — and only after proving that every schema     │
 * │  the declared version implies is already fully applied.                 │
 * │                                                                         │
 * │  It creates no table, runs no migration, and writes no schema-history   │
 * │  row. Schema history records what actually happened; inventing a row    │
 * │  to make metadata look tidy would destroy the only record of the real   │
 * │  sequence (ADR-071).                                                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Why it exists: P4 and P5 were applied by a CLI harness that called the
 * `upgrade_module_*()` functions **directly**. Those functions write
 * `TS_SCHEMA_VERSION`, `TS_MODULE_VERSION` and the schema-history row
 * themselves, so all three were correct — but `PREFIX_module`.`version` is
 * written only by `Module::upgradeModuleVersion()`, which lives inside
 * `Module::runUpgradeModule()`, and nothing called it. The row stayed at the
 * last version that *had* gone through the full lifecycle (ADR-070).
 *
 * The supported repair is to complete the lifecycle — see `cli/upgrade.php`,
 * which drives PrestaShop's own machinery. This class is the guard that runs
 * first, and the fallback for the case where the lifecycle cannot run.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Installation;

use Twiza\Solidarity\Infrastructure\Persistence\SchemaVersionRepository;

final class ModuleVersionReconciler
{
    public const MODULE_NAME = 'twizasolidarity';

    /** Every schema version this module has ever defined, in order. */
    public const EXPECTED_SCHEMA_VERSIONS = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12', '13', '14', '15', '16', '17', '18', '19', '20', '21', '22', '23', '24', '25', '26', '27', '28', '29', '30', '31', '32', '33', '34', '35', '36', '37', '38', '39', '40', '41', '42', '43', '44', '45', '46', '47', '48', '49', '50', '51', '52', '53', '54', '55', '56', '57', '58', '59', '60', '61', '62'];

    /**
     * Columns that must exist for the P4 and P5 tables to count as applied.
     *
     * Not the whole column list — the ones a half-applied migration would be
     * missing, plus the ones later phases depend on.
     */
    public const REQUIRED_COLUMNS = [
        'ts_cooperative_product_offer' => [
            'id_ts_cooperative_product_offer', 'code', 'id_ts_cooperative', 'id_product',
            'id_product_attribute', 'purchase_price', 'currency_iso', 'default_supply_mode',
            'status', 'eligibility_status', 'active',
        ],
        'ts_offer_price_history' => [
            'id_ts_offer_price_history', 'id_ts_cooperative_product_offer',
            'old_price', 'new_price', 'currency_iso', 'changed_at',
            /* SSP-4. A price history without it cannot say which proposal a
               transition came from, and schema 20 is not applied. */
            'id_ts_offer_revision',
        ],
        'ts_stock_batch' => [
            'id_ts_stock_batch', 'code', 'id_ts_cooperative_product_offer',
            'id_ts_cooperative_snapshot', 'id_product_snapshot', 'id_product_attribute_snapshot',
            'purchase_price_snapshot', 'currency_iso_snapshot', 'supply_mode_snapshot', 'status',
        ],
        'ts_stock_movement' => [
            'id_ts_stock_movement', 'id_ts_stock_batch', 'id_ts_storage_location',
            'movement_type', 'quantity_delta', 'idempotency_key', 'payload_fingerprint',
            'correlation_key', 'reference_type', 'reverses_movement_id', 'actor_type',
        ],
        /* SSP-3B. `pending_offer_key` is the generated column the one-pending
           rule is enforced by; a table created without it would accept two
           pending revisions and nothing in PHP would notice. */
        'ts_cooperative_product_offer_revision' => [
            'id_ts_offer_revision', 'code', 'id_ts_cooperative_product_offer',
            'id_ts_cooperative', 'revision_status', 'purchase_price',
            'base_fingerprint', 'created_by_customer', 'pending_offer_key',
        ],
        /* SSP-5. `resulting_id_product` is the whole materialisation record;
           a table without it cannot say which catalogue product a proposal
           became. */
        'ts_product_proposal' => [
            'id_ts_product_proposal', 'code', 'id_ts_cooperative', 'status',
            'proposed_name', 'requested_purchase_price', 'created_by_customer',
            'resulting_id_product', 'resulting_id_ts_cooperative_product_offer',
            'open_proposal_key',
        ],
    ];

    /**
     * Indexes without which the guarantees those phases claim are not real.
     *
     * `idempotency_key` in particular: P5 says a retry cannot post twice
     * *because the database refuses it*. If that index were missing the claim
     * would be false, and reconciling the version would be endorsing it.
     */
    public const REQUIRED_INDEXES = [
        'ts_cooperative_product_offer' => ['code'],
        'ts_stock_batch' => ['code'],
        'ts_stock_movement' => ['idempotency_key'],
        /* Without this one, "at most one pending revision per offer" is a
           sentence in a document rather than a guarantee (D7, ADR-213). */
        'ts_cooperative_product_offer_revision' => ['pending_offer_key'],
        /* Without this, "one open proposal per cooperative per name" is a
           sentence in a document rather than a guarantee (SSP-5). */
        'ts_product_proposal' => ['open_proposal_key'],
    ];

    /** @var \Db */
    private $db;

    /** @var SchemaVersionRepository */
    private $versions;

    /** @var string[] */
    private $problems = [];

    public function __construct(?\Db $db = null, ?SchemaVersionRepository $versions = null)
    {
        $this->db = $db ?: \Db::getInstance();
        $this->versions = $versions ?: new SchemaVersionRepository($this->db);
    }

    /** @return string[] */
    public function getProblems(): array
    {
        return $this->problems;
    }

    /* ═══════════════════════ The version state ═══════════════════════ */

    /**
     * Every version value that should agree, and where it lives.
     *
     * @return array{declared:string, schema:string, module_row:string|null,
     *               config_module:string|null, config_schema:string|null,
     *               registry:string|null, registry_module:string|null}
     */
    public function state(string $declaredVersion, string $declaredSchema): array
    {
        $row = $this->moduleRow();
        $history = $this->versions->tableExists() ? $this->versions->history() : [];
        $latest = $history === [] ? null : end($history);

        return [
            'declared' => $declaredVersion,
            'schema' => $declaredSchema,
            'module_row' => $row === null ? null : (string) $row['version'],
            'config_module' => self::configOrNull(ConfigurationInstaller::CFG_MODULE_VERSION),
            'config_schema' => self::configOrNull(ConfigurationInstaller::CFG_SCHEMA_VERSION),
            'registry' => $this->versions->tableExists() ? $this->versions->currentVersion() : null,
            'registry_module' => $latest === null ? null : (string) $latest['module_version'],
        ];
    }

    /** Is every version value already coherent? */
    public function isCoherent(string $declaredVersion, string $declaredSchema): bool
    {
        $state = $this->state($declaredVersion, $declaredSchema);

        return $state['module_row'] === $declaredVersion
            && $state['config_module'] === $declaredVersion
            && $state['config_schema'] === $declaredSchema
            && $state['registry'] === $declaredSchema;
    }

    /* ═══════════════════════ Preconditions ═══════════════════════ */

    /**
     * Prove the schema the declared version implies is fully applied.
     *
     * Returns the list of reasons it is NOT safe to reconcile. An empty list
     * is the only thing that authorises a write.
     *
     * @return string[]
     */
    public function verify(string $declaredVersion, string $declaredSchema): array
    {
        $this->problems = [];

        /* The code must declare exactly what we are reconciling to. */
        if (!self::isValidVersion($declaredVersion)) {
            $this->problems[] = sprintf('The declared module version "%s" is not a valid version string.', $declaredVersion);
        }

        /* 1. Every owned table exists. */
        foreach (SchemaInstaller::OWNED_TABLES as $table) {
            if (!$this->tableExists($table)) {
                $this->problems[] = sprintf('Owned table "%s" is missing.', $table);
            }
        }

        /* 2. The schema registry exists and reads exactly the declared schema. */
        if (!$this->versions->tableExists()) {
            $this->problems[] = 'The schema-version registry table does not exist.';

            return $this->problems;
        }

        $current = $this->versions->currentVersion();

        if ($current !== $declaredSchema) {
            $this->problems[] = sprintf(
                'The schema registry reads "%s" but the code declares schema "%s".',
                $current === null ? 'nothing' : $current,
                $declaredSchema
            );
        }

        /* 3. Exactly one history row per expected version — no duplicate, no
              gap, and nothing above what the code knows about. */
        $history = $this->versions->history();
        $recorded = array_map('strval', array_column($history, 'schema_version'));
        $counts = array_count_values($recorded);

        foreach ($counts as $version => $count) {
            if ($count > 1) {
                $this->problems[] = sprintf('Schema version %s is recorded %d times in the history.', $version, $count);
            }
        }

        foreach (self::EXPECTED_SCHEMA_VERSIONS as $version) {
            if (!in_array($version, $recorded, true)) {
                $this->problems[] = sprintf('Schema version %s has no history row: a migration is missing.', $version);
            }

            if ((int) $version > (int) $declaredSchema) {
                continue;
            }
        }

        foreach ($recorded as $version) {
            if (!in_array($version, self::EXPECTED_SCHEMA_VERSIONS, true)) {
                $this->problems[] = sprintf('Schema version %s is recorded but unknown to this code.', $version);
            }

            if ((int) $version > (int) $declaredSchema) {
                $this->problems[] = sprintf(
                    'Schema version %s is higher than the declared schema %s: this installation is ahead of the code.',
                    $version,
                    $declaredSchema
                );
            }
        }

        /* 4. Every table each recorded schema version introduced is present.
              A migration recorded but half applied is the dangerous case, and
              this is what proves it did not happen. */
        foreach ($recorded as $version) {
            foreach (SchemaInstaller::TABLES_BY_SCHEMA_VERSION[$version] ?? [] as $table) {
                if (!$this->tableExists($table)) {
                    $this->problems[] = sprintf(
                        'Schema version %s is recorded but its table "%s" is missing: that migration is partial.',
                        $version,
                        $table
                    );
                }
            }
        }

        /* 5. The P4 and P5 structures carry the columns and indexes their
              guarantees depend on. */
        foreach (self::REQUIRED_COLUMNS as $table => $columns) {
            if (!$this->tableExists($table)) {
                continue;
            }

            $present = $this->columnsOf($table);

            foreach ($columns as $column) {
                if (!in_array($column, $present, true)) {
                    $this->problems[] = sprintf('Table "%s" is missing the column "%s".', $table, $column);
                }
            }
        }

        foreach (self::REQUIRED_INDEXES as $table => $columns) {
            if (!$this->tableExists($table)) {
                continue;
            }

            foreach ($columns as $column) {
                if (!$this->hasUniqueIndexOn($table, $column)) {
                    $this->problems[] = sprintf(
                        'Table "%s" has no UNIQUE index on "%s": a guarantee this version claims is not enforced.',
                        $table,
                        $column
                    );
                }
            }
        }

        /* 6. The module row exists and is ours. */
        $row = $this->moduleRow();

        if ($row === null) {
            $this->problems[] = sprintf('There is no "%s" row in the module table.', self::MODULE_NAME);
        } elseif ((string) $row['name'] !== self::MODULE_NAME) {
            $this->problems[] = 'The module row does not refer to this module.';
        } elseif (!self::isValidVersion((string) $row['version'])) {
            $this->problems[] = sprintf('The module row holds "%s", which is not a valid version string.', (string) $row['version']);
        } elseif (version_compare((string) $row['version'], $declaredVersion, '>')) {
            $this->problems[] = sprintf(
                'The module row reads %s, which is HIGHER than the declared %s: the code is older than the installation.',
                (string) $row['version'],
                $declaredVersion
            );
        }

        return $this->problems;
    }

    /* ═══════════════════════ The write ═══════════════════════ */

    /**
     * Bring the metadata into line with the declared version.
     *
     * Idempotent: when everything already agrees it writes nothing and reports
     * `already_coherent`.
     *
     * @return array{status:string, changed:string[], problems:string[]}
     */
    public function reconcile(string $declaredVersion, string $declaredSchema): array
    {
        $problems = $this->verify($declaredVersion, $declaredSchema);

        if ($problems !== []) {
            return ['status' => 'refused', 'changed' => [], 'problems' => $problems];
        }

        if ($this->isCoherent($declaredVersion, $declaredSchema)) {
            return ['status' => 'already_coherent', 'changed' => [], 'problems' => []];
        }

        $changed = [];
        $row = $this->moduleRow();

        if ($row !== null && (string) $row['version'] !== $declaredVersion) {
            $written = $this->db->update(
                'module',
                ['version' => pSQL($declaredVersion)],
                '`name` = \'' . pSQL(self::MODULE_NAME) . '\'',
                0,
                false,
                true
            );

            if (!$written) {
                return [
                    'status' => 'failed',
                    'changed' => $changed,
                    'problems' => ['The module row version could not be written.'],
                ];
            }

            $changed[] = sprintf('%smodule.version %s -> %s', _DB_PREFIX_, (string) $row['version'], $declaredVersion);
        }

        if (self::configOrNull(ConfigurationInstaller::CFG_MODULE_VERSION) !== $declaredVersion) {
            $previous = self::configOrNull(ConfigurationInstaller::CFG_MODULE_VERSION);
            \Configuration::updateValue(ConfigurationInstaller::CFG_MODULE_VERSION, $declaredVersion);
            $changed[] = sprintf(
                '%s %s -> %s',
                ConfigurationInstaller::CFG_MODULE_VERSION,
                $previous === null ? 'unset' : $previous,
                $declaredVersion
            );
        }

        /* TS_SCHEMA_VERSION mirrors the registry, which is the truth. It is
           refreshed from the registry, never from the declared value, so a
           mismatch cannot be papered over here. */
        $registry = $this->versions->currentVersion();

        if ($registry !== null && self::configOrNull(ConfigurationInstaller::CFG_SCHEMA_VERSION) !== $registry) {
            $previous = self::configOrNull(ConfigurationInstaller::CFG_SCHEMA_VERSION);
            \Configuration::updateValue(ConfigurationInstaller::CFG_SCHEMA_VERSION, $registry);
            $changed[] = sprintf(
                '%s %s -> %s (from the registry)',
                ConfigurationInstaller::CFG_SCHEMA_VERSION,
                $previous === null ? 'unset' : $previous,
                $registry
            );
        }

        return ['status' => 'reconciled', 'changed' => $changed, 'problems' => []];
    }

    /* ═══════════════════════ Reads ═══════════════════════ */

    /** @return array<string, mixed>|null */
    public function moduleRow(): ?array
    {
        $rows = $this->db->executeS(
            'SELECT `id_module`, `name`, `version`, `active`
             FROM `' . _DB_PREFIX_ . 'module`
             WHERE `name` = \'' . pSQL(self::MODULE_NAME) . '\''
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * Upgrade files on disk, keyed by the version they upgrade TO.
     *
     * @return array<string, string>
     */
    public static function upgradeFiles(string $directory): array
    {
        $found = [];

        foreach ((array) glob(rtrim($directory, '/') . '/upgrade-*.php') as $path) {
            if (preg_match('/upgrade-(\d+\.\d+\.\d+)\.php$/', (string) $path, $m) === 1) {
                $found[$m[1]] = (string) $path;
            }
        }

        uksort($found, 'version_compare');

        return $found;
    }

    /**
     * The upgrade files PrestaShop would run, given a registered version.
     *
     * Mirrors `Module::loadUpgradeVersionList()`: a file counts when its
     * version is `<=` the declared version and `>` the registered one. This is
     * a read-only simulation — the core method has a side effect (it writes the
     * module version when the list comes out empty), which is exactly what a
     * "what would happen if I looked at the Module Manager" question must not
     * trigger.
     *
     * @return string[] versions, in the order PrestaShop would apply them
     */
    public static function pendingUpgrades(string $directory, string $declaredVersion, string $registeredVersion): array
    {
        $pending = [];

        foreach (array_keys(self::upgradeFiles($directory)) as $version) {
            if (version_compare($version, $declaredVersion, '<=')
                && version_compare($version, $registeredVersion, '>')) {
                $pending[] = $version;
            }
        }

        return $pending;
    }

    public function tableExists(string $table): bool
    {
        $rows = $this->db->executeS('SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\'');

        return is_array($rows) && $rows !== [];
    }

    /** @return string[] */
    public function columnsOf(string $table): array
    {
        $rows = $this->db->executeS('SHOW COLUMNS FROM `' . _DB_PREFIX_ . bqSQL($table) . '`');
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[] = (string) $row['Field'];
        }

        return $out;
    }

    public function hasUniqueIndexOn(string $table, string $column): bool
    {
        $rows = $this->db->executeS('SHOW INDEX FROM `' . _DB_PREFIX_ . bqSQL($table) . '`');

        foreach (is_array($rows) ? $rows : [] as $row) {
            if ((string) $row['Column_name'] === $column
                && (int) $row['Non_unique'] === 0
                && (int) $row['Seq_in_index'] === 1) {
                return true;
            }
        }

        return false;
    }

    public static function isValidVersion(?string $version): bool
    {
        return $version !== null && preg_match('/^\d+\.\d+\.\d+$/', $version) === 1;
    }

    private static function configOrNull(string $key): ?string
    {
        $value = \Configuration::get($key);

        return $value === false || $value === null || $value === '' ? null : (string) $value;
    }
}
