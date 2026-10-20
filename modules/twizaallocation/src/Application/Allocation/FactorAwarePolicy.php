<?php
/**
 * TWIZA Allocation — a composed policy that reads TWIZA's factors as it runs (ADR-344 step 6).
 *
 * The engine is pure and takes the factor values it is given. The allocator
 * calls choose() with the candidates of one demand, so the values are read
 * here, for exactly those partners, at the moment of the decision — the
 * same values the replay (step 5) reads.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Application\Allocation;

use Twiza\Allocation\Domain\Policy\Builder\DefinedPolicy;
use Twiza\Allocation\Domain\Policy\Builder\PolicyDefinition;
use Twiza\Allocation\Domain\Policy\Builder\PolicyEngine;
use Twiza\Allocation\Domain\Policy\V1\AllocationCandidate;
use Twiza\Allocation\Domain\Policy\V1\AllocationOpportunity;
use Twiza\Allocation\Infrastructure\Persistence\FactorRepository;

final class FactorAwarePolicy
{
    /** @var PolicyDefinition */
    private $definition;

    /** @var FactorRepository */
    private $factors;

    public function __construct(PolicyDefinition $definition, FactorRepository $factors)
    {
        $this->definition = $definition;
        $this->factors = $factors;
    }

    /**
     * @param AllocationCandidate[] $candidates
     *
     * @return array<string, mixed>
     */
    public function choose(array $candidates, AllocationOpportunity $opportunity): array
    {
        $ids = [];

        foreach ($candidates as $c) {
            $ids[] = (int) $c->cooperativeId;
        }

        return (new DefinedPolicy($this->definition, $this->factors->context($ids)))->choose($candidates, $opportunity);
    }

    public function identity(): string
    {
        return $this->definition->identity();
    }

    public function version(): string
    {
        return PolicyEngine::VERSION;
    }

    /** @return array<string, mixed> */
    public function parameters(): array
    {
        return $this->definition->toArray();
    }
}
