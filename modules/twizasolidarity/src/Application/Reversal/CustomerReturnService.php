<?php
/**
 * TWIZA Solidarity — goods arriving back, and somebody looking at them.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ARRIVING IS NOT THE SAME AS BECOMING STOCK.                            │
 * │                                                                         │
 * │  This file records that units came back and what an inspector thought   │
 * │  of them. It writes NOTHING to the ledger. Stock appears only in the    │
 * │  commit, and only for dispositions an inspection has approved           │
 * │  (ADR-175).                                                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Reversal;

use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Reversal\AuthorizationStatus;
use Twiza\Solidarity\Domain\Reversal\InspectionDecision;
use Twiza\Solidarity\Domain\Reversal\ReturnFindingCode;
use Twiza\Solidarity\Domain\Reversal\ReturnStatus;
use Twiza\Solidarity\Domain\Reversal\ReversalPolicy;
use Twiza\Solidarity\Domain\SalesPoint\LocationType;
use Twiza\Solidarity\Infrastructure\Persistence\ReversalRepository;

final class CustomerReturnService
{
    /** @var ReversalRepository */
    private $repository;

    /** @var Clock */
    private $clock;

    /** @var \Db */
    private $db;

    public function __construct(
        ?ReversalRepository $repository = null,
        ?Clock $clock = null,
        ?\Db $db = null
    ) {
        $this->repository = $repository ?: new ReversalRepository();
        $this->clock = $clock ?: new Clock();
        $this->db = $db ?: \Db::getInstance();
    }

    public static function derivedKey(int $idAuthorization, int $idSalesPoint, string $marker): string
    {
        return 'ts_ret_' . $idAuthorization . '_' . substr(
            hash('sha256', $idSalesPoint . '|' . $marker), 0, 32);
    }

    /**
     * Record that goods came back, and against which allocations.
     *
     * `$lines` is a list of `['id_ts_fulfillment_allocation' => int,
     * 'returned_quantity' => int]`. The allocation matters: an item may have
     * left on three batches, and "three units came back" does not say which
     * batch they were, unless the allocation is named.
     *
     * @param array<int, array<string, mixed>> $lines
     *
     * @return array<string, mixed>
     */
    public function receive(
        int $idAuthorization,
        int $idSalesPoint,
        array $lines,
        int $idEmployee,
        string $marker = 'default',
        ?string $note = null
    ): array {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'A receipt must name the employee who took the goods in.');
        }

        if ($lines === []) {
            return self::refuse('no_lines', 'A return with no lines records nothing.');
        }

        $now = $this->clock->now();
        $key = self::derivedKey($idAuthorization, $idSalesPoint, $marker);

        $this->db->execute('START TRANSACTION');

        try {
            $existing = $this->repository->findReturnByOperationKey($key);

            if ($existing !== null) {
                $this->db->execute('ROLLBACK');

                return array_merge(
                    self::accept('already_received', 'That return was already recorded.',
                        (int) $existing['id_ts_customer_return']),
                    ['return_status' => (string) $existing['return_status']]
                );
            }

            $authorization = $this->repository->findAuthorizationForUpdate($idAuthorization);

            if ($authorization === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('authorization_missing', 'No such return authorization.');
            }

            $status = (string) $authorization['authorization_status'];

            if (!AuthorizationStatus::acceptsReceipt($status)) {
                $this->db->execute('ROLLBACK');

                return self::refuse('authorization_closed',
                    'A ' . $status . ' authorization cannot receive goods.');
            }

            $authorized = (int) $authorization['authorized_quantity'];
            $alreadyReceived = $this->repository->receivedQuantityForAuthorization($idAuthorization);
            $receivable = ReversalPolicy::receivableQuantity($authorized, $alreadyReceived);

            $total = 0;

            foreach ($lines as $line) {
                $total += max(0, (int) ($line['returned_quantity'] ?? 0));
            }

            if ($total <= 0) {
                $this->db->execute('ROLLBACK');

                return self::refuse('invalid_quantity', 'A return must record a positive quantity.');
            }

            if ($total > $receivable) {
                $this->db->execute('ROLLBACK');

                return array_merge(
                    self::refuse('exceeds_authorized', sprintf(
                        '%d unit(s) authorized, %d already received; %d may still come back.',
                        $authorized, $alreadyReceived, $receivable
                    )),
                    ['reason' => ReversalPolicy::REASON_EXCEEDS_AUTHORIZED,
                     'authorized_quantity' => $authorized, 'receivable' => $receivable]
                );
            }

            $idReturn = $this->repository->createReturn([
                'code' => $this->repository->nextReturnCode($now),
                'id_ts_return_authorization' => $idAuthorization,
                'id_ts_sales_point' => $idSalesPoint,
                'return_status' => ReturnStatus::EXPECTED,
                'operation_key' => $key,
                'payload_hash' => null,
                'notes_internal' => $note,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($idReturn <= 0) {
                $this->db->execute('ROLLBACK');

                return self::refuse('return_not_written', 'The return could not be written.');
            }

            $created = [];

            foreach ($lines as $line) {
                $idAllocation = (int) ($line['id_ts_fulfillment_allocation'] ?? 0);
                $quantity = (int) ($line['returned_quantity'] ?? 0);

                if ($idAllocation <= 0 || $quantity <= 0) {
                    $this->db->execute('ROLLBACK');

                    return self::refuse('invalid_line',
                        'Every return line needs an allocation and a positive quantity.');
                }

                $allocation = $this->repository->originalAllocation($idAllocation);

                if ($allocation === null) {
                    $this->db->execute('ROLLBACK');

                    return self::refuse('allocation_missing',
                        'Allocation ' . $idAllocation . ' does not exist.');
                }

                if ((int) $allocation['id_ts_fulfillment_item']
                    !== (int) $authorization['id_ts_fulfillment_item']) {
                    $this->db->execute('ROLLBACK');

                    /* Returning against an allocation from a different line
                       would credit units that left on other goods entirely. */
                    return self::refuse('allocation_wrong_item',
                        'Allocation ' . $idAllocation . ' belongs to a different fulfillment line.');
                }

                $consumedOnAllocation = (int) $allocation['consumed_quantity'];
                $returnedAlready = $this->repository->returnedQuantityForAllocation($idAllocation);

                if ($quantity + $returnedAlready > $consumedOnAllocation) {
                    $this->db->execute('ROLLBACK');

                    return array_merge(
                        self::refuse('exceeds_allocation', sprintf(
                            '%d unit(s) left on allocation %d and %d already came back.',
                            $consumedOnAllocation, $idAllocation, $returnedAlready
                        )),
                        ['reason' => ReversalPolicy::REASON_EXCEEDS_CONSUMED]
                    );
                }

                $idItem = $this->repository->createReturnItem([
                    'id_ts_customer_return' => $idReturn,
                    'id_ts_fulfillment_item' => (int) $allocation['id_ts_fulfillment_item'],
                    'id_ts_fulfillment_allocation' => $idAllocation,
                    'returned_quantity' => $quantity,
                    /* Every disposition starts at zero. An inspector decides
                       where the units go; arriving decides nothing. */
                    'accepted_quantity' => 0,
                    'quarantined_quantity' => 0,
                    'damaged_quantity' => 0,
                    'rejected_quantity' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                if ($idItem <= 0) {
                    $this->db->execute('ROLLBACK');

                    return self::refuse('item_not_written', 'A return line could not be written.');
                }

                /* A pending inspection per line, so "not inspected yet" is a
                   row somebody can see rather than an absence. */
                $this->repository->createInspection([
                    'id_ts_customer_return' => $idReturn,
                    'id_ts_customer_return_item' => $idItem,
                    'inspection_status' => 'pending',
                    'decision' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $created[] = $idItem;
            }

            $this->repository->transitionReturn($idReturn, ReturnStatus::EXPECTED, ReturnStatus::RECEIVED, [
                'received_by_employee' => $idEmployee,
                'received_at' => $now,
                'updated_at' => $now,
            ]);

            $this->repository->transitionReturn($idReturn, ReturnStatus::RECEIVED, ReturnStatus::INSPECTION,
                ['updated_at' => $now]);

            $this->db->execute('COMMIT');

            /* Derived AFTER the commit, so the count it reads is the committed
               one rather than one this transaction can still roll back. */
            (new ReturnAuthorizationService($this->repository))->refreshStatus($idAuthorization);

            return array_merge(
                self::accept('received', 'Return received and awaiting inspection.', $idReturn),
                ['items' => $created, 'returned_quantity' => $total,
                 'return_status' => ReturnStatus::INSPECTION]
            );
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse('receipt_failed',
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /**
     * Inspect one returned line and say where its units go.
     *
     * @param array<string, int>    $dispositions accepted/quarantined/damaged/rejected
     * @param array<string, int>    $locations    accepted/quarantine/damaged location ids
     * @param array<int, string>    $findings     observation codes
     *
     * @return array<string, mixed>
     */
    public function inspect(
        int $idReturnItem,
        string $decision,
        array $dispositions,
        array $locations,
        array $findings,
        int $idEmployee,
        ?string $note = null
    ): array {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'An inspection must name the inspector.');
        }

        if (!InspectionDecision::isValid($decision)) {
            return self::refuse('invalid_decision', 'That inspection decision is not declared.');
        }

        foreach ($findings as $code) {
            if (!ReturnFindingCode::isValid((string) $code)) {
                return self::refuse('invalid_finding', 'Finding "' . $code . '" is not declared.');
            }
        }

        $accepted = max(0, (int) ($dispositions['accepted'] ?? 0));
        $quarantined = max(0, (int) ($dispositions['quarantined'] ?? 0));
        $damaged = max(0, (int) ($dispositions['damaged'] ?? 0));
        $rejected = max(0, (int) ($dispositions['rejected'] ?? 0));

        $now = $this->clock->now();

        $this->db->execute('START TRANSACTION');

        try {
            $item = $this->findReturnItemForUpdate($idReturnItem);

            if ($item === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('item_missing', 'No such return line.');
            }

            $return = $this->repository->findReturnForUpdate((int) $item['id_ts_customer_return']);

            if ($return === null || !ReturnStatus::isMutable((string) $return['return_status'])) {
                $this->db->execute('ROLLBACK');

                return self::refuse('return_not_inspectable',
                    'That return can no longer be inspected.');
            }

            /* THE invariant: every unit that came back has to be somewhere. */
            $balance = ReversalPolicy::checkDispositions(
                (int) $item['returned_quantity'], $accepted, $quarantined, $damaged, $rejected);

            if (!$balance['ok']) {
                $this->db->execute('ROLLBACK');

                return array_merge(
                    self::refuse('dispositions_unbalanced', sprintf(
                        '%d unit(s) came back but the dispositions add up to %d.',
                        $balance['returned'], $balance['sum']
                    )),
                    ['reason' => $balance['reason']]
                );
            }

            /* The decision is a summary of the numbers. A summary that
               disagrees with them is worse than no summary. */
            $match = InspectionDecision::matchesDispositions(
                $decision, $accepted, $quarantined, $damaged, $rejected);

            if (!$match['ok']) {
                $this->db->execute('ROLLBACK');

                return array_merge(
                    self::refuse('decision_mismatch',
                        'The decision does not describe the dispositions.'),
                    ['reason' => $match['reason']]
                );
            }

            /* A critical finding and a sellable restock cannot coexist. Not
               "should be reviewed" — cannot. A contaminated or expired item on
               a shelf is somebody getting ill (ADR-175). */
            $codes = array_map('strval', $findings);
            $permit = ReturnFindingCode::permitSellable($codes);
            $wantsSellable = $accepted > 0
                && (int) ($locations['accepted'] ?? 0) > 0
                && $this->locationTypeOf((int) $locations['accepted']) === LocationType::SELLABLE;

            if ($wantsSellable && !$permit['ok']) {
                $this->db->execute('ROLLBACK');

                return array_merge(
                    self::refuse('sellable_blocked', sprintf(
                        'These units cannot go back on sale: %s.', implode(', ', $permit['blocking'])
                    )),
                    ['reason' => ReversalPolicy::REASON_SELLABLE_BLOCKED,
                     'blocking_findings' => $permit['blocking']]
                );
            }

            /* Each destination must be the right KIND of place. Damaged goods
               in a sellable location is the same failure by another route. */
            $placement = $this->checkLocations($accepted, $quarantined, $damaged, $locations);

            if (!$placement['ok']) {
                $this->db->execute('ROLLBACK');

                return array_merge(
                    self::refuse('location_wrong_kind', $placement['message']),
                    ['reason' => ReversalPolicy::REASON_LOCATION_WRONG_KIND]
                );
            }

            $this->repository->updateReturnItemDispositions($idReturnItem, [
                'accepted_quantity' => $accepted,
                'quarantined_quantity' => $quarantined,
                'damaged_quantity' => $damaged,
                'rejected_quantity' => $rejected,
                'id_ts_storage_location_accepted' => (int) ($locations['accepted'] ?? 0) ?: null,
                'id_ts_storage_location_quarantine' => (int) ($locations['quarantine'] ?? 0) ?: null,
                'id_ts_storage_location_damaged' => (int) ($locations['damaged'] ?? 0) ?: null,
                'updated_at' => $now,
            ]);

            $inspection = $this->repository->findInspectionForItem($idReturnItem);

            if ($inspection === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('inspection_missing', 'That line has no inspection record.');
            }

            $this->repository->completeInspection((int) $inspection['id_ts_return_inspection'], [
                'inspection_status' => 'completed',
                'decision' => $decision,
                'inspected_by_employee' => $idEmployee,
                'inspected_at' => $now,
                'notes_internal' => $note,
                'updated_at' => $now,
            ]);

            foreach (array_unique($codes) as $code) {
                $this->repository->createFinding([
                    'id_ts_return_inspection' => (int) $inspection['id_ts_return_inspection'],
                    'finding_code' => $code,
                    'affected_quantity' => 0,
                    'note' => null,
                    'recorded_by_employee' => $idEmployee,
                    'created_at' => $now,
                ]);
            }

            $this->db->execute('COMMIT');

            /* Once every line has been inspected the return is ready. */
            $this->markReadyIfComplete((int) $item['id_ts_customer_return']);

            return array_merge(
                self::accept('inspected', 'Inspection recorded.',
                    (int) $item['id_ts_customer_return']),
                [
                    'id_ts_customer_return_item' => $idReturnItem,
                    'decision' => $decision,
                    'accepted' => $accepted, 'quarantined' => $quarantined,
                    'damaged' => $damaged, 'rejected' => $rejected,
                ]
            );
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse('inspection_failed',
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /**
     * Move a return to ready-to-commit once every line has been inspected.
     *
     * @return array<string, mixed>
     */
    public function markReadyIfComplete(int $idReturn): array
    {
        $return = $this->repository->findReturn($idReturn);

        if ($return === null) {
            return self::refuse('return_missing', 'No such return.');
        }

        $pending = 0;

        foreach ($this->repository->inspectionsForReturn($idReturn) as $inspection) {
            if ((string) $inspection['inspection_status'] !== 'completed') {
                ++$pending;
            }
        }

        if ($pending > 0) {
            return array_merge(
                self::accept('still_inspecting', $pending . ' line(s) still to inspect.', $idReturn),
                ['pending_inspections' => $pending]
            );
        }

        $now = $this->clock->now();

        return $this->repository->transitionReturn($idReturn, (string) $return['return_status'],
            ReturnStatus::READY_TO_COMMIT, ['updated_at' => $now])
            ? self::accept('ready_to_commit', 'Every line is inspected. Ready to commit.', $idReturn)
            : self::accept('already_beyond_inspection', 'Nothing to do.', $idReturn);
    }

    /**
     * @param array<string, int> $locations
     *
     * @return array{ok: bool, message: string}
     */
    private function checkLocations(int $accepted, int $quarantined, int $damaged, array $locations): array
    {
        $rules = [
            ['quantity' => $accepted, 'key' => 'accepted',
             'allowed' => [LocationType::SELLABLE, LocationType::GENERAL, LocationType::RETURNS,
                 LocationType::DISPLAY, LocationType::RECEIVING]],
            ['quantity' => $quarantined, 'key' => 'quarantine',
             'allowed' => [LocationType::QUARANTINE]],
            ['quantity' => $damaged, 'key' => 'damaged',
             'allowed' => [LocationType::DAMAGED]],
        ];

        foreach ($rules as $rule) {
            if ($rule['quantity'] <= 0) {
                continue;
            }

            $id = (int) ($locations[$rule['key']] ?? 0);

            if ($id <= 0) {
                return ['ok' => false,
                    'message' => 'The ' . $rule['key'] . ' units need a location.'];
            }

            $type = $this->locationTypeOf($id);

            if ($type === null) {
                return ['ok' => false, 'message' => 'Location ' . $id . ' does not exist.'];
            }

            if (!in_array($type, $rule['allowed'], true)) {
                return ['ok' => false, 'message' => sprintf(
                    'The %s units were sent to a "%s" location; expected one of: %s.',
                    $rule['key'], $type, implode(', ', $rule['allowed'])
                )];
            }
        }

        return ['ok' => true, 'message' => 'every destination is the right kind of place'];
    }

    private function locationTypeOf(int $idLocation): ?string
    {
        $value = $this->db->getValue(
            'SELECT `location_type` FROM `' . _DB_PREFIX_ . 'ts_storage_location`
             WHERE `id_ts_storage_location` = ' . (int) $idLocation
        );

        return $value === false || $value === null || $value === '' ? null : (string) $value;
    }

    /** @return array<string, mixed>|null */
    private function findReturnItemForUpdate(int $id): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . ReversalRepository::TABLE_RETURN_ITEM . '`
             WHERE `id_ts_customer_return_item` = ' . (int) $id . ' FOR UPDATE'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<string, mixed> */
    private static function accept(string $code, string $message, int $id): array
    {
        return [
            'ok' => true, 'code' => $code, 'message' => $message,
            'id_ts_customer_return' => $id,
            'policy_version' => ReversalPolicy::VERSION,
            /* Receiving and inspecting write nothing to the ledger. */
            'ledger_changed' => false, 'stock_created' => 0,
            'money_moved' => false, 'refund_executed' => false,
        ];
    }

    /** @return array<string, mixed> */
    private static function refuse(string $code, string $message, int $id = 0): array
    {
        return [
            'ok' => false, 'code' => $code, 'message' => $message,
            'id_ts_customer_return' => $id,
            'policy_version' => ReversalPolicy::VERSION,
            'ledger_changed' => false, 'stock_created' => 0,
            'money_moved' => false, 'refund_executed' => false,
        ];
    }
}
