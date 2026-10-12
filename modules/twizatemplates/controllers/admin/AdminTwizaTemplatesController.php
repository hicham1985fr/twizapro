<?php
/**
 * TWIZA Templates — Back Office: « Catalogue ▸ Modèles de produits ».
 *
 * One screen, two views:
 *   · the list — every template, what it sets, how many products came from
 *     it, on/off, edit, delete; « Nouveau modèle » and « Créer depuis un
 *     produit » (an ID or a reference);
 *   · the form — names FR/AR, then each part a template may set, every one
 *     optional: categories and the default one, collections, one value per
 *     feature, badges, base texts, tax / visibility / condition / weight.
 *
 * Rights are PrestaShop's own, per act (add / edit / delete), copied from
 * « Produits » at install. Every write is a POST carrying the screen token.
 *
 * NOTHING HERE SENDS ANYTHING, AND NOTHING HERE TOUCHES A PRODUCT (step 1).
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Templates\Application\BulkRunner;
use Twiza\Templates\Application\ProductFromTemplate;
use Twiza\Templates\Application\TemplateApplier;
use Twiza\Templates\Domain\NewProductInput;
use Twiza\Templates\Domain\TemplateSpec;
use Twiza\Templates\Extension\TemplateElements;
use Twiza\Templates\Infrastructure\CatalogueReader;
use Twiza\Templates\Infrastructure\ProductFinder;
use Twiza\Templates\Infrastructure\RunRepository;
use Twiza\Templates\Infrastructure\TemplateRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTwizaTemplatesController extends ModuleAdminController
{
    private const DOMAIN = 'Modules.Twizatemplates.Admin';

    /** Photos sent with one new product. */
    public const MAX_IMAGES = 10;

    /** @var TemplateRepository */
    private $templates;

    /** @var CatalogueReader */
    private $catalogue;

    public function __construct()
    {
        $this->bootstrap = true;
        /* The LITERAL: parent::__construct() runs before the module autoloader. */
        $this->table = 'ts_product_template';
        $this->lang = false;
        parent::__construct();

        require_once _PS_MODULE_DIR_ . 'twizatemplates/config/autoload.php';
        $this->templates = new TemplateRepository();
        $this->catalogue = new CatalogueReader();
    }

    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);
        /* The host's CDN keeps a file a week, per encoding: the version in the
           address is what makes a changed stylesheet reach the browser. */
        $css = _PS_MODULE_DIR_ . 'twizatemplates/views/css/admin.css';
        $this->addCSS(_MODULE_DIR_ . 'twizatemplates/views/css/admin.css?v=' . (int) @filemtime($css));
    }

    public function initContent()
    {
        $idLang = (int) $this->context->language->id;

        /* Step 2 — « Nouveau produit depuis un modèle »: its own view. */
        if (Tools::isSubmit('submitTwizaProductCreate') || Tools::getIsset('tp_new')) {
            $this->content = $this->productCreation($idLang);
            parent::initContent();

            return;
        }

        /* Step 4 — a template applied to many products, its progress, its undo. */
        if (Tools::isSubmit('submitTwizaBulkStart') || Tools::isSubmit('submitTwizaRunStep')
            || Tools::isSubmit('submitTwizaRunUndo') || Tools::getIsset('tt_run')) {
            $this->content = $this->runView($idLang);
            parent::initContent();

            return;
        }

        if (Tools::getIsset('tt_bulk')) {
            $this->content = $this->bulkSelection($idLang);
            parent::initContent();

            return;
        }

        $view = $this->handleActions();

        if ($view !== null) {
            $this->content = $this->renderForm2($view['spec'], $view['errors'], $view['from']);
        } else {
            $this->content = $this->renderList2($idLang);
        }

        parent::initContent();
    }

    /**
     * POST actions; GET opens a form. Returns what the form should show, or
     * null for the list.
     *
     * @return array{spec: array<string, mixed>, errors: string[], from: string}|null
     */
    private function handleActions(): ?array
    {
        $employee = (int) $this->context->employee->id;
        $langIds = $this->langIds();

        if (Tools::isSubmit('submitTwizaTemplate')) {
            $id = (int) Tools::getValue('id_template');

            if (!$this->can($id > 0 ? 'edit' : 'add')) {
                $this->errors[] = $this->t('You do not have permission to do that.');

                return null;
            }

            $post = Tools::getValue('tt');
            $spec = TemplateSpec::fromPost(is_array($post) ? $post : [], $langIds, array_keys(TemplateElements::all()));
            $problems = TemplateSpec::problems($spec, $this->known($langIds));

            if ($problems !== []) {
                $spec['id'] = $id;

                return ['spec' => $spec, 'errors' => array_map([$this, 't'], $problems), 'from' => ''];
            }

            $saved = $this->templates->save($id, $spec, $employee);

            if ($saved < 1) {
                $spec['id'] = $id;

                return ['spec' => $spec, 'errors' => [$this->t('The template could not be saved. Nothing was changed.')], 'from' => ''];
            }

            $this->confirmations[] = $id > 0
                ? $this->t('Template saved. Products already made from it are unchanged; they follow it only when you re-apply it.')
                : $this->t('Template created. It can now be used to create a product.');

            return null;
        }

        if (Tools::isSubmit('submitTwizaTemplateDelete')) {
            if (!$this->can('delete')) {
                $this->errors[] = $this->t('You do not have permission to do that.');
            } elseif ($this->templates->delete((int) Tools::getValue('id_template'))) {
                $this->confirmations[] = $this->t('Template deleted. The products made from it keep everything it gave them.');
            }

            return null;
        }

        if (Tools::isSubmit('submitTwizaTemplateToggle')) {
            if (!$this->can('edit')) {
                $this->errors[] = $this->t('You do not have permission to do that.');
            } else {
                $this->templates->setActive((int) Tools::getValue('id_template'), (bool) Tools::getValue('active'), $employee);
            }

            return null;
        }

        if (Tools::getIsset('tt_new')) {
            return ['spec' => $this->blank($langIds), 'errors' => [], 'from' => ''];
        }

        if (Tools::getIsset('tt_from')) {
            return $this->fromProduct(trim((string) Tools::getValue('tt_from')), $langIds);
        }

        $edit = (int) Tools::getValue('tt_edit');

        if ($edit > 0) {
            $spec = $this->templates->get($edit);

            if ($spec === null) {
                $this->errors[] = $this->t('That template no longer exists.');

                return null;
            }

            return ['spec' => $spec, 'errors' => [], 'from' => ''];
        }

        return null;
    }

    /** « Créer depuis un produit »: the form, filled from the product, not yet saved. */
    private function fromProduct(string $ref, array $langIds): ?array
    {
        $idProduct = ctype_digit($ref) ? (int) $ref : 0;

        if ($idProduct < 1 && $ref !== '') {
            $idProduct = (int) Db::getInstance()->getValue('SELECT `id_product` FROM `' . _DB_PREFIX_ . 'product`
                WHERE `reference` = \'' . pSQL($ref) . '\' ORDER BY `id_product` ASC');
        }

        $product = $idProduct > 0 ? $this->catalogue->product($idProduct, (int) $this->context->language->id) : null;

        if ($product === null) {
            $this->errors[] = $this->t('No product has that ID or reference.');

            return null;
        }

        $spec = $this->blank($langIds);
        $known = $this->known($langIds);
        $spec['categories'] = array_values(array_intersect($product['categories'], $known['categories']));
        $spec['default_category'] = in_array($product['default_category'], $spec['categories'], true) ? $product['default_category'] : 0;
        $spec['features'] = $product['features'];
        $spec['tax'] = $product['tax'] > 0 ? $product['tax'] : null;
        $spec['visibility'] = $product['visibility'];
        $spec['condition'] = $product['condition'];
        $spec['weight'] = $product['weight'] > 0 ? $product['weight'] : null;

        foreach (TemplateElements::all() as $key => $provider) {
            try {
                $spec['elements'][$key] = array_values(array_intersect(
                    array_map('intval', $provider->onProduct($idProduct)),
                    $known['options'][$key] ?? []
                ));
            } catch (\Throwable $e) {
                $spec['elements'][$key] = [];
            }
        }

        $this->informations[] = $this->t('The form below is filled from the product. Name the template, remove what should not be shared, then save.');

        return ['spec' => $spec, 'errors' => [], 'from' => $product['name']];
    }

    /** @return array<string, mixed> */
    private function blank(array $langIds): array
    {
        return [
            'id' => 0,
            'active' => true,
            'names' => array_fill_keys($langIds, ''),
            'categories' => [],
            'default_category' => 0,
            'features' => [],
            'elements' => array_fill_keys(array_keys(TemplateElements::all()), []),
            'description_short' => array_fill_keys($langIds, null),
            'description' => array_fill_keys($langIds, null),
            'tax' => null,
            'visibility' => null,
            'condition' => null,
            'weight' => null,
        ];
    }

    /** What exists on this shop, for TemplateSpec::problems(). */
    private function known(array $langIds): array
    {
        $idLang = (int) $this->context->language->id;
        $options = [];

        foreach (TemplateElements::all() as $key => $provider) {
            try {
                $options[$key] = array_map('intval', array_keys($provider->options($idLang)));
            } catch (\Throwable $e) {
                $options[$key] = [];
            }
        }

        $features = [];

        foreach ($this->catalogue->features($idLang) as $idFeature => $f) {
            $features[$idFeature] = array_map('intval', array_keys($f['values']));
        }

        return [
            'langs' => $langIds,
            'categories' => array_map('intval', array_keys($this->catalogue->categories($idLang, $options['collections'] ?? []))),
            'features' => $features,
            'taxes' => array_map('intval', array_keys($this->catalogue->taxes())),
            'options' => $options,
        ];
    }

    private function renderList2(int $idLang): string
    {
        $rows = $this->templates->all($idLang);

        foreach ($rows as &$row) {
            $spec = $this->templates->get((int) $row['id_ts_product_template']);
            $row['summary'] = $spec === null ? '' : $this->summary($spec, $idLang);
        }
        unset($row);

        $this->context->smarty->assign([
            'tt_view' => 'list',
            'tt_rows' => $rows,
            'tt_url' => $this->context->link->getAdminLink('AdminTwizaTemplates'),
            'tt_can_add' => $this->can('add'),
            'tt_can_create' => $this->canCreateProducts() && array_filter($rows, static function ($t) { return (int) $t['active'] === 1; }) !== [],
            'tt_can_edit' => $this->can('edit'),
            'tt_can_delete' => $this->can('delete'),
            'tt_complete' => TemplateElements::complete(),
            'tt_can_bulk' => $this->canBulk(),
            'tt_runs' => $this->runRows($idLang),
        ]);

        return $this->module->fetch('module:twizatemplates/views/templates/admin/templates.tpl');
    }

    /** @param array<string, mixed> $spec */
    private function renderForm2(array $spec, array $errors, string $from): string
    {
        $idLang = (int) $this->context->language->id;
        $providers = TemplateElements::all();
        $elements = [];

        foreach ($providers as $key => $provider) {
            try {
                $options = $provider->options($idLang);
            } catch (\Throwable $e) {
                $options = [];
            }

            $elements[$key] = ['label' => $this->elementLabel($key), 'hint' => $this->elementHint($key), 'options' => $options];
        }

        $this->errors = array_merge($this->errors, $errors);

        $this->context->smarty->assign([
            'tt_view' => 'form',
            'tt_spec' => $spec,
            'tt_from' => $from,
            'tt_url' => $this->context->link->getAdminLink('AdminTwizaTemplates'),
            'tt_langs' => Language::getLanguages(true),
            'tt_categories' => $this->catalogue->categories($idLang, array_keys($elements['collections']['options'] ?? [])),
            'tt_features' => $this->catalogue->features($idLang),
            'tt_elements' => $elements,
            'tt_taxes' => $this->catalogue->taxes(),
            'tt_visibilities' => [
                'both' => $this->t('Everywhere'),
                'catalog' => $this->t('Catalogue only'),
                'search' => $this->t('Search only'),
                'none' => $this->t('Nowhere'),
            ],
            'tt_conditions' => [
                'new' => $this->t('New'),
                'used' => $this->t('Used'),
                'refurbished' => $this->t('Refurbished'),
            ],
            'tt_complete' => TemplateElements::complete(),
            'tt_can_save' => $this->can((int) ($spec['id'] ?? 0) > 0 ? 'edit' : 'add'),
        ]);

        return $this->module->fetch('module:twizatemplates/views/templates/admin/templates.tpl');
    }

    /**
     * Step 2 — a new product from a template: the form, its submission, and
     * the account of what was done.
     */
    private function productCreation(int $idLang): string
    {
        $langIds = $this->langIds();
        $templates = array_values(array_filter($this->templates->all($idLang), static function ($t) {
            return (int) $t['active'] === 1;
        }));
        $posted = Tools::getValue('tp');
        $chosen = (int) Tools::getValue('tp_template', is_array($posted) ? ($posted['template'] ?? 0) : 0);
        $input = NewProductInput::fromPost(['template' => $chosen], $langIds);
        $result = null;
        $errors = [];

        if (!$this->canCreateProducts()) {
            $this->errors[] = $this->t('You do not have permission to do that.');

            return $this->renderList2($idLang);
        }

        if (Tools::isSubmit('submitTwizaProductCreate')) {
            $post = Tools::getValue('tp');
            $input = NewProductInput::fromPost(is_array($post) ? $post : [], $langIds);
            $chosen = (int) $input['template'];
            $errors = array_map([$this, 't'], NewProductInput::problems($input, $langIds));
            $spec = $chosen > 0 ? $this->templates->get($chosen) : null;

            if ($chosen > 0 && ($spec === null || !$spec['active'])) {
                $errors[] = $this->t('That template no longer exists.');
            }

            [$images, $imageErrors] = $this->uploadedImages();
            $errors = array_merge($errors, $imageErrors);

            if ($errors === [] && $spec !== null) {
                $service = new ProductFromTemplate($this->get('prestashop.core.command_bus'), $this->templates);
                $result = $service->create($spec, $input, $images, (int) $this->context->employee->id, (int) $this->context->shop->id);

                foreach ($result['errors'] as $e) {
                    $errors[] = $this->t('PrestaShop refused the product; nothing was created: %s', ['%s' => $e]);
                }
            }

            foreach ($images as $tmp) {
                @unlink($tmp);
            }

            if ($result !== null && $result['ok']) {
                return $this->renderCreated($result, $spec, $input, $idLang);
            }
        }

        $this->errors = array_merge($this->errors, $errors);
        $spec = $chosen > 0 ? $this->templates->get($chosen) : null;

        $this->context->smarty->assign([
            'tt_view' => 'create',
            'tt_url' => $this->context->link->getAdminLink('AdminTwizaTemplates'),
            'tt_langs' => Language::getLanguages(true),
            'tt_complete' => TemplateElements::complete(),
            'tp_templates' => $templates,
            'tp_chosen' => $chosen,
            'tp_summary' => $spec === null ? '' : $this->summary($spec, $idLang),
            'tp_base' => $spec === null ? null : ['short' => $spec['description_short'], 'long' => $spec['description']],
            'tp_input' => $input,
            'tp_max_mb' => (int) Configuration::get('PS_LIMIT_UPLOAD_IMAGE_VALUE') ?: 8,
        ]);

        return $this->module->fetch('module:twizatemplates/views/templates/admin/templates.tpl');
    }

    /** The account of a product just made, and the way to it. */
    private function renderCreated(array $result, array $spec, array $input, int $idLang): string
    {
        $labels = [
            'texts' => $this->t('names, texts, price and settings'),
            'categories' => $this->t('categories'),
            'features' => $this->t('features'),
            'stock' => $this->t('quantity'),
            'photos' => $this->t('photos'),
            'badges' => $this->t('Badges'),
            'collections' => $this->t('Collections'),
        ];
        $done = [];

        foreach ($result['done'] as $k) {
            $done[] = $labels[$k] ?? $k;
        }

        $warnings = [];

        foreach ($result['warnings'] as $w) {
            $warnings[] = strpos($w, 'missing:') === 0
                ? $this->t('%s were not given: the module that gives them did not answer.', ['%s' => $this->elementLabel(substr($w, 8))])
                : $w;
        }

        $this->context->smarty->assign([
            'tt_view' => 'created',
            'tt_url' => $this->context->link->getAdminLink('AdminTwizaTemplates'),
            'tt_complete' => true,
            'tp_id' => (int) $result['id'],
            'tp_name' => (string) ($input['names'][$idLang] ?? reset($input['names'])),
            'tp_template_name' => (string) ($spec['names'][$idLang] ?? ''),
            'tp_template_id' => (int) $spec['id'],
            'tp_done' => implode(', ', $done),
            'tp_warnings' => $warnings,
            'tp_active' => !empty($input['active']),
            'tp_edit_url' => $this->context->link->getAdminLink('AdminProducts', true, ['route' => 'admin_products_edit', 'productId' => (int) $result['id']]),
        ]);

        return $this->module->fetch('module:twizatemplates/views/templates/admin/templates.tpl');
    }

    /**
     * The photos sent with the form, checked as PrestaShop checks them, moved
     * to temporary files. At most MAX_IMAGES.
     *
     * @return array{0: string[], 1: string[]} paths, errors
     */
    private function uploadedImages(): array
    {
        $files = $_FILES['tp_images'] ?? null;
        $paths = [];
        $errors = [];

        if (!is_array($files) || !is_array($files['name'] ?? null)) {
            return [[], []];
        }

        $max = ((int) Configuration::get('PS_LIMIT_UPLOAD_IMAGE_VALUE') ?: 8) * 1024 * 1024;

        foreach (array_keys($files['name']) as $i) {
            if ((int) $files['error'][$i] === UPLOAD_ERR_NO_FILE || (string) $files['name'][$i] === '') {
                continue;
            }

            if (count($paths) >= self::MAX_IMAGES) {
                $errors[] = $this->t('At most %n% photos at a time.', ['%n%' => self::MAX_IMAGES]);
                break;
            }

            $file = ['name' => $files['name'][$i], 'type' => $files['type'][$i], 'tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i], 'size' => $files['size'][$i]];
            $why = ImageManager::validateUpload($file, $max, ['jpg', 'jpeg', 'png', 'webp', 'gif']);

            if ($why) {
                $errors[] = $file['name'] . ' : ' . $why;
                continue;
            }

            /* validateUpload trusts the type the browser sent; a text file
               named .jpg passes it and is only refused by PrestaShop once the
               product exists. Read the picture itself, before anything is made. */
            if (@getimagesize((string) $file['tmp_name']) === false) {
                $errors[] = $file['name'] . ' : ' . $this->t('this file is not a photo.');
                continue;
            }

            $tmp = tempnam(_PS_TMP_IMG_DIR_, 'ttp');

            if ($tmp === false || !move_uploaded_file($file['tmp_name'], $tmp)) {
                $errors[] = $file['name'] . ' : ' . $this->t('the photo could not be read.');
                continue;
            }

            $paths[] = $tmp;
        }

        if ($errors !== []) {
            foreach ($paths as $p) {
                @unlink($p);
            }

            return [[], $errors];
        }

        return [$paths, []];
    }

    /**
     * Step 4 — choose the products, see for each what would change.
     */
    private function bulkSelection(int $idLang): string
    {
        if (!$this->canBulk()) {
            $this->errors[] = $this->t('You do not have permission to do that.');

            return $this->renderList2($idLang);
        }

        $spec = $this->templates->get((int) Tools::getValue('tt_bulk'));

        if ($spec === null) {
            $this->errors[] = $this->t('That template no longer exists.');

            return $this->renderList2($idLang);
        }

        $filter = [
            'category' => (int) Tools::getValue('tb_category'),
            'value' => (int) Tools::getValue('tb_value'),
            'q' => trim((string) Tools::getValue('tb_q')),
            'template' => Tools::getValue('tb_mine') ? (int) $spec['id'] : 0,
        ];
        $narrowed = $filter['category'] > 0 || $filter['value'] > 0 || $filter['q'] !== '' || $filter['template'] > 0;
        $found = $narrowed ? (new ProductFinder())->find($filter, $idLang) : ['rows' => [], 'total' => 0];
        $applier = new TemplateApplier(null, $this->templates);
        $names = $this->labels($idLang);
        $rows = [];

        foreach ($found['rows'] as $row) {
            $now = $applier->snapshot((int) $row['id_product'], (int) $this->context->shop->id);

            if ($now === null) {
                continue;
            }

            $plan = TemplateApplier::plan($spec, $now);
            $rows[] = $row + ['changes' => $this->describe($plan, $names), 'empty' => TemplateApplier::isEmpty($plan)];
        }

        $features = [];

        foreach ($this->catalogue->features($idLang) as $fid => $f) {
            if ($f['values'] !== []) {
                $features[$f['name']] = $f['values'];
            }
        }

        $this->context->smarty->assign([
            'tt_view' => 'bulk',
            'tt_url' => $this->context->link->getAdminLink('AdminTwizaTemplates'),
            'tt_complete' => TemplateElements::complete(),
            'tb_spec' => $spec,
            'tb_name' => (string) ($spec['names'][$idLang] ?? ''),
            'tb_summary' => $this->summary($spec, $idLang),
            'tb_filter' => $filter,
            'tb_narrowed' => $narrowed,
            'tb_rows' => $rows,
            'tb_total' => (int) $found['total'],
            'tb_limit' => ProductFinder::LIMIT,
            'tb_changing' => count(array_filter($rows, static function ($r) { return !$r['empty']; })),
            'tb_categories' => $this->catalogue->categories($idLang),
            'tb_features' => $features,
        ]);

        return $this->module->fetch('module:twizatemplates/views/templates/admin/templates.tpl');
    }

    /**
     * Step 4 — start a run, take its next batch, start or continue its undo,
     * and show where it stands. Every write is a POST; the page re-posts
     * itself until the run is finished.
     */
    private function runView(int $idLang): string
    {
        if (!$this->canBulk()) {
            $this->errors[] = $this->t('You do not have permission to do that.');

            return $this->renderList2($idLang);
        }

        $runs = new RunRepository();
        $employee = (int) $this->context->employee->id;
        $idShop = (int) $this->context->shop->id;
        $bus = $this->get('prestashop.core.command_bus');
        $runner = new BulkRunner(new TemplateApplier($bus, $this->templates), $runs, $this->templates);
        $idRun = (int) Tools::getValue('tt_run', Tools::getValue('id_run'));

        if (Tools::isSubmit('submitTwizaBulkStart')) {
            $idTemplate = (int) Tools::getValue('id_template');
            $ids = array_map('intval', (array) Tools::getValue('tb_products', []));

            if ($this->templates->get($idTemplate) === null) {
                $this->errors[] = $this->t('That template no longer exists.');

                return $this->renderList2($idLang);
            }

            if ($ids === []) {
                $this->errors[] = $this->t('Choose at least one product.');

                return $this->renderList2($idLang);
            }

            $idRun = $runs->create($idTemplate, Tools::getValue('tb_mine') ? 'reapply' : 'apply', $ids, $employee);
            $runner->step($idRun, $employee, $idShop);
        } elseif (Tools::isSubmit('submitTwizaRunStep')) {
            $run = $runs->get($idRun);

            if ($run !== null && (string) $run['status'] === 'undoing') {
                $runner->undoStep($idRun, $employee, $idShop);
            } else {
                $runner->step($idRun, $employee, $idShop);
            }
        } elseif (Tools::isSubmit('submitTwizaRunUndo')) {
            if ($runner->startUndo($idRun)) {
                $runner->undoStep($idRun, $employee, $idShop);
            }
        }

        $run = $runs->get($idRun);

        if ($run === null) {
            $this->errors[] = $this->t('That run no longer exists.');

            return $this->renderList2($idLang);
        }

        $spec = $this->templates->get((int) $run['id_ts_product_template']);
        $items = $runs->allItems($idRun);
        $names = [];

        if ($items !== []) {
            foreach ((array) Db::getInstance()->executeS('SELECT `id_product`, `name` FROM `' . _DB_PREFIX_ . 'product_lang`
                    WHERE `id_lang` = ' . $idLang . ' AND `id_shop` = ' . $idShop . ' AND `id_product` IN ('
                    . implode(',', array_map('intval', array_column($items, 'id_product'))) . ')') as $p) {
                $names[(int) $p['id_product']] = (string) $p['name'];
            }
        }

        foreach ($items as &$item) {
            $item['name'] = $names[(int) $item['id_product']] ?? ('#' . (int) $item['id_product']);
            $item['edit'] = $this->context->link->getAdminLink('AdminProducts', true, ['route' => 'admin_products_edit', 'productId' => (int) $item['id_product']]);
        }
        unset($item);

        $c = $run['counts'];
        $this->context->smarty->assign([
            'tt_view' => 'run',
            'tt_url' => $this->context->link->getAdminLink('AdminTwizaTemplates'),
            'tt_complete' => TemplateElements::complete(),
            'tr_run' => $run,
            'tr_name' => $spec === null ? '#' . (int) $run['id_ts_product_template'] : (string) ($spec['names'][$idLang] ?? ''),
            'tr_items' => $items,
            'tr_states' => $this->stateLabels(),
            'tr_busy' => in_array((string) $run['status'], ['running', 'undoing'], true),
            'tr_done' => (int) ($c['applied'] ?? 0) + (int) ($c['skipped'] ?? 0) + (int) ($c['failed'] ?? 0) + (int) ($c['undone'] ?? 0),
        ]);

        return $this->module->fetch('module:twizatemplates/views/templates/admin/templates.tpl');
    }

    /** @return array<string, string> */
    private function stateLabels(): array
    {
        return [
            'pending' => $this->t('waiting'),
            'applying' => $this->t('in progress'),
            'applied' => $this->t('applied'),
            'skipped' => $this->t('nothing to change'),
            'failed' => $this->t('failed'),
            'undone' => $this->t('taken back'),
            'running' => $this->t('in progress'),
            'done' => $this->t('finished'),
            'undoing' => $this->t('being taken back'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function runRows(int $idLang): array
    {
        $rows = (new RunRepository())->latest(8);
        $states = $this->stateLabels();

        foreach ($rows as &$r) {
            $spec = $this->templates->get((int) $r['id_ts_product_template']);
            $r['template'] = $spec === null ? '#' . (int) $r['id_ts_product_template'] : (string) ($spec['names'][$idLang] ?? '');
            $r['status_label'] = $states[(string) $r['status']] ?? (string) $r['status'];
        }
        unset($r);

        return $rows;
    }

    /** Names for a preview: categories, feature values, providers' options. */
    private function labels(int $idLang): array
    {
        $cats = [];

        foreach ($this->catalogue->categories($idLang) as $c) {
            $cats[(int) $c['id']] = (string) $c['path'];
        }

        foreach ((array) Db::getInstance()->executeS('SELECT `id_category`, `name` FROM `' . _DB_PREFIX_ . 'category_lang`
                WHERE `id_lang` = ' . $idLang . ' AND `id_shop` = ' . (int) $this->context->shop->id) as $c) {
            $cats[(int) $c['id_category']] = $cats[(int) $c['id_category']] ?? (string) $c['name'];
        }

        $features = [];
        $values = [];

        foreach ($this->catalogue->features($idLang) as $fid => $f) {
            $features[$fid] = $f['name'];
            $values += $f['values'];
        }

        $options = [];

        foreach (TemplateElements::all() as $key => $provider) {
            try {
                $options[$key] = $provider->options($idLang);
            } catch (\Throwable $e) {
                $options[$key] = [];
            }
        }

        return ['categories' => $cats, 'features' => $features, 'values' => $values, 'options' => $options, 'taxes' => $this->catalogue->taxes()];
    }

    /** A plan in words, one short line per kind of change. @return string[] */
    private function describe(array $plan, array $n): array
    {
        $out = [];
        /* from → to, pointing the way the language reads */
        $arrow = empty($this->context->language->is_rtl) ? ' → ' : ' ← ';

        if ($plan['categories_add'] !== []) {
            $out[] = '+ ' . implode(', ', array_map(static function ($id) use ($n) { return $n['categories'][$id] ?? ('#' . $id); }, $plan['categories_add']));
        }

        if ($plan['default'] !== null) {
            $out[] = $this->t('Default category') . ' : ' . ($n['categories'][$plan['default'][0]] ?? '—') . $arrow . ($n['categories'][$plan['default'][1]] ?? '—');
        }

        foreach ($plan['features'] as $fid => [$from, $to]) {
            $out[] = ($n['features'][$fid] ?? '#' . $fid) . ' : ' . ($from > 0 ? ($n['values'][$from] ?? '#' . $from) : '—') . $arrow . ($n['values'][$to] ?? '#' . $to);
        }

        foreach ($plan['elements'] as $key => $ids) {
            $out[] = $this->elementLabel((string) $key) . ' + ' . implode(', ', array_map(static function ($id) use ($n, $key) { return $n['options'][$key][$id] ?? ('#' . $id); }, $ids));
        }

        if ($plan['texts']['description_short'] !== [] || $plan['texts']['description'] !== []) {
            $out[] = $this->t('base texts where the product has none');
        }

        if ($plan['settings'] !== []) {
            $names = ['tax' => $this->t('Tax rule'), 'visibility' => $this->t('Visibility'), 'condition' => $this->t('Condition'), 'weight' => $this->t('Weight (kg)')];
            $out[] = $this->t('settings') . ' : ' . implode(', ', array_map(static function ($k) use ($names) { return $names[$k] ?? $k; }, array_keys($plan['settings'])));
        }

        return $out;
    }

    /** Applying to many products needs the right to edit templates AND products. */
    private function canBulk(): bool
    {
        return $this->can('edit')
            && Access::isGranted('ROLE_MOD_TAB_ADMINPRODUCTS_UPDATE', (int) $this->context->employee->id_profile);
    }

    /** Making a product needs the right to make products, not only templates. */
    private function canCreateProducts(): bool
    {
        return $this->can('add')
            && Access::isGranted('ROLE_MOD_TAB_ADMINPRODUCTS_CREATE', (int) $this->context->employee->id_profile);
    }

    /** One line: what a template sets, in words. */
    private function summary(array $spec, int $idLang): string
    {
        $parts = [];

        if ($spec['categories'] !== []) {
            $parts[] = count($spec['categories']) === 1 ? $this->t('1 category') : $this->t('%n% categories', ['%n%' => count($spec['categories'])]);
        }

        if ($spec['features'] !== []) {
            $parts[] = count($spec['features']) === 1 ? $this->t('1 feature') : $this->t('%n% features', ['%n%' => count($spec['features'])]);
        }

        foreach ((array) $spec['elements'] as $key => $ids) {
            if ($ids !== []) {
                $parts[] = $this->elementLabel((string) $key) . ' : ' . count($ids);
            }
        }

        if (array_filter((array) $spec['description_short']) !== [] || array_filter((array) $spec['description']) !== []) {
            $parts[] = $this->t('base texts');
        }

        if ($spec['tax'] !== null || $spec['visibility'] !== null || $spec['condition'] !== null || $spec['weight'] !== null) {
            $parts[] = $this->t('settings');
        }

        return $parts === [] ? $this->t('Sets nothing yet') : implode(' · ', $parts);
    }

    private function elementLabel(string $key): string
    {
        switch ($key) {
            case 'badges':
                return $this->t('Badges');
            case 'collections':
                return $this->t('Collections');
            default:
                return $key;
        }
    }

    private function elementHint(string $key): string
    {
        switch ($key) {
            case 'badges':
                return $this->t('Descriptive badges only. A badge that needs proof (ONSSA, organic…) is never given by a template.');
            case 'collections':
                return $this->t('The product is added at the end of each collection\'s order.');
            default:
                return '';
        }
    }

    /** @return int[] */
    private function langIds(): array
    {
        return array_map('intval', array_column(Language::getLanguages(true), 'id_lang'));
    }

    /** PrestaShop's own right for this tab: add / edit / delete. */
    private function can(string $action): bool
    {
        return (bool) parent::access($action);
    }

    private function t(string $s, array $params = []): string
    {
        return $this->trans($s, $params, self::DOMAIN);
    }
}
