<?php
/**
 * TWIZA Allocation — the policy in force for one demand, ready to run (ADR-344 step 6).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  WHAT THE OWNER ACTIVATED, OR NOTHING.                                 │
 * │                                                                        │
 * │  The operational allocator asks this which policy applies to a        │
 * │  demand (PolicyResolver, through ScopeMatch). The answer carries the   │
 * │  identity the policy must have when it runs; the allocator refuses     │
 * │  when the two differ, as it always has.                                │
 * │                                                                        │
 * │  SOLIDARITY_V1 keeps running as the frozen code it has always been:    │
 * │  a version that carries the legacy identity is run by                  │
 * │  SolidarityV1Policy itself, not by the engine, and is held to its      │
 * │  legacy identity. Every other version runs through the engine and is   │
 * │  held to the identity fixed when it was published. A definition that   │
 * │  no longer matches its identity is refused, never repaired.            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Application\Allocation;

use Twiza\Allocation\Domain\Policy\Builder\CriterionCatalogue;
use Twiza\Allocation\Domain\Policy\Builder\PolicyDefinition;
use Twiza\Allocation\Domain\Policy\Builder\PolicyResolver;
use Twiza\Allocation\Domain\Policy\Builder\V1Definition;
use Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy;
use Twiza\Allocation\Infrastructure\Persistence\FactorRepository;
use Twiza\Allocation\Infrastructure\Persistence\PolicyRepository;

final class ActivePolicySource
{
    public const NO_POLICY = 'REFUSED.NO_POLICY_IN_FORCE';
    public const DRIFTED = 'REFUSED.POLICY_IDENTITY_DRIFTED';

    /** @var PolicyRepository */
    private $policies;

    /** @var FactorRepository */
    private $factors;

    /** @var callable(int): int[] */
    private $categoriesOf;

    public function __construct(?PolicyRepository $policies = null, ?FactorRepository $factors = null, ?callable $categoriesOf = null)
    {
        $this->policies = $policies ?: new PolicyRepository();
        $this->factors = $factors ?: new FactorRepository();
        $this->categoriesOf = $categoriesOf ?: static function (int $idProduct): array {
            return array_map('intval', (array) \Product::getProductCategories($idProduct));
        };
    }

    /**
     * @param array<string, mixed> $opportunity a ts_allocation_opportunity row
     *
     * @return array{policy: ?object, expected: string, version: int, refusal: string}
     */
    public function forOpportunity(array $opportunity): array
    {
        $idProduct = (int) ($opportunity['id_product'] ?? 0);
        $when = (string) (($opportunity['demand_seen_at'] ?? '') ?: ($opportunity['created_at'] ?? '') ?: date('Y-m-d H:i:s'));
        $active = $this->policies->activeVersions();
        $scopes = [];

        foreach ($active as $row) {
            $scopes[(int) $row['id_ts_allocation_policy']] = $this->policies->scopes((int) $row['id_ts_allocation_policy']);
        }

        return self::build(PolicyResolver::choose($active, $scopes, $idProduct, ($this->categoriesOf)($idProduct), $when), $this->factors);
    }

    /**
     * The factors a version in force reads: changing one of their values
     * changes what an active policy decides, so it is the owner's (owner,
     * 2026-10-20).
     *
     * @return string[] factor codes
     */
    public function factorCodesInForce(): array
    {
        $codes = [];

        foreach ($this->policies->activeVersions() as $row) {
            $data = json_decode((string) $row['definition'], true);

            if (!is_array($data) || PolicyDefinition::errors($data) !== []) {
                continue;
            }

            foreach (PolicyDefinition::fromArray($data)->criteria() as $criterion) {
                if (strpos($criterion, CriterionCatalogue::FACTOR_PREFIX) === 0) {
                    $codes[substr($criterion, strlen(CriterionCatalogue::FACTOR_PREFIX))] = true;
                }
            }
        }

        return array_keys($codes);
    }

    /**
     * @param array<string, mixed>|null $version
     *
     * @return array{policy: ?object, expected: string, version: int, refusal: string}
     */
    public static function build(?array $version, FactorRepository $factors): array
    {
        if ($version === null) {
            return ['policy' => null, 'expected' => '', 'version' => 0, 'refusal' => self::NO_POLICY];
        }

        $id = (int) $version['id_ts_allocation_policy_version'];
        $refused = ['policy' => null, 'expected' => '', 'version' => $id, 'refusal' => self::DRIFTED];
        $legacy = trim((string) ($version['legacy_identity'] ?? ''));

        if ($legacy !== '') {
            /* The frozen code, held to the identity the owner froze — and only
               while the stored definition is still SOLIDARITY_V1's. */
            if ((string) $version['identity'] !== V1Definition::from()->identity()) {
                return $refused;
            }

            return ['policy' => new SolidarityV1Policy(), 'expected' => $legacy, 'version' => $id, 'refusal' => ''];
        }

        $data = json_decode((string) $version['definition'], true);

        if (!is_array($data) || PolicyDefinition::errors($data) !== []) {
            return $refused;
        }

        $definition = PolicyDefinition::fromArray($data);

        if ($definition->identity() !== (string) $version['identity']) {
            return $refused;
        }

        return ['policy' => new FactorAwarePolicy($definition, $factors), 'expected' => (string) $version['identity'],
            'version' => $id, 'refusal' => ''];
    }
}
