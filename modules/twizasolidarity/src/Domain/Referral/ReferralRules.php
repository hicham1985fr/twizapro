<?php
/**
 * TWIZA Solidarity — what a référenceur's file must hold, and how a second
 * file for the same producer is recognised (ADR-305).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  « TRANSMETTRE UN DOSSIER EXPLOITABLE » AND « ÉVITER LES DOUBLONS ».   │
 * │                                                                        │
 * │  Profils Twiza.xlsx asks both of the référenceur. The first is the     │
 * │  minimum a TWIZA employee needs to call the producer back: who, what  │
 * │  they make, where, a phone. The second cannot be a promise, so it is  │
 * │  a comparison: the phone (digits only, Moroccan form) and the name in │
 * │  the place (lower-cased, spaces and punctuation gone) are compared    │
 * │  with every partner and every file. A match is FLAGGED for TWIZA, not │
 * │  refused — a same-name workshop in another souk is a real producer.   │
 * │  Only the same référenceur sending the same phone twice while the     │
 * │  first is still open is refused: that is a double click.              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Two confirmations are REQUIRED, because the sheet makes both the
 * référenceur's duty: « obtenir leur accord de mise en relation » and « ne
 * promettre ni référencement ni commande ». The system cannot see either; it
 * records that the référenceur said so, and when.
 *
 * Pure: no database, no PrestaShop.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Referral;

use Twiza\Solidarity\Domain\Cooperative\PartnerKind;

final class ReferralRules
{
    public const NAME_MIN = 3;
    public const NAME_MAX = 160;
    public const CRAFT_MAX = 160;
    public const LOCALITY_MAX = 120;
    public const CONTACT_MAX = 120;
    public const NOTE_MAX = 2000;
    public const REASON_MAX = 255;

    public const REFUSED_NAME = 'referral_name';
    public const REFUSED_KIND = 'referral_kind';
    public const REFUSED_CRAFT = 'referral_craft';
    public const REFUSED_LOCALITY = 'referral_locality';
    public const REFUSED_PHONE = 'referral_phone';
    public const REFUSED_CONTACT = 'referral_contact';
    public const REFUSED_NOTE = 'referral_note';
    public const REFUSED_CONSENT = 'referral_consent';
    public const REFUSED_NO_PROMISE = 'referral_no_promise';

    /* ADR-308 — the same file serves two roles: a référenceur REFERS a
       producer (its bonus), an agrégateur adds one to its NETWORK. */
    public const PURPOSE_REFERRAL = 'referral';
    public const PURPOSE_NETWORK = 'network';

    /** Which purpose a partner of this kind sends a file for, or '' when it sends none. */
    public static function purposeFor(string $kind): string
    {
        if ($kind === PartnerKind::REFERRER) {
            return self::PURPOSE_REFERRAL;
        }

        return $kind === PartnerKind::AGGREGATOR ? self::PURPOSE_NETWORK : '';
    }

    /** @return string[] the kinds a référenceur brings: people and places that MAKE */
    public static function kinds(): array
    {
        return [PartnerKind::ARTISAN, PartnerKind::PRODUCTION_UNIT, PartnerKind::ASSOCIATION];
    }

    /**
     * Why these fields do not make a file TWIZA can act on — one reason per
     * field, in form order; [] when they do.
     *
     * @param array<string, mixed> $f producer_name, producer_kind, craft, locality, phone, contact_name, note, consent, no_promise
     *
     * @return string[]
     */
    public static function refuse(array $f): array
    {
        $out = [];
        $len = static function ($v): int {
            return mb_strlen(trim((string) $v));
        };

        if ($len($f['producer_name'] ?? '') < self::NAME_MIN || $len($f['producer_name'] ?? '') > self::NAME_MAX) {
            $out[] = self::REFUSED_NAME;
        }

        if (!in_array((string) ($f['producer_kind'] ?? ''), self::kinds(), true)) {
            $out[] = self::REFUSED_KIND;
        }

        if ($len($f['craft'] ?? '') < 3 || $len($f['craft'] ?? '') > self::CRAFT_MAX) {
            $out[] = self::REFUSED_CRAFT;
        }

        if ($len($f['locality'] ?? '') < 2 || $len($f['locality'] ?? '') > self::LOCALITY_MAX) {
            $out[] = self::REFUSED_LOCALITY;
        }

        if (self::normalisePhone((string) ($f['phone'] ?? '')) === '') {
            $out[] = self::REFUSED_PHONE;
        }

        if ($len($f['contact_name'] ?? '') > self::CONTACT_MAX) {
            $out[] = self::REFUSED_CONTACT;
        }

        if ($len($f['note'] ?? '') > self::NOTE_MAX) {
            $out[] = self::REFUSED_NOTE;
        }

        if (empty($f['consent'])) {
            $out[] = self::REFUSED_CONSENT;
        }

        if (empty($f['no_promise'])) {
            $out[] = self::REFUSED_NO_PROMISE;
        }

        return $out;
    }

    /**
     * A Moroccan phone in one form: ten digits starting 05, 06 or 07.
     * « +212 6 12 34 56 78 », « 00212612345678 » and « 0612-345678 » are the
     * same number; anything else is '' — refused, not guessed.
     */
    public static function normalisePhone(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', $raw);

        if (strpos($digits, '00212') === 0) {
            $digits = '0' . substr($digits, 5);
        } elseif (strpos($digits, '212') === 0 && strlen($digits) === 12) {
            $digits = '0' . substr($digits, 3);
        }

        return preg_match('/^0[5-7]\d{8}$/', $digits) === 1 ? $digits : '';
    }

    /** A name as a comparison key: lower case, letters and digits only (any script). */
    public static function nameKey(string $name): string
    {
        $name = mb_strtolower(trim($name));

        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', $name);
    }

    /** The name in its place — two workshops of one name in two towns are two producers. */
    public static function placeKey(string $name, string $locality): string
    {
        $n = self::nameKey($name);
        $l = self::nameKey($locality);

        return $n === '' || $l === '' ? '' : hash('sha256', $n . '|' . $l);
    }

    /** @return array<string, string> the sentence a partner reads for each refusal */
    public static function refusalLabels(): array
    {
        return [
            self::REFUSED_NAME => 'Give the producer\'s name (3 to 160 characters).',
            self::REFUSED_KIND => 'Say what kind of producer it is.',
            self::REFUSED_CRAFT => 'Say what the producer makes.',
            self::REFUSED_LOCALITY => 'Say where the producer works.',
            self::REFUSED_PHONE => 'Give a Moroccan phone number where TWIZA can reach the producer (06…, 07… or 05…).',
            self::REFUSED_CONTACT => 'The contact name is too long.',
            self::REFUSED_NOTE => 'The note is too long (2000 characters at most).',
            self::REFUSED_CONSENT => 'Confirm that the producer agreed to be introduced to TWIZA.',
            self::REFUSED_NO_PROMISE => 'Confirm that you promised the producer neither a listing nor an order.',
        ];
    }
}
