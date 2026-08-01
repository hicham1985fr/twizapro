<?php
/**
 * TWIZA Solidarity — binding a real order to the quote it came from.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  BY THE TIME THIS RUNS, THE CUSTOMER'S ORDER EXISTS.                    │
 * │                                                                         │
 * │  Nothing in this class may abort it, roll it back, or throw its way     │
 * │  out to `validateOrder()`. Every single failure path below ends in the  │
 * │  same place: the order stands, TWIZA records that it could not attach,  │
 * │  and a diagnostic says so. An unattached order is a nuisance; an order  │
 * │  destroyed by our bookkeeping would be a disaster (ADR-106).            │
 * │                                                                         │
 * │  AND IT MOVES NO STOCK. Not a movement, not a batch, not a              │
 * │  `stock_available` row. Attachment records WHICH QUOTE an order came    │
 * │  from — deciding which units serve it is P9's job (ADR-102).            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Cart;

use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Cart\AttachmentFailure;
use Twiza\Solidarity\Domain\Cart\AttachmentStatus;
use Twiza\Solidarity\Domain\Cart\CartContextStatus;
use Twiza\Solidarity\Domain\Cart\PlanPayload;
use Twiza\Solidarity\Domain\Cart\PlanToken;
use Twiza\Solidarity\Domain\Cart\TokenTransport;
use Twiza\Solidarity\Infrastructure\Persistence\CartContextRepository;
use Twiza\Solidarity\Infrastructure\Persistence\OrderContextRepository;

final class OrderAttachmentService
{
    /** @var CartContextRepository */
    private $contexts;

    /** @var OrderContextRepository */
    private $orders;

    /** @var Clock */
    private $clock;

    /** @var \Db */
    private $db;

    /** @var string how the token reached us, for this attempt */
    private $transport = TokenTransport::POST;

    /** @var bool did the submission come from a contract-required entry point */
    private $contractRequired = false;

    public function __construct(
        ?CartContextRepository $contexts = null,
        ?OrderContextRepository $orders = null,
        ?Clock $clock = null,
        ?\Db $db = null
    ) {
        $this->contexts = $contexts ?: new CartContextRepository();
        $this->orders = $orders ?: new OrderContextRepository();
        $this->clock = $clock ?: new Clock();
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * Attach an order to the plan whose token was presented.
     *
     * @param string|null $token    the plaintext, straight from the request
     * @param int         $idOrder  a PrestaShop order that already exists
     * @param int         $idCart   the cart it was made from
     * @param string|null $channel  the channel the submission claims to be
     *
     * @return array<string, mixed> always an outcome, never an exception
     */
    public function attach(
        ?string $token,
        int $idOrder,
        int $idCart,
        ?string $channel = null,
        string $transport = TokenTransport::POST,
        bool $contractRequired = false,
        bool $cookiePostMismatch = false
    ): array {
        $this->transport = TokenTransport::isValid($transport) ? $transport : TokenTransport::POST;
        $this->contractRequired = $contractRequired;

        try {
            /* Recorded BEFORE anything can refuse, and separately from the
               attachment outcome: a lingering cookie is evidence about the
               retirement of the deprecated transport, not a reason to reject
               a submission that carried the right token (ADR-113). */
            if ($cookiePostMismatch) {
                $this->record($idOrder, $idCart, null, null,
                    AttachmentFailure::COOKIE_POST_MISMATCH, $channel,
                    'A cookie token was present and named a different context; the POST token was used.');
            }

            return $this->attemptAttachment($token, $idOrder, $idCart, $channel);
        } catch (\Throwable $e) {
            /* The last line of defence. Whatever went wrong — a dropped
               connection, a deadlock, a coding error of mine — it stops
               here, and the order is left exactly as PrestaShop made it. */
            $this->record($idOrder, $idCart, null, null, AttachmentFailure::UNEXPECTED_ERROR, $channel,
                get_class($e) . ': ' . substr($e->getMessage(), 0, 180));

            return self::outcome(false, AttachmentFailure::UNEXPECTED_ERROR,
                'Attachment failed; the order is unaffected.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function attemptAttachment(?string $token, int $idOrder, int $idCart, ?string $channel): array
    {
        $now = $this->clock->now();

        if ($idOrder <= 0) {
            /* No order means nothing to attach TO. Not recorded as a failure
               because there is no order to record it against. */
            return self::outcome(false, AttachmentFailure::UNEXPECTED_ERROR, 'No order was supplied.');
        }

        /* ── Was this order already dealt with? ─────────────────────────── */

        $existing = $this->orders->findByOrder($idOrder);

        /* ── Is there a token at all? ───────────────────────────────────── */

        if ($token === null || trim($token) === '') {
            if ($existing !== null) {
                /* Already attached, and this call brought nothing new. That
                   is a no-op, not a failure. */
                return self::outcome(true, AttachmentFailure::NONE, 'Already attached.',
                    (int) $existing['id_ts_order_context'], (int) $existing['id_ts_cart_context']);
            }

            /* A missing token means two very different things depending on
               where the submission came from, and collapsing them would
               destroy the only signal that matters here.

               On a LEGACY product page it is the ordinary case — almost
               every order on this shop is placed by someone who never saw a
               TWIZA quote — so it stays benign (ADR-106).

               On a page that declared `ts_contract_required` it is a real
               fault: TWIZA rendered that page, issued a token, and the token
               did not arrive (ADR-114). */
            $code = $this->contractRequired
                ? AttachmentFailure::CONTRACT_TOKEN_REQUIRED
                : AttachmentFailure::TOKEN_MISSING;

            $this->record($idOrder, $idCart, null, null, $code, $channel,
                $this->contractRequired
                    ? 'The entry point required a plan and none was presented.'
                    : 'No plan token was presented with this order.');

            return self::outcome(false, $code, 'No plan token was presented.');
        }

        $token = trim($token);

        if (!PlanToken::isWellFormed($token)) {
            /* Malformed and unknown are DIFFERENT findings: one suggests a
               broken client, the other an expired or forged token. Collapsing
               them would make the failure matrix useless. */
            $this->record($idOrder, $idCart, null, null, AttachmentFailure::TOKEN_MALFORMED, $channel,
                'A value was presented that is not shaped like a plan token.');

            return self::outcome(false, AttachmentFailure::TOKEN_MALFORMED, 'The plan token was malformed.');
        }

        $tokenHash = PlanToken::hash($token);
        $fingerprint = PlanToken::fingerprint($tokenHash);

        /* ── Everything below happens under one transaction and one lock ── */

        $this->db->execute('START TRANSACTION');

        try {
            $context = $this->contexts->findByTokenHashForUpdate($tokenHash);

            if ($context === null) {
                $this->db->execute('ROLLBACK');
                $this->record($idOrder, $idCart, null, $fingerprint, AttachmentFailure::TOKEN_UNKNOWN, $channel,
                    'No context matches that token.');

                return self::outcome(false, AttachmentFailure::TOKEN_UNKNOWN, 'That plan token is not known.');
            }

            $idContext = (int) $context['id_ts_cart_context'];

            /* ── Idempotency: the same order, the same context, again ───── */

            if ($existing !== null) {
                $this->db->execute('ROLLBACK');

                if ((int) $existing['id_ts_cart_context'] === $idContext) {
                    /* A replay of a call that already succeeded. Idempotent
                       by definition — the same request twice must leave the
                       same single binding, not a second one (ADR-105). */
                    return self::outcome(true, AttachmentFailure::NONE, 'Already attached.',
                        (int) $existing['id_ts_order_context'], $idContext);
                }

                $this->record($idOrder, $idCart, $idContext, $fingerprint,
                    AttachmentFailure::ORDER_ALREADY_ATTACHED, $channel,
                    'This order is already bound to context ' . (int) $existing['id_ts_cart_context'] . '.');

                return self::outcome(false, AttachmentFailure::ORDER_ALREADY_ATTACHED,
                    'That order already belongs to a different context.');
            }

            /* ── Has this context already been spent? ────────────────────── */

            if ($context['consumed_at'] !== null || (string) $context['context_status'] === CartContextStatus::CONSUMED) {
                $this->db->execute('ROLLBACK');

                /* A double submission: the first order took the context, and
                   this is the second one. The order is real and the customer
                   will be charged for it — so it is recorded pointedly, not
                   quietly (P8.13). */
                $code = AttachmentFailure::DUPLICATE_ORDER_UNATTACHED;
                $this->record($idOrder, $idCart, $idContext, $fingerprint, $code, $channel,
                    'Context already consumed by order ' . (int) ($this->consumedBy($idContext)) . '.');

                return self::outcome(false, $code, 'That plan was already used by another order.');
            }

            /* ── Is it still presentable? ────────────────────────────────── */

            if (PlanToken::hasExpired((string) $context['expires_at'], $now)) {
                $this->db->execute('ROLLBACK');
                $this->record($idOrder, $idCart, $idContext, $fingerprint, AttachmentFailure::TOKEN_EXPIRED, $channel,
                    'The quote expired at ' . (string) $context['expires_at'] . '.');

                return self::outcome(false, AttachmentFailure::TOKEN_EXPIRED, 'That quote had expired.');
            }

            if (!CartContextStatus::isPresentable((string) $context['context_status'])) {
                $this->db->execute('ROLLBACK');
                $this->record($idOrder, $idCart, $idContext, $fingerprint,
                    AttachmentFailure::CONTEXT_NOT_PRESENTABLE, $channel,
                    'The context is ' . (string) $context['context_status'] . '.');

                return self::outcome(false, AttachmentFailure::CONTEXT_NOT_PRESENTABLE,
                    'That context is not in a state that can receive an order.');
            }

            /* ── Does the plan describe THIS order? ──────────────────────── */

            $plans = $this->contexts->plansFor($idContext);

            if ($plans === []) {
                $this->db->execute('ROLLBACK');
                $this->record($idOrder, $idCart, $idContext, $fingerprint, AttachmentFailure::PLAN_MISSING, $channel,
                    'The context has no item plan.');

                return self::outcome(false, AttachmentFailure::PLAN_MISSING, 'That context has no plan.');
            }

            $verdict = $this->verify($context, $plans, $idOrder, $idCart, $channel);

            if ($verdict !== AttachmentFailure::NONE) {
                $this->db->execute('ROLLBACK');
                $this->record($idOrder, $idCart, $idContext, $fingerprint, $verdict, $channel,
                    AttachmentFailure::labels()[$verdict] ?? '');

                return self::outcome(false, $verdict, AttachmentFailure::labels()[$verdict] ?? 'Refused.');
            }

            /* ── Bind it ─────────────────────────────────────────────────── */

            $plan = $plans[0];

            $idOrderContext = $this->orders->attach([
                'id_order' => $idOrder,
                'id_cart' => $idCart,
                'id_ts_cart_context' => $idContext,
                'plan_payload_hash' => (string) $plan['plan_payload_hash'],
                'sales_channel' => (string) $context['sales_channel'],
                'fulfillment_mode' => (string) $context['fulfillment_mode'],
                'fulfillment_policy' => (string) $context['fulfillment_policy'],
                'availability_policy_version' => (string) $context['availability_policy_version'],
                'availability_calculated_at' => (string) $context['availability_calculated_at'],
                /* Typed, indexed evidence — so "is anything still using the
                   cookie?" is a query rather than a guess (ADR-113). */
                'token_transport' => $this->transport,
                'attachment_status' => AttachmentStatus::ATTACHED,
                'attached_at' => $now,
                'created_at' => $now,
            ]);

            if ($idOrderContext <= 0) {
                /* The database refused it — a unique key fired between our
                   read and our write. Refusing is CORRECT; the alternative
                   would be two bindings for one context. */
                $this->db->execute('ROLLBACK');
                $this->record($idOrder, $idCart, $idContext, $fingerprint,
                    AttachmentFailure::PERSISTENCE_FAILED, $channel,
                    'The binding was refused by the database.');

                return self::outcome(false, AttachmentFailure::PERSISTENCE_FAILED,
                    'The attachment could not be saved.');
            }

            $this->contexts->markConsumed($idContext, $now);

            if ((int) ($context['id_cart'] ?? 0) <= 0 && $idCart > 0) {
                $this->contexts->attachToCart($idContext, $idCart, $now);
            }

            $this->db->execute('COMMIT');

            return self::outcome(true, AttachmentFailure::NONE, 'Attached.',
                $idOrderContext, $idContext, $this->transport);
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            throw $e;
        }
    }

    /**
     * Does the plan match the order that was actually created?
     *
     * EXACT match, on every axis. No tolerance on quantity, no "close
     * enough" on the combination. A plan that does not describe the order is
     * not this order's plan, whatever the token said — and something
     * rewriting the cart between quote and order is exactly what this is
     * here to notice (ADR-107).
     *
     * @param array<string, mixed>              $context
     * @param array<int, array<string, mixed>>  $plans
     *
     * @return string an AttachmentFailure; NONE means it matches
     */
    private function verify(array $context, array $plans, int $idOrder, int $idCart, ?string $channel): string
    {
        /* The stored plan must still hash to what was recorded. The payload
           is rebuilt from OUR rows by the SAME function that built it at
           quote time — nothing here is taken from the client (ADR-103). */
        $plan = $plans[0];
        $payload = CartPlanService::buildPayload((int) $context['id_ts_cart_context'], $context, $plan);

        if (!PlanPayload::matches($payload, (string) $plan['plan_payload_hash'])) {
            return AttachmentFailure::PAYLOAD_HASH_MISMATCH;
        }

        /* The cart, if the context was already tied to one. */
        $contextCart = (int) ($context['id_cart'] ?? 0);

        if ($contextCart > 0 && $idCart > 0 && $contextCart !== $idCart) {
            return AttachmentFailure::CART_MISMATCH;
        }

        if ($channel !== null && $channel !== '' && (string) $context['sales_channel'] !== $channel) {
            return AttachmentFailure::CHANNEL_MISMATCH;
        }

        $lines = $this->orders->orderLines($idOrder);

        /* One plan, one line — the quick-order limitation, enforced rather
           than assumed. If an order ever arrives with two lines while the
           context holds one plan, that is a mismatch and not something to
           paper over by matching the first line we recognise (P8.3). */
        if (count($lines) !== count($plans)) {
            return AttachmentFailure::ORDER_LINE_COUNT_MISMATCH;
        }

        $line = $lines[0];

        if ((int) $line['product_id'] !== (int) $plan['id_product']) {
            return AttachmentFailure::PRODUCT_MISMATCH;
        }

        if ((int) $line['product_attribute_id'] !== (int) $plan['id_product_attribute']) {
            return AttachmentFailure::COMBINATION_MISMATCH;
        }

        if ((int) $line['product_quantity'] !== (int) $plan['requested_quantity']) {
            return AttachmentFailure::QUANTITY_MISMATCH;
        }

        return AttachmentFailure::NONE;
    }

    /** Which order took this context, if any. For the failure detail only. */
    private function consumedBy(int $idContext): int
    {
        $existing = $this->orders->findByContext($idContext);

        return $existing === null ? 0 : (int) $existing['id_order'];
    }

    /**
     * Write the failure down.
     *
     * Never throws, and its return value is deliberately ignored by every
     * caller: a diagnostics table that cannot be written is a smaller problem
     * than an exception escaping into `validateOrder()`.
     */
    private function record(
        int $idOrder,
        int $idCart,
        ?int $idContext,
        ?string $fingerprint,
        string $code,
        ?string $channel,
        string $detail
    ): void {
        $this->orders->recordFailure([
            'id_order' => $idOrder > 0 ? $idOrder : null,
            'id_cart' => $idCart > 0 ? $idCart : null,
            'id_ts_cart_context' => $idContext,
            /* The FINGERPRINT — twelve characters of the hash. Never the
               token, never the whole hash (ADR-109). */
            'token_fingerprint' => $fingerprint,
            'failure_code' => $code,
            'token_transport' => $this->transport,
            'sales_channel' => $channel,
            'detail' => substr($detail, 0, 255),
            'created_at' => $this->clock->now(),
        ]);
    }

    /** @return array<string, mixed> */
    private static function outcome(
        bool $attached,
        string $code,
        string $message,
        int $idOrderContext = 0,
        int $idContext = 0,
        string $transport = TokenTransport::NONE
    ): array {
        return [
            'attached' => $attached,
            'failure_code' => $code,
            'message' => $message,
            'id_ts_order_context' => $idOrderContext,
            'id_ts_cart_context' => $idContext,
            'token_transport' => $transport,
            /* Said explicitly, on every single outcome, so that no caller can
               ever read a successful attachment as a stock operation. */
            'stock_moved' => false,
            'reserved' => false,
        ];
    }
}
