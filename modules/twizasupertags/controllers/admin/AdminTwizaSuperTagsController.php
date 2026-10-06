<?php
/**
 * TWIZA Super Tags — Back Office: the types, the tags, and the categories
 * that carry them.
 *
 * A category is offered only the tags its parent carries (a top category,
 * all of them). Taking a tag off takes it off every category under it that
 * carried it — the screen says how many before, and the log keeps why.
 *
 * NOTHING HERE SENDS ANYTHING.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\SuperTags\Application\AssignmentService;
use Twiza\SuperTags\Domain\TagRules;
use Twiza\SuperTags\Infrastructure\SuperTagRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTwizaSuperTagsController extends ModuleAdminController
{
    /** @var SuperTagRepository */
    private $repository;

    /** @var AssignmentService */
    private $assignments;

    public function __construct()
    {
        $this->bootstrap = true;
        /* The LITERAL: parent::__construct() runs before the module autoloader. */
        $this->table = 'ts_stag';
        $this->lang = false;
        parent::__construct();

        $this->repository = new SuperTagRepository();
        $this->assignments = new AssignmentService($this->repository);
    }

    public function initContent()
    {
        $this->handleActions();

        $idLang = (int) $this->context->language->id;
        $languages = Language::getLanguages(true);
        $types = $this->repository->types();
        $tags = $this->repository->tags();
        $assigned = $this->repository->assignments();
        $parents = $this->repository->parents();
        $home = AssignmentService::home();
        $containers = AssignmentService::containers();
        $all = array_keys($tags);
        $label = static function (array $names) use ($idLang): string {
            return (string) ($names[$idLang] ?? (reset($names) ?: '—'));
        };

        $tagCount = [];
        $useCount = [];

        foreach ($tags as $id => $t) {
            $tagCount[(int) $t['id_ts_stag_type']] = ($tagCount[(int) $t['id_ts_stag_type']] ?? 0) + 1;
        }

        foreach ($assigned as $ids) {
            foreach ($ids as $id) {
                $useCount[$id] = ($useCount[$id] ?? 0) + 1;
            }
        }

        $typeRows = [];

        foreach ($types as $id => $t) {
            $typeRows[] = $t + ['id' => $id, 'label' => $label($t['names']), 'tags' => $tagCount[$id] ?? 0];
        }

        $tagRows = [];

        foreach ($tags as $id => $t) {
            $type = $types[(int) $t['id_ts_stag_type']] ?? null;
            $tagRows[] = $t + ['id' => $id, 'label' => $label($t['names']), 'type_label' => $type ? $label($type['names']) : '—',
                'categories' => $useCount[$id] ?? 0];
        }

        /* the tree: what each category carries, and what it may still choose */
        $treeRows = [];

        foreach ($this->repository->tree($home, $idLang) as $id => $c) {
            $carries = $assigned[$id] ?? [];
            $isContainer = in_array($id, $containers, true);
            $allowed = $isContainer ? [] : TagRules::allowed(in_array($c['parent'], $containers, true), $assigned[$c['parent']] ?? [], $all);
            $chips = [];

            foreach ($carries as $idTag) {
                if (isset($tags[$idTag])) {
                    $chips[] = ['id' => $idTag, 'label' => $label($tags[$idTag]['names']),
                        'cascade' => count(TagRules::cascade($id, $idTag, $parents, $assigned)) - 1];
                }
            }

            $offer = [];

            foreach (array_diff($allowed, $carries) as $idTag) {
                if (isset($tags[$idTag])) {
                    $offer[] = ['id' => $idTag, 'label' => $label($tags[$idTag]['names'])];
                }
            }

            $treeRows[] = $c + ['chips' => $chips, 'offer' => $offer, 'top' => in_array($c['parent'], $containers, true), 'container' => $isContainer];
        }

        $editType = (int) Tools::getValue('st_type');
        $editTag = (int) Tools::getValue('st_tag');

        $this->context->smarty->assign([
            'st_languages' => $languages,
            'st_types' => $typeRows,
            'st_tags' => $tagRows,
            'st_tree' => $treeRows,
            'st_violations' => count(TagRules::prune($parents, $assigned, $containers)),
            'st_container_choices' => array_values(array_filter($this->repository->tree($home, $idLang), static function (array $c) use ($home): bool {
                return $c['parent'] === $home;
            })),
            'st_containers' => $containers,
            'st_type_form' => $editType > 0 && isset($types[$editType]) ? $types[$editType] + ['id' => $editType] : null,
            'st_tag_form' => $editTag > 0 && isset($tags[$editTag]) ? $tags[$editTag] + ['id' => $editTag] : null,
            'st_type_options' => array_map(static function (array $t) use ($label): string {
                return $label($t['names']);
            }, $types),
            'st_can_add' => $this->access('add'),
            'st_can_edit' => $this->access('edit'),
            'st_can_delete' => $this->access('delete'),
            'st_action' => self::$currentIndex . '&token=' . $this->token,
        ]);

        $this->content .= $this->context->smarty->fetch(_PS_MODULE_DIR_ . 'twizasupertags/views/templates/admin/supertags.tpl');

        parent::initContent();
    }

    private function handleActions(): void
    {
        if (!Tools::isSubmit('submitTwizaSuperTags') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        $employee = (int) $this->context->employee->id;
        $action = (string) Tools::getValue('st_do');
        $id = (int) Tools::getValue('st_id');
        $needs = [
            'save_type' => $id > 0 ? 'edit' : 'add',
            'save_tag' => $id > 0 ? 'edit' : 'add',
            'assign' => 'edit',
            'unassign' => 'delete',
            'repair' => 'edit',
            'set_containers' => 'edit',
        ];

        if (!isset($needs[$action])) {
            $this->errors[] = $this->module->t('That action is not available.');

            return;
        }

        if (!$this->access($needs[$action])) {
            $this->errors[] = $this->module->t('You do not have permission to do that here.');

            return;
        }

        switch ($action) {
            case 'save_type':
                $this->saveType($id);
                break;
            case 'save_tag':
                $this->saveTag($id);
                break;
            case 'assign':
                $why = $this->assignments->assign((int) Tools::getValue('st_tag_id'), (int) Tools::getValue('st_category'), $employee);
                if ($why === '') {
                    $this->confirmations[] = $this->module->t('The tag is given to the category.');
                } else {
                    $this->errors[] = $this->module->t($why);
                }
                break;
            case 'unassign':
                $lost = $this->assignments->unassign((int) Tools::getValue('st_tag_id'), (int) Tools::getValue('st_category'), $employee);
                $this->confirmations[] = count($lost) > 1
                    ? sprintf($this->module->t('The tag is taken off the category and off the categories under it that carried it: %d in all.'), count($lost))
                    : $this->module->t('The tag is taken off the category.');
                break;
            case 'set_containers':
                $this->assignments->setContainers(array_map('intval', (array) Tools::getValue('st_containers', [])));
                $removed = $this->assignments->repair((int) $this->context->employee->id);
                $this->confirmations[] = $this->module->t('The containers are saved.')
                    . ($removed ? ' ' . sprintf($this->module->t('Assignments the tree no longer allows, taken away: %d.'), array_sum(array_map('count', $removed))) : '');
                break;
            case 'repair':
                $removed = $this->assignments->repair($employee);
                $n = array_sum(array_map('count', $removed));
                $this->confirmations[] = $n > 0
                    ? sprintf($this->module->t('Assignments the tree no longer allows, taken away: %d.'), $n)
                    : $this->module->t('Every assignment follows the rule. Nothing to change.');
                break;
        }
    }

    /** @return array<int, string> id_lang => name, refusing an empty or invalid one */
    private function postedNames(): ?array
    {
        $names = [];

        foreach (Language::getLanguages(true) as $language) {
            $name = trim((string) Tools::getValue('st_name_' . (int) $language['id_lang']));
            $why = TagRules::refuseName($name);

            if ($why !== '') {
                $this->errors[] = $language['iso_code'] . ' — ' . $this->module->t($why);

                return null;
            }

            $names[(int) $language['id_lang']] = $name;
        }

        /* the switched-off languages take the default language's name */
        $default = $names[(int) Configuration::get('PS_LANG_DEFAULT')] ?? reset($names);

        foreach (Language::getLanguages(false) as $language) {
            $names[(int) $language['id_lang']] = $names[(int) $language['id_lang']] ?? $default;
        }

        return $names;
    }

    private function saveType(int $id): void
    {
        $code = strtolower(trim((string) Tools::getValue('st_code')));

        if (!TagRules::isValidCode($code)) {
            $this->errors[] = $this->module->t('The code is made of lower-case letters, digits and _, starting with a letter.');

            return;
        }

        if ($this->repository->codeTaken($code, $id)) {
            $this->errors[] = $this->module->t('Another type already has this code.');

            return;
        }

        $names = $this->postedNames();

        if ($names === null) {
            return;
        }

        $saved = $this->repository->saveType($id, [
            'code' => $code,
            'active' => (int) (bool) Tools::getValue('st_active'),
            'place_marketplace' => (int) (bool) Tools::getValue('st_place_marketplace'),
            'place_header' => (int) (bool) Tools::getValue('st_place_header'),
            'place_chips' => (int) (bool) Tools::getValue('st_place_chips'),
        ], $names);

        if ($saved > 0) {
            $this->confirmations[] = $this->module->t('The type is saved.');
        } else {
            $this->errors[] = $this->module->t('The type could not be saved.');
        }
    }

    private function saveTag(int $id): void
    {
        $idType = (int) Tools::getValue('st_type_id');

        if (!isset($this->repository->types()[$idType])) {
            $this->errors[] = $this->module->t('Choose the tag\'s type.');

            return;
        }

        $names = $this->postedNames();

        if ($names === null) {
            return;
        }

        if ($this->repository->saveTag($id, $idType, (int) (bool) Tools::getValue('st_active'), $names) > 0) {
            $this->confirmations[] = $this->module->t('The tag is saved.');
        } else {
            $this->errors[] = $this->module->t('The tag could not be saved.');
        }
    }
}
