<?php
/**
 * TWIZA Solidarity — the observer. It watches an order line and writes nothing else.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  OBSERVATION IS NOT ASSIGNMENT.                                        │
 * │                                                                        │
 * │  This class records that a real demand existed and which cooperatives  │
 * │  COULD have served it. It selects nobody, reserves nothing, obliges    │
 * │  nobody, and cannot change an order, a cart, stock or a reservation.   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * FAIL-SAFE, NOT FAIL-SILENT
 *
 * It runs inside `actionValidateOrder`, where an order already exists and the
 * customer has already committed (ADR-106). A research record must never be
 * the reason a valid order breaks, so every path is wrapped and every failure
 * returns a reason. The failure is LOGGED — swallowing it entirely would make
 * a broken observer indistinguishable from a quiet shop.
 *
 * ELIGIBILITY IS NOT RESTATED HERE
 *
 * Candidates are discovered from real approved offers on the product, and the
 * verdict comes from `OfferSupplyEligibility::decide()` — the same rule, the
 * same eight facts, the same reasons stored verbatim (ADR-212).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Allocation;

use Twiza\Solidarity\Application\Geography\CustomerLocalityResolver;
use Twiza\Solidarity\Domain\Allocation\CandidateOutcome;
use Twiza\Solidarity\Domain\Allocation\LocalityFact;
use Twiza\Solidarity\Domain\Allocation\ObservationMode;
use Twiza\Solidarity\Domain\Allocation\ObservationStage;
use Twiza\Solidarity\Domain\Geography\LocalityResolution;
use Twiza\Solidarity\Domain\Offer\OfferSupplyEligibility;
use Twiza\Solidarity\Domain\Offer\SupplyMode;
use Twiza\Solidarity\Infrastructure\Persistence\AllocationOpportunityRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

final class AllocationOpportunityObserver
{
    public const CFG_MODE = 'TS_ALLOCATION_OBSERVATION_MODE';
    public const CFG_SHADOW = 'TS_ALLOCATION_SHADOW_POLICIES';

    public const SOURCE_ORDER_LINE = 'order_line';

    /** @var \Db */
    private $db;

    /** @var AllocationOpportunityRepository */
    private $repository;

    /** @var Logger */
    private $logger;

    /** @var string|null injected so tests need no Configuration */
    private $modeOverride;

    /** @var CustomerLocalityResolver|null built on first use */
    private $resolver;

    public function __construct(
        ?\Db $db = null,
        ?AllocationOpportunityRepository $repository = null,
        ?Logger $logger = null,
        ?string $modeOverride = null,
        ?CustomerLocalityResolver $resolver = null
    ) {
        $this->db = $db ?: \Db::getInstance();
        $this->repository = $repository ?: new AllocationOpportunityRepository($this->db);
        $this->logger = $logger ?: new Logger();
        $this->modeOverride = $modeOverride;
        $this->resolver = $resolver;
    }

    /** Conservative: anything unknown, absent or misspelled means off. */
    public function mode(): string
    {
        if ($this->modeOverride !== null) {
            return ObservationMode::normalise($this->modeOverride);
        }

        if (!class_exists('\Configuration')) {
            return ObservationMode::OFF;
        }

        $value = \Configuration::get(self::CFG_MODE);

        return ObservationMode::normalise($value === false ? null : (string) $value);
    }

    public function isEnabled(): bool
    {
        return ObservationMode::writesRecords($this->mode());
    }

    /**
     * Observe every line of a real order.
     *
     * @return array{observed: int, skipped: int, reason: string}
     */
    public function observeOrder(int $idOrder): array
    {
        if (!$this->isEnabled()) {
            return ['observed' => 0, 'skipped' => 0, 'reason' => 'observation_off'];
        }

        if ($idOrder <= 0) {
            return ['observed' => 0, 'skipped' => 0, 'reason' => 'no_order'];
        }

        try {
            if (!$this->repository->tableExists()) {
                return ['observed' => 0, 'skipped' => 0, 'reason' => 'table_missing'];
            }

            $lines = (array) $this->db->executeS(
                'SELECT `id_order_detail`, `product_id`, `product_attribute_id`,
                        `product_quantity`, `total_price_tax_excl`
                   FROM `' . _DB_PREFIX_ . 'order_detail`
                  WHERE `id_order` = ' . (int) $idOrder . '
                  ORDER BY `id_order_detail` ASC');

            $observed = 0;
            $skipped = 0;

            foreach ($lines as $line) {
                $result = $this->observeLine($idOrder, $line);
                $result['recorded'] ? ++$observed : ++$skipped;
            }

            return ['observed' => $observed, 'skipped' => $skipped, 'reason' => ''];
        } catch (\Throwable $e) {
            /* LOGGED, NEVER RETHROWN. The order is already valid. */
            $this->logger->error('allocation_observation_failed', [
                'id_order' => $idOrder,
                'message' => $e->getMessage(),
            ]);

            return ['observed' => 0, 'skipped' => 0, 'reason' => 'exception'];
        }
    }

    /**
     * One order line becomes one opportunity.
     *
     * @param array<string, mixed> $line
     *
     * @return array{recorded: bool, id: int, reason: string}
     */
    public function observeLine(int $idOrder, array $line): array
    {
        $idOrderDetail = (int) ($line['id_order_detail'] ?? 0);
        $idProduct = (int) ($line['product_id'] ?? 0);
        $idAttribute = (int) ($line['product_attribute_id'] ?? 0);
        $quantity = max(1, (int) ($line['product_quantity'] ?? 1));

        if ($idProduct <= 0 || $idOrderDetail <= 0) {
            return ['recorded' => false, 'id' => 0, 'reason' => 'incomplete_source'];
        }

        $now = date('Y-m-d H:i:s');
        $geography = $this->customerGeography($idOrder);
        $candidates = $this->discoverCandidates($idProduct, $idAttribute, $quantity, $geography['region']);

        $eligible = 0;
        $serveable = 0;

        foreach ($candidates as $c) {
            if ((int) $c['is_eligible'] === 1) {
                ++$eligible;
            }

            if (CandidateOutcome::isServeable((string) $c['outcome'])) {
                ++$serveable;
            }
        }

        $header = [
            'source_type' => self::SOURCE_ORDER_LINE,
            'id_order' => $idOrder,
            'id_order_detail' => $idOrderDetail,
            'id_cart' => (int) $this->db->getValue(
                'SELECT `id_cart` FROM `' . _DB_PREFIX_ . 'orders` WHERE `id_order` = ' . (int) $idOrder) ?: null,
            'id_product' => $idProduct,
            'id_product_attribute' => $idAttribute,
            'requested_quantity' => $quantity,
            'line_value_tax_excl' => number_format((float) ($line['total_price_tax_excl'] ?? 0), 6, '.', ''),
            'currency_iso' => pSQL($this->currencyFor($idOrder)),
            'customer_id_country' => $geography['id_country'],
            'customer_id_state' => $geography['id_state'],
            'customer_postcode' => $geography['postcode'] === null ? null : pSQL($geography['postcode']),
            'customer_region_resolved' => $geography['region'],
            'customer_province_resolved' => $geography['locality']['id_province'],
            'customer_city_resolved' => $geography['locality']['id_city'],
            'customer_country_supported' => $geography['locality']['country_supported'],

            /* ┌────────────────────────────────────────────────────────────┐
               │  A CONFIDENCE CLASS, NOT A LOCALITY FACT.                  │
               └────────────────────────────────────────────────────────────┘

               Before P17-B.2 this column held a `LocalityFact` — and wrote
               `same_region` whenever a region resolved, which claimed a
               comparison no seller had taken part in. At header level there is
               no seller in view, so the only honest thing to record is HOW the
               customer's own locality was established.

               The two sides meet on the candidate row, where `locality_fact`
               still holds `LocalityFact::compare()`'s verdict (§18). Nothing
               was migrated, because there are no rows to migrate and because
               observation records what was known when it ran (ADR-241). */
            'locality_resolution' => pSQL((string) $geography['locality']['confidence']),
            'locality_source' => pSQL((string) $geography['locality']['source']),
            'locality_reason' => pSQL((string) $geography['locality']['reason']),
            'locality_ambiguous' => $geography['locality']['ambiguous'],
            'locality_resolver_version' => CustomerLocalityResolver::VERSION,
            'candidate_count' => count($candidates),
            'eligible_count' => $eligible,
            'serveable_count' => $serveable,
            'observation_mode' => pSQL($this->mode()),
            'observation_policy_version' => AllocationOpportunityRepository::OBSERVATION_POLICY_VERSION,
            'eligibility_policy_version' => OfferSupplyEligibility::VERSION,
            'integration_version' => AllocationOpportunityRepository::INTEGRATION_VERSION,
            'stage' => ObservationStage::opening(),
            'demand_seen_at' => $now,
            'confirmed_at' => null,
            'cancelled_at' => null,
            'delivered_at' => null,
            'outcome_order_state' => null,
            'operation_key' => AllocationOpportunityRepository::operationKey(
                self::SOURCE_ORDER_LINE, $idOrder, $idOrderDetail, $idProduct),
            'created_at' => $now,
        ];

        foreach ($candidates as &$candidate) {
            $candidate['created_at'] = $now;
        }
        unset($candidate);

        /* `record()` answers with an id, or 0 when the operation key already
           exists. Zero is not a failure — it is the idempotency guarantee
           reporting that this line was already observed, which the caller
           counts as `skipped` rather than as an error. */
        $id = $this->repository->record($header, $candidates);

        return [
            'recorded' => $id > 0,
            'id' => $id,
            'reason' => $id > 0 ? '' : 'already_observed',
        ];
    }

    /**
     * Real approved offers on this product, judged by the canonical rule.
     *
     * @return array<int, array<string, mixed>>
     */
    public function discoverCandidates(int $idProduct, int $idAttribute, int $quantity, ?int $customerRegion): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT o.`id_ts_cooperative_product_offer`, o.`id_ts_cooperative`, o.`active` AS `offer_active`,
                    o.`status` AS `offer_status`, o.`eligibility_status` AS `offer_eligibility_status`,
                    o.`purchase_price`, o.`default_supply_mode`, o.`minimum_quantity`, o.`maximum_quantity`,
                    o.`preparation_days_min`, o.`preparation_days_max`,
                    o.`production_capacity_quantity`, o.`production_capacity_period`,
                    c.`active` AS `cooperative_active`, c.`status` AS `cooperative_status`,
                    c.`verification_status` AS `cooperative_verification_status`,
                    c.`id_ts_geo_region` AS `seller_region`,
                    p.`id_product` AS `product_found`, p.`active` AS `product_active`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
               INNER JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                   ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
               LEFT JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = o.`id_product`
              WHERE o.`id_product` = ' . (int) $idProduct . '
                AND o.`id_product_attribute` = ' . (int) $idAttribute
                /* ADR-311 — a DEMONSTRATION partner is never a candidate for an
                   automatic allocation. ADR-303 made the demo partners active so
                   their spaces open, which also made their approved offers pass
                   the eligibility rule: switched on, the allocator could have given
                   a real customer's order to a demo partner. Found in the shadow
                   run of 2026-09-30, while the allocator was off. The observer and
                   the operational materialiser both read candidates here, so one
                   clause covers both; a MANUAL assignment stays an employee's. */
                . \Twiza\Solidarity\Domain\Cooperative\PublicVisibility::notDemoSql('c') . '
              ORDER BY o.`id_ts_cooperative_product_offer` ASC');

        $out = [];
        $order = 0;

        foreach ($rows as $row) {
            /* THE CANONICAL RULE. Its eight facts, its verdict, its words. */
            $verdict = OfferSupplyEligibility::decide([
                'offer_active' => $row['offer_active'],
                'offer_status' => $row['offer_status'],
                'offer_eligibility_status' => $row['offer_eligibility_status'],
                'cooperative_active' => $row['cooperative_active'],
                'cooperative_status' => $row['cooperative_status'],
                'cooperative_verification_status' => $row['cooperative_verification_status'],
                'product_found' => $row['product_found'],
                'product_active' => $row['product_active'],
            ]);

            $prior = $this->repository->priorFor((int) $row['id_ts_cooperative']);
            $sellerRegion = $row['seller_region'] === null ? null : (int) $row['seller_region'];
            $stock = $this->sellableStockFor((int) $row['id_ts_cooperative_product_offer']);

            /* ADR-327 §4 — a product carrying a gating badge is allocated only
               to a partner holding it, valid — or one already holding SELLABLE
               stock of it at a TWIZA facility, received while its certificate
               was valid (that stock stays sellable). */
            if ($verdict['eligible'] && (int) $stock <= 0
                && \Twiza\Solidarity\Infrastructure\Badges\BadgesModule::supplierRefusal($idProduct, (int) $row['id_ts_cooperative']) !== '') {
                $verdict = ['eligible' => false, 'reason' => 'badge_requirement_unmet'];
            }

            $outcome = $verdict['eligible']
                ? $this->serveability($row, $quantity, $stock)
                : ['outcome' => CandidateOutcome::NOT_ELIGIBLE, 'reason' => $verdict['reason']];

            $out[] = [
                'id_ts_cooperative' => (int) $row['id_ts_cooperative'],
                'id_ts_cooperative_product_offer' => (int) $row['id_ts_cooperative_product_offer'],
                'is_eligible' => $verdict['eligible'] ? 1 : 0,
                'eligibility_reason' => pSQL((string) $verdict['reason']),
                'outcome' => pSQL($outcome['outcome']),
                'outcome_reason' => pSQL($outcome['reason']),
                'snapshot_purchase_price' => $row['purchase_price'],
                'snapshot_supply_mode' => $row['default_supply_mode'] === null
                    ? null : pSQL((string) $row['default_supply_mode']),
                'snapshot_minimum_quantity' => $row['minimum_quantity'] === null
                    ? null : (int) $row['minimum_quantity'],
                'snapshot_maximum_quantity' => $row['maximum_quantity'] === null
                    ? null : (int) $row['maximum_quantity'],
                'snapshot_preparation_days_min' => $row['preparation_days_min'] === null
                    ? null : (int) $row['preparation_days_min'],
                'snapshot_preparation_days_max' => $row['preparation_days_max'] === null
                    ? null : (int) $row['preparation_days_max'],
                'snapshot_declared_capacity' => $row['production_capacity_quantity'] === null
                    ? null : (int) $row['production_capacity_quantity'],
                'snapshot_capacity_period' => $row['production_capacity_period'] === null
                    ? null : pSQL((string) $row['production_capacity_period']),
                'snapshot_sellable_stock' => $stock,
                'snapshot_seller_region' => $sellerRegion,
                'locality_fact' => pSQL(LocalityFact::compare($customerRegion, $sellerRegion)),
                'prior_opportunity_count' => $prior['opportunities'],
                'prior_serveable_count' => $prior['serveable'],
                'enumeration_order' => $order++,
            ];
        }

        return $out;
    }

    /**
     * Can this offer serve THIS demand — the question SSP-3A does not answer.
     *
     * `capacity != stock` (ADR-091) survives as two disjoint branches: a
     * made-to-order offer is asked about capacity and never about stock, and a
     * stock-backed one the reverse. Neither number is ever added to the other.
     *
     * @param array<string, mixed> $row
     *
     * @return array{outcome: string, reason: string}
     */
    private function serveability(array $row, int $quantity, ?int $stock): array
    {
        $min = (int) ($row['minimum_quantity'] ?? 1);
        $max = $row['maximum_quantity'] === null ? null : (int) $row['maximum_quantity'];

        if ($quantity < max(1, $min)) {
            return ['outcome' => CandidateOutcome::BELOW_MINIMUM_QUANTITY, 'reason' => 'quantity_below_minimum'];
        }

        if ($max !== null && $max > 0 && $quantity > $max) {
            return ['outcome' => CandidateOutcome::ABOVE_MAXIMUM_QUANTITY, 'reason' => 'quantity_above_maximum'];
        }

        if ((string) $row['default_supply_mode'] === SupplyMode::MADE_TO_ORDER) {
            $capacity = $row['production_capacity_quantity'];

            if ($capacity === null) {
                /* Recorded, not guessed. A missing capacity is a fact about
                   the configuration, not a reason to blame the seller. */
                return ['outcome' => CandidateOutcome::FACT_UNAVAILABLE, 'reason' => 'capacity_not_declared'];
            }

            if ((int) $capacity < $quantity) {
                return ['outcome' => CandidateOutcome::INSUFFICIENT_CAPACITY, 'reason' => 'declared_capacity_below_demand'];
            }

            return ['outcome' => CandidateOutcome::SERVEABLE, 'reason' => ''];
        }

        if ($stock === null) {
            return ['outcome' => CandidateOutcome::FACT_UNAVAILABLE, 'reason' => 'stock_unreadable'];
        }

        if ($stock < $quantity) {
            return ['outcome' => CandidateOutcome::INSUFFICIENT_STOCK, 'reason' => 'sellable_stock_below_demand'];
        }

        return ['outcome' => CandidateOutcome::SERVEABLE, 'reason' => ''];
    }

    /**
     * Units the ledger holds for this offer's open batches.
     *
     * A batch carries no quantity column — the ledger does, and that is the
     * point of ADR-005: stock is the sum of movements, never a stored number
     * somebody could edit. NULL means the fact could not be read, which the
     * candidate row records as `fact_unavailable` rather than as zero.
     *
     * This is a COARSE snapshot, not `AvailabilityService`'s ten-quantity
     * answer (P7A). Running the full policy per candidate inside checkout
     * would be the N+1 §18 warns about, and the observer needs an order of
     * magnitude, not a sellable-stock ruling it has no authority to make.
     */
    /**
     * The currency the shop recorded on the order.
     *
     * Read rather than assumed: one opportunity's value is comparable to
     * another's only if both name their unit, and the shop already knows.
     */
    private function currencyFor(int $idOrder): string
    {
        $iso = $this->db->getValue(
            'SELECT c.`iso_code` FROM `' . _DB_PREFIX_ . 'orders` o
             INNER JOIN `' . _DB_PREFIX_ . 'currency` c ON c.`id_currency` = o.`id_currency`
             WHERE o.`id_order` = ' . (int) $idOrder);

        return ($iso === false || $iso === null || $iso === '') ? 'MAD' : (string) $iso;
    }

    private function sellableStockFor(int $idOffer): ?int
    {
        try {
            $value = $this->db->getValue(
                'SELECT COALESCE(SUM(m.`quantity_delta`), 0)
                   FROM `' . _DB_PREFIX_ . 'ts_stock_movement` m
                   INNER JOIN `' . _DB_PREFIX_ . 'ts_stock_batch` b
                       ON b.`id_ts_stock_batch` = m.`id_ts_stock_batch`
                  WHERE b.`id_ts_cooperative_product_offer` = ' . (int) $idOffer . '
                    AND b.`status` = \'open\'');

            return $value === false || $value === null ? null : max(0, (int) $value);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * What is actually known about where the customer is.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  P17-B.2 GAVE THIS METHOD A RESOLVER. IT DID NOT GIVE IT A GUESS. │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * Until P17-B.2 the region was hard-coded NULL, because no path existed
     * from a PrestaShop address to a TWIZA region. `CustomerLocalityResolver`
     * is that path, and it fails closed: an unmapped city, an ambiguous name
     * and a `00000` postcode all come back unresolved with a reason attached.
     *
     * CALLED ONCE PER OPPORTUNITY, never once per candidate (§22). The answer
     * is passed down to `discoverCandidates()`, which compares it against each
     * seller's own region without asking the resolver again.
     *
     * @return array{id_country: int|null, id_state: int|null, postcode: string|null,
     *               region: int|null, locality: array<string, mixed>}
     */
    private function customerGeography(int $idOrder): array
    {
        $idState = null;

        try {
            $rows = (array) $this->db->executeS(
                'SELECT a.`id_state`
                   FROM `' . _DB_PREFIX_ . 'orders` o
                   INNER JOIN `' . _DB_PREFIX_ . 'address` a ON a.`id_address` = o.`id_address_delivery`
                  WHERE o.`id_order` = ' . (int) $idOrder);

            if ($rows !== []) {
                $idState = $rows[0]['id_state'] === null ? null : (int) $rows[0]['id_state'];
            }
        } catch (\Throwable $e) {
            $idState = null;
        }

        /* §21 — the resolver may not make observation less safe. It catches
           its own failures and answers `unresolved`; this second wrapper
           exists because "the resolver cannot throw" must remain true even if
           somebody later makes it throw. */
        try {
            $resolution = $this->resolver()->resolveForOrder($idOrder);
        } catch (\Throwable $e) {
            $this->logger->error('locality_resolution_failed', [
                'id_order' => $idOrder,
                'message' => $e->getMessage(),
            ]);

            $resolution = LocalityResolution::unresolved(null, null, 'resolver_exception');
        }

        return [
            'id_country' => $resolution->idCountry(),
            'id_state' => $idState,
            'postcode' => $resolution->postcode(),
            'region' => $resolution->idRegion(),
            'locality' => $resolution->toArray(),
        ];
    }

    /** Built lazily so a caller that never observes never loads the reference. */
    private function resolver(): CustomerLocalityResolver
    {
        if ($this->resolver === null) {
            $this->resolver = new CustomerLocalityResolver($this->db);
        }

        return $this->resolver;
    }
}
