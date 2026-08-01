<?php
/**
 * TWIZA Solidarity — what was decided about a received quantity.
 *
 * Three dispositions, and only two of them are stock. Rejected goods are
 * recorded because the count must add up and the cooperative must be told, but
 * they never enter the ledger: they are not ours and they are not on the shelf
 * (ADR-076).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Receiving;

use Twiza\Solidarity\Domain\Stock\BatchStatus;

final class DispositionType
{
    /** Passed inspection. Goes to a sellable or general location. */
    public const ACCEPTED = 'accepted';

    /** Held pending a decision. Goes to a quarantine location, blocked. */
    public const QUARANTINED = 'quarantined';

    /** Refused. No batch, no movement, no location. */
    public const REJECTED = 'rejected';

    /** @return string[] */
    public static function all(): array
    {
        return [self::ACCEPTED, self::QUARANTINED, self::REJECTED];
    }

    /** The dispositions that produce a batch and a movement. */
    public static function stocked(): array
    {
        return [self::ACCEPTED, self::QUARANTINED];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function createsStock(?string $value): bool
    {
        return $value !== null && in_array($value, self::stocked(), true);
    }

    /**
     * The status the batch this disposition creates is opened in.
     *
     * Quarantined stock is real and counted, but must not leave: `blocked`
     * refuses every outflow while still allowing a correction (ADR-075).
     */
    public static function batchStatusFor(string $disposition): ?string
    {
        switch ($disposition) {
            case self::ACCEPTED:
                return BatchStatus::OPEN;

            case self::QUARANTINED:
                return BatchStatus::BLOCKED;

            default:
                return null;
        }
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::ACCEPTED => 'Accepted',
            self::QUARANTINED => 'Quarantined',
            self::REJECTED => 'Rejected',
        ];
    }
}
