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
 * │    Where it inherits     — the rayons that feed it, and exceptions     │
 * │                                                                        │
 * │  A tag is a PrestaShop category under « Familles commerciales », so    │
 * │  its page, SEO, image and description stay in Catalogue ▸ Catégories — │
 * │  this screen links there rather than rebuilding that form.             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT A TAG INHERITS (ADR-323). A rule makes every product of a rayon carry
 * the tag; an exception says one product always carries it (include) or never
 * does (exclude, with a reason). Every change is applied at once by
 * TagInheritanceService, and the panel shows the dry run of the next apply.
 * Adding a tag by hand records an include; removing it from a product a rule
 * covers records an exclude — otherwise the next save would bring it back.
 *
 * NOTHING HERE SENDS ANYTHING, AND NOTHING READS A PRICE.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Application\Tag\TagCatalogueService;
use Twiza\Solidarity\Application\Tag\TagInheritanceService;
use Twiza\Solidarity\Domain\Tag\TagInheritance;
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

    /** @var TagInheritanceService */
    private $inheritance;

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
        $this->inheritance = new TagInheritanceService($this->inheritanceRepository, $this->repository);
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
        $inheritance = $selected > 0 ? $this->inheritanceView($selected, $idLang, $candidates) : [];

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
            'ts_candidates' => $inheritance['candidates'] ?? $candidates,
            'ts_rules' => $inheritance['rules'] ?? [],
            'ts_sources' => $inheritance['sources'] ?? [],
            'ts_preview' => $inheritance['preview'] ?? [],
            'ts_overrides' => $inheritance['overrides'] ?? [],
            'ts_reason_max' => TagInheritance::REASON_MAX,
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
            /* ADR-323 — inheritance and its exceptions. */
            'add_rule' => 'edit',
            'withdraw_rule' => 'edit',
            'apply_inheritance' => 'edit',
            'withdraw_override' => 'edit',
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
                /* By hand, so recorded: an include survives any rule. */
                $this->report($this->inheritance->includeProducts($idTag,
                    array_map('intval', (array) Tools::getValue('ts_products', [])),
                    (string) Tools::getValue('ts_reason'), $employee));
                break;

            case 'untag_products':
                /* A product a rule covers is excluded, with a reason; any
                   other simply loses the link, as it always did. */
                $this->report($this->inheritance->removeProducts($idTag,
                    array_map('intval', (array) Tools::getValue('ts_products', [])),
                    (string) Tools::getValue('ts_reason'), $employee));
                break;

            case 'add_rule':
                $this->report($this->inheritance->addRule($idTag, (int) Tools::getValue('ts_source'),
                    $employee, (int) $this->context->language->id));
                break;

            case 'withdraw_rule':
                $this->report($this->inheritance->withdrawRule((int) Tools::getValue('ts_rule'), $employee));
                break;

            case 'withdraw_override':
                $this->report($this->inheritance->withdrawOverride((int) Tools::getValue('ts_override'), $employee));
                break;

            case 'apply_inheritance':
                $run = $this->inheritance->run(true, $idTag);

                if ($run['refused'] !== '' || $run['failed'] !== []) {
                    $this->errors[] = $this->module->t('%count% link(s) could not be written. Apply again; nothing else was lost.',
                        ['%count%' => count($run['failed'])]);
                } else {
                    $this->confirmations[] = $this->module->t('Inheritance applied: %add% product(s) added, %adopt% already carrying it, %remove% removed.', [
                        '%add%' => $run['totals']['add'], '%adopt%' => $run['totals']['adopt'], '%remove%' => $run['totals']['remove'],
                    ]);
                    $this->reportShelves($this->shelfCounts($run['shelves'] ?? []));
                }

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
     * What the selected tag inherits, its exceptions, the dry run of the next
     * apply, and — on each listed product — why it carries the tag.
     *
     * @param array<int, array<string, mixed>> $candidates
     *
     * @return array<string, mixed>
     */
    private function inheritanceView(int $idTag, int $idLang, array $candidates): array
    {
        $tree = $this->inheritanceRepository->tree($idLang);
        $tagRoot = TagRepository::tagRoot();
        $universeRoot = TagRepository::universeRoot();
        $home = (int) Configuration::get('PS_HOME_CATEGORY');

        $rules = [];
        $inForce = [];

        foreach ($this->inheritanceRepository->rulesOf($idTag) as $rule) {
            $source = (int) $rule['id_category_source'];
            $rule['source_name'] = $tree[$source]['name'] ?? ('#' . $source);
            $rule['source_path'] = TagInheritanceRepository::path($tree, $source);
            $rules[] = $rule;

            if ((int) $rule['active'] === 1) {
                $inForce[$source] = true;
            }
        }

        /* A rayon can feed a tag; a commercial family or a univers cannot,
           nor the tag itself, nor the home page. */
        $sources = [];

        foreach ($tree as $id => $node) {
            if ($node['active'] !== 1 || $node['depth'] < 2 || $id === $home || isset($inForce[$id])
                || TagInheritance::refuseSource($idTag, $id, false,
                    TagInheritanceRepository::within($tree, $id, $tagRoot),
                    TagInheritanceRepository::within($tree, $id, $universeRoot)) !== '') {
                continue;
            }

            $sources[] = ['id_category' => $id, 'path' => TagInheritanceRepository::path($tree, $id)];
        }

        $dry = $this->inheritance->run(false, $idTag);
        $plan = $dry['tags'][$idTag] ?? [];
        $counts = TagInheritance::counts($plan);
        $losing = array_keys($plan['remove'] ?? []);
        $names = $this->inheritanceRepository->productNames(array_slice($losing, 0, 50), $idLang);
        $preview = $counts + ['covered' => (int) ($plan['covered'] ?? 0), 'losing' => [],
            /* ADR-326: what the same apply would do to the family's shelves. */
            'shelves' => $this->shelfCounts($dry['shelves'] ?? [])];

        foreach (array_slice($losing, 0, 50) as $idProduct) {
            $preview['losing'][] = ['id_product' => $idProduct, 'name' => $names[$idProduct] ?? ''];
        }

        $overrides = $this->inheritanceRepository->overrideRows($idTag, $idLang);

        foreach ($overrides as &$row) {
            $row['mode_label'] = $row['mode'] === TagInheritance::EXCLUDE
                ? $this->module->t('Never carries it') : $this->module->t('Always carries it');
        }
        unset($row);

        /* Why each listed product carries the tag. */
        $state = $this->inheritanceRepository->stateOf($idTag, array_map('intval', array_column($candidates, 'id_product')));

        foreach ($candidates as &$candidate) {
            $s = $state[(int) $candidate['id_product']] ?? ['mode' => '', 'held' => false, 'covered_by' => 0];
            $why = TagInheritance::why((int) $candidate['tagged'] > 0, $s['mode'], $s['covered_by'] > 0, $s['held']);
            $candidate['why'] = $why;
            $candidate['covered'] = $s['covered_by'] > 0;
            $candidate['why_label'] = [
                TagInheritance::WHY_INHERITED => $this->module->t('Inherited from %category%',
                    ['%category%' => $tree[$s['covered_by']]['name'] ?? $this->module->t('a category no longer feeding it')]),
                TagInheritance::WHY_INCLUDED => $this->module->t('Added by hand'),
                TagInheritance::WHY_UNMANAGED => $this->module->t('Already there (not managed)'),
                TagInheritance::WHY_EXCLUDED => $this->module->t('Excluded'),
                TagInheritance::WHY_NONE => '',
            ][$why];
        }
        unset($candidate);

        return ['rules' => $rules, 'sources' => $sources, 'preview' => $preview,
            'overrides' => $overrides, 'candidates' => $candidates];
    }
}
