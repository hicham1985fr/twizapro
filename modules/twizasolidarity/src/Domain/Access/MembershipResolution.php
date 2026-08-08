<?php
/**
 * TWIZA Solidarity — turning membership rows into a context, or into a refusal.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  PURE. TAKES ROWS, RETURNS A CONTEXT. NO DATABASE AND NO SESSION, SO   │
 * │  EVERY BRANCH IS REACHABLE FROM A TEST WITHOUT A STORE.                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE AMBIGUOUS CASE, AND WHY IT REFUSES
 *
 * If a customer holds two active memberships, this returns
 * `DENIED_AMBIGUOUS`. It does not pick the first, the newest, or the one with
 * the higher role.
 *
 * SSP-0 fixed the *shape* of cooperative identity — customer, relation,
 * cooperative — and did not fix its *cardinality*. Choosing here would be
 * answering a governance question with an implementation detail, and the
 * answer would be invisible: nobody reads a resolver to discover a product
 * decision.
 *
 * There is precedent, and it is the closest one in the module.
 * `ShopScopePolicy` meets an installation with two shops and refuses to
 * publish rather than guessing which shop a quantity belongs to (ADR-200). The
 * situation is the same shape — a value the model cannot address unambiguously
 * — and so is the answer.
 *
 * The refusal is not a dead end. It is reported by
 * `access_customer_multiple_active_memberships`, so an operator sees it, and
 * `ADR-210` records what has to be decided to make it resolvable.
 *
 * WHY THE COOPERATIVE'S OWN STATE IS CHECKED HERE
 *
 * A live membership to a suspended cooperative must not resolve. Checking it
 * at resolution rather than at each read means every future SSP screen
 * inherits the rule without having to remember it — and matches the six
 * conditions `AvailabilityRepository::supplyOffers()` already applies to a
 * cooperative before letting it supply anything.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Access;

use Twiza\Solidarity\Domain\Cooperative\CooperativeStatus;
use Twiza\Solidarity\Domain\Cooperative\VerificationStatus;

final class MembershipResolution
{
    public const VERSION = 'SSP_MEMBERSHIP_RESOLUTION_V1';

    /**
     * Decide a context from the active memberships a customer holds.
     *
     * `$rows` must already be filtered to active, non-revoked memberships —
     * the repository does that in SQL. This function then applies the rules a
     * WHERE clause should not be trusted with: cardinality, cooperative
     * eligibility, and role validity.
     *
     * @param array<int, array<string, mixed>> $rows
     */
    public static function decide(int $idCustomer, array $rows): CooperativeContext
    {
        if ($idCustomer < 1) {
            return CooperativeContext::anonymous();
        }

        /* Belt and braces: if a caller hands over rows the SQL should have
           excluded, exclude them here too. A resolver that trusts its input to
           have been filtered is a resolver that breaks when someone writes a
           second query. */
        $usable = [];

        foreach ($rows as $row) {
            if ((int) ($row['active'] ?? 0) !== 1) {
                continue;
            }

            if (($row['revoked_at'] ?? null) !== null && (string) $row['revoked_at'] !== '') {
                continue;
            }

            if ((int) ($row['id_customer'] ?? 0) !== $idCustomer) {
                continue;
            }

            $usable[] = $row;
        }

        if ($usable === []) {
            /* "No row at all" and "a row that was revoked" are different
               answers, and an investigation wants to tell them apart. */
            return CooperativeContext::denied(
                self::hadRevoked($idCustomer, $rows)
                    ? CooperativeContext::DENIED_REVOKED
                    : CooperativeContext::DENIED_NO_MEMBERSHIP,
                $idCustomer
            );
        }

        if (count($usable) > 1) {
            return CooperativeContext::denied(CooperativeContext::DENIED_AMBIGUOUS, $idCustomer);
        }

        $row = $usable[0];

        if (!self::cooperativeIsEligible($row)) {
            return CooperativeContext::denied(
                CooperativeContext::DENIED_COOPERATIVE_NOT_ELIGIBLE, $idCustomer);
        }

        $role = (string) ($row['role'] ?? '');

        if (!CooperativeRole::isValid($role)) {
            return CooperativeContext::denied(CooperativeContext::DENIED_INVALID_ROLE, $idCustomer);
        }

        return CooperativeContext::granted(
            $idCustomer, (int) ($row['id_ts_cooperative'] ?? 0), $role);
    }

    /**
     * The same three conditions `supplyOffers()` applies to a cooperative.
     *
     * Approved, verified and active — all three, because each answers a
     * different question and any one of them being false means the cooperative
     * is not currently a participant.
     *
     * @param array<string, mixed> $row
     */
    public static function cooperativeIsEligible(array $row): bool
    {
        return (int) ($row['cooperative_active'] ?? 0) === 1
            && (string) ($row['cooperative_status'] ?? '') === CooperativeStatus::APPROVED
            && (string) ($row['cooperative_verification'] ?? '') === VerificationStatus::VERIFIED;
    }

    /**
     * Was there a membership that had been revoked?
     *
     * @param array<int, array<string, mixed>> $rows
     */
    private static function hadRevoked(int $idCustomer, array $rows): bool
    {
        foreach ($rows as $row) {
            if ((int) ($row['id_customer'] ?? 0) !== $idCustomer) {
                continue;
            }

            if ((int) ($row['active'] ?? 0) !== 1
                || (($row['revoked_at'] ?? null) !== null && (string) $row['revoked_at'] !== '')) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, string> */
    public static function describe(): array
    {
        return [
            'version' => self::VERSION,
            'resolves' => 'Exactly one active membership, to a cooperative that is approved, verified and active, with a known role.',
            'refuses' => 'Anonymous, no membership, revoked membership, ineligible cooperative, unknown role, and more than one active membership.',
            'ambiguity' => 'Refused, never guessed. The cardinality decision is open (ADR-210).',
        ];
    }
}
