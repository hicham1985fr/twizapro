<?php
/**
 * TWIZA Solidarity — the three screens a counter is worked from.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE PLACE, THREE SCREENS, AND EACH ONE HAD ITS OWN WORD FOR « WHICH   │
 * │  SHOWROOM ».                                                           │
 * │                                                                        │
 * │  Measured 2026-09-18: the counter read `pos_point`, the terminal read  │
 * │  `point`, the till read `till_point` — and `AdminTsPos` ALSO read      │
 * │  `pos_id_sales_point` for its writes. Four names for one idea, in      │
 * │  three files, and nothing anywhere said so.                            │
 * │                                                                        │
 * │  The consequence was not cosmetic: none of the three linked to any     │
 * │  other, so a cashier who chose a معرض on one screen chose it again on  │
 * │  the next, from a picker that had forgotten.                           │
 * │                                                                        │
 * │  The names are NOT unified here. Renaming a request parameter breaks   │
 * │  every bookmark and every form already posting to it, to fix something │
 * │  no user ever types. What is fixed is that the knowledge now lives in  │
 * │  ONE place instead of being rediscovered by whoever writes the next    │
 * │  link.                                                                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The labels are the TAB labels, character for character — `TabInstaller`
 * already names these three in Arabic, French and English, and a navigation
 * bar that called them anything else would be a fifth vocabulary.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Pos;

final class CounterScreen
{
    public const COUNTER = 'AdminTsPos';
    public const TERMINAL = 'AdminTsTerminal';
    public const TILL = 'AdminTsTill';

    /**
     * Each screen's OWN name for the chosen showroom, as it reads it today.
     *
     * @var array<string, string>
     */
    private const POINT_PARAMETER = [
        self::COUNTER => 'pos_point',
        self::TERMINAL => 'point',
        self::TILL => 'till_point',
    ];

    /**
     * The source strings `TabInstaller` translates for the same three tabs.
     *
     * @var array<string, string>
     */
    private const LABELS = [
        self::COUNTER => 'Counter',
        self::TERMINAL => 'Terminal',
        self::TILL => 'Till',
    ];

    /**
     * In the order a shift runs: open the drawer, sell, count it.
     *
     * @return array<int, string>
     */
    public static function all(): array
    {
        return [self::COUNTER, self::TERMINAL, self::TILL];
    }

    public static function isScreen(string $controller): bool
    {
        return isset(self::POINT_PARAMETER[$controller]);
    }

    /**
     * What to call the showroom when linking TO that screen.
     *
     * An empty string for anything else, because a caller building a link to
     * a controller this class does not know must add no parameter at all
     * rather than guess one the target will ignore.
     */
    public static function pointParameter(string $controller): string
    {
        return self::POINT_PARAMETER[$controller] ?? '';
    }

    /**
     * The untranslated source string; the caller translates.
     *
     * The class name is the fallback so an unknown screen is visible rather
     * than blank — the same rule the tables follow.
     */
    public static function label(string $controller): string
    {
        return self::LABELS[$controller] ?? $controller;
    }
}
