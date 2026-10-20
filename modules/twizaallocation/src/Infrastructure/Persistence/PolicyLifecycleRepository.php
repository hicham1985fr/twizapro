<?php
/**
 * TWIZA Allocation — publishing a draft, activating a version, rolling back (ADR-344 step 6).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE OWNER'S ACTS, AND NOTHING ELSE.                                   │
 * │                                                                        │
 * │  The caller checks that the employee is the owner (OwnerRule); this    │
 * │  class checks that the act itself is sound:                            │
 * │  · only a valid DRAFT is published — `status = 'draft'` is in the      │
 * │    UPDATE's own WHERE — and its identity is fixed at that moment;      │
 * │  · only a PUBLISHED version of the same policy is activated;           │
 * │  · an activation is never rewritten: activating closes the open row    │
 * │    (deactivated_at IS NULL in the WHERE) and opens a new one, in one   │
 * │    transaction, so a policy never has two versions in force;           │
 * │  · the default policy is never left without a version in force.        │
 * │  Rolling back is activating an earlier published version: the history  │
 * │  keeps both acts.                                                      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Infrastructure\Persistence;

use Twiza\Allocation\Domain\Policy\Builder\PolicyDefinition;

final class PolicyLifecycleRepository
{
    private const OPEN = ' AND `deactivated_at` IS NULL';

    /** @var \Db */
    private $db;

    /** @var PolicyRepository */
    private $read;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
        $this->read = new PolicyRepository($this->db);
    }

    /**
     * @return array{ok: bool, error: string, identity: string}
     */
    public function publish(int $idVersion, int $idEmployee): array
    {
        $version = $this->version($idVersion);

        if ($version === null) {
            return self::fail('version_missing');
        }

        if ((string) $version['status'] !== PolicyRepository::STATUS_DRAFT) {
            return self::fail('not_a_draft');
        }

        $data = json_decode((string) $version['definition'], true);

        if (!is_array($data) || PolicyDefinition::errors($data) !== []) {
            return self::fail('draft_invalid');
        }

        $definition = PolicyDefinition::fromArray($data);
        $identity = $definition->identity();

        foreach ($this->read->versions((int) $version['id_ts_allocation_policy']) as $v) {
            if ((string) $v['status'] !== PolicyRepository::STATUS_DRAFT && (string) $v['identity'] === $identity) {
                return self::fail('identical_to_version:' . (int) $v['version_number']);
            }
        }

        /* Stored canonical, so what is published is byte for byte what the
           identity was computed from. */
        $this->db->update(PolicyRepository::TABLE_VERSION, [
            'status' => PolicyRepository::STATUS_PUBLISHED,
            'definition' => pSQL($definition->toJson(), true),
            'identity' => pSQL($identity),
            'published_by_employee' => $idEmployee > 0 ? $idEmployee : null,
            'published_at' => date('Y-m-d H:i:s'),
        ], '`id_ts_allocation_policy_version` = ' . (int) $idVersion . ' AND `status` = \'draft\'', 0, true);

        return $this->db->Affected_Rows() === 1 ? ['ok' => true, 'error' => '', 'identity' => $identity] : self::fail('not_a_draft');
    }

    /**
     * Put a published version in force for its policy, closing the one before.
     *
     * @return array{ok: bool, error: string, identity: string}
     */
    public function activate(int $idPolicy, int $idVersion, int $idEmployee, string $reason): array
    {
        $version = $this->version($idVersion);
        $reason = trim($reason);

        if ($version === null || (int) $version['id_ts_allocation_policy'] !== $idPolicy) {
            return self::fail('version_missing');
        }

        if ((string) $version['status'] !== PolicyRepository::STATUS_PUBLISHED) {
            return self::fail('not_published');
        }

        if ($reason === '') {
            return self::fail('reason_required');
        }

        /* The definition must still be the one its identity names. */
        $data = json_decode((string) $version['definition'], true);

        if (!is_array($data) || PolicyDefinition::errors($data) !== []
            || PolicyDefinition::fromArray($data)->identity() !== (string) $version['identity']) {
            return self::fail('identity_mismatch');
        }

        $active = $this->read->activeVersion($idPolicy);

        if ($active !== null && (int) $active['id_ts_allocation_policy_version'] === $idVersion) {
            return self::fail('already_active');
        }

        $now = date('Y-m-d H:i:s');
        /* Inside a caller's transaction, join it: START TRANSACTION would
           silently commit what the caller has not yet decided to keep. */
        $own = (string) $this->db->getValue('SELECT @@in_transaction', false) !== '1';

        if ($own) {
            $this->db->execute('START TRANSACTION');
        }

        try {
            /* No reason of its own: it was replaced, and the next row says by
               what — the screen words it in the reader's language. */
            $this->close($idPolicy, $idEmployee, $now, '');

            if (!$this->db->insert(PolicyRepository::TABLE_ACTIVATION, [
                'id_ts_allocation_policy' => $idPolicy,
                'id_ts_allocation_policy_version' => $idVersion,
                'activated_by_employee' => $idEmployee > 0 ? $idEmployee : null,
                'activated_at' => $now,
                'reason' => pSQL(mb_substr($reason, 0, 2000)),
            ], true)) {
                throw new \RuntimeException('activation_not_saved');
            }

            if ($own) {
                $this->db->execute('COMMIT');
            }
        } catch (\Throwable $e) {
            if ($own) {
                $this->db->execute('ROLLBACK');
            }

            return self::fail('activation_not_saved');
        }

        return ['ok' => true, 'error' => '', 'identity' => (string) $version['identity']];
    }

    /**
     * Take a policy out of force. Never the default policy: some policy must
     * always apply.
     *
     * @return array{ok: bool, error: string, identity: string}
     */
    public function deactivate(int $idPolicy, int $idEmployee, string $reason): array
    {
        $policy = $this->db->getRow('SELECT `is_default` FROM `' . _DB_PREFIX_ . PolicyRepository::TABLE . '`
            WHERE `id_ts_allocation_policy` = ' . (int) $idPolicy);

        if (!is_array($policy) || $policy === []) {
            return self::fail('policy_missing');
        }

        if ((int) $policy['is_default'] === 1) {
            return self::fail('default_stays_active');
        }

        if (trim($reason) === '') {
            return self::fail('reason_required');
        }

        if ($this->read->activeVersion($idPolicy) === null) {
            return self::fail('not_active');
        }

        $this->close($idPolicy, $idEmployee, date('Y-m-d H:i:s'), trim($reason));

        return ['ok' => true, 'error' => '', 'identity' => ''];
    }

    /** @return array<int, array<string, mixed>> every activation of a policy, newest first */
    public function history(int $idPolicy): array
    {
        return (array) $this->db->executeS('SELECT a.*, v.`version_number`
            FROM `' . _DB_PREFIX_ . PolicyRepository::TABLE_ACTIVATION . '` a
            LEFT JOIN `' . _DB_PREFIX_ . PolicyRepository::TABLE_VERSION . '` v
                ON v.`id_ts_allocation_policy_version` = a.`id_ts_allocation_policy_version`
            WHERE a.`id_ts_allocation_policy` = ' . (int) $idPolicy . '
            ORDER BY a.`id_ts_allocation_policy_activation` DESC');
    }

    /** The open activation, closed: the only UPDATE this table ever receives. */
    private function close(int $idPolicy, int $idEmployee, string $when, string $reason): void
    {
        $this->db->update(PolicyRepository::TABLE_ACTIVATION, [
            'deactivated_by_employee' => $idEmployee > 0 ? $idEmployee : null,
            'deactivated_at' => $when,
            'deactivation_reason' => $reason === '' ? null : pSQL(mb_substr($reason, 0, 2000)),
        ], '`id_ts_allocation_policy` = ' . (int) $idPolicy . self::OPEN, 0, true);
    }

    /** @return array<string, mixed>|null */
    private function version(int $idVersion): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . PolicyRepository::TABLE_VERSION . '`
            WHERE `id_ts_allocation_policy_version` = ' . (int) $idVersion);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** @return array{ok: bool, error: string, identity: string} */
    private static function fail(string $error): array
    {
        return ['ok' => false, 'error' => $error, 'identity' => ''];
    }
}
