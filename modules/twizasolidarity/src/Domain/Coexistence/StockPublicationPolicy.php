<?php
/**
 * TWIZA Solidarity — which rows may be published, and why the rest may not.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EVERY LINE CARRIES A REASON, INCLUDING THE ONES THAT WERE WRITTEN.     │
 * │                                                                         │
 * │  "Why did this quantity change?" and "why did that one not?" are the    │
 * │  same question. A plan that only explained its refusals would leave an  │
 * │  operator unable to check the half that actually moved (ADR-192).       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The decision is a PURE FUNCTION of one measured row. It reads no clock, no
 * configuration and no database, so the same comparison always yields the same
 * plan — which is the whole of the determinism guarantee and is testable
 * without a shop.
 *
 * What it refuses, and why each refusal is a refusal rather than a special
 * case somewhere else in a service:
 *
 *   - a product TWIZA holds no batch for. TWIZA has no opinion about its
 *     quantity, and an empty ledger is not the claim "there are none".
 *   - a row driven by Advanced Stock Management. It belongs to a third system
 *     (ADR-186), and PrestaShop's own `setQuantity()` ignores writes to it —
 *     so publishing one would report a success that never happened.
 *   - a ledger that has gone negative. That is a defect to investigate, and
 *     publishing it would move the defect to the shop front.
 *   - a row that already agrees. Writing it would produce a stock movement
 *     recording a change of zero.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Coexistence;

final class StockPublicationPolicy
{
    public const VERSION = 'PUBLICATION_POLICY_V1';

    /** The configuration key holding the largest correction one line may make. */
    public const CONFIG_MAX_LINE_DELTA = 'TS_PUBLICATION_MAX_LINE_DELTA';

    /**
     * The default ceiling on a single line's correction, in units.
     *
     * Not a safety property — it is a tripwire. A plan that wants to move six
     * hundred units of one product is more likely to be a defect in the ledger
     * than a genuine six hundred, and it should be looked at by somebody
     * before it reaches a customer-facing figure.
     */
    public const DEFAULT_MAX_LINE_DELTA = 500;

    public const DECISION_APPLY = 'apply';
    public const DECISION_SKIP = 'skip';

    /** Reasons — stored on the line, so a historical row keeps its meaning. */
    public const REASON_CORRECTS_DIVERGENCE = 'corrects_divergence';
    public const REASON_ALREADY_IN_PARITY = 'already_in_parity';
    public const REASON_NOT_TRACKED = 'not_tracked_by_twiza';
    public const REASON_ADVANCED_STOCK = 'advanced_stock_management';
    public const REASON_LEDGER_DEFECT = 'ledger_defect';
    public const REASON_NEGATIVE_SELLABLE = 'negative_sellable';
    public const REASON_EXCEEDS_MAX_DELTA = 'exceeds_max_line_delta';
    public const REASON_SHOP_MOVED = 'shop_quantity_moved_since_plan';
    public const REASON_NO_CHANGE_AT_APPLY = 'already_at_target_quantity';

    /**
     * Decide one row.
     *
     * The order of the checks is the order of their seriousness, and it is
     * deliberate: a row that is both untracked and ASM-driven is reported as
     * untracked, because that is the fact an operator would act on first.
     *
     * @param array<string, mixed> $row one row of `StockParityService::compare()`
     *
     * @return array{decision: string, reason: string}
     */
    public static function decide(array $row, int $maxLineDelta = self::DEFAULT_MAX_LINE_DELTA): array
    {
        if ((int) ($row['tracked_by_twiza'] ?? 0) !== 1) {
            return self::skip(self::REASON_NOT_TRACKED);
        }

        if ((int) ($row['depends_on_stock'] ?? 0) === 1) {
            return self::skip(self::REASON_ADVANCED_STOCK);
        }

        if ((string) ($row['risk'] ?? '') === 'ledger_defect') {
            return self::skip(self::REASON_LEDGER_DEFECT);
        }

        $sellable = (int) ($row['twiza_sellable'] ?? 0);

        if ($sellable < 0) {
            return self::skip(self::REASON_NEGATIVE_SELLABLE);
        }

        $shop = (int) ($row['prestashop_quantity'] ?? 0);

        if ($sellable === $shop) {
            return self::skip(self::REASON_ALREADY_IN_PARITY);
        }

        if ($maxLineDelta > 0 && abs($sellable - $shop) > $maxLineDelta) {
            return self::skip(self::REASON_EXCEEDS_MAX_DELTA);
        }

        return ['decision' => self::DECISION_APPLY, 'reason' => self::REASON_CORRECTS_DIVERGENCE];
    }

    /**
     * The quantity a line would publish.
     *
     * TWIZA's sellable figure and nothing else. Not the physical total — the
     * quarantined and the expired are physically present and must not be
     * offered, which is the distinction P6, P7 and P13 exist to make.
     *
     * @param array<string, mixed> $row
     */
    public static function targetQuantity(array $row): int
    {
        return (int) ($row['twiza_sellable'] ?? 0);
    }

    /**
     * Is this line still safe to write?
     *
     * Called at APPLY time with the quantity read back from the shop. A plan
     * is a photograph; between the photograph and the write, an order may have
     * been placed, another module may have adjusted the row, or an operator
     * may have typed a number by hand. Overwriting that silently would make
     * TWIZA the cause of a discrepancy it was built to measure (ADR-192).
     *
     * @return array{ok: bool, reason: string}
     */
    public static function stillApplicable(int $previousQuantity, int $observedQuantity, int $targetQuantity): array
    {
        if ($observedQuantity !== $previousQuantity) {
            return ['ok' => false, 'reason' => self::REASON_SHOP_MOVED];
        }

        if ($observedQuantity === $targetQuantity) {
            /* Already there. Not a failure — the second run of an idempotent
               operation looks exactly like this. */
            return ['ok' => false, 'reason' => self::REASON_NO_CHANGE_AT_APPLY];
        }

        return ['ok' => true, 'reason' => self::REASON_CORRECTS_DIVERGENCE];
    }

    /**
     * May an applied line be restored?
     *
     * Only if the shop still holds what the publication put there. If somebody
     * has changed it again since, restoring would overwrite THEIR number with
     * a figure from before their change — a revert that undoes a stranger's
     * work is not a revert (ADR-193).
     *
     * @return array{ok: bool, reason: string}
     */
    public static function isReversible(int $currentQuantity, int $publishedQuantity): array
    {
        if ($currentQuantity !== $publishedQuantity) {
            return ['ok' => false, 'reason' => self::REASON_SHOP_MOVED];
        }

        return ['ok' => true, 'reason' => 'restores_previous_quantity'];
    }

    /** @return array<string, string> */
    public static function reasonLabels(): array
    {
        return [
            self::REASON_CORRECTS_DIVERGENCE => 'Corrects a measured divergence',
            self::REASON_ALREADY_IN_PARITY => 'Already agrees — nothing to write',
            self::REASON_NOT_TRACKED => 'TWIZA holds no batch for this product',
            self::REASON_ADVANCED_STOCK => 'Driven by Advanced Stock Management',
            self::REASON_LEDGER_DEFECT => 'The ledger is negative — investigate, do not publish',
            self::REASON_NEGATIVE_SELLABLE => 'The sellable figure is negative',
            self::REASON_EXCEEDS_MAX_DELTA => 'Larger than one line may correct',
            self::REASON_SHOP_MOVED => 'The shop quantity moved since the plan was made',
            self::REASON_NO_CHANGE_AT_APPLY => 'Already at the target quantity',
        ];
    }

    /** @return array<string, string> */
    public static function describe(): array
    {
        return [
            'version' => self::VERSION,
            'principle' => 'A plan is read before it is authorised, and authorised before it is written.',
            'writes' => 'TWIZA writes stock_available only through an approved publication, '
                . 'and only in advisory mode.',
            'how' => 'Through PrestaShop\'s own StockAvailable::setQuantity(), never by SQL.',
            'idempotent' => 'One operation key per line, UNIQUE. Applying twice writes once.',
            'reversible' => 'Every applied line stores what was there before, and can restore it.',
            'stale' => 'A line whose shop quantity moved since planning is skipped, not overwritten.',
            'untracked' => 'A product TWIZA holds no batch for is never published.',
            'asm' => 'A row driven by Advanced Stock Management is left alone entirely.',
        ];
    }

    /** @return array{decision: string, reason: string} */
    private static function skip(string $reason): array
    {
        return ['decision' => self::DECISION_SKIP, 'reason' => $reason];
    }
}
