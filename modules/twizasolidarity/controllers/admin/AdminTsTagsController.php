<?php
/**
 * TWIZA Solidarity — Back Office: the main tags (أوسمة).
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

use Twiza\Solidarity\Application\Tag\TagCatalogueService;
use Twiza\Solidarity\Domain\Tag\TagContext;
use Twiza\Solidarity\Infrastructure\Persistence\TagInheritanceRepository;
use Twiza\Solidarity\Infrastructure\Persistence\TagRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\FormLanguages;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsTagsController extends ModuleAdminController
{
    /** @var TagRepository */
    private $repository;

    /** @var TagCatalogueService */
    private $service;

    /** @var TagInheritanceRepository */
    private $inheritanceRepository;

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
        $this->inheritanceRepository = new TagInheritanceRepository();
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

        $rayon = (int) Tools::getValue('ts_rayon');
        $search = trim((string) Tools::getValue('ts_search'));
        $candidates = $selected > 0 && ($rayon > 0 || $search !== '')
            ? $this->repository->candidates($selected, $rayon, $search, $idLang) : [];

        $this->context->smarty->assign([
            'ts_tags' => $tags,
            'ts_tag_names' => $names,
            'ts_selected' => $selected,
            /* The ACTIVE languages: no box for the switched-off English. */
            'ts_languages' => FormLanguages::active(),
            'ts_places' => $places,
            'ts_placements' => $placements,
            'ts_rayon' => $rayon,
            'ts_search' => $search,
            'ts_candidates' => $candidates,
            /* ADR-328 — the rules this collection once inherited by, as history. */
            'ts_rules' => $selected > 0 ? $this->ruleHistory($selected, $idLang) : [],
            'ts_can_edit' => $this->access('edit'),
            'ts_can_add' => $this->access('add'),
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
            'ts_token' => $this->token,
            'ts_branch_missing' => $tagRoot < 1,
        ]);

        $this->content .= $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/tags.tpl'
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
                $this->report($this->service->rename($idTag, $this->postedNames(),
                    (int) Tools::getValue('ts_active') === 1));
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
        }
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
        $tree = $this->inheritanceRepository->tree($idLang);
        $rules = [];

        foreach ($this->inheritanceRepository->rulesOf($idTag) as $rule) {
            $source = (int) $rule['id_category_source'];
            $rule['source_name'] = $tree[$source]['name'] ?? ('#' . $source);
            $rule['source_path'] = TagInheritanceRepository::path($tree, $source);
            $rules[] = $rule;
        }

        return $rules;
    }
}
