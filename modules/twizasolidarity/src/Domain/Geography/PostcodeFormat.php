<?php
/**
 * TWIZA Solidarity — what counts as a Moroccan postcode.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  `00000` IS NOT A POSTCODE. IT IS A LINE OF CODE.                      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * `modules/quickorder/controllers/front/submit.php:487` writes
 * `$addr->postcode = '00000'` on every address the one-page checkout creates,
 * because that form has no postcode field. 706 of this shop's 853 Moroccan
 * addresses carry it.
 *
 * Structurally it passes every test you would write for a Moroccan postcode:
 * five characters, all digits. So the resolver has to know the difference
 * between "well-formed" and "informative", and the strongest signal in §12
 * would otherwise resolve four fifths of the shop's addresses to whichever
 * region somebody eventually maps `00000` to. That is the single worst
 * failure available to this phase, and it is one constant away.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Geography;

final class PostcodeFormat
{
    /** Morocco: five digits, no letters, no space. */
    public const PATTERN = '/^[0-9]{5}$/';

    public const LENGTH = 5;

    /**
     * Well-formed values that are known not to be answers.
     *
     * `00000` is quickorder's literal default (see the header). It is the only
     * entry with a code citation, and no value is added here on suspicion:
     * `11111` occurs three times on this shop and may well have been typed by
     * a person, so it stays informative and simply fails to map.
     */
    private const SOFTWARE_PLACEHOLDERS = ['00000'];

    /**
     * The comparable form, or null when there is nothing to compare.
     *
     * Spaces and dashes are removed because customers type `10 000`, and
     * Arabic-Indic digits are folded because a phone keyboard produces them.
     * Neither changes which number was meant.
     */
    public static function normalise(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $value = GeoNormaliser::normalise($raw);
        $value = preg_replace('/[^0-9]/', '', $value);

        if ($value === null || $value === '') {
            return null;
        }

        return self::isWellFormed($value) ? $value : null;
    }

    public static function isWellFormed(?string $value): bool
    {
        return $value !== null && (bool) preg_match(self::PATTERN, $value);
    }

    /**
     * Well-formed, but written by software rather than by a customer.
     *
     * Kept separate from `isWellFormed()` on purpose: a diagnostic wants to
     * count these, and the resolver wants to refuse them. Merging the two
     * questions would make "how many addresses have a malformed postcode?"
     * unanswerable.
     */
    public static function isPlaceholder(?string $value): bool
    {
        $normalised = self::normalise($value);

        return $normalised !== null && in_array($normalised, self::SOFTWARE_PLACEHOLDERS, true);
    }

    /** The only form the resolver will act on: well-formed AND not a placeholder. */
    public static function isInformative(?string $raw): bool
    {
        $normalised = self::normalise($raw);

        return $normalised !== null && !self::isPlaceholder($normalised);
    }

    /**
     * Why this postcode was not usable — for the reason field, never for a guess.
     *
     * @return string one of `ok`, `absent`, `malformed`, `software_placeholder`
     */
    public static function classify(?string $raw): string
    {
        if ($raw === null || trim($raw) === '') {
            return 'absent';
        }

        $normalised = self::normalise($raw);

        if ($normalised === null) {
            return 'malformed';
        }

        return self::isPlaceholder($normalised) ? 'software_placeholder' : 'ok';
    }
}
