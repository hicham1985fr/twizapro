<?php
/**
 * TWIZA Solidarity — the append-only log of cancellation decisions.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO UPDATE, NO DELETE. A CORRECTION IS AN APPEND THAT SUPERSEDES.      │
 * │                                                                        │
 * │  Both readings then survive, and "the operator first said X and later  │
 * │  said Y" stays answerable — which is the whole reason a future         │
 * │  reliability metric could ever be audited.                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * A separate table from `ts_order_outcome` on purpose. That log records what
 * the GOVERNED MAP read from an order state, automatically and without a human.
 * This one records what a PERSON decided about a specific event. They have
 * different provenance, different actors, different versions and different
 * lifetimes, and merging them would make "who said this" unanswerable.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Outcome\AttributionEvidence;
use Twiza\Solidarity\Domain\Outcome\AttributionParty;
use Twiza\Solidarity\Domain\Reason\CancellationReason;
use Twiza\Solidarity\Domain\Reason\DecisionIdentity;
use Twiza\Solidarity\Domain\Reason\ReasonEvidenceKind;
use Twiza\Solidarity\Domain\Reason\ReasonPartyPolicy;

final class OutcomeDecisionRepository
{
    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?? \Db::getInstance();
    }

    /** @var \Db */
    private $db;

    public function tableName(): string
    {
        return _DB_PREFIX_ . 'ts_order_outcome_decision';
    }

    public function tableExists(): bool
    {
        $found = $this->db->executeS('SHOW TABLES LIKE \'' . pSQL($this->tableName()) . '\'');

        return is_array($found) && $found !== [];
    }

    /**
     * Record one decision, or recognise that it is already recorded.
     *
     * Returns the new row id, or 0 when the identical decision already exists.
     *
     * @param array{
     *   id_order:int, id_order_history:int, id_order_state:int, reason:string,
     *   evidence_kind:string, note?:string, actor_type:string, actor_id:int
     * } $decision
     *
     * @throws \InvalidArgumentException when the decision is not coherent
     */
    public function append(array $decision): int
    {
        $idOrder = (int) $decision['id_order'];
        $idOrderHistory = (int) $decision['id_order_history'];
        $idOrderState = (int) $decision['id_order_state'];
        $reason = (string) $decision['reason'];
        $evidenceKind = (string) $decision['evidence_kind'];
        $note = trim((string) ($decision['note'] ?? ''));

        if (!DecisionIdentity::isRecordable($idOrderHistory, $reason, $evidenceKind, $note)) {
            throw new \InvalidArgumentException(
                'Refusing an incoherent decision for event ' . $idOrderHistory
                . ' (' . $reason . '/' . $evidenceKind . ')'
                . (CancellationReason::requiresNote($reason) ? ' — this reason requires a note.' : '.'));
        }

        /* THE PARTY IS NOT TAKEN FROM THE CALLER. It is derived from the
           governed policy, so a caller cannot post `party=seller` and have it
           stored. The whole §15 safety property depends on this line. */
        $party = ReasonPartyPolicy::proposedParty($reason, $evidenceKind);
        $evidenceLevel = ReasonPartyPolicy::evidenceLevel($reason, $evidenceKind);

        /* Restated at the boundary: a named party needs evidence that licenses
           naming one. Two independent layers, as in P17-B.1A. */
        if (AttributionParty::namesAParty($party)
            && !AttributionEvidence::mayNameAParty($evidenceLevel)) {
            throw new \InvalidArgumentException(
                'Refusing to name ' . $party . ' on ' . $evidenceLevel . ' evidence.');
        }

        /* SELLER can never be reached from here — the policy has no seller
           entry at all — but the refusal is written down rather than assumed,
           because "it cannot happen" is how it eventually happens. */
        if ($party === AttributionParty::SELLER) {
            throw new \InvalidArgumentException(
                'Refusing to attribute a cancellation reason to a seller: no order '
                . 'in this installation can identify one.');
        }

        $fingerprint = DecisionIdentity::fingerprint($idOrderHistory, $reason, $party,
            $evidenceKind, $evidenceLevel, $note,
            CancellationReason::TAXONOMY_VERSION, ReasonPartyPolicy::VERSION);

        if ($this->hasFingerprint($fingerprint)) {
            return 0;
        }

        $row = [
            'id_order' => $idOrder,
            'id_order_history' => $idOrderHistory,
            'id_order_state' => $idOrderState,
            'reason_code' => pSQL($reason),
            'responsible_party' => pSQL($party),
            'evidence_kind' => pSQL($evidenceKind),
            'evidence_level' => pSQL($evidenceLevel),
            'note' => $note === '' ? null : pSQL($note),
            'taxonomy_version' => pSQL(CancellationReason::TAXONOMY_VERSION),
            'policy_version' => pSQL(ReasonPartyPolicy::VERSION),
            'actor_type' => pSQL((string) $decision['actor_type']),
            'actor_id' => (int) $decision['actor_id'],
            'recorded_at' => date('Y-m-d H:i:s'),
            'fingerprint' => pSQL($fingerprint),
        ];

        /* INSERT IGNORE: the unique index is the real guarantee. Two operators
           submitting simultaneously both pass hasFingerprint() above. */
        if (!$this->db->insert('ts_order_outcome_decision', $row, true, true, \Db::INSERT_IGNORE)) {
            return 0;
        }

        return $this->db->Affected_Rows() > 0 ? (int) $this->db->Insert_ID() : 0;
    }

    public function hasFingerprint(string $fingerprint): bool
    {
        /* ADR-118: no explicit LIMIT — PrestaShop appends its own. */
        return (bool) $this->db->getValue(
            'SELECT `id_ts_order_outcome_decision` FROM `' . $this->tableName() . '`
              WHERE `fingerprint` = \'' . pSQL($fingerprint) . '\'');
    }

    public function count(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . $this->tableName() . '`');
    }

    /**
     * Every decision about one history event, oldest first.
     *
     * More than one is not an error: it is a correction, and both are shown.
     *
     * @return array<int,array<string,mixed>>
     */
    public function forEvent(int $idOrderHistory): array
    {
        return (array) $this->db->executeS(
            'SELECT * FROM `' . $this->tableName() . '`
              WHERE `id_order_history` = ' . (int) $idOrderHistory . '
              ORDER BY `id_ts_order_outcome_decision` ASC');
    }

    /** @return array<int,array<string,mixed>> */
    public function forOrder(int $idOrder): array
    {
        return (array) $this->db->executeS(
            'SELECT * FROM `' . $this->tableName() . '`
              WHERE `id_order` = ' . (int) $idOrder . '
              ORDER BY `id_ts_order_outcome_decision` ASC');
    }

    /**
     * The decision currently in force for an event: the newest one.
     *
     * A QUERY, not a stored flag, because a flag would have to be updated and
     * updating is what this log does not do.
     *
     * @return array<string,mixed>|null
     */
    public function currentForEvent(int $idOrderHistory): ?array
    {
        $rows = $this->forEvent($idOrderHistory);

        return $rows === [] ? null : $rows[count($rows) - 1];
    }

    /** @return array<string,int> reason code => decisions recorded */
    public function countByReason(): array
    {
        $counts = array_fill_keys(CancellationReason::all(), 0);

        foreach ((array) $this->db->executeS(
            'SELECT `reason_code`, COUNT(*) AS `n` FROM `' . $this->tableName() . '`
              GROUP BY `reason_code`') as $row) {
            $counts[(string) $row['reason_code']] = (int) $row['n'];
        }

        return $counts;
    }

    /**
     * Events whose cancellation still has no recorded decision.
     *
     * The measure that says whether capture is actually working. Read-only,
     * and it never writes a placeholder: an unanswered event is a fact about
     * the shop's practice, not a row to be manufactured.
     *
     * @return array<int,array<string,mixed>>
     */
    public function eventsAwaitingDecision(): array
    {
        $states = implode(',', array_map('intval',
            CancellationReason::statesRequiringCapture()));

        return (array) $this->db->executeS(
            'SELECT h.`id_order_history`, h.`id_order`, h.`id_order_state`, h.`date_add`
               FROM `' . _DB_PREFIX_ . 'order_history` h
               LEFT JOIN `' . $this->tableName() . '` d
                      ON d.`id_order_history` = h.`id_order_history`
              WHERE h.`id_order_state` IN (' . $states . ')
                AND d.`id_ts_order_outcome_decision` IS NULL
              ORDER BY h.`date_add` DESC');
    }

    /**
     * Decisions naming a party the governed policy would not support.
     *
     * Should always be empty. Asked of the DATA rather than of the code,
     * because the code enforces it in two places and a diagnostic that only
     * restated the code would pass exactly when both had been weakened.
     *
     * @return array<int,array<string,mixed>>
     */
    public function partiesPolicyWouldNotSupport(): array
    {
        $offenders = [];

        foreach ((array) $this->db->executeS(
            'SELECT * FROM `' . $this->tableName() . '`') as $row) {
            $expected = ReasonPartyPolicy::proposedParty(
                (string) $row['reason_code'], (string) $row['evidence_kind']);

            if ((string) $row['responsible_party'] !== $expected) {
                $offenders[] = $row;
            }
        }

        return $offenders;
    }
}
