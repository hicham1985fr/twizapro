<?php
/**
 * TWIZA Solidarity — the append-only order outcome log.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS CLASS HAS NO UPDATE AND NO DELETE. NOT AS A CONVENTION — THERE   │
 * │  IS NO METHOD THAT EMITS EITHER STATEMENT.                             │
 * │                                                                        │
 * │  A correction is `append()` of a contradicting row. Both readings then │
 * │  survive, and the moment the interpretation changed stays legible.     │
 * │  Deleting the superseded one would destroy exactly the evidence that   │
 * │  makes the correction meaningful.                                      │
 * └────────────────────────────────────────────────────────────────────────┘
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

final class OrderOutcomeRepository
{
    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?? \Db::getInstance();
    }

    public function tableName(): string
    {
        return _DB_PREFIX_ . 'ts_order_outcome';
    }

    public function tableExists(): bool
    {
        $found = $this->db->executeS('SHOW TABLES LIKE \'' . pSQL($this->tableName()) . '\'');

        return is_array($found) && $found !== [];
    }

    /**
     * Record one outcome fact, or recognise that it is already recorded.
     *
     * Returns the row id when a row was written, and 0 when the fact was
     * already present. A caller cannot tell the two apart from the database
     * state afterwards — which is the point — so it is told here.
     *
     * @param array{
     *   scope?:string, id_order:int, id_order_detail?:?int, id_order_state?:?int,
     *   id_order_history?:?int, outcome:string, attribution:string,
     *   confidence:string, provenance:string, map_version:string,
     *   id_seller?:?int, seller_involved?:bool, observed_at:string,
     *   actor_type?:string, actor_id?:int
     * } $fact
     *
     * @throws \InvalidArgumentException when the fact is not coherent
     */
    public function append(array $fact): int
    {
        $scope = (string) ($fact['scope'] ?? OutcomeIdentity::SCOPE_ORDER);
        $idOrder = (int) $fact['id_order'];
        $idOrderDetail = isset($fact['id_order_detail']) && $fact['id_order_detail'] !== null
            ? (int) $fact['id_order_detail'] : null;
        $idOrderState = isset($fact['id_order_state']) && $fact['id_order_state'] !== null
            ? (int) $fact['id_order_state'] : null;
        $idOrderHistory = isset($fact['id_order_history']) && $fact['id_order_history'] !== null
            ? (int) $fact['id_order_history'] : null;

        $outcome = (string) $fact['outcome'];
        $attribution = (string) $fact['attribution'];
        $confidence = (string) $fact['confidence'];
        $provenance = (string) $fact['provenance'];
        $mapVersion = (string) $fact['map_version'];

        /* THE EVIDENCE IS NOT TAKEN FROM THE CALLER.
           For a mapping-derived fact the boundary reads the attribution
           evidence back out of the governed map itself, so a caller that
           bypassed `AttributionPolicy` cannot simply assert HIGH and write a
           party the map never entitled it to name. */
        $attributionEvidence = $provenance === OutcomeProvenance::ORDER_STATE_MAPPING
            && $idOrderState !== null
                ? OrderStateOutcomeMap::attributionEvidenceFor($idOrderState)
                : (string) ($fact['attribution_evidence'] ?? AttributionEvidence::INSUFFICIENT);

        /* Validated HERE, at the boundary, and not merely by whoever called.
           The log cannot be repaired afterwards, only contradicted. */
        if (!OutcomeIdentity::isRecordable($scope, $idOrder, $idOrderDetail,
            $outcome, $attribution, $confidence, $provenance, $attributionEvidence)) {
            throw new \InvalidArgumentException(
                'Refusing to record an incoherent outcome for order ' . $idOrder
                . ' (' . $scope . '/' . $outcome . '/' . $attribution . '/' . $confidence . ').');
        }

        $idSeller = isset($fact['id_seller']) && $fact['id_seller'] !== null
            ? (int) $fact['id_seller'] : null;
        $sellerInvolved = !empty($fact['seller_involved']);

        /* A seller id without involvement, or involvement without either, is a
           claim the rest of the system would read as attribution evidence. */
        if ($idSeller !== null && $idSeller > 0 && !$sellerInvolved) {
            throw new \InvalidArgumentException(
                'Refusing to record seller ' . $idSeller . ' on order ' . $idOrder
                . ' without involvement: an identified seller that was not involved '
                . 'is not evidence of anything.');
        }

        if ($attribution === AttributionParty::SELLER && !$sellerInvolved) {
            throw new \InvalidArgumentException(
                'Refusing to attribute order ' . $idOrder . ' to a seller that was '
                . 'never involved.');
        }

        $fingerprint = OutcomeIdentity::fingerprint($scope, $idOrder, $idOrderDetail,
            $idOrderHistory, $outcome, $attribution, $confidence, $provenance, $mapVersion);

        if ($this->hasFingerprint($fingerprint)) {
            return 0;
        }

        $observedAt = (string) $fact['observed_at'];

        if (!\Validate::isDate($observedAt)) {
            throw new \InvalidArgumentException(
                'Refusing to record order ' . $idOrder . ' with an unusable observation date.');
        }

        $row = [
            'scope' => $scope,
            'id_order' => $idOrder,
            'id_order_detail' => $idOrderDetail,
            'id_order_state' => $idOrderState,
            'id_order_history' => $idOrderHistory,
            'outcome' => $outcome,
            'attribution' => $attribution,
            'confidence' => $confidence,
            'provenance' => $provenance,
            'map_version' => $mapVersion,
            'id_seller' => $idSeller,
            'seller_involved' => $sellerInvolved ? 1 : 0,
            'observed_at' => $observedAt,
            'recorded_at' => date('Y-m-d H:i:s'),
            'recorded_by_actor_type' => (string) ($fact['actor_type'] ?? 'system'),
            'recorded_by_actor_id' => (int) ($fact['actor_id'] ?? 0),
            'fingerprint' => $fingerprint,
        ];

        /* INSERT IGNORE, not a checked insert. The uniqueness index is the real
           guarantee; two concurrent observers would otherwise both pass the
           hasFingerprint() check above and both write. */
        /* $null_values = true, or PrestaShop writes NULL columns as the empty
           string and `id_seller = ''` stops meaning "no seller". */
        if (!$this->db->insert('ts_order_outcome', $this->escape($row), true, true, \Db::INSERT_IGNORE)) {
            return 0;
        }

        $id = (int) $this->db->Insert_ID();

        /* INSERT IGNORE on a duplicate reports success and inserts nothing. */
        return $this->db->Affected_Rows() > 0 ? $id : 0;
    }

    public function hasFingerprint(string $fingerprint): bool
    {
        /* ADR-118: no explicit LIMIT — PrestaShop appends its own to getValue(). */
        return (bool) $this->db->getValue(
            'SELECT `id_ts_order_outcome` FROM `' . $this->tableName() . '`
              WHERE `fingerprint` = \'' . pSQL($fingerprint) . '\'');
    }

    public function count(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . $this->tableName() . '`');
    }

    /**
     * Every fact recorded about one order, oldest first.
     *
     * @return array<int,array<string,mixed>>
     */
    public function forOrder(int $idOrder): array
    {
        return (array) $this->db->executeS(
            'SELECT * FROM `' . $this->tableName() . '`
              WHERE `id_order` = ' . (int) $idOrder . '
              ORDER BY `observed_at` ASC, `id_ts_order_outcome` ASC');
    }

    /**
     * The current reading of an order: the most recently recorded fact under
     * the newest map version present for it.
     *
     * Deliberately a QUERY rather than a stored "is_current" flag. A flag
     * would have to be updated, and updating is what this log does not do.
     *
     * @return array<string,mixed>|null
     */
    public function latestForOrder(int $idOrder, string $scope = OutcomeIdentity::SCOPE_ORDER): ?array
    {
        $rows = (array) $this->db->executeS(
            'SELECT * FROM `' . $this->tableName() . '`
              WHERE `id_order` = ' . (int) $idOrder . '
                AND `scope` = \'' . pSQL($scope) . '\'
              ORDER BY `observed_at` DESC, `id_ts_order_outcome` DESC');

        return $rows === [] ? null : $rows[0];
    }

    /** @return array<string,int> outcome => count */
    public function countByOutcome(): array
    {
        $counts = [];

        foreach (OutcomeFact::all() as $outcome) {
            $counts[$outcome] = 0;
        }

        foreach ((array) $this->db->executeS(
            'SELECT `outcome`, COUNT(*) AS `n` FROM `' . $this->tableName() . '`
              GROUP BY `outcome`') as $row) {
            $counts[(string) $row['outcome']] = (int) $row['n'];
        }

        return $counts;
    }

    /** @return array<string,int> confidence => count */
    public function countByConfidence(): array
    {
        $counts = [];

        foreach (MappingConfidence::all() as $confidence) {
            $counts[$confidence] = 0;
        }

        foreach ((array) $this->db->executeS(
            'SELECT `confidence`, COUNT(*) AS `n` FROM `' . $this->tableName() . '`
              GROUP BY `confidence`') as $row) {
            $counts[(string) $row['confidence']] = (int) $row['n'];
        }

        return $counts;
    }

    /** @return array<string,int> attribution => count */
    public function countByAttribution(): array
    {
        $counts = [];

        foreach (AttributionParty::all() as $party) {
            $counts[$party] = 0;
        }

        foreach ((array) $this->db->executeS(
            'SELECT `attribution`, COUNT(*) AS `n` FROM `' . $this->tableName() . '`
              GROUP BY `attribution`') as $row) {
            $counts[(string) $row['attribution']] = (int) $row['n'];
        }

        return $counts;
    }

    /**
     * Rows attributing an outcome to a seller without recorded involvement.
     *
     * Should always be empty. It is queried rather than assumed because the
     * guarantee lives in code that a future change could weaken, and a
     * diagnostic that only restates the code proves nothing.
     *
     * @return array<int,array<string,mixed>>
     */
    public function sellerAttributionsWithoutInvolvement(): array
    {
        return (array) $this->db->executeS(
            'SELECT * FROM `' . $this->tableName() . '`
              WHERE `attribution` = \'' . pSQL(AttributionParty::SELLER) . '\'
                AND `seller_involved` = 0');
    }

    /**
     * Rows naming a party on an entry not entitled to name one.
     *
     * @return array<int,array<string,mixed>>
     */
    public function namedPartiesOnUnsettledEntries(): array
    {
        $named = array_filter(AttributionParty::all(), static function ($party) {
            return AttributionParty::namesAParty($party);
        });

        $quoted = array_map(static function ($party) {
            return '\'' . pSQL($party) . '\'';
        }, $named);

        return (array) $this->db->executeS(
            'SELECT * FROM `' . $this->tableName() . '`
              WHERE `attribution` IN (' . implode(',', $quoted) . ')
                AND `confidence` <> \'' . pSQL(MappingConfidence::SAFE) . '\'');
    }

    /**
     * The live order-state names, in one language.
     *
     * Lives here rather than in the controller because the module's rule is
     * that a controller holds no SQL — and because the names are what the
     * mapping is read AGAINST, which makes them part of the outcome layer's
     * business rather than a presentation detail.
     *
     * @return array<int,string> id_order_state => name
     */
    public function orderStateNames(int $idLang): array
    {
        $names = [];

        foreach ((array) $this->db->executeS(
            'SELECT `id_order_state`, `name` FROM `' . _DB_PREFIX_ . 'order_state_lang`
              WHERE `id_lang` = ' . (int) $idLang) as $row) {
            $names[(int) $row['id_order_state']] = (string) $row['name'];
        }

        return $names;
    }

    /** @return string[] every distinct map version the log carries */
    public function mapVersions(): array
    {
        $versions = [];

        foreach ((array) $this->db->executeS(
            'SELECT DISTINCT `map_version` FROM `' . $this->tableName() . '`
              ORDER BY `map_version`') as $row) {
            $versions[] = (string) $row['map_version'];
        }

        return $versions;
    }

    /**
     * @param array<string,mixed> $row
     *
     * @return array<string,mixed>
     */
    private function escape(array $row): array
    {
        $escaped = [];

        foreach ($row as $column => $value) {
            /* NULL must reach the driver as NULL, not as the string ''. */
            $escaped[$column] = $value === null ? null
                : (is_int($value) ? $value : pSQL((string) $value));
        }

        return $escaped;
    }
}
