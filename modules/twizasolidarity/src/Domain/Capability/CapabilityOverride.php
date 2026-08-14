<?php
/**
 * TWIZA Solidarity — the three things a per-cooperative override can say.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ENABLE · DISABLE · DEFAULT — and DEFAULT is the ABSENCE of a row,     │
 * │  not a third stored value.                                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Storing `default` explicitly would mean a cooperative on marketplace terms
 * is indistinguishable from one somebody deliberately reset — and with ~20
 * capabilities it would put a row per capability per cooperative in the table
 * for no information at all. Sparse means: a row exists only where the answer
 * DIFFERS (ADR-230).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Capability;

final class CapabilityOverride
{
    /** Grant it, even though the marketplace default withholds it. */
    public const ENABLE = 'enable';

    /** Withhold it, even though the marketplace default grants it. */
    public const DISABLE = 'disable';

    /** Not stored. Returned when no row exists. */
    public const DEFAULT_STATE = 'default';

    /** @return string[] the two values that may be PERSISTED */
    public static function storable(): array
    {
        return [self::ENABLE, self::DISABLE];
    }

    public static function isStorable(?string $value): bool
    {
        return $value !== null && in_array($value, self::storable(), true);
    }

    /** @return string[] every value the API accepts, including the reset */
    public static function all(): array
    {
        return [self::ENABLE, self::DISABLE, self::DEFAULT_STATE];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * Resolve a marketplace default against an override.
     *
     * The order is deliberate and is the whole of the layer's arithmetic:
     * an unknown capability is refused before anything else is considered,
     * and a non-delegable one cannot be enabled however emphatic the row is.
     */
    public static function resolve(string $capability, ?string $override): bool
    {
        if (!MarketplaceCapability::isKnown($capability)) {
            /* FAILS CLOSED. A capability nobody declared cannot be granted by
               a row that names it. */
            return false;
        }

        $default = MarketplaceCapability::defaultFor($capability);

        if ($override === self::DISABLE) {
            return false;
        }

        if ($override === self::ENABLE) {
            /* THE BRACES. A stored ENABLE on a non-delegable capability is a
               row that should never have been written; it is refused at read
               time as well, so a bad row cannot become a bad grant. */
            return MarketplaceCapability::isDelegable($capability);
        }

        return $default;
    }

    /** A label for the Back Office, not for logic. */
    public static function labels(): array
    {
        return [
            self::ENABLE => 'Enabled for this cooperative',
            self::DISABLE => 'Disabled for this cooperative',
            self::DEFAULT_STATE => 'Marketplace default',
        ];
    }
}
