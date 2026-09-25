<?php
/**
 * TWIZA Solidarity — optional link to a legacy record.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  INFORMATIONAL ONLY. There is deliberately NO database foreign key to  │
 * │  cooperativemaker's tables (ADR-025).                                   │
 * │                                                                        │
 * │  cooperativemaker's uninstall executes DROP TABLE on all three of its   │
 * │  tables. A real FK would either block that uninstall or cascade into    │
 * │  TWIZA's own data. Neither is acceptable, so the link is a loose pair   │
 * │  (source, id) that is allowed to dangle.                                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Invariant: an external_id without an external_source is meaningless and is
 * rejected. The reverse — a source with no id — is allowed, and means "this
 * cooperative came from that system but we have not matched the record yet".
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Domain\Cooperative;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class ExternalLink
{
    /** The legacy module every real cooperative on record came from. */
    public const SOURCE_COOPERATIVEMAKER = 'cooperativemaker';

    /** A record typed in directly, with no legacy origin. */
    public const SOURCE_MANUAL = 'manual';

    /**
     * The demo seeder.
     *
     * NOT a courtesy to stop a diagnostic complaining — it is the
     * answer the diagnostic was asking for. `external_source_unknown`
     * means « something wrote rows and did not say who », and the demo
     * seeder is a known writer with a stable name. Left out of this
     * list, the warning would be true and useless: three rows whose
     * origin is perfectly well known, reported forever.
     *
     * The value is `DemoSeedGuard::TOKEN`, repeated here rather than
     * imported: this class is domain and must not reach up into the
     * seeder. Topic 951 asserts the two stay equal.
     */
    public const SOURCE_DEMO = 'TWIZA-DEMO-2026';

    /** @return string[] */
    public static function knownSources(): array
    {
        return [self::SOURCE_COOPERATIVEMAKER, self::SOURCE_MANUAL, self::SOURCE_DEMO];
    }

    public static function isKnownSource(?string $source): bool
    {
        return $source !== null && in_array($source, self::knownSources(), true);
    }

    /**
     * The core invariant: an id requires a source.
     *
     * @param string|null $source
     * @param int|null    $externalId
     */
    public static function isValidPair(?string $source, $externalId): bool
    {
        $hasSource = $source !== null && trim($source) !== '';
        $hasId = $externalId !== null && $externalId !== '' && (int) $externalId > 0;

        if ($hasId && !$hasSource) {
            return false;
        }

        return true;
    }

    /**
     * Normalise a submitted pair into storable values.
     *
     * An empty source blanks the id too, so a half-cleared form cannot leave an
     * orphan id behind.
     *
     * @return array{source: string|null, id: int|null}
     */
    public static function normalise(?string $source, $externalId): array
    {
        $source = $source === null ? '' : trim($source);
        $id = ($externalId === null || $externalId === '') ? 0 : (int) $externalId;

        if ($source === '') {
            return ['source' => null, 'id' => null];
        }

        return [
            'source' => $source,
            'id' => $id > 0 ? $id : null,
        ];
    }

    /**
     * Is this link one we should try to resolve against a live legacy table?
     * Only the cooperativemaker source is resolvable; 'manual' never is.
     */
    public static function isResolvable(?string $source, $externalId): bool
    {
        return $source === self::SOURCE_COOPERATIVEMAKER
            && $externalId !== null
            && (int) $externalId > 0;
    }
}
