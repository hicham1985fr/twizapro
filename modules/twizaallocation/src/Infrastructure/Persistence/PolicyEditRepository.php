<?php
/**
 * TWIZA Allocation — writing policies and their drafts (ADR-344 step 4).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONLY A DRAFT IS EVER WRITTEN.                                         │
 * │                                                                        │
 * │  Every UPDATE and DELETE on a version carries `status = 'draft'` in   │
 * │  its own WHERE, so a published version cannot be changed or removed   │
 * │  by this class even if a caller asks. A policy's scope is written only │
 * │  while it has no active version — or by the owner (step 6): once a    │
 * │  policy applies to orders, where it applies is the owner's to change. │
 * │                                                                        │
 * │  Publishing and activating are not here (step 6).                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Infrastructure\Persistence;

use Twiza\Allocation\Domain\Policy\Builder\PolicyDefinition;

final class PolicyEditRepository
{
    private const DRAFT_ONLY = ' AND `status` = \'draft\'';

    /** @var \Db */
    private $db;

    /** @var PolicyRepository */
    private $read;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
        $this->read = new PolicyRepository($this->db);
    }

    public static function codeIsValid(string $code): bool
    {
        return preg_match('/^[a-z][a-z0-9-]{1,62}$/', $code) === 1;
    }

    /**
     * A new policy, with a first draft to edit.
     *
     * @param array<int, string>   $names        by id_lang
     * @param array<int, string>   $descriptions by id_lang
     * @param array<string, mixed> $definition   the draft to start from
     */
    public function createPolicy(string $code, array $names, array $descriptions, array $definition, int $idEmployee): int
    {
        if (!$this->db->insert(PolicyRepository::TABLE, ['code' => pSQL($code), 'is_default' => 0,
                'created_by_employee' => $idEmployee > 0 ? $idEmployee : null, 'date_add' => date('Y-m-d H:i:s')], true)) {
            throw new \RuntimeException('policy_not_saved: ' . $this->db->getMsgError());
        }

        $id = (int) $this->db->Insert_ID();
        $this->saveTexts($id, $names, $descriptions);
        $this->createDraft($id, $definition, $idEmployee, 'First draft.');

        return $id;
    }

    /** @param array<int, string> $names @param array<int, string> $descriptions */
    public function saveTexts(int $idPolicy, array $names, array $descriptions): void
    {
        foreach ($names as $idLang => $name) {
            $this->db->delete(PolicyRepository::TABLE_LANG, '`id_ts_allocation_policy` = ' . (int) $idPolicy . ' AND `id_lang` = ' . (int) $idLang);
            $this->db->insert(PolicyRepository::TABLE_LANG, ['id_ts_allocation_policy' => (int) $idPolicy, 'id_lang' => (int) $idLang,
                'name' => pSQL(trim((string) $name)), 'description' => pSQL(trim((string) ($descriptions[$idLang] ?? '')))]);
        }
    }

    /**
     * A new draft: the next version number, holding a definition that may
     * still be incomplete — a draft is a place to work. Only a valid one can
     * be published (step 6). One draft per policy at a time.
     *
     * @param array<string, mixed> $definition
     */
    public function createDraft(int $idPolicy, array $definition, int $idEmployee, string $note = ''): int
    {
        if ($this->draftOf($idPolicy) !== null) {
            throw new \RuntimeException('draft_exists');
        }

        $next = 1 + (int) $this->db->getValue('SELECT MAX(`version_number`) FROM `' . _DB_PREFIX_ . PolicyRepository::TABLE_VERSION . '`
            WHERE `id_ts_allocation_policy` = ' . (int) $idPolicy);

        if (!$this->db->insert(PolicyRepository::TABLE_VERSION, [
            'id_ts_allocation_policy' => (int) $idPolicy,
            'version_number' => $next,
            'status' => PolicyRepository::STATUS_DRAFT,
            'definition_schema' => PolicyDefinition::SCHEMA,
            'definition' => pSQL((string) json_encode($definition, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION), true),
            'note' => pSQL($note),
            'created_by_employee' => $idEmployee > 0 ? $idEmployee : null,
            'date_add' => date('Y-m-d H:i:s'),
        ], true)) {
            throw new \RuntimeException('draft_not_saved: ' . $this->db->getMsgError());
        }

        return (int) $this->db->Insert_ID();
    }

    /** @return array<string, mixed>|null the policy's draft, if it has one */
    public function draftOf(int $idPolicy): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . PolicyRepository::TABLE_VERSION . '`
            WHERE `id_ts_allocation_policy` = ' . (int) $idPolicy . self::DRAFT_ONLY);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * Rewrite a draft. A published version is never matched: the guard is in
     * the WHERE, not in a check before it.
     *
     * @param array<string, mixed> $definition
     */
    public function updateDraft(int $idVersion, array $definition, string $note): bool
    {
        $this->db->update(PolicyRepository::TABLE_VERSION, [
            'definition' => pSQL((string) json_encode($definition, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION), true),
            'note' => pSQL($note),
        ], '`id_ts_allocation_policy_version` = ' . (int) $idVersion . self::DRAFT_ONLY);

        return $this->db->Affected_Rows() >= 0;
    }

    public function deleteDraft(int $idVersion): bool
    {
        return (bool) $this->db->delete(PolicyRepository::TABLE_VERSION,
            '`id_ts_allocation_policy_version` = ' . (int) $idVersion . self::DRAFT_ONLY);
    }

    /** @return array<string, mixed>|null */
    public function version(int $idVersion): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . PolicyRepository::TABLE_VERSION . '`
            WHERE `id_ts_allocation_policy_version` = ' . (int) $idVersion);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * Whether where this policy applies may be changed: never for the default
     * policy; for an active one, by the owner only (OwnerRule, checked by the
     * caller and passed here).
     */
    public function scopeIsEditable(int $idPolicy, bool $byOwner = false): bool
    {
        $policy = $this->db->getRow('SELECT `is_default` FROM `' . _DB_PREFIX_ . PolicyRepository::TABLE . '`
            WHERE `id_ts_allocation_policy` = ' . (int) $idPolicy);

        /* The default policy always applies to everything; an active policy's
           scope is the owner's (step 6). */
        return is_array($policy) && (int) $policy['is_default'] === 0 && ($byOwner || $this->read->activeVersion($idPolicy) === null);
    }

    public function addScope(int $idPolicy, string $type, ?int $idTarget, ?string $from, ?string $to, int $priority, int $idEmployee,
        bool $byOwner = false): bool
    {
        if (!$this->scopeIsEditable($idPolicy, $byOwner)) {
            return false;
        }

        return (bool) $this->db->insert(PolicyRepository::TABLE_SCOPE, [
            'id_ts_allocation_policy' => (int) $idPolicy,
            'scope_type' => pSQL($type),
            'id_target' => $idTarget,
            'date_from' => $from === null ? null : pSQL($from),
            'date_to' => $to === null ? null : pSQL($to),
            'priority' => $priority,
            'active' => 1,
            'created_by_employee' => $idEmployee > 0 ? $idEmployee : null,
            'date_add' => date('Y-m-d H:i:s'),
        ], true);
    }

    public function removeScope(int $idPolicy, int $idScope, bool $byOwner = false): bool
    {
        if (!$this->scopeIsEditable($idPolicy, $byOwner)) {
            return false;
        }

        return (bool) $this->db->delete(PolicyRepository::TABLE_SCOPE, '`id_ts_allocation_policy_scope` = ' . (int) $idScope
            . ' AND `id_ts_allocation_policy` = ' . (int) $idPolicy);
    }

    /**
     * Every policy with its name, versions, active version and draft — for the list.
     *
     * @return array<int, array<string, mixed>>
     */
    public function overview(int $idLang): array
    {
        $out = [];

        foreach ((array) $this->db->executeS('SELECT p.*, l.`name`, l.`description` FROM `' . _DB_PREFIX_ . PolicyRepository::TABLE . '` p
                LEFT JOIN `' . _DB_PREFIX_ . PolicyRepository::TABLE_LANG . '` l
                    ON l.`id_ts_allocation_policy` = p.`id_ts_allocation_policy` AND l.`id_lang` = ' . (int) $idLang . '
                ORDER BY p.`is_default` DESC, l.`name` ASC') as $p) {
            $id = (int) $p['id_ts_allocation_policy'];
            $out[] = $p + [
                'versions' => $this->read->versions($id),
                'active' => $this->read->activeVersion($id),
                'draft' => $this->draftOf($id),
                'scopes' => $this->read->scopes($id),
            ];
        }

        return $out;
    }

    /** @return array<string, mixed>|null one policy, with its texts in every language */
    public function policy(int $idPolicy): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . PolicyRepository::TABLE . '`
            WHERE `id_ts_allocation_policy` = ' . (int) $idPolicy);

        if (!is_array($row) || $row === []) {
            return null;
        }

        $row['names'] = [];
        $row['descriptions'] = [];

        foreach ((array) $this->db->executeS('SELECT * FROM `' . _DB_PREFIX_ . PolicyRepository::TABLE_LANG . '`
                WHERE `id_ts_allocation_policy` = ' . (int) $idPolicy) as $l) {
            $row['names'][(int) $l['id_lang']] = (string) $l['name'];
            $row['descriptions'][(int) $l['id_lang']] = (string) $l['description'];
        }

        return $row;
    }
}
