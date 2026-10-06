<?php
/**
 * TWIZA Keywords — where a word comes from (CPS §7.1 « chaque tag doit
 * connaître sa source »).
 *
 * Three kinds this module reads itself, from PrestaShop's own tables:
 *   · category       — a category hands its words to the products of its
 *                      subtree (Art du Textile → Tapis → the rug), so a
 *                      parent's words reach every level under it (R4);
 *   · feature_value  — Type « Hanbel », Origine « Boujaad »;
 *   · name_term      — a term found in the product's name (« argan »).
 * Any other kind is ANSWERED by the module that owns it, through
 * KeywordSources (a univers is twizauniverse's).
 *
 * PURE.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Keywords\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class SourceType
{
    public const CATEGORY = 'category';
    public const FEATURE_VALUE = 'feature_value';
    public const NAME_TERM = 'name_term';

    /** The order a product page lists them in: from the widest to the product's own. */
    public const BUILT_IN = [self::CATEGORY, self::FEATURE_VALUE, self::NAME_TERM];

    /** A category's words reach its subtree, or only the products linked to it directly. */
    public const SCOPE_SUBTREE = 'subtree';
    public const SCOPE_DIRECT = 'direct';

    public static function isBuiltIn(string $type): bool
    {
        return in_array($type, self::BUILT_IN, true);
    }

    /** A type another module may answer for: lower case, short, never a built-in one. */
    public static function isValidProvided(string $type): bool
    {
        return !self::isBuiltIn($type) && preg_match('~^[a-z][a-z_]{1,30}$~', $type) === 1;
    }

    public static function key(string $type, int $id): string
    {
        return $type . ':' . $id;
    }

    /** @return array{0: string, 1: int} */
    public static function split(string $key): array
    {
        $at = strrpos($key, ':');

        return [substr($key, 0, $at === false ? 0 : $at), (int) substr($key, $at === false ? 0 : $at + 1)];
    }
}
