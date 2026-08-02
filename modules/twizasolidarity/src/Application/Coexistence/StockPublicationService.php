<?php
/**
 * TWIZA Solidarity — closing the gap P14 could only measure.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE ONLY PATH IN THIS MODULE THAT CHANGES A PRESTASHOP QUANTITY.       │
 * │                                                                         │
 * │  And it reaches it through exactly one object — `StockAvailableWriter`, │
 * │  which asks PrestaShop to make the change rather than making it         │
 * │  (ADR-191). There is no SQL against `stock_available` anywhere in the   │
 * │  module, before P15 or after it.                                        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Four acts, in order, each by a named employee:
 *
 *   plan()     reads the comparison and writes down what it WOULD do, line by
 *              line, with a reason on every line including the ones it would
 *              skip. Nothing outside TWIZA's own tables is touched.
 *   approve()  a person reads the plan and authorises it. Separate from
 *              planning on purpose: the act being authorised changes what
 *              customers are offered (ADR-192).
 *   apply()    writes, one line at a time, verifying each one landed.
 *   revert()   puts back what was there, from the quantity the line recorded
 *              before it wrote (ADR-193).
 *
 * The eight things the phase brief required of a write, and where each lives:
 *
 *   deterministic   the plan is a pure function of one comparison, and the
 *                   comparison itself now has ONE sellability decision
 *                   (ADR-189). Same shop state, same plan, line for line.
 *   idempotent      one operation key per line, UNIQUE in the schema, plus an
 *                   `applied` flag checked under a lock. Applying twice writes
 *                   once, and the writer short-circuits a row already at the
 *                   target quantity.
 *   explainable     every line stores classification, decision, reason,
 *                   previous, observed, new and delta.
 *   reversible      `previous_quantity`, and a revert that refuses any row
 *                   somebody else has touched since.
 *   measurable      counts on the publication, units before and after.
 *   verifiable      a parity run before and a parity run after, taken by P14's
 *                   measurement code, which knows nothing about this file.
 *   duplicate-safe  a row lock held across the run, plus an `applying` claim
 *                   persisted before the first write (ADR-194).
 *   demonstrated    P15_VERIFICATION.md, against this installation.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Coexistence;

use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Coexistence\PublicationRecoveryPolicy;
use Twiza\Solidarity\Domain\Coexistence\ShopScopePolicy;
use Twiza\Solidarity\Domain\Coexistence\StockAvailableCoexistencePolicy;
use Twiza\Solidarity\Domain\Coexistence\StockPublicationPolicy;
use Twiza\Solidarity\Domain\Coexistence\StockPublicationStatus;
use Twiza\Solidarity\Infrastructure\Persistence\StockPublicationRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\StockAvailableWriter;

final class StockPublicationService
{
    /** @var StockPublicationRepository */
    private $repository;

    /** @var StockParityService */
    private $parity;

    /** @var StockAvailableWriter */
    private $writer;

    /** @var Clock */
    private $clock;

    /** @var \Db */
    private $db;

    public function __construct(
        ?StockPublicationRepository $repository = null,
        ?StockParityService $parity = null,
        ?StockAvailableWriter $writer = null,
        ?Clock $clock = null,
        ?\Db $db = null
    ) {
        $this->repository = $repository ?: new StockPublicationRepository();
        $this->parity = $parity ?: new StockParityService();
        $this->writer = $writer ?: new StockAvailableWriter();
        $this->clock = $clock ?: new Clock();
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * The identity of one publication.
     *
     * Derived from the code, never from the clock, so a replayed request
     * records one publication rather than two.
     */
    public static function derivedKey(string $code): string
    {
        return 'ts_pub_' . substr(hash('sha256', 'publication|' . $code), 0, 40);
    }

    /** The identity of one line within a publication. */
    public static function derivedLineKey(string $code, int $idProduct, int $idAttribute, int $idShop): string
    {
        return 'ts_publ_' . substr(hash('sha256',
            $code . '|' . $idProduct . '|' . $idAttribute . '|' . $idShop), 0, 40);
    }

    /** The largest correction one line may make, from configuration. */
    public function maxLineDelta(): int
    {
        $configured = \Configuration::get(StockPublicationPolicy::CONFIG_MAX_LINE_DELTA);

        if ($configured === false || (string) $configured === '' || (int) $configured < 0) {
            return StockPublicationPolicy::DEFAULT_MAX_LINE_DELTA;
        }

        return (int) $configured;
    }

    /* ═══════════════════════ 1. Plan ═══════════════════════ */

    /**
     * Write down what a publication WOULD do.
     *
     * Touches TWIZA's own two tables and nothing else. A plan is safe to make
     * and safe to throw away, which is what makes it worth reading.
     *
     * @return array<string, mixed>
     */
    public function plan(int $idEmployee, int $idShop = 0, string $note = '', bool $measureParity = true): array
    {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'A plan must name the employee who made it.');
        }

        $scope = $this->shopScope();

        if (!$scope['supported']) {
            /* Refused before the mode is even read: a plan that could never be
               applied correctly should not be written down, and a plan is the
               document an operator would trust (ADR-200). */
            return self::refuse($scope['reason'], $scope['message']);
        }

        $mode = $this->parity->mode();
        $permission = StockAvailableCoexistencePolicy::permitWrite($mode);

        if (!$permission['allowed']) {
            /* Planning in a mode that could never apply the plan would produce
               a document whose only possible use is to mislead. */
            return self::refuse($permission['reason'], $permission['message']);
        }

        $existing = $this->repository->openPlan();

        if ($existing !== null) {
            return self::refuse('plan_already_open',
                'Publication ' . (string) $existing['code'] . ' is still '
                . (string) $existing['status'] . '. Finish or cancel it before planning another.');
        }

        $comparison = $this->parity->compare($idShop);
        $now = (string) $comparison['measured_at'];
        $code = $this->repository->nextCode($now);
        $maxDelta = $this->maxLineDelta();

        /* The BEFORE measurement, taken by P14's code, which knows nothing
           about publications. Divergent rows only — it is the divergence this
           publication claims it will close. */
        $before = null;

        if ($measureParity) {
            $run = $this->parity->measure($idEmployee, $idShop, true);
            $before = ($run['ok'] ?? false) ? (string) ($run['code'] ?? '') : null;
        }

        $this->db->execute('START TRANSACTION');

        try {
            $key = self::derivedKey($code);

            if ($this->repository->findByOperationKey($key) !== null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('publication_exists', 'That publication has already been planned.');
            }

            $id = $this->repository->create([
                'code' => $code,
                'operation_key' => $key,
                'status' => StockPublicationStatus::DRAFT,
                'coexistence_mode' => $mode,
                'policy_version' => StockPublicationPolicy::VERSION,
                'id_shop' => $idShop,
                'planned_by_employee' => $idEmployee,
                'planned_at' => $now,
                'parity_run_before' => $before,
                'note' => substr($note, 0, 255),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($id <= 0) {
                $this->db->execute('ROLLBACK');

                return self::refuse('publication_not_written', 'The plan could not be recorded.');
            }

            $planned = 0;
            $intended = 0;
            $unitsBefore = 0;
            $unitsAfter = 0;

            foreach ((array) $comparison['rows'] as $row) {
                $decision = StockPublicationPolicy::decide($row, $maxDelta);
                $target = StockPublicationPolicy::targetQuantity($row);
                $previous = (int) $row['prestashop_quantity'];

                $lineKey = self::derivedLineKey($code, (int) $row['id_product'],
                    (int) $row['id_product_attribute'], (int) $row['id_shop']);

                if ($this->repository->findLineByOperationKey($lineKey) !== null) {
                    continue;
                }

                $isApply = $decision['decision'] === StockPublicationPolicy::DECISION_APPLY;

                /* A skipped line records the quantity it would NOT change as
                   both previous and new, so `delta` is zero and no reader has
                   to know the convention to read the arithmetic. */
                $newQuantity = $isApply ? $target : $previous;

                $lineId = $this->repository->createLine([
                    'id_ts_stock_publication' => $id,
                    'operation_key' => $lineKey,
                    'id_product' => (int) $row['id_product'],
                    'id_product_attribute' => (int) $row['id_product_attribute'],
                    'id_shop' => (int) $row['id_shop'],
                    'twiza_physical' => (int) $row['twiza_physical'],
                    'twiza_sellable' => (int) $row['twiza_sellable'],
                    'twiza_excluded' => (int) $row['twiza_excluded'],
                    'previous_quantity' => $previous,
                    'new_quantity' => $newQuantity,
                    'delta' => $newQuantity - $previous,
                    'classification' => (string) $row['classification'],
                    'risk' => (string) $row['risk'],
                    'depends_on_stock' => (int) $row['depends_on_stock'],
                    'tracked_by_twiza' => (int) $row['tracked_by_twiza'],
                    'decision' => $decision['decision'],
                    'reason' => $decision['reason'],
                    'created_at' => $now,
                ]);

                if ($lineId <= 0) {
                    $this->db->execute('ROLLBACK');

                    return self::refuse('line_not_written', 'A plan line could not be recorded.');
                }

                ++$planned;

                if ($isApply) {
                    ++$intended;
                    $unitsBefore += $previous;
                    $unitsAfter += $newQuantity;
                }
            }

            $this->repository->update($id, [
                'planned_lines' => $planned,
                'skipped_lines' => $planned - $intended,
                'units_before' => $unitsBefore,
                'units_after' => $unitsAfter,
                'units_delta' => $unitsAfter - $unitsBefore,
                'updated_at' => $now,
            ]);

            $this->db->execute('COMMIT');

            return array_merge(self::accept('planned',
                'Plan recorded. Nothing has been written to PrestaShop.'), [
                'code' => $code,
                'status' => StockPublicationStatus::DRAFT,
                'planned_lines' => $planned,
                'intended_lines' => $intended,
                'skipped_lines' => $planned - $intended,
                'units_delta' => $unitsAfter - $unitsBefore,
                'parity_run_before' => $before,
                'summary' => $comparison['summary'],
            ]);
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse('plan_failed',
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /* ═══════════════════════ 2. Approve / cancel ═══════════════════════ */

    /**
     * Authorise a plan.
     *
     * The employee who approves is recorded separately from the one who
     * planned, and may be the same person — the point is that the record says
     * who authorised the change, not that two people were required.
     *
     * @return array<string, mixed>
     */
    public function approve(string $code, int $idEmployee): array
    {
        return $this->transition($code, $idEmployee, StockPublicationStatus::APPROVED,
            'approved_by_employee', 'approved_at', 'approved',
            'Plan approved. It has still not been written.');
    }

    /** @return array<string, mixed> */
    public function cancel(string $code, int $idEmployee): array
    {
        return $this->transition($code, $idEmployee, StockPublicationStatus::CANCELLED,
            null, null, 'cancelled', 'Plan cancelled. Nothing was written.');
    }

    /* ═══════════════════════ 3. Apply ═══════════════════════ */

    /**
     * Write the approved plan, one line at a time.
     *
     * ONE transaction, holding the publication row FOR UPDATE for the whole
     * run — no second `START TRANSACTION` anywhere below, because MySQL has no
     * nested transactions and starting one here would commit this one and drop
     * the lock.
     *
     * The `applying` claim is persisted BEFORE the first quantity moves, so
     * that even in the one case the lock cannot cover — a third-party listener
     * on `actionUpdateQuantity` opening its own transaction — a concurrent
     * request finds a status it will not apply (ADR-194).
     *
     * @return array<string, mixed>
     */
    public function apply(string $code, int $idEmployee): array
    {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'A publication must name the employee who applied it.');
        }

        $scope = $this->shopScope();

        if (!$scope['supported']) {
            /* Checked again here and not only at plan time. A shop can be added
               between the two, and the approval an operator gave was for an
               installation that no longer exists. */
            return self::refuse($scope['reason'], $scope['message']);
        }

        $mode = $this->parity->mode();
        $permission = StockAvailableCoexistencePolicy::permitWrite($mode);

        if (!$permission['allowed']) {
            return self::refuse($permission['reason'], $permission['message']);
        }

        $now = $this->clock->now();

        $this->db->execute('START TRANSACTION');

        try {
            $publication = $this->repository->lockByCode($code);

            if ($publication === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('publication_not_found', 'No such publication.');
            }

            $status = (string) $publication['status'];

            if (!StockPublicationStatus::isApplicable($status)) {
                $this->db->execute('ROLLBACK');

                return self::refuse('publication_not_applicable',
                    'Publication ' . $code . ' is ' . $status . '. Only an approved plan may be applied.');
            }

            $id = (int) $publication['id_ts_stock_publication'];

            /* The claim, first, before anything can fire a hook. */
            $this->repository->update($id, [
                'status' => StockPublicationStatus::APPLYING,
                'applied_by_employee' => $idEmployee,
                /* P16: the claim now carries a time. Without one, nothing can
                   tell a run that is happening from a run that died, and
                   recovery would be free to take over a slow apply (ADR-197). */
                'claimed_at' => $now,
                'claim_token' => self::derivedClaimToken($code, 0),
                'updated_at' => $now,
            ]);

            $lines = $this->repository->lockApplicableLines($id);

            /* THE write loop. `recover()` calls the same one — see
               `writeLines()` for why there is not a second copy of it. */
            $work = $this->writeLines($lines, $now, false);

            $applied = (int) $work['applied'];
            $skipped = (int) $work['skipped'];
            $failed = (int) $work['failed'];
            $unitsBefore = (int) $work['units_before'];
            $unitsAfter = (int) $work['units_after'];

            $counts = $this->repository->lineCounts($id);
            $final = self::finalStatusFor($applied, $skipped, $failed);

            $this->repository->update($id, [
                'status' => $final,
                'applied_lines' => $applied,
                'skipped_lines' => (int) $counts['skipped'],
                'failed_lines' => $failed,
                'units_before' => $unitsBefore,
                'units_after' => $unitsAfter,
                'units_delta' => $unitsAfter - $unitsBefore,
                'applied_at' => $now,
                'updated_at' => $now,
            ]);

            $this->db->execute('COMMIT');

            return array_merge(self::accept('applied',
                'Published ' . $applied . ' line(s) through PrestaShop.'), [
                'code' => $code,
                'status' => $final,
                'applied_lines' => $applied,
                'skipped_lines' => $skipped,
                'failed_lines' => $failed,
                'units_before' => $unitsBefore,
                'units_after' => $unitsAfter,
                'units_delta' => $unitsAfter - $unitsBefore,
                'stock_available_written' => $applied > 0,
                'stock_available_rows_changed' => $applied,
            ]);
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse('apply_failed',
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /* ═══════════════════════ 3b. Recover ═══════════════════════ */

    /**
     * Finish a publication that stopped halfway.
     *
     * IT NEVER CREATES A PUBLICATION. It works on the one whose code it was
     * given, under that code, and adds an attempt to its record. There is no
     * call to `nextCode()` and no insert into the publication table anywhere
     * below — a recovery that made a second publication would double every
     * count the first one holds, and both would claim the same quantities
     * (ADR-197).
     *
     * The same lock, the same claim and the same write loop an apply uses. The
     * one thing that differs is how an outstanding line is judged, and that
     * difference is the whole point: `stillApplicable()` asks "has the shop
     * moved since the plan", and for a line the crashed run already wrote the
     * answer is yes — because this publication moved it. Answering "leave it
     * alone" is what stranded it.
     *
     * @return array<string, mixed>
     */
    public function recover(string $code, int $idEmployee, string $note = ''): array
    {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'A recovery must name the employee who ran it.');
        }

        $scope = $this->shopScope();

        if (!$scope['supported']) {
            /* A recovery writes quantities, so it is gated exactly as the apply
               it is finishing. A publication stranded on a store that has since
               become multi-shop stays stranded and stays visible, which is the
               safe outcome — reverting it is still available and writes only
               what this publication itself put there. */
            return self::refuse($scope['reason'], $scope['message']);
        }

        $mode = $this->parity->mode();
        $permission = StockAvailableCoexistencePolicy::permitWrite($mode);

        if (!$permission['allowed']) {
            /* Recovery writes quantities. It is gated on the mode exactly as
               the apply it is finishing was. */
            return self::refuse($permission['reason'], $permission['message']);
        }

        $now = $this->clock->now();
        $grace = $this->claimGraceSeconds();

        $this->db->execute('START TRANSACTION');

        try {
            $publication = $this->repository->lockByCode($code);

            if ($publication === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('publication_not_found', 'No such publication.');
            }

            $status = (string) $publication['status'];

            if (!PublicationRecoveryPolicy::isRecoverable($status)) {
                $this->db->execute('ROLLBACK');

                return self::refuse(PublicationRecoveryPolicy::REFUSED_STATUS,
                    'Publication ' . $code . ' is ' . $status . '. Only one that stopped part-way '
                    . 'can be recovered.');
            }

            $timing = PublicationRecoveryPolicy::mayRecoverYet(
                $status, $publication['claimed_at'] === null ? null : (string) $publication['claimed_at'],
                $now, $grace);

            if (!$timing['ok']) {
                /* A claim that is still fresh may belong to a run happening
                   right now. Taking it over would put two processes on the
                   same rows — the very thing the claim exists to prevent. */
                $this->db->execute('ROLLBACK');

                return self::refuse(PublicationRecoveryPolicy::REFUSED_TOO_FRESH,
                    'Publication ' . $code . ' was claimed too recently to take over. '
                    . 'Wait ' . (int) $timing['wait'] . ' more second(s), in case it is still running.');
            }

            $id = (int) $publication['id_ts_stock_publication'];
            $attempt = (int) $publication['recovery_count'] + 1;
            $key = PublicationRecoveryPolicy::derivedKey($code, $attempt);

            if ($this->repository->findRecoveryByOperationKey($key) !== null) {
                /* The key is derived from the attempt number, so this means the
                   same attempt is being recorded twice. */
                $this->db->execute('ROLLBACK');

                return self::refuse(PublicationRecoveryPolicy::REFUSED_ATTEMPT_EXISTS,
                    'Recovery attempt ' . $attempt . ' of ' . $code . ' is already recorded.');
            }

            $lines = $this->repository->lockApplicableLines($id);

            if ($lines === [] && $status === StockPublicationStatus::PARTIALLY_APPLIED) {
                $this->db->execute('ROLLBACK');

                return self::refuse(PublicationRecoveryPolicy::REFUSED_NOTHING,
                    'Publication ' . $code . ' has no outstanding line to recover.');
            }

            $attemptRow = [
                'id_ts_stock_publication' => $id,
                'code' => $code,
                'operation_key' => $key,
                'attempt_number' => $attempt,
                'policy_version' => PublicationRecoveryPolicy::VERSION,
                'status_before' => $status,
                'claim_age_seconds' => $timing['age'],
                'lines_pending' => count($lines),
                'id_employee' => $idEmployee,
                'started_at' => $now,
                'created_at' => $now,
            ];

            /* `outcome`, `status_after` and `note` are omitted rather than sent
               empty. The insert runs with `$null_values = true`, which turns an
               empty string into NULL, and all three are NOT NULL with a default
               — so sending '' would fail the constraint instead of taking the
               default. The same trap P12 hit on `opened_at`. */
            if (trim($note) !== '') {
                $attemptRow['note'] = substr($note, 0, 255);
            }

            $idRecovery = $this->repository->createRecovery($attemptRow);

            if ($idRecovery <= 0) {
                $this->db->execute('ROLLBACK');

                return self::refuse('recovery_not_written', 'The recovery attempt could not be recorded.');
            }

            /* Re-claim before writing, exactly as `apply()` claims before
               writing, and for the same reason (ADR-194). */
            $this->repository->update($id, [
                'status' => StockPublicationStatus::APPLYING,
                'claimed_at' => $now,
                'claim_token' => self::derivedClaimToken($code, $attempt),
                'recovery_count' => $attempt,
                'last_recovered_at' => $now,
                'recovered_by_employee' => $idEmployee,
                'updated_at' => $now,
            ]);

            $work = $this->writeLines($lines, $now, true);

            $written = (int) $work['applied'];
            $adopted = (int) $work['adopted'];
            $skipped = (int) $work['skipped'];
            $failed = (int) $work['failed'];

            $counts = $this->repository->lineCounts($id);

            /* The final status is judged over the WHOLE publication, not over
               this attempt: a recovery that resolves the last outstanding line
               of a publication whose earlier lines all landed makes it
               `applied`, however many attempts it took. */
            $outstanding = (int) $counts['intended'] - (int) $counts['applied'];
            $final = self::finalStatusFor((int) $counts['applied'],
                $outstanding, (int) $counts['failed']);

            $publicationUpdate = [
                'status' => $final,
                'applied_lines' => (int) $counts['applied'],
                'skipped_lines' => (int) $counts['skipped'],
                'failed_lines' => $failed,
                'units_delta' => (int) $counts['units_delta'],
                'updated_at' => $now,
            ];

            if ((string) $publication['applied_at'] === '' || $publication['applied_at'] === null) {
                $publicationUpdate['applied_at'] = $now;
            }

            $this->repository->update($id, $publicationUpdate);

            $outcome = PublicationRecoveryPolicy::outcomeFor($written, $adopted, $skipped, $failed);

            $this->repository->updateRecovery($idRecovery, [
                'status_after' => $final,
                'lines_written' => $written,
                'lines_already_done' => $adopted,
                'lines_skipped' => $skipped,
                'lines_failed' => $failed,
                'units_delta' => (int) $work['units_after'] - (int) $work['units_before'],
                'outcome' => $outcome,
                'finished_at' => $now,
            ]);

            $this->db->execute('COMMIT');

            return array_merge(self::accept('recovered',
                'Recovered ' . $code . ': ' . $written . ' line(s) written, '
                . $adopted . ' already done by the interrupted run.'), [
                'code' => $code,
                'attempt' => $attempt,
                'status' => $final,
                'status_before' => $status,
                'outcome' => $outcome,
                'lines_pending' => count($lines),
                'lines_written' => $written,
                'lines_already_done' => $adopted,
                'lines_skipped' => $skipped,
                'lines_failed' => $failed,
                'claim_age_seconds' => $timing['age'],
                'stock_available_written' => $written > 0,
                'stock_available_rows_changed' => $written,
            ]);
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse('recovery_failed',
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /**
     * May this installation publish at all?
     *
     * Asked by `plan()`, `apply()` and `recover()` — the three acts that write
     * `stock_available` — before anything else they check. It is the outermost
     * gate because it is the one that cannot be satisfied by any amount of
     * care from the operator: on more than one shop the module cannot say
     * which shop a quantity belongs to, and no plan, approval or confirmation
     * fixes that (ADR-200).
     *
     * @return array{supported: bool, reason: string, message: string, shops: int}
     */
    public function shopScope(): array
    {
        /* Asked of the parity service, which owns the repository that reads
           `stock_available`. The first version of this asked
           `$this->repository`, which is the PUBLICATION repository and has no
           such method — a fatal on every plan, apply and recover, invisible to
           a static test suite and caught the moment it ran against the live
           installation. */
        return $this->parity->shopScope();
    }

    /** How long a claim must stand before it may be taken over. */
    public function claimGraceSeconds(): int
    {
        $configured = \Configuration::get(PublicationRecoveryPolicy::CONFIG_GRACE_SECONDS);

        if ($configured === false || (string) $configured === '' || (int) $configured < 0) {
            return PublicationRecoveryPolicy::DEFAULT_GRACE_SECONDS;
        }

        return (int) $configured;
    }

    /** Publications that stopped and can be finished. */
    public function recoverable(int $limit = 50): array
    {
        return $this->repository->recoverable($limit);
    }

    /** @return array<int, array<string, mixed>> */
    public function recoveries(string $code, int $limit = 50): array
    {
        $publication = $this->repository->findByCode($code);

        return $publication === null
            ? [] : $this->repository->recoveries((int) $publication['id_ts_stock_publication'], $limit);
    }

    /* ═══════════════════════ 4. Revert ═══════════════════════ */

    /**
     * Put back what was there.
     *
     * A line is restored only if the shop still holds what this publication
     * put there. If somebody has changed it again since, restoring would
     * overwrite THEIR number with a figure from before their change, and a
     * revert that undoes a stranger's work is not a revert (ADR-193).
     *
     * @return array<string, mixed>
     */
    public function revert(string $code, int $idEmployee, string $note = ''): array
    {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'A revert must name the employee who ran it.');
        }

        $now = $this->clock->now();

        $this->db->execute('START TRANSACTION');

        try {
            $publication = $this->repository->lockByCode($code);

            if ($publication === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('publication_not_found', 'No such publication.');
            }

            $status = (string) $publication['status'];

            if (!StockPublicationStatus::isRevertible($status)) {
                $this->db->execute('ROLLBACK');

                return self::refuse('publication_not_revertible',
                    'Publication ' . $code . ' is ' . $status . '. Only one that wrote something '
                    . 'can be put back.');
            }

            $id = (int) $publication['id_ts_stock_publication'];
            $lines = $this->repository->lockRevertibleLines($id);

            $restored = 0;
            $refused = 0;
            $failed = 0;

            foreach ($lines as $line) {
                $idLine = (int) $line['id_ts_stock_publication_line'];
                $idProduct = (int) $line['id_product'];
                $idAttribute = (int) $line['id_product_attribute'];
                $idShop = (int) $line['id_shop'];
                $published = (int) $line['new_quantity'];
                $previous = (int) $line['previous_quantity'];

                $current = $this->writer->currentQuantity($idProduct, $idAttribute, $idShop);

                if ($current === null) {
                    ++$refused;

                    continue;
                }

                $reversible = StockPublicationPolicy::isReversible($current, $published);

                if (!$reversible['ok']) {
                    $this->repository->updateLine($idLine, [
                        'failure' => substr('not_reverted: ' . $reversible['reason'], 0, 160),
                    ]);
                    ++$refused;

                    continue;
                }

                $result = $this->writer->publish($idProduct, $idAttribute, $previous, $idShop);

                if (!$result['ok']) {
                    $this->repository->updateLine($idLine, [
                        'failure' => substr('revert_failed: ' . (string) $result['code'], 0, 160),
                    ]);
                    ++$failed;

                    continue;
                }

                $this->repository->updateLine($idLine, [
                    'reverted' => 1,
                    'reverted_at' => $now,
                    'restored_quantity' => (int) $result['after'],
                    'failure' => '',
                ]);
                ++$restored;
            }

            /* Only a clean sweep earns `reverted`. If any line could not be put
               back, the publication keeps a status that says some of its
               writing is still standing. */
            if ($refused === 0 && $failed === 0) {
                $this->repository->update($id, [
                    'status' => StockPublicationStatus::REVERTED,
                    'reverted_lines' => $restored,
                    'reverted_by_employee' => $idEmployee,
                    'reverted_at' => $now,
                    'updated_at' => $now,
                    'note' => substr(trim((string) $publication['note'] . ' ' . $note), 0, 255),
                ]);
                $final = StockPublicationStatus::REVERTED;
            } else {
                $this->repository->update($id, [
                    'status' => StockPublicationStatus::PARTIALLY_APPLIED,
                    'reverted_lines' => $restored,
                    'reverted_by_employee' => $idEmployee,
                    'reverted_at' => $now,
                    'updated_at' => $now,
                ]);
                $final = StockPublicationStatus::PARTIALLY_APPLIED;
            }

            $this->db->execute('COMMIT');

            return array_merge(self::accept('reverted',
                'Restored ' . $restored . ' line(s) to the previous quantities.'), [
                'code' => $code,
                'status' => $final,
                'restored_lines' => $restored,
                'refused_lines' => $refused,
                'failed_lines' => $failed,
                'stock_available_written' => $restored > 0,
                'stock_available_rows_changed' => $restored,
            ]);
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse('revert_failed',
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /* ═══════════════════════ 5. Verify ═══════════════════════ */

    /**
     * Measure the gap again, with the code that does not know about this one.
     *
     * This is what makes the phase's claim checkable by somebody who does not
     * trust it: the AFTER figure is produced by P14's measurement, from the
     * ledger and from `stock_available`, and it either shows the divergence
     * gone or it does not.
     *
     * @return array<string, mixed>
     */
    public function verify(string $code, int $idEmployee): array
    {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'A verification must name the employee who ran it.');
        }

        $publication = $this->repository->findByCode($code);

        if ($publication === null) {
            return self::refuse('publication_not_found', 'No such publication.');
        }

        if (!StockPublicationStatus::hasWritten((string) $publication['status'])) {
            return self::refuse('nothing_to_verify',
                'Publication ' . $code . ' has written nothing to verify.');
        }

        $run = $this->parity->measure($idEmployee, (int) $publication['id_shop'], true);

        if (!($run['ok'] ?? false)) {
            return self::refuse('measurement_failed',
                (string) ($run['message'] ?? 'The verification measurement failed.'));
        }

        $this->repository->update((int) $publication['id_ts_stock_publication'], [
            'parity_run_after' => (string) $run['code'],
            'updated_at' => $this->clock->now(),
        ]);

        return array_merge(self::accept('verified', 'Measured again after publishing.'), [
            'code' => $code,
            'parity_run_before' => $publication['parity_run_before'],
            'parity_run_after' => (string) $run['code'],
            'summary' => $run['summary'] ?? [],
        ]);
    }

    /* ═══════════════════════ Reading ═══════════════════════ */

    /** @return array<string, mixed>|null */
    public function find(string $code): ?array
    {
        return $this->repository->findByCode($code);
    }

    /** @return array<int, array<string, mixed>> */
    public function lines(string $code, int $limit = 2000): array
    {
        $publication = $this->repository->findByCode($code);

        return $publication === null
            ? [] : $this->repository->lines((int) $publication['id_ts_stock_publication'], $limit);
    }

    /** @return array<int, array<string, mixed>> */
    public function recent(int $limit = 20): array
    {
        return $this->repository->recent($limit);
    }

    /** @return array<string, mixed>|null */
    public function openPlan(): ?array
    {
        return $this->repository->openPlan();
    }

    /* ═══════════════════════ Internals ═══════════════════════ */

    /**
     * THE loop that writes lines. There is exactly one.
     *
     * `apply()` and `recover()` both call it. Writing a second copy for
     * recovery would have been easier and is exactly the mistake P15 opened
     * with: when the same decision is implemented twice, the two copies get
     * different rules, and the shorter one wins somewhere nobody is looking
     * (ADR-098, ADR-189).
     *
     * `$recovering` changes ONE judgement — how an outstanding line is read:
     *
     *   apply      `StockPublicationPolicy::stillApplicable()`. The plan is a
     *              photograph; a row that moved since belongs to somebody else.
     *   recover    `PublicationRecoveryPolicy::classifyLine()`. A row already
     *              holding the target was moved by THIS publication's own
     *              interrupted run, and is adopted rather than skipped.
     *
     * Everything else — the re-read, the writer, the failure handling, the
     * bookkeeping — is shared, so it cannot drift.
     *
     * MUST be called inside the caller's transaction, and it opens none of its
     * own: MySQL has no nested transactions, and a `START TRANSACTION` here
     * would commit the caller's and drop the row lock (ADR-194).
     *
     * @param array<int, array<string, mixed>> $lines
     *
     * @return array<string, int>
     */
    private function writeLines(array $lines, string $now, bool $recovering): array
    {
        $applied = 0;
        $adopted = 0;
        $skipped = 0;
        $failed = 0;
        $unitsBefore = 0;
        $unitsAfter = 0;

        foreach ($lines as $line) {
            $idLine = (int) $line['id_ts_stock_publication_line'];
            $idProduct = (int) $line['id_product'];
            $idAttribute = (int) $line['id_product_attribute'];
            $idShop = (int) $line['id_shop'];
            $previous = (int) $line['previous_quantity'];
            $target = (int) $line['new_quantity'];

            /* Read the shop again. The plan is a photograph, and between the
               photograph and the write an order may have been placed. */
            $observed = $this->writer->currentQuantity($idProduct, $idAttribute, $idShop);

            if ($observed === null) {
                $this->repository->updateLine($idLine, [
                    'observed_quantity' => null,
                    'decision' => StockPublicationPolicy::DECISION_SKIP,
                    'reason' => StockAvailableWriter::REFUSED_NO_ROW,
                    'delta' => 0,
                ]);
                ++$skipped;

                continue;
            }

            if ($recovering) {
                $judgement = PublicationRecoveryPolicy::classifyLine($previous, $observed, $target);
                $action = $judgement['action'];
                $reason = $judgement['reason'];
            } else {
                $applicable = StockPublicationPolicy::stillApplicable($previous, $observed, $target);
                $action = $applicable['ok']
                    ? PublicationRecoveryPolicy::ACTION_WRITE : PublicationRecoveryPolicy::ACTION_SKIP;
                $reason = $applicable['reason'];
            }

            if ($action === PublicationRecoveryPolicy::ACTION_SKIP) {
                $this->repository->updateLine($idLine, [
                    'observed_quantity' => $observed,
                    'decision' => StockPublicationPolicy::DECISION_SKIP,
                    'reason' => $reason,
                    'delta' => 0,
                ]);
                ++$skipped;

                continue;
            }

            if ($action === PublicationRecoveryPolicy::ACTION_ADOPT) {
                /* The shop already holds what this publication was taking it
                   to. Record it as applied — WITHOUT writing it again — so the
                   quantity is accounted for and a revert can put it back. That
                   is the whole of the fix: before P16 this line sat unmarked,
                   the write sat on the shop front, and neither apply nor
                   revert could reach it. */
                $this->repository->updateLine($idLine, [
                    'observed_quantity' => $observed,
                    'new_quantity' => $observed,
                    'delta' => $observed - $previous,
                    'applied' => 1,
                    'applied_at' => $now,
                    'reason' => $reason,
                    'failure' => '',
                ]);

                ++$adopted;
                $unitsBefore += $previous;
                $unitsAfter += $observed;

                continue;
            }

            $result = $this->writer->publish($idProduct, $idAttribute, $target, $idShop);

            if (!$result['ok']) {
                $this->repository->updateLine($idLine, [
                    'observed_quantity' => $observed,
                    'failure' => substr((string) $result['code'] . ': ' . (string) $result['message'], 0, 160),
                    'delta' => 0,
                ]);
                ++$failed;

                continue;
            }

            $this->repository->updateLine($idLine, [
                'observed_quantity' => $observed,
                'new_quantity' => (int) $result['after'],
                'delta' => (int) $result['after'] - $previous,
                'applied' => 1,
                'applied_at' => $now,
                'reason' => $recovering ? $reason : (string) $line['reason'],
                'failure' => '',
            ]);

            ++$applied;
            $unitsBefore += $previous;
            $unitsAfter += (int) $result['after'];
        }

        return ['applied' => $applied, 'adopted' => $adopted, 'skipped' => $skipped,
            'failed' => $failed, 'units_before' => $unitsBefore, 'units_after' => $unitsAfter];
    }

    /**
     * The status a run ends on, judged once.
     *
     * `applied` is claimed only when every line that intended to write did.
     * Anything else is `partially_applied`, including the case where all of
     * them were skipped as stale — a real and honest outcome, not a failure.
     *
     * Shared by `apply()` and `recover()` so the two can never disagree about
     * what "finished" means.
     */
    private static function finalStatusFor(int $applied, int $skipped, int $failed): string
    {
        if ($applied === 0 && ($skipped > 0 || $failed > 0)) {
            return $failed > 0 && $skipped === 0
                ? StockPublicationStatus::FAILED
                : StockPublicationStatus::PARTIALLY_APPLIED;
        }

        if ($skipped === 0 && $failed === 0) {
            return StockPublicationStatus::APPLIED;
        }

        return StockPublicationStatus::PARTIALLY_APPLIED;
    }

    /**
     * Who holds the claim.
     *
     * Derived from the publication and the attempt, never from the clock, so a
     * replayed request produces the same token rather than a new one.
     */
    public static function derivedClaimToken(string $code, int $attempt): string
    {
        return 'ts_clm_' . substr(hash('sha256', 'claim|' . $code . '|' . $attempt), 0, 40);
    }

    /**
     * One status change, locked, checked against the transition table.
     *
     * @return array<string, mixed>
     */
    private function transition(
        string $code,
        int $idEmployee,
        string $to,
        ?string $employeeColumn,
        ?string $timeColumn,
        string $acceptCode,
        string $message
    ): array {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'This action must name the employee who took it.');
        }

        $now = $this->clock->now();

        $this->db->execute('START TRANSACTION');

        try {
            $publication = $this->repository->lockByCode($code);

            if ($publication === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('publication_not_found', 'No such publication.');
            }

            $from = (string) $publication['status'];

            if (!StockPublicationStatus::allowedFrom($from, $to)) {
                $this->db->execute('ROLLBACK');

                return self::refuse('transition_not_allowed',
                    'Publication ' . $code . ' is ' . $from . ' and cannot become ' . $to . '.');
            }

            $data = ['status' => $to, 'updated_at' => $now];

            if ($employeeColumn !== null) {
                $data[$employeeColumn] = $idEmployee;
            }

            if ($timeColumn !== null) {
                $data[$timeColumn] = $now;
            }

            $this->repository->update((int) $publication['id_ts_stock_publication'], $data);

            $this->db->execute('COMMIT');

            return array_merge(self::accept($acceptCode, $message),
                ['code' => $code, 'status' => $to, 'previous_status' => $from]);
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse('transition_failed',
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /** @return array<string, mixed> */
    private static function accept(string $code, string $message): array
    {
        return [
            'ok' => true, 'code' => $code, 'message' => $message,
            'policy_version' => StockPublicationPolicy::VERSION,
            /* Overridden by `apply()` and `revert()`, which are the only two
               that can make either of them anything else. */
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
            'policy_version' => StockPublicationPolicy::VERSION,
            'stock_available_written' => false,
            'stock_available_rows_changed' => 0,
            'ledger_changed' => false,
            'product_modified' => false,
        ];
    }
}
