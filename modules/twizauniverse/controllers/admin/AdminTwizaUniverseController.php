<?php
/**
 * TWIZA Universe — the univers screen (ADR-331 step 2c).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE LIST, ONE UNIVERS AT A TIME.                                      │
 * │                                                                        │
 * │  The list: every univers, its scope, categories, products, and         │
 * │  whether it is open. One univers: its page (name, address, line,      │
 * │  story, photo, search-engine title and description, per language),    │
 * │  its scope (regions, provinces, cities, localities — any mix), the    │
 * │  categories it admits, and the products put in it by hand.            │
 * │                                                                        │
 * │  « Maroc », the root, is the Marketplace: its scope is the whole      │
 * │  country and stays so, it is never switched off and never deleted.   │
 * │  A univers an old address still sends visitors to is never deleted   │
 * │  either. The code is fixed once created — the data scripts and the    │
 * │  ledgers know a univers by it.                                         │
 * │                                                                        │
 * │  Products the membership engine will add (step 3) are shown, marked,   │
 * │  and not removable here: taking one out will be an exclusion.        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Every write is POST, token- and permission-checked, logged, and answered
 * by a redirect (a reload never repeats it). The controller holds no SQL.
 *
 * @license Proprietary
 */

use Twiza\Universe\Extension\Partners;
use Twiza\Universe\Infrastructure\FormLanguages;
use Twiza\Universe\Universe\Application\MembershipEngine;
use Twiza\Universe\Universe\Application\UniverseDirectory;
use Twiza\Universe\Universe\Domain\Scope;
use Twiza\Universe\Universe\Domain\StoryHtml;
use Twiza\Universe\Universe\Domain\UniverseHealth;
use Twiza\Universe\Universe\Domain\UniverseRules;
use Twiza\Universe\Universe\Infrastructure\HeroImageStore;
use Twiza\Universe\Universe\Infrastructure\LineageRepository;
use Twiza\Universe\Universe\Infrastructure\MembershipRepository;
use Twiza\Universe\Universe\Infrastructure\OriginSync;
use Twiza\Universe\Universe\Infrastructure\PlaceDirectory;
use Twiza\Universe\Universe\Infrastructure\UniverseRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTwizaUniverseController extends ModuleAdminController
{
    /** The confirmations a redirect may carry, by key: nothing else is ever printed from the URL. */
    private const DONE = [
        'saved' => 'Univers saved.',
        'created' => 'Univers created. Now give it a scope and its categories.',
        'place' => 'Scope updated.',
        'category' => 'Categories updated.',
        'type' => 'Product types updated.',
        'product' => 'Products updated.',
        'toggled' => 'Univers updated.',
        'deleted' => 'Univers deleted.',
        'ruled' => 'The rule was applied.',
        'unchanged' => 'The rule had nothing to change.',
        'excluded' => 'The product is excluded from this univers.',
        'lifted' => 'The exclusion is lifted.',
        'auto' => 'Automatic runs updated.',
        'undone' => 'The run was undone. Automatic runs are paused.',
        'pages' => 'The visibility of the univers, region and city pages is updated.',
    ];

    /** @var UniverseRepository */
    private $repository;

    /** @var PlaceDirectory */
    private $places;

    /** @var int */
    private $defaultLangId;

    public function __construct()
    {
        $this->bootstrap = true;
        $this->display = 'view';
        $this->table = 'configuration';
        $this->lang = false;

        parent::__construct();

        $this->repository = new UniverseRepository();
        $this->places = new PlaceDirectory();
        $this->defaultLangId = (int) Configuration::get('PS_LANG_DEFAULT');
        $this->meta_title = $this->module->t('Univers');
    }

    public function initPageHeaderToolbar()
    {
        $this->page_header_toolbar_title = $this->module->t('Univers');
        $this->page_header_toolbar_btn = [];

        if ((int) Tools::getValue('id_ts_universe') < 1 && !Tools::getIsset('add') && $this->access('add')) {
            $this->page_header_toolbar_btn['new_universe'] = [
                'href' => $this->url(['add' => 1]),
                'desc' => $this->module->t('Add a univers'),
                'icon' => 'process-icon-new',
            ];
        }

        parent::initPageHeaderToolbar();
    }

    public function initToolbar()
    {
        $this->toolbar_btn = [];
    }

    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);
        $this->addCSS($this->module->assetUri('views/css/admin.css'));
        $this->addJS($this->module->assetUri('views/js/admin-universe.js'));
    }

    /** @param array<string, mixed> $params */
    private function url(array $params = []): string
    {
        return self::$currentIndex . '&token=' . $this->token . ($params === [] ? '' : '&' . http_build_query($params));
    }

    /* ═══════════════════════════ actions ═══════════════════════════ */

    public function postProcess()
    {
        $actions = ['submitTsUniverse', 'submitTsUniversePlace', 'submitTsUniversePlaceRemove', 'submitTsUniverseCategory',
            'submitTsUniverseCategoryRemove', 'submitTsUniverseProduct', 'submitTsUniverseProductRemove',
            'submitTsUniverseToggle', 'submitTsUniverseDelete', 'submitTsUniverseRule', 'submitTsUniverseExclude',
            'submitTsUniverseLift', 'submitTsUniverseAuto', 'submitTsUniverseUndo', 'submitTsUniverseType', 'submitTsUniverseTypeRemove', 'submitTsUniversePages'];
        $action = '';

        foreach ($actions as $candidate) {
            if (Tools::isSubmit($candidate)) {
                $action = $candidate;
                break;
            }
        }

        if ($action === '') {
            return parent::postProcess();
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->errors[] = $this->module->t('This action requires a POST request.');

            return parent::postProcess();
        }

        $id = (int) Tools::getValue('id_ts_universe');
        $right = $action === 'submitTsUniverseDelete' ? 'delete' : ($action === 'submitTsUniverse' && $id < 1 ? 'add' : 'edit');

        if (!$this->viewAccess() || !$this->access($right)) {
            $this->errors[] = $this->module->t('You do not have permission to edit this.');

            return parent::postProcess();
        }

        $universe = $id > 0 ? $this->repository->get($id, $this->defaultLangId) : null;

        if ($id > 0 && $universe === null) {
            $this->errors[] = $this->module->t('This univers does not exist.');

            return parent::postProcess();
        }

        switch ($action) {
            case 'submitTsUniverse':
                $this->processUniverseSave($id, $universe);
                break;
            case 'submitTsUniversePlace':
                $this->processUniverseAddPlace($id, $universe);
                break;
            case 'submitTsUniversePlaceRemove':
                $this->processUniverseRemovePlace($id, $universe);
                break;
            case 'submitTsUniverseCategory':
                $this->processUniverseCategory($id, true);
                break;
            case 'submitTsUniverseCategoryRemove':
                $this->processUniverseCategory($id, false);
                break;
            case 'submitTsUniverseProduct':
                $this->processUniverseProduct($id, true);
                break;
            case 'submitTsUniverseProductRemove':
                $this->processUniverseProduct($id, false);
                break;
            case 'submitTsUniverseToggle':
                $this->processUniverseToggle($id, $universe);
                break;
            case 'submitTsUniverseDelete':
                $this->processUniverseDelete($id, $universe);
                break;
            case 'submitTsUniverseRule':
                $this->processUniverseRule($id, $universe);
                break;
            case 'submitTsUniverseExclude':
                $this->processUniverseExclude($id, true);
                break;
            case 'submitTsUniverseLift':
                $this->processUniverseExclude($id, false);
                break;
            case 'submitTsUniverseAuto':
                MembershipEngine::setAutomatic((string) Tools::getValue('auto') === '1');
                $this->done('auto', 0, 'automatic runs ' . (MembershipEngine::isAutomatic() ? 'on' : 'off'));
                break;
            case 'submitTsUniversePages':
                /* 2026-10-12 — publish or unpublish the univers, region and city pages (PageVisibility). */
                Configuration::updateValue(\Twiza\Universe\Universe\Front\PageVisibility::CFG, (string) Tools::getValue('public') === '1' ? '1' : '0');
                PrestaShopLogger::addLog('twizauniverse: pages ' . ((string) Tools::getValue('public') === '1' ? 'published' : 'unpublished'), 1, null, 'TsUniverse', 0, true, (int) $this->context->employee->id);
                $this->redirect_after = $this->url(['tsdone' => 'pages']);
                break;
            case 'submitTsUniverseUndo':
                $this->processUniverseUndo();
                break;
            case 'submitTsUniverseType':
                $this->processUniverseType($id, true);
                break;
            case 'submitTsUniverseTypeRemove':
                $this->processUniverseType($id, false);
                break;
        }

        return parent::postProcess();
    }

    private function done(string $key, int $id, string $what): void
    {
        /* Every write may change who is in a univers: the « Univers » filter follows (step 3b). */
        try {
            (new OriginSync())->sync();
        } catch (\Throwable $e) {
            $this->warnings[] = $this->module->t('The « Univers » filter could not follow; it will at the next automatic run.');
        }

        PrestaShopLogger::addLog('twizauniverse: ' . $what, 1, null, 'TsUniverse', $id, true, (int) $this->context->employee->id);
        $this->redirect_after = $this->url(array_filter(['id_ts_universe' => $id > 0 && $key !== 'deleted' && $key !== 'toggled' ? $id : null,
            'tsdone' => $key]));
    }

    /** @param array<string, mixed>|null $universe */
    private function processUniverseSave(int $id, ?array $universe): void
    {
        $isNew = $id < 1;
        $isRoot = !$isNew && (int) $universe['is_root'] === 1;
        $code = $isNew ? trim(Tools::strtolower((string) Tools::getValue('code'))) : (string) $universe['code'];

        if ($isNew) {
            if (!UniverseRules::isValidCode($code)) {
                $this->errors[] = $this->module->t('The code is invalid: 2 to 48 lower-case letters, digits and single dashes.');
            } elseif ($this->repository->idByCode($code) > 0) {
                $this->errors[] = $this->module->t('This code is already used by another univers.');
            }
        }

        $langs = [];
        $defaultRewrite = '';

        foreach (FormLanguages::activeIds() as $idLang) {
            $f = [];

            foreach (['name', 'link_rewrite', 'tagline', 'meta_title', 'meta_description'] as $field) {
                $f[$field] = trim((string) Tools::getValue($field . '_' . $idLang, ''));
            }

            $f['story'] = StoryHtml::clean((string) Tools::getValue('story_' . $idLang, ''));
            $f['link_rewrite'] = Tools::strtolower($f['link_rewrite']);

            /* Only the default language's address is made from its name — accented
               addresses are allowed on this shop, the route is not: « Fès » → fes.
               An empty address in another language takes the default one, as every
               univers has had: /fr/univers/x and /ar/univers/x. */
            if ($f['link_rewrite'] === '' && $f['name'] !== '' && $idLang === $this->defaultLangId) {
                $f['link_rewrite'] = (string) Tools::str2url(Tools::replaceAccentedChars($f['name']));
            }

            $langs[$idLang] = $f;

            if ($idLang === $this->defaultLangId) {
                $defaultRewrite = $f['link_rewrite'];
            }
        }

        if (($langs[$this->defaultLangId]['name'] ?? '') === '') {
            $this->errors[] = $this->module->t('A name is required for the store default language.');
        }

        foreach ($langs as $idLang => &$f) {
            /* An Arabic name makes no Latin address: the default language's serves. */
            if (!UniverseRules::isValidRewrite($f['link_rewrite']) && UniverseRules::isValidRewrite($defaultRewrite)) {
                $f['link_rewrite'] = $defaultRewrite;
            }

            $iso = (string) Language::getIsoById($idLang);

            if (!UniverseRules::isValidRewrite($f['link_rewrite'])) {
                $this->errors[] = $this->module->t('The address [%iso%] is invalid: lower-case letters, digits, dashes.', ['%iso%' => $iso]);
            } else {
                $owner = $this->repository->idByRewrite($f['link_rewrite'], $idLang);

                if ($owner > 0 && $owner !== $id) {
                    $this->errors[] = $this->module->t('The address [%iso%] is already used by another univers.', ['%iso%' => $iso]);
                }
            }

            foreach (UniverseRules::tooLong($f) as $field) {
                $this->errors[] = $this->module->t('A field [%iso%] is too long: %field%.', ['%iso%' => $iso, '%field%' => $field]);
            }
        }
        unset($f);

        if ($this->errors !== []) {
            return;
        }

        if ($isNew) {
            $langs = $this->completeNewLanguages($langs);
        }

        $hero = $isNew ? '' : (string) ($universe['hero_image'] ?? '');
        $store = new HeroImageStore();
        $replaced = '';

        if (!empty($_FILES['hero_image']['name'])) {
            $stored = $store->store($_FILES['hero_image'], $code);

            if (!$stored['ok']) {
                $this->errors[] = $this->module->t($stored['error']);

                return;
            }

            $replaced = $hero;
            $hero = $stored['file'];
        } elseif (Tools::getValue('hero_remove') === '1') {
            $replaced = $hero;
            $hero = '';
        }

        $active = (bool) Tools::getValue('active');

        if (!$active && !UniverseRules::mayDeactivate($isRoot)) {
            $active = true;
            $this->warnings[] = $this->module->t('« Maroc » is the Marketplace: it stays open.');
        }

        $saved = $this->repository->save($id, [
            'code' => $code,
            'is_root' => $isRoot ? 1 : 0,
            'active' => $active ? 1 : 0,
            'position' => $isNew ? $this->repository->nextPosition() : (int) Tools::getValue('position'),
            'hero_image' => $hero,
        ], $langs, (int) $this->context->employee->id);

        if ($saved < 1) {
            $this->errors[] = $this->module->t('The univers could not be saved.');

            if ($hero !== '' && $replaced !== $hero) {
                $store->remove($hero);
            }

            return;
        }

        /* Only the file of the photo this save replaced: one shipped in the module is never deleted. */
        if ($replaced !== '' && $replaced !== $hero && HeroImageStore::path($replaced) !== '') {
            $store->remove($replaced);
        }

        if ($isNew) {
            $this->repository->setPlaces($saved, []);
        }

        $this->done($isNew ? 'created' : 'saved', $saved, ($isNew ? 'created' : 'saved') . ' univers ' . $code);
    }

    /**
     * A NEW univers gets a row in every installed language, the hidden ones
     * carrying the default language's fields (FormLanguages).
     *
     * @param array<int, array<string, string>> $langs
     *
     * @return array<int, array<string, string>>
     */
    private function completeNewLanguages(array $langs): array
    {
        foreach (Language::getLanguages(false) as $language) {
            $idLang = (int) $language['id_lang'];

            if (!isset($langs[$idLang])) {
                $langs[$idLang] = $langs[$this->defaultLangId];
            }
        }

        return $langs;
    }

    /** @param array<string, mixed>|null $universe */
    private function processUniverseAddPlace(int $id, ?array $universe): void
    {
        if ($universe === null) {
            return;
        }

        if ((int) $universe['is_root'] === 1) {
            $this->errors[] = $this->module->t('« Maroc » holds the whole country: its scope does not change.');

            return;
        }

        $level = (string) Tools::getValue('place_level');
        $idPlace = (int) Tools::getValue('place_id_' . $level);

        /* The search offers cities and localities alike: it posts « city:12 » or « locality:5 ». */
        if ($level === Scope::CITY) {
            [$level, $idPlace] = array_pad(explode(':', (string) Tools::getValue('place_pick')), 2, '');
            $level = in_array($level, [Scope::CITY, Scope::LOCALITY], true) ? $level : '';
            $idPlace = (int) $idPlace;
        }

        if (!Scope::isLevel($level) || ($level !== Scope::COUNTRY && $idPlace < 1) || !$this->places->exists($level, $idPlace)) {
            $this->errors[] = $this->module->t('Choose a place.');

            return;
        }

        $current = $this->repository->places($id);
        $current[] = ['level' => $level, 'id_place' => $idPlace];
        $this->repository->setPlaces($id, UniverseRules::scopeToSave(false, $current));
        $this->followRule($id);
        $this->done('place', $id, 'univers #' . $id . ' scope + ' . Scope::key($level, $idPlace));
    }

    /** @param array<string, mixed>|null $universe */
    private function processUniverseRemovePlace(int $id, ?array $universe): void
    {
        if ($universe === null || (int) $universe['is_root'] === 1) {
            return;
        }

        $key = (string) Tools::getValue('place_key');
        $kept = array_values(array_filter($this->repository->places($id), static function (array $p) use ($key): bool {
            return Scope::key($p['level'], (int) $p['id_place']) !== $key;
        }));
        $this->repository->setPlaces($id, UniverseRules::scopeToSave(false, $kept));
        $this->followRule($id);
        $this->done('place', $id, 'univers #' . $id . ' scope - ' . $key);
    }

    private function processUniverseCategory(int $id, bool $add): void
    {
        $idCategory = (int) Tools::getValue('id_category');
        $current = $this->repository->categories($id);

        if ($add) {
            if ($idCategory < 1 || !Validate::isLoadedObject(new Category($idCategory))) {
                $this->errors[] = $this->module->t('Choose a category.');

                return;
            }

            /* the shop's root and home hold the whole catalogue: a univers that
               admitted them would take every product its partners offer */
            $universe = $this->repository->get($id, (int) $this->context->language->id);

            if ($universe !== null && (int) $universe['is_root'] !== 1 && in_array($idCategory, $this->wholeCatalogue(), true)) {
                $this->errors[] = $this->module->t('This category holds the whole catalogue: a univers admits a craft, not everything.');

                return;
            }

            $current[] = $idCategory;
        } else {
            $current = array_values(array_diff($current, [$idCategory]));
        }

        $this->repository->setCategories($id, $current);
        $this->followRule($id);
        $this->done('category', $id, 'univers #' . $id . ' category ' . ($add ? '+ ' : '- ') . $idCategory);
    }

    private function processUniverseProduct(int $id, bool $add): void
    {
        $idProduct = (int) Tools::getValue('id_product');

        if ($idProduct < 1 || ($add && !$this->repository->productExists($idProduct))) {
            $this->errors[] = $this->module->t('Choose a product.');

            return;
        }

        if ($add) {
            /* Putting a product in by hand is the person's word: it lifts an exclusion, and a « rule » row becomes theirs. */
            (new MembershipRepository())->lift($id, $idProduct);
            $this->repository->addProduct($id, $idProduct, 'manual', (int) $this->context->employee->id);
            $this->repository->makeManual($id, $idProduct, (int) $this->context->employee->id);
        } else {
            foreach ($this->repository->products($id) as $row) {
                if ((int) $row['id_product'] === $idProduct && (string) $row['source'] !== 'manual') {
                    $this->errors[] = $this->module->t('This product was added by the rule: exclude it instead.');

                    return;
                }
            }

            $this->repository->removeProduct($id, $idProduct);
        }

        $this->done('product', $id, 'univers #' . $id . ' product ' . ($add ? '+ ' : '- ') . $idProduct);
    }

    /** @param array<string, mixed>|null $universe */
    private function processUniverseToggle(int $id, ?array $universe): void
    {
        if ($universe === null) {
            return;
        }

        $active = (int) $universe['active'] !== 1;

        if (!$active && !UniverseRules::mayDeactivate((int) $universe['is_root'] === 1)) {
            $this->errors[] = $this->module->t('« Maroc » is the Marketplace: it stays open.');

            return;
        }

        $this->repository->setActive($id, $active);
        $this->done('toggled', $id, 'univers #' . $id . ($active ? ' opened' : ' closed'));
    }

    /** @param array<string, mixed>|null $universe */
    private function processUniverseDelete(int $id, ?array $universe): void
    {
        if ($universe === null) {
            return;
        }

        if ((string) Tools::getValue('confirm_delete') !== '1') {
            $this->errors[] = $this->module->t('Deletion was not confirmed.');

            return;
        }

        $redirects = json_decode((string) Configuration::get(TwizaUniverse::CFG_REDIRECTS), true);

        if (!UniverseRules::mayDelete($id, (int) $universe['is_root'] === 1, is_array($redirects) ? $redirects : [])) {
            $this->errors[] = $this->module->t('This univers cannot be deleted: it is « Maroc », or an old address still leads to it. Switch it off instead.');

            return;
        }

        if (HeroImageStore::path((string) ($universe['hero_image'] ?? '')) !== '') {
            (new HeroImageStore())->remove((string) $universe['hero_image']);
        }

        (new OriginSync())->release($id);
        $this->repository->purge($id);
        $this->done('deleted', $id, 'deleted univers #' . $id . ' ' . $universe['code']);
    }

    /** The product types (feature values) a univers admits beside its categories. */
    private function processUniverseType(int $id, bool $add): void
    {
        $idValue = (int) Tools::getValue('id_feature_value');
        $current = $this->repository->features($id);

        if ($add) {
            if ($idValue < 1 || !Validate::isLoadedObject(new FeatureValue($idValue))) {
                $this->errors[] = $this->module->t('Choose a product type.');

                return;
            }

            $current[] = $idValue;
        } else {
            $current = array_values(array_diff($current, [$idValue]));
        }

        $this->repository->setFeatures($id, $current);
        $this->followRule($id);
        $this->done('type', $id, 'univers #' . $id . ' type ' . ($add ? '+ ' : '- ') . $idValue);
    }

    /** Write the rule for this univers now — what the panel previewed. */
    private function processUniverseRule(int $id, ?array $universe): void
    {
        if ($universe === null || (int) $universe['is_root'] === 1) {
            return;
        }

        $run = (new MembershipEngine($this->repository))->run('screen', (int) $this->context->employee->id, $id);
        $this->done($run > 0 ? 'ruled' : 'unchanged', $id, 'univers #' . $id . ' rule applied' . ($run > 0 ? ' (run ' . $run . ')' : ' (nothing to change)'));
    }

    private function processUniverseExclude(int $id, bool $exclude): void
    {
        $idProduct = (int) Tools::getValue('id_product');

        if ($id < 1 || $idProduct < 1) {
            $this->errors[] = $this->module->t('Choose a product.');

            return;
        }

        $members = new MembershipRepository();

        if ($exclude) {
            $members->exclude($id, $idProduct, trim((string) Tools::getValue('reason')), (int) $this->context->employee->id);
        } else {
            $members->lift($id, $idProduct);
        }

        $this->done($exclude ? 'excluded' : 'lifted', $id, 'univers #' . $id . ($exclude ? ' excluded ' : ' exclusion lifted ') . $idProduct);
    }

    private function processUniverseUndo(): void
    {
        $idRun = (int) Tools::getValue('id_run');
        $result = (new MembershipEngine($this->repository))->rollback($idRun, (int) $this->context->employee->id);

        if (!$result['ok']) {
            $this->errors[] = $this->module->t('Only the newest run not yet undone can be undone.');

            return;
        }

        $this->done('undone', 0, 'run ' . $idRun . ' undone: ' . $result['undone'] . ' put back, ' . $result['skipped'] . ' left (touched since)');
    }

    /**
     * After a change to a scope or the categories: when the runs are
     * automatic, the rule follows at once for that univers.
     */
    private function followRule(int $id): void
    {
        if (MembershipEngine::isAutomatic()) {
            try {
                (new MembershipEngine($this->repository))->run('screen', (int) $this->context->employee->id, $id);
            } catch (\Throwable $e) {
                $this->warnings[] = $this->module->t('The rule could not follow this change; it will at the next automatic run.');
            }
        }
    }
    /* ═══════════════════════════ search (AJAX) ═══════════════════════════ */

    public function ajaxProcessSearchPlaces()
    {
        $this->ajaxJson($this->viewAccess() ? $this->places->search((string) Tools::getValue('q'), (int) $this->context->language->id) : []);
    }

    public function ajaxProcessSearchProducts()
    {
        $rows = $this->viewAccess()
            ? $this->repository->searchProducts((int) Tools::getValue('id_ts_universe'), (string) Tools::getValue('q'), (int) $this->context->language->id)
            : [];

        $this->ajaxJson(array_map(static function (array $r): array {
            return ['id' => (int) $r['id_product'], 'label' => '#' . (int) $r['id_product'] . ' — ' . $r['name']
                . ((string) $r['reference'] !== '' ? ' (' . $r['reference'] . ')' : '') . ((int) $r['active'] === 1 ? '' : ' ✕')];
        }, $rows));
    }

    private function ajaxJson(array $data): void
    {
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode($data, JSON_UNESCAPED_UNICODE));
    }

    /* ═══════════════════════════ views ═══════════════════════════ */

    public function renderView()
    {
        $idLang = (int) $this->context->language->id;
        $id = (int) Tools::getValue('id_ts_universe');
        $directory = new UniverseDirectory($this->repository);
        $done = (string) Tools::getValue('tsdone');

        if (isset(self::DONE[$done]) && $this->errors === []) {
            $this->confirmations[] = $this->module->t(self::DONE[$done]);
        }

        $this->context->smarty->assign([
            'ts_form_action' => $this->url(),
            'ts_list_url' => $this->url(),
            'ts_can_edit' => (bool) $this->access('edit'),
            'ts_can_add' => (bool) $this->access('add'),
            'ts_can_delete' => (bool) $this->access('delete'),
            'ts_languages' => FormLanguages::forTemplate($this->defaultLangId),
            'ts_search_url' => $this->url(['ajax' => 1]),
            /* ADR-342 — whether visitors can open the pages at all, for every status shown */
            'ts_pages_public' => \Twiza\Universe\Universe\Front\PageVisibility::isPublic(),
            'ts_hero_min' => HeroImageStore::MIN_WIDTH,
        ]);

        if ($id > 0 || Tools::getIsset('add')) {
            return $this->renderEdit($id, $idLang, $directory);
        }

        $plans = (new MembershipEngine($this->repository))->plan();
        $partners = Partners::partners();
        $pending = [];

        foreach ($plans as $uid => $p) {
            $pending[$uid] = ['add' => count($p['plan']->add), 'remove' => count($p['plan']->remove)];
        }

        $rows = [];
        /* ADR-342 step 1 — what each univers takes in, by name, not as counts */
        $typeLabels = [];

        foreach ($this->repository->featureValues($idLang) as $v) {
            $typeLabels[(int) $v['id_feature_value']] = $v['feature'] . ' : ' . $v['value'];
        }

        foreach ($this->repository->all($idLang) as $row) {
            $uid = (int) $row['id_ts_universe'];
            $health = $this->health($row, $uid, $plans[$uid] ?? null, $partners,
                count($this->repository->products($uid)), (int) $row['products']);
            $rows[] = $row + [
                'scope_text' => implode(', ', $this->scopeLabels($uid, $idLang)),
                'categories_count' => $health['facts']['categories'],
                'types_count' => $health['facts']['types'],
                'members_count' => $health['facts']['members'],
                'admits' => $this->admitsLabels($uid, $idLang, $typeLabels),
                'health' => $health,
                'edit_url' => $this->url(['id_ts_universe' => $uid]),
                'public_url' => $directory->link($uid, (string) $row['link_rewrite'], (int) $row['is_root'] === 1, $idLang),
            ];
        }

        $members = new MembershipRepository();
        $this->context->smarty->assign(['ts_universes' => $rows, 'ts_view' => 'list', 'ts_pending' => $pending,
            'ts_runs' => $members->runs(10), 'ts_last_open_run' => $members->lastOpenRun(),
            'ts_auto' => MembershipEngine::isAutomatic(), 'ts_pages_public' => \Twiza\Universe\Universe\Front\PageVisibility::isPublic(), 'ts_auto_every' => (int) (MembershipEngine::CHECK_EVERY / 60)]);

        return $this->context->smarty->fetch(_PS_MODULE_DIR_ . 'twizauniverse/views/templates/admin/universe.tpl');
    }

    private function renderEdit(int $id, int $idLang, UniverseDirectory $directory): string
    {
        $universe = $id > 0 ? $this->repository->get($id, $idLang) : null;

        if ($id > 0 && $universe === null) {
            $this->errors[] = $this->module->t('This univers does not exist.');
            $this->context->smarty->assign(['ts_universes' => [], 'ts_view' => 'list']);

            return $this->context->smarty->fetch(_PS_MODULE_DIR_ . 'twizauniverse/views/templates/admin/universe.tpl');
        }

        /* After a refused save, the form shows what was typed, not what is stored. */
        $posted = Tools::isSubmit('submitTsUniverse') && $this->errors !== [];
        $fields = $id > 0 ? $this->repository->translations($id) : [];

        if ($posted) {
            foreach (FormLanguages::activeIds() as $idL) {
                foreach (['name', 'link_rewrite', 'tagline', 'story', 'meta_title', 'meta_description'] as $field) {
                    $fields[$idL][$field] = (string) Tools::getValue($field . '_' . $idL, '');
                }
            }
        }

        foreach (FormLanguages::activeIds() as $idL) {
            $fields[$idL] = ($fields[$idL] ?? []) + ['name' => '', 'link_rewrite' => '', 'tagline' => '', 'story' => '', 'meta_title' => '', 'meta_description' => ''];

            /* the story as the employee wrote it: paragraphs, not <p> tags (StoryHtml::editable) */
            if (!$posted) {
                $fields[$idL]['story'] = StoryHtml::editable((string) $fields[$idL]['story']);
            }
        }

        $categoryNames = [];
        $tree = $this->repository->categoryTree($idLang);

        foreach ($tree as &$c) {
            $categoryNames[(int) $c['id_category']] = (string) $c['name'];
            $c['indent'] = str_repeat('— ', max(0, (int) $c['level_depth'] - 1));
        }
        unset($c);

        $categories = [];

        foreach ($id > 0 ? $this->repository->categories($id) : [] as $idCategory) {
            $categories[] = ['id' => $idCategory, 'name' => $categoryNames[$idCategory] ?? ('#' . $idCategory)];
        }

        $members = [];

        foreach ($id > 0 ? $this->repository->members($id, $idLang) : [] as $m) {
            $m['image'] = (int) $m['id_image'] > 0
                ? $this->context->link->getImageLink((string) $m['link_rewrite'], (string) $m['id_image'], 'small_default') : '';
            $members[] = $m;
        }

        $hero = (string) ($universe['hero_image'] ?? '');
        $card = $universe !== null ? $directory->card($universe + ['products' => 0], $idLang) : null;

        $this->context->smarty->assign([
            'ts_view' => 'edit',
            'ts_universe' => $universe,
            'ts_id' => $id,
            'ts_posted_code' => (string) Tools::getValue('code'),
            'ts_fields' => $fields,
            'ts_is_root' => $universe !== null && (int) $universe['is_root'] === 1,
            'ts_scope' => $id > 0 ? $this->scope($id, $idLang) : [],
            'ts_regions' => $this->places->regions($idLang),
            'ts_provinces' => $this->places->provinces($idLang),
            'ts_categories' => $categories,
            'ts_category_tree' => $tree,
            'ts_whole_catalogue' => $this->wholeCatalogue(),
            'ts_members' => $members,
            'ts_types' => $this->typeChips($id, $idLang),
            'ts_type_options' => $this->repository->featureValues($idLang),
            'ts_rule' => $id > 0 && (int) $universe['is_root'] !== 1 ? $this->rulePreview($id, $idLang) : null,
            'ts_health' => $universe !== null
                ? $this->health($universe, $id, (new MembershipEngine($this->repository))->plan($id)[$id] ?? null, Partners::partners(),
                    count($members), count(array_filter($members, static function (array $m): bool { return (int) $m['active'] === 1; })))
                : null,
            'ts_exclusions' => $id > 0 ? (new MembershipRepository())->exclusions($id, $idLang) : [],
            'ts_hero_url' => $hero !== '' && $card !== null ? $card['image'] : '',
            'ts_public_url' => $universe !== null
                ? $directory->link($id, (string) $universe['link_rewrite'], (int) $universe['is_root'] === 1, $idLang) : '',
            'ts_redirected' => $id > 0 && in_array($id, array_map('intval', (array) json_decode((string) Configuration::get(TwizaUniverse::CFG_REDIRECTS), true)), true),
        ]);

        return $this->context->smarty->fetch(_PS_MODULE_DIR_ . 'twizauniverse/views/templates/admin/universe.tpl');
    }

    /**
     * The scope as the screen shows it: each place named, and marked when
     * another of its places already covers it.
     *
     * @return array<int, array{key: string, level: string, label: string, redundant: bool}>
     */
    private function scope(int $id, int $idLang): array
    {
        $lineage = new LineageRepository();
        $places = $this->repository->places($id);
        $lineages = [];

        foreach ($places as $p) {
            $lineages[Scope::key($p['level'], (int) $p['id_place'])] = $lineage->of($p['level'], (int) $p['id_place']);
        }

        $redundant = Scope::redundant($lineages);
        $out = [];

        foreach ($places as $p) {
            $key = Scope::key($p['level'], (int) $p['id_place']);
            $out[] = [
                'key' => $key,
                'level' => $this->levelLabel($p['level']),
                'label' => $p['level'] === Scope::COUNTRY ? $this->module->t('All of Morocco') : $this->places->label($p['level'], (int) $p['id_place'], $idLang),
                'redundant' => in_array($key, $redundant, true),
            ];
        }

        return $out;
    }

    /**
     * What the rule would do here, for the panel: each product it would add
     * with the partners behind it (employees only — never on the storefront),
     * each it would take out.
     *
     * @return array<string, mixed>
     */
    /** @return int[] the categories that hold the whole catalogue: the shop's root and its home */
    private function wholeCatalogue(): array
    {
        return array_values(array_unique(array_filter([(int) Configuration::get('PS_ROOT_CATEGORY'), (int) Configuration::get('PS_HOME_CATEGORY')])));
    }

    /**
     * Where a univers stands (UniverseHealth): its facts, gathered here.
     *
     * @param array<string, mixed>                
     * @param array<string, mixed>|null           $plan     the rule's plan for it; null when the partners did not answer
     * @param array<int, array<string, int>>|null $partners every partner and where it stands; null = no full answer
     *
     * @return array{facts: array<string, mixed>, state: string, tone: string, fix: string, steps: array<string, bool>}
     */
    private function health(array $row, int $id, ?array $plan, ?array $partners, int $members, int $onSale): array
    {
        $places = $this->repository->places($id);
        $inScope = null;

        if ($partners !== null) {
            $inScope = 0;

            foreach ($partners as $p) {
                $inScope += Partners::standsIn($p, $places) ? 1 : 0;
            }
        }

        $facts = [
            'root' => (int) $row['is_root'] === 1,
            'active' => (int) $row['active'] === 1,
            'places' => count($places),
            'categories' => count($this->repository->categories($id)),
            'types' => count($this->repository->features($id)),
            'partners' => $inScope,
            'found' => $plan !== null ? count($plan['evidence']) : ($partners === null ? null : 0),
            'members' => $members,
            'on_sale' => $onSale,
            'add' => $plan !== null ? count($plan['plan']->add) : 0,
            'remove' => $plan !== null ? count($plan['plan']->remove) : 0,
        ];

        return ['facts' => $facts] + UniverseHealth::of($facts) + ['steps' => UniverseHealth::steps($facts)];
    }

    private function rulePreview(int $id, int $idLang): array
    {
        $plan = (new MembershipEngine($this->repository))->plan($id)[$id] ?? null;

        if ($plan === null) {
            return ['found' => 0, 'add' => [], 'remove' => [], 'manual' => 0, 'excluded' => 0, 'ready' => false];
        }

        $name = static function (int $idProduct) use ($idLang): string {
            return (string) Product::getProductName($idProduct, null, $idLang);
        };
        $add = [];

        foreach ($plan['plan']->add as $idProduct) {
            $add[] = ['id' => $idProduct, 'name' => $name($idProduct), 'via' => implode(', ', $plan['evidence'][$idProduct] ?? [])];
        }

        $remove = [];

        foreach ($plan['plan']->remove as $idProduct) {
            $remove[] = ['id' => $idProduct, 'name' => $name($idProduct)];
        }

        return ['found' => count($plan['evidence']), 'add' => $add, 'remove' => $remove,
            'manual' => count($plan['plan']->manual), 'excluded' => count($plan['plan']->excluded),
            'ready' => $plan['places'] > 0 && ($plan['categories'] > 0 || $plan['types'] > 0)];
    }

    /** @return array<int, array{id: int, label: string}> */
    private function typeChips(int $id, int $idLang): array
    {
        if ($id < 1) {
            return [];
        }

        $labels = [];

        foreach ($this->repository->featureValues($idLang) as $v) {
            $labels[(int) $v['id_feature_value']] = $v['feature'] . ' : ' . $v['value'];
        }

        $out = [];

        foreach ($this->repository->features($id) as $idValue) {
            $out[] = ['id' => $idValue, 'label' => $labels[$idValue] ?? ('#' . $idValue)];
        }

        return $out;
    }

    private function levelLabel(string $level): string
    {
        $labels = [
            Scope::COUNTRY => $this->module->t('Country'),
            Scope::REGION => $this->module->t('Region'),
            Scope::PROVINCE => $this->module->t('Province'),
            Scope::CITY => $this->module->t('City'),
            Scope::LOCALITY => $this->module->t('Locality'),
        ];

        return $labels[$level] ?? $level;
    }

    /** @return string[] */
    /**
     * What a univers takes in, as the list shows it: its categories' names,
     * then its product types (« Type : Zerbia »).
     *
     * @param array<int, string> $typeLabels feature value => « Feature : value »
     *
     * @return string[]
     */
    private function admitsLabels(int $id, int $idLang, array $typeLabels): array
    {
        $out = [];

        foreach ($this->repository->categories($id) as $idCategory) {
            $name = Category::getCategoryInformation([$idCategory], $idLang)[$idCategory]['name'] ?? '';
            $out[] = $name !== '' ? (string) $name : ('#' . $idCategory);
        }

        foreach ($this->repository->features($id) as $idValue) {
            $out[] = $typeLabels[$idValue] ?? ('#' . $idValue);
        }

        return $out;
    }

    private function scopeLabels(int $id, int $idLang): array
    {
        return array_map(static function (array $p): string {
            return (string) preg_replace('/ — .*$/u', '', $p['label']);
        }, $this->scope($id, $idLang));
    }
}
