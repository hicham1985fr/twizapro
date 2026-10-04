<?php
/**
 * TWIZA Solidarity — turning a counted, inspected receiving session into stock.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS IS THE ONLY PLACE STOCK IS CREATED BY RECEIVING.                  │
 * │                                                                         │
 * │  Everything before it — the shipment, the count, the inspection — is a   │
 * │  statement about the world. This is where the ledger is told, and it is  │
 * │  told everything at once or nothing at all (ADR-077).                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The sequence, and why each step is where it is:
 *
 *   1. START TRANSACTION            — one transaction for the whole commit;
 *   2. lock the session             — two operators cannot commit it twice;
 *   3. lock the shipment            — its status is about to change;
 *   4. lock the shipment items ▲    — ascending id (ADR-059);
 *   5. lock the receiving lines ▲   — ascending id;
 *   6. revalidate every quantity    — under the locks, not before them;
 *   7. revalidate every location    — the world may have moved since counting;
 *   8. per stocked disposition: resolve or create the batch, freeze the
 *      snapshots, post ONE `receipt_in`;
 *   9. mark the session committed;
 *  10. derive and write the shipment status;
 *  11. COMMIT.
 *
 * Any failure rolls the whole thing back: no movement survives, no batch
 * created by the attempt survives, and the session stays uncommitted so the
 * operator can look at the error and try again.
 *
 * Idempotent: every batch code and every movement key is derived from the
 * session's own idempotency key, so a replay finds its earlier work and
 * returns it rather than doing it twice (ADR-082).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Receiving;

use Twiza\Solidarity\Application\Stock\StockLedgerService;
use Twiza\Solidarity\Domain\Receiving\DispositionType;
use Twiza\Solidarity\Domain\Receiving\InspectionStatus;
use Twiza\Solidarity\Domain\Receiving\ReceiptIdentity;
use Twiza\Solidarity\Domain\Receiving\ReceivingValidator;
use Twiza\Solidarity\Domain\Receiving\SessionStatus;
use Twiza\Solidarity\Domain\Receiving\ShipmentStatus;
use Twiza\Solidarity\Application\SalesPoint\SalesPointAccessService;
use Twiza\Solidarity\Domain\SalesPoint\SalesPointAuthorization;
use Twiza\Solidarity\Domain\Stock\ActorType;
use Twiza\Solidarity\Domain\Stock\MovementType;
use Twiza\Solidarity\Domain\Stock\ReferenceType;
use Twiza\Solidarity\Infrastructure\Persistence\ReceivingRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ShipmentRepository;
use Twiza\Solidarity\Infrastructure\Persistence\StockRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

final class ReceivingCommitService
{
    public const OK = 'ok';
    public const ALREADY_COMMITTED = 'already_committed';
    public const INVALID = 'invalid';
    public const INSPECTION_REQUIRED = 'inspection_required';
    public const IDEMPOTENCY_CONFLICT = 'idempotency_conflict';
    public const SESSION_REFUSED = 'session_refused';

    /**
     * The employee is authenticated, but not for THIS building (P17-D7).
     *
     * P17-D6 put the authorization gate on `ReceivingSessionService::start()`
     * — the door where a COUNT begins. This is the door where the count
     * becomes STOCK, and it was unlocked: any employee could commit any
     * session at any sales point.
     */
    public const UNAUTHORIZED = 'unauthorized';
    public const FAILED = 'failed';

    /** @var \Db */
    private $db;

    /** @var ReceivingRepository */
    private $receiving;

    /** @var ShipmentRepository */
    private $shipments;

    /** @var StockRepository */
    private $stock;

    /** @var StockLedgerService */
    private $ledger;

    /** @var Logger */
    private $logger;

    /** @var SalesPointAccessService */
    private $access;

    /** @var string[] */
    private $errors = [];

    public function __construct(
        ?\Db $db = null,
        ?ReceivingRepository $receiving = null,
        ?ShipmentRepository $shipments = null,
        ?StockRepository $stock = null,
        ?StockLedgerService $ledger = null,
        ?Logger $logger = null,
        ?SalesPointAccessService $access = null
    ) {
        $this->db = $db ?: \Db::getInstance();
        $this->receiving = $receiving ?: new ReceivingRepository($this->db);
        $this->shipments = $shipments ?: new ShipmentRepository($this->db);
        $this->stock = $stock ?: new StockRepository($this->db);
        $this->ledger = $ledger ?: new StockLedgerService($this->db, $this->stock);
        $this->logger = $logger ?: new Logger();
        $this->access = $access ?: new SalesPointAccessService();
    }

    /** @return string[] */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Commit one receiving session.
     *
     * @return array{status:string, errors:string[], batches:int[], movements:int[],
     *               shipment_status?:string}
     */
    public function commit(int $idSession, string $actorType, ?int $actorId): array
    {
        $this->errors = [];

        $session = $this->receiving->findSession($idSession);

        if ($session === null) {
            return $this->refuse(self::INVALID, ['That receiving session does not exist.']);
        }

        if (SessionStatus::isCommitted((string) $session['status'])) {
            /* A replay after a lost response. Report what was already written
               rather than doing it again. */
            return $this->describeCommitted($session);
        }

        if (!in_array((string) $session['status'], [SessionStatus::READY_TO_COMMIT, SessionStatus::FAILED], true)) {
            return $this->refuse(self::SESSION_REFUSED, [sprintf(
                'A session in status "%s" cannot be committed. Complete the counting and the inspection first.',
                (string) $session['status']
            )]);
        }

        /* ── P17-D7: AN EMPLOYEE, AND AN EMPLOYEE FOR THIS BUILDING ──

           The old guard asked only whether an EMPLOYEE actor carried an id,
           which let two things through: a `system`/`migration`/`fixture`
           actor with no id at all, and an authenticated employee committing
           a session for a sales point they may not operate.

           Committing is where a count becomes STOCK — a batch is created and
           a RECEIPT_IN movement is written into the append-only ledger. It is
           the LAST place that should be less guarded than opening the count
           was (ADR-131: a person asserts that goods entered the building). */
        if ($actorType !== ActorType::EMPLOYEE) {
            return $this->refuse(self::UNAUTHORIZED, [
                'Only an authenticated employee may commit a receipt into stock.',
            ]);
        }

        if ((int) $actorId <= 0) {
            return $this->refuse(self::INVALID, ['A commit must name the employee who authorised it.']);
        }

        /* The point comes from the SESSION, never from the request: a caller
           cannot nominate the building it would like to be judged against
           (ADR-263). */
        $verdict = $this->access->authorize((int) $actorId,
            (int) $session['id_ts_sales_point'],
            SalesPointAuthorization::OPERATION_RECEIVE_COMPLETE);

        if (!$verdict['allowed']) {
            $this->logger->warning('Receipt commit refused', [
                'session' => (string) $session['code'],
                'sales_point' => (int) $session['id_ts_sales_point'],
                'status' => $verdict['status'],
            ]);

            return $this->refuse(self::UNAUTHORIZED, [$verdict['reason']]);
        }

        $this->db->execute('START TRANSACTION');

        try {
            /* 2 — the session. */
            $session = $this->receiving->lockSession($idSession);

            if ($session === null) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::INVALID, ['That receiving session does not exist.']);
            }

            if (SessionStatus::isCommitted((string) $session['status'])) {
                $this->db->execute('ROLLBACK');

                return $this->describeCommitted($session);
            }

            /* 3 — the shipment. */
            $shipment = $this->shipments->lock((int) $session['id_ts_stock_shipment']);

            if ($shipment === null) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::INVALID, ['The shipment behind this session does not exist.']);
            }

            if (ShipmentStatus::isClosed((string) $shipment['status'])
                && (string) $shipment['status'] !== ShipmentStatus::COMPLETED) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::SESSION_REFUSED, [sprintf(
                    'The shipment is %s and cannot be received.',
                    (string) $shipment['status']
                )]);
            }

            if ((int) $session['id_ts_sales_point'] !== (int) $shipment['id_ts_sales_point']) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::INVALID, [
                    'This session was started against a different sales point than the shipment is going to.',
                ]);
            }

            /* 4 and 5 — items then lines, each ascending by id. */
            $items = [];
            foreach ($this->shipments->lockItems((int) $shipment['id_ts_stock_shipment']) as $item) {
                $items[(int) $item['id_ts_stock_shipment_item']] = $item;
            }

            $lines = $this->receiving->lockLines($idSession);

            if ($lines === []) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::INVALID, ['This session has nothing recorded to commit.']);
            }

            /* 6, 7 and 8 — validate everything before writing anything, then
                            write. A line that fails takes the whole commit
                            with it. */
            $plan = $this->buildPlan($session, $shipment, $items, $lines);

            if ($this->errors !== []) {
                $this->db->execute('ROLLBACK');

                return [
                    'status' => $this->planStatus,
                    'errors' => $this->errors,
                    'batches' => [],
                    'movements' => [],
                ];
            }

            $batches = [];
            $movements = [];

            foreach ($plan as $entry) {
                $idBatch = $this->resolveBatch($entry);

                if ($idBatch <= 0) {
                    $this->db->execute('ROLLBACK');

                    return $this->refuse(self::FAILED, [sprintf(
                        'The batch for the %s quantity of line #%d could not be created.',
                        $entry['disposition'],
                        (int) $entry['line']['id_ts_receiving_line']
                    )]);
                }

                $batch = $this->ledger->lockBatch($idBatch);

                if ($batch === null) {
                    $this->db->execute('ROLLBACK');

                    return $this->refuse(self::FAILED, ['A batch vanished between creation and posting.']);
                }

                $this->ledger->lockLocations([(int) $entry['id_location']]);

                $movement = [
                    'id_ts_stock_batch' => $idBatch,
                    'id_ts_storage_location' => (int) $entry['id_location'],
                    'movement_type' => MovementType::RECEIPT_IN,
                    'quantity_delta' => (int) $entry['quantity'],
                    'idempotency_key' => ReceiptIdentity::movementKey(
                        (string) $session['idempotency_key'],
                        (int) $entry['line']['id_ts_receiving_line'],
                        $entry['disposition']
                    ),
                    'correlation_key' => ReceiptIdentity::correlationKey((string) $session['idempotency_key']),
                    'reference_type' => ReferenceType::RECEIVING,
                    'reference_id' => (int) $session['id_ts_receiving_session'],
                    'reference_line_id' => (int) $entry['line']['id_ts_receiving_line'],
                    'reason_note' => sprintf(
                        'Receipt %s, %s quantity',
                        (string) $session['code'],
                        $entry['disposition']
                    ),
                    'actor_type' => $actorType,
                    'actor_id' => $actorId,
                ];

                $posted = $this->ledger->postReceiptWithinTransaction($movement, $batch);

                if ($posted['status'] === StockLedgerService::IDEMPOTENCY_CONFLICT) {
                    $this->db->execute('ROLLBACK');

                    return $this->refuse(self::IDEMPOTENCY_CONFLICT, $posted['errors']);
                }

                if (!in_array($posted['status'], [StockLedgerService::OK, StockLedgerService::ALREADY_APPLIED], true)) {
                    $this->db->execute('ROLLBACK');

                    return $this->refuse(self::FAILED, $posted['errors'] === []
                        ? ['A receipt movement could not be written.']
                        : $posted['errors']);
                }

                $batches[] = $idBatch;
                $movements[] = (int) $posted['id'];
            }

            /* 9 — the session is committed. */
            if (!$this->receiving->changeSessionStatus($idSession, SessionStatus::COMMITTED, $actorId)) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::FAILED, ['The session could not be marked committed.']);
            }

            /* 10 — the shipment status is DERIVED from what is left, never
                    chosen. Computed here, inside the transaction, so it sees
                    the lines this commit just made authoritative. */
            $outstanding = $this->outstandingAfterCommit($items, $lines, $idSession);
            $shipmentStatus = ShipmentStatus::afterCommit($outstanding);

            if (!$this->shipments->changeStatus((int) $shipment['id_ts_stock_shipment'], $shipmentStatus)) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::FAILED, ['The shipment status could not be updated.']);
            }

            $this->db->execute('COMMIT');

            $this->logger->info('Receiving session committed', [
                'session' => (string) $session['code'],
                'shipment' => (string) $shipment['code'],
                'batches' => implode(',', $batches),
                'movements' => implode(',', $movements),
                'shipment_status' => $shipmentStatus,
            ]);

            return [
                'status' => self::OK,
                'errors' => [],
                'batches' => $batches,
                'movements' => $movements,
                'shipment_status' => $shipmentStatus,
            ];
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');
            $this->logger->error('Receiving commit failed', ['message' => $e->getMessage()]);

            return $this->refuse(self::FAILED, ['The receipt could not be committed.']);
        }
    }

    /* ═══════════════════════════ The plan ═══════════════════════════ */

    /** @var string the status a validation failure should report */
    private $planStatus = self::INVALID;

    /**
     * Everything this commit will write, validated, before anything is written.
     *
     * Building the whole plan first is what makes the atomicity honest: a
     * quantity error on the last line stops the first line being written, not
     * merely undone.
     *
     * @param array<string, mixed> $session
     * @param array<string, mixed> $shipment
     * @param array<int, array<string, mixed>> $items
     * @param array<int, array<string, mixed>> $lines
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildPlan(array $session, array $shipment, array $items, array $lines): array
    {
        $this->planStatus = self::INVALID;
        $plan = [];

        foreach ($lines as $line) {
            $idLine = (int) $line['id_ts_receiving_line'];
            $idItem = (int) $line['id_ts_stock_shipment_item'];

            if (!isset($items[$idItem])) {
                $this->errors[] = sprintf('Line #%d does not belong to this shipment.', $idLine);
                continue;
            }

            $item = $items[$idItem];
            $quantities = ReceivingValidator::deriveQuantities($line, (int) $item['expected_quantity']);

            /* The inspection, first: without it nothing else matters. */
            $inspection = $this->receiving->findInspectionForLine($idLine);

            if ($inspection === null || !InspectionStatus::isComplete((string) $inspection['status'])) {
                $this->planStatus = self::INSPECTION_REQUIRED;
                $this->errors[] = sprintf(
                    'Line #%d has no completed quality inspection. A receipt cannot be committed without one.',
                    $idLine
                );
                continue;
            }

            $findings = $this->receiving->findingsOf((int) $inspection['id_ts_quality_inspection']);
            $context = $this->lineContext($line, $item, $shipment);

            foreach (ReceivingValidator::validateLine(array_merge($line, [
                'notes_internal' => $line['notes_internal'] ?? '',
            ]), $context) as $error) {
                $this->errors[] = sprintf('Line #%d: %s', $idLine, $error);
            }

            foreach (ReceivingValidator::validateInspection($inspection, $findings, $quantities) as $error) {
                $this->errors[] = sprintf('Line #%d: %s', $idLine, $error);
            }

            /* Cumulative guard: this session plus every committed one must not
               exceed what the shipment says was coming, unless the excess was
               explained on the line (P6.14). */
            $alreadyReceived = $this->shipments->receivedForItem($idItem, (int) $session['id_ts_receiving_session']);
            $cumulative = $alreadyReceived + $quantities['received'];

            if ($cumulative > (int) $item['expected_quantity']
                && mb_strlen(trim((string) ($line['notes_internal'] ?? ''))) < ReceivingValidator::EXCESS_REASON_MIN) {
                $this->errors[] = sprintf(
                    'Line #%d: %d received across all sessions exceeds the %d expected. Record why in the line note.',
                    $idLine,
                    $cumulative,
                    (int) $item['expected_quantity']
                );
            }

            if ($quantities['received'] <= 0) {
                /* Nothing arrived for this item. Legitimate — a short delivery
                   — and it writes nothing. */
                continue;
            }

            /* ADR-327 §4 — a product carrying a gating badge (ONSSA) is
               received only from a partner holding it, valid TODAY. Stock
               already received while the certificate was valid stays as it is. */
            $gateOffer = $this->offerOf((int) $item['id_ts_cooperative_product_offer']);

            if ($gateOffer !== null) {
                $why = \Twiza\Solidarity\Infrastructure\Badges\BadgesModule::supplierRefusal(
                    (int) $gateOffer['id_product'], (int) $gateOffer['id_ts_cooperative']);

                if ($why !== '') {
                    $this->errors[] = sprintf('Line #%d: %s', $idLine, $why);
                    continue;
                }
            }

            foreach (DispositionType::stocked() as $disposition) {
                $quantity = $disposition === DispositionType::ACCEPTED
                    ? $quantities['accepted']
                    : $quantities['quarantined'];

                if ($quantity <= 0) {
                    continue;
                }

                $plan[] = [
                    'disposition' => $disposition,
                    'quantity' => $quantity,
                    'line' => $line,
                    'item' => $item,
                    'session' => $session,
                    'shipment' => $shipment,
                    'id_location' => $disposition === DispositionType::ACCEPTED
                        ? (int) $line['id_ts_storage_location_accepted']
                        : (int) $line['id_ts_storage_location_quarantine'],
                ];
            }
        }

        return $plan;
    }

    /**
     * Resolve, or create, the batch for one planned disposition.
     *
     * Accepted and quarantined quantities NEVER share a batch: one may be sold
     * and the other may not, and a single batch could not be both open and
     * blocked (ADR-075). Nor is an existing batch ever merged into: P6 gives
     * every receipt its own batch so a recall can name exactly what arrived on
     * which day (ADR-085).
     *
     * The code is derived, so a replayed commit finds the batch it made the
     * first time instead of making another.
     *
     * @param array<string, mixed> $entry
     */
    private function resolveBatch(array $entry): int
    {
        $code = ReceiptIdentity::batchCode(
            (string) $entry['shipment']['code'],
            (string) $entry['session']['code'],
            (int) $entry['item']['id_ts_stock_shipment_item'],
            (string) $entry['disposition']
        );

        $existing = $this->stock->batchIdByCode($code);

        if ($existing > 0) {
            return $existing;
        }

        $offer = $this->offerOf((int) $entry['item']['id_ts_cooperative_product_offer']);

        if ($offer === null) {
            $this->errors[] = 'The offer behind this line no longer exists.';

            return 0;
        }

        $line = $entry['line'];
        $item = $entry['item'];

        /* The lot and dates come from what was RECEIVED, falling back to what
           was expected. The goods on the pallet are the truth. */
        return $this->stock->createBatch([
            'code' => $code,
            'id_ts_cooperative_product_offer' => (int) $offer['id_ts_cooperative_product_offer'],
            'id_ts_cooperative_snapshot' => (int) $offer['id_ts_cooperative'],
            'id_product_snapshot' => (int) $offer['id_product'],
            'id_product_attribute_snapshot' => (int) $offer['id_product_attribute'],
            'purchase_price_snapshot' => $offer['purchase_price'],
            'currency_iso_snapshot' => $offer['currency_iso'],
            'supply_mode_snapshot' => $offer['default_supply_mode'],
            'supplier_lot_reference' => $line['supplier_lot_reference_snapshot']
                ?? $item['supplier_lot_reference'] ?? null,
            'production_date' => ReceivingValidator::dateOrNull(
                $line['production_date_snapshot'] ?? $item['production_date'] ?? null
            ),
            'expiry_date' => ReceivingValidator::dateOrNull(
                $line['expiry_date_snapshot'] ?? $item['expiry_date'] ?? null
            ),
            'status' => (string) DispositionType::batchStatusFor((string) $entry['disposition']),
            'notes_internal' => sprintf(
                'Created by receiving session %s from shipment %s (%s).',
                (string) $entry['session']['code'],
                (string) $entry['shipment']['code'],
                (string) $entry['disposition']
            ),
        ], null);
    }

    /* ═══════════════════════════ Context ═══════════════════════════ */

    /**
     * Everything the validator needs to judge one line, read under the locks.
     *
     * @param array<string, mixed> $line
     * @param array<string, mixed> $item
     * @param array<string, mixed> $shipment
     *
     * @return array<string, mixed>
     */
    private function lineContext(array $line, array $item, array $shipment): array
    {
        $accepted = $this->locationOf((int) ($line['id_ts_storage_location_accepted'] ?? 0));
        $quarantine = $this->locationOf((int) ($line['id_ts_storage_location_quarantine'] ?? 0));

        $expiry = ReceivingValidator::dateOrNull(
            $line['expiry_date_snapshot'] ?? $item['expiry_date'] ?? null
        );

        return [
            'expected_quantity' => (int) $item['expected_quantity'],
            'shipment_point_id' => (int) $shipment['id_ts_sales_point'],
            'expiry_is_past' => ReceivingValidator::isPast($expiry),

            'accepted_location_id' => (int) ($line['id_ts_storage_location_accepted'] ?? 0),
            'accepted_location_exists' => $accepted !== null,
            'accepted_location_active' => $accepted !== null && (int) $accepted['active'] === 1,
            'accepted_location_type' => $accepted === null ? '' : (string) $accepted['location_type'],
            'accepted_location_point_id' => $accepted === null ? 0 : (int) $accepted['id_ts_sales_point'],
            'accepted_location_point_can_store' => $accepted !== null && (int) $accepted['can_store_stock'] === 1,

            'quarantine_location_id' => (int) ($line['id_ts_storage_location_quarantine'] ?? 0),
            'quarantine_location_exists' => $quarantine !== null,
            'quarantine_location_active' => $quarantine !== null && (int) $quarantine['active'] === 1,
            'quarantine_location_type' => $quarantine === null ? '' : (string) $quarantine['location_type'],
            'quarantine_location_point_id' => $quarantine === null ? 0 : (int) $quarantine['id_ts_sales_point'],
        ];
    }

    /** @return array<string, mixed>|null */
    private function locationOf(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT l.*, p.`can_store_stock`, p.`status` AS `point_status`
             FROM `' . _DB_PREFIX_ . 'ts_storage_location` l
             INNER JOIN `' . _DB_PREFIX_ . 'ts_sales_point` p ON p.`id_ts_sales_point` = l.`id_ts_sales_point`
             WHERE l.`id_ts_storage_location` = ' . (int) $id
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<string, mixed>|null */
    private function offerOf(int $idOffer): ?array
    {
        if ($idOffer <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer`
             WHERE `id_ts_cooperative_product_offer` = ' . (int) $idOffer
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * What remains outstanding once this session counts as committed.
     *
     * @param array<int, array<string, mixed>> $items
     * @param array<int, array<string, mixed>> $lines
     */
    private function outstandingAfterCommit(array $items, array $lines, int $idSession): int
    {
        $receivedThisSession = [];

        foreach ($lines as $line) {
            $idItem = (int) $line['id_ts_stock_shipment_item'];
            $receivedThisSession[$idItem] = ($receivedThisSession[$idItem] ?? 0)
                + (int) $line['received_quantity'];
        }

        $outstanding = 0;

        foreach ($items as $idItem => $item) {
            $already = $this->shipments->receivedForItem($idItem, $idSession);
            $total = $already + ($receivedThisSession[$idItem] ?? 0);
            $outstanding += max(0, (int) $item['expected_quantity'] - $total);
        }

        return $outstanding;
    }

    /**
     * A replay of a commit that already happened.
     *
     * Returns what was written, and does not touch the actor, the timestamps
     * or the inspection recorded by the execution that actually did the work
     * (ADR-084).
     *
     * @param array<string, mixed> $session
     *
     * @return array{status:string, errors:string[], batches:int[], movements:int[]}
     */
    private function describeCommitted(array $session): array
    {
        $correlation = ReceiptIdentity::correlationKey((string) $session['idempotency_key']);

        $rows = $this->db->executeS(
            'SELECT `id_ts_stock_movement`, `id_ts_stock_batch` FROM `'
            . _DB_PREFIX_ . StockRepository::TABLE_MOVEMENT . '`
             WHERE `correlation_key` = \'' . pSQL($correlation) . '\'
             ORDER BY `id_ts_stock_movement` ASC'
        );

        $movements = [];
        $batches = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $movements[] = (int) $row['id_ts_stock_movement'];
            $batches[(int) $row['id_ts_stock_batch']] = true;
        }

        return [
            'status' => self::ALREADY_COMMITTED,
            'errors' => [],
            'batches' => array_keys($batches),
            'movements' => $movements,
        ];
    }

    /**
     * @param string[] $errors
     *
     * @return array{status:string, errors:string[], batches:int[], movements:int[]}
     */
    private function refuse(string $status, array $errors): array
    {
        $this->errors = array_merge($this->errors, $errors);

        return [
            'status' => $status,
            'errors' => $this->errors,
            'batches' => [],
            'movements' => [],
        ];
    }
}
