<?php
/**
 * TWIZA Solidarity — the name a badge is known by in code, not to a customer.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A CODE IS THE ONE PART OF A BADGE THAT MUST NEVER BE TRANSLATED.      │
 * │                                                                        │
 * │  The template asks for `HANDMADE`, the seeder asks for `HANDMADE`, and │
 * │  the day somebody rewrites the Arabic name to something better, both   │
 * │  keep working. If a template asked by NAME, every improvement to the   │
 * │  wording would silently empty a page.                                  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * NORMALISING AND VALIDATING LIVE TOGETHER, AND THAT IS THE POINT.
 *
 * They were written apart first — the class refused `handmade` while the
 * service quietly uppercased it — and a probe caught the two of them giving
 * different answers to one question. Whichever had been believed, the other
 * was a lie somebody would later act on.
 *
 * So the canonical form is decided HERE, and `refusalFor()` judges that form.
 * `bio` and `BIO` become the same code, which is what the case-insensitive
 * collation was going to decide anyway — and the duplicate check then names
 * the badge already holding it, instead of MySQL naming an index.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Badge;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class BadgeCode
{
    /** As wide as the column, and no wider. */
    public const MAX_LENGTH = 48;

    private const PATTERN = '/^[A-Z][A-Z0-9_-]*$/';

    /** The one form a code is ever stored in. */
    public static function normalise(string $code): string
    {
        return mb_strtoupper(trim($code));
    }

    /** Why this code cannot be stored — or '' when it can. */
    public static function refusalFor(string $code): string
    {
        $code = self::normalise($code);

        if ($code === '') {
            return 'A badge needs a code, so templates and data can name it.';
        }

        if (mb_strlen($code) > self::MAX_LENGTH) {
            return 'A badge code is at most ' . self::MAX_LENGTH . ' characters.';
        }

        if (preg_match(self::PATTERN, $code) !== 1) {
            return 'A badge code is A–Z, 0–9, - and _, starting with a letter.';
        }

        return '';
    }

    public static function isValid(string $code): bool
    {
        return self::refusalFor($code) === '';
    }
}
