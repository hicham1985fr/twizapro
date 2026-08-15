<?php
/**
 * TWIZA Solidarity — reading orders into outcome facts.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  TWO MODES, AND THE DIFFERENCE MATTERS.                                │
 * │                                                                        │
 * │  `analyse()` reads production and writes NOTHING. It is how the store  │
 * │  can be understood before anybody commits to an interpretation.        │
 * │                                                                        │
 * │  `observe()` appends facts. It is idempotent, it never rewrites a      │
 * │  PrestaShop order, and it records its own uncertainty rather than      │
 * │  resolving it.                                                         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY EVERY HISTORY EVENT BECOMES A FACT, NOT JUST THE CURRENT STATE
 *
 * An order's current state answers "where is it now". Attribution needs "what
 * happened to it", and those differ: 92 of this store's orders sit in the
 * intake state today, but 510 of the 602 intake events were followed by
 * something. Recording only the current state would discard the entire
 * middle of every order's life — including every cancellation an order was
 * later moved out of.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Outcome;

use Twiza\Solidarity\Domain\Outcome\AttributionPolicy;
use Twiza\Solidarity\Domain\Outcome\MappingConfidence;
use Twiza\Solidarity\Domain\Outcome\OrderStateOutcomeMap;
use Twiza\Solidarity\Domain\Outcome\OutcomeFact;
use Twiza\Solidarity\Domain\Outcome\OutcomeIdentity;
use Twiza\Solidarity\Domain\Outcome\OutcomeProvenance;
use Twiza\Solidarity\Infrastructure\Persistence\OrderOutcomeRepository;
use Twiza\Solidarity\Infrastructure\Persistence\SellerInvolvementRepository;

final class OrderOutcomeObserver
{
    public const VERSION = 'p17b1-observer-1.0.0';

    /** @var \Db */
    private $db;

    /** @var OrderOutcomeRepository */
    private $outcomes;

    /** @var SellerInvolvementRepository */
    private $involvement;

    public function __construct(
        ?OrderOutcomeRepository $outcomes = null,
        ?SellerInvolvementRepository $involvement = null,
        ?\Db $db = null
    ) {
        $this->db = $db ?? \Db::getInstance();
        $this->outcomes = $outcomes ?? new OrderOutcomeRepository($this->db);
        $this->involvement = $involvement ?? new SellerInvolvementRepository($this->db);
    }

    /**
     * READ-ONLY. What the mapping would say about the whole store.
     *
     * Writes nothing, anywhere. This is the method that answers "should we
     * commit to this mapping" before the commitment is made.
     *
     * @return array<string,mixed>
     */
    public function analyse(): array
    {
        $events = (array) $this->db->executeS(
            'SELECT h.`id_order`, h.`id_order_state`, h.`id_order_history`, h.`date_add`
               FROM `' . _DB_PREFIX_ . 'order_history` h
              ORDER BY h.`id_order` ASC, h.`id_order_history` ASC');

        $byOutcome = array_fill_keys(OutcomeFact::all(), 0);
        $byConfidence = array_fill_keys(MappingConfidence::all(), 0);
        $byState = [];
        $orders = [];
        $ungoverned = [];

        foreach ($events as $event) {
            $idState = (int) $event['id_order_state'];
            $idOrder = (int) $event['id_order'];

            $outcome = OrderStateOutcomeMap::outcomeFor($idState);
            $confidence = OrderStateOutcomeMap::confidenceFor($idState);

            ++$byOutcome[$outcome];
            ++$byConfidence[$confidence];

            $byState[$idState] = ($byState[$idState] ?? 0) + 1;
            $orders[$idOrder] = true;

            if (!OrderStateOutcomeMap::covers($idState)) {
                $ungoverned[$idState] = ($ungoverned[$idState] ?? 0) + 1;
            }
        }

        /* How many orders would carry a settled reading, and how many hang on
           an owner decision. Counted per ORDER, not per event, because that is
           the unit anybody will actually ask about. */
        $ordersAwaitingOwner = 0;
        $ordersFullySettled = 0;

        foreach ($this->eventsByOrder($events) as $states) {
            $awaits = false;

            foreach ($states as $idState) {
                if (MappingConfidence::awaitsOwner(OrderStateOutcomeMap::confidenceFor($idState))) {
                    $awaits = true;
                    break;
                }
            }

            $awaits ? ++$ordersAwaitingOwner : ++$ordersFullySettled;
        }

        return [
            'events' => count($events),
            'orders' => count($orders),
            'by_outcome' => $byOutcome,
            'by_confidence' => $byConfidence,
            'by_state' => $byState,
            'ungoverned_states' => $ungoverned,
            'orders_awaiting_owner' => $ordersAwaitingOwner,
            'orders_fully_settled' => $ordersFullySettled,
            'map_version' => OrderStateOutcomeMap::VERSION,
            'observer_version' => self::VERSION,
        ];
    }

    /**
     * Record every outcome fact for one order. Idempotent.
     *
     * @return array{written:int,skipped:int,refused:int}
     */
    public function observeOrder(int $idOrder, string $actorType = 'system', int $actorId = 0): array
    {
        $written = 0;
        $skipped = 0;
        $refused = 0;

        $events = (array) $this->db->executeS(
            'SELECT `id_order_history`, `id_order_state`, `date_add`
               FROM `' . _DB_PREFIX_ . 'order_history`
              WHERE `id_order` = ' . (int) $idOrder . '
              ORDER BY `id_order_history` ASC');

        /* Asked ONCE per order rather than once per event: involvement is a
           property of the order, and asking per event would invite the answer
           to differ between two facts about the same order. */
        $involvement = $this->involvement->forOrder($idOrder);

        foreach ($events as $event) {
            $idState = (int) $event['id_order_state'];
            $outcome = OrderStateOutcomeMap::outcomeFor($idState);
            $confidence = OrderStateOutcomeMap::confidenceFor($idState);

            /* The PARTY is settled against evidence about the party, not
               against how settled the outcome is. Passing $confidence here
               would let a state whose outcome the owner approved name a party
               the owner did not. */
            $attribution = AttributionPolicy::settle(
                OrderStateOutcomeMap::proposedAttributionFor($idState),
                OrderStateOutcomeMap::attributionEvidenceFor($idState),
                $involvement['id_seller'],
                $involvement['involved'],
                $outcome
            );

            try {
                $id = $this->outcomes->append([
                    'scope' => OutcomeIdentity::SCOPE_ORDER,
                    'id_order' => $idOrder,
                    'id_order_detail' => null,
                    'id_order_state' => $idState,
                    'id_order_history' => (int) $event['id_order_history'],
                    'outcome' => $outcome,
                    'attribution' => $attribution,
                    'confidence' => $confidence,
                    'provenance' => OutcomeProvenance::ORDER_STATE_MAPPING,
                    'map_version' => OrderStateOutcomeMap::VERSION,
                    'id_seller' => $involvement['involved'] ? $involvement['id_seller'] : null,
                    'seller_involved' => $involvement['involved'],
                    'observed_at' => (string) $event['date_add'],
                    'actor_type' => $actorType,
                    'actor_id' => $actorId,
                ]);

                $id > 0 ? ++$written : ++$skipped;
            } catch (\InvalidArgumentException $e) {
                /* A refusal is a RESULT, not a crash. One incoherent event must
                   not abandon the rest of the order's history. */
                ++$refused;
            }
        }

        return ['written' => $written, 'skipped' => $skipped, 'refused' => $refused];
    }

    /**
     * @param int[] $orderIds
     *
     * @return array{orders:int,written:int,skipped:int,refused:int}
     */
    public function observeOrders(array $orderIds, string $actorType = 'system', int $actorId = 0): array
    {
        $totals = ['orders' => 0, 'written' => 0, 'skipped' => 0, 'refused' => 0];

        foreach ($orderIds as $idOrder) {
            $result = $this->observeOrder((int) $idOrder, $actorType, $actorId);

            ++$totals['orders'];
            $totals['written'] += $result['written'];
            $totals['skipped'] += $result['skipped'];
            $totals['refused'] += $result['refused'];
        }

        return $totals;
    }

    /**
     * @param array<int,array<string,mixed>> $events
     *
     * @return array<int,int[]> id_order => states in order
     */
    private function eventsByOrder(array $events): array
    {
        $byOrder = [];

        foreach ($events as $event) {
            $byOrder[(int) $event['id_order']][] = (int) $event['id_order_state'];
        }

        return $byOrder;
    }
}
