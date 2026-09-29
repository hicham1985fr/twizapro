<?php
/**
 * TWIZA Solidarity — whose turn it is in a conversation (ADR-300).
 *
 * The status says WHO IS EXPECTED TO ANSWER, not whether anybody has read
 * anything. That is the one question both sides ask of a list — « is this
 * waiting on me » — and it needs no per-person read receipts to answer.
 *
 *   awaiting_twiza    the partner spoke last, or TWIZA reopened it
 *   awaiting_partner  TWIZA spoke last
 *   closed            TWIZA closed it; a partner starts a new one
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Messaging;

final class ThreadStatus
{
    public const AWAITING_TWIZA = 'awaiting_twiza';
    public const AWAITING_PARTNER = 'awaiting_partner';
    public const CLOSED = 'closed';

    public const SIDE_PARTNER = 'partner';
    public const SIDE_TWIZA = 'twiza';

    /** @return string[] */
    public static function all(): array
    {
        return [self::AWAITING_TWIZA, self::AWAITING_PARTNER, self::CLOSED];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /** Whoever did not speak last is the one expected to answer. */
    public static function afterMessageFrom(string $side): string
    {
        return $side === self::SIDE_TWIZA ? self::AWAITING_PARTNER : self::AWAITING_TWIZA;
    }

    /** A closed conversation takes no reply: a new problem is a new thread. */
    public static function acceptsReply(?string $status): bool
    {
        return $status === self::AWAITING_TWIZA || $status === self::AWAITING_PARTNER;
    }

    /**
     * Labels as the PARTNER reads them — from its side of the table.
     *
     * @return array<string, string>
     */
    public static function partnerLabels(): array
    {
        return [
            self::AWAITING_TWIZA => 'Waiting for TWIZA',
            self::AWAITING_PARTNER => 'Waiting for your reply',
            self::CLOSED => 'Closed',
        ];
    }

    /**
     * Labels as TWIZA reads them.
     *
     * @return array<string, string>
     */
    public static function adminLabels(): array
    {
        return [
            self::AWAITING_TWIZA => 'To answer',
            self::AWAITING_PARTNER => 'Waiting for the partner',
            self::CLOSED => 'Closed',
        ];
    }
}
