<?php
/**
 * TWIZA Badges — what a partner's request for a badge must hold (owner, 2026-10-11).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  FOUR BOXES ON EVERY REQUEST, AND THE BADGE'S OWN AFTER THEM.          │
 * │                                                                        │
 * │  « هناك خانات مشتركة بين جميع الشارات » — the certificate's number or  │
 * │  reference, who issued it, the date it ends, and a note for TWIZA.     │
 * │  Then the boxes the administration defined for THIS badge.             │
 * │                                                                        │
 * │  A CLAIM's request must carry the reference and the end date, because  │
 * │  approving it records a verification, and a verification without them │
 * │  is refused (ADR-327 §2: every claim expires). A description's request │
 * │  shows the same boxes and asks for none of them.                       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Pure: the caller passes today, and a file as what it really is (finfo's
 * answer and its size), never as a path to open.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Badges\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class BadgeRequestForm
{
    /** The four boxes every request carries, in the order they are shown. */
    public const COMMON = ['reference', 'issuer', 'expires_on', 'note'];

    public const REFERENCE_MAX = 128;
    public const ISSUER_MAX = 128;
    public const NOTE_MAX = 1000;
    public const TEXT_MAX = 255;

    /** A file a partner sends: what it is called and what finfo says it is. */
    public const FILE_TYPES = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
    ];

    public const FILE_MAX_BYTES = 10485760;

    public const REFUSED_REFERENCE = 'reference_missing';
    public const REFUSED_EXPIRY = 'expiry_missing';
    public const REFUSED_EXPIRY_DATE = 'expiry_invalid';
    public const REFUSED_EXPIRY_PAST = 'expiry_past';
    public const REFUSED_TOO_LONG = 'too_long';
    public const REFUSED_MISSING = 'field_missing';
    public const REFUSED_NUMBER = 'field_number';
    public const REFUSED_DATE = 'field_date';
    public const REFUSED_CHOICE = 'field_choice';
    public const REFUSED_FILE_TYPE = 'file_type';
    public const REFUSED_FILE_SIZE = 'file_size';

    /** @return array<string, string> English sentences; the catalogues translate. */
    public static function refusalLabels(): array
    {
        return [
            self::REFUSED_REFERENCE => 'Give the certificate number or reference.',
            self::REFUSED_EXPIRY => 'Give the date the certificate ends.',
            self::REFUSED_EXPIRY_DATE => 'The end date is not a date.',
            self::REFUSED_EXPIRY_PAST => 'The end date has already passed.',
            self::REFUSED_TOO_LONG => 'This is too long.',
            self::REFUSED_MISSING => 'This box is required.',
            self::REFUSED_NUMBER => 'Write a number.',
            self::REFUSED_DATE => 'Write a date.',
            self::REFUSED_CHOICE => 'Choose one of the options.',
            self::REFUSED_FILE_TYPE => 'Send a PDF, JPG or PNG file.',
            self::REFUSED_FILE_SIZE => 'The file is larger than 10 MB.',
        ];
    }

    /** Does a request for a badge of this kind have to carry the reference and the end date? */
    public static function needsCertificate(string $semantics): bool
    {
        return BadgeSemantics::requiresAttestation($semantics);
    }

    /**
     * Every reason this request cannot be sent, as [code, field]: field 0 is
     * one of the four common boxes (named by `box`), otherwise the badge's
     * own field id.
     *
     * @param array<string, string>                 $common  reference, issuer, expires_on (Y-m-d), note
     * @param array<int, array<string, mixed>>      $fields  id_ts_badge_field, field_type, required, choices (string[])
     * @param array<int, string>                    $values  field id => what was typed or chosen
     * @param array<int, array{name: string, mime: string, bytes: int}> $files field id => a file received
     *
     * @return array<int, array{code: string, field: int, box: string}>
     */
    public static function refuse(string $semantics, array $common, array $fields, array $values, array $files, string $today): array
    {
        $errors = [];
        $reference = trim((string) ($common['reference'] ?? ''));
        $expires = trim((string) ($common['expires_on'] ?? ''));

        if (self::needsCertificate($semantics) && $reference === '') {
            $errors[] = ['code' => self::REFUSED_REFERENCE, 'field' => 0, 'box' => 'reference'];
        }

        if (self::needsCertificate($semantics) && $expires === '') {
            $errors[] = ['code' => self::REFUSED_EXPIRY, 'field' => 0, 'box' => 'expires_on'];
        } elseif ($expires !== '' && !self::isDate($expires)) {
            $errors[] = ['code' => self::REFUSED_EXPIRY_DATE, 'field' => 0, 'box' => 'expires_on'];
        } elseif ($expires !== '' && $expires <= $today) {
            $errors[] = ['code' => self::REFUSED_EXPIRY_PAST, 'field' => 0, 'box' => 'expires_on'];
        }

        foreach (['reference' => self::REFERENCE_MAX, 'issuer' => self::ISSUER_MAX, 'note' => self::NOTE_MAX] as $box => $max) {
            if (mb_strlen(trim((string) ($common[$box] ?? ''))) > $max) {
                $errors[] = ['code' => self::REFUSED_TOO_LONG, 'field' => 0, 'box' => $box];
            }
        }

        foreach ($fields as $field) {
            $id = (int) $field['id_ts_badge_field'];
            $type = (string) $field['field_type'];
            $required = !empty($field['required']);

            if ($type === BadgeFieldType::FILE) {
                $file = $files[$id] ?? null;

                if ($file === null) {
                    if ($required) {
                        $errors[] = ['code' => self::REFUSED_MISSING, 'field' => $id, 'box' => ''];
                    }
                    continue;
                }

                $why = self::refuseFile((string) $file['name'], (string) $file['mime'], (int) $file['bytes']);

                if ($why !== '') {
                    $errors[] = ['code' => $why, 'field' => $id, 'box' => ''];
                }
                continue;
            }

            $value = trim((string) ($values[$id] ?? ''));

            if ($value === '') {
                if ($required) {
                    $errors[] = ['code' => self::REFUSED_MISSING, 'field' => $id, 'box' => ''];
                }
                continue;
            }

            $why = '';

            switch ($type) {
                case BadgeFieldType::NUMBER:
                    $why = self::number($value) === null ? self::REFUSED_NUMBER : '';
                    break;
                case BadgeFieldType::DATE:
                    $why = self::isDate($value) ? '' : self::REFUSED_DATE;
                    break;
                case BadgeFieldType::CHOICE:
                    $n = ctype_digit($value) ? (int) $value : 0;
                    $why = $n >= 1 && $n <= count((array) ($field['choices'] ?? [])) ? '' : self::REFUSED_CHOICE;
                    break;
                default:
                    $why = mb_strlen($value) > self::TEXT_MAX ? self::REFUSED_TOO_LONG : '';
            }

            if ($why !== '') {
                $errors[] = ['code' => $why, 'field' => $id, 'box' => ''];
            }
        }

        return $errors;
    }

    /** The value as it is stored: a number with a dot, the rest trimmed. */
    public static function clean(string $type, string $value): string
    {
        $value = trim($value);

        if ($type === BadgeFieldType::NUMBER && $value !== '') {
            return (string) self::number($value);
        }

        return mb_substr($value, 0, self::TEXT_MAX);
    }

    public static function refuseFile(string $originalName, string $detectedMime, int $bytes): string
    {
        $extension = strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));

        if (!isset(self::FILE_TYPES[$extension]) || !in_array($detectedMime, self::FILE_TYPES[$extension], true)) {
            return self::REFUSED_FILE_TYPE;
        }

        return $bytes < 1 || $bytes > self::FILE_MAX_BYTES ? self::REFUSED_FILE_SIZE : '';
    }

    public static function isDate(string $value): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /** « 12,5 » and « 12.5 » are the same number; « 12 kg » is not one. */
    private static function number(string $value): ?string
    {
        $value = str_replace([' ', "\u{00A0}", ','], ['', '', '.'], $value);

        return preg_match('/^-?\d+(\.\d+)?$/', $value) === 1 ? $value : null;
    }
}
