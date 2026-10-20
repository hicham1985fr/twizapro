<?php
/**
 * TWIZA Allocation — a composed policy, wearing the shape the runners expect.
 *
 * SimulationRun and ShadowRunner take any policy with choose(), identity()
 * and parameters(), as SolidarityV1Policy has. This gives a definition that
 * shape, so a draft can be simulated and shadowed exactly where V1 is
 * (steps 2 and 5), and so the two can be compared on the same inputs.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Domain\Policy\Builder;

use Twiza\Allocation\Domain\Policy\V1\AllocationCandidate;
use Twiza\Allocation\Domain\Policy\V1\AllocationOpportunity;

final class DefinedPolicy
{
    /** @var PolicyDefinition */
    private $definition;

    /** @var PolicyContext */
    private $context;

    /** @var PolicyEngine */
    private $engine;

    public function __construct(PolicyDefinition $definition, ?PolicyContext $context = null)
    {
        $this->definition = $definition;
        $this->context = $context ?? PolicyContext::none();
        $this->engine = new PolicyEngine();
    }

    /**
     * @param AllocationCandidate[] $candidates
     *
     * @return array{winner: ?AllocationCandidate, reasons: string[], trace: array<int, array<string, mixed>>, policy: string}
     */
    public function choose(array $candidates, AllocationOpportunity $opportunity): array
    {
        return $this->engine->choose($this->definition, $candidates, $opportunity, $this->context);
    }

    public function version(): string
    {
        return PolicyEngine::VERSION;
    }

    public function identity(): string
    {
        return $this->definition->identity();
    }

    /** @return array<string, mixed> */
    public function parameters(): array
    {
        return $this->definition->toArray();
    }

    public function definition(): PolicyDefinition
    {
        return $this->definition;
    }
}
