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
 * WHAT THIS MAP DELIBERATELY DOES NOT DO
 *
 * It does not name a party for any state whose name does not name one. Seven
 * states in this store are cancellations; only two of them say who cancelled.
 * "Annulée - Raison Valable" — the single largest terminal bucket at 98
 * orders — is REVIEW_REQUIRED, because a "valid reason" belonging to the
 * customer and one belonging to the seller are the same four words here.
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
    public const VERSION = 'p17b1-outcome-map-1.0.0';

    /**
     * id_order_state => [name observed at authoring time, outcome, attribution,
     *                    confidence, evidence].
     *
     * The name is stored so that drift can be DETECTED rather than silently
     * tolerated: if an employee renames state 17, the entry describing it stops
     * being trustworthy and `driftedEntries()` says so.
     */
    private const ENTRIES = [
        1 => ['1 Appel 1 NA', OutcomeFact::CUSTOMER_CONTACT_ATTEMPTED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            'First unanswered call. An attempt, not an ending: 132 of its 203 events are followed by something else, and 32 lead straight to confirmation.'],

        2 => ['1 Confirmée', OutcomeFact::CUSTOMER_CONFIRMED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            'Telephone confirmation. 214 of its events go on to preparation. Its paid=1 flag is disregarded — this is a COD shop and confirmation collects no money.'],

        3 => ['2 En cours de préparation', OutcomeFact::PREPARATION_STARTED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            'Preparation. 221 of 221 events are followed by collection — the most regular step in the whole graph.'],

        4 => ['3 En cours de livraison', OutcomeFact::DISPATCHED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            'Out for delivery; 126 events reach Livré. Name, position and the shipped flag all agree.'],

        5 => ['Livré', OutcomeFact::DELIVERED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            'Delivered. Not treated as terminal: 60 of its 145 events continue to payment and closure.'],

        6 => ['Annulé', OutcomeFact::CANCELLED,
            AttributionParty::UNDETERMINED, MappingConfidence::REVIEW_REQUIRED,
            'PrestaShop\'s generic cancellation, carrying no reason at all. 2 orders. Who cancelled, and why, is not recorded anywhere.'],

        7 => ['Remboursé', OutcomeFact::REFUNDED,
            AttributionParty::UNDETERMINED, MappingConfidence::REVIEW_REQUIRED,
            'Refund. Never used in this store, and no credit slip exists, so no observed refund behaviour corroborates the name.'],

        8 => ['1 Annulé - Numéro non valide', OutcomeFact::CANCELLED,
            AttributionParty::UNDETERMINED, MappingConfidence::REVIEW_REQUIRED,
            'Cancelled on an unusable telephone number. Whether the customer gave a wrong number or an operator mistyped it is not distinguishable from the data.'],

        9 => ['2 Ramassé', OutcomeFact::GOODS_COLLECTED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            'Goods collected. 221 of its events arrive from "en cours de ramassage" and 176 continue to delivery.'],

        10 => ['En attente de virement bancaire', OutcomeFact::ORDER_PLACED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            'PrestaShop\'s stock await-bank-transfer state. Never used here. Awaiting payment is unambiguously "placed, nothing attempted".'],

        11 => ['1 A rappeler', OutcomeFact::CUSTOMER_CONTACT_ATTEMPTED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            'To be called back. 6 of its 15 events return to the first call state; none is terminal.'],

        12 => ['1 Confirmée programmée', OutcomeFact::CUSTOMER_CONFIRMED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            'Confirmed with a scheduled delivery date. A confirmation that carries a date is still a confirmation.'],

        13 => ['0-Nouvelle commande', OutcomeFact::ORDER_PLACED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            'Intake. Every one of the 602 orders begins here, without exception — the single entry point of the whole graph.'],

        14 => ['1 Appel 2 NA', OutcomeFact::CUSTOMER_CONTACT_ATTEMPTED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            'Second unanswered call. 69 of its 85 events continue; the attempt is not itself an outcome.'],

        15 => ['1 Annulée – Blacklist', OutcomeFact::CANCELLED,
            AttributionParty::PLATFORM, MappingConfidence::SAFE,
            'Cancelled because the shop refuses this customer. Blacklisting is a decision only the platform can take, so the party is not in doubt. Always terminal, 5 orders.'],

        16 => ['1 Annulée – Doublon ', OutcomeFact::CANCELLED,
            AttributionParty::UNDETERMINED, MappingConfidence::REVIEW_REQUIRED,
            'Cancelled as a duplicate. A duplicate may be a customer submitting twice or an operator capturing twice; the record does not say which. 28 orders.'],

        17 => ['1 Annulée - Raison Valable', OutcomeFact::CANCELLED,
            AttributionParty::UNDETERMINED, MappingConfidence::REVIEW_REQUIRED,
            'The largest terminal bucket in the store: 98 orders, 97 of them ending here. "Valid reason" names no party, and the reason itself is recorded nowhere.'],

        18 => ['2 En cours de ramassage', OutcomeFact::PREPARATION_STARTED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            'Collection under way — preparation, not yet collected. 221 of its 227 events proceed to "Ramassé".'],

        19 => ['3 Relance client', OutcomeFact::CUSTOMER_CONTACT_ATTEMPTED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            'Chasing the customer during the delivery leg. A contact attempt like the others, at a later stage.'],

        20 => ['3 En cours de livraison - suite relance', OutcomeFact::DISPATCHED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
            'Out for delivery after chasing. 11 of its events reach Livré, 17 end in "pas de réponse".'],

        21 => ['3 Annulée – Pas de réponse', OutcomeFact::CANCELLED,
            AttributionParty::CUSTOMER, MappingConfidence::SAFE,
            'Cancelled because the customer could not be reached. The name states the party plainly. Always terminal, 43 orders.'],

        22 => ['3 Annulée – Raison valable', OutcomeFact::CANCELLED,
            AttributionParty::UNDETERMINED, MappingConfidence::REVIEW_REQUIRED,
            'As with state 17, at the delivery stage. 44 orders. "Valid reason" is not a party.'],

        23 => ['3 Annulée – Raison non valable', OutcomeFact::CANCELLED,
            AttributionParty::UNDETERMINED, MappingConfidence::REVIEW_REQUIRED,
            'Cancelled for a reason judged invalid. Judged invalid by whom, and against whom, is not recorded. 12 orders.'],

        24 => ['Quick Order - En attente de confirmation', OutcomeFact::NOT_OBSERVABLE,
            AttributionParty::UNDETERMINED, MappingConfidence::UNKNOWN,
            'Deleted state, never used. One of four near-identical Quick Order placeholders left behind by repeated module installs.'],

        25 => ['Quick Order – Pending Confirmation', OutcomeFact::NOT_OBSERVABLE,
            AttributionParty::UNDETERMINED, MappingConfidence::UNKNOWN,
            'Deleted state, never used. Shares its exact name with states 26 and 27.'],

        26 => ['Quick Order – Pending Confirmation', OutcomeFact::NOT_OBSERVABLE,
            AttributionParty::UNDETERMINED, MappingConfidence::UNKNOWN,
            'Deleted state, never used. Indistinguishable by name from 25 and 27 — which is why this map keys on id and never on name.'],

        27 => ['Quick Order – Pending Confirmation', OutcomeFact::NOT_OBSERVABLE,
            AttributionParty::UNDETERMINED, MappingConfidence::UNKNOWN,
            'Deleted state, never used. Third of the three identically named placeholders.'],

        28 => ['0-Nouvelle_commande', OutcomeFact::NOT_OBSERVABLE,
            AttributionParty::UNDETERMINED, MappingConfidence::UNKNOWN,
            'Deleted duplicate of state 13, differing only by an underscore. Never used. Not merged with 13: an unused deleted state has no observed behaviour to inherit.'],

        29 => ['Términée', OutcomeFact::NOT_OBSERVABLE,
            AttributionParty::UNDETERMINED, MappingConfidence::UNKNOWN,
            'Deleted state sharing its exact name with the live state 31. Never used.'],

        30 => ['Payée', OutcomeFact::PAYMENT_COLLECTED,
            AttributionParty::UNDETERMINED, MappingConfidence::REVIEW_REQUIRED,
            'Name and flag contradict each other: the state is called "paid" and carries paid=0. It is also used for only 58 orders while 248 hold money, so it cannot be the store\'s record of payment.'],

        31 => ['Términée', OutcomeFact::ORDER_CLOSED,
            AttributionParty::NOT_APPLICABLE, MappingConfidence::SAFE,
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
     * @return array{name:string,outcome:string,attribution:string,confidence:string,evidence:string}|null
     */
    public static function entry(int $idOrderState): ?array
    {
        if (!isset(self::ENTRIES[$idOrderState])) {
            return null;
        }

        [$name, $outcome, $attribution, $confidence, $evidence] = self::ENTRIES[$idOrderState];

        return ['name' => $name, 'outcome' => $outcome,
            'attribution' => $attribution, 'confidence' => $confidence,
            'evidence' => $evidence];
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
