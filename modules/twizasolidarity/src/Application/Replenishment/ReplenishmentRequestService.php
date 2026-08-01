<?php
/**
 * TWIZA Solidarity — asking a cooperative for something, and committing to it.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  APPROVAL IS HUMAN. THERE IS NO OTHER PATH.                             │
 * │                                                                         │
 * │  `approve()` requires an employee id and refuses without one. No policy │
 * │  calculation calls it, no schedule calls it, and nothing derives an     │
 * │  approval from a suggestion. A policy can say "you are low"; only a     │
 * │  person can commit TWIZA to asking a cooperative to make something      │
 * │  (ADR-144).                                                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Approval FREEZES the commercial terms onto the line. When the cooperative
 * later raises its price, the approved request keeps saying what was agreed —
 * because "what did we agree" and "what does the offer say today" are
 * different questions, and only the first one settles a dispute (ADR-147).
 *
 * A frozen price is NOT an amount owed. Nothing here is a settlement, an
 * invoice, or a payment. That is P12's, and P12 does not exist yet.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Replenishment;

use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Replenishment\RequestSource;
use Twiza\Solidarity\Domain\Replenishment\RequestStatus;
use Twiza\Solidarity\Infrastructure\Persistence\ReplenishmentRepository;

final class ReplenishmentRequestService
{
    /** @var ReplenishmentRepository */
    private $repository;

    /** @var ReplenishmentOfferSelectionService */
    private $offers;

    /** @var ReplenishmentNeedService */
    private $needs;

    /** @var Clock */
    private $clock;

    /** @var \Db */
    private $db;

    public function __construct(
        ?ReplenishmentRepository $repository = null,
        ?ReplenishmentOfferSelectionService $offers = null,
        ?ReplenishmentNeedService $needs = null,
        ?Clock $clock = null,
        ?\Db $db = null
    ) {
        $this->repository = $repository ?: new ReplenishmentRepository();
        $this->offers = $offers ?: new ReplenishmentOfferSelectionService();
        $this->needs = $needs ?: new ReplenishmentNeedService();
        $this->clock = $clock ?: new Clock();
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * The operation key of a request.
     *
     * Derived from the point, the employee and the payload. NOT from the
     * clock alone: a key that was only a timestamp would make a
     * double-clicked button two requests, which is the exact thing a key
     * exists to prevent.
     */
    public static function derivedKey(int $idSalesPoint, int $idEmployee, string $payloadHash): string
    {
        return 'ts_repl_' . $idSalesPoint . '_' . $idEmployee . '_' . substr($payloadHash, 0, 24);
    }

    /**
     * @param array<int, array<string, mixed>> $lines
     */
    public static function payloadHash(int $idSalesPoint, array $lines): string
    {
        $normalised = array_map(static function (array $l): array {
            return [
                'p' => (int) ($l['id_product'] ?? 0),
                'a' => (int) ($l['id_product_attribute'] ?? 0),
                'q' => (int) ($l['requested_quantity'] ?? 0),
            ];
        }, $lines);

        /* Sorted, so the same lines in a different order are the same request.
           An operator who re-types a list in a different sequence has not made
           a different request. */
        usort($normalised, static function (array $a, array $b): int {
            return [$a['p'], $a['a']] <=> [$b['p'], $b['a']];
        });

        return hash('sha256', json_encode(['point' => $idSalesPoint, 'lines' => $normalised]));
    }

    /**
     * Create a draft request.
     *
     * @param array<int, array<string, mixed>> $lines
     *
     * @return array<string, mixed>
     */
    public function createDraft(
        int $idSalesPoint,
        array $lines,
        int $idEmployee,
        string $source = RequestSource::MANUAL,
        ?string $notes = null
    ): array {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'A request must name the employee who raised it.');
        }

        if (!RequestSource::isWritable($source)) {
            /* `availability_alert` is declared and never written by P11. A
               source the code cannot produce is safer than one it produces by
               accident. */
            return self::refuse('source_not_writable', 'That request source is not available in this phase.');
        }

        $lines = array_values(array_filter($lines, static function (array $l): bool {
            return (int) ($l['requested_quantity'] ?? 0) > 0 && (int) ($l['id_product'] ?? 0) > 0;
        }));

        if ($lines === []) {
            return self::refuse('no_lines', 'A request needs at least one line with a positive quantity.');
        }

        $now = $this->clock->now();
        $hash = self::payloadHash($idSalesPoint, $lines);
        $key = self::derivedKey($idSalesPoint, $idEmployee, $hash);

        $existing = $this->repository->findRequestByOperationKey($key);

        if ($existing !== null) {
            if ((string) $existing['payload_hash'] === $hash) {
                return self::accept('already_requested', 'That request already exists.',
                    (int) $existing['id_ts_replenishment_request']);
            }

            return self::refuse('request_conflict',
                'That operation key was used for a different request.',
                (int) $existing['id_ts_replenishment_request']);
        }

        $this->db->execute('START TRANSACTION');

        try {
            $idRequest = $this->repository->createRequest([
                'code' => $this->repository->nextRequestCode($now),
                'id_ts_sales_point' => $idSalesPoint,
                'request_status' => RequestStatus::DRAFT,
                'request_source' => $source,
                'priority' => 'normal',
                'requested_by_employee' => $idEmployee,
                'requested_at' => $now,
                'operation_key' => $key,
                'payload_hash' => $hash,
                'notes_internal' => $notes,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($idRequest <= 0) {
                $this->db->execute('ROLLBACK');

                return self::refuse('request_not_written', 'The request could not be written.');
            }

            foreach ($lines as $line) {
                $id = $this->repository->createRequestItem([
                    'id_ts_replenishment_request' => $idRequest,
                    'id_ts_replenishment_need' => isset($line['id_ts_replenishment_need'])
                        && (int) $line['id_ts_replenishment_need'] > 0
                        ? (int) $line['id_ts_replenishment_need'] : null,
                    'id_product' => (int) $line['id_product'],
                    'id_product_attribute' => (int) ($line['id_product_attribute'] ?? 0),
                    'requested_quantity' => (int) $line['requested_quantity'],
                    /* Optional in draft. Required before approval. */
                    'id_ts_cooperative_product_offer' => isset($line['id_ts_cooperative_product_offer'])
                        && (int) $line['id_ts_cooperative_product_offer'] > 0
                        ? (int) $line['id_ts_cooperative_product_offer'] : null,
                    'item_status' => 'draft',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                if ($id <= 0) {
                    $this->db->execute('ROLLBACK');

                    return self::refuse('item_not_written', 'A request line could not be written.');
                }
            }

            $this->db->execute('COMMIT');

            return array_merge(
                self::accept('draft_created', 'Draft created.', $idRequest),
                ['items' => count($lines)]
            );
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse('request_conflict', get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /**
     * Approve a request. An employee, always.
     *
     * @return array<string, mixed>
     */
    public function approve(int $idRequest, int $idEmployee, bool $overrideZeroNeed = false, ?string $overrideReason = null): array
    {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'An approval must name the employee who made it.');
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

            if (RequestStatus::isApproved($status)) {
                $this->db->execute('ROLLBACK');

                return self::accept('already_approved', 'That request is already approved.', $idRequest);
            }

            if (!RequestStatus::canTransition($status, RequestStatus::APPROVED)) {
                $this->db->execute('ROLLBACK');

                return self::refuse('not_approvable', 'A ' . $status . ' request cannot be approved.', $idRequest);
            }

            $items = $this->repository->requestItems($idRequest, true);

            if ($items === []) {
                $this->db->execute('ROLLBACK');

                return self::refuse('no_lines', 'A request with no lines cannot be approved.', $idRequest);
            }

            $warnings = [];
            $zeroNeeds = 0;

            foreach ($items as $item) {
                $idItem = (int) $item['id_ts_replenishment_request_item'];
                $idOffer = (int) ($item['id_ts_cooperative_product_offer'] ?? 0);

                /* AN OFFER IS REQUIRED. An approved line with no offer names
                   no cooperative, and nobody can convert it into a shipment. */
                if ($idOffer <= 0) {
                    $this->db->execute('ROLLBACK');

                    return self::refuse('offer_required',
                        'Line ' . $idItem . ' has no offer; approval needs one on every line.', $idRequest);
                }

                /* Revalidated HERE, not trusted from the draft: eligibility can
                   lapse between a draft being prepared and somebody approving it. */
                $check = $this->offers->validateSelection(
                    $idOffer, (int) $item['id_product'], (int) $item['id_product_attribute']);

                if (!$check['ok']) {
                    $this->db->execute('ROLLBACK');

                    return self::refuse((string) $check['code'],
                        'Line ' . $idItem . ': ' . (string) $check['message'], $idRequest);
                }

                $approved = $item['approved_quantity'] === null
                    ? (int) $item['requested_quantity']
                    : (int) $item['approved_quantity'];

                if ($approved <= 0) {
                    $this->db->execute('ROLLBACK');

                    return self::refuse('invalid_quantity',
                        'Line ' . $idItem . ' has a non-positive approved quantity.', $idRequest);
                }

                /* The need is RECOMPUTED, never trusted from the snapshot. The
                   shelf may have been restocked since the draft was raised, and
                   approving then would order goods nobody needs. */
                $policy = $this->repository->findActivePolicy(
                    (int) $item['id_product'], (int) $item['id_product_attribute'],
                    (int) $request['id_ts_sales_point']);

                if ($policy !== null) {
                    $current = $this->needs->calculate((int) $policy['id_ts_replenishment_policy']);

                    if (!empty($current['ok']) && (int) $current['snapshot']['suggested_quantity'] === 0) {
                        ++$zeroNeeds;
                        $warnings[] = 'Line ' . $idItem . ': the current need is zero.';
                    }
                }

                /* FREEZE the terms. */
                $quote = $this->offers->quoteFor($idOffer);

                if ($quote === null) {
                    $this->db->execute('ROLLBACK');

                    return self::refuse('offer_missing', 'Line ' . $idItem . ': the offer vanished.', $idRequest);
                }

                $this->repository->updateRequestItem($idItem, array_merge($quote, [
                    'approved_quantity' => $approved,
                    'item_status' => 'approved',
                    'updated_at' => $now,
                ]));
            }

            /* Every line already covered: refuse unless somebody says why. */
            if ($zeroNeeds === count($items) && !$overrideZeroNeed) {
                $this->db->execute('ROLLBACK');

                return array_merge(
                    self::refuse('need_already_met',
                        'Every line on this request is already covered by current supply.', $idRequest),
                    ['warnings' => $warnings, 'override_available' => true]
                );
            }

            if ($zeroNeeds > 0 && $overrideZeroNeed && ($overrideReason === null || trim($overrideReason) === '')) {
                $this->db->execute('ROLLBACK');

                return self::refuse('override_reason_required',
                    'Overriding a met need requires a reason.', $idRequest);
            }

            $note = $overrideReason !== null && trim($overrideReason) !== ''
                ? trim(((string) $request['notes_internal']) . "\nOverride: " . trim($overrideReason))
                : $request['notes_internal'];

            if (!$this->repository->transitionRequest($idRequest, $status, RequestStatus::APPROVED, [
                'approved_by_employee' => $idEmployee,
                'approved_at' => $now,
                'notes_internal' => $note,
                'updated_at' => $now,
            ])) {
                $this->db->execute('ROLLBACK');

                return self::refuse('not_approvable', 'The request could not be approved.', $idRequest);
            }

            $this->db->execute('COMMIT');

            return array_merge(
                self::accept('approved', 'Approved.', $idRequest),
                ['warnings' => $warnings, 'lines' => count($items)]
            );
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse('request_conflict', get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /** Cancel a request. History is kept; nothing is deleted. */
    public function cancel(int $idRequest, int $idEmployee, string $reason): array
    {
        if ($idEmployee <= 0 || trim($reason) === '') {
            return self::refuse('reason_required', 'A cancellation needs an employee and a reason.');
        }

        $now = $this->clock->now();
        $request = $this->repository->findRequest($idRequest);

        if ($request === null) {
            return self::refuse('request_missing', 'No such request.');
        }

        $status = (string) $request['request_status'];

        /* A converted request has shipments behind it. Cancelling it here
           would leave those shipments expecting goods for a request that says
           it was abandoned — and P6 owns a shipment once it exists. */
        if ($status === RequestStatus::CONVERTED_TO_SHIPMENT) {
            return self::refuse('already_converted',
                'That request became a shipment; cancel the shipment in receiving instead.', $idRequest);
        }

        if (!$this->repository->transitionRequest($idRequest, $status, RequestStatus::CANCELLED, [
            'cancelled_by_employee' => $idEmployee,
            'cancelled_at' => $now,
            'cancellation_reason' => substr(trim($reason), 0, 250),
            'updated_at' => $now,
        ])) {
            return self::refuse('not_cancellable', 'A ' . $status . ' request cannot be cancelled.', $idRequest);
        }

        return self::accept('cancelled', 'Cancelled.', $idRequest);
    }

    /** @return array<string, mixed> */
    private static function accept(string $code, string $message, int $id): array
    {
        return [
            'ok' => true, 'code' => $code, 'message' => $message,
            'id_ts_replenishment_request' => $id,
            'stock_changed' => false, 'movement_created' => false, 'shipment_created' => false,
        ];
    }

    /** @return array<string, mixed> */
    private static function refuse(string $code, string $message, int $id = 0): array
    {
        return [
            'ok' => false, 'code' => $code, 'message' => $message,
            'id_ts_replenishment_request' => $id,
            'stock_changed' => false, 'movement_created' => false, 'shipment_created' => false,
        ];
    }
}
