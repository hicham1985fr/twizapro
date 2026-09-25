<?php
/**
 * TWIZA Solidarity — whether a customer sees this badge, and if not, why not.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE PLACE DECIDES, AND IT IS THIS ONE.                                │
 * │                                                                        │
 * │  The tempting shape is a WHERE clause: let MySQL filter out the claims │
 * │  that have no live attestation and be done. It reads well and it is a  │
 * │  trap — the product page, the product list, the cooperative page, the  │
 * │  category page and the cooperative's own read-only view would each     │
 * │  carry their own copy of the rule, and the day an expiry is added      │
 * │  four of them would still be publishing an expired certificate.        │
 * │                                                                        │
 * │  So the queries NARROW and this DECIDES. No SQL in this module names   │
 * │  a semantics value; a test asserts that.                               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * AND IT ANSWERS WITH A STATE, NOT A BOOLEAN. « Not published » is four
 * different situations, and the employee who assigned the badge and cannot
 * find it on the page needs to know which one: nobody has verified it yet,
 * somebody withdrew it, the certificate ran out, or the badge itself is
 * switched off. A boolean makes that screen impossible to write honestly.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Badge;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class BadgePublication
{
    /** The customer sees it. */
    public const PUBLISHED = 'published';

    /** A claim nobody has attested yet. Assigned, invisible, and correct. */
    public const AWAITING_ATTESTATION = 'awaiting_attestation';

    /** Somebody stood behind it and then took that back. */
    public const WITHDRAWN = 'withdrawn';

    /** The attestation carried an end date and the date has passed. */
    public const EXPIRED = 'expired';

    /** The badge is switched off in the catalogue, so none of its
        assignments show, whatever their attestations say. */
    public const BADGE_INACTIVE = 'badge_inactive';

    /**
     * @param array<string, mixed>|null $attestation the newest attestation row
     *                                               for this assignment, or null
     */
    public static function status(
        bool $badgeActive,
        string $semantics,
        ?array $attestation,
        string $now
    ): string {
        /* The catalogue switch comes first and beats everything. Switching a
           badge off is how somebody stops it appearing everywhere at once,
           and it would be a poor emergency brake if a live attestation could
           override it. */
        if (!$badgeActive) {
            return self::BADGE_INACTIVE;
        }

        if (!BadgeSemantics::requiresAttestation($semantics)) {
            return self::PUBLISHED;
        }

        if ($attestation === null || $attestation === []) {
            return self::AWAITING_ATTESTATION;
        }

        $withdrawn = (string) ($attestation['withdrawn_at'] ?? '');

        if ($withdrawn !== '' && $withdrawn !== '0000-00-00 00:00:00') {
            return self::WITHDRAWN;
        }

        $expires = (string) ($attestation['expires_at'] ?? '');

        /* Compared as strings, which `Y-m-d H:i:s` allows and which keeps
           this class free of a timezone it has no way to know. The caller
           passes the same clock it passes everywhere else. */
        if ($expires !== '' && $expires !== '0000-00-00 00:00:00' && $expires <= $now) {
            return self::EXPIRED;
        }

        return self::PUBLISHED;
    }

    /**
     * @param array<string, mixed>|null $attestation
     */
    public static function isPublished(
        bool $badgeActive,
        string $semantics,
        ?array $attestation,
        string $now
    ): bool {
        return self::status($badgeActive, $semantics, $attestation, $now) === self::PUBLISHED;
    }

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::PUBLISHED,
            self::AWAITING_ATTESTATION,
            self::WITHDRAWN,
            self::EXPIRED,
            self::BADGE_INACTIVE,
        ];
    }

    /** @return array<string, string> English labels; the catalogues translate. */
    public static function labels(): array
    {
        return [
            self::PUBLISHED => 'Visible to customers',
            self::AWAITING_ATTESTATION => 'Waiting for verification',
            self::WITHDRAWN => 'Verification withdrawn',
            self::EXPIRED => 'Verification expired',
            self::BADGE_INACTIVE => 'Badge switched off',
        ];
    }
}
