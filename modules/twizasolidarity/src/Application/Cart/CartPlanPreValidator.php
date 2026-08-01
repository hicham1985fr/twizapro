<?php
/**
 * TWIZA Solidarity — is this plan still usable, before an order exists?
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  READ-ONLY, AND IT CONSUMES NOTHING.                                    │
 * │                                                                         │
 * │  It answers a question and changes no state: no status transition, no   │
 * │  `consumed_at`, no binding. Consumption belongs to attachment, which    │
 * │  happens under a lock once the order actually exists (ADR-105).         │
 * │                                                                         │
 * │  Marking a context consumed here would be worse than useless: the order │
 * │  might still fail to be created, and the customer would be left holding │
 * │  a spent token and no order.                                            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * AND IT RESERVES NOTHING. A pre-check that held stock would be a reservation
 * wearing a different name, and reservation is P9 (ADR-102).
 *
 * What it buys: on a contract-required entry point, a submission whose token
 * is missing, expired, unknown or already spent is refused BEFORE
 * `validateOrder()` — so it never becomes an order nobody can attach. That is
 * the one thing `actionValidateOrder` structurally cannot do (ADR-115).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Cart;

use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Cart\AttachmentFailure;
use Twiza\Solidarity\Domain\Cart\CartContextStatus;
use Twiza\Solidarity\Domain\Cart\PlanPayload;
use Twiza\Solidarity\Domain\Cart\PlanToken;
use Twiza\Solidarity\Infrastructure\Persistence\CartContextRepository;

final class CartPlanPreValidator
{
    /** @var CartContextRepository */
    private $contexts;

    /** @var Clock */
    private $clock;

    public function __construct(?CartContextRepository $contexts = null, ?Clock $clock = null)
    {
        $this->contexts = $contexts ?: new CartContextRepository();
        $this->clock = $clock ?: new Clock();
    }

    /**
     * Can this token still become an order?
     *
     * The checks mirror attachment's, minus everything that needs an order to
     * compare against — product, combination, quantity and cart are simply
     * not knowable yet. Duplicating the ones that ARE knowable is deliberate:
     * catching an expired token here saves an unattachable order, and
     * catching it later saves nothing.
     *
     * @return array{ok:bool, reason:string, id_ts_cart_context:int}
     */
    public function check(?string $token): array
    {
        if ($token === null || trim($token) === '') {
            return self::verdict(false, AttachmentFailure::CONTRACT_TOKEN_REQUIRED);
        }

        $token = trim($token);

        if (!PlanToken::isWellFormed($token)) {
            return self::verdict(false, AttachmentFailure::TOKEN_MALFORMED);
        }

        /* A plain read, NOT `FOR UPDATE`. Locking here would hold a row for
           the whole of order creation — through customer creation, address
           creation, cart building and `validateOrder()` — and every one of
           those can be slow. Attachment takes the lock, briefly, when it
           matters. */
        $context = $this->contexts->findByTokenHash(PlanToken::hash($token));

        if ($context === null) {
            return self::verdict(false, AttachmentFailure::TOKEN_UNKNOWN);
        }

        $idContext = (int) $context['id_ts_cart_context'];

        if ($context['consumed_at'] !== null
            || (string) $context['context_status'] === CartContextStatus::CONSUMED) {
            /* THE ONE THAT MATTERS MOST. A double submission's second request
               is stopped here, so it never becomes a second order that nobody
               can attach — the limitation P8 could only document (ADR-111). */
            return self::verdict(false, AttachmentFailure::TOKEN_ALREADY_CONSUMED, $idContext);
        }

        if (PlanToken::hasExpired((string) $context['expires_at'], $this->clock->now())) {
            return self::verdict(false, AttachmentFailure::TOKEN_EXPIRED, $idContext);
        }

        if (!CartContextStatus::isPresentable((string) $context['context_status'])) {
            return self::verdict(false, AttachmentFailure::CONTEXT_NOT_PRESENTABLE, $idContext);
        }

        $plans = $this->contexts->plansFor($idContext);

        if ($plans === []) {
            return self::verdict(false, AttachmentFailure::PLAN_MISSING, $idContext);
        }

        /* The plan must still hash to what was recorded. Rebuilt from our own
           rows by the same builder that made it, so a hash that verified when
           issued cannot fail here for a reason that is really a second
           implementation (ADR-103). */
        $payload = CartPlanService::buildPayload($idContext, $context, $plans[0]);

        if (!PlanPayload::matches($payload, (string) $plans[0]['plan_payload_hash'])) {
            return self::verdict(false, AttachmentFailure::PAYLOAD_HASH_MISMATCH, $idContext);
        }

        return self::verdict(true, AttachmentFailure::NONE, $idContext);
    }

    /** @return array{ok:bool, reason:string, id_ts_cart_context:int} */
    private static function verdict(bool $ok, string $reason, int $idContext = 0): array
    {
        return ['ok' => $ok, 'reason' => $reason, 'id_ts_cart_context' => $idContext];
    }
}
