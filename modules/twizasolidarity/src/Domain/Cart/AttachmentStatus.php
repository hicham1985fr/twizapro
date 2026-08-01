<?php
/**
 * TWIZA Solidarity — did the order and the context ever find each other?
 *
 * Deliberately separate from `AttachmentFailure`: the status says WHETHER,
 * the failure code says WHY. Folding "why" into "whether" is how a status
 * column grows to thirty values and stops being filterable.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Cart;

final class AttachmentStatus
{
    /** The order and its context are bound. */
    public const ATTACHED = 'attached';

    /** A plan was presented and refused. The order stands regardless. */
    public const REFUSED = 'refused';

    /** Attachment was attempted and could not be completed. */
    public const FAILED = 'failed';

    /** @return string[] */
    public static function all(): array
    {
        return [self::ATTACHED, self::REFUSED, self::FAILED];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::ATTACHED => 'Attached',
            self::REFUSED => 'Refused',
            self::FAILED => 'Failed',
        ];
    }
}
