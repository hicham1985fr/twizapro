<?php
/**
 * TWIZA Solidarity — which cooperatives could supply this, in what order.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT RETURNS A LIST. IT ATTACHES NOTHING.                                │
 * │                                                                         │
 * │  Nothing in this file writes to a request. It answers "who could" and   │
 * │  explains the ranking; an employee reads that and decides. Choosing a   │
 * │  cooperative is choosing whose work gets bought, and no phase before    │
 * │  P17 has decided what fair means (ADR-145).                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Eligibility is checked, not assumed: the offer must be approved, eligible
 * and active, and so must its cooperative. An ineligible cooperative that
 * happened to rank first would be recommended by a screen that looked
 * authoritative.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Replenishment;

use Twiza\Solidarity\Domain\Offer\OfferLeadTime;
use Twiza\Solidarity\Domain\Replenishment\OfferSelectionPolicy;
use Twiza\Solidarity\Domain\Offer\OfferSupplyEligibility;

final class ReplenishmentOfferSelectionService
{
    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * Every eligible offer that could supply this line, ranked and explained.
     *
     * @return array<string, mixed>
     */
    public function recommend(int $idProduct, int $idProductAttribute, int $quantity): array
    {
        /* ADR-311 — a recommendation never names a demonstration partner; an
           employee may still choose one by hand (validateSelection). */
        $candidates = $this->eligibleOffers($idProduct, $idProductAttribute, true);

        if ($candidates === []) {
            return [
                'ok' => false,
                'code' => 'no_eligible_offer',
                'message' => 'No approved, eligible, active offer from an eligible cooperative can supply this.',
                'selected' => null,
                'alternatives' => [],
                'policy_version' => OfferSelectionPolicy::VERSION,
            ];
        }

        $ranked = OfferSelectionPolicy::rank($candidates, $idProductAttribute);
        $out = [];
        $rank = 0;

        foreach ($ranked as $offer) {
            ++$rank;
            $fallback = OfferSelectionPolicy::isFallback($offer, $idProductAttribute);

            $out[] = [
                'id_ts_cooperative_product_offer' => (int) $offer['id_ts_cooperative_product_offer'],
                'offer_code' => (string) $offer['code'],
                'id_ts_cooperative' => (int) $offer['id_ts_cooperative'],
                'cooperative_code' => (string) ($offer['cooperative_code'] ?? ''),
                'rank' => $rank,
                'is_product_level_fallback' => $fallback,
                'selection_reason' => OfferSelectionPolicy::reasonFor($offer, $idProductAttribute, $rank),
                'purchase_price' => (string) $offer['purchase_price'],
                'currency_iso' => (string) $offer['currency_iso'],
                'default_supply_mode' => (string) $offer['default_supply_mode'],
                'preparation_days_min' => OfferLeadTime::toStorage($offer['preparation_days_min'] ?? null),
                'preparation_days_max' => OfferLeadTime::toStorage($offer['preparation_days_max'] ?? null),
                'minimum_quantity' => (int) $offer['minimum_quantity'],
                'maximum_quantity' => $offer['maximum_quantity'] === null ? null : (int) $offer['maximum_quantity'],
                /* Informational. Never a refusal, never a reservation, and an
                   unstated capacity is UNKNOWN rather than zero (ADR-148). */
                'capacity' => OfferSelectionPolicy::capacityWarning($offer, $quantity),
                'below_offer_minimum' => $quantity < (int) $offer['minimum_quantity'],
            ];
        }

        return [
            'ok' => true,
            'code' => 'recommended',
            'selected' => $out[0],
            'alternatives' => array_slice($out, 1),
            'all' => $out,
            'policy_version' => OfferSelectionPolicy::VERSION,
            /* The word matters. A recommendation is not a decision, and a
               caller that treated it as one would be committing TWIZA to
               buying from a cooperative nobody chose. */
            'is_decision' => false,
            'requires_employee_confirmation' => true,
        ];
    }

    /**
     * Is this offer usable for this line, right now?
     *
     * Called again at approval, because eligibility can lapse between a draft
     * being prepared and somebody approving it (ADR-147).
     *
     * @return array{ok: bool, code: string, message: string}
     */
    public function validateSelection(int $idOffer, int $idProduct, int $idProductAttribute): array
    {
        $rows = $this->db->executeS(
            'SELECT o.*, c.`status` AS `cooperative_status`, c.`verification_status`,
                    c.`active` AS `cooperative_active`,
                    o.`active` AS `offer_active`,
                    o.`status` AS `offer_status`,
                    o.`eligibility_status` AS `offer_eligibility_status`,
                    c.`verification_status` AS `cooperative_verification_status`,
                    p.`id_product` AS `product_found`,
                    p.`active` AS `product_active`
             FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
             LEFT JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = o.`id_product`
             WHERE o.`id_ts_cooperative_product_offer` = ' . (int) $idOffer
        );

        if (!is_array($rows) || $rows === []) {
            return ['ok' => false, 'code' => 'offer_missing', 'message' => 'That offer no longer exists.'];
        }

        $offer = $rows[0];

        if ((int) $offer['id_product'] !== $idProduct) {
            return ['ok' => false, 'code' => 'offer_product_mismatch',
                'message' => 'That offer is for a different product.'];
        }

        /* An offer for combination 3 cannot serve combination 5. An offer for
           the product (0) MAY serve a combination, as an explicit fallback. */
        $offerAttribute = (int) $offer['id_product_attribute'];

        if ($offerAttribute !== 0 && $offerAttribute !== $idProductAttribute) {
            return ['ok' => false, 'code' => 'offer_combination_mismatch',
                'message' => 'That offer is for a different combination.'];
        }

        /* The FIFTH consumer of the same rule, and the one most easily missed:
           eligibility is revalidated here at approval time, because it can
           lapse between a draft being prepared and somebody approving it
           (ADR-147). It carried its own inline copy of the six conditions —
           and, like selection and availability, never looked at the catalogue.

           A request could therefore be APPROVED for a product TWIZA had
           withdrawn, even after selection began refusing it. One policy now
           answers both. */
        $decision = OfferSupplyEligibility::decide($offer);

        if (!$decision['eligible']) {
            /* The historical codes are preserved for the two families that
               already had one — a caller branching on them keeps working — and
               the catalogue reasons arrive under their own name rather than
               being flattened into "offer not eligible", which would send an
               operator to look at the wrong record. */
            $codes = [
                OfferSupplyEligibility::REASON_OFFER_INACTIVE => 'offer_not_eligible',
                OfferSupplyEligibility::REASON_OFFER_NOT_APPROVED => 'offer_not_eligible',
                OfferSupplyEligibility::REASON_OFFER_NOT_ELIGIBLE => 'offer_not_eligible',
                OfferSupplyEligibility::REASON_COOPERATIVE_INACTIVE => 'cooperative_not_eligible',
                OfferSupplyEligibility::REASON_COOPERATIVE_NOT_APPROVED => 'cooperative_not_eligible',
                OfferSupplyEligibility::REASON_COOPERATIVE_NOT_VERIFIED => 'cooperative_not_eligible',
            ];

            $messages = [
                'offer_not_eligible' => 'That offer is not approved, eligible and active.',
                'cooperative_not_eligible' => 'That cooperative is not approved, verified and active.',
                OfferSupplyEligibility::REASON_PRODUCT_MISSING => 'That offer\'s catalogue product no longer exists.',
                OfferSupplyEligibility::REASON_PRODUCT_INACTIVE => 'That offer\'s catalogue product is currently inactive, so it cannot be supplied.',
                OfferSupplyEligibility::REASON_INCOMPLETE_ROW => 'The offer could not be judged: a required fact was missing.',
            ];

            $code = $codes[$decision['reason']] ?? $decision['reason'];

            return ['ok' => false, 'code' => $code,
                'message' => $messages[$code] ?? 'That offer is not usable.'];
        }

        /* ADR-327 §4 — no new supply is asked of a partner that does not hold
           the certificate the product requires, valid. */
        $gate = \Twiza\Solidarity\Infrastructure\Badges\BadgesModule::supplierRefusal(
            (int) $offer['id_product'], (int) $offer['id_ts_cooperative']);

        if ($gate !== '') {
            return ['ok' => false, 'code' => 'badge_requirement_unmet', 'message' => $gate];
        }

        return ['ok' => true, 'code' => 'eligible', 'message' => 'The offer is usable.'];
    }

    /**
     * The commercial terms as they stand, for freezing onto an approved line.
     *
     * @return array<string, mixed>|null
     */
    public function quoteFor(int $idOffer): ?array
    {
        $rows = $this->db->executeS(
            'SELECT `purchase_price`, `currency_iso`, `default_supply_mode`,
                    `preparation_days_min`, `preparation_days_max`
             FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer`
             WHERE `id_ts_cooperative_product_offer` = ' . (int) $idOffer
        );

        if (!is_array($rows) || $rows === []) {
            return null;
        }

        return [
            'quoted_purchase_price' => (string) $rows[0]['purchase_price'],
            'quoted_currency_iso' => (string) $rows[0]['currency_iso'],
            'quoted_supply_mode' => (string) $rows[0]['default_supply_mode'],
            'quoted_preparation_days_min' => OfferLeadTime::toStorage($rows[0]['preparation_days_min'] ?? null),
            'quoted_preparation_days_max' => OfferLeadTime::toStorage($rows[0]['preparation_days_max'] ?? null),
        ];
    }

    /**
     * Eligible offers for a product line.
     *
     * A combination line accepts both its own offers and product-level ones;
     * the ranking puts the exact match first and flags the fallback.
     *
     * @return array<int, array<string, mixed>>
     */
    private function eligibleOffers(int $idProduct, int $idProductAttribute, bool $withoutDemo = false): array
    {
        $attributeClause = $idProductAttribute > 0
            ? ' AND o.`id_product_attribute` IN (0, ' . (int) $idProductAttribute . ')'
            : ' AND o.`id_product_attribute` = 0';

        /* The six eligibility conditions that used to be inline here are now
           `OfferSupplyEligibility`, which also applies the one this query never
           had: whether the catalogue product is still active.

           Replenishment asking a cooperative to supply a product TWIZA has
           withdrawn is the plainest form of the ADR-208 defect — it would put
           real goods in a van for something nobody can sell. SQL fetches the
           facts; the policy decides. */
        $rows = $this->db->executeS(
            'SELECT o.*, c.`code` AS `cooperative_code`,
                    o.`active` AS `offer_active`,
                    o.`status` AS `offer_status`,
                    o.`eligibility_status` AS `offer_eligibility_status`,
                    c.`active` AS `cooperative_active`,
                    c.`status` AS `cooperative_status`,
                    c.`verification_status` AS `cooperative_verification_status`,
                    p.`id_product` AS `product_found`,
                    p.`active` AS `product_active`
             FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
             JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
             LEFT JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = o.`id_product`
             WHERE o.`id_product` = ' . (int) $idProduct . $attributeClause
                . ($withoutDemo ? \Twiza\Solidarity\Domain\Cooperative\PublicVisibility::notDemoSql('c') : '')
        );

        return OfferSupplyEligibility::filter(is_array($rows) ? $rows : []);
    }
}
