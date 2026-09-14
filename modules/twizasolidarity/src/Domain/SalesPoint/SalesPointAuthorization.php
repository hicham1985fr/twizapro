<?php
/**
 * TWIZA Solidarity — which employee may operate which sales point.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  BEFORE THIS, THE ANSWER WAS "ANY OF THEM".                            │
 * │                                                                        │
 * │  `ReceivingSessionService::start()` asked only `$employeeId > 0`. Every │
 * │  `id_ts_sales_point` column in the database sits on an operational      │
 * │  DOCUMENT — a shipment, a receiving session, a fulfilment — and never   │
 * │  on a permission. Cooperative tenancy has been first-class since SSP-1; │
 * │  sales-point tenancy did not exist at all (P17-D5 §16).                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT THIS IS NOT
 *
 * Not a role, not a profile, not a job title. An employee's PrestaShop profile
 * says what kind of work they do; this says which building they may do it in.
 * Deriving one from the other would mean that renaming a profile silently
 * changes who can receive goods.
 *
 * THE CARDINALITY (owner decision D-A)
 *
 *   many employees  → one sales point     a shift has more than one person
 *   one employee    → many sales points   a supervisor covers two towns
 *
 * So this deliberately does NOT copy `ts_cooperative_user`'s one-live-row-per-
 * customer rule. What it copies is the shape that keeps history: at most one
 * LIVE row per (employee, point) pair, any number of revoked ones beside it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\SalesPoint;

final class SalesPointAuthorization
{
    public const VERSION = 'p17d6-sales-point-authorization-1.0.0';

    /* ── what an authorization lets somebody do ───────────────────────── */

    /** See what is physically at the point. */
    public const OPERATION_VIEW = 'sales_point:view';

    /** Open a receiving session against a shipment bound for the point. */
    public const OPERATION_RECEIVE_START = 'sales_point:receive_start';

    /** Close one, which is the moment stock becomes real. */
    public const OPERATION_RECEIVE_COMPLETE = 'sales_point:receive_complete';

    /**
     * Sell to somebody standing at the counter.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  THE OPERATION THAT WAS MISSING, AND THE ONE THAT MOVES MONEY. │
     * │                                                                │
     * │  Until this existed the counter asked two questions — is there │
     * │  a signed-in employee, and may this POINT sell in store — and  │
     * │  neither of them is « may THIS PERSON sell HERE ». Any         │
     * │  employee who could open the POS tab could ring a sale at any  │
     * │  showroom in the country, and the record would name them as    │
     * │  having done it.                                               │
     * │                                                                │
     * │  Receiving has been authorized per building since P17-D6.      │
     * │  Selling is the act that takes a customer's money and consumes │
     * │  stock, and it was the looser of the two.                      │
     * └────────────────────────────────────────────────────────────────┘
     */
    public const OPERATION_SELL = 'sales_point:sell';

    /**
     * Open a till and close it.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  NAMED SEPARATELY, BUT NOT YET GRANTED SEPARATELY.             │
     * │                                                                │
     * │  A grant is one row per (employee, point) and `permits()`       │
     * │  returns that single boolean: an authorization covers EVERY     │
     * │  operation in this list. So today, anybody who may sell at a    │
     * │  counter may also open and close its drawer.                    │
     * │                                                                │
     * │  The operation exists anyway, for two reasons that do not wait  │
     * │  on per-operation grants. It makes every refusal name the act   │
     * │  it refused rather than saying « not authorized here », and it  │
     * │  is the seam a per-operation grant would use — the column to    │
     * │  add is on `ts_sales_point_user`, not a new concept.            │
     * │                                                                │
     * │  Why it would be worth adding: a shift can have three people    │
     * │  ringing sales and one responsible for the float, and today     │
     * │  all four are answerable for a count only one of them made.     │
     * └────────────────────────────────────────────────────────────────┘
     */
    public const OPERATION_TILL = 'sales_point:till';

    /**
     * Taking money off a sale (POS-CASH-6, owner decision D-5).
     *
     * ┌────────────────────────────────────────────────────────────┐
     * │  SAYING THIS PLAINLY, BECAUSE THE NAME INVITES THE WRONG   │
     * │  CONCLUSION: ADDING THIS OPERATION SEPARATES NOTHING.      │
     * │                                                            │
     * │  `permits()` returns ONE boolean per (employee, point).    │
     * │  A grant covers every operation in this list, so anybody   │
     * │  who may stand at a counter may also authorize a discount  │
     * │  there. That is decision D-3 still open, not an oversight  │
     * │  here, and separating them is a change to the MODEL.       │
     * │                                                            │
     * │  What D-5 actually buys is different and is real: the      │
     * │  authorizer has to be NAMED, has to hold a live grant at   │
     * │  that point, and is written into the ledger beside the     │
     * │  amount and the reason. A cashier at a one-person counter  │
     * │  can authorize their own discount — and the row says so.   │
     * └────────────────────────────────────────────────────────────┘
     */
    public const OPERATION_DISCOUNT = 'sales_point:discount';

    /** @return string[] */
    public static function operations(): array
    {
        return [self::OPERATION_VIEW, self::OPERATION_RECEIVE_START,
            self::OPERATION_RECEIVE_COMPLETE, self::OPERATION_SELL,
            self::OPERATION_TILL, self::OPERATION_DISCOUNT];
    }

    public static function isOperation(?string $operation): bool
    {
        return $operation !== null && in_array($operation, self::operations(), true);
    }

    /* ── administrative supremacy (§7) ────────────────────────────────── */

    /**
     * Does a SuperAdmin still need an explicit grant?
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  YES — OPTION B, DELIBERATELY.                                 │
     * │                                                                │
     * │  A SuperAdmin may GRANT themselves any point in one click, so  │
     * │  option A ("unrestricted by definition") buys convenience and  │
     * │  costs the only thing this table exists to produce: a named    │
     * │  party on every operational act. An unrestricted-by-role       │
     * │  reception would record an employee who was never authorised   │
     * │  for that building, and the audit trail could not tell an      │
     * │  administrator covering a shift from one acting by accident.   │
     * │                                                                │
     * │  Administrative supremacy is preserved where it belongs: over  │
     * │  the GRANT, not over the operation.                            │
     * └────────────────────────────────────────────────────────────────┘
     */
    public static function superAdminBypassesAuthorization(): bool
    {
        return false;
    }

    /**
     * May this actor administer authorizations at all?
     *
     * Granting is an administrative act, so it needs an administrative
     * profile — never a sales-point authorization, which would let an operator
     * widen their own reach.
     */
    public static function mayAdminister(bool $isSuperAdmin, bool $hasCapability): bool
    {
        return $isSuperAdmin || $hasCapability;
    }

    /* ── the predicate itself ─────────────────────────────────────────── */

    /**
     * Is this actor allowed to perform this operation at this point?
     *
     * Every argument is a FACT ALREADY ESTABLISHED SERVER-SIDE. Nothing here
     * accepts an id off the request and looks it up itself, because a
     * predicate that does its own lookups is a predicate whose caller can be
     * fooled into passing the wrong thing (§8).
     *
     * @param int         $employeeId    from the authenticated employee context
     * @param int         $salesPointId  the point the operation targets
     * @param string|null $operation     one of self::operations()
     * @param bool        $authorized    a LIVE row exists for exactly this pair
     * @param bool        $pointActive   the point itself is active and usable
     */
    public static function permits(
        int $employeeId,
        int $salesPointId,
        ?string $operation,
        bool $authorized,
        bool $pointActive
    ): bool {
        if ($employeeId <= 0 || $salesPointId <= 0) {
            return false;
        }

        if (!self::isOperation($operation)) {
            return false;
        }

        /* A point that is closed or suspended cannot be operated even by
           somebody holding a perfectly valid authorization for it. */
        if (!$pointActive) {
            return false;
        }

        return $authorized;
    }

    /**
     * Is a grant still live?
     *
     * Two fields answer two questions, exactly as `ts_cooperative_user` does:
     * `active` is "may this resolve today", `revoked_at` is "when did it stop,
     * and did it ever". A revocation that only flipped a flag would leave no
     * evidence of WHEN access was withdrawn, which is the first thing an
     * investigation asks.
     */
    public static function isLive(int $active, ?string $revokedAt): bool
    {
        /* ONLY a real NULL means "never revoked".
           The first draft also accepted an empty string, on the reasoning that
           `''` is not a date so it cannot be a revocation — which quietly made
           a malformed row grant access. For an authorization predicate the
           ambiguous case must deny: a blank `revoked_at` is a row nobody can
           vouch for, and the cost of refusing one is a support call, while the
           cost of accepting it is a stranger in a warehouse. */
        return $active === 1 && $revokedAt === null;
    }

    /* ── grant and revoke ─────────────────────────────────────────────── */

    /**
     * Is this a grant the system will accept?
     *
     * @return string[] the reasons it will not, empty when it will
     */
    public static function validateGrant(
        int $employeeId,
        int $salesPointId,
        int $grantedByEmployee
    ): array {
        $errors = [];

        if ($employeeId <= 0) {
            $errors[] = 'An authorization must name the employee it is granted to.';
        }

        if ($salesPointId <= 0) {
            $errors[] = 'An authorization must name the sales point it covers.';
        }

        /* ADR-210's rule, carried across: access is always given BY somebody.
           An unattributed grant is the one kind nobody can ever question. */
        if ($grantedByEmployee <= 0) {
            $errors[] = 'An authorization must name the employee who granted it.';
        }

        return $errors;
    }

    /**
     * @return string[] the reasons a revocation will not be accepted
     */
    public static function validateRevoke(int $revokedByEmployee): array
    {
        return $revokedByEmployee <= 0
            ? ['A revocation must name the employee who performed it.']
            : [];
    }

    /**
     * Does a revocation take effect on work already in progress?
     *
     * Immediately, for every new write (§42). The alternative — letting an
     * open page finish its session — sounds humane and means a revoked
     * operator can still put stock into a building for as long as they leave
     * the tab open.
     */
    public static function revocationIsImmediate(): bool
    {
        return true;
    }

    /**
     * Does an authorization ever grant anything beyond its own sales point?
     *
     * No. It says nothing about cooperatives, offers, prices, customers or
     * other points — and this method exists so that a mutation widening it has
     * an assertion to kill.
     */
    public static function grantsAnythingBeyondItsPoint(): bool
    {
        return false;
    }
}
