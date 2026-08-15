<?php
/**
 * TWIZA Solidarity — where a seller fact is allowed to come from.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO FACT MAY EXIST WITHOUT AN EVIDENCE PATH.                           │
 * │                                                                        │
 * │  Every entry in the catalogue names exactly one source from this list. │
 * │  A fact that cannot name one is not a fact this phase may produce —    │
 * │  it is a fact a later phase must first build the evidence for.         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * TWO OF THESE ARE DELIBERATELY NAMED AND DELIBERATELY UNUSABLE
 *
 * `SELLER_ACCEPTANCE` and `SELLER_RATING` appear because the questions they
 * answer are real and will be asked. They are listed as sources with no
 * producer, so that a fact depending on them is refused by construction and
 * the refusal has somewhere to point.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Facts;

final class FactEvidenceSource
{
    /** `ts_order_line_assignment` — who was given the work, and when. */
    public const ASSIGNMENT_LOG = 'assignment_log';

    /**
     * `order_detail` — the authoritative stored customer-facing money.
     *
     * Historical values as PrestaShop wrote them at the time of sale. Never
     * the product catalogue's price today.
     */
    public const ORDER_DETAIL = 'order_detail';

    /** `ts_order_outcome` — what happened to the order, at ORDER grain. */
    public const OUTCOME_LOG = 'outcome_log';

    /** `ts_order_outcome_decision` — an operator's structured evidence. */
    public const DECISION_LOG = 'decision_log';

    /** `ts_order_fulfillment` + items — that a fulfilment happened. */
    public const FULFILMENT_LOG = 'fulfilment_log';

    /** `ts_settlement_line` — the cooperative SUPPLY amount. Not customer money. */
    public const SETTLEMENT_LOG = 'settlement_log';

    /** `ts_allocation_opportunity` / `ts_allocation_candidate` — P17-B observation. */
    public const OPPORTUNITY_LOG = 'opportunity_log';

    /** `ts_cooperative` geography columns. */
    public const COOPERATIVE_RECORD = 'cooperative_record';

    /**
     * A seller acceptance workflow. NO PRODUCER EXISTS.
     *
     * `AssignmentStatus` declares `accepted` and `declined`, and nothing in
     * the module ever writes either: the cooperative portal does not expose
     * the act. Measured, not assumed — see `SellerFactCatalogue`.
     */
    public const SELLER_ACCEPTANCE = 'seller_acceptance';

    /**
     * A governed seller/cooperative rating. NO PRODUCER EXISTS.
     *
     * The store's review tables rate PRODUCTS, and a product rating is not a
     * seller rating: the same product may be supplied by several
     * cooperatives, and none of the review rows carries a cooperative.
     */
    public const SELLER_RATING = 'seller_rating';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::ASSIGNMENT_LOG, self::ORDER_DETAIL, self::OUTCOME_LOG,
            self::DECISION_LOG, self::FULFILMENT_LOG, self::SETTLEMENT_LOG,
            self::OPPORTUNITY_LOG, self::COOPERATIVE_RECORD,
            self::SELLER_ACCEPTANCE, self::SELLER_RATING,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * Sources that no code in this module writes to.
     *
     * A fact resting on one of these is unmeasurable for a structural reason
     * and must report NO_EVIDENCE_PATH — never NO_OBSERVATIONS, which would
     * promise that using the store will eventually produce a number.
     *
     * @return string[]
     */
    public static function withoutProducer(): array
    {
        return [self::SELLER_ACCEPTANCE, self::SELLER_RATING];
    }

    public static function hasProducer(?string $source): bool
    {
        return self::isValid($source) && !in_array($source, self::withoutProducer(), true);
    }
}
