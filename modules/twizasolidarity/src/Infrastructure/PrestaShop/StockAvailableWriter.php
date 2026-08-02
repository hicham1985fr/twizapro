<?php
/**
 * TWIZA Solidarity — the ONE place that changes a PrestaShop stock figure.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT DOES NOT WRITE THE TABLE. IT ASKS PRESTASHOP TO.                    │
 * │                                                                         │
 * │  There is no INSERT, UPDATE or DELETE against `stock_available` in this │
 * │  file or anywhere else in the module. The change is made by             │
 * │  `StockAvailable::setQuantity()` — PrestaShop's own API — so the row is │
 * │  written the way PrestaShop writes it: its cache invalidated, its       │
 * │  `actionUpdateQuantity` hook fired, its stock movement recorded, its    │
 * │  shop-group sharing respected (ADR-191).                                │
 * │                                                                         │
 * │  A raw UPDATE would have been three lines shorter and would have left   │
 * │  every module listening for that hook — including the ones that email   │
 * │  customers about restocks — believing nothing had happened.             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Every call READS BACK. `setQuantity()` returns nothing an application can
 * trust: it returns early and silently when the product is driven by Advanced
 * Stock Management, and `false` only for a malformed id. "No error" and "the
 * quantity is now what I asked for" are different claims, and this class only
 * ever reports the second one.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\PrestaShop;

final class StockAvailableWriter
{
    /**
     * The one class that reads `stock_available`.
     *
     * Not a second reader alongside `StockParityRepository::shopQuantities()` —
     * the SAME class, asked for one row instead of all of them. Two
     * implementations of "what does PrestaShop say for this row" would be free
     * to disagree, and the plan and the write would then be reading different
     * numbers. That is the defect ADR-189 was written about.
     *
     * @var \Twiza\Solidarity\Infrastructure\Persistence\StockParityRepository
     */
    private $rows;

    public function __construct(?\Twiza\Solidarity\Infrastructure\Persistence\StockParityRepository $rows = null)
    {
        $this->rows = $rows ?: new \Twiza\Solidarity\Infrastructure\Persistence\StockParityRepository();
    }

    /** Outcome codes, returned rather than thrown — a refusal is not an error. */
    public const OK = 'written';
    public const REFUSED_ASM = 'advanced_stock_management';
    public const REFUSED_INVALID = 'invalid_product';
    public const REFUSED_NEGATIVE = 'negative_quantity';
    public const REFUSED_NO_ROW = 'no_stock_available_row';
    public const FAILED_NOT_APPLIED = 'quantity_did_not_change';
    public const FAILED_EXCEPTION = 'write_threw';

    /**
     * What the shop currently says, or null when it has no row at all.
     *
     * Null and zero are different answers and are kept different. A product
     * PrestaShop has never made a row for is not a product with none in stock,
     * and publishing to it would create a row TWIZA had no business creating.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  IT READS THE DATABASE. IT DOES NOT CONSTRUCT A `StockAvailable`.  │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * `new StockAvailable($id)` goes through PrestaShop's `EntityMapper`,
     * which keeps loaded entities in a static array for the life of the
     * request (`ObjectModel::$cache_objects`). A `ROLLBACK` does not evict it,
     * and neither does `Cache::flush()` — it is a plain PHP array, not the
     * cache layer. So after a failed apply this method reported the quantity
     * the transaction had tried to write, while the database held the old one.
     *
     * Reproduced on this installation: raw SQL said 99,
     * `getQuantityAvailableByProduct()` said 99, `new StockAvailable(1184)`
     * said 106 (ADR-196).
     *
     * This is the value recovery uses to decide whether a crashed run already
     * wrote a row. A read that can disagree with the database is not a
     * foundation to put that decision on.
     *
     * The id still comes from `getStockAvailableIdByProductId()`, which is a
     * plain query and applies PrestaShop's own shop and shop-group
     * restrictions — so a shop group that shares stock keeps resolving to the
     * row it always did.
     */
    public function currentQuantity(int $idProduct, int $idAttribute, int $idShop): ?int
    {
        $id = (int) \StockAvailable::getStockAvailableIdByProductId($idProduct, $idAttribute, $idShop);

        if ($id <= 0) {
            return null;
        }

        return $this->rows->shopQuantityById($id);
    }

    /** Is this row driven by Advanced Stock Management, and therefore not ours? */
    public function dependsOnStock(int $idProduct, int $idShop = 0): bool
    {
        return (bool) \StockAvailable::dependsOnStock($idProduct, $idShop > 0 ? $idShop : null);
    }

    /**
     * Publish one quantity, and prove it landed.
     *
     * @return array{ok: bool, code: string, before: ?int, after: ?int, message: string}
     */
    public function publish(int $idProduct, int $idAttribute, int $quantity, int $idShop): array
    {
        if ($idProduct <= 0) {
            return self::outcome(false, self::REFUSED_INVALID, null, null,
                'The product id is not valid.');
        }

        if ($quantity < 0) {
            /* TWIZA's sellable figure is never negative by construction; if one
               ever reaches here the ledger is broken, and a broken ledger must
               not become a broken shop front. */
            return self::outcome(false, self::REFUSED_NEGATIVE, null, null,
                'A negative quantity is never published.');
        }

        if ($this->dependsOnStock($idProduct, $idShop)) {
            /* `setQuantity()` would return quietly having done nothing, and a
               caller trusting it would record a write that never happened. */
            return self::outcome(false, self::REFUSED_ASM, null, null,
                'The row is driven by Advanced Stock Management and belongs to that system.');
        }

        $before = $this->currentQuantity($idProduct, $idAttribute, $idShop);

        if ($before === null) {
            /* PrestaShop creates these rows when a product is created. Not
                finding one means this is not a product the shop publishes, and
               TWIZA does not bring one into existence. */
            return self::outcome(false, self::REFUSED_NO_ROW, null, null,
                'PrestaShop has no stock row for this product; TWIZA does not create one.');
        }

        if ($before === $quantity) {
            /* Nothing to do, and saying so is the whole of idempotency at this
               level: the second call of a repeated publish lands here. */
            return self::outcome(true, self::OK, $before, $before,
                'Already at that quantity. Nothing was written.');
        }

        try {
            \StockAvailable::setQuantity($idProduct, $idAttribute, $quantity, $idShop > 0 ? $idShop : null);
        } catch (\Throwable $e) {
            return self::outcome(false, self::FAILED_EXCEPTION, $before,
                $this->currentQuantity($idProduct, $idAttribute, $idShop),
                get_class($e) . ': ' . substr($e->getMessage(), 0, 120));
        }

        $after = $this->currentQuantity($idProduct, $idAttribute, $idShop);

        if ($after !== $quantity) {
            return self::outcome(false, self::FAILED_NOT_APPLIED, $before, $after,
                'PrestaShop reported no error but the quantity is not what was asked for.');
        }

        return self::outcome(true, self::OK, $before, $after, 'Published.');
    }

    /**
     * @return array{ok: bool, code: string, before: ?int, after: ?int, message: string}
     */
    private static function outcome(bool $ok, string $code, ?int $before, ?int $after, string $message): array
    {
        return ['ok' => $ok, 'code' => $code, 'before' => $before, 'after' => $after,
            'message' => $message];
    }
}
