<?php
/**
 * TWIZA Solidarity — availability, minus what other people are holding.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT WRAPS. IT DOES NOT REDEFINE.                                        │
 * │                                                                         │
 * │  Eligibility is still `AVAILABILITY_POLICY_V1` and still decided by the │
 * │  one canonical policy (ADR-098). This class adds ARITHMETIC — subtract  │
 * │  live allocations — and adds no rule about what may be sold.            │
 * │                                                                         │
 * │  P7A's service is left able to answer the pure physical and sellable    │
 * │  question, because "how much is there" and "how much can I still have"  │
 * │  are different questions and a screen that conflates them cannot        │
 * │  explain either (ADR-119).                                              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Four numbers, and each means one thing:
 *
 *   physical_on_hand     every unit the ledger holds, wherever it is
 *   sellable_candidate   what policy V1 would let a shop sell
 *   actively_reserved    of that, what live reservations are holding
 *   free_to_reserve      what is left for the next customer
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Reservation;

use Twiza\Solidarity\Application\Availability\AvailabilityService;
use Twiza\Solidarity\Domain\Availability\AvailabilityQuery;
use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Infrastructure\Persistence\ReservationRepository;

final class ReservationAwareAvailabilityService
{
    /** @var AvailabilityService */
    private $availability;

    /** @var ReservationRepository */
    private $reservations;

    /** @var Clock */
    private $clock;

    public function __construct(
        ?AvailabilityService $availability = null,
        ?ReservationRepository $reservations = null,
        ?Clock $clock = null
    ) {
        $this->clock = $clock ?: new Clock();
        /* The SAME clock reaches both halves, so "sellable" and "reserved"
           are computed for one instant rather than two (ADR-100). */
        $this->availability = $availability ?: new AvailabilityService(null, $this->clock);
        $this->reservations = $reservations ?: new ReservationRepository();
    }

    public function clock(): Clock
    {
        return $this->clock;
    }

    /**
     * The canonical answer, plus what is actually still gettable.
     *
     * @return array<string, mixed>
     */
    public function answer(AvailabilityQuery $query): array
    {
        $result = $this->availability->answer($query);
        $now = $this->clock->now();

        $candidates = $this->reservations->candidates(
            $query->idProduct(),
            $query->idProductAttribute(),
            $now,
            $query->availabilitySalesPointId()
        );

        $reserved = 0;
        $free = 0;

        foreach ($candidates as $row) {
            $reserved += (int) $row['reserved'];
            /* Clamped at zero per row, not on the total: a single
               over-reserved batch is a defect that must show up as its own
               diagnostic, not be netted off against a healthy one. */
            $free += max(0, (int) $row['free']);
        }

        return [
            'result' => $result->toArray(),
            'physical_on_hand' => $result->physicalOnHand(),
            'sellable_candidate' => $result->sellableCandidate(),
            /* The two P9 adds. */
            'actively_reserved' => $reserved,
            'free_to_reserve' => $free,
            'availability_policy_version' => $result->policyVersion(),
            'evaluated_at' => $result->computedAt(),
            /* Said plainly, because a "free to reserve" figure is the closest
               this module has ever come to looking like a promise. */
            'is_reservation' => false,
            'is_promise' => false,
            'stock_available_synchronised' => false,
        ];
    }

    /**
     * Just the two reservation figures, for a screen that already has the rest.
     *
     * @return array{actively_reserved:int, free_to_reserve:int}
     */
    public function reservationFigures(int $idProduct, int $idProductAttribute = 0, int $idSalesPoint = 0): array
    {
        $candidates = $this->reservations->candidates(
            $idProduct,
            $idProductAttribute,
            $this->clock->now(),
            $idSalesPoint
        );

        $reserved = 0;
        $free = 0;

        foreach ($candidates as $row) {
            $reserved += (int) $row['reserved'];
            $free += max(0, (int) $row['free']);
        }

        return ['actively_reserved' => $reserved, 'free_to_reserve' => $free];
    }
}
