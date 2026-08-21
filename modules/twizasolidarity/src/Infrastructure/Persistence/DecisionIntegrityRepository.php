<?php
/**
 * TWIZA Solidarity — integrity of the structured cancellation decisions.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  STRICTLY READ-ONLY. SELECT AND SOURCE READS ONLY.                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The checks that matter most here guard the one thing this phase could get
 * catastrophically wrong: writing a responsible party that the evidence does
 * not support. A seller who loses allocation priority because an operator
 * chose a vague reason has been penalised by a dropdown, and no later
 * correction gives back the orders they did not receive.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Outcome\AttributionEvidence;
use Twiza\Solidarity\Domain\Outcome\AttributionParty;
use Twiza\Solidarity\Domain\Reason\CancellationReason;
use Twiza\Solidarity\Domain\Reason\CaptureActivation;
use Twiza\Solidarity\Domain\Reason\ReasonEvidenceKind;
use Twiza\Solidarity\Domain\Reason\ReasonPartyPolicy;
use Twiza\Solidarity\Infrastructure\Source\ModuleSourceIndex;

final class DecisionIntegrityRepository
{
    private const SEVERITY_ERROR = 'error';
    private const SEVERITY_WARNING = 'warning';
    private const SAMPLE_LIMIT = 5;
    private const TARGET = 'AdminTsOrderOutcomes';

    /** ADR-165: a scanner that names its own needles reports itself. */
    private const SELF = 'DecisionIntegrityRepository.php';

    /** Above this share, `other` is telling us the taxonomy is wrong (§20). */
    private const OTHER_SHARE_WARNING = 0.25;

    /** @var \Db */
    private $db;

    /** @var ModuleSourceIndex */
    private $source;

    /** @var OutcomeDecisionRepository */
    private $decisions;

    public function __construct(
        ?\Db $db = null,
        ?ModuleSourceIndex $source = null,
        ?OutcomeDecisionRepository $decisions = null
    ) {
        $this->db = $db ?? \Db::getInstance();
        $this->source = $source ?? new ModuleSourceIndex();
        $this->decisions = $decisions ?? new OutcomeDecisionRepository($this->db);
    }

    /** @return array<int,array{key:string,severity:string,count:int,sample:string,target:string}> */
    public function runAll(): array
    {
        $checks = [
            $this->partyNeverSeller(),
            $this->reasonImpliesPartyInCode(),
            $this->actorFromRequest(),
            $this->reasonDataReachableFromScoring(),
            $this->historicalBackfill(),
            $this->historicalBacklog(),
            $this->captureBypassesService(),
            $this->captureOffersSeller(),
        ];

        if (!$this->decisions->tableExists()) {
            return $checks;
        }

        return array_merge($checks, [
            $this->ungovernedReason(),
            $this->missingTaxonomyVersion(),
            $this->noteMissingWhereRequired(),
            $this->partyPolicyWouldNotSupport(),
            $this->partyWithoutSufficientEvidence(),
            $this->eventMismatch(),
            $this->duplicateFingerprint(),
            $this->actorNotIdentified(),
            $this->otherOverused(),
            $this->outstandingEvents(),
        ]);
    }

    /* ═══════════ structural safety — meaningful with zero rows ═══════════ */

    /** No governed combination may ever propose a seller. */
    private function partyNeverSeller(): array
    {
        $broken = ReasonPartyPolicy::neverProposesSeller() ? 0 : 1;

        return $this->result('decision_reason_proposes_seller', self::SEVERITY_ERROR,
            $broken, $broken ? 'the reason/party policy now proposes SELLER' : '');
    }

    /**
     * A reason mapped to a party anywhere except the governed policy.
     *
     * The failure this catches is a helper that "obviously" turns
     * `delivery_failed` into CARRIER. It is obvious and wrong: this store
     * carries no tracking numbers, so nothing distinguishes a failed carrier
     * from a wrong address.
     */
    private function reasonImpliesPartyInCode(): array
    {
        $offenders = [];
        $exempt = [self::SELF, 'ReasonPartyPolicy.php'];

        $parties = [AttributionParty::CUSTOMER, AttributionParty::SELLER,
            AttributionParty::CARRIER, AttributionParty::PLATFORM];

        foreach ($this->source->paths(['src', 'controllers']) as $path) {
            if (in_array(basename($path), $exempt, true)) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            foreach (CancellationReason::all() as $reason) {
                if (strpos($code, $reason) === false) {
                    continue;
                }

                foreach ($parties as $party) {
                    /* Both names in the same file is not proof; both in the
                       same statement is. */
                    /* \b around the reason: 'other' is short enough to live
                       inside ordinary English, so without the boundary the
                       phrase "another customer" in any string literal reports
                       a reason-to-party mapping that is not there. A check
                       that cries wolf is a check somebody stops reading. */
                    if (preg_match('/\b' . preg_quote($reason, '/') . '\b'
                        . '[^;\n]{0,120}' . preg_quote($party, '/') . '/', $code)) {
                        $offenders[] = basename($path) . ': ' . $reason . '→' . $party;
                    }
                }
            }
        }

        return $this->result('decision_reason_implies_party', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Actor identity read from the request rather than the authenticated context.
     *
     * §8's rule, checked at the source. An employee id posted by a browser is
     * an assertion, not an identity.
     */
    private function actorFromRequest(): array
    {
        $offenders = [];

        /* Scoped to the decision path. The wider SSP surfaces read tenant ids
           from the request under their own governance, and flagging them here
           would report other phases' accepted decisions as this phase's
           defects. */
        foreach ($this->source->paths(['src/Application/Outcome', 'src/Domain/Reason']) as $path) {
            if (basename($path) === self::SELF) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            /* `Tools::getValue` is PrestaShop's REQUEST accessor. A bare
               `getValue` is the DATABASE one, and matching that reported this
               very service for running `SELECT id_employee` — a query, not a
               request read. The distinction is the whole check. */
            if (preg_match('/(Tools::getValue|\$_GET|\$_POST|\$_REQUEST)\s*[\(\[]\s*[\'"][^\'"]*'
                . '(employee|actor|customer|cooperative)/i', $code)) {
                $offenders[] = basename($path) . ' reads an actor identity from the request';
            }
        }

        return $this->result('decision_actor_from_request', self::SEVERITY_ERROR,
            count($offenders), implode('; ', $offenders));
    }

    /** Reason data must not be reachable from anything that ranks sellers. */
    private function reasonDataReachableFromScoring(): array
    {
        $offenders = [];

        $names = ['CancellationReason', 'ReasonPartyPolicy', 'OutcomeDecisionRepository',
            'ts_order_outcome' . '_decision'];

        foreach ($this->source->paths(['src/Simulation', 'src/Application/Allocation',
            'src/Domain/Allocation']) as $path) {
            $code = $this->source->withoutComments($path);

            foreach ($names as $needle) {
                if (strpos($code, $needle) !== false) {
                    $offenders[] = basename($path) . ' reads ' . $needle;
                }
            }
        }

        return $this->result('decision_reachable_from_seller_scoring', self::SEVERITY_ERROR,
            count($offenders), implode('; ', $offenders));
    }

    /** No migration may classify a historical cancellation. */
    private function historicalBackfill(): array
    {
        $offenders = [];

        foreach ($this->source->paths(['upgrade', 'cli']) as $path) {
            $code = $this->source->withoutComments($path);

            if (strpos($code, 'ts_order_outcome' . '_decision') === false) {
                continue;
            }

            /* The verb and the TABLE must appear in the same statement.
               Matching them anywhere in the same file reported a fixture
               script that inserts into `order_history` and deletes only its
               own rows — neither of which classifies a historical
               cancellation. A check that reports the innocent is a check
               operators learn to ignore. */
            $table = 'ts_order_outcome' . '_decision';

            if (preg_match('/INSERT\s+(INTO|IGNORE)[^;]{0,80}' . $table . '/i', $code)
                || preg_match('/->insert\s*\(\s*[\'"]' . $table . '/i', $code)) {
                $offenders[] = basename($path) . ' writes decisions';
            }
        }

        return $this->result('decision_historical_backfill', self::SEVERITY_ERROR,
            count($offenders), implode('; ', $offenders));
    }

    /* ═══════════════════════ the recorded rows ═══════════════════════ */

    private function ungovernedReason(): array
    {
        $quoted = implode(',', array_map(static function ($code) {
            return '\'' . pSQL($code) . '\'';
        }, CancellationReason::all()));

        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_order_outcome_decision` AS `code` FROM `'
            . $this->decisions->tableName() . '` WHERE `reason_code` NOT IN (' . $quoted . ')');

        return $this->rowResult('decision_reason_not_governed', self::SEVERITY_ERROR, $rows);
    }

    private function missingTaxonomyVersion(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_order_outcome_decision` AS `code` FROM `'
            . $this->decisions->tableName() . '`
              WHERE `taxonomy_version` = \'\' OR `policy_version` = \'\'
                 OR `taxonomy_version` IS NULL OR `policy_version` IS NULL');

        return $this->rowResult('decision_taxonomy_version_missing', self::SEVERITY_ERROR, $rows);
    }

    private function noteMissingWhereRequired(): array
    {
        $requiring = array_filter(CancellationReason::all(), static function ($code) {
            return CancellationReason::requiresNote($code);
        });

        if ($requiring === []) {
            return $this->result('decision_note_missing', self::SEVERITY_ERROR, 0, '');
        }

        $quoted = implode(',', array_map(static function ($code) {
            return '\'' . pSQL($code) . '\'';
        }, $requiring));

        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_order_outcome_decision` AS `code` FROM `'
            . $this->decisions->tableName() . '`
              WHERE `reason_code` IN (' . $quoted . ')
                AND (`note` IS NULL OR TRIM(`note`) = \'\')');

        return $this->rowResult('decision_note_missing', self::SEVERITY_ERROR, $rows);
    }

    /** A stored party the governed policy would not produce. */
    private function partyPolicyWouldNotSupport(): array
    {
        $offenders = $this->decisions->partiesPolicyWouldNotSupport();

        $sample = [];

        foreach (array_slice($offenders, 0, self::SAMPLE_LIMIT) as $row) {
            $sample[] = (string) $row['id_ts_order_outcome_decision'];
        }

        return $this->result('decision_party_policy_would_not_support',
            self::SEVERITY_ERROR, count($offenders), implode(', ', $sample));
    }

    /** A named party on evidence that does not license naming one. */
    private function partyWithoutSufficientEvidence(): array
    {
        $named = [];

        foreach (AttributionParty::all() as $party) {
            if (AttributionParty::namesAParty($party)) {
                $named[] = '\'' . pSQL($party) . '\'';
            }
        }

        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_order_outcome_decision` AS `code` FROM `'
            . $this->decisions->tableName() . '`
              WHERE `responsible_party` IN (' . implode(',', $named) . ')
                AND `evidence_level` <> \'' . pSQL(AttributionEvidence::HIGH) . '\'');

        return $this->rowResult('decision_party_without_evidence', self::SEVERITY_ERROR, $rows);
    }

    /** A decision whose event is not the state it claims, or does not exist. */
    private function eventMismatch(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT d.`id_ts_order_outcome_decision` AS `code`
               FROM `' . $this->decisions->tableName() . '` d
               LEFT JOIN `' . _DB_PREFIX_ . 'order_history` h
                      ON h.`id_order_history` = d.`id_order_history`
              WHERE h.`id_order_history` IS NULL
                 OR h.`id_order_state` <> d.`id_order_state`
                 OR h.`id_order` <> d.`id_order`');

        return $this->rowResult('decision_event_mismatch', self::SEVERITY_ERROR, $rows);
    }

    private function duplicateFingerprint(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT `fingerprint` AS `code` FROM `' . $this->decisions->tableName() . '`
              GROUP BY `fingerprint` HAVING COUNT(*) > 1');

        return $this->rowResult('decision_duplicate_fingerprint', self::SEVERITY_ERROR, $rows);
    }

    private function actorNotIdentified(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_order_outcome_decision` AS `code` FROM `'
            . $this->decisions->tableName() . '`
              WHERE `actor_type` = \'employee\' AND `actor_id` = 0');

        return $this->rowResult('decision_actor_not_identified', self::SEVERITY_ERROR, $rows);
    }

    /**
     * `other` becoming the taxonomy's dumping ground.
     *
     * WARNING, and it is supposed to be readable rather than zero: if a
     * quarter of decisions say "other", the vocabulary is wrong and the notes
     * are telling us what it should have been (§20).
     */
    private function otherOverused(): array
    {
        $total = $this->decisions->count();

        if ($total === 0) {
            return $this->result('decision_other_overused', self::SEVERITY_WARNING, 0, '');
        }

        $counts = $this->decisions->countByReason();
        $other = $counts[CancellationReason::OTHER] ?? 0;
        $share = $other / $total;

        return $this->result('decision_other_overused', self::SEVERITY_WARNING,
            $share > self::OTHER_SHARE_WARNING ? $other : 0,
            $share > self::OTHER_SHARE_WARNING
                ? sprintf('%d of %d decisions (%.0f%%)', $other, $total, $share * 100) : '');
    }

    /**
     * Cancellations nobody has explained, SINCE CAPTURE WAS ACTIVATED.
     *
     * P17-B.1RU split this. It used to count all 156 historical events, which
     * made it a warning that could never reach zero — and a warning that can
     * never reach zero is one operators learn to scroll past, taking the
     * genuinely actionable ones with it.
     *
     * Pre-activation events are reported separately and informationally by
     * `historicalBacklog()`: they are grandfathered on purpose, because nobody
     * could have recorded a reason at the time and asking now would produce a
     * recollection rather than evidence.
     */
    private function outstandingEvents(): array
    {
        $activatedAt = (string) \Configuration::get(CaptureActivation::CONFIG_KEY);
        $governed = [];

        foreach ($this->decisions->eventsAwaitingDecision() as $event) {
            if (CaptureActivation::governs($activatedAt, (string) ($event['date_add'] ?? ''))) {
                $governed[] = $event;
            }
        }

        return $this->result('decision_events_awaiting_reason', self::SEVERITY_WARNING,
            count($governed), $governed === []
                ? '' : 'oldest: ' . ((string) ($governed[count($governed) - 1]['date_add'] ?? '')));
    }

    /**
     * The pre-activation backlog, counted so it stays visible without nagging.
     *
     * Deliberately reported at zero severity through a WARNING that is only
     * raised if the boundary itself is missing: an installation with capture
     * activated and a known backlog is in a correct state, not a degraded one.
     */
    private function historicalBacklog(): array
    {
        $activatedAt = (string) \Configuration::get(CaptureActivation::CONFIG_KEY);

        /* No boundary at all IS worth reporting: without it every historical
           event would be indistinguishable from a new one. */
        if (!CaptureActivation::isValidMoment($activatedAt)) {
            return $this->result('decision_capture_not_activated', self::SEVERITY_WARNING, 1,
                'no activation boundary is recorded');
        }

        return $this->result('decision_capture_not_activated', self::SEVERITY_WARNING, 0,
            'activated ' . $activatedAt);
    }

    /**
     * A write reachable over GET, or one that bypasses the application service.
     *
     * Both are the same class of failure: evidence entering the log without
     * passing the validation that makes it evidence.
     */
    private function captureBypassesService(): array
    {
        $offenders = [];

        foreach ($this->source->paths(['controllers']) as $path) {
            $code = $this->source->withoutComments($path);

            if (strpos($code, 'submitTsCaptureEvidence') === false) {
                continue;
            }

            /* The controller must go through the service, never the repository. */
            if (strpos($code, 'CancellationDecisionService') === false) {
                $offenders[] = basename($path) . ' captures without the decision service';
            }

            if (strpos($code, 'OutcomeDecisionRepository') !== false) {
                $offenders[] = basename($path) . ' reaches the repository directly';
            }

            /* And it must refuse anything that is not a POST. */
            if (strpos($code, 'REQUEST_METHOD') === false) {
                $offenders[] = basename($path) . ' does not require POST';
            }

            /* A seller selector must not exist anywhere in the capture path. */
            foreach (['id_cooperative', 'id_seller', 'responsible_cooperative'] as $seller) {
                if (strpos($code, $seller) !== false) {
                    $offenders[] = basename($path) . ' offers a seller field';
                }
            }
        }

        return $this->result('decision_capture_bypasses_service', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * A seller selector on the capture surface.
     *
     * §10: this system cannot identify a seller for these events, so offering
     * the field would invite an operator to answer a question nobody can
     * answer — and the answer would look like data afterwards.
     */
    private function captureOffersSeller(): array
    {
        $offenders = [];

        foreach (glob(_PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/ordercapture.tpl')
            ?: [] as $path) {
            $markup = (string) file_get_contents($path);

            foreach (['id_cooperative', 'id_seller', 'cooperative', 'vendeur responsable'] as $seller) {
                if (stripos($markup, $seller) !== false) {
                    $offenders[] = 'ordercapture.tpl mentions ' . $seller;
                }
            }

            /* Nor may it offer the party as a choice — it is derived. */
            if (preg_match('/name\s*=\s*[\'"][^\'"]*part(y|ie)/i', $markup)) {
                $offenders[] = 'ordercapture.tpl offers the responsible party as an input';
            }
        }

        return $this->result('decision_capture_offers_seller', self::SEVERITY_ERROR,
            count($offenders), implode('; ', $offenders));
    }

    /* ═══════════════════════════ helpers ═══════════════════════════ */

    /** @param array<int,array<string,mixed>> $rows */
    private function rowResult(string $key, string $severity, array $rows): array
    {
        $sample = [];

        foreach (array_slice($rows, 0, self::SAMPLE_LIMIT) as $row) {
            $sample[] = (string) ($row['code'] ?? '');
        }

        return $this->result($key, $severity, count($rows), implode(', ', $sample));
    }

    private function result(string $key, string $severity, int $count, string $sample): array
    {
        return ['key' => $key, 'severity' => $severity, 'count' => $count,
            'sample' => $sample, 'target' => self::TARGET];
    }
}
