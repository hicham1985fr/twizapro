<?php
/**
 * TWIZA Solidarity — the lifecycle of a stock batch.
 *
 * `depleted` is deliberately NOT a status. A batch whose balance reaches zero
 * is still open and can still receive a correction; storing "depleted" would
 * create a second source of truth for something the ledger already answers
 * (ADR-053). Derive it from the balance instead.
 *
 * `available` is deliberately absent too. Commercial availability needs
 * quality acceptance (P6) and a sellability decision (P7); calling a batch
 * "available" in P5 would promise something no code here can deliver.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Stock;

final class BatchStatus
{
    /** Created, economics frozen, but not yet holding stock. */
    public const DRAFT = 'draft';

    /** Operational: accepts the movement types its rules allow. */
    public const OPEN = 'open';

    /** Held. No ordinary outflow; a correction may still be posted. */
    public const BLOCKED = 'blocked';

    /** Finished. No new movements at all. */
    public const CLOSED = 'closed';

    /** Withdrawn. Never deleted, and neither are its movements. */
    public const ARCHIVED = 'archived';

    /** @return string[] */
    public static function all(): array
    {
        return [self::DRAFT, self::OPEN, self::BLOCKED, self::CLOSED, self::ARCHIVED];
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
     * May a movement of this type be posted to a batch in this status?
     *
     * The rules, and why:
     *   - `draft` accepts ONLY the opening movement. That is what turns a
     *     prepared batch into a stocked one;
     *   - `open` accepts everything;
     *   - `blocked` refuses outflow but accepts inflow and corrections, so a
     *     held batch can still be put right;
     *   - `closed` and `archived` accept nothing.
     */
    public static function accepts(?string $status, string $movementType): bool
    {
        if (!self::isValid($status) || !MovementType::isValid($movementType)) {
            return false;
        }

        switch ($status) {
            case self::DRAFT:
                return $movementType === MovementType::OPENING_IN;

            case self::OPEN:
                return true;

            case self::BLOCKED:
                /* Inflow and correction only — a block stops goods leaving,
                   it does not stop a mistake being fixed. */
                return MovementType::signOf($movementType) > 0
                    || $movementType === MovementType::CORRECTION_IN
                    || $movementType === MovementType::CORRECTION_OUT;

            case self::CLOSED:
            case self::ARCHIVED:
            default:
                return false;
        }
    }

    public static function isArchived(?string $status): bool
    {
        return $status === self::ARCHIVED;
    }

    /**
     * Permitted transitions. Archiving is reachable from anywhere that is not
     * already archived; coming back means returning to draft.
     *
     * @return array<string, string[]>
     */
    public static function transitions(): array
    {
        return [
            self::DRAFT => [self::OPEN, self::ARCHIVED],
            self::OPEN => [self::BLOCKED, self::CLOSED, self::ARCHIVED],
            self::BLOCKED => [self::OPEN, self::CLOSED, self::ARCHIVED],
            self::CLOSED => [self::OPEN, self::ARCHIVED],
            self::ARCHIVED => [self::DRAFT],
        ];
    }

    public static function canTransition(?string $from, ?string $to): bool
    {
        if (!self::isValid($from) || !self::isValid($to)) {
            return false;
        }

        return in_array($to, self::transitions()[$from] ?? [], true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::DRAFT => 'Draft',
            self::OPEN => 'Open',
            self::BLOCKED => 'Blocked',
            self::CLOSED => 'Closed',
            self::ARCHIVED => 'Archived',
        ];
    }
}
