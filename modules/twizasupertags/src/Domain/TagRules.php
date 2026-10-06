<?php
/**
 * TWIZA Super Tags — what a category may carry (owner, 2026-10-06).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A CATEGORY CHOOSES ITS TAGS AMONG ITS PARENT'S.                        │
 * │  A child inherits the parent's LIST, never its tags: a child of a      │
 * │  category carrying three tags may carry any of those three, and       │
 * │  carries none until somebody chooses. The rule applies at every level. │
 * │  A top category — directly under a CONTAINER: the shop's home, or a    │
 * │  category the owner made one (« Art du Maroc », which only groups the │
 * │  trades) — chooses among all. A container carries no tag itself.       │
 * │                                                                        │
 * │  So a tag taken off a parent leaves every descendant that carried it,  │
 * │  and a category moved under a parent that lacks one of its tags loses  │
 * │  it, with its whole subtree. prune() says which (category, tag) pairs  │
 * │  the tree no longer allows, top-down, in one pass.                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * PURE. No database.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\SuperTags\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class TagRules
{
    /**
     * The tags a category may choose among.
     *
     * @param int[] $parentTags what its parent carries
     * @param int[] $allTags    every tag
     *
     * @return int[]
     */
    public static function allowed(bool $isTop, array $parentTags, array $allTags): array
    {
        $out = array_values(array_unique(array_map('intval', $isTop ? $allTags : $parentTags)));
        sort($out);

        return $out;
    }

    /**
     * Every (category, tag) pair the tree does not allow, walking from the
     * top: a pair is allowed when the category is a top one, or when its
     * parent carries the tag AND that parent's own pair is allowed.
     *
     * @param array<int, int>   $parents     id_category => id_parent, for the whole tree
     * @param array<int, int[]> $assignments id_category => [id tag]
     * @param int[]             $containers  the home and the containers: their children are top, they carry nothing
     *
     * @return array<int, int[]> id_category => [id tag] to take away
     */
    public static function prune(array $parents, array $assignments, array $containers): array
    {
        $kept = [];
        $remove = [];
        $depth = static function (int $id) use ($parents): int {
            $d = 0;

            for ($p = $id; isset($parents[$p]) && $parents[$p] > 0 && $d < 100; $p = $parents[$p]) {
                ++$d;
            }

            return $d;
        };
        $ids = array_keys($assignments);
        usort($ids, static function (int $a, int $b) use ($depth): int {
            return [$depth($a), $a] <=> [$depth($b), $b];
        });

        foreach ($ids as $id) {
            $parent = $parents[$id] ?? 0;
            $isTop = in_array($parent, $containers, true);

            if (in_array($id, $containers, true)) {
                $remove[$id] = array_values(array_unique(array_map('intval', $assignments[$id])));

                continue;
            }

            foreach (array_unique(array_map('intval', $assignments[$id])) as $tag) {
                if ($isTop || in_array($tag, $kept[$parent] ?? [], true)) {
                    $kept[$id][] = $tag;
                } else {
                    $remove[$id][] = $tag;
                }
            }
        }

        ksort($remove);

        return $remove;
    }

    /**
     * Taking a tag off a category: it, and every category under it that
     * carries the tag.
     *
     * @param array<int, int>   $parents
     * @param array<int, int[]> $assignments
     *
     * @return int[] the categories that lose the tag
     */
    public static function cascade(int $idCategory, int $tag, array $parents, array $assignments): array
    {
        $out = in_array($tag, $assignments[$idCategory] ?? [], true) ? [$idCategory] : [];

        foreach ($assignments as $id => $tags) {
            if ($id !== $idCategory && in_array($tag, $tags, true) && self::isUnder($id, $idCategory, $parents)) {
                $out[] = $id;
            }
        }

        sort($out);

        return $out;
    }

    /** @param array<int, int> $parents */
    public static function isUnder(int $id, int $ancestor, array $parents): bool
    {
        for ($p = $parents[$id] ?? 0, $guard = 0; $p > 0 && $guard < 100; $p = $parents[$p] ?? 0, ++$guard) {
            if ($p === $ancestor) {
                return true;
            }
        }

        return false;
    }

    /** Why this may not be a tag's or a type's name — or '' when it may. */
    public static function refuseName(string $name): string
    {
        $name = trim($name);

        if ($name === '') {
            return 'Enter a name.';
        }

        if (mb_strlen($name) > 128) {
            return 'That name is too long (128 characters at most).';
        }

        if (preg_match('~[<>{}=]~u', $name) === 1) {
            return 'A name cannot contain < > { } or =.';
        }

        return '';
    }

    /** A type's code: lower case letters, digits and underscores. */
    public static function isValidCode(string $code): bool
    {
        return preg_match('~^[a-z][a-z0-9_]{1,31}$~', $code) === 1;
    }
}
