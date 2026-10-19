<?php
/**
 * TWIZA Allocation — what the allocator decides on, as it is right now.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  READ, NEVER WRITTEN DOWN.                                             │
 * │                                                                        │
 * │  Every state here is read from the policy object the operational       │
 * │  allocator runs, from its parameters, from the feature registry and    │
 * │  from the five settings. Nothing says « on » because a template says   │
 * │  so: change a parameter and this description changes with it, and a   │
 * │  parameter it does not describe fails test 1115.                       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * It changes nothing, and offers nothing that could: the criteria are the
 * frozen SOLIDARITY_V1 policy, approved by the owner (decisions E-A…E-E), and
 * changing one is a new policy version, not a setting (ADR-343 addendum).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Application\Allocation;

use Twiza\Allocation\Domain\Allocation\ObservationMode;
use Twiza\Allocation\Domain\Allocation\OperationalAllocationGate;
use Twiza\Allocation\Domain\Policy\FeatureAdmissibility;
use Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy;
use Twiza\Allocation\Infrastructure\Persistence\OperationalHealthRepository;

final class PolicyDescription
{
    /** A stage with no parameter: it always runs. */
    public const ALWAYS = 'always';

    public const ON = 'on';

    public const OFF = 'off';

    /** A stage that runs with a value, given in `value`. */
    public const VALUE = 'value';

    /** Where locality stands: after fairness (approved) or before it. */
    public const AFTER_FAIRNESS = 'after_fairness';

    public const BEFORE_FAIRNESS = 'before_fairness';

    /**
     * The parameters each stage reads — every one the policy declares must be
     * here, which is what test 1115 holds.
     */
    public const DESCRIBED_PARAMETERS = ['cold_start_threshold', 'deficit_formula', 'badge_band',
        'locality_before_fairness', 'use_lead_time', 'use_capacity_margin'];

    /** @var SolidarityV1Policy the policy the operational allocator runs */
    private $policy;

    /** @var callable(string): mixed reads one setting */
    private $setting;

    /** @var OperationalHealthRepository|null built on first use; null + $counts injected in tests */
    private $health;

    /** @var array<string,int>|null injected counts, for tests */
    private $counts;

    /**
     * @param callable(string): mixed|null $setting
     * @param array<string,int>|null       $counts
     */
    public function __construct(?SolidarityV1Policy $policy = null, ?callable $setting = null, ?array $counts = null)
    {
        /* The same construction OperationalAllocationService makes: the
           description is of the policy that would decide, not of a copy. */
        $this->policy = $policy ?? new SolidarityV1Policy();
        $this->setting = $setting ?? static function (string $key) {
            return \Configuration::get($key);
        };
        $this->counts = $counts;
    }

    /**
     * @return array{
     *     policy: array{version: string, running: string, approved: string, matches: bool},
     *     stages: array<int, array{order: string, key: string, state: string, value: mixed}>,
     *     refused: string[],
     *     settings: array<string, mixed>,
     *     opportunities: array<string, int>
     * }
     */
    public function describe(): array
    {
        $params = $this->policy->parameters();
        $running = $this->policy->identity();

        return [
            'policy' => [
                'version' => $this->policy->version(),
                'running' => $running,
                'approved' => OperationalAllocationService::APPROVED_POLICY_IDENTITY,
                'matches' => $running === OperationalAllocationService::APPROVED_POLICY_IDENTITY,
            ],
            'stages' => $this->stages($params),
            'refused' => FeatureAdmissibility::refusedCodes(),
            'settings' => $this->settings(),
            'opportunities' => $this->opportunities(),
        ];
    }

    /**
     * In the order the policy applies them (SolidarityV1Policy::choose()).
     *
     * @param array<string,mixed> $params
     *
     * @return array<int, array{order: string, key: string, state: string, value: mixed}>
     */
    private function stages(array $params): array
    {
        $band = array_key_exists('badge_band', $params) ? (float) $params['badge_band'] : SolidarityV1Policy::BADGE_BAND_OFF;

        return [
            self::stage('0', 'eligibility', self::ALWAYS),
            self::stage('–', 'duplicate_collapse', self::ALWAYS),
            self::stage('1', 'cold_start', self::VALUE, (int) ($params['cold_start_threshold'] ?? 0)),
            self::stage('2', 'fairness', self::VALUE, (string) ($params['deficit_formula'] ?? '')),
            self::stage('2', 'badge_band', $band > 0 ? self::ON : self::OFF, $band),
            self::stage('3', 'locality', empty($params['locality_before_fairness'])
                ? self::AFTER_FAIRNESS : self::BEFORE_FAIRNESS),
            self::stage('4', 'lead_time', empty($params['use_lead_time']) ? self::OFF : self::ON),
            self::stage('4', 'capacity_margin', empty($params['use_capacity_margin']) ? self::OFF : self::ON),
            self::stage('5', 'tie_break', self::ALWAYS),
        ];
    }

    /** @return array<string, mixed> the five settings, read and normalised the way the allocator reads them */
    private function settings(): array
    {
        $get = $this->setting;
        $pilot = $get(OperationalAllocationGate::CFG_PILOT);

        return [
            'observation' => ObservationMode::normalise((string) $get(AllocationOpportunityObserver::CFG_MODE)),
            'operational' => OperationalAllocationGate::isEnabled($get(OperationalAllocationGate::CFG_ENABLED)),
            'pilot_unbounded' => OperationalAllocationGate::pilotIsUnbounded($pilot),
            'pilot_ids' => OperationalAllocationGate::pilotIds($pilot),
            'modes' => OperationalAllocationGate::allowedModes($get(OperationalAllocationGate::CFG_MODES)),
            /* RESERVED. No code reads this flag: P17-E3 added no hook, so the
               shadow never runs on its own, whatever the value; a replay is
               an operator's `shadow-v1.php --write`. The raw value is shown,
               and test 1115 fails the day something starts reading it. */
            'shadow_policies_value' => (string) $get(AllocationOpportunityObserver::CFG_SHADOW),
            'shadow_automatic' => false,
        ];
    }

    /** @return array<string, int> total, zero_candidate, one_candidate, competitive — [] when there is no log */
    private function opportunities(): array
    {
        if ($this->counts !== null) {
            return $this->counts;
        }

        if ($this->health === null) {
            $this->health = new OperationalHealthRepository();
        }

        return $this->health->opportunities();
    }

    /**
     * @param mixed $value
     *
     * @return array{order: string, key: string, state: string, value: mixed}
     */
    private static function stage(string $order, string $key, string $state, $value = null): array
    {
        return ['order' => $order, 'key' => $key, 'state' => $state, 'value' => $value];
    }
}
