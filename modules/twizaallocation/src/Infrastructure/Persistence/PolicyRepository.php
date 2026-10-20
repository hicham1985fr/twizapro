<?php
/**
 * TWIZA Allocation — the policies, their versions, scopes and activations (ADR-344).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A PUBLISHED VERSION IS NEVER WRITTEN AGAIN.                           │
 * │                                                                        │
 * │  Nothing in this class updates a version's definition once it is      │
 * │  published, and nothing updates an activation except to close it.     │
 * │  Step 1 only reads and seeds; drafting, publishing and the owner's    │
 * │  activation arrive with their screens (steps 4–6).                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Infrastructure\Persistence;

use Twiza\Allocation\Application\Allocation\OperationalAllocationService;
use Twiza\Allocation\Domain\Policy\Builder\PolicyDefinition;
use Twiza\Allocation\Domain\Policy\Builder\V1Definition;

final class PolicyRepository
{
    public const TABLE = 'ts_allocation_policy';
    public const TABLE_LANG = 'ts_allocation_policy_lang';
    public const TABLE_VERSION = 'ts_allocation_policy_version';
    public const TABLE_SCOPE = 'ts_allocation_policy_scope';
    public const TABLE_ACTIVATION = 'ts_allocation_policy_activation';

    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_RETIRED = 'retired';

    public const SCOPE_ALL = 'all';
    public const SCOPE_CATEGORY = 'category';
    public const SCOPE_PRODUCT = 'product';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    public function tablesExist(): bool
    {
        foreach ([self::TABLE, self::TABLE_LANG, self::TABLE_VERSION, self::TABLE_SCOPE, self::TABLE_ACTIVATION] as $t) {
            if (!$this->db->executeS('SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $t) . '\'')) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, mixed>|null */
    public function findByCode(string $code): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
            WHERE `code` = \'' . pSQL($code) . '\'');

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** @return array<string, mixed>|null the policy that covers every order no other one covers */
    public function findDefault(): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
            WHERE `is_default` = 1 ORDER BY `id_ts_allocation_policy` ASC');

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** @return array<int, array<string, mixed>> every version of a policy, oldest first */
    public function versions(int $idPolicy): array
    {
        return (array) $this->db->executeS('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_VERSION . '`
            WHERE `id_ts_allocation_policy` = ' . (int) $idPolicy . ' ORDER BY `version_number` ASC');
    }

    /** @return array<string, mixed>|null the open activation of a policy — the version that applies */
    public function activeVersion(int $idPolicy): ?array
    {
        $row = $this->db->getRow('SELECT v.*, a.`id_ts_allocation_policy_activation`, a.`activated_at`,
                a.`activated_by_employee`, a.`reason` AS `activation_reason`
            FROM `' . _DB_PREFIX_ . self::TABLE_ACTIVATION . '` a
            INNER JOIN `' . _DB_PREFIX_ . self::TABLE_VERSION . '` v
                ON v.`id_ts_allocation_policy_version` = a.`id_ts_allocation_policy_version`
            WHERE a.`id_ts_allocation_policy` = ' . (int) $idPolicy . ' AND a.`deactivated_at` IS NULL
            ORDER BY a.`id_ts_allocation_policy_activation` DESC');

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * Every version in force, one per active policy, with its policy's
     * default flag — what the gate chooses from.
     *
     * @return array<int, array<string, mixed>>
     */
    public function activeVersions(): array
    {
        return (array) $this->db->executeS('SELECT v.*, p.`is_default`, p.`code`, a.`id_ts_allocation_policy_activation`, a.`activated_at`
            FROM `' . _DB_PREFIX_ . self::TABLE_ACTIVATION . '` a
            INNER JOIN `' . _DB_PREFIX_ . self::TABLE_VERSION . '` v
                ON v.`id_ts_allocation_policy_version` = a.`id_ts_allocation_policy_version`
            INNER JOIN `' . _DB_PREFIX_ . self::TABLE . '` p ON p.`id_ts_allocation_policy` = a.`id_ts_allocation_policy`
            WHERE a.`deactivated_at` IS NULL
            ORDER BY a.`id_ts_allocation_policy_activation` DESC');
    }

    /** @return array<int, array<string, mixed>> */
    public function scopes(int $idPolicy): array
    {
        return (array) $this->db->executeS('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_SCOPE . '`
            WHERE `id_ts_allocation_policy` = ' . (int) $idPolicy . ' ORDER BY `priority` DESC, `id_ts_allocation_policy_scope` ASC');
    }

    /**
     * Version 1 of the default policy: SOLIDARITY_V1 as it runs today.
     *
     * Idempotent: a policy already seeded is left exactly as it is, so a
     * second install, an upgrade replayed or a reinstall changes nothing.
     * Published and active from the start, because it IS the policy in force
     * since P17-E4 — recorded with no employee, since nobody activated it
     * here: the owner approved it then (decisions E-A…E-E).
     *
     * @return array{seeded: bool, id_policy: int, identity: string}
     */
    public function seedDefault(): array
    {
        $definition = V1Definition::from();
        $existing = $this->findByCode(V1Definition::POLICY_CODE);

        if ($existing !== null) {
            return ['seeded' => false, 'id_policy' => (int) $existing['id_ts_allocation_policy'],
                'identity' => $definition->identity()];
        }

        $now = date('Y-m-d H:i:s');

        if (!$this->db->insert(self::TABLE, ['code' => pSQL(V1Definition::POLICY_CODE), 'is_default' => 1,
                'date_add' => $now])) {
            throw new \RuntimeException('policy_seed_failed: ' . $this->db->getMsgError());
        }

        $idPolicy = (int) $this->db->Insert_ID();

        $names = [
            'fr' => ['Solidarité V1 (par défaut)', 'La politique approuvée par le propriétaire (décisions E-A à E-E) : éligibilité, démarrage à zéro, équité, proximité, départage.'],
            'ar' => ['التضامن V1 (الافتراضية)', 'السياسة التي اعتمدها المالك (القرارات E-A إلى E-E): الأهلية، والبداية من الصفر، والعدل، والقرب، وفكّ التعادل.'],
            'en' => ['Solidarity V1 (default)', 'The policy the owner approved (decisions E-A to E-E): eligibility, cold start, fairness, nearness, tie break.'],
        ];

        foreach (\Language::getLanguages(false) as $language) {
            $iso = strtolower((string) $language['iso_code']);
            [$name, $description] = $names[$iso] ?? $names['en'];
            $this->db->insert(self::TABLE_LANG, ['id_ts_allocation_policy' => $idPolicy,
                'id_lang' => (int) $language['id_lang'], 'name' => pSQL($name), 'description' => pSQL($description)]);
        }

        $this->db->insert(self::TABLE_VERSION, [
            'id_ts_allocation_policy' => $idPolicy,
            'version_number' => 1,
            'status' => self::STATUS_PUBLISHED,
            'definition_schema' => PolicyDefinition::SCHEMA,
            'definition' => pSQL($definition->toJson(), true),
            'identity' => pSQL($definition->identity()),
            'legacy_identity' => pSQL(OperationalAllocationService::APPROVED_POLICY_IDENTITY),
            'note' => pSQL('Seeded from the frozen SOLIDARITY_V1 (ADR-344): the policy in force since P17-E4.'),
            'date_add' => $now,
            'published_at' => $now,
        ]);
        $idVersion = (int) $this->db->Insert_ID();

        $this->db->insert(self::TABLE_SCOPE, ['id_ts_allocation_policy' => $idPolicy,
            'scope_type' => self::SCOPE_ALL, 'priority' => 0, 'active' => 1, 'date_add' => $now]);

        $this->db->insert(self::TABLE_ACTIVATION, ['id_ts_allocation_policy' => $idPolicy,
            'id_ts_allocation_policy_version' => $idVersion, 'activated_at' => $now,
            'reason' => pSQL('The policy in force since P17-E4, approved by the owner (decisions E-A…E-E).')]);

        return ['seeded' => true, 'id_policy' => $idPolicy, 'identity' => $definition->identity()];
    }
}
