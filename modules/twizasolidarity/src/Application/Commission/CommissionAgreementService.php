<?php
/**
 * TWIZA Solidarity — drafting, signing and ending a commission agreement.
 *
 * Every refusal names what is wrong. Nothing here pays anything: an agreement
 * is the terms, and the accrual pass reads it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Commission;

use Twiza\Solidarity\Domain\Commission\AgreementStatus;
use Twiza\Solidarity\Domain\Commission\CommissionPolicy;
use Twiza\Solidarity\Domain\Commission\CommissionRule;
use Twiza\Solidarity\Domain\Commission\CommissionScope;
use Twiza\Solidarity\Domain\Settlement\SettlementPolicy;
use Twiza\Solidarity\Infrastructure\Persistence\CommissionAgreementRepository;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerRoleRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class CommissionAgreementService
{
    /** @var CommissionAgreementRepository */
    private $agreements;

    /** @var PartnerRoleRepository */
    private $partners;

    public function __construct(?CommissionAgreementRepository $agreements = null, ?PartnerRoleRepository $partners = null)
    {
        $this->agreements = $agreements ?: new CommissionAgreementRepository();
        $this->partners = $partners ?: new PartnerRoleRepository();
    }

    /**
     * Why these terms cannot be drafted — or ''.
     *
     * @param array<string, mixed> $terms
     */
    public function refuse(array $terms): string
    {
        $idPartner = (int) ($terms['id_ts_cooperative'] ?? 0);
        $kind = $this->partners->kindOf($idPartner);

        if ($kind === '') {
            return 'That partner does not exist.';
        }

        $rule = (string) ($terms['rule'] ?? '');

        if (!CommissionRule::isValid($rule)) {
            return 'Choose how the commission is calculated.';
        }

        if (!in_array($kind, CommissionRule::kindsFor($rule), true)) {
            return 'This partner\'s role is not paid under this rule.';
        }

        $scope = (string) ($terms['scope_type'] ?? '');

        if (!in_array($scope, CommissionScope::forRule($rule), true)) {
            return 'That scope does not apply to this rule.';
        }

        if ($scope !== CommissionScope::GLOBAL_SCOPE && (int) ($terms['scope_id_ts_sales_point'] ?? 0) < 1) {
            return 'Choose the sales point the agreement covers.';
        }

        if ($scope === CommissionScope::SALES_POINT_CHANNEL && trim((string) ($terms['scope_sales_channel'] ?? '')) === '') {
            return 'Choose the channel the agreement covers.';
        }

        if (strtotime((string) ($terms['valid_from'] ?? '')) === false) {
            return 'Give the date the agreement starts.';
        }

        return CommissionPolicy::refuseTerms($rule, $this->nullable($terms['rate_percent'] ?? null),
            $this->nullable($terms['fixed_amount'] ?? null));
    }

    /**
     * @param array<string, mixed> $terms
     *
     * @return array{ok: bool, message: string, id?: int}
     */
    public function draft(array $terms, int $employee): array
    {
        $why = $this->refuse($terms);

        if ($why !== '') {
            return ['ok' => false, 'message' => $why];
        }

        $row = $this->normalise($terms);
        $id = $this->agreements->createDraft($row, $employee);

        return $id > 0 ? ['ok' => true, 'message' => 'Agreement drafted.', 'id' => $id]
            : ['ok' => false, 'message' => 'The agreement could not be written.'];
    }

    /** @return array{ok: bool, message: string} */
    public function sign(int $id, int $employee): array
    {
        $agreement = $this->agreements->find($id);

        if ($agreement === null || $agreement['agreement_status'] !== AgreementStatus::DRAFT) {
            return ['ok' => false, 'message' => 'Only a draft can be signed.'];
        }

        $why = $this->refuse($agreement);

        if ($why !== '') {
            return ['ok' => false, 'message' => $why];
        }

        $key = CommissionScope::activeKey((int) $agreement['id_ts_cooperative'], (string) $agreement['rule'],
            (string) $agreement['scope_type'], (int) $agreement['scope_id_ts_sales_point'],
            (string) $agreement['scope_sales_channel']);

        return $this->agreements->sign($id, CommissionPolicy::termsFingerprint($agreement), $key, $employee)
            ? ['ok' => true, 'message' => 'Agreement signed. Its terms can no longer change.']
            : ['ok' => false, 'message' => 'This partner already has a signed agreement under this rule and scope. End it first.'];
    }

    /** @return array{ok: bool, message: string} */
    public function terminate(int $id, string $reason): array
    {
        if (trim($reason) === '') {
            return ['ok' => false, 'message' => 'Say why the agreement ends.'];
        }

        return $this->agreements->end($id, AgreementStatus::TERMINATED, date('Y-m-d H:i:s'), $reason)
            ? ['ok' => true, 'message' => 'Agreement ended. Nothing accrues under it after today.']
            : ['ok' => false, 'message' => 'Only a signed agreement can be ended.'];
    }

    /** @return array{ok: bool, message: string} */
    public function discard(int $id): array
    {
        return $this->agreements->discardDraft($id)
            ? ['ok' => true, 'message' => 'Draft discarded.']
            : ['ok' => false, 'message' => 'Only a draft can be discarded.'];
    }

    /**
     * @param array<string, mixed> $terms
     *
     * @return array<string, mixed>
     */
    private function normalise(array $terms): array
    {
        $rule = (string) $terms['rule'];
        $percentage = CommissionRule::isPercentage($rule);

        return [
            'id_ts_cooperative' => (int) $terms['id_ts_cooperative'],
            'partner_role' => $this->partners->kindOf((int) $terms['id_ts_cooperative']),
            'rule' => $rule,
            'rate_percent' => $percentage ? SettlementPolicy::normalise((string) $terms['rate_percent']) : null,
            'fixed_amount' => $percentage ? null : SettlementPolicy::normalise((string) $terms['fixed_amount']),
            'currency_iso' => SettlementPolicy::CURRENCY,
            'scope_type' => (string) $terms['scope_type'],
            'scope_id_ts_sales_point' => (int) ($terms['scope_id_ts_sales_point'] ?? 0),
            'scope_sales_channel' => (string) $terms['scope_type'] === CommissionScope::SALES_POINT_CHANNEL
                ? (string) $terms['scope_sales_channel'] : null,
            'valid_from' => date('Y-m-d H:i:s', (int) strtotime((string) $terms['valid_from'])),
            'notes_internal' => trim((string) ($terms['notes_internal'] ?? '')),
            'policy_version' => CommissionPolicy::VERSION,
        ];
    }

    /** @param mixed $value */
    private function nullable($value): ?string
    {
        return $value === null || trim((string) $value) === '' ? null : (string) $value;
    }
}
