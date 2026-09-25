<?php
/**
 * TWIZA Solidarity — how a badge looks, named rather than coloured.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A HEX IN THE DATABASE IS A COLOUR NOBODY CAN RE-THEME AND A CONTRAST │
 * │  NOBODY CAN AUDIT.                                                     │
 * │                                                                        │
 * │  The theme owns the palette, already has one, and already handles both │
 * │  directions — `.product__coop-badge` carries its own RTL rule. A tone  │
 * │  KEY lets the badge say « this is a caution » and lets the stylesheet  │
 * │  decide what caution looks like in light, in dark, and at the contrast │
 * │  ratio somebody checked.                                               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * AND COLOUR IS NEVER THE MESSAGE. Every badge renders its NAME; the tone is
 * emphasis on top of a sentence that already reads correctly in greyscale
 * and to a screen reader. A badge that means something only in green is a
 * badge that means nothing to the people most likely to need it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Badge;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class BadgeTone
{
    /** The default. Says « this is information » and nothing more. */
    public const NEUTRAL = 'neutral';

    /** A property of how the thing was made or is supplied. */
    public const CRAFT = 'craft';

    /**
     * The look a verified claim wears. Reserved for claims by convention.
     *
     * ITS LABEL IS « Trust », NOT « Verified », and the difference is not
     * cosmetic. « Verified » is already a source string in this catalogue —
     * `VerificationStatus` uses it for a COOPERATIVE, and XLIFF keys on the
     * source, so both would share one Arabic translation. That translation is
     * « مُتحقَّق منها », feminine, agreeing with تعاونية; a وسم is masculine and
     * would read wrong. Naming the tone for what it SIGNALS also keeps the
     * rule straight: a tone is emphasis, and never the claim itself.
     */
    public const VERIFIED = 'verified';

    /** Time-bound: a season, a limited run. */
    public const SEASONAL = 'seasonal';

    /** @return string[] */
    public static function all(): array
    {
        return [self::NEUTRAL, self::CRAFT, self::VERIFIED, self::SEASONAL];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::NEUTRAL => 'Neutral',
            self::CRAFT => 'Craft',
            self::VERIFIED => 'Trust',
            self::SEASONAL => 'Seasonal',
        ];
    }

    /** The CSS modifier the theme defines for a tone. */
    public static function cssModifier(string $tone): string
    {
        return 'tw-badge--' . (self::isValid($tone) ? $tone : self::NEUTRAL);
    }

    /**
     * The modifier a badge may wear GIVEN whether anybody has published it.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  A PILL DOES NOT WEAR ITS COLOUR UNTIL IT IS REAL.               │
     * │                                                                  │
     * │  Customers only ever see published badges, so on the storefront  │
     * │  the question never arises. The cooperative's own page shows the │
     * │  waiting ones too — and the first version showed « تعاونية       │
     * │  موثَّقة » in verified green beside the words « in waiting ». A    │
     * │  screenshot of that pill is indistinguishable from a granted     │
     * │  verification. The words were right and the colour was lying.    │
     * │                                                                  │
     * │  Neutral until published. The state beside it carries the        │
     * │  meaning, as it must, because colour never does.                 │
     * └──────────────────────────────────────────────────────────────────┘
     */
    public static function cssModifierWhen(string $tone, bool $published): string
    {
        return self::cssModifier($published ? $tone : self::NEUTRAL);
    }
}
