<?php
/**
 * TWIZA Allocation — TWIZA's factors and their values per partner (ADR-344 step 3).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EVERY VALUE CHANGE IS LOGGED, AND A CODE NEVER CHANGES.               │
 * │                                                                        │
 * │  A value can move what an active policy decides, so each change is a   │
 * │  row in ts_allocation_factor_value_log: who, which partner, from what, │
 * │  to what, when. The code and the type are fixed at creation — a        │
 * │  published policy names a factor by its code, and must never come to   │
 * │  mean another one.                                                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Infrastructure\Persistence;

use Twiza\Allocation\Domain\Policy\Builder\CriterionCatalogue;
use Twiza\Allocation\Domain\Policy\Builder\FactorRules;
use Twiza\Allocation\Domain\Policy\Builder\PolicyContext;

final class FactorRepository
{
    public const TABLE = 'ts_allocation_factor';
    public const TABLE_LANG = 'ts_allocation_factor_lang';
    public const TABLE_VALUE = 'ts_allocation_factor_value';
    public const TABLE_LOG = 'ts_allocation_factor_value_log';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /** @return array<int, array<string, mixed>> every factor, with its name in this language and how many partners hold a value */
    public function all(int $idLang): array
    {
        return (array) $this->db->executeS('SELECT f.*, l.`name`, l.`description`,
                (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_VALUE . '` v
                  WHERE v.`id_ts_allocation_factor` = f.`id_ts_allocation_factor`) AS `values_count`
            FROM `' . _DB_PREFIX_ . self::TABLE . '` f
            LEFT JOIN `' . _DB_PREFIX_ . self::TABLE_LANG . '` l
                ON l.`id_ts_allocation_factor` = f.`id_ts_allocation_factor` AND l.`id_lang` = ' . (int) $idLang . '
            ORDER BY f.`active` DESC, l.`name` ASC, f.`id_ts_allocation_factor` ASC');
    }

    /** @return array<string, mixed>|null the factor, with `names` and `descriptions` by language */
    public function get(int $id): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
            WHERE `id_ts_allocation_factor` = ' . (int) $id);

        if (!is_array($row) || $row === []) {
            return null;
        }

        $row['names'] = [];
        $row['descriptions'] = [];

        foreach ((array) $this->db->executeS('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_LANG . '`
                WHERE `id_ts_allocation_factor` = ' . (int) $id) as $l) {
            $row['names'][(int) $l['id_lang']] = (string) $l['name'];
            $row['descriptions'][(int) $l['id_lang']] = (string) $l['description'];
        }

        return $row;
    }

    public function codeExists(string $code): bool
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . '`
            WHERE `code` = \'' . pSQL($code) . '\'') > 0;
    }

    /**
     * @param array<int, string> $names        by id_lang
     * @param array<int, string> $descriptions by id_lang
     *
     * @return int the new factor's id
     */
    public function create(string $code, string $type, ?string $default, ?string $min, ?string $max,
                           array $names, array $descriptions, int $idEmployee): int
    {
        $ok = $this->db->insert(self::TABLE, [
            'code' => pSQL($code),
            'value_type' => pSQL($type),
            'default_value' => $default === null ? null : pSQL($default),
            'min_value' => $min === null ? null : (float) $min,
            'max_value' => $max === null ? null : (float) $max,
            'active' => 1,
            'created_by_employee' => $idEmployee > 0 ? $idEmployee : null,
            'date_add' => date('Y-m-d H:i:s'),
        ], true);

        if (!$ok) {
            throw new \RuntimeException('factor_not_saved: ' . $this->db->getMsgError());
        }

        $id = (int) $this->db->Insert_ID();
        $this->saveTexts($id, $names, $descriptions);

        return $id;
    }

    /**
     * The code and the type are not here: they never change.
     *
     * @param array<int, string> $names
     * @param array<int, string> $descriptions
     */
    public function update(int $id, ?string $default, ?string $min, ?string $max, bool $active, array $names, array $descriptions): void
    {
        $this->db->update(self::TABLE, [
            'default_value' => $default === null ? null : pSQL($default),
            'min_value' => $min === null ? null : (float) $min,
            'max_value' => $max === null ? null : (float) $max,
            'active' => $active ? 1 : 0,
        ], '`id_ts_allocation_factor` = ' . (int) $id, 0, true);

        $this->saveTexts($id, $names, $descriptions);
    }

    /** @return array<int, string> partner id => stored value */
    public function values(int $idFactor): array
    {
        $out = [];

        foreach ((array) $this->db->executeS('SELECT `id_ts_cooperative`, `value` FROM `' . _DB_PREFIX_ . self::TABLE_VALUE . '`
                WHERE `id_ts_allocation_factor` = ' . (int) $idFactor) as $row) {
            $out[(int) $row['id_ts_cooperative']] = (string) $row['value'];
        }

        return $out;
    }

    /**
     * Set, change or clear values. NULL clears a partner's value. Only what
     * actually changes is written — and logged.
     *
     * @param array<int, ?string> $values partner id => normalised value or NULL
     *
     * @return int how many values changed
     */
    public function setValues(int $idFactor, array $values, int $idEmployee): int
    {
        $current = $this->values($idFactor);
        $now = date('Y-m-d H:i:s');
        $changed = 0;

        foreach ($values as $idPartner => $value) {
            $idPartner = (int) $idPartner;
            $old = $current[$idPartner] ?? null;

            if ($old === $value || $idPartner < 1) {
                continue;
            }

            if ($value === null) {
                $this->db->delete(self::TABLE_VALUE, '`id_ts_allocation_factor` = ' . (int) $idFactor
                    . ' AND `id_ts_cooperative` = ' . $idPartner);
            } elseif ($old === null) {
                $this->db->insert(self::TABLE_VALUE, ['id_ts_allocation_factor' => $idFactor, 'id_ts_cooperative' => $idPartner,
                    'value' => pSQL($value), 'updated_by_employee' => $idEmployee > 0 ? $idEmployee : null, 'date_upd' => $now], true);
            } else {
                $this->db->update(self::TABLE_VALUE, ['value' => pSQL($value),
                    'updated_by_employee' => $idEmployee > 0 ? $idEmployee : null, 'date_upd' => $now],
                    '`id_ts_allocation_factor` = ' . (int) $idFactor . ' AND `id_ts_cooperative` = ' . $idPartner, 0, true);
            }

            $this->db->insert(self::TABLE_LOG, ['id_ts_allocation_factor' => $idFactor, 'id_ts_cooperative' => $idPartner,
                'old_value' => $old === null ? null : pSQL($old), 'new_value' => $value === null ? null : pSQL($value),
                'id_employee' => $idEmployee > 0 ? $idEmployee : null, 'date_add' => $now], true);
            ++$changed;
        }

        return $changed;
    }

    /** @return array<int, array<string, mixed>> the latest changes to one factor's values, newest first */
    public function log(int $idFactor, int $limit = 20): array
    {
        return (array) $this->db->executeS('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_LOG . '`
            WHERE `id_ts_allocation_factor` = ' . (int) $idFactor . '
            ORDER BY `id_ts_allocation_factor_value_log` DESC LIMIT ' . max(1, min(200, $limit)));
    }

    /**
     * What a policy may read: every ACTIVE factor, for every partner given —
     * its own value, else the factor's default, else nothing (the step's rule
     * for unknown values decides).
     *
     * @param int[] $partnerIds
     */
    public function context(array $partnerIds): PolicyContext
    {
        $out = [];
        $factors = (array) $this->db->executeS('SELECT `id_ts_allocation_factor`, `code`, `default_value`
            FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE `active` = 1');

        foreach ($factors as $f) {
            $criterion = CriterionCatalogue::FACTOR_PREFIX . $f['code'];
            $values = $this->values((int) $f['id_ts_allocation_factor']);

            foreach ($partnerIds as $id) {
                $v = $values[(int) $id] ?? $f['default_value'];

                if ($v !== null && $v !== '') {
                    $out[$criterion][(string) $id] = (float) $v;
                }
            }
        }

        return new PolicyContext($out);
    }

    /** @param array<int, string> $names @param array<int, string> $descriptions */
    private function saveTexts(int $id, array $names, array $descriptions): void
    {
        foreach ($names as $idLang => $name) {
            $this->db->delete(self::TABLE_LANG, '`id_ts_allocation_factor` = ' . (int) $id . ' AND `id_lang` = ' . (int) $idLang);
            $this->db->insert(self::TABLE_LANG, ['id_ts_allocation_factor' => (int) $id, 'id_lang' => (int) $idLang,
                'name' => pSQL(trim((string) $name)), 'description' => pSQL(trim((string) ($descriptions[$idLang] ?? '')))]);
        }
    }

    /** Whether FactorRules accepts this value for this factor row. */
    public static function accepts(array $factor, string $value): ?string
    {
        return FactorRules::valueError((string) $factor['value_type'], $value,
            $factor['min_value'] === null ? null : (string) $factor['min_value'],
            $factor['max_value'] === null ? null : (string) $factor['max_value']);
    }
}
