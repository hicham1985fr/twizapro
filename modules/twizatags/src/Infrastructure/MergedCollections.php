<?php
/**
 * TWIZA Tags — a category merged into a collection, and where its address goes.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ADR-328 §6: « TWIZA Gift » joined « Cadeaux & Coffrets ». The old     │
 * │  category is switched off, never deleted; its address — in a search   │
 * │  engine, a bookmark, a message already shared — is answered with a    │
 * │  301 to the collection it joined, in the visitor's language.          │
 * │                                                                        │
 * │  The map lives in one setting, written by the script that made the     │
 * │  merge and emptied by its rollback. Nothing else writes it.           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Tags\Infrastructure;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class MergedCollections
{
    /** JSON: { "old category id": target collection id }. */
    public const CFG = 'TS_TAGS_MERGED';

    /** @return array<int, int> */
    public static function map(): array
    {
        $map = json_decode((string) \Configuration::get(self::CFG), true);
        $out = [];

        foreach (is_array($map) ? $map : [] as $from => $to) {
            if ((int) $from > 0 && (int) $to > 0 && (int) $from !== (int) $to) {
                $out[(int) $from] = (int) $to;
            }
        }

        return $out;
    }

    /** Where an old category now lives, or 0. */
    public static function target(int $idCategory): int
    {
        return self::map()[$idCategory] ?? 0;
    }

    /** @param array<int, int> $map */
    public static function save(array $map): bool
    {
        return (bool) \Configuration::updateValue(self::CFG, json_encode($map));
    }
}
