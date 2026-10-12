<?php
/**
 * TWIZA Keywords — how a typed fragment meets a word, for the suggestions
 * under the search box (owner, 2026-10-12, Marketplace step 4 « as on Etsy »).
 *
 * Pure: no database, no PrestaShop. Two questions only.
 *
 *   fold()  what a word looks like once case, accents and the Arabic
 *           variants a shopper does not type are set aside: « Métal » and
 *           « metal » are one word; أ إ آ ٱ are ا, ة is ه, ى is ي, the
 *           tatweel and the short vowels go. Unlike Tools::replaceAccentedChars
 *           it keeps Arabic as Arabic — that one turns زربية into « zrbyt »,
 *           which is right for the index and useless for a suggestion.
 *
 *   score() how well a fragment fits a label: the whole label begins with it
 *           (3), one of its words does (2), it is somewhere inside (1), not
 *           at all (0). Ties are broken by the caller, by product count.
 *
 * isArabic() decides which tags to offer: the shop's tags hold French and
 * Arabic words side by side in each language, and a shopper typing in one
 * script wants words in that script.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Keywords\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class SuggestMatch
{
    public static function fold(string $s): string
    {
        $s = mb_strtolower(trim($s), 'UTF-8');

        if (class_exists('Normalizer')) {
            $n = \Normalizer::normalize($s, \Normalizer::FORM_D);
            if (is_string($n)) {
                $s = $n;
            }
        }

        $s = (string) preg_replace('/\p{Mn}+/u', '', $s);
        $s = strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ـ' => '', 'œ' => 'oe', 'æ' => 'ae', '’' => "'"]);

        return trim((string) preg_replace('/\s+/u', ' ', $s));
    }

    public static function isArabic(string $s): bool
    {
        return preg_match('/\p{Arabic}/u', $s) === 1;
    }

    public static function score(string $foldedQuery, string $label): int
    {
        if ($foldedQuery === '') {
            return 0;
        }

        $l = self::fold($label);

        if (strpos($l, $foldedQuery) === 0) {
            return 3;
        }

        foreach (preg_split('/[\s\-\/,&()«»"\']+/u', $l) ?: [] as $word) {
            if ($word !== '' && strpos($word, $foldedQuery) === 0) {
                return 2;
            }
        }

        return strpos($l, $foldedQuery) !== false ? 1 : 0;
    }
}
