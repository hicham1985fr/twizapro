<?php
/**
 * TWIZA Solidarity — one cooperative's case for one opportunity, in the simulator.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  FAIRNESS IS COOPERATIVE-LEVEL. SUPPLY IS OFFER-LEVEL.                 │
 * │                                                                        │
 * │  A cooperative publishing two eligible offers for the same product     │
 * │  must not thereby acquire two fairness identities and two chances of   │
 * │  winning (§16). `fairnessIdentity()` returns the cooperative, and the  │
 * │  policy collapses candidates on it before comparing anything.          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Every fact arrives as a `FeatureValue`, so "this cooperative has made no
 * deliveries" and "we have never been able to measure its deliveries" cannot
 * arrive as the same number.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Domain\Policy\V1;

final class AllocationCandidate
{
    /** @var string */
    public $cooperativeId;

    /** @var string the specific offer — supply evidence, never a fairness identity */
    public $offerId;

    /** @var FeatureValue governed zero when the cooperative has never been allocated */
    public $assignments;

    /** @var FeatureValue governed zero when it has never been an eligible candidate */
    public $eligibleOpportunities;

    /** @var FeatureValue simulation seconds; abstains when there is no history */
    public $lastAllocatedAt;

    /** @var FeatureValue|null city, abstains when unresolved */
    public $city;

    /** @var FeatureValue */
    public $province;

    /** @var FeatureValue */
    public $region;

    /** @var FeatureValue declared, not measured — a promise, never a performance */
    public $declaredLeadTimeDays;

    /** @var FeatureValue units this offer can actually sell today */
    public $sellableQuantity;

    /** ADR-327 §4 — holds a preferring badge for this product (1/0); abstains when unknown. */
    public $badgePreference;

    public function __construct(
        string $cooperativeId,
        string $offerId,
        FeatureValue $assignments,
        FeatureValue $eligibleOpportunities,
        FeatureValue $lastAllocatedAt,
        FeatureValue $city,
        FeatureValue $province,
        FeatureValue $region,
        FeatureValue $declaredLeadTimeDays,
        FeatureValue $sellableQuantity,
        ?FeatureValue $badgePreference = null
    ) {
        $this->cooperativeId = $cooperativeId;
        $this->offerId = $offerId;
        $this->assignments = $assignments;
        $this->eligibleOpportunities = $eligibleOpportunities;
        $this->lastAllocatedAt = $lastAllocatedAt;
        $this->city = $city;
        $this->province = $province;
        $this->region = $region;
        $this->declaredLeadTimeDays = $declaredLeadTimeDays;
        $this->sellableQuantity = $sellableQuantity;
        $this->badgePreference = $badgePreference ?? FeatureValue::abstain();
    }

    /**
     * What fairness counts. The COOPERATIVE, never the offer.
     */
    public function fairnessIdentity(): string
    {
        return $this->cooperativeId;
    }

    /**
     * A convenience constructor for scenarios, so a test reads as a sentence.
     *
     * Nulls become abstentions and never zeros — which is the entire point,
     * so the mapping is done here once rather than at 25 scenario call sites
     * where one of them would eventually get it wrong.
     */
    public static function of(
        string $cooperativeId,
        int $assignments,
        int $eligibleOpportunities,
        ?int $lastAllocatedAt = null,
        ?string $city = null,
        ?string $province = null,
        ?string $region = null,
        ?int $declaredLeadTimeDays = null,
        ?int $sellableQuantity = null,
        ?string $offerId = null,
        bool $badgePreference = false
    ): self {
        $count = static function (int $n): FeatureValue {
            return $n === 0 ? FeatureValue::governedZero() : FeatureValue::measured($n);
        };
        $maybe = static function ($v): FeatureValue {
            return $v === null ? FeatureValue::abstain() : FeatureValue::measured($v);
        };

        return new self(
            $cooperativeId,
            $offerId ?? ($cooperativeId . '-OFFER-1'),
            $count($assignments),
            $count($eligibleOpportunities),
            $maybe($lastAllocatedAt),
            $maybe($city),
            $maybe($province),
            $maybe($region),
            $maybe($declaredLeadTimeDays),
            $maybe($sellableQuantity),
            $badgePreference ? FeatureValue::measured(1) : FeatureValue::governedZero()
        );
    }

    /**
     * A copy carrying updated allocation history.
     *
     * The policy never mutates a candidate it was given (§29); the RUNNER
     * builds the next round's candidates from the previous round's result.
     */
    public function withAllocation(int $at): self
    {
        $clone = clone $this;
        /* No fallback. These are platform-side counts and are never unknown,
           so `value()` throwing here is the correct outcome — a `: 0` would
           be a substituted measurement, and an unreachable one today is
           still one a later edit can reach. */
        $clone->assignments = FeatureValue::measured((int) $this->assignments->value() + 1);
        $clone->lastAllocatedAt = FeatureValue::measured($at);

        return $clone;
    }

    public function withEligibleOpportunity(): self
    {
        $clone = clone $this;
        $clone->eligibleOpportunities =
            FeatureValue::measured((int) $this->eligibleOpportunities->value() + 1);

        return $clone;
    }

    /** ADR-327 §4 — true only when MEASURED as holding a preferring badge. */
    public function isBadgePreferred(): bool
    {
        return $this->badgePreference->state() === FeatureValue::MEASURED && (int) $this->badgePreference->value() === 1;
    }
}
