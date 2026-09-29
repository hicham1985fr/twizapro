<?php
/**
 * TWIZA Solidarity — the problems a partner can report, by role (ADR-300).
 *
 * Every category is an obligation written in Profils Twiza.xlsx, on the
 * partner's side of the page:
 *
 *   producers   « signaler toute rupture ou difficulté », « informer TWIZA de
 *               tout changement de matière, procédé ou capacité », « respecter
 *               les volumes et délais », « corriger… les produits non
 *               conformes »
 *   places      « actualiser les stocks », « répondre des pertes ou dommages
 *               selon les conditions de garde »
 *
 * A REPORT CHANGES NOTHING BY ITSELF. A stockout reported does not withdraw
 * an offer and a loss reported does not move a stock row: TWIZA reads the
 * report and acts through the screens that own those facts. A partner that
 * could switch its own offer off from here would be deciding supply, which
 * SSP never lets a tenant do.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Messaging;

use Twiza\Solidarity\Domain\Cooperative\PartnerKind;

final class ReportType
{
    public const STOCKOUT = 'stockout';
    public const PRODUCTION_DIFFICULTY = 'production_difficulty';
    public const CAPACITY_CHANGE = 'capacity_change';
    public const QUALITY_ISSUE = 'quality_issue';
    public const DELAY = 'delay';
    public const RESTOCK_NEEDED = 'restock_needed';
    public const LOSS_OR_DAMAGE = 'loss_or_damage';
    public const OTHER = 'other';

    /** What a report may point at, beside its words. */
    public const RELATED_OFFER = 'offer';
    public const RELATED_SALES_POINT = 'sales_point';

    /** @return string[] */
    public static function all(): array
    {
        return [self::STOCKOUT, self::PRODUCTION_DIFFICULTY, self::CAPACITY_CHANGE,
            self::QUALITY_ISSUE, self::DELAY, self::RESTOCK_NEEDED, self::LOSS_OR_DAMAGE, self::OTHER];
    }

    /**
     * The categories one role may report. A référenceur holds no stock and
     * runs no place: « other » is the whole of its list, and that is honest.
     *
     * @return string[]
     */
    public static function forKind(string $kind): array
    {
        if (PartnerKind::supplies($kind)) {
            return [self::STOCKOUT, self::PRODUCTION_DIFFICULTY, self::CAPACITY_CHANGE,
                self::QUALITY_ISSUE, self::DELAY, self::OTHER];
        }

        if (PartnerKind::runsAPlace($kind)) {
            return [self::RESTOCK_NEEDED, self::LOSS_OR_DAMAGE, self::QUALITY_ISSUE, self::OTHER];
        }

        return [self::OTHER];
    }

    public static function isAllowedFor(?string $type, string $kind): bool
    {
        return $type !== null && in_array($type, self::forKind($kind), true);
    }

    /**
     * What a report by this role may name: one of its offers, or the point it
     * runs. Nothing for a référenceur.
     */
    public static function relatedTypeFor(string $kind): ?string
    {
        if (PartnerKind::supplies($kind)) {
            return self::RELATED_OFFER;
        }

        if (PartnerKind::runsAPlace($kind)) {
            return self::RELATED_SALES_POINT;
        }

        return null;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::STOCKOUT => 'Out of stock or unable to produce',
            self::PRODUCTION_DIFFICULTY => 'Difficulty in production or supply',
            self::CAPACITY_CHANGE => 'Change of capacity, material or process',
            self::QUALITY_ISSUE => 'Quality problem or non-conforming product',
            self::DELAY => 'Delay on a deadline',
            self::RESTOCK_NEEDED => 'Shelves need restocking',
            self::LOSS_OR_DAMAGE => 'Loss or damage',
            self::OTHER => 'Other',
        ];
    }
}
