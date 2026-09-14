<?php
/**
 * TWIZA Solidarity — taking money off a sale, and naming who decided to.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE POLICY REFUSES ON ARITHMETIC. THIS REFUSES ON PEOPLE.             │
 * │                                                                        │
 * │  `CounterDiscountPolicy` cannot ask a database and must not pretend to │
 * │  — it checks that a name was GIVEN. This checks that the name MEANS    │
 * │  something: a live grant at that sales point, asked of                 │
 * │  `SalesPointAccessService` rather than re-derived here.                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THE AUTHORIZER IS A SEPARATE FIELD FROM THE CASHIER
 *
 * At a one-person counter they are the same employee, and the row says so —
 * which is the point. « Authorized by the person who rang it » is a fact worth
 * being able to read, and it is a different fact from « authorized by the
 * manager », even though D-3 means both are currently possible for anybody
 * with a grant. The day authorization is split, every past row already says
 * which of the two it was.
 *
 * WHAT THIS SERVICE DOES NOT DO
 *
 * Change a price. The reduction reaches the order as a PrestaShop cart rule —
 * PrestaShop owns what a customer pays (ADR-020) — and this module records
 * the decision beside it. Nothing here computes a price or a tax.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Pos;

use Twiza\Solidarity\Application\SalesPoint\SalesPointAccessService;
use Twiza\Solidarity\Domain\Pos\CounterDiscountPolicy;
use Twiza\Solidarity\Domain\SalesPoint\SalesPointAuthorization;
use Twiza\Solidarity\Infrastructure\Persistence\CounterDiscountRepository;

final class CounterDiscountService
{
    /** @var CounterDiscountRepository */
    private $repository;

    /** @var SalesPointAccessService */
    private $access;

    public function __construct(
        ?CounterDiscountRepository $repository = null,
        ?SalesPointAccessService $access = null
    ) {
        $this->repository = $repository ?: new CounterDiscountRepository();
        $this->access = $access ?: new SalesPointAccessService();
    }

    /**
     * May this discount be taken off this sale by this person?
     *
     * @return string '' when it may, otherwise why not
     */
    public function refuse(
        int $idSalesPoint,
        string $amount,
        string $due,
        string $reason,
        int $authorizer
    ): string {
        /* The arithmetic first: a figure that is not a discount at all should
           not send anybody looking at permissions. */
        $why = CounterDiscountPolicy::refuse($amount, $due, $reason, $authorizer);

        if ($why !== '') {
            return $why;
        }

        $verdict = $this->access->authorize($authorizer, $idSalesPoint,
            SalesPointAuthorization::OPERATION_DISCOUNT);

        if (empty($verdict['allowed'])) {
            return 'That person may not authorize a discount at this counter.';
        }

        return '';
    }

    /**
     * Who may authorize one here.
     *
     * The screen needs a list to choose from, and a list built from anything
     * other than the live grants would offer names the service will refuse.
     *
     * @return array<int, array<string, mixed>>
     */
    public function authorizersFor(int $idSalesPoint): array
    {
        return $this->repository->authorizersFor($idSalesPoint);
    }

    /**
     * Write the decision down, once the order exists.
     *
     * Keyed on the order, so a retried sale records one discount however many
     * times the caller tries — the same shape `TillSessionService::recordSale()`
     * uses for the same reason.
     *
     * @return array{ok: bool, message: string, id?: int}
     */
    public function record(
        int $idSalesPoint,
        int $idOrder,
        int $idCartRule,
        string $amount,
        string $saleBefore,
        string $reason,
        int $authorizer,
        int $cashier
    ): array {
        if ($idOrder < 1) {
            return ['ok' => false, 'message' => 'A discount with no order to belong to.'];
        }

        $key = 'pos-discount-' . $idOrder;
        $existing = $this->repository->byOperationKey($key);

        if ($existing !== null) {
            return ['ok' => true, 'message' => 'Already recorded.',
                'id' => (int) $existing['id_ts_pos_discount']];
        }

        $id = $this->repository->record($idSalesPoint, $idOrder, $idCartRule,
            CounterDiscountPolicy::normalise($amount),
            CounterDiscountPolicy::normalise($saleBefore),
            trim($reason), $authorizer, $cashier, $key);

        if ($id < 1) {
            return ['ok' => false, 'message' => 'The discount could not be recorded.'];
        }

        return ['ok' => true, 'message' => 'Recorded.', 'id' => $id];
    }

    /**
     * The discounts given at a counter, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function recentFor(int $idSalesPoint, int $limit = 50): array
    {
        return $this->repository->recentFor($idSalesPoint, $limit);
    }
}
