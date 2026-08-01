<?php
/**
 * TWIZA Solidarity — how long a reservation may hold stock.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A TTL IS A PROMISE TO EVERYBODY ELSE.                                  │
 * │                                                                         │
 * │  While one customer holds stock, nobody else can buy it. Too short and  │
 * │  a slow checkout loses its goods mid-payment; too long and one          │
 * │  abandoned basket sterilises the last jar for an hour (ADR-123).        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Hard-coded on purpose. A configuration key per channel would be four more
 * things to get wrong before anybody has run this in anger; the numbers are
 * named, versioned and easy to change once real traffic says what they should
 * be.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Reservation;

use Twiza\Solidarity\Domain\Cart\SalesChannel;

final class ReservationTtlPolicy
{
    public const VERSION = 'RESERVATION_TTL_POLICY_V1';

    /** The web: a form, a phone number, an address. Ten minutes is generous. */
    public const ONLINE_WEB_SECONDS = 600;

    /** A kiosk: the customer is standing there, but may be interrupted. */
    public const KIOSK_SECONDS = 900;

    /** Assisted: a member of staff is typing, which is slower. */
    public const ASSISTED_KIOSK_SECONDS = 1200;

    /** Anything unlisted gets the shortest, not the longest. */
    public const DEFAULT_SECONDS = self::ONLINE_WEB_SECONDS;

    public static function secondsFor(string $salesChannel): int
    {
        switch ($salesChannel) {
            case SalesChannel::KIOSK:
                return self::KIOSK_SECONDS;

            case SalesChannel::ASSISTED_KIOSK:
                return self::ASSISTED_KIOSK_SECONDS;

            case SalesChannel::ONLINE_WEB:
                return self::ONLINE_WEB_SECONDS;

            default:
                /* An unknown channel gets the SHORTEST lifetime. Defaulting to
                   the longest would let a mistake hold stock for twenty
                   minutes rather than ten. */
                return self::DEFAULT_SECONDS;
        }
    }

    /**
     * When a reservation created at this instant stops holding stock.
     *
     * The instant is passed IN. One request, one clock reading (ADR-100).
     */
    public static function expiryFor(string $createdAt, string $salesChannel): string
    {
        $base = strtotime($createdAt);

        if ($base === false) {
            throw new \InvalidArgumentException('ReservationTtlPolicy needs a parseable instant.');
        }

        return date('Y-m-d H:i:s', $base + self::secondsFor($salesChannel));
    }

    /**
     * Has this reservation's moment passed?
     *
     * A MISSING expiry counts as expired. A reservation with no lifetime is a
     * defect, and the safe reading of a defect is "this holds nothing" — the
     * alternative is stock held for ever by a row nobody can explain
     * (ADR-123).
     */
    public static function hasExpired(?string $expiresAt, string $now): bool
    {
        if ($expiresAt === null || trim($expiresAt) === '' || strpos($expiresAt, '0000-00-00') === 0) {
            return true;
        }

        $limit = strtotime($expiresAt);
        $instant = strtotime($now);

        if ($limit === false || $instant === false) {
            return true;
        }

        return $instant > $limit;
    }

    /** @return array<string, string> */
    public static function describe(): array
    {
        return [
            'version' => self::VERSION,
            SalesChannel::ONLINE_WEB => self::ONLINE_WEB_SECONDS . 's',
            SalesChannel::KIOSK => self::KIOSK_SECONDS . 's',
            SalesChannel::ASSISTED_KIOSK => self::ASSISTED_KIOSK_SECONDS . 's',
            'missing_expiry' => 'treated as expired, never as eternal',
            'cron_required' => 'no — every query treats a past-due holding reservation as expired',
        ];
    }
}
