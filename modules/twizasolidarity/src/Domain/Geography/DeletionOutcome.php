<?php
/**
 * TWIZA Solidarity — result of a guarded deletion attempt.
 *
 * A boolean cannot distinguish "deleted" from "refused because something still
 * references it" from "that record was already gone". The caller needs all
 * three to say something honest to the operator, so deletion returns this.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Domain\Geography;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class DeletionOutcome
{
    public const DELETED = 'deleted';
    public const BLOCKED_IN_USE = 'blocked_in_use';
    public const NOT_FOUND = 'not_found';
    public const PROTECTED_SEED = 'protected_seed';
    public const FAILED = 'failed';

    /** @var string */
    private $status;

    /** @var array<string, int> dependency label => count, when blocked */
    private $usage;

    /** @var string */
    private $detail;

    private function __construct(string $status, array $usage = [], string $detail = '')
    {
        $this->status = $status;
        $this->usage = $usage;
        $this->detail = $detail;
    }

    public static function deleted(): self
    {
        return new self(self::DELETED);
    }

    /** @param array<string, int> $usage */
    public static function blocked(array $usage): self
    {
        return new self(self::BLOCKED_IN_USE, $usage);
    }

    public static function notFound(): self
    {
        return new self(self::NOT_FOUND);
    }

    public static function protectedSeed(string $code): self
    {
        return new self(self::PROTECTED_SEED, [], $code);
    }

    public static function failed(string $detail): self
    {
        return new self(self::FAILED, [], $detail);
    }

    public function status(): string
    {
        return $this->status;
    }

    public function isDeleted(): bool
    {
        return $this->status === self::DELETED;
    }

    /** @return array<string, int> */
    public function usage(): array
    {
        return $this->usage;
    }

    public function detail(): string
    {
        return $this->detail;
    }

    /**
     * Non-zero dependencies, for a message like "2 cooperatives, 1 city".
     *
     * @return array<string, int>
     */
    public function blockingDependencies(): array
    {
        return array_filter(
            $this->usage,
            static function ($count) {
                return (int) $count > 0;
            }
        );
    }
}
