<?php
/**
 * TWIZA Solidarity — turning an approved request into expected shipments.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT CREATES A SHIPMENT. IT DOES NOT CREATE STOCK.                       │
 * │                                                                         │
 * │  A shipment in `expected` is a row that says goods are promised. No     │
 * │  batch, no movement, no `stock_available`, no availability. Goods       │
 * │  become stock at exactly one place, unchanged since P6: a COMMITTED     │
 * │  receiving session posting `receipt_in` (ADR-149, ADR-150).             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * ATOMIC ACROSS COOPERATIVES. A request whose lines come from two
 * cooperatives becomes two shipments, in one transaction, or none. Half a
 * conversion would leave one cooperative expecting an order and the other not,
 * with a request that claims to be converted.
 *
 * The remainder closure lives here too, because it is the other half of
 * "what is genuinely still coming" — and it is the smallest possible addition
 * to P6 rather than a change to it (ADR-146).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Replenishment;

use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Receiving\ShipmentStatus;
use Twiza\Solidarity\Domain\Replenishment\RequestStatus;
use Twiza\Solidarity\Infrastructure\Persistence\ReplenishmentRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ShipmentRepository;

final class ReplenishmentConversionService
{
    /** The shipment type a replenishment always produces. */
    public const SHIPMENT_TYPE = 'cooperative_delivery';

    /** @var ReplenishmentRepository */
    private $repository;

    /** @var ShipmentRepository */
    private $shipments;

    /** @var Clock */
    private $clock;

    /** @var \Db */
    private $db;

    public function __construct(
        ?ReplenishmentRepository $repository = null,
        ?ShipmentRepository $shipments = null,
        ?Clock $clock = null,
        ?\Db $db = null
    ) {
        $this->repository = $repository ?: new ReplenishmentRepository();
        $this->shipments = $shipments ?: new ShipmentRepository();
        $this->clock = $clock ?: new Clock();
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * Convert one approved request into one shipment per cooperative.
     *
     * @return array<string, mixed>
     */
    public function convert(int $idRequest, int $idEmployee): array
    {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'A conversion must name the employee who made it.');
        }

        $now = $this->clock->now();

        $this->db->execute('START TRANSACTION');

        try {
            $request = $this->repository->findRequestForUpdate($idRequest);

            if ($request === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('request_missing', 'No such request.');
            }

            $status = (string) $request['request_status'];

            /* Replay: already converted returns what it made. */
            if ($status === RequestStatus::CONVERTED_TO_SHIPMENT) {
                $links = $this->repository->linksFor($idRequest);
                $this->db->execute('ROLLBACK');

                return array_merge(
                    self::accept('already_converted', 'That request was already converted.', $idRequest),
                    ['shipments' => array_values(array_unique(array_map(static function (array $l): int {
                        return (int) $l['id_ts_stock_shipment'];
                    }, $links)))]
                );
            }

            if (!RequestStatus::acceptsConversion($status)) {
                $this->db->execute('ROLLBACK');

                /* A draft has not been approved by anybody. Converting it
                   would send an order nobody agreed to (ADR-144). */
                return self::refuse('not_convertible',
                    'A ' . $status . ' request cannot be converted; it must be approved first.', $idRequest);
            }

            $items = $this->repository->requestItems($idRequest, true);

            if ($items === []) {
                $this->db->execute('ROLLBACK');

                return self::refuse('no_lines', 'A request with no lines cannot be converted.', $idRequest);
            }

            /* Group by cooperative, ascending, so two runs produce the same
               shipments in the same order. */
            $groups = [];

            foreach ($items as $item) {
                $idItem = (int) $item['id_ts_replenishment_request_item'];

                if ($this->repository->linkCountForItem($idItem) > 0) {
                    $this->db->execute('ROLLBACK');

                    return self::refuse('already_linked',
                        'Line ' . $idItem . ' is already linked to a shipment.', $idRequest);
                }

                $idOffer = (int) ($item['id_ts_cooperative_product_offer'] ?? 0);
                $idCooperative = (int) ($item['id_ts_cooperative'] ?? 0);

                if ($idOffer <= 0 || $idCooperative <= 0) {
                    $this->db->execute('ROLLBACK');

                    return self::refuse('offer_required',
                        'Line ' . $idItem . ' has no offer, so it names no cooperative.', $idRequest);
                }

                $quantity = $item['approved_quantity'] === null
                    ? (int) $item['requested_quantity']
                    : (int) $item['approved_quantity'];

                if ($quantity <= 0) {
                    $this->db->execute('ROLLBACK');

                    return self::refuse('invalid_quantity',
                        'Line ' . $idItem . ' has a non-positive quantity.', $idRequest);
                }

                $groups[$idCooperative][] = ['item' => $item, 'quantity' => $quantity, 'offer' => $idOffer];
            }

            ksort($groups);

            $created = [];
            $idPoint = (int) $request['id_ts_sales_point'];

            foreach ($groups as $idCooperative => $lines) {
                $idShipment = $this->shipments->create([
                    'code' => 'SHP-R' . (int) $request['id_ts_replenishment_request']
                        . '-C' . (int) $idCooperative . '-' . strtoupper(bin2hex(random_bytes(3))),
                    'id_ts_cooperative' => (int) $idCooperative,
                    'id_ts_sales_point' => $idPoint,
                    'shipment_type' => self::SHIPMENT_TYPE,
                    /* EXPECTED, never arrived. Nobody has counted anything. */
                    'status' => ShipmentStatus::EXPECTED,
                    'external_reference' => (string) $request['code'],
                    'notes_internal' => 'Created from replenishment request ' . (string) $request['code'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $idEmployee);

                if ($idShipment <= 0) {
                    $this->db->execute('ROLLBACK');

                    /* ATOMIC. One failed group rolls the whole conversion back,
                       so no cooperative is left holding half an order. */
                    return self::refuse('shipment_not_written',
                        'A shipment could not be created; nothing was converted.', $idRequest);
                }

                foreach ($lines as $line) {
                    $idShipmentItem = $this->shipments->createItem([
                        'id_ts_stock_shipment' => $idShipment,
                        'id_ts_cooperative_product_offer' => (int) $line['offer'],
                        'expected_quantity' => (int) $line['quantity'],
                        /* Lot and dates stay NULL. They are facts about goods
                           that exist, and these goods do not exist yet. */
                        'supplier_lot_reference' => null,
                        'production_date' => null,
                        'expiry_date' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    if ($idShipmentItem <= 0) {
                        $this->db->execute('ROLLBACK');

                        return self::refuse('shipment_item_not_written',
                            'A shipment line could not be created; nothing was converted.', $idRequest);
                    }

                    $idLink = $this->repository->createLink([
                        'id_ts_replenishment_request' => $idRequest,
                        'id_ts_replenishment_request_item' => (int) $line['item']['id_ts_replenishment_request_item'],
                        'id_ts_stock_shipment' => $idShipment,
                        'id_ts_stock_shipment_item' => $idShipmentItem,
                        'created_at' => $now,
                    ]);

                    if ($idLink <= 0) {
                        $this->db->execute('ROLLBACK');

                        /* The link is what makes conversion idempotent at the
                           database level. Without it, a replay would convert
                           again and the cooperative would get two orders. */
                        return self::refuse('link_not_written',
                            'A request-to-shipment link could not be written; nothing was converted.', $idRequest);
                    }

                    $this->repository->updateRequestItem(
                        (int) $line['item']['id_ts_replenishment_request_item'],
                        ['item_status' => 'converted', 'updated_at' => $now]
                    );

                    /* The need that started this is now answered. */
                    $idNeed = (int) ($line['item']['id_ts_replenishment_need'] ?? 0);

                    if ($idNeed > 0) {
                        $this->repository->resolveNeed($idNeed, 'converted_to_shipment', $idShipment, $now);
                    }
                }

                $created[] = $idShipment;
            }

            if (!$this->repository->transitionRequest($idRequest, $status, RequestStatus::CONVERTED_TO_SHIPMENT, [
                'updated_at' => $now,
            ])) {
                $this->db->execute('ROLLBACK');

                return self::refuse('not_convertible', 'The request status could not be advanced.', $idRequest);
            }

            $this->db->execute('COMMIT');

            return array_merge(
                self::accept('converted', 'Converted into ' . count($created) . ' expected shipment(s).', $idRequest),
                ['shipments' => $created, 'cooperatives' => count($groups)]
            );
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse('conversion_failed', get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /**
     * "The rest of this shipment is not coming."
     *
     * The smallest explicit action that lets an outstanding quantity stop
     * counting as expected supply. It creates no stock, alters no committed
     * receiving, and deletes no shipment item — it appends one row saying a
     * person decided (ADR-146).
     *
     * @return array<string, mixed>
     */
    public function closeRemainder(int $idShipmentItem, int $idEmployee, string $reason, ?string $note = null): array
    {
        if ($idEmployee <= 0 || trim($reason) === '') {
            return self::refuse('reason_required', 'A closure needs an employee and a reason.');
        }

        $now = $this->clock->now();

        $this->db->execute('START TRANSACTION');

        try {
            $item = $this->shipments->findItem($idShipmentItem);

            if ($item === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('shipment_item_missing', 'No such shipment line.');
            }

            $shipment = $this->shipments->lock((int) $item['id_ts_stock_shipment']);

            if ($shipment === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('shipment_missing', 'No such shipment.');
            }

            $status = (string) $shipment['status'];

            /* Only where a remainder can meaningfully be abandoned. A shipment
               still `expected` or `in_transit` has not arrived at all, and
               closing it would be cancelling the shipment — which is P6's. */
            if (!in_array($status, [
                ShipmentStatus::ARRIVED, ShipmentStatus::RECEIVING, ShipmentStatus::PARTIALLY_RECEIVED,
            ], true)) {
                $this->db->execute('ROLLBACK');

                return self::refuse('status_not_closable',
                    'A ' . $status . ' shipment has no remainder to close; cancel it in receiving instead.');
            }

            /* An uncommitted session is somebody counting right now. Closing
               the remainder underneath them would change the arithmetic they
               are working from. */
            $open = (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_receiving_session`
                 WHERE `id_ts_stock_shipment` = ' . (int) $shipment['id_ts_stock_shipment'] . '
                   AND `status` NOT IN ("committed", "cancelled")'
            );

            if ($open > 0) {
                $this->db->execute('ROLLBACK');

                return self::refuse('receiving_in_progress',
                    'A receiving session is open on that shipment.');
            }

            if ($this->repository->findClosureForItem($idShipmentItem) !== null) {
                $this->db->execute('ROLLBACK');

                return self::accept('already_closed', 'That remainder was already closed.', 0);
            }

            $received = $this->shipments->receivedForItem($idShipmentItem);
            $remaining = max(0, (int) $item['expected_quantity'] - $received);

            if ($remaining <= 0) {
                $this->db->execute('ROLLBACK');

                return self::refuse('nothing_outstanding', 'That line has nothing outstanding.');
            }

            $id = $this->repository->createClosure([
                'id_ts_stock_shipment' => (int) $item['id_ts_stock_shipment'],
                'id_ts_stock_shipment_item' => $idShipmentItem,
                'closed_quantity' => $remaining,
                'closure_reason' => substr(trim($reason), 0, 45),
                'closure_note' => $note === null ? null : substr(trim($note), 0, 250),
                'closed_by_employee' => $idEmployee,
                'closed_at' => $now,
                'created_at' => $now,
            ]);

            if ($id <= 0) {
                $this->db->execute('ROLLBACK');

                return self::refuse('closure_not_written', 'The closure could not be written.');
            }

            $this->db->execute('COMMIT');

            return array_merge(
                self::accept('closed', 'Closed ' . $remaining . ' outstanding unit(s).', 0),
                ['closed_quantity' => $remaining, 'id_ts_shipment_remainder_closure' => $id]
            );
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse('closure_failed', get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /** @return array<string, mixed> */
    private static function accept(string $code, string $message, int $id): array
    {
        return [
            'ok' => true, 'code' => $code, 'message' => $message,
            'id_ts_replenishment_request' => $id,
            /* A shipment IS created here — and it is still not stock. */
            'stock_changed' => false, 'movement_created' => false, 'batch_created' => false,
        ];
    }

    /** @return array<string, mixed> */
    private static function refuse(string $code, string $message, int $id = 0): array
    {
        return [
            'ok' => false, 'code' => $code, 'message' => $message,
            'id_ts_replenishment_request' => $id, 'shipments' => [],
            'stock_changed' => false, 'movement_created' => false, 'batch_created' => false,
        ];
    }
}
