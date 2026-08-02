<?php
/**
 * TWIZA Solidarity — measuring the gap between two systems that count stock.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT MEASURES. IT DOES NOT SYNCHRONISE.                                  │
 * │                                                                         │
 * │  `stock_available` is read and never written, in any mode. There is no  │
 * │  branch in this file that writes it, and `permitWrite()` returns false  │
 * │  unconditionally in V1 — the answer is a function call a test can pin   │
 * │  down rather than an assumption spread over a codebase (ADR-186).       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The report distinguishes a DIVERGENCE from the normal state of affairs. Most
 * of this catalogue is not tracked by TWIZA at all, and a report that called
 * every untracked product a discrepancy would be five hundred lines of noise
 * with the one real gap lost in it (ADR-187).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Coexistence;

use Twiza\Solidarity\Application\Availability\AvailabilityService;
use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Coexistence\CoexistenceMode;
use Twiza\Solidarity\Domain\Coexistence\ParityClassification;
use Twiza\Solidarity\Domain\Coexistence\ShopScopePolicy;
use Twiza\Solidarity\Domain\Coexistence\StockAvailableCoexistencePolicy;
use Twiza\Solidarity\Infrastructure\Persistence\StockParityRepository;

final class StockParityService
{
    /** @var StockParityRepository */
    private $repository;

    /** @var AvailabilityService */
    private $availability;

    /** @var Clock */
    private $clock;

    /** @var \Db */
    private $db;

    public function __construct(
        ?StockParityRepository $repository = null,
        ?AvailabilityService $availability = null,
        ?Clock $clock = null,
        ?\Db $db = null
    ) {
        $this->repository = $repository ?: new StockParityRepository();
        /* THE authoritative sellability figure. P14 computed its own and got
           it wrong; there is one implementation now (ADR-189). */
        $this->availability = $availability ?: new AvailabilityService();
        $this->clock = $clock ?: new Clock();
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * May this installation publish at all?
     *
     * Here rather than in the publication service because THIS class owns the
     * repository that reads `stock_available`, and the answer is a fact about
     * that table's shape (ADR-200).
     *
     * @return array{supported: bool, reason: string, message: string, shops: int}
     */
    public function shopScope(): array
    {
        return ShopScopePolicy::evaluate(
            $this->repository->shopCount(),
            method_exists('\Shop', 'isFeatureActive') ? (bool) \Shop::isFeatureActive() : false
        );
    }

    /**
     * The active coexistence mode.
     *
     * Falls back to the default rather than to nothing: a shop whose
     * configuration row is missing must behave as if it were observing, not as
     * if it were unconfigured and therefore free to do anything.
     */
    public function mode(): string
    {
        $stored = \Configuration::get(StockAvailableCoexistencePolicy::CONFIG_MODE);

        return CoexistenceMode::isValid((string) $stored)
            ? (string) $stored : CoexistenceMode::default();
    }

    /**
     * The identity of one measured row.
     *
     * Derived from the run and the row, never from the clock, so a replayed
     * measurement records one snapshot rather than two.
     */
    public static function derivedKey(string $runCode, int $idProduct, int $idAttribute, int $idShop): string
    {
        return 'ts_par_' . substr(hash('sha256',
            $runCode . '|' . $idProduct . '|' . $idAttribute . '|' . $idShop), 0, 40);
    }

    /**
     * Compare the two systems, and change neither.
     *
     * READ-ONLY, in every branch. Nothing is written — not `stock_available`,
     * and not a snapshot either; `measure()` is what records one.
     *
     * @return array<string, mixed>
     */
    public function compare(int $idShop = 0): array
    {
        $shop = $this->repository->shopQuantities($idShop);
        /* Through the policy, not around it. */
        $ledger = $this->availability->sellableTotals();
        $tracked = $this->repository->trackedProducts();

        /* Every key either side knows about. A product TWIZA holds and the
           shop has no row for is as much a finding as the reverse. */
        $keys = array_unique(array_merge(array_keys($shop), array_keys($ledger)));
        sort($keys);

        $rows = [];
        $summary = array_fill_keys(ParityClassification::all(), 0);
        $summary['divergent'] = 0;
        $summary['total_magnitude'] = 0;
        $summary['oversell'] = 0;
        $summary['undersell'] = 0;

        foreach ($keys as $key) {
            [$idProduct, $idAttribute] = array_map('intval', explode(':', (string) $key));

            $shopRow = $shop[$key] ?? ['quantity' => 0, 'depends_on_stock' => 0, 'id_shop' => 1];
            $ledgerRow = $ledger[$key] ?? ['physical' => 0, 'sellable' => 0, 'excluded' => 0];
            $isTracked = isset($tracked[$key]);

            $classification = ParityClassification::classify(
                $isTracked, (int) $ledgerRow['sellable'], (int) $shopRow['quantity'],
                (int) $shopRow['depends_on_stock'] === 1
            );

            $magnitude = StockAvailableCoexistencePolicy::countsAsDivergence($classification)
                ? StockAvailableCoexistencePolicy::magnitude(
                    (int) $ledgerRow['sellable'], (int) $shopRow['quantity'])
                : 0;

            $risk = ParityClassification::riskOf($classification);

            $rows[] = [
                'id_product' => $idProduct,
                'id_product_attribute' => $idAttribute,
                'id_shop' => (int) $shopRow['id_shop'],
                'twiza_physical' => (int) $ledgerRow['physical'],
                'twiza_sellable' => (int) $ledgerRow['sellable'],
                'twiza_excluded' => (int) $ledgerRow['excluded'],
                'prestashop_quantity' => (int) $shopRow['quantity'],
                'classification' => $classification,
                'divergence_magnitude' => $magnitude,
                'risk' => $risk,
                'tracked_by_twiza' => $isTracked ? 1 : 0,
                'depends_on_stock' => (int) $shopRow['depends_on_stock'],
            ];

            ++$summary[$classification];

            if (StockAvailableCoexistencePolicy::countsAsDivergence($classification)) {
                ++$summary['divergent'];
                $summary['total_magnitude'] += $magnitude;
            }

            if ($risk === 'oversell') { ++$summary['oversell']; }
            if ($risk === 'undersell') { ++$summary['undersell']; }
        }

        return [
            'ok' => true,
            'mode' => $this->mode(),
            'policy_version' => StockAvailableCoexistencePolicy::VERSION,
            'measured_at' => $this->clock->now(),
            'rows' => $rows,
            'summary' => $summary,
            /* Measuring is not refused on a multi-shop install — knowing the
               two systems disagree is useful even where the module may not
               act. But these figures are per-product and the table is
               per-shop, so they must not be read as a shop-by-shop answer
               (ADR-200). */
            'shops' => $this->repository->shopCount(),
            'measurement_trustworthy' => ShopScopePolicy::measurementIsTrustworthy(
                $this->repository->shopCount(),
                method_exists('\Shop', 'isFeatureActive') ? (bool) \Shop::isFeatureActive() : false),
            /* Said on every result, because it is what the phase turns on. */
            'stock_available_written' => false,
            'stock_available_rows_changed' => 0,
            'ledger_changed' => false,
        ];
    }

    /**
     * Compare, and RECORD what both systems said.
     *
     * Writes to the snapshot table and to nothing else. A recorded measurement
     * is what lets somebody say a gap is closing, widening or standing still —
     * which is a different question from what it is today (ADR-188).
     *
     * @return array<string, mixed>
     */
    public function measure(int $idEmployee, int $idShop = 0, bool $divergentOnly = false): array
    {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'A measurement must name the employee who ran it.');
        }

        $comparison = $this->compare($idShop);
        $now = (string) $comparison['measured_at'];
        $code = $this->repository->nextRunCode($now);
        $mode = (string) $comparison['mode'];

        $this->db->execute('START TRANSACTION');

        try {
            $written = 0;

            foreach ((array) $comparison['rows'] as $row) {
                if ($divergentOnly
                    && !StockAvailableCoexistencePolicy::countsAsDivergence((string) $row['classification'])) {
                    continue;
                }

                $key = self::derivedKey($code, (int) $row['id_product'],
                    (int) $row['id_product_attribute'], (int) $row['id_shop']);

                if ($this->repository->findSnapshotByOperationKey($key) !== null) {
                    continue;
                }

                $id = $this->repository->createSnapshot(array_merge($row, [
                    'code' => $code,
                    'policy_version' => StockAvailableCoexistencePolicy::VERSION,
                    'coexistence_mode' => $mode,
                    'operation_key' => $key,
                    'measured_by_employee' => $idEmployee,
                    'measured_at' => $now,
                    'created_at' => $now,
                ]));

                if ($id <= 0) {
                    $this->db->execute('ROLLBACK');

                    return self::refuse('snapshot_not_written', 'The measurement could not be recorded.');
                }

                ++$written;
            }

            $this->db->execute('COMMIT');

            return array_merge(
                self::accept('measured', 'Measurement recorded. Nothing was synchronised.'),
                [
                    'code' => $code,
                    'mode' => $mode,
                    'rows_written' => $written,
                    'rows_compared' => count((array) $comparison['rows']),
                    'summary' => $comparison['summary'],
                ]
            );
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse('measurement_failed',
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /**
     * Change the coexistence mode.
     *
     * Only `observe` is accepted. The others are declared so the contract is
     * written down and reviewable, and every one of them is refused here —
     * naming a mode is not the same as building it, and a mode that silently
     * did half of what its name promised would be worse than none (ADR-186).
     *
     * @return array<string, mixed>
     */
    public function setMode(string $mode, int $idEmployee): array
    {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'Changing the mode must name the employee.');
        }

        if (!CoexistenceMode::isValid($mode)) {
            return self::refuse(StockAvailableCoexistencePolicy::REASON_MODE_UNKNOWN,
                CoexistenceMode::refusalFor($mode));
        }

        if (!CoexistenceMode::isImplemented($mode)) {
            return array_merge(
                self::refuse(StockAvailableCoexistencePolicy::REASON_MODE_NOT_IMPLEMENTED,
                    CoexistenceMode::refusalFor($mode)),
                ['would_write_stock_available' => CoexistenceMode::wouldWriteStockAvailable($mode)]
            );
        }

        \Configuration::updateValue(StockAvailableCoexistencePolicy::CONFIG_MODE, $mode);

        return array_merge(
            self::accept('mode_set', 'Coexistence mode set to ' . $mode . '.'),
            ['mode' => $mode]
        );
    }

    /**
     * Would a synchronisation be permitted right now?
     *
     * Always no. The method exists so the refusal is testable and visible on
     * the screen, rather than being the absence of a button.
     *
     * @return array{allowed: bool, reason: string, message: string}
     */
    public function permitWrite(): array
    {
        return StockAvailableCoexistencePolicy::permitWrite($this->mode());
    }

    /** @return array<string, mixed> */
    private static function accept(string $code, string $message): array
    {
        return [
            'ok' => true, 'code' => $code, 'message' => $message,
            'policy_version' => StockAvailableCoexistencePolicy::VERSION,
            /* The four claims a reader of this phase most needs. */
            'stock_available_written' => false,
            'stock_available_rows_changed' => 0,
            'ledger_changed' => false,
            'product_modified' => false,
        ];
    }

    /** @return array<string, mixed> */
    private static function refuse(string $code, string $message): array
    {
        return [
            'ok' => false, 'code' => $code, 'message' => $message,
            'policy_version' => StockAvailableCoexistencePolicy::VERSION,
            'stock_available_written' => false,
            'stock_available_rows_changed' => 0,
            'ledger_changed' => false,
            'product_modified' => false,
        ];
    }
}
