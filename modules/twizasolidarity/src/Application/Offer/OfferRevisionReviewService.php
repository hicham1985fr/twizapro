<?php
/**
 * TWIZA Solidarity — TWIZA decides, and the decision is one transaction.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT MUST BE IMPOSSIBLE TO HAVE A REVISION MARKED APPROVED WHOSE TERMS  │
 * │  NEVER REACHED THE OFFER — OR AN OFFER CARRYING PROMOTED TERMS WHOSE   │
 * │  REVISION IS STILL SUBMITTED.                                          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE ORDER, AND WHY IT IS THAT ORDER
 *
 *   1. BEGIN
 *   2. lock the REVISION      — it is what the reviewer named
 *   3. lock the OFFER         — it is what the revision points at
 *   4. re-read both under the locks; nothing read before them counts
 *   5. recompute the base fingerprint FROM THE LOCKED OFFER
 *   6. compare; on mismatch close as `conflict` and promote nothing
 *   7. re-validate the proposed terms server-side
 *   8. write the eight columns onto the offer
 *   9. journal the price ONLY if it actually moved
 *  10. close the revision, guarded by its expected status
 *  11. COMMIT — or ROLLBACK everything
 *
 * Revision before offer, always, in every writer that touches both. Two
 * reviewers taking the locks in opposite orders would deadlock at best and
 * interleave at worst (ADR-059).
 *
 * WHY THE FINGERPRINT IS RECOMPUTED INSIDE THE LOCK
 *
 * A check made before the lock proves the offer was unchanged at some moment
 * that has already passed. Between that read and the write, a back-office edit
 * can land. The only reading that can justify a promotion is one taken from the
 * row the promotion is about to overwrite, while it is held (ADR-216, ADR-218).
 *
 * WHAT A REVIEW NEVER DOES
 *
 * It never sets `eligibility_status`, never sets `active`, never touches
 * identity, never reactivates a cooperative or a product, and never writes
 * `stock_available`, a ledger movement or a publication. Approving terms is
 * agreeing a price and a lead time; whether the offer can supply is still
 * `OfferSupplyEligibility`'s answer, unchanged since SSP-3A (ADR-212).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Offer;

use Twiza\Solidarity\Domain\Offer\OfferRevisionStatus;
use Twiza\Solidarity\Domain\Offer\OfferRevisionValidator;
use Twiza\Solidarity\Domain\Offer\OfferTermsFingerprint;
use Twiza\Solidarity\Domain\Offer\OfferValidator;
use Twiza\Solidarity\Domain\Offer\RevisionReviewOutcome;
use Twiza\Solidarity\Infrastructure\Persistence\OfferPromotionRepository;
use Twiza\Solidarity\Infrastructure\Persistence\OfferRevisionRepository;

final class OfferRevisionReviewService
{
    /** @var OfferPromotionRepository */
    private $promotion;

    /** @var OfferRevisionRepository */
    private $revisions;

    public function __construct(
        ?OfferPromotionRepository $promotion = null,
        ?OfferRevisionRepository $revisions = null
    ) {
        $this->promotion = $promotion ?: new OfferPromotionRepository();
        $this->revisions = $revisions ?: new OfferRevisionRepository();
    }

    /* ═══════════════════════════ Decisions ═══════════════════════════ */

    /**
     * Approve a submitted revision and promote its terms, or refuse.
     *
     * @return array{outcome: string, reason: string, errors: string[],
     *               id_revision: int, price_changed: bool,
     *               decided_by: int, decided_at: string}
     */
    public function approve(int $idRevision, int $idEmployee, string $note = ''): array
    {
        if ($idEmployee <= 0) {
            /* No transaction is opened. A decision with nobody behind it is
               the one thing this record exists to make impossible. */
            return $this->refuse(RevisionReviewOutcome::FAILED,
                RevisionReviewOutcome::REASON_NO_EMPLOYEE, $idRevision);
        }

        $this->promotion->begin();

        try {
            $loaded = $this->loadUnderLock($idRevision);

            if ($loaded['outcome'] !== null) {
                $this->promotion->rollback();

                return $loaded['result'];
            }

            $revision = $loaded['revision'];
            $offer = $loaded['offer'];

            /* ── The staleness question, asked of the LOCKED offer ──────── */

            $current = OfferTermsFingerprint::of(OfferTermsFingerprint::extract($offer));

            if (!OfferTermsFingerprint::matches((string) $revision['base_fingerprint'], $current)) {
                /* NOT an error, and not a merge. TWIZA changed the offer after
                   the cooperative based this proposal on it; the proposal is
                   closed and the offer is left exactly as it is. */
                $closed = $this->promotion->recordDecision(
                    $idRevision,
                    OfferRevisionStatus::SUBMITTED,
                    OfferRevisionStatus::CONFLICT,
                    $idEmployee,
                    $this->conflictReason($revision, $offer)
                );

                if (!$closed) {
                    $this->promotion->rollback();

                    return $this->refuse(RevisionReviewOutcome::ALREADY_DECIDED,
                        RevisionReviewOutcome::REASON_NOT_SUBMITTED, $idRevision);
                }

                $this->promotion->commit();

                return $this->decided(RevisionReviewOutcome::CONFLICT,
                    RevisionReviewOutcome::REASON_STALE_BASE, $idRevision, $idEmployee, false);
            }

            /* ── The terms must still be valid on their own ─────────────── */

            $errors = OfferRevisionValidator::validate($revision);

            /* `Profils Twiza.xlsx` — volume pricing may not go below the figure
               the producer accepted. Asked HERE because this is the path that
               writes the price onto the offer; the submission path asks the
               same question earlier so a cooperative is told before it waits. */
            $belowFloor = OfferRevisionValidator::refuseBelowFloor($revision, $offer);

            if ($belowFloor !== '') {
                $errors[] = $belowFloor;
            }

            if ($errors !== []) {
                $this->promotion->rollback();

                return $this->refuse(RevisionReviewOutcome::FAILED,
                    RevisionReviewOutcome::REASON_TERMS_INVALID, $idRevision, $errors);
            }

            /* ── Promote. Eight columns, from the revision row itself ───── */

            if (!$this->promotion->promoteTerms((int) $offer['id_ts_cooperative_product_offer'], $revision)) {
                $this->promotion->rollback();

                return $this->refuse(RevisionReviewOutcome::FAILED,
                    RevisionReviewOutcome::REASON_WRITE_FAILED, $idRevision);
            }

            /* ── The price journal, only when the price actually moved ──── */

            $oldPrice = OfferValidator::formatPrice($offer['purchase_price']);
            $newPrice = OfferValidator::formatPrice($revision['purchase_price']);
            $priceChanged = $oldPrice !== $newPrice;

            if ($priceChanged) {
                $journalled = $this->promotion->appendPriceHistory(
                    (int) $offer['id_ts_cooperative_product_offer'],
                    $oldPrice,
                    $newPrice,
                    (string) $offer['currency_iso'],
                    $idEmployee,
                    $idRevision,
                    $note === '' ? 'Approved cooperative revision ' . (string) $revision['code'] : $note
                );

                if (!$journalled) {
                    $this->promotion->rollback();

                    return $this->refuse(RevisionReviewOutcome::FAILED,
                        RevisionReviewOutcome::REASON_WRITE_FAILED, $idRevision);
                }
            }

            /* ── Close the revision, guarded by the status we locked on ─── */

            $closed = $this->promotion->recordDecision(
                $idRevision,
                OfferRevisionStatus::SUBMITTED,
                OfferRevisionStatus::APPROVED,
                $idEmployee,
                $note
            );

            if (!$closed) {
                /* Somebody decided it between our lock and this statement.
                   Everything above is rolled back, including the promotion —
                   which is the whole reason it is one transaction. */
                $this->promotion->rollback();

                return $this->refuse(RevisionReviewOutcome::ALREADY_DECIDED,
                    RevisionReviewOutcome::REASON_NOT_SUBMITTED, $idRevision);
            }

            $this->promotion->commit();

            return $this->decided(RevisionReviewOutcome::APPROVED, '',
                $idRevision, $idEmployee, $priceChanged);
        } catch (\Throwable $e) {
            $this->promotion->rollback();

            return $this->refuse(RevisionReviewOutcome::FAILED,
                RevisionReviewOutcome::REASON_WRITE_FAILED, $idRevision);
        }
    }

    /**
     * Reject a submitted revision. The offer is not touched at all.
     *
     * A reason is required and may not be blank: a rejection is what the
     * cooperative reads, and "no" without a sentence is a support ticket.
     *
     * @return array{outcome: string, reason: string, errors: string[],
     *               id_revision: int, price_changed: bool,
     *               decided_by: int, decided_at: string}
     */
    public function reject(int $idRevision, int $idEmployee, string $reason): array
    {
        if ($idEmployee <= 0) {
            return $this->refuse(RevisionReviewOutcome::FAILED,
                RevisionReviewOutcome::REASON_NO_EMPLOYEE, $idRevision);
        }

        $reason = trim($reason);

        if ($reason === '') {
            return $this->refuse(RevisionReviewOutcome::FAILED,
                RevisionReviewOutcome::REASON_REASON_REQUIRED, $idRevision);
        }

        $this->promotion->begin();

        try {
            $loaded = $this->loadUnderLock($idRevision);

            if ($loaded['outcome'] !== null) {
                $this->promotion->rollback();

                return $loaded['result'];
            }

            /* No fingerprint check: a rejection changes nothing, so a moved
               base cannot make it unsafe. Refusing a stale revision as a
               conflict instead would take the decision away from the reviewer
               who has already read it and said no. */

            $closed = $this->promotion->recordDecision(
                $idRevision,
                OfferRevisionStatus::SUBMITTED,
                OfferRevisionStatus::REJECTED,
                $idEmployee,
                $reason
            );

            if (!$closed) {
                $this->promotion->rollback();

                return $this->refuse(RevisionReviewOutcome::ALREADY_DECIDED,
                    RevisionReviewOutcome::REASON_NOT_SUBMITTED, $idRevision);
            }

            $this->promotion->commit();

            return $this->decided(RevisionReviewOutcome::REJECTED, '',
                $idRevision, $idEmployee, false);
        } catch (\Throwable $e) {
            $this->promotion->rollback();

            return $this->refuse(RevisionReviewOutcome::FAILED,
                RevisionReviewOutcome::REASON_WRITE_FAILED, $idRevision);
        }
    }

    /* ═══════════════════════════ Reading ═══════════════════════════ */

    /**
     * Everything a reviewer needs, with current and proposed kept apart.
     *
     * The diff is COMPUTED here, from the offer and the revision. It is never
     * stored: a stored diff is a third copy of the truth that goes stale the
     * moment either side moves.
     *
     * @return array<string, mixed>|null
     */
    public function reviewView(int $idRevision): ?array
    {
        $revision = $this->promotion->findRevision($idRevision);

        if ($revision === null) {
            return null;
        }

        /* Read through the REVISION's own cooperative, so a row whose two
           tenants disagree produces nothing to review rather than a screen
           that quietly picks one of them. */
        $offer = $this->revisions->findBaseOffer(
            (int) $revision['id_ts_cooperative'],
            (int) $revision['id_ts_cooperative_product_offer']);

        if ($offer === null) {
            return null;
        }

        $current = OfferTermsFingerprint::extract($offer);
        $proposed = OfferTermsFingerprint::extract($revision);
        $diff = [];

        foreach (OfferTermsFingerprint::fields() as $field) {
            $changed = OfferTermsFingerprint::of([$field => $current[$field]])
                !== OfferTermsFingerprint::of([$field => $proposed[$field]]);

            $diff[] = [
                'field' => $field,
                'current' => $current[$field],
                'proposed' => $proposed[$field],
                'changed' => $changed,
            ];
        }

        $stale = !OfferTermsFingerprint::matches(
            (string) $revision['base_fingerprint'],
            OfferTermsFingerprint::of($current));

        return [
            'revision' => $revision,
            'offer' => $offer,
            'diff' => $diff,
            'changed_count' => count(array_filter($diff, static function (array $d): bool {
                return $d['changed'];
            })),

            /* An UNLOCKED reading, for the screen only. The decision recomputes
               it under the lock and may disagree — which is correct: this one
               is a warning, that one is the ruling. */
            'base_moved' => $stale,
            'reviewable' => (string) $revision['revision_status'] === OfferRevisionStatus::SUBMITTED,
        ];
    }

    /* ═══════════════════════════ Internals ═══════════════════════════ */

    /**
     * Both rows, locked, re-read and re-checked. Nothing read earlier counts.
     *
     * @return array{outcome: string|null, result: array<string, mixed>,
     *               revision: array<string, mixed>, offer: array<string, mixed>}
     */
    private function loadUnderLock(int $idRevision): array
    {
        $none = ['revision' => [], 'offer' => []];

        $revision = $this->promotion->lockRevision($idRevision);

        if ($revision === null) {
            return array_merge($none, [
                'outcome' => RevisionReviewOutcome::FAILED,
                'result' => $this->refuse(RevisionReviewOutcome::FAILED,
                    RevisionReviewOutcome::REASON_NOT_FOUND, $idRevision, [], false),
            ]);
        }

        $status = (string) $revision['revision_status'];

        if ($status !== OfferRevisionStatus::SUBMITTED) {
            /* Already decided, or never submitted. The two are told apart so a
               reviewer who lost a race reads something different from one who
               opened a draft. Neither writes anything. */
            $outcome = OfferRevisionStatus::isTerminal($status)
                ? RevisionReviewOutcome::ALREADY_DECIDED
                : RevisionReviewOutcome::INVALID_STATE;

            return array_merge($none, [
                'outcome' => $outcome,
                'result' => [
                    'outcome' => $outcome,
                    'reason' => RevisionReviewOutcome::REASON_NOT_SUBMITTED,
                    'errors' => [],
                    'id_revision' => $idRevision,
                    'price_changed' => false,

                    /* The FIRST decision, returned unchanged. A replay reads
                       who decided and when; it never rewrites them. */
                    'decided_by' => (int) ($revision['decided_by_employee'] ?? 0),
                    'decided_at' => (string) ($revision['decided_at'] ?? ''),
                ],
            ]);
        }

        $offer = $this->promotion->lockOffer((int) $revision['id_ts_cooperative_product_offer']);

        if ($offer === null) {
            return array_merge($none, [
                'outcome' => RevisionReviewOutcome::FAILED,
                'result' => $this->refuse(RevisionReviewOutcome::FAILED,
                    RevisionReviewOutcome::REASON_OFFER_MISSING, $idRevision, [], false),
            ]);
        }

        /* The revision's cooperative and the offer's must agree. They are
           written from one source in SSP-3B and a diagnostic watches them, but
           a promotion is the wrong place to assume that held. */
        if ((int) $offer['id_ts_cooperative'] !== (int) $revision['id_ts_cooperative']) {
            return array_merge($none, [
                'outcome' => RevisionReviewOutcome::FAILED,
                'result' => $this->refuse(RevisionReviewOutcome::FAILED,
                    RevisionReviewOutcome::REASON_OWNERSHIP, $idRevision, [], false),
            ]);
        }

        return ['outcome' => null, 'result' => [], 'revision' => $revision, 'offer' => $offer];
    }

    /** A sentence naming what moved, stored on the conflicted revision. */
    private function conflictReason(array $revision, array $offer): string
    {
        $changed = [];
        $current = OfferTermsFingerprint::extract($offer);
        $proposedBase = OfferTermsFingerprint::fields();

        foreach ($proposedBase as $field) {
            /* What the offer says now, against what the revision proposed —
               the closest thing to "what moved" that survives without storing
               the old terms, which D9 declined to do. */
            if (OfferTermsFingerprint::of([$field => $current[$field]])
                !== OfferTermsFingerprint::of([$field => $revision[$field] ?? null])) {
                $changed[] = $field;
            }
        }

        return 'The approved offer changed after this proposal was created'
            . ($changed === [] ? '.' : ' (' . implode(', ', $changed) . ').')
            . ' A new proposal is needed.';
    }

    /**
     * @param string[] $errors
     *
     * @return array{outcome: string, reason: string, errors: string[],
     *               id_revision: int, price_changed: bool,
     *               decided_by: int, decided_at: string}
     */
    private function refuse(
        string $outcome,
        string $reason,
        int $idRevision,
        array $errors = [],
        bool $unused = true
    ): array {
        return [
            'outcome' => $outcome,
            'reason' => $reason,
            'errors' => $errors,
            'id_revision' => $idRevision,
            'price_changed' => false,
            'decided_by' => 0,
            'decided_at' => '',
        ];
    }

    /**
     * @return array{outcome: string, reason: string, errors: string[],
     *               id_revision: int, price_changed: bool,
     *               decided_by: int, decided_at: string}
     */
    private function decided(
        string $outcome,
        string $reason,
        int $idRevision,
        int $idEmployee,
        bool $priceChanged
    ): array {
        return [
            'outcome' => $outcome,
            'reason' => $reason,
            'errors' => [],
            'id_revision' => $idRevision,
            'price_changed' => $priceChanged,
            'decided_by' => $idEmployee,
            'decided_at' => date('Y-m-d H:i:s'),
        ];
    }
}
