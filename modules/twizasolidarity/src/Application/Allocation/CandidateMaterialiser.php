<?php
/**
 * TWIZA Solidarity — turning a real observed opportunity into a governed snapshot.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  READ ONLY. IT DECIDES NOTHING AND WRITES NOTHING.                     │
 * │                                                                        │
 * │  It materialises the candidate universe and loads the governed facts   │
 * │  Solidarity V1 needs. It never ranks, never selects, never persists.   │
 * │  Selection is P17-E3's; this phase only proves the bridge is correct.  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY IT CALLS THE OBSERVER
 *
 * `AllocationOpportunityObserver::discoverCandidates()` already implements
 * offer-grain candidate discovery against the canonical rule
 * (`OfferSupplyEligibility`). Reimplementing that query would create the
 * second source of truth this phase was told not to create, and the two would
 * drift the first time somebody changed what "eligible offer" means.
 *
 * Only the READ method is called. `record()` — the writer — is never reached,
 * which matters more than it sounds: `priorFor()` derives fairness exposure by
 * counting `ts_allocation_candidate` rows, so a materialiser that wrote rows
 * would inflate the very denominator it is about to read. Observing must not
 * change what is observed.
 *
 * ⚠ ONE PLACE WHERE IT DELIBERATELY DOES NOT REUSE
 *
 * The observer's own `sellableStockFor()` sums stock movements on open batches
 * and floors at zero. It predates P17-D8.1 and **does not subtract held
 * reservations**. P17-D8.1 made `sellableByPoint()` the governed answer, which
 * subtracts actively-held reservations and keeps `raw_sellable` signed while
 * flooring only the public figure.
 *
 * So hard eligibility here uses `sellableByPoint()`. Using the older number
 * would let a cooperative pass an eligibility test on units already promised
 * to another customer. The divergence is reported rather than silently
 * patched — the observer's historical records stay as they were written.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Allocation;

use Twiza\Solidarity\Domain\Allocation\CandidateReason;
use Twiza\Solidarity\Domain\Allocation\CandidateSnapshot;
use Twiza\Solidarity\Domain\Allocation\OpportunityInput;
use Twiza\Solidarity\Application\Facts\SellerFactService;
use Twiza\Solidarity\Domain\Facts\FactWindow;
use Twiza\Solidarity\Domain\Facts\MeasuredValue;
use Twiza\Solidarity\Domain\Facts\MeasurementState;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeInventoryRepository;

final class CandidateMaterialiser
{
    public const VERSION = 'p17e2-candidate-materialiser-1.0.0';

    /** Fact keys, so a caller never spells one differently from the loader. */
    public const F_ALLOCATIONS = 'allocations_lifetime';
    public const F_EXPOSURE = 'eligible_exposure_lifetime';
    public const F_LAST_ALLOCATED = 'last_allocated_at';
    public const F_REGION = 'seller_region';
    public const F_PROVINCE = 'seller_province';
    public const F_CITY = 'seller_city';
    public const F_SELLABLE = 'sellable_quantity';
    /** ADR-327 §4 — 1 when the cooperative holds a preferring badge for this product. */
    public const F_BADGE_PREFERENCE = 'badge_preference';

    /** @var \Db */
    private $db;

    /** @var CooperativeInventoryRepository */
    private $inventory;

    /** @var SellerFactService the governed publisher of seller facts */
    private $facts;

    public function __construct(
        ?\Db $db = null,
        ?CooperativeInventoryRepository $inventory = null,
        ?SellerFactService $facts = null
    ) {
        $this->db = $db ?? \Db::getInstance();
        $this->inventory = $inventory ?? new CooperativeInventoryRepository();
        $this->facts = $facts ?? new SellerFactService();
    }

    /**
     * Build the snapshot for one observed opportunity.
     *
     * Returns null only when the opportunity does not exist — which is a
     * missing row, not an empty candidate set. An opportunity with no
     * candidates returns a snapshot whose cardinality is ZERO, because that
     * is a legitimate answer and the caller must be able to see it.
     */
    public function forOpportunity(int $idOpportunity, int $idLang = 2): ?OpportunityInput
    {
        $row = $this->db->getRow(
            'SELECT `id_ts_allocation_opportunity`, `operation_key`, `id_product`,
                    `id_product_attribute`, `requested_quantity`,
                    `customer_region_resolved`, `customer_province_resolved`,
                    `customer_city_resolved`
               FROM `' . _DB_PREFIX_ . 'ts_allocation_opportunity`
              WHERE `id_ts_allocation_opportunity` = ' . (int) $idOpportunity);

        if (!is_array($row) || $row === []) {
            return null;
        }

        return $this->build(
            (int) $row['id_ts_allocation_opportunity'],
            (string) $row['operation_key'],
            (int) $row['id_product'],
            (int) $row['id_product_attribute'],
            (int) $row['requested_quantity'],
            $this->intOrNull($row['customer_region_resolved']),
            $this->intOrNull($row['customer_province_resolved']),
            $this->intOrNull($row['customer_city_resolved']),
            $idLang
        );
    }

    /**
     * The materialisation itself, with the opportunity's facts supplied.
     *
     * Separated so tests can drive 0/1/N with synthetic identities without a
     * production opportunity row, which is what makes the N case testable at
     * all today (ADR-277).
     */
    public function build(
        int $idOpportunity,
        string $operationKey,
        int $idProduct,
        int $idAttribute,
        int $quantity,
        ?int $customerRegion,
        ?int $customerProvince,
        ?int $customerCity,
        int $idLang = 2,
        string $provenance = CandidateReason::SOURCE_NATURAL
    ): OpportunityInput {
        return $this->materialiseFrom($this->offerRows($idProduct, $idAttribute),
            $idOpportunity, $operationKey, $idProduct, $idAttribute, $quantity,
            $customerRegion, $customerProvince, $customerCity, $idLang, $provenance);
    }

    /**
     * The materialisation, with the offer rows supplied.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  THE SEAM THAT MAKES N TESTABLE TODAY.                           │
     * │                                                                  │
     * │  This marketplace has one cooperative, so the N-candidate case   │
     * │  cannot be reached through production data. Rather than wait for │
     * │  ONBOARD-1 (ADR-277), tests drive this method with deterministic │
     * │  synthetic rows. Nothing synthetic is ever written anywhere.     │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * @param array<int,array<string,mixed>> $offers offer-grain rows
     */
    public function materialiseFrom(
        array $offers,
        int $idOpportunity,
        string $operationKey,
        int $idProduct,
        int $idAttribute,
        int $quantity,
        ?int $customerRegion,
        ?int $customerProvince,
        ?int $customerCity,
        int $idLang = 2,
        string $provenance = CandidateReason::SOURCE_NATURAL,
        ?array $sellableOverride = null,
        ?array $geographyOverride = null,
        ?array $preferenceOverride = null
    ): OpportunityInput {

        /* ── COLLAPSE TO COOPERATIVE, BEFORE ANY COMPARISON ────────────
           A cooperative with ten equivalent offers is one candidate. The
           offers are kept as evidence; their COUNT is never a comparison
           input, and a diagnostic asserts no policy stage reads it. */
        $byCooperative = [];

        foreach ($offers as $offer) {
            $id = (int) $offer['id_ts_cooperative'];
            $byCooperative[$id][] = $offer;
        }

        /* ┌──────────────────────────────────────────────────────────────┐
           │  BATCHED, BECAUSE THE FIRST VERSION WAS AN N+1.              │
           │                                                              │
           │  Calling the fact service once per cooperative measured at   │
           │  4.4 ms per candidate — 4.1 seconds for a thousand. The      │
           │  service already accepts a list, so the whole set costs one  │
           │  pass instead of N.                                          │
           └──────────────────────────────────────────────────────────────┘ */
        $governed = $byCooperative === []
            ? []
            : $this->facts->factsForCooperatives(
                array_map('intval', array_keys($byCooperative)), FactWindow::LIFETIME);

        /* ADR-327 §4 — who holds, valid, a badge that prefers it for this
           product. One batched question; an override means DO NOT QUERY. */
        $preferred = $preferenceOverride ?? ($byCooperative === [] ? []
            : \Twiza\Solidarity\Infrastructure\Badges\BadgesModule::preferred($idProduct,
                array_map('intval', array_keys($byCooperative))));

        $sellable = [];
        $candidates = [];

        foreach ($byCooperative as $cooperativeId => $rows) {
            if (!isset($sellable[$cooperativeId])) {
                $sellable[$cooperativeId] = $sellableOverride !== null
                    ? ($sellableOverride[$cooperativeId] ?? [])
                    : $this->sellableFor($cooperativeId, $idLang);
            }

            $candidates[] = $this->candidateFor($cooperativeId, $rows, $quantity,
                $sellable[$cooperativeId], $provenance,
                /* An override supplied means DO NOT QUERY. A cooperative absent
                   from it has no declared geography, which is a legitimate
                   state — not a reason to fall back to the database and make
                   a hermetic test reach for one. */
                $geographyOverride === null ? null
                    : ($geographyOverride[$cooperativeId]
                        ?? ['region' => null, 'province' => null, 'city' => null]),
                $governed[$cooperativeId] ?? [],
                !empty($preferred[$cooperativeId]));
        }

        $reasons = [$provenance];

        if ($candidates === []) {
            $reasons[] = CandidateReason::EXCLUDED_NO_MATCHING_OFFER;
        }

        if ($customerRegion === null) {
            $reasons[] = CandidateReason::ABSTAIN_CUSTOMER_LOCALITY_UNKNOWN;
        }

        return new OpportunityInput($idOpportunity, $operationKey, $idProduct, $idAttribute,
            $quantity, $customerRegion, $customerProvince, $customerCity,
            $candidates, $reasons, $provenance);
    }

    /* ═══════════════════════ one cooperative ═══════════════════════ */

    /**
     * @param array<int,array<string,mixed>> $rows        this cooperative's offers
     * @param array<int,int>                 $sellableFor offer id => public sellable
     */
    private function candidateFor(
        int $cooperativeId,
        array $rows,
        int $quantity,
        array $sellableFor,
        string $provenance,
        ?array $geography = null,
        array $governedFacts = [],
        bool $preferred = false
    ): CandidateSnapshot {
        $reasons = [];
        $eligibleOfferIds = [];
        $bestSellable = null;
        $anyOfferPassedRule = false;
        $ruleReason = '';

        foreach ($rows as $row) {
            if ((int) $row['is_eligible'] !== 1) {
                $ruleReason = $ruleReason ?: (string) $row['eligibility_reason'];
                continue;
            }

            $anyOfferPassedRule = true;
            $offerId = (int) $row['id_ts_cooperative_product_offer'];
            $eligibleOfferIds[] = $offerId;

            /* Conservative on purpose: the best SINGLE offer, not the sum
               across offers or sales points. Summing would silently answer
               owner decision D-D (may one cooperative's stock be split across
               several sales points?), which is open and not this phase's to
               decide. With one sales point the two are identical anyway. */
            if (array_key_exists($offerId, $sellableFor)) {
                $bestSellable = $bestSellable === null
                    ? $sellableFor[$offerId] : max($bestSellable, $sellableFor[$offerId]);
            }
        }

        $eligible = true;

        if (!$anyOfferPassedRule) {
            $eligible = false;
            $reasons[] = CandidateReason::EXCLUDED_OFFER_RULE;
        } elseif ($bestSellable === null) {
            /* FAIL CLOSED. Elsewhere an unknown abstains harmlessly; here the
               customer is the one who would discover nobody had the goods. */
            $eligible = false;
            $reasons[] = CandidateReason::EXCLUDED_SELLABLE_UNKNOWN;
        } elseif ($bestSellable < max(1, $quantity)) {
            $eligible = false;
            $reasons[] = CandidateReason::EXCLUDED_INSUFFICIENT_SELLABLE;
        } else {
            $reasons[] = CandidateReason::ELIGIBLE;
        }

        $facts = $this->factsFor($cooperativeId, $bestSellable, $reasons, $geography, $governedFacts, $preferred);

        return new CandidateSnapshot($cooperativeId, $eligibleOfferIds ?: array_map(
            static function (array $r): int {
                return (int) $r['id_ts_cooperative_product_offer'];
            }, $rows), $eligible, $reasons, $facts, $provenance);
    }

    /* ═══════════════════════ fact loading ═══════════════════════ */

    /**
     * The governed facts Solidarity V1 needs.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  DELEGATED, NOT REIMPLEMENTED.                                   │
     * │                                                                  │
     * │  `SellerFactService` is the module's governed publisher of seller │
     * │  facts. It already returns `MeasuredValue` with the right         │
     * │  measurement state, and P17-E0's catalogue already governs what   │
     * │  each fact's absence MEANS.                                      │
     * │                                                                  │
     * │  The first draft ran its own SQL against ts_order_line_assignment │
     * │  and an existing diagnostic rejected it within minutes — nothing  │
     * │  under Application/Allocation may name that table at all. The     │
     * │  guard was right twice: it is a second source of truth, and the   │
     * │  allocation-observation layer has no business reaching into       │
     * │  assignments.                                                    │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * `no_observations` is carried through UNCHANGED and never flattened to a
     * measured zero. Whether that absence means zero or unknown is the
     * catalogue's decision, applied by the policy — collapsing it here would
     * destroy the distinction several phases exist to protect.
     *
     * @param string[] $reasons appended to, by reference
     *
     * @return array<string,MeasuredValue>
     */
    private function factsFor(
        int $cooperativeId,
        ?int $sellable,
        array &$reasons,
        ?array $geographyOverride = null,
        array $governed = [],
        bool $preferred = false
    ): array {

        $map = [
            self::F_ALLOCATIONS => ['assignments_recorded',
                CandidateReason::FACT_ALLOCATIONS, CandidateReason::FACT_ALLOCATIONS],
            self::F_EXPOSURE => ['eligible_opportunities',
                CandidateReason::FACT_EXPOSURE, CandidateReason::FACT_EXPOSURE],
            self::F_LAST_ALLOCATED => ['last_assignment_at',
                CandidateReason::FACT_LAST_ALLOCATED, CandidateReason::ABSTAIN_NEVER_ALLOCATED],
        ];

        $facts = [];

        foreach ($map as $key => [$code, $whenMeasured, $whenAbsent]) {
            $value = $governed[$code] ?? MeasuredValue::unmeasured(
                MeasurementState::NO_OBSERVATIONS, $code, FactWindow::LIFETIME);
            $facts[$key] = $value;
            $reasons[] = $value->isMeasured() ? $whenMeasured : $whenAbsent;
        }

        /* Geography is read from the cooperative record rather than from the
           fact catalogue, because the catalogue publishes only whether the
           REGION is known — the ladder needs province and city too. */
        $geo = $geographyOverride ?? $this->geographyFor($cooperativeId);

        foreach ([[self::F_REGION, 'region', CandidateReason::FACT_REGION, CandidateReason::ABSTAIN_REGION_UNKNOWN],
                  [self::F_PROVINCE, 'province', CandidateReason::FACT_PROVINCE, CandidateReason::ABSTAIN_PROVINCE_UNKNOWN],
                  [self::F_CITY, 'city', CandidateReason::FACT_CITY, CandidateReason::ABSTAIN_CITY_UNKNOWN]]
                 as [$key, $field, $present, $absent]) {
            if ($geo[$field] === null) {
                $facts[$key] = MeasuredValue::unmeasured(
                    MeasurementState::NO_OBSERVATIONS, 'ts_cooperative', FactWindow::LIFETIME);
                $reasons[] = $absent;
            } else {
                $facts[$key] = MeasuredValue::measured(
                    $geo[$field], null, 'ts_cooperative', FactWindow::LIFETIME);
                $reasons[] = $present;
            }
        }

        if ($sellable === null) {
            $facts[self::F_SELLABLE] = MeasuredValue::unmeasured(
                MeasurementState::NO_OBSERVATIONS, 'ts_stock_movement', 'current');
        } else {
            $facts[self::F_SELLABLE] = MeasuredValue::measured(
                $sellable, null, 'ts_stock_movement', 'current');
            $reasons[] = CandidateReason::FACT_SELLABLE;
        }

        /* ADR-327 §4 — a fact, never a score: 1 or 0, read by the fairness
           stage only inside its near-tie band. Not holding one is a real
           zero, so it is measured either way. */
        $facts[self::F_BADGE_PREFERENCE] = MeasuredValue::measured($preferred ? 1 : 0, null, 'ts_badge', 'current');

        if ($preferred) {
            $reasons[] = CandidateReason::FACT_BADGE_PREFERENCE;
        }

        return $facts;
    }
    /** @return array{region:?int,province:?int,city:?int} */
    private function geographyFor(int $cooperativeId): array
    {
        $row = $this->db->getRow(
            'SELECT `id_ts_geo_region`, `id_ts_geo_province`, `id_ts_geo_city`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative`
              WHERE `id_ts_cooperative` = ' . (int) $cooperativeId);

        if (!is_array($row) || $row === []) {
            return ['region' => null, 'province' => null, 'city' => null];
        }

        return [
            'region' => $this->intOrNull($row['id_ts_geo_region']),
            'province' => $this->intOrNull($row['id_ts_geo_province']),
            'city' => $this->intOrNull($row['id_ts_geo_city']),
        ];
    }

    /**
     * Governed sellable quantity per offer (P17-D8.1), not the observer's
     * older movement sum.
     *
     * @return array<int,int> offer id => public sellable
     */
    private function sellableFor(int $cooperativeId, int $idLang): array
    {
        $out = [];

        foreach ($this->inventory->sellableByPoint($cooperativeId, $idLang) as $row) {
            $offerId = (int) $row['id_ts_cooperative_product_offer'];
            /* Best single sales point, never the sum — see candidateFor(). */
            $value = (int) $row['public_sellable'];
            $out[$offerId] = isset($out[$offerId]) ? max($out[$offerId], $value) : $value;
        }

        return $out;
    }

    /**
     * Offer rows judged by the canonical rule.
     *
     * The eligibility verdict comes from `OfferSupplyEligibility` through the
     * observer's existing discovery, so there is one definition of "eligible
     * offer" in the module rather than two.
     *
     * @return array<int,array<string,mixed>>
     */
    private function offerRows(int $idProduct, int $idAttribute): array
    {
        $observer = new AllocationOpportunityObserver($this->db);

        /* discoverCandidates() is the READ half. record() is never called —
           writing candidate rows here would inflate the exposure denominator
           that historyFor() is about to read. */
        return $observer->discoverCandidates($idProduct, $idAttribute, 0, null);
    }

    private function intOrNull($value): ?int
    {
        return ($value === null || $value === '' || (int) $value === 0) ? null : (int) $value;
    }
}
