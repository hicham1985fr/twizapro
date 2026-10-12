<?php
/**
 * TWIZA Templates — what the person creating a product from a template
 * types: only what is the product's own (step 2, owner 2026-10-12).
 *
 * Names in every active language (FR and AR ship together), a selling
 * price with tax, a quantity, a reference, and what completes the
 * template's base texts. Pure: no database, no PrestaShop.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Templates\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class NewProductInput
{
    public const NAME_MAX = 128;
    public const REFERENCE_MAX = 64;
    public const PRICE_MAX = 1000000.0;

    /**
     * @param array<string, mixed> $post the `tp` array of the form
     * @param int[]                $langIds
     *
     * @return array<string, mixed>
     */
    public static function fromPost(array $post, array $langIds): array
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

        $price = trim(str_replace([',', ' ', "\u{202F}", "\u{00A0}"], ['.', '', '', ''], (string) ($post['price'] ?? '')));
        $qty = trim((string) ($post['quantity'] ?? ''));

        return [
            'template' => (int) ($post['template'] ?? 0),
            'names' => $names,
            'price' => $price === '' ? null : (is_numeric($price) ? (float) $price : -1.0),
            'quantity' => $qty === '' ? 0 : (ctype_digit($qty) ? (int) $qty : -1),
            'reference' => trim((string) ($post['reference'] ?? '')),
            'description_short' => $short,
            'description' => $long,
            'active' => !empty($post['active']),
        ];
    }

    /**
     * @param array<string, mixed> $in
     * @param int[]                $langIds
     *
     * @return string[] English sources, translated by the screen
     */
    public static function problems(array $in, array $langIds): array
    {
        $out = [];

        if ((int) $in['template'] < 1) {
            $out[] = 'Choose a template.';
        }

        /* Every language looked at, so one round trip shows every problem. */
        $missing = false;
        $malformed = false;

        foreach ($langIds as $idLang) {
            $name = (string) ($in['names'][(int) $idLang] ?? '');
            $missing = $missing || $name === '';
            $malformed = $malformed || mb_strlen($name) > self::NAME_MAX || preg_match('~[<>;=#{}]~u', $name) === 1;
        }

        if ($missing) {
            $out[] = 'Give the product a name in every language.';
        }

        if ($malformed) {
            $out[] = 'A product name is 128 characters at most, without < > ; = # { }.';
        }

        if ($in['price'] === null) {
            $out[] = 'Give the selling price.';
        } elseif ($in['price'] < 0 || $in['price'] > self::PRICE_MAX) {
            $out[] = 'The price is a number of dirhams, 0 or more.';
        }

        if ($in['quantity'] < 0) {
            $out[] = 'The quantity is a whole number, 0 or more.';
        }

        if (mb_strlen((string) $in['reference']) > self::REFERENCE_MAX || preg_match('~[<>;={}]~u', (string) $in['reference']) === 1) {
            $out[] = 'A reference is 64 characters at most, without < > ; = { }.';
        }

        return $out;
    }

    private static function text($raw): ?string
    {
        $t = trim(str_replace("\r\n", "\n", (string) $raw));

        return $t === '' ? null : $t;
    }
}
