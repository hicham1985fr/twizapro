<?php
/**
 * TWIZA Solidarity — WHERE a main tag can be shown.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A وسم (main tag) is a door into the catalogue — « هدايا », « فنّ      │
 * │  المائدة ». The owner, 2026-09-27: it may stand on the home page, in a │
 * │  rayon (تصنيف), in a commercial family (مجال) or in a univers (عالم),  │
 * │  and there it opens the tag's products WITHIN that place.              │
 * │                                                                        │
 * │  The kind of a place is never stored. It is READ from the tree: a     │
 * │  child of the tag branch is a family, a child of « Nos Univers » is a  │
 * │  univers, anything else is a rayon, and 0 is the home page. A stored   │
 * │  kind could disagree with the tree the day somebody moves a category;  │
 * │  a derived one cannot.                                                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Tag;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class TagContext
{
    public const HOME = 'home';
    public const RAYON = 'rayon';
    public const FAMILY = 'family';
    public const UNIVERSE = 'universe';

    /** @return string[] */
    public static function all(): array
    {
        return [self::HOME, self::RAYON, self::FAMILY, self::UNIVERSE];
    }

    /**
     * The kind of place a category is, from its parent alone.
     *
     * @param int $idContext 0 for the home page
     * @param int $idParent  the context category's parent
     * @param int $tagRoot   the branch the tags live in (« Familles commerciales »)
     * @param int $universeRoot « Nos Univers »
     */
    public static function kindOf(int $idContext, int $idParent, int $tagRoot, int $universeRoot): string
    {
        if ($idContext === 0) {
            return self::HOME;
        }

        if ($tagRoot > 0 && $idParent === $tagRoot) {
            return self::FAMILY;
        }

        if ($universeRoot > 0 && $idParent === $universeRoot) {
            return self::UNIVERSE;
        }

        return self::RAYON;
    }

    /**
     * Why this placement cannot exist — or '' when it can.
     *
     * A tag placed on ITSELF would be a door into the room you are standing
     * in. The branch roots are containers with no products of their own.
     */
    public static function refusal(int $idTag, int $idContext, int $tagRoot, int $universeRoot): string
    {
        if ($idTag < 1) {
            return 'Choose a tag.';
        }

        if ($idContext < 0) {
            return 'Choose where the tag is shown.';
        }

        if ($idContext === $idTag) {
            return 'A tag cannot be shown inside itself.';
        }

        if ($idContext > 0 && ($idContext === $tagRoot || $idContext === $universeRoot)) {
            return 'That category only groups others; place the tag in one of them.';
        }

        return '';
    }

    /** @return array<string, string> English labels; the catalogues translate. */
    public static function labels(): array
    {
        return [
            self::HOME => 'Home page',
            self::RAYON => 'Rayon',
            self::FAMILY => 'Commercial family',
            self::UNIVERSE => 'Univers',
        ];
    }
}
