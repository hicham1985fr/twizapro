<?php
/**
 * TWIZA Solidarity — which installations the publication path may serve.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ON A MULTI-SHOP INSTALLATION, TWIZA PUBLISHES NOTHING.                 │
 * │                                                                         │
 * │  Not because writing is dangerous there — it is dangerous everywhere,   │
 * │  which is why P15 built a plan, an approval and a revert. Because on    │
 * │  more than one shop the module cannot say WHICH shop a quantity belongs │
 * │  to, and a write it cannot address is a write it must not make          │
 * │  (ADR-200).                                                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT IS ACTUALLY WRONG
 *
 * `stock_available` is keyed by (product, combination, SHOP). TWIZA's ledger is
 * not: a batch sits at a storage location belonging to a sales point, and a
 * sales point is not a PrestaShop shop. `AvailabilityService` and
 * `AvailabilityRepository` do not contain the string `id_shop` at all.
 *
 * So the comparison joins a shop-less number to a shop-keyed table. With one
 * shop that is exactly right and has been since P14. With two it is ambiguous
 * by construction, and the old code resolved the ambiguity by accident:
 *
 *   - `shopQuantities()` keyed its map on (product, combination) only, so two
 *     shops' rows collided and the LAST one read replaced the first. Reproduced
 *     before this file was written: shop 1 holding 199 and shop 2 holding 7
 *     produced one entry, quantity 7, and shop 1 became invisible.
 *   - the per-line operation key is derived from `id_shop`, so a plan could
 *     only ever address whichever shop survived that collision.
 *   - a tracked product with no row at all fell back to `id_shop => 1`,
 *     hard-coded.
 *
 * The result on a two-shop store would be TWIZA's sellable figure published
 * into an arbitrary shop, with the other shop silently untouched and unreported.
 *
 * WHY THIS FILE REFUSES RATHER THAN FIXES
 *
 * Making the ledger shop-aware is not a bug fix. It is a modelling decision —
 * whether a sales point maps to a shop, to several, or to none — and it would
 * change what a batch means. That is a phase with its own contract, not
 * something to invent inside a safety patch. Until somebody takes that
 * decision, the honest behaviour is the one this module already uses
 * everywhere: refuse what it cannot do correctly, and say why (ADR-186,
 * ADR-190).
 *
 * WHAT IS STILL ALLOWED
 *
 * Everything that does not write. The ledger, receiving, reservations,
 * fulfilment, settlements and returns are unaffected — none of them touches
 * `stock_available`. Measuring is still allowed too, because a measurement that
 * says the shops disagree is useful; it is simply marked as not trustworthy on
 * a multi-shop install so nobody reads it as a shop-by-shop figure.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Coexistence;

final class ShopScopePolicy
{
    public const VERSION = 'SHOP_SCOPE_POLICY_V1';

    /** Refusal code, stored and returned so a caller can branch on it. */
    public const REASON_MULTI_SHOP = 'multi_shop_not_supported';

    /**
     * May the publication path run on an installation of this shape?
     *
     * A pure function of two numbers, so it can be tested without a shop and
     * reasoned about without a database.
     *
     * `$shopCount` is how many shops exist; `$featureActive` is whether
     * PrestaShop's multistore feature is switched on. BOTH are required to be
     * safe: a store with two shop rows and the feature off still resolves
     * `stock_available` per shop, and a store with the feature on and one shop
     * can grow a second at any moment — but only the first of those can
     * actually produce a colliding row today, so only it refuses.
     */
    public static function isSupported(int $shopCount, bool $featureActive): bool
    {
        return $shopCount <= 1;
    }

    /**
     * The same question, answered with words.
     *
     * @return array{supported: bool, reason: string, message: string, shops: int}
     */
    public static function evaluate(int $shopCount, bool $featureActive): array
    {
        if (self::isSupported($shopCount, $featureActive)) {
            return ['supported' => true, 'reason' => '', 'message' => '', 'shops' => $shopCount];
        }

        return [
            'supported' => false,
            'reason' => self::REASON_MULTI_SHOP,
            'message' => 'This installation has ' . $shopCount . ' shops. TWIZA\'s stock ledger has '
                . 'no shop dimension — a batch sits at a sales point, not at a shop — so it cannot '
                . 'say which shop a published quantity belongs to. Publishing is refused rather '
                . 'than guessing.',
            'shops' => $shopCount,
        ];
    }

    /**
     * Is a measurement trustworthy on an installation of this shape?
     *
     * Measuring is not refused: knowing the two systems disagree is useful even
     * when the module cannot act on it. But the figures are per-product and the
     * table is per-shop, so on more than one shop they must not be read as a
     * shop-by-shop answer.
     */
    public static function measurementIsTrustworthy(int $shopCount, bool $featureActive): bool
    {
        return self::isSupported($shopCount, $featureActive);
    }

    /** @return array<string, string> */
    public static function describe(): array
    {
        return [
            'version' => self::VERSION,
            'supported' => 'One shop. The ledger has no shop dimension, so one shop is the only '
                . 'shape it can address unambiguously.',
            'refused' => 'Planning, applying and recovering a publication, on any installation '
                . 'with more than one shop.',
            'allowed' => 'Everything that does not write stock_available, including measuring.',
            'why' => 'A write the module cannot address is a write it must not make.',
            'not_a_fix' => 'Giving the ledger a shop dimension is a modelling decision about what '
                . 'a sales point is, not a safety patch.',
        ];
    }
}
