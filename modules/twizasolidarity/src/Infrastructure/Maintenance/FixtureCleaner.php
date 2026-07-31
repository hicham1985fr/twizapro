<?php
/**
 * TWIZA Solidarity — test-fixture cleanup.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS IS NOT A DELETE FEATURE FOR COOPERATIVES.                        │
 * │                                                                        │
 * │  Cooperatives remain archive-only in all normal business behaviour     │
 * │  (ADR-027). This service exists for exactly one job: removing the      │
 * │  records a verification run created, so the production baseline is     │
 * │  clean.                                                                │
 * │                                                                        │
 * │  It is deliberately NOT reachable from the Back Office. No controller  │
 * │  calls it, no route exposes it, no button triggers it. It runs from    │
 * │  CLI only.                                                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Five guards must ALL pass before a single row is removed:
 *
 *   1. the code must match the fixture marker `TEST-` exactly at the start;
 *   2. the caller must name the exact code — there is no wildcard, no pattern
 *      argument and no "delete all fixtures" mode;
 *   3. the record must be `archived`;
 *   4. the record must be inactive;
 *   5. the record must have zero usages from any registered usage guard.
 *
 * Additionally, it refuses to run outside a CLI context.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Infrastructure\Maintenance;

use Twiza\Solidarity\Domain\Cooperative\CooperativeStatus;
use Twiza\Solidarity\Domain\Geography\DeletionOutcome;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class FixtureCleaner
{
    /**
     * The one marker that identifies a disposable verification record.
     * A code not starting with this is refused outright.
     */
    public const FIXTURE_PREFIX = 'TEST-';

    /** @var \Db */
    private $db;

    /** @var CooperativeRepository */
    private $cooperatives;

    /** @var string[] */
    private $log = [];

    public function __construct(?\Db $db = null, ?CooperativeRepository $cooperatives = null)
    {
        $this->db = $db ?: \Db::getInstance();
        $this->cooperatives = $cooperatives ?: new CooperativeRepository();
    }

    /** @return string[] */
    public function getLog(): array
    {
        return $this->log;
    }

    /**
     * Is this code shaped like a fixture marker?
     * Pure check, safe to call from tests.
     */
    public static function isFixtureCode(?string $code): bool
    {
        if ($code === null) {
            return false;
        }

        $code = trim($code);

        if ($code === '' || $code === self::FIXTURE_PREFIX) {
            return false;
        }

        return strpos($code, self::FIXTURE_PREFIX) === 0;
    }

    /**
     * Are we in a context where this may run at all?
     *
     * CLI only. A web request — including an authenticated Back Office one —
     * must never reach this code path.
     */
    public static function isAllowedContext(): bool
    {
        return PHP_SAPI === 'cli';
    }

    /**
     * Usages that would block removal of a cooperative.
     *
     * P2 has no entity referencing a cooperative yet, so this is currently
     * empty — but the method is the single registration point, and P4/P5 add
     * their counts here rather than inventing a second guard elsewhere.
     *
     * @return array<string, int>
     */
    public function cooperativeUsage(int $id): array
    {
        $usage = [];

        /* Future phases register their tables here. Each entry is only counted
           when the table actually exists, so this method stays correct while
           the schema grows. */
        $references = [
            // 'offers'      => ['ts_cooperative_product', 'id_ts_cooperative'],
            // 'stock_batch' => ['ts_stock_batch',         'id_ts_cooperative'],
            // 'settlements' => ['ts_settlement',          'id_ts_cooperative'],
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
     * Remove ONE cooperative fixture, named by its exact code.
     *
     * @param string $code the exact fixture code, e.g. 'TEST-COOP-01'
     */
    public function removeCooperativeFixture(string $code): DeletionOutcome
    {
        $code = trim($code);
        $this->log = [];

        /* Guard 0 — context */
        if (!self::isAllowedContext()) {
            $this->log[] = 'refused: not a CLI context';

            return DeletionOutcome::failed('Fixture cleanup may only run from the command line.');
        }

        /* Guard 1 — the code must carry the fixture marker */
        if (!self::isFixtureCode($code)) {
            $this->log[] = sprintf('refused: "%s" is not a fixture code', $code);

            return DeletionOutcome::failed(sprintf(
                'Refused: "%s" does not start with the fixture marker "%s". This service cannot delete real cooperatives.',
                $code,
                self::FIXTURE_PREFIX
            ));
        }

        $row = $this->db->getRow(
            'SELECT `id_ts_cooperative`, `code`, `status`, `active`, `external_source`, `external_id`
             FROM `' . _DB_PREFIX_ . CooperativeRepository::TABLE . '`
             WHERE `code` = \'' . pSQL($code) . '\''
        );

        if (!$row) {
            $this->log[] = sprintf('not found: %s', $code);

            return DeletionOutcome::notFound();
        }

        $id = (int) $row['id_ts_cooperative'];

        /* Guard 2 — archived */
        if ((string) $row['status'] !== CooperativeStatus::ARCHIVED) {
            $this->log[] = sprintf('refused: %s is "%s", not archived', $code, $row['status']);

            return DeletionOutcome::failed(sprintf(
                'Refused: "%s" is %s. A fixture must be archived before removal.',
                $code,
                (string) $row['status']
            ));
        }

        /* Guard 3 — inactive */
        if ((int) $row['active'] !== 0) {
            $this->log[] = sprintf('refused: %s is still active', $code);

            return DeletionOutcome::failed(sprintf('Refused: "%s" is still active.', $code));
        }

        /* Guard 4 — no external link. A linked record represents a decision a
           human made; removing it silently would discard that decision. */
        if ($row['external_source'] !== null || $row['external_id'] !== null) {
            $this->log[] = sprintf('refused: %s carries an external link', $code);

            return DeletionOutcome::failed(sprintf(
                'Refused: "%s" is linked to an external record. Unlink it deliberately first.',
                $code
            ));
        }

        /* Guard 5 — zero usages, re-checked inside the transaction below */
        $this->db->execute('START TRANSACTION');

        try {
            /* executeS() rather than getValue(): PrestaShop appends "LIMIT 1"
               to getValue()/getRow(), which is a syntax error after FOR UPDATE. */
            $locked = $this->db->executeS(
                'SELECT `id_ts_cooperative` FROM `' . _DB_PREFIX_ . CooperativeRepository::TABLE . '`
                 WHERE `id_ts_cooperative` = ' . $id . ' FOR UPDATE'
            );

            $stillThere = is_array($locked) ? count($locked) : 0;

            if ($stillThere === 0) {
                $this->db->execute('ROLLBACK');

                return DeletionOutcome::notFound();
            }

            $usage = $this->cooperativeUsage($id);

            foreach ($usage as $count) {
                if ((int) $count > 0) {
                    $this->db->execute('ROLLBACK');
                    $this->log[] = sprintf('blocked: %s is referenced', $code);

                    return DeletionOutcome::blocked($usage);
                }
            }

            $langOk = $this->db->delete(
                CooperativeRepository::TABLE_LANG,
                '`id_ts_cooperative` = ' . $id
            );
            $rowOk = $this->db->delete(
                CooperativeRepository::TABLE,
                '`id_ts_cooperative` = ' . $id
            );

            if ($langOk === false || $rowOk === false) {
                $this->db->execute('ROLLBACK');

                return DeletionOutcome::failed('The delete statement failed.');
            }

            $this->db->execute('COMMIT');
            $this->log[] = sprintf('deleted fixture cooperative %s (id %d) and its translations', $code, $id);

            return DeletionOutcome::deleted();
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return DeletionOutcome::failed($e->getMessage());
        }
    }

    /**
     * Cooperatives whose code carries the fixture marker. Read-only.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listCooperativeFixtures(): array
    {
        $rows = $this->db->executeS(
            'SELECT `id_ts_cooperative`, `code`, `status`, `active`
             FROM `' . _DB_PREFIX_ . CooperativeRepository::TABLE . '`
             WHERE `code` LIKE \'' . pSQL(self::FIXTURE_PREFIX) . '%\'
             ORDER BY `code` ASC'
        );

        return is_array($rows) ? $rows : [];
    }
}
