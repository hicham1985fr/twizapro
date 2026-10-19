<?php
/**
 * TWIZA Solidarity — one observed opportunity plus its candidate universe.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A COMPLETE GOVERNED SNAPSHOT, SO THE POLICY NEED NOT READ ANYTHING.   │
 * │                                                                        │
 * │  Everything P17-E3 must know to run Solidarity V1 is here. The policy  │
 * │  stays pure: no database, no repositories, no PrestaShop context, no   │
 * │  clock, no randomness. If a policy ever needs a fact this snapshot     │
 * │  lacks, the fix is to load it HERE, never to reach out from there.     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * ZERO, ONE AND MANY ARE ALL VALID
 *
 * An empty candidate set is a legitimate answer, not a failure and not an
 * invitation to invent a fallback. It is also the state of every opportunity
 * this shop has observed so far. One candidate is equally valid, and the
 * snapshot does not manufacture competition to make a policy look busy.
 *
 * THE IDENTITY IS THE OBSERVER'S, NOT A NEW ONE
 *
 * `opportunityId` and `operationKey` come from `ts_allocation_opportunity` as
 * the observation system already wrote them. E2 does not mint a competing
 * opportunity identity — the observer is the authoritative writer and this is
 * a reader.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Allocation;

final class OpportunityInput
{
    /** @var int `ts_allocation_opportunity.id_ts_allocation_opportunity` */
    private $opportunityId;

    /** @var string the observer's idempotency key */
    private $operationKey;

    /** @var int */
    private $productId;

    /** @var int */
    private $productAttributeId;

    /** @var int */
    private $requestedQuantity;

    /** @var int|null resolved customer region, or null = UNKNOWN */
    private $customerRegion;

    /** @var int|null */
    private $customerProvince;

    /** @var int|null */
    private $customerCity;

    /** @var CandidateSnapshot[] */
    private $candidates;

    /** @var string[] snapshot-level reason codes */
    private $reasons;

    /** @var string */
    private $provenance;

    /**
     * @param CandidateSnapshot[] $candidates
     * @param string[]            $reasons
     */
    public function __construct(
        int $opportunityId,
        string $operationKey,
        int $productId,
        int $productAttributeId,
        int $requestedQuantity,
        ?int $customerRegion,
        ?int $customerProvince,
        ?int $customerCity,
        array $candidates,
        array $reasons = [],
        string $provenance = CandidateReason::SOURCE_NATURAL
    ) {
        $seen = [];

        foreach ($candidates as $candidate) {
            if (!$candidate instanceof CandidateSnapshot) {
                throw new \InvalidArgumentException('Candidates must be CandidateSnapshot.');
            }

            /* ONE COOPERATIVE, ONE CANDIDATE. Enforced here as well as in the
               materialiser, because a duplicate arriving by any path would
               hand that cooperative two chances at every comparison. */
            if (isset($seen[$candidate->cooperativeId()])) {
                throw new \InvalidArgumentException(
                    'Cooperative ' . $candidate->cooperativeId() . ' appears twice. The '
                    . 'fairness identity is the cooperative; offers are collapsed before '
                    . 'this point.');
            }

            $seen[$candidate->cooperativeId()] = true;
        }

        $this->opportunityId = $opportunityId;
        $this->operationKey = $operationKey;
        $this->productId = $productId;
        $this->productAttributeId = $productAttributeId;
        $this->requestedQuantity = $requestedQuantity;
        $this->customerRegion = $customerRegion;
        $this->customerProvince = $customerProvince;
        $this->customerCity = $customerCity;

        /* Ordered by cooperative id so the set is reproducible. This is a
           STABLE ORDER and not a preference: the policy's own tie-break
           decides between equals, and a diagnostic proves no stage reads
           position. */
        usort($candidates, static function (CandidateSnapshot $a, CandidateSnapshot $b): int {
            return $a->cooperativeId() <=> $b->cooperativeId();
        });

        $this->candidates = array_values($candidates);
        $this->reasons = array_values($reasons);
        $this->provenance = $provenance;
    }

    public function opportunityId(): int
    {
        return $this->opportunityId;
    }

    public function operationKey(): string
    {
        return $this->operationKey;
    }

    public function productId(): int
    {
        return $this->productId;
    }

    public function productAttributeId(): int
    {
        return $this->productAttributeId;
    }

    public function requestedQuantity(): int
    {
        return $this->requestedQuantity;
    }

    public function customerRegion(): ?int
    {
        return $this->customerRegion;
    }

    public function customerProvince(): ?int
    {
        return $this->customerProvince;
    }

    public function customerCity(): ?int
    {
        return $this->customerCity;
    }

    /** @return CandidateSnapshot[] every cooperative considered, eligible or not */
    public function all(): array
    {
        return $this->candidates;
    }

    /** @return CandidateSnapshot[] those that passed every hard rule */
    public function eligible(): array
    {
        return array_values(array_filter($this->candidates,
            static function (CandidateSnapshot $c): bool {
                return $c->isEligible();
            }));
    }

    /** @return CandidateSnapshot[] */
    public function excluded(): array
    {
        return array_values(array_filter($this->candidates,
            static function (CandidateSnapshot $c): bool {
                return !$c->isEligible();
            }));
    }

    public function eligibleCount(): int
    {
        return count($this->eligible());
    }

    /**
     * Which of 0 / 1 / N this snapshot is.
     *
     * A named question because all three are first-class results and a caller
     * that treats zero as an error will eventually invent a fallback.
     */
    public function cardinality(): string
    {
        $n = $this->eligibleCount();

        return $n === 0 ? 'ZERO' : ($n === 1 ? 'ONE' : 'MANY');
    }

    /** @return string[] */
    public function reasons(): array
    {
        return $this->reasons;
    }

    public function provenance(): string
    {
        return $this->provenance;
    }

    public function isSynthetic(): bool
    {
        return $this->provenance === CandidateReason::SOURCE_SYNTHETIC;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'opportunity' => $this->opportunityId,
            'operation_key' => $this->operationKey,
            'product' => $this->productId,
            'attribute' => $this->productAttributeId,
            'quantity' => $this->requestedQuantity,
            'customer_region' => $this->customerRegion,
            'customer_province' => $this->customerProvince,
            'customer_city' => $this->customerCity,
            'cardinality' => $this->cardinality(),
            'eligible' => $this->eligibleCount(),
            'considered' => count($this->candidates),
            'reasons' => $this->reasons,
            'provenance' => $this->provenance,
            'candidates' => array_map(static function (CandidateSnapshot $c): array {
                return $c->toArray();
            }, $this->candidates),
        ];
    }
}
