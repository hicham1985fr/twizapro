<?php
/**
 * TWIZA Solidarity — moving a fulfillment along without moving any stock.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NOTHING IN THIS FILE POSTS A MOVEMENT.                                 │
 * │                                                                         │
 * │  `preparing`, `ready` and `cancelled` are statements about work, not    │
 * │  about stock. Every one of them leaves the ledger exactly as it was,    │
 * │  and every returned payload says so (ADR-131).                          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * CANCELLING DOES NOT RELEASE THE RESERVATION. That is a real limitation and
 * it is deliberate: releasing a confirmed reservation takes back stock the
 * customer has been told is theirs, and that decision belongs to an order
 * cancellation workflow P10 does not have. The service says so in its result
 * rather than doing something plausible (ADR-138).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Fulfillment;

use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentFailure;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentItemStatus;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentStatus;
use Twiza\Solidarity\Infrastructure\Persistence\FulfillmentRepository;

final class FulfillmentLifecycleService
{
    /** @var FulfillmentRepository */
    private $fulfillments;

    /** @var Clock */
    private $clock;

    /** @var \Db */
    private $db;

    public function __construct(
        ?FulfillmentRepository $fulfillments = null,
        ?Clock $clock = null,
        ?\Db $db = null
    ) {
        $this->fulfillments = $fulfillments ?: new FulfillmentRepository();
        $this->clock = $clock ?: new Clock();
        $this->db = $db ?: \Db::getInstance();
    }

    /** Somebody has started assembling the order. */
    public function markPreparing(int $id): array
    {
        return $this->move($id, FulfillmentStatus::PREPARING, []);
    }

    /**
     * The order is assembled and waiting.
     *
     * READY IS NOT CONSUMED. The goods are on a shelf, they are still TWIZA's,
     * and if nobody ever comes for them they are still there to be counted.
     */
    public function markReady(int $id): array
    {
        $now = $this->clock->now();

        return $this->move($id, FulfillmentStatus::READY, ['ready_at' => $now]);
    }

    /**
     * Abandon a fulfillment that has consumed nothing.
     *
     * @return array<string, mixed>
     */
    public function cancel(int $id, ?string $note = null): array
    {
        $now = $this->clock->now();

        $this->db->execute('START TRANSACTION');

        try {
            $fulfillment = $this->fulfillments->findForUpdate($id);

            if ($fulfillment === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse(FulfillmentFailure::ALLOCATION_MISSING, 'No such fulfillment.');
            }

            $from = (string) $fulfillment['fulfillment_status'];

            /* A completed fulfillment has movements behind it. Cancelling it
               would be a return or a compensation, and neither exists in P10;
               posting the reverse here would put stock back on a shelf that
               nobody has physically put anything back on (ADR-138). */
            if (FulfillmentStatus::hasConsumed($from)) {
                $this->db->execute('ROLLBACK');

                return self::refuse(FulfillmentFailure::OPERATION_CONFLICT,
                    'A completed fulfillment cannot be cancelled; that needs a return workflow.');
            }

            /* And no cancellation may proceed if a movement exists at all,
               whatever the status says. The ledger is the authority. */
            if ($this->fulfillments->movementsFor($id) !== []) {
                $this->db->execute('ROLLBACK');

                return self::refuse(FulfillmentFailure::MOVEMENT_CONFLICT,
                    'That fulfillment already has sale movements.');
            }

            if (!$this->fulfillments->transition($id, $from, FulfillmentStatus::CANCELLED, [
                'cancelled_at' => $now,
                'updated_at' => $now,
            ])) {
                $this->db->execute('ROLLBACK');

                return self::refuse(FulfillmentFailure::OPERATION_CONFLICT,
                    'A ' . $from . ' fulfillment cannot be cancelled.');
            }

            $this->fulfillments->transitionItems($id, FulfillmentItemStatus::CANCELLED, ['updated_at' => $now]);

            if ($note !== null) {
                $this->fulfillments->recordFailure($id, FulfillmentFailure::OPERATION_CONFLICT, $note, $now);
            }

            $this->db->execute('COMMIT');

            return [
                'ok' => true,
                'code' => 'cancelled',
                'message' => 'Cancelled.',
                'id_ts_order_fulfillment' => $id,
                /* SAID OUT LOUD, because a caller who assumed otherwise would
                   believe the stock had been freed. */
                'reservation_still_confirmed' => true,
                'reservation_note' => 'The confirmed reservation still holds the stock. Releasing it needs an order cancellation workflow.',
                'movement_created' => false,
                'ledger_changed' => false,
            ];
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse(FulfillmentFailure::OPERATION_CONFLICT,
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /**
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    private function move(int $id, string $to, array $extra): array
    {
        $now = $this->clock->now();

        $this->db->execute('START TRANSACTION');

        try {
            $fulfillment = $this->fulfillments->findForUpdate($id);

            if ($fulfillment === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse(FulfillmentFailure::ALLOCATION_MISSING, 'No such fulfillment.');
            }

            $from = (string) $fulfillment['fulfillment_status'];

            if ($from === $to) {
                $this->db->execute('ROLLBACK');

                /* Idempotent: marking a ready order ready again is a repeat,
                   not a fault, and a retrying operator should not see red. */
                return self::accept('already_' . $to, 'Already ' . $to . '.', $id);
            }

            $extra['updated_at'] = $now;

            if (!$this->fulfillments->transition($id, $from, $to, $extra)) {
                $this->db->execute('ROLLBACK');

                return self::refuse(FulfillmentFailure::OPERATION_CONFLICT,
                    'A ' . $from . ' fulfillment cannot become ' . $to . '.');
            }

            $itemStatus = FulfillmentItemStatus::forFulfillmentStatus($to);

            if ($itemStatus !== null) {
                $this->fulfillments->transitionItems($id, $itemStatus, array_merge($extra, ['updated_at' => $now]));
            }

            $this->db->execute('COMMIT');

            return self::accept($to, 'Marked ' . $to . '.', $id);
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse(FulfillmentFailure::OPERATION_CONFLICT,
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /** @return array<string, mixed> */
    private static function accept(string $code, string $message, int $id): array
    {
        return [
            'ok' => true,
            'code' => $code,
            'message' => $message,
            'id_ts_order_fulfillment' => $id,
            'movement_created' => false,
            'ledger_changed' => false,
        ];
    }

    /** @return array<string, mixed> */
    private static function refuse(string $code, string $message): array
    {
        return [
            'ok' => false,
            'code' => $code,
            'message' => $message,
            'id_ts_order_fulfillment' => 0,
            'movement_created' => false,
            'ledger_changed' => false,
        ];
    }
}
