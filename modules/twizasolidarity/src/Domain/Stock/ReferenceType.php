<?php
/**
 * TWIZA Solidarity — what a movement points at, from a closed vocabulary.
 *
 * Free text is refused. A movement must not be able to claim it came from an
 * "order" or a "receipt" before those entities exist — that would produce a
 * ledger which looks reconcilable against records that were never written.
 *
 * P6 and P7 extend this list as they build the things it can name.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Stock;

final class ReferenceType
{
    /** A human posted it directly. */
    public const MANUAL = 'manual';

    /** The opening balance of a batch. */
    public const OPENING = 'opening';

    /** One side of an internal transfer. */
    public const TRANSFER = 'transfer';

    /** A compensating movement. */
    public const CORRECTION = 'correction';

    /** An opening posted by a controlled migration or CLI run. */
    public const MIGRATION = 'migration';

    /** A committed receiving session (P6). */
    public const RECEIVING = 'receiving';

    /** A fulfillment consumption operation (P10). */
    public const FULFILLMENT = 'fulfillment';

    /** A verification fixture. */
    /**
     * P13: goods coming back from a customer.
     *
     * `reference_id` is the customer return, `reference_line_id` is the
     * returned line — which names the ALLOCATION the units originally left
     * on, so a return movement can always be traced back to the sale that
     * put those units in a customer's hands (ADR-176).
     */
    public const CUSTOMER_RETURN = 'customer_return';

    public const FIXTURE = 'fixture';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::MANUAL, self::OPENING, self::TRANSFER, self::CORRECTION,
            self::MIGRATION, self::RECEIVING, self::FULFILLMENT,
            self::CUSTOMER_RETURN, self::FIXTURE,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * References an OPENING movement may carry.
     *
     * An opening puts physical stock into the ledger without a supplier
     * delivery behind it, so who did it and why must be legible. A generic
     * `manual` reference would make an administrative opening indistinguishable
     * from an ordinary adjustment (ADR-067).
     *
     * @return string[]
     */
    public static function openingReferences(): array
    {
        return [self::OPENING, self::MIGRATION, self::FIXTURE];
    }

    /**
     * The actor type each opening reference requires.
     *
     * `system` is deliberately absent from every entry: no unattended process
     * may silently create physical stock.
     *
     * @return array<string, string>
     */
    public static function openingActorFor(): array
    {
        return [
            self::OPENING => ActorType::EMPLOYEE,
            self::MIGRATION => ActorType::MIGRATION,
            self::FIXTURE => ActorType::FIXTURE,
        ];
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::MANUAL => 'Manual',
            self::OPENING => 'Opening',
            self::TRANSFER => 'Transfer',
            self::CORRECTION => 'Correction',
            self::MIGRATION => 'Migration',
            self::RECEIVING => 'Receiving',
            self::FULFILLMENT => 'Fulfillment',
            self::CUSTOMER_RETURN => 'Customer return',
            self::FIXTURE => 'Fixture',
        ];
    }
}
