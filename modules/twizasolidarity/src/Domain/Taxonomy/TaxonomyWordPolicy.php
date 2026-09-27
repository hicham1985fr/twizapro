<?php
/**
 * TWIZA Solidarity — the four flags the CPS asks for, and what each one really
 * means in THIS shop.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  CPS §16-2: « gestion back-office des tags avec visible_front /         │
 * │  searchable / inheritable / language ».                                 │
 * │                                                                        │
 * │  THEY ARE NOT FOUR EQUAL THINGS, AND STORING FOUR COLUMNS WOULD SAY     │
 * │  THEY WERE. Measured on 2026-09-27:                                     │
 * │                                                                        │
 * │  · `visible_front` — MOOT. 35 templates were read and not one renders   │
 * │    a product tag. Hiding here is STRUCTURAL, so a flag that claimed to  │
 * │    control it would be a switch wired to nothing. Reported as a fact,   │
 * │    never stored, never editable.                                        │
 * │  · `searchable` — TRUE BY CONSTRUCTION. A word is in `ps_tag` and the   │
 * │    search index or it is not; there is no third state for a flag to     │
 * │    hold. Reported from the index rather than from a column that could   │
 * │    disagree with it.                                                    │
 * │  · `language` — ALREADY EXISTS, as `ps_tag.id_lang`. The taxonomy       │
 * │    writes every managed word in all three languages (13 826 links per   │
 * │    language, identical), so it is reported and not duplicated.          │
 * │  · `inheritable` — THE ONLY ONE WITH TEETH, and the only one this       │
 * │    module stores. With rule R8 beside it.                               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * ABSENCE MEANS INHERITABLE, WHICH IS WHY THE TABLE HOLDS DECISIONS ONLY
 *
 * 487 words are managed and 314 are live. A row per word would be 487 rows
 * saying « nothing has been decided about this », and the first question anyone
 * asked of the screen would be which of them mattered. A missing row is the
 * default, so the table's size is the number of decisions taken.
 *
 * PURE. No database, no clock, no mutation.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Taxonomy;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class TaxonomyWordPolicy
{
    public const VERSION = 'cps-16-2-taxonomy-word-1.0.0';

    /* ── the four flags of §16-2, named so a screen can label them ── */
    public const FLAG_VISIBLE_FRONT = 'visible_front';
    public const FLAG_SEARCHABLE = 'searchable';
    public const FLAG_INHERITABLE = 'inheritable';
    public const FLAG_LANGUAGE = 'language';

    /* ── how each is answered ── */

    /** This module stores it, and an operator decides it. */
    public const SOURCE_STORED = 'stored';

    /** Measured from the catalogue; a column would only be able to lie. */
    public const SOURCE_MEASURED = 'measured';

    /** No mechanism renders it, so there is nothing to control. */
    public const SOURCE_STRUCTURAL = 'structural';

    /**
     * Which flags exist, how each is answered, and why.
     *
     * A screen reads this instead of hardcoding four checkboxes, so the one
     * editable flag is the one that is editable on screen too.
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
            self::FLAG_SEARCHABLE => [
                'source' => self::SOURCE_MEASURED,
                'editable' => false,
                'why' => 'True by construction: the word is in the search index or it is not.'
                    . ' Read from the index, so it cannot disagree with it.',
            ],
            self::FLAG_LANGUAGE => [
                'source' => self::SOURCE_MEASURED,
                'editable' => false,
                'why' => 'Already native — ps_tag.id_lang. The taxonomy writes every managed'
                    . ' word in all installed languages.',
            ],
            self::FLAG_VISIBLE_FRONT => [
                'source' => self::SOURCE_STRUCTURAL,
                'editable' => false,
                'why' => 'No template renders a product tag: 35 were read and none does.'
                    . ' Hiding is structural here, so a flag would be wired to nothing.',
            ],
        ];
    }

    public static function isValidFlag(?string $flag): bool
    {
        return $flag !== null && array_key_exists($flag, self::flags());
    }

    /** The only flag an operator may set. */
    public static function editableFlags(): array
    {
        return array_keys(array_filter(self::flags(), static function (array $f): bool {
            return $f['editable'];
        }));
    }

    /**
     * Normalise a word the way the inheritance engine does — and it must be
     * EXACTLY the same.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  `bin/taxonomy/inherit.php` line 56:                                │
     * │    Tools::replaceAccentedChars(mb_strtolower(trim($word)))           │
     * │                                                                    │
     * │  A stored decision keyed on a DIFFERENT normalisation is a decision │
     * │  the engine never finds: « Boujâd » excluded, `boujad` inherited,   │
     * │  and a screen that shows the exclusion is still there. Wave D spent │
     * │  a day on that exact shape — 20 000 tags written and nothing        │
     * │  findable — so the two are asserted equal by a test rather than     │
     * │  trusted to stay equal.                                             │
     * └────────────────────────────────────────────────────────────────────┘
     */
    public static function normalise(string $word): string
    {
        return \Tools::replaceAccentedChars(mb_strtolower(trim($word)));
    }

    /**
     * Is this word inheritable, given the stored decisions?
     *
     * @param array<string, bool> $decisions normalised word => inheritable
     */
    public static function mayInherit(string $word, array $decisions): bool
    {
        $key = self::normalise($word);

        /* Absent is inheritable. The table holds decisions, not an inventory. */
        return $decisions[$key] ?? true;
    }

    /**
     * R8 — is this word excluded for THIS product?
     *
     * « Possibilité d'exclure un tag hérité au niveau produit » (CPS R8). The
     * mechanism already existed in `inherit.php` and read an empty hardcoded
     * array, so only somebody editing a PHP file could use it.
     *
     * @param array<int, array<string, bool>> $exclusions id_product => [word => true]
     */
    public static function isExcludedFor(int $idProduct, string $word, array $exclusions): bool
    {
        return isset($exclusions[$idProduct][self::normalise($word)]);
    }

    /**
     * Why this word may not be stored as a decision — or '' when it may.
     *
     * A word nobody manages is not refused because it is unknown: the taxonomy
     * grows, and a word entered today may be in the vocabulary tomorrow. It is
     * refused when it is not a word at all.
     */
    public static function refuseWord(string $word): string
    {
        $normalised = self::normalise($word);

        if ($normalised === '') {
            return 'Enter a word.';
        }

        if (mb_strlen($normalised) > 128) {
            return 'That is longer than a tag can be (128 characters).';
        }

        /* A tag is one word or a short phrase, never a sentence with markup in
           it. `ps_tag` has no escaping of its own on the way to a template. */
        if (preg_match('~[<>{}\\\\]~u', $word) === 1) {
            return 'A tag cannot contain < > { } or a backslash.';
        }

        return '';
    }
}
