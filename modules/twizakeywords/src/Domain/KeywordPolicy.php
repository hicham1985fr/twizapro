<?php
/**
 * TWIZA Keywords — the four flags the CPS asks for, and what each one really
 * means in THIS shop (moved from twizasolidarity's TaxonomyWordPolicy).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  CPS §16-2: « gestion back-office des tags avec visible_front /         │
 * │  searchable / inheritable / language ». They are not four equal        │
 * │  things, and storing four columns would say they were:                  │
 * │                                                                        │
 * │  · `visible_front` — STRUCTURAL. No template on this shop renders a     │
 * │    product tag, so a flag claiming to control it would be wired to      │
 * │    nothing. Reported, never stored.                                     │
 * │  · `searchable` — MEASURED. A word is in the search index or it is not. │
 * │  · `language` — STORED ON THE SOURCE since this module: a source word   │
 * │    is written for one language or for all (id_lang 0).                  │
 * │  · `inheritable` — STORED, the one switch with teeth, with R8 beside it.│
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * PURE. No database, no clock, no mutation.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Keywords\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class KeywordPolicy
{
    /* Kept from twizasolidarity: the rows already written carry it. */
    public const VERSION = 'cps-16-2-taxonomy-word-1.0.0';

    public const FLAG_VISIBLE_FRONT = 'visible_front';
    public const FLAG_SEARCHABLE = 'searchable';
    public const FLAG_INHERITABLE = 'inheritable';
    public const FLAG_LANGUAGE = 'language';

    public const SOURCE_STORED = 'stored';
    public const SOURCE_MEASURED = 'measured';
    public const SOURCE_STRUCTURAL = 'structural';

    /** The longest word a tag holds (ps_tag.name). */
    public const MAX_LENGTH = 128;

    /**
     * Which flags exist, how each is answered, and why. A screen renders this
     * instead of hardcoding checkboxes.
     *
     * @return array<string, array{source: string, editable: bool, why: string}>
     */
    public static function flags(): array
    {
        return [
            self::FLAG_INHERITABLE => [
                'source' => self::SOURCE_STORED,
                'editable' => true,
                'why' => 'Whether the inheritance engine may add this word to a product'
                    . ' from its category, its feature values or its name.',
            ],
            self::FLAG_LANGUAGE => [
                'source' => self::SOURCE_STORED,
                'editable' => true,
                'why' => 'Chosen for each word of a source: one language, or all of them.',
            ],
            self::FLAG_SEARCHABLE => [
                'source' => self::SOURCE_MEASURED,
                'editable' => false,
                'why' => 'True by construction: the word is in the search index or it is not.'
                    . ' Read from the index, so it cannot disagree with it.',
            ],
            self::FLAG_VISIBLE_FRONT => [
                'source' => self::SOURCE_STRUCTURAL,
                'editable' => false,
                'why' => 'No template renders a product tag: 35 were read and none does.'
                    . ' Hiding is structural here, so a flag would be wired to nothing.',
            ],
        ];
    }

    /** @return string[] */
    public static function editableFlags(): array
    {
        return array_keys(array_filter(self::flags(), static function (array $f): bool {
            return $f['editable'];
        }));
    }

    /**
     * Normalise a word EXACTLY as PrestaShop compares tags — « Boujâd » and
     * `boujad` are one tag. A key built any other way is a decision the engine
     * never finds (wave D: 20 000 tags written and nothing findable).
     */
    public static function normalise(string $word): string
    {
        return \Tools::replaceAccentedChars(mb_strtolower(trim($word)));
    }

    /** @param array<string, bool> $decisions normalised word => inheritable (absent = inheritable) */
    public static function mayInherit(string $word, array $decisions): bool
    {
        return $decisions[self::normalise($word)] ?? true;
    }

    /** R8. @param array<int, array<string, bool>> $exclusions id_product => [word => true] */
    public static function isExcludedFor(int $idProduct, string $word, array $exclusions): bool
    {
        return isset($exclusions[$idProduct][self::normalise($word)]);
    }

    /** Why this may not be stored as a word — or '' when it may. */
    public static function refuseWord(string $word): string
    {
        $normalised = self::normalise($word);

        if ($normalised === '') {
            return 'Enter a word.';
        }

        if (mb_strlen($normalised) > self::MAX_LENGTH) {
            return 'That is longer than a tag can be (128 characters).';
        }

        /* `ps_tag` has no escaping of its own on the way to a template. And a
           comma would be read by Tag::addTags as two words. */
        if (preg_match('~[<>{}\\\\,]~u', $word) === 1) {
            return 'A word cannot contain < > { } a comma or a backslash.';
        }

        return '';
    }
}
