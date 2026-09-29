<?php
/**
 * TWIZA Solidarity — the documents TWIZA gives its partners (ADR-301).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE FILE IS NEVER A URL.                                              │
 * │                                                                        │
 * │  It is stored under var/, which the web server refuses, with a random  │
 * │  name that says nothing. The partner space hands it out after asking   │
 * │  PartnerDocumentRules::mayRead() about THIS partner, this role and     │
 * │  this person — never because somebody knew a path (ADR-206).           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * A document is withdrawn, never deleted: « which charter did this partner
 * have in front of it in June » keeps an answer.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Db;
use Twiza\Solidarity\Domain\PartnerSpace\PartnerDocumentRules;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PartnerDocumentRepository
{
    public const TABLE = 'ts_partner_document';

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    public static function storageDirectory(): string
    {
        return rtrim(_PS_ROOT_DIR_, '/') . '/var/twiza-partner-documents';
    }

    /** The stored name is random and carries only the extension. */
    public static function pathOf(string $storedName): string
    {
        return self::storageDirectory() . '/' . basename($storedName);
    }

    /** @param array<string, mixed> $row */
    public function create(array $row): int
    {
        $now = date('Y-m-d H:i:s');
        $ok = $this->db->insert(self::TABLE, [
            'code' => pSQL('DOC-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6))),
            'title' => pSQL((string) $row['title']),
            'description' => ($row['description'] ?? '') === '' ? null : pSQL((string) $row['description']),
            'category' => pSQL((string) $row['category']),
            'audience' => pSQL((string) $row['audience']),
            'audience_kind' => ($row['audience_kind'] ?? '') === '' ? null : pSQL((string) $row['audience_kind']),
            'id_ts_cooperative' => (int) ($row['id_ts_cooperative'] ?? 0) > 0 ? (int) $row['id_ts_cooperative'] : null,
            'stored_name' => pSQL((string) $row['stored_name']),
            'original_name' => pSQL(mb_substr((string) $row['original_name'], 0, 160)),
            'mime_type' => pSQL((string) $row['mime_type']),
            'size_bytes' => (int) $row['size_bytes'],
            'content_sha256' => pSQL((string) $row['content_sha256']),
            'active' => 1,
            'published_by_employee' => (int) $row['published_by_employee'],
            'created_at' => $now,
            'updated_at' => $now,
        ], true);

        return $ok ? (int) $this->db->Insert_ID() : 0;
    }

    public function setActive(int $id, bool $active): bool
    {
        $this->db->update(self::TABLE, ['active' => $active ? 1 : 0, 'updated_at' => date('Y-m-d H:i:s')],
            '`id_ts_partner_document` = ' . (int) $id . ' AND `active` = ' . ($active ? 0 : 1), 1);

        return (int) $this->db->Affected_Rows() === 1;
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
            WHERE `id_ts_partner_document` = ' . (int) $id);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * The candidates for one partner — then PartnerDocumentRules::mayRead()
     * has the last word on each, including the owner-only rule.
     *
     * @return array<int, array<string, mixed>>
     */
    public function candidatesFor(int $idPartner, string $partnerKind): array
    {
        if ($idPartner < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
              WHERE `active` = 1
                AND (`audience` = \'' . PartnerDocumentRules::AUDIENCE_ALL . '\'
                  OR (`audience` = \'' . PartnerDocumentRules::AUDIENCE_KIND . '\' AND `audience_kind` = \'' . pSQL($partnerKind) . '\')
                  OR (`audience` = \'' . PartnerDocumentRules::AUDIENCE_PARTNER . '\' AND `id_ts_cooperative` = ' . (int) $idPartner . '))
              ORDER BY `category` ASC, `created_at` DESC');

        return is_array($rows) ? $rows : [];
    }

    /** @return array<int, array<string, mixed>> */
    public function all(int $idLang): array
    {
        $rows = $this->db->executeS(
            'SELECT d.*, COALESCE(NULLIF(TRIM(cl.`display_name`), \'\'), c.`legal_name`) AS `partner_name`
               FROM `' . _DB_PREFIX_ . self::TABLE . '` d
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c ON c.`id_ts_cooperative` = d.`id_ts_cooperative`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` cl
                      ON cl.`id_ts_cooperative` = c.`id_ts_cooperative` AND cl.`id_lang` = ' . (int) $idLang . '
              ORDER BY d.`active` DESC, d.`created_at` DESC');

        return is_array($rows) ? $rows : [];
    }
}
