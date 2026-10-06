<?php
/**
 * TWIZA Keywords — reading and writing the decisions of CPS §16-2 (moved from
 * twizasolidarity, tables and rows kept).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT READS THREE PLACES AND OWNS TWO OF THEM.                            │
 * │                                                                        │
 * │  Owned: `ts_taxonomy_word` (is this word inheritable) and               │
 * │  `ts_taxonomy_exclusion` (R8 — this product does not take this word).   │
 * │                                                                        │
 * │  Read only: `ps_tag` and `ps_product_tag`, for the two flags that are   │
 * │  MEASURED rather than stored — `searchable` and `language`. Nothing     │
 * │  here writes a tag: KeywordEngine does, and a second writer             │
 * │  would be a second answer to what a product carries.                   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Keywords\Infrastructure;

use Db;
use Twiza\Keywords\Domain\KeywordPolicy;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class DecisionRepository
{
    public const TABLE_WORD = 'ts_taxonomy_word';
    public const TABLE_EXCLUSION = 'ts_taxonomy_exclusion';

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /**
     * Every stored decision: normalised word => inheritable.
     *
     * The shape the inheritance engine wants, and the only shape it wants: a
     * lookup it can consult per word without a query.
     *
     * @return array<string, bool>
     */
    public function inheritDecisions(): array
    {
        $rows = $this->db->executeS(
            'SELECT `word`, `inheritable` FROM `' . _DB_PREFIX_ . self::TABLE_WORD . '`');

        $out = [];

        if (is_array($rows)) {
            foreach ($rows as $row) {
                $out[(string) $row['word']] = (bool) (int) $row['inheritable'];
            }
        }

        return $out;
    }

    /**
     * How many words are REFUSED right now.
     *
     * Not `count(inheritDecisions())`: since a decision is never deleted, a
     * word refused and later allowed again keeps its row with `inheritable = 1`.
     * Counting rows would report a refusal that was lifted, which is the one
     * number on this screen somebody would act on.
     */
    public function refusalsInForce(): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_WORD . '`
              WHERE `inheritable` = 0');
    }
    /**
     * R8 — id_product => [normalised word => true].
     *
     * @return array<int, array<string, bool>>
     */
    public function exclusions(): array
    {
        /* LIVE ONLY. A revoked exclusion stays in the table as the record
           that somebody once refused the word, and must not still refuse it. */
        $rows = $this->db->executeS(
            'SELECT `id_product`, `word` FROM `' . _DB_PREFIX_ . self::TABLE_EXCLUSION . '`
              WHERE `revoked_at` IS NULL');

        $out = [];

        if (is_array($rows)) {
            foreach ($rows as $row) {
                $out[(int) $row['id_product']][(string) $row['word']] = true;
            }
        }

        return $out;
    }

    /**
     * Record this word's inheritable decision.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  NO DELETE, AND GUARD 9 IS WHY.                                     │
     * │                                                                    │
     * │  The first version removed the row to mean « inheritable again »,   │
     * │  which reads well and erases the record that anybody ever decided   │
     * │  otherwise. Guard 9 allows a DELETE only for a current-state         │
     * │  declaration whose history lives in `ts_ssp_audit_event`, and this   │
     * │  has no such twin.                                                  │
     * │                                                                    │
     * │  So allowing a word again UPDATES the row to `inheritable = 1` with  │
     * │  the employee and the date. The row that says « somebody decided     │
     * │  this, then changed their mind » survives, and the screen counts     │
     * │  refusals IN FORCE rather than rows.                                │
     * └────────────────────────────────────────────────────────────────────┘
     */
    public function setInheritable(string $word, bool $inheritable, int $idEmployee, string $note = ''): bool
    {
        $key = KeywordPolicy::normalise($word);

        if ($key === '') {
            return false;
        }

        $table = _DB_PREFIX_ . self::TABLE_WORD;
        $now = date('Y-m-d H:i:s');

        $exists = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . $table . '` WHERE `word` = \'' . pSQL($key) . '\'');

        if ($exists > 0) {
            return (bool) $this->db->update(self::TABLE_WORD, [
                'inheritable' => $inheritable ? 1 : 0,
                'note_internal' => pSQL($note),
                'decided_by_employee' => $idEmployee,
                'decided_at' => pSQL($now),
                'updated_at' => pSQL($now),
            ], '`word` = \'' . pSQL($key) . '\'');
        }

        /* A first decision that says « inheritable » would be a row recording
           the default, which is what the table exists NOT to hold. */
        if ($inheritable) {
            return true;
        }

        return (bool) $this->db->insert(self::TABLE_WORD, [
            'word' => pSQL($key),
            'inheritable' => 0,
            'policy_version' => pSQL(KeywordPolicy::VERSION),
            'note_internal' => pSQL($note),
            'decided_by_employee' => $idEmployee,
            'decided_at' => pSQL($now),
            'created_at' => pSQL($now),
            'updated_at' => pSQL($now),
        ], false);
    }

    /** R8 — record that this product does not take this word. */
    public function addExclusion(int $idProduct, string $word, string $reason, int $idEmployee): bool
    {
        $key = KeywordPolicy::normalise($word);

        if ($idProduct < 1 || $key === '') {
            return false;
        }

        $now = date('Y-m-d H:i:s');

        /* The unique index is what prevents a duplicate; this read only avoids
           a needless error in the log when somebody clicks twice. */
        $exists = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_EXCLUSION . '`
              WHERE `id_product` = ' . $idProduct . ' AND `word` = \'' . pSQL($key) . '\'
                AND `revoked_at` IS NULL');

        if ($exists > 0) {
            return true;
        }

        return (bool) $this->db->insert(self::TABLE_EXCLUSION, [
            'id_product' => $idProduct,
            'word' => pSQL($key),
            'reason' => pSQL($reason),
            'policy_version' => pSQL(KeywordPolicy::VERSION),
            'excluded_by_employee' => $idEmployee,
            'excluded_at' => pSQL($now),
            'created_at' => pSQL($now),
        ], false);
    }

    /**
     * Allow the word here again — WITHOUT erasing that it was once refused.
     *
     * An exclusion changed what a customer could find, so « why was this not
     * searchable in March » must have an answer in April. `revoked_at` makes
     * the exclusion stop applying while the record of it survives, which is the
     * same shape `ts_badge_attestation` uses for a withdrawn verification.
     */
    public function revokeExclusion(int $idProduct, string $word, int $idEmployee, string $reason = ''): bool
    {
        $key = KeywordPolicy::normalise($word);

        if ($idProduct < 1 || $key === '') {
            return false;
        }

        return (bool) $this->db->update(self::TABLE_EXCLUSION, [
            'revoked_at' => pSQL(date('Y-m-d H:i:s')),
            'revoked_by_employee' => $idEmployee,
            'revoke_reason' => pSQL($reason),
        ], '`id_product` = ' . $idProduct . ' AND `word` = \'' . pSQL($key) . '\''
            . ' AND `revoked_at` IS NULL');
    }

    /**
     * The screen's list: every word the catalogue actually carries, with the
     * two measured flags and the one stored decision.
     *
     * ONE QUERY, GROUPED BY WORD. `ps_tag` holds a row per word per language,
     * and the taxonomy writes each managed word in all of them — 13 826 links
     * per language, identical. Listing per language would print every word
     * three times and say nothing new.
     *
     * @return array<int, array<string, mixed>>
     */
    public function words(string $search = '', int $limit = 200): array
    {
        $where = '';

        if (trim($search) !== '') {
            $where = ' WHERE t.`name` LIKE \'%' . pSQL(KeywordPolicy::normalise($search)) . '%\'';
        }

        $rows = $this->db->executeS(
            'SELECT t.`name` AS word,
                    COUNT(DISTINCT pt.`id_product`) AS products,
                    COUNT(DISTINCT t.`id_lang`) AS languages,
                    GROUP_CONCAT(DISTINCT t.`id_lang` ORDER BY t.`id_lang`) AS lang_ids
               FROM `' . _DB_PREFIX_ . 'tag` t
               LEFT JOIN `' . _DB_PREFIX_ . 'product_tag` pt ON pt.`id_tag` = t.`id_tag`
               ' . $where . '
              GROUP BY t.`name`
              ORDER BY products DESC, t.`name` ASC
              LIMIT ' . max(1, min(1000, $limit)));

        if (!is_array($rows)) {
            return [];
        }

        $decisions = $this->inheritDecisions();
        $exclusionCounts = $this->exclusionCountsByWord();

        foreach ($rows as &$row) {
            $key = KeywordPolicy::normalise((string) $row['word']);
            $row['normalised'] = $key;

            /* MEASURED, not stored: a word carried by at least one product is
               in the index the search reads. */
            $row['searchable'] = (int) $row['products'] > 0;

            $row['inheritable'] = $decisions[$key] ?? true;
            $row['decided'] = array_key_exists($key, $decisions);
            $row['exclusions'] = (int) ($exclusionCounts[$key] ?? 0);
        }
        unset($row);

        return $rows;
    }

    /** @return array<string, int> normalised word => how many products exclude it */
    public function exclusionCountsByWord(): array
    {
        $rows = $this->db->executeS(
            'SELECT `word`, COUNT(*) AS n
               FROM `' . _DB_PREFIX_ . self::TABLE_EXCLUSION . '`
              WHERE `revoked_at` IS NULL
              GROUP BY `word`');

        $out = [];

        if (is_array($rows)) {
            foreach ($rows as $row) {
                $out[(string) $row['word']] = (int) $row['n'];
            }
        }

        return $out;
    }

    /**
     * The exclusions IN FORCE, with the product's name, for the screen's list.
     *
     * Live only: the first screen listed revoked ones too, each with an
     * « allow again » button for a word that was already allowed. The revoked
     * ones are counted (revokedCount) and kept, never shown as if in force.
     *
     * @return array<int, array<string, mixed>>
     */
    public function exclusionRows(int $idLang, int $limit = 200, int $idProduct = 0): array
    {
        $rows = $this->db->executeS(
            'SELECT e.*, pl.`name` AS product_name
               FROM `' . _DB_PREFIX_ . self::TABLE_EXCLUSION . '` e
               LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                      ON pl.`id_product` = e.`id_product` AND pl.`id_lang` = ' . $idLang . '
                     AND pl.`id_shop` = ' . (int) \Configuration::get('PS_SHOP_DEFAULT') . '
              WHERE e.`revoked_at` IS NULL' . ($idProduct > 0 ? ' AND e.`id_product` = ' . $idProduct : '') . '
              ORDER BY e.`excluded_at` DESC
              LIMIT ' . max(1, min(1000, $limit)));

        return is_array($rows) ? $rows : [];
    }

    /** How many exclusions were lifted — kept as the record that they existed. */
    public function revokedCount(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_EXCLUSION . '`
              WHERE `revoked_at` IS NOT NULL');
    }

    /** Does this product exist and is it one the catalogue still holds? */
    public function productExists(int $idProduct): bool
    {
        if ($idProduct < 1) {
            return false;
        }

        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'product`
              WHERE `id_product` = ' . $idProduct) > 0;
    }
}
