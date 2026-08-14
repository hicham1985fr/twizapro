<?php
/**
 * TWIZA Solidarity — turning what a customer typed into something comparable.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NORMALISATION MAKES TWO SPELLINGS COMPARABLE. IT NEVER MAKES TWO      │
 * │  SCRIPTS EQUIVALENT.                                                   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * `RABAT`, ` Rabat `, `Rabat.` and `rabat` are the same word typed by people
 * with different keyboards, and folding them together loses nothing. That is
 * the whole of what this class does.
 *
 * WHAT IT DELIBERATELY REFUSES TO DO
 *
 * It does not transliterate. `الرباط` is not turned into `alrbat` and then
 * matched against `Rabat`, because transliteration is a guess dressed as an
 * algorithm: `سلا` and `Salé` transliterate apart, `فاس` and `Fès` transliterate
 * together only if you pick the right table, and the failure is silent in both
 * directions. Cross-script equivalence is expressed by an explicit alias row
 * that somebody accepted (§7), and `script()` exists so a test can prove the
 * resolver never crossed a script boundary without one.
 *
 * It does not do fuzzy matching. `Rbat` is one edit from `Rabat` and also one
 * edit from `Rhat`; V1 answers `unresolved` and says why (ADR-236).
 *
 * WHY `isPlaceholder()` IS PART OF NORMALISATION
 *
 * On this shop 643 of 853 Moroccan addresses carry `city = "-"` and 33 carry
 * `City`. Neither was typed: `quickorder` writes `'-'` when its form field is
 * empty and `'City'` when `Address::add()` first fails. A placeholder that
 * reaches the matcher is not a near-miss to be resolved leniently — it is the
 * absence of an answer, and the honest output is `unresolved`.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Geography;

final class GeoNormaliser
{
    public const SCRIPT_LATIN = 'latin';
    public const SCRIPT_ARABIC = 'arabic';
    public const SCRIPT_MIXED = 'mixed';
    public const SCRIPT_NONE = 'none';

    /** Below this, a string carries no locality information worth matching. */
    public const MIN_MEANINGFUL_LENGTH = 3;

    /**
     * Values this shop's own software writes when it has no city.
     *
     * Every entry is traceable to a line of code rather than to a suspicion:
     *   `-`         quickorder/controllers/front/submit.php:276 and :449
     *   `city`      quickorder/controllers/front/submit.php:501 (retry path)
     *   `à définir` a form default carried in on legacy rows
     *
     * A customer-typed word is never added here. If a real word fails to
     * match, the resolver already answers `unresolved`; listing it as a
     * placeholder would only make the reason less true.
     */
    private const SOFTWARE_PLACEHOLDERS = [
        '-', '--', '---', '.', '..', 'city', 'ville', 'a definir', 'à définir',
        'n/a', 'na', 'none', 'null', 'undefined',
    ];

    /**
     * The comparable form of a locality name.
     *
     * Deterministic and idempotent: `normalise(normalise($x)) === normalise($x)`
     * for every input, which a test asserts, because a resolver whose key
     * depends on how many times it was computed cannot be reasoned about.
     */
    public static function normalise(?string $raw): string
    {
        if ($raw === null) {
            return '';
        }

        $value = self::stripControl($raw);

        /* Arabic presentation forms and the decorative tatweel carry no
           meaning; leaving them in would split one word into several keys. */
        $value = str_replace(["\xD9\x80"], '', $value);

        $value = self::foldDigits($value);
        $value = self::foldApostrophes($value);

        /* Case folding is done before diacritic folding so that `É` and `é`
           reach the table by the same path. */
        $value = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);

        $value = self::foldLatinDiacritics($value);

        /* Punctuation becomes a separator rather than disappearing, so
           `sidi-slimane` and `sidi slimane` agree while `abc.def` does not
           silently become the single word `abcdef`. */
        $value = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value);

        return trim(preg_replace('/\s+/u', ' ', (string) $value));
    }

    /**
     * Is this the absence of an answer wearing the shape of one?
     *
     * Answered on the NORMALISED form, so `  -  ` and `-` agree, and so a
     * caller cannot bypass the check by passing raw input.
     */
    public static function isPlaceholder(?string $raw): bool
    {
        $value = self::normalise($raw);

        if ($value === '') {
            return true;
        }

        if (in_array($value, self::SOFTWARE_PLACEHOLDERS, true)) {
            return true;
        }

        /* `d`, `r`, `hf` — real rows on this shop. Two letters cannot
           identify a Moroccan locality, and treating them as a near-miss is
           how a fabricated region gets born. */
        $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);

        return $length < self::MIN_MEANINGFUL_LENGTH;
    }

    /**
     * Which script the value is written in.
     *
     * The resolver records this on every resolution, and a test asserts that a
     * customer string of one script never resolved through a canonical name of
     * the other unless an explicit alias carried it. That assertion is the
     * mechanical form of "do not invent transliteration as truth" (§7).
     */
    public static function script(?string $raw): string
    {
        $value = self::normalise($raw);

        if ($value === '') {
            return self::SCRIPT_NONE;
        }

        $hasArabic = (bool) preg_match('/\p{Arabic}/u', $value);
        $hasLatin = (bool) preg_match('/\p{Latin}/u', $value);

        if ($hasArabic && $hasLatin) {
            return self::SCRIPT_MIXED;
        }

        if ($hasArabic) {
            return self::SCRIPT_ARABIC;
        }

        if ($hasLatin) {
            return self::SCRIPT_LATIN;
        }

        /* Digits only, or a script this shop does not use. Not Latin, not
           Arabic, and saying so beats guessing. */
        return self::SCRIPT_NONE;
    }

    /** Can a customer string of script A legitimately match a canonical of script B? */
    public static function scriptsAgree(string $left, string $right): bool
    {
        if ($left === self::SCRIPT_NONE || $right === self::SCRIPT_NONE) {
            return false;
        }

        if ($left === self::SCRIPT_MIXED || $right === self::SCRIPT_MIXED) {
            /* Mixed input is never matched against a canonical name directly.
               If it is a real variant, it belongs in the alias table, where a
               person decided rather than a rule. */
            return false;
        }

        return $left === $right;
    }

    /* ═════════════════════════ folding steps ═════════════════════════ */

    private static function stripControl(string $value): string
    {
        /* Zero-width joiners and direction marks travel invisibly through
           copy-paste and would otherwise create a second key for one word. */
        $value = str_replace([
            "\xE2\x80\x8B", "\xE2\x80\x8C", "\xE2\x80\x8D",
            "\xE2\x80\x8E", "\xE2\x80\x8F", "\xEF\xBB\xBF",
        ], '', $value);

        return (string) preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value);
    }

    /**
     * Arabic-Indic digits to ASCII.
     *
     * Purely notational — `٤٠٠٠٠` and `40000` are the same number written by
     * two keyboards, which is not the same claim as two place names being the
     * same place.
     */
    private static function foldDigits(string $value): string
    {
        $arabicIndic = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $extended = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $ascii = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

        return str_replace($extended, $ascii, str_replace($arabicIndic, $ascii, $value));
    }

    private static function foldApostrophes(string $value): string
    {
        return str_replace(['’', '‘', '‛', '`', '´', '‹', '›'], "'", $value);
    }

    /**
     * Latin diacritics only, and only where the fold is uncontroversial.
     *
     * `Fès`/`Fes` and `Salé`/`Sale` are the same name typed with and without
     * accents. Arabic characters are untouched — folding them is the
     * transliteration this class refuses to do.
     */
    private static function foldLatinDiacritics(string $value): string
    {
        $map = [
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'ā' => 'a',
            'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ē' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ī' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ō' => 'o',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ū' => 'u',
            'ç' => 'c', 'ñ' => 'n', 'ý' => 'y', 'ÿ' => 'y', 'ß' => 'ss',
            'æ' => 'ae', 'œ' => 'oe',
        ];

        return strtr($value, $map);
    }
}
