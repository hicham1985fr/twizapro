<?php
/**
 * TWIZA Solidarity — the only place that decides whether an employee may act
 * at a sales point.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A REQUEST MAY NAME A SALES POINT. IT MAY NEVER SUPPLY THE AUTHORITY   │
 * │  TO USE IT.                                                            │
 * │                                                                        │
 * │  So `authorize()` takes the employee id from the AUTHENTICATED CONTEXT  │
 * │  and the point id from the request, and then answers from the database  │
 * │  alone. A posted `id_ts_sales_point` is a request, not a permission —   │
 * │  and a posted `id_employee` is not even read (§8, §19).                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THIS REFUSES RATHER THAN FILTERS
 *
 * A read model narrows a list to what somebody may see. This answers one
 * yes/no about one operation at one point, and returns a REFUSAL with a reason
 * rather than an empty result — because "you may not do this here" and "there
 * is nothing here" must never look the same to an operator standing in a
 * warehouse with a box in their hands.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\SalesPoint;

use Twiza\Solidarity\Domain\SalesPoint\SalesPointAuthorization;
use Twiza\Solidarity\Infrastructure\Persistence\SalesPointAuthorizationRepository;
use Twiza\Solidarity\Infrastructure\Persistence\SalesPointRepository;

final class SalesPointAccessService
{
    public const GRANTED = 'granted';
    public const REFUSED_NO_ACTOR = 'refused_no_actor';
    public const REFUSED_NO_POINT = 'refused_no_point';
    public const REFUSED_UNKNOWN_OPERATION = 'refused_unknown_operation';
    public const REFUSED_POINT_INACTIVE = 'refused_point_inactive';
    public const REFUSED_NOT_AUTHORIZED = 'refused_not_authorized';

    /** @var SalesPointAuthorizationRepository */
    private $authorizations;

    /** @var SalesPointRepository */
    private $points;

    public function __construct(
        ?SalesPointAuthorizationRepository $authorizations = null,
        ?SalesPointRepository $points = null
    ) {
        $this->authorizations = $authorizations ?? new SalesPointAuthorizationRepository();
        $this->points = $points ?? new SalesPointRepository();
    }

    /**
     * May this authenticated employee perform this operation at this point?
     *
     * @param int         $employeeId  FROM THE AUTHENTICATED CONTEXT ONLY
     * @param int         $salesPointId the point the request names
     * @param string|null $operation    one of SalesPointAuthorization::operations()
     *
     * @return array{allowed:bool,status:string,reason:string}
     */
    public function authorize(int $employeeId, int $salesPointId, ?string $operation): array
    {
        if ($employeeId <= 0) {
            return $this->refuse(self::REFUSED_NO_ACTOR,
                'No authenticated employee, so there is nobody to authorize.');
        }

        if ($salesPointId <= 0) {
            return $this->refuse(self::REFUSED_NO_POINT,
                'No sales point was named.');
        }

        if (!SalesPointAuthorization::isOperation($operation)) {
            return $this->refuse(self::REFUSED_UNKNOWN_OPERATION,
                'That is not an operation this authorization can cover.');
        }

        /* The point is read from the database, never taken on the request's
           word: a request naming a deleted or suspended point must be refused
           for that reason, not silently treated as unauthorized. */
        $point = $this->points->find($salesPointId);

        if ($point === null) {
            return $this->refuse(self::REFUSED_NO_POINT,
                'That sales point does not exist.');
        }

        $pointActive = (int) ($point['active'] ?? 0) === 1;

        if (!$pointActive) {
            return $this->refuse(self::REFUSED_POINT_INACTIVE,
                'That sales point is not active.');
        }

        $authorized = $this->authorizations->isAuthorized($employeeId, $salesPointId);

        if (!SalesPointAuthorization::permits($employeeId, $salesPointId, $operation,
            $authorized, $pointActive)) {
            return $this->refuse(self::REFUSED_NOT_AUTHORIZED,
                'This employee is not authorized to operate that sales point.');
        }

        return ['allowed' => true, 'status' => self::GRANTED, 'reason' => ''];
    }

    /**
     * The points this employee may operate.
     *
     * Used to NARROW a list, never to decide a single operation — for that,
     * ask `authorize()`, which names the reason for a refusal.
     *
     * @return int[]
     */
    public function pointsFor(int $employeeId): array
    {
        return $this->authorizations->pointsFor($employeeId);
    }

    /**
     * Would a SuperAdmin get through without a grant?
     *
     * No — option B, decided in `SalesPointAuthorization`. Exposed here so a
     * caller tempted to add its own bypass finds the answer already made.
     */
    public function superAdminBypasses(): bool
    {
        return SalesPointAuthorization::superAdminBypassesAuthorization();
    }

    /** @return array{allowed:bool,status:string,reason:string} */
    private function refuse(string $status, string $reason): array
    {
        return ['allowed' => false, 'status' => $status, 'reason' => $reason];
    }
}
