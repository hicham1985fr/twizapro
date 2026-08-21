<?php
/**
 * TWIZA Solidarity — what is physically in one building, and whose it is.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE POINT IS AUTHORIZED, NOT ACCEPTED.                                │
 * │                                                                        │
 * │  A caller names a sales point; `SalesPointAccessService` decides       │
 * │  whether this employee may operate it (P17-D6). Knowing an id is not   │
 * │  a permission, and an unauthorized point returns a REFUSAL with a      │
 * │  reason — never an empty list, which would read as "nothing here".     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT AN OPERATOR SEES, AND WHAT THEY DO NOT
 *
 * Provenance, product, location and quantity — everything needed to handle a
 * box. No purchase price, no offer terms, no supply mode: an operator moving
 * stock has no reason to learn what TWIZA pays a cooperative for it (§13).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Inventory;

use Twiza\Solidarity\Application\SalesPoint\SalesPointAccessService;
use Twiza\Solidarity\Domain\SalesPoint\SalesPointAuthorization;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeInventoryRepository;

final class SalesPointInventoryView
{
    public const VERSION = 'p17d8-sales-point-inventory-1.0.0';

    /** @var CooperativeInventoryRepository */
    private $repository;

    /** @var SalesPointAccessService */
    private $access;

    public function __construct(
        ?CooperativeInventoryRepository $repository = null,
        ?SalesPointAccessService $access = null
    ) {
        $this->repository = $repository ?? new CooperativeInventoryRepository();
        $this->access = $access ?? new SalesPointAccessService();
    }

    /**
     * What is at this point, for an employee authorized to operate it.
     *
     * @param int $employeeId   FROM THE AUTHENTICATED CONTEXT ONLY
     * @param int $idSalesPoint the point the request names
     *
     * @return array<string,mixed>
     */
    public function build(int $employeeId, int $idSalesPoint, int $idLang): array
    {
        $verdict = $this->access->authorize($employeeId, $idSalesPoint,
            SalesPointAuthorization::OPERATION_VIEW);

        if (!$verdict['allowed']) {
            /* A refusal, with its reason. "You may not look here" and "there
               is nothing here" must never render the same. */
            return [
                'granted' => false,
                'status' => $verdict['status'],
                'reason' => $verdict['reason'],
                'rows' => [],
                'units' => 0,
                'has_negative' => false,
                'unknown_provenance' => 0,
            ];
        }

        $rows = $this->repository->physicalAtPoint($idSalesPoint, $idLang);
        $units = 0;
        $negative = false;
        $unknown = 0;

        foreach ($rows as $row) {
            $quantity = (int) $row['physical_quantity'];
            $units += $quantity;

            if ($quantity < 0) {
                $negative = true;
            }

            if (!$row['provenance_known']) {
                ++$unknown;
            }
        }

        return [
            'granted' => true,
            'status' => SalesPointAccessService::GRANTED,
            'reason' => '',
            'rows' => $rows,
            'units' => $units,

            /* Surfaced rather than smoothed: both are integrity signals an
               operator is entitled to see on the screen they work from. */
            'has_negative' => $negative,
            'unknown_provenance' => $unknown,
        ];
    }

    /**
     * The points this employee may look at.
     *
     * Narrowing a list is a different question from deciding one operation,
     * which is why it is a different method (P17-D6).
     *
     * @return int[]
     */
    public function pointsFor(int $employeeId): array
    {
        return $this->access->pointsFor($employeeId);
    }

    /** Does this view choose who should restock anything? Never (§23). */
    public static function selectsSupplier(): bool
    {
        return false;
    }

    /** Does seeing an empty shelf create a replenishment demand? No (§18). */
    public static function createsDemand(): bool
    {
        return false;
    }
}
