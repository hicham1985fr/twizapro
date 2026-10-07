<?php
/**
 * TWIZA Super Tags — does the shop's theme already draw what this module
 * shows? (owner, 2026-10-07: « اجعل الموديل يحمل تنسيقه بنفسه على twiza.ma »)
 *
 * twiza.pro's theme was taught the module: its header.tpl draws the bar,
 * its tw-entry-blocks.tpl the Marketplace row, its CSS styles the bar, the
 * chips and the filter, its JavaScript opens and closes the facets. A copy
 * of the theme from before that (twiza.ma) has none of it. On such a theme
 * the module brings its own: the same rules, copied (views/css/standalone),
 * the facets' toggle (views/js/standalone), and the bar and the row through
 * PrestaShop's own hooks. Never both: a theme that draws the bar draws the
 * rest, and the module then adds nothing.
 *
 * The test reads the theme's header.tpl once per request. Read-only.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\SuperTags\Infrastructure;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class ThemeSupport
{
    /** What a theme that draws the module's bar has in its header.tpl. */
    public const MARK = 'module:twizasupertags/views/templates/hook/header_bar.tpl';

    /** @var array<string, bool> theme directory => aware */
    private static $known = [];

    /** True when the current theme draws the bar — and with it the row, the styles and the toggle. */
    public static function aware(?string $themeDir = null): bool
    {
        $dir = $themeDir ?? (defined('_PS_THEME_DIR_') ? _PS_THEME_DIR_ : '');

        if ($dir === '') {
            return false;
        }

        if (!isset(self::$known[$dir])) {
            $header = (string) @file_get_contents(rtrim($dir, '/') . '/templates/_partials/header.tpl');
            self::$known[$dir] = self::declares($header);
        }

        return self::$known[$dir];
    }

    /** PURE — the test itself, on a header.tpl's text. */
    public static function declares(string $headerTpl): bool
    {
        return strpos($headerTpl, self::MARK) !== false;
    }
}
