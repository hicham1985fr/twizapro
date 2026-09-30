<?php
/**
 * TWIZA Solidarity — a référenceur's producer files (ADR-305).
 *
 * Every read a référenceur makes carries it in the WHERE clause, so another
 * référenceur's file is « not found », the same answer as one that does not
 * exist. Every status change is guarded by the status it was read in, so two
 * decisions on one file cannot both succeed.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Db;
use Twiza\Solidarity\Domain\Referral\ReferralRules;
use Twiza\Solidarity\Domain\Referral\ReferralStatus;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class ReferralSubmissionRepository
{
    public const TABLE = 'ts_referral_submission';

    /** create() answers these instead of an id */
    public const OPEN_ALREADY = -1;
    public const CLIENT_KEY_USED = -2;

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /**
     * @param array<string, mixed> $row already validated and normalised
     *
     * @return int the new id, OPEN_ALREADY, CLIENT_KEY_USED, or 0
     */
    public function create(array $row): int
    {
        $now = date('Y-m-d H:i:s');

        try {
            $ok = $this->db->insert(self::TABLE, [
                'code' => pSQL($this->nextCode()),
                'id_ts_cooperative' => (int) $row['id_ts_cooperative'],
                'status' => ReferralStatus::SUBMITTED,
                'purpose' => pSQL((string) ($row['purpose'] ?? ReferralRules::PURPOSE_REFERRAL)),
                'producer_name' => pSQL((string) $row['producer_name']),
                'producer_kind' => pSQL((string) $row['producer_kind']),
                'craft' => pSQL((string) $row['craft']),
                'locality' => pSQL((string) $row['locality']),
                'phone' => pSQL((string) $row['phone']),
                'phone_normalised' => pSQL((string) $row['phone_normalised']),
                'place_key' => pSQL((string) $row['place_key']),
                'contact_name' => ($row['contact_name'] ?? '') === '' ? null : pSQL((string) $row['contact_name']),
                'note' => ($row['note'] ?? '') === '' ? null : pSQL((string) $row['note'], true),
                'consent_confirmed_at' => $now,
                'no_promise_confirmed_at' => $now,
                'duplicate_suspected' => empty($row['duplicate_hint']) ? 0 : 1,
                'duplicate_hint' => empty($row['duplicate_hint']) ? null : pSQL((string) $row['duplicate_hint']),
                'submitted_by_customer' => (int) $row['submitted_by_customer'],
                'submitted_at' => $now,
                'client_key' => pSQL((string) $row['client_key']),
                'updated_at' => $now,
            ], true);
        } catch (\Throwable $e) {
            return $this->duplicateAnswer($e->getMessage());
        }

        if ($ok === false) {
            return $this->duplicateAnswer((string) $this->db->getMsgError());
        }

        return (int) $this->db->Insert_ID();
    }

    public function clientKeyUsed(string $key): bool
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `client_key` = \'' . pSQL($key) . '\'') > 0;
    }

    /** @return array<int, array<string, mixed>> one référenceur's files, newest first */
    public function listForReferrer(int $idReferrer, int $limit = 100): array
    {
        return $this->rows('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `id_ts_cooperative` = ' . (int) $idReferrer . '
             ORDER BY `submitted_at` DESC, `id_ts_referral_submission` DESC
             LIMIT ' . max(1, min(500, $limit)));
    }

    /** @return array<string, int> status => count, for one référenceur */
    public function countsForReferrer(int $idReferrer): array
    {
        $out = [];

        foreach ($this->rows('SELECT `status`, COUNT(*) AS `n` FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `id_ts_cooperative` = ' . (int) $idReferrer . ' GROUP BY `status`') as $row) {
            $out[(string) $row['status']] = (int) $row['n'];
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    public function findForReferrer(int $idReferrer, int $id): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `id_ts_referral_submission` = ' . (int) $id . '
               AND `id_ts_cooperative` = ' . (int) $idReferrer);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** @return array<string, mixed>|null any file, for an employee — with the référenceur's name */
    public function find(int $id): ?array
    {
        $rows = $this->rows($this->reviewSelect() . ' WHERE r.`id_ts_referral_submission` = ' . (int) $id);

        return $rows[0] ?? null;
    }

    /**
     * The employee's queue: open files first (oldest first, the fair order),
     * then the latest decided ones.
     *
     * @return array<int, array<string, mixed>>
     */
    public function queue(int $limit = 200): array
    {
        return $this->rows($this->reviewSelect() . '
             ORDER BY r.`status` IN (\'' . implode('\', \'', ReferralStatus::open()) . '\') DESC,
                      CASE WHEN r.`status` IN (\'' . implode('\', \'', ReferralStatus::open()) . '\')
                           THEN r.`submitted_at` END ASC,
                      r.`updated_at` DESC
             LIMIT ' . max(1, min(500, $limit)));
    }

    public function openCount(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `status` IN (\'' . implode('\', \'', ReferralStatus::open()) . '\')');
    }

    /**
     * Move a file between states, guarded by the state it was read in (and,
     * for the référenceur's own withdraw, by its owner).
     *
     * @param array<string, mixed> $extra
     */
    public function transition(int $id, string $from, string $to, array $extra = [], int $idReferrer = 0): bool
    {
        $set = ['status' => pSQL($to), 'updated_at' => date('Y-m-d H:i:s')];

        foreach ($extra as $column => $value) {
            $set[$column] = $value === null ? null : (is_int($value) ? $value : pSQL((string) $value));
        }

        $this->db->update(self::TABLE, $set,
            '`id_ts_referral_submission` = ' . (int) $id . ' AND `status` = \'' . pSQL($from) . '\''
            . ($idReferrer > 0 ? ' AND `id_ts_cooperative` = ' . (int) $idReferrer : ''), 1, true);

        return $this->db->Affected_Rows() === 1;
    }

    /**
     * Is this producer already known? The phone and the name are compared
     * with every partner; the phone and the name-in-its-place with every
     * other file not withdrawn. The first match is named for the employee —
     * never for the référenceur.
     */
    public function duplicateHint(string $phoneNormalised, string $producerName, string $placeKey, int $excludeId = 0): string
    {
        $nameKey = ReferralRules::nameKey($producerName);

        foreach ($this->rows('SELECT `id_ts_cooperative`, `phone`, `legal_name`, `display_name_fallback`
             FROM `' . _DB_PREFIX_ . 'ts_cooperative`') as $partner) {
            if ($phoneNormalised !== '' && ReferralRules::normalisePhone((string) $partner['phone']) === $phoneNormalised) {
                return 'partner:' . (int) $partner['id_ts_cooperative'] . ':phone';
            }

            if ($nameKey !== '' && ($nameKey === ReferralRules::nameKey((string) $partner['legal_name'])
                    || $nameKey === ReferralRules::nameKey((string) $partner['display_name_fallback']))) {
                return 'partner:' . (int) $partner['id_ts_cooperative'] . ':name';
            }
        }

        $file = $this->db->getRow('SELECT `code`, `phone_normalised` = \'' . pSQL($phoneNormalised) . '\' AS `by_phone`
             FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `status` <> \'' . ReferralStatus::WITHDRAWN . '\'
               AND `id_ts_referral_submission` <> ' . (int) $excludeId . '
               AND (`phone_normalised` = \'' . pSQL($phoneNormalised) . '\' OR `place_key` = \'' . pSQL($placeKey) . '\')
             ORDER BY `id_ts_referral_submission` ASC');

        if (is_array($file) && $file !== []) {
            return 'file:' . (string) $file['code'] . ((int) $file['by_phone'] === 1 ? ':phone' : ':place');
        }

        return '';
    }

    /** « CODE — legal name » of a partner, for the employee reading a match. */
    public function partnerLabel(int $idPartner): string
    {
        return (string) $this->db->getValue('SELECT CONCAT(`code`, \' — \', `legal_name`) FROM `' . _DB_PREFIX_ . 'ts_cooperative`
             WHERE `id_ts_cooperative` = ' . (int) $idPartner);
    }

    private function reviewSelect(): string
    {
        return 'SELECT r.*, COALESCE(NULLIF(TRIM(c.`display_name_fallback`), \'\'), c.`legal_name`) AS `referrer_name`,
                       c.`code` AS `referrer_code`
                  FROM `' . _DB_PREFIX_ . self::TABLE . '` r
                  JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c ON c.`id_ts_cooperative` = r.`id_ts_cooperative`';
    }

    private function duplicateAnswer(string $message): int
    {
        if (stripos($message, 'uq_ts_referral_open_phone') !== false) {
            return self::OPEN_ALREADY;
        }

        if (stripos($message, 'uq_ts_referral_client') !== false) {
            return self::CLIENT_KEY_USED;
        }

        return 0;
    }

    private function nextCode(): string
    {
        do {
            $code = 'REF-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        } while ((int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `code` = \'' . pSQL($code) . '\'') > 0);

        return $code;
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(string $sql): array
    {
        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }
}
