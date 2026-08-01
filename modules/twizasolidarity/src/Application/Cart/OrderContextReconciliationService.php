<?php
/**
 * TWIZA Solidarity — finding orders and contexts that lost each other.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  READ-ONLY. IT REPORTS; IT DOES NOT REPAIR.                            │
 * │                                                                         │
 * │  Every method here is a SELECT. Nothing allocates stock, writes a       │
 * │  `sale_out`, changes a product quantity, deletes an order or merges     │
 * │  duplicates — and nothing ever will from this class.                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * AND IT DOES NOT GUESS.
 *
 * The tempting feature is obvious: an order arrived without a token, there is
 * one unconsumed context for the same product from the same minute, so bind
 * them. It would work most of the time. The times it did not, it would bind a
 * customer's order to a stranger's quote — and having done so silently, the
 * error would be found weeks later by someone reading a report, if at all.
 *
 * So `candidatesFor()` returns EVERY plausible context and states plainly
 * whether the answer is unambiguous. One candidate that matches exactly is a
 * recommendation a human can act on. Two candidates are reported as two. A
 * near-match on product and time is not evidence, and this class never treats
 * it as such (ADR-110).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Cart;

use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Cart\AttachmentFailure;
use Twiza\Solidarity\Domain\Cart\CartContextStatus;
use Twiza\Solidarity\Infrastructure\Persistence\CartContextRepository;
use Twiza\Solidarity\Infrastructure\Persistence\OrderContextRepository;

final class OrderContextReconciliationService
{
    /** @var CartContextRepository */
    private $contexts;

    /** @var OrderContextRepository */
    private $orders;

    /** @var Clock */
    private $clock;

    /** @var \Db */
    private $db;

    public function __construct(
        ?CartContextRepository $contexts = null,
        ?OrderContextRepository $orders = null,
        ?Clock $clock = null,
        ?\Db $db = null
    ) {
        $this->contexts = $contexts ?: new CartContextRepository();
        $this->orders = $orders ?: new OrderContextRepository();
        $this->clock = $clock ?: new Clock();
        $this->db = $db ?: \Db::getInstance(_PS_USE_SQL_SLAVE_);
    }

    /**
     * Everything that looks wrong, in one pass.
     *
     * @return array<string, mixed>
     */
    public function report(): array
    {
        return [
            'generated_at' => $this->clock->now(),
            'consumed_without_binding' => $this->consumedWithoutBinding(),
            'bound_without_consumption' => $this->boundWithoutConsumption(),
            'stale_submitted' => $this->staleSubmitted(),
            'orphan_plans' => $this->orphanPlans(),
            'contexts_without_plan' => $this->contextsWithoutPlan(),
            'failure_counts' => $this->orders->failureCounts(),
            /* Said in the payload so no caller can mistake this for a repair
               tool that simply has not run yet. */
            'is_read_only' => true,
            'repairs_performed' => 0,
        ];
    }

    /**
     * Contexts marked consumed with no order bound to them.
     *
     * The dangerous half of a torn attachment: the context believes it was
     * spent, so it will refuse any future order, but no order claims it. In
     * practice this means PHP died between the two writes — which the
     * transaction should prevent, so a non-zero count here is a real finding.
     *
     * @return array<int, array<string, mixed>>
     */
    public function consumedWithoutBinding(int $limit = 50): array
    {
        $rows = $this->db->executeS(
            'SELECT c.`id_ts_cart_context`, c.`consumed_at`, c.`id_cart`, c.`sales_channel`
             FROM `' . _DB_PREFIX_ . CartContextRepository::TABLE_CONTEXT . '` c
             LEFT JOIN `' . _DB_PREFIX_ . OrderContextRepository::TABLE_ORDER_CONTEXT . '` oc
                 ON oc.`id_ts_cart_context` = c.`id_ts_cart_context`
             WHERE c.`consumed_at` IS NOT NULL
               AND oc.`id_ts_order_context` IS NULL
             ORDER BY c.`id_ts_cart_context` DESC
             LIMIT ' . max(1, (int) $limit)
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Bindings whose context was never marked consumed.
     *
     * The other half of the same tear, and the more dangerous one: the
     * context still looks live, so a second order could try to take it.
     *
     * @return array<int, array<string, mixed>>
     */
    public function boundWithoutConsumption(int $limit = 50): array
    {
        $rows = $this->db->executeS(
            'SELECT oc.`id_ts_order_context`, oc.`id_order`, oc.`id_ts_cart_context`, c.`context_status`
             FROM `' . _DB_PREFIX_ . OrderContextRepository::TABLE_ORDER_CONTEXT . '` oc
             INNER JOIN `' . _DB_PREFIX_ . CartContextRepository::TABLE_CONTEXT . '` c
                 ON c.`id_ts_cart_context` = oc.`id_ts_cart_context`
             WHERE c.`consumed_at` IS NULL
             ORDER BY oc.`id_ts_order_context` DESC
             LIMIT ' . max(1, (int) $limit)
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Contexts submitted long ago that never became anything.
     *
     * Usually a customer who changed their mind. Occasionally an order that
     * was created while the attachment failed — which is why the count is
     * worth watching even though most of it is noise.
     *
     * @return array<int, array<string, mixed>>
     */
    public function staleSubmitted(int $minutes = 60, int $limit = 50): array
    {
        $cutoff = date('Y-m-d H:i:s', strtotime($this->clock->now()) - ($minutes * 60));

        $rows = $this->db->executeS(
            'SELECT `id_ts_cart_context`, `context_status`, `sales_channel`, `updated_at`
             FROM `' . _DB_PREFIX_ . CartContextRepository::TABLE_CONTEXT . '`
             WHERE `context_status` = \'' . pSQL(CartContextStatus::SUBMITTED) . '\'
               AND `consumed_at` IS NULL
               AND `updated_at` < \'' . pSQL($cutoff) . '\'
             ORDER BY `id_ts_cart_context` DESC
             LIMIT ' . max(1, (int) $limit)
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Plans whose context no longer exists.
     *
     * @return array<int, array<string, mixed>>
     */
    public function orphanPlans(int $limit = 50): array
    {
        $rows = $this->db->executeS(
            'SELECT p.`id_ts_cart_item_plan`, p.`id_ts_cart_context`, p.`id_product`
             FROM `' . _DB_PREFIX_ . CartContextRepository::TABLE_PLAN . '` p
             LEFT JOIN `' . _DB_PREFIX_ . CartContextRepository::TABLE_CONTEXT . '` c
                 ON c.`id_ts_cart_context` = p.`id_ts_cart_context`
             WHERE c.`id_ts_cart_context` IS NULL
             ORDER BY p.`id_ts_cart_item_plan` DESC
             LIMIT ' . max(1, (int) $limit)
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Contexts with no plan at all.
     *
     * @return array<int, array<string, mixed>>
     */
    public function contextsWithoutPlan(int $limit = 50): array
    {
        $rows = $this->db->executeS(
            'SELECT c.`id_ts_cart_context`, c.`context_status`, c.`created_at`
             FROM `' . _DB_PREFIX_ . CartContextRepository::TABLE_CONTEXT . '` c
             LEFT JOIN `' . _DB_PREFIX_ . CartContextRepository::TABLE_PLAN . '` p
                 ON p.`id_ts_cart_context` = c.`id_ts_cart_context`
             WHERE p.`id_ts_cart_item_plan` IS NULL
             ORDER BY c.`id_ts_cart_context` DESC
             LIMIT ' . max(1, (int) $limit)
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Which contexts could plausibly belong to this unattached order.
     *
     * A RECOMMENDATION, and only when it is unambiguous. The caller gets:
     *
     *   · `candidates`   — every context whose plan matches the order line
     *                      EXACTLY, on product, combination and quantity;
     *   · `unambiguous`  — true only when there is precisely one;
     *   · `recommended`  — that one, or null.
     *
     * Note what is NOT a candidate: anything matching on product and time but
     * not on quantity, anything already consumed, anything expired. A
     * near-match is not evidence, and a reconciliation tool that accepted one
     * would eventually bind the wrong customer's order (ADR-110).
     *
     * @return array<string, mixed>
     */
    public function candidatesFor(int $idOrder): array
    {
        $existing = $this->orders->findByOrder($idOrder);

        if ($existing !== null) {
            return [
                'id_order' => $idOrder,
                'already_attached' => true,
                'candidates' => [],
                'unambiguous' => false,
                'recommended' => null,
                'reason' => 'This order is already bound to context ' . (int) $existing['id_ts_cart_context'] . '.',
            ];
        }

        $lines = $this->orders->orderLines($idOrder);

        if (count($lines) !== 1) {
            /* The one-line limitation is a quickorder fact, and reconciling a
               multi-line order would require deciding which line the plan
               belongs to — a decision, not a lookup. */
            return [
                'id_order' => $idOrder,
                'already_attached' => false,
                'candidates' => [],
                'unambiguous' => false,
                'recommended' => null,
                'reason' => 'Reconciliation covers single-line orders only; this one has '
                    . count($lines) . '.',
            ];
        }

        $line = $lines[0];

        $candidates = $this->contexts->presentableCandidates(
            (int) $line['product_id'],
            (int) $line['product_attribute_id'],
            (int) $line['product_quantity'],
            $this->clock->now()
        );

        $unambiguous = count($candidates) === 1;

        return [
            'id_order' => $idOrder,
            'already_attached' => false,
            'candidates' => $candidates,
            'unambiguous' => $unambiguous,
            'recommended' => $unambiguous ? $candidates[0] : null,
            'reason' => $unambiguous
                ? 'Exactly one live context matches this order line exactly.'
                : (count($candidates) === 0
                    ? 'No live context matches this order line.'
                    : count($candidates) . ' contexts match equally well; refusing to choose.'),
            /* Even when unambiguous. A recommendation is for a person to act
               on, and acting is a separate, permissioned, logged operation
               that this phase does not implement (ADR-110). */
            'auto_repair_available' => false,
            'failure_code_if_unresolved' => AttachmentFailure::AMBIGUOUS_CANDIDATE,
        ];
    }
}
