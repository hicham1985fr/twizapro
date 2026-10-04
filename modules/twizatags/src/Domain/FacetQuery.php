<?php
/**
 * TWIZA Tags — the `q=` of ps_facetedsearch, written and read (ADR-328 §6).
 *
 * The round chips on a collection page open the SAME page filtered by a Type,
 * as a click on that filter would: `?q=Type-Bracelet`, `?q=النوع-سوار`. The
 * grammar is ps_facetedsearch's URLSerializer — groups split by `/`, a group's
 * name then its values split by `-`, either separator escaped by a backslash
 * inside a name — copied here so the chips do not depend on that module's
 * classes being loaded. Pure.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Tags\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class FacetQuery
{
    /** @param array<string, string[]> $groups facet label => values */
    public static function serialize(array $groups): string
    {
        $parts = [];

        foreach ($groups as $label => $values) {
            array_unshift($values, (string) $label);
            $parts[] = implode('-', array_map(static function ($item): string {
                return strtr((string) $item, ['-' => '\\-']);
            }, $values));
        }

        return implode('/', array_map(static function (string $part): string {
            return strtr($part, ['/' => '\\/']);
        }, $parts));
    }

    /** @return array<string, string[]> */
    public static function unserialize(string $query): array
    {
        $out = [];

        foreach (self::split($query, '/') as $part) {
            $values = self::split($part, '-');
            $label = (string) array_shift($values);

            if ($label !== '') {
                $out[$label] = $values;
            }
        }

        return $out;
    }

    /** True when $value is among the values the query selects for $label. */
    public static function selects(string $query, string $label, string $value): bool
    {
        return in_array($value, self::unserialize($query)[$label] ?? [], true);
    }

    /** @return string[] */
    private static function split(string $string, string $separator): array
    {
        $list = [];
        $current = '';
        $chars = preg_split('//u', $string, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        for ($i = 0, $n = count($chars); $i < $n; ++$i) {
            if ($chars[$i] === '\\' && ($chars[$i + 1] ?? '') === $separator) {
                $current .= $separator;
                ++$i;
                continue;
            }

            if ($chars[$i] === $separator) {
                $list[] = $current;
                $current = '';
                continue;
            }

            $current .= $chars[$i];
        }

        $list[] = $current;

        return $list;
    }
}
