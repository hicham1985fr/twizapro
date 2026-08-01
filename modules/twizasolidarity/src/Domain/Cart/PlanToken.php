<?php
/**
 * TWIZA Solidarity — the secret that says which plan this order came from.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE PLAINTEXT IS RETURNED ONCE AND STORED NOWHERE.                     │
 * │                                                                         │
 * │  Only `hash(token)` is ever written to the database, exactly as a       │
 * │  password would be. A database dump, a slow-query log or a support      │
 * │  screenshot therefore reveals nothing that could be replayed. The one   │
 * │  copy of the plaintext lives in the customer's browser for the few      │
 * │  minutes between quote and submission (ADR-104).                        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The token carries NO business data. It is not an encoded product id, not a
 * signed JSON blob, not a timestamp — it is 32 random bytes and nothing else.
 * That matters: a token that encodes anything can be decoded, and a token that
 * can be decoded invites someone to edit it and re-present it. Here there is
 * nothing to edit; the plan lives on the server and the token only names it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Cart;

final class PlanToken
{
    /**
     * 32 bytes — 256 bits — rendered as 64 hex characters.
     *
     * The brief asks for at least 128. Doubling it costs 32 bytes of cookie
     * and removes any argument about birthday bounds on the hash column.
     */
    public const ENTROPY_BYTES = 32;

    /** The plaintext length that implies. */
    public const PLAINTEXT_LENGTH = 64;

    /** Same algorithm as the payload hash; one hex column width throughout. */
    public const ALGORITHM = 'sha256';

    /** How long a quote stays presentable, in seconds. */
    public const DEFAULT_LIFETIME_SECONDS = 1800;

    /** A kiosk stands in a public place; its quotes must not linger. */
    public const KIOSK_LIFETIME_SECONDS = 600;

    /**
     * A new token.
     *
     * `random_bytes` throws when it cannot produce cryptographically secure
     * output, and that exception is deliberately NOT caught. A weak token is
     * worse than no token: it would look like it worked.
     */
    public static function generate(): string
    {
        return bin2hex(random_bytes(self::ENTROPY_BYTES));
    }

    /** What gets stored. Never the token itself. */
    public static function hash(string $plaintext): string
    {
        return hash(self::ALGORITHM, $plaintext);
    }

    /**
     * Is this shaped like one of our tokens?
     *
     * Checked BEFORE hashing and querying, so that a malformed value is
     * reported as malformed rather than as "unknown" — the two mean very
     * different things when someone is reading the failure matrix.
     */
    public static function isWellFormed(?string $plaintext): bool
    {
        return is_string($plaintext)
            && strlen($plaintext) === self::PLAINTEXT_LENGTH
            && preg_match('/^[a-f0-9]{' . self::PLAINTEXT_LENGTH . '}$/', $plaintext) === 1;
    }

    public static function isWellFormedHash(?string $hash): bool
    {
        return is_string($hash) && preg_match('/^[a-f0-9]{64}$/', $hash) === 1;
    }

    /**
     * Timing-safe comparison of two hashes.
     *
     * Lookup is by indexed equality on the hash column, so this is belt and
     * braces — but the alternative is `===` on a secret-derived value, and
     * there is no reason to reach for the version that leaks.
     */
    public static function hashesMatch(string $a, string $b): bool
    {
        return hash_equals($a, $b);
    }

    /**
     * A short, non-reversible fingerprint, for showing a human.
     *
     * Twelve hex characters of the HASH — never of the plaintext. Enough to
     * match a row against a log line by eye, far too little to reverse, and
     * safe to put on a screen or in a support ticket (ADR-109).
     */
    public static function fingerprint(string $hash): string
    {
        return substr($hash, 0, 12);
    }

    /** How long a quote on this channel should live. */
    public static function lifetimeFor(string $salesChannel): int
    {
        return SalesChannel::requiresDevice($salesChannel)
            ? self::KIOSK_LIFETIME_SECONDS
            : self::DEFAULT_LIFETIME_SECONDS;
    }

    /**
     * When a quote created at this instant stops being presentable.
     *
     * The instant is passed IN, not read here — the whole request shares one
     * (ADR-100), and a token whose expiry came from a second clock reading
     * could outlive or predecease the plan it belongs to.
     */
    public static function expiryFor(string $createdAt, string $salesChannel): string
    {
        $base = strtotime($createdAt);

        if ($base === false) {
            throw new \InvalidArgumentException('PlanToken::expiryFor needs a parseable instant.');
        }

        return date('Y-m-d H:i:s', $base + self::lifetimeFor($salesChannel));
    }

    /** Has this expiry passed, as of the instant the caller chose? */
    public static function hasExpired(?string $expiresAt, string $now): bool
    {
        if ($expiresAt === null || trim($expiresAt) === '' || strpos($expiresAt, '0000-00-00') === 0) {
            /* No expiry recorded is treated as EXPIRED, not as eternal. A
               missing lifetime is a defect, and the safe reading of a defect
               is "do not honour this", never "honour it forever". */
            return true;
        }

        $limit = strtotime($expiresAt);
        $instant = strtotime($now);

        if ($limit === false || $instant === false) {
            return true;
        }

        return $instant > $limit;
    }
}
