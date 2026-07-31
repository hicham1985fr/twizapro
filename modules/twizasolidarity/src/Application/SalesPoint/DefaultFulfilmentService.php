<?php
/**
 * TWIZA Solidarity — the default fulfilment sales point.
 *
 * Stored as a single configuration key, `TS_DEFAULT_SALES_POINT_ID`, rather than
 * a boolean column on every row (ADR-039).
 *
 * A boolean `is_default_fulfilment` on N rows can express "two defaults" and
 * "no default" equally well, and keeping exactly one true requires a
 * write-plus-clear dance on every change. One configuration value cannot be
 * ambiguous: it is either unset, or it names exactly one point.
 *
 * ⚠️ P3 does not consume this value anywhere. Order routing arrives in P10.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Application\SalesPoint;

use Twiza\Solidarity\Domain\SalesPoint\Capabilities;
use Twiza\Solidarity\Domain\SalesPoint\SalesPointStatus;
use Twiza\Solidarity\Infrastructure\Persistence\SalesPointRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class DefaultFulfilmentService
{
    public const CFG_KEY = 'TS_DEFAULT_SALES_POINT_ID';

    /* Outcomes of a change attempt. */
    public const OK = 'ok';
    public const CLEARED = 'cleared';
    public const NOT_FOUND = 'not_found';
    public const NOT_ACTIVE = 'not_active';
    public const CANNOT_FULFIL = 'cannot_fulfil';
    public const FAILED = 'failed';

    /** @var SalesPointRepository */
    private $repository;

    /** @var \Db */
    private $db;

    public function __construct(?SalesPointRepository $repository = null, ?\Db $db = null)
    {
        $this->repository = $repository ?: new SalesPointRepository();
        $this->db = $db ?: \Db::getInstance();
    }

    /** The configured id, or 0 when unset. */
    public function currentId(): int
    {
        $value = \Configuration::get(self::CFG_KEY);

        if ($value === false || $value === null || $value === '') {
            return 0;
        }

        return (int) $value;
    }

    /**
     * The configured point, or null when unset OR when it no longer exists.
     * A dangling id is reported by diagnostics, never silently repaired.
     *
     * @return array<string, mixed>|null
     */
    public function current(): ?array
    {
        $id = $this->currentId();

        return $id > 0 ? $this->repository->find($id) : null;
    }

    /**
     * Would this sales point be a legal default?
     *
     * @return string one of the outcome constants
     */
    public function evaluate(int $id): string
    {
        $point = $this->repository->find($id);

        if ($point === null) {
            return self::NOT_FOUND;
        }

        if ((int) $point['active'] !== 1 || !SalesPointStatus::canBeActive((string) $point['status'])) {
            return self::NOT_ACTIVE;
        }

        if ((int) $point[Capabilities::CAN_FULFILL_ORDERS] !== 1) {
            return self::CANNOT_FULFIL;
        }

        return self::OK;
    }

    /**
     * Set the default, under a row lock so two concurrent requests cannot both
     * validate against a state the other is changing.
     */
    public function set(int $id): string
    {
        $this->db->execute('START TRANSACTION');

        try {
            /* executeS(): PrestaShop appends LIMIT 1 to getValue()/getRow(),
               which is a syntax error after FOR UPDATE. */
            $locked = $this->db->executeS(
                'SELECT `id_ts_sales_point` FROM `' . _DB_PREFIX_ . SalesPointRepository::TABLE . '`
                 WHERE `id_ts_sales_point` = ' . (int) $id . ' FOR UPDATE'
            );

            if (!is_array($locked) || $locked === []) {
                $this->db->execute('ROLLBACK');

                return self::NOT_FOUND;
            }

            $verdict = $this->evaluate($id);

            if ($verdict !== self::OK) {
                $this->db->execute('ROLLBACK');

                return $verdict;
            }

            \Configuration::updateValue(self::CFG_KEY, (int) $id);
            $this->db->execute('COMMIT');

            return self::OK;
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::FAILED;
        }
    }

    /** Clear the default explicitly. Always allowed — no default is required in P3. */
    public function clear(): string
    {
        \Configuration::updateValue(self::CFG_KEY, '');

        return self::CLEARED;
    }

    /**
     * Is this sales point the configured default?
     */
    public function isDefault(int $id): bool
    {
        return $id > 0 && $this->currentId() === $id;
    }

    /**
     * May this point be deactivated, closed, suspended or archived right now?
     *
     * The current default must not silently stop being a valid default. The
     * operator is told to choose another one or clear the setting first — there
     * is **no implicit reassignment** (ADR-039).
     */
    public function blocksStatusChange(int $id): bool
    {
        return $this->isDefault($id);
    }
}
