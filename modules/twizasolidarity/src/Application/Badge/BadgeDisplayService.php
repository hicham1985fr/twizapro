<?php
/**
 * TWIZA Solidarity — the badges a customer actually sees, in their language.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NOTHING IS INHERITED. NOT ONE STEP.                                   │
 * │                                                                        │
 * │  A product shows the badges assigned TO THAT PRODUCT. Not its          │
 * │  category's — « منتجات موسمية » on a category is a statement about the │
 * │  category, and repeated on a jar it becomes a statement about the jar  │
 * │  that nobody checked. Not its cooperative's either, and that one is    │
 * │  worse: the cooperative is a supplier TWIZA pays fairly and shows      │
 * │  openly, not the seller, so its verification is not the product's      │
 * │  property — and a product here can have TWO cooperatives, which would  │
 * │  make one badge wrong whichever it picked.                             │
 * │                                                                        │
 * │  This service takes an entity type and an id and asks about exactly    │
 * │  that. It has no method that walks upward, and a test reads the file   │
 * │  to make sure none appears.                                            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * AND IT PRESENTS RATHER THAN RETURNING ROWS. A template that received the
 * raw row would be one `{if $badge.semantics == 'claim'}` away from being a
 * fifth place that decides what publishes. It receives a name, a description,
 * a class and a boolean that is already the answer.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Badge;

use Twiza\Solidarity\Domain\Badge\BadgeEntityType;
use Twiza\Solidarity\Domain\Badge\BadgePublication;
use Twiza\Solidarity\Domain\Badge\BadgeSemantics;
use Twiza\Solidarity\Domain\Badge\BadgeTone;
use Twiza\Solidarity\Infrastructure\Persistence\BadgeRepository;

final class BadgeDisplayService
{
    /** @var BadgeRepository */
    private $repository;

    public function __construct(?BadgeRepository $repository = null)
    {
        $this->repository = $repository ?: new BadgeRepository();
    }

    /**
     * What one thing shows.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forEntity(string $entityType, int $entityId, int $idLang): array
    {
        return $this->forEntities($entityType, [$entityId], $idLang)[$entityId] ?? [];
    }

    /**
     * What several things show, in one query — because a category page
     * renders a dozen products and a loop of queries is how that becomes
     * somebody's performance ticket.
     *
     * @param array<int, int> $entityIds
     *
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function forEntities(string $entityType, array $entityIds, int $idLang): array
    {
        if (!BadgeEntityType::isValid($entityType)) {
            return [];
        }

        $now = date('Y-m-d H:i:s');
        $out = [];

        foreach ($this->repository->forEntities($entityType, $entityIds, $idLang) as $id => $rows) {
            foreach ($rows as $row) {
                $attestation = $row['id_ts_badge_attestation'] === null
                    ? null
                    : [
                        'withdrawn_at' => $row['withdrawn_at'],
                        'expires_at' => $row['expires_at'],
                    ];

                $published = BadgePublication::isPublished(
                    (int) $row['active'] === 1,
                    (string) $row['semantics'],
                    $attestation,
                    $now
                );

                if (!$published) {
                    continue;
                }

                $out[(int) $id][] = $this->present($row);
            }
        }

        return $out;
    }

    /**
     * Stamp rows fetched from the repository with what a customer makes of
     * them.
     *
     * ONE MAPPING, USED BY EVERY CALLER. The rows carry the attestation
     * columns flat, and turning them into the shape `BadgePublication` reads
     * is exactly the kind of three-line translation that gets copied into a
     * controller and then drifts. `BadgePublication` was always going to be
     * the only judge; this makes it the only INTERPRETER too.
     *
     * @param array<int, array<string, mixed>> $rows
     *
     * @return array<int, array<string, mixed>>
     */
    public function stamp(array $rows): array
    {
        $now = date('Y-m-d H:i:s');

        foreach ($rows as &$row) {
            $attestation = ($row['id_ts_badge_attestation'] ?? null) === null ? null : [
                'withdrawn_at' => $row['withdrawn_at'] ?? null,
                'expires_at' => $row['expires_at'] ?? null,
            ];

            $row['status'] = BadgePublication::status(
                (int) $row['active'] === 1,
                (string) $row['semantics'],
                $attestation,
                $now
            );
            $row['published'] = $row['status'] === BadgePublication::PUBLISHED;
        }
        unset($row);

        return $rows;
    }

    /**
     * The state of every badge on a thing, published or not, with the reason.
     *
     * For the admin screen and for a cooperative looking at its own page —
     * both of whom need « assigned, waiting for verification » to be a
     * visible state rather than an absence.
     *
     * @return array<int, array<string, mixed>>
     */
    public function statusOn(string $entityType, int $entityId, int $idLang): array
    {
        $out = [];

        foreach ($this->stamp($this->repository->forEntity($entityType, $entityId, $idLang, false)) as $row) {
            $badge = $this->present($row);
            $badge['id_assignment'] = (int) $row['id_ts_badge_assignment'];
            $badge['status'] = (string) $row['status'];
            $badge['published'] = (bool) $row['published'];

            $out[] = $badge;
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function present(array $row): array
    {
        $semantics = (string) $row['semantics'];

        return [
            'id_badge' => (int) $row['id_ts_badge'],
            'code' => (string) $row['code'],
            'name' => (string) ($row['name'] ?? ''),
            'description' => (string) ($row['short_description'] ?? ''),
            'tone_class' => BadgeTone::cssModifier((string) $row['display_tone']),
            'icon' => (string) $row['display_icon'],
            /* Already the answer, so no template ever has to work it out. */
            'is_verified_claim' => BadgeSemantics::requiresAttestation($semantics),
        ];
    }
}
