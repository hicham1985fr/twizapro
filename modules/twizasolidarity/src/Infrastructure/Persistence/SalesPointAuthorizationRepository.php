<?php
/**
 * TWIZA Solidarity — reading and writing sales-point authorizations.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE ONLY QUESTION THAT MATTERS IS `isAuthorized()`, AND IT IS ASKED   │
 * │  ON THE REQUEST PATH. IT IS ONE INDEXED ROW LOOKUP AND IT IS MEMOISED  │
 * │  PER REQUEST — anything slower would be quietly cached somewhere worse.│
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\SalesPoint\SalesPointAuthorization;

final class SalesPointAuthorizationRepository
{
    public const TABLE = 'ts_sales_point_user';

    /** @var \Db */
    private $db;

    /**
     * Memoised decisions, shared by every instance in the request.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  STATIC, DELIBERATELY, AND IT IS A SAFETY PROPERTY.            │
     * │                                                                │
     * │  Per-instance memoisation looked tidier and was wrong: a       │
     * │  revocation would clear only the cache of the repository that  │
     * │  performed it, while a second instance held elsewhere in the   │
     * │  same request went on answering "authorized" from a memo taken │
     * │  before the access was withdrawn. That fails OPEN, which is    │
     * │  the one direction an authorization cache must never fail.     │
     * │                                                                │
     * │  Caught by the live verifier, which shared a service across a  │
     * │  grant and got a stale "no" — the harmless mirror image of the │
     * │  same bug (§42).                                               │
     * └────────────────────────────────────────────────────────────────┘
     *
     * @var array<string,bool>
     */
    private static $decisions = [];

    /** @var bool|null */
    private $tableExists;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?? \Db::getInstance();
    }

    /* ── the request-path question ────────────────────────────────────── */

    /**
     * Does a LIVE authorization exist for exactly this pair?
     *
     * Reads the generated `active_pair_key`, which is the same expression the
     * unique index is built over — so the question asked here and the rule the
     * database enforces cannot drift apart.
     */
    public function isAuthorized(int $employeeId, int $salesPointId): bool
    {
        if ($employeeId <= 0 || $salesPointId <= 0 || !$this->tableExists()) {
            return false;
        }

        $key = $employeeId . ':' . $salesPointId;

        if (array_key_exists($key, self::$decisions)) {
            return self::$decisions[$key];
        }

        $found = (bool) $this->db->getValue(
            'SELECT `id_ts_sales_point_user` FROM `' . _DB_PREFIX_ . self::TABLE . '`
              WHERE `active_pair_key` = \'' . pSQL($key) . '\'');

        return self::$decisions[$key] = $found;
    }

    /**
     * Every point this employee may operate, live only.
     *
     * @return int[] sales point ids
     */
    public function pointsFor(int $employeeId): array
    {
        if ($employeeId <= 0 || !$this->tableExists()) {
            return [];
        }

        $ids = [];

        foreach ((array) $this->db->executeS(
            'SELECT `id_ts_sales_point` FROM `' . _DB_PREFIX_ . self::TABLE . '`
              WHERE `id_employee` = ' . $employeeId . '
                AND `active_pair_key` IS NOT NULL
              ORDER BY `id_ts_sales_point` ASC') as $row) {
            $ids[] = (int) $row['id_ts_sales_point'];
        }

        return $ids;
    }

    /**
     * Every employee who may operate this point, live only.
     *
     * @return int[] employee ids
     */
    public function employeesFor(int $salesPointId): array
    {
        if ($salesPointId <= 0 || !$this->tableExists()) {
            return [];
        }

        $ids = [];

        foreach ((array) $this->db->executeS(
            'SELECT `id_employee` FROM `' . _DB_PREFIX_ . self::TABLE . '`
              WHERE `id_ts_sales_point` = ' . $salesPointId . '
                AND `active_pair_key` IS NOT NULL
              ORDER BY `id_employee` ASC') as $row) {
            $ids[] = (int) $row['id_employee'];
        }

        return $ids;
    }

    /**
     * The live authorizations at one point, with a name beside each.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  ONLY A NAME IS JOINED.                                        │
     * │                                                                │
     * │  An authorization screen has no business printing somebody's   │
     * │  email, their profile or their last login, so this selects     │
     * │  neither. `employeesFor()` above returns bare ids and is what  │
     * │  a policy asks; this is what a SCREEN asks, and the difference │
     * │  between the two is exactly the name.                          │
     * └────────────────────────────────────────────────────────────────┘
     *
     * @return array<int,array<string,mixed>>
     */
    public function operatorsFor(int $salesPointId): array
    {
        if ($salesPointId <= 0 || !$this->tableExists()) {
            return [];
        }

        return (array) $this->db->executeS(
            'SELECT a.`id_employee`, a.`granted_at`, a.`granted_by_employee`, a.`note`,
                    CONCAT(e.`firstname`, \' \', e.`lastname`) AS `who`,
                    CONCAT(g.`firstname`, \' \', g.`lastname`) AS `granted_by`
               FROM `' . _DB_PREFIX_ . self::TABLE . '` a
               LEFT JOIN `' . _DB_PREFIX_ . 'employee` e ON e.`id_employee` = a.`id_employee`
               LEFT JOIN `' . _DB_PREFIX_ . 'employee` g ON g.`id_employee` = a.`granted_by_employee`
              WHERE a.`id_ts_sales_point` = ' . (int) $salesPointId . '
                AND a.`revoked_at` IS NULL
              ORDER BY a.`granted_at` ASC'
        );
    }

    /**
     * Employees who could be granted this point.
     *
     * The active ones who are not already authorized here — offering somebody
     * who already has it produces a refusal the reader could have been spared.
     *
     * @return array<int,array<string,mixed>>
     */
    public function grantCandidatesFor(int $salesPointId): array
    {
        if ($salesPointId <= 0 || !$this->tableExists()) {
            return [];
        }

        return (array) $this->db->executeS(
            'SELECT e.`id_employee`, CONCAT(e.`firstname`, \' \', e.`lastname`) AS `who`
               FROM `' . _DB_PREFIX_ . 'employee` e
              WHERE e.`active` = 1
                AND NOT EXISTS (
                    SELECT 1 FROM `' . _DB_PREFIX_ . self::TABLE . '` a
                     WHERE a.`id_employee` = e.`id_employee`
                       AND a.`id_ts_sales_point` = ' . (int) $salesPointId . '
                       AND a.`revoked_at` IS NULL)
              ORDER BY e.`firstname` ASC, e.`lastname` ASC'
        );
    }

    /**
     * The whole history for a pair, newest first — grants and revocations.
     *
     * @return array<int,array<string,mixed>>
     */
    public function history(int $employeeId, int $salesPointId): array
    {
        if (!$this->tableExists()) {
            return [];
        }

        return (array) $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
              WHERE `id_employee` = ' . (int) $employeeId . '
                AND `id_ts_sales_point` = ' . (int) $salesPointId . '
              ORDER BY `id_ts_sales_point_user` DESC');
    }

    /* ── writes ───────────────────────────────────────────────────────── */

    /**
     * Record a grant.
     *
     * Returns 0 when the database refuses it — which is the case that matters:
     * a second live grant for the same pair collides with the unique index
     * over `active_pair_key`, and that refusal is the enforcement, not a bug
     * to be worked around.
     */
    public function grant(
        int $employeeId,
        int $salesPointId,
        int $grantedByEmployee,
        string $note = ''
    ): int {
        if (!$this->tableExists()) {
            return 0;
        }

        $now = date('Y-m-d H:i:s');

        /* THE REVOCATION COLUMNS ARE OMITTED, NOT PASSED AS NULL.
           `Db::insert()`'s `$null_values` flag means "write an EMPTY value as
           NULL", not "allow NULLs" — so passing `revoke_reason => ''` with the
           flag on turns a NOT NULL column into a 1048, and passing
           `revoked_at => null` with it off writes the string ''. Neither is
           what a fresh grant means. Letting the DDL's defaults apply says it
           once, in the schema, where the next reader will look. */
        /* THE COLLISION IS THE ENFORCEMENT, SO IT IS CAUGHT HERE AND NOWHERE
           ELSE. A second live grant for the same pair hits the unique index
           over `active_pair_key`, and PrestaShop's PDO layer raises rather
           than returning false. Letting that escape would make every caller
           learn about index names to ask a question the repository already
           answers: 0 means "not granted". */
        try {
            $done = $this->db->insert(self::TABLE, [
                'id_employee' => $employeeId,
                'id_ts_sales_point' => $salesPointId,
                'active' => 1,
                'granted_by_employee' => $grantedByEmployee,
                'granted_at' => $now,
                'note' => $note,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (\Throwable $e) {
            return 0;
        }

        if (!$done) {
            return 0;
        }

        unset(self::$decisions[$employeeId . ':' . $salesPointId]);

        return (int) $this->db->Insert_ID();
    }

    /**
     * Withdraw the live grant for a pair.
     *
     * Updates the live row rather than inserting a tombstone: the row IS the
     * grant, and stamping it is what turns it into a record of access that
     * existed between two dates. The generated key becomes NULL in the same
     * statement, which is what frees the pair for a future grant.
     */
    public function revoke(
        int $employeeId,
        int $salesPointId,
        int $revokedByEmployee,
        string $reason = ''
    ): bool {
        if (!$this->tableExists()) {
            return false;
        }

        $now = date('Y-m-d H:i:s');

        $done = (bool) $this->db->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE . '`
                SET `active` = 0,
                    `revoked_at` = \'' . pSQL($now) . '\',
                    `revoked_by_employee` = ' . (int) $revokedByEmployee . ',
                    `revoke_reason` = \'' . pSQL($reason) . '\',
                    `updated_at` = \'' . pSQL($now) . '\'
              WHERE `active_pair_key` = \'' . pSQL($employeeId . ':' . $salesPointId) . '\'');

        /* §42 — a revocation takes effect on the very next question, including
           one asked later in the request that performed it. */
        unset(self::$decisions[$employeeId . ':' . $salesPointId]);

        return $done;
    }

    /** Drop every memoised decision. For tests and long-running processes. */
    public function forget(): void
    {
        self::$decisions = [];
    }

    /* ── counts, for the admin surface and diagnostics ────────────────── */

    public function countLive(): int
    {
        return $this->tableExists()
            ? (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . '`
                 WHERE `active_pair_key` IS NOT NULL')
            : 0;
    }

    public function countAll(): int
    {
        return $this->tableExists()
            ? (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . '`')
            : 0;
    }

    public function tableExists(): bool
    {
        if ($this->tableExists !== null) {
            return $this->tableExists;
        }

        return $this->tableExists = (bool) $this->db->getValue(
            'SELECT COUNT(*) FROM information_schema.`TABLES`
              WHERE `TABLE_SCHEMA` = DATABASE()
                AND `TABLE_NAME` = \'' . pSQL(_DB_PREFIX_ . self::TABLE) . '\'');
    }

    /** The contract version this repository reads and writes. */
    public function contractVersion(): string
    {
        return SalesPointAuthorization::VERSION;
    }
}
