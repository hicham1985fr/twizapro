<?php
/**
 * TWIZA Solidarity — the closed list of shapes a badge may wear.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A FREE TEXT FIELD CANNOT SAFELY BECOME AN ICON.                       │
 * │                                                                        │
 * │  `display_icon` was a VARCHAR(32) that nothing drew, for exactly one   │
 * │  reason: whatever an employee types either prints as its own text or   │
 * │  has to be turned into markup, and turning stored text into markup is  │
 * │  how a catalogue field becomes an injection point. So the column       │
 * │  holds a KEY from this list and nothing else, and the list is short    │
 * │  enough for one person to have looked at every shape in it.            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * AN ICON MUST NEVER CARRY MEANING THE NAME DOES NOT.
 *
 * The same rule the tone lives under, and for a sharper reason: a check mark
 * beside a badge nobody verified asserts a verification in a glyph, where it
 * is harder to notice and impossible to translate away. So a shape renders
 * only when the badge is published — `cssModifierWhen()` — and every badge
 * prints its NAME regardless, which is what a screen reader announces and
 * what survives the stylesheet failing to load.
 *
 * AND THE SHAPE IS A CLASS, NOT MARKUP.
 *
 * The theme draws it, as a CSS mask taking the pill's own text colour, the
 * same way `BadgeTone` hands over a palette key rather than a hex. A module
 * that emitted SVG paths would own the drawing, and the theme could not
 * change it without a module release.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Badge;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class BadgeIcon
{
    /** The default, and what every existing row already holds. */
    public const NONE = '';

    /** An open hand. Making, by hand. */
    public const HAND = 'hand';

    /** A check. Reserved for a claim TWIZA has verified. */
    public const CHECK = 'check';

    /** A leaf. Seasonal, grown, gathered. */
    public const LEAF = 'leaf';

    /** A clock. Made to order, or time-bound. */
    public const CLOCK = 'clock';

    /** Two figures. A collective. */
    public const GROUP = 'group';

    /** A package. A limited run. */
    public const BOX = 'box';

    /**
     * Every shape, the empty one first.
     *
     * @return string[]
     */
    public static function all(): array
    {
        return [
            self::NONE, self::HAND, self::CHECK,
            self::LEAF, self::CLOCK, self::GROUP, self::BOX,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /** @return array<string, string> English labels; the catalogues translate. */
    public static function labels(): array
    {
        return [
            self::NONE => 'No icon',
            self::HAND => 'Hand',
            /* « Check mark » and not « Check »: the shorter word is already
               a source string here and translates to « الفحص » — the
               inspection, not a tick. XLIFF keys on the source, so both
               would have shared it. The same collision the VERIFIED tone
               met, found the same way: by reading the rendered screen. */
            self::CHECK => 'Check mark',
            self::LEAF => 'Leaf',
            self::CLOCK => 'Clock',
            self::GROUP => 'People',
            self::BOX => 'Package',
        ];
    }

    /**
     * The class the theme draws, or '' when there is nothing to draw.
     *
     * An unknown key falls back to nothing rather than emitting itself into
     * markup as a class the stylesheet has never heard of.
     */
    public static function cssModifier(string $icon): string
    {
        if (!self::isValid($icon) || $icon === self::NONE) {
            return '';
        }

        return 'tw-badge__icon--' . $icon;
    }

    /**
     * The same, given whether anybody has published the badge.
     *
     * A shape asserts in a glyph what the words have not earned yet. It
     * waits, exactly as the colour does.
     */
    public static function cssModifierWhen(string $icon, bool $published): string
    {
        return $published ? self::cssModifier($icon) : '';
    }
}
