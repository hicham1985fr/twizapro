<?php
/**
 * TWIZA Universe — what a module that owns partners answers.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE PARTNERS ARE NOT THIS MODULE'S. They are twizasolidarity's, and   │
 * │  this module used to read its tables to know two things. It asks now: │
 * │                                                                        │
 * │   · WHAT THE PUBLIC SUPPLY IS, AND WHERE IT STANDS — for the           │
 * │     membership rule (ADR-331 step 3). Which offer counts, which        │
 * │     partner is public and where a partner stands are the owner's       │
 * │     rules, applied by the owner before it answers;                     │
 * │   · WHAT IT KEEPS IN A PLACE — so a region, a province or a city is    │
 * │     never deleted from under a partner or a sales point.               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * A provider is returned from the hook `actionTwizaUniversePartners`
 * (Partners::HOOK).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Extension;

if (!defined('_PS_VERSION_')) {
    exit;
}

interface PartnerProvider
{
    /**
     * One row per (product, partner) of an offer that counts, from a partner
     * a customer may see, with where that partner stands. 0 = not known.
     *
     * @return array<int, array{id_product: int, id_partner: int, partner: string, id_region: int, id_province: int, id_city: int}>
     */
    public function supply(): array;

    /**
     * Every partner a customer may see, offer or not, with where it stands —
     * a place page counts its partners, it never names one.
     *
     * @return array<int, array{id_partner: int, id_region: int, id_province: int, id_city: int}>
     */
    public function partners(): array;

    /**
     * What this module keeps in one place, by a label the geography screen
     * already knows (« cooperatives », « sales_points »): label => count.
     *
     * @param string $level region | province | city
     *
     * @return array<string, int>
     */
    public function usage(string $level, int $idPlace): array;
}
