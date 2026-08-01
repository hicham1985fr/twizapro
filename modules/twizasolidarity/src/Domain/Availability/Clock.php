<?php
/**
 * TWIZA Solidarity — the current date, as an injectable dependency.
 *
 * Expiry decides whether stock may be sold, so it decides test outcomes. A
 * test that reads the real clock passes today and fails on the day a fixture's
 * expiry date goes past — which is a test that tells you about the calendar,
 * not about the code (ADR-092).
 *
 * The store's timezone is the authority, not the server's: a batch expiring
 * "today" expires on the shop's today.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Availability;

final class Clock
{
    /** @var string|null a fixed Y-m-d, or null to read the real clock */
    private $fixedDate;

    /** @var string */
    private $timezone;

    public function __construct(?string $fixedDate = null, ?string $timezone = null)
    {
        $this->fixedDate = $fixedDate;
        $this->timezone = $timezone ?: self::storeTimezone();
    }

    /** A clock frozen at a chosen day, for tests and for reproducing a report. */
    public static function fixedAt(string $date, ?string $timezone = null): self
    {
        return new self(substr(trim($date), 0, 10), $timezone);
    }

    public function today(): string
    {
        if ($this->fixedDate !== null) {
            return $this->fixedDate;
        }

        try {
            return (new \DateTimeImmutable('now', new \DateTimeZone($this->timezone)))->format('Y-m-d');
        } catch (\Throwable $e) {
            /* An unknown timezone must not make availability unanswerable. */
            return date('Y-m-d');
        }
    }

    /**
     * The instant this request is evaluated at, to the second.
     *
     * A request must ask the clock ONCE and carry the answer through every
     * row, every total and every stamp. Reading the time repeatedly means a
     * long report can straddle midnight and classify its first batch against
     * one day and its last against the next — a total that reconciles against
     * no single instant (ADR-100).
     *
     * Repository methods never call this. SQL never calls its own; the
     * `CURDATE()` this replaced is exactly the bug (ADR-100).
     */
    public function now(): string
    {
        if ($this->fixedDate !== null) {
            /* A frozen clock freezes the instant too, or a fixed-date test
               would still produce a different stamp on every run. */
            return $this->fixedDate . ' 00:00:00';
        }

        try {
            return (new \DateTimeImmutable('now', new \DateTimeZone($this->timezone)))->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            return date('Y-m-d H:i:s');
        }
    }

    public function timezone(): string
    {
        return $this->timezone;
    }

    public function isFixed(): bool
    {
        return $this->fixedDate !== null;
    }

    /**
     * Has this date passed?
     *
     * A batch with no expiry never expires — absence of a date is not an
     * expired date, and treating it as one would make every undated batch
     * unsellable.
     */
    public function hasPassed(?string $date): bool
    {
        if ($date === null) {
            return false;
        }

        $date = substr(trim($date), 0, 10);

        if ($date === '' || strpos($date, '0000-00-00') === 0) {
            return false;
        }

        return $date < $this->today();
    }

    /** Within `$days` of expiring, but not yet expired. Metadata, never a refusal. */
    public function isNearExpiry(?string $date, int $days = 30): bool
    {
        if ($date === null || $this->hasPassed($date)) {
            return false;
        }

        $date = substr(trim($date), 0, 10);

        if ($date === '' || strpos($date, '0000-00-00') === 0) {
            return false;
        }

        $limit = (new \DateTimeImmutable($this->today()))->modify('+' . max(0, $days) . ' days');

        return $date <= $limit->format('Y-m-d');
    }

    private static function storeTimezone(): string
    {
        if (class_exists('\Configuration')) {
            $configured = \Configuration::get('PS_TIMEZONE');

            if (is_string($configured) && $configured !== '') {
                return $configured;
            }
        }

        return date_default_timezone_get() ?: 'UTC';
    }
}
