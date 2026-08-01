<?php
/**
 * TWIZA Solidarity — what a movement points at, from a closed vocabulary.
 *
 * Free text is refused. A movement must not be able to claim it came from an
 * "order" or a "receipt" before those entities exist — that would produce a
 * ledger which looks reconcilable against records that were never written.
 *
 * P6 and P7 extend this list as they build the things it can name.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Stock;

final class ReferenceType
{
    /** A human posted it directly. */
    public const MANUAL = 'manual';

    /** The opening balance of a batch. */
    public const OPENING = 'opening';

    /** One side of an internal transfer. */
    public const TRANSFER = 'transfer';

    /** A compensating movement. */
    public const CORRECTION = 'correction';

    /** A verification fixture. */
    public const FIXTURE = 'fixture';

    /** @return string[] */
    public static function all(): array
    {
        return [self::MANUAL, self::OPENING, self::TRANSFER, self::CORRECTION, self::FIXTURE];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::MANUAL => 'Manual',
            self::OPENING => 'Opening',
            self::TRANSFER => 'Transfer',
            self::CORRECTION => 'Correction',
            self::FIXTURE => 'Fixture',
        ];
    }
}
