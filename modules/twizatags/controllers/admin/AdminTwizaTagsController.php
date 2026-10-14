<?php
/**
 * TWIZA Tags — Back Office: the main tags (أوسمة).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THREE QUESTIONS, ONE SCREEN.                                          │
 * │                                                                        │
 * │    Which tags exist      — create one, rename it, switch it off        │
 * │    Where each is a door  — home page, rayon, family, univers           │
 * │    What each one holds   — put products on it, or take them off        │
 * │                                                                        │
 * │  A tag is a PrestaShop category under « Familles commerciales », so    │
 * │  its page, SEO, image and description stay in Catalogue ▸ Catégories — │
 * │  this screen links there rather than rebuilding that form.             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * A TAG IS A COLLECTION, FILLED DIRECTLY (ADR-328). An employee puts a
 * product in it or takes it out; no rule from a rayon does, and ADR-323's
 * inheritance is retired. Its former rules are shown as history only. The
 * family's shelves still follow each link (ADR-326).
 *
 * NOTHING HERE SENDS ANYTHING, AND NOTHING READS A PRICE.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Tags\Application\CompletenessService;
use Twiza\Tags\Application\SeasonService;
use Twiza\Tags\Application\TagCatalogueService;
use Twiza\Tags\Infrastructure\CompletenessRepository;
use Twiza\Tags\Domain\TagContext;
use Twiza\Tags\Infrastructure\RuleHistoryRepository;
use Twiza\Tags\Infrastructure\TagRepository;
use Twiza\Tags\Infrastructure\TopRowRepository;
use Twiza\Tags\Domain\TopRow;
use Twiza\Tags\Infrastructure\FormLanguages;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTwizaTagsController extends ModuleAdminController
{
    /** The most products one list draws; the count above it says how many matched. */
    public const LIST_MAX = 300;

    /** @var TagRepository */
    private $repository;

    /** @var TagCatalogueService */
    private $service;

    /** @var SeasonService */
    private $seasons;

    /** @var RuleHistoryRepository */
    private $history;

    public function __construct()
    {
        $this->bootstrap = true;
        /* The LITERAL, not the repository constant: the module autoloader is
           not registered until the parent has run (ADR-204). */
        $this->table = 'ts_tag_placement';
        $this->lang = false;
        parent::__construct();

        $this->repository = new TagRepository();
        $this->service = new TagCatalogueService($this->repository);
        $this->seasons = new SeasonService(null, $this->repository);
        $this->history = new RuleHistoryRepository();
    }

    public function initContent()
    {
        $this->handleActions();

        $idLang = (int) $this->context->language->id;
        $tags = $this->repository->tags($idLang);
        $selected = (int) Tools::getValue('ts_tag');

        if ($selected < 1 && $tags !== []) {
            $selected = (int) $tags[0]['id_category'];
        }

        /* Every tag's names in every language, for the rename form. */
        $names = [];

        foreach ($tags as $i => $tag) {
            $category = new Category((int) $tag['id_category']);
            $names[(int) $tag['id_category']] = (array) $category->name;
            $tags[$i]['edit_url'] = $this->categoryEditUrl((int) $tag['id_category']);
        }

        $tagRoot = TagRepository::tagRoot();
        $universeRoot = TagRepository::universeRoot();
        $kindLabels = [];

        foreach (TagContext::labels() as $kind => $label) {
            $kindLabels[$kind] = $this->module->t($label);
        }

        $places = [];

        foreach ($this->repository->places($idLang) as $place) {
            if ((int) $place['id_category'] === $tagRoot || (int) $place['id_category'] === $universeRoot) {
                continue;
            }

            $kind = TagContext::kindOf((int) $place['id_category'], (int) $place['id_parent'], $tagRoot, $universeRoot);
            $places[] = $place + ['kind' => $kind, 'kind_label' => $kindLabels[$kind]];
        }

        $placements = [];

        foreach ($this->repository->placements($idLang) as $row) {
            if ((int) $row['id_category_tag'] !== $selected) {
                continue;
            }

            $kind = TagContext::kindOf((int) $row['id_context'], (int) $row['context_parent'], $tagRoot, $universeRoot);
            $row['kind_label'] = $kindLabels[$kind];
            $row['context_name'] = (int) $row['id_context'] === 0
                ? $this->module->t('Home page') : (string) $row['context_name'];
            $row['holds'] = $this->repository->countWithin($selected, (int) $row['id_context']);
            $placements[] = $row;
        }

        /* ADR-328 §3 — the bulk tool: any category, a Type, a product badge,
           a name, in or out of the collection. A list is drawn once at least
           one of them narrows it; the membership choice alone does not. */
        $filter = $this->postedFilter();
        $narrowed = $filter['category'] > 0 || $filter['type'] > 0 || $filter['badge'] > 0 || $filter['search'] !== '';
        $found = $selected > 0 && $narrowed
            ? $this->repository->candidates($selected, $filter, $idLang, self::LIST_MAX) : ['rows' => [], 'total' => 0];
        $completeness = new CompletenessRepository();

        /* ADR-341 — the row under the header: each collection's place in it
           (1, 2, …), or none. */
        $topRow = [];

        foreach ((new TopRowRepository($this->repository))->ids() as $i => $id) {
            $topRow[$id] = $i + 1;
        }

        $this->context->smarty->assign([
            'ts_tags' => $tags,
            'ts_tag_names' => $names,
            'ts_top_row' => $topRow,
            'ts_top_max' => TopRow::MAX,
            'ts_selected' => $selected,
            /* The ACTIVE languages: no box for the switched-off English. */
            'ts_languages' => FormLanguages::active(),
            'ts_places' => $places,
            'ts_placements' => $placements,
            'ts_rayon' => $filter['category'],
            'ts_search' => $filter['search'],
            'ts_type' => $filter['type'],
            'ts_badge' => $filter['badge'],
            'ts_members' => $filter['members'],
            'ts_types' => $completeness->typeValues($idLang),
            'ts_badges' => $completeness->productBadges($idLang),
            'ts_candidates' => $found['rows'],
            'ts_found' => (int) $found['total'],
            'ts_list_max' => self::LIST_MAX,
            /* ADR-328 §5 — each collection's window and where it stands today. */
            'ts_seasons' => $this->seasons->windows(),
            /* ADR-328 §3 — products in no collection, and what each is probably missing. */
            'ts_review' => (new CompletenessService(null, $this->repository))->review($idLang, self::LIST_MAX),
            /* ADR-328 — the rules this collection once inherited by, as history. */
            'ts_rules' => $selected > 0 ? $this->ruleHistory($selected, $idLang) : [],
            'ts_can_edit' => $this->access('edit'),
            'ts_can_add' => $this->access('add'),
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
            'ts_token' => $this->token,
            'ts_branch_missing' => $tagRoot < 1,
        ]);

        $this->content .= $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizatags/views/templates/admin/tags.tpl'
        );

        parent::initContent();
    }

    /**
     * The category's own edit page. On PrestaShop 8 « AdminCategories » is a
     * Symfony page: the legacy URL with `&id_category=…&updatecategory` lands
     * on the category LIST, dropping the id. The route opens the category
     * itself; outside a request the router may be missing, and a convenience
     * link is not worth an exception, so the screen then falls back to the list.
     */
    private function categoryEditUrl(int $idCategory): string
    {
        try {
            return (string) $this->context->link->getAdminLink('AdminCategories', true,
                ['route' => 'admin_categories_edit', 'categoryId' => $idCategory],
                ['id_category' => $idCategory, 'updatecategory' => 1]);
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function handleActions(): void
    {
        if (!Tools::isSubmit('submitTsTagAction') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        /* From the session, never the form. */
        $employee = (int) $this->context->employee->id;
        $action = (string) Tools::getValue('ts_action');
        $needs = [
            'create_tag' => 'add',
            'save_tag' => 'edit',
            'place' => 'edit',
            'withdraw' => 'edit',
            'tag_products' => 'edit',
            'untag_products' => 'edit',
            'accept_suggestions' => 'edit',
            'save_season' => 'edit',
            'save_top_row' => 'edit',
            /* ADR-328 — no rule, no exception: inheritance is retired. */
        ];

        if (!isset($needs[$action])) {
            $this->errors[] = $this->module->t('That action is not available.');

            return;
        }

        if (!$this->access($needs[$action])) {
            $this->errors[] = $this->module->t('You do not have permission to do that here.');

            return;
        }

        $idTag = (int) Tools::getValue('ts_tag');

        switch ($action) {
            case 'create_tag':
                $result = $this->service->create($this->postedNames());
                $this->report($result);

                if ($result['ok']) {
                    $_POST['ts_tag'] = $result['id'];
                }

                break;

            case 'save_tag':
                $wasActive = (int) (new Category($idTag))->active === 1;
                $active = (int) Tools::getValue('ts_active') === 1;
                $this->report($this->service->rename($idTag, $this->postedNames(), $active));

                /* A person CHANGED « active » by hand: the season no longer owns
                   that state. A rename that leaves it as it was keeps the season's. */
                if ($active !== $wasActive) {
                    $this->seasons->releaseByHand($idTag);
                }

                break;

            case 'save_season':
                $this->report($this->seasons->save($idTag, (string) Tools::getValue('ts_starts_on'),
                    (string) Tools::getValue('ts_ends_on'), $employee));
                break;

            case 'save_top_row':
                /* ADR-341 — the ticked collections, in the order typed. */
                $known = array_map(static function (array $tag): int {
                    return (int) $tag['id_category'];
                }, $this->repository->tags((int) $this->context->language->id));
                $ids = TopRow::fromForm((array) Tools::getValue('ts_top', []),
                    (array) Tools::getValue('ts_top_pos', []), $known);

                if ((new TopRowRepository($this->repository))->save($ids)) {
                    $this->confirmations[] = $ids === []
                        ? $this->module->t('The row under the header is empty: it is not shown.')
                        : $this->module->t('The row under the header is saved: %count% collection(s).', ['%count%' => count($ids)]);
                } else {
                    $this->errors[] = $this->module->t('The row under the header could not be saved.');
                }

                break;

            case 'place':
                $this->report($this->service->place($idTag, (int) Tools::getValue('ts_context'),
                    (int) Tools::getValue('ts_position'), $employee));
                break;

            case 'withdraw':
                if ($this->repository->withdraw((int) Tools::getValue('ts_placement'), $employee)) {
                    $this->confirmations[] = $this->module->t('The tag is no longer shown there.');
                } else {
                    $this->errors[] = $this->module->t('The placement could not be saved.');
                }

                break;

            case 'tag_products':
            case 'untag_products':
                /* ADR-328 — a collection is filled directly: the link is
                   written or removed, and the shelves follow it. */
                $add = $action === 'tag_products';
                $result = $this->service->tagProducts($idTag,
                    array_map('intval', (array) Tools::getValue('ts_products', [])), $add);
                $result['message'] = !$result['ok'] ? $result['message']
                    : ($add ? '%count% product(s) added to the collection.' : '%count% product(s) removed from the collection.');
                $result['params'] = ['%count%' => (int) $result['changed']];
                $result['shelves'] = $this->shelfCounts($result['shelves'] ?? []);
                $this->report($result);
                break;

            case 'accept_suggestions':
                /* « product:collection » pairs, each ticked by a person. Grouped
                   by collection so each goes through tagProducts() once. */
                $byCollection = [];

                foreach ((array) Tools::getValue('ts_accept', []) as $pair) {
                    if (preg_match('~^(\d+):(\d+)$~', (string) $pair, $m)) {
                        $byCollection[(int) $m[2]][] = (int) $m[1];
                    }
                }

                $added = 0;
                $shelves = ['shelve' => 0, 'unshelve' => 0, 'move' => 0];

                foreach ($byCollection as $idCollection => $productIds) {
                    $result = $this->service->tagProducts($idCollection, $productIds, true);

                    if (!$result['ok']) {
                        $this->errors[] = $this->module->t($result['message']);
                        continue;
                    }

                    $added += (int) $result['changed'];

                    foreach ($this->shelfCounts($result['shelves'] ?? []) as $key => $n) {
                        $shelves[$key] += $n;
                    }
                }

                $this->confirmations[] = $this->module->t('%count% suggestion(s) accepted.', ['%count%' => $added]);
                $this->reportShelves($shelves);
                break;
        }
    }

    /**
     * The bulk tool's filter, from the request; every value checked.
     *
     * @return array{category: int, type: int, badge: int, search: string, members: string}
     */
    private function postedFilter(): array
    {
        $members = (string) Tools::getValue('ts_members', TagRepository::MEMBERS_ALL);

        return [
            'category' => max(0, (int) Tools::getValue('ts_rayon')),
            'type' => max(0, (int) Tools::getValue('ts_type')),
            'badge' => max(0, (int) Tools::getValue('ts_badge')),
            'search' => trim((string) Tools::getValue('ts_search')),
            'members' => in_array($members, [TagRepository::MEMBERS_IN, TagRepository::MEMBERS_OUT], true)
                ? $members : TagRepository::MEMBERS_ALL,
        ];
    }

    /**
     * The names the form drew — the ACTIVE languages only. A rename sets only
     * these on the loaded Category, so a hidden language keeps its name; a
     * creation fills the hidden ones from the default language
     * (TagCatalogueService::create).
     *
     * @return array<int, string> id_lang => name
     */
    private function postedNames(): array
    {
        $names = [];

        foreach (FormLanguages::activeIds() as $idLang) {
            $names[$idLang] = (string) Tools::getValue('ts_name_' . $idLang);
        }

        return $names;
    }

    /** @param array{ok: bool, message: string, params?: array<string, mixed>} $result */
    private function report(array $result): void
    {
        $message = $this->module->t($result['message'], $result['params'] ?? []);

        if ($result['ok']) {
            $this->confirmations[] = $message;
        } else {
            $this->errors[] = $message;
        }

        $this->reportShelves($result['shelves'] ?? []);
    }

    /**
     * Shelve, unshelve and move counts of a run's shelf step (ADR-326).
     *
     * @param array<string, mixed> $shelves
     *
     * @return array{shelve: int, unshelve: int, move: int}
     */
    private function shelfCounts(array $shelves): array
    {
        return [
            'shelve' => (int) ($shelves['totals']['shelve'] ?? 0),
            'unshelve' => (int) ($shelves['totals']['unshelve'] ?? 0),
            'move' => (int) ($shelves['totals']['move'] ?? 0),
        ];
    }

    /** One line, only when a shelf link changed. @param array<string, int> $counts */
    private function reportShelves(array $counts): void
    {
        if (array_sum(array_map('intval', $counts)) < 1) {
            return;
        }

        $this->confirmations[] = $this->module->t('Shelves: %shelve% product(s) placed, %unshelve% taken off, %move% moved.', [
            '%shelve%' => (int) ($counts['shelve'] ?? 0),
            '%unshelve%' => (int) ($counts['unshelve'] ?? 0),
            '%move%' => (int) ($counts['move'] ?? 0),
        ]);
    }

    /**
     * ADR-328 — the rules this tag inherited by before inheritance was
     * retired: read-only history, each with its category path and when it
     * was recorded and withdrawn. Nothing on this screen writes a rule.
     *
     * @return array<int, array<string, mixed>>
     */
    private function ruleHistory(int $idTag, int $idLang): array
    {
        $tree = $this->history->tree($idLang);
        $rules = [];

        foreach ($this->history->rulesOf($idTag) as $rule) {
            $source = (int) $rule['id_category_source'];
            $rule['source_name'] = $tree[$source]['name'] ?? ('#' . $source);
            $rule['source_path'] = RuleHistoryRepository::path($tree, $source);
            $rules[] = $rule;
        }

        return $rules;
    }
}
