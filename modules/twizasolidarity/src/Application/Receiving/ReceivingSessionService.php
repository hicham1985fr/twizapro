<?php
/**
 * TWIZA Solidarity — starting, counting and inspecting a receiving session.
 *
 * Everything here happens BEFORE the ledger is involved. Nothing in this class
 * writes a movement or a batch; that is `ReceivingCommitService`, and the split
 * is deliberate — it is what makes "a count is not stock" enforceable rather
 * than merely stated (ADR-074).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Receiving;

use Twiza\Solidarity\Application\SalesPoint\SalesPointAccessService;
use Twiza\Solidarity\Domain\SalesPoint\SalesPointAuthorization;
use Twiza\Solidarity\Domain\Receiving\FindingSeverity;
use Twiza\Solidarity\Domain\Receiving\InspectionDecision;
use Twiza\Solidarity\Domain\Receiving\InspectionStatus;
use Twiza\Solidarity\Domain\Receiving\ReceivingValidator;
use Twiza\Solidarity\Domain\Receiving\SessionStatus;
use Twiza\Solidarity\Domain\Receiving\ShipmentStatus;
use Twiza\Solidarity\Infrastructure\Persistence\ReceivingRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ShipmentRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

final class ReceivingSessionService
{
    public const OK = 'ok';
    public const ALREADY_STARTED = 'already_started';
    public const INVALID = 'invalid';
    public const SESSION_CONFLICT = 'session_conflict';
    public const IDEMPOTENCY_CONFLICT = 'idempotency_conflict';
    public const IMMUTABLE = 'immutable';
    public const FAILED = 'failed';

    /**
     * The employee is authenticated, but not for THIS building (P17-D6).
     *
     * Deliberately its own status rather than INVALID: "you may not receive
     * here" and "this shipment cannot be received" are different sentences,
     * and an operator holding a box needs to be told which one applies.
     */
    public const UNAUTHORIZED = 'unauthorized';

    /** @var \Db */
    private $db;

    /** @var ReceivingRepository */
    private $receiving;

    /** @var ShipmentRepository */
    private $shipments;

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
        ?Logger $logger = null,
        ?SalesPointAccessService $access = null
    ) {
        $this->db = $db ?: \Db::getInstance();
        $this->receiving = $receiving ?: new ReceivingRepository($this->db);
        $this->shipments = $shipments ?: new ShipmentRepository($this->db);
        $this->logger = $logger ?: new Logger();
        $this->access = $access ?: new SalesPointAccessService();
    }

    /** @return string[] */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /* ═══════════════════════════ Starting ═══════════════════════════ */

    /**
     * Open a receiving session against a shipment.
     *
     * Idempotent on the supplied key: a double-submitted form returns the
     * session it already started rather than opening a second one.
     *
     * @return array{status:string, id:int, errors:string[]}
     */
    public function start(
        int $idShipment,
        string $idempotencyKey,
        int $employeeId,
        ?string $notes = null
    ): array {
        $this->errors = [];

        if ($employeeId <= 0) {
            return $this->refuse(self::INVALID, ['A receiving session must name the employee who started it.']);
        }

        $existing = $this->receiving->findSessionByIdempotencyKey($idempotencyKey);

        if ($existing !== null) {
            if ((int) $existing['id_ts_stock_shipment'] !== $idShipment) {
                return $this->refuse(self::IDEMPOTENCY_CONFLICT, [
                    'That operation key already belongs to a session on a different shipment.',
                ]);
            }

            return ['status' => self::ALREADY_STARTED, 'id' => (int) $existing['id_ts_receiving_session'], 'errors' => []];
        }

        $this->db->execute('START TRANSACTION');

        try {
            $shipment = $this->shipments->lock($idShipment);

            if ($shipment === null) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::INVALID, ['That shipment does not exist.']);
            }

            if (!ShipmentStatus::acceptsReceiving((string) $shipment['status'])) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::INVALID, [sprintf(
                    'A shipment in status "%s" cannot be received.',
                    (string) $shipment['status']
                )]);
            }

            /* ── P17-D6: MAY THIS EMPLOYEE RECEIVE INTO THIS BUILDING? ────

               The destination comes from the SHIPMENT, read under the lock —
               never from the request. A caller cannot name the point it would
               like to be judged against, because the only point that matters
               is the one the goods are actually addressed to.

               Under the lock, and after it, deliberately: an authorization
               revoked while an operator's page sat open must bite before the
               session is created, not after (§42). */
            $destination = (int) $shipment['id_ts_sales_point'];
            $verdict = $this->access->authorize($employeeId, $destination,
                SalesPointAuthorization::OPERATION_RECEIVE_START);

            if (!$verdict['allowed']) {
                $this->db->execute('ROLLBACK');

                $this->logger->warning('Receiving start refused', [
                    'shipment' => (string) $shipment['code'],
                    'sales_point' => $destination,
                    'status' => $verdict['status'],
                ]);

                return $this->refuse(self::UNAUTHORIZED, [$verdict['reason']]);
            }

            /* One active session per shipment, checked under the lock so two
               operators cannot both open one (ADR-083). */
            $active = $this->receiving->activeSessionOf($idShipment);

            if ($active !== null) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::SESSION_CONFLICT, [sprintf(
                    'Receiving session %s is already open on this shipment.',
                    (string) $active['code']
                )]);
            }

            if ($this->shipments->outstandingQuantity($idShipment) <= 0) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::INVALID, [
                    'Everything expected on this shipment has already been received.',
                ]);
            }

            $code = $this->nextSessionCode((string) $shipment['code']);

            $id = $this->receiving->createSession([
                'code' => $code,
                'id_ts_stock_shipment' => $idShipment,
                'id_ts_sales_point' => (int) $shipment['id_ts_sales_point'],
                'status' => SessionStatus::COUNTING,
                'started_by_employee' => $employeeId,
                'idempotency_key' => $idempotencyKey,
                'notes_internal' => $notes,
            ]);

            if ($id <= 0) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::FAILED, ['The receiving session could not be created.']);
            }

            if ((string) $shipment['status'] !== ShipmentStatus::RECEIVING
                && !$this->shipments->changeStatus($idShipment, ShipmentStatus::RECEIVING)) {
                $this->db->execute('ROLLBACK');

                return $this->refuse(self::FAILED, ['The shipment status could not be updated.']);
            }

            $this->db->execute('COMMIT');

            $this->logger->info('Receiving session started', [
                'session' => $code,
                'shipment' => (string) $shipment['code'],
            ]);

            return ['status' => self::OK, 'id' => $id, 'errors' => []];
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');
            $this->logger->error('Receiving session start failed', ['message' => $e->getMessage()]);

            return $this->refuse(self::FAILED, ['The receiving session could not be created.']);
        }
    }

    /* ═══════════════════════════ Counting ═══════════════════════════ */

    /**
     * Record what was counted for one shipment item.
     *
     * @param array<string, mixed> $data
     *
     * @return array{status:string, id:int, errors:string[]}
     */
    public function saveLine(int $idSession, int $idItem, array $data): array
    {
        $this->errors = [];

        $forbidden = ReceivingValidator::detectForbiddenFields($data);

        if ($forbidden !== []) {
            return $this->refuse(self::INVALID, [
                'Unsupported fields were submitted: ' . implode(', ', $forbidden),
            ]);
        }

        $session = $this->receiving->findSession($idSession);

        if ($session === null) {
            return $this->refuse(self::INVALID, ['That receiving session does not exist.']);
        }

        if (!SessionStatus::isEditable((string) $session['status'])) {
            return $this->refuse(self::IMMUTABLE, [
                'A committed or cancelled session cannot be changed.',
            ]);
        }

        $item = $this->shipments->findItem($idItem);

        if ($item === null || (int) $item['id_ts_stock_shipment'] !== (int) $session['id_ts_stock_shipment']) {
            return $this->refuse(self::INVALID, ['That item does not belong to this shipment.']);
        }

        $shipment = $this->shipments->find((int) $session['id_ts_stock_shipment']);

        if ($shipment === null) {
            return $this->refuse(self::INVALID, ['The shipment behind this session does not exist.']);
        }

        $line = array_merge($data, [
            'id_ts_receiving_session' => $idSession,
            'id_ts_stock_shipment_item' => $idItem,
        ]);

        $context = $this->countingContext($line, $item, $shipment);
        $errors = ReceivingValidator::validateLine($line, $context);

        if ($errors !== []) {
            return $this->refuse(self::INVALID, $errors);
        }

        $id = $this->receiving->saveLine($line, (int) $item['expected_quantity']);

        if ($id <= 0) {
            return $this->refuse(self::FAILED, ['The receiving line could not be saved.']);
        }

        return ['status' => self::OK, 'id' => $id, 'errors' => []];
    }

    /* ═══════════════════════════ Inspecting ═══════════════════════════ */

    /**
     * Record or complete the inspection of one line.
     *
     * A completed inspection is checked against the quantities on the line:
     * a decision that does not describe them is refused, not stored and
     * flagged later (ADR-080).
     *
     * @param array<string, mixed> $data
     *
     * @return array{status:string, id:int, errors:string[]}
     */
    public function saveInspection(int $idLine, array $data, int $employeeId): array
    {
        $this->errors = [];

        $line = $this->receiving->findLine($idLine);

        if ($line === null) {
            return $this->refuse(self::INVALID, ['That receiving line does not exist.']);
        }

        $session = $this->receiving->findSession((int) $line['id_ts_receiving_session']);

        if ($session === null || !SessionStatus::isEditable((string) $session['status'])) {
            return $this->refuse(self::IMMUTABLE, ['A committed or cancelled session cannot be inspected again.']);
        }

        $item = $this->shipments->findItem((int) $line['id_ts_stock_shipment_item']);
        $expected = $item === null ? 0 : (int) $item['expected_quantity'];
        $quantities = ReceivingValidator::deriveQuantities($line, $expected);

        $status = (string) ($data['status'] ?? InspectionStatus::IN_PROGRESS);
        $decision = (string) ($data['overall_decision'] ?? '');

        $inspection = [
            'status' => $status,
            'overall_decision' => $decision === '' ? null : $decision,
            'inspected_by_employee' => $employeeId,
            'notes_internal' => $data['notes_internal'] ?? null,
        ];

        $existing = $this->receiving->findInspectionForLine($idLine);
        $findings = $existing === null
            ? []
            : $this->receiving->findingsOf((int) $existing['id_ts_quality_inspection']);

        if (InspectionStatus::isComplete($status)) {
            $errors = ReceivingValidator::validateInspection($inspection, $findings, $quantities);

            if ($errors !== []) {
                return $this->refuse(self::INVALID, $errors);
            }
        }

        $id = $this->receiving->saveInspection($idLine, $inspection);

        if ($id <= 0) {
            return $this->refuse(self::FAILED, ['The inspection could not be saved.']);
        }

        return ['status' => self::OK, 'id' => $id, 'errors' => []];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{status:string, id:int, errors:string[]}
     */
    public function addFinding(int $idLine, array $data): array
    {
        $this->errors = [];

        $line = $this->receiving->findLine($idLine);

        if ($line === null) {
            return $this->refuse(self::INVALID, ['That receiving line does not exist.']);
        }

        $session = $this->receiving->findSession((int) $line['id_ts_receiving_session']);

        if ($session === null || !SessionStatus::isEditable((string) $session['status'])) {
            return $this->refuse(self::IMMUTABLE, ['A committed session cannot gain new findings.']);
        }

        $inspection = $this->receiving->findInspectionForLine($idLine);

        if ($inspection === null) {
            /* A finding needs something to belong to. Open the inspection. */
            $created = $this->receiving->saveInspection($idLine, [
                'status' => InspectionStatus::IN_PROGRESS,
                'overall_decision' => null,
                'inspected_by_employee' => (int) ($data['inspected_by_employee'] ?? 0),
                'notes_internal' => null,
            ]);

            if ($created <= 0) {
                return $this->refuse(self::FAILED, ['The inspection could not be opened.']);
            }

            $inspection = $this->receiving->findInspectionForLine($idLine);
        }

        if ($inspection === null) {
            return $this->refuse(self::FAILED, ['The inspection could not be opened.']);
        }

        if (InspectionStatus::isComplete((string) $inspection['status'])) {
            return $this->refuse(self::IMMUTABLE, [
                'A completed inspection cannot gain new findings. Reopen it first.',
            ]);
        }

        $item = $this->shipments->findItem((int) $line['id_ts_stock_shipment_item']);
        $quantities = ReceivingValidator::deriveQuantities(
            $line,
            $item === null ? 0 : (int) $item['expected_quantity']
        );

        $finding = [
            'finding_code' => (string) ($data['finding_code'] ?? ''),
            'severity' => (string) ($data['severity'] ?? FindingSeverity::INFO),
            'quantity_affected' => $data['quantity_affected'] ?? null,
            'description' => $data['description'] ?? null,
        ];

        $errors = ReceivingValidator::validateFinding($finding, $quantities);

        if ($errors !== []) {
            return $this->refuse(self::INVALID, $errors);
        }

        $id = $this->receiving->addFinding((int) $inspection['id_ts_quality_inspection'], $finding);

        if ($id <= 0) {
            return $this->refuse(self::FAILED, ['The finding could not be recorded.']);
        }

        return ['status' => self::OK, 'id' => $id, 'errors' => []];
    }

    /* ═══════════════════════════ Transitions ═══════════════════════════ */

    /**
     * Move a session along its lifecycle.
     *
     * `ready_to_commit` is the interesting one: it is refused unless every
     * line with a received quantity carries a completed, consistent
     * inspection. Discovering that at commit time would mean an operator who
     * thought they were finished is told so only after pressing the last
     * button.
     *
     * @return array{status:string, id:int, errors:string[]}
     */
    public function changeStatus(int $idSession, string $target, ?int $employeeId = null): array
    {
        $this->errors = [];

        $session = $this->receiving->findSession($idSession);

        if ($session === null) {
            return $this->refuse(self::INVALID, ['That receiving session does not exist.']);
        }

        if (SessionStatus::isCommitted((string) $session['status'])) {
            return $this->refuse(self::IMMUTABLE, ['A committed session cannot change status.']);
        }

        if (!SessionStatus::canTransition((string) $session['status'], $target)) {
            return $this->refuse(self::INVALID, [sprintf(
                'A session cannot move from "%s" to "%s".',
                (string) $session['status'],
                $target
            )]);
        }

        if ($target === SessionStatus::READY_TO_COMMIT) {
            $errors = $this->readinessProblems($idSession);

            if ($errors !== []) {
                return $this->refuse(self::INVALID, $errors);
            }
        }

        if (!$this->receiving->changeSessionStatus($idSession, $target, $employeeId)) {
            return $this->refuse(self::FAILED, ['The session status could not be updated.']);
        }

        /* Cancelling frees the shipment for another attempt. */
        if ($target === SessionStatus::CANCELLED) {
            $shipment = $this->shipments->find((int) $session['id_ts_stock_shipment']);

            if ($shipment !== null && (string) $shipment['status'] === ShipmentStatus::RECEIVING) {
                $outstanding = $this->shipments->outstandingQuantity((int) $shipment['id_ts_stock_shipment']);
                $this->shipments->changeStatus(
                    (int) $shipment['id_ts_stock_shipment'],
                    $outstanding > 0 ? ShipmentStatus::ARRIVED : ShipmentStatus::COMPLETED
                );
            }
        }

        return ['status' => self::OK, 'id' => $idSession, 'errors' => []];
    }

    /**
     * Why this session is not ready to be committed.
     *
     * @return string[]
     */
    public function readinessProblems(int $idSession): array
    {
        $problems = [];
        $lines = $this->receiving->linesOfSession($idSession);

        if ($lines === []) {
            return ['Nothing has been counted on this session yet.'];
        }

        $counted = 0;

        foreach ($lines as $line) {
            $received = (int) $line['received_quantity'];

            if ($received <= 0) {
                continue;
            }

            ++$counted;
            $idLine = (int) $line['id_ts_receiving_line'];
            $quantities = ReceivingValidator::deriveQuantities($line, (int) $line['expected_quantity']);

            if ($quantities['accepted'] + $quantities['quarantined'] + $quantities['rejected'] !== $received) {
                $problems[] = sprintf('Line #%d: the dispositions do not add up to the received quantity.', $idLine);
            }

            $inspection = $this->receiving->findInspectionForLine($idLine);

            if ($inspection === null || !InspectionStatus::isComplete((string) $inspection['status'])) {
                $problems[] = sprintf('Line #%d has no completed quality inspection.', $idLine);
                continue;
            }

            $findings = $this->receiving->findingsOf((int) $inspection['id_ts_quality_inspection']);

            foreach (ReceivingValidator::validateInspection($inspection, $findings, $quantities) as $error) {
                $problems[] = sprintf('Line #%d: %s', $idLine, $error);
            }
        }

        if ($counted === 0) {
            $problems[] = 'No quantity has been recorded as received on any line.';
        }

        return $problems;
    }

    /**
     * The decision the recorded quantities imply, offered to the interface.
     *
     * @param array<string, mixed> $line
     */
    public function suggestedDecision(array $line, int $expected): ?string
    {
        $q = ReceivingValidator::deriveQuantities($line, $expected);

        return InspectionDecision::impliedBy($q['received'], $q['accepted'], $q['quarantined'], $q['rejected']);
    }

    /* ═══════════════════════════ Helpers ═══════════════════════════ */

    /**
     * @param array<string, mixed> $line
     * @param array<string, mixed> $item
     * @param array<string, mixed> $shipment
     *
     * @return array<string, mixed>
     */
    private function countingContext(array $line, array $item, array $shipment): array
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
            'SELECT l.*, p.`can_store_stock`
             FROM `' . _DB_PREFIX_ . 'ts_storage_location` l
             INNER JOIN `' . _DB_PREFIX_ . 'ts_sales_point` p ON p.`id_ts_sales_point` = l.`id_ts_sales_point`
             WHERE l.`id_ts_storage_location` = ' . (int) $id
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * A session code derived from the shipment and how many sessions it has.
     *
     * Deterministic given the same history, and unique because the sequence
     * number is taken under the shipment lock the caller already holds.
     */
    private function nextSessionCode(string $shipmentCode): string
    {
        $base = strtoupper(preg_replace('/[^A-Z0-9]+/', '', strtoupper($shipmentCode)) ?? '');
        $base = substr($base, 0, 40);

        for ($sequence = 1; $sequence <= 999; ++$sequence) {
            $code = 'RS-' . $base . '-' . str_pad((string) $sequence, 2, '0', STR_PAD_LEFT);

            if ($this->receiving->sessionIdByCode($code) === 0) {
                return $code;
            }
        }

        return 'RS-' . $base . '-' . substr(hash('sha256', $shipmentCode), 0, 8);
    }

    /**
     * @param string[] $errors
     *
     * @return array{status:string, id:int, errors:string[]}
     */
    private function refuse(string $status, array $errors): array
    {
        $this->errors = $errors;

        return ['status' => $status, 'id' => 0, 'errors' => $errors];
    }
}
