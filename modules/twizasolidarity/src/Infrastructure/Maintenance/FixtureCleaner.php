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
use Twiza\Solidarity\Domain\Offer\OfferStatus;
use Twiza\Solidarity\Domain\SalesPoint\SalesPointStatus;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeRepository;
use Twiza\Solidarity\Infrastructure\Persistence\OfferRepository;
use Twiza\Solidarity\Domain\Stock\BatchStatus;
use Twiza\Solidarity\Infrastructure\Persistence\SalesPointRepository;
use Twiza\Solidarity\Infrastructure\Persistence\StockRepository;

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

    /** @var SalesPointRepository */
    private $salesPoints;

    /** @var string[] */
    private $log = [];

    public function __construct(?\Db $db = null, ?CooperativeRepository $cooperatives = null)
    {
        $this->db = $db ?: \Db::getInstance();
        $this->cooperatives = $cooperatives ?: new CooperativeRepository();
        $this->salesPoints = new SalesPointRepository($this->db);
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
            /* P4 — a cooperative that supplies anything cannot be removed. */
            'offers' => ['ts_cooperative_product_offer', 'id_ts_cooperative'],
            /* P5 — counted from the batch's frozen cooperative snapshot rather
               than through the offer, so a batch still blocks removal even if
               its offer were somehow gone. */
            'stock_batches' => ['ts_stock_batch', 'id_ts_cooperative_snapshot'],
            /* P6 — a cooperative that has ever sent a consignment keeps its
               shipment history; removing it would orphan the record of what
               arrived and was inspected. */
            'shipments' => ['ts_stock_shipment', 'id_ts_cooperative'],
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
     * Remove ONE sales point fixture, named by its exact code.
     *
     * Same five guards as the cooperative path, plus one more: every storage
     * location under the point must already be gone. Locations are removed
     * first, through the guarded location-delete path, so nothing cascades.
     *
     * Sales points are archive-only in normal business behaviour (ADR-036);
     * this exists only to clear a verification run.
     */
    public function removeSalesPointFixture(string $code): DeletionOutcome
    {
        $code = trim($code);
        $this->log = [];

        if (!self::isAllowedContext()) {
            $this->log[] = 'refused: not a CLI context';

            return DeletionOutcome::failed('Fixture cleanup may only run from the command line.');
        }

        if (!self::isFixtureCode($code)) {
            $this->log[] = sprintf('refused: "%s" is not a fixture code', $code);

            return DeletionOutcome::failed(sprintf(
                'Refused: "%s" does not start with the fixture marker "%s". This service cannot delete real sales points.',
                $code,
                self::FIXTURE_PREFIX
            ));
        }

        $table = _DB_PREFIX_ . SalesPointRepository::TABLE;

        if (!$this->db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'')) {
            return DeletionOutcome::notFound();
        }

        $row = $this->db->getRow(
            'SELECT `id_ts_sales_point`, `code`, `status`, `active`
             FROM `' . $table . '` WHERE `code` = \'' . pSQL($code) . '\''
        );

        if (!$row) {
            $this->log[] = sprintf('not found: %s', $code);

            return DeletionOutcome::notFound();
        }

        $id = (int) $row['id_ts_sales_point'];

        if ((string) $row['status'] !== SalesPointStatus::ARCHIVED) {
            $this->log[] = sprintf('refused: %s is "%s", not archived', $code, $row['status']);

            return DeletionOutcome::failed(sprintf(
                'Refused: "%s" is %s. A fixture must be archived before removal.',
                $code,
                (string) $row['status']
            ));
        }

        if ((int) $row['active'] !== 0) {
            $this->log[] = sprintf('refused: %s is still active', $code);

            return DeletionOutcome::failed(sprintf('Refused: "%s" is still active.', $code));
        }

        /* It must not be the configured default fulfilment point. */
        $defaultId = (int) \Configuration::get('TS_DEFAULT_SALES_POINT_ID');
        if ($defaultId === $id) {
            $this->log[] = sprintf('refused: %s is the default fulfilment point', $code);

            return DeletionOutcome::failed(sprintf(
                'Refused: "%s" is the configured default fulfilment point. Clear that setting first.',
                $code
            ));
        }

        $this->db->execute('START TRANSACTION');

        try {
            $locked = $this->db->executeS(
                'SELECT `id_ts_sales_point` FROM `' . $table . '`
                 WHERE `id_ts_sales_point` = ' . $id . ' FOR UPDATE'
            );

            if (!is_array($locked) || $locked === []) {
                $this->db->execute('ROLLBACK');

                return DeletionOutcome::notFound();
            }

            $usage = $this->salesPoints->salesPointUsage($id);

            foreach ($usage as $count) {
                if ((int) $count > 0) {
                    $this->db->execute('ROLLBACK');
                    $this->log[] = sprintf('blocked: %s is referenced — %s', $code, json_encode($usage));

                    return DeletionOutcome::blocked($usage);
                }
            }

            $hoursOk = $this->db->delete(SalesPointRepository::TABLE_HOURS, '`id_ts_sales_point` = ' . $id);
            $langOk = $this->db->delete(SalesPointRepository::TABLE_LANG, '`id_ts_sales_point` = ' . $id);
            $rowOk = $this->db->delete(SalesPointRepository::TABLE, '`id_ts_sales_point` = ' . $id);

            if ($hoursOk === false || $langOk === false || $rowOk === false) {
                $this->db->execute('ROLLBACK');

                return DeletionOutcome::failed('The delete statement failed.');
            }

            $this->db->execute('COMMIT');
            $this->log[] = sprintf('deleted fixture sales point %s (id %d), its translations and its hours', $code, $id);

            return DeletionOutcome::deleted();
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return DeletionOutcome::failed($e->getMessage());
        }
    }

    /**
     * Sales points and storage locations carrying the fixture marker. Read-only.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function listSalesPointFixtures(): array
    {
        $out = ['sales_points' => [], 'locations' => []];

        foreach ([
            'sales_points' => [SalesPointRepository::TABLE, 'id_ts_sales_point'],
            'locations' => [SalesPointRepository::TABLE_LOCATION, 'id_ts_storage_location'],
        ] as $key => [$table, $pk]) {
            $full = _DB_PREFIX_ . $table;

            if (!$this->db->executeS('SHOW TABLES LIKE \'' . pSQL($full) . '\'')) {
                continue;
            }

            $rows = $this->db->executeS(
                'SELECT * FROM `' . $full . '`
                 WHERE `code` LIKE \'' . pSQL(self::FIXTURE_PREFIX) . '%\'
                 ORDER BY `code` ASC'
            );

            $out[$key] = is_array($rows) ? $rows : [];
        }

        return $out;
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

    /* ═══════════════════════ P4 — offer fixtures ═══════════════════════ */

    /**
     * Remove ONE offer fixture, named by its exact code.
     *
     * Six guards, all of which must pass. As with every other fixture path,
     * this cannot touch a real offer: the code must carry the `TEST-` marker,
     * which no business record is permitted to use.
     */
    public function removeOfferFixture(string $code): DeletionOutcome
    {
        $code = trim($code);
        $this->log = [];

        /* Guard 0 — CLI only. */
        if (!self::isAllowedContext()) {
            $this->log[] = 'refused: not a CLI context';

            return DeletionOutcome::failed('Fixture cleanup may only run from the command line.');
        }

        /* Guard 1 — the fixture marker. */
        if (!self::isFixtureCode($code)) {
            $this->log[] = 'refused: "' . $code . '" does not carry the ' . self::FIXTURE_PREFIX . ' marker';

            return DeletionOutcome::failed(
                'Refused: only codes beginning with ' . self::FIXTURE_PREFIX . ' can be removed.'
            );
        }

        $table = _DB_PREFIX_ . OfferRepository::TABLE;

        if (!$this->db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'')) {
            $this->log[] = 'the offers table does not exist';

            return DeletionOutcome::notFound();
        }

        $offers = new OfferRepository($this->db);
        $id = $offers->idByCode($code);

        /* Guard 2 — it exists. */
        if ($id <= 0) {
            $this->log[] = 'no offer with code "' . $code . '"';

            return DeletionOutcome::notFound();
        }

        $offer = $offers->find($id);

        /* Guard 3 — it is not live. */
        if ((int) ($offer['active'] ?? 0) === 1) {
            $this->log[] = 'refused: offer #' . $id . ' is still active';

            return DeletionOutcome::failed('Deactivate the offer before removing it.');
        }

        /* Guard 4 — it is archived, so removal is the last step of a
           deliberate wind-down rather than a shortcut around it. */
        if ((string) ($offer['status'] ?? '') !== OfferStatus::ARCHIVED) {
            $this->log[] = 'refused: offer #' . $id . ' is not archived (status='
                . (string) ($offer['status'] ?? '?') . ')';

            return DeletionOutcome::failed('Archive the offer before removing it.');
        }

        $this->log[] = 'offer #' . $id . ' is archived, inactive and marked as a fixture';
        $this->log[] = 'price history rows to remove: ' . $offers->priceHistoryCount($id);

        /* Guard 5 — nothing references it. Re-checked inside the transaction,
           under a row lock, by deleteOffer(). */
        $outcome = $offers->deleteOffer($id);

        $this->log[] = 'outcome: ' . $outcome->status();

        return $outcome;
    }

    /* ═══════════════════════ P5 — batch fixtures ═══════════════════════ */

    /**
     * Remove ONE stock-batch fixture and its ledger movements.
     *
     * This is the ONLY path in the module that deletes a stock movement, and
     * it is deliberately narrow: CLI only, `TEST-` marker required, and the
     * batch must be archived first. The ledger is append-only for business
     * data (ADR-053) — a verification fixture is not business data, and this
     * is how it leaves without weakening that rule.
     *
     * Movements go with their batch: a movement whose batch is gone is an
     * orphan the diagnostics would report forever.
     */
    public function removeBatchFixture(string $code): DeletionOutcome
    {
        $code = trim($code);
        $this->log = [];

        if (!self::isAllowedContext()) {
            $this->log[] = 'refused: not a CLI context';

            return DeletionOutcome::failed('Fixture cleanup may only run from the command line.');
        }

        if (!self::isFixtureCode($code)) {
            $this->log[] = 'refused: "' . $code . '" does not carry the ' . self::FIXTURE_PREFIX . ' marker';

            return DeletionOutcome::failed(
                'Refused: only codes beginning with ' . self::FIXTURE_PREFIX . ' can be removed.'
            );
        }

        $table = _DB_PREFIX_ . StockRepository::TABLE_BATCH;

        if (!$this->db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'')) {
            $this->log[] = 'the batch table does not exist';

            return DeletionOutcome::notFound();
        }

        $stock = new StockRepository($this->db);
        $id = $stock->batchIdByCode($code);

        if ($id <= 0) {
            $this->log[] = 'no batch with code "' . $code . '"';

            return DeletionOutcome::notFound();
        }

        $batch = $stock->findBatch($id);

        if ((string) ($batch['status'] ?? '') !== BatchStatus::ARCHIVED) {
            $this->log[] = 'refused: batch #' . $id . ' is not archived (status='
                . (string) ($batch['status'] ?? '?') . ')';

            return DeletionOutcome::failed('Archive the batch before removing it.');
        }

        $usage = $stock->batchUsage($id);
        $this->log[] = 'batch #' . $id . ' is archived and marked as a fixture';
        $this->log[] = 'ledger movements to remove: ' . ($usage['stock_movements'] ?? 0);

        $outcome = $stock->deleteBatchCascadeForFixture($id);
        $this->log[] = 'outcome: ' . $outcome->status();

        return $outcome;
    }

    /**
     * Batches whose code carries the fixture marker. Read-only.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listBatchFixtures(): array
    {
        $table = _DB_PREFIX_ . StockRepository::TABLE_BATCH;

        if (!$this->db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'')) {
            return [];
        }

        return (new StockRepository($this->db))->listBatchFixtures(self::FIXTURE_PREFIX);
    }
    /**
     * Offers whose code carries the fixture marker. Read-only.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listOfferFixtures(): array
    {
        $table = _DB_PREFIX_ . OfferRepository::TABLE;

        if (!$this->db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'')) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT `id_ts_cooperative_product_offer`, `code`, `id_ts_cooperative`,
                    `id_product`, `id_product_attribute`, `status`, `active`
             FROM `' . $table . '`
             WHERE `code` LIKE \'' . pSQL(self::FIXTURE_PREFIX) . '%\'
             ORDER BY `code` ASC'
        );

        return is_array($rows) ? $rows : [];
    }
}
