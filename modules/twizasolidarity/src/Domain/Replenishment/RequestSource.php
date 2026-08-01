<?php
/**
 * TWIZA Solidarity — where a request came from.
 *
 * `availability_alert` is DECLARED AND NEVER WRITTEN by P11. It is named so a
 * later phase that watches availability inherits the vocabulary rather than
 * inventing a colliding string — and a source the code cannot produce is
 * safer than one it produces by accident.
 *
 * Whatever the source, the approval is human. A source is an explanation of
 * how a draft appeared, never a permission to skip a person (ADR-144).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Replenishment;

final class RequestSource
{
    /** Somebody typed it. */
    public const MANUAL = 'manual';

    /** A policy calculated a need and an operator turned it into a draft. */
    public const POLICY_SUGGESTION = 'policy_suggestion';

    /** Reserved for a later phase. Never written by P11. */
    public const AVAILABILITY_ALERT = 'availability_alert';

    /** @return string[] */
    public static function all(): array
    {
        return [self::MANUAL, self::POLICY_SUGGESTION, self::AVAILABILITY_ALERT];
    }

    /** @return string[] the sources P11 may actually write */
    public static function writableInP11(): array
    {
        return [self::MANUAL, self::POLICY_SUGGESTION];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function isWritable(?string $value): bool
    {
        return $value !== null && in_array($value, self::writableInP11(), true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::MANUAL => 'Entered by hand',
            self::POLICY_SUGGESTION => 'From a policy suggestion',
            self::AVAILABILITY_ALERT => 'From an availability alert',
        ];
    }
}
