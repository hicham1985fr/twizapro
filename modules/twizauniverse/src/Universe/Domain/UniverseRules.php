<?php
/**
 * TWIZA Universe — what a univers must be before it is saved (ADR-331 step 2c).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  The screen asks; these answer. Pure: no database, no PrestaShop.      │
 * │                                                                        │
 * │  · a CODE is the univers' own name in the code — the data scripts and  │
 * │    the redirects find it by it — lower case, digits, single dashes;   │
 * │  · an ADDRESS (link_rewrite) is what follows /univers/: the same       │
 * │    shape, underscores allowed, what the route admits;                 │
 * │  · each field has the length its column has, so nothing is cut short  │
 * │    in silence;                                                        │
 * │  · « Maroc », the root, holds the whole country and stays open: its   │
 * │    scope is not the screen's to change, and it cannot be deleted.     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Universe\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class UniverseRules
{
    /** The column widths of ts_universe_lang. */
    public const MAX = ['name' => 128, 'link_rewrite' => 128, 'tagline' => 255, 'meta_title' => 255, 'meta_description' => 512];

    public const MAX_CODE = 48;

    /** The story: plenty for a page, not a book. */
    public const MAX_STORY = 12000;

    public static function isValidCode(string $code): bool
    {
        return strlen($code) >= 2 && strlen($code) <= self::MAX_CODE
            && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $code) === 1;
    }

    /** What the route `univers/{rewrite}` accepts, and no more. */
    public static function isValidRewrite(string $rewrite): bool
    {
        return strlen($rewrite) >= 2 && strlen($rewrite) <= self::MAX['link_rewrite']
            && preg_match('/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/', $rewrite) === 1;
    }

    /**
     * The fields too long for their column.
     *
     * @param array<string, string> $fields
     *
     * @return string[] the names of the fields over their limit
     */
    public static function tooLong(array $fields): array
    {
        $out = [];

        foreach (self::MAX as $field => $max) {
            if (isset($fields[$field]) && mb_strlen($fields[$field]) > $max) {
                $out[] = $field;
            }
        }

        if (isset($fields['story']) && mb_strlen($fields['story']) > self::MAX_STORY) {
            $out[] = 'story';
        }

        return $out;
    }

    /**
     * The scope a save may write: the root keeps the country, whatever was
     * posted; any other univers keeps the places that are real levels.
     *
     * @param array<int, array{level: string, id_place: int}> $places
     *
     * @return array<int, array{level: string, id_place: int}>
     */
    public static function scopeToSave(bool $isRoot, array $places): array
    {
        if ($isRoot) {
            return [['level' => Scope::COUNTRY, 'id_place' => 0]];
        }

        $out = [];

        foreach ($places as $p) {
            $level = (string) $p['level'];
            $id = $level === Scope::COUNTRY ? 0 : (int) $p['id_place'];

            if (Scope::isLevel($level) && ($level === Scope::COUNTRY || $id > 0)) {
                $out[Scope::key($level, $id)] = ['level' => $level, 'id_place' => $id];
            }
        }

        return array_values($out);
    }

    /** The root is never switched off: « Maroc » is the Marketplace. */
    public static function mayDeactivate(bool $isRoot): bool
    {
        return !$isRoot;
    }

    /**
     * A univers may be deleted when it is not the root and no old address
     * still sends visitors to it.
     *
     * @param array<string, int> $redirects old category id => univers id
     */
    public static function mayDelete(int $id, bool $isRoot, array $redirects): bool
    {
        return !$isRoot && !in_array($id, array_map('intval', $redirects), true);
    }
}
