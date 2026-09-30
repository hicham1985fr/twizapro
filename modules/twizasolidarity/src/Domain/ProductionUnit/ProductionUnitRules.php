<?php
/**
 * TWIZA Solidarity — what a production unit declares: its workshop, and the
 * lowest price it accepts per offer (ADR-314).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  TWO DECLARATIONS, EACH CHECKED BY AN EMPLOYEE BEFORE IT COUNTS.        │
 * │                                                                        │
 * │  Profils Twiza.xlsx, « Unité de production artisanale »:               │
 * │  « Déclarer l'atelier, les équipements et les personnes mobilisées »,  │
 * │  and « une tarification par volume peut être prévue sans descendre    │
 * │  sous le prix minimum accepté par l'unité ».                           │
 * │                                                                        │
 * │  The workshop is a declaration TWIZA verifies (a visit, a photo, a    │
 * │  call) — the latest VERIFIED one is what TWIZA relies on. The floor   │
 * │  already exists on the offer (`minimum_accepted_price`, 1.44.0) and   │
 * │  is enforced on every price save; the unit now PROPOSES it and an     │
 * │  employee applies it. A floor above the price in force is refused:    │
 * │  « I no longer accept this price » is a price revision, not a floor.  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Pure.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\ProductionUnit;

use Twiza\Solidarity\Domain\Cooperative\PartnerKind;

final class ProductionUnitRules
{
    public const SUBMITTED = 'submitted';
    public const WITHDRAWN = 'withdrawn';
    public const REJECTED = 'rejected';

    /** A workshop declaration TWIZA checked. */
    public const VERIFIED = 'verified';

    /** A floor declaration written onto the offer. */
    public const APPLIED = 'applied';

    /** Where the work is done. */
    public const PREMISES_OWNED = 'owned';
    public const PREMISES_RENTED = 'rented';
    public const PREMISES_SHARED = 'shared';
    public const PREMISES_HOME = 'home';

    public const TEXT_MAX = 1000;
    public const LOCALITY_MAX = 120;
    public const NOTE_MAX = 500;
    public const MAX_PEOPLE = 10000;
    public const MAX_SURFACE = 100000;

    public const REFUSED_LOCALITY = 'locality';
    public const REFUSED_PREMISES = 'premises';
    public const REFUSED_SURFACE = 'surface';
    public const REFUSED_EQUIPMENT = 'equipment';
    public const REFUSED_PEOPLE = 'people';
    public const REFUSED_WOMEN = 'women';
    public const REFUSED_PROCESSES = 'processes';
    public const REFUSED_OFFER = 'offer';
    public const REFUSED_FLOOR = 'floor';
    public const REFUSED_NOTE = 'note';

    /** @return string[] the kinds that declare — the sheet's « unité de production » */
    public static function kinds(): array
    {
        return [PartnerKind::PRODUCTION_UNIT];
    }

    public static function declares(?string $kind): bool
    {
        return in_array($kind, self::kinds(), true);
    }

    /** @return string[] */
    public static function premises(): array
    {
        return [self::PREMISES_OWNED, self::PREMISES_RENTED, self::PREMISES_SHARED, self::PREMISES_HOME];
    }

    /**
     * Why this workshop declaration cannot be recorded, [] when it can.
     *
     * @param array<string, mixed> $w locality, premises, surface, equipment, people, women, processes
     *
     * @return string[]
     */
    public static function refuseWorkshop(array $w): array
    {
        $out = [];
        $locality = trim((string) ($w['locality'] ?? ''));

        if (mb_strlen($locality) < 2 || mb_strlen($locality) > self::LOCALITY_MAX) {
            $out[] = self::REFUSED_LOCALITY;
        }

        if (!in_array((string) ($w['premises'] ?? ''), self::premises(), true)) {
            $out[] = self::REFUSED_PREMISES;
        }

        $surface = trim((string) ($w['surface'] ?? ''));

        if ($surface !== '' && (!ctype_digit($surface) || (int) $surface < 1 || (int) $surface > self::MAX_SURFACE)) {
            $out[] = self::REFUSED_SURFACE;
        }

        $equipment = trim((string) ($w['equipment'] ?? ''));

        if (mb_strlen($equipment) < 3 || mb_strlen($equipment) > self::TEXT_MAX) {
            $out[] = self::REFUSED_EQUIPMENT;
        }

        $people = trim((string) ($w['people'] ?? ''));
        $peopleOk = ctype_digit($people) && (int) $people >= 1 && (int) $people <= self::MAX_PEOPLE;

        if (!$peopleOk) {
            $out[] = self::REFUSED_PEOPLE;
        }

        $women = trim((string) ($w['women'] ?? ''));

        if ($women !== '' && (!ctype_digit($women) || ($peopleOk && (int) $women > (int) $people))) {
            $out[] = self::REFUSED_WOMEN;
        }

        if (mb_strlen(trim((string) ($w['processes'] ?? ''))) > self::TEXT_MAX) {
            $out[] = self::REFUSED_PROCESSES;
        }

        return $out;
    }

    /**
     * Why this floor declaration cannot be recorded, [] when it can. An
     * empty floor asks TWIZA to REMOVE the floor.
     *
     * @param array<string, mixed> $f id_offer, floor, note
     * @param int[] $offers the partner's approved offers
     *
     * @return string[]
     */
    public static function refuseFloor(array $f, array $offers): array
    {
        $out = [];

        if (!in_array((int) ($f['id_offer'] ?? 0), $offers, true)) {
            $out[] = self::REFUSED_OFFER;
        }

        if (self::floor((string) ($f['floor'] ?? '')) === null && trim((string) ($f['floor'] ?? '')) !== '') {
            $out[] = self::REFUSED_FLOOR;
        }

        if (mb_strlen(trim((string) ($f['note'] ?? ''))) > self::NOTE_MAX) {
            $out[] = self::REFUSED_NOTE;
        }

        return $out;
    }

    /**
     * A floor in dirhams: '' when the unit asks for none, the normalised
     * amount, or null when it is not a price.
     */
    public static function floor(string $raw): ?string
    {
        $raw = str_replace([',', ' '], ['.', ''], trim($raw));

        if ($raw === '') {
            return '';
        }

        return preg_match('/^\d{1,9}(\.\d{1,2})?$/', $raw) === 1 && (float) $raw > 0 ? $raw : null;
    }

    /** @return array<string, string> */
    public static function workshopStatusLabels(): array
    {
        return [
            self::SUBMITTED => 'Sent to TWIZA — to be checked',
            self::VERIFIED => 'Checked by TWIZA',
            self::REJECTED => 'Not accepted',
            self::WITHDRAWN => 'Withdrawn',
        ];
    }

    /** @return array<string, string> */
    public static function floorStatusLabels(): array
    {
        return [
            self::SUBMITTED => 'Sent to TWIZA',
            self::APPLIED => 'Applied to the offer',
            self::REJECTED => 'Not applied',
            self::WITHDRAWN => 'Withdrawn',
        ];
    }

    /** @return array<string, string> */
    public static function premisesLabels(): array
    {
        return [
            self::PREMISES_OWNED => 'Owned premises',
            self::PREMISES_RENTED => 'Rented premises',
            self::PREMISES_SHARED => 'Shared premises',
            self::PREMISES_HOME => 'At home',
        ];
    }

    /** @return array<string, string> */
    public static function refusalLabels(): array
    {
        return [
            self::REFUSED_LOCALITY => 'Give the place of the workshop (2 to 120 characters).',
            self::REFUSED_PREMISES => 'Say what kind of premises the workshop is.',
            self::REFUSED_SURFACE => 'Give the surface in square metres as a whole number, or leave it empty.',
            self::REFUSED_EQUIPMENT => 'List the main equipment (3 to 1000 characters).',
            self::REFUSED_PEOPLE => 'Give the number of people working in the workshop (a whole number, at least 1).',
            self::REFUSED_WOMEN => 'The number of women cannot be more than the number of people.',
            self::REFUSED_PROCESSES => 'The description of how you work is too long (1000 characters at most).',
            self::REFUSED_OFFER => 'Choose one of your approved offers.',
            self::REFUSED_FLOOR => 'Give the lowest price you accept, in dirhams, above zero — or leave it empty to remove it.',
            self::REFUSED_NOTE => 'The note is too long (500 characters at most).',
        ];
    }
}
