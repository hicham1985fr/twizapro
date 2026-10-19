<?php
/**
 * POLICY C — deficit round robin. EXPERIMENTAL.
 *
 * Borrowed from packet scheduling, where the problem is identical in shape:
 * many queues, one server, and a requirement that no queue starves however
 * small its packets are.
 *
 * Each eligible seller carries a CREDIT balance. Every round, every eligible
 * seller is granted a quantum of credit; the seller with the most credit is
 * served and pays the demand's value out of its balance. A seller that keeps
 * being passed over accumulates credit until it cannot be passed over again —
 * which is the starvation guarantee, and the reason this family is worth
 * measuring beside a plain deficit.
 *
 * THE QUANTUM IS AN EXPERIMENTAL MECHANIC, NOT A BUSINESS WEIGHT. It sets how
 * fast credit accrues relative to demand value; the report prints it and the
 * sensitivity run varies it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Simulation\Policy;

use Twiza\Solidarity\Simulation\Domain\SimDemand;
use Twiza\Solidarity\Simulation\Domain\SimulationState;

final class DeficitRoundRobinPolicy implements AllocationPolicyInterface
{
    public const VERSION = 'SIM_DEFICIT_ROUND_ROBIN_V1';

    /** EXPERIMENTAL mechanic — credit granted per eligible appearance. */
    private $quantum;

    /** @var array<string, float> seller → credit. Policy-local, reset per run. */
    private $credit = [];

    public function __construct(float $quantum = 100.0)
    {
        $this->quantum = $quantum;
    }

    public function id(): string
    {
        return 'C_deficit_round_robin';
    }

    public function version(): string
    {
        return self::VERSION;
    }

    public function parameters(): array
    {
        return ['quantum' => $this->quantum];
    }

    /** The engine calls this before each run so credit never leaks between policies or runs. */
    public function reset(): void
    {
        $this->credit = [];
    }

    public function choose(array $candidates, SimDemand $demand, SimulationState $state): array
    {
        foreach ($candidates as $c) {
            if (!array_key_exists($c['seller'], $this->credit)) {
                $this->credit[$c['seller']] = 0.0;
            }

            $this->credit[$c['seller']] += $this->quantum;
        }

        $best = null;
        $bestCredit = null;
        $tie = '';

        foreach ($candidates as $c) {
            $credit = $this->credit[$c['seller']];

            if ($bestCredit === null || $credit > $bestCredit + 0.000001) {
                $bestCredit = $credit;
                $best = $c['seller'];
                $tie = '';

                continue;
            }

            if (abs($credit - $bestCredit) <= 0.000001) {
                $tie = 'lowest_seller_id';

                if (strcmp($c['seller'], $best) < 0) {
                    $best = $c['seller'];
                }
            }
        }

        /* The winner pays. A balance may go negative, which is what stops a
           high-value winner from immediately winning again. */
        $this->credit[$best] -= $demand->value;

        return [
            'seller' => $best,
            'reason' => sprintf('highest_credit(%.4f, quantum %.2f)', $bestCredit, $this->quantum),
            'tie_break' => $tie,
        ];
    }
}
