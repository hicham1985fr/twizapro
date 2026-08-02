<?php
/**
 * TWIZA Solidarity — thirty-three read-only checks on stock coexistence.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS FILE WRITES NOTHING. WHAT IT CHECKS IS WHERE WRITING MAY HAPPEN.  │
 * │                                                                         │
 * │  Two of these checks scan the whole module for a write to PrestaShop's  │
 * │  stock table. They are the most important checks in the file, because   │
 * │  the defect they look for is a line of code.                            │
 * │                                                                         │
 * │  What they assert has CHANGED, and the old wording of this header       │
 * │  outlived it. P5 promised TWIZA would never write `stock_available`     │
 * │  (ADR-061), P7A restated it (ADR-097) and P14 kept it (ADR-186). P15    │
 * │  took the governance decision those ADRs deferred: the write is         │
 * │  permitted, under `advisory`, through a publication a named employee    │
 * │  approved, and only via PrestaShop's own API (ADR-190, ADR-191).        │
 * │                                                                         │
 * │  So the scans now assert something NARROWER, not something gone:        │
 * │    - no SQL write against `stock_available` anywhere, still;            │
 * │    - the `StockAvailable` API called from exactly ONE file;             │
 * │    - no mode permitting a write outside `advisory` (ADR-190);           │
 * │    - no unattended mode implemented at all (ADR-201);                   │
 * │    - more than one shop refused outright (ADR-200).                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Coexistence\CoexistenceMode;
use Twiza\Solidarity\Domain\Coexistence\ParityClassification;
use Twiza\Solidarity\Domain\Coexistence\ShopScopePolicy;
use Twiza\Solidarity\Domain\Coexistence\StockAvailableCoexistencePolicy;
use Twiza\Solidarity\Infrastructure\Source\ModuleSourceIndex;

final class ParityIntegrityRepository
{
    public const SEVERITY_ERROR = 'error';
    public const SEVERITY_WARNING = 'warning';
    private const SAMPLE_LIMIT = 5;

    /** @var \Db */
    private $db;

    /**
     * The module's own source, read once for the whole request.
     *
     * Injectable so a test can point it somewhere else; shared by default so
     * fourteen repositories stop reading the same 2.5 MB separately.
     *
     * @var ModuleSourceIndex
     */
    private $source;

    public function __construct(?\Db $db = null, ?ModuleSourceIndex $source = null)
    {
        $this->db = $db ?: \Db::getInstance();
        $this->source = $source ?: ModuleSourceIndex::shared();
    }

    /** @return string[] */
    public static function keys(): array
    {
        return [
            /* The two that matter most. */
            'coexistence_module_writes_stock_available',
            'coexistence_module_calls_stockavailable_api',
            /* Mode */
            'coexistence_mode_unknown',
            'coexistence_mode_not_implemented',
            'coexistence_write_would_be_permitted',
            'coexistence_unattended_mode_implemented',
            'coexistence_multi_shop_unsupported',
            'coexistence_products_span_shops',
            /* Structure */
            'parity_snapshot_table_missing',
            'parity_snapshot_unique_key_missing',
            /* Snapshot integrity */
            'parity_snapshot_invalid_classification',
            'parity_snapshot_invalid_risk',
            'parity_snapshot_without_employee',
            'parity_snapshot_without_policy_version',
            'parity_snapshot_magnitude_mismatch',
            'parity_snapshot_magnitude_on_agreed_row',
            'parity_snapshot_untracked_marked_divergent',
            'parity_snapshot_duplicate_row_in_run',
            'parity_snapshot_negative_shop_quantity',
            /* What the measurement found, reported as diagnostics too */
            'coexistence_oversell_risk_rows',
            'coexistence_undersell_risk_rows',
            'coexistence_ledger_negative_rows',
            'coexistence_never_measured',
            /* P15 — the publication tables and what they hold. These were
               produced by runAll() from the day P15 shipped and were never
               added here, so the declared list under-described the file.
               A declaration that disagrees with the code is worse than no
               declaration (ADR-198). */
            'publication_table_missing',
            'publication_unique_key_missing',
            'publication_stuck_applying',
            'publication_applied_without_date',
            'publication_reverted_without_quantity',
            'publication_never_verified',
            /* P16 — the recovery that finishes them. */
            'publication_recovery_never_finished',
            'publication_recovery_counts_disagree',
            'publication_recovery_orphaned',
            'publication_recovery_attempt_duplicated',
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function runAll(): array
    {
        if (!$this->tableExists('ts_stock_parity_snapshot')) {
            /* Before schema 14 there is nothing to check, and reporting twenty
               clean checks that never ran would be a lie by omission. */
            return [];
        }

        return array_merge(
            $this->boundaryChecks(),
            $this->modeChecks(),
            $this->structureChecks(),
            $this->snapshotChecks(),
            $this->publicationChecks(),
            $this->recoveryChecks(),
            $this->findingChecks()
        );
    }

    /**
     * The two source scans.
     *
     * @return array<int, array<string, mixed>>
     */
    private function boundaryChecks(): array
    {
        $writers = [];
        $callers = [];

        foreach ($this->sourcePaths() as $path) {
            $name = basename($path);

            /* This file is skipped: it SEARCHES for those strings, so scanning
               it finds its own search terms. Same trap as the settlement and
               reversal scans, same fix. */
            if ($name === 'ParityIntegrityRepository.php') {
                continue;
            }

            $code = $this->source->withoutComments($path);
            /* Word-anchored, comments already stripped. `updated_at` contains
               the word UPDATE, which is how a guard of exactly this shape
               passed vacuously from P5 to P11. */
            if (preg_match('/\b(INSERT\s+INTO|UPDATE|DELETE\s+FROM|REPLACE\s+INTO)\b[^;]{0,200}stock_available/i', $code)) {
                $writers[] = $name;
            }

            /* The ORM route to the same table. P15 permits it from ONE file —
               `StockAvailableWriter`, whose whole job is to ask PrestaShop to
               make the change (ADR-191). Every other file is still a finding:
               the boundary moved to a named door, it did not disappear.

               Strings are stripped as well as comments, because a file that
               DOCUMENTS the door in prose is not walking through it — which is
               exactly what `StockPublicationPolicy::describe()` does. */
            if ($name === 'StockAvailableWriter.php') {
                continue;
            }

            $calls = $this->source->withoutCommentsAndStrings($path);

            if (preg_match('/StockAvailable::(setQuantity|updateQuantity|synchronize|removeProductFromStockAvailable)/', $calls)
                || preg_match('/new\s+StockAvailable\s*\(/', $calls)) {
                $callers[] = $name;
            }
        }

        sort($writers);
        sort($callers);

        return [
            $this->staticResult('coexistence_module_writes_stock_available', self::SEVERITY_ERROR,
                count($writers), implode(', ', $writers)),
            $this->staticResult('coexistence_module_calls_stockavailable_api', self::SEVERITY_ERROR,
                count($callers), implode(', ', $callers)),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function modeChecks(): array
    {
        $stored = \Configuration::get(StockAvailableCoexistencePolicy::CONFIG_MODE);
        $mode = (string) ($stored === false ? '' : $stored);

        $unknown = $mode !== '' && !CoexistenceMode::isValid($mode) ? 1 : 0;
        $unbuilt = CoexistenceMode::isValid($mode) && !CoexistenceMode::isImplemented($mode) ? 1 : 0;

        /* The check that would catch the day somebody widened the policy.

           P15 makes `advisory` permit a write, deliberately and on the record
           (ADR-190). So the finding is no longer "a write is permitted" — it
           is "a write is permitted in a mode that was never granted one",
           which is what a quiet edit to `permitWrite()` would look like. */
        $widened = [];

        foreach (CoexistenceMode::all() as $candidate) {
            if ($candidate === CoexistenceMode::ADVISORY) {
                continue;
            }

            if (StockAvailableCoexistencePolicy::permitWrite($candidate)['allowed']) {
                $widened[] = $candidate;
            }
        }

        /* There is deliberately NO check for "this shop is in advisory mode".

           `integrityProblemCount()` counts warnings as problems, so such a
           check would leave the health screen permanently unclean for a
           configuration the module supports and an operator chose on purpose —
           and a diagnostic that fires on a legitimate state teaches people to
           ignore diagnostics. The mode is already on the screen, in words, in
           the panel directly above (ADR-195). */

        /* P18 — an installation the publication path cannot address.

           The ledger has no shop dimension: a batch sits at a sales point, not
           at a shop. On one shop that is exactly right; on two the comparison
           joins a shop-less number to a shop-keyed table, and the old code
           resolved the ambiguity by letting the last row read win.

           Reported as an error rather than a warning because on such an
           installation every figure on the coexistence panel is derived from an
           arbitrary shop (ADR-200). */
        $repository = new StockParityRepository($this->db);
        $shops = $repository->shopCount();
        $scope = ShopScopePolicy::evaluate($shops,
            method_exists('\Shop', 'isFeatureActive') ? (bool) \Shop::isFeatureActive() : false);

        /* P19 — the governance decision, enforced.

           ADR-190 reserved the authoritative modes for an explicit governance
           decision. P19 took that decision and REFUSED it on evidence
           (ADR-201). This check is what notices if somebody implements one
           anyway: it counts modes that are built AND would write with no
           person deciding.

           `advisory` writes, but only what an operator approved, so it is not
           counted. Zero while the decision stands, and it can only become
           non-zero by editing `CoexistenceMode::implemented()`. */
        $unattended = [];

        foreach (CoexistenceMode::implemented() as $candidate) {
            if ($candidate !== CoexistenceMode::ADVISORY
                && CoexistenceMode::wouldWriteStockAvailable($candidate)) {
                $unattended[] = $candidate;
            }
        }

        return [
            $this->staticResult('coexistence_unattended_mode_implemented', self::SEVERITY_ERROR,
                count($unattended), implode(', ', $unattended)),
            $this->staticResult('coexistence_multi_shop_unsupported', self::SEVERITY_ERROR,
                $scope['supported'] ? 0 : 1, $scope['supported'] ? '' : $shops . ' shops'),
            /* The concrete evidence, countable on any installation: rows the
               comparison would silently collapse into one. */
            $this->staticResult('coexistence_products_span_shops', self::SEVERITY_ERROR,
                $repository->productsSpanningShops(), ''),
            $this->staticResult('coexistence_mode_unknown', self::SEVERITY_ERROR, $unknown, $mode),
            $this->staticResult('coexistence_mode_not_implemented', self::SEVERITY_ERROR,
                $unbuilt, $unbuilt === 1 ? $mode : ''),
            $this->staticResult('coexistence_write_would_be_permitted', self::SEVERITY_ERROR,
                count($widened), implode(', ', $widened)),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function structureChecks(): array
    {
        $missing = $this->tableExists('ts_stock_parity_snapshot') ? 0 : 1;
        $key = $this->indexExists('ts_stock_parity_snapshot', 'uq_ts_stock_parity_operation') ? 0 : 1;

        /* The P15 tables, and the two unique keys idempotency rests on. A
           missing key would not fail anything until the day a publication was
           applied twice, which is the worst possible day to find out. */
        $publicationTables = [];

        foreach (['ts_stock_publication', 'ts_stock_publication_line',
                  'ts_stock_publication_recovery'] as $table) {
            if (!$this->tableExists($table)) {
                $publicationTables[] = $table;
            }
        }

        $publicationKeys = [];

        foreach (['ts_stock_publication' => 'uq_ts_stock_publication_operation',
                  'ts_stock_publication_line' => 'uq_ts_stock_publication_line_operation',
                  'ts_stock_publication_recovery' => 'uq_ts_stock_publication_recovery_operation'] as $table => $index) {
            if ($this->tableExists($table) && !$this->indexExists($table, $index)) {
                $publicationKeys[] = $index;
            }
        }

        return [
            $this->staticResult('parity_snapshot_table_missing', self::SEVERITY_ERROR,
                $missing, $missing ? 'ts_stock_parity_snapshot' : ''),
            $this->staticResult('parity_snapshot_unique_key_missing', self::SEVERITY_ERROR,
                $key, $key ? 'uq_ts_stock_parity_operation' : ''),
            $this->staticResult('publication_table_missing', self::SEVERITY_ERROR,
                count($publicationTables), implode(', ', $publicationTables)),
            $this->staticResult('publication_unique_key_missing', self::SEVERITY_ERROR,
                count($publicationKeys), implode(', ', $publicationKeys)),
        ];
    }

    /**
     * Publications that never finished, and lines that disagree with them.
     *
     * @return array<int, array<string, mixed>>
     */
    private function publicationChecks(): array
    {
        if (!$this->tableExists('ts_stock_publication')) {
            return [];
        }

        /* A publication left claimed. It may have moved some quantities before
           it stopped, so it is an error and not a curiosity — somebody has to
           decide whether to put those quantities back. */
        $stuck = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_stock_publication`
             WHERE `status` = "applying"');

        /* A line marked applied with nothing recording when. The pair is
           written in one update, so a gap means a hand-edited row. */
        $undated = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_stock_publication_line`
             WHERE `applied` = 1 AND `applied_at` IS NULL');

        /* A line restored without recording what it restored to — the same
           shape of defect on the reverse path. */
        $unrestored = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_stock_publication_line`
             WHERE `reverted` = 1 AND `restored_quantity` IS NULL');

        /* A written publication nobody measured afterwards. A warning: the
           write is not wrong, but nothing independent has confirmed it. */
        $unverified = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_stock_publication`
             WHERE `status` IN ("applied", "partially_applied")
               AND (`parity_run_after` IS NULL OR `parity_run_after` = "")');

        return [
            $this->staticResult('publication_stuck_applying', self::SEVERITY_ERROR, $stuck, ''),
            $this->staticResult('publication_applied_without_date', self::SEVERITY_ERROR, $undated, ''),
            $this->staticResult('publication_reverted_without_quantity', self::SEVERITY_ERROR,
                $unrestored, ''),
            $this->staticResult('publication_never_verified', self::SEVERITY_WARNING, $unverified, ''),
        ];
    }

    /**
     * Recovery attempts that do not add up.
     *
     * P16 lets an operator finish a publication that stopped. These watch the
     * recovery itself — because a recovery that stops halfway is the same
     * problem one level up, and the operator would have no way of knowing.
     *
     * @return array<int, array<string, mixed>>
     */
    private function recoveryChecks(): array
    {
        if (!$this->tableExists('ts_stock_publication_recovery')) {
            return [];
        }

        /* An attempt that started and never finished. The publication is
           probably still `applying`, and the count above will say so — but
           this says WHY, which is the difference between "something is stuck"
           and "the thing that was meant to unstick it is stuck too". */
        $unfinished = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_stock_publication_recovery`
             WHERE `finished_at` IS NULL');

        /* Written plus adopted plus skipped plus failed must equal pending.
           A row where they do not is a row somebody edited, or a bug — either
           way the counts on it cannot be believed. */
        $inconsistent = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_stock_publication_recovery`
             WHERE `finished_at` IS NOT NULL
               AND `lines_written` + `lines_already_done` + `lines_skipped` + `lines_failed`
                   <> `lines_pending`');

        /* A recovery naming a publication that no longer exists. Nothing in
           the module deletes a publication, so this would mean a hand-edited
           database. */
        $orphaned = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_stock_publication_recovery` r
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_stock_publication` p
                    ON p.`id_ts_stock_publication` = r.`id_ts_stock_publication`
             WHERE p.`id_ts_stock_publication` IS NULL');

        /* Two attempts claiming the same number on one publication. The unique
           key is on the operation key, which is derived from exactly that
           pair — so this can only differ from zero if the key was bypassed. */
        $duplicated = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM (
                SELECT `id_ts_stock_publication`, `attempt_number`
                FROM `' . _DB_PREFIX_ . 'ts_stock_publication_recovery`
                GROUP BY `id_ts_stock_publication`, `attempt_number`
                HAVING COUNT(*) > 1
             ) AS duplicated_attempts');

        return [
            $this->staticResult('publication_recovery_never_finished', self::SEVERITY_ERROR,
                $unfinished, ''),
            $this->staticResult('publication_recovery_counts_disagree', self::SEVERITY_ERROR,
                $inconsistent, ''),
            $this->staticResult('publication_recovery_orphaned', self::SEVERITY_ERROR, $orphaned, ''),
            $this->staticResult('publication_recovery_attempt_duplicated', self::SEVERITY_ERROR,
                $duplicated, ''),
        ];
    }



    /** @return array<int, array<string, mixed>> */
    private function snapshotChecks(): array
    {
        $p = _DB_PREFIX_;
        $t = $p . 'ts_stock_parity_snapshot';
        $classifications = $this->quoted(ParityClassification::all());
        $divergent = $this->quoted(ParityClassification::divergent());

        return [
            $this->result('parity_snapshot_invalid_classification', self::SEVERITY_ERROR,
                'FROM `' . $t . '` WHERE `classification` NOT IN (' . $classifications . ')', '`code`'),
            $this->result('parity_snapshot_invalid_risk', self::SEVERITY_ERROR,
                'FROM `' . $t . '` WHERE `risk` NOT IN ("none", "oversell", "undersell", "ledger_defect")',
                '`code`'),
            $this->result('parity_snapshot_without_employee', self::SEVERITY_ERROR,
                'FROM `' . $t . '`
                 WHERE `measured_by_employee` IS NULL OR `measured_by_employee` = 0', '`code`'),
            $this->result('parity_snapshot_without_policy_version', self::SEVERITY_ERROR,
                'FROM `' . $t . '` WHERE `policy_version` = ""', '`code`'),
            /* The magnitude must be the difference it claims to be. */
            $this->result('parity_snapshot_magnitude_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $t . '`
                 WHERE `classification` IN (' . $divergent . ')
                   AND `divergence_magnitude` <> ABS(`twiza_sellable` - `prestashop_quantity`)',
                '`code`'),
            /* And a row that agrees cannot have one. */
            $this->result('parity_snapshot_magnitude_on_agreed_row', self::SEVERITY_ERROR,
                'FROM `' . $t . '`
                 WHERE `classification` NOT IN (' . $divergent . ')
                   AND `divergence_magnitude` <> 0', '`code`'),
            /* An untracked product is not a discrepancy (ADR-187). */
            $this->result('parity_snapshot_untracked_marked_divergent', self::SEVERITY_ERROR,
                'FROM `' . $t . '`
                 WHERE `tracked_by_twiza` = 0
                   AND `classification` IN (' . $divergent . ')', '`code`'),
            $this->result('parity_snapshot_duplicate_row_in_run', self::SEVERITY_ERROR,
                'FROM (SELECT `code`, `id_product`, `id_product_attribute`, `id_shop`, COUNT(*) AS n
                       FROM `' . $t . '`
                       GROUP BY `code`, `id_product`, `id_product_attribute`, `id_shop`
                       HAVING COUNT(*) > 1) d', '`code`'),
            $this->result('parity_snapshot_negative_shop_quantity', self::SEVERITY_WARNING,
                'FROM `' . $t . '` WHERE `prestashop_quantity` < 0', '`code`'),
        ];
    }

    /**
     * What the last measurement FOUND, surfaced as diagnostics.
     *
     * These are warnings rather than errors: a divergence is a fact about two
     * systems, not a defect in this module. Reporting them as errors would put
     * the health screen permanently red for a condition P14 exists to observe
     * rather than to fix (ADR-187).
     *
     * @return array<int, array<string, mixed>>
     */
    private function findingChecks(): array
    {
        $t = _DB_PREFIX_ . 'ts_stock_parity_snapshot';
        $latest = (string) $this->db->getValue(
            'SELECT `code` FROM `' . $t . '`
             ORDER BY `measured_at` DESC, `id_ts_stock_parity_snapshot` DESC');

        if ($latest === '') {
            return [
                $this->staticResult('coexistence_oversell_risk_rows', self::SEVERITY_WARNING, 0, ''),
                $this->staticResult('coexistence_undersell_risk_rows', self::SEVERITY_WARNING, 0, ''),
                $this->staticResult('coexistence_ledger_negative_rows', self::SEVERITY_ERROR, 0, ''),
                /* Never measured is NOT a problem on a shop that has just
                   migrated. It becomes one only when somebody decides it does,
                   which is a policy call and not this file's to make. */
                $this->staticResult('coexistence_never_measured', self::SEVERITY_WARNING, 0, ''),
            ];
        }

        $scoped = ' FROM `' . $t . '` WHERE `code` = "' . pSQL($latest) . '"';

        return [
            $this->result('coexistence_oversell_risk_rows', self::SEVERITY_WARNING,
                $scoped . ' AND `risk` = "oversell"', '`id_product`'),
            $this->result('coexistence_undersell_risk_rows', self::SEVERITY_WARNING,
                $scoped . ' AND `risk` = "undersell"', '`id_product`'),
            $this->result('coexistence_ledger_negative_rows', self::SEVERITY_ERROR,
                $scoped . ' AND `classification` = "'
                    . pSQL(ParityClassification::LEDGER_NEGATIVE) . '"', '`id_product`'),
            $this->staticResult('coexistence_never_measured', self::SEVERITY_WARNING, 0, ''),
        ];
    }

    /**
     * Every PHP file in the module, comments stripped.
     *
     * The whole module, not just P14's files: the guarantee is that NOTHING in
     * TWIZA writes `stock_available`, and a scan of only the new code would
     * miss the file that broke it.
     *
     * @return array<string, string>
     */
    /**
     * Every module file this scan judges.
     *
     * Paths, not basenames. The old version keyed a map by basename and then
     * looked each one up again by walking the whole tree — 211 files became
     * roughly 44 500 directory visits per page load, and it was the single
     * largest cost on the health screen (ADR-199).
     *
     * Keying by path also means two files that share a basename are both
     * judged. The old map silently kept whichever came last.
     *
     * @return string[]
     */
    private function sourcePaths(): array
    {
        $paths = $this->source->paths(['src', 'controllers', 'upgrade']);
        $paths[] = $this->source->base() . '/twizasolidarity.php';

        return $paths;
    }

    /** @param string[] $values */
    private function quoted(array $values): string
    {
        return implode(',', array_map(static function (string $value): string {
            return '"' . pSQL($value) . '"';
        }, $values));
    }

    private function tableExists(string $table): bool
    {
        $rows = $this->db->executeS('SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\'');

        return is_array($rows) && $rows !== [];
    }

    private function indexExists(string $table, string $key): bool
    {
        if (!$this->tableExists($table)) {
            return false;
        }

        $rows = $this->db->executeS('SHOW INDEX FROM `' . _DB_PREFIX_ . $table
            . '` WHERE Key_name = \'' . pSQL($key) . '\'');

        return is_array($rows) && $rows !== [];
    }

    /** @return array<string, mixed> */
    private function result(string $key, string $severity, string $from, string $sampleColumn): array
    {
        $count = (int) $this->db->getValue('SELECT COUNT(*) ' . $from);
        $sample = '';

        if ($count > 0) {
            $rows = $this->db->executeS('SELECT ' . $sampleColumn . ' ' . $from
                . ' LIMIT ' . self::SAMPLE_LIMIT);

            if (is_array($rows) && $rows !== []) {
                $sample = implode(', ', array_map(static function (array $row) {
                    return (string) reset($row);
                }, $rows));
            }
        }

        return ['key' => $key, 'severity' => $severity, 'count' => $count,
                'sample' => $sample, 'target' => 'AdminTwizaSolidarity'];
    }

    /** @return array<string, mixed> */
    private function staticResult(string $key, string $severity, int $count, string $sample): array
    {
        return ['key' => $key, 'severity' => $severity, 'count' => $count,
                'sample' => $count > 0 ? substr($sample, 0, 500) : '',
                'target' => 'AdminTwizaSolidarity'];
    }
}
