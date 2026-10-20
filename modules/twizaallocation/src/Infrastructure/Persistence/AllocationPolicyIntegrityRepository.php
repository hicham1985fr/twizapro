<?php
/**
 * TWIZA Solidarity — is the V1 feature gate still a gate?
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE GATE IS ONLY WORTH ANYTHING IF IT CANNOT BE WALKED AROUND.        │
 * │                                                                        │
 * │  A registry and a set of invariants are ordinary PHP: nothing stops a  │
 * │  later phase from reading a refused feature directly, restoring a      │
 * │  weight table, or letting an eligibility rule rest on an unknown.      │
 * │  These checks fail loudly when it happens.                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * ADR-165 applies to every check below. This file necessarily names the very
 * feature codes it hunts for, so it exempts itself, the registry, the gate and
 * the specification by filename, and reads sources with comments stripped so a
 * docblock explaining a refusal is not mistaken for a policy consuming one.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Infrastructure\Persistence;

use Twiza\Allocation\Domain\Policy\AllocationFeature;
use Twiza\Allocation\Domain\Policy\FeatureAdmissibility;
use Twiza\Allocation\Domain\Policy\SolidarityAllocationPolicyV1;
use Twiza\Solidarity\Infrastructure\Source\ModuleSourceIndex;

final class AllocationPolicyIntegrityRepository
{
    private const SEVERITY_ERROR = 'error';
    private const SAMPLE_LIMIT = 5;
    private const TARGET = 'AdminTsAllocation';

    /** ADR-165: a scanner that names its own needles reports itself. */
    private const SELF = 'AllocationPolicyIntegrityRepository.php';

    /**
     * The three files that are ALLOWED to name a refused feature.
     *
     * The registry declares them, the gate resolves them and the specification
     * asks whether performance became available. Anywhere else, naming a
     * refused feature means something is reading it.
     */
    private const GOVERNANCE_FILES = [
        'AllocationFeature.php',
        'FeatureAdmissibility.php',
        'SolidarityAllocationPolicyV1.php',
        self::SELF,
    ];

    /** @var ModuleSourceIndex */
    private $source;

    public function __construct(?ModuleSourceIndex $source = null)
    {
        $this->source = $source ?? new ModuleSourceIndex();
    }

    /** @return array<int,array{key:string,severity:string,count:int,sample:string,target:string}> */
    public function runAll(): array
    {
        return [
            $this->invariantViolated(),
            $this->registrySourceDangling(),
            $this->hardFeatureRestsOnMeasurement(),
            $this->hardFeatureCouldAbstain(),
            $this->refusedFeatureConsumed(),
            $this->weightsIntroduced(),
            $this->policyBecameOperational(),
        ];
    }

    /* ═════════════════════ the declared invariants ═══════════════════════ */

    /**
     * Has any V1 invariant stopped holding?
     *
     * Asked from the list rather than one by one, so an invariant added later
     * is covered the moment it exists.
     */
    private function invariantViolated(): array
    {
        $bad = SolidarityAllocationPolicyV1::violatedInvariants();

        return $this->result('allocation_policy_invariant_violated', count($bad),
            implode(', ', array_slice($bad, 0, self::SAMPLE_LIMIT)));
    }

    /* ═════════════════════ the registry's own shape ══════════════════════ */

    /** Does a registered feature name a fact or a source that does not exist? */
    private function registrySourceDangling(): array
    {
        $bad = AllocationFeature::danglingSources();

        return $this->result('allocation_feature_dangling_source', count($bad),
            implode(', ', array_slice($bad, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Is an eligibility constraint resting on measured behaviour?
     *
     * It must not. A hard constraint reading a behavioural fact would refuse
     * every cooperative on its first day for having no record — the cold-start
     * trap in its most damaging form, because it looks like a working rule.
     */
    private function hardFeatureRestsOnMeasurement(): array
    {
        $bad = AllocationFeature::hardFeaturesRestingOnFacts();

        return $this->result('allocation_hard_feature_rests_on_measurement', count($bad),
            implode(', ', array_slice($bad, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Could an eligibility decision be made by an unknown?
     *
     * Abstention is a legitimate answer for a ranking signal and never for a
     * constraint: "we do not know whether this cooperative may serve" has no
     * safe reading other than refusal, and encoding that would let a missing
     * profile field silently exclude a seller.
     */
    private function hardFeatureCouldAbstain(): array
    {
        $bad = FeatureAdmissibility::hardFeaturesThatCouldAbstain();

        return $this->result('allocation_hard_feature_could_abstain', count($bad),
            implode(', ', array_slice($bad, 0, self::SAMPLE_LIMIT)));
    }

    /* ═════════════════════ the firewall around refusals ══════════════════ */

    /**
     * Is any module code reading a feature V1 refused?
     *
     * The failure this prevents is quiet: a later phase writes a ranker that
     * mentions `execution_reliability`, the fact behind it still has no
     * evidence path, and the ranker silently treats every cooperative as
     * equally unreliable while appearing to measure reliability.
     *
     * Comments are stripped before searching, so the paragraph explaining why
     * a feature is refused does not register as a use of it.
     */
    private function refusedFeatureConsumed(): array
    {
        $refused = FeatureAdmissibility::refusedCodes();
        $hits = [];

        if ($refused === []) {
            return $this->result('allocation_refused_feature_consumed', 0, '');
        }

        foreach ($this->source->paths(['src', 'controllers']) as $path) {
            $base = basename($path);

            if (in_array($base, self::GOVERNANCE_FILES, true)) {
                continue;
            }

            /* The laboratory is allowed its own vocabulary: a synthetic seller
               may have a synthetic rating, and SimulationGuard already keeps
               that namespace off every request path. */
            if (strpos($path, '/Simulation/') !== false) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            foreach ($refused as $feature) {
                if (strpos($code, "'" . $feature . "'") !== false
                    || strpos($code, '"' . $feature . '"') !== false) {
                    $hits[] = $base . ':' . $feature;
                }
            }
        }

        return $this->result('allocation_refused_feature_consumed', count($hits),
            implode(', ', array_slice($hits, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Has somebody given V1 a weight table?
     *
     * `hasWeights()` is false because the coefficients are an owner decision
     * (§14). If weights appear before that decision is recorded, the decision
     * has been taken by whoever typed them.
     */
    private function weightsIntroduced(): array
    {
        if (SolidarityAllocationPolicyV1::hasWeights()) {
            return $this->result('allocation_weights_introduced', 1,
                'SolidarityAllocationPolicyV1::hasWeights() now reports weights exist');
        }

        $needle = 'weig' . 'ht';
        $hits = [];

        foreach ($this->source->paths(['src']) as $path) {
            /* ADR-344 — the owner decided on 2026-10-19 that TWIZA composes its
               own policies, weights and formulas included. That decision is
               the one this check was waiting for, and it covers the policy
               BUILDER only: SOLIDARITY_V1 itself stays lexicographic (E-B), so
               a weight anywhere else under Domain/Policy still fires. */
            if (strpos($path, '/Domain/Policy/') === false
                || strpos($path, '/Domain/Policy/Builder/') !== false
                || in_array(basename($path), self::GOVERNANCE_FILES, true)) {
                continue;
            }

            if (stripos($this->source->withoutComments($path), $needle) !== false) {
                $hits[] = basename($path);
            }
        }

        return $this->result('allocation_weights_introduced', count($hits),
            implode(', ', array_slice($hits, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Has V1 quietly become operational?
     *
     * The three answers that would have to change before anything could choose
     * a cooperative, checked together so that flipping one is not enough to
     * pass unnoticed.
     */
    private function policyBecameOperational(): array
    {
        $live = [];

        if (SolidarityAllocationPolicyV1::isOperational()) { $live[] = 'isOperational'; }
        if (SolidarityAllocationPolicyV1::mayRunOnRequestPath()) { $live[] = 'mayRunOnRequestPath'; }
        if (SolidarityAllocationPolicyV1::mayAssignSeller()) { $live[] = 'mayAssignSeller'; }

        return $this->result('allocation_policy_became_operational', count($live),
            implode(', ', $live));
    }

    /** @return array{key:string,severity:string,count:int,sample:string,target:string} */
    private function result(string $key, int $count, string $sample): array
    {
        return ['key' => $key, 'severity' => self::SEVERITY_ERROR, 'count' => $count,
            'sample' => $sample, 'target' => self::TARGET];
    }
}
