<?php
/**
 * TWIZA Badges — the kinds of box a badge's request form may hold (owner, 2026-10-11).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A CLOSED LIST, LIKE THE TONES AND THE ICONS.                          │
 * │                                                                        │
 * │  The administration defines, per badge, what a partner must fill in to │
 * │  ask for it: a licence number, the date it was issued, how many women  │
 * │  work there, one value out of a list, a scan of the certificate. Five  │
 * │  kinds, each with ONE way to be checked. A sixth is a decision about   │
 * │  what a partner may send TWIZA, not a value somebody types.            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The four boxes EVERY request carries (reference, issuer, end date, a note)
 * are not fields: they are columns of the request itself, because the
 * verification reads them (BadgeRequestForm::COMMON).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Badges\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class BadgeFieldType
{
    public const TEXT = 'text';
    public const DATE = 'date';
    public const NUMBER = 'number';
    public const CHOICE = 'choice';
    public const FILE = 'file';

    /** @return string[] */
    public static function all(): array
    {
        return [self::TEXT, self::DATE, self::NUMBER, self::CHOICE, self::FILE];
    }

    public static function isValid(?string $type): bool
    {
        return $type !== null && in_array($type, self::all(), true);
    }

    /** @return array<string, string> English labels; the catalogues translate. */
    public static function labels(): array
    {
        return [
            self::TEXT => 'Short text',
            self::DATE => 'Date',
            self::NUMBER => 'Number',
            self::CHOICE => 'Choice from a list',
            self::FILE => 'File (PDF or picture)',
        ];
    }

    /**
     * A list's options, one per line, as an employee typed them. Blank lines
     * are not options. The value a partner sends is the option's NUMBER
     * (1, 2, …): the same answer whichever language it was read in.
     *
     * @return string[]
     */
    public static function choicesOf(string $lines): array
    {
        $out = [];

        foreach (preg_split('/\r\n|\r|\n/', $lines) ?: [] as $line) {
            $line = trim($line);

            if ($line !== '') {
                $out[] = $line;
            }
        }

        return $out;
    }
}
