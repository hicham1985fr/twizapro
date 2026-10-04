<?php
/**
 * TWIZA Badges — who stood behind a claim, on what basis, and until when.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE BASIS IS REQUIRED AND THE EVIDENCE IS A POINTER.                  │
 * │                                                                        │
 * │  « On what basis » is the whole record: a certificate number, a visit  │
 * │  on a date, a document in a file. An approval with an empty basis is   │
 * │  a signature on a blank page, so it is refused.                        │
 * │                                                                        │
 * │  The evidence itself never comes in here. A scan of a certificate      │
 * │  carries names, addresses and signatures that belong to the            │
 * │  cooperative, not in a marketplace table that a display query joins.   │
 * │  The row says WHERE the evidence is; a person with the right to see it │
 * │  goes and looks.                                                       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * A COOPERATIVE CANNOT REACH THIS SERVICE. Self-attestation is the failure
 * mode the whole design is built against, and it is prevented by an
 * employee id being the only thing this accepts — there is no cooperative
 * path in, not a guarded one.
 *
 * WITHDRAWAL NEEDS A REASON AND KEEPS THE ROW. « It was verified and then it
 * was not » is the sentence an audit is looking for.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Badges\Application;

use Twiza\Badges\Extension\Providers;
use Twiza\Badges\Domain\BadgeSemantics;
use Twiza\Badges\Infrastructure\BadgeRepository;

final class BadgeAttestationService
{
    /** @var BadgeRepository */
    private $repository;

    public function __construct(?BadgeRepository $repository = null)
    {
        $this->repository = $repository ?: new BadgeRepository();
    }

    /**
     * Why this claim cannot be approved — or '' when it can.
     */
    public function refuseApproval(
        int $idAssignment,
        string $basis,
        ?string $expiresAt,
        int $employee,
        string $evidenceReference = '',
        bool $renewing = false
    ): string {
        if ($employee < 1) {
            return 'A verification records the employee who made it.';
        }

        $assignment = $this->repository->assignmentById($idAssignment);

        if ($assignment === null) {
            return 'That assignment no longer exists.';
        }

        $badge = $this->repository->byId((int) $assignment['id_ts_badge']);

        if ($badge === null) {
            return 'That badge no longer exists.';
        }

        /* A descriptive badge does not take one. Allowing it would create a
           verification record for something nobody verified, and the next
           person to read the table would have no way to tell the two apart. */
        if (!BadgeSemantics::requiresAttestation((string) $badge['semantics'])) {
            return 'That badge describes something rather than claiming it, so there is'
                . ' nothing to verify.';
        }

        if (trim($basis) === '') {
            return 'Say what this verification rests on.';
        }

        /* ADR-327 §2 — a claim rests on a certificate: its number, and the
           date it ends. Every claim expires. Checked on a new verification
           and on a renewal alike; verifications recorded before this rule
           keep what they had. */
        if (trim($evidenceReference) === '') {
            return 'Give the certificate number or reference.';
        }

        if ($expiresAt === null || trim($expiresAt) === '') {
            return 'A claim ends on a date: give the date the certificate expires.';
        }

        $live = $this->repository->liveAttestationFor($idAssignment);

        if (!$renewing && $live !== null) {
            return 'This one is already verified. Renew it, or withdraw it first.';
        }

        if ($renewing && $live === null) {
            return 'There is no verification to renew. Verify it instead.';
        }

        if ($renewing && (string) ($live['expires_at'] ?? '') !== ''
            && $expiresAt <= (string) $live['expires_at']) {
            return 'A renewal must end later than the certificate it replaces.';
        }

        /* F1 — a badge that says WHO MADE the object needs a maker on
           record. Placed here rather than in the screen because an
           attestation is the only thing that makes a claim visible, so
           this is the one door (ADR-291). */
        $unbacked = Providers::refuseMakerClaim(
            $badge, (string) $assignment['entity_type'], (int) $assignment['entity_id']);

        if ($unbacked !== '') {
            return $unbacked;
        }

        if ($expiresAt !== null && $expiresAt !== ''
            && $expiresAt <= date('Y-m-d H:i:s')) {
            return 'That expiry date has already passed.';
        }

        return '';
    }

    /** @return array{ok: bool, message: string, id?: int} */
    public function approve(
        int $idAssignment,
        string $basis,
        string $evidenceReference,
        ?string $expiresAt,
        int $employee
    ): array {
        $why = $this->refuseApproval($idAssignment, $basis, $expiresAt, $employee, $evidenceReference);

        if ($why !== '') {
            return ['ok' => false, 'message' => $why];
        }

        $id = $this->repository->approve(
            $idAssignment,
            mb_substr(trim($basis), 0, 255),
            mb_substr(trim($evidenceReference), 0, 128),
            $expiresAt,
            $employee
        );

        /* Anything read before this write is now a lie. */
        BadgeDisplayService::forget();

        if ($id < 1) {
            return ['ok' => false, 'message' => 'The verification could not be written.'];
        }

        return ['ok' => true, 'id' => $id, 'message' => 'Verified, and visible to customers now.'];
    }

    /**
     * ADR-327 §2 — the certificate was renewed. The verification it
     * replaces is withdrawn with the reason saying so, and the new one is
     * written, in one transaction: the badge never stops showing between the
     * two, and the history keeps both certificates.
     *
     * @return array{ok: bool, message: string, id?: int}
     */
    public function renew(
        int $idAssignment,
        string $basis,
        string $evidenceReference,
        ?string $expiresAt,
        int $employee
    ): array {
        $why = $this->refuseApproval($idAssignment, $basis, $expiresAt, $employee, $evidenceReference, true);

        if ($why !== '') {
            return ['ok' => false, 'message' => $why];
        }

        $live = $this->repository->liveAttestationFor($idAssignment);
        $id = $this->repository->renew(
            (int) $live['id_ts_badge_attestation'],
            mb_substr('Renewed: ' . trim($evidenceReference) . ' until ' . substr((string) $expiresAt, 0, 10), 0, 255),
            $idAssignment,
            mb_substr(trim($basis), 0, 255),
            mb_substr(trim($evidenceReference), 0, 128),
            (string) $expiresAt,
            $employee
        );

        /* Anything read before this write is now a lie. */
        BadgeDisplayService::forget();

        if ($id < 1) {
            return ['ok' => false, 'message' => 'The renewal could not be written; nothing changed.'];
        }

        return ['ok' => true, 'id' => $id, 'message' => 'Renewed. The new certificate is on record and the badge keeps showing.'];
    }

    /** @return array{ok: bool, message: string} */
    public function withdraw(int $idAssignment, string $reason, int $employee): array
    {
        if ($employee < 1) {
            return ['ok' => false, 'message' => 'A withdrawal records who made it.'];
        }

        if (trim($reason) === '') {
            return ['ok' => false, 'message' => 'Say why the verification is being withdrawn.'];
        }

        $live = $this->repository->liveAttestationFor($idAssignment);

        if ($live === null) {
            return ['ok' => false, 'message' => 'There is no live verification to withdraw.'];
        }

        $ok = $this->repository->withdraw(
            (int) $live['id_ts_badge_attestation'],
            mb_substr(trim($reason), 0, 255),
            $employee
        );

        /* Anything read before this write is now a lie. */
        BadgeDisplayService::forget();

        if (!$ok) {
            return ['ok' => false, 'message' => 'The withdrawal could not be written.'];
        }

        return [
            'ok' => true,
            'message' => 'Withdrawn. The badge has stopped showing and the record stays.',
        ];
    }

    /** @return array<string, mixed>|null */
    public function live(int $idAssignment): ?array
    {
        return $this->repository->liveAttestationFor($idAssignment);
    }

    /** @return array<int, array<string, mixed>> */
    public function history(int $idAssignment): array
    {
        return $this->repository->attestationHistoryFor($idAssignment);
    }
}
