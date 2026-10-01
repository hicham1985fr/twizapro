<?php
/**
 * TWIZA Solidarity — who makes what an intermediary supplies, per offer, with
 * the proof of where it comes from (ADR-309).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A REVENDEUR NAMES THE MAKER OF EACH PRODUCT, AND SHOWS ITS PAPER.     │
 * │                                                                        │
 * │  Profils Twiza.xlsx: « identifier le véritable producteur », « justifier│
 * │  leur provenance et son droit de les vendre », « ne pas présenter      │
 * │  comme artisanale une production qui ne l'est pas ». The maker was one │
 * │  name per PARTNER (F1), which cannot name two workshops. Now each      │
 * │  offer carries its own maker and how it is made — written onto the    │
 * │  offer by an EMPLOYEE who has read the proof, never by the partner.   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Pure.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Offer;

final class MakerDeclaration
{
    public const HANDMADE = 'handmade';
    public const SEMI_HANDMADE = 'semi_handmade';
    public const INDUSTRIAL = 'industrial';

    public const SUBMITTED = 'submitted';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    public const NAME_MAX = 160;
    public const LOCALITY_MAX = 120;
    public const NOTE_MAX = 1000;

    /** Proof is a scan or a photo of a paper: no office file. */
    public const PROOF_TYPES = ['pdf', 'jpg', 'jpeg', 'png'];

    public const REFUSED_OFFER = 'offer';
    public const REFUSED_NAME = 'maker_name';
    public const REFUSED_LOCALITY = 'maker_locality';
    public const REFUSED_TYPE = 'production_type';
    public const REFUSED_PROOF = 'proof';
    public const REFUSED_NOTE = 'note';

    /* ADR-321 — an agrégateur names a producer of its network, never a free name. */
    public const REFUSED_NETWORK = 'network';

    /** @return string[] */
    public static function productionTypes(): array
    {
        return [self::HANDMADE, self::SEMI_HANDMADE, self::INDUSTRIAL];
    }

    /** @return string[] why these fields cannot be declared, [] when they can */
    public static function refuse(string $name, string $locality, string $type, string $note): array
    {
        $out = [];
        $len = mb_strlen(trim($name));

        if ($len < 3 || $len > self::NAME_MAX) {
            $out[] = self::REFUSED_NAME;
        }

        if (mb_strlen(trim($locality)) > self::LOCALITY_MAX) {
            $out[] = self::REFUSED_LOCALITY;
        }

        if (!in_array($type, self::productionTypes(), true)) {
            $out[] = self::REFUSED_TYPE;
        }

        if (mb_strlen(trim($note)) > self::NOTE_MAX) {
            $out[] = self::REFUSED_NOTE;
        }

        return $out;
    }

    /** @return array<string, string> */
    public static function typeLabels(): array
    {
        return [
            self::HANDMADE => 'Made by hand',
            self::SEMI_HANDMADE => 'Partly made by hand',
            self::INDUSTRIAL => 'Made by machine',
        ];
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            self::SUBMITTED => 'Being checked by TWIZA',
            self::APPROVED => 'Checked and recorded by TWIZA',
            self::REJECTED => 'Declined by TWIZA',
        ];
    }

    /** @return array<string, string> */
    public static function refusalLabels(): array
    {
        return [
            self::REFUSED_OFFER => 'Choose one of your offers.',
            self::REFUSED_NAME => 'Give the name of the workshop, artisan or producer that makes it (3 to 160 characters).',
            self::REFUSED_LOCALITY => 'The place is too long.',
            self::REFUSED_TYPE => 'Say how it is made.',
            self::REFUSED_PROOF => 'Attach the proof of where it comes from: an invoice or a purchase note, as PDF, JPG or PNG, 10 MB at most.',
            self::REFUSED_NETWORK => 'Choose the producer among those of your network that TWIZA verified.',
            self::REFUSED_NOTE => 'The note is too long (1000 characters at most).',
        ];
    }
}
