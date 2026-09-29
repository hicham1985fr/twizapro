<?php
/**
 * TWIZA Solidarity — the activity log a partner's members read (ADR-301).
 *
 * Who did what in this space, and when: « you », a colleague by name (the
 * owner decided members see each other, 2026-09-29), or « TWIZA » — never an
 * employee's name. The action is a catalogue label, never a code.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\PartnerSpace;

use Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerActivityRepository;

final class PartnerActivityService
{
    public const WHO_YOU = 'you';
    public const WHO_TWIZA = 'twiza';
    public const WHO_MEMBER = 'member';

    /** @var PartnerActivityRepository */
    private $activity;

    public function __construct(?PartnerActivityRepository $activity = null)
    {
        $this->activity = $activity ?: new PartnerActivityRepository();
    }

    /** @return array<int, array<string, mixed>> */
    public function of(CooperativeContext $context): array
    {
        $id = CooperativeAccessPolicy::scopeValue($context);

        if ($id < 1 || !CooperativeAccessPolicy::mayRead($context, OwnedResource::COOPERATIVE, $id)['allowed']) {
            return [];
        }

        $labels = SspAuditAction::labels();
        $out = [];

        foreach ($this->activity->of($id) as $row) {
            $who = (int) $row['by_twiza'] === 1 ? self::WHO_TWIZA
                : ((int) $row['id_customer'] === $context->idCustomer() ? self::WHO_YOU : self::WHO_MEMBER);

            $out[] = [
                'at' => (string) $row['occurred_at'],
                'who' => $who,
                'name' => $who === self::WHO_MEMBER ? (string) $row['customer_name'] : '',
                'label' => $labels[(string) $row['action']] ?? $labels[SspAuditAction::UNKNOWN],
                'refused' => (string) $row['outcome'] === 'denied',
            ];
        }

        return $out;
    }

    /** @return array<int, array<string, mixed>> the people of this space, by name */
    public function members(CooperativeContext $context): array
    {
        $id = CooperativeAccessPolicy::scopeValue($context);

        if ($id < 1) {
            return [];
        }

        $out = [];

        foreach ($this->activity->members($id) as $row) {
            $out[] = [
                'name' => (string) $row['name'],
                'is_owner' => $row['role'] === 'owner',
                'is_you' => (int) $row['id_customer'] === $context->idCustomer(),
                'since' => (string) ($row['granted_at'] ?? ''),
            ];
        }

        return $out;
    }
}
