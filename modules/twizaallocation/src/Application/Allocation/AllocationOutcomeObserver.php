<?php
/**
 * TWIZA Solidarity — what happened to the demand afterwards.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT RECORDS AN OUTCOME. IT NEVER RECORDS AN ASSIGNMENT.                │
 * │                                                                        │
 * │  No cooperative is named here, because none was chosen. The opportunity │
 * │  learns that the demand was confirmed, cancelled or delivered, and      │
 * │  nothing about who served it.                                          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THE MAPPING IS DELIBERATELY NARROW
 *
 * This shop runs 31 order states, most of them a call-centre workflow —
 * *Appel 1 NA*, *A rappeler*, *Annulée – Doublon*. Their `paid` / `shipped` /
 * `delivery` flags do not mean what the names suggest: state 3, *En cours de
 * préparation*, carries `delivery = 1`.
 *
 * Inventing a mapping from that would be a business decision smuggled into an
 * observer. So only PrestaShop's OWN canonical states are classified —
 * `PS_OS_PAYMENT`, `PS_OS_DELIVERED`, `PS_OS_CANCELED`, `PS_OS_ERROR` — and
 * every other transition is left unclassified.
 *
 * `outcome_order_state` records the RAW state id in every case, so the shop's
 * real workflow is preserved as evidence and a later, governed mapping can
 * read it without having lost anything (§17: preserve raw evidence first).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Application\Allocation;

use Twiza\Allocation\Domain\Allocation\ObservationMode;
use Twiza\Allocation\Domain\Allocation\ObservationStage;
use Twiza\Allocation\Infrastructure\Persistence\AllocationOpportunityRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

final class AllocationOutcomeObserver
{
    /** @var AllocationOpportunityRepository */
    private $repository;

    /** @var Logger */
    private $logger;

    /** @var string|null */
    private $modeOverride;

    /** @var array<string, int>|null injected so a test needs no Configuration */
    private $canonicalStates;

    public function __construct(
        ?AllocationOpportunityRepository $repository = null,
        ?Logger $logger = null,
        ?string $modeOverride = null,
        ?array $canonicalStates = null
    ) {
        $this->repository = $repository ?: new AllocationOpportunityRepository();
        $this->logger = $logger ?: new Logger();
        $this->modeOverride = $modeOverride;
        $this->canonicalStates = $canonicalStates;
    }

    public function mode(): string
    {
        if ($this->modeOverride !== null) {
            return ObservationMode::normalise($this->modeOverride);
        }

        if (!class_exists('\Configuration')) {
            return ObservationMode::OFF;
        }

        $value = \Configuration::get(AllocationOpportunityObserver::CFG_MODE);

        return ObservationMode::normalise($value === false ? null : (string) $value);
    }

    /** @return array<string, int> */
    private function states(): array
    {
        if ($this->canonicalStates !== null) {
            return $this->canonicalStates;
        }

        if (!class_exists('\Configuration')) {
            return [];
        }

        return [
            'payment' => (int) \Configuration::get('PS_OS_PAYMENT'),
            'delivered' => (int) \Configuration::get('PS_OS_DELIVERED'),
            'cancelled' => (int) \Configuration::get('PS_OS_CANCELED'),
            'error' => (int) \Configuration::get('PS_OS_ERROR'),
        ];
    }

    /**
     * Which observation stage, if any, this order state means.
     *
     * `null` is a legitimate and common answer on this shop. It is not a
     * failure; it means the workflow moved somewhere PrestaShop has no
     * canonical opinion about, and guessing would be worse than silence.
     */
    public function stageFor(int $idOrderState): ?string
    {
        $states = $this->states();

        if ($states === [] || $idOrderState <= 0) {
            return null;
        }

        if ($idOrderState === ($states['delivered'] ?? -1)) {
            return ObservationStage::DEMAND_DELIVERED;
        }

        if ($idOrderState === ($states['cancelled'] ?? -1) || $idOrderState === ($states['error'] ?? -1)) {
            return ObservationStage::DEMAND_CANCELLED;
        }

        if ($idOrderState === ($states['payment'] ?? -1)) {
            return ObservationStage::DEMAND_CONFIRMED;
        }

        return null;
    }

    /**
     * @return array{updated: bool, stage: string|null, reason: string}
     */
    public function observeStateChange(int $idOrder, int $idOrderState, ?string $at = null): array
    {
        if (!ObservationMode::writesRecords($this->mode())) {
            return ['updated' => false, 'stage' => null, 'reason' => 'observation_off'];
        }

        if ($idOrder <= 0) {
            return ['updated' => false, 'stage' => null, 'reason' => 'no_order'];
        }

        $stage = $this->stageFor($idOrderState);

        if ($stage === null) {
            return ['updated' => false, 'stage' => null, 'reason' => 'state_not_canonical'];
        }

        try {
            if (!$this->repository->tableExists()) {
                return ['updated' => false, 'stage' => $stage, 'reason' => 'table_missing'];
            }

            $result = $this->repository->recordOutcome(
                $idOrder, $stage, $idOrderState, $at ?: date('Y-m-d H:i:s'));

            return ['updated' => (bool) $result['updated'], 'stage' => $stage, 'reason' => (string) $result['reason']];
        } catch (\Throwable $e) {
            /* An order state change must never fail because a research record
               could not be written. Logged, not rethrown. */
            $this->logger->error('allocation_outcome_observation_failed', [
                'id_order' => $idOrder,
                'id_order_state' => $idOrderState,
                'message' => $e->getMessage(),
            ]);

            return ['updated' => false, 'stage' => $stage, 'reason' => 'exception'];
        }
    }
}
