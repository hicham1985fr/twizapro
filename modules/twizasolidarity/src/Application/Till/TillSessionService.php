<?php
/**
 * TWIZA Solidarity — opening a drawer, closing it, and recording what went in.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE SERVICE DECIDES. THE CONTROLLER PARSES.                           │
 * │                                                                        │
 * │  The same rule SSP has had since its first write surface. Nothing here │
 * │  trusts a request: the employee comes from the session, the point is   │
 * │  re-read from the database, and the authorization is asked of          │
 * │  `SalesPointAccessService` rather than re-derived.                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY CLOSING RECOMPUTES THE EXPECTATION
 *
 * `close()` does not take an expected figure from the caller. It sums the
 * session's own movements through `TillPolicy` at the moment of closing, and
 * writes THAT beside the count. A screen that passed its own expectation would
 * be reconciling against a number it displayed, which is not reconciliation.
 *
 * WHY A SALE THAT CANNOT BE RECORDED IS STILL A SALE
 *
 * `recordSale()` is called AFTER the goods have left the shelf. By then the
 * stock movement exists, the order exists, and the customer is holding the
 * article. Refusing to record the cash at that point would not undo any of
 * that — it would only mean the drawer is short with no explanation. So every
 * refusal here returns a reason and leaves the sale alone, and the Z report
 * says how many sales had no movement. That is the honest failure mode for an
 * ADVISORY session (owner decision D-2).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Till;

use Twiza\Solidarity\Application\SalesPoint\SalesPointAccessService;
use Twiza\Solidarity\Domain\SalesPoint\SalesPointAuthorization;
use Twiza\Solidarity\Domain\Till\PaymentMethod;
use Twiza\Solidarity\Domain\Till\TillMovementType;
use Twiza\Solidarity\Domain\Till\TillPolicy;
use Twiza\Solidarity\Domain\Till\TillSessionStatus;
use Twiza\Solidarity\Infrastructure\Persistence\TillRepository;

final class TillSessionService
{
    public const OK = 'ok';
    public const REFUSED_NOT_AUTHORIZED = 'not_authorized';
    public const REFUSED_ALREADY_OPEN = 'already_open';
    public const REFUSED_NONE_OPEN = 'none_open';
    public const REFUSED_BAD_AMOUNT = 'bad_amount';
    public const REFUSED_REASON_REQUIRED = 'reason_required';
    public const REFUSED_NOT_WRITTEN = 'not_written';

    /** @var TillRepository */
    private $repository;

    /** @var SalesPointAccessService */
    private $access;

    public function __construct(?TillRepository $repository = null, ?SalesPointAccessService $access = null)
    {
        $this->repository = $repository ?: new TillRepository();
        $this->access = $access ?: new SalesPointAccessService();
    }

    /**
     * Open a drawer at a counter.
     *
     * @return array{ok: bool, status: string, message: string, id?: int}
     */
    public function open(int $salesPointId, int $employeeId, string $openingFloat): array
    {
        $verdict = $this->access->authorize($employeeId, $salesPointId,
            SalesPointAuthorization::OPERATION_TILL);

        if (!$verdict['allowed']) {
            return self::refuse(self::REFUSED_NOT_AUTHORIZED,
                'This employee is not authorized to open a till at that sales point.');
        }

        /* A float is counted, so it obeys the same rule as a closing count:
           not negative, and a number. « −50 in the drawer » is somebody
           typing a minus sign, and it would make every figure that follows
           wrong by twice the amount. */
        if (!TillPolicy::isCountable($openingFloat)) {
            return self::refuse(self::REFUSED_BAD_AMOUNT,
                'An opening float must be a number, and not a negative one.');
        }

        if ($this->repository->openFor($salesPointId) !== null) {
            return self::refuse(self::REFUSED_ALREADY_OPEN,
                'A till is already open at that sales point.');
        }

        /* ── DERIVED, NOT RANDOM, AND NOT THE MINUTE ALONE ──
           Two clicks on the same button in the same second are one
           intention, and the unique index turns the second into a no-op
           rather than a second drawer. That much was always true.

           What the minute ALONE could not tell apart is « the same click
           twice » from « opened, closed, and opened again ». A cashier who
           opens with the wrong float, closes, and reopens inside the same
           minute used to be told « the till was already open » — ok: true,
           and NO TILL OPEN. Every sale of that shift then went uncounted,
           and the screen had said it was fine.

           The id of the last session is what separates them: two clicks
           in one instant see the same one, and a reopening cannot — a
           session was created and closed in between. */
        $key = 'till-open-' . $salesPointId . '-' . $employeeId
            . '-' . date('Y-m-d-H-i')
            . '-after-' . $this->repository->lastSessionIdAt($salesPointId);

        $existing = $this->repository->sessionByOperationKey($key);

        if ($existing !== null) {
            return ['ok' => true, 'status' => self::OK, 'message' => 'The till was already open.',
                'id' => (int) $existing['id_ts_till_session']];
        }

        $id = $this->repository->open($salesPointId, $employeeId, $openingFloat, $key);

        if ($id < 1) {
            /* The unique index refused it, which on this table means somebody
               else opened the same counter between the check above and this
               line. That is not an error to log; it is the answer. */
            return self::refuse(self::REFUSED_ALREADY_OPEN,
                'A till is already open at that sales point.');
        }

        return ['ok' => true, 'status' => self::OK, 'message' => 'The till is open.', 'id' => $id];
    }

    /**
     * Close it against a count.
     *
     * @return array{ok: bool, status: string, message: string, expected?: string,
     *               counted?: string, difference?: string}
     */
    public function close(int $salesPointId, int $employeeId, string $counted, string $reason): array
    {
        $verdict = $this->access->authorize($employeeId, $salesPointId,
            SalesPointAuthorization::OPERATION_TILL);

        if (!$verdict['allowed']) {
            return self::refuse(self::REFUSED_NOT_AUTHORIZED,
                'This employee is not authorized to close a till at that sales point.');
        }

        if (!TillPolicy::isCountable($counted)) {
            return self::refuse(self::REFUSED_BAD_AMOUNT,
                'A count must be a number, and not a negative one.');
        }

        $session = $this->repository->openFor($salesPointId);

        if ($session === null) {
            return self::refuse(self::REFUSED_NONE_OPEN, 'No till is open at that sales point.');
        }

        /* THE EXPECTATION IS COMPUTED HERE, FROM THE SESSION'S OWN ROWS. */
        $expected = TillPolicy::expectedAmount(
            (string) $session['opening_float'],
            $this->movementPairs((int) $session['id_ts_till_session'])
        );

        $difference = TillPolicy::difference($counted, $expected);

        /* Any difference at all, in either direction. An over is not good
           news — it means something was rung wrong — and a till that only
           asked about shorts would teach cashiers that overs do not matter. */
        if (TillPolicy::requiresReason($counted, $expected) && trim($reason) === '') {
            return [
                'ok' => false,
                'status' => self::REFUSED_REASON_REQUIRED,
                'message' => 'The drawer does not balance. Say why before closing it.',
                'expected' => $expected,
                'counted' => TillPolicy::normalise($counted),
                'difference' => $difference,
            ];
        }

        $done = $this->repository->close((int) $session['id_ts_till_session'], $employeeId,
            $counted, $expected, $difference, trim($reason));

        if (!$done) {
            return self::refuse(self::REFUSED_NOT_WRITTEN, 'The till could not be closed.');
        }

        return [
            'ok' => true,
            'status' => self::OK,
            'message' => 'The till is closed.',
            'expected' => $expected,
            'counted' => TillPolicy::normalise($counted),
            'difference' => $difference,
        ];
    }

    /**
     * Record a counter sale against whatever drawer is open.
     *
     * Called after the sale completed. See the header: a refusal here never
     * undoes a sale, it only means the day's count will be short by this
     * amount with the Z report saying so.
     *
     * @param array<int, array{method: string, amount: string, reference?: string}> $tenders
     *
     * @return array{ok: bool, status: string, message: string, id?: int,
     *               tender?: string|null, change?: string|null, cash?: string|null}
     */
    public function recordSale(
        int $salesPointId,
        int $employeeId,
        int $idOrder,
        string $amount,
        array $tenders = []
    ): array {
        $session = $this->repository->openFor($salesPointId);

        if ($session === null) {
            return self::refuse(self::REFUSED_NONE_OPEN,
                'No till was open, so this sale is not attached to one.');
        }

        if (!TillPolicy::isCountable($amount)) {
            return self::refuse(self::REFUSED_BAD_AMOUNT, 'That is not an amount.');
        }

        $change = null;
        $cash = null;
        $tendered = null;
        $method = null;

        if ($tenders !== []) {
            /* ── THE POLICY REFUSES, AND SAYS WHY ──
               Three different lies, three different sentences: a method this
               counter does not know, a tender of nothing, more on a card than
               the sale came to, or simply not enough. A single « bad tender »
               would send a cashier to a manager for all four. */
            $why = TillPolicy::refuseTenders($tenders, $amount);

            if ($why !== '') {
                return self::refuse(self::REFUSED_BAD_AMOUNT, $why);
            }

            $tendered = TillPolicy::tendered($tenders);
            $change = TillPolicy::changeFrom($tenders, $amount);
            $cash = TillPolicy::cashPortion($tenders, $change);

            /* THE SINGLE METHOD WHEN THERE WAS ONE, AND NULL WHEN THERE WERE
               SEVERAL. « Mixed » is not a method — a sale paid two ways has
               two tenders, and the answer lives in `ts_till_tender`. */
            $method = count($tenders) === 1
                ? (string) ($tenders[0]['method'] ?? null) : null;
        }

        /* THE ORDER IS THE KEY. A sale is recorded once however many times
           the caller retries, and a second attempt finds the first row. */
        $key = 'till-sale-' . $idOrder;

        $existing = $this->repository->movementByOperationKey($key);

        if ($existing !== null) {
            /* THE FIRST ATTEMPT'S FIGURES, NOT THE SECOND'S. A retried sale
               must tell the cashier the same change it told them the first
               time — recomputing it here would let a re-post after a price
               change hand back a different amount for one handover. */
            return ['ok' => true, 'status' => self::OK, 'message' => 'Already recorded.',
                'id' => (int) $existing['id_ts_till_movement'],
                'tender' => $existing['tender_amount'] === null
                    ? null : (string) $existing['tender_amount'],
                'change' => $existing['change_amount'] === null
                    ? null : (string) $existing['change_amount'],
                'cash' => $existing['cash_amount'] === null
                    ? null : (string) $existing['cash_amount']];
        }

        $id = $this->repository->recordMovement(
            (int) $session['id_ts_till_session'],
            TillMovementType::SALE,
            $amount,
            $employeeId,
            $key,
            $idOrder,
            $tendered,
            $change,
            $method ?? '',
            '',
            $cash,
            $tenders
        );

        if ($id < 1) {
            return self::refuse(self::REFUSED_NOT_WRITTEN, 'The till movement could not be recorded.');
        }

        /* ── THE CHANGE TRAVELS BACK UP ──
           It was computed here, written to the row, and then thrown away: the
           screen could say « sold » but not « give 40 back », which is the one
           number the cashier needs in the two seconds after pressing Sell.

           `null` when no tender was taken, and it stays null rather than
           becoming 0 — a sale rung without a tender did not give change of
           nothing, it recorded no handover of money at all. */
        return ['ok' => true, 'status' => self::OK, 'message' => 'Recorded.', 'id' => $id,
            'tender' => $tendered, 'change' => $change, 'cash' => $cash];
    }

    /**
     * What a Z report shows for the open session at a point.
     *
     * @return array<string, mixed>
     */
    public function report(int $salesPointId): array
    {
        $session = $this->repository->openFor($salesPointId);

        if ($session === null) {
            return ['open' => false];
        }

        $id = (int) $session['id_ts_till_session'];
        $movements = $this->repository->movementsFor($id);

        return [
            'open' => true,
            'id' => $id,
            'opened_at' => (string) $session['opened_at'],
            'opening_float' => TillPolicy::normalise((string) $session['opening_float']),
            'movements' => $movements,
            'movement_count' => count($movements),
            'expected' => TillPolicy::expectedAmount(
                (string) $session['opening_float'], $this->movementPairs($id)),
        ];
    }

    /**
     * The Z report for ONE session, open or closed.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  IT RECOMPUTES THE EXPECTATION, AND PRINTS BOTH FIGURES.           │
     * │                                                                    │
     * │  `close()` wrote an expectation into the row at the moment of the  │
     * │  count. This sums the session's movements AGAIN, now, and reports  │
     * │  the two side by side.                                             │
     * │                                                                    │
     * │  On a healthy session they are the same number and the second one  │
     * │  says nothing. When they differ, something was written, edited or  │
     * │  deleted AFTER the drawer was counted and signed for — and the     │
     * │  report is the place a person will be looking when that matters.   │
     * │  A Z report that reprinted the stored figure alone could not tell  │
     * │  the difference between a session nobody touched and one somebody  │
     * │  went back into.                                                   │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * @return array<string, mixed>
     */
    public function reportFor(int $sessionId): array
    {
        $session = $this->repository->find($sessionId);

        if ($session === null) {
            return ['found' => false];
        }

        $movements = $this->repository->movementDetailsFor($sessionId);

        /* ── HOW EACH SALE WAS PAID ──
           One read for the whole session rather than one per movement: a Z
           report of forty sales would otherwise open forty queries to say
           « cash » forty times. Absent for every movement written before
           D-4, and the screen says « — » for those rather than inventing a
           method they never recorded. */
        $tenders = $this->repository->tendersFor(
            array_map('intval', array_column($movements, 'id_ts_till_movement')));

        foreach ($movements as $index => $movement) {
            $movements[$index]['tenders'] = $tenders[(int) $movement['id_ts_till_movement']] ?? [];
        }

        $pairs = $this->movementPairs($sessionId);
        $recomputed = TillPolicy::expectedAmount((string) $session['opening_float'], $pairs);
        $open = (string) $session['session_status'] === TillSessionStatus::OPEN;
        $recorded = $session['expected_amount'] === null
            ? null : TillPolicy::normalise((string) $session['expected_amount']);

        $taken = $this->takenByMethod($movements);
        $totals = [];

        foreach (TillMovementType::all() as $type) {
            $ofType = array_values(array_filter($pairs, static function (array $pair) use ($type): bool {
                return $pair['type'] === $type;
            }));

            $totals[$type] = [
                'count' => count($ofType),
                'total' => TillPolicy::totalOf($pairs, $type),
                'inward' => TillMovementType::isInward($type),
            ];
        }

        return [
            'found' => true,
            'open' => $open,
            'session' => $session,
            'movements' => $movements,
            'movement_count' => count($movements),
            'totals' => $totals,
            /* WHAT THE SESSION TOOK, SPLIT BY WHETHER IT REACHED THE DRAWER.
               A day's takings and a day's cash are two different numbers the
               moment a card is accepted, and a report that printed one of
               them twice would be the reason nobody trusted either. */
            'taken' => $taken,
            /* ── THE ROW THAT MAKES THE COLUMN ADD UP ──
               Rendering this report on a mixed sale showed « sold 500 » and
               « should be in the drawer 300 » with nothing between them, and
               a figures table whose figures do not follow from each other is
               a figures table nobody checks. This is the missing 200. */
            'not_in_drawer' => $this->notInDrawer($taken),
            'opening_float' => TillPolicy::normalise((string) $session['opening_float']),
            /* What the rows say TODAY. On an open drawer this is the whole
               answer; on a closed one it is the audit. */
            'expected' => $recomputed,
            'expected_recorded' => $recorded,
            /* Deliberately null on an open session rather than false: nobody
               has counted it yet, and « they agree » would be a claim about a
               count that does not exist. */
            'expected_agrees' => $open || $recorded === null
                ? null : TillPolicy::balances($recomputed, $recorded),
            'counted' => $session['counted_amount'] === null
                ? null : TillPolicy::normalise((string) $session['counted_amount']),
            'difference' => $session['difference'] === null
                ? null : TillPolicy::normalise((string) $session['difference']),
            'difference_reason' => (string) ($session['difference_reason'] ?? ''),
        ];
    }

    /**
     * What the session took, by how it was paid.
     *
     * Movements with no tender rows predate D-4 and were all cash; they are
     * counted under CASH and counted separately as `legacy`, so a reader can
     * see how much of a figure is a record and how much is an assumption.
     *
     * @param array<int, array<string, mixed>> $movements
     *
     * @return array<string, mixed>
     */
    private function takenByMethod(array $movements): array
    {
        $byMethod = [];

        foreach (PaymentMethod::all() as $method) {
            $byMethod[$method] = ['total' => TillPolicy::normalise('0'), 'count' => 0,
                'in_drawer' => PaymentMethod::entersTheDrawer($method)];
        }

        $legacy = ['total' => TillPolicy::normalise('0'), 'count' => 0];

        foreach ($movements as $movement) {
            $parts = (array) ($movement['tenders'] ?? []);

            if ($parts === []) {
                $legacy['total'] = TillPolicy::tendered([
                    ['method' => PaymentMethod::CASH, 'amount' => $legacy['total']],
                    ['method' => PaymentMethod::CASH, 'amount' => (string) $movement['amount']],
                ]);
                ++$legacy['count'];

                continue;
            }

            foreach ($parts as $part) {
                $method = (string) $part['payment_method'];

                if (!isset($byMethod[$method])) {
                    continue;
                }

                $byMethod[$method]['total'] = TillPolicy::tendered([
                    ['method' => $method, 'amount' => $byMethod[$method]['total']],
                    ['method' => $method, 'amount' => (string) $part['amount']],
                ]);
                ++$byMethod[$method]['count'];
            }
        }

        return ['by_method' => $byMethod, 'legacy' => $legacy];
    }

    /**
     * What was taken by a method that never reaches the till.
     *
     * A card settles into a bank days later. The money is real and the sale
     * is real; the DRAWER simply never saw it, and the Z report has to say
     * so between « sold » and « should be in the drawer » or those two
     * figures look like a contradiction.
     *
     * @param array<string, mixed> $taken
     */
    private function notInDrawer(array $taken): string
    {
        $total = TillPolicy::normalise('0');

        foreach ((array) ($taken['by_method'] ?? []) as $method => $figures) {
            if (PaymentMethod::entersTheDrawer((string) $method)) {
                continue;
            }

            $total = TillPolicy::tendered([
                ['method' => (string) $method, 'amount' => $total],
                ['method' => (string) $method, 'amount' => (string) $figures['total']],
            ]);
        }

        return $total;
    }

    /**
     * The sessions at a counter, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function sessionsAt(int $salesPointId, int $limit = 20): array
    {
        return $this->repository->recentFor($salesPointId, $limit);
    }

    /**
     * The counter sales at this point that no drawer counted.
     *
     * ON THE REPORT, NOT BESIDE IT. A Z report that showed only what a
     * session caught would be flattering, and this is the number that decides
     * whether `TillPolicy::sessionIsMandatory()` should become true.
     *
     * @return array<int, array<string, mixed>>
     */
    public function unattachedAt(int $salesPointId, int $limit = 50): array
    {
        return $this->repository->unattachedCounterSalesFor($salesPointId, $limit);
    }

    /**
     * The movements reduced to what the policy needs: a type and an amount.
     *
     * The policy is given nothing else on purpose — it must not be able to
     * read an order total, a tender or a note and quietly start depending on
     * one.
     *
     * @return array<int, array{type: string, amount: string}>
     */
    private function movementPairs(int $sessionId): array
    {
        $pairs = [];

        foreach ($this->repository->movementsFor($sessionId) as $movement) {
            $pairs[] = [
                'type' => (string) $movement['movement_type'],
                'amount' => (string) $movement['amount'],
                /* NULL on a movement written before D-4. The policy falls
                   back to the amount for those, which is what they were —
                   and `null` is passed through rather than cast, because
                   '' would read as a cash portion of nothing. */
                'cash' => $movement['cash_amount'] === null
                    ? null : (string) $movement['cash_amount'],
            ];
        }

        return $pairs;
    }

    /** @return array{ok: bool, status: string, message: string} */
    private static function refuse(string $status, string $message): array
    {
        return ['ok' => false, 'status' => $status, 'message' => $message];
    }

    /** For a screen that wants to say what state a drawer is in. */
    public static function statusLabels(): array
    {
        return TillSessionStatus::labels();
    }
}
