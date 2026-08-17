<?php
/**
 * TWIZA Solidarity — read-only checks on the module's own version state.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SELECT ONLY. NOTHING HERE REPAIRS ANYTHING.                            │
 * │                                                                         │
 * │  Deliberately: reconciling a version is a decision, taken by a human    │
 * │  who has read why the values disagree. A repair button here would be    │
 * │  a button that makes a symptom disappear (ADR-072).                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * These exist because P5.75 found a mismatch that nothing was watching for:
 * the code declared 0.6.0, the schema was fully at 5, every value the module
 * writes itself was correct — and `PREFIX_module`.`version` still read 0.4.0,
 * silently, for two phases. The Module Manager would have offered an upgrade
 * that had already happened (ADR-070).
 *
 * The `sample` field carries the actual values, because "these two disagree"
 * without saying what they are is not a diagnostic. No credential, path or
 * key is exposed — only version strings and file names.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Infrastructure\Installation\ModuleVersionReconciler;
use Twiza\Solidarity\Infrastructure\Source\ModuleSourceIndex;

final class VersionIntegrityRepository
{
    public const SEVERITY_ERROR = 'error';
    public const SEVERITY_WARNING = 'warning';

    /** @var \Db */
    private $db;

    /** @var ModuleVersionReconciler */
    private $reconciler;

    /** @var SchemaVersionRepository */
    private $versions;

    /**
     * The module's own source, read once for the whole request (ADR-199).
     *
     * @var ModuleSourceIndex
     */
    private $source;

    public function __construct(
        ?\Db $db = null,
        ?ModuleVersionReconciler $reconciler = null,
        ?SchemaVersionRepository $versions = null,
        ?ModuleSourceIndex $source = null
    ) {
        $this->db = $db ?: \Db::getInstance(_PS_USE_SQL_SLAVE_);
        $this->reconciler = $reconciler ?: new ModuleVersionReconciler($this->db);
        $this->versions = $versions ?: new SchemaVersionRepository($this->db);
        $this->source = $source ?: ModuleSourceIndex::shared();
    }

    /**
     * @return array<int, array{key:string, severity:string, count:int, sample:string, target:string}>
     */
    public function runAll(string $declaredVersion, string $declaredSchema, string $upgradeDir): array
    {
        $row = $this->reconciler->moduleRow();
        $moduleRowVersion = $row === null ? null : (string) $row['version'];
        $configModule = self::config(\Twiza\Solidarity\Infrastructure\Installation\ConfigurationInstaller::CFG_MODULE_VERSION);
        $registry = $this->versions->tableExists() ? $this->versions->currentVersion() : null;
        $configSchema = self::config(\Twiza\Solidarity\Infrastructure\Installation\ConfigurationInstaller::CFG_SCHEMA_VERSION);
        $history = $this->versions->tableExists() ? $this->versions->history() : [];
        $latestHistoryModule = $history === [] ? null : (string) end($history)['module_version'];
        $files = array_keys(ModuleVersionReconciler::upgradeFiles($upgradeDir));

        $out = [];

        /* 8 — first, because everything below reads that row. */
        $out[] = $this->result(
            'module_row_missing',
            self::SEVERITY_ERROR,
            $row === null ? 1 : 0,
            $row === null ? 'no row named "' . ModuleVersionReconciler::MODULE_NAME . '" in the module table' : ''
        );

        /* 9 */
        $badFormat = $moduleRowVersion !== null && !ModuleVersionReconciler::isValidVersion($moduleRowVersion);
        $out[] = $this->result(
            'module_row_version_invalid',
            self::SEVERITY_ERROR,
            $badFormat ? 1 : 0,
            $badFormat ? 'module row holds "' . $moduleRowVersion . '"' : ''
        );

        /* 1 — the P5.75 defect itself. */
        $rowMismatch = $moduleRowVersion !== null && $moduleRowVersion !== $declaredVersion;
        $out[] = $this->result(
            'module_version_row_mismatch',
            self::SEVERITY_ERROR,
            $rowMismatch ? 1 : 0,
            $rowMismatch ? 'code declares ' . $declaredVersion . ', module row reads ' . $moduleRowVersion : ''
        );

        /* 2 */
        $configMismatch = $configModule !== $declaredVersion;
        $out[] = $this->result(
            'module_version_config_mismatch',
            self::SEVERITY_ERROR,
            $configMismatch ? 1 : 0,
            $configMismatch
                ? 'code declares ' . $declaredVersion . ', TS_MODULE_VERSION reads ' . ($configModule ?? 'nothing')
                : ''
        );

        /* 3 — the config mirrors the registry; the registry is the truth. */
        $schemaMismatch = $registry !== null && $configSchema !== $registry;
        $out[] = $this->result(
            'schema_version_config_mismatch',
            self::SEVERITY_ERROR,
            $schemaMismatch ? 1 : 0,
            $schemaMismatch
                ? 'registry reads ' . $registry . ', TS_SCHEMA_VERSION reads ' . ($configSchema ?? 'nothing')
                : ''
        );

        /* 4 — history recording a module version the code has never been. */
        $historyAhead = $latestHistoryModule !== null
            && ModuleVersionReconciler::isValidVersion($latestHistoryModule)
            && version_compare($latestHistoryModule, $declaredVersion, '>');
        $out[] = $this->result(
            'schema_history_ahead_of_code',
            self::SEVERITY_ERROR,
            $historyAhead ? 1 : 0,
            $historyAhead
                ? 'history records module ' . $latestHistoryModule . ', code declares ' . $declaredVersion
                : ''
        );

        /* 5 — the shape P5.75 found: code ahead of the row while the schema is
               already current, so the pending "upgrade" is a phantom. */
        $phantom = $moduleRowVersion !== null
            && ModuleVersionReconciler::isValidVersion($moduleRowVersion)
            && version_compare($declaredVersion, $moduleRowVersion, '>')
            && $registry === $declaredSchema;
        $out[] = $this->result(
            'module_version_stale_schema_current',
            self::SEVERITY_ERROR,
            $phantom ? 1 : 0,
            $phantom
                ? 'schema is already ' . $declaredSchema . ' but the module row still reads ' . $moduleRowVersion
                : ''
        );

        /* 6 — a transition PrestaShop would want but has no file for. */
        $missingFiles = [];

        if ($moduleRowVersion !== null && ModuleVersionReconciler::isValidVersion($moduleRowVersion)) {
            foreach ($history as $entry) {
                $version = (string) $entry['module_version'];

                if (!ModuleVersionReconciler::isValidVersion($version)
                    || version_compare($version, $moduleRowVersion, '<=')
                    || version_compare($version, $declaredVersion, '>')) {
                    continue;
                }

                if (!in_array($version, $files, true)) {
                    $missingFiles[] = $version;
                }
            }
        }

        $out[] = $this->result(
            'upgrade_file_missing',
            self::SEVERITY_ERROR,
            count($missingFiles),
            implode(', ', $missingFiles)
        );

        /* 7 — a file for a version this code has never declared. */
        $unknownFiles = [];

        foreach ($files as $version) {
            if (version_compare($version, $declaredVersion, '>')) {
                $unknownFiles[] = 'upgrade-' . $version . '.php';
            }
        }

        $out[] = $this->result(
            'upgrade_file_above_declared',
            self::SEVERITY_WARNING,
            count($unknownFiles),
            implode(', ', $unknownFiles)
        );

        /* 10 */
        $duplicates = [];

        foreach (array_count_values(array_map('strval', array_column($history, 'schema_version'))) as $version => $count) {
            if ($count > 1) {
                $duplicates[] = $version . ' x' . $count;
            }
        }

        $out[] = $this->result(
            'schema_history_duplicate_version',
            self::SEVERITY_ERROR,
            count($duplicates),
            implode(', ', $duplicates)
        );

        /* 11 — P17. Exactly one class may walk the module's own source tree.

           Not a style rule. Fourteen diagnostics run on every load of the
           health screen, and until P17 eight of them read and re-tokenised the
           same 2.5 MB separately — one of them quadratically. That was 86% of
           a 876 ms page (ADR-199).

           This is the check that notices the day a fifteenth starts doing it
           again. It reads the shipped source, so it catches the code rather
           than the symptom, and it is normally zero. */
        $walkers = [];

        foreach ($this->source->paths(['src', 'controllers', 'upgrade']) as $path) {
            $name = basename($path);

            if ($name === 'ModuleSourceIndex.php') {
                continue;
            }

            /* Comments AND strings stripped. A file that explains the rule in
               a docblock is not breaking it, and neither is one that names the
               class in a quoted string — which is exactly what THIS check does
               two lines below, and what made it report itself the first time
               it ran.

               Fourth occurrence of that shape in this codebase (settlement,
               P14 refunds, P15 publication policy, now this), and the same
               answer each time: judge the tokens, not the prose (ADR-198). */
            if (strpos($this->source->withoutCommentsAndStrings($path), 'RecursiveDirectoryIterator') !== false) {
                $walkers[] = $name;
            }
        }

        sort($walkers);

        $out[] = $this->result(
            'module_source_walked_outside_index',
            self::SEVERITY_ERROR,
            count($walkers),
            implode(', ', $walkers)
        );

        /* 12 — and no file was opened twice while answering all of this. Zero
           whenever the index is used as intended; the counter is what makes
           "read once" a measured claim rather than an intention. */
        $out[] = $this->result(
            'module_source_read_more_than_once',
            self::SEVERITY_ERROR,
            $this->source->filesReadMoreThanOnce(),
            ''
        );

        /* 13 — P17-D5.0. Installed, active, hooked, tabbed — and switched off.

           `module.active` is not what PrestaShop asks. `Module::isEnabled()`
           reads `module_shop`, so a module can hold active = 1, keep all its
           hook registrations, serve all its BO tabs, and still have every one
           of those hooks silently skipped. Nothing looks wrong, which is
           precisely why it went unnoticed for three phases.

           `disable()` cannot produce that state on its own — it clears
           `active` once the last association is gone — so this pair is always
           the residue of a partial recovery. */
        $out[] = $this->enablementMismatch($row);

        return $out;
    }

    /**
     * @return array{key:string, severity:string, count:int, sample:string, target:string}
     */
    /**
     * `module.active` and `module_shop` disagreeing about the same module.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  MULTISTORE IS NOT A DEFECT.                                       │
     * │                                                                    │
     * │  A module enabled in two shops out of five is a normal, deliberate │
     * │  configuration, so this must never count shops. What it counts is  │
     * │  the pair that cannot be reached by any supported operation:       │
     * │                                                                    │
     * │    active = 1 with NO association  — enabled everywhere and        │
     * │                                      nowhere at once               │
     * │    active = 0 with an association  — disabled while still bound    │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * @param array<string,mixed>|null $row the module table row, or null
     *
     * @return array{key:string,severity:string,count:int,sample:string,target:string}
     */
    private function enablementMismatch(?array $row): array
    {
        /* A missing row is a different failure, already reported above. */
        if ($row === null) {
            return $this->result('module_shop_enablement_mismatch', self::SEVERITY_ERROR, 0, '');
        }

        $idModule = (int) $row['id_module'];
        $active = (int) $row['active'] === 1;

        $shops = (array) $this->db->executeS(
            'SELECT `id_shop` FROM `' . _DB_PREFIX_ . 'module_shop`
              WHERE `id_module` = ' . $idModule . '
              ORDER BY `id_shop` ASC');

        $associations = count($shops);

        if ($active && $associations === 0) {
            return $this->result('module_shop_enablement_mismatch', self::SEVERITY_ERROR, 1,
                'the module row is active but no shop association exists, '
                . 'so every hook is registered and none of them runs');
        }

        if (!$active && $associations > 0) {
            $ids = [];

            foreach ($shops as $shop) {
                $ids[] = '#' . (int) $shop['id_shop'];
            }

            return $this->result('module_shop_enablement_mismatch', self::SEVERITY_ERROR, 1,
                'the module row is inactive but still associated with shop '
                . implode(', ', $ids));
        }

        return $this->result('module_shop_enablement_mismatch', self::SEVERITY_ERROR, 0, '');
    }

    private function result(string $key, string $severity, int $count, string $sample): array
    {
        return [
            'key' => $key,
            'severity' => $severity,
            'count' => $count,
            'sample' => $count > 0 ? $sample : '',
            'target' => 'AdminTwizaSolidarity',
        ];
    }

    private static function config(string $key): ?string
    {
        $value = \Configuration::get($key);

        return $value === false || $value === null || $value === '' ? null : (string) $value;
    }
}
