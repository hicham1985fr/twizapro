<?php
/**
 * TWIZA Solidarity — a producer's specialities (ADR-318).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  WHAT A PRODUCER MAKES, BY CATALOGUE CATEGORY — DECLARED, THEN CHECKED.│
 * │                                                                        │
 * │  The owner (2026-10-01): a product is put out to the producers of its  │
 * │  speciality — a copper artisan is asked about copper, not about a rug; │
 * │  a production unit may have several. The speciality is a CATALOGUE     │
 * │  CATEGORY (owner's choice); the producer declares an addition or a     │
 * │  removal from its space and TWIZA approves it — only an approved one   │
 * │  counts (`ts_cooperative_category`). A product put out to a producer   │
 * │  outside its speciality is NOT refused: the employee is warned and     │
 * │  decides (owner's choice).                                             │
 * │                                                                        │
 * │  The match is as precise as the catalogue's categories: a broad one    │
 * │  (« Craft & Objects ») puts copper and pottery together.               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Pure.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Speciality;

use Twiza\Solidarity\Domain\Cooperative\PartnerKind;

final class SpecialityRules
{
    public const ADD = 'add';
    public const REMOVE = 'remove';

    public const SUBMITTED = 'submitted';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';
    public const WITHDRAWN = 'withdrawn';

    public const NOTE_MAX = 500;

    public const REFUSED_CATEGORY = 'category';
    public const REFUSED_ACTION = 'action';
    public const REFUSED_NOTE = 'note';
    public const REFUSED_STATE = 'state';

    /** Every partner that supplies declares what it supplies. */
    public static function declares(?string $kind): bool
    {
        return PartnerKind::supplies($kind);
    }

    /**
     * Why this declaration cannot be recorded, [] when it can.
     *
     * @param int[] $selectable the categories a speciality may name
     * @param int[] $held       the partner's approved specialities
     *
     * @return string[]
     */
    public static function refuse(string $action, int $idCategory, string $note, array $selectable, array $held): array
    {
        $out = [];

        if (!in_array($action, [self::ADD, self::REMOVE], true)) {
            $out[] = self::REFUSED_ACTION;
        } elseif (!in_array($idCategory, $selectable, true)
            && !($action === self::REMOVE && in_array($idCategory, $held, true))) {
            /* A held speciality can always be given back, even once its
               category has left the list (2026-10-15). */
            $out[] = self::REFUSED_CATEGORY;
        } elseif (($action === self::ADD) === in_array($idCategory, $held, true)) {
            /* Adding one held, or removing one not held, changes nothing. */
            $out[] = self::REFUSED_STATE;
        }

        if (mb_strlen(trim($note)) > self::NOTE_MAX) {
            $out[] = self::REFUSED_NOTE;
        }

        return $out;
    }

    /**
     * Does a producer's speciality cover a product? An empty speciality
     * covers nothing: an unknown is not a declaration.
     *
     * @param int[] $specialities approved category ids
     * @param int[] $productCategories the product's category ids
     */
    public static function covers(array $specialities, array $productCategories): bool
    {
        return array_intersect($specialities, $productCategories) !== [];
    }

    /** @return array<string, string> */
    public static function statusLabels(): array
    {
        return [
            self::SUBMITTED => 'Sent to TWIZA — to be checked',
            self::APPROVED => 'Approved',
            self::REJECTED => 'Not accepted',
            self::WITHDRAWN => 'Withdrawn',
        ];
    }

    /** @return array<string, string> */
    public static function actionLabels(): array
    {
        return [
            self::ADD => 'Add',
            self::REMOVE => 'Remove',
        ];
    }

    /** @return array<string, string> */
    public static function refusalLabels(): array
    {
        return [
            self::REFUSED_CATEGORY => 'Choose one of the categories listed.',
            self::REFUSED_ACTION => 'Choose whether to add or to remove the speciality.',
            self::REFUSED_STATE => 'That would change nothing: add a speciality you do not have, or remove one you have.',
            self::REFUSED_NOTE => 'The note is too long (500 characters at most).',
        ];
    }
}
