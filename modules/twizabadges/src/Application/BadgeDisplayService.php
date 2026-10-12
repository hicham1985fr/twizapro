<?php
/**
 * TWIZA Badges — the badges a customer actually sees, in their language.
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

namespace Twiza\Badges\Application;

use Twiza\Badges\Extension\Providers;
use Twiza\Badges\Domain\BadgeEntityType;
use Twiza\Badges\Domain\BadgeExpiry;
use Twiza\Badges\Domain\BadgeIcon;
use Twiza\Badges\Domain\BadgePublication;
use Twiza\Badges\Domain\BadgeSemantics;
use Twiza\Badges\Domain\BadgeTone;
use Twiza\Badges\Infrastructure\BadgeRepository;

final class BadgeDisplayService
{
    /**
     * What this request has already read, as {type:lang => {id => badges}}.
     *
     * STATIC, AND THAT IS THE POINT: the presentation hooks build a new
     * service on every call, so an instance field would cache nothing. A PHP
     * request ends and the process forgets, which is the only invalidation a
     * page needs — and the reason this must never be used to cache anything
     * a WRITE could invalidate mid-request. It caches what a customer sees,
     * on a page that is already being drawn.
     *
     * @var array<string, array<int, array<int, array<string, mixed>>>>
     */
    private static $cache = [];

    /** @var BadgeRepository */
    private $repository;

    /**
     * How many pills a PRODUCT CARD may draw.
     *
     * The CPS asks for it (T10: « Maximum 1–2 badges marketing ») and a card
     * makes the reason obvious: more pills wrap onto a second line, push the
     * price down and turn a signal into wallpaper. The FULL PAGE draws them
     * all, because someone reading a product sheet has asked for detail.
     *
     * TWO, and the theme drops the second where it would not fit whole.
     * It was one: in French « D’une coopérative partenaire » (204px) beside
     * « Série limitée » (109px) is wider than a card, and the second pill was
     * clipped mid-word. The rug types (2026-09-29) brought pills short enough
     * to pair — « Hanbel » « Tissé » — so the card takes two again, and
     * badgeFit() in the theme’s custom.4.js hides a second pill per card and
     * per width when it would overflow. The stylesheet’s nth-child guard says
     * the same number, and test 971 holds them to it.
     *
     * The number lives HERE rather than in a template: four surfaces include
     * the same partial, and a limit written in one of them is a limit the
     * other three do not have.
     *
     * ONE again (owner, 2026-10-12, Marketplace step 1 « as on Etsy »): an
     * Etsy card carries a single badge — « Bestseller », « Star seller » —
     * and the image does the rest. The first in the catalogue's order wins.
     */
    public const CARD_MAX = 1;

    /**
     * The first CARD_MAX badges, in the catalogue's own order.
     *
     * The order is already deterministic before it arrives: the repository
     * sorts by `position` then `id_ts_badge`. That matters more than it looks
     * — every badge currently carries position 0, so without the id tiebreak
     * « the first one » would be whatever the database felt like returning,
     * and the card would quietly change between two page loads.
     *
     * @param array<int, array<string, mixed>> $badges
     *
     * @return array<int, array<string, mixed>>
     */
    public function forCard(array $badges): array
    {
        /* A badge hanging on the photo as a medal is not said twice on the
           same card: the pill goes to the next one (owner, 2026-10-12). */
        $medals = array_column($this->medals($badges), 'id_badge');

        return array_slice(array_values(array_filter($badges, static function ($b) use ($medals) {
            return !in_array((int) ($b['id_badge'] ?? 0), $medals, true);
        })), 0, self::CARD_MAX);
    }

    /**
     * How many medals hang on one product's photo (owner, 2026-10-12: « two
     * at most »). The same number on the product page and on a card.
     */
    public const MEDAL_MAX = 2;

    /**
     * The badges that hang on the photo as medals: issued by an institution,
     * and — since only a claim can be one, and only a published claim
     * arrives here — verified by TWIZA. The first MEDAL_MAX, in the
     * catalogue's own order, the same order as every other surface.
     *
     * @param array<int, array<string, mixed>> $badges as `forEntity()` returns them
     *
     * @return array<int, array<string, mixed>>
     */
    public function medals(array $badges): array
    {
        return array_slice(array_values(array_filter($badges, static function ($b) {
            return !empty($b['institutional']) && !empty($b['is_verified_claim']) && trim((string) ($b['institution'] ?? '')) !== '';
        })), 0, self::MEDAL_MAX);
    }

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

        $bucket = $entityType . ':' . $idLang;
        $wanted = [];
        $out = [];

        foreach ($entityIds as $entityId) {
            $entityId = (int) $entityId;

            if ($entityId < 1) {
                continue;
            }

            if (array_key_exists($entityId, self::$cache[$bucket] ?? [])) {
                $out[$entityId] = self::$cache[$bucket][$entityId];

                continue;
            }

            $wanted[$entityId] = $entityId;
        }

        if ($wanted === []) {
            return $out;
        }

        /* Every id asked for gets an answer in the cache, including the empty
           one. A product with no badges is the common case, and leaving it
           out would send the next caller back to the database for it — which
           is the N+1 this method exists to prevent, arriving by the back
           door. */
        foreach ($wanted as $entityId) {
            self::$cache[$bucket][$entityId] = [];
            $out[$entityId] = [];
        }

        /* STAMPED PER GROUP. The repository answers with a MAP of entity
           id to rows, and handing that whole map to `stamp()` — which reads
           a flat list — makes it stamp the groups instead of the rows. Every
           badge then failed the `published` test and four surfaces rendered
           nothing at all, silently. Caught by fetching the real pages. */
        /* F6 — a badge that states WHO MADE the object is not drawn on a
           product whose supplier has DECLARED it makes nothing and named
           nobody in its place. One batched query for the page, never one per
           card: that is the N+1 this method exists to prevent.

           Measured 2026-09-27, it suppresses 5 of the 38 « من تعاونية شريكة »
           assignments — the reseller's, « Eau de Parfum Sauvage » among them —
           and leaves every other badge on every other product alone. */
        $mayDrawMaker = $entityType === BadgeEntityType::PRODUCT
            ? Providers::mayDrawMakerBadges($wanted)
            : [];

        foreach ($this->repository->forEntities($entityType, $wanted, $idLang) as $id => $rows) {
            foreach ($this->stamp($rows) as $row) {
                if (empty($row['published'])) {
                    continue;
                }

                /* The supplier contradicts what this badge says. */
                if (!empty($row['asserts_maker'])
                    && ($mayDrawMaker[(int) $id] ?? true) === false) {
                    continue;
                }

                $presented = $this->present($row);

                self::$cache[$bucket][(int) $id][] = $presented;
                $out[(int) $id][] = $presented;
            }
        }

        return $out;
    }

    /**
     * Load a whole page's worth of badges before anything asks for one.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  THE LISTING HOOK FIRES ONCE PER PRODUCT, WHICH IS TOO LATE.     │
     * │                                                                  │
     * │  `actionPresentProductListing` hands over one product at a time, │
     * │  so a category page of twelve would be twelve queries — the      │
     * │  exact shape `forEntities()` was written to avoid, rebuilt by    │
     * │  the hook that calls it.                                         │
     * │                                                                  │
     * │  `actionProductSearchProviderRunQueryAfter` fires BEFORE any of  │
     * │  them, holding the whole result set. One call here and the       │
     * │  twelve that follow are answered from memory.                    │
     * │                                                                  │
     * │  Priming is an optimisation and never a requirement: a surface   │
     * │  that does not prime still gets the right badges, one query at   │
     * │  a time. Nothing reads differently because of it.                │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * @param array<int, int> $entityIds
     */
    public function prime(string $entityType, array $entityIds, int $idLang): void
    {
        $this->forEntities($entityType, $entityIds, $idLang);
    }

    /**
     * Forget everything read so far.
     *
     * For a probe or a long-running CLI that writes a badge and then reads it
     * back. A web request ends and the process dies, which is the only
     * invalidation a page ever needs.
     */
    public static function forget(): void
    {
        self::$cache = [];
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
            /* ADR-327 §2 — where a verified claim stands against its end date. */
            $live = $attestation !== null && (string) ($row['withdrawn_at'] ?? '') === '';
            $row['expiry_state'] = $live ? BadgeExpiry::state($row['expires_at'] ?? null, $now) : BadgeExpiry::NONE;
            $row['days_left'] = $live ? BadgeExpiry::daysLeft($row['expires_at'] ?? null, $now) : null;
            $row['needs_renewal'] = BadgeExpiry::needsRenewal($row['expiry_state']);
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
            /* ADR-327 §2 — a partner sees its certificate's end coming. */
            $badge['expires_on'] = $row['expiry_state'] === BadgeExpiry::NONE ? '' : substr((string) $row['expires_at'], 0, 10);
            $badge['expiry_state'] = (string) $row['expiry_state'];
            $badge['days_left'] = $row['days_left'];
            $badge['needs_renewal'] = (bool) $row['needs_renewal'];

            /* ── A PILL DOES NOT WEAR ITS COLOUR UNTIL IT IS REAL ──
               This is the ONE method that returns badges nobody has
               published, and the first version returned them wearing their
               own tone. « تعاونية موثَّقة » then sat in verified green beside
               the words « in انتظار التحقّق », and a screenshot of that pill
               is indistinguishable from a granted verification. The words
               were right and the colour was lying.

               Neutral until published, and the state beside it says why. */
            $badge['tone_class'] = BadgeTone::cssModifierWhen(
                (string) $row['display_tone'], $badge['published']);
            /* And the shape waits with it: a check mark beside a badge
               nobody verified asserts a verification in a glyph, where it is
               harder to notice and impossible to translate away. */
            $badge['icon_class'] = BadgeIcon::cssModifierWhen(
                (string) $row['display_icon'], $badge['published']);
            $badge['pending_class'] = $badge['published'] ? '' : 'tw-badge--pending';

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
            /* The CLASS the theme draws, never the key the database holds —
               and '' when there is nothing to draw, so a template needs no
               opinion about what an empty icon means. */
            'icon_class' => BadgeIcon::cssModifier((string) $row['display_icon']),
            /* Already the answer, so no template ever has to work it out. */
            'is_verified_claim' => BadgeSemantics::requiresAttestation($semantics),
            /* 2026-10-12 — issued by an institution: a medal on the photo,
               the institution's short name on it (`medals()`). */
            'institutional' => !empty($row['institutional']) && BadgeSemantics::requiresAttestation($semantics),
            'institution' => (string) ($row['institution'] ?? ''),
        ];
    }
}
