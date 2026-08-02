<?php
/**
 * TWIZA Solidarity — the stock ledger.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THERE IS NO "SET THE QUANTITY" OPERATION.                              │
 * │                                                                         │
 * │  Every change in stock is a new, immutable movement. The balance of     │
 * │  anything is the SUM of the movements that apply to it. Nothing is      │
 * │  stored that could disagree (ADR-053).                                  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Three guarantees this class exists to provide:
 *
 *  1. **No negative stock.** The balance is recomputed INSIDE the transaction,
 *     after the batch row is locked with `SELECT … FOR UPDATE`. A `SUM()` taken
 *     before the lock is worthless: two concurrent requests would both read a
 *     sufficient balance and both write (ADR-058).
 *
 *  2. **No duplicate movement.** `idempotency_key` is UNIQUE in the schema, so
 *     a retry cannot insert twice even if two requests race past the same
 *     check. Same key + same payload returns the existing movement; same key +
 *     different payload is refused (ADR-057).
 *
 *  3. **Atomic pairs.** A transfer writes two movements or none. A correction
 *     of a transfer corrects both sides or neither.
 *
 * Lock ordering is fixed — batches ascending by id, then locations ascending
 * by id — because two operations taking the same locks in opposite orders is
 * how deadlocks are made (ADR-059).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Stock;

use Twiza\Solidarity\Domain\Stock\ActorType;
use Twiza\Solidarity\Domain\Stock\BatchStatus;
use Twiza\Solidarity\Domain\Stock\IdempotencyKey;
use Twiza\Solidarity\Domain\Stock\MovementType;
use Twiza\Solidarity\Domain\Stock\ReferenceType;
use Twiza\Solidarity\Domain\Stock\StockValidator;
use Twiza\Solidarity\Infrastructure\Persistence\StockRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

final class StockLedgerService
{
    /* Outcomes. Never a bare boolean: the caller must be able to tell a
       refusal from a failure, and a retry from a fresh write. */
    public const OK = 'ok';
    public const ALREADY_APPLIED = 'already_applied';
    public const IDEMPOTENCY_CONFLICT = 'idempotency_conflict';
    public const INVALID = 'invalid';
    public const INSUFFICIENT_STOCK = 'insufficient_stock';
    public const BATCH_REFUSED = 'batch_refused';
    public const ALREADY_REVERSED = 'already_reversed';
    public const FAILED = 'failed';
    /* A transfer side was handed to the single-movement correction path. */
    public const TRANSFER_PAIR_REQUIRED = 'transfer_pair_required';
    /* The stored transfer is not a sound pair, so it is not correctable. */
    public const MALFORMED_TRANSFER = 'malformed_transfer';
    /* The batch already carries a different opening operation. */
    public const OPENING_CONFLICT = 'opening_conflict';

    /** @var \Db */
    private $db;

    /** @var StockRepository */
    private $repository;

    /** @var Logger */
    private $logger;

    /** @var string[] */
    private $errors = [];

    public function __construct(?\Db $db = null, ?StockRepository $repository = null, ?Logger $logger = null)
    {
        $this->db = $db ?: \Db::getInstance();
        $this->repository = $repository ?: new StockRepository($this->db);
        $this->logger = $logger ?: new Logger();
    }

    /** @return string[] */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /* ═══════════════════════ Derived balances ═══════════════════════ */

    public function balanceOfBatch(int $idBatch): int
    {
        return $this->repository->batchBalance($idBatch);
    }

    public function balanceOfBatchLocation(int $idBatch, int $idLocation): int
    {
        return $this->repository->batchLocationBalance($idBatch, $idLocation);
    }

    public function balanceOfOffer(int $idOffer): int
    {
        return $this->repository->offerBalance($idOffer);
    }

    /* ═══════════════════════ Posting a movement ═══════════════════════ */

    /**
     * Post one movement.
     *
     * @param array<string, mixed> $movement
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    public function post(array $movement): array
    {
        $this->errors = [];

        $forbidden = StockValidator::detectForbiddenFields($movement);
        if ($forbidden !== []) {
            return $this->refuse(self::INVALID, ['Unsupported fields were submitted: ' . implode(', ', $forbidden)]);
        }

        /* An opening is a lifecycle operation, not a movement anyone may post.
           Letting it through here is how a batch ends up with two openings
           (ADR-066): the generic path has no idea one already exists. */
        if (MovementType::isOpening((string) ($movement['movement_type'] ?? ''))) {
            return $this->refuse(self::INVALID, [
                'An opening balance cannot be posted as a plain movement. Use the opening operation.',
            ]);
        }

        /* Same reasoning for a receipt: it is the tail of a receiving commit,
           which owns the inspection, the dispositions and the locations. The
           generic path knows none of that (ADR-078). */
        if (MovementType::isReceipt((string) ($movement['movement_type'] ?? ''))) {
            return $this->refuse(self::INVALID, [
                'A receipt cannot be posted as a plain movement. Commit a receiving session instead.',
            ]);
        }

        /* And the same for a sale. A `sale_out` exists because a confirmed
           reservation was consumed by an operator asserting that goods left
           custody. Posted here it would take stock out of the ledger with no
           order behind it, no allocation to consume, and no reservation to
           close — the exact discrepancy the ledger exists to prevent
           (ADR-131). */
        if (MovementType::isSale((string) ($movement['movement_type'] ?? ''))) {
            return $this->refuse(self::INVALID, [
                'A sale cannot be posted as a plain movement. Execute a fulfillment instead.',
            ]);
        }

        /* And the same for a customer return. Posted here it would create
           stock with no authorization behind it, no inspection deciding where
           the units may go, and no link to the allocation they originally left
           on — which is precisely how returned goods end up back on a shelf
           without anybody having looked at them (ADR-175). */
        if (MovementType::isCustomerReturn((string) ($movement['movement_type'] ?? ''))) {
            return $this->refuse(self::INVALID, [
                'A customer return cannot be posted as a plain movement. Commit a customer return instead.',
            ]);
        }

        $key = trim((string) ($movement['idempotency_key'] ?? ''));
        $fingerprint = IdempotencyKey::fingerprint($movement);

        /* A retry that arrives before we take any lock. The same check runs
           again inside the transaction; this one just avoids the work. */
        $existing = $this->repository->findMovementByIdempotencyKey($key);
        if ($existing !== null) {
            return $this->resolveExisting($existing, $fingerprint);
        }

        $this->db->execute('START TRANSACTION');

        try {
            $idBatch = (int) ($movement['id_ts_stock_batch'] ?? 0);

            /* 1. Lock the batch row. Everything after this is serialised
                  against any other operation touching the same batch. */
            $batch = $this->lockBatch($idBatch);

            if ($batch === null) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::INVALID, ['The batch does not exist.']);
            }

            /* 2. Re-check idempotency under the lock. */
            $existing = $this->repository->findMovementByIdempotencyKey($key);
            if ($existing !== null) {
                $this->db->execute('ROLLBACK');

                return $this->resolveExisting($existing, $fingerprint);
            }

            /* 3. Validate against the world as it is right now. */
            $context = $this->buildContext($batch, (int) ($movement['id_ts_storage_location'] ?? 0));
            $errors = StockValidator::validateMovement($movement, $context);

            if ($errors !== []) {
                $this->db->execute('ROLLBACK');

                $status = BatchStatus::isValid((string) ($context['batch_status'] ?? ''))
                    && !BatchStatus::accepts((string) $context['batch_status'], (string) ($movement['movement_type'] ?? ''))
                        ? self::BATCH_REFUSED
                        : self::INVALID;

                return $this->refuse($status, $errors);
            }

            /* 4. The balance check, inside the transaction, after the lock. */
            $delta = (int) $movement['quantity_delta'];

            if ($delta < 0) {
                $idLocation = (int) $movement['id_ts_storage_location'];
                $current = $this->repository->batchLocationBalance($idBatch, $idLocation);

                if ($current + $delta < 0) {
                    $this->db->execute('ROLLBACK');

                    return $this->refuse(self::INSUFFICIENT_STOCK, [sprintf(
                        'Not enough stock: the location holds %d and the movement would take %d.',
                        $current,
                        abs($delta)
                    )]);
                }
            }

            /* 5. Write. */
            $id = $this->insertMovement($movement, $fingerprint);

            if ($id <= 0) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::FAILED, ['The movement could not be written.']);
            }

            $this->db->execute('COMMIT');

            return ['status' => self::OK, 'id' => $id, 'errors' => []];
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');
            $this->logger->error('Ledger post failed', ['message' => $e->getMessage()]);

            return $this->refuse(self::FAILED, ['The movement could not be written.']);
        }
    }

    /* ═══════════════════════ Receiving a receipt ═══════════════════════ */

    /**
     * Post one `receipt_in`, INSIDE a transaction the caller already holds.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  THIS METHOD OPENS NO TRANSACTION AND TAKES NO LOCK.              │
     * │                                                                   │
     * │  MySQL has no nested transactions: a `START TRANSACTION` inside an │
     * │  open one implicitly COMMITS it. A receipt commit posts several    │
     * │  movements and must be atomic across all of them, so it owns the   │
     * │  transaction and the locks, and this writes within them (ADR-077). │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * The caller is `ReceivingCommitService`, which has already locked the
     * session, the shipment, its items, its lines and the batch. Calling this
     * from anywhere else would post a receipt without those guarantees, which
     * is why `post()` refuses `receipt_in` outright.
     *
     * @param array<string, mixed> $movement
     * @param array<string, mixed> $batch     the locked batch row
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    public function postReceiptWithinTransaction(array $movement, array $batch): array
    {
        $this->errors = [];

        if (!MovementType::isReceipt((string) ($movement['movement_type'] ?? ''))) {
            return $this->refuse(self::INVALID, ['This path posts receipts only.']);
        }

        if ((int) ($movement['quantity_delta'] ?? 0) <= 0) {
            return $this->refuse(self::INVALID, ['A receipt must bring in a positive quantity.']);
        }

        if ((string) ($movement['reference_type'] ?? '') !== ReferenceType::RECEIVING) {
            return $this->refuse(self::INVALID, ['A receipt must be referenced as receiving.']);
        }

        if ((int) ($movement['reference_id'] ?? 0) <= 0 || (int) ($movement['reference_line_id'] ?? 0) <= 0) {
            return $this->refuse(self::INVALID, [
                'A receipt must name the receiving session and the receiving line it came from.',
            ]);
        }

        $fingerprint = IdempotencyKey::fingerprint($movement);

        /* A replayed commit finds its own earlier work here. */
        $existing = $this->repository->findMovementByIdempotencyKey(
            trim((string) ($movement['idempotency_key'] ?? ''))
        );

        if ($existing !== null) {
            return $this->resolveExisting($existing, $fingerprint);
        }

        $context = $this->buildContext($batch, (int) ($movement['id_ts_storage_location'] ?? 0));
        $errors = StockValidator::validateMovement($movement, $context);

        if ($errors !== []) {
            $status = BatchStatus::isValid((string) ($context['batch_status'] ?? ''))
                && !BatchStatus::accepts((string) $context['batch_status'], MovementType::RECEIPT_IN)
                    ? self::BATCH_REFUSED
                    : self::INVALID;

            return $this->refuse($status, $errors);
        }

        $id = $this->insertMovement($movement, $fingerprint);

        if ($id <= 0) {
            /* No rollback here — the caller owns the transaction and will roll
               the whole commit back. Rolling back from inside would undo work
               that is not ours to undo. */
            return $this->refuse(self::FAILED, ['The receipt movement could not be written.']);
        }

        return ['status' => self::OK, 'id' => $id, 'errors' => []];
    }

    /**
     * Post one return movement, INSIDE a transaction the caller already holds.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  THIS METHOD OPENS NO TRANSACTION AND TAKES NO LOCK.              │
     * │                                                                   │
     * │  Same reason as the receipt and the sale: MySQL has no nested      │
     * │  transactions, and a return commits every disposition atomically   │
     * │  or none of them. The caller — `CustomerReturnCommitService` —     │
     * │  owns the transaction and the locks (ADR-133, ADR-176).            │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * @param array<string, mixed> $movement
     * @param array<string, mixed> $batch    the return batch just created
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    public function postReturnWithinTransaction(array $movement, array $batch): array
    {
        $this->errors = [];

        if (!MovementType::isCustomerReturn((string) ($movement['movement_type'] ?? ''))) {
            return $this->refuse(self::INVALID, ['This path posts customer returns only.']);
        }

        /* POSITIVE ONLY. A return that took units out would be a second sale
           wearing a return's name. */
        if ((int) ($movement['quantity_delta'] ?? 0) <= 0) {
            return $this->refuse(self::INVALID, ['A return must bring in a positive quantity.']);
        }

        if ((string) ($movement['reference_type'] ?? '') !== ReferenceType::CUSTOMER_RETURN) {
            return $this->refuse(self::INVALID, ['A return must be referenced as a customer return.']);
        }

        /* Both references are required. `reference_line_id` is the returned
           line, which names the allocation the units left on — without it a
           return movement cannot be traced back to the sale it answers. */
        if ((int) ($movement['reference_id'] ?? 0) <= 0 || (int) ($movement['reference_line_id'] ?? 0) <= 0) {
            return $this->refuse(self::INVALID, [
                'A return must name the customer return and the returned line it came from.',
            ]);
        }

        $fingerprint = IdempotencyKey::fingerprint($movement);

        /* A replayed commit finds its own earlier work here. */
        $existing = $this->repository->findMovementByIdempotencyKey(
            trim((string) ($movement['idempotency_key'] ?? ''))
        );

        if ($existing !== null) {
            return $this->resolveExisting($existing, $fingerprint);
        }

        $context = $this->buildContext($batch, (int) ($movement['id_ts_storage_location'] ?? 0));
        $errors = StockValidator::validateMovement($movement, $context);

        if ($errors !== []) {
            return $this->refuse(self::INVALID, $errors);
        }

        $id = $this->insertMovement($movement, $fingerprint);

        if ($id <= 0) {
            /* No rollback here — the caller owns the transaction and will roll
               the whole commit back. */
            return $this->refuse(self::FAILED, ['The return movement could not be written.']);
        }

        return ['status' => self::OK, 'id' => $id, 'errors' => []];
    }
    /* ═══════════════════════ Consuming a sale ═══════════════════════ */

    /**
     * Post one `sale_out`, INSIDE a transaction the caller already holds.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  THIS METHOD OPENS NO TRANSACTION AND TAKES NO LOCK.              │
     * │                                                                   │
     * │  Same reason as the receipt: MySQL has no nested transactions, and │
     * │  a consumption posts every movement of one order atomically or     │
     * │  none of them. The caller owns the transaction and the locks       │
     * │  (ADR-133).                                                        │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * The caller is `FulfillmentConsumptionService`, which has already locked
     * the fulfillment, the reservation, the items, the allocations, the
     * batches and the locations, and has checked that every allocated unit is
     * still physically there. Calling this from anywhere else would post a
     * sale without any of that — which is why `post()` refuses `sale_out`.
     *
     * @param array<string, mixed> $movement
     * @param array<string, mixed> $batch    the locked batch row
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    public function postSaleWithinTransaction(array $movement, array $batch): array
    {
        $this->errors = [];

        if (!MovementType::isSale((string) ($movement['movement_type'] ?? ''))) {
            return $this->refuse(self::INVALID, ['This path posts sales only.']);
        }

        /* A sale takes stock OUT. A positive delta typed as a sale would grow
           the ledger every time somebody bought something. */
        if ((int) ($movement['quantity_delta'] ?? 0) >= 0) {
            return $this->refuse(self::INVALID, ['A sale must take a negative quantity.']);
        }

        if ((string) ($movement['reference_type'] ?? '') !== ReferenceType::FULFILLMENT) {
            return $this->refuse(self::INVALID, ['A sale must be referenced as a fulfillment.']);
        }

        if ((int) ($movement['reference_id'] ?? 0) <= 0 || (int) ($movement['reference_line_id'] ?? 0) <= 0) {
            return $this->refuse(self::INVALID, [
                'A sale must name the fulfillment and the allocation it came from.',
            ]);
        }

        /* An employee, never `system`. A sale is a person saying goods left. */
        if ((string) ($movement['actor_type'] ?? '') !== ActorType::EMPLOYEE
            || (int) ($movement['actor_id'] ?? 0) <= 0) {
            return $this->refuse(self::INVALID, ['A sale must be recorded by an employee actor.']);
        }

        $fingerprint = IdempotencyKey::fingerprint($movement);

        /* A replayed operation finds its own earlier work here. */
        $existing = $this->repository->findMovementByIdempotencyKey(
            trim((string) ($movement['idempotency_key'] ?? ''))
        );

        if ($existing !== null) {
            return $this->resolveExisting($existing, $fingerprint);
        }

        $context = $this->buildContext($batch, (int) ($movement['id_ts_storage_location'] ?? 0));
        $errors = StockValidator::validateMovement($movement, $context);

        if ($errors !== []) {
            $status = BatchStatus::isValid((string) ($context['batch_status'] ?? ''))
                && !BatchStatus::accepts((string) $context['batch_status'], MovementType::SALE_OUT)
                    ? self::BATCH_REFUSED
                    : self::INVALID;

            return $this->refuse($status, $errors);
        }

        /* The balance check, under the caller's lock. The consumption service
           checked this too; both checks stay, because this is the last line
           before the write and the one the ledger's own invariant rests on. */
        $idBatch = (int) $movement['id_ts_stock_batch'];
        $idLocation = (int) $movement['id_ts_storage_location'];
        $current = $this->repository->batchLocationBalance($idBatch, $idLocation);

        if ($current + (int) $movement['quantity_delta'] < 0) {
            return $this->refuse(self::INSUFFICIENT_STOCK, [sprintf(
                'Not enough stock: the location holds %d and the sale would take %d.',
                $current,
                abs((int) $movement['quantity_delta'])
            )]);
        }

        $id = $this->insertMovement($movement, $fingerprint);

        if ($id <= 0) {
            /* No rollback here — the caller owns the transaction. */
            return $this->refuse(self::FAILED, ['The sale movement could not be written.']);
        }

        return ['status' => self::OK, 'id' => $id, 'errors' => []];
    }

    /* ═══════════════════════ Opening a batch ═══════════════════════ */

    /**
     * Move a draft batch to open and post its opening balance, atomically.
     *
     * `opening_in` is NOT a receipt from a cooperative. It exists for
     * verification, initial migration, and administratively-authorised opening
     * stock. Real receiving arrives in P6, and the Back Office says so
     * (ADR-056).
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    public function openBatchWithOpeningBalance(
        int $idBatch,
        int $idLocation,
        int $quantity,
        string $idempotencyKey,
        string $actorType,
        ?int $actorId,
        string $reason,
        string $referenceType = ReferenceType::OPENING
    ): array {
        $this->errors = [];

        if ($quantity <= 0) {
            return $this->refuse(self::INVALID, ['An opening balance must be greater than zero.']);
        }

        /* An opening asserts that goods exist which no receipt accounts for.
           It must always say why, and by whose authority. */
        if (trim($reason) === '') {
            return $this->refuse(self::INVALID, ['An opening balance must record a reason.']);
        }

        $pairingErrors = self::validateOpeningProvenance($referenceType, $actorType, $actorId);

        if ($pairingErrors !== []) {
            return $this->refuse(self::INVALID, $pairingErrors);
        }

        $existing = $this->repository->findMovementByIdempotencyKey(trim($idempotencyKey));
        $movement = [
            'id_ts_stock_batch' => $idBatch,
            'id_ts_storage_location' => $idLocation,
            'movement_type' => MovementType::OPENING_IN,
            'quantity_delta' => $quantity,
            'idempotency_key' => $idempotencyKey,
            'reference_type' => $referenceType,
            'reason_note' => $reason,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
        ];

        if ($existing !== null) {
            return $this->resolveExisting($existing, IdempotencyKey::fingerprint($movement));
        }

        $this->db->execute('START TRANSACTION');

        try {
            $batch = $this->lockBatch($idBatch);

            if ($batch === null) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::INVALID, ['The batch does not exist.']);
            }

            /* Re-check the retry under the lock, then the one-opening rule.
               Two operators clicking at once must not produce two openings. */
            $existing = $this->repository->findMovementByIdempotencyKey(trim($idempotencyKey));

            if ($existing !== null) {
                $this->db->execute('ROLLBACK');

                return $this->resolveExisting($existing, IdempotencyKey::fingerprint($movement));
            }

            if ($this->repository->openingCount($idBatch) > 0) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::OPENING_CONFLICT, [
                    'This batch already has an opening balance. Post an adjustment instead of a second opening.',
                ]);
            }

            /* Only a draft or an open-but-unopened batch may receive one.
               A blocked batch still accepts inflow generally — but not this:
               an opening now would be a claim about the past, and blocking
               exists precisely because that past is in doubt (P5.5.4 rule 11).
               Closed and archived are refused for the same reason. */
            if (!in_array((string) $batch['status'], [BatchStatus::DRAFT, BatchStatus::OPEN], true)) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::BATCH_REFUSED, [sprintf(
                    'A batch with status "%s" cannot receive an opening balance.',
                    (string) $batch['status']
                )]);
            }

            $context = $this->buildContext($batch, $idLocation);
            $errors = StockValidator::validateMovement($movement, $context);

            if ($errors !== []) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::INVALID, $errors);
            }

            $id = $this->insertMovement($movement, IdempotencyKey::fingerprint($movement));

            if ($id <= 0) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::FAILED, ['The opening movement could not be written.']);
            }

            /* The batch and its opening balance land together, or not at all. */
            if ((string) $batch['status'] === BatchStatus::DRAFT
                && !$this->repository->changeBatchStatus($idBatch, BatchStatus::OPEN)) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::FAILED, ['The batch could not be opened.']);
            }

            $this->db->execute('COMMIT');

            return ['status' => self::OK, 'id' => $id, 'errors' => []];
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');
            $this->logger->error('Opening balance failed', ['message' => $e->getMessage()]);

            return $this->refuse(self::FAILED, ['The opening movement could not be written.']);
        }
    }

    /**
     * Who is allowed to declare an opening balance, and under which reference.
     *
     * The three legitimate provenances each pin their own actor: an
     * administrative opening is an employee decision, a migration opening
     * belongs to the migration that produced it, a fixture opening belongs to
     * the fixture harness. `system` appears nowhere, because no unattended
     * process may bring physical stock into existence (ADR-067).
     *
     * @return string[] empty when the pairing is legitimate
     */
    public static function validateOpeningProvenance(
        string $referenceType,
        string $actorType,
        ?int $actorId
    ): array {
        $allowed = ReferenceType::openingActorFor();

        if (!isset($allowed[$referenceType])) {
            return [sprintf(
                'An opening balance cannot be recorded under reference "%s".',
                $referenceType
            )];
        }

        if ($actorType !== $allowed[$referenceType]) {
            return [sprintf(
                'An opening balance referenced as "%s" must be recorded by a "%s" actor, not "%s".',
                $referenceType,
                $allowed[$referenceType],
                $actorType
            )];
        }

        /* An employee opening without an employee is nobody's decision. */
        if ($actorType === ActorType::EMPLOYEE && (int) $actorId <= 0) {
            return ['An administrative opening balance must name the employee who authorised it.'];
        }

        return [];
    }

    /* ═══════════════════════ Internal transfer ═══════════════════════ */

    /**
     * Move stock between two storage locations of the SAME sales point.
     *
     * Restricted to one sales point on purpose. Moving stock between distant
     * points is not instantaneous, and a ledger entry that pretends it is
     * would misrepresent where the goods physically are. Inter-point movement
     * needs a shipment workflow with goods-in-transit, which is not P5
     * (ADR-060).
     *
     * Writes two movements — out then in — in one transaction, sharing a
     * correlation key, with per-side idempotency keys derived from the
     * operation key so a retry cannot half-apply.
     *
     * @return array{status: string, id: int, errors: string[], out_id?: int, in_id?: int}
     */
    public function transfer(
        int $idBatch,
        int $idFromLocation,
        int $idToLocation,
        int $quantity,
        string $operationKey,
        string $actorType,
        ?int $actorId,
        string $reason
    ): array {
        $this->errors = [];

        if ($quantity <= 0) {
            return $this->refuse(self::INVALID, ['A transfer quantity must be greater than zero.']);
        }

        if ($idFromLocation === $idToLocation) {
            return $this->refuse(self::INVALID, ['The source and destination must be different locations.']);
        }

        $outKey = IdempotencyKey::derive($operationKey, 'out');
        $inKey = IdempotencyKey::derive($operationKey, 'in');
        $correlation = trim($operationKey);

        /* A retry of the whole operation. */
        $existingOut = $this->repository->findMovementByIdempotencyKey($outKey);
        if ($existingOut !== null) {
            $existingIn = $this->repository->findMovementByIdempotencyKey($inKey);

            return [
                'status' => self::ALREADY_APPLIED,
                'id' => (int) $existingOut['id_ts_stock_movement'],
                'out_id' => (int) $existingOut['id_ts_stock_movement'],
                'in_id' => $existingIn === null ? 0 : (int) $existingIn['id_ts_stock_movement'],
                'errors' => [],
            ];
        }

        $this->db->execute('START TRANSACTION');

        try {
            $batch = $this->lockBatch($idBatch);

            if ($batch === null) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::INVALID, ['The batch does not exist.']);
            }

            /* Lock locations in a deterministic order (ADR-059). */
            $this->lockLocations([$idFromLocation, $idToLocation]);

            $fromContext = $this->buildContext($batch, $idFromLocation);
            $toContext = $this->buildContext($batch, $idToLocation);

            if (empty($fromContext['location_exists']) || empty($toContext['location_exists'])) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::INVALID, ['Both storage locations must exist.']);
            }

            /* Same sales point — the P5 restriction. */
            if ((int) $fromContext['point_id'] !== (int) $toContext['point_id']) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::INVALID, [
                    'In this version a transfer may only move stock between storage locations of the same sales point.',
                ]);
            }

            $out = [
                'id_ts_stock_batch' => $idBatch,
                'id_ts_storage_location' => $idFromLocation,
                'movement_type' => MovementType::INTERNAL_TRANSFER_OUT,
                'quantity_delta' => -$quantity,
                'idempotency_key' => $outKey,
                'correlation_key' => $correlation,
                'reference_type' => ReferenceType::TRANSFER,
                'reason_note' => $reason,
                'actor_type' => $actorType,
                'actor_id' => $actorId,
            ];

            $in = array_merge($out, [
                'id_ts_storage_location' => $idToLocation,
                'movement_type' => MovementType::INTERNAL_TRANSFER_IN,
                'quantity_delta' => $quantity,
                'idempotency_key' => $inKey,
            ]);

            foreach ([[$out, $fromContext], [$in, $toContext]] as [$candidate, $context]) {
                $errors = StockValidator::validateMovement($candidate, $context);

                if ($errors !== []) {
                    $this->db->execute('ROLLBACK');

                    return $this->refuse(self::INVALID, $errors);
                }
            }

            /* Sufficiency at the source, under the lock. */
            $available = $this->repository->batchLocationBalance($idBatch, $idFromLocation);

            if ($available < $quantity) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::INSUFFICIENT_STOCK, [sprintf(
                    'Not enough stock to transfer: the source holds %d and %d was requested.',
                    $available,
                    $quantity
                )]);
            }

            $outId = $this->insertMovement($out, IdempotencyKey::fingerprint($out));
            $inId = $outId > 0 ? $this->insertMovement($in, IdempotencyKey::fingerprint($in)) : 0;

            if ($outId <= 0 || $inId <= 0) {
                /* Either both sides exist or neither does. */
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::FAILED, ['The transfer could not be written.']);
            }

            $this->db->execute('COMMIT');

            return [
                'status' => self::OK,
                'id' => $outId,
                'out_id' => $outId,
                'in_id' => $inId,
                'errors' => [],
            ];
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');
            $this->logger->error('Transfer failed', ['message' => $e->getMessage()]);

            return $this->refuse(self::FAILED, ['The transfer could not be written.']);
        }
    }

    /* ═══════════════════════ Correction ═══════════════════════ */

    /**
     * Reverse a single, non-transfer movement with a compensating one.
     *
     * The original is never touched. The compensating movement carries the
     * opposite sign, references the original through `reverses_movement_id`,
     * and is itself subject to every rule — including negative-stock
     * prevention, so reversing an inflow that has since been consumed is
     * refused rather than silently creating a negative balance (ADR-062).
     *
     * A transfer side is REFUSED here. A transfer is one logical operation of
     * two movements, and reversing half of it would leave the ledger claiming
     * goods vanished from one location without arriving anywhere (ADR-064).
     * Use `correctTransfer()`.
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    public function correct(
        int $idMovement,
        string $operationKey,
        string $actorType,
        ?int $actorId,
        string $reason
    ): array {
        $this->errors = [];

        if (trim($reason) === '') {
            return $this->refuse(self::INVALID, ['A correction must record a reason.']);
        }

        $original = $this->repository->findMovement($idMovement);

        if ($original === null) {
            return $this->refuse(self::INVALID, ['The movement to correct does not exist.']);
        }

        /* A transfer must be corrected as a pair, through the operation that
           understands pairs. Silently redirecting here would hide which
           operation the caller actually invoked. */
        if (MovementType::isTransferSide((string) $original['movement_type'])) {
            return $this->refuse(self::TRANSFER_PAIR_REQUIRED, [
                'This movement is one side of a transfer. Correct the transfer as a whole instead.',
            ]);
        }

        $this->db->execute('START TRANSACTION');

        try {
            $batch = $this->lockBatch((int) $original['id_ts_stock_batch']);

            if ($batch === null) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::INVALID, ['The batch does not exist.']);
            }

            if ($this->repository->reversalCount($idMovement) > 0) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::ALREADY_REVERSED, [
                    'This movement has already been reversed. Post a new adjustment instead.',
                ]);
            }

            $compensating = [
                'id_ts_stock_batch' => (int) $original['id_ts_stock_batch'],
                'id_ts_storage_location' => (int) $original['id_ts_storage_location'],
                'movement_type' => MovementType::compensatingFor((string) $original['movement_type']),
                'quantity_delta' => -((int) $original['quantity_delta']),
                'idempotency_key' => IdempotencyKey::derive($operationKey, 'rev'),
                'correlation_key' => trim($operationKey),
                'reference_type' => ReferenceType::CORRECTION,
                'reverses_movement_id' => $idMovement,
                'reason_note' => $reason,
                'actor_type' => $actorType,
                'actor_id' => $actorId,
            ];

            $context = $this->buildContext($batch, (int) $compensating['id_ts_storage_location']);
            $errors = StockValidator::validateMovement($compensating, $context);

            if ($errors !== []) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::INVALID, $errors);
            }

            if ((int) $compensating['quantity_delta'] < 0
                && !$this->hasSufficientBalance($compensating)) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::INSUFFICIENT_STOCK, [
                    'This correction would drive the balance negative: the stock it added has already moved.',
                ]);
            }

            $id = $this->insertMovement($compensating, IdempotencyKey::fingerprint($compensating));

            if ($id <= 0) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::FAILED, ['The correction could not be written.']);
            }

            $this->db->execute('COMMIT');

            return ['status' => self::OK, 'id' => $id, 'errors' => []];
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');
            $this->logger->error('Correction failed', ['message' => $e->getMessage()]);

            return $this->refuse(self::FAILED, ['The correction could not be written.']);
        }
    }

    /* ═══════════════════════ Transfer correction ═══════════════════════ */

    /**
     * The stable identity of the correction of one transfer.
     *
     * Derived from the ORIGINAL correlation key, never from the clock and
     * never from which side the operator happened to click. That is what makes
     * the operation idempotent from either side: both requests compute the same
     * key, so the second finds the first's work instead of duplicating it
     * (ADR-065).
     */
    public static function transferCorrectionKey(string $originalCorrelation): string
    {
        return IdempotencyKey::transferCorrection($originalCorrelation);
    }

    /**
     * Correct a transfer as one logical operation.
     *
     * Accepts EITHER original movement id. It resolves the pair, validates
     * that the pair is well formed, and writes a compensating pair — a
     * `correction_in` at the original source and a `correction_out` at the
     * original destination — in a single transaction.
     *
     * A malformed transfer is refused, never half-corrected: a partial
     * compensation would turn one broken record into two (ADR-064).
     *
     * @return array{status: string, id: int, errors: string[], in_id?: int, out_id?: int}
     */
    public function correctTransfer(
        int $idMovement,
        string $actorType,
        ?int $actorId,
        string $reason
    ): array {
        $this->errors = [];

        if (trim($reason) === '') {
            return $this->refuse(self::INVALID, ['A correction must record a reason.']);
        }

        $anySide = $this->repository->findMovement($idMovement);

        if ($anySide === null) {
            return $this->refuse(self::INVALID, ['The movement to correct does not exist.']);
        }

        if (!MovementType::isTransferSide((string) $anySide['movement_type'])) {
            return $this->refuse(self::INVALID, [
                'This movement is not part of a transfer.',
            ]);
        }

        $correlation = (string) ($anySide['correlation_key'] ?? '');

        if (trim($correlation) === '') {
            return $this->refuse(self::MALFORMED_TRANSFER, [
                'This transfer side carries no correlation key, so its pair cannot be resolved. Investigate manually.',
            ]);
        }

        $operationKey = self::transferCorrectionKey($correlation);

        /* The pair is resolved and checked BEFORE anything else, because the
           compensation is derived entirely from it. */
        $sides = $this->repository->movementsByCorrelation($correlation);
        $problems = self::validateTransferPair($sides);

        if ($problems !== []) {
            return $this->refuse(self::MALFORMED_TRANSFER, $problems);
        }

        [$out, $in] = self::orderTransferSides($sides);
        [$compensationIn, $compensationOut] = $this->compensationPair(
            $out,
            $in,
            $operationKey,
            $reason,
            $actorType,
            $actorId
        );

        /* A repeat request — possibly arriving through the other side — before
           any lock is taken. The same check runs again inside the
           transaction. */
        $repeat = $this->existingCompensation($compensationIn, $compensationOut);

        if ($repeat !== null) {
            return $repeat;
        }

        $this->db->execute('START TRANSACTION');

        try {
            $batch = $this->lockBatch((int) $out['id_ts_stock_batch']);

            if ($batch === null) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::INVALID, ['The batch does not exist.']);
            }

            /* Both locations, ascending id (ADR-059). */
            $this->lockLocations([
                (int) $out['id_ts_storage_location'],
                (int) $in['id_ts_storage_location'],
            ]);

            /* Re-check under the lock: another request may have corrected this
               transfer between our first look and here. */
            $repeat = $this->existingCompensation($compensationIn, $compensationOut);

            if ($repeat !== null) {
                $this->db->execute('ROLLBACK');

                return $repeat;
            }

            /* Either side already reversed by some other route means the pair
               is no longer whole. Correcting it again would compound the
               error, so a human is asked to look (P5.5.3). */
            foreach ([$out, $in] as $side) {
                if ($this->repository->reversalCount((int) $side['id_ts_stock_movement']) > 0) {
                    $this->db->execute('ROLLBACK');

                    return $this->refuse(self::ALREADY_REVERSED, [
                        'One side of this transfer has already been reversed. Investigate manually.',
                    ]);
                }
            }

            foreach ([$compensationIn, $compensationOut] as $candidate) {
                $context = $this->buildContext($batch, (int) $candidate['id_ts_storage_location']);
                $errors = StockValidator::validateMovement($candidate, $context);

                if ($errors !== []) {
                    $this->db->execute('ROLLBACK');

                    return $this->refuse(self::INVALID, $errors);
                }
            }

            /* Taking the goods back out of the destination must not go
               negative: they may already have moved on. */
            if (!$this->hasSufficientBalance($compensationOut)) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::INSUFFICIENT_STOCK, [
                    'The destination no longer holds the transferred quantity, so this transfer cannot be reversed.',
                ]);
            }

            $inId = $this->insertMovement($compensationIn, IdempotencyKey::fingerprint($compensationIn));
            $outId = $inId > 0
                ? $this->insertMovement($compensationOut, IdempotencyKey::fingerprint($compensationOut))
                : 0;

            if ($inId <= 0 || $outId <= 0) {
                /* Either both compensations exist or neither does. */
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::FAILED, ['The transfer correction could not be written.']);
            }

            $this->db->execute('COMMIT');

            $this->logger->info('Transfer corrected', [
                'original_correlation' => $correlation,
                'correction_correlation' => $operationKey,
                'original_out' => (int) $out['id_ts_stock_movement'],
                'original_in' => (int) $in['id_ts_stock_movement'],
            ]);

            return [
                'status' => self::OK,
                'id' => $inId,
                'in_id' => $inId,
                'out_id' => $outId,
                'errors' => [],
            ];
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');
            $this->logger->error('Transfer correction failed', ['message' => $e->getMessage()]);

            return $this->refuse(self::FAILED, ['The transfer correction could not be written.']);
        }
    }

    /**
     * Is this set of movements a well-formed transfer pair?
     *
     * Every condition is checked and reported, rather than stopping at the
     * first: someone investigating a broken transfer needs the whole picture,
     * not the first thing that happened to fail.
     *
     * @param array<int, array<string, mixed>> $sides
     *
     * @return string[] empty when the pair is sound
     */
    public static function validateTransferPair(array $sides): array
    {
        $problems = [];

        if (count($sides) < 2) {
            return ['This transfer has only one side recorded. Investigate manually before correcting.'];
        }

        if (count($sides) > 2) {
            return ['This correlation key covers more than two movements, so it is not a simple transfer. Investigate manually.'];
        }

        $outs = [];
        $ins = [];

        foreach ($sides as $side) {
            $type = (string) $side['movement_type'];

            if ($type === MovementType::INTERNAL_TRANSFER_OUT) {
                $outs[] = $side;
            } elseif ($type === MovementType::INTERNAL_TRANSFER_IN) {
                $ins[] = $side;
            }
        }

        if (count($outs) !== 1 || count($ins) !== 1) {
            $problems[] = 'A transfer must have exactly one outbound and one inbound movement.';

            return $problems;
        }

        $out = $outs[0];
        $in = $ins[0];

        if ((int) $out['id_ts_stock_batch'] !== (int) $in['id_ts_stock_batch']) {
            $problems[] = 'The two sides of this transfer belong to different batches.';
        }

        if ((int) $out['id_ts_storage_location'] === (int) $in['id_ts_storage_location']) {
            $problems[] = 'The source and destination of this transfer are the same location.';
        }

        if ((int) $out['quantity_delta'] !== -((int) $in['quantity_delta'])) {
            $problems[] = 'The two sides of this transfer do not carry opposite quantities.';
        }

        if ((int) $out['quantity_delta'] + (int) $in['quantity_delta'] !== 0) {
            $problems[] = 'The two sides of this transfer do not sum to zero.';
        }

        if ((string) $out['correlation_key'] !== (string) $in['correlation_key']) {
            $problems[] = 'The two sides of this transfer carry different correlation keys.';
        }

        return $problems;
    }

    /**
     * @param array<int, array<string, mixed>> $sides
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>} out, in
     */
    private static function orderTransferSides(array $sides): array
    {
        $out = null;
        $in = null;

        foreach ($sides as $side) {
            if ((string) $side['movement_type'] === MovementType::INTERNAL_TRANSFER_OUT) {
                $out = $side;
            } else {
                $in = $side;
            }
        }

        return [$out, $in];
    }

    /**
     * The compensating pair for one transfer, derived entirely from it.
     *
     * Nothing here comes from the caller except the reason and the actor,
     * neither of which is part of the fingerprint. Two operators correcting
     * the same transfer therefore compute byte-identical work (ADR-065).
     *
     * @param array<string, mixed> $out original outbound side
     * @param array<string, mixed> $in  original inbound side
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function compensationPair(
        array $out,
        array $in,
        string $operationKey,
        string $reason,
        string $actorType,
        ?int $actorId
    ): array {
        $quantity = abs((int) $out['quantity_delta']);

        /* The compensation puts the goods back: IN at the original source,
           OUT at the original destination. */
        $compensationIn = [
            'id_ts_stock_batch' => (int) $out['id_ts_stock_batch'],
            'id_ts_storage_location' => (int) $out['id_ts_storage_location'],
            'movement_type' => MovementType::CORRECTION_IN,
            'quantity_delta' => $quantity,
            'idempotency_key' => IdempotencyKey::derive($operationKey, 'source'),
            'correlation_key' => $operationKey,
            'reference_type' => ReferenceType::CORRECTION,
            'reverses_movement_id' => (int) $out['id_ts_stock_movement'],
            'reason_note' => $reason,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
        ];

        $compensationOut = [
            'id_ts_stock_batch' => (int) $in['id_ts_stock_batch'],
            'id_ts_storage_location' => (int) $in['id_ts_storage_location'],
            'movement_type' => MovementType::CORRECTION_OUT,
            'quantity_delta' => -$quantity,
            'idempotency_key' => IdempotencyKey::derive($operationKey, 'destination'),
            'correlation_key' => $operationKey,
            'reference_type' => ReferenceType::CORRECTION,
            'reverses_movement_id' => (int) $in['id_ts_stock_movement'],
            'reason_note' => $reason,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
        ];

        return [$compensationIn, $compensationOut];
    }

    /**
     * Has this correction already been written?
     *
     * Returns null when there is nothing recorded and the caller should
     * proceed. Otherwise it reports the outcome the caller must return: the
     * same pair for a genuine repeat, a conflict if the stored movements do
     * not match what this request would write, and a refusal if only one half
     * is present — which should be impossible and is therefore worth saying
     * out loud rather than quietly completing.
     *
     * @param array<string, mixed> $compensationIn
     * @param array<string, mixed> $compensationOut
     *
     * @return array{status: string, id: int, errors: string[], in_id?: int, out_id?: int}|null
     */
    private function existingCompensation(array $compensationIn, array $compensationOut): ?array
    {
        $storedIn = $this->repository->findMovementByIdempotencyKey(
            (string) $compensationIn['idempotency_key']
        );
        $storedOut = $this->repository->findMovementByIdempotencyKey(
            (string) $compensationOut['idempotency_key']
        );

        if ($storedIn === null && $storedOut === null) {
            return null;
        }

        if ($storedIn === null || $storedOut === null) {
            return $this->refuse(self::MALFORMED_TRANSFER, [
                'Only one side of a previous correction of this transfer is recorded. Investigate manually.',
            ]);
        }

        $matches = (string) $storedIn['payload_fingerprint'] === IdempotencyKey::fingerprint($compensationIn)
            && (string) $storedOut['payload_fingerprint'] === IdempotencyKey::fingerprint($compensationOut);

        if (!$matches) {
            return $this->refuse(self::IDEMPOTENCY_CONFLICT, [
                'A different correction is already recorded for this transfer.',
            ]);
        }

        return [
            'status' => self::ALREADY_APPLIED,
            'id' => (int) $storedIn['id_ts_stock_movement'],
            'in_id' => (int) $storedIn['id_ts_stock_movement'],
            'out_id' => (int) $storedOut['id_ts_stock_movement'],
            'errors' => [],
        ];
    }

    /**
     * Would this outflow leave the location with a non-negative balance?
     *
     * Must be called INSIDE the transaction, after the locks (ADR-058).
     *
     * @param array<string, mixed> $movement
     */
    private function hasSufficientBalance(array $movement): bool
    {
        $current = $this->repository->batchLocationBalance(
            (int) $movement['id_ts_stock_batch'],
            (int) $movement['id_ts_storage_location']
        );

        return $current + (int) $movement['quantity_delta'] >= 0;
    }


    /* ═══════════════════════════ Internals ═══════════════════════════ */

    /**
     * Lock the batch row.
     *
     * `executeS()` rather than `getRow()`: PrestaShop appends `LIMIT 1`, which
     * is a syntax error after `FOR UPDATE`.
     *
     * @return array<string, mixed>|null
     */
    /**
     * Lock one batch row.
     *
     * Public since P6: the receiving commit owns its own transaction and must
     * take the same lock, in the same way, before posting into it (ADR-077).
     *
     * @return array<string, mixed>|null
     */
    public function lockBatch(int $idBatch): ?array
    {
        if ($idBatch <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . StockRepository::TABLE_BATCH . '`
             WHERE `id_ts_stock_batch` = ' . (int) $idBatch . ' FOR UPDATE'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * Lock storage locations in ascending id order.
     *
     * The ORDER is the point. Two transfers between the same pair of locations
     * in opposite directions would deadlock if each locked its own source
     * first; ascending id gives every operation the same sequence (ADR-059).
     *
     * @param int[] $ids
     */
    public function lockLocations(array $ids): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static function (int $id) {
            return $id > 0;
        })));

        sort($ids, SORT_NUMERIC);

        foreach ($ids as $id) {
            $this->db->executeS(
                'SELECT `id_ts_storage_location` FROM `' . _DB_PREFIX_ . 'ts_storage_location`
                 WHERE `id_ts_storage_location` = ' . (int) $id . ' FOR UPDATE'
            );
        }
    }

    /**
     * Everything the validator needs about the batch and the location.
     *
     * @param array<string, mixed> $batch
     *
     * @return array<string, mixed>
     */
    private function buildContext(array $batch, int $idLocation): array
    {
        $context = [
            'batch_exists' => true,
            'batch_status' => (string) $batch['status'],
            'location_exists' => false,
            'location_active' => false,
            'location_type' => '',
            'point_can_store_stock' => false,
            'point_archived' => true,
            'point_id' => 0,
        ];

        if ($idLocation <= 0) {
            return $context;
        }

        $rows = $this->db->executeS(
            'SELECT l.`id_ts_storage_location`, l.`location_type`, l.`active` AS `location_active`,
                    sp.`id_ts_sales_point`, sp.`can_store_stock`, sp.`status` AS `point_status`
             FROM `' . _DB_PREFIX_ . 'ts_storage_location` l
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point` sp
                 ON sp.`id_ts_sales_point` = l.`id_ts_sales_point`
             WHERE l.`id_ts_storage_location` = ' . (int) $idLocation
        );

        if (!is_array($rows) || $rows === []) {
            return $context;
        }

        $row = $rows[0];

        return array_merge($context, [
            'location_exists' => true,
            'location_active' => (int) $row['location_active'] === 1,
            'location_type' => (string) $row['location_type'],
            'point_can_store_stock' => (int) $row['can_store_stock'] === 1,
            'point_archived' => (string) $row['point_status'] === 'archived',
            'point_id' => (int) $row['id_ts_sales_point'],
        ]);
    }

    /**
     * The single INSERT into the ledger. There is no other write path.
     *
     * @param array<string, mixed> $movement
     */
    private function insertMovement(array $movement, string $fingerprint): int
    {
        $now = date('Y-m-d H:i:s');

        $row = [
            'id_ts_stock_batch' => (int) $movement['id_ts_stock_batch'],
            'id_ts_storage_location' => (int) $movement['id_ts_storage_location'],
            'movement_type' => pSQL((string) $movement['movement_type']),
            'quantity_delta' => (int) $movement['quantity_delta'],
            'idempotency_key' => pSQL(trim((string) $movement['idempotency_key'])),
            'payload_fingerprint' => pSQL($fingerprint),
            'correlation_key' => self::nullable($movement['correlation_key'] ?? null),
            'reference_type' => self::nullable($movement['reference_type'] ?? null),
            'reference_id' => self::nullableInt($movement['reference_id'] ?? null),
            'reference_line_id' => self::nullableInt($movement['reference_line_id'] ?? null),
            'reverses_movement_id' => self::nullableInt($movement['reverses_movement_id'] ?? null),
            'reason_code' => self::nullable($movement['reason_code'] ?? null),
            'reason_note' => self::nullable($movement['reason_note'] ?? null),
            'actor_type' => pSQL((string) ($movement['actor_type'] ?? ActorType::SYSTEM)),
            'actor_id' => ActorType::requiresActorId((string) ($movement['actor_type'] ?? ''))
                ? (int) $movement['actor_id']
                : null,
            'occurred_at' => $movement['occurred_at'] ?? $now,
            'created_at' => $now,
        ];

        /* $null_values = true so an absent reference stays NULL rather than
           becoming 0 — which would read as "row 0" (P4.5 audit). */
        if (!$this->db->insert(StockRepository::TABLE_MOVEMENT, $row, true)) {
            return 0;
        }

        return (int) $this->db->Insert_ID();
    }

    /**
     * A retry, or a key being reused for something else.
     *
     * @param array<string, mixed> $existing
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    private function resolveExisting(array $existing, string $fingerprint): array
    {
        if ((string) $existing['payload_fingerprint'] === $fingerprint) {
            return [
                'status' => self::ALREADY_APPLIED,
                'id' => (int) $existing['id_ts_stock_movement'],
                'errors' => [],
            ];
        }

        $this->logger->error('Idempotency key reused with a different payload', [
            'idempotency_key' => (string) $existing['idempotency_key'],
            'existing_movement' => (int) $existing['id_ts_stock_movement'],
        ]);

        return $this->refuse(self::IDEMPOTENCY_CONFLICT, [
            'This idempotency key has already been used for a different movement.',
        ]);
    }

    /**
     * @param string[] $errors
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    private function refuse(string $status, array $errors): array
    {
        $this->errors = $errors;

        return ['status' => $status, 'id' => 0, 'errors' => $errors];
    }

    private static function nullable($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : pSQL($value);
    }

    private static function nullableInt($value): ?int
    {
        if ($value === null || $value === '' || (int) $value <= 0) {
            return null;
        }

        return (int) $value;
    }
}
