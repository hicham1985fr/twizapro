<?php
/**
 * TWIZA Solidarity — how serious a finding is.
 *
 * `critical` is the only severity with a rule attached: a critical finding
 * cannot sit alongside full acceptance. P6 takes the recommended position and
 * refuses that combination outright rather than implementing an override
 * policy nobody has agreed yet (ADR-081).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Receiving;

final class FindingSeverity
{
    /** Worth recording. Changes nothing. */
    public const INFO = 'info';

    /** Noted; the goods are still fit. */
    public const MINOR = 'minor';

    /** Serious; expect a split decision. */
    public const MAJOR = 'major';

    /** Cannot be accepted as-is. */
    public const CRITICAL = 'critical';

    /** @return string[] */
    public static function all(): array
    {
        return [self::INFO, self::MINOR, self::MAJOR, self::CRITICAL];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function default(): string
    {
        return self::INFO;
    }

    public static function isCritical(?string $value): bool
    {
        return $value === self::CRITICAL;
    }

    /** Ordering, so "the worst finding on this line" is answerable. */
    public static function rank(?string $value): int
    {
        $order = array_flip(self::all());

        return $order[$value] ?? -1;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::INFO => 'Information',
            self::MINOR => 'Minor',
            self::MAJOR => 'Major',
            self::CRITICAL => 'Critical',
        ];
    }
}
