<?php
/**
 * TWIZA Solidarity — the authorization boundary for an assignment write.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  WHY THIS IS A CLASS AND NOT THREE LINES IN A CONTROLLER.              │
 * │                                                                        │
 * │  It was three lines in a controller. Removing them did not make any    │
 * │  test fail: a controller method needs a PrestaShop admin request to    │
 * │  invoke, so the guard could only be checked by reading the source —    │
 * │  and every source check I wrote either passed on the wrong evidence or │
 * │  was satisfied by the OTHER write path's identical guard.              │
 * │                                                                        │
 * │  A rule that cannot be tested is a rule that will eventually be        │
 * │  deleted by someone who did not know it was load-bearing. So the       │
 * │  smallest boundary that decides "may this request write" now lives in  │
 * │  a module-owned class that takes the request method as an argument and │
 * │  can therefore be called directly.                                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The controller keeps the things only a controller can know — the session
 * employee, the tab permission, the posted values — and hands them here.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Assignment;

final class AssignmentWriteRequest
{
    public const VERSION = 'p17d0-assignment-write-request-1.0.0';

    /** The two things this boundary may be asked to do. */
    public const ACTION_ASSIGN = 'assign';
    public const ACTION_RELEASE = 'release';

    /** @var OrderLineAssignmentService */
    private $service;

    public function __construct(?OrderLineAssignmentService $service = null)
    {
        $this->service = $service ?? new OrderLineAssignmentService();
    }

    /**
     * Does this HTTP method permit a write at all?
     *
     * POST and nothing else. PrestaShop's admin token protects the URL rather
     * than the method, so a GET carrying a valid token is still a link that
     * somebody can be induced to follow.
     *
     * Case-insensitive because the method arrives from the environment, and a
     * lower-case `post` is the same request.
     */
    public static function permitsWrite(?string $httpMethod): bool
    {
        return $httpMethod !== null && strtoupper(trim($httpMethod)) === 'POST';
    }

    /**
     * Perform an assignment write, or refuse it.
     *
     * Every refusal returns BEFORE the service is reached, so a refused
     * request cannot write an assignment row or an audit trace.
     *
     * @param array{id_order_detail?:mixed,id_offer?:mixed,quantity?:mixed} $input
     *
     * @return array{written:bool,reason:string,message:string,id:int}
     */
    public function handle(
        string $action,
        ?string $httpMethod,
        int $idEmployee,
        bool $hasPermission,
        array $input
    ): array {
        /* THE GUARD. First, and before anything is read from $input, so that
           a GET cannot even be parsed into an intention. */
        if (!self::permitsWrite($httpMethod)) {
            return $this->refuse('method_not_allowed',
                'Assignments can only be made through a form submission.');
        }

        if (!$hasPermission) {
            return $this->refuse('forbidden', 'You do not have permission to assign orders.');
        }

        if ($idEmployee <= 0) {
            return $this->refuse('actor_unknown',
                'The assigning employee could not be established from the authenticated context.');
        }

        $idOrderDetail = (int) ($input['id_order_detail'] ?? 0);

        if ($action === self::ACTION_RELEASE) {
            $result = $this->service->cancel($idOrderDetail, $idEmployee);

            return $result['reason'] === 'cancelled'
                ? ['written' => true, 'reason' => 'released', 'message' => 'The line was released.', 'id' => 0]
                : $this->refuse($result['reason'], $result['message']);
        }

        if ($action !== self::ACTION_ASSIGN) {
            return $this->refuse('unknown_action', 'That action is not supported.');
        }

        /* The cooperative is DERIVED from the offer and never taken from the
           request, so a browser cannot name one cooperative while citing
           another's offer. */
        $idOffer = (int) ($input['id_offer'] ?? 0);
        $idCooperative = $this->service->cooperativeForOffer($idOffer);

        if ($idCooperative <= 0) {
            return $this->refuse('offer_missing', 'That cooperative offer does not exist.');
        }

        $result = $this->service->assign($idOrderDetail, $idCooperative, $idOffer,
            (int) ($input['quantity'] ?? 0), $idEmployee);

        if (!$result['assigned']) {
            return $this->refuse($result['reason'], $result['message']);
        }

        return ['written' => true, 'reason' => $result['reason'],
            'message' => $result['message'], 'id' => $result['id']];
    }

    /** @return array{written:bool,reason:string,message:string,id:int} */
    private function refuse(string $reason, string $message): array
    {
        return ['written' => false, 'reason' => $reason, 'message' => $message, 'id' => 0];
    }
}
