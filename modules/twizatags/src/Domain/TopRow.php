<?php
/**
 * TWIZA Tags — the row of collections under the header (owner, 2026-10-14,
 * ADR-341): « Tapis & Textile · Beauté & Soin · Produits du terroir … », as
 * Etsy's row of links under its header.
 *
 * Which collections, and in what order, is chosen in the back office. This
 * class only turns that choice into a clean list of category ids: ticked,
 * known, each once, in the order asked for, at most MAX. No database here.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Tags\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class TopRow
{
    /** One line of links: more than this is a menu, not a row. */
    public const MAX = 12;

    /**
     * The choice posted by the screen.
     *
     * @param array<mixed, mixed> $ticked    id => anything truthy, for each ticked collection
     * @param array<mixed, mixed> $positions id => the order typed beside it
     * @param int[]               $known     the collections that exist
     *
     * @return int[] ids, in order
     */
    public static function fromForm(array $ticked, array $positions, array $known): array
    {
        $known = array_flip(array_map('intval', $known));
        $rows = [];
        $i = 0;

        foreach ($ticked as $id => $on) {
            $id = (int) $id;

            if ($id < 1 || !$on || !isset($known[$id])) {
                continue;
            }

            /* no number (or not a positive one): after the numbered ones */
            $at = (int) ($positions[$id] ?? 0);
            $rows[$id] = [$at > 0 ? $at : PHP_INT_MAX, $i++];
        }

        /* by the order typed, then as listed on the screen */
        uasort($rows, static function (array $a, array $b): int {
            return $a[0] <=> $b[0] ?: $a[1] <=> $b[1];
        });

        return array_slice(array_keys($rows), 0, self::MAX);
    }

    /**
     * The stored value, back to ids: anything unreadable is an empty row.
     *
     * @return int[]
     */
    public static function decode(string $stored): array
    {
        $ids = json_decode($stored, true);

        if (!is_array($ids)) {
            return [];
        }

        $out = [];

        foreach ($ids as $id) {
            $id = (int) $id;

            if ($id > 0 && !in_array($id, $out, true)) {
                $out[] = $id;
            }
        }

        return array_slice($out, 0, self::MAX);
    }

    /** @param int[] $ids */
    public static function encode(array $ids): string
    {
        return (string) json_encode(self::decode((string) json_encode(array_values($ids))));
    }
}
