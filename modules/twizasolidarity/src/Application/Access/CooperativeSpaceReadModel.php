<?php
/**
 * TWIZA Solidarity — everything the cooperative space is allowed to say.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT TAKES A RESOLVED CONTEXT, NOT AN IDENTIFIER.                        │
 * │                                                                         │
 * │  `build(CooperativeContext $context)` — there is no overload that takes │
 * │  an int, so no caller can pass one that came from a request. A refused  │
 * │  context returns an empty view, not an exception and not a partial one. │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE SHAPE THE BRIEF ASKED FOR: context → scoped query → result. Never
 * request id → repository → controller checks afterwards.
 *
 * DATA MINIMISATION IS DECIDED HERE, ONCE
 *
 * The template renders what this returns and nothing else, so "what may a
 * cooperative see" is one file rather than a habit spread over markup. Every
 * field is classified in `SSP2_PRIVACY.md`; the ones that are not here are the
 * answer to that question, not an oversight.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Access;

use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerRoleRepository;
use Twiza\Solidarity\Domain\Offer\OfferLeadTime;
use Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy;
use Twiza\Solidarity\Domain\Assignment\AssignmentStatus;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Offer\OfferStatus;
use Twiza\Solidarity\Domain\Offer\OfferRevisionStatus;
use Twiza\Badges\Application\BadgeDisplayService;
use Twiza\Badges\Domain\BadgeEntityType;
use Twiza\Solidarity\Infrastructure\Badges\BadgesModule;
use Twiza\Solidarity\Domain\Offer\OfferRevisionValidator;
use Twiza\Solidarity\Domain\Offer\OfferSupplyEligibility;
use Twiza\Solidarity\Domain\Offer\OfferTermsFingerprint;
use Twiza\Solidarity\Domain\Space\SpaceSection;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeSpaceRepository;

final class CooperativeSpaceReadModel
{
    /** @var CooperativeSpaceRepository */
    private $repository;

    /** @var \Twiza\Solidarity\Application\Offer\CooperativeOfferRevisionService|null */
    private $revisions;

    /** @var \Twiza\Solidarity\Application\Proposal\CooperativeProductProposalService|null */
    private $proposals;

    /** @var \Twiza\Solidarity\Application\Shipment\CooperativeDispatchService|null */
    private $dispatches;

    /** @var \Twiza\Solidarity\Application\Inventory\CooperativeInventoryView|null */
    private $inventory;

    /** @var \Twiza\Solidarity\Application\Messaging\PartnerMessagingService|null */
    private $messaging;

    /** @var \Twiza\Solidarity\Application\Messaging\PartnerNewsService|null */
    private $news;

    /**
     * ADR-301 — profile, declarations, documents, activity. Keyed by name,
     * each null-safe like the services above.
     *
     * @var array<string, object>
     */
    private $shared;

    public function __construct(
        ?CooperativeSpaceRepository $repository = null,
        ?\Twiza\Solidarity\Application\Offer\CooperativeOfferRevisionService $revisions = null,
        ?\Twiza\Solidarity\Application\Proposal\CooperativeProductProposalService $proposals = null,
        ?\Twiza\Solidarity\Application\Shipment\CooperativeDispatchService $dispatches = null,
        ?\Twiza\Solidarity\Application\Inventory\CooperativeInventoryView $inventory = null,
        ?\Twiza\Solidarity\Application\Messaging\PartnerMessagingService $messaging = null,
        ?\Twiza\Solidarity\Application\Messaging\PartnerNewsService $news = null,
        array $shared = []
    ) {
        $this->repository = $repository ?: new CooperativeSpaceRepository();

        /* Left null in the dependency-free test suite. A view with no revision
           service shows no revision section rather than failing to render —
           the same reasoning that makes an unresolved context render a refusal
           instead of half a page. */
        $this->revisions = $revisions;

        /* SSP-5. Null in the dependency-free suite, exactly like the
           revision service: a view with no proposal service shows no
           proposal section rather than failing to render. */
        $this->proposals = $proposals;

        /* P17-D7.1. Null in the dependency-free suite for the same reason
           as the two above: a view with no dispatch service shows no
           dispatch section rather than failing to render. */
        $this->dispatches = $dispatches;

        /* P17-D8, null-safe like the three above. */
        $this->inventory = $inventory;

        /* ADR-300, null-safe like the four above: a view with no messaging
           or news service shows those sections empty rather than failing. */
        $this->messaging = $messaging;
        $this->news = $news;
        $this->shared = $shared;
    }

    /**
     * The whole read-only view, or an empty one.
     *
     * @return array<string, mixed>
     */
    public function build(
        CooperativeContext $context,
        int $idLang,
        string $section = SpaceSection::DEFAULT_SECTION,
        int $page = 1,
        int $thread = 0,
        int $statement = 0
    ): array
    {
        /* The policy decides, not this class. Asking it keeps one answer to
           "may this actor look at this", even when the answer is obvious. */
        $mayReadProfile = CooperativeAccessPolicy::mayRead(
            $context, OwnedResource::COOPERATIVE, $context->idCooperative());

        if (!$context->isGranted() || !$mayReadProfile['allowed']) {
            return self::empty();
        }

        $id = CooperativeAccessPolicy::scopeValue($context);

        if ($id < 1) {
            return self::empty();
        }

        $profile = $this->repository->profile($id, $idLang);

        if ($profile === null) {
            /* The context resolved but the cooperative is gone. Fail closed and
               say nothing rather than render half a page. */
            return self::empty();
        }

        /* ── THE SHELL ────────────────────────────────────────────────────
           Cheap, and the same whatever section is open: identity, the figures
           the overview and the navigation both need, and nothing that costs a
           row per offer.

           `offerFacts()` is one query returning the columns the eligibility
           policy declares. Counting « ready to supply » is a fact about ALL
           offers, so it cannot come from the 25 on the current page — and
           reading all of them the display way, to count, would defeat the
           pagination it sits beside. */
        $kind = (string) ($profile['partner_kind'] ?? PartnerKind::UNSPECIFIED);
        $facts = $this->repository->offerFacts($id);
        $counts = $this->offerCounts($facts);
        $stock = $this->repository->stockSummary($id);
        $team = $this->repository->teamSummary($id);
        $openRequests = $this->repository->assignedOrderLineCount($id, true);

        $view = [
            'granted' => true,
            'identity' => $this->identity($profile),
            'membership' => [
                'role' => $context->role(),
                'is_owner' => $context->isOwner(),
            ],
            'offers' => $counts + ['lines' => [], 'loaded' => false],
            'stock' => $stock,
            'team' => $team,
            'proposals' => ['total' => 0, 'open' => 0, 'lines' => [],
                'may_create' => false, 'loaded' => false],
            /* The unloaded shapes are the loaded ones with nothing in them,
               taken from the same two places that build them — a placeholder
               invented here would differ the day either changes, and the
               template would find a key missing on the very page that does
               not load it. */
            'dispatches' => ['available' => false, 'may_declare' => false,
                'rows' => [], 'count' => 0, 'quality' => [], 'loaded' => false],
            'inventory' => \Twiza\Solidarity\Application\Inventory\CooperativeInventoryView::empty()
                + ['loaded' => false],
            'orders' => ['available' => true, 'open' => $openRequests, 'lines' => [],
                'loaded' => false],
            /* Unloaded here, loaded by the overview — the same shape
               either way, so a template never finds a key missing on the
               page that does not load it. */
            'badges' => ['rows' => [], 'loaded' => false],
            'capabilities' => self::capabilities(),
            /* What this partner IS decides which sections it sees
               (SpaceSection::isForKind). The two sections of the roles
               that supply nothing load only when open, like every other. */
            'kind' => $kind,
            'supplies' => PartnerKind::supplies($kind),
            /* A revendeur or an agrégateur supplies what OTHERS make: the
               space must not call its capacity « production » nor tell it
               « you make it » (2026-09-30). */
            'intermediary' => PartnerKind::suppliesWhatOthersMake($kind),
            'referrals' => ['rows' => [], 'files' => [], 'may_send' => false, 'kinds' => [], 'loaded' => false],
            'network' => ['rows' => [], 'files' => [], 'may_send' => false, 'kinds' => [], 'loaded' => false],
            'calls' => ['rows' => [], 'may_answer' => false, 'loaded' => false],
            'selling' => ['may_view' => false, 'may_create' => false, 'link' => null, 'orders' => [], 'totals' => [], 'kit' => [], 'search' => '', 'loaded' => false],
            'workshop' => ['workshops' => [], 'verified' => null, 'floors' => [], 'may_declare' => false, 'may_floor' => false, 'may_view' => false, 'loaded' => false],
            'advances' => ['rows' => [], 'bases' => [], 'to_deduct' => '0', 'may_ask' => false, 'may_view' => false, 'loaded' => false],
            'place' => ['points' => [], 'show_money' => false, 'may_report' => false, 'counts' => [], 'restocks' => [], 'loaded' => false],

            /* ADR-300. The news is read on every page because the navigation
               shows how much of it is new — bounded: a few capped queries on
               indexed columns. Whose turn it is in a conversation is one
               grouped query. Both are what this feature is for; a badge that
               said nothing would defeat it. */
            'news' => $this->news !== null
                ? $this->news->news($context, $kind, $idLang) + ['loaded' => false]
                : ['items' => [], 'unseen' => 0, 'seen_until' => '', 'loaded' => false],
            'agenda' => ['yours' => [], 'twiza' => [], 'loaded' => false],
            'turns' => (new \Twiza\Solidarity\Infrastructure\Persistence\PartnerThreadRepository())->turnsOf($id),
            'threads' => $this->emptyThreads(),
            'profile' => ['data' => null, 'declarations' => [], 'specialities' => null, 'loaded' => false],
            'documents' => ['rows' => [], 'loaded' => false],
            'badge_requests' => ['available' => false, 'may_ask' => false, 'held' => [], 'requestable' => [], 'requests' => [], 'chosen' => null, 'loaded' => false],
            'activity' => ['rows' => [], 'loaded' => false],
            'members' => [],
            'agreement' => ['allowed' => false, 'loaded' => false],
            'money' => ['allowed' => false, 'statements' => [], 'pending' => [], 'pending_total' => '0',
                'current' => null, 'loaded' => false],
        ];

        /* ── THE ONE OPEN SECTION ─────────────────────────────────────────
           Everything below costs per row, and is paid for only by the visitor
           who asked to see it. Measured before this change: a 36-offer
           cooperative spent 83 queries and 29 ms on EVERY page load, 72 of
           those queries being two per offer for a revision and a decision
           the stock panel never showed. */
        $section = SpaceSection::normaliseFor($section, $kind);
        $total = $this->sectionTotal($section, $counts['total'], $openRequests);
        $page = SpaceSection::normalisePage((string) $page, $total);

        switch ($section) {
            case SpaceSection::OFFERS:
                $view['offers'] = $this->offerView(
                    $this->repository->offers($id, $idLang,
                        SpaceSection::PAGE_SIZE, SpaceSection::offsetFor($page)),
                    $idLang,
                    $context
                ) + ['loaded' => true];

                /* The page's own figures are the whole cooperative's, not this
                   page's — a header that said « 25 offers » on page one of two
                   would be a lie told by arithmetic. */
                $view['offers']['total'] = $counts['total'];
                $view['offers']['by_status'] = $counts['by_status'];
                $view['offers']['supply_ready'] = $counts['supply_ready'];

                /* ADR-309 — an intermediary names the maker of each offer. */
                $makers = new \Twiza\Solidarity\Application\Offer\OfferMakerService();
                $view['offers']['makers'] = $makers->offersOf($context, $idLang);
                $view['offers']['may_declare_maker'] = $makers->mayDeclare($context);
                /* ADR-321 — an agrégateur chooses the maker among ITS network's producers. */
                $view['offers']['network'] = $kind === PartnerKind::AGGREGATOR
                    ? array_values(array_filter((new \Twiza\Solidarity\Infrastructure\Persistence\PartnerNetworkRepository())->networkOf($id, $idLang),
                        static function (array $n): bool { return (string) $n['status'] === 'active'; }))
                    : [];
                break;

            case SpaceSection::PROPOSALS:
                $view['proposals'] = $this->proposalView($context) + ['loaded' => true];
                break;

            case SpaceSection::STOCK:
                $view['inventory'] = $this->inventoryView($context, $idLang) + ['loaded' => true];
                break;

            case SpaceSection::DISPATCHES:
                $view['dispatches'] = $this->dispatchView($context, $idLang) + ['loaded' => true];
                break;

            case SpaceSection::ORDERS:
                $view['orders'] = $this->orderView($context, $idLang, $page) + ['loaded' => true];
                break;

            case SpaceSection::OVERVIEW:
                /* BADGE-1. What TWIZA says about this cooperative, read-only
                   and complete — including the claims nobody has verified
                   yet. « Assigned, waiting for verification » is a state a
                   cooperative is entitled to see; hiding it would mean the
                   only honest answer to « why is my badge not on my page »
                   lived in an employee's screen. One query, paid for by the
                   visitor who opened the overview. */
                $view['badges'] = $this->badgeView($id, $idLang) + ['loaded' => true];

                /* ADR-300 — what waits on the partner and what waits on TWIZA. */
                if ($this->news !== null) {
                    $view['agenda'] = $this->news->agenda($context, $kind, $openRequests) + ['loaded' => true];
                }
                break;

            case SpaceSection::SELLING:
                /* ADR-315 — its link, the catalogue to share, and its orders as numbers. */
                $view['selling'] = (new \Twiza\Solidarity\Application\SellerLink\SellerLinkService())
                    ->view($context, $idLang) + ['loaded' => true];
                break;

            case SpaceSection::WORKSHOP:
                /* ADR-314 — the workshop TWIZA checked, its declarations, and the floor per offer. */
                $view['workshop'] = (new \Twiza\Solidarity\Application\ProductionUnit\ProductionUnitService())->view($context, $idLang) + ['loaded' => true];
                break;

            case SpaceSection::ADVANCES:
                /* ADR-312 — its advances, what it may ask against, and what is still to deduct (read). */
                $view['advances'] = (new \Twiza\Solidarity\Application\Advance\AdvanceRequestService())->view($context, $idLang) + ['loaded' => true];
                break;

            case SpaceSection::CALLS:
                /* ADR-310 — the products put out to this producer, each with ITS answer only. */
                $answers = new \Twiza\Solidarity\Application\SupplyCall\SupplyCallAnswerService();
                $view['calls'] = ['rows' => $answers->calls($context, $idLang), 'may_answer' => $answers->mayAnswer($context), 'loaded' => true];
                break;

            case SpaceSection::NETWORK:
                /* ADR-308 — the agrégateur's producers, and its producer files. */
                $files = $this->referralView($id, $idLang, $context);
                $network = (new \Twiza\Solidarity\Infrastructure\Persistence\PartnerNetworkRepository())->networkOf($id, $idLang);

                foreach ($network as &$row) {
                    $row['kind_label'] = PartnerKind::label((string) $row['partner_kind']);
                    $row['live'] = (int) $row['active'] === 1 && (int) $row['approved_offers'] > 0;
                }
                unset($row);

                $view['network'] = ['rows' => $network, 'files' => $files['files'], 'may_send' => $files['may_send'],
                    'kinds' => $files['kinds'], 'loaded' => true];
                break;

            case SpaceSection::REFERRALS:
                $view['referrals'] = $this->referralView($id, $idLang, $context) + ['loaded' => true];
                break;

            case SpaceSection::PLACE:
                $view['place'] = $this->placeView($id, $idLang, $context) + ['loaded' => true];
                break;

            case SpaceSection::AGREEMENT:
                $view['agreement'] = (isset($this->shared['money'])
                    ? $this->shared['money']->agreement($context, $idLang) : ['allowed' => false]) + ['loaded' => true];
                break;

            case SpaceSection::SETTLEMENTS:
                /* ADR-302 — owners only; an operator gets the refusal shape and
                   the page says why. A statement id from the query string names
                   a candidate; the service re-scopes it by the partner. */
                if (isset($this->shared['money'])) {
                    $view['money'] = $this->shared['money']->statements($context) + [
                        'current' => $statement > 0 ? $this->shared['money']->statement($context, $statement, $idLang) : null,
                        'loaded' => true,
                    ];
                }
                break;

            case SpaceSection::PROFILE:
                $view['profile'] = [
                    'data' => isset($this->shared['profile'])
                        ? ($this->shared['profile']->view($context, $idLang)['profile'] ?? null) : null,
                    'declarations' => isset($this->shared['declarations'])
                        ? $this->shared['declarations']->history($context) : [],
                    /* ADR-318 — what this producer makes, as TWIZA approved it. */
                    'specialities' => (new \Twiza\Solidarity\Application\Speciality\SpecialityService())->view($context, $idLang),
                    'loaded' => true,
                ];
                break;

            case SpaceSection::BADGES:
                /* 2026-10-11 — its badges, the ones it may ask for, its requests. */
                $view['badge_requests'] = (new \Twiza\Solidarity\Application\PartnerSpace\PartnerBadgeRequestService())->view($context, $idLang, 0);
                break;

            case SpaceSection::DOCUMENTS:
                $view['documents'] = ['rows' => isset($this->shared['documents'])
                    ? $this->shared['documents']->forPartner($context) : [], 'loaded' => true];
                break;

            case SpaceSection::ACTIVITY:
                $view['activity'] = ['rows' => isset($this->shared['activity'])
                    ? $this->shared['activity']->of($context) : [], 'loaded' => true];
                break;

            case SpaceSection::NOTICES:
                $view['news']['loaded'] = true;
                break;

            case SpaceSection::MESSAGES:
            case SpaceSection::REPORTS:
                $view['threads'] = $this->threadView($context, $section, $kind, $id, $idLang, $thread)
                    + ['loaded' => true];
                break;

            case SpaceSection::TEAM:
                /* ADR-301 — members see each other by name (owner, 2026-09-29). */
                $view['members'] = isset($this->shared['activity']) ? $this->shared['activity']->members($context) : [];
                break;

            default:
                /* The overview is loaded above; nothing else is shell-only
                   now. A new section that forgets its case lands here, and
                   renders empty rather than wrong. */
                break;
        }

        $view['section'] = [
            'key' => $section,
            'page' => $page,
            'last_page' => SpaceSection::lastPage($total),
            'total' => $total,
            'paginated' => SpaceSection::isPaginated($section),
        ];

        $view['nav'] = $this->nav($section, $counts['total'], $openRequests, $team, $stock, $kind, [
            /* Shown only when there is something to act on: a « 0 » beside
               « Messages » would read as « nothing to see » on a section
               that always has something to offer — a way to write. */
            SpaceSection::NOTICES => (int) $view['news']['unseen'] ?: null,
            SpaceSection::MESSAGES => $view['turns']['message']['awaiting_partner'] ?: null,
            SpaceSection::REPORTS => $view['turns']['report']['awaiting_partner'] ?: null,
        ]);

        return $view;
    }

    /**
     * The figures every section shares, from one lean query.
     *
     * @param array<int, array<string, mixed>> $facts
     *
     * @return array{total: int, by_status: array<string, int>, supply_ready: int, pending_revisions: int}
     */
    private function offerCounts(array $facts): array
    {
        $byStatus = array_fill_keys(OfferStatus::all(), 0);
        $ready = 0;

        foreach ($facts as $row) {
            $status = (string) $row['status'];

            if (array_key_exists($status, $byStatus)) {
                ++$byStatus[$status];
            }

            if (OfferSupplyEligibility::decide($row)['eligible']) {
                ++$ready;
            }
        }

        return [
            'total' => count($facts),
            'by_status' => $byStatus,
            'supply_ready' => $ready,
            /* Counted on the page that shows them. A badge is not worth a
               query per offer, and this is the honest zero until then. */
            'pending_revisions' => 0,
        ];
    }

    /**
     * How many rows the open section has in total, for its page count.
     *
     * Only sections whose total is already known are answered here. A section
     * whose count would cost its own query returns 0, which makes it a single
     * page — the list is loaded whole, exactly as before, and nothing claims a
     * total it did not measure.
     */
    private function sectionTotal(string $section, int $offers, int $openRequests): int
    {
        if ($section === SpaceSection::OFFERS) {
            return $offers;
        }

        return 0;
    }

    /**
     * The navigation, with the badges that cost nothing.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  A BADGE IS NOT WORTH A QUERY.                                     │
     * │                                                                    │
     * │  Offers, supply requests, people and stock are already counted by  │
     * │  the shell, so their badges are free. Dispatches and proposals are │
     * │  not counted anywhere cheap, and adding a COUNT for each would     │
     * │  reintroduce, one query at a time, exactly the always-load cost    │
     * │  this change removes. They carry no badge, and that is a decision  │
     * │  rather than an omission.                                          │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * @param array{total: int, owners: int, operators: int} $team
     * @param array{units: int, batches: int, locations: int} $stock
     *
     * @return array<int, array{key: string, label: string, description: string, active: bool, count: ?int}>
     */
    private function nav(string $active, int $offers, int $openRequests, array $team, array $stock, string $kind = '', array $attention = []): array
    {
        $counts = [
            SpaceSection::OFFERS => $offers,
            SpaceSection::ORDERS => $openRequests,
            SpaceSection::TEAM => (int) ($team['total'] ?? 0),
            SpaceSection::STOCK => (int) ($stock['units'] ?? 0),
        ];

        $nav = [];

        foreach (SpaceSection::routableFor($kind) as $key) {
            $nav[] = [
                'key' => $key,
                'label' => SpaceSection::labelFor($key),
                'description' => SpaceSection::descriptionFor($key),
                'group' => SpaceSection::groupFor($key),
                'active' => $key === $active,
                'count' => array_key_exists($key, $counts) ? $counts[$key] : ($attention[$key] ?? null),
            ];
        }

        return $nav;
    }


    /**
     * What this cooperative physically has at TWIZA, and what is on its way.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  `stock` (SSP-2) AND `inventory` (P17-D8) BOTH EXIST HERE.     │
     * │                                                                │
     * │  The older one is a three-number summary of the whole          │
     * │  cooperative. This one breaks the same ledger down by product  │
     * │  and by sales point and adds the in-transit column. Neither is │
     * │  a stored balance and neither can drift from the other —       │
     * │  they are two readings of the same movements.                  │
     * └────────────────────────────────────────────────────────────────┘
     *
     * @return array<string, mixed>
     */
    private function inventoryView(CooperativeContext $context, int $idLang): array
    {
        if ($this->inventory === null) {
            return \Twiza\Solidarity\Application\Inventory\CooperativeInventoryView::empty();
        }

        return $this->inventory->build($context, $idLang);
    }

    /**
     * The cooperative's own dispatches toward TWIZA, and nobody else's.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  DECLARED IS NOT RECEIVED.                                     │
     * │                                                                │
     * │  These rows say what the cooperative asserted it sent. None of │
     * │  it is TWIZA inventory until a receiving session commits it,   │
     * │  so this view never adds the units to a stock figure and never │
     * │  calls them available (P17-D7 §16).                            │
     * └────────────────────────────────────────────────────────────────┘
     *
     * @return array<string, mixed>
     */
    private function dispatchView(CooperativeContext $context, int $idLang): array
    {
        if ($this->dispatches === null) {
            return ['available' => false, 'may_declare' => false, 'rows' => [], 'count' => 0];
        }

        /* The tenant predicate lives in the service, which filters in SQL.
           Nothing global is fetched and narrowed here. */
        $rows = $this->dispatches->own($context, $idLang);

        return [
            'available' => true,
            'may_declare' => $this->dispatches->mayDeclare($context),
            'rows' => $rows,
            'count' => count($rows),
            /* What TWIZA counted and found in each dispatch once received —
               « fournir les retours qualité » (Profils Twiza.xlsx). Scoped in
               SQL by the shipment's owner; committed counts only. */
            'quality' => (new \Twiza\Solidarity\Infrastructure\Persistence\PartnerQualityRepository())
                ->resultsOf($context->idCooperative(), $idLang),
        ];
    }

    /**
     * The cooperative's own product proposals (SSP-5).
     *
     * Scoped by the service, which asks the policy first. A cooperative sees
     * its own and learns nothing about anybody else's — not their contents,
     * not their names, and not their number.
     *
     * @return array<string, mixed>
     */
    private function proposalView(CooperativeContext $context): array
    {
        $empty = ['total' => 0, 'open' => 0, 'lines' => [], 'may_create' => false];

        if ($this->proposals === null) {
            return $empty;
        }

        $labels = \Twiza\Solidarity\Domain\Proposal\ProductProposalStatus::labels();
        $lines = [];
        $open = 0;

        foreach ($this->proposals->listOwn($context) as $row) {
            $status = (string) $row['status'];
            $terminal = \Twiza\Solidarity\Domain\Proposal\ProductProposalStatus::isTerminal($status);

            if (!$terminal) {
                ++$open;
            }

            $lines[] = [
                'id' => (int) $row['id_ts_product_proposal'],
                'code' => (string) $row['code'],
                'name' => (string) $row['proposed_name'],
                'description' => (string) ($row['proposed_description'] ?? ''),
                'category_hint' => (string) ($row['proposed_category_hint'] ?? ''),
                'reference' => (string) ($row['cooperative_reference'] ?? ''),
                'maker' => (string) ($row['proposed_maker_name'] ?? ''),
                'price' => (float) $row['requested_purchase_price'],
                'currency' => (string) $row['currency_iso'],
                'preparation_days_min' => OfferLeadTime::toStorage($row['preparation_days_min'] ?? null),
                'preparation_days_max' => OfferLeadTime::toStorage($row['preparation_days_max'] ?? null),
                'capacity_quantity' => $row['production_capacity_quantity'] === null
                    ? null : (int) $row['production_capacity_quantity'],
                'capacity_period' => (string) ($row['production_capacity_period'] ?? ''),
                'supply_mode' => (string) $row['default_supply_mode'],
                'status' => $status,
                'status_label' => $labels[$status] ?? $status,
                'is_terminal' => $terminal,
                /* TWIZA's reason, which the cooperative reads. WHICH employee
                   decided is not shown — that is TWIZA's internal record. */
                'review_reason' => (string) ($row['review_reason'] ?? ''),
                'materialized' => $status === \Twiza\Solidarity\Domain\Proposal\ProductProposalStatus::MATERIALIZED,
                'resulting_offer' => $row['resulting_id_ts_cooperative_product_offer'] === null
                    ? 0 : (int) $row['resulting_id_ts_cooperative_product_offer'],
                'submitted_at' => (string) ($row['submitted_at'] ?? ''),
                'may' => $this->proposals->capabilities($context, $row),
            ];
        }

        return [
            'total' => count($lines),
            'open' => $open,
            'lines' => $lines,
            'may_create' => $this->proposals->capabilities($context, null)['create'],
        ];
    }

    /* ═══════════════════════ Sections ═══════════════════════ */

    /**
     * @param array<string, mixed> $profile
     *
     * @return array<string, mixed>
     */
    /**
     * What TWIZA says about this cooperative, exactly as it stands.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  IT READS. THERE IS NO WRITE PATH FROM HERE, AND NONE TO ADD.    │
     * │                                                                  │
     * │  Self-attestation is the failure the whole badge design is built │
     * │  against: a cooperative that could publish « تعاونية موثَّقة »     │
     * │  about itself would be certifying itself, and the word would     │
     * │  mean nothing on any page of this shop. The prevention is not a  │
     * │  check — it is that `BadgeAttestationService` takes an EMPLOYEE   │
     * │  id and this space has no route to it at all.                    │
     * │                                                                  │
     * │  So the cooperative SEES, including what is waiting, and asks a  │
     * │  person to act.                                                  │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * @return array<string, mixed>
     */
    private function badgeView(int $idCooperative, int $idLang): array
    {
        /* ADR-327 — badges are twizabadges'; without it, none to show. */
        if (!BadgesModule::available()) {
            return ['rows' => [], 'total' => 0, 'published' => 0, 'read_only' => true];
        }

        $rows = (new BadgeDisplayService())->statusOn(
            BadgeEntityType::COOPERATIVE, $idCooperative, $idLang);

        $published = 0;

        foreach ($rows as $row) {
            if (!empty($row['published'])) {
                ++$published;
            }
        }

        return [
            'rows' => $rows,
            'total' => count($rows),
            'published' => $published,
            /* Said out loud rather than implied by the absence of a button:
               a read-only panel with no explanation reads as one whose
               buttons have not been built yet. */
            'read_only' => true,
        ];
    }

    private function identity(array $profile): array
    {
        $display = (string) ($profile['display_name'] ?? '');

        return [
            'code' => (string) $profile['code'],
            'name' => $display !== '' ? $display : (string) $profile['display_name_fallback'],
            'legal_name' => (string) $profile['legal_name'],
            'region' => (string) ($profile['region_name'] ?? ''),
            'province' => (string) ($profile['province_name'] ?? ''),
            'city' => (string) ($profile['city_name'] ?? ''),
            'status' => (string) $profile['status'],
            'verification_status' => (string) $profile['verification_status'],
            'active' => (int) $profile['active'] === 1,
            'member_since' => (string) $profile['created_at'],
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     *
     * @return array<string, mixed>
     */
    private function offerView(array $rows, int $idLang, ?CooperativeContext $context = null): array
    {
        $byStatus = array_fill_keys(OfferStatus::all(), 0);
        $lines = [];
        $supplyReady = 0;

        foreach ($rows as $row) {
            $status = (string) $row['status'];

            if (array_key_exists($status, $byStatus)) {
                ++$byStatus[$status];
            }

            /* Two DIFFERENT claims, kept apart on purpose.

               `status` / `eligibility_status` are what TWIZA has RECORDED.
               `supply_ready` is whether this offer could actually serve a
               customer right now.

               SSP-2 answered the second question here, privately, because the
               domain did not answer it at all. SSP-3A made it a domain policy,
               so this now ASKS rather than decides — and a cooperative sees
               exactly what availability and replenishment see, by construction
               rather than by two people keeping two conditions in step
               (ADR-208). */
            $decision = OfferSupplyEligibility::decide($row);
            $ready = $decision['eligible'];
            $productActive = $decision['reason'] !== OfferSupplyEligibility::REASON_PRODUCT_INACTIVE;

            if ($ready) {
                ++$supplyReady;
            }

            $lines[] = [
                /* The offer id. A form needs to name which offer it is
                   proposing terms for — and the id arriving back from that
                   form names a candidate row, never a tenant: the service
                   re-scopes it against the session's cooperative. */
                'id' => (int) $row['id_ts_cooperative_product_offer'],
                'code' => (string) $row['code'],
                'product_name' => (string) ($row['product_name'] ?? ''),
                'product_missing' => $row['product_name'] === null,
                'product_withdrawn' => !$productActive,
                'purchase_price' => (float) $row['purchase_price'],
                'currency' => (string) $row['currency_iso'],
                'supply_mode' => (string) $row['default_supply_mode'],
                'minimum_quantity' => (int) $row['minimum_quantity'],
                'maximum_quantity' => $row['maximum_quantity'] === null
                    ? null : (int) $row['maximum_quantity'],
                'preparation_days_min' => OfferLeadTime::toStorage($row['preparation_days_min'] ?? null),
                'preparation_days_max' => OfferLeadTime::toStorage($row['preparation_days_max'] ?? null),
                'capacity_quantity' => $row['production_capacity_quantity'] === null
                    ? null : (int) $row['production_capacity_quantity'],
                'capacity_period' => (string) ($row['production_capacity_period'] ?? ''),
                'status' => $status,
                'eligibility_status' => (string) $row['eligibility_status'],
                'active' => (int) $row['active'] === 1,
                'supply_ready' => $ready,
                'updated_at' => (string) $row['updated_at'],

                /* SSP-3B. Two SEPARATE claims on one line, never merged: the
                   values above are what TWIZA approved and what is supplying
                   right now; the block below is what the cooperative has
                   asked for and nobody has agreed to yet. */
                'revision' => $this->revisionView($context, $row),

                /* SSP-4. What TWIZA decided about the last proposal, once the
                   pending block has gone. A page that fell silent at the
                   moment the answer arrived would be the worst version of
                   this feature. */
                'last_decision' => $this->lastDecisionView($context, $row),

                'may' => $this->revisionCapabilities($context, $row),
            ];
        }

        $pending = 0;

        foreach ($lines as $line) {
            if ($line['revision'] !== null) {
                ++$pending;
            }
        }

        /* BADGE-1. What TWIZA says about the PRODUCTS this cooperative
           supplies — one query for the whole page, not one per row.
           Attached after the loop for exactly that reason: reading badges
           inside it would be twenty-five queries on a page that was
           rewritten to stop costing eighty-three. */
        $lines = $this->withProductBadges($lines, $rows, $idLang);

        return [
            'total' => count($lines),
            'by_status' => $byStatus,
            'supply_ready' => $supplyReady,
            'pending_revisions' => $pending,
            'lines' => $lines,
        ];
    }

    /**
     * The badges on the products behind these offers, in one query.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  A PRODUCT BADGE IS NOT THIS COOPERATIVE'S PROPERTY EITHER.      │
     * │                                                                  │
     * │  « صناعة يدوية » on a jar is TWIZA's statement about the jar, and │
     * │  a jar can be supplied by two cooperatives. So this shows the    │
     * │  cooperative what is written on the products it supplies — which │
     * │  is information it is entitled to — and claims nothing about who │
     * │  earned it.                                                      │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * `$lines` and `$rows` are index-aligned by construction: the loop above
     * appends one line per row and skips none.
     *
     * @param array<int, array<string, mixed>> $lines
     * @param array<int, array<string, mixed>> $rows
     *
     * @return array<int, array<string, mixed>>
     */
    private function withProductBadges(array $lines, array $rows, int $idLang): array
    {
        $ids = [];

        foreach ($rows as $row) {
            $id = (int) ($row['id_product'] ?? 0);

            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        if ($ids === [] || !BadgesModule::available()) {
            foreach ($lines as $index => $line) {
                $lines[$index]['badges'] = [];
            }

            return $lines;
        }

        $display = new BadgeDisplayService();
        $byProduct = $display->forEntities(BadgeEntityType::PRODUCT, $ids, $idLang);

        foreach ($lines as $index => $line) {
            $idProduct = (int) ($rows[$index]['id_product'] ?? 0);
            $lines[$index]['badges'] = $byProduct[$idProduct] ?? [];
        }

        return $lines;
    }

    /**
     * The pending proposal for one offer, or null.
     *
     * Everything here is labelled as PROPOSED. There is deliberately no shape
     * in which a proposed number can be read as an operational one — a
     * cooperative that misreads which price is in force has been misinformed
     * by the interface, not by itself.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>|null
     */
    private function revisionView(?CooperativeContext $context, array $row): ?array
    {
        if ($this->revisions === null || $context === null) {
            return null;
        }

        $revision = $this->revisions->pendingFor(
            $context, (int) $row['id_ts_cooperative_product_offer']);

        if ($revision === null) {
            return null;
        }

        $status = (string) $revision['revision_status'];
        $labels = OfferRevisionStatus::labels();

        /* Whether the offer has moved since this proposal was drafted. A fact
           for the cooperative to see, not a decision — SSP-4 recomputes the
           fingerprint under lock and decides. */
        $stale = !OfferTermsFingerprint::matches(
            (string) $revision['base_fingerprint'],
            OfferTermsFingerprint::of(OfferTermsFingerprint::extract($row)));

        return [
            'id' => (int) $revision['id_ts_offer_revision'],
            'code' => (string) $revision['code'],
            'status' => $status,
            'status_label' => $labels[$status] ?? $status,
            'is_draft' => $status === OfferRevisionStatus::DRAFT,
            'is_submitted' => $status === OfferRevisionStatus::SUBMITTED,
            'proposed' => OfferTermsFingerprint::extract($revision),
            'changed_fields' => OfferRevisionValidator::changedFields($row, $revision),
            'base_moved' => $stale,
            'submitted_at' => $revision['submitted_at'] === null
                ? '' : (string) $revision['submitted_at'],
            'created_at' => (string) $revision['created_at'],
        ];
    }

    /**
     * TWIZA's answer to the last proposal, as the cooperative may read it.
     *
     * The decision reason is shown — a rejection the cooperative cannot read
     * is a support ticket. `decided_by_employee` is NOT: which employee decided
     * is TWIZA's internal record, and the cooperative's business is the answer
     * and the reason for it.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>|null
     */
    private function lastDecisionView(?CooperativeContext $context, array $row): ?array
    {
        if ($this->revisions === null || $context === null) {
            return null;
        }

        $decided = $this->revisions->lastDecidedFor(
            $context, (int) $row['id_ts_cooperative_product_offer']);

        if ($decided === null) {
            return null;
        }

        $status = (string) $decided['revision_status'];
        $labels = OfferRevisionStatus::labels();

        return [
            'code' => (string) $decided['code'],
            'status' => $status,
            'status_label' => $labels[$status] ?? $status,
            'is_approved' => $status === OfferRevisionStatus::APPROVED,
            'is_rejected' => $status === OfferRevisionStatus::REJECTED,
            'is_conflict' => $status === OfferRevisionStatus::CONFLICT,
            'is_withdrawn' => $status === OfferRevisionStatus::WITHDRAWN,
            'reason' => (string) ($decided['decision_reason'] ?? ''),
            'decided_at' => $decided['decided_at'] === null ? '' : (string) $decided['decided_at'],
            'proposed' => OfferTermsFingerprint::extract($decided),
        ];
    }

    /**
     * What this actor may do to this offer's revision, asked of the policy.
     *
     * The template renders a control only where the command behind it would
     * succeed. SSP-2's rule holds: an action the user cannot take is not shown
     * as a disabled promise.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, bool>
     */
    private function revisionCapabilities(?CooperativeContext $context, array $row): array
    {
        $none = ['create' => false, 'edit' => false, 'submit' => false, 'withdraw' => false];

        if ($this->revisions === null || $context === null) {
            return $none;
        }

        /* Only an approved offer has operational terms worth revising, and the
           service refuses anything else — so the interface must not offer it. */
        if (!OfferRevisionValidator::offerAcceptsRevisions($row)) {
            return $none;
        }

        return $this->revisions->capabilities(
            $context,
            $this->revisions->pendingFor($context, (int) $row['id_ts_cooperative_product_offer'])
        );
    }

    /**
     * What this space can and cannot do yet, stated rather than implied.
     *
     * A greyed-out button is a promise; a sentence is a fact. SSP-2 ships
     * sentences, and the phase that ships the capability replaces the sentence
     * with the control.
     *
     * @return array<int, array{key: string, available: bool, phase: string}>
     */
    public static function capabilities(): array
    {
        return [
            ['key' => 'view_profile', 'available' => true, 'phase' => 'SSP-2'],
            ['key' => 'view_offers', 'available' => true, 'phase' => 'SSP-2'],
            ['key' => 'propose_offer_terms', 'available' => true, 'phase' => 'SSP-3B'],
            ['key' => 'twiza_reviews_proposals', 'available' => false, 'phase' => 'SSP-4'],
            ['key' => 'propose_products', 'available' => true, 'phase' => 'SSP-5'],
            ['key' => 'view_orders', 'available' => false, 'phase' => 'SSP-6'],
            ['key' => 'view_earnings', 'available' => true, 'phase' => 'SSP-7'],
        ];
    }

    /**
     * The supply requests TWIZA has placed with this cooperative.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  A REQUEST TO SUPPLY, NOT A CUSTOMER'S ORDER.                      │
     * │                                                                    │
     * │  Under `twiza_stock` the cooperative never ships to a buyer: the    │
     * │  goods go to a TWIZA sales point and TWIZA fulfils from there. So   │
     * │  what belongs on this page is what was asked of THEM — a product,  │
     * │  a quantity, the terms agreed at the time — and nothing about who   │
     * │  is waiting for it. The repository selects no buyer column and no   │
     * │  order identifier (SSP2_PRIVACY.md §2 and §3).                     │
     * │                                                                    │
     * │  The terms shown are the snapshot taken when the line was assigned. │
     * │  Showing today's offer instead would quietly restate what was       │
     * │  agreed (P17-D2).                                                   │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * @return array<string, mixed>
     */
    private function orderView(CooperativeContext $context, int $idLang, int $page = 1): array
    {
        $id = CooperativeAccessPolicy::scopeValue($context);

        if ($id < 1) {
            return ['available' => false, 'open' => 0, 'lines' => []];
        }

        $lines = [];
        $rows = $this->repository->assignedOrderLines($id, $idLang,
            SpaceSection::PAGE_SIZE, SpaceSection::offsetFor($page));

        /* ADR-306 — the supplier's latest answer on each line, and whether it
           may still answer (only while TWIZA has not applied one). */
        $responses = new \Twiza\Solidarity\Application\Assignment\SupplyResponseService();
        $answers = $responses->latestFor($context, array_map('intval', array_column($rows, 'assignment_id')));
        $mayRespond = $responses->mayRespond($context);

        foreach ($rows as $row) {
            $status = (string) $row['assignment_status'];
            $answer = $answers[(int) $row['assignment_id']] ?? null;

            $lines[] = [
                'reference' => (string) $row['reference'],
                'product' => (string) ($row['product_name'] ?? ''),
                'offer_code' => (string) ($row['offer_code'] ?? ''),
                'quantity' => (int) $row['assigned_quantity'],
                'price' => (float) $row['purchase_price_snapshot'],
                'currency' => (string) $row['currency_iso_snapshot'],
                'lead_min' => $row['preparation_days_min_snapshot'] === null
                    ? null : (int) $row['preparation_days_min_snapshot'],
                'lead_max' => $row['preparation_days_max_snapshot'] === null
                    ? null : (int) $row['preparation_days_max_snapshot'],
                'status' => $status,
                /* The two questions a cooperative actually asks of this list:
                   is this one still mine to make, and is it finished. */
                'is_open' => AssignmentStatus::isActive($status),
                'is_done' => $status === AssignmentStatus::FULFILLED,
                'requested_at' => (string) $row['created_at'],
                'answer' => $answer === null ? null : [
                    'response' => (string) $answer['response'],
                    'ready_by' => (string) ($answer['ready_by'] ?? ''),
                    'reason' => (string) ($answer['reason_code'] ?? ''),
                    'note' => (string) ($answer['note'] ?? ''),
                    'at' => (string) $answer['responded_at'],
                    'applied' => (string) ($answer['applied_outcome'] ?? ''),
                ],
                'may_answer' => $mayRespond && $status === AssignmentStatus::ASSIGNED,
                'answer_key' => $status === AssignmentStatus::ASSIGNED ? (string) $row['answer_key'] : '',
            ];
        }

        $open = 0;

        foreach ($lines as $line) {
            if ($line['is_open']) {
                ++$open;
            }
        }

        return [
            'available' => true,
            'open' => $open,
            'lines' => $lines,
        ];
    }
    /**
     * The shape of the two conversation sections, with nothing in it.
     *
     * @return array<string, mixed>
     */
    private function emptyThreads(): array
    {
        return ['kind' => '', 'list' => [], 'current' => null, 'report_types' => [],
            'related_type' => null, 'related_options' => [], 'loaded' => false];
    }

    /**
     * One of the two conversation sections: the partner's threads of that
     * kind, the open one if asked for, and what a new one may be about.
     *
     * The thread id comes from the query string and names a CANDIDATE: the
     * service re-scopes it by the context's partner, and a thread of another
     * partner is not found — the same answer as one that does not exist.
     *
     * @return array<string, mixed>
     */
    private function threadView(CooperativeContext $context, string $section, string $kind, int $id, int $idLang, int $thread): array
    {
        $view = $this->emptyThreads();
        $threadKind = $section === SpaceSection::REPORTS
            ? \Twiza\Solidarity\Domain\Messaging\ThreadKind::REPORT
            : \Twiza\Solidarity\Domain\Messaging\ThreadKind::MESSAGE;
        $view['kind'] = $threadKind;

        if ($this->messaging === null) {
            return $view;
        }

        $view['list'] = $this->messaging->listOwn($context, $threadKind);

        if ($thread > 0) {
            $current = $this->messaging->ownThread($context, $thread);

            /* A thread of the other kind opened under this section's URL is
               shown where it belongs, not here. */
            $view['current'] = $current !== null && $current['thread_kind'] === $threadKind ? $current : null;
        }

        if ($threadKind === \Twiza\Solidarity\Domain\Messaging\ThreadKind::REPORT) {
            $view['report_types'] = \Twiza\Solidarity\Domain\Messaging\ReportType::forKind($kind);
            $view['related_type'] = \Twiza\Solidarity\Domain\Messaging\ReportType::relatedTypeFor($kind);

            /* What a report may name: the partner's own offers, or the point
               it runs. Read scoped, exactly like the sections that list them. */
            if ($view['related_type'] === \Twiza\Solidarity\Domain\Messaging\ReportType::RELATED_OFFER) {
                foreach ($this->repository->offers($id, $idLang, 200, 0) as $row) {
                    $view['related_options'][] = [
                        'id' => (int) $row['id_ts_cooperative_product_offer'],
                        'label' => trim((string) ($row['product_name'] ?? '') . ' — ' . (string) $row['code'], ' —'),
                    ];
                }
            } elseif ($view['related_type'] === \Twiza\Solidarity\Domain\Messaging\ReportType::RELATED_SALES_POINT) {
                foreach ((new PartnerRoleRepository())->pointsRunBy($id, $idLang) as $point) {
                    $view['related_options'][] = ['id' => (int) $point['id'], 'label' => (string) $point['name']];
                }
            }

            /* The open report names its offer or point by the same label. */
            if (is_array($view['current']) && (int) ($view['current']['related_id'] ?? 0) > 0) {
                foreach ($view['related_options'] as $option) {
                    if ($option['id'] === (int) $view['current']['related_id']) {
                        $view['current']['related_label'] = $option['label'];
                    }
                }
            }
        }

        return $view;
    }

    /** @return array<string, mixed> */
    private static function empty(): array
    {
        return [
            'granted' => false,
            'identity' => [],
            'membership' => [],
            'offers' => ['total' => 0, 'by_status' => [], 'supply_ready' => 0,
                'pending_revisions' => 0, 'lines' => [], 'makers' => [], 'may_declare_maker' => false, 'network' => [], 'loaded' => false],
            'stock' => ['units' => 0, 'batches' => 0, 'locations' => 0],
            'team' => ['total' => 0, 'owners' => 0, 'operators' => 0],
            'proposals' => ['total' => 0, 'open' => 0, 'lines' => [], 'may_create' => false, 'loaded' => false],
            'orders' => ['available' => false, 'open' => 0, 'lines' => [], 'loaded' => false],
            'dispatches' => ['available' => false, 'may_declare' => false,
                'rows' => [], 'count' => 0, 'quality' => [], 'loaded' => false],
            'inventory' => \Twiza\Solidarity\Application\Inventory\CooperativeInventoryView::empty()
                + ['loaded' => false],
            'capabilities' => self::capabilities(),
            'news' => ['items' => [], 'unseen' => 0, 'seen_until' => '', 'loaded' => false],
            'agenda' => ['yours' => [], 'twiza' => [], 'loaded' => false],
            'turns' => ['message' => ['awaiting_twiza' => 0, 'awaiting_partner' => 0],
                'report' => ['awaiting_twiza' => 0, 'awaiting_partner' => 0]],
            'threads' => ['kind' => '', 'list' => [], 'current' => null, 'report_types' => [],
                'related_type' => null, 'related_options' => [], 'loaded' => false],

            /* A refused view still has the SHAPE of a space, so a template
               that reads `$ts_view.nav` on the denial path finds an empty
               list rather than nothing. It is empty because there is no
               navigation to offer somebody who is not a member — not because
               the key was forgotten. */
            'nav' => [],
            'section' => [
                'key' => SpaceSection::DEFAULT_SECTION,
                'page' => 1,
                'last_page' => 1,
                'total' => 0,
                'paginated' => false,
            ],
        ];
    }
    /**
     * The référenceur's work: the partners it brought and where each stands.
     * Status words go through the same labels the rest of the space uses;
     * nothing about money.
     *
     * @return array{rows: array<int, array<string, mixed>>}
     */
    private function referralView(int $idPartner, int $idLang, ?CooperativeContext $context = null): array
    {
        /* ADR-305 — the files this référenceur SENT, beside the partners TWIZA
           recorded from them. */
        $service = new \Twiza\Solidarity\Application\Referral\PartnerReferralService();
        $files = $context === null ? [] : $service->listOwn($context);
        $mayCreate = $context !== null && $service->mayCreate($context);

        $rows = (new PartnerRoleRepository())->referralsOf($idPartner, $idLang);

        foreach ($rows as &$row) {
            $row['kind_label'] = PartnerKind::label((string) $row['partner_kind']);
            $row['live'] = (int) $row['active'] === 1 && (int) $row['approved_offers'] > 0;
        }
        unset($row);

        return ['rows' => $rows, 'files' => $files, 'may_send' => $mayCreate,
            'kinds' => \Twiza\Solidarity\Domain\Referral\ReferralRules::kinds()];
    }

    /**
     * The point a vendeur exposant or an exploitant runs: what is sellable on
     * its shelves (AvailabilityService, the one sellability figure) and how
     * many counter sales it recorded in thirty days. Counts only.
     *
     * @return array{points: array<int, array<string, mixed>>}
     */
    private function placeView(int $idPartner, int $idLang, ?CooperativeContext $context = null): array
    {
        /* ADR-307 — the sales statement, the products that can be counted or
           asked for, and this partner's counts and restock requests. Money
           (amounts, commission) for owners, like the statements (SSP-7). */
        $sales = new \Twiza\Solidarity\Infrastructure\Persistence\PointSalesRepository();
        $reports = new \Twiza\Solidarity\Application\SalesPoint\PointReportService();
        $showMoney = $context !== null && $context->isOwner();

        $roles = new PartnerRoleRepository();
        $points = $roles->pointsRunBy($idPartner, $idLang);
        $availability = new \Twiza\Solidarity\Application\Availability\AvailabilityService();

        foreach ($points as &$point) {
            $units = 0;
            $products = [];

            foreach ($availability->sellableTotals((int) $point['id']) as $line) {
                if ((int) $line['sellable'] > 0) {
                    $units += (int) $line['sellable'];
                    $products[(int) $line['id_product']] = true;
                }
            }

            $point['sellable_units'] = $units;
            $point['sellable_products'] = count($products);
            $point['sales'] = $roles->counterSalesAt((int) $point['id']);

            $movements = $sales->movementsAt((int) $point['id'], $idPartner, $idLang, 30);
            $total = 0.0;
            $commission = 0.0;
            $units = 0;

            foreach ($movements as $m) {
                /* Display totals only — the money of record is the till's
                   and the accruals', which are not recomputed here. */
                $sign = $m['movement_type'] === 'refund' ? -1 : 1;
                $total += $sign * (float) $m['amount'];
                $commission += (float) $m['commission'];

                foreach ($m['lines'] as $l) {
                    $units += $sign * (int) $l['quantity'];
                }
            }

            $point['statement'] = ['movements' => $movements, 'units' => $units,
                'total' => $showMoney ? $total : null, 'commission' => $showMoney ? $commission : null];
            $point['products'] = array_map(static function (array $p): array {
                /* A BLIND count: the form never shows what the ledger holds. */
                return ['key' => $p['key'], 'name' => $p['name']];
            }, $sales->productsAt((int) $point['id'], $idLang, $availability->sellableTotals((int) $point['id'])));
            /* ADR-322 — the week in force, and the latest proposal for it. */
            $point['hours'] = (new \Twiza\Solidarity\Infrastructure\Persistence\SalesPointRepository())->hours((int) $point['id']);
            $point['hours_request'] = (new \Twiza\Solidarity\Infrastructure\Persistence\PointReportRepository())->latestHours((int) $point['id']);
        }
        unset($point);

        $own = $context === null ? ['counts' => [], 'restocks' => []] : $reports->own($context, $idLang);

        return ['points' => $points, 'show_money' => $showMoney,
            'may_report' => $context !== null && $reports->mayReport($context),
            'counts' => $own['counts'], 'restocks' => $own['restocks']];
    }
}
