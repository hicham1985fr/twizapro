<?php
/**
 * TWIZA Solidarity — a vendor maintaining its own record.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE TENANT COMES FROM THE SESSION. Every method takes a               │
 * │  `CooperativeContext` and no method takes an `id_ts_cooperative` — so  │
 * │  a request cannot name the cooperative it wants to edit, which is the  │
 * │  SSP-1 invariant on its newest surface.                                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The order is the one SSP-3B established and SSP-2B extends by one step:
 *
 *     GATE (capability + role + ownership)  →  LOAD  →  POLICY  →  AUDIT
 *
 * The gate is `CapabilityResolver`, which is `CooperativeAccessPolicy` plus
 * the marketplace layer — never instead of it (ADR-231).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Profile;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Application\Capability\CapabilityResolver;
use Twiza\Solidarity\Domain\Access\CooperativeAction;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Domain\Capability\ProfileFieldPolicy;
use Twiza\Solidarity\Infrastructure\Persistence\SspAuditRepository;
use Twiza\Solidarity\Infrastructure\Persistence\VendorProfileRepository;

final class VendorProfileService
{
    public const REASON_NOT_ALLOWED = 'not_allowed';
    public const REASON_NOT_FOUND = 'profile_not_found';
    public const REASON_NOTHING_TO_CHANGE = 'nothing_to_change';
    public const REASON_FIELD_NOT_EDITABLE = 'field_not_editable';
    public const REASON_CATEGORY_UNKNOWN = 'category_unknown';
    public const REASON_PENDING_EXISTS = 'pending_change_exists';
    public const REASON_FAILED = 'failed';

    /** @var VendorProfileRepository */
    private $repository;

    /** @var CapabilityResolver */
    private $capabilities;

    /** @var SspAuditService */
    private $audit;

    public function __construct(
        ?VendorProfileRepository $repository = null,
        ?CapabilityResolver $capabilities = null,
        ?SspAuditService $audit = null
    ) {
        $this->repository = $repository ?: new VendorProfileRepository();
        $this->capabilities = $capabilities ?: new CapabilityResolver();
        $this->audit = $audit ?: new SspAuditService();
    }

    /**
     * The profile, as its own cooperative may see it.
     *
     * @return array{ok: bool, reason: string, profile: array<string, mixed>|null}
     */
    public function view(CooperativeContext $context, int $idLang): array
    {
        $gate = $this->gate($context, CooperativeAction::VIEW);

        if (!$gate['allowed']) {
            return ['ok' => false, 'reason' => $gate['reason'], 'profile' => null];
        }

        $id = $context->idCooperative();
        $row = $this->repository->find($id);

        if ($row === null) {
            return ['ok' => false, 'reason' => self::REASON_NOT_FOUND, 'profile' => null];
        }

        $lang = $this->repository->findLang($id, $idLang) ?? [];

        /* WHAT THE VENDOR SEES IS BUILT FIELD BY FIELD, never `SELECT *`.
           An internal note added to the table tomorrow is not on this list,
           so it does not appear on the vendor's screen by accident. */
        $profile = [
            'code' => (string) $row['code'],
            'legal_name' => (string) $row['legal_name'],
            'display_name' => (string) ($lang['display_name'] ?? ''),
            'short_description' => (string) ($lang['short_description'] ?? ''),
            'phone' => (string) ($row['phone'] ?? ''),
            'email' => (string) ($row['email'] ?? ''),
            'website' => (string) ($row['website'] ?? ''),
            'address_line1' => (string) ($row['address_line1'] ?? ''),
            'address_line2' => (string) ($row['address_line2'] ?? ''),
            'postal_code' => (string) ($row['postal_code'] ?? ''),
            'ice' => (string) ($row['ice'] ?? ''),
            'registration_number' => (string) ($row['registration_number'] ?? ''),
            'tax_identifier' => (string) ($row['tax_identifier'] ?? ''),
            'id_ts_geo_region' => (int) $row['id_ts_geo_region'],
            /* ADR-301 — where TWIZA pays. The number is never shown whole in
               the space: the last four digits say which account it is. */
            'bank_holder' => (string) ($row['bank_holder'] ?? ''),
            'bank_name' => (string) ($row['bank_name'] ?? ''),
            'bank_rib_masked' => \Twiza\Solidarity\Domain\PartnerSpace\BankDetails::mask($row['bank_rib'] ?? ''),
            /* Governance state is SHOWN, never editable — a vendor should
               know it is verified without being able to say so. */
            'status' => (string) $row['status'],
            'verification_status' => (string) $row['verification_status'],
            'active' => (int) $row['active'],
            'categories' => $this->repository->categoriesFor($id),
            'pending_changes' => self::masked($this->repository->pendingChanges($id)),
            'recent_decisions' => self::masked($this->repository->recentDecisions($id)),
            'field_classes' => ProfileFieldPolicy::describe(),
        ];

        return ['ok' => true, 'reason' => '', 'profile' => $profile];
    }

    /**
     * Apply the self-service half and PROPOSE the reviewed half.
     *
     * One call, two outcomes, because that is what the vendor's form does:
     * it corrects a telephone number and asks for a corrected ICE in the same
     * submission, and only one of those may take effect.
     *
     * @param array<string, mixed> $input
     *
     * @return array{ok: bool, reason: string, applied: string[], proposed: string[], refused: string[]}
     */
    public function update(CooperativeContext $context, int $idLang, array $input): array
    {
        $empty = ['applied' => [], 'proposed' => [], 'refused' => []];
        $gate = $this->gate($context, CooperativeAction::EDIT);

        if (!$gate['allowed']) {
            $this->audit->recordProfile(SspAuditAction::PROFILE_REFUSED, $context,
                SspAuditRepository::OUTCOME_DENIED, $gate['reason']);

            return array_merge(['ok' => false, 'reason' => $gate['reason']], $empty);
        }

        $id = $context->idCooperative();
        $current = $this->repository->find($id);

        if ($current === null) {
            return array_merge(['ok' => false, 'reason' => self::REASON_NOT_FOUND], $empty);
        }

        /* ANYTHING NEITHER SELF-SERVICE NOR REVIEWABLE IS REFUSED BY NAME.
           Silently dropping `verification_status` would leave a vendor
           believing it had been submitted. */
        $refused = [];

        foreach (array_keys($input) as $field) {
            $class = ProfileFieldPolicy::classOf((string) $field);

            if ($class === ProfileFieldPolicy::GOVERNANCE || $class === ProfileFieldPolicy::DERIVED) {
                $refused[] = (string) $field;
            }
        }

        /* ADR-301 — the bank fields are an OWNER's to propose: where the
           money goes speaks for the partner. And a RIB is 24 digits, typed
           with or without spaces; anything else is refused by name rather
           than sent to an employee to discover. */
        foreach (\Twiza\Solidarity\Domain\PartnerSpace\BankDetails::FIELDS as $bankField) {
            if (!array_key_exists($bankField, $input)) {
                continue;
            }

            if (!$context->isOwner()) {
                unset($input[$bankField]);
                $refused[] = $bankField . ':owner_only';

                continue;
            }

            if ($bankField === 'bank_rib') {
                $rib = \Twiza\Solidarity\Domain\PartnerSpace\BankDetails::normaliseRib((string) $input['bank_rib']);

                if ($rib !== '' && !\Twiza\Solidarity\Domain\PartnerSpace\BankDetails::isRib($rib)) {
                    unset($input['bank_rib']);
                    $refused[] = 'bank_rib:' . \Twiza\Solidarity\Domain\PartnerSpace\BankDetails::REFUSED_RIB;

                    continue;
                }

                $input['bank_rib'] = $rib;
            }
        }

        $applied = [];
        $direct = $this->repository->updateSelfService($id, $input);

        if ($direct['ok']) {
            $applied = $direct['changed'];
        }

        /* 2026-10-11 — the public page prints the description as HTML
           (detail.tpl, nofilter): what a partner types is cleaned here, so
           no script, style or event handler can reach that page. */
        if (array_key_exists('short_description', $input)) {
            $input['short_description'] = \Twiza\Solidarity\Domain\PartnerSpace\PartnerProse::clean((string) $input['short_description']);
        }

        $lang = $this->repository->updateSelfServiceLang($id, $idLang, $input);

        if ($lang['ok']) {
            $applied = array_merge($applied, $lang['changed']);
        }

        /* The reviewed half becomes a REQUEST. Nothing is applied, and the
           verified value is not touched (ADR-232). */
        $proposed = [];

        foreach (ProfileFieldPolicy::filterReviewed($input) as $field => $value) {
            $value = $value === null ? '' : trim((string) $value);

            if ((string) ($current[$field] ?? '') === $value) {
                continue;
            }

            $result = $this->repository->proposeChange(
                $id, (string) $field, (string) ($current[$field] ?? ''), $value, $context->idCustomer());

            if ($result['ok']) {
                $proposed[] = (string) $field;
            } else {
                $refused[] = (string) $field . ':' . $result['reason'];
            }
        }

        if ($applied !== []) {
            $this->audit->recordProfile(SspAuditAction::PROFILE_UPDATED, $context,
                SspAuditRepository::OUTCOME_GRANTED, implode(',', $applied));
        }

        if ($proposed !== []) {
            $this->audit->recordProfile(SspAuditAction::PROFILE_CHANGE_REQUESTED, $context,
                SspAuditRepository::OUTCOME_RECORDED, implode(',', $proposed));
        }

        return [
            'ok' => true,
            'reason' => ($applied === [] && $proposed === []) ? self::REASON_NOTHING_TO_CHANGE : '',
            'applied' => $applied,
            'proposed' => $proposed,
            'refused' => $refused,
        ];
    }

    /**
     * Declare or drop a craft specialisation.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  A SPECIALISATION IS DESCRIPTIVE. It creates no offer, makes no  │
     * │  product supply-eligible, and is never consulted by SSP-3A       │
     * │  (ADR-233).                                                       │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * @return array{ok: bool, reason: string}
     */
    public function addSpecialisation(CooperativeContext $context, int $idCategory): array
    {
        $gate = $this->gate($context, CooperativeAction::EDIT);

        if (!$gate['allowed']) {
            return ['ok' => false, 'reason' => $gate['reason']];
        }

        $result = $this->repository->addCategory(
            $context->idCooperative(), $idCategory, $context->idCustomer(), null);

        if (!$result['ok']) {
            return ['ok' => false, 'reason' => self::REASON_CATEGORY_UNKNOWN];
        }

        $this->audit->recordProfile(SspAuditAction::SPECIALISATION_ADDED, $context,
            SspAuditRepository::OUTCOME_GRANTED, 'category:' . $idCategory);

        return ['ok' => true, 'reason' => $result['reason']];
    }

    /** @return array{ok: bool, reason: string} */
    public function removeSpecialisation(CooperativeContext $context, int $idCategory): array
    {
        $gate = $this->gate($context, CooperativeAction::EDIT);

        if (!$gate['allowed']) {
            return ['ok' => false, 'reason' => $gate['reason']];
        }

        $this->repository->removeCategory($context->idCooperative(), $idCategory);

        $this->audit->recordProfile(SspAuditAction::SPECIALISATION_REMOVED, $context,
            SspAuditRepository::OUTCOME_GRANTED, 'category:' . $idCategory);

        return ['ok' => true, 'reason' => ''];
    }

    /**
     * The gate: marketplace capability, then everything SSP-1/3B decides.
     *
     * The owner column IS the cooperative id — a profile is owned by the
     * cooperative it describes — so a foreign tenant is refused by
     * `mayPerform()`'s ownership check without this class comparing anything.
     *
     * @return array{allowed: bool, reason: string}
     */
    private function gate(CooperativeContext $context, string $action): array
    {
        $verdict = $this->capabilities->may(
            $context, OwnedResource::COOPERATIVE, $action, $context->idCooperative());

        return ['allowed' => $verdict['allowed'], 'reason' => $verdict['reason']];
    }

    /**
     * Change requests as a partner may read them: an account number whole
     * only in the employee's review, never in the space.
     *
     * @param array<int, array<string, mixed>> $rows
     *
     * @return array<int, array<string, mixed>>
     */
    private static function masked(array $rows): array
    {
        foreach ($rows as $i => $row) {
            if (($row['field'] ?? '') === 'bank_rib') {
                foreach (['current_value', 'proposed_value'] as $column) {
                    if (array_key_exists($column, $row)) {
                        $rows[$i][$column] = \Twiza\Solidarity\Domain\PartnerSpace\BankDetails::mask((string) $row[$column]);
                    }
                }
            }
        }

        return $rows;
    }
}
