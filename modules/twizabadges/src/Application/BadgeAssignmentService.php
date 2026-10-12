<?php
/**
 * TWIZA Badges — putting a badge on a thing, and taking it off.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ASSIGNING A CLAIM PUBLISHES NOTHING, AND THAT IS NOT A BUG.           │
 * │                                                                        │
 * │  The employee who ticks « تعاونية موثقة » and then cannot find it on   │
 * │  the page has done half of a two-person job. So the result says so in  │
 * │  the same sentence that confirms the assignment, rather than leaving   │
 * │  them to discover it on the storefront.                                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * AND AN ASSIGNMENT THAT HAS EVER BEEN ATTESTED IS NOT DELETED. Withdrawing
 * the attestation is what stops it showing; the row stays, carrying « this
 * was claimed here, verified by X, and withdrawn by Y on this date for this
 * reason ». Deleting it would answer that question with silence, and the
 * question is the one an audit asks first.
 *
 * NOTHING HERE TOUCHES STOCK, PRICE, ALLOCATION OR SETTLEMENT. A badge is a
 * word on a page; it has never been an input to anything that moves.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Badges\Application;

use Twiza\Badges\Domain\BadgeEntityType;
use Twiza\Badges\Domain\BadgeScope;
use Twiza\Badges\Domain\BadgeSemantics;
use Twiza\Badges\Infrastructure\BadgeRepository;

final class BadgeAssignmentService
{
    /** @var BadgeRepository */
    private $repository;

    public function __construct(?BadgeRepository $repository = null)
    {
        $this->repository = $repository ?: new BadgeRepository();
    }

    /**
     * Why this badge cannot go on this thing — or '' when it can.
     */
    public function refuse(int $idBadge, string $entityType, int $entityId): string
    {
        if (!BadgeEntityType::isValid($entityType)) {
            return 'A badge goes on a product, a cooperative or a category.';
        }

        $badge = $this->repository->byId($idBadge);

        if ($badge === null) {
            return 'That badge does not exist.';
        }

        if (!BadgeScope::admits((int) $badge['entity_scope'], $entityType)) {
            return 'That badge is not meant for that kind of thing.';
        }

        if (!$this->repository->entityExists($entityType, $entityId)) {
            return 'Nothing exists with that id.';
        }

        if ($this->repository->assignmentOf($idBadge, $entityType, $entityId) !== null) {
            return 'That badge is already on it.';
        }

        return '';
    }

    /**
     * @return array{ok: bool, message: string, id?: int, awaits_attestation?: bool}
     */
    public function assign(
        int $idBadge,
        string $entityType,
        int $entityId,
        string $note,
        int $employee
    ): array {
        if ($employee < 1) {
            return ['ok' => false, 'message' => 'An assignment records who made it.'];
        }

        $why = $this->refuse($idBadge, $entityType, $entityId);

        if ($why !== '') {
            return ['ok' => false, 'message' => $why];
        }

        $badge = (array) $this->repository->byId($idBadge);

        $id = $this->repository->assign(
            $idBadge, $entityType, $entityId, mb_substr(trim($note), 0, 255), $employee);

        if ($id < 1) {
            return ['ok' => false, 'message' => 'The assignment could not be written.'];
        }

        /* Anything read before this write is now a lie. */
        BadgeDisplayService::forget();

        $awaits = BadgeSemantics::requiresAttestation((string) $badge['semantics']);

        return [
            'ok' => true,
            'id' => $id,
            'awaits_attestation' => $awaits,
            'message' => $awaits
                ? 'Assigned. It stays invisible to customers until somebody verifies it.'
                : 'Assigned, and visible to customers now.',
        ];
    }

    /** @return array{ok: bool, message: string} */
    public function remove(int $idAssignment): array
    {
        $assignment = $this->repository->assignmentById($idAssignment);

        if ($assignment === null) {
            return ['ok' => false, 'message' => 'That assignment no longer exists.'];
        }

        $attested = $this->repository->countAttestations($idAssignment);

        if ($attested > 0) {
            return [
                'ok' => false,
                'message' => 'This claim has been verified at least once.'
                    . ' Withdraw the verification to stop showing it; the record of'
                    . ' who verified it, and who withdrew it, has to survive.',
            ];
        }

        /* Anything read before this write is now a lie. */
        BadgeDisplayService::forget();

        if (!$this->repository->removeAssignment($idAssignment)) {
            return ['ok' => false, 'message' => 'The assignment could not be removed.'];
        }

        return ['ok' => true, 'message' => 'Badge removed from it.'];
    }

    /**
     * The thing is gone (a product deleted): its badges go with it, each
     * through `remove()`, so a VERIFIED one is refused there and stays —
     * the record of who verified what has to survive its subject. What is
     * kept is what the integrity check lists as an orphan, on purpose.
     *
     * @return array{removed: int, kept: int}
     */
    public function forgetEntity(string $entityType, int $entityId): array
    {
        $out = ['removed' => 0, 'kept' => 0];

        if ($entityId < 1) {
            return $out;
        }

        foreach ($this->repository->assignmentIdsFor($entityType, $entityId) as $idAssignment) {
            $out[$this->remove($idAssignment)['ok'] ? 'removed' : 'kept']++;
        }

        return $out;
    }

    /**
     * The badges an employee sees on one thing — published and not — so the
     * admin screen can show a claim that is waiting rather than hiding it.
     *
     * @return array<int, array<string, mixed>>
     */
    public function onEntity(string $entityType, int $entityId, int $idLang): array
    {
        return $this->repository->forEntity($entityType, $entityId, $idLang, false);
    }
}
