<?php
/**
 * TWIZA Solidarity — the lifecycle of a shipment.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A SHIPMENT IS NOT STOCK.                                               │
 * │                                                                         │
 * │  Nothing in this lifecycle moves a single unit. A shipment records what  │
 * │  is expected and what has arrived at the door; stock exists only when a  │
 * │  receiving session is committed and `receipt_in` movements are posted    │
 * │  (ADR-073).                                                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * `partially_received` and `completed` are DERIVED conclusions written after a
 * commit, not states an operator picks. What is outstanding is always computed
 * from the committed receiving lines, never read from a column.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Receiving;

final class ShipmentStatus
{
    /** Being prepared. Items may still be added and edited. */
    public const DRAFT = 'draft';

    /** Announced, not yet moving. */
    public const EXPECTED = 'expected';

    /** On its way. */
    public const IN_TRANSIT = 'in_transit';

    /** At the destination, not yet counted. */
    public const ARRIVED = 'arrived';

    /** A receiving session is open against it. */
    public const RECEIVING = 'receiving';

    /** Some expected quantity is still outstanding. */
    public const PARTIALLY_RECEIVED = 'partially_received';

    /** Everything expected is accounted for. No further session. */
    public const COMPLETED = 'completed';

    /** Called off. Cannot be received. */
    public const CANCELLED = 'cancelled';

    /** Withdrawn from the working set. Never deleted. */
    public const ARCHIVED = 'archived';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::DRAFT, self::EXPECTED, self::IN_TRANSIT, self::ARRIVED,
            self::RECEIVING, self::PARTIALLY_RECEIVED, self::COMPLETED,
            self::CANCELLED, self::ARCHIVED,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function default(): string
    {
        return self::DRAFT;
    }

    /**
     * Transitions an operator may make.
     *
     * `receiving`, `partially_received` and `completed` are reached by the
     * receiving workflow itself, not from this map — which is why `receiving`
     * leads nowhere here: only a commit or a cancellation moves it on.
     *
     * @return array<string, string[]>
     */
    public static function transitions(): array
    {
        return [
            self::DRAFT => [self::EXPECTED, self::CANCELLED, self::ARCHIVED],
            self::EXPECTED => [self::IN_TRANSIT, self::ARRIVED, self::CANCELLED, self::ARCHIVED],
            self::IN_TRANSIT => [self::ARRIVED, self::CANCELLED],
            self::ARRIVED => [self::CANCELLED],
            self::RECEIVING => [],
            self::PARTIALLY_RECEIVED => [self::ARCHIVED],
            self::COMPLETED => [self::ARCHIVED],
            self::CANCELLED => [self::ARCHIVED],
            self::ARCHIVED => [],
        ];
    }

    public static function canTransition(?string $from, ?string $to): bool
    {
        if (!self::isValid($from) || !self::isValid($to)) {
            return false;
        }

        return in_array($to, self::transitions()[$from] ?? [], true);
    }

    /**
     * May a receiving session be started against a shipment in this status?
     *
     * Cancelled and archived are refused outright. Completed is refused
     * because everything expected is already accounted for. Draft is refused
     * because its items are still being edited — receiving what may still
     * change is how a count ends up describing a different shipment than the
     * one that arrived.
     */
    public static function acceptsReceiving(?string $status): bool
    {
        return in_array($status, [
            self::EXPECTED,
            self::IN_TRANSIT,
            self::ARRIVED,
            self::RECEIVING,
            self::PARTIALLY_RECEIVED,
        ], true);
    }

    /** May its items still be added, edited or removed? */
    public static function acceptsItemEditing(?string $status): bool
    {
        return in_array($status, [self::DRAFT, self::EXPECTED], true);
    }

    /** Is this a terminal state for the receiving workflow? */
    public static function isClosed(?string $status): bool
    {
        return in_array($status, [self::COMPLETED, self::CANCELLED, self::ARCHIVED], true);
    }

    /**
     * The status a shipment lands in after a commit.
     *
     * Derived from what is still outstanding, never chosen.
     */
    public static function afterCommit(int $outstandingQuantity): string
    {
        return $outstandingQuantity > 0 ? self::PARTIALLY_RECEIVED : self::COMPLETED;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::DRAFT => 'Draft',
            self::EXPECTED => 'Expected',
            self::IN_TRANSIT => 'In transit',
            self::ARRIVED => 'Arrived',
            self::RECEIVING => 'Receiving',
            self::PARTIALLY_RECEIVED => 'Partially received',
            self::COMPLETED => 'Completed',
            self::CANCELLED => 'Cancelled',
            self::ARCHIVED => 'Archived',
        ];
    }
}
