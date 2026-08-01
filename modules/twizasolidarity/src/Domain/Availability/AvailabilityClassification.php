<?php
/**
 * TWIZA Solidarity — the verdict on one grouped ledger row.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO CALLER MAY REINTERPRET A ROW AFTER CLASSIFICATION.                  │
 * │                                                                         │
 * │  Once `AvailabilityEligibilityPolicy` has spoken, this object carries   │
 * │  everything any caller needs: whether the quantity counts physically,   │
 * │  whether it counts as sellable, which named bucket it belongs to, and   │
 * │  the single reason it was excluded. A caller that looked at the raw     │
 * │  row again would be writing a second policy (ADR-098).                  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Availability;

final class AvailabilityClassification
{
    /* The named buckets. Every classified row lands in exactly one. */
    public const BUCKET_SELLABLE = 'sellable';
    public const BUCKET_QUARANTINE = 'quarantine';
    public const BUCKET_RECEIVING = 'receiving';
    public const BUCKET_DISPLAY = 'display';
    public const BUCKET_DAMAGED = 'damaged';
    public const BUCKET_RETURNS = 'returns';
    public const BUCKET_GENERAL = 'general';

    /** Stock in a sellable location that some other rule kept back. */
    public const BUCKET_EXCLUDED_OTHER = 'excluded_other';

    /** @var int the balance this classification is about */
    private $quantity;

    /** @var bool */
    private $countsPhysically;

    /** @var bool */
    private $countsAsSellable;

    /** @var string one of the BUCKET_* constants */
    private $bucket;

    /** @var string one AvailabilityReason — the primary one */
    private $reason;

    /** @var string[] non-blocking observations, e.g. near expiry */
    private $warnings;

    /**
     * @param string[] $warnings
     */
    public function __construct(
        int $quantity,
        bool $countsPhysically,
        bool $countsAsSellable,
        string $bucket,
        string $reason,
        array $warnings = []
    ) {
        $this->quantity = $quantity;
        $this->countsPhysically = $countsPhysically;
        $this->countsAsSellable = $countsAsSellable;
        $this->bucket = $bucket;
        $this->reason = $reason;
        $this->warnings = $warnings;
    }

    public function quantity(): int
    {
        return $this->quantity;
    }

    public function countsPhysically(): bool
    {
        return $this->countsPhysically;
    }

    public function countsAsSellable(): bool
    {
        return $this->countsAsSellable;
    }

    public function bucket(): string
    {
        return $this->bucket;
    }

    /** The single reason. Never a list: a quantity is excluded once. */
    public function reason(): string
    {
        return $this->reason;
    }

    /** @return string[] */
    public function warnings(): array
    {
        return $this->warnings;
    }

    public function isExcluded(): bool
    {
        return !$this->countsAsSellable;
    }

    public function policyVersion(): string
    {
        return AvailabilityPolicy::VERSION;
    }

    /** @return string[] */
    public static function buckets(): array
    {
        return [
            self::BUCKET_SELLABLE, self::BUCKET_QUARANTINE, self::BUCKET_RECEIVING,
            self::BUCKET_DISPLAY, self::BUCKET_DAMAGED, self::BUCKET_RETURNS,
            self::BUCKET_GENERAL, self::BUCKET_EXCLUDED_OTHER,
        ];
    }

    public static function isValidBucket(?string $bucket): bool
    {
        return $bucket !== null && in_array($bucket, self::buckets(), true);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'quantity' => $this->quantity,
            'counts_physically' => $this->countsPhysically,
            'counts_as_sellable' => $this->countsAsSellable,
            'bucket' => $this->bucket,
            'reason' => $this->reason,
            'warnings' => $this->warnings,
            'policy_version' => $this->policyVersion(),
        ];
    }
}
