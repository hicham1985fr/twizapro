<?php
/**
 * TWIZA Solidarity — returned goods becoming stock again.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS IS THE ONLY PLACE RETURNED UNITS ENTER THE LEDGER.                │
 * │                                                                         │
 * │  It never touches the original `sale_out`. Not to reverse it, not to    │
 * │  reduce it, not to mark it. The sale happened; these are different      │
 * │  units arriving on a different day (ADR-172).                           │
 * │                                                                         │
 * │  ALL OR NOTHING. A failure on the second disposition rolls back the     │
 * │  first — batches and movements together — because half a return in the │
 * │  ledger is worse than none.                                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Every disposition gets its OWN batch (ADR-177). Accepted and quarantined
 * units must not share one: they are physically in different places and one of
 * them may never be sold. Merging them would make a quarantine decision
 * invisible the moment somebody looked at a balance.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Reversal;

use Twiza\Solidarity\Application\Stock\StockLedgerService;
use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Reversal\ReturnStatus;
use Twiza\Solidarity\Domain\Reversal\ReversalPolicy;
use Twiza\Solidarity\Domain\Stock\IdempotencyKey;
use Twiza\Solidarity\Domain\Stock\MovementType;
use Twiza\Solidarity\Domain\Stock\ReferenceType;
use Twiza\Solidarity\Infrastructure\Persistence\ReversalRepository;
use Twiza\Solidarity\Infrastructure\Persistence\StockRepository;

final class CustomerReturnCommitService
{
    /** @var ReversalRepository */
    private $repository;

    /** @var StockRepository */
    private $stock;

    /** @var StockLedgerService */
    private $ledger;

    /** @var Clock */
    private $clock;

    /** @var \Db */
    private $db;

    public function __construct(
        ?ReversalRepository $repository = null,
        ?StockRepository $stock = null,
        ?StockLedgerService $ledger = null,
        ?Clock $clock = null,
        ?\Db $db = null
    ) {
        $this->repository = $repository ?: new ReversalRepository();
        $this->stock = $stock ?: new StockRepository();
        $this->ledger = $ledger ?: new StockLedgerService();
        $this->clock = $clock ?: new Clock();
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * The idempotency key of one return movement.
     *
     * Derived from the return, the line and the disposition — never the clock.
     * A replayed commit finds its own earlier movements rather than posting
     * them a second time.
     */
    public static function movementKey(int $idReturn, int $idReturnItem, string $disposition): string
    {
        return 'ts_retmv_' . $idReturn . '_' . $idReturnItem . '_' . $disposition;
    }

    /**
     * Commit a return: create the batches, post the movements, mark it done.
     *
     * @return array<string, mixed>
     */
    public function commit(int $idReturn, int $idEmployee): array
    {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'A commit must name the employee who made it.');
        }

        $now = $this->clock->now();

        $this->db->execute('START TRANSACTION');

        try {
            /* 1-3: lock the return, its authorization and its lines. */
            $return = $this->repository->findReturnForUpdate($idReturn);

            if ($return === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('return_missing', 'No such return.');
            }

            $status = (string) $return['return_status'];

            if (ReturnStatus::isCommitted($status)) {
                $this->db->execute('ROLLBACK');

                /* A replayed commit returns the earlier result rather than
                   posting a second set of movements. */
                return array_merge(
                    self::accept('already_committed', 'That return was already committed.', $idReturn),
                    ['movements' => array_column($this->allMovementsFor($idReturn), 'id_ts_stock_movement')]
                );
            }

            if (!ReturnStatus::acceptsCommit($status)) {
                $this->db->execute('ROLLBACK');

                return self::refuse('return_not_ready',
                    'A ' . $status . ' return cannot be committed; every line must be inspected first.',
                    $idReturn);
            }

            $authorization = $this->repository->findAuthorizationForUpdate(
                (int) $return['id_ts_return_authorization']);

            if ($authorization === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('authorization_missing', 'That return has no authorization.', $idReturn);
            }

            $items = $this->repository->itemsForReturn($idReturn, true);

            if ($items === []) {
                $this->db->execute('ROLLBACK');

                return self::refuse('no_lines', 'That return has no lines.', $idReturn);
            }

            $batches = [];
            $movements = [];
            $created = 0;

            foreach ($items as $item) {
                $idItem = (int) $item['id_ts_customer_return_item'];

                /* 4: the original allocation, locked. */
                $allocation = $this->repository->originalAllocation(
                    (int) $item['id_ts_fulfillment_allocation'], true);

                if ($allocation === null) {
                    $this->db->execute('ROLLBACK');

                    return self::refuse('allocation_missing',
                        'Return line ' . $idItem . ' points at an allocation that no longer exists.', $idReturn);
                }

                /* 5: revalidate the cumulative quantity under the lock. It was
                   checked at receipt; another return may have been committed
                   since. */
                $consumed = (int) $allocation['consumed_quantity'];
                $returnedElsewhere = $this->repository->returnedQuantityForAllocation(
                    (int) $item['id_ts_fulfillment_allocation'], $idReturn);

                if ((int) $item['returned_quantity'] + $returnedElsewhere > $consumed) {
                    $this->db->execute('ROLLBACK');

                    return array_merge(
                        self::refuse('exceeds_allocation', sprintf(
                            'Allocation %d released %d unit(s); %d already came back and this return adds %d.',
                            (int) $item['id_ts_fulfillment_allocation'], $consumed,
                            $returnedElsewhere, (int) $item['returned_quantity']
                        ), $idReturn),
                        ['reason' => ReversalPolicy::REASON_EXCEEDS_CONSUMED]
                    );
                }

                /* 6: revalidate the inspection. */
                $inspection = $this->repository->findInspectionForItem($idItem);

                if ($inspection === null || (string) $inspection['inspection_status'] !== 'completed') {
                    $this->db->execute('ROLLBACK');

                    return array_merge(
                        self::refuse('not_inspected',
                            'Return line ' . $idItem . ' has not been inspected.', $idReturn),
                        ['reason' => ReversalPolicy::REASON_NOT_INSPECTED]
                    );
                }

                /* 7: revalidate the dispositions. */
                $balance = ReversalPolicy::checkDispositions(
                    (int) $item['returned_quantity'],
                    (int) $item['accepted_quantity'], (int) $item['quarantined_quantity'],
                    (int) $item['damaged_quantity'], (int) $item['rejected_quantity']);

                if (!$balance['ok']) {
                    $this->db->execute('ROLLBACK');

                    return array_merge(
                        self::refuse('dispositions_unbalanced',
                            'Return line ' . $idItem . ' does not add up.', $idReturn),
                        ['reason' => $balance['reason']]
                    );
                }

                /* 8-9: one batch and one movement per disposition that holds
                   units. Rejected units produce NEITHER — nothing was
                   accepted, so nothing enters the ledger (ADR-176). */
                foreach ([
                    ['quantity' => (int) $item['accepted_quantity'],
                     'disposition' => 'accepted',
                     'type' => MovementType::CUSTOMER_RETURN_IN,
                     'location' => (int) $item['id_ts_storage_location_accepted']],
                    ['quantity' => (int) $item['quarantined_quantity'],
                     'disposition' => 'quarantined',
                     'type' => MovementType::RETURN_QUARANTINE_IN,
                     'location' => (int) $item['id_ts_storage_location_quarantine']],
                    ['quantity' => (int) $item['damaged_quantity'],
                     'disposition' => 'damaged',
                     'type' => MovementType::RETURN_DAMAGED_IN,
                     'location' => (int) $item['id_ts_storage_location_damaged']],
                ] as $slice) {
                    if ($slice['quantity'] <= 0) {
                        continue;
                    }

                    if ($slice['location'] <= 0) {
                        $this->db->execute('ROLLBACK');

                        return self::refuse('location_missing',
                            'The ' . $slice['disposition'] . ' units on line ' . $idItem
                            . ' have no location.', $idReturn);
                    }

                    $idBatch = $this->createReturnBatch($allocation, $item, $slice['disposition'], $now, $idEmployee);

                    if ($idBatch <= 0) {
                        $this->db->execute('ROLLBACK');

                        return self::refuse('batch_not_written',
                            'A return batch could not be created.', $idReturn);
                    }

                    $batches[] = $idBatch;

                    $posted = $this->postReturnMovement(
                        $idBatch, $slice, $idReturn, $idItem, $idEmployee, $now);

                    if ($posted <= 0) {
                        $this->db->execute('ROLLBACK');

                        return array_merge(
                            self::refuse('movement_not_written',
                                'A return movement could not be posted: '
                                . implode('; ', $this->ledger->getErrors()), $idReturn),
                            ['disposition' => $slice['disposition']]
                        );
                    }

                    $movements[] = $posted;
                    $created += $slice['quantity'];
                }
            }

            /* 10-11: mark the return committed and refresh the authorization. */
            if (!$this->repository->transitionReturn($idReturn, $status, ReturnStatus::COMMITTED, [
                'completed_at' => $now,
                'updated_at' => $now,
            ])) {
                $this->db->execute('ROLLBACK');

                return self::refuse('not_committable', 'The return could not be marked committed.', $idReturn);
            }

            /* 12 */
            $this->db->execute('COMMIT');

            (new ReturnAuthorizationService($this->repository))->refreshStatus(
                (int) $return['id_ts_return_authorization']);

            return array_merge(
                self::accept('committed', 'Return committed to stock.', $idReturn),
                [
                    'batches' => $batches,
                    'movements' => $movements,
                    'stock_created' => $created,
                    /* Said explicitly, because it is what somebody reading this
                       result needs to be sure of. */
                    'sale_out_modified' => false,
                    'settlement_line_modified' => false,
                ]
            );
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse('commit_failed',
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160), $idReturn);
        }
    }

    /**
     * A NEW batch for one disposition of one returned line.
     *
     * Everything financial is copied from the ORIGINAL batch: the cooperative,
     * the product, the purchase price, the currency, the supply mode. The
     * returned units are the same units that were bought at that price, and a
     * batch that priced them differently would credit a cooperative a figure
     * it was never charged (ADR-179).
     *
     * What is NOT copied is the identity: this is a different batch, with its
     * own code carrying the original batch's code inside it, so the origin is
     * readable rather than inferred.
     *
     * @param array<string, mixed> $allocation
     * @param array<string, mixed> $item
     */
    private function createReturnBatch(
        array $allocation, array $item, string $disposition, string $now, int $idEmployee
    ): int {
        $code = 'RB-' . substr(strtoupper($disposition), 0, 3) . '-'
            . substr((string) $allocation['batch_code'], 0, 14) . '-'
            . strtoupper(bin2hex(random_bytes(3)));

        return $this->stock->createBatch([
            'code' => substr($code, 0, 32),
            'id_ts_cooperative_product_offer' => (int) $allocation['id_ts_cooperative_product_offer'],
            'id_ts_cooperative_snapshot' => (int) $allocation['id_ts_cooperative_snapshot'],
            'id_product_snapshot' => (int) $allocation['id_product_snapshot'],
            'id_product_attribute_snapshot' => (int) $allocation['id_product_attribute_snapshot'],
            /* THE ORIGINAL PRICE. Not the offer's price today. */
            'purchase_price_snapshot' => (string) $allocation['purchase_price_snapshot'],
            'currency_iso_snapshot' => (string) $allocation['currency_iso_snapshot'],
            'supply_mode_snapshot' => (string) $allocation['supply_mode_snapshot'],
            'supplier_lot_reference' => $allocation['supplier_lot_reference'],
            'production_date' => $allocation['production_date'],
            'expiry_date' => $allocation['expiry_date'],
            /* Accepted -> open; quarantined and damaged -> blocked, which
               takes goods in and lets nothing out (ADR-177). */
            'status' => ReversalPolicy::batchStatusForDisposition($disposition),
            'notes_internal' => sprintf(
                'Customer return (%s) of return line %d, from batch %s via allocation %d.',
                $disposition, (int) $item['id_ts_customer_return_item'],
                (string) $allocation['batch_code'], (int) $item['id_ts_fulfillment_allocation']
            ),
            'created_by_employee' => $idEmployee,
            'created_at' => $now,
            'updated_at' => $now,
        ], $idEmployee);
    }

    /**
     * Post one positive return movement.
     *
     * @param array<string, mixed> $slice
     */
    private function postReturnMovement(
        int $idBatch, array $slice, int $idReturn, int $idReturnItem, int $idEmployee, string $now
    ): int {
        $movement = [
            'id_ts_stock_batch' => $idBatch,
            'id_ts_storage_location' => (int) $slice['location'],
            'movement_type' => (string) $slice['type'],
            /* POSITIVE. Always. A return adds units; it never subtracts the
               original sale. */
            'quantity_delta' => (int) $slice['quantity'],
            'idempotency_key' => self::movementKey($idReturn, $idReturnItem, (string) $slice['disposition']),
            'reference_type' => ReferenceType::CUSTOMER_RETURN,
            'reference_id' => $idReturn,
            /* The RETURN LINE, which names the allocation the units left on.
               That is the thread back to the sale. */
            'reference_line_id' => $idReturnItem,
            'reason_code' => 'customer_return',
            'actor_type' => 'employee',
            'actor_id' => $idEmployee,
            'occurred_at' => $now,
            'created_at' => $now,
        ];

        $batch = $this->stock->findBatch($idBatch);

        if ($batch === null) {
            return 0;
        }

        $result = $this->ledger->postReturnWithinTransaction($movement, $batch);

        return (string) $result['status'] === StockLedgerService::OK ? (int) $result['id'] : 0;
    }

    /** @return array<int, array<string, mixed>> */
    private function allMovementsFor(int $idReturn): array
    {
        $types = implode(',', array_map(static function (string $t): string {
            return '"' . pSQL($t) . '"';
        }, MovementType::returnTypes()));

        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'ts_stock_movement`
             WHERE `movement_type` IN (' . $types . ')
               AND `reference_type` = "' . pSQL(ReferenceType::CUSTOMER_RETURN) . '"
               AND `reference_id` = ' . (int) $idReturn . '
             ORDER BY `id_ts_stock_movement` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /** @return array<string, mixed> */
    private static function accept(string $code, string $message, int $id): array
    {
        return [
            'ok' => true, 'code' => $code, 'message' => $message,
            'id_ts_customer_return' => $id,
            'policy_version' => ReversalPolicy::VERSION,
            /* A commit DOES change the ledger — and it still moves no money
               and executes no refund. */
            'money_moved' => false, 'refund_executed' => false,
            'stock_available_written' => false,
        ];
    }

    /** @return array<string, mixed> */
    private static function refuse(string $code, string $message, int $id = 0): array
    {
        return [
            'ok' => false, 'code' => $code, 'message' => $message,
            'id_ts_customer_return' => $id,
            'policy_version' => ReversalPolicy::VERSION,
            'stock_created' => 0, 'batches' => [], 'movements' => [],
            'money_moved' => false, 'refund_executed' => false,
            'stock_available_written' => false,
        ];
    }
}
