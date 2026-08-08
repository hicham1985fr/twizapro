<?php
/**
 * TWIZA Solidarity — resolving who the server thinks this request is.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE CUSTOMER COMES FROM THE PRESTASHOP SESSION AND FROM NOWHERE ELSE. │
 * │  THIS FILE CONTAINS NO `Tools::getValue`, NO `$_GET`, NO `$_POST` AND  │
 * │  NO `$_COOKIE`, AND A TEST ASSERTS THAT.                               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE ONE PUBLIC ENTRY TAKES NO ARGUMENTS
 *
 * `resolve()` has no parameters. That is the whole security design in one
 * signature: there is nothing to pass, therefore nothing to forge. A caller
 * cannot accidentally hand it a request value because it will not accept one.
 *
 * `resolveForCustomer()` exists and is public because the back office needs to
 * ask "what would this customer resolve to" while inspecting a mapping. It is
 * named so that any use of it is conspicuous, and a test asserts no front
 * controller calls it.
 *
 * FAIL CLOSED, AND SAY WHY
 *
 * Every failure path returns a refused `CooperativeContext` carrying a reason
 * — never null, never an exception, never a partially-populated context. A
 * refused context scopes to cooperative 0, which matches no row.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Access;

use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\MembershipResolution;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeUserRepository;

final class CooperativeContextService
{
    /** @var CooperativeUserRepository */
    private $users;

    /** @var SspAuditService|null */
    private $audit;

    /** @var CooperativeContext|null Resolved once per request. */
    private $resolved;

    public function __construct(
        ?CooperativeUserRepository $users = null,
        ?SspAuditService $audit = null
    ) {
        $this->users = $users ?: new CooperativeUserRepository();
        $this->audit = $audit;
    }

    /**
     * The context of the current request.
     *
     * Memoised, because a page that asks three times must get three identical
     * answers — and because a second resolution would write a second audit
     * event for one visit.
     */
    public function resolve(): CooperativeContext
    {
        if ($this->resolved instanceof CooperativeContext) {
            return $this->resolved;
        }

        $idCustomer = $this->authenticatedCustomerId();

        if ($idCustomer < 1) {
            return $this->resolved = CooperativeContext::anonymous();
        }

        $this->resolved = $this->resolveForCustomer($idCustomer);

        return $this->resolved;
    }

    /**
     * What a given customer would resolve to.
     *
     * FOR THE BACK OFFICE AND FOR TESTS. Passing a value here does not
     * authenticate it — the caller is asserting it already did. No front-office
     * path may use this, and topic 583 checks.
     */
    public function resolveForCustomer(int $idCustomer): CooperativeContext
    {
        $context = MembershipResolution::decide(
            $idCustomer, $this->users->membershipsForCustomer($idCustomer));

        $this->audit()->recordResolution($context);

        return $context;
    }

    /**
     * The audit service, created on first use.
     *
     * Lazily, so constructing this class touches no database — the test suite
     * is deliberately dependency-free. But NOT optional: the first version left
     * `$this->audit` null when nobody injected one, which meant the default
     * configuration audited nothing at all. A trail that only exists when
     * somebody remembered to wire it is not a trail.
     */
    private function audit(): SspAuditService
    {
        if ($this->audit === null) {
            $this->audit = new SspAuditService();
        }

        return $this->audit;
    }

    /**
     * The logged-in customer, from PrestaShop's own session.
     *
     * `isLogged()` as well as an id, because a `Customer` object can carry an
     * id from a cookie that no longer corresponds to a live session, and "has
     * an id" is not "is logged in".
     */
    private function authenticatedCustomerId(): int
    {
        if (!class_exists('\Context')) {
            return 0;
        }

        $context = \Context::getContext();

        if ($context === null || !isset($context->customer) || !is_object($context->customer)) {
            return 0;
        }

        $customer = $context->customer;

        if (!method_exists($customer, 'isLogged') || !$customer->isLogged()) {
            return 0;
        }

        return (int) ($customer->id ?? 0);
    }

    /**
     * Reset the memo.
     *
     * FOR TESTS AND FOR A LONG-RUNNING PROCESS THAT CHANGES IDENTITY. Not a
     * security control: it cannot widen a context, only force it to be
     * recomputed from the same session.
     */
    public function reset(): void
    {
        $this->resolved = null;
    }
}
