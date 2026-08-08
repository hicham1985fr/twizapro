<?php
/**
 * TWIZA Solidarity — who the server decided this request is.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IMMUTABLE, AND CONSTRUCTIBLE ONLY THROUGH A NAMED FACTORY.            │
 * │  THERE IS NO SETTER, SO A CONTEXT CANNOT BE WIDENED AFTER RESOLUTION.  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY A VALUE OBJECT AND NOT AN ARRAY
 *
 * An array can grow a key. `$ctx['id_ts_cooperative'] = (int) Tools::getValue(...)`
 * is one line, reads as harmless, and would silently defeat the entire phase.
 * There is no assignment that does that here: the cooperative is a private
 * field set once in a private constructor.
 *
 * WHY "DENIED" IS A CONTEXT AND NOT A NULL
 *
 * A null forces every caller to remember to check, and forgetting produces a
 * fatal error at best and an unscoped query at worst. A denied context answers
 * every question — it just answers `false` — and carries the *reason*, which is
 * what makes an authorization failure investigable rather than merely logged.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Access;

final class CooperativeContext
{
    /* ── Why a context was refused. Stored, returned, and audited. ────── */

    /** No authenticated PrestaShop customer at all. */
    public const DENIED_ANONYMOUS = 'anonymous';

    /** Authenticated, but no cooperative membership row exists. */
    public const DENIED_NO_MEMBERSHIP = 'no_membership';

    /** A membership exists but it has been revoked or deactivated. */
    public const DENIED_REVOKED = 'membership_revoked';

    /** The cooperative exists but is not approved, verified and active. */
    public const DENIED_COOPERATIVE_NOT_ELIGIBLE = 'cooperative_not_eligible';

    /** The stored role is not one this version knows. Fail closed, loudly. */
    public const DENIED_INVALID_ROLE = 'invalid_role';

    /**
     * More than one active membership for one customer.
     *
     * Refused rather than guessed. The cardinality question is open (ADR-210)
     * and picking a cooperative on the customer's behalf would be inventing an
     * answer to it — the same reasoning that made `ShopScopePolicy` refuse a
     * multi-shop installation instead of choosing a shop (ADR-200).
     */
    public const DENIED_AMBIGUOUS = 'ambiguous_membership';

    /** @var bool */
    private $granted;

    /** @var int */
    private $idCustomer;

    /** @var int */
    private $idCooperative;

    /** @var string */
    private $role;

    /** @var string */
    private $reason;

    private function __construct(
        bool $granted,
        int $idCustomer,
        int $idCooperative,
        string $role,
        string $reason
    ) {
        $this->granted = $granted;
        $this->idCustomer = $idCustomer;
        $this->idCooperative = $idCooperative;
        $this->role = $role;
        $this->reason = $reason;
    }

    /**
     * A resolved context.
     *
     * Refuses to construct a granted context out of incoherent parts. A
     * "granted" context with no cooperative would be the worst possible object
     * in this module, so it cannot exist: the guard downgrades it rather than
     * trusting its caller.
     */
    public static function granted(int $idCustomer, int $idCooperative, string $role): self
    {
        if ($idCustomer < 1 || $idCooperative < 1) {
            return self::denied(self::DENIED_NO_MEMBERSHIP, $idCustomer);
        }

        if (!CooperativeRole::isValid($role)) {
            return self::denied(self::DENIED_INVALID_ROLE, $idCustomer);
        }

        return new self(true, $idCustomer, $idCooperative, $role, '');
    }

    public static function denied(string $reason, int $idCustomer = 0): self
    {
        return new self(false, max(0, $idCustomer), 0, '', $reason);
    }

    public static function anonymous(): self
    {
        return self::denied(self::DENIED_ANONYMOUS, 0);
    }

    public function isGranted(): bool
    {
        return $this->granted;
    }

    public function idCustomer(): int
    {
        return $this->idCustomer;
    }

    /** 0 whenever the context was refused — never a usable value to scope on. */
    public function idCooperative(): int
    {
        return $this->granted ? $this->idCooperative : 0;
    }

    public function role(): string
    {
        return $this->granted ? $this->role : '';
    }

    public function reason(): string
    {
        return $this->reason;
    }

    public function isOwner(): bool
    {
        return $this->granted && $this->role === CooperativeRole::OWNER;
    }

    /**
     * A form safe to put in an audit row or a log line.
     *
     * No name, no email, no address — the customer is an id, exactly as
     * ADR-109 requires of every context this module stores.
     *
     * @return array<string, mixed>
     */
    public function toAuditArray(): array
    {
        return [
            'granted' => $this->granted ? 1 : 0,
            'id_customer' => $this->idCustomer,
            'id_ts_cooperative' => $this->idCooperative(),
            'role' => $this->role(),
            'denied_reason' => $this->reason,
        ];
    }
}
