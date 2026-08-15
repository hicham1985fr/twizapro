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

use Twiza\Solidarity\Domain\Outcome\AttributionEvidence;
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

    /**
     * The two states P17-B.1A singles out by id, and the only two it may.
     *
     * Named constants rather than bare numbers because a diagnostic that
     * guards a specific governance decision has to say which decision — and
     * because `outcome_mapping_logic_duplicated` would otherwise flag this
     * very file for comparing a state to a governed id.
     */
    private const DUPLICATE_STATE = 16;
    private const UNRESOLVED_STATE = 30;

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

        return array_merge([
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
        ], $this->governanceChecks());
    }

    /**
     * P17-B.1A — the checks that guard the ACTIVATED mapping.
     *
     * These read the map and the module source rather than the log, so they
     * are meaningful with zero recorded outcomes — which is the state this
     * installation is in, and the state in which a governance regression would
     * otherwise be completely invisible.
     *
     * @return array<int,array{key:string,severity:string,count:int,sample:string,target:string}>
     */
    private function governanceChecks(): array
    {
        return [
            $this->namedPartyWithoutEvidence(),
            $this->duplicateStateNotVoid(),
            $this->unresolvedStatePromoted(),
            $this->unresolvedStateClaimsPayment(),
            $this->mapVersionNotPersisted(),
            $this->mappingLogicDuplicated(),
            $this->outcomeReachableFromSellerScoring(),
            $this->stateSemanticTranslationConflict(),
        ];
    }

    /**
     * A map entry naming a party without evidence about that party.
     *
     * The regression P17-B.1A exists to prevent. Before it, outcome confidence
     * doubled as permission to name somebody; after activation all seven
     * approved states carry a SAFE outcome, so anything still keyed on outcome
     * confidence would license a party on every one of them.
     */
    private function namedPartyWithoutEvidence(): array
    {
        $offenders = [];

        foreach (OrderStateOutcomeMap::mappedStates() as $idState) {
            $party = OrderStateOutcomeMap::proposedAttributionFor($idState);

            if (!AttributionParty::namesAParty($party)) {
                continue;
            }

            if (!AttributionEvidence::mayNameAParty(
                OrderStateOutcomeMap::attributionEvidenceFor($idState))) {
                $offenders[] = $idState . '=' . $party;
            }
        }

        return [
            'key' => 'outcome_named_party_without_evidence',
            'severity' => self::SEVERITY_ERROR,
            'count' => count($offenders),
            'sample' => implode(', ', array_slice($offenders, 0, self::SAMPLE_LIMIT)),
            'target' => self::TARGET,
        ];
    }

    /**
     * The duplicate state must say "nobody", and must not say "we cannot tell".
     *
     * NONE and UNKNOWN look interchangeable and are not: NONE closes the
     * question, UNKNOWN leaves it open for someone to answer later — and the
     * obvious later answer for a duplicate order is "the customer", which is
     * exactly the penalty this entry exists to prevent.
     */
    private function duplicateStateNotVoid(): array
    {
        $wrong = [];
        $entry = OrderStateOutcomeMap::entry(self::DUPLICATE_STATE);

        if ($entry === null) {
            $wrong[] = 'state ' . self::DUPLICATE_STATE . ' is not governed at all';
        } elseif ($entry['attribution'] !== AttributionParty::NOT_APPLICABLE) {
            $wrong[] = 'state ' . self::DUPLICATE_STATE . ' attributes '
                . $entry['attribution'] . ', not "nobody"';
        } elseif (!AttributionEvidence::mayAssertNoParty($entry['attribution_evidence'])) {
            $wrong[] = 'state ' . self::DUPLICATE_STATE . ' asserts "nobody" on '
                . $entry['attribution_evidence'] . ' evidence';
        }

        return [
            'key' => 'outcome_duplicate_state_not_void',
            'severity' => self::SEVERITY_ERROR,
            'count' => count($wrong),
            'sample' => implode('; ', $wrong),
            'target' => self::TARGET,
        ];
    }

    /** The owner refused to settle state 30. It must still be unsettled. */
    private function unresolvedStatePromoted(): array
    {
        $entry = OrderStateOutcomeMap::entry(self::UNRESOLVED_STATE);
        $promoted = $entry !== null
            && !MappingConfidence::awaitsOwner($entry['confidence']);

        return [
            'key' => 'outcome_unresolved_state_promoted',
            'severity' => self::SEVERITY_ERROR,
            'count' => $promoted ? 1 : 0,
            'sample' => $promoted
                ? 'state ' . self::UNRESOLVED_STATE . ' is now ' . $entry['confidence'] : '',
            'target' => self::TARGET,
        ];
    }

    /**
     * State 30 must never claim money, delivery or closure.
     *
     * P17-B.1G measured why: all 58 of its orders already held money before it,
     * 190 money-carrying orders never reached it, and it was used by one
     * operator for nine hours and abandoned while deliveries continued for two
     * more months. Any of these outcomes would turn that batch into a payment
     * history the shop never had.
     */
    private function unresolvedStateClaimsPayment(): array
    {
        $outcome = OrderStateOutcomeMap::outcomeFor(self::UNRESOLVED_STATE);

        $forbidden = [OutcomeFact::PAYMENT_COLLECTED, OutcomeFact::DELIVERED,
            OutcomeFact::ORDER_CLOSED];

        $claims = in_array($outcome, $forbidden, true);

        return [
            'key' => 'outcome_unresolved_state_claims_payment',
            'severity' => self::SEVERITY_ERROR,
            'count' => $claims ? 1 : 0,
            'sample' => $claims ? 'state ' . self::UNRESOLVED_STATE . ' claims ' . $outcome : '',
            'target' => self::TARGET,
        ];
    }

    /**
     * Every persisted outcome must carry the map version that decided it.
     *
     * Source-level, because a row missing the version cannot be detected once
     * written — the column is NOT NULL, so the failure mode is a caller that
     * passes a constant, an empty string or someone else's version.
     */
    private function mapVersionNotPersisted(): array
    {
        $offenders = [];
        $writer = 'OrderOutcomeObserver.php';

        foreach ($this->source->paths(['src/Application/Outcome']) as $path) {
            if (basename($path) !== $writer) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            if (strpos($code, 'OrderStateOutcomeMap::VERSION') === false) {
                $offenders[] = $writer . ' does not persist the governed map version';
            }
        }

        /* Rows already written under a version this code no longer knows. */
        if ($this->tableExists('ts_order_outcome')) {
            foreach ((array) $this->db->executeS(
                'SELECT DISTINCT `map_version` AS `code` FROM `' . $this->table() . '`') as $row) {
                $version = (string) $row['code'];

                if ($version !== OrderStateOutcomeMap::VERSION
                    && $version !== OrderStateOutcomeMap::VERSION_P17B1) {
                    $offenders[] = 'unrecognised map version ' . $version;
                }
            }
        }

        return [
            'key' => 'outcome_map_version_not_persisted',
            'severity' => self::SEVERITY_ERROR,
            'count' => count($offenders),
            'sample' => implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)),
            'target' => self::TARGET,
        ];
    }

    /**
     * A second place deciding what an order state means.
     *
     * The canonical map is data; a `switch ($state)` or a hard-coded state id
     * elsewhere is a second opinion that no governance version covers. The map
     * itself and this scanner are exempt — both must name state ids to do their
     * jobs (ADR-165).
     */
    private function mappingLogicDuplicated(): array
    {
        $offenders = [];

        $exempt = [self::SELF, 'OrderStateOutcomeMap.php'];

        foreach ($this->source->paths(['src', 'controllers']) as $path) {
            if (in_array(basename($path), $exempt, true)) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            /* Only files that deal with ORDER states at all can duplicate the
               map. Without this gate the check fires on every domain that
               switches on a $status of its own — batch status, availability
               type, stock status — which are not order states and have nothing
               to do with this governance. */
            if (strpos($code, 'order_state') === false
                && strpos($code, 'OrderState') === false) {
                continue;
            }

            if (preg_match('/switch\s*\(\s*\$\w*(?:[Oo]rder)?(?:[Ss]tate)\w*\s*\)/', $code)) {
                $offenders[] = basename($path) . ': switch on an order state';
                continue;
            }

            if (preg_match('/\$\w*(?:[Ss]tate)\w*\s*===?\s*(?:6|7|8|16|17|22|23|30)\b/', $code)) {
                $offenders[] = basename($path) . ': compares a state to a governed id';
            }
        }

        return [
            'key' => 'outcome_mapping_logic_duplicated',
            'severity' => self::SEVERITY_ERROR,
            'count' => count($offenders),
            'sample' => implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)),
            'target' => self::TARGET,
        ];
    }

    /**
     * Can an approved cancellation outcome reach anything that scores a seller?
     *
     * There is no seller scoring in production — the only ranking code is the
     * pure, isolated simulation, already guarded by
     * `simulation_reachable_from_production`. This check guards the other
     * direction: that the OUTCOME layer never becomes an input to it.
     */
    private function outcomeReachableFromSellerScoring(): array
    {
        $offenders = [];

        $outcomeNames = ['OrderStateOutcomeMap', 'OutcomeFact', 'AttributionParty',
            'OrderOutcomeRepository', 'ts_order' . '_outcome'];

        foreach ($this->source->paths(['src/Simulation']) as $path) {
            $code = $this->source->withoutComments($path);

            foreach ($outcomeNames as $needle) {
                if (strpos($code, $needle) !== false) {
                    $offenders[] = basename($path) . ' reads ' . $needle;
                }
            }
        }

        /* And nothing that scores may read the log directly. */
        foreach ($this->source->paths(['src', 'controllers']) as $path) {
            if (basename($path) === self::SELF) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            if (strpos($code, 'ts_order' . '_outcome') === false) {
                continue;
            }

            foreach (['reliabilit', 'penalt', 'ranking', 'scoreFor', 'allocationWeight'] as $scoring) {
                if (stripos($code, $scoring) !== false) {
                    $offenders[] = basename($path) . ' joins the outcome log to ' . $scoring;
                }
            }
        }

        return [
            'key' => 'outcome_reachable_from_seller_scoring',
            'severity' => self::SEVERITY_ERROR,
            'count' => count($offenders),
            'sample' => implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)),
            'target' => self::TARGET,
        ];
    }

    /**
     * An order state whose translations do not mean the same thing.
     *
     * The known case is state 8: French reads "1 Annulé - Numéro non valide"
     * while Arabic reads "خطأ في الدفع" — payment error — and the state is
     * PS_OS_ERROR. Operators reading different languages are told different
     * things about the same order.
     *
     * WARNING, not ERROR: it is a content defect in production data, and this
     * phase is explicitly not authorised to rewrite either label. It clears
     * itself the moment somebody does.
     *
     * The Arabic label is NOT read as attribution evidence. Nothing here
     * changes state 8's mapping, which is CANCELLED / undetermined either way.
     */
    private function stateSemanticTranslationConflict(): array
    {
        $conflicts = [];

        $names = [];

        foreach ((array) $this->db->executeS(
            'SELECT osl.`id_order_state`, l.`iso_code`, osl.`name`
               FROM `' . _DB_PREFIX_ . 'order_state_lang` osl
               INNER JOIN `' . _DB_PREFIX_ . 'lang` l ON l.`id_lang` = osl.`id_lang`
              WHERE l.`active` = 1') as $row) {
            $names[(int) $row['id_order_state']][(string) $row['iso_code']]
                = (string) $row['name'];
        }

        /* Payment vocabulary per language, deliberately generous on the French
           side: `virement` and `rembours` are payment words, and omitting them
           would report a faithful translation as a contradiction. */
        $paymentWords = [
            'fr' => ['paiement', 'payé', 'payée', 'paye', 'règlement', 'rembours', 'virement'],
            'ar' => ['الدفع', 'دفع', 'الأداء', 'مدفوع'],
        ];

        foreach ($names as $idState => $byIso) {
            if (!isset($byIso['fr'], $byIso['ar'])) {
                continue;
            }

            $mentions = [];

            foreach (['fr', 'ar'] as $iso) {
                $mentions[$iso] = false;

                foreach ($paymentWords[$iso] as $word) {
                    if (mb_stripos($byIso[$iso], $word) !== false) {
                        $mentions[$iso] = true;
                        break;
                    }
                }
            }

            /* ONE DIRECTION ONLY: the Arabic label calls this a payment matter
               and the French one does not.

               That asymmetry is the actual defect in this store. The French
               catalogue was repurposed into a call-centre workflow while the
               Arabic one kept PrestaShop's original payment vocabulary, so an
               Arabic-reading operator is told "payment error" where a
               French-reading one is told "invalid telephone number".

               Flagging the reverse direction as well would report "Payée" —
               untranslated, identical in both languages — as a contradiction,
               which it is not. */
            if ($mentions['ar'] && !$mentions['fr']) {
                $conflicts[] = (string) $idState;
            }
        }

        return [
            'key' => 'order_state_semantic_translation_conflict',
            'severity' => self::SEVERITY_WARNING,
            'count' => count($conflicts),
            'sample' => implode(', ', array_slice($conflicts, 0, self::SAMPLE_LIMIT)),
            'target' => self::TARGET,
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

            /* The verb must apply to THIS table. `ts_order_outcome` is a
               prefix of `ts_order_outcome_decision`, so a file that only ever
               deletes its own fixtures from the DECISION log was reported as
               mutating the OUTCOME log it never touches. */
            foreach ($verbs as $verb) {
                if (preg_match('/' . preg_quote($verb, '/')
                    . '[^;]{0,80}' . preg_quote($needle, '/') . '(?!_)/i', $code)) {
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
