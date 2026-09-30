<?php
/**
 * TWIZA Solidarity — who a visitor may be shown.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A DEMONSTRATION PARTNER IS NEVER PUBLIC, WHETHER OR NOT IT IS ACTIVE. │
 * │                                                                        │
 * │  Until 2026-09-30 the demo suppliers were hidden with `active = 0`     │
 * │  (wave A7, test 972). That also shut their space, because the space    │
 * │  opens only for an active partner — so four of the seven roles could   │
 * │  not be tried at all. The owner chose to open them AND keep them off   │
 * │  the storefront: `active` now means « may work », and this marker      │
 * │  alone decides « may be seen ». Every storefront read of a partner     │
 * │  carries it (test 991).                                                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The marker is the demo seeder's `external_source`, set only by the seeder
 * and refused on any row it did not create (DemoSeedGuard::TOKEN).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Cooperative;

final class PublicVisibility
{
    /** The same string as DemoSeedGuard::TOKEN; the Domain does not read the seeder. */
    public const DEMO_MARKER = 'TWIZA-DEMO-2026';

    /**
     * The SQL condition, ` AND …`, that keeps demonstration partners out of a
     * storefront read. `$alias` is the table alias of `ts_cooperative`.
     */
    public static function notDemoSql(string $alias): string
    {
        $alias = preg_replace('/[^a-z0-9_]/i', '', $alias);

        return ' AND IFNULL(' . $alias . '.`external_source`, \'\') <> \'' . self::DEMO_MARKER . '\'';
    }
}
