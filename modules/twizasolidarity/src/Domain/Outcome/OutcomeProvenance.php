<?php
/**
 * TWIZA Solidarity — where an outcome fact came from.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A FACT WITHOUT PROVENANCE IS AN OPINION WITH A TIMESTAMP.             │
 * │                                                                        │
 * │  Every recorded outcome names its origin, so that a later question —   │
 * │  "is this observed, or inferred, or decided by a person?" — has an     │
 * │  answer in the data instead of in someone's memory.                    │
 * │                                                                        │
 * │  Provenance is recorded ALONGSIDE the mapping version, never instead   │
 * │  of it: knowing a fact came from the mapping is useless if the mapping │
 * │  has since changed meaning.                                            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Outcome;

final class OutcomeProvenance
{
    /**
     * Derived from a PrestaShop order state through the governed mapping.
     *
     * INFERRED, not observed. The store's states were designed for a call
     * centre, not for attribution, and the mapping says so state by state.
     */
    public const ORDER_STATE_MAPPING = 'order_state_mapping';

    /**
     * Read from TWIZA's own operational records — fulfilment, shipment,
     * return, settlement.
     *
     * The strongest provenance, and at the time of writing the rarest: this
     * store holds zero such records, so no outcome can yet claim it.
     */
    public const TWIZA_OPERATIONAL_RECORD = 'twiza_operational_record';

    /** A person decided, and is named in the recording actor columns. */
    public const MANUAL_DECISION = 'manual_decision';

    /** Carried in from outside TWIZA, with its own source named separately. */
    public const IMPORTED = 'imported';

    /** @return string[] */
    public static function all(): array
    {
        return [self::ORDER_STATE_MAPPING, self::TWIZA_OPERATIONAL_RECORD,
            self::MANUAL_DECISION, self::IMPORTED];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * True when the fact was READ from an operational record rather than
     * inferred from a status or asserted by a person.
     */
    public static function isDirectlyObserved(?string $value): bool
    {
        return $value === self::TWIZA_OPERATIONAL_RECORD;
    }

    /**
     * True when the provenance is only meaningful together with the version
     * of the mapping that produced it.
     */
    public static function requiresMappingVersion(?string $value): bool
    {
        return $value === self::ORDER_STATE_MAPPING;
    }
}
