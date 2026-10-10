<?php
/**
 * TWIZA Universe — the pages of the regions and cities (ADR-331 §6, step 4).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE TEMPLATE, ITS WORDS WRITTEN HERE.                                 │
 * │                                                                        │
 * │  The list: the twelve regions, then the cities that have a page, and  │
 * │  a search to start a city's. One place: its page on or off, per       │
 * │  language its line, story and search-engine words, its photo, and     │
 * │  its « crafts and know-how » cards (title, text, picture, order).     │
 * │                                                                        │
 * │  What the page computes — counts, univers, products, cities, the      │
 * │  regions around — is not edited here: it follows the shop.            │
 * │                                                                        │
 * │  A city page switched OFF is no page at all (404), even when the city │
 * │  has products: that is the editor's way to withdraw one.              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Every write is POST, token- and permission-checked, logged, and answered by
 * a redirect. Story and card texts are cleaned on save (StoryHtml).
 *
 * @license Proprietary
 */

use Twiza\Universe\Infrastructure\FormLanguages;
use Twiza\Universe\Universe\Application\PlacePages;
use Twiza\Universe\Universe\Application\RegionMap;
use Twiza\Universe\Universe\Domain\PlacePageRules;
use Twiza\Universe\Universe\Domain\StoryHtml;
use Twiza\Universe\Universe\Domain\UniverseRules;
use Twiza\Universe\Universe\Infrastructure\HeroImageStore;
use Twiza\Universe\Universe\Infrastructure\PlaceDirectory;
use Twiza\Universe\Universe\Infrastructure\PlacePageRepository;
use Twiza\Universe\Universe\Infrastructure\PlaceProductsQuery;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTwizaPlacePageController extends ModuleAdminController
{
    private const DONE = [
        'saved' => 'Page saved.',
        'card' => 'Card saved.',
        'card_deleted' => 'Card deleted.',
        'deleted' => 'Page deleted: the place shows only what is computed.',
        'map' => 'Map saved.',
        'map_credit' => 'Credit saved.',
        'map_deleted' => 'Map deleted: the univers page shows the list of regions.',
    ];

    /** @var PlacePageRepository */
    private $pages;

    /** @var PlacePages */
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

        $this->pages = new PlacePageRepository();
        $this->places = new PlacePages($this->pages);
        $this->defaultLangId = (int) Configuration::get('PS_LANG_DEFAULT');
        $this->meta_title = $this->module->t('Pages of the places');
    }

    public function initPageHeaderToolbar()
    {
        $this->page_header_toolbar_title = $this->module->t('Pages of the places');
        $this->page_header_toolbar_btn = [];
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

    /** The place the request names: level + id, both checked against the geography. */
    private function requestedPlace(): ?array
    {
        $level = (string) Tools::getValue('level');
        $id = (int) Tools::getValue('id_place');

        return PlacePageRules::isLevel($level) && $id > 0 ? $this->places->place($level, $id, (int) $this->context->language->id) : null;
    }

    /* ═══════════════════════════ actions ═══════════════════════════ */

    public function postProcess()
    {
        $actions = ['submitTsPlacePage', 'submitTsPlaceCard', 'submitTsPlaceCardDelete', 'submitTsPlacePageDelete',
            'submitTsPlaceMap', 'submitTsPlaceMapDelete', 'submitTsPlaceMapCredit'];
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

        if (!$this->viewAccess() || !$this->access(in_array($action, ['submitTsPlacePageDelete', 'submitTsPlaceMapDelete'], true) ? 'delete' : 'edit')) {
            $this->errors[] = $this->module->t('You do not have permission to edit this.');

            return parent::postProcess();
        }

        /* The map belongs to no one place. */
        if ($action === 'submitTsPlaceMapCredit') {
            RegionMap::setCredit((string) Tools::getValue('map_credit'), (string) Tools::getValue('map_credit_url'));
            PrestaShopLogger::addLog('twizauniverse: map credit saved', 1, null, 'TsPlacePage', 0, true, (int) $this->context->employee->id);
            $this->redirect_after = $this->url(['tsdone' => 'map_credit']);

            return parent::postProcess();
        }

        if ($action === 'submitTsPlaceMap' || $action === 'submitTsPlaceMapDelete') {
            $this->processPlaceMap($action === 'submitTsPlaceMap');

            return parent::postProcess();
        }

        $place = $this->requestedPlace();

        if ($place === null) {
            $this->errors[] = $this->module->t('This place does not exist.');

            return parent::postProcess();
        }

        switch ($action) {
            case 'submitTsPlacePage':
                $this->processPlacePage($place);
                break;
            case 'submitTsPlaceCard':
                $this->processPlaceCard($place);
                break;
            case 'submitTsPlaceCardDelete':
                $this->processPlaceCardDelete($place);
                break;
            case 'submitTsPlacePageDelete':
                $this->processPlacePageDelete($place);
                break;
        }

        return parent::postProcess();
    }

    private function done(string $key, array $place, string $what): void
    {
        PrestaShopLogger::addLog('twizauniverse: ' . $what . ' (' . $place['level'] . ' ' . $place['id'] . ')', 1, null, 'TsPlacePage',
            (int) $place['id'], true, (int) $this->context->employee->id);
        $params = ['tsdone' => $key];

        if ($key !== 'deleted') {
            $params += ['level' => $place['level'], 'id_place' => $place['id']];
        }

        $this->redirect_after = $this->url($params);
    }

    /** The page's row, created (switched off) the first time something is saved for the place. */
    private function pageId(array $place, bool $create): int
    {
        $page = $this->pages->find($place['level'], (int) $place['id'], $this->defaultLangId);

        if ($page !== null || !$create) {
            return $page === null ? 0 : (int) $page['id_ts_place_page'];
        }

        $langs = [];

        foreach (Language::getLanguages(false) as $language) {
            $langs[(int) $language['id_lang']] = [];
        }

        return $this->pages->save(0, $place['level'], (int) $place['id'], $place['level'] === PlacePageRules::REGION,
            '', $langs, (int) $this->context->employee->id);
    }

    private function processPlacePage(array $place): void
    {
        $langs = [];

        foreach (FormLanguages::activeIds() as $idLang) {
            $f = [];

            foreach (['tagline', 'meta_title', 'meta_description'] as $field) {
                $f[$field] = trim((string) Tools::getValue($field . '_' . $idLang, ''));
            }

            $f['story'] = StoryHtml::clean((string) Tools::getValue('story_' . $idLang, ''));

            foreach (UniverseRules::tooLong($f) as $field) {
                $this->errors[] = $this->module->t('A field [%iso%] is too long: %field%.', ['%iso%' => (string) Language::getIsoById($idLang), '%field%' => $field]);
            }

            $langs[$idLang] = $f;
        }

        if ($this->errors !== []) {
            return;
        }

        $id = $this->pageId($place, true);
        $page = $this->pages->get($id);
        $hero = (string) ($page['hero_image'] ?? '');
        $store = new HeroImageStore();
        $replaced = '';

        if (!empty($_FILES['hero_image']['name'])) {
            $stored = $store->store($_FILES['hero_image'], $place['level'] . '-' . $place['id']);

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

        if ($this->pages->save($id, $place['level'], (int) $place['id'], (bool) Tools::getValue('active'), $hero, $langs,
            (int) $this->context->employee->id) < 1) {
            $this->errors[] = $this->module->t('The page could not be saved.');

            return;
        }

        if ($replaced !== '' && $replaced !== $hero) {
            $store->remove($replaced);
        }

        $this->done('saved', $place, 'place page saved');
    }

    private function processPlaceCard(array $place): void
    {
        $idPage = $this->pageId($place, true);
        $idCard = (int) Tools::getValue('id_ts_place_card');
        $card = $idCard > 0 ? $this->pages->card($idCard) : null;

        if ($idCard > 0 && ($card === null || (int) $card['id_ts_place_page'] !== $idPage)) {
            $this->errors[] = $this->module->t('This card does not exist.');

            return;
        }

        $langs = [];

        foreach (FormLanguages::activeIds() as $idLang) {
            $title = trim((string) Tools::getValue('card_title_' . $idLang, ''));

            if (mb_strlen($title) > 128) {
                $this->errors[] = $this->module->t('A field [%iso%] is too long: %field%.', ['%iso%' => (string) Language::getIsoById($idLang), '%field%' => 'title']);
            }

            $langs[$idLang] = ['title' => $title, 'text' => StoryHtml::clean((string) Tools::getValue('card_text_' . $idLang, ''))];
        }

        if (($langs[$this->defaultLangId]['title'] ?? '') === '') {
            $this->errors[] = $this->module->t('A card needs a title in the store default language.');
        }

        if ($this->errors !== []) {
            return;
        }

        if ($idCard < 1) {
            foreach (Language::getLanguages(false) as $language) {
                $langs[(int) $language['id_lang']] = $langs[(int) $language['id_lang']] ?? $langs[$this->defaultLangId];
            }
        }

        $image = (string) ($card['image'] ?? '');
        $store = new HeroImageStore();
        $replaced = '';

        if (!empty($_FILES['card_image']['name'])) {
            $stored = $store->store($_FILES['card_image'], $place['level'] . '-' . $place['id'] . '-card', HeroImageStore::CARD_MIN_WIDTH);

            if (!$stored['ok']) {
                $this->errors[] = $this->module->t($stored['error']);

                return;
            }

            $replaced = $image;
            $image = $stored['file'];
        } elseif (Tools::getValue('card_image_remove') === '1') {
            $replaced = $image;
            $image = '';
        }

        $position = $idCard > 0 ? (int) Tools::getValue('position') : $this->pages->nextCardPosition($idPage);

        if ($this->pages->saveCard($idCard, $idPage, $position, (bool) Tools::getValue('card_active', 1), $image, $langs) < 1) {
            $this->errors[] = $this->module->t('The card could not be saved.');

            return;
        }

        if ($replaced !== '' && $replaced !== $image) {
            $store->remove($replaced);
        }

        $this->done('card', $place, 'place card saved');
    }

    private function processPlaceCardDelete(array $place): void
    {
        $idPage = $this->pageId($place, false);
        $card = $this->pages->card((int) Tools::getValue('id_ts_place_card'));

        if ($idPage < 1 || $card === null || (int) $card['id_ts_place_page'] !== $idPage) {
            $this->errors[] = $this->module->t('This card does not exist.');

            return;
        }

        (new HeroImageStore())->remove($this->pages->deleteCard((int) $card['id_ts_place_card']));
        $this->done('card_deleted', $place, 'place card deleted');
    }

    private function processPlacePageDelete(array $place): void
    {
        if ((string) Tools::getValue('confirm_delete') !== '1') {
            $this->errors[] = $this->module->t('Deletion was not confirmed.');

            return;
        }

        $idPage = $this->pageId($place, false);

        if ($idPage > 0) {
            $store = new HeroImageStore();

            foreach ($this->pages->delete($idPage) as $file) {
                $store->remove($file);
            }
        }

        $this->done('deleted', $place, 'place page deleted');
    }

    /** Upload (or delete) the map of Morocco: cleaned, its regions checked. */
    private function processPlaceMap(bool $upload): void
    {
        $map = new RegionMap();

        if (!$upload) {
            if ((string) Tools::getValue('confirm_delete') !== '1') {
                $this->errors[] = $this->module->t('Deletion was not confirmed.');

                return;
            }

            $map->delete();
            PrestaShopLogger::addLog('twizauniverse: map of Morocco deleted', 1, null, 'TsPlacePage', 0, true, (int) $this->context->employee->id);
            $this->redirect_after = $this->url(['tsdone' => 'map_deleted']);

            return;
        }

        $file = $_FILES['map_svg'] ?? [];

        if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            $this->errors[] = $this->module->t('The map could not be received.');

            return;
        }

        $result = $map->store((string) file_get_contents((string) $file['tmp_name']));

        if (!$result['ok']) {
            $this->errors[] = $this->module->t($result['error']);

            return;
        }

        PrestaShopLogger::addLog('twizauniverse: map of Morocco uploaded (' . count($result['found']) . ' regions)', 1, null, 'TsPlacePage', 0, true,
            (int) $this->context->employee->id);
        $this->redirect_after = $this->url(['tsdone' => 'map']);
    }

    /* ═══════════════════════════ search (AJAX) ═══════════════════════════ */

    public function ajaxProcessSearchCities()
    {
        $rows = [];

        if ($this->viewAccess()) {
            foreach ((new PlaceDirectory())->search((string) Tools::getValue('q'), (int) $this->context->language->id) as $r) {
                if ($r['level'] === 'city') {
                    $rows[] = ['id' => $r['id'], 'label' => $r['label']];
                }
            }
        }

        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode($rows, JSON_UNESCAPED_UNICODE));
    }

    /* ═══════════════════════════ views ═══════════════════════════ */

    public function renderView()
    {
        $idLang = (int) $this->context->language->id;
        $done = (string) Tools::getValue('tsdone');

        if (isset(self::DONE[$done]) && $this->errors === []) {
            $this->confirmations[] = $this->module->t(self::DONE[$done]);
        }

        $this->context->smarty->assign([
            'ts_form_action' => $this->url(),
            'ts_list_url' => $this->url(),
            'ts_can_edit' => (bool) $this->access('edit'),
            'ts_can_delete' => (bool) $this->access('delete'),
            'ts_languages' => FormLanguages::forTemplate($this->defaultLangId),
            'ts_search_url' => $this->url(['ajax' => 1, 'action' => 'searchCities']),
            'ts_hero_min' => HeroImageStore::MIN_WIDTH,
            'ts_card_min' => HeroImageStore::CARD_MIN_WIDTH,
        ]);

        $place = $this->requestedPlace();

        if ($place !== null) {
            return $this->renderPlace($place, $idLang);
        }

        $products = new PlaceProductsQuery();
        $rows = [];

        foreach ((new \Twiza\Universe\Geography\Infrastructure\GeographyRepository())->listRegions($idLang) as $r) {
            if ((int) $r['active'] !== 1 || (string) $r['code'] === PlacePageRules::UNPLACED_REGION) {
                continue;
            }

            $rows[] = $this->row(PlacePageRules::REGION, (int) $r['id_ts_geo_region'], (string) $r['name'], $products, $idLang);
        }

        foreach ($this->pages->all() as $p) {
            if ((string) $p['level'] === PlacePageRules::CITY) {
                $rows[] = $this->row(PlacePageRules::CITY, (int) $p['id_place'], (new PlaceDirectory())->label('city', (int) $p['id_place'], $idLang), $products, $idLang);
            }
        }

        $map = new RegionMap();
        $status = $map->status();

        $this->context->smarty->assign(['ts_view' => 'list', 'ts_rows' => $rows,
            'ts_map' => $map->exists() && $status['ok'] ? ['svg' => $status['svg'], 'found' => $status['found'], 'missing' => $status['missing'],
                'missing_text' => implode(', ', $status['missing'])] : null,
            'ts_map_credit' => RegionMap::credit()]);

        return $this->context->smarty->fetch(_PS_MODULE_DIR_ . 'twizauniverse/views/templates/admin/place.tpl');
    }

    /** @return array<string, mixed> */
    private function row(string $level, int $id, string $name, PlaceProductsQuery $products, int $idLang): array
    {
        $page = $this->pages->find($level, $id, $this->defaultLangId);
        $place = $this->places->place($level, $id, $idLang);

        return [
            'level' => $level, 'id' => $id, 'name' => $name,
            'products' => $products->count($level, $id),
            'page' => $page !== null, 'active' => $page !== null && (int) $page['active'] === 1,
            'cards' => $page !== null ? count($this->pages->cards((int) $page['id_ts_place_page'], $this->defaultLangId, false)) : 0,
            'exists' => $place !== null && $this->places->exists($place),
            'edit_url' => $this->url(['level' => $level, 'id_place' => $id]),
            'public_url' => $this->places->link($level, $id, $idLang),
        ];
    }

    private function renderPlace(array $place, int $idLang): string
    {
        $page = $this->pages->find($place['level'], (int) $place['id'], $this->defaultLangId);
        $idPage = $page === null ? 0 : (int) $page['id_ts_place_page'];
        $posted = Tools::isSubmit('submitTsPlacePage') && $this->errors !== [];
        $fields = $idPage > 0 ? $this->pages->translations($idPage) : [];

        foreach (FormLanguages::activeIds() as $idL) {
            foreach (['tagline', 'story', 'meta_title', 'meta_description'] as $field) {
                $fields[$idL][$field] = $posted ? (string) Tools::getValue($field . '_' . $idL, '') : (string) ($fields[$idL][$field] ?? '');
            }

            /* the story as the employee wrote it: paragraphs, not <p> tags (StoryHtml::editable) */
            if (!$posted) {
                $fields[$idL]['story'] = StoryHtml::editable($fields[$idL]['story']);
            }
        }

        $cards = [];

        foreach ($idPage > 0 ? $this->pages->cards($idPage, $idLang, false) : [] as $c) {
            $tr = $this->pages->cardTranslations((int) $c['id_ts_place_card']);
            $words = [];

            foreach (FormLanguages::activeIds() as $idL) {
                $words[$idL] = ['title' => (string) ($tr[$idL]['title'] ?? ''), 'text' => StoryHtml::editable((string) ($tr[$idL]['text'] ?? ''))];
            }

            $cards[] = $c + ['words' => $words, 'image_url' => HeroImageStore::path((string) $c['image']) !== ''
                ? $this->context->link->getMediaLink(HeroImageStore::uri((string) $c['image'])) : ''];
        }

        $hero = (string) ($page['hero_image'] ?? '');
        $products = new PlaceProductsQuery();

        $this->context->smarty->assign([
            'ts_view' => 'edit',
            'ts_place' => $place,
            'ts_page' => $page,
            'ts_fields' => $fields,
            'ts_cards' => $cards,
            'ts_hero_url' => HeroImageStore::path($hero) !== '' ? $this->context->link->getMediaLink(HeroImageStore::uri($hero)) : '',
            'ts_products' => $products->count($place['level'], (int) $place['id']),
            'ts_exists' => $this->places->exists($place),
            'ts_public_url' => $this->places->link($place['level'], (int) $place['id'], $idLang),
            'ts_place_params' => '&level=' . $place['level'] . '&id_place=' . (int) $place['id'],
        ]);

        return $this->context->smarty->fetch(_PS_MODULE_DIR_ . 'twizauniverse/views/templates/admin/place.tpl');
    }
}
