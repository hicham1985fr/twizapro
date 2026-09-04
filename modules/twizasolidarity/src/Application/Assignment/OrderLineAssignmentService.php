<?php
/**
 * TWIZA Solidarity — assigning an order line to a cooperative, by hand.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THERE IS NO chooseSeller() HERE, AND THERE MUST NEVER BE ONE.         │
 * │                                                                        │
 * │  This service RECORDS a decision an authorised employee made. It does  │
 * │  not sort candidates, it does not rank them, it does not pick the      │
 * │  nearest or the least-served, and it returns candidates in the         │
 * │  canonical order the eligibility query gave them.                      │
 * │                                                                        │
 * │  Automatic allocation is P17-D and is not approved. If this class ever │
 * │  grows a method that selects, the phase's central promise is broken.   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Assignment;

use Twiza\Solidarity\Domain\Assignment\AssignmentPolicy;
use Twiza\Solidarity\Domain\Assignment\AssignmentStatus;
use Twiza\Solidarity\Domain\Assignment\AssignmentTermsSnapshot;
use Twiza\Solidarity\Domain\Fulfillment\FulfilmentExecutionMode;
use Twiza\Solidarity\Domain\Offer\OfferSupplyEligibility;
use Twiza\Solidarity\Infrastructure\Persistence\OrderLineAssignmentRepository;

final class OrderLineAssignmentService
{
    public const VERSION = 'p17d0-assignment-service-1.0.0';

    /** @var \Db */
    private $db;

    /** @var OrderLineAssignmentRepository */
    private $assignments;

    public function __construct(?OrderLineAssignmentRepository $assignments = null, ?\Db $db = null)
    {
        $this->db = $db ?? \Db::getInstance();
        $this->assignments = $assignments ?? new OrderLineAssignmentRepository($this->db);
    }

    /**
     * The cooperatives that MAY serve this line.
     *
     * Built from the canonical eligibility rule and returned in the order the
     * query produced. No score, no ranking, no recommendation — presenting a
     * "best" candidate would be an allocator wearing a list's clothing.
     *
     * @return array<int,array<string,mixed>>
     */
    public function eligibleCandidates(int $idOrderDetail): array
    {
        $line = $this->line($idOrderDetail);

        if ($line === null) {
            return [];
        }

        $rows = (array) $this->db->executeS(
            'SELECT o.`id_ts_cooperative_product_offer`, o.`id_ts_cooperative`,
                    o.`id_product`, o.`id_product_attribute`, o.`purchase_price`,
                    o.`currency_iso`, o.`default_supply_mode`,
                    o.`fulfilment_execution_mode`,
                    o.`minimum_quantity`, o.`maximum_quantity`,
                    o.`preparation_days_min`, o.`preparation_days_max`,
                    o.`production_capacity_quantity`,
                    o.`active`        AS `offer_active`,
                    o.`status`        AS `offer_status`,
                    o.`eligibility_status` AS `offer_eligibility_status`,
                    c.`active`        AS `cooperative_active`,
                    c.`status`        AS `cooperative_status`,
                    c.`verification_status` AS `cooperative_verification_status`,
                    c.`code`          AS `cooperative_code`,
                    p.`id_product` IS NOT NULL AS `product_found`,
                    p.`active`        AS `product_active`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
               INNER JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                       ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
               LEFT JOIN `' . _DB_PREFIX_ . 'product` p
                      ON p.`id_product` = o.`id_product`
              WHERE o.`id_product` = ' . (int) $line['product_id'] . '
                AND o.`id_product_attribute` = ' . (int) $line['product_attribute_id'] . '
              ORDER BY o.`id_ts_cooperative_product_offer` ASC');

        /* The canonical filter. Not re-implemented, asked. */
        return OfferSupplyEligibility::filter($rows);
    }

    /**
     * Record an employee's assignment of a line to a cooperative.
     *
     * @param int $idEmployee MUST come from the authenticated context
     *
     * @return array{assigned:bool,id:int,reason:string,message:string}
     */
    /**
     * Assign a line on the authority of the approved solidarity policy.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  THIS IS THE REVALIDATION STEP, NOT A SECOND POLICY.               │
     * │                                                                    │
     * │  The winner was chosen from a snapshot. Between that snapshot and  │
     * │  this call the offer may have been withdrawn, the cooperative      │
     * │  suspended, the line cancelled, or another process may have taken  │
     * │  it. So the line and the offer are re-read HERE, and judged by the │
     * │  same `AssignmentPolicy::mayAssign()` that judges a human's        │
     * │  assignment. Nothing is re-ranked: a candidate that fails is       │
     * │  refused, never quietly replaced by the runner-up.                 │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * It differs from `assign()` in exactly two ways: there is no employee to
     * authenticate, and the row is stamped `system` so an automatic decision
     * can never be mistaken for one somebody made by hand (§34).
     *
     * The caller is expected to hold a transaction open. This method does not
     * open one, because the assignment and its provenance must commit or roll
     * back together and only the caller knows what else belongs in that unit.
     *
     * @return array{assigned:bool,id:int,reason:string,message:string,
     *               offer:array<string,mixed>|null,line:array<string,mixed>|null}
     */
    public function assignAsSystem(
        int $idOrderDetail,
        int $idCooperative,
        int $idOffer,
        int $quantity
    ): array {
        $fail = static function (array $r): array {
            return $r + ['offer' => null, 'line' => null];
        };

        $line = $this->line($idOrderDetail);

        if ($line === null) {
            return $fail($this->refuse('line_missing', 'That order line does not exist.'));
        }

        $offer = $this->offer($idOffer);

        if ($offer === null) {
            return $fail($this->refuse('offer_missing', 'That cooperative offer does not exist.'));
        }

        /* P17-D6.1 / §30. NULL means undeclared, and undeclared is never read as
           `twiza_stock`. An automatic allocator inferring the execution mode
           would be deciding who fulfils the order, which is not its question. */
        if (!FulfilmentExecutionMode::isDeclared($offer['fulfilment_execution_mode'] ?? null)) {
            return $fail($this->refuse('execution_mode_undeclared',
                'That offer has not declared how it would be fulfilled.'));
        }

        $decision = AssignmentPolicy::mayAssign(
            $offer,
            $idCooperative,
            (int) $offer['id_ts_cooperative'],
            (int) $offer['id_product'],
            (int) $offer['id_product_attribute'],
            (int) $line['product_id'],
            (int) $line['product_attribute_id'],
            (int) $line['product_quantity'],
            $this->assignments->assignedQuantity($idOrderDetail),
            $quantity,
            $this->assignments->activeForLine($idOrderDetail) !== null
        );

        if (!$decision['allowed']) {
            return $fail($this->refuse($decision['reason'], $this->explain($decision['reason'])));
        }

        $written = $this->write($line, $offer, $idCooperative, $idOffer, $quantity, 0, null, 'system');

        return $written + ['offer' => $offer, 'line' => $line];
    }
    public function assign(
        int $idOrderDetail,
        int $idCooperative,
        int $idOffer,
        int $quantity,
        int $idEmployee
    ): array {
        if ($idEmployee <= 0 || !$this->employeeExists($idEmployee)) {
            return $this->refuse('actor_unknown',
                'The assigning employee could not be established from the authenticated context.');
        }

        $line = $this->line($idOrderDetail);

        if ($line === null) {
            return $this->refuse('line_missing', 'That order line does not exist.');
        }

        $offer = $this->offer($idOffer);

        if ($offer === null) {
            return $this->refuse('offer_missing', 'That cooperative offer does not exist.');
        }

        $decision = AssignmentPolicy::mayAssign(
            $offer,
            $idCooperative,
            (int) $offer['id_ts_cooperative'],
            (int) $offer['id_product'],
            (int) $offer['id_product_attribute'],
            (int) $line['product_id'],
            (int) $line['product_attribute_id'],
            (int) $line['product_quantity'],
            $this->assignments->assignedQuantity($idOrderDetail),
            $quantity,
            $this->assignments->activeForLine($idOrderDetail) !== null
        );

        if (!$decision['allowed']) {
            return $this->refuse($decision['reason'], $this->explain($decision['reason']));
        }

        return $this->write($line, $offer, $idCooperative, $idOffer, $quantity, $idEmployee, null);
    }

    /**
     * Move a line from the cooperative that holds it to another.
     *
     * The old assignment is SUPERSEDED, never rewritten, and the new one names
     * it — so "the work moved from A to B, on this date, by this employee"
     * stays answerable.
     *
     * @return array{assigned:bool,id:int,reason:string,message:string}
     */
    public function reassign(
        int $idOrderDetail,
        int $idCooperative,
        int $idOffer,
        int $quantity,
        int $idEmployee
    ): array {
        if ($idEmployee <= 0 || !$this->employeeExists($idEmployee)) {
            return $this->refuse('actor_unknown',
                'The assigning employee could not be established from the authenticated context.');
        }

        $current = $this->assignments->activeForLine($idOrderDetail);

        if ($current === null) {
            return $this->refuse('nothing_to_supersede',
                'That line has no active assignment to move.');
        }

        $line = $this->line($idOrderDetail);
        $offer = $this->offer($idOffer);

        if ($line === null || $offer === null) {
            return $this->refuse('line_or_offer_missing', 'The line or the offer does not exist.');
        }

        /* Judged as if the line were free, because it is about to be: the
           quantity already held by the assignment being replaced does not
           count against its own replacement. */
        $decision = AssignmentPolicy::mayAssign(
            $offer,
            $idCooperative,
            (int) $offer['id_ts_cooperative'],
            (int) $offer['id_product'],
            (int) $offer['id_product_attribute'],
            (int) $line['product_id'],
            (int) $line['product_attribute_id'],
            (int) $line['product_quantity'],
            0,
            $quantity,
            false
        );

        if (!$decision['allowed']) {
            return $this->refuse($decision['reason'], $this->explain($decision['reason']));
        }

        $idCurrent = (int) $current['id_ts_order_line_assignment'];

        /* Release the line first. The guarded UPDATE only matches an assignment
           that is still active, so if another employee superseded it a moment
           ago this returns no rows and the caller is told, rather than two
           assignments being created for one line. */
        if (!$this->assignments->markSuperseded($idCurrent, $idEmployee)) {
            return $this->refuse('conflict',
                'That assignment was changed by somebody else; reload and try again.');
        }

        return $this->write($line, $offer, $idCooperative, $idOffer, $quantity,
            $idEmployee, $idCurrent);
    }

    /** Withdraw an assignment without replacing it. */
    public function cancel(int $idOrderDetail, int $idEmployee): array
    {
        if ($idEmployee <= 0 || !$this->employeeExists($idEmployee)) {
            return $this->refuse('actor_unknown', 'The employee could not be established.');
        }

        $current = $this->assignments->activeForLine($idOrderDetail);

        if ($current === null) {
            return $this->refuse('nothing_to_cancel', 'That line has no active assignment.');
        }

        if (!$this->assignments->markCancelled(
            (int) $current['id_ts_order_line_assignment'], $idEmployee)) {
            return $this->refuse('conflict', 'That assignment was changed by somebody else.');
        }

        return ['assigned' => false, 'id' => 0, 'reason' => 'cancelled',
            'message' => 'Assignment cancelled.'];
    }

    /**
     * The cooperative that owns an offer, or 0.
     *
     * Exists so the controller need not query. The module's rule is that a
     * controller holds no SQL, and it matters more than usual here: this is
     * the lookup that stops a browser naming one cooperative while citing
     * another's offer, and it belongs beside the rule it protects.
     */
    public function cooperativeForOffer(int $idOffer): int
    {
        if ($idOffer <= 0) {
            return 0;
        }

        /* ADR-118: no explicit LIMIT — PrestaShop appends its own. */
        return (int) $this->db->getValue(
            'SELECT `id_ts_cooperative` FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer`
              WHERE `id_ts_cooperative_product_offer` = ' . (int) $idOffer);
    }

    /**
     * Was a cooperative genuinely involved in this order, and which?
     *
     * The factual question P17-B.1's `SellerInvolvementRepository` could not
     * answer, now answerable from assignments. It remains a fact about
     * INVOLVEMENT and says nothing about responsibility.
     *
     * @return array{involved:bool,id_seller:?int,basis:string}
     */
    public function involvementForOrder(int $idOrder): array
    {
        return $this->assignments->involvementForOrder($idOrder);
    }

    /* ═════════════════════════ internals ═════════════════════════ */

    /**
     * @param array<string,mixed> $line
     * @param array<string,mixed> $offer
     *
     * @return array{assigned:bool,id:int,reason:string,message:string}
     */
    private function write(
        array $line,
        array $offer,
        int $idCooperative,
        int $idOffer,
        int $quantity,
        int $idEmployee,
        ?int $supersedes,
        string $actorType = 'employee'
    ): array {
        try {
            $id = $this->assignments->create([
                'id_order' => (int) $line['id_order'],
                'id_order_detail' => (int) $line['id_order_detail'],
                'id_product' => (int) $line['product_id'],
                'id_product_attribute' => (int) $line['product_attribute_id'],
                'id_ts_cooperative' => $idCooperative,
                'id_ts_cooperative_product_offer' => $idOffer,

                /* The offer's terms AS THEY ARE NOW. They may change tomorrow;
                   what this assignment was made under must not. */
                'purchase_price' => $offer['purchase_price'] ?? null,
                'currency_iso' => $offer['currency_iso'] ?? null,
                'supply_mode' => $offer['default_supply_mode'] ?? null,

                /* P17-D6.1 — WHO was expected to carry this out, taken from
                   the very same offer row. NULL when the offer has never
                   declared one, which is honest: an undeclared expectation
                   is not a TWIZA_STOCK expectation (ADR-264). */
                'fulfilment_execution_mode' => $offer['fulfilment_execution_mode'] ?? null,

                /* P17-D2 — the offer row itself, handed on so the repository
                   can observe capacity and lead time from it.

                   This is the SAME array `AssignmentPolicy::mayAssign()` just
                   judged, a few lines above. There is no second offer query
                   anywhere between the decision and the record, so the values
                   persisted cannot differ from the values the assignment was
                   actually made under — and no re-read can slip in between. */
                'offer_row' => $offer,

                'quantity' => $quantity,
                'actor_id' => $idEmployee,
                'actor_type' => $actorType,
                'supersedes' => $supersedes,
            ]);
        } catch (\InvalidArgumentException $e) {
            return $this->refuse('incoherent', $e->getMessage());
        } catch (\Throwable $e) {
            /* The unique index refused it: another employee holds this line. */
            return $this->refuse('conflict',
                'Another assignment already holds this line; reload and try again.');
        }

        if ($id === 0) {
            return ['assigned' => true, 'id' => 0, 'reason' => 'duplicate',
                'message' => 'That assignment was already recorded.'];
        }

        return ['assigned' => true, 'id' => $id, 'reason' => 'ok',
            'message' => 'Assignment recorded.'];
    }

    /** @return array<string,mixed>|null */
    private function line(int $idOrderDetail): ?array
    {
        $rows = (array) $this->db->executeS(
            'SELECT `id_order_detail`, `id_order`, `product_id`, `product_attribute_id`,
                    `product_quantity`
               FROM `' . _DB_PREFIX_ . 'order_detail`
              WHERE `id_order_detail` = ' . (int) $idOrderDetail);

        return $rows === [] ? null : $rows[0];
    }

    /**
     * The offer, shaped as the canonical eligibility policy expects to judge it.
     *
     * @return array<string,mixed>|null
     */
    private function offer(int $idOffer): ?array
    {
        $rows = (array) $this->db->executeS(
            'SELECT o.`id_ts_cooperative_product_offer`, o.`id_ts_cooperative`,
                    o.`id_product`, o.`id_product_attribute`, o.`purchase_price`,
                    o.`currency_iso`, o.`default_supply_mode`,
                    o.`fulfilment_execution_mode`,

                    /* P17-D2 — observed in THIS read, the same one the policy
                       judges and the same one the row is written from. There is
                       deliberately no second offer query: a value re-read after
                       the decision could differ from the value the decision was
                       made under, and nothing afterwards could tell. */
                    o.`production_capacity_quantity`, o.`production_capacity_period`,
                    o.`preparation_days_min`, o.`preparation_days_max`,

                    o.`active`        AS `offer_active`,
                    o.`status`        AS `offer_status`,
                    o.`eligibility_status` AS `offer_eligibility_status`,
                    c.`active`        AS `cooperative_active`,
                    c.`status`        AS `cooperative_status`,
                    c.`verification_status` AS `cooperative_verification_status`,
                    p.`id_product` IS NOT NULL AS `product_found`,
                    p.`active`        AS `product_active`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
               INNER JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                       ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
               LEFT JOIN `' . _DB_PREFIX_ . 'product` p
                      ON p.`id_product` = o.`id_product`
              WHERE o.`id_ts_cooperative_product_offer` = ' . (int) $idOffer);

        return $rows === [] ? null : $rows[0];
    }

    private function employeeExists(int $idEmployee): bool
    {
        return (bool) $this->db->getValue(
            'SELECT `id_employee` FROM `' . _DB_PREFIX_ . 'employee`
              WHERE `id_employee` = ' . (int) $idEmployee . ' AND `active` = 1');
    }

    private function explain(string $reason): string
    {
        $messages = [
            AssignmentPolicy::REASON_ELIGIBILITY =>
                'That cooperative or offer is not eligible to supply this product.',
            AssignmentPolicy::REASON_OFFER_NOT_OWNED =>
                'That offer belongs to a different cooperative.',
            AssignmentPolicy::REASON_OFFER_WRONG_PRODUCT =>
                'That offer is for a different product than the one ordered.',
            AssignmentPolicy::REASON_QUANTITY_INVALID =>
                'The quantity must be greater than zero.',
            AssignmentPolicy::REASON_QUANTITY_EXCEEDS_LINE =>
                'The quantity is larger than the order line.',
            AssignmentPolicy::REASON_QUANTITY_EXCEEDS_REMAINING =>
                'The quantity is larger than what remains unassigned on this line.',
            AssignmentPolicy::REASON_ALREADY_ASSIGNED =>
                'This line already has an active assignment; reassign it instead.',
        ];

        return $messages[$reason] ?? 'The assignment was refused.';
    }

    /** @return array{assigned:bool,id:int,reason:string,message:string} */
    private function refuse(string $reason, string $message): array
    {
        return ['assigned' => false, 'id' => 0, 'reason' => $reason, 'message' => $message];
    }
}
