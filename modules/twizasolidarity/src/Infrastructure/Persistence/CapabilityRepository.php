<?php
/**
 * TWIZA Solidarity — where a DEVIATION from marketplace terms is written down.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SPARSE. A cooperative with no row is on marketplace default, and that │
 * │  is the overwhelmingly common case (ADR-230).                          │
 * │                                                                        │
 * │  THERE IS NO METHOD A COOPERATIVE COULD CALL. Every writer takes an    │
 * │  EMPLOYEE id and refuses without one — capability administration is    │
 * │  TWIZA's, and the class cannot express the alternative (ADR-231).      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Capability\CapabilityOverride;
use Twiza\Solidarity\Domain\Capability\MarketplaceCapability;

final class CapabilityRepository
{
    public const TABLE = 'ts_cooperative_capability';

    /** @var \Db */
    private $db;

    /**
     * Request-local cache, keyed by cooperative.
     *
     * Authorization asks this question several times per request, and one
     * query per capability would be an N+1 on the hot path. It is per-request
     * and never persisted, so an override an employee sets is visible on the
     * very next request rather than after a cache expiry nobody can predict.
     *
     * @var array<int, array<string, string>>
     */
    private static $cache = [];

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /** Called by tests and by the employee writer, so a stale read is impossible. */
    public static function forgetCache(?int $idCooperative = null): void
    {
        if ($idCooperative === null) {
            self::$cache = [];

            return;
        }

        unset(self::$cache[$idCooperative]);
    }

    public function tableExists(): bool
    {
        try {
            $rows = $this->db->executeS('SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . self::TABLE) . '\'');

            return is_array($rows) && $rows !== [];
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Every override this cooperative has, in ONE query.
     *
     * @return array<string, string> capability → enable|disable
     */
    public function overridesFor(int $idCooperative): array
    {
        if ($idCooperative <= 0) {
            return [];
        }

        if (array_key_exists($idCooperative, self::$cache)) {
            return self::$cache[$idCooperative];
        }

        $out = [];

        try {
            $rows = $this->db->executeS(
                'SELECT `capability`, `override_state`
                 FROM `' . _DB_PREFIX_ . self::TABLE . '`
                 WHERE `id_ts_cooperative` = ' . (int) $idCooperative
            );

            foreach ((array) $rows as $row) {
                $out[(string) $row['capability']] = (string) $row['override_state'];
            }
        } catch (\Throwable $e) {
            /* A missing table means "no deviations", which is the correct
               answer on an installation that has not upgraded yet — and it
               fails CLOSED, because an absent override means the default. */
            $out = [];
        }

        self::$cache[$idCooperative] = $out;

        return $out;
    }

    public function overrideFor(int $idCooperative, string $capability): ?string
    {
        $all = $this->overridesFor($idCooperative);

        return $all[$capability] ?? null;
    }

    /**
     * Set or clear one override. EMPLOYEE ONLY.
     *
     * @return array{ok: bool, reason: string, previous: string}
     */
    public function setOverride(
        int $idCooperative,
        string $capability,
        string $state,
        int $idEmployee,
        ?string $reason = null
    ): array {
        $previous = $this->overrideFor($idCooperative, $capability) ?? CapabilityOverride::DEFAULT_STATE;

        if ($idCooperative <= 0) {
            return ['ok' => false, 'reason' => 'no_cooperative', 'previous' => $previous];
        }

        /* NO EMPLOYEE, NO GRANT. Not a nullable column and not an optional
           argument — an override nobody is accountable for is exactly the
           thing this table exists to prevent. */
        if ($idEmployee <= 0) {
            return ['ok' => false, 'reason' => 'no_employee', 'previous' => $previous];
        }

        if (!MarketplaceCapability::isKnown($capability)) {
            return ['ok' => false, 'reason' => 'unknown_capability', 'previous' => $previous];
        }

        if (!CapabilityOverride::isValid($state)) {
            return ['ok' => false, 'reason' => 'invalid_state', 'previous' => $previous];
        }

        /* THE INVARIANT THIS LAYER EXISTS FOR. An employee may extend a
           cooperative's permissions; they may not extend them into TWIZA's
           own authority (ADR-231). */
        if ($state === CapabilityOverride::ENABLE
            && !MarketplaceCapability::isDelegable($capability)) {
            return ['ok' => false, 'reason' => 'capability_not_delegable', 'previous' => $previous];
        }

        $now = date('Y-m-d H:i:s');

        try {
            if ($state === CapabilityOverride::DEFAULT_STATE) {
                /* RESET IS A DELETE. Storing "default" would make a
                   deliberately reset cooperative indistinguishable from one
                   that was never touched. */
                $this->db->execute(
                    'DELETE FROM `' . _DB_PREFIX_ . self::TABLE . '`
                     WHERE `id_ts_cooperative` = ' . (int) $idCooperative . '
                       AND `capability` = \'' . pSQL($capability) . '\''
                );
                self::forgetCache($idCooperative);

                return ['ok' => true, 'reason' => '', 'previous' => $previous];
            }

            $existing = $this->db->getValue(
                'SELECT `id_ts_cooperative_capability` FROM `' . _DB_PREFIX_ . self::TABLE . '`
                 WHERE `id_ts_cooperative` = ' . (int) $idCooperative . '
                   AND `capability` = \'' . pSQL($capability) . '\''
            );

            $data = [
                'override_state' => pSQL($state),
                'granted_by_employee' => (int) $idEmployee,
                'reason' => $reason === null || trim($reason) === '' ? null : pSQL(trim($reason)),
                'updated_at' => $now,
            ];

            if ($existing) {
                $ok = $this->db->update(self::TABLE, $data,
                    '`id_ts_cooperative_capability` = ' . (int) $existing, 0, true);
            } else {
                $data['id_ts_cooperative'] = (int) $idCooperative;
                $data['capability'] = pSQL($capability);
                $data['created_at'] = $now;
                $ok = $this->db->insert(self::TABLE, $data, true);
            }

            self::forgetCache($idCooperative);

            return ['ok' => (bool) $ok, 'reason' => $ok ? '' : 'write_failed', 'previous' => $previous];
        } catch (\Throwable $e) {
            self::forgetCache($idCooperative);

            return ['ok' => false, 'reason' => 'exception', 'previous' => $previous];
        }
    }

    /** @return array<int, array<string, mixed>> */
    public function listFor(int $idCooperative): array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `id_ts_cooperative` = ' . (int) $idCooperative . '
             ORDER BY `capability` ASC'
        );

        return is_array($rows) ? $rows : [];
    }
}
