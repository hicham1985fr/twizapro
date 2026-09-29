<?php
/**
 * TWIZA Solidarity — a partner's agreement and what it is owed (ADR-302).
 *
 * TWO DOORS, TWO KEYS.
 *   · « Your agreement » — how this role is paid, the signed commission terms,
 *     the number of approved offers (whose prices are the purchase terms), the
 *     contract if one was published. Every member reads it: these are the
 *     terms the whole team works under, like the offers.
 *   · « What you are owed » — the decided statements, what each pays for, the
 *     payments recorded, the commission waiting for the next statement.
 *     OWNERS only: `OwnedResource::SETTLEMENT` has been owner-only since SSP-1
 *     (CooperativeRole::ownerOnlyResources()), and this is the first reader.
 *
 * READ-ONLY. A partner cannot dispute, correct or « request » a payment
 * here; a question about a statement is a message to TWIZA.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\PartnerSpace;

use Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Domain\PartnerSpace\RemunerationModel;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerMoneyRepository;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerRoleRepository;

final class PartnerMoneyService
{
    /** @var PartnerMoneyRepository */
    private $money;

    /** @var PartnerRoleRepository */
    private $roles;

    public function __construct(?PartnerMoneyRepository $money = null, ?PartnerRoleRepository $roles = null)
    {
        $this->money = $money ?: new PartnerMoneyRepository();
        $this->roles = $roles ?: new PartnerRoleRepository();
    }

    /** @return array<string, mixed> */
    public function agreement(CooperativeContext $context, int $idLang): array
    {
        $id = CooperativeAccessPolicy::scopeValue($context);

        if ($id < 1 || !CooperativeAccessPolicy::mayRead($context, OwnedResource::COOPERATIVE, $id)['allowed']) {
            return ['allowed' => false];
        }

        $kind = $this->roles->kindOf($id);

        return [
            'allowed' => true,
            'kind' => $kind,
            'model' => RemunerationModel::for($kind),
            'agreements' => $this->money->agreementsOf($id, $idLang),
            'supplies' => PartnerKind::supplies($kind),
            'approved_offers' => PartnerKind::supplies($kind) ? $this->money->approvedOfferCount($id) : 0,
        ];
    }

    /**
     * The statements, or a refusal the page can explain.
     *
     * @return array<string, mixed>
     */
    public function statements(CooperativeContext $context): array
    {
        $id = CooperativeAccessPolicy::scopeValue($context);

        if (!$this->mayReadMoney($context, $id)) {
            return ['allowed' => false, 'statements' => [], 'pending' => [], 'pending_total' => '0'];
        }

        return [
            'allowed' => true,
            'statements' => $this->money->statementsOf($id),
            'pending' => $this->money->pendingAccrualsOf($id),
            'pending_total' => $this->money->pendingAccrualTotal($id),
        ];
    }

    /** @return array<string, mixed>|null one statement in full, or nothing */
    public function statement(CooperativeContext $context, int $idStatement, int $idLang): ?array
    {
        $id = CooperativeAccessPolicy::scopeValue($context);

        if (!$this->mayReadMoney($context, $id)) {
            return null;
        }

        $statement = $this->money->statementOf($id, $idStatement);

        if ($statement === null) {
            return null;
        }

        return $statement + [
            'lines' => $this->money->linesOf($idStatement, $idLang),
            'adjustments' => $this->money->adjustmentsOf($idStatement),
            'accruals' => $this->money->accrualsOf($idStatement),
            'payments' => $this->money->paymentsOf($idStatement),
        ];
    }

    public function mayReadMoney(CooperativeContext $context, int $id = -1): bool
    {
        $id = $id < 0 ? CooperativeAccessPolicy::scopeValue($context) : $id;

        return $id > 0 && CooperativeAccessPolicy::mayRead($context, OwnedResource::SETTLEMENT, $id)['allowed'];
    }
}
