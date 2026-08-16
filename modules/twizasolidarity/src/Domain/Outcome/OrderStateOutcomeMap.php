<?php
/**
 * TWIZA Solidarity — the governed, versioned mapping from this store's real
 * order states to outcome facts.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EVERY ENTRY BELOW WAS READ OUT OF PRODUCTION, NOT REMEMBERED.         │
 * │                                                                        │
 * │  The store runs a Moroccan cash-on-delivery call-centre workflow with  │
 * │  31 order states, 23 of them actually used across 602 orders and 2549  │
 * │  history events. The mapping covers all 31 by id.                      │
 * │                                                                        │
 * │  TWO KINDS OF EVIDENCE WERE ADMITTED:                                  │
 * │    · the state's NAME, and                                             │
 * │    · its OBSERVED POSITION in the real transition graph.               │
 * │                                                                        │
 * │  ONE KIND WAS REJECTED: the PrestaShop flags. They are decorative in   │
 * │  this store and provably so — state 2 "1 Confirmée" carries paid=1 on  │
 * │  a shop where 599 of 602 orders are cash-on-delivery and only 248 hold │
 * │  any money, while state 30 "Payée" carries paid=0. A mapping that      │
 * │  trusted those flags would call a telephone confirmation a payment.    │
 * │  Where name and flag disagree, the entry is REVIEW_REQUIRED.           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * P17-B.1A — WHAT THE OWNER ACTIVATED, AND WHAT THEY DID NOT
 *
 * Seven states moved from REVIEW_REQUIRED to a settled OUTCOME. Their
 * ATTRIBUTION did not move with them, and could not: P17-B.1G established that
 * this store records a cancellation reason NOWHERE — the workflow module's
 * transition screen has no reason field at all, and its 1060 log notes reduce
 * to sixteen machine-generated strings.
 *
 * So "1 Annulée - Raison Valable" is now certainly a CANCELLED order, and the
 * party behind it is still UNDETERMINED on INSUFFICIENT evidence. Those are two
 * columns because they are two facts, and the second did not become known
 * merely because the first did.
 *
 * ONE state was approved to name nobody: 16, "Doublon". A duplicate is void
 * rather than anybody's failure, so its attribution is NOT_APPLICABLE on MEDIUM
 * evidence — asserting that no party is answerable, without asserting anything
 * about a party.
 *
 * ONE state was refused: 30, "Payée". It stays REVIEW_REQUIRED and its outcome
 * was WITHDRAWN from PAYMENT_COLLECTED to NOT_OBSERVABLE. See its entry.
 *
 * It never yields SELLER. Not once, at any confidence. Seller attribution
 * additionally requires a real operational record, which `AttributionPolicy`
 * checks and which this store does not yet hold for any order.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Outcome;

final class OrderStateOutcomeMap
{
    /**
     * Bumped whenever ANY entry changes meaning.
     *
     * Stored beside every recorded outcome. Without it, a fact recorded under
     * one reading of "Payée" would be indistinguishable from one recorded
     * under another.
     */
    public const VERSION = 'p17b1a-outcome-map-1.1.0';

    /**
     * The version P17-B.1 recorded observations under.
     *
     * Kept as a named constant rather than a memory: rows in `ts_order_outcome`
     * persist the version that produced them, and a future reader must be able
     * to tell a pre-activation reading from a post-activation one without
     * consulting a changelog.
     */
    public const VERSION_P17B1 = 'p17b1-outcome-map-1.0.0';

    /**
     * id_order_state => [name observed at authoring time, outcome, attribution,
     *                    outcome confidence, attribution evidence, why].
     *
     * SIX fields, and the fifth is the reason this phase could be shipped at
     * all. Outcome confidence and attribution evidence are separate columns
     * because the owner approved seven outcomes while approving no party for
     * six of them; a single field would have had to lie about one or the other.
     *
     * The name is stored so that drift can be DETECTED rather than silently
     * tolerated: if an employee renames state 17, the entry describing it stops
     * being trustworthy and `driftedEntries()` says so.
     */
    private const ENTRIES = [
        1 => ['1 Appel 1 NA', OutcomeFact::CUSTOMER_CONTACT_ATTEMPTED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            AttributionEvidence::HIGH,
            'First unanswered call. An attempt, not an ending: 132 of its 203 events are followed by something else, and 32 lead straight to confirmation.'],

        2 => ['1 Confirmée', OutcomeFact::CUSTOMER_CONFIRMED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            AttributionEvidence::HIGH,
            'Telephone confirmation. 214 of its events go on to preparation. Its paid=1 flag is disregarded — this is a COD shop and confirmation collects no money.'],

        3 => ['2 En cours de préparation', OutcomeFact::PREPARATION_STARTED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            AttributionEvidence::HIGH,
            'Preparation. 221 of 221 events are followed by collection — the most regular step in the whole graph.'],

        4 => ['3 En cours de livraison', OutcomeFact::DISPATCHED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            AttributionEvidence::HIGH,
            'Out for delivery; 126 events reach Livré. Name, position and the shipped flag all agree.'],

        5 => ['Livré', OutcomeFact::DELIVERED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            AttributionEvidence::HIGH,
            'Delivered. Not treated as terminal: 60 of its 145 events continue to payment and closure.'],

        6 => ['Annulé', OutcomeFact::CANCELLED,
            AttributionParty::UNDETERMINED, MappingConfidence::SAFE,
            AttributionEvidence::INSUFFICIENT,
            'PrestaShop\'s generic cancellation (PS_OS_CANCELED, template order_canceled), carrying no reason at all. Operators reach for it and are refused: 22 denied attempts from intake. 2 orders got through. Approved P17-B.1A: the outcome is certain, the party is recorded nowhere.'],

        7 => ['Remboursé', OutcomeFact::REFUNDED,
            AttributionParty::UNDETERMINED, MappingConfidence::SAFE,
            AttributionEvidence::INSUFFICIENT,
            'PrestaShop\'s refund state (PS_OS_REFUND, template refund). Never used here and no credit slip exists. Approved P17-B.1A on the strength of the constant and the template, not of observed behaviour, which is why its attribution evidence is INSUFFICIENT.'],

        8 => ['1 Annulé - Numéro non valide', OutcomeFact::CANCELLED,
            AttributionParty::UNDETERMINED, MappingConfidence::SAFE,
            AttributionEvidence::INSUFFICIENT,
            'Cancelled on an unusable telephone number — in FRENCH. The Arabic label reads "خطأ في الدفع" (payment error) and the state is PS_OS_ERROR. No module sets it automatically; all 11 uses were manual. The outcome is CANCELLED either way, which is why the label defect does not block activation. Diagnosed separately.'],

        9 => ['2 Ramassé', OutcomeFact::GOODS_COLLECTED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            AttributionEvidence::HIGH,
            'Goods collected. 221 of its events arrive from "en cours de ramassage" and 176 continue to delivery.'],

        10 => ['En attente de virement bancaire', OutcomeFact::ORDER_PLACED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            AttributionEvidence::HIGH,
            'PrestaShop\'s stock await-bank-transfer state. Never used here. Awaiting payment is unambiguously "placed, nothing attempted".'],

        11 => ['1 A rappeler', OutcomeFact::CUSTOMER_CONTACT_ATTEMPTED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            AttributionEvidence::HIGH,
            'To be called back. 6 of its 15 events return to the first call state; none is terminal.'],

        12 => ['1 Confirmée programmée', OutcomeFact::CUSTOMER_CONFIRMED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            AttributionEvidence::HIGH,
            'Confirmed with a scheduled delivery date. A confirmation that carries a date is still a confirmation.'],

        13 => ['Nouvelle commande', OutcomeFact::ORDER_PLACED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            AttributionEvidence::HIGH,
            'Intake. Every one of the 602 orders begins here, without exception — the single entry point of the whole graph. Renamed 2026-08-16 from "0-Nouvelle commande": the customer read the sorting prefix in their order list and in the RGPD export. Only the French label changed; the state, its id and its behaviour did not, which is why the entry is re-baselined here rather than left to report drift.'],

        14 => ['1 Appel 2 NA', OutcomeFact::CUSTOMER_CONTACT_ATTEMPTED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            AttributionEvidence::HIGH,
            'Second unanswered call. 69 of its 85 events continue; the attempt is not itself an outcome.'],

        15 => ['1 Annulée – Blacklist', OutcomeFact::CANCELLED,
            AttributionParty::PLATFORM, MappingConfidence::SAFE,
            AttributionEvidence::HIGH,
            'Cancelled because the shop refuses this customer. Blacklisting is a decision only the platform can take, so the party is not in doubt. Always terminal, 5 orders.'],

        16 => ['1 Annulée – Doublon ', OutcomeFact::CANCELLED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            AttributionEvidence::MEDIUM,
            'Cancelled as a duplicate: 23 of 28 within hours of intake, before any contact. Approved P17-B.1A as NOT_APPLICABLE — a duplicate is a void order, not a failure by anyone. MEDIUM evidence: strong enough to say nobody is answerable, never strong enough to charge the customer with having ordered twice.'],

        17 => ['1 Annulée - Raison Valable', OutcomeFact::CANCELLED,
            AttributionParty::UNDETERMINED, MappingConfidence::SAFE,
            AttributionEvidence::INSUFFICIENT,
            'The largest terminal bucket: 98 orders, 97 ending here. 0 of the 98 ever reached preparation, so no seller could have been involved even in principle. 92 of 98 were cancelled with no recorded customer conversation — which argues against the plain reading as much as for it. Outcome approved P17-B.1A; party INSUFFICIENT.'],

        18 => ['2 En cours de ramassage', OutcomeFact::PREPARATION_STARTED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            AttributionEvidence::HIGH,
            'Collection under way — preparation, not yet collected. 221 of its 227 events proceed to "Ramassé".'],

        19 => ['3 Relance client', OutcomeFact::CUSTOMER_CONTACT_ATTEMPTED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            AttributionEvidence::HIGH,
            'Chasing the customer during the delivery leg. A contact attempt like the others, at a later stage.'],

        20 => ['3 En cours de livraison - suite relance', OutcomeFact::DISPATCHED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            AttributionEvidence::HIGH,
            'Out for delivery after chasing. 11 of its events reach Livré, 17 end in "pas de réponse".'],

        21 => ['3 Annulée – Pas de réponse', OutcomeFact::CANCELLED,
            AttributionParty::CUSTOMER, MappingConfidence::SAFE,
            AttributionEvidence::HIGH,
            'Cancelled because the customer could not be reached. The name states the party plainly. Always terminal, 43 orders.'],

        22 => ['3 Annulée – Raison valable', OutcomeFact::CANCELLED,
            AttributionParty::UNDETERMINED, MappingConfidence::SAFE,
            AttributionEvidence::INSUFFICIENT,
            'The same concept as state 17, one phase later: 44 orders, 43 terminal, 7 of them after goods had moved. Approved P17-B.1A for outcome only. "Raison valable" names no party, and the reason is stored nowhere.'],

        23 => ['3 Annulée – Raison non valable', OutcomeFact::CANCELLED,
            AttributionParty::UNDETERMINED, MappingConfidence::SAFE,
            AttributionEvidence::INSUFFICIENT,
            'Cancelled for a reason judged invalid — by whom and against whom is unrecorded. 12 orders, and operators replaced 3 of them with a different cancellation afterwards, so the state is used provisionally. Outcome approved P17-B.1A; party INSUFFICIENT.'],

        24 => ['Quick Order - En attente de confirmation', OutcomeFact::NOT_OBSERVABLE,
            AttributionParty::UNDETERMINED, MappingConfidence::UNKNOWN,
            AttributionEvidence::INSUFFICIENT,
            'Deleted state, never used. One of four near-identical Quick Order placeholders left behind by repeated module installs.'],

        25 => ['Quick Order – Pending Confirmation', OutcomeFact::NOT_OBSERVABLE,
            AttributionParty::UNDETERMINED, MappingConfidence::UNKNOWN,
            AttributionEvidence::INSUFFICIENT,
            'Deleted state, never used. Shares its exact name with states 26 and 27.'],

        26 => ['Quick Order – Pending Confirmation', OutcomeFact::NOT_OBSERVABLE,
            AttributionParty::UNDETERMINED, MappingConfidence::UNKNOWN,
            AttributionEvidence::INSUFFICIENT,
            'Deleted state, never used. Indistinguishable by name from 25 and 27 — which is why this map keys on id and never on name.'],

        27 => ['Quick Order – Pending Confirmation', OutcomeFact::NOT_OBSERVABLE,
            AttributionParty::UNDETERMINED, MappingConfidence::UNKNOWN,
            AttributionEvidence::INSUFFICIENT,
            'Deleted state, never used. Third of the three identically named placeholders.'],

        28 => ['0-Nouvelle_commande', OutcomeFact::NOT_OBSERVABLE,
            AttributionParty::UNDETERMINED, MappingConfidence::UNKNOWN,
            AttributionEvidence::INSUFFICIENT,
            'Deleted duplicate of state 13, differing only by an underscore. Never used. Not merged with 13: an unused deleted state has no observed behaviour to inherit.'],

        29 => ['Términée', OutcomeFact::NOT_OBSERVABLE,
            AttributionParty::UNDETERMINED, MappingConfidence::UNKNOWN,
            AttributionEvidence::INSUFFICIENT,
            'Deleted state sharing its exact name with the live state 31. Never used.'],

        30 => ['Payée', OutcomeFact::NOT_OBSERVABLE,
            AttributionParty::UNDETERMINED, MappingConfidence::REVIEW_REQUIRED,
            AttributionEvidence::INSUFFICIENT,
            'REFUSED at P17-B.1A, and its outcome WITHDRAWN. Named "paid" while flagged paid=0. All 58 uses fell in nine hours of 2026-05-21 by one employee, 43 minutes after that role gained Cloture permission, and it was never used again while deliveries continued for two more months. All 58 already held money beforehand, and 190 money-carrying orders never reached it. It is a discontinued one-off administrative sweep, not a payment fact, so it maps to NOT_OBSERVABLE rather than to a payment it cannot evidence.'],

        31 => ['Términée', OutcomeFact::ORDER_CLOSED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            AttributionEvidence::HIGH,
            'Closure. 59 events, 59 of them terminal, always arriving from "Payée" — the only state in the store that is never followed by anything.'],
    ];

    /** @return int[] */
    public static function mappedStates(): array
    {
        return array_keys(self::ENTRIES);
    }

    public static function covers(int $idOrderState): bool
    {
        return isset(self::ENTRIES[$idOrderState]);
    }

    /**
     * The full entry, or null when the state is not governed at all.
     *
     * Callers must handle null as NOT_OBSERVABLE rather than as an error: a
     * state created after this map was authored is exactly the situation the
     * map is supposed to survive.
     *
     * @return array{name:string,outcome:string,attribution:string,confidence:string,attribution_evidence:string,evidence:string}|null
     */
    public static function entry(int $idOrderState): ?array
    {
        if (!isset(self::ENTRIES[$idOrderState])) {
            return null;
        }

        [$name, $outcome, $attribution, $confidence, $attributionEvidence, $evidence]
            = self::ENTRIES[$idOrderState];

        return ['name' => $name, 'outcome' => $outcome,
            'attribution' => $attribution, 'confidence' => $confidence,
            'attribution_evidence' => $attributionEvidence,
            'evidence' => $evidence];
    }

    /**
     * How strong the evidence behind this state's attribution is.
     *
     * An unmapped state yields INSUFFICIENT — the only honest answer about a
     * state nobody has governed, and deliberately not the same default as the
     * outcome side, which yields NOT_OBSERVABLE.
     */
    public static function attributionEvidenceFor(int $idOrderState): string
    {
        $entry = self::entry($idOrderState);

        return $entry === null
            ? AttributionEvidence::INSUFFICIENT
            : $entry['attribution_evidence'];
    }

    public static function outcomeFor(int $idOrderState): string
    {
        $entry = self::entry($idOrderState);

        return $entry === null ? OutcomeFact::NOT_OBSERVABLE : $entry['outcome'];
    }

    public static function confidenceFor(int $idOrderState): string
    {
        $entry = self::entry($idOrderState);

        return $entry === null ? MappingConfidence::UNKNOWN : $entry['confidence'];
    }

    /**
     * The attribution this map PROPOSES — never the attribution that is stored.
     *
     * `AttributionPolicy::settle()` has the final word, and it is the only
     * thing allowed to have it.
     */
    public static function proposedAttributionFor(int $idOrderState): string
    {
        $entry = self::entry($idOrderState);

        return $entry === null ? AttributionParty::UNDETERMINED : $entry['attribution'];
    }

    /**
     * States whose name in the database no longer matches the name this map
     * was written against.
     *
     * A renamed state is not an error to be thrown; it is a governance fact to
     * be reported, because the entry's evidence was gathered about the old
     * name and may no longer describe the new one.
     *
     * @param array<int,string> $liveNames id_order_state => current name
     * @return array<int,array{expected:string,actual:string}>
     */
    public static function driftedEntries(array $liveNames): array
    {
        $drifted = [];

        foreach (self::ENTRIES as $id => $entry) {
            if (!array_key_exists($id, $liveNames)) {
                continue;
            }

            if ($liveNames[$id] !== $entry[0]) {
                $drifted[$id] = ['expected' => $entry[0], 'actual' => $liveNames[$id]];
            }
        }

        return $drifted;
    }

    /**
     * Live states this map does not govern.
     *
     * @param int[] $liveStateIds
     * @return int[]
     */
    public static function ungovernedStates(array $liveStateIds): array
    {
        return array_values(array_diff($liveStateIds, self::mappedStates()));
    }

    /** @return int[] states whose meaning the owner has still to settle */
    public static function statesAwaitingOwner(): array
    {
        $awaiting = [];

        foreach (self::ENTRIES as $id => $entry) {
            if (MappingConfidence::awaitsOwner($entry[3])) {
                $awaiting[] = $id;
            }
        }

        return $awaiting;
    }
}
