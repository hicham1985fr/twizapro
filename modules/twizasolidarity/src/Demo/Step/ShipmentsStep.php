<?php
/**
 * TWIZA-DEMO-2026 · step 4 — two dispatches, and only one of them goes well.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A DEMO WHERE EVERYTHING ARRIVES IS NOT A DEMO OF RECEIVING.           │
 * │                                                                        │
 * │  The receiving screen exists to handle the day the lorry is short and  │
 * │  two jars are cracked. Twelve declared, eight accepted, two            │
 * │  quarantined, two never arrived — that is the row the screen was       │
 * │  built for, and it is the one nobody has ever seen on it.              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHERE THE TWO GO IS NOT ARBITRARY. Only `PILOT-SP-001` has a quarantine
 * location; the two showrooms have `MAIN` and nothing else. So the shipment
 * that gets quarantined goes to the depot, because that is the only place
 * that can hold quarantined goods — and the clean one goes to the Casablanca
 * showroom, where the stock can then be sold and settled.
 *
 * EVERY WRITE GOES THROUGH A SERVICE, and both of the ones this step needs
 * are idempotent by their own design: `declare()` and `start()` each take an
 * operation key and return what they already made. The keys here are stable
 * strings, so a second run finds two shipments rather than making two more.
 *
 * `commit()` IS THE ONLY THING THAT TOUCHES THE LEDGER, and it is the
 * module's own commit — the seeder never mints a batch or writes a movement.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Demo\Step;

use Twiza\Solidarity\Application\Access\CooperativeContextService;
use Twiza\Solidarity\Application\Receiving\ReceivingCommitService;
use Twiza\Solidarity\Application\Receiving\ReceivingSessionService;
use Twiza\Solidarity\Application\Shipment\CooperativeDispatchService;
use Twiza\Solidarity\Demo\DemoSeedGuard;
use Twiza\Solidarity\Demo\DemoStep;
use Twiza\Solidarity\Domain\Receiving\FindingCode;
use Twiza\Solidarity\Domain\Receiving\FindingSeverity;
use Twiza\Solidarity\Domain\Receiving\InspectionDecision;
use Twiza\Solidarity\Domain\Receiving\InspectionStatus;
use Twiza\Solidarity\Domain\Receiving\SessionStatus;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeRepository;
use Twiza\Solidarity\Infrastructure\Persistence\OfferRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ReceivingRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ShipmentRepository;

final class ShipmentsStep implements DemoStep
{
    private const EMPLOYEE = 1;

    /** The depot — the only point with a quarantine location. */
    private const DEPOT = 272;

    /** The Casablanca showroom, where sellable stock belongs. */
    private const SHOWROOM_CAS = 274;

    private const LOCATION_DEPOT_MAIN = 896;
    private const LOCATION_DEPOT_QUARANTINE = 898;
    private const LOCATION_SHOWROOM_CAS_MAIN = 900;

    /** @var CooperativeDispatchService */
    private $dispatch;

    /** @var ReceivingSessionService */
    private $sessions;

    /** @var ReceivingCommitService */
    private $commits;

    /** @var CooperativeContextService */
    private $contexts;

    /** @var ShipmentRepository */
    private $shipments;

    /** @var ReceivingRepository */
    private $receiving;

    /** @var OfferRepository */
    private $offers;

    /** @var CooperativeRepository */
    private $cooperatives;

    public function __construct()
    {
        $this->dispatch = new CooperativeDispatchService();
        $this->sessions = new ReceivingSessionService();
        $this->commits = new ReceivingCommitService();
        $this->contexts = new CooperativeContextService();
        $this->shipments = new ShipmentRepository();
        $this->receiving = new ReceivingRepository();
        $this->offers = new OfferRepository();
        $this->cooperatives = new CooperativeRepository();
    }

    public function key(): string
    {
        return 'shipments';
    }

    public function title(): string
    {
        return 'Two dispatches: one short and damaged, one clean';
    }

    /* ── WHY THE KEYS USE DOTS AND NOT SLASHES ──
       A session's operation key is not just a lookup: the commit DERIVES
       every ledger movement's idempotency key from it, and
       `IdempotencyKey::PATTERN` is `[A-Za-z0-9._:-]` — no slash. The first
       version used `.../shipment/1/session`, declared the shipments,
       opened the sessions, counted, inspected, and was refused at the
       very last step with « a stable idempotency key of at least 8
       characters is required » — a message about LENGTH for a key whose
       problem was a character. Nothing had reached the ledger, and the
       two sessions were cancelled through the service rather than
       deleted. */

    /**
     * The two consignments, each with the counting that follows it.
     *
     * `received + never_arrived = declared` is not enforced here — the
     * module derives the shortage and refuses a payload that states it.
     * These numbers are what a person would type at the bench.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            [
                'key' => 'TWIZA-DEMO-2026.shipment.1',
                'cooperative' => 'DEMO-C01',
                'offer' => 'DEMO-O-01',
                'destination' => self::DEPOT,
                'declared' => 12,
                'expected_at' => '2026-09-26 09:00:00',
                'label' => '12 bottles to the depot — two cracked, two never arrived',
                /* the bench */
                'received' => 10,
                'accepted' => 8,
                'quarantined' => 2,
                'rejected' => 0,
                'location_accepted' => self::LOCATION_DEPOT_MAIN,
                'location_quarantine' => self::LOCATION_DEPOT_QUARANTINE,
                'decision' => InspectionDecision::PARTIAL_ACCEPT,
                'finding' => [
                    'finding_code' => FindingCode::VISIBLE_DAMAGE,
                    'severity' => FindingSeverity::MAJOR,
                    'quantity_affected' => 2,
                    'description' => 'Two bottles cracked in transit; set aside, not destroyed.',
                ],
            ],
            [
                'key' => 'TWIZA-DEMO-2026.shipment.2',
                'cooperative' => 'DEMO-C02',
                'offer' => 'DEMO-O-02',
                'destination' => self::SHOWROOM_CAS,
                'declared' => 24,
                'expected_at' => '2026-09-26 11:00:00',
                'label' => '24 bottles to the Casablanca showroom — all of them arrive',
                'received' => 24,
                'accepted' => 24,
                'quarantined' => 0,
                'rejected' => 0,
                'location_accepted' => self::LOCATION_SHOWROOM_CAS_MAIN,
                'location_quarantine' => 0,
                'decision' => InspectionDecision::ACCEPT,
                'finding' => null,
            ],
        ];
    }

    public function existing(): array
    {
        $shipments = [];
        $sessions = [];
        $committed = [];
        $blocked = [];

        foreach (self::definitions() as $definition) {
            $code = $this->shipmentCodeFor((string) $definition['key']);
            $idShipment = $code === '' ? 0 : $this->shipments->idByCode($code);

            if ($idShipment < 1) {
                if ($this->offerIdFor((string) $definition['offer']) < 1) {
                    $blocked[] = $definition['offer'] . ' does not exist yet';
                }

                continue;
            }

            $shipments[$definition['key']] = $idShipment;
            $session = $this->receiving->findSessionByIdempotencyKey(
                self::sessionKeyFor((string) $definition['key']));

            if ($session === null) {
                continue;
            }

            $sessions[$definition['key']] = (int) $session['id_ts_receiving_session'];

            if (SessionStatus::isCommitted((string) $session['status'])) {
                $committed[$definition['key']] = (string) $session['status'];
            }
        }

        return [
            'shipments' => $shipments,
            'sessions' => $sessions,
            'committed' => $committed,
            'blocked' => $blocked,
        ];
    }

    public function plan(): array
    {
        $state = $this->existing();
        $plan = [];

        foreach (self::definitions() as $definition) {
            $key = (string) $definition['key'];

            if (!isset($state['shipments'][$key])) {
                $plan[] = $definition['cooperative'] . ' — declare ' . $definition['label'];
            }

            if (!isset($state['sessions'][$key])) {
                $plan[] = $definition['cooperative'] . ' — open the receiving session';
            }

            if (!isset($state['committed'][$key])) {
                $plan[] = $definition['cooperative'] . ' — count, inspect and commit '
                    . $definition['accepted'] . ' accepted / '
                    . $definition['quarantined'] . ' quarantined of '
                    . $definition['declared'] . ' declared';
            }
        }

        return $plan;
    }

    public function apply(): array
    {
        $written = [];
        $refused = [];

        foreach (self::definitions() as $definition) {
            $outcome = $this->runOne($definition);

            foreach ($outcome['written'] as $line) {
                $written[] = $line;
            }

            foreach ($outcome['refused'] as $line) {
                $refused[] = $line;
            }
        }

        return ['written' => $written, 'refused' => $refused];
    }

    /**
     * One consignment, from declaration to ledger.
     *
     * Each stage checks whether it has already happened before doing it, so
     * a run interrupted halfway is completed rather than repeated.
     *
     * @param array<string, mixed> $definition
     *
     * @return array{written: array<int, string>, refused: array<int, string>}
     */
    private function runOne(array $definition): array
    {
        $key = (string) $definition['key'];
        $name = (string) $definition['cooperative'];
        $written = [];

        /* ── 1 · the cooperative declares it ── */
        $context = $this->contextFor($name);

        if ($context === null) {
            return ['written' => [], 'refused' => [$name . ' — no cooperative context; run the accounts step first']];
        }

        $idOffer = $this->offerIdFor((string) $definition['offer']);

        if ($idOffer < 1) {
            return ['written' => [], 'refused' => [$name . ' — offer ' . $definition['offer'] . ' does not exist']];
        }

        $declared = $this->dispatch->declare(
            $context, $idOffer, (int) $definition['destination'],
            (int) $definition['declared'], $key, (string) $definition['expected_at']);

        if ((int) ($declared['id'] ?? 0) < 1) {
            return ['written' => [], 'refused' => [$name . ' — dispatch refused: '
                . (string) ($declared['reason'] ?? '')
                . ' ' . implode('; ', (array) ($declared['errors'] ?? []))]];
        }

        $idShipment = (int) $declared['id'];

        if (($declared['status'] ?? '') !== 'already_declared') {
            $written[] = $name . ' — declared shipment ' . $idShipment
                . ', ' . $definition['declared'] . ' units';
        }

        /* ── 2 · TWIZA opens a session against it ── */
        $started = $this->sessions->start($idShipment, self::sessionKeyFor($key), self::EMPLOYEE,
            DemoSeedGuard::TOKEN);
        $idSession = (int) ($started['id'] ?? 0);

        if ($idSession < 1) {
            return ['written' => $written, 'refused' => [$name . ' — session refused: '
                . implode('; ', (array) ($started['errors'] ?? []))]];
        }

        $session = $this->receiving->findSession($idSession);

        if ($session !== null && SessionStatus::isCommitted((string) $session['status'])) {
            return ['written' => $written, 'refused' => []];
        }

        if (($started['status'] ?? '') !== 'already_started') {
            $written[] = $name . ' — opened receiving session ' . $idSession;
        }

        /* ── 3 · the bench: count, inspect, record what was wrong ──
           THE ITEM, NOT THE LINE. `saveLine()` takes the id of a SHIPMENT
           ITEM and creates the receiving line from it — a session opens with
           no lines at all, because a line is the record of somebody having
           counted something. Reading `linesOfSession()` first, as the first
           draft did, asks for the answer before the question. */
        $items = $this->shipments->items($idShipment, 2);

        if ($items === []) {
            return ['written' => $written, 'refused' => [$name . ' — the shipment declares no item to count']];
        }

        $idItem = (int) $items[0]['id_ts_stock_shipment_item'];

        $saved = $this->sessions->saveLine($idSession, $idItem, [
            'received_quantity' => (int) $definition['received'],
            'accepted_quantity' => (int) $definition['accepted'],
            'quarantined_quantity' => (int) $definition['quarantined'],
            'rejected_quantity' => (int) $definition['rejected'],
            'id_ts_storage_location_accepted' => (int) $definition['location_accepted'],
            'id_ts_storage_location_quarantine' => (int) $definition['location_quarantine'],
            'notes_internal' => DemoSeedGuard::TOKEN,
        ]);

        if (in_array(($saved['status'] ?? ''), ['invalid', 'failed', 'immutable'], true)) {
            return ['written' => $written, 'refused' => [$name . ' — counting refused: '
                . implode('; ', (array) ($saved['errors'] ?? []))]];
        }

        /* The line exists only now. Read back rather than assumed from the
           save's return, because the inspection below has to name it. */
        $lines = $this->receiving->linesOfSession($idSession);

        if ($lines === []) {
            return ['written' => $written, 'refused' => [$name . ' — the count wrote no line']];
        }

        $idLine = (int) $lines[0]['id_ts_receiving_line'];

        /* ── `addFinding()` APPENDS. IT DOES NOT RECONCILE. ──
           Rightly so: two people finding the same damage twice is two
           observations, not one. But a SEEDER re-running is not a second
           observation, so it asks first. Checked against this line's own
           inspection rather than a flag of the step's, because the
           database is what a later run will actually meet. */
        if ($definition['finding'] !== null && !$this->lineAlreadyHasFinding($idLine,
                (string) $definition['finding']['finding_code'])) {
            $finding = $this->sessions->addFinding($idLine, $definition['finding']
                + ['inspected_by_employee' => self::EMPLOYEE]);

            if (!in_array(($finding['status'] ?? ''), ['invalid', 'failed', 'immutable'], true)) {
                $written[] = $name . ' — recorded a ' . $definition['finding']['severity']
                    . ' finding: ' . $definition['finding']['finding_code'];
            }
        }

        $inspected = $this->sessions->saveInspection($idLine, [
            'status' => InspectionStatus::COMPLETED,
            'overall_decision' => (string) $definition['decision'],
            'notes_internal' => DemoSeedGuard::TOKEN,
        ], self::EMPLOYEE);

        if (in_array(($inspected['status'] ?? ''), ['invalid', 'failed'], true)) {
            return ['written' => $written, 'refused' => [$name . ' — inspection refused: '
                . implode('; ', (array) ($inspected['errors'] ?? []))]];
        }

        /* ── 4 · and only then, the ledger ── */
        $problems = $this->sessions->readinessProblems($idSession);

        if ($problems !== []) {
            return ['written' => $written, 'refused' => [$name . ' — not ready to commit: '
                . implode('; ', $problems)]];
        }

        /* ── THE STATE MACHINE IS WALKED, NOT JUMPED ──
           `counting → ready_to_commit` is not a transition this module
           allows, and the refusal said so in as many words. The route is
           counting → inspection → ready_to_commit, and each step is a
           real moment at a real bench: you stop counting, you look, then
           you say it is ready. A seeder that set the column directly
           would arrive at the same status having skipped the two
           decisions the status is supposed to record. */
        foreach ([SessionStatus::INSPECTION, SessionStatus::READY_TO_COMMIT] as $stage) {
            $moved = $this->sessions->changeStatus($idSession, $stage, self::EMPLOYEE);

            if (in_array(($moved['status'] ?? ''), ['invalid', 'failed', 'immutable'], true)) {
                return ['written' => $written, 'refused' => [$name . ' — could not reach ' . $stage . ': '
                    . implode('; ', (array) ($moved['errors'] ?? []))]];
            }
        }

        $committed = $this->commits->commit($idSession, 'employee', self::EMPLOYEE);
        $outcome = (string) ($committed['status'] ?? '');

        /* READ THE STATUS, NOT AN `ok` KEY THAT WAS NEVER THERE.
           This asked `empty($committed['ok'])` and reported « commit
           refused: » with an empty reason — for two sessions that had
           committed perfectly. A refusal with nothing after the colon is
           the shape of a caller reading a result it invented. `ok` and
           `already_committed` are both success; the second is what a
           replay looks like and is exactly what a re-runnable seeder
           should meet on its second pass. */
        if (!in_array($outcome, [ReceivingCommitService::OK, ReceivingCommitService::ALREADY_COMMITTED], true)) {
            return ['written' => $written, 'refused' => [$name . ' — commit refused (' . $outcome . '): '
                . implode('; ', (array) ($committed['errors'] ?? $this->commits->getErrors()))]];
        }

        if ($outcome === ReceivingCommitService::ALREADY_COMMITTED) {
            return ['written' => $written, 'refused' => []];
        }

        $written[] = $name . ' — committed: ' . $definition['accepted'] . ' accepted, '
            . $definition['quarantined'] . ' quarantined, '
            . ((int) $definition['declared'] - (int) $definition['received']) . ' never arrived';

        return ['written' => $written, 'refused' => []];
    }

    /* ═════════════════════════════ internals ═════════════════════════════ */

    /**
     * The shipment code `declare()` would mint for an operation key.
     *
     * ASKED, NOT RECOMPUTED. The first draft of this looked the shipment
     * up by an `idempotency_key` column that does not exist — the service
     * derives a durable CODE from the key instead, and only it knows the
     * formula. Copying `sha1(...)` here would have worked until the day
     * the format changed, and then failed by quietly declaring a second
     * shipment. So the method was lifted to a public static there rather
     * than duplicated here.
     */
    private function shipmentCodeFor(string $operationKey): string
    {
        return CooperativeDispatchService::codeFor($operationKey);
    }

    /**
     * The session's operation key, derived in ONE place.
     *
     * `existing()` looked it up as `…/session` while `apply()` wrote it as
     * `….session`, so the step did the work and then reported it
     * outstanding — forever. A re-runnable seeder whose read and write
     * disagree about a key is worse than one that is not re-runnable at
     * all: it looks like it is trying.
     */
    /** Has this line already been told about this kind of damage? */
    private function lineAlreadyHasFinding(int $idLine, string $code): bool
    {
        $inspection = $this->receiving->findInspectionForLine($idLine);

        if ($inspection === null) {
            return false;
        }

        foreach ($this->receiving->findingsOf((int) $inspection['id_ts_quality_inspection']) as $finding) {
            if ((string) $finding['finding_code'] === $code) {
                return true;
            }
        }

        return false;
    }

    private static function sessionKeyFor(string $operationKey): string
    {
        return $operationKey . '.session';
    }

    private function offerIdFor(string $code): int
    {
        return $this->offers->idByCode($code);
    }

    private function contextFor(string $cooperativeCode): ?\Twiza\Solidarity\Domain\Access\CooperativeContext
    {
        foreach (AccountsStep::definitions() as $account) {
            if ($account['cooperative'] !== $cooperativeCode) {
                continue;
            }

            $idCustomer = (int) \Db::getInstance()->getValue(
                'SELECT `id_customer` FROM `' . _DB_PREFIX_ . 'customer`
                  WHERE `email` = \'' . pSQL((string) $account['email']) . '\' AND `deleted` = 0');

            if ($idCustomer < 1) {
                return null;
            }

            $context = $this->contexts->resolveForCustomer($idCustomer);

            return $context->isGranted() ? $context : null;
        }

        return null;
    }
}
