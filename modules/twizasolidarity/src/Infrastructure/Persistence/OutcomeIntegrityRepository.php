<?php
/**
 * TWIZA Solidarity — integrity of the order outcome log and its mapping.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  STRICTLY READ-ONLY. SELECT AND SOURCE READS ONLY, AND NOTHING HERE    │
 * │  OFFERS TO REPAIR ANYTHING.                                            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * These checks guard what P17-B.1 newly made possible to get wrong. Four are
 * worth reading before the rest:
 *
 *   `outcome_seller_without_involvement` — the §14 guarantee, asked of the
 *   DATA rather than of the code. The code enforces it in three places; a
 *   diagnostic that only restated the code would pass in exactly the case
 *   where all three had been weakened together.
 *
 *   `outcome_log_is_mutated` — a source check. Append-only is a property of
 *   the repository's METHOD LIST, not of the table, and it dies quietly the
 *   day somebody adds a helpful `markSuperseded()`. No bad row appears when
 *   that happens; history simply starts disappearing.
 *
 *   `outcome_ungoverned_state` — an order state nobody has mapped. Harmless
 *   in itself, and the reason the store would silently start recording
 *   `not_observable` for a state an employee created last Tuesday.
 *
 *   `outcome_state_name_drift` — a governed state RENAMED since the mapping
 *   was written. The entry's evidence was gathered about the old name, so the
 *   mapping may now be describing something it has never seen.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Outcome\AttributionParty;
use Twiza\Solidarity\Domain\Outcome\MappingConfidence;
use Twiza\Solidarity\Domain\Outcome\OrderStateOutcomeMap;
use Twiza\Solidarity\Domain\Outcome\OutcomeFact;
use Twiza\Solidarity\Domain\Outcome\OutcomeIdentity;
use Twiza\Solidarity\Domain\Outcome\OutcomeProvenance;
use Twiza\Solidarity\Infrastructure\Source\ModuleSourceIndex;

final class OutcomeIntegrityRepository
{
    private const SEVERITY_ERROR = 'error';
    private const SEVERITY_WARNING = 'warning';
    private const SAMPLE_LIMIT = 5;

    private const TARGET = 'AdminTsOrderOutcomes';

    /**
     * ADR-165: a scanner that names its own needles reports itself.
     *
     * Exempting exactly one file by name is the form that has survived every
     * previous phase; comment-stripping alone is not enough, because the
     * needles below appear in live code here, not only in prose.
     */
    private const SELF = 'OutcomeIntegrityRepository.php';

    /** @var \Db */
    private $db;

    /** @var ModuleSourceIndex */
    private $source;

    public function __construct(?\Db $db = null, ?ModuleSourceIndex $source = null)
    {
        $this->db = $db ?? \Db::getInstance();
        $this->source = $source ?? new ModuleSourceIndex();
    }

    /** @return array<int,array{key:string,severity:string,count:int,sample:string,target:string}> */
    public function runAll(): array
    {
        if (!$this->tableExists('ts_order_outcome')) {
            /* Before schema 25 there is nothing to check, and inventing zeroes
               for absent tables would report health the installation has not
               earned. */
            return [];
        }

        return [
            $this->sellerWithoutInvolvement(),
            $this->partyOnUnsettledEntry(),
            $this->identifiedSellerNotInvolved(),
            $this->invalidVocabulary(),
            $this->scopeContradictsDetail(),
            $this->orphanOrder(),
            $this->orphanHistoryEvent(),
            $this->missingUniquenessIndex(),
            $this->duplicateFingerprint(),
            $this->staleMapVersion(),
            $this->ungovernedState(),
            $this->stateNameDrift(),
            $this->logIsMutated(),
        ];
    }

    private function table(): string
    {
        return _DB_PREFIX_ . 'ts_order_outcome';
    }

    /* ═════════════════════ the §14 guarantee, asked of the data ═════════ */

    private function sellerWithoutInvolvement(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_order_outcome` AS `code` FROM `' . $this->table() . '`
              WHERE `attribution` = \'' . pSQL(AttributionParty::SELLER) . '\'
                AND `seller_involved` = 0');

        return $this->check('outcome_seller_without_involvement', self::SEVERITY_ERROR, $rows, 'code');
    }

    /**
     * A named party riding on an entry not entitled to name one.
     *
     * The subtle failure this catches: a REVIEW_REQUIRED entry that also names
     * a party is a guess wearing a warning label, and every consumer that
     * reads `attribution` without also reading `confidence` never sees the
     * label.
     */
    private function partyOnUnsettledEntry(): array
    {
        $named = [];

        foreach (AttributionParty::all() as $party) {
            if (AttributionParty::namesAParty($party)) {
                $named[] = '\'' . pSQL($party) . '\'';
            }
        }

        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_order_outcome` AS `code` FROM `' . $this->table() . '`
              WHERE `attribution` IN (' . implode(',', $named) . ')
                AND `confidence` <> \'' . pSQL(MappingConfidence::SAFE) . '\'');

        return $this->check('outcome_party_on_unsettled_entry', self::SEVERITY_ERROR, $rows, 'code');
    }

    private function identifiedSellerNotInvolved(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_order_outcome` AS `code` FROM `' . $this->table() . '`
              WHERE `id_seller` IS NOT NULL AND `id_seller` > 0 AND `seller_involved` = 0');

        return $this->check('outcome_identified_seller_not_involved', self::SEVERITY_ERROR, $rows, 'code');
    }

    /* ═════════════════════ vocabulary and shape ═════════════════════════ */

    private function invalidVocabulary(): array
    {
        $quote = static function (array $values) {
            return implode(',', array_map(static function ($value) {
                return '\'' . pSQL($value) . '\'';
            }, $values));
        };

        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_order_outcome` AS `code` FROM `' . $this->table() . '`
              WHERE `outcome`     NOT IN (' . $quote(OutcomeFact::all()) . ')
                 OR `attribution` NOT IN (' . $quote(AttributionParty::all()) . ')
                 OR `confidence`  NOT IN (' . $quote(MappingConfidence::all()) . ')
                 OR `provenance`  NOT IN (' . $quote(OutcomeProvenance::all()) . ')
                 OR `scope`       NOT IN (' . $quote(OutcomeIdentity::scopes()) . ')');

        return $this->check('outcome_invalid_vocabulary', self::SEVERITY_ERROR, $rows, 'code');
    }

    /** A row claiming two granularities at once. */
    private function scopeContradictsDetail(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_order_outcome` AS `code` FROM `' . $this->table() . '`
              WHERE (`scope` = \'' . pSQL(OutcomeIdentity::SCOPE_ORDER) . '\'
                     AND `id_order_detail` IS NOT NULL)
                 OR (`scope` = \'' . pSQL(OutcomeIdentity::SCOPE_LINE) . '\'
                     AND (`id_order_detail` IS NULL OR `id_order_detail` = 0))');

        return $this->check('outcome_scope_contradicts_detail', self::SEVERITY_ERROR, $rows, 'code');
    }

    private function orphanOrder(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT o.`id_ts_order_outcome` AS `code` FROM `' . $this->table() . '` o
               LEFT JOIN `' . _DB_PREFIX_ . 'orders` po ON po.`id_order` = o.`id_order`
              WHERE po.`id_order` IS NULL');

        return $this->check('outcome_orphan_order', self::SEVERITY_ERROR, $rows, 'code');
    }

    /**
     * A fact citing a history event that no longer exists.
     *
     * WARNING rather than ERROR: PrestaShop lets an employee delete history,
     * and the outcome it produced remains a true record of what was observed.
     * The citation is broken, not the fact.
     */
    private function orphanHistoryEvent(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT o.`id_ts_order_outcome` AS `code` FROM `' . $this->table() . '` o
               LEFT JOIN `' . _DB_PREFIX_ . 'order_history` h
                      ON h.`id_order_history` = o.`id_order_history`
              WHERE o.`id_order_history` IS NOT NULL AND h.`id_order_history` IS NULL');

        return $this->check('outcome_orphan_history_event', self::SEVERITY_WARNING, $rows, 'code');
    }

    /* ═════════════════════ idempotency ══════════════════════════════════ */

    /**
     * The uniqueness index IS the idempotency guarantee.
     *
     * Without it two concurrent observers both pass the application's
     * has-fingerprint check and both write, and the log silently doubles.
     */
    private function missingUniquenessIndex(): array
    {
        $indexes = (array) $this->db->executeS(
            'SHOW INDEX FROM `' . $this->table() . '`
              WHERE `Key_name` = \'uq_ts_order_outcome_fingerprint\'');

        return [
            'key' => 'outcome_missing_uniqueness_index',
            'severity' => self::SEVERITY_ERROR,
            'count' => $indexes === [] ? 1 : 0,
            'sample' => $indexes === [] ? 'uq_ts_order_outcome_fingerprint' : '',
            'target' => self::TARGET,
        ];
    }

    private function duplicateFingerprint(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT `fingerprint` AS `code` FROM `' . $this->table() . '`
              GROUP BY `fingerprint` HAVING COUNT(*) > 1');

        return $this->check('outcome_duplicate_fingerprint', self::SEVERITY_ERROR, $rows, 'code');
    }

    /**
     * Facts recorded under a mapping version that is no longer current.
     *
     * WARNING, and expected: after the owner settles the ambiguous states the
     * version changes and every older row becomes stale by definition. The
     * check exists so the quantity is visible, not so it reads zero.
     */
    private function staleMapVersion(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT DISTINCT `map_version` AS `code` FROM `' . $this->table() . '`
              WHERE `map_version` <> \'' . pSQL(OrderStateOutcomeMap::VERSION) . '\'');

        return $this->check('outcome_stale_map_version', self::SEVERITY_WARNING, $rows, 'code');
    }

    /* ═════════════════════ mapping vs the live store ════════════════════ */

    private function ungovernedState(): array
    {
        $live = [];

        foreach ((array) $this->db->executeS(
            'SELECT `id_order_state` FROM `' . _DB_PREFIX_ . 'order_state`') as $row) {
            $live[] = (int) $row['id_order_state'];
        }

        $ungoverned = OrderStateOutcomeMap::ungovernedStates($live);

        return [
            'key' => 'outcome_ungoverned_state',
            'severity' => self::SEVERITY_ERROR,
            'count' => count($ungoverned),
            'sample' => implode(', ', array_slice($ungoverned, 0, self::SAMPLE_LIMIT)),
            'target' => self::TARGET,
        ];
    }

    private function stateNameDrift(): array
    {
        /* The map was authored against the FRENCH catalogue, so the comparison
           is made against French explicitly. This store's default language is
           Arabic, and comparing French entries to Arabic names would report
           all 31 states as drifted, every time. */
        $names = [];

        foreach ((array) $this->db->executeS(
            'SELECT osl.`id_order_state`, osl.`name` FROM `' . _DB_PREFIX_ . 'order_state_lang` osl
               INNER JOIN `' . _DB_PREFIX_ . 'lang` l ON l.`id_lang` = osl.`id_lang`
              WHERE l.`iso_code` = \'fr\'') as $row) {
            $names[(int) $row['id_order_state']] = (string) $row['name'];
        }

        /* No French catalogue at all: the check cannot be performed, and
           reporting zero drift would claim an agreement never checked. */
        if ($names === []) {
            return [
                'key' => 'outcome_state_name_drift',
                'severity' => self::SEVERITY_WARNING,
                'count' => count(OrderStateOutcomeMap::mappedStates()),
                'sample' => 'no fr catalogue',
                'target' => self::TARGET,
            ];
        }

        $drifted = OrderStateOutcomeMap::driftedEntries($names);

        return [
            'key' => 'outcome_state_name_drift',
            'severity' => self::SEVERITY_WARNING,
            'count' => count($drifted),
            'sample' => implode(', ', array_slice(array_keys($drifted), 0, self::SAMPLE_LIMIT)),
            'target' => self::TARGET,
        ];
    }

    /* ═════════════════════ append-only, at the source ═══════════════════ */

    /**
     * Does anything in the module update or delete the outcome log?
     *
     * Looks for the log's own table name next to a mutating verb, in code with
     * comments and string literals removed — except that the table name IS a
     * string literal, so comments alone are stripped and this file is exempted
     * by name (ADR-165).
     */
    private function logIsMutated(): array
    {
        $offenders = [];

        /* Assembled from parts so that the needles are not themselves
           greppable constants sitting in this file. */
        $verbs = ['UP' . 'DATE', 'DEL' . 'ETE FROM', 'TRUN' . 'CATE', 'REPL' . 'ACE INTO'];
        $needle = 'ts_order' . '_outcome';

        foreach ($this->source->paths(['src', 'controllers', 'cli']) as $path) {
            if (substr($path, -strlen(self::SELF)) === self::SELF) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            if (strpos($code, $needle) === false) {
                continue;
            }

            foreach ($verbs as $verb) {
                if (stripos($code, $verb) !== false) {
                    $offenders[] = basename($path);
                    break;
                }
            }
        }

        return [
            'key' => 'outcome_log_is_mutated',
            'severity' => self::SEVERITY_ERROR,
            'count' => count($offenders),
            'sample' => implode(', ', array_slice($offenders, 0, self::SAMPLE_LIMIT)),
            'target' => self::TARGET,
        ];
    }

    /* ═════════════════════ helpers ══════════════════════════════════════ */

    /**
     * @param array<int,array<string,mixed>> $rows
     *
     * @return array{key:string,severity:string,count:int,sample:string,target:string}
     */
    private function check(string $key, string $severity, array $rows, string $column): array
    {
        $sample = [];

        foreach (array_slice($rows, 0, self::SAMPLE_LIMIT) as $row) {
            $sample[] = (string) ($row[$column] ?? '');
        }

        return [
            'key' => $key,
            'severity' => $severity,
            'count' => count($rows),
            'sample' => implode(', ', $sample),
            'target' => self::TARGET,
        ];
    }

    private function tableExists(string $table): bool
    {
        try {
            $rows = $this->db->executeS('SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\'');

            return is_array($rows) && $rows !== [];
        } catch (\Throwable $e) {
            return false;
        }
    }
}
