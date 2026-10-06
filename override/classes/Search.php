<?php
/**
 * TWIZA Keywords — Arabic search: a word with an ʿayn (ع) or a hamza (ء).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  PrestaShop transliterates Arabic (Tools::replaceAccentedChars): ع     │
 * │  becomes ʿ (U+02BF), ء becomes ʾ (U+02BE) — « عسل » is `ʿsl`.           │
 * │                                                                        │
 * │  THE INDEX transliterates ONCE, at the very end of sanitize(), after   │
 * │  the punctuation is stripped — so it stores `ʿsl`, `zʿfran`, `bjʿd`.    │
 * │  THE SEARCH PAGE transliterates TWICE: SearchProductSearchProvider     │
 * │  calls replaceAccentedChars() before Search::find(), and sanitize()    │
 * │  then strips ʿ and ʾ as punctuation (PREG_CLASS_SEARCH_EXCLUDE):        │
 * │  « عسل » arrives as `sl` (too short, dropped: 0 results), « زعفران »   │
 * │  as `z fran` (wrong results: any word starting with « fran »).        │
 * │                                                                        │
 * │  Measured 2026-10-06: every Arabic word with ع or ء — honey, saffron, │
 * │  Bejaad, craft, care, food, fashion, water — found nothing or the     │
 * │  wrong thing, in both languages' search pages.                         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The two marks are LETTERS here: kept through sanitize() as a token made of
 * letters, put back after. The query then reads what the index already holds
 * — no reindex, and nothing changes for any other script.
 *
 * @license Proprietary
 */
class Search extends SearchCore
{
    
    /*
    * module: twizakeywords
    * date: 2026-10-06 15:54:05
    * version: 1.1.0
    */
    private static $twizaMarks = ["\u{02BF}" => 'qxtwzaynxq', "\u{02BE}" => 'qxtwzhmzxq'];
    /*
    * module: twizakeywords
    * date: 2026-10-06 15:54:05
    * version: 1.1.0
    */
    public static function sanitize($string, $id_lang, $indexation = false, $iso_code = false, $keepHyphens = false)
    {
        if (!is_string($string) || (strpos($string, "\u{02BF}") === false && strpos($string, "\u{02BE}") === false)) {
            return parent::sanitize($string, $id_lang, $indexation, $iso_code, $keepHyphens);
        }
        $sanitized = parent::sanitize(strtr($string, self::$twizaMarks), $id_lang, $indexation, $iso_code, $keepHyphens);
        return strtr((string) $sanitized, array_flip(self::$twizaMarks));
    }
}
