<?php
/**
 * TWIZA-DEMO-2026 · step 3 — six offers, and the two that compete.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE POINT OF THIS STEP IS PRODUCT 1347.                              │
 * │                                                                        │
 * │  Both demo cooperatives offer « Huile d'argan », on deliberately       │
 * │  different terms: C01 asks more and delivers sooner, C02 asks less     │
 * │  and takes longer. That is the ONLY shape in which the fairness        │
 * │  policy has anything to say — P17-E1 measured that on a uniform world  │
 * │  V1 is metric-for-metric identical to round robin, so a demo with one  │
 * │  supplier per product would show an allocator that cannot be seen.     │
 * │                                                                        │
 * │  NOTHING HERE SWITCHES IT ON. `operational` stays 0 and the pilot      │
 * │  scope stays empty; this step creates the QUESTION, not the answer.    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The other four exist so each screen has more than one kind of row to
 * draw: three supply modes, three statuses, a made-to-order with a long
 * lead time, and one suspended offer that must not be selectable anywhere.
 *
 * PRODUCT 1347 ALREADY CARRIES A REAL OFFER (CM-0031, draft, price 0 — one
 * of the 873 that were never negotiated). It is not touched, not adopted
 * and not activated. `idByTriple()` keys on (cooperative, product,
 * combination), so the demo's rows and that one cannot collide.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Demo\Step;

use Twiza\Solidarity\Demo\DemoSeedGuard;
use Twiza\Solidarity\Demo\DemoStep;
use Twiza\Solidarity\Domain\Fulfillment\FulfilmentExecutionMode;
use Twiza\Solidarity\Domain\Offer\OfferEligibility;
use Twiza\Solidarity\Domain\Offer\OfferStatus;
use Twiza\Solidarity\Domain\Offer\SupplyMode;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeRepository;
use Twiza\Solidarity\Infrastructure\Persistence\OfferRepository;

final class OffersStep implements DemoStep
{
    private const EMPLOYEE = 1;

    /** No combination, as the offer table spells it. */
    private const NO_COMBINATION = 0;

    /** @var OfferRepository */
    private $offers;

    /** @var CooperativeRepository */
    private $cooperatives;

    public function __construct(
        ?OfferRepository $offers = null,
        ?CooperativeRepository $cooperatives = null
    ) {
        $this->offers = $offers ?? new OfferRepository();
        $this->cooperatives = $cooperatives ?? new CooperativeRepository();
    }

    public function key(): string
    {
        return 'offers';
    }

    public function title(): string
    {
        return 'Six offers, two of them competing for the same product';
    }

    /**
     * Prices are strings, and stay strings.
     *
     * P12's rule is that money is a decimal string at scale 6 and never a
     * float. A literal `18.00` here would be a float the moment PHP read
     * this file, and `OfferValidator::formatPrice()` would be formatting
     * something that had already lost.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            /* ── the two that compete ── */
            [
                'code' => 'DEMO-O-01',
                'cooperative' => 'DEMO-C01',
                'id_product' => 1347,
                'label' => "Huile d'argan — sooner, dearer",
                'purchase_price' => '18.000000',
                'preparation_days_min' => 2,
                'preparation_days_max' => 4,
                'minimum_quantity' => 1,
                'maximum_quantity' => 60,
                'production_capacity_quantity' => 120,
                'production_capacity_period' => 'month',
                'default_supply_mode' => SupplyMode::CONSIGNMENT,
                'status' => OfferStatus::APPROVED,
                'eligibility_status' => OfferEligibility::ELIGIBLE,
                'fulfilment_execution_mode' => FulfilmentExecutionMode::TWIZA_STOCK,
                'active' => 1,
            ],
            [
                'code' => 'DEMO-O-02',
                'cooperative' => 'DEMO-C02',
                'id_product' => 1347,
                'label' => "Huile d'argan — cheaper, slower",
                'purchase_price' => '16.500000',
                'preparation_days_min' => 5,
                'preparation_days_max' => 9,
                'minimum_quantity' => 6,
                'maximum_quantity' => 300,
                'production_capacity_quantity' => 400,
                'production_capacity_period' => 'month',
                'default_supply_mode' => SupplyMode::CONSIGNMENT,
                'status' => OfferStatus::APPROVED,
                'eligibility_status' => OfferEligibility::ELIGIBLE,
                'fulfilment_execution_mode' => FulfilmentExecutionMode::TWIZA_STOCK,
                'active' => 1,
            ],

            /* ── each cooperative's own speciality, in its own region ── */
            [
                'code' => 'DEMO-O-03',
                'cooperative' => 'DEMO-C01',
                'id_product' => 1251,
                'label' => 'Tapis Azilal — made to order',
                'purchase_price' => '2100.000000',
                'preparation_days_min' => 10,
                'preparation_days_max' => 21,
                'minimum_quantity' => 1,
                'maximum_quantity' => 2,
                'production_capacity_quantity' => 3,
                'production_capacity_period' => 'month',
                'default_supply_mode' => SupplyMode::MADE_TO_ORDER,
                'status' => OfferStatus::APPROVED,
                'eligibility_status' => OfferEligibility::ELIGIBLE,
                'fulfilment_execution_mode' => FulfilmentExecutionMode::TWIZA_STOCK,
                'active' => 1,
            ],
            [
                'code' => 'DEMO-O-04',
                'cooperative' => 'DEMO-C02',
                'id_product' => 1257,
                'label' => 'Tapis de Taznakht — on consignment',
                'purchase_price' => '1500.000000',
                'preparation_days_min' => 7,
                'preparation_days_max' => 14,
                'minimum_quantity' => 1,
                'maximum_quantity' => 4,
                'production_capacity_quantity' => null,
                'production_capacity_period' => null,
                'default_supply_mode' => SupplyMode::CONSIGNMENT,
                'status' => OfferStatus::APPROVED,
                'eligibility_status' => OfferEligibility::ELIGIBLE,
                'fulfilment_execution_mode' => FulfilmentExecutionMode::TWIZA_STOCK,
                'active' => 1,
            ],

            /* ── a status the offers screen cannot show today ── */
            [
                'code' => 'DEMO-O-05',
                'cooperative' => 'DEMO-C01',
                'id_product' => 1319,
                'label' => 'Miel — awaiting review',
                'purchase_price' => '110.000000',
                'preparation_days_min' => 1,
                'preparation_days_max' => 3,
                'minimum_quantity' => 1,
                'maximum_quantity' => 24,
                'production_capacity_quantity' => 40,
                'production_capacity_period' => 'month',
                'default_supply_mode' => SupplyMode::PURCHASED,
                'status' => OfferStatus::PENDING_REVIEW,
                'eligibility_status' => OfferEligibility::UNCHECKED,
                /* Undeclared on purpose: the allocator refuses an offer that
                   has not declared one, and a demo should show that refusal
                   rather than pretend every row is complete. */
                'fulfilment_execution_mode' => null,
                /* NOT LIVE, AND THE INTEGRITY LAYER TAUGHT ME THAT.
                   This shipped as active = 1 and raised two ERRORS at once:
                   `offer_active_not_approved` and
                   `offer_active_not_eligible`. « Active » is not a flag
                   meaning « a row I care about » — it means this offer may
                   be used to serve a customer, and one waiting for review
                   may not. The data was wrong, not the rules. */
                'active' => 0,
            ],

            /* ── and one that must not be selectable anywhere ── */
            [
                'code' => 'DEMO-O-06',
                'cooperative' => 'DEMO-C02',
                'id_product' => 1287,
                'label' => 'Huile de Nigelle — suspended',
                'purchase_price' => '21.000000',
                'preparation_days_min' => 3,
                'preparation_days_max' => 6,
                'minimum_quantity' => 1,
                'maximum_quantity' => 50,
                'production_capacity_quantity' => null,
                'production_capacity_period' => null,
                'default_supply_mode' => SupplyMode::CONSIGNMENT,
                'status' => OfferStatus::SUSPENDED,
                'eligibility_status' => OfferEligibility::BLOCKED,
                'fulfilment_execution_mode' => FulfilmentExecutionMode::TWIZA_STOCK,
                'active' => 0,
            ],
        ];
    }

    public function existing(): array
    {
        $found = [];
        $stale = [];
        $blocked = [];

        foreach (self::definitions() as $definition) {
            $idCooperative = $this->cooperativeIdFor((string) $definition['cooperative']);

            if ($idCooperative < 1) {
                $blocked[] = $definition['code'] . ' has no cooperative yet';

                continue;
            }

            $id = $this->offers->idByTriple(
                $idCooperative, (int) $definition['id_product'], self::NO_COMBINATION);

            if ($id < 1) {
                continue;
            }

            $found[$definition['code']] = $id;
            $differences = $this->differencesFrom($id, $definition);

            if ($differences !== []) {
                $stale[$definition['code']] = implode(', ', $differences);
            }
        }

        return [
            'offers' => $found,
            'count' => count($found),
            'stale' => $stale,
            'blocked' => $blocked,
        ];
    }

    /**
     * @param array<string, mixed> $definition
     *
     * @return array<int, string>
     */
    private function differencesFrom(int $id, array $definition): array
    {
        $row = $this->offers->find($id);

        if ($row === null) {
            return ['row vanished'];
        }

        $differences = [];

        foreach (['code', 'status', 'eligibility_status', 'default_supply_mode',
                  'minimum_quantity', 'maximum_quantity',
                  'preparation_days_min', 'preparation_days_max'] as $field) {
            if ((string) $definition[$field] !== (string) ($row[$field] ?? '')) {
                $differences[] = $field;
            }
        }

        /* Compared as a STRING, because that is what it is. `!=` on two
           decimal strings would drag both through float. */
        if ((string) $definition['purchase_price'] !== (string) ($row['purchase_price'] ?? '')) {
            $differences[] = 'purchase_price';
        }

        if ((string) ($definition['fulfilment_execution_mode'] ?? '')
            !== (string) ($row['fulfilment_execution_mode'] ?? '')
        ) {
            $differences[] = 'fulfilment_execution_mode';
        }

        if ((int) ($row['active'] ?? 0) !== (int) $definition['active']) {
            $differences[] = 'active';
        }

        return $differences;
    }

    public function plan(): array
    {
        $state = $this->existing();
        $plan = [];

        foreach (self::definitions() as $definition) {
            $code = (string) $definition['code'];

            if (in_array($code . ' has no cooperative yet', $state['blocked'], true)) {
                continue;
            }

            if (!isset($state['offers'][$code])) {
                $plan[] = $code . ' — create, ' . $definition['label'];

                continue;
            }

            if (isset($state['stale'][$code])) {
                $plan[] = $code . ' — bring up to date: ' . $state['stale'][$code];
            }
        }

        return $plan;
    }

    public function apply(): array
    {
        $state = $this->existing();
        $written = [];
        $refused = [];

        foreach (self::definitions() as $definition) {
            $code = (string) $definition['code'];
            $idCooperative = $this->cooperativeIdFor((string) $definition['cooperative']);

            if ($idCooperative < 1) {
                $refused[] = $code . ' — no cooperative; run the cooperatives step first';

                continue;
            }

            $id = (int) ($state['offers'][$code] ?? 0);

            if ($id > 0 && !isset($state['stale'][$code])) {
                continue;
            }

            $saved = $this->offers->save($id, [
                'code' => $code,
                'id_ts_cooperative' => $idCooperative,
                'id_product' => (int) $definition['id_product'],
                'id_product_attribute' => self::NO_COMBINATION,
                'purchase_price' => $definition['purchase_price'],
                'currency_iso' => 'MAD',
                'minimum_quantity' => $definition['minimum_quantity'],
                'maximum_quantity' => $definition['maximum_quantity'],
                'preparation_days_min' => $definition['preparation_days_min'],
                'preparation_days_max' => $definition['preparation_days_max'],
                'production_capacity_quantity' => $definition['production_capacity_quantity'],
                'production_capacity_period' => $definition['production_capacity_period'],
                'default_supply_mode' => $definition['default_supply_mode'],
                'status' => $definition['status'],
                'eligibility_status' => $definition['eligibility_status'],
                'fulfilment_execution_mode' => $definition['fulfilment_execution_mode'],
                'active' => $definition['active'],
                'notes_internal' => DemoSeedGuard::TOKEN . ' — ' . $definition['label'],
            ], self::EMPLOYEE, DemoSeedGuard::TOKEN);

            if ($saved <= 0) {
                $refused[] = $code . ' — could not be written'
                    . ' (a live offer for that cooperative and product may already exist)';

                continue;
            }

            $written[] = $id > 0
                ? $code . ' updated, id ' . $saved
                : $code . ' created, id ' . $saved;
        }

        return ['written' => $written, 'refused' => $refused];
    }

    private function cooperativeIdFor(string $code): int
    {
        foreach (CooperativesStep::definitions() as $definition) {
            if ($definition['code'] !== $code) {
                continue;
            }

            return $this->cooperatives->idByExternalLink(
                DemoSeedGuard::TOKEN, $definition['external_id']);
        }

        return 0;
    }
}
