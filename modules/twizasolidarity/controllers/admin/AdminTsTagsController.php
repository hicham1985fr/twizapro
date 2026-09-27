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
 * NOTHING HERE SENDS ANYTHING.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Application\Tag\TagCatalogueService;
use Twiza\Solidarity\Domain\Tag\TagContext;
use Twiza\Solidarity\Infrastructure\Persistence\TagRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsTagsController extends ModuleAdminController
{
    /** @var TagRepository */
    private $repository;

    /** @var TagCatalogueService */
    private $service;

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

        foreach ($tags as $tag) {
            $category = new Category((int) $tag['id_category']);
            $names[(int) $tag['id_category']] = (array) $category->name;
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

        $this->context->smarty->assign([
            'ts_tags' => $tags,
            'ts_tag_names' => $names,
            'ts_selected' => $selected,
            'ts_languages' => Language::getLanguages(false),
            'ts_places' => $places,
            'ts_placements' => $placements,
            'ts_rayon' => $rayon,
            'ts_search' => $search,
            'ts_candidates' => $selected > 0 && ($rayon > 0 || $search !== '')
                ? $this->repository->candidates($selected, $rayon, $search, $idLang) : [],
            'ts_category_edit_url' => $this->context->link->getAdminLink('AdminCategories'),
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
                $ids = array_map('intval', (array) Tools::getValue('ts_products', []));
                $result = $this->service->tagProducts($idTag, $ids, $action === 'tag_products');

                if (!$result['ok']) {
                    $this->errors[] = $this->module->t($result['message']);
                } else {
                    $this->confirmations[] = $this->module->t('%count% product(s) changed.',
                        ['%count%' => $result['changed']]);
                }

                break;
        }
    }

    /** @return array<int, string> id_lang => name */
    private function postedNames(): array
    {
        $names = [];

        foreach (Language::getLanguages(false) as $language) {
            $names[(int) $language['id_lang']] = (string) Tools::getValue('ts_name_' . (int) $language['id_lang']);
        }

        return $names;
    }

    /** @param array{ok: bool, message: string} $result */
    private function report(array $result): void
    {
        if ($result['ok']) {
            $this->confirmations[] = $this->module->t($result['message']);
        } else {
            $this->errors[] = $this->module->t($result['message']);
        }
    }
}
