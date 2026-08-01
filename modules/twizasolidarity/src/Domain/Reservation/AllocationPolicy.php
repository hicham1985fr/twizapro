<?php
/**
 * TWIZA Solidarity — which units serve this line, and why those.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  DETERMINISTIC AND EXPLAINABLE, IN THAT ORDER.                          │
 * │                                                                         │
 * │  The same free stock and the same request must always produce the same  │
 * │  allocation, on any machine, in any order the database returns rows.    │
 * │  An allocation nobody can reproduce is one nobody can audit — and a     │
 * │  cooperative asking "why did that order come from my batch and not      │
 * │  hers" deserves an answer better than "the query happened to sort that  │
 * │  way" (ADR-122).                                                        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THIS IS NOT FULL FEFO, and it is deliberately not called that. FEFO decides
 * on expiry with production dates and quality state understood; here the
 * expiry date is often NULL, production dates are optional, and quality
 * inspection has its own vocabulary. Calling it FEFO would promise a
 * discipline the data cannot support yet — so it is "expiry-first", which is
 * exactly what it does.
 *
 * NO FAIRNESS SCORING. Nothing here balances work between cooperatives, and
 * nothing should until somebody decides what fair means (that is P17). A
 * scoring function invented here would quietly become the policy.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Reservation;

final class AllocationPolicy
{
    /** Stamped on every allocation, so two policies can never be compared by accident. */
    public const VERSION = 'ALLOCATION_POLICY_V1';

    /* Why a candidate was chosen — reported per allocation. */
    public const REASON_EARLIEST_EXPIRY = 'earliest_expiry';
    public const REASON_NO_EXPIRY = 'no_expiry_last';
    public const REASON_OLDEST_BATCH = 'oldest_batch';
    public const REASON_LOWEST_BATCH_ID = 'lowest_batch_id';
    public const REASON_REQUESTED_POINT = 'requested_sales_point';

    /** @return string[] */
    public static function reasons(): array
    {
        return [
            self::REASON_EARLIEST_EXPIRY, self::REASON_NO_EXPIRY,
            self::REASON_OLDEST_BATCH, self::REASON_LOWEST_BATCH_ID,
            self::REASON_REQUESTED_POINT,
        ];
    }

    public static function isValidReason(?string $value): bool
    {
        return $value !== null && in_array($value, self::reasons(), true);
    }

    /**
     * Order candidates, most-preferred first.
     *
     * The comparison is TOTAL: every tie is broken, and the last tie-break is
     * a primary key, so no two distinct candidates can ever compare equal.
     * That is what makes the order the same on every run rather than merely
     * usually the same — `usort` is not a stable sort in PHP, so a comparator
     * that returns 0 for distinct rows would reorder them unpredictably.
     *
     * @param array<int, array<string, mixed>> $candidates rows with
     *        `free`, `expiry_date`, `batch_created_at`, `id_ts_stock_batch`,
     *        `id_ts_storage_location`
     *
     * @return array<int, array<string, mixed>> the same rows, ordered
     */
    public static function rank(array $candidates): array
    {
        usort($candidates, static function (array $a, array $b): int {
            /* 1. Expiry first, and a batch with NO expiry goes LAST.
                  Not because it is worse stock, but because everything with a
                  date is on a clock and this is not — spending the dated
                  stock first is the only way it does not become waste. */
            $aExpiry = self::expiryKey($a['expiry_date'] ?? null);
            $bExpiry = self::expiryKey($b['expiry_date'] ?? null);

            if ($aExpiry !== $bExpiry) {
                return $aExpiry <=> $bExpiry;
            }

            /* 2. Then the older batch, so stock rotates rather than settling. */
            $aCreated = (string) ($a['batch_created_at'] ?? '');
            $bCreated = (string) ($b['batch_created_at'] ?? '');

            if ($aCreated !== $bCreated) {
                return $aCreated <=> $bCreated;
            }

            /* 3. Then the lower batch id, and 4. the lower location id.
                  Arbitrary, and that is the point: an arbitrary rule applied
                  identically everywhere beats a "natural" order that depends
                  on what the query planner felt like. */
            $aBatch = (int) ($a['id_ts_stock_batch'] ?? 0);
            $bBatch = (int) ($b['id_ts_stock_batch'] ?? 0);

            if ($aBatch !== $bBatch) {
                return $aBatch <=> $bBatch;
            }

            return (int) ($a['id_ts_storage_location'] ?? 0) <=> (int) ($b['id_ts_storage_location'] ?? 0);
        });

        return $candidates;
    }

    /**
     * Take what is needed, in ranked order.
     *
     * Returns the allocations and what could not be met. It does NOT decide
     * whether a shortfall is acceptable — that is the fulfilment policy's
     * business, and under `immediate_only` a shortfall means the whole
     * reservation is refused rather than quietly reduced (ADR-120).
     *
     * @param array<int, array<string, mixed>> $candidates already ranked
     *
     * @return array{allocations: array<int, array<string, mixed>>, allocated: int, shortfall: int}
     */
    public static function allocate(array $candidates, int $required): array
    {
        $allocations = [];
        $remaining = max(0, $required);
        $rank = 0;

        foreach ($candidates as $candidate) {
            if ($remaining <= 0) {
                break;
            }

            $free = (int) ($candidate['free'] ?? 0);

            if ($free <= 0) {
                /* A candidate with nothing free is skipped WITHOUT consuming a
                   rank: ranks number the allocations actually made, so they
                   stay 1..n with no gaps for a reader to wonder about. */
                continue;
            }

            $take = min($free, $remaining);
            ++$rank;

            $allocations[] = [
                'id_ts_stock_batch' => (int) $candidate['id_ts_stock_batch'],
                'id_ts_storage_location' => (int) $candidate['id_ts_storage_location'],
                'allocated_quantity' => $take,
                'allocation_rank' => $rank,
                'allocation_reason' => self::reasonFor($candidate),
                'allocation_policy_version' => self::VERSION,
            ];

            $remaining -= $take;
        }

        return [
            'allocations' => $allocations,
            'allocated' => max(0, $required) - $remaining,
            'shortfall' => $remaining,
        ];
    }

    /**
     * The rule that put this candidate where it is.
     *
     * Reported per allocation so a person reading one row can see why that
     * batch and not another, without re-deriving the whole ranking.
     *
     * @param array<string, mixed> $candidate
     */
    public static function reasonFor(array $candidate): string
    {
        $expiry = self::dateOrNull($candidate['expiry_date'] ?? null);

        return $expiry === null ? self::REASON_NO_EXPIRY : self::REASON_EARLIEST_EXPIRY;
    }

    /**
     * A sortable expiry key where "no expiry" sorts last.
     *
     * A far-future sentinel rather than a null-aware comparator, because the
     * comparator has to be total and a null branch is one more place for the
     * ordering to differ between two readings.
     */
    private static function expiryKey($expiryDate): string
    {
        $date = self::dateOrNull($expiryDate);

        return $date ?? '9999-12-31';
    }

    /** A real date, or null — never the `0000-00-00` sentinel (the P4.5 audit). */
    private static function dateOrNull($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = substr(trim((string) $value), 0, 10);

        if ($value === '' || strpos($value, '0000-00-00') === 0) {
            return null;
        }

        return $value;
    }

    /** @return array<string, string> */
    public static function describe(): array
    {
        return [
            'version' => self::VERSION,
            'ordering' => 'expiry ascending (no expiry last), then batch creation date, then batch id, then location id',
            'is_fefo' => 'no — expiry-first, but production dates and quality state are not yet complete enough to call it FEFO',
            'fairness' => 'none — cooperative fairness is deliberately not scored in V1',
            'partial' => 'allocation reports a shortfall; whether that is acceptable is the fulfilment policy\'s decision',
        ];
    }
}
