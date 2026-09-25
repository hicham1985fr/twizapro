<?php
/**
 * TWIZA Solidarity — a cooperative declares a dispatch of its own goods.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE COOPERATIVE IS NEVER TAKEN FROM THE REQUEST.                      │
 * │                                                                        │
 * │  It comes from `CooperativeContext`, which the session resolved from   │
 * │  the authenticated customer's membership. The OFFER's cooperative is   │
 * │  read from the offer row. The tenant check compares those two, so a    │
 * │  posted `id_ts_cooperative` is not merely rejected — it is never       │
 * │  consulted by either side of the comparison.                           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT THIS WRITES, AND WHAT IT DOES NOT
 *
 * It creates a shipment and one item through the EXISTING repositories, in one
 * transaction. It writes NO stock movement and NO batch: goods that have left
 * a cooperative and not yet been counted at TWIZA are not TWIZA's stock, and
 * the shipment document is the evidence of that in-transit state (P17-D5 §17).
 * Only `ReceivingCommitService` turns a count into stock.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Shipment;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Application\Capability\CapabilityResolver;
use Twiza\Solidarity\Domain\Access\CooperativeAction;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Receiving\CooperativeDispatchPolicy;
use Twiza\Solidarity\Domain\SalesPoint\Capabilities;
use Twiza\Solidarity\Domain\Receiving\ShipmentStatus;
use Twiza\Solidarity\Domain\Receiving\ShipmentType;
use Twiza\Solidarity\Infrastructure\Persistence\OfferRepository;
use Twiza\Solidarity\Infrastructure\Persistence\SalesPointRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ShipmentRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

final class CooperativeDispatchService
{
    public const OK = 'ok';
    public const ALREADY_DECLARED = 'already_declared';
    public const REFUSED = 'refused';
    public const FAILED = 'failed';

    /** @var \Db */
    private $db;

    /** @var ShipmentRepository */
    private $shipments;

    /** @var OfferRepository */
    private $offers;

    /** @var SalesPointRepository */
    private $points;

    /** @var SspAuditService */
    private $audit;

    /** @var CapabilityResolver */
    private $capabilities;

    /** @var Logger */
    private $logger;

    /** @var string[] */
    private $errors = [];

    public function __construct(
        ?\Db $db = null,
        ?ShipmentRepository $shipments = null,
        ?OfferRepository $offers = null,
        ?SalesPointRepository $points = null,
        ?SspAuditService $audit = null,
        ?Logger $logger = null,
        ?CapabilityResolver $capabilities = null
    ) {
        $this->db = $db ?: \Db::getInstance();
        $this->shipments = $shipments ?: new ShipmentRepository($this->db);
        $this->offers = $offers ?: new OfferRepository($this->db);
        $this->points = $points ?: new SalesPointRepository($this->db);
        $this->audit = $audit ?: new SspAuditService();
        $this->logger = $logger ?: new Logger();
        $this->capabilities = $capabilities ?: new CapabilityResolver();
    }

    /** @return string[] */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Declare a dispatch.
     *
     * @param CooperativeContext $context     the resolved tenant — the ONLY source of identity
     * @param int                $idOffer     the offer whose goods are being sent
     * @param int                $idSalesPoint the TWIZA destination
     * @param int                $quantity    units declared
     * @param string             $operationKey the caller's idempotency key
     *
     * @return array{status:string, id:int, reason:string, errors:string[]}
     */
    public function declare(
        CooperativeContext $context,
        int $idOffer,
        int $idSalesPoint,
        int $quantity,
        string $operationKey,
        ?string $expectedAt = null
    ): array {
        $this->errors = [];

        if (!$context->isGranted()) {
            return $this->refuse(CooperativeDispatchPolicy::REFUSED_NO_TENANT,
                'You are not acting for a cooperative.');
        }

        $tenant = $context->idCooperative();

        /* ── THE CAPABILITY, CHECKED IN THE SERVICE ──────────────────

           Here and not in the controller, so a second surface — a future
           API, a CLI, a hook — cannot reach the write path without asking
           the same question. `may()` is a conjunction: the marketplace
           capability AND membership AND governance status AND role AND row
           ownership. Granting the capability skips none of them. */
        $verdict = $this->capabilities->may($context, OwnedResource::STOCK_SHIPMENT,
            CooperativeAction::CREATE, $tenant);

        if (!$verdict['allowed']) {
            $this->audit->recordDispatch($context, 0, 'denied',
                CooperativeDispatchPolicy::REFUSED_NO_CAPABILITY);

            return $this->refuse(CooperativeDispatchPolicy::REFUSED_NO_CAPABILITY,
                $this->explain(CooperativeDispatchPolicy::REFUSED_NO_CAPABILITY));
        }

        /* IDEMPOTENCY FIRST, before any read that could race: a refreshed form
           must find the declaration it already made rather than making a
           second one. The key is the caller's, and the code derived from it is
           unique in the database. */
        $code = self::codeFor($operationKey);
        $existing = $this->shipments->idByCode($code);

        if ($existing > 0) {
            return ['status' => self::ALREADY_DECLARED, 'id' => $existing,
                'reason' => '', 'errors' => []];
        }

        /* The offer row is the ONLY source of the goods' cooperative. */
        $offer = $this->offers->find($idOffer);
        $offerCooperative = $offer === null ? null : (int) $offer['id_ts_cooperative'];
        $offerUsable = $offer !== null && (int) ($offer['active'] ?? 0) === 1;

        $point = $this->points->find($idSalesPoint);
        $pointUsable = $point !== null
            && (int) ($point['active'] ?? 0) === 1
            && (int) ($point['can_receive_stock'] ?? 0) === 1;

        $refusal = CooperativeDispatchPolicy::refuse($tenant, $offerCooperative,
            $offerUsable, $idSalesPoint, $pointUsable, $quantity);

        if ($refusal !== null) {
            /* Audited as a refusal, because "somebody tried to dispatch stock
               that is not theirs" is an incident, not a validation message. */
            $this->audit->recordDispatch($context, 0, 'denied', $refusal);
            $this->logger->warning('Cooperative dispatch refused', [
                'cooperative' => $tenant,
                'offer' => $idOffer,
                'reason' => $refusal,
            ]);

            return $this->refuse($refusal, $this->explain($refusal));
        }

        $this->db->execute('START TRANSACTION');

        try {
            $idShipment = $this->shipments->create([
                'code' => $code,
                /* From the TENANT, not from the request, and not from the
                   offer either — they were proved equal a moment ago. */
                'id_ts_cooperative' => $tenant,
                'id_ts_sales_point' => $idSalesPoint,
                'shipment_type' => ShipmentType::default(),
                'expected_at' => $expectedAt,
                'status' => CooperativeDispatchPolicy::submittedStatus(),
            ], null);

            if ($idShipment <= 0) {
                $this->db->execute('ROLLBACK');

                return $this->fail('The dispatch could not be recorded.');
            }

            if ($this->shipments->createItem([
                'id_ts_stock_shipment' => $idShipment,
                'id_ts_cooperative_product_offer' => $idOffer,
                'expected_quantity' => $quantity,
            ]) <= 0) {
                $this->db->execute('ROLLBACK');

                return $this->fail('The dispatch line could not be recorded.');
            }

            $this->db->execute('COMMIT');
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');
            $this->logger->error('Cooperative dispatch failed', ['message' => $e->getMessage()]);

            return $this->fail('The dispatch could not be recorded.');
        }

        /* Audited AFTER the commit: an audit row for a dispatch that rolled
           back would be a record of something that never happened. */
        $this->audit->recordDispatch($context, $idShipment, 'granted');

        $this->logger->info('Cooperative dispatch declared', [
            'shipment' => $code,
            'cooperative' => $tenant,
        ]);

        return ['status' => self::OK, 'id' => $idShipment, 'reason' => '', 'errors' => []];
    }

    /**
     * Every dispatch this cooperative declared, and nobody else's.
     *
     * The filter is applied in SQL by the repository, not by discarding rows
     * afterwards: a read model that fetches everything and filters in PHP is
     * one LIMIT clause away from leaking (SSP-1).
     *
     * @return array<int,array<string,mixed>>
     */
    public function own(CooperativeContext $context, int $idLang): array
    {
        if (!$context->isGranted()) {
            return [];
        }

        return $this->shipments->search($idLang, ['cooperative' => $context->idCooperative()]);
    }

    /**
     * May this tenant declare a dispatch at all?
     *
     * The SAME conjunction `declare()` enforces — capability, membership,
     * governance status, role and ownership — asked once so a surface can hide
     * a button it would otherwise offer and then refuse. Hiding is a courtesy;
     * `declare()` re-asks, because a hidden button is not a permission (§6).
     */
    public function mayDeclare(CooperativeContext $context): bool
    {
        if (!$context->isGranted()) {
            return false;
        }

        return (bool) $this->capabilities->may($context, OwnedResource::STOCK_SHIPMENT,
            CooperativeAction::CREATE, $context->idCooperative())['allowed'];
    }

    /**
     * The offers this tenant could validly dispatch, for a form's select.
     *
     * Tenant-scoped in SQL by the repository. Neutral ordering — by code —
     * because a dispatch form is not a place to rank anything (§10).
     *
     * @return array<int,array<string,mixed>>
     */
    public function dispatchableOffers(CooperativeContext $context, int $idLang): array
    {
        if (!$context->isGranted()) {
            return [];
        }

        return $this->offers->search($idLang, [
            'cooperative' => $context->idCooperative(),
            'active' => 1,
        ]);
    }

    /**
     * The TWIZA sales points that can actually receive a dispatch.
     *
     * The same predicate `declare()` validates against, so a form never offers
     * a destination the service would refuse.
     *
     * @return array<int,array<string,mixed>>
     */
    public function eligibleDestinations(): array
    {
        /* The repository already has a capability filter — reused rather
           than given a second method that could drift from it. */
        return $this->points->search(1, [
            'active' => 1,
            'capability' => Capabilities::CAN_RECEIVE_STOCK,
        ]);
    }

    /* ── plumbing ─────────────────────────────────────────────────────── */

    /**
     * A durable code derived from the operation key.
     *
     * The shipment table already carries a UNIQUE `code`, so the database
     * refuses a duplicate declaration even if two requests race past the
     * lookup above — the check is the fast path, the index is the guarantee.
     *
     * PUBLIC AND STATIC, because a caller that holds an operation key has
     * a legitimate need to ask « did I already declare this » WITHOUT
     * declaring it to find out. `declare()` answers that question by
     * returning `already_declared`, which is no use to a read-only path
     * such as a dry run. The alternative was for the caller to rebuild
     * `sha1(...)` itself, and a formula copied into a second file is a
     * formula that will one day disagree with itself.
     */
    public static function codeFor(string $operationKey): string
    {
        return 'COOP-' . strtoupper(substr(sha1(trim($operationKey)), 0, 16));
    }

    private function explain(string $refusal): string
    {
        $map = [
            CooperativeDispatchPolicy::REFUSED_NO_TENANT => 'You are not acting for a cooperative.',
            CooperativeDispatchPolicy::REFUSED_NO_CAPABILITY => 'Your cooperative is not enabled to declare dispatches.',
            CooperativeDispatchPolicy::REFUSED_NOT_OWN_OFFER => 'That offer does not belong to your cooperative.',
            CooperativeDispatchPolicy::REFUSED_OFFER_UNUSABLE => 'That offer cannot be dispatched.',
            CooperativeDispatchPolicy::REFUSED_NO_DESTINATION => 'No destination sales point was chosen.',
            CooperativeDispatchPolicy::REFUSED_DESTINATION_UNUSABLE => 'That destination cannot receive stock.',
            CooperativeDispatchPolicy::REFUSED_QUANTITY => 'A dispatch must declare at least one unit.',
        ];

        return $map[$refusal] ?? 'That dispatch cannot be recorded.';
    }

    /** @return array{status:string, id:int, reason:string, errors:string[]} */
    private function refuse(string $reason, string $message): array
    {
        $this->errors = [$message];

        return ['status' => self::REFUSED, 'id' => 0, 'reason' => $reason,
            'errors' => $this->errors];
    }

    /** @return array{status:string, id:int, reason:string, errors:string[]} */
    private function fail(string $message): array
    {
        $this->errors = [$message];

        return ['status' => self::FAILED, 'id' => 0, 'reason' => '', 'errors' => $this->errors];
    }
}
