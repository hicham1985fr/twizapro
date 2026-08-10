<?php
/**
 * TWIZA Solidarity — everything the cooperative space is allowed to say.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT TAKES A RESOLVED CONTEXT, NOT AN IDENTIFIER.                        │
 * │                                                                         │
 * │  `build(CooperativeContext $context)` — there is no overload that takes │
 * │  an int, so no caller can pass one that came from a request. A refused  │
 * │  context returns an empty view, not an exception and not a partial one. │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE SHAPE THE BRIEF ASKED FOR: context → scoped query → result. Never
 * request id → repository → controller checks afterwards.
 *
 * DATA MINIMISATION IS DECIDED HERE, ONCE
 *
 * The template renders what this returns and nothing else, so "what may a
 * cooperative see" is one file rather than a habit spread over markup. Every
 * field is classified in `SSP2_PRIVACY.md`; the ones that are not here are the
 * answer to that question, not an oversight.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Access;

use Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Offer\OfferEligibility;
use Twiza\Solidarity\Domain\Offer\OfferStatus;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeSpaceRepository;

final class CooperativeSpaceReadModel
{
    /** @var CooperativeSpaceRepository */
    private $repository;

    public function __construct(?CooperativeSpaceRepository $repository = null)
    {
        $this->repository = $repository ?: new CooperativeSpaceRepository();
    }

    /**
     * The whole read-only view, or an empty one.
     *
     * @return array<string, mixed>
     */
    public function build(CooperativeContext $context, int $idLang): array
    {
        /* The policy decides, not this class. Asking it keeps one answer to
           "may this actor look at this", even when the answer is obvious. */
        $mayReadProfile = CooperativeAccessPolicy::mayRead(
            $context, OwnedResource::COOPERATIVE, $context->idCooperative());

        if (!$context->isGranted() || !$mayReadProfile['allowed']) {
            return self::empty();
        }

        $id = CooperativeAccessPolicy::scopeValue($context);

        if ($id < 1) {
            return self::empty();
        }

        $profile = $this->repository->profile($id, $idLang);

        if ($profile === null) {
            /* The context resolved but the cooperative is gone. Fail closed and
               say nothing rather than render half a page. */
            return self::empty();
        }

        $offers = $this->repository->offers($id, $idLang);

        return [
            'granted' => true,
            'identity' => $this->identity($profile),
            'membership' => [
                'role' => $context->role(),
                'is_owner' => $context->isOwner(),
            ],
            'offers' => $this->offerView($offers),
            'stock' => $this->repository->stockSummary($id),
            'team' => $this->repository->teamSummary($id),
            'capabilities' => self::capabilities(),
        ];
    }

    /* ═══════════════════════ Sections ═══════════════════════ */

    /**
     * @param array<string, mixed> $profile
     *
     * @return array<string, mixed>
     */
    private function identity(array $profile): array
    {
        $display = (string) ($profile['display_name'] ?? '');

        return [
            'code' => (string) $profile['code'],
            'name' => $display !== '' ? $display : (string) $profile['display_name_fallback'],
            'legal_name' => (string) $profile['legal_name'],
            'region' => (string) ($profile['region_name'] ?? ''),
            'province' => (string) ($profile['province_name'] ?? ''),
            'city' => (string) ($profile['city_name'] ?? ''),
            'status' => (string) $profile['status'],
            'verification_status' => (string) $profile['verification_status'],
            'active' => (int) $profile['active'] === 1,
            'member_since' => (string) $profile['created_at'],
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     *
     * @return array<string, mixed>
     */
    private function offerView(array $rows): array
    {
        $byStatus = array_fill_keys(OfferStatus::all(), 0);
        $lines = [];
        $supplyReady = 0;

        foreach ($rows as $row) {
            $status = (string) $row['status'];

            if (array_key_exists($status, $byStatus)) {
                ++$byStatus[$status];
            }

            /* Two DIFFERENT claims, kept apart on purpose.

               `status` / `eligibility_status` are what TWIZA has RECORDED.
               `supply_ready` is whether this offer could actually serve a
               customer right now — which additionally requires the catalogue
               product to be active.

               The domain still ignores `product.active` (ADR-208, SSP-3). Until
               it does not, showing the recorded value alone would tell a
               cooperative it can supply a product TWIZA has withdrawn. This is
               a read-side correction of a false statement, not the domain fix. */
            $productActive = $row['product_active'] !== null && (int) $row['product_active'] === 1;

            $ready = $productActive
                && (int) $row['active'] === 1
                && $status === OfferStatus::APPROVED
                && (string) $row['eligibility_status'] === OfferEligibility::ELIGIBLE;

            if ($ready) {
                ++$supplyReady;
            }

            $lines[] = [
                'code' => (string) $row['code'],
                'product_name' => (string) ($row['product_name'] ?? ''),
                'product_missing' => $row['product_name'] === null,
                'product_withdrawn' => !$productActive,
                'purchase_price' => (float) $row['purchase_price'],
                'currency' => (string) $row['currency_iso'],
                'supply_mode' => (string) $row['default_supply_mode'],
                'preparation_days_min' => (int) $row['preparation_days_min'],
                'preparation_days_max' => (int) $row['preparation_days_max'],
                'capacity_quantity' => $row['production_capacity_quantity'] === null
                    ? null : (int) $row['production_capacity_quantity'],
                'capacity_period' => (string) ($row['production_capacity_period'] ?? ''),
                'status' => $status,
                'eligibility_status' => (string) $row['eligibility_status'],
                'active' => (int) $row['active'] === 1,
                'supply_ready' => $ready,
                'updated_at' => (string) $row['updated_at'],
            ];
        }

        return [
            'total' => count($lines),
            'by_status' => $byStatus,
            'supply_ready' => $supplyReady,
            'lines' => $lines,
        ];
    }

    /**
     * What this space can and cannot do yet, stated rather than implied.
     *
     * A greyed-out button is a promise; a sentence is a fact. SSP-2 ships
     * sentences, and the phase that ships the capability replaces the sentence
     * with the control.
     *
     * @return array<int, array{key: string, available: bool, phase: string}>
     */
    public static function capabilities(): array
    {
        return [
            ['key' => 'view_profile', 'available' => true, 'phase' => 'SSP-2'],
            ['key' => 'view_offers', 'available' => true, 'phase' => 'SSP-2'],
            ['key' => 'edit_offers', 'available' => false, 'phase' => 'SSP-3'],
            ['key' => 'propose_products', 'available' => false, 'phase' => 'SSP-5'],
            ['key' => 'view_orders', 'available' => false, 'phase' => 'SSP-6'],
            ['key' => 'view_earnings', 'available' => false, 'phase' => 'SSP-7'],
        ];
    }

    /** @return array<string, mixed> */
    private static function empty(): array
    {
        return [
            'granted' => false,
            'identity' => [],
            'membership' => [],
            'offers' => ['total' => 0, 'by_status' => [], 'supply_ready' => 0, 'lines' => []],
            'stock' => ['units' => 0, 'batches' => 0, 'locations' => 0],
            'team' => ['total' => 0, 'owners' => 0, 'operators' => 0],
            'capabilities' => self::capabilities(),
        ];
    }
}
