<?php
/**
 * TWIZA Solidarity — conversations between a partner and TWIZA (ADR-300).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EVERY PARTNER-SIDE READ TAKES THE PARTNER AS ITS FIRST ARGUMENT.      │
 * │                                                                        │
 * │  `ownThread($idPartner, $idThread)` — the thread id names a candidate  │
 * │  row, the partner id (from the resolved context, never the request)   │
 * │  is in the WHERE clause. A thread of another partner is simply not     │
 * │  found, which is the same answer as a thread that does not exist.     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * MESSAGES ARE APPEND-ONLY. There is no update and no delete of a message
 * anywhere in this class; the only row that moves is the thread's own
 * header (whose turn it is, and when it was last spoken in).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Db;
use Twiza\Solidarity\Domain\Messaging\ThreadStatus;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PartnerThreadRepository
{
    public const THREADS = 'ts_partner_thread';
    public const MESSAGES = 'ts_partner_thread_message';

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /**
     * A thread and its first message, together or not at all.
     *
     * @param array<string, mixed> $thread
     */
    public function create(array $thread, string $side, int $idCustomer, int $idEmployee, string $body, ?string $clientKey): int
    {
        $now = date('Y-m-d H:i:s');

        $this->db->execute('START TRANSACTION');

        try {
            $ok = $this->db->insert(self::THREADS, [
                'code' => pSQL($this->nextCode((string) $thread['thread_kind'])),
                'id_ts_cooperative' => (int) $thread['id_ts_cooperative'],
                'thread_kind' => pSQL((string) $thread['thread_kind']),
                'report_type' => isset($thread['report_type']) ? pSQL((string) $thread['report_type']) : null,
                'subject' => pSQL((string) $thread['subject']),
                'status' => pSQL(ThreadStatus::afterMessageFrom($side)),
                'related_type' => isset($thread['related_type']) ? pSQL((string) $thread['related_type']) : null,
                'related_id' => !empty($thread['related_id']) ? (int) $thread['related_id'] : null,
                'opened_by_side' => pSQL($side),
                'opened_by_customer' => $idCustomer > 0 ? $idCustomer : null,
                'opened_by_employee' => $idEmployee > 0 ? $idEmployee : null,
                'last_author_side' => pSQL($side),
                'last_message_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ], true);

            $id = $ok ? (int) $this->db->Insert_ID() : 0;

            if ($id < 1 || !$this->insertMessage($id, $side, $idCustomer, $idEmployee, $body, $clientKey, $now)) {
                $this->db->execute('ROLLBACK');

                return 0;
            }

            $this->db->execute('COMMIT');

            return $id;
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return 0;
        }
    }

    /**
     * One more message, and the turn passes to the other side. The thread
     * header moves only if it was still open when the message went in.
     */
    public function append(int $idThread, string $side, int $idCustomer, int $idEmployee, string $body, ?string $clientKey): bool
    {
        $now = date('Y-m-d H:i:s');

        $this->db->execute('START TRANSACTION');

        try {
            if (!$this->insertMessage($idThread, $side, $idCustomer, $idEmployee, $body, $clientKey, $now)) {
                $this->db->execute('ROLLBACK');

                return false;
            }

            $this->db->update(self::THREADS, [
                'status' => pSQL(ThreadStatus::afterMessageFrom($side)),
                'last_author_side' => pSQL($side),
                'last_message_at' => $now,
                'updated_at' => $now,
            ], '`id_ts_partner_thread` = ' . (int) $idThread
                . ' AND `status` <> \'' . pSQL(ThreadStatus::CLOSED) . '\'', 1);

            if ((int) $this->db->Affected_Rows() !== 1) {
                /* Closed between the page and the post: the message must not
                   land in a conversation nobody is reading any more. */
                $this->db->execute('ROLLBACK');

                return false;
            }

            $this->db->execute('COMMIT');

            return true;
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return false;
        }
    }

    /** TWIZA closes, and TWIZA alone. */
    public function close(int $idThread, int $idEmployee): bool
    {
        $now = date('Y-m-d H:i:s');

        $this->db->update(self::THREADS, [
            'status' => pSQL(ThreadStatus::CLOSED),
            'closed_at' => $now,
            'closed_by_employee' => $idEmployee,
            'updated_at' => $now,
        ], '`id_ts_partner_thread` = ' . (int) $idThread
            . ' AND `status` <> \'' . pSQL(ThreadStatus::CLOSED) . '\'', 1);

        return (int) $this->db->Affected_Rows() === 1;
    }

    /** Reopened, it is TWIZA's turn: reopening is TWIZA saying « not done ». */
    public function reopen(int $idThread): bool
    {
        $this->db->update(self::THREADS, [
            'status' => pSQL(ThreadStatus::AWAITING_TWIZA),
            'closed_at' => null,
            'closed_by_employee' => null,
            'updated_at' => date('Y-m-d H:i:s'),
        ], '`id_ts_partner_thread` = ' . (int) $idThread
            . ' AND `status` = \'' . pSQL(ThreadStatus::CLOSED) . '\'', 1, true);

        return (int) $this->db->Affected_Rows() === 1;
    }

    /** Whether an offer is this partner's — the only offer a report may name. */
    public function ownsOffer(int $idPartner, int $idOffer): bool
    {
        return $idPartner > 0 && (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer`
              WHERE `id_ts_cooperative_product_offer` = ' . (int) $idOffer . '
                AND `id_ts_cooperative` = ' . (int) $idPartner) > 0;
    }

    public function clientKeyUsed(string $clientKey): bool
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::MESSAGES . '`
              WHERE `client_key` = \'' . pSQL($clientKey) . '\'') > 0;
    }

    /* ═══════════════════════ The partner's side ═══════════════════════ */

    /** @return array<int, array<string, mixed>> */
    public function ownThreads(int $idPartner, string $kind, int $limit = 50): array
    {
        if ($idPartner < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT t.*, (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::MESSAGES . '` m
                           WHERE m.`id_ts_partner_thread` = t.`id_ts_partner_thread`) AS `messages`
               FROM `' . _DB_PREFIX_ . self::THREADS . '` t
              WHERE t.`id_ts_cooperative` = ' . (int) $idPartner . '
                AND t.`thread_kind` = \'' . pSQL($kind) . '\'
              ORDER BY (t.`status` = \'' . pSQL(ThreadStatus::CLOSED) . '\') ASC, t.`last_message_at` DESC
              LIMIT ' . max(1, (int) $limit));

        return is_array($rows) ? $rows : [];
    }

    /** @return array<string, mixed>|null */
    public function ownThread(int $idPartner, int $idThread): ?array
    {
        if ($idPartner < 1 || $idThread < 1) {
            return null;
        }

        $row = $this->db->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::THREADS . '`
              WHERE `id_ts_partner_thread` = ' . (int) $idThread . '
                AND `id_ts_cooperative` = ' . (int) $idPartner);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * How many conversations wait on each side, per kind — two numbers the
     * navigation and the agenda both need, from one grouped query.
     *
     * @return array<string, array<string, int>>
     */
    public function turnsOf(int $idPartner): array
    {
        $out = [];

        foreach (['message', 'report'] as $kind) {
            $out[$kind] = [ThreadStatus::AWAITING_TWIZA => 0, ThreadStatus::AWAITING_PARTNER => 0];
        }

        if ($idPartner < 1) {
            return $out;
        }

        $rows = $this->db->executeS(
            'SELECT `thread_kind`, `status`, COUNT(*) AS n FROM `' . _DB_PREFIX_ . self::THREADS . '`
              WHERE `id_ts_cooperative` = ' . (int) $idPartner . '
                AND `status` <> \'' . pSQL(ThreadStatus::CLOSED) . '\'
              GROUP BY `thread_kind`, `status`');

        foreach (is_array($rows) ? $rows : [] as $row) {
            if (isset($out[$row['thread_kind']][$row['status']])) {
                $out[$row['thread_kind']][$row['status']] = (int) $row['n'];
            }
        }

        return $out;
    }

    /**
     * The words of one thread, oldest first. Called only with a thread id a
     * scoped read has already returned.
     *
     * @return array<int, array<string, mixed>>
     */
    public function messagesOf(int $idThread): array
    {
        $rows = $this->db->executeS(
            'SELECT m.`id_ts_partner_thread_message`, m.`author_side`, m.`id_customer`, m.`id_employee`,
                    m.`body`, m.`created_at`,
                    TRIM(CONCAT(COALESCE(c.`firstname`, \'\'), \' \', COALESCE(c.`lastname`, \'\'))) AS `customer_name`,
                    TRIM(CONCAT(COALESCE(e.`firstname`, \'\'), \' \', COALESCE(e.`lastname`, \'\'))) AS `employee_name`
               FROM `' . _DB_PREFIX_ . self::MESSAGES . '` m
               LEFT JOIN `' . _DB_PREFIX_ . 'customer` c ON c.`id_customer` = m.`id_customer`
               LEFT JOIN `' . _DB_PREFIX_ . 'employee` e ON e.`id_employee` = m.`id_employee`
              WHERE m.`id_ts_partner_thread` = ' . (int) $idThread . '
              ORDER BY m.`created_at` ASC, m.`id_ts_partner_thread_message` ASC');

        return is_array($rows) ? $rows : [];
    }

    /* ═══════════════════════ TWIZA's side ═══════════════════════ */

    /**
     * The queue: what waits on TWIZA first, then the rest, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function queue(int $idLang, string $status = '', string $kind = '', int $idPartner = 0, int $limit = 200): array
    {
        $where = ['1'];

        if ($status !== '') {
            $where[] = 't.`status` = \'' . pSQL($status) . '\'';
        }

        if ($kind !== '') {
            $where[] = 't.`thread_kind` = \'' . pSQL($kind) . '\'';
        }

        if ($idPartner > 0) {
            $where[] = 't.`id_ts_cooperative` = ' . (int) $idPartner;
        }

        $rows = $this->db->executeS(
            'SELECT t.*, c.`code` AS `partner_code`, c.`partner_kind`,
                    COALESCE(NULLIF(TRIM(cl.`display_name`), \'\'), c.`legal_name`) AS `partner_name`,
                    (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::MESSAGES . '` m
                      WHERE m.`id_ts_partner_thread` = t.`id_ts_partner_thread`) AS `messages`
               FROM `' . _DB_PREFIX_ . self::THREADS . '` t
               JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c ON c.`id_ts_cooperative` = t.`id_ts_cooperative`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` cl
                      ON cl.`id_ts_cooperative` = c.`id_ts_cooperative` AND cl.`id_lang` = ' . (int) $idLang . '
              WHERE ' . implode(' AND ', $where) . '
              ORDER BY (t.`status` = \'' . pSQL(ThreadStatus::AWAITING_TWIZA) . '\') DESC, t.`last_message_at` DESC
              LIMIT ' . max(1, (int) $limit));

        return is_array($rows) ? $rows : [];
    }

    /** @return array<string, mixed>|null */
    public function find(int $idThread, int $idLang): ?array
    {
        $row = $this->db->getRow(
            'SELECT t.*, c.`code` AS `partner_code`, c.`partner_kind`,
                    COALESCE(NULLIF(TRIM(cl.`display_name`), \'\'), c.`legal_name`) AS `partner_name`
               FROM `' . _DB_PREFIX_ . self::THREADS . '` t
               JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c ON c.`id_ts_cooperative` = t.`id_ts_cooperative`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` cl
                      ON cl.`id_ts_cooperative` = c.`id_ts_cooperative` AND cl.`id_lang` = ' . (int) $idLang . '
              WHERE t.`id_ts_partner_thread` = ' . (int) $idThread);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * The partners TWIZA can write to: those with at least one person who
     * can sign in and read. A message to a partner nobody can open would sit
     * unread and look answered-for.
     *
     * @return array<int, array{id: int, name: string, members: int}>
     */
    public function reachablePartners(int $idLang): array
    {
        $rows = $this->db->executeS(
            'SELECT c.`id_ts_cooperative` AS `id`, c.`partner_kind`,
                    COALESCE(NULLIF(TRIM(cl.`display_name`), \'\'), c.`legal_name`) AS `name`,
                    COUNT(u.`id_ts_cooperative_user`) AS `members`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative` c
               JOIN `' . _DB_PREFIX_ . 'ts_cooperative_user` u
                 ON u.`id_ts_cooperative` = c.`id_ts_cooperative` AND u.`active` = 1 AND u.`revoked_at` IS NULL
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` cl
                      ON cl.`id_ts_cooperative` = c.`id_ts_cooperative` AND cl.`id_lang` = ' . (int) $idLang . '
              GROUP BY c.`id_ts_cooperative`
              ORDER BY `name` ASC');

        return is_array($rows) ? $rows : [];
    }

    /** @return array<string, int> */
    public function queueCounts(): array
    {
        $out = array_fill_keys(ThreadStatus::all(), 0);
        $rows = $this->db->executeS(
            'SELECT `status`, COUNT(*) AS n FROM `' . _DB_PREFIX_ . self::THREADS . '` GROUP BY `status`');

        foreach (is_array($rows) ? $rows : [] as $row) {
            if (isset($out[$row['status']])) {
                $out[$row['status']] = (int) $row['n'];
            }
        }

        return $out;
    }

    /* ═══════════════════════ Internals ═══════════════════════ */

    private function insertMessage(int $idThread, string $side, int $idCustomer, int $idEmployee, string $body, ?string $clientKey, string $now): bool
    {
        try {
            return (bool) $this->db->insert(self::MESSAGES, [
                'id_ts_partner_thread' => $idThread,
                'author_side' => pSQL($side),
                'id_customer' => $idCustomer > 0 ? $idCustomer : null,
                'id_employee' => $idEmployee > 0 ? $idEmployee : null,
                /* pSQL with $htmlOK: the body is plain text stored as typed,
                   and escaped where it is printed. Stripping tags here would
                   silently eat « < 5 kg » out of a partner's sentence. */
                'body' => pSQL($body, true),
                'client_key' => $clientKey !== null && $clientKey !== '' ? pSQL($clientKey) : null,
                'created_at' => $now,
            ], true);
        } catch (\Throwable $e) {
            /* The UNIQUE client key refusing a second copy lands here. */
            return false;
        }
    }

    private function nextCode(string $kind): string
    {
        return ($kind === 'report' ? 'RPT-' : 'MSG-') . date('Ymd') . '-'
            . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
    }
}
