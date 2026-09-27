<?php
/**
 * TWIZA Solidarity — is this a proposal TWIZA could actually act on?
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT REUSES `OfferValidator`. IT DOES NOT RESTATE IT.                   │
 * │                                                                         │
 * │  Price, quantities, capacity and preparation already have rules, and   │
 * │  a second copy of them would drift from the first exactly as five      │
 * │  copies of the eligibility rule did before SSP-3A (ADR-212).           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT IT ADDS THAT `OfferValidator` CANNOT
 *
 * `OfferValidator::validate()` validates a whole offer, including `status`,
 * `eligibility_status`, `active` and identity — fields a cooperative may never
 * propose. Handing it a revision would demand values the cooperative is not
 * allowed to supply and would accept values it is not allowed to change.
 *
 * NULL IS NOT ZERO
 *
 * An absent maximum quantity means "no ceiling"; a maximum of zero would mean
 * "you may order nothing". An absent capacity means "not stated"; a capacity of
 * zero would mean "I can make none". A form posts an empty string for both, and
 * `(int) ''` is 0. This class is where that stops (D12).
 *
 * CAPACITY ZERO IS NOT A SUSPENSION
 *
 * A cooperative that wants to stop supplying is asking for a suspension, and
 * suspension is TWIZA's act (D5). Letting a 0 through would be a cooperative
 * suspending its own offer through a field nobody reviews as a suspension.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Offer;

use Twiza\Solidarity\Domain\Fulfillment\FulfilmentExecutionMode;
final class OfferRevisionValidator
{
    /**
     * The eight fields a cooperative may propose (D6).
     *
     * This list is the mass-assignment boundary. It is deliberately the same
     * list `OfferTermsFingerprint::fields()` hashes: a term that can be
     * proposed but not fingerprinted could go stale unnoticed, and a term that
     * is fingerprinted but cannot be proposed would refuse revisions for a
     * change nobody could have made.
     *
     * @return string[]
     */
    public static function revisableFields(): array
    {
        return OfferTermsFingerprint::fields();
    }

    /**
     * Fields a cooperative must never send, whatever the form contains.
     *
     * Detected and reported rather than silently dropped, because a request
     * carrying `status=approved` is not a typo — it is somebody trying, and
     * the audit trail should say so.
     *
     * @return string[]
     */
    public static function forbiddenFields(): array
    {
        return [
            'id_ts_cooperative',
            'id_ts_cooperative_product_offer',
            'id_ts_offer_revision',
            'id_product',
            'id_product_attribute',
            'code',
            'status',
            'revision_status',
            'eligibility_status',
            'active',
            'currency_iso',
            'notes_internal',
            'base_fingerprint',
            'created_by_customer',
            'submitted_by_customer',
            'decided_by_employee',
            'decision_reason',
            'price',
            'wholesale_price',
            'id_tax_rules_group',
            'quantity',
        ];
    }

    /**
     * Which forbidden fields a payload actually carried.
     *
     * @param array<string, mixed> $data
     *
     * @return string[]
     */
    public static function detectForbiddenFields(array $data): array
    {
        return array_values(array_intersect(array_keys($data), self::forbiddenFields()));
    }

    /**
     * The eight terms, extracted from anything.
     *
     * Everything else is dropped here, before validation and long before SQL.
     * The repository narrows again — two independent narrowings, because this
     * is the first surface a customer can post to.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public static function terms(array $data): array
    {
        $terms = [];

        foreach (self::revisableFields() as $field) {
            $terms[$field] = array_key_exists($field, $data) ? $data[$field] : null;
        }

        return $terms;
    }

    /**
     * Every reason this proposal cannot be stored.
     *
     * @param array<string, mixed> $data
     *
     * @return string[] empty when the proposal is valid
     */
    public static function validate(array $data): array
    {
        $terms = self::terms($data);
        $errors = [];

        /* Price. An offer TWIZA might approve has to be worth money — the same
           rule `activationBlockers()` applies before an offer may go live. */
        foreach (OfferValidator::validatePrice($terms['purchase_price']) as $error) {
            $errors[] = $error;
        }

        if ($errors === [] && OfferValidator::normalisePrice($terms['purchase_price']) <= 0) {
            $errors[] = 'A proposed purchase price must be greater than zero.';
        }

        foreach (OfferValidator::validateQuantities($terms) as $error) {
            $errors[] = $error;
        }

        foreach (OfferValidator::validateCapacity($terms) as $error) {
            $errors[] = $error;
        }

        foreach (OfferValidator::validatePreparation($terms) as $error) {
            $errors[] = $error;
        }

        if (!SupplyMode::isValid((string) $terms['default_supply_mode'])) {
            $errors[] = 'Unknown supply mode.';
        }

        /* P17-D6.1 — a DIFFERENT question from the one above, and the
           reason it is checked separately: supply mode says on what terms
           TWIZA holds the goods, this says who is expected to hand them
           over. NULL is accepted and means undeclared; anything outside
           the governed vocabulary is refused rather than stored (ADR-264). */
        if (!FulfilmentExecutionMode::isStorable(
            isset($terms['fulfilment_execution_mode'])
                && $terms['fulfilment_execution_mode'] !== null
                ? (string) $terms['fulfilment_execution_mode'] : null)) {
            $errors[] = 'Unknown fulfilment execution mode.';
        }

        /* Capacity zero is a suspension request wearing a revision's clothes.
           `validateCapacity()` already refuses "< 1 when it is given", and
           this says why in the cooperative's own terms (D12). */
        $capacity = $terms['production_capacity_quantity'];

        if ($capacity !== null && $capacity !== '' && (int) $capacity === 0) {
            $errors[] = 'A production capacity of zero is not a way to stop supplying. '
                . 'Leave the capacity empty if it is not stated, or ask TWIZA to suspend the offer.';
        }

        return $errors;
    }

    /**
     * Whether an offer is in a state where proposing new terms means anything.
     *
     * Only an approved offer has operational terms to revise. A draft is still
     * TWIZA's to finish, a suspended offer is not supplying, and an archived
     * one is closed — proposing a price for any of them would produce a
     * revision whose approval could not be applied to anything.
     *
     * @param array<string, mixed> $offer
     */
    /**
     * Why this revision's price may not be promoted onto this offer — or ''.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  SEPARATE FROM `validate()`, AND ON PURPOSE.                        │
     * │                                                                    │
     * │  `validate()` judges a revision on its own terms, and has three     │
     * │  callers — none of which holds the offer. The floor is a column on   │
     * │  the OFFER: the figure the producer already accepted. So the check   │
     * │  needs both sides, and is asked by the two paths that have them —    │
     * │  the cooperative's submission and the employee's review.            │
     * │                                                                    │
     * │  Widening `validate()` to reach one column would have changed three  │
     * │  call sites, to ask a question two of them cannot answer. The first  │
     * │  draft of this did exactly that and referenced an `$offer` the       │
     * │  method never receives — which `php -l` cannot see.                 │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * @param array<string, mixed> $terms
     * @param array<string, mixed> $offer
     */
    public static function refuseBelowFloor(array $terms, array $offer): string
    {
        return ProducerPriceFloor::refuse(
            $terms['purchase_price'] ?? null,
            $offer['minimum_accepted_price'] ?? null
        );
    }
    public static function offerAcceptsRevisions(array $offer): bool
    {
        return (string) ($offer['status'] ?? '') === OfferStatus::APPROVED;
    }

    /**
     * Whether a proposal actually differs from the terms in force.
     *
     * Not an error — a cooperative is allowed to submit the same numbers, and
     * refusing would mean explaining a rule nobody asked for. It is offered so
     * the interface can say "this changes nothing yet" before somebody spends
     * a review on it.
     *
     * @param array<string, mixed> $offer
     * @param array<string, mixed> $terms
     */
    public static function changesAnything(array $offer, array $terms): bool
    {
        return OfferTermsFingerprint::of(OfferTermsFingerprint::extract($offer))
            !== OfferTermsFingerprint::of(self::terms($terms));
    }

    /**
     * The fields that actually differ, for the interface to highlight.
     *
     * @param array<string, mixed> $offer
     * @param array<string, mixed> $terms
     *
     * @return string[]
     */
    public static function changedFields(array $offer, array $terms): array
    {
        $current = OfferTermsFingerprint::extract($offer);
        $proposed = self::terms($terms);
        $changed = [];

        foreach (self::revisableFields() as $field) {
            $a = OfferTermsFingerprint::of([$field => $current[$field]] + self::blank($field));
            $b = OfferTermsFingerprint::of([$field => $proposed[$field]] + self::blank($field));

            if ($a !== $b) {
                $changed[] = $field;
            }
        }

        return $changed;
    }

    /**
     * Every other field, absent — so one field's comparison is only about that
     * field and uses the same canonicalisation as the whole fingerprint.
     *
     * @return array<string, null>
     */
    private static function blank(string $except): array
    {
        $blank = [];

        foreach (self::revisableFields() as $field) {
            if ($field !== $except) {
                $blank[$field] = null;
            }
        }

        return $blank;
    }
}
