<?php
/**
 * TWIZA Templates — what a template says, read from a form and checked.
 *
 * Pure: no database, no PrestaShop. The controller hands it what was posted
 * and what exists (categories, feature values, providers' options); it hands
 * back one normalised array and the list of what is wrong with it.
 *
 * EVERY ELEMENT IS OPTIONAL (owner, 2026-10-12: the person who builds a
 * template may leave any of them out). « Not set » is kept apart from
 * « set to nothing »: an empty list, a 0 category, a NULL setting all mean
 * the template does not touch that part of a product.
 *
 * The one thing a template must have is a name in every active language —
 * FR and AR ship together on this shop.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Templates\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class TemplateSpec
{
    public const VISIBILITIES = ['both', 'catalog', 'search', 'none'];
    public const CONDITIONS = ['new', 'used', 'refurbished'];
    public const NAME_MAX = 128;

    /**
     * @param array<string, mixed> $post   the `tt` array of the form
     * @param int[]                $langIds active languages
     * @param string[]             $providerKeys keys of the answering providers
     *
     * @return array<string, mixed>
     */
    public static function fromPost(array $post, array $langIds, array $providerKeys): array
    {
        $names = [];
        $short = [];
        $long = [];

        foreach ($langIds as $idLang) {
            $idLang = (int) $idLang;
            $names[$idLang] = trim((string) ($post['name'][$idLang] ?? ''));
            $short[$idLang] = self::text($post['description_short'][$idLang] ?? null);
            $long[$idLang] = self::text($post['description'][$idLang] ?? null);
        }

        $categories = self::ids($post['categories'] ?? []);
        $default = (int) ($post['default_category'] ?? 0);

        /* The default category is one of the product's categories, always:
           choosing it is enough to have it. */
        if ($default > 0 && !in_array($default, $categories, true)) {
            $categories[] = $default;
        }

        $features = [];

        foreach ((array) ($post['features'] ?? []) as $idFeature => $idValue) {
            if ((int) $idFeature > 0 && (int) $idValue > 0) {
                $features[(int) $idFeature] = (int) $idValue;
            }
        }

        ksort($features);

        $elements = [];

        foreach ($providerKeys as $key) {
            $elements[$key] = self::ids($post['elements'][$key] ?? []);
        }

        $visibility = (string) ($post['visibility'] ?? '');
        $condition = (string) ($post['condition'] ?? '');
        $tax = (string) ($post['tax'] ?? '');
        $weight = trim(str_replace(',', '.', (string) ($post['weight'] ?? '')));

        return [
            'active' => !empty($post['active']),
            'names' => $names,
            'categories' => $categories,
            'default_category' => $default,
            'features' => $features,
            'elements' => $elements,
            'description_short' => $short,
            'description' => $long,
            'tax' => $tax === '' ? null : (int) $tax,
            'visibility' => $visibility === '' ? null : $visibility,
            'condition' => $condition === '' ? null : $condition,
            'weight' => $weight === '' ? null : (is_numeric($weight) ? (float) $weight : -1.0),
        ];
    }

    /**
     * What is wrong, in plain words (English sources, translated by the
     * screen). Empty when the template can be saved.
     *
     * @param array<string, mixed> $spec
     * @param array{
     *   langs: int[],
     *   categories: int[],
     *   features: array<int, int[]>,
     *   taxes: int[],
     *   options: array<string, int[]>
     * } $known what exists on this shop
     *
     * @return string[]
     */
    public static function problems(array $spec, array $known): array
    {
        $out = [];

        /* Every language looked at, so one round trip shows every problem. */
        $missing = false;
        $long = false;

        foreach ($known['langs'] as $idLang) {
            $name = (string) ($spec['names'][(int) $idLang] ?? '');
            $missing = $missing || $name === '';
            $long = $long || mb_strlen($name) > self::NAME_MAX;
        }

        if ($missing) {
            $out[] = 'Give the template a name in every language.';
        }

        if ($long) {
            $out[] = 'A template name is 128 characters at most.';
        }

        foreach ((array) $spec['categories'] as $id) {
            if (!in_array((int) $id, $known['categories'], true)) {
                $out[] = 'A chosen category no longer exists.';
                break;
            }
        }

        foreach ((array) $spec['features'] as $idFeature => $idValue) {
            if (!in_array((int) $idValue, $known['features'][(int) $idFeature] ?? [], true)) {
                $out[] = 'A chosen value does not belong to its feature.';
                break;
            }
        }

        foreach ((array) $spec['elements'] as $key => $ids) {
            foreach ((array) $ids as $id) {
                if (!in_array((int) $id, $known['options'][$key] ?? [], true)) {
                    $out[] = 'A chosen badge or collection can no longer be given.';
                    break 2;
                }
            }
        }

        if ($spec['tax'] !== null && !in_array((int) $spec['tax'], $known['taxes'], true)) {
            $out[] = 'The chosen tax rule does not exist.';
        }

        if ($spec['visibility'] !== null && !in_array($spec['visibility'], self::VISIBILITIES, true)) {
            $out[] = 'Unknown visibility.';
        }

        if ($spec['condition'] !== null && !in_array($spec['condition'], self::CONDITIONS, true)) {
            $out[] = 'Unknown condition.';
        }

        if ($spec['weight'] !== null && ($spec['weight'] < 0 || $spec['weight'] > 100000)) {
            $out[] = 'The weight is a number of kilograms, 0 or more.';
        }

        return array_values(array_unique($out));
    }

    /**
     * How many parts of a product the template sets — a template that sets
     * nothing is allowed (a name and nothing else) but worth saying.
     *
     * @param array<string, mixed> $spec
     */
    public static function setCount(array $spec): int
    {
        $n = 0;
        $n += $spec['categories'] !== [] ? 1 : 0;
        $n += count((array) $spec['features']);

        foreach ((array) $spec['elements'] as $ids) {
            $n += $ids !== [] ? 1 : 0;
        }

        foreach (['description_short', 'description'] as $k) {
            $n += array_filter((array) $spec[$k], static function ($t) { return $t !== null; }) !== [] ? 1 : 0;
        }

        foreach (['tax', 'visibility', 'condition', 'weight'] as $k) {
            $n += $spec[$k] !== null ? 1 : 0;
        }

        return $n;
    }

    /** @return int[] positive, unique, in the order given */
    private static function ids($raw): array
    {
        $out = [];

        foreach ((array) $raw as $v) {
            $v = (int) $v;

            if ($v > 0 && !in_array($v, $out, true)) {
                $out[] = $v;
            }
        }

        return $out;
    }

    /** A text left empty is NOT SET (null), so the template leaves the product's own. */
    private static function text($raw): ?string
    {
        $t = trim(str_replace("\r\n", "\n", (string) $raw));

        return $t === '' ? null : $t;
    }
}
