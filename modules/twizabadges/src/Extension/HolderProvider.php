<?php
/**
 * TWIZA Badges — what another module tells this one about the things it owns.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS MODULE KNOWS PRODUCTS AND CATEGORIES, AND NOTHING ELSE (ADR-327). │
 * │                                                                         │
 * │  A partner is twizasolidarity's. When a badge is held by a partner, or  │
 * │  states who MADE a product, the answer comes from the module that owns  │
 * │  partners, through this interface — returned from the hook              │
 * │  `actionTwizaBadgesProviders`. twizasolidarity depends on twizabadges;  │
 * │  never the reverse. With no provider, a partner holder simply cannot    │
 * │  be resolved, and a maker badge is drawn as before the gate existed.    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Badges\Extension;

if (!defined('_PS_VERSION_')) {
    exit;
}

interface HolderProvider
{
    /**
     * The holder types this provider owns, with where each one lives.
     *
     * @return array<string, array{table: string, key: string}> type => table (no prefix), primary key
     */
    public function holderTypes(): array;

    /**
     * The names an employee reads for these holders, in this language.
     *
     * @param int[] $ids
     *
     * @return array<int, string> id => label
     */
    public function labels(string $type, array $ids, int $idLang): array;

    /**
     * May a badge that states WHO MADE the object be drawn on these
     * products? A product absent from the answer is not this provider's
     * concern, and is drawn.
     *
     * @param int[] $productIds
     *
     * @return array<int, bool> product id => may draw
     */
    public function mayDrawMakerBadges(array $productIds): array;

    /**
     * Why a verification of this assignment must be refused, or ''.
     *
     * @param array<string, mixed> $badge the catalogue row
     */
    public function refuseMakerClaim(array $badge, string $entityType, int $entityId): string;
}
