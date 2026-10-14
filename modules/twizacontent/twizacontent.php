<?php
/**
 * TWIZA Content — back-office editor for the bespoke Twiza pages.
 *
 * Pilot scope: the "Notre modèle" CMS page (id 10). Lets staff edit every text
 * block (FR + AR) and swap the page photos from the Back Office, with the
 * theme's original copy/photos as fallback defaults. The page template reads the
 * resolved content from $twiza_content.model (assigned in the front hook below).
 *
 * Designed schema-first so the same engine can later cover the Territoire pages
 * and the homepage: add a new page definition + a getXxxContent() resolver.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/classes/TwizaBuilder.php';
require_once __DIR__ . '/classes/TwizaPartner.php';
require_once __DIR__ . '/classes/TwizaBidi.php';
require_once __DIR__ . '/classes/TwizaCatMenu.php';

class Twizacontent extends Module
{
    /**
     * Image slots for the model page → default theme filename (in
     * themes/twiza/assets/img/twiza/). These must match the *_img values and the
     * stats[].img values in notre-modele.tpl, which is where the page falls back
     * to when this module is off.
     *
     * ⚠ Every photograph below is a PLACEHOLDER borrowed from the existing theme
     * library so the layout holds — the real photography for this page has not
     * been supplied. That is exactly why they are upload slots.
     */
    const MODEL_IMG_SLOTS = [
        // §1 hero medallions, in row order
        'stat0'    => 'hero-souk.jpg',
        'stat1'    => 'market-woman.jpg',
        'stat2'    => 'zarbia-hall.jpg',
        'stat3'    => 'ceramic.jpg',
        // one photograph per illustrated band
        'soul'     => 'loom-zarbia.jpg',
        'terr'     => 'souk-ceramics.jpg',
        'part'     => 'market-man.jpg',
        'imp'      => 'woman-street.jpg',
        'tog'      => 'teaset-sun.jpg',
        // Partner logos — no theme default; card falls back to the text name until a logo is uploaded.
        'partner0' => '',
        'partner1' => '',
        'partner2' => '',
        'partner3' => '',
        'partner4' => '',
        'partner5' => '',
    ];

    /**
     * §9's four cards point at fixed destinations; only their labels are editable.
     * The token is stored per row in modelDefaults() and resolved in
     * getModelContent(), because only PrestaShop's Link can build the URL.
     */
    const MODEL_DESTS = ['shop', 'terr', 'contact', 'univers'];

    /**
     * Le hook par lequel ce module DEMANDE les chiffres mesurés (1.5.0).
     * Chaque module qui possède une réponse la rend : twizasolidarity les
     * partenaires, les territoires, les produits, les filières et les univers.
     * Ce module ne lit plus aucun fichier d'un autre module.
     */
    const FIGURES_HOOK = 'actionTwizaPublicFigures';

    /**
     * Schema generation of the saved "Notre modèle" record.
     *
     * 1 = the original seven-section page (hero / pourquoi / 6 étapes / équipe /
     *     responsables / partenaires / vision). Records from it carry no stamp.
     * 2 = the nine-section rebuild of 2026-08-07.
     *
     * A record whose stamp is not the current one is IGNORED — the page falls
     * back to modelDefaults() and the tab says so. This exists because the two
     * schemas share key NAMES while meaning different things: a v1 record's
     * `hero_h1` is the old hero title, and silently merging it would put the
     * previous page's headline on the rebuilt one. Nothing is deleted; the old
     * record stays in configuration_lang and is simply not read.
     */
    const MODEL_SCHEMA_V = 2;

    /* The CMS and category ids these pages used to name as constants now live in
       mapDefaults(), because the theme needs the same answers and two copies of an
       id map drift. Ask for them by role: $this->mapId('univers'), 'territoires',
       'creations', 'creations_cat', 'marketplace', or terrCms() for the pair. */

    /** Max products pulled per territory rail on the Territoires hub. */
    const TERRITOIRES_RAIL_LIMIT = 8;

    /** Max cooperative cards shown in §6 of the Territoires hub. */
    const TERRITOIRES_COOP_LIMIT = 8;

    /**
     * Territoires hub image slots → default theme filename.
     *
     * ⚠ `map` has NO usable default: the hero is a Morocco silhouette built from
     * photo tiles, an illustration the theme does not own. Until it is uploaded
     * the slot falls back to a landscape photograph so the hero still holds, but
     * the composition only reads as drawn once the real map is in place.
     */
    const TERRITOIRES_IMG_SLOTS = [
        'map'    => 'hero-souk.jpg',
        'final'  => 'souk-ceramics.jpg',
        // §2 drawn whole, as one picture. No default: left empty, the four
        // panels below are built in HTML as before, which is what still
        // translates. Filling it replaces them with the artwork, so it is
        // normally a per-language variant (see imgVariantKey) rather than
        // the shared slot.
        'offer'  => '',
        // §2 — the four slanted panels, in order
        'panel0' => 'zarbia-wall.jpg',
        'panel1' => 'loom-zarbia.jpg',
        'panel2' => 'redrug-teaset.jpg',
        'panel3' => 'souk-ceramics.jpg',
        // §3 — one photograph per activation step
        'step0'  => 'hero-souk.jpg',
        'step1'  => 'market-man.jpg',
        'step2'  => 'loom-zarbia.jpg',
        'step3'  => 'zarbia-shop.jpg',
        'step4'  => 'zarbia-store.jpg',
    ];

    /** Max best-seller products pulled per univers for the "Sélection d'exception" carousel. */
    const UNIVERS_SEL_LIMIT = 8;

    /** Univers page editable image slots → default theme filename. */
    const UNIVERS_IMG_SLOTS = [
        'hero'   => 'univers-zarbia.jpg',
        'rej'    => 'teaset-sun.jpg',
        'vstep0' => 'zarbia-wall.jpg',
        'vstep1' => 'redrug-teaset.jpg',
        'vstep2' => 'portrait-man.jpg',
        'vstep3' => 'univers-cuivre.jpg',
    ];

    /** Image slots per territory → default theme filename (mirrors $CFG in territoire.tpl). */
    const TERR_IMG_SLOTS = [
        'bejaad' => [
            'hero' => 'zarbia-store.jpg', 'fig' => 'loom-zarbia.jpg', 'feat' => 'redrug-teaset.jpg',
            'gal0' => 'zarbia-shop.jpg', 'gal1' => 'zarbia-hall.jpg', 'gal2' => 'zarbia-wall.jpg', 'gal3' => 'woman-street.jpg',
            'step0' => 'zarbia-store.jpg', 'step1' => 'loom-zarbia.jpg', 'step2' => 'zarbia-shop.jpg', 'step3' => 'zarbia-hall.jpg', 'step4' => 'zarbia-wall.jpg', 's3c' => 'redrug-teaset.jpg',
            'arth' => 'loom-zarbia.jpg',
            'fc0' => 'zarbia-wall.jpg', 'fc1' => 'ceramic.jpg', 'fc2' => 'univers-cuivre.jpg', 'fc3' => 'woman-street.jpg',
        ],
        'khemisset' => [
            'hero' => 'zarbia-wall.jpg', 'fig' => 'loom-zarbia.jpg', 'feat' => 'zarbia-hall.jpg',
            'gal0' => 'zarbia-store.jpg', 'gal1' => 'redrug-teaset.jpg', 'gal2' => 'zarbia-shop.jpg', 'gal3' => 'woman-street.jpg',
            'step0' => 'redrug-teaset.jpg', 'step1' => 'loom-zarbia.jpg', 'step2' => 'zarbia-hall.jpg', 'step3' => 'zarbia-wall.jpg', 'step4' => 'zarbia-shop.jpg', 's3c' => 'zarbia-store.jpg',
            // "Les filières du territoire" icon cards — one photo per filière (paired by index with the `f` list).
            'fil0' => 'loom-zarbia.jpg', 'fil1' => 'zarbia-wall.jpg', 'fil2' => 'woman-street.jpg', 'fil3' => 'market-woman.jpg',
            'fil4' => 'lantern-gold.jpg', 'fil5' => 'ceramic.jpg', 'fil6' => 'souk-ceramics.jpg', 'fil7' => 'teaset-sun.jpg',
        ],
    ];

    /** Homepage image slots → default theme filename. (Coopérative photos stay owned by CooperativeMaker.) */
    const HOME_IMG_SLOTS = [
        'hero1'    => 'hero-slide-1.jpg',
        'hero2'    => 'hero-slide-2.jpg',
        'hero3'    => 'hero-slide-3.jpg',
        'uni1'     => 'univers-zarbia.jpg',
        'uni2'     => 'univers-cuivre.jpg',
        'story'    => 'savoir-faire.webp',
        'story_av' => 'portrait-man.jpg',
        'terr1'    => 'zarbia-wall.jpg',
        'terr2'    => 'teapot-cards.jpg',
        'hub'      => 'notre-modele-ecosystem.jpg',
        'vsart0'   => 'market-woman.jpg',
        'vsart1'   => 'market-woman.jpg',
        'vsart2'   => 'market-man.jpg',
        // commercial banners: one wide, two stacked beside it
        'ban1'     => 'zarbia-shop.jpg',
        'ban2'     => 'teapot-tray.jpg',
        'ban3'     => 'lantern-gold.jpg',
    ];

    public function __construct()
    {
        $this->name = 'twizacontent';
        $this->tab = 'front_office_features';
        $this->version = '1.6.0';
        $this->author = 'Twiza';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '1.7.0.0', 'max' => _PS_VERSION_];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Twiza — Contenu des pages');
        $this->description = $this->l('Modifier les textes (FR/AR) et les photos des pages Twiza — accueil, Notre modèle, Nos univers, Les créations TWIZA, territoires, pied de page — depuis le Back Office.');
        $this->confirmUninstall = $this->l('Désinstaller ce module ? Les textes et photos personnalisés seront conservés en base.');
    }

    public function install()
    {
        $ok = parent::install()
            && $this->registerHook('actionFrontControllerSetMedia')
            && $this->registerHook('moduleRoutes')
            && $this->registerHook('filterCmsContent')
            && $this->registerHook('filterProductContent')
            && $this->registerHook(self::CATMENU_HOOKS)
            && $this->installFiguresHook()
            && $this->ensureUploadDir()
            && $this->ensureUploadDir(TwizaBuilder::UPLOAD_SUB)
            && TwizaBuilder::installTables()
            && TwizaPartner::installTable()
            && $this->installTab();

        if (!$ok) {
            return false;
        }

        // Portability Phase 3 — deliberately AFTER the chain above and
        // deliberately not part of it. A shop that already has the six brand
        // pages gets a no-op; a shop where creating one fails still ends up
        // with a working module, because every call site in the theme falls
        // back to its shipped id. Failing an install over a CMS page would be
        // the wrong trade.
        $this->ensureBrandPages();
        $this->ensureMenuLinks();

        return true;
    }

    public function uninstall()
    {
        // Keep stored content on uninstall (non-destructive); just drop the module + its BO tab.
        $this->uninstallTab();
        return parent::uninstall();
    }

    /** Add a "Twiza — Contenu" entry under BO ▸ Apparence (AdminParentThemes). */
    public function installTab()
    {
        if (Tab::getIdFromClassName('AdminTwizaContent')) {
            return true; // already present
        }
        $tab = new Tab();
        $tab->class_name = 'AdminTwizaContent';
        $tab->module = $this->name;
        $tab->icon = 'edit';
        $tab->id_parent = (int) Tab::getIdFromClassName('AdminParentThemes');
        foreach (Language::getLanguages(false) as $lang) {
            $tab->name[(int) $lang['id_lang']] = 'Twiza — Contenu';
        }
        return (bool) $tab->add();
    }

    public function uninstallTab()
    {
        $idTab = (int) Tab::getIdFromClassName('AdminTwizaContent');
        if ($idTab) {
            $tab = new Tab($idTab);
            return (bool) $tab->delete();
        }
        return true;
    }

    private function ensureUploadDir($sub = 'model')
    {
        $dir = _PS_MODULE_DIR_ . $this->name . '/uploads/' . $sub . '/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        if (is_dir($dir) && !file_exists($dir . 'index.php')) {
            @file_put_contents($dir . 'index.php', "<?php\nheader('Location: ../');\n");
        }
        return is_dir($dir);
    }

    /* =====================================================================
       BACK OFFICE — configuration screen
       ===================================================================== */
    public function getContent()
    {
        TwizaBuilder::ensureTables();

        $output = '';
        if (Tools::isSubmit('submitTwizaModel')) {
            $output .= $this->saveModel();
        }
        if (Tools::isSubmit('submitTwizaTerr')) {
            $terr = Tools::getValue('tw_terr') === 'khemisset' ? 'khemisset' : 'bejaad';
            $output .= $this->saveTerritoire($terr);
        }
        if (Tools::isSubmit('submitTwizaHome')) {
            $output .= $this->saveHome();
        }
        if (Tools::isSubmit('submitTwizaUnivers')) {
            $output .= $this->saveUnivers();
        }
        if (Tools::isSubmit('submitTwizaTerritoires')) {
            $output .= $this->saveTerritoires();
        }
        if (Tools::isSubmit('submitTwizaCreations')) {
            $output .= $this->saveCreations();
        }
        if (Tools::isSubmit('submitTwizaFooter')) {
            $output .= $this->saveFooter();
        }
        if (Tools::isSubmit('submitTwizaMap')) {
            $output .= $this->saveMap();
        }
        if (Tools::isSubmit('submitTwizaCards')) {
            $output .= $this->saveCards();
        }
        if (Tools::isSubmit('submitTwizaEnsurePages')) {
            $output .= $this->runInstaller();
        }

        $page = Tools::getValue('tw_page');
        if (!in_array($page, ['home', 'model', 'univers', 'creations', 'territoires', 'terr_khemisset', 'terr_bejaad', 'footer', 'map', 'cards', 'dyn'], true)) {
            $page = 'home';
        }

        // The dynamic builder owns its own action routing + rendering.
        if ($page === 'dyn') {
            $output .= $this->handleDynamic();
            $output .= $this->renderPageNav('dyn');
            $output .= $this->renderDynamic();
            return $output;
        }

        $output .= $this->renderPageNav($page);

        if ($page === 'terr_khemisset') {
            $output .= $this->renderTerritoireForm('khemisset');
        } elseif ($page === 'terr_bejaad') {
            $output .= $this->renderTerritoireForm('bejaad');
        } elseif ($page === 'model') {
            $output .= $this->renderModelForm();
        } elseif ($page === 'univers') {
            $output .= $this->renderUniversForm();
        } elseif ($page === 'creations') {
            $output .= $this->renderCreationsForm();
        } elseif ($page === 'territoires') {
            $output .= $this->renderTerritoiresForm();
        } elseif ($page === 'footer') {
            $output .= $this->renderFooterForm();
        } elseif ($page === 'map') {
            $output .= $this->renderMapForm();
        } elseif ($page === 'cards') {
            $output .= $this->renderCardsForm();
        } else {
            $output .= $this->renderHomeForm();
        }
        return $output;
    }

    /** Base configure URL (without the tw_page selector). */
    private function configureBaseUrl()
    {
        return AdminController::$currentIndex . '&configure=' . $this->name
            . '&token=' . Tools::getAdminTokenLite('AdminModules');
    }

    /** Tab bar to switch between the editable pages. */
    private function renderPageNav($active)
    {
        $base = $this->configureBaseUrl();
        $tabs = [
            'home' => $this->l('Accueil'),
            'model' => $this->l('Notre modèle'),
            'univers' => $this->l('Nos univers'),
            'creations' => $this->l('Les créations TWIZA'),
            'territoires' => $this->l('Territoires (hub)'),
            'terr_khemisset' => $this->l('Territoire · Khémisset'),
            'terr_bejaad' => $this->l('Territoire · Bejaâd'),
            'footer' => $this->l('Pied de page'),
            'map' => $this->l('Pages & catégories'),
            'cards' => $this->l('Cartes produit'),
            'dyn' => $this->l('Pages dynamiques'),
        ];
        $html = '<ul class="nav nav-tabs" style="margin-bottom:16px">';
        foreach ($tabs as $key => $label) {
            $cls = ($key === $active) ? ' class="active"' : '';
            $html .= '<li' . $cls . '><a href="' . $base . '&tw_page=' . $key . '">'
                . '<i class="icon icon-file-text-o"></i> ' . $label . '</a></li>';
        }
        $html .= '</ul>';
        return $html;
    }

    /** Persist text (per language JSON) + uploaded images. */
    private function saveModel()
    {
        $langs = Language::getLanguages(true);
        $post = Tools::getValue('m'); // nested: m[key][id_lang], m[grp][i][col][id_lang]
        if (!is_array($post)) {
            $post = [];
        }

        $scalarKeys = $this->modelScalarKeys();
        $repeatables = $this->modelRepeatables(); // grp => [cols]

        $values = [];
        foreach ($langs as $l) {
            $id = (int) $l['id_lang'];
            $rec = [];
            foreach ($scalarKeys as $k) {
                $rec[$k] = isset($post[$k][$id]) ? trim($post[$k][$id]) : '';
            }
            foreach ($repeatables as $grp => $cols) {
                $rec[$grp] = [];
                $rows = isset($post[$grp]) && is_array($post[$grp]) ? $post[$grp] : [];
                foreach ($rows as $i => $row) {
                    $r = [];
                    foreach ($cols as $c) {
                        $r[$c] = isset($row[$c][$id]) ? trim($row[$c][$id]) : '';
                    }
                    $rec[$grp][] = $r;
                }
            }
            // Stamp the schema generation this record was written against, so a
            // later rebuild of the page can tell it apart from its own (see
            // MODEL_SCHEMA_V).
            $rec['_v'] = self::MODEL_SCHEMA_V;
            // base64 so PrestaShop's SQL/HTML escaping (and HTMLPurifier) never
            // mangles the JSON — some fields legitimately contain HTML (<em>).
            $values[$id] = base64_encode(json_encode($rec, JSON_UNESCAPED_UNICODE));
        }
        Configuration::updateValue('TWIZA_MODEL', $values);

        // images — read through the stamp so a save never re-adopts a stale map
        $imgMap = $this->modelImgMap();
        $errors = [];
        $imgMap = $this->applyImgUploads('model', array_keys(self::MODEL_IMG_SLOTS), $imgMap, $errors);
        $imgMap['_v'] = self::MODEL_SCHEMA_V;
        Configuration::updateValue('TWIZA_MODEL_IMG', json_encode($imgMap, JSON_UNESCAPED_UNICODE));

        if ($errors) {
            return $this->displayError(implode('<br>', $errors));
        }
        return $this->displayConfirmation($this->l('Contenu de « Notre modèle » enregistré.'));
    }

    private function renderModelForm()
    {
        $langs = Language::getLanguages(true);
        // resolved current values per language (defaults overlaid with stored)
        $perLang = [];
        $legacy = false;
        foreach ($langs as $l) {
            $perLang[(int) $l['id_lang']] = $this->getModelContent((int) $l['id_lang']);
            $legacy = $legacy || $this->modelStoredIsLegacy((int) $l['id_lang']);
        }
        $legacy = $legacy || $this->modelImgIsLegacy();

        $groups = $this->modelFormGroups(); // structured field metadata
        $imgMeta = $this->modelImageMeta();
        $imgMap = $this->modelImgMap();
        // The shared preview comes from the first language's resolved urls, which
        // is what this tab always showed; the per-language variants are listed
        // beside it by boImageField().
        $first = reset($perLang);
        foreach ($groups as &$g) {
            $imgs = [];
            foreach ($g['images'] as $slot) {
                $imgs[] = $this->boImageField('model', $slot, isset($imgMeta[$slot]) ? $imgMeta[$slot] : $slot, isset(self::MODEL_IMG_SLOTS[$slot]) ? self::MODEL_IMG_SLOTS[$slot] : '', $imgMap, isset($first[$this->slotKey($slot)]) ? $first[$this->slotKey($slot)] : '');
            }
            $g['images'] = $imgs;
        }
        unset($g);

        $this->context->smarty->assign([
            'tw_action' => $this->configureBaseUrl() . '&tw_page=model',
            'tw_langs' => $langs,
            'tw_ref_lang' => (int) $langs[0]['id_lang'],
            'tw_groups' => $groups,
            'tw_values' => $perLang,
            'tw_page_url' => $this->context->link->getCMSLink($this->mapId('modele')),
            'tw_panel_title' => $this->l('Notre modèle'),
            'tw_submit_name' => 'submitTwizaModel',
            'tw_terr' => '',
            // Shown only while content written by the previous seven-section
            // editor is still on file. It is not read (see MODEL_SCHEMA_V) and
            // not deleted; the first save from this form replaces it. Until then
            // the merchant would otherwise see the default copy in the fields
            // with no idea their old text and logos still exist.
            'tw_stale' => $legacy
                ? $this->l('Cette page a été refondue en neuf sections. Les textes et les logos saisis dans l’ancien éditeur sont conservés en base mais ne sont plus lus : les champs ci-dessous affichent le contenu par défaut du thème. Les logos de partenaires étaient associés à l’ancienne liste et ne correspondent plus aux noms actuels — redéposez-les en vérifiant chaque carte. Enregistrez pour adopter la nouvelle version.')
                : '',
        ]);

        return $this->display(__FILE__, 'views/templates/admin/configure.tpl');
    }

    /** Map an image slot to the resolved url key used in the content array. */
    private function slotKey($slot)
    {
        // Slots that live inside a repeatable row get a flat helper key so the BO
        // form can show a thumbnail without walking the rows (see getModelContent).
        if (strpos($slot, 'partner') === 0) {
            return 'partimg' . substr($slot, 7); // partimg0..5
        }
        if (strpos($slot, 'stat') === 0) {
            return 'statimg' . substr($slot, 4); // statimg0..3
        }
        return $slot . '_img';
    }

    /* =====================================================================
       FRONT — friendly URLs
       ===================================================================== */
    /**
     * Give the partnership page a real address.
     *
     * The « Devenir partenaire » CTA is quoted in print and in the footer, so
     * it deserves /devenir-partenaire rather than the raw
     * ?fc=module&module=twizacontent&controller=partner. One rule, both
     * languages: the slug is the brand's own wording and stays French in the
     * Arabic interface, exactly as « Marketplace » does.
     */
    public function hookModuleRoutes($params)
    {
        return [
            'module-twizacontent-partner' => [
                'controller' => 'partner',
                'rule' => 'devenir-partenaire',
                'keywords' => [],
                'params' => [
                    'fc' => 'module',
                    'module' => 'twizacontent',
                ],
            ],
        ];
    }

    /**
     * CMS body text — repair the Latin numbers Arabic bidi takes apart.
     *
     * `filterCmsContent` is a CHAINED hook: whatever this returns is what the
     * next module receives and what the controller assigns to {$cms}. So the
     * array has to be handed back whole, not just the piece that changed.
     */
    public function hookFilterCmsContent($params)
    {
        return $this->bidiFilter($params, ['content']);
    }

    /**
     * Product copy — same repair. The catalogue carries ranges like « 1 800 à
     * 2 500 m », and a plain space between two digit groups is a bidi neutral:
     * on an Arabic page it resolves RTL and the groups swap, even when the
     * sentence around them is French.
     */
    public function hookFilterProductContent($params)
    {
        return $this->bidiFilter($params, ['description', 'description_short']);
    }

    /**
     * Arabic only. In French every one of these tokens already prints correctly,
     * and a page that cannot change cannot regress. The stored content is left
     * exactly as staff typed it — this is a render-time repair, so the back
     * office keeps showing plain text. See TwizaBidi for the rule that breaks.
     */
    private function bidiFilter($params, array $fields)
    {
        if (empty($params['object']) || empty($this->context->language->is_rtl)) {
            return $params;
        }
        $object = $params['object'];
        foreach ($fields as $field) {
            if (is_array($object) && isset($object[$field])) {
                $object[$field] = TwizaBidi::isolateNumbers($object[$field]);
            } elseif (is_object($object) && isset($object->{$field})) {
                $object->{$field} = TwizaBidi::isolateNumbers($object->{$field});
            }
        }
        $params['object'] = $object;

        return $params;
    }

    /* =====================================================================
       THE ID MAP — which CMS page / category each theme link means
       =====================================================================
       The theme used to name this shop's primary keys directly: CMS 10 was
       « Notre modèle », category 134 was the territoire's collection, and
       `cms/page.tpl` routed on `$cms.id == 11`. Clone the theme onto another
       PrestaShop and those ids are absent, or — worse for the four legal
       links, whose ids are low — present and pointing at unrelated documents.

       So the ids move here, into one editable map, and the theme asks for
       them by name. Two rules keep that safe:

         1. `twizaMap()` ALWAYS returns every key, resolved and validated.
            Staff can leave a field unset; they cannot produce a half-map.
         2. The theme still writes its own id as a Smarty `|default:`, so a
            shop running the theme WITHOUT this module behaves exactly as it
            did before the map existed. Degrading to today is the floor.

       Adding a link that names an id? Add the key in mapDefaults(), a row in
       mapFields() so staff can point it somewhere, and use it at the call
       site. The inventory in TWIZA_THEME_HANDOFF.md ▶ PORTABILITY is the
       audit trail. */

    /** Configuration key holding the JSON map. */
    const MAP_CONF = 'TWIZA_MAP';

    /**
     * The ids this theme ships with — twiza.pro's own.
     *
     * These are defaults, not truth: every one is overridable from
     * BO ▸ Apparence ▸ Twiza — Contenu ▸ « Pages & catégories ». The
     * marketplace is the one key that needs no configuring anywhere, because
     * PrestaShop already records which category is the shop's home.
     */
    public static function mapDefaults()
    {
        $home = (int) Configuration::get('PS_HOME_CATEGORY');

        return [
            // CMS — the five brand pages the theme renders itself
            'modele'        => 10,
            'khemisset'     => 11,
            'bejaad'        => 12,
            'univers'       => 13,
            'territoires'   => 14,
            'creations'     => 16,
            // CMS — documents the theme only links to
            'legal1'        => 2,
            'legal2'        => 6,
            'legal3'        => 7,
            'legal4'        => 9,
            'privacy'       => 6,
            // Categories
            'marketplace'   => $home > 0 ? $home : 2,
            'collection'    => 134,
            'creations_cat' => 186,
            // First card of the Univers page's « Choisissez votre univers »,
            // as on twiza.ma (owner, 2026-10-14)
            'metal_cat'     => 133,
            // Kept OUT of the header's categories menu, which lists the trades
            // only (owner, 2026-10-13)
            'univers_cat'   => 194,
            'families_cat'  => 202,
        ];
    }

    /** Resolved map, memoised for the request (see twizaMap). */
    private $mapCache = null;

    /** Resolved map, memoised for the request. */
    public function twizaMap()
    {
        if ($this->mapCache !== null) {
            return $this->mapCache;
        }

        $map = self::mapDefaults();

        $raw = Configuration::get(self::MAP_CONF);
        $stored = $raw ? json_decode($raw, true) : null;
        if (is_array($stored)) {
            foreach ($map as $key => $default) {
                // A stored 0, empty string or junk means "not chosen" and keeps
                // the shipped id — never a broken link built from nothing.
                if (isset($stored[$key]) && (int) $stored[$key] > 0) {
                    $map[$key] = (int) $stored[$key];
                }
            }
        }

        $this->mapCache = $map;

        return $map;
    }

    /** One id by name, with the shipped default as the floor. */
    public function mapId($key)
    {
        $map = $this->twizaMap();

        return isset($map[$key]) ? (int) $map[$key] : 0;
    }

    /**
     * The two territoire pages, keyed by the token territoire.tpl is given.
     *
     * The router walks this both ways — id → token when a CMS page is being
     * rendered, token → id when a tab is being built — so it stays one array
     * rather than two lookups that could disagree.
     */
    public function terrCms()
    {
        return [
            'khemisset' => $this->mapId('khemisset'),
            'bejaad' => $this->mapId('bejaad'),
        ];
    }

    /* ---------------------------------------------------------------------
       THE ID MAP — the installer (portability Phase 3)
       --------------------------------------------------------------------- */

    /**
     * The six pages the theme draws itself, described well enough to create.
     *
     * The theme's cms/page.tpl replaces the BODY of these pages entirely, so
     * what is created here is a shell: a title, a slug, and one sentence that
     * is read only if the twiza theme is switched off. The copy lives in this
     * module's own tabs, never in the CMS record — which is exactly why
     * creating the page is enough to make a clone faithful.
     *
     * The slug is deliberately the SAME in every language, which is what this
     * shop already does (id 10 is `notre-modele` in Arabic too). Routing never
     * reads it: the router matches on the id, for the reason recorded in
     * TWIZA_THEME_HANDOFF.md ▶ PORTABILITY — slugs are not language-stable.
     */
    public function brandPageSpecs()
    {
        return [
            'modele' => [
                'slug' => 'notre-modele',
                'title' => ['fr' => 'Notre modèle', 'ar' => 'نموذجنا', 'en' => 'Our model'],
            ],
            'univers' => [
                'slug' => 'notre-univers',
                'title' => ['fr' => 'Nos univers', 'ar' => 'عوالمنا', 'en' => 'Our universes'],
            ],
            'territoires' => [
                'slug' => 'territoires',
                'title' => ['fr' => 'Territoires', 'ar' => 'المناطق', 'en' => 'Territories'],
            ],
            'creations' => [
                'slug' => 'les-creations-twiza',
                'title' => ['fr' => 'Les créations TWIZA', 'ar' => 'إبداعات تويزا', 'en' => 'TWIZA creations'],
            ],
            'khemisset' => [
                'slug' => 'khemisset',
                'title' => ['fr' => 'Khémisset', 'ar' => 'الخميسات', 'en' => 'Khemisset'],
            ],
            'bejaad' => [
                'slug' => 'bejaad',
                'title' => ['fr' => 'Bejaâd', 'ar' => 'بجعد', 'en' => 'Bejaad'],
            ],
        ];
    }

    /**
     * The body a created page carries — the only text on it the theme does not
     * overwrite, and therefore the only text anyone reads if the theme is off.
     */
    private function brandPageBody($iso, $title)
    {
        if ($iso === 'ar') {
            return '<p>تُرسم صفحة « ' . $title . ' » بواسطة قالب TWIZA.'
                . ' يُحرَّر محتواها من لوحة التحكم ▸ المظهر ▸ Twiza — Contenu.</p>';
        }
        if ($iso === 'en') {
            return '<p>The « ' . $title . ' » page is drawn by the TWIZA theme.'
                . ' Its content is edited in BO ▸ Design ▸ Twiza — Contenu.</p>';
        }

        return '<p>La page « ' . $title . ' » est dessinée par le thème TWIZA.'
            . ' Son contenu se modifie dans BO ▸ Apparence ▸ Twiza — Contenu.</p>';
    }

    /**
     * Create the brand pages this shop is missing and record their ids.
     *
     * Idempotent by construction: a key whose mapped id loads a real CMS record
     * is left alone. On twiza.pro every one of them does, so this is a no-op
     * here — which is the point. It is written for the OTHER shop, the clone
     * where the theme renders but the six pages do not exist.
     *
     * Categories are deliberately NOT created. A category the installer invents
     * would be empty, and an empty marketplace is worse than a marketplace
     * pointing at the shop's real home category — which `marketplace` already
     * defaults to. Those three keys stay a human decision in the BO tab.
     *
     * @param bool $dryRun report what would happen and write nothing
     *
     * @return array key => ['status' => present|created|would-create|failed, 'id' => int, 'title' => string]
     */
    public function ensureBrandPages($dryRun = false)
    {
        $report = [];
        $map = $this->twizaMap();

        $raw = Configuration::get(self::MAP_CONF);
        $stored = $raw ? json_decode($raw, true) : null;
        if (!is_array($stored)) {
            $stored = [];
        }
        $changed = false;

        foreach ($this->brandPageSpecs() as $key => $spec) {
            $id = isset($map[$key]) ? (int) $map[$key] : 0;

            if ($id > 0) {
                $cms = new CMS($id);
                if (Validate::isLoadedObject($cms)) {
                    $report[$key] = [
                        'status' => 'present',
                        'id' => $id,
                        'title' => $spec['title']['fr'],
                    ];
                    continue;
                }
            }

            if ($dryRun) {
                $report[$key] = ['status' => 'would-create', 'id' => 0, 'title' => $spec['title']['fr']];
                continue;
            }

            $newId = $this->createBrandPage($spec);
            if ($newId > 0) {
                $stored[$key] = $newId;
                $changed = true;
                $report[$key] = ['status' => 'created', 'id' => $newId, 'title' => $spec['title']['fr']];
            } else {
                $report[$key] = ['status' => 'failed', 'id' => 0, 'title' => $spec['title']['fr']];
            }
        }

        if ($changed) {
            Configuration::updateValue(self::MAP_CONF, json_encode($stored));
            // The memo was filled by twizaMap() above, before these ids existed.
            $this->mapCache = null;
        }

        return $report;
    }

    /** One brand page, in every installed language. Returns its id, or 0. */
    private function createBrandPage(array $spec)
    {
        $cms = new CMS();
        $cms->id_cms_category = 1;
        $cms->active = 1;
        $cms->indexation = 1;
        $cms->position = 1 + (int) Db::getInstance()->getValue(
            'SELECT MAX(position) FROM ' . _DB_PREFIX_ . 'cms WHERE id_cms_category = 1'
        );

        foreach (Language::getLanguages(false) as $lang) {
            $idLang = (int) $lang['id_lang'];
            $iso = $lang['iso_code'];
            $title = isset($spec['title'][$iso]) ? $spec['title'][$iso] : $spec['title']['fr'];

            $cms->meta_title[$idLang] = $title;
            $cms->meta_description[$idLang] = '';
            $cms->link_rewrite[$idLang] = $spec['slug'];
            $cms->content[$idLang] = $this->brandPageBody($iso, $title);
        }

        $cms->id_shop_list = Shop::getContextListShopID();

        if (!$cms->add()) {
            return 0;
        }

        // multilang_shop objects normally associate themselves, but a module
        // installed from the CLI has no shop context to associate FROM. Assert
        // the row rather than trust it: a page with no cms_shop row exists in
        // the back office and 404s on the front, which reads as a theme bug.
        $idCms = (int) $cms->id;
        foreach (Shop::getShops(true, null, true) as $idShop) {
            Db::getInstance()->execute(
                'INSERT IGNORE INTO ' . _DB_PREFIX_ . 'cms_shop (id_cms, id_shop) VALUES ('
                . $idCms . ', ' . (int) $idShop . ')'
            );
        }

        return $idCms;
    }

    /**
     * Put the brand pages in the main menu on a shop that has no menu yet.
     *
     * Deliberately conservative: this runs ONLY when ps_mainmenu carries no
     * custom link at all. A shop whose menu someone has already arranged is
     * left exactly as it is — an installer that appends six entries to a menu
     * somebody curated is a bug, not a feature, and it is the kind of bug that
     * is noticed a week later by a customer rather than by whoever installed
     * the theme.
     *
     * On twiza.pro MOD_BLOCKTOPMENU_ITEMS is already `LNK6,…,LNK11`, so this
     * returns 'skipped' and touches nothing.
     *
     * @param bool $dryRun report what would happen and write nothing
     *
     * @return array ['status' => created|skipped|unavailable, 'links' => [label…]]
     */
    public function ensureMenuLinks($dryRun = false)
    {
        if (!Module::isInstalled('ps_mainmenu') || !Module::isEnabled('ps_mainmenu')) {
            return ['status' => 'unavailable', 'links' => []];
        }

        $items = (string) Configuration::get('MOD_BLOCKTOPMENU_ITEMS');
        if (strpos($items, 'LNK') !== false) {
            return ['status' => 'skipped', 'links' => []];
        }

        // What goes in the menu, in order. 'cms' rows resolve through the map,
        // so they follow whatever ensureBrandPages() just created; the two
        // others are computed per language like every other link in the theme.
        $wanted = [
            ['home', null, ['fr' => 'Accueil', 'ar' => 'الرئيسية', 'en' => 'Home']],
            ['cms', 'modele', ['fr' => 'Notre modèle', 'ar' => 'نموذجنا', 'en' => 'Our model']],
            ['cms', 'univers', ['fr' => 'Nos univers', 'ar' => 'عوالمنا', 'en' => 'Our universes']],
            ['cms', 'territoires', ['fr' => 'Territoires', 'ar' => 'المناطق', 'en' => 'Territories']],
            ['cat', 'marketplace', ['fr' => 'Marketplace', 'ar' => 'المتجر', 'en' => 'Marketplace']],
        ];

        $labels = [];
        foreach ($wanted as $row) {
            $labels[] = $row[2]['fr'];
        }

        if ($dryRun) {
            return ['status' => 'would-create', 'links' => $labels];
        }

        $db = Db::getInstance();
        $idShop = (int) $this->context->shop->id;
        $langs = Language::getLanguages(false);
        $created = [];

        foreach ($wanted as $row) {
            list($kind, $key, $label) = $row;

            $db->insert('linksmenutop', ['id_shop' => $idShop, 'new_window' => 0]);
            $idLink = (int) $db->Insert_ID();
            if (!$idLink) {
                continue;
            }

            foreach ($langs as $lang) {
                $idLang = (int) $lang['id_lang'];
                $iso = $lang['iso_code'];

                if ($kind === 'cms') {
                    $url = $this->context->link->getCMSLink($this->mapId($key), null, null, $idLang);
                } elseif ($kind === 'cat') {
                    $url = $this->context->link->getCategoryLink($this->mapId($key), null, $idLang);
                } else {
                    $url = $this->context->link->getPageLink('index', null, $idLang);
                }

                $db->insert('linksmenutop_lang', [
                    'id_linksmenutop' => $idLink,
                    'id_lang' => $idLang,
                    'id_shop' => $idShop,
                    'label' => pSQL(isset($label[$iso]) ? $label[$iso] : $label['fr']),
                    // The column is varchar(128); a long absolute URL would be
                    // truncated into a 404 rather than rejected.
                    'link' => pSQL(Tools::substr($url, 0, 128)),
                ]);
            }

            $created[] = 'LNK' . $idLink;
        }

        if ($created) {
            Configuration::updateValue('MOD_BLOCKTOPMENU_ITEMS', implode(',', $created));
        }

        return ['status' => 'created', 'links' => $labels];
    }

    /* ---------------------------------------------------------------------
       THE ID MAP — back office
       --------------------------------------------------------------------- */

    /**
     * The map, described for the form: key, what kind of record it points at,
     * the label staff read, and a hint saying what breaks if it is wrong.
     *
     * Grouped the way the pages are grouped everywhere else in this tab bar,
     * so the tab reads like the site rather than like a table of ids.
     */
    private function mapFields()
    {
        return [
            [
                'title' => $this->l('Pages de marque — celles que le thème dessine lui-même'),
                'intro' => $this->l('Le thème reconnaît ces pages à leur identifiant : c’est ce qui décide quel gabarit s’affiche. Pointez-les ailleurs et c’est l’autre page qui prend le dessin.'),
                'rows' => [
                    ['modele', 'cms', $this->l('« Notre modèle »'), ''],
                    ['univers', 'cms', $this->l('« Nos univers »'), ''],
                    ['territoires', 'cms', $this->l('« Territoires » (le hub)'), ''],
                    ['creations', 'cms', $this->l('« Les créations TWIZA »'), ''],
                    ['khemisset', 'cms', $this->l('Territoire · Khémisset'), ''],
                    ['bejaad', 'cms', $this->l('Territoire · Bejaâd'), ''],
                ],
            ],
            [
                'title' => $this->l('Documents — le thème ne fait qu’y renvoyer'),
                'intro' => $this->l('Ce sont les quatre liens du bas de page, plus la page de confidentialité citée par le formulaire « Devenir partenaire ». Leurs identifiants sont bas, donc sur une autre boutique ils existent presque toujours — en désignant autre chose. Un lien qui mène au mauvais document ne se voit pas ; vérifiez-les.'),
                'rows' => [
                    ['legal1', 'cms', $this->l('Bas de page · lien 1 — mentions légales'), ''],
                    ['legal2', 'cms', $this->l('Bas de page · lien 2 — confidentialité'), ''],
                    ['legal3', 'cms', $this->l('Bas de page · lien 3 — CGV'), ''],
                    ['legal4', 'cms', $this->l('Bas de page · lien 4 — retours'), ''],
                    ['privacy', 'cms', $this->l('Confidentialité citée par le formulaire partenaire'), $this->l('En général la même page que le lien 2 ci-dessus.')],
                ],
            ],
            [
                'title' => $this->l('Catégories'),
                'intro' => $this->l('Les boutons « Découvrir la marketplace » du site entier, et les deux passerelles vers une collection précise.'),
                'rows' => [
                    ['marketplace', 'cat', $this->l('Marketplace — la racine boutique'), $this->l('Par défaut : la catégorie d’accueil de PrestaShop. Il n’y a normalement rien à changer ici.')],
                    ['collection', 'cat', $this->l('Collection mise en avant par les pages Territoire'), $this->l('Le bouton boutique des pages territoire quand aucune URL n’est saisie dans leur onglet.')],
                    ['creations_cat', 'cat', $this->l('Catégorie des « créations TWIZA »'), $this->l('Ses sous-catégories deviennent les familles de savoir-faire.')],
                    ['metal_cat', 'cat', $this->l('Univers « métal » de la page Nos univers'), $this->l('Première des trois cartes « Choisissez votre univers », comme sur twiza.ma ; viennent ensuite la collection et les créations TWIZA ci-dessus.')],
                    ['univers_cat', 'cat', $this->l('« Nos univers » — hors du menu Catégories'), $this->l('Le menu « Catégories » de l’en-tête liste les métiers : cette catégorie n’y figure pas.')],
                    ['families_cat', 'cat', $this->l('Familles commerciales — hors du menu Catégories'), $this->l('Idem : ses collections ont leurs propres accès, elles ne figurent pas dans le menu.')],
                ],
            ],
        ];
    }

    /** Active CMS pages, id => title, for the dropdowns. */
    private function mapCmsChoices($idLang)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT c.id_cms, l.meta_title
               FROM ' . _DB_PREFIX_ . 'cms c
               JOIN ' . _DB_PREFIX_ . 'cms_lang l
                 ON l.id_cms = c.id_cms AND l.id_lang = ' . (int) $idLang . '
              WHERE c.active = 1
           ORDER BY c.id_cms'
        );

        $out = [];
        foreach ((array) $rows as $r) {
            $out[(int) $r['id_cms']] = '#' . (int) $r['id_cms'] . ' · ' . $r['meta_title'];
        }

        return $out;
    }

    /** Active categories below the root, id => indented name, for the dropdowns. */
    private function mapCatChoices($idLang)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT c.id_category, c.level_depth, l.name
               FROM ' . _DB_PREFIX_ . 'category c
               JOIN ' . _DB_PREFIX_ . 'category_lang l
                 ON l.id_category = c.id_category AND l.id_lang = ' . (int) $idLang . '
              WHERE c.active = 1 AND c.id_parent > 0
           ORDER BY c.nleft'
        );

        $out = [];
        foreach ((array) $rows as $r) {
            $depth = max(0, (int) $r['level_depth'] - 1);
            $out[(int) $r['id_category']] = str_repeat('— ', $depth) . $r['name']
                . ' (#' . (int) $r['id_category'] . ')';
        }

        return $out;
    }

    private function renderMapForm()
    {
        $idLang = (int) $this->context->language->id;
        $map = $this->twizaMap();
        $defaults = self::mapDefaults();
        $cms = $this->mapCmsChoices($idLang);
        $cats = $this->mapCatChoices($idLang);

        $groups = $this->mapFields();
        foreach ($groups as &$g) {
            foreach ($g['rows'] as &$row) {
                $key = $row[0];
                $choices = ($row[1] === 'cms') ? $cms : $cats;
                $current = (int) $map[$key];
                $row = [
                    'key' => $key,
                    'label' => $row[2],
                    'hint' => $row[3],
                    'value' => $current,
                    'default' => (int) $defaults[$key],
                    'choices' => $choices,
                    // A page can be deleted after it was chosen. Say so on the
                    // row rather than silently showing the first option.
                    'missing' => !isset($choices[$current]),
                ];
            }
            unset($row);
        }
        unset($g);

        // What the installer WOULD do, computed for the page rather than after
        // pressing it: a tab that can only tell you what is missing once you
        // have already changed something is not much of an answer.
        $plan = $this->ensureBrandPages(true);
        $missing = [];
        foreach ($plan as $key => $row) {
            if ($row['status'] !== 'present') {
                $missing[] = $row['title'];
            }
        }
        $menuPlan = $this->ensureMenuLinks(true);

        $this->context->smarty->assign([
            'tw_action' => $this->configureBaseUrl() . '&tw_page=map',
            'tw_map_groups' => $groups,
            'tw_map_missing' => $missing ? implode(' · ', $missing) : '',
            'tw_map_menu' => $menuPlan['status'],
        ]);

        return $this->display(__FILE__, 'views/templates/admin/map.tpl');
    }

    /**
     * « Cartes produit » — the one switch that brings the card's two buttons
     * back (owner, 2026-10-12). Off, or never set, is the Etsy card.
     */
    const CARD_BUTTONS_CONF = 'TWIZA_CARD_BUTTONS';

    private function renderCardsForm()
    {
        $this->context->smarty->assign([
            'tw_action' => $this->configureBaseUrl() . '&tw_page=cards',
            'tw_card_buttons' => (bool) Configuration::get(self::CARD_BUTTONS_CONF),
        ]);

        return $this->display(__FILE__, 'views/templates/admin/cards.tpl');
    }

    private function saveCards()
    {
        Configuration::updateValue(self::CARD_BUTTONS_CONF, (int) Tools::getValue('tw_card_buttons') === 1 ? 1 : 0);

        return $this->displayConfirmation($this->l('Présentation des cartes produit enregistrée.'));
    }

    private function saveMap()
    {
        $post = Tools::getValue('tw_map');
        if (!is_array($post)) {
            $post = [];
        }

        $out = [];
        foreach (array_keys(self::mapDefaults()) as $key) {
            if (isset($post[$key]) && (int) $post[$key] > 0) {
                $out[$key] = (int) $post[$key];
            }
        }
        Configuration::updateValue(self::MAP_CONF, json_encode($out));

        // The memo was filled before this save; drop it so the confirmation
        // screen re-reads what was just written.
        $this->mapCache = null;

        return $this->displayConfirmation($this->l('Correspondance des pages et catégories enregistrée.'));
    }

    /**
     * The « Créer les pages manquantes » button on the map tab.
     *
     * Same code path the install hook takes, so what staff can press and what
     * a fresh install does cannot drift apart. It reports per page rather than
     * saying "done": an installer that silently creates five pages and fails
     * the sixth is the one that wastes an afternoon.
     */
    private function runInstaller()
    {
        $pages = $this->ensureBrandPages();
        $menu = $this->ensureMenuLinks();

        $created = [];
        $present = [];
        $failed = [];
        foreach ($pages as $row) {
            if ($row['status'] === 'created') {
                $created[] = $row['title'] . ' (#' . $row['id'] . ')';
            } elseif ($row['status'] === 'present') {
                $present[] = $row['title'] . ' (#' . $row['id'] . ')';
            } else {
                $failed[] = $row['title'];
            }
        }

        $out = '';

        if ($created) {
            $out .= $this->displayConfirmation(
                $this->l('Pages créées et enregistrées dans la correspondance :') . ' ' . implode(' · ', $created)
            );
        }
        if ($present && !$created) {
            $out .= $this->displayConfirmation(
                $this->l('Rien à créer : les six pages de marque existent déjà.')
            );
        } elseif ($present) {
            $out .= $this->displayConfirmation(
                $this->l('Déjà en place :') . ' ' . implode(' · ', $present)
            );
        }
        if ($failed) {
            $out .= $this->displayError(
                $this->l('Échec de création :') . ' ' . implode(' · ', $failed)
            );
        }
        if ($menu['status'] === 'created') {
            $out .= $this->displayConfirmation(
                $this->l('Menu principal renseigné :') . ' ' . implode(' · ', $menu['links'])
            );
        }

        return $out;
    }

    /* =====================================================================
       FRONT — expose resolved content to the template
       ===================================================================== */
    /** Any change to a category empties the categories menu's cache. */
    const CATMENU_HOOKS = ['actionObjectCategoryAddAfter', 'actionObjectCategoryUpdateAfter', 'actionObjectCategoryDeleteAfter', 'actionCategoryUpdate'];

    public function hookActionObjectCategoryAddAfter($params) { TwizaCatMenu::clear(); }

    public function hookActionObjectCategoryUpdateAfter($params) { TwizaCatMenu::clear(); }

    public function hookActionObjectCategoryDeleteAfter($params) { TwizaCatMenu::clear(); }

    /** Fired by a change of position too, which writes no ObjectModel. */
    public function hookActionCategoryUpdate($params) { TwizaCatMenu::clear(); }

    public function hookActionFrontControllerSetMedia()
    {
        $controller = isset($this->context->controller) ? $this->context->controller : null;
        $self = ($controller && isset($controller->php_self)) ? $controller->php_self : '';
        $idLang = (int) $this->context->language->id;

        // The footer is chrome: it renders on every controller, so it is built
        // here unconditionally and the page-specific keys are added to it. The
        // per-page branches below used to `return` after assigning, which is why
        // this is a single assign at the end instead of one per branch.
        $data = ['footer' => $this->getFooterContent($idLang)];

        // Homepage (not a CMS page): keyed on the index controller.
        if ($self === 'index') {
            $data['home'] = $this->getHomeContent($idLang);
        } elseif ($self === 'category') {
            // Only the sub-category rows need anything here; the listing itself is core.
            $idCategory = (int) Tools::getValue('id_category');
            if (!$idCategory && isset($controller->category) && isset($controller->category->id)) {
                $idCategory = (int) $controller->category->id;
            }
            if ($idCategory) {
                $data['subcat_covers'] = $this->subcatCovers($idCategory, $idLang);
                $data['subcat_counts'] = $this->subcatCounts($idCategory);
            }
        } elseif ($self === 'cms') {
            $idCms = (int) Tools::getValue('id_cms');
            if (!$idCms && isset($controller->cms) && isset($controller->cms->id)) {
                $idCms = (int) $controller->cms->id;
            }

            if ($idCms === $this->mapId('modele')) {
                $data['model'] = $this->getModelContent($idLang);
            } elseif ($idCms === $this->mapId('univers')) {
                $data['univers'] = $this->getUniversContent($idLang);
            } elseif ($idCms === $this->mapId('creations')) {
                $data['creations'] = $this->getCreationsContent($idLang);
            } elseif ($idCms === $this->mapId('territoires')) {
                $data['territoires'] = $this->getTerritoiresContent($idLang);
            } else {
                // Territoire pages: id 11 = Khémisset, id 12 = Bejaâd.
                $terr = array_search($idCms, $this->terrCms(), true);
                if ($terr !== false) {
                    $data['territoire'] = $this->getTerritoireContent($idLang, $terr);
                }
            }
        }

        $this->context->smarty->assign('twiza_content', $data);

        // The map rides along on the same hook and the same request. It is
        // assigned unconditionally, like the footer above: the ids it carries
        // are needed by the footer and the breadcrumb, which render on every
        // controller, not only on the branches handled above.
        $this->context->smarty->assign('twiza_map', $this->twizaMap());

        // The header's categories menu (owner, 2026-10-13, step 2): the trades
        // under the Marketplace root, two levels below them, the univers and
        // the commercial families left out. One query, cached until a
        // category changes (see hookActionObjectCategory*).
        try {
            $this->context->smarty->assign('twiza_catmenu', TwizaCatMenu::tree(
                $this->mapId('marketplace'),
                [$this->mapId('univers_cat'), $this->mapId('families_cat')],
                $idLang,
                (int) $this->context->shop->id
            ));
        } catch (\Throwable $e) {
            $this->context->smarty->assign('twiza_catmenu', []);
        }

        // The product card (every listing, every rail) asks one question of the
        // back office: are its two buttons wanted? See renderCardsForm().
        $this->context->smarty->assign('twiza_card', [
            'buttons' => (bool) Configuration::get(self::CARD_BUTTONS_CONF),
        ]);
    }

    /* =====================================================================
       FRONT — "Notre univers" LIVE data (categories + best-sellers)
       ===================================================================== */

    /**
     * Build the live data for the Univers page (CMS id 13):
     *   - explorer_cats : active direct children of the marketplace root that own
     *                     at least one active product (grows as you add/activate
     *                     categories). Each: {id, name, url, img, desc}.
     *   - selection     : per-univers best-seller products (fallback newest).
     *   - marketplace_url / contact_url : resolved shop links.
     * Editable copy (defaults ⊕ BO-stored) + resolved images are merged with the
     * live keys and returned together; the template overlays the whole set over
     * its own $T fallback dictionary via array_merge.
     */
    public function getUniversContent($idLang)
    {
        $idLang = (int) $idLang;
        $link = $this->context->link;

        // ---- editable static copy (defaults ⊕ stored), converted to template shape ----
        $iso = $this->isoOf($idLang);
        $data = $this->getUniversStored($idLang);
        $out = $data;

        /* LES TROIS CHIFFRES SONT CEUX ÉCRITS DANS L'ONGLET « Nos univers »
           (Chiffres clés), tels quels — « 8+ Univers · 600+ Artisans · 4+
           Territoires », comme sur twiza.ma (propriétaire, 2026-10-12 : « اجعل
           العوالم والمناطق كما في twiza.ma »). Ils étaient remplacés ici par les
           nombres mesurés depuis le 2026-09-26 ; c'est désormais la parole du
           propriétaire, modifiable dans l'onglet, et non une mesure. L'accueil
           et Territoires gardent leurs nombres mesurés. */
        // `trust` is a flat list of strings in the template → unwrap {v} rows.
        $out['trust'] = [];
        if (!empty($data['trust']) && is_array($data['trust'])) {
            foreach ($data['trust'] as $row) { $out['trust'][] = isset($row['v']) ? $row['v'] : ''; }
        }
        // stats / vsteps / pillars keep their object shape (template reads .n/.l, .t/.d).

        // ---- resolved images ----
        $imgMap = json_decode(Configuration::get('TWIZA_UNIVERS_IMG'), true) ?: [];
        $out['hero_img'] = $this->resolveImg('univers', 'hero', self::UNIVERS_IMG_SLOTS['hero'], $imgMap, $iso);
        $out['rej_img']  = $this->resolveImg('univers', 'rej', self::UNIVERS_IMG_SLOTS['rej'], $imgMap, $iso);
        $out['vstep_img'] = [
            $this->resolveImg('univers', 'vstep0', self::UNIVERS_IMG_SLOTS['vstep0'], $imgMap, $iso),
            $this->resolveImg('univers', 'vstep1', self::UNIVERS_IMG_SLOTS['vstep1'], $imgMap, $iso),
            $this->resolveImg('univers', 'vstep2', self::UNIVERS_IMG_SLOTS['vstep2'], $imgMap, $iso),
            $this->resolveImg('univers', 'vstep3', self::UNIVERS_IMG_SLOTS['vstep3'], $imgMap, $iso),
        ];

        // ---- live data (categories + best-sellers) ----
        $cats = $this->universCategories($idLang);
        $explorer = [];
        $selection = [];

        foreach ($this->explorerCategories($idLang) as $cat) {
            // « Univers du Maroc » is not an univers like the others: it is the
            // pre-territorial catalogue, and it has a page of its own that tells
            // that story (CMS 16). Its card goes there rather than to a bare
            // listing — this is the only way in the visitor is offered.
            $isCreations = ((int) $cat['id_category'] === $this->mapId('creations_cat'));
            $explorer[] = [
                'id'   => (int) $cat['id_category'],
                'name' => ((int) $cat['id_category'] === $this->mapId('collection') && trim((string) ($data['card_collection'] ?? '')) !== '')
                    ? $data['card_collection'] : $cat['name'],
                'url'  => $isCreations
                    ? $link->getCMSLink($this->mapId('creations'), null, null, $idLang)
                    : $link->getCategoryLink((int) $cat['id_category'], $cat['link_rewrite'], $idLang),
                'img'  => $this->universCatImage((int) $cat['id_category'], $cat['link_rewrite']),
                'desc' => $this->plainExcerpt($cat['description'], 60),
            ];
        }

        foreach ($cats as $cat) {
            $desc = $this->plainExcerpt($cat['description'], 60);
            $products = $this->universBestSellers((int) $cat['id_category'], $idLang);
            if ($products) {
                $selection[] = [
                    'id'       => (int) $cat['id_category'],
                    'name'     => $cat['name'],
                    'url'      => $link->getCategoryLink((int) $cat['id_category'], $cat['link_rewrite'], $idLang),
                    'desc'     => $desc,
                    'products' => $products,
                ];
            }
        }

        $out['explorer_cats']   = $explorer;
        $out['selection']       = $selection;
        $out['marketplace_url'] = $link->getCategoryLink($this->mapId('marketplace'), null, $idLang);
        $out['contact_url']     = $link->getPageLink('contact', true, $idLang);

        return $out;
    }

    /** Internal object-shaped values (defaults ⊕ stored) for a language — used by front + BO form. */
    private function getUniversStored($idLang)
    {
        $iso = $this->isoOf($idLang);
        $data = $this->universDefaults($iso);

        $raw = Configuration::get('TWIZA_UNIVERS', (int) $idLang);
        if ($raw) {
            $decoded = base64_decode($raw, true);
            $stored = $decoded ? json_decode($decoded, true) : null;
            if (is_array($stored)) {
                $stored = $this->pruneEmpty($stored);
                $data = array_replace_recursive($data, $stored);
            }
        }
        return $data;
    }

    /* =====================================================================
       UNIVERS PAGE — schema + BO form + save
       ===================================================================== */

    private function universScalarKeys()
    {
        return [
            'hero_eyebrow', 'hero_h1', 'hero_p1', 'hero_p2', 'hero_cta1', 'hero_cta2',
            'sig_title', 'sig_sub', 'sig_text',
            'vis_eyebrow', 'vis_h2', 'vis_p', 'vis_quote',
            'exp_eyebrow', 'exp_h2', 'exp_p', 'card_btn', 'card_collection', 'exp_cta_h', 'exp_cta_p', 'cta_market',
            'sel_eyebrow', 'sel_h2', 'sel_p', 'sel_all', 'sel_by', 'sel_cta_h', 'sel_cta_p',
            'rej_eyebrow', 'rej_h1', 'rej_p', 'rej_badge_1', 'rej_badge_2',
            'rej_ban_h1', 'rej_ban_h2', 'rej_ban_script', 'rej_ban_r_h', 'rej_ban_r_p',
        ];
    }

    private function universRepeatables()
    {
        return [
            'stats'   => ['n', 'l'],   // hero key figures (icon fixed per position)
            'vsteps'  => ['t', 'd'],   // 4 vision steps (icon + photo fixed per position)
            'pillars' => ['t', 'd'],   // 5 "rejoignez-nous" pillars (icon fixed per position)
            'trust'   => ['v'],        // 3 trust badges (icon fixed per position)
        ];
    }

    private function universImageMeta()
    {
        return [
            'hero'   => $this->l('Photo — Héro'),
            'rej'    => $this->l('Photo — Rejoignez-nous'),
            'vstep0' => $this->l('Vision — étape 1 (territoire)'),
            'vstep1' => $this->l('Vision — étape 2 (produit)'),
            'vstep2' => $this->l('Vision — étape 3 (artisans)'),
            'vstep3' => $this->l('Vision — étape 4 (univers)'),
        ];
    }

    private function universFormGroups()
    {
        $text = 'text';
        $area = 'textarea';
        return [
            [
                'title' => $this->l('1 · Héro'),
                'scalars' => [
                    ['hero_eyebrow', $this->l('Surtitre'), $text],
                    ['hero_h1', $this->l('Titre principal (balise <em> autorisée)'), $area],
                    ['hero_p1', $this->l('Paragraphe 1 (balise <b> autorisée)'), $area],
                    ['hero_p2', $this->l('Paragraphe 2'), $area],
                    ['hero_cta1', $this->l('Bouton 1'), $text],
                    ['hero_cta2', $this->l('Bouton 2'), $text],
                    ['sig_title', $this->l('Encart signature — titre'), $text],
                    ['sig_sub', $this->l('Encart signature — sous-titre'), $text],
                    ['sig_text', $this->l('Encart signature — texte'), $area],
                ],
                'repeat' => [
                    ['grp' => 'stats', 'label' => $this->l('Chiffres clés (icône fixe selon la position)'), 'cols' => [['n', $this->l('Nombre'), $text], ['l', $this->l('Libellé'), $text]]],
                ],
                'images' => ['hero'],
            ],
            [
                'title' => $this->l('2 · Notre vision'),
                'scalars' => [
                    ['vis_eyebrow', $this->l('Surtitre'), $text],
                    ['vis_h2', $this->l('Titre (balise <em> autorisée)'), $area],
                    ['vis_p', $this->l('Texte (balise <b> autorisée)'), $area],
                    ['vis_quote', $this->l('Citation'), $area],
                ],
                'repeat' => [
                    ['grp' => 'vsteps', 'label' => $this->l('Étapes de la vision (4 — icône + photo fixes selon la position)'), 'cols' => [['t', $this->l('Titre'), $text], ['d', $this->l('Description'), $area]]],
                ],
                'images' => ['vstep0', 'vstep1', 'vstep2', 'vstep3'],
            ],
            [
                'title' => $this->l('3 · Explorer par univers'),
                'scalars' => [
                    ['exp_eyebrow', $this->l('Surtitre'), $text],
                    ['exp_h2', $this->l('Titre (balise <em> autorisée)'), $area],
                    ['exp_p', $this->l('Texte (balise <b> autorisée)'), $area],
                    ['card_btn', $this->l('Libellé bouton des cartes'), $text],
                    ['card_collection', $this->l('Nom de la carte de la collection'), $text],
                    ['exp_cta_h', $this->l('Bandeau — titre'), $text],
                    ['exp_cta_p', $this->l('Bandeau — texte'), $area],
                    ['cta_market', $this->l('Bouton marketplace'), $text],
                ],
                'repeat' => [],
                'images' => [],
                'note' => $this->l('Les cartes « univers » sont générées automatiquement à partir des catégories actives de la marketplace.'),
            ],
            [
                'title' => $this->l('4 · Sélection d\'exception'),
                'scalars' => [
                    ['sel_eyebrow', $this->l('Surtitre'), $text],
                    ['sel_h2', $this->l('Titre (balise <em> autorisée)'), $area],
                    ['sel_p', $this->l('Texte'), $area],
                    ['sel_all', $this->l('Libellé « Voir tout l\'univers »'), $text],
                    ['sel_by', $this->l('Libellé « Par » (marque)'), $text],
                    ['sel_cta_h', $this->l('Bandeau — titre'), $text],
                    ['sel_cta_p', $this->l('Bandeau — texte'), $area],
                ],
                'repeat' => [],
                'images' => [],
                'note' => $this->l('Les produits présentés sont les meilleures ventes de chaque univers (automatique).'),
            ],
            [
                'title' => $this->l('5 · Rejoignez-nous'),
                'scalars' => [
                    ['rej_eyebrow', $this->l('Surtitre'), $text],
                    ['rej_h1', $this->l('Titre (balise <em> autorisée)'), $area],
                    ['rej_p', $this->l('Texte (balise <b> autorisée)'), $area],
                    ['rej_badge_1', $this->l('Cachet — ligne 1'), $text],
                    ['rej_badge_2', $this->l('Cachet — ligne 2'), $text],
                    ['rej_ban_h1', $this->l('Bandeau final — titre 1'), $text],
                    ['rej_ban_h2', $this->l('Bandeau final — titre 2 (orange)'), $text],
                    ['rej_ban_script', $this->l('Bandeau final — note manuscrite'), $text],
                    ['rej_ban_r_h', $this->l('Bandeau final — encart titre'), $text],
                    ['rej_ban_r_p', $this->l('Bandeau final — encart texte'), $text],
                ],
                'repeat' => [
                    ['grp' => 'pillars', 'label' => $this->l('Piliers (5 — icône fixe selon la position)'), 'cols' => [['t', $this->l('Titre'), $text], ['d', $this->l('Description'), $area]]],
                    ['grp' => 'trust', 'label' => $this->l('Réassurance (3 — icône fixe selon la position)'), 'cols' => [['v', $this->l('Libellé'), $text]]],
                ],
                'images' => ['rej'],
            ],
        ];
    }

    private function renderUniversForm()
    {
        $langs = Language::getLanguages(true);
        $perLang = [];
        foreach ($langs as $l) {
            $perLang[(int) $l['id_lang']] = $this->getUniversStored((int) $l['id_lang']);
        }

        $groups = $this->universFormGroups();
        $imgMeta = $this->universImageMeta();
        $imgMap = json_decode(Configuration::get('TWIZA_UNIVERS_IMG'), true) ?: [];

        foreach ($groups as &$g) {
            $imgs = [];
            foreach ($g['images'] as $slot) {
                $imgs[] = $this->boImageField('univers', $slot, isset($imgMeta[$slot]) ? $imgMeta[$slot] : $slot, isset(self::UNIVERS_IMG_SLOTS[$slot]) ? self::UNIVERS_IMG_SLOTS[$slot] : '', $imgMap);
            }
            $g['images'] = $imgs;
        }
        unset($g);

        $this->context->smarty->assign([
            'tw_action' => $this->configureBaseUrl() . '&tw_page=univers',
            'tw_langs' => $langs,
            'tw_ref_lang' => (int) $langs[0]['id_lang'],
            'tw_groups' => $groups,
            'tw_values' => $perLang,
            'tw_page_url' => $this->context->link->getCMSLink($this->mapId('univers')),
            'tw_panel_title' => $this->l('Nos univers'),
            'tw_submit_name' => 'submitTwizaUnivers',
            'tw_terr' => '',
        ]);

        return $this->display(__FILE__, 'views/templates/admin/configure.tpl');
    }

    private function saveUnivers()
    {
        $langs = Language::getLanguages(true);
        $post = Tools::getValue('m');
        if (!is_array($post)) {
            $post = [];
        }
        $scalarKeys = $this->universScalarKeys();
        $repeatables = $this->universRepeatables();

        $values = [];
        foreach ($langs as $l) {
            $id = (int) $l['id_lang'];
            $rec = [];
            foreach ($scalarKeys as $k) {
                $rec[$k] = isset($post[$k][$id]) ? trim($post[$k][$id]) : '';
            }
            foreach ($repeatables as $grp => $cols) {
                $rec[$grp] = [];
                $rows = isset($post[$grp]) && is_array($post[$grp]) ? $post[$grp] : [];
                foreach ($rows as $row) {
                    $r = [];
                    foreach ($cols as $c) {
                        $r[$c] = isset($row[$c][$id]) ? trim($row[$c][$id]) : '';
                    }
                    $rec[$grp][] = $r;
                }
            }
            $values[$id] = base64_encode(json_encode($rec, JSON_UNESCAPED_UNICODE));
        }
        Configuration::updateValue('TWIZA_UNIVERS', $values);

        // images
        $imgMap = json_decode(Configuration::get('TWIZA_UNIVERS_IMG'), true) ?: [];
        $errors = [];
        $imgMap = $this->applyImgUploads('univers', array_keys(self::UNIVERS_IMG_SLOTS), $imgMap, $errors);
        Configuration::updateValue('TWIZA_UNIVERS_IMG', json_encode($imgMap, JSON_UNESCAPED_UNICODE));

        if ($errors) {
            return $this->displayError(implode('<br>', $errors));
        }
        return $this->displayConfirmation($this->l('Contenu de « Nos univers » enregistré.'));
    }

    /* =====================================================================
       « LES CRÉATIONS TWIZA » (CMS 16)

       The page for everything TWIZA sold before it had territorial universes:
       the artisans and cooperatives met along the way, gathered under the
       marketplace category « Univers du Maroc » (map key « creations_cat »).

       Three live feeds, none of them editable:
         - families : the craft families = active children of the « creations_cat » category that
                      own at least one active product. The chip row is built from
                      them, so it grows on its own as products get classified in
                      BO ▸ Catalogue ▸ Catégories and stays EMPTY until then.
         - products : best sellers (fallback newest) of the selected family, or
                      of the whole category when no chip is on. Presented through
                      core's listing presenter so the theme's own product card —
                      heart, real add-to-cart — works unchanged.
         - coops    : CooperativeMaker's records, the eight with the most
                      assigned products.
       ===================================================================== */

    /** Products shown in the créations grid. */
    const CREATIONS_GRID_LIMIT = 8;

    /** Cooperative cards shown in §4. */
    const CREATIONS_COOP_LIMIT = 8;

    /** Editable image slots → default theme filename. */
    const CREATIONS_IMG_SLOTS = [
        'hero'  => 'creations-hero.jpg',
        'final' => 'hero-souk.jpg',
    ];

    /**
     * Live data ⊕ editable copy ⊕ resolved images for CMS 16. The template
     * overlays the whole set over its own $T fallback dictionary.
     */
    public function getCreationsContent($idLang)
    {
        $idLang = (int) $idLang;
        $link = $this->context->link;
        $iso = $this->isoOf($idLang);

        $out = $this->getCreationsStored($idLang);

        // ---- resolved images ----
        $imgMap = json_decode(Configuration::get('TWIZA_CREATIONS_IMG'), true) ?: [];
        $out['hero_img']  = $this->resolveImg('creations', 'hero', self::CREATIONS_IMG_SLOTS['hero'], $imgMap, $iso);
        $out['final_img'] = $this->resolveImg('creations', 'final', self::CREATIONS_IMG_SLOTS['final'], $imgMap, $iso);

        // The map that closes the page is the SAME picture the territoires hub
        // wears in its hero: the photo-composed Morocco uploaded once, under
        // « Territoires (hub) ▸ Héro ». It is read from THAT record instead of
        // getting a slot of its own, so the two pages can never show two
        // different maps and replacing it stays a single upload.
        $terrImg = json_decode(Configuration::get('TWIZA_TERRITOIRES_IMG'), true) ?: [];
        $out['map_img'] = $this->resolveImg('territoires', 'map', self::TERRITOIRES_IMG_SLOTS['map'], $terrImg, $iso);

        // ---- craft families (chip row) ----
        $families = [];
        foreach ($this->creationsFamilies($idLang) as $row) {
            $families[] = [
                'id'   => (int) $row['id_category'],
                'name' => $row['name'],
                'url'  => $link->getCategoryLink((int) $row['id_category'], $row['link_rewrite'], $idLang),
            ];
        }
        $out['families'] = $families;

        // The selected chip. Anything not in the list falls back to « Tous » —
        // a stale ?fam= must not empty the grid.
        $wanted = (int) Tools::getValue('fam');
        $active = 0;
        foreach ($families as $f) {
            if ($f['id'] === $wanted) {
                $active = $wanted;
                break;
            }
        }
        $out['fam_active'] = $active;

        // Chip links are this page + ?fam=. getCMSLink may already carry a query
        // string (friendly URLs off), hence the separator test.
        $self = $link->getCMSLink($this->mapId('creations'), null, null, $idLang);
        $out['page_url'] = $self;
        $out['fam_url'] = $self . (strpos($self, '?') === false ? '?' : '&') . 'fam=';

        // ---- the grid ----
        $out['products'] = $this->presentProductIds(
            $this->creationsBestSellerIds($active ?: $this->mapId('creations_cat'), self::CREATIONS_GRID_LIMIT)
        );

        // « Voir toutes les créations » follows the chip.
        $catCat = new Category($this->mapId('creations_cat'), $idLang);
        $out['all_url'] = $active
            ? $link->getCategoryLink($active, null, $idLang)
            : $link->getCategoryLink($this->mapId('creations_cat'), $catCat->link_rewrite, $idLang);

        // ---- the cooperatives ----
        $out['coops'] = $this->creationsCoops($idLang);
        $out['coops_url'] = $this->cooperativesListUrl();

        // ---- outbound links ----
        $out['model_url'] = $link->getCMSLink($this->mapId('modele'), null, null, $idLang);
        $out['univers_url'] = $link->getCMSLink($this->mapId('univers'), null, null, $idLang);

        return $out;
    }

    /** Internal values (defaults ⊕ stored) for a language — used by front + BO form. */
    private function getCreationsStored($idLang)
    {
        $data = $this->creationsDefaults($this->isoOf($idLang));

        $raw = Configuration::get('TWIZA_CREATIONS', (int) $idLang);
        if ($raw) {
            $decoded = base64_decode($raw, true);
            $stored = $decoded ? json_decode($decoded, true) : null;
            if (is_array($stored)) {
                $data = array_replace_recursive($data, $this->pruneEmpty($stored));
            }
        }

        return $data;
    }

    /**
     * The craft families: active children of the « creations_cat » category holding at least one
     * active product. An empty family is not a chip — it would lead to a listing
     * page with nothing on it.
     */
    private function creationsFamilies($idLang)
    {
        $idShop = (int) $this->context->shop->id;
        $sql = 'SELECT c.id_category, cl.name, cl.link_rewrite
                FROM ' . _DB_PREFIX_ . 'category c
                INNER JOIN ' . _DB_PREFIX_ . 'category_lang cl
                    ON cl.id_category = c.id_category AND cl.id_lang = ' . (int) $idLang . ' AND cl.id_shop = ' . $idShop . '
                INNER JOIN ' . _DB_PREFIX_ . 'category_shop cs
                    ON cs.id_category = c.id_category AND cs.id_shop = ' . $idShop . '
                WHERE c.id_parent = ' . (int) $this->mapId('creations_cat') . '
                    AND c.active = 1
                    AND EXISTS (
                        SELECT 1 FROM ' . _DB_PREFIX_ . 'category_product cp
                        INNER JOIN ' . _DB_PREFIX_ . 'product_shop ps
                            ON ps.id_product = cp.id_product AND ps.id_shop = ' . $idShop . ' AND ps.active = 1
                        WHERE cp.id_category = c.id_category
                    )
                ORDER BY cs.position ASC, c.id_category ASC';
        $rows = Db::getInstance()->executeS($sql);

        return is_array($rows) ? $rows : [];
    }

    /** Best sellers of a category, newest first as the tie-break. Ids only. */
    private function creationsBestSellerIds($idCategory, $limit)
    {
        $idShop = (int) $this->context->shop->id;
        $sql = 'SELECT p.id_product
                FROM ' . _DB_PREFIX_ . 'category_product cp
                INNER JOIN ' . _DB_PREFIX_ . 'product p ON p.id_product = cp.id_product AND p.active = 1
                INNER JOIN ' . _DB_PREFIX_ . 'product_shop ps
                    ON ps.id_product = p.id_product AND ps.id_shop = ' . $idShop . ' AND ps.active = 1
                LEFT JOIN ' . _DB_PREFIX_ . 'product_sale sale ON sale.id_product = p.id_product
                WHERE cp.id_category = ' . (int) $idCategory . '
                ORDER BY COALESCE(sale.sale_nbr, 0) DESC, p.date_add DESC
                LIMIT ' . (int) $limit;
        $rows = Db::getInstance()->executeS($sql);

        return is_array($rows) ? array_map('intval', array_column($rows, 'id_product')) : [];
    }

    /**
     * Product ids → products presented as a listing presents them, so the
     * theme's own card partial (hearts, add-to-cart form, cooperative badge)
     * renders them with no special case. Same construction as the favourites
     * drawer, including its guard: one bad row must not take the page down.
     */
    private function presentProductIds(array $ids)
    {
        if (!$ids) {
            return [];
        }

        $assembler = new ProductAssembler($this->context);
        $factory = new ProductPresenterFactory($this->context);
        $settings = $factory->getPresentationSettings();
        $presenter = new PrestaShop\PrestaShop\Adapter\Presenter\Product\ProductListingPresenter(
            new PrestaShop\PrestaShop\Adapter\Image\ImageRetriever($this->context->link),
            $this->context->link,
            new PrestaShop\PrestaShop\Adapter\Product\PriceFormatter(),
            new PrestaShop\PrestaShop\Adapter\Product\ProductColorsRetriever(),
            $this->context->getTranslator()
        );

        $out = [];
        foreach ($ids as $id) {
            try {
                $presented = $presenter->present(
                    $settings,
                    $assembler->assembleProduct(['id_product' => (int) $id]),
                    $this->context->language
                );
            } catch (Throwable $e) {
                continue;
            }
            if (!empty($presented['name'])) {
                $out[] = $presented;
            }
        }

        return $out;
    }

    /**
     * §4 — the eight cooperatives with the most assigned products. The records
     * belong to CooperativeMaker, so they are read through its own presenter;
     * only the ordering is ours.
     */
    private function creationsCoops($idLang)
    {
        $module = $this->cooperativeMaker();
        if (!$module) {
            return [];
        }
        if (!class_exists('Cooperative')) {
            $file = _PS_MODULE_DIR_ . 'cooperativemaker/classes/Cooperative.php';
            if (file_exists($file)) {
                require_once $file;
            }
        }
        if (!class_exists('Cooperative')) {
            return [];
        }

        $sql = 'SELECT c.id_cooperative, c.id_territoire, c.active,
                       cl.name, cl.description, cl.link_rewrite,
                       COUNT(cp.id_product) AS n
                FROM ' . _DB_PREFIX_ . 'cooperative c
                INNER JOIN ' . _DB_PREFIX_ . 'cooperative_lang cl
                    ON cl.id_cooperative = c.id_cooperative AND cl.id_lang = ' . (int) $idLang . '
                INNER JOIN ' . _DB_PREFIX_ . 'cooperative_product cp
                    ON cp.id_cooperative = c.id_cooperative
                INNER JOIN ' . _DB_PREFIX_ . 'product_shop ps
                    ON ps.id_product = cp.id_product AND ps.id_shop = ' . (int) $this->context->shop->id . ' AND ps.active = 1
                WHERE c.active = 1
                GROUP BY c.id_cooperative
                ORDER BY n DESC, c.position ASC, c.id_cooperative ASC
                LIMIT ' . (int) self::CREATIONS_COOP_LIMIT;
        $rows = Db::getInstance()->executeS($sql);
        if (!is_array($rows) || !$rows) {
            return [];
        }

        $rows = $module->prepareCooperatives($rows);

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'name' => isset($row['name']) ? $row['name'] : '',
                'url'  => isset($row['url']) ? $row['url'] : '',
                'img'  => isset($row['image_url']) ? $row['image_url'] : '',
                // The count shown is the SELLABLE one this query measured, not
                // countProducts(): a cooperative whose products are all disabled
                // would otherwise advertise a catalogue the visitor cannot see.
                'n'    => (int) $row['n'],
            ];
        }

        return $out;
    }

    /* ---------------------------------------------------------------------
       CRÉATIONS — schema + BO form + save
       --------------------------------------------------------------------- */

    private function creationsScalarKeys()
    {
        return [
            'hero_eyebrow',
            'hero_h1a', 'hero_h1b', 'hero_h2', 'hero_p1', 'hero_p2', 'hero_script1', 'hero_script2',
            'hero_cta1', 'hero_cta2',
            'tr_h1', 'tr_h2', 'tr_p1', 'tr_p2', 'tr_p3', 'tr_link',
            'cr_eyebrow', 'cr_h', 'cr_all', 'cr_cta', 'cr_empty',
            'co_eyebrow', 'co_h', 'co_p', 'co_badge', 'co_count', 'co_link', 'co_cta',
            'fu_eyebrow', 'fu_h', 'fu_p', 'fu_strong', 'fu_cta',
        ];
    }

    private function creationsRepeatables()
    {
        return [
            'steps' => ['t'], // 4 transition steps (icon fixed per position)
        ];
    }

    private function creationsImageMeta()
    {
        return [
            'hero'  => $this->l('Photo — Héro (mosaïque des savoir-faire)'),
            'final' => $this->l('Photo — Bandeau « Les futurs univers »'),
        ];
    }

    private function creationsFormGroups()
    {
        $text = 'text';
        $area = 'textarea';

        return [
            [
                'title' => $this->l('1 · Héro'),
                'scalars' => [
                    ['hero_eyebrow', $this->l('Surtitre'), $text],
                    ['hero_h1a', $this->l('Titre — début'), $text],
                    ['hero_h1b', $this->l('Titre — mot souligné (orange)'), $text],
                    ['hero_h2', $this->l('Sous-titre'), $area],
                    ['hero_p1', $this->l('Paragraphe 1 (balise <b> autorisée)'), $area],
                    ['hero_p2', $this->l('Paragraphe 2 (balise <b> autorisée)'), $area],
                    ['hero_cta1', $this->l('Bouton 1 (vers la grille des créations)'), $text],
                    ['hero_cta2', $this->l('Bouton 2 (vers les coopératives)'), $text],
                    ['hero_script1', $this->l('Note manuscrite — ligne 1'), $text],
                    ['hero_script2', $this->l('Note manuscrite — ligne 2 (soulignée)'), $text],
                ],
                'repeat' => [],
                'images' => ['hero'],
            ],
            [
                'title' => $this->l('2 · La transition'),
                'scalars' => [
                    ['tr_h1', $this->l('Titre — ligne 1'), $text],
                    ['tr_h2', $this->l('Titre — ligne 2 (orange)'), $text],
                    ['tr_p1', $this->l('Paragraphe 1'), $area],
                    ['tr_p2', $this->l('Paragraphe 2'), $area],
                    ['tr_p3', $this->l('Paragraphe 3'), $area],
                    ['tr_link', $this->l('Lien « Notre modèle »'), $text],
                ],
                'repeat' => [
                    ['grp' => 'steps', 'label' => $this->l('Étapes de la transition (4 — icône fixe selon la position, balise <b> autorisée)'), 'cols' => [['t', $this->l('Libellé'), $area]]],
                ],
                'images' => [],
            ],
            [
                'title' => $this->l('3 · Découvrez leurs créations'),
                'scalars' => [
                    ['cr_eyebrow', $this->l('Surtitre'), $text],
                    ['cr_h', $this->l('Titre (balise <em> autorisée — souligné)'), $area],
                    ['cr_all', $this->l('Libellé du filtre « Tous »'), $text],
                    ['cr_cta', $this->l('Bouton « Voir toutes les créations »'), $text],
                    ['cr_empty', $this->l('Message quand aucun produit n\'est disponible'), $area],
                ],
                'repeat' => [],
                'images' => [],
                'note' => $this->l('Les filtres sont les sous-catégories actives et non vides de « Univers du Maroc » : classez les produits depuis Catalogue ▸ Catégories et le filtre apparaît tout seul. Les produits affichés sont les meilleures ventes de la famille sélectionnée.'),
            ],
            [
                'title' => $this->l('4 · Découvrez les coopératives'),
                'scalars' => [
                    ['co_eyebrow', $this->l('Surtitre'), $text],
                    ['co_h', $this->l('Titre (balise <em> autorisée — souligné)'), $area],
                    ['co_p', $this->l('Sous-titre'), $area],
                    ['co_badge', $this->l('Ruban des cartes'), $text],
                    ['co_count', $this->l('Libellé du compteur (après le nombre)'), $text],
                    ['co_link', $this->l('Lien des cartes'), $text],
                    ['co_cta', $this->l('Bouton « Voir toutes les coopératives »'), $text],
                ],
                'repeat' => [],
                'images' => [],
                'note' => $this->l('Les coopératives affichées sont celles de CooperativeMaker qui vendent le plus de produits ; elles se gèrent depuis son propre onglet.'),
            ],
            [
                'title' => $this->l('5 · Les futurs univers'),
                'scalars' => [
                    ['fu_eyebrow', $this->l('Surtitre'), $text],
                    ['fu_h', $this->l('Titre (balise <em> autorisée)'), $area],
                    ['fu_p', $this->l('Texte (balises <b> et <em> autorisées)'), $area],
                    ['fu_strong', $this->l('Phrase de clôture'), $text],
                    ['fu_cta', $this->l('Bouton'), $text],
                ],
                'repeat' => [],
                'images' => ['final'],
            ],
        ];
    }

    private function renderCreationsForm()
    {
        $langs = Language::getLanguages(true);
        $perLang = [];
        foreach ($langs as $l) {
            $perLang[(int) $l['id_lang']] = $this->getCreationsStored((int) $l['id_lang']);
        }

        $groups = $this->creationsFormGroups();
        $imgMeta = $this->creationsImageMeta();
        $imgMap = json_decode(Configuration::get('TWIZA_CREATIONS_IMG'), true) ?: [];

        foreach ($groups as &$g) {
            $imgs = [];
            foreach ($g['images'] as $slot) {
                $imgs[] = $this->boImageField('creations', $slot, isset($imgMeta[$slot]) ? $imgMeta[$slot] : $slot, isset(self::CREATIONS_IMG_SLOTS[$slot]) ? self::CREATIONS_IMG_SLOTS[$slot] : '', $imgMap);
            }
            $g['images'] = $imgs;
        }
        unset($g);

        $this->context->smarty->assign([
            'tw_action' => $this->configureBaseUrl() . '&tw_page=creations',
            'tw_langs' => $langs,
            'tw_ref_lang' => (int) $langs[0]['id_lang'],
            'tw_groups' => $groups,
            'tw_values' => $perLang,
            'tw_page_url' => $this->context->link->getCMSLink($this->mapId('creations')),
            'tw_panel_title' => $this->l('Les créations TWIZA'),
            'tw_submit_name' => 'submitTwizaCreations',
            'tw_terr' => '',
        ]);

        return $this->display(__FILE__, 'views/templates/admin/configure.tpl');
    }

    private function saveCreations()
    {
        $langs = Language::getLanguages(true);
        $post = Tools::getValue('m');
        if (!is_array($post)) {
            $post = [];
        }
        $scalarKeys = $this->creationsScalarKeys();
        $repeatables = $this->creationsRepeatables();

        $values = [];
        foreach ($langs as $l) {
            $id = (int) $l['id_lang'];
            $rec = [];
            foreach ($scalarKeys as $k) {
                $rec[$k] = isset($post[$k][$id]) ? trim($post[$k][$id]) : '';
            }
            foreach ($repeatables as $grp => $cols) {
                $rec[$grp] = [];
                $rows = isset($post[$grp]) && is_array($post[$grp]) ? $post[$grp] : [];
                foreach ($rows as $row) {
                    $r = [];
                    foreach ($cols as $c) {
                        $r[$c] = isset($row[$c][$id]) ? trim($row[$c][$id]) : '';
                    }
                    $rec[$grp][] = $r;
                }
            }
            $values[$id] = base64_encode(json_encode($rec, JSON_UNESCAPED_UNICODE));
        }
        Configuration::updateValue('TWIZA_CREATIONS', $values);

        $imgMap = json_decode(Configuration::get('TWIZA_CREATIONS_IMG'), true) ?: [];
        $errors = [];
        $imgMap = $this->applyImgUploads('creations', array_keys(self::CREATIONS_IMG_SLOTS), $imgMap, $errors);
        Configuration::updateValue('TWIZA_CREATIONS_IMG', json_encode($imgMap, JSON_UNESCAPED_UNICODE));

        if ($errors) {
            return $this->displayError(implode('<br>', $errors));
        }

        return $this->displayConfirmation($this->l('Contenu de « Les créations TWIZA » enregistré.'));
    }

    /** The page's copy, FR + AR. Anything the BO leaves blank falls back here. */
    private function creationsDefaults($iso)
    {
        if ($iso === 'ar') {
            return [
                'hero_eyebrow' => 'عالم المغرب',
                'hero_h1a' => 'إبداعات',
                'hero_h1b' => 'تويزا',
                'hero_h2' => 'مهاراتٌ التقيناها على امتداد حكايتنا.',
                'hero_p1' => 'قبل أن تبني «تويزا» عوالمها الترابية، واكبت وعملت مع حرفيين ووحدات إنتاج من مختلف جهات المغرب.',
                'hero_p2' => 'يجمع هذا الفضاء إبداعاتهم ويواصل منحها الظهور الذي تستحقه، في انتظار اندماجها التدريجي في عوالم «تويزا» المقبلة.',
                'hero_script1' => 'نموذجنا الجديد لا يمحو حكايتنا.',
                'hero_script2' => 'بل يُطيلها.',
                'hero_cta1' => 'اكتشف إبداعاتهم',
                'hero_cta2' => 'شاهد الشركاء',
                'tr_h1' => 'كانوا بالفعل جزءًا من تويزا.',
                'tr_h2' => 'ويواصلون المغامرة معنا.',
                'tr_p1' => 'على امتداد برامجنا وأعمالنا في المناطق، التقينا وواكبنا وأدمجنا في «تويزا» وحداتِ إنتاجٍ وحرفيين بمهاراتٍ متعددة.',
                'tr_p2' => 'اليوم، تتطوّر «تويزا» نحو نموذجٍ منظَّمٍ حول المناطق والشُّعب الرمزية والعوالم المهيكلة.',
                'tr_p3' => 'وقد اخترنا الحفاظ على ظهور هؤلاء الشركاء التاريخيين ومواصلة تثمين إبداعاتهم خلال هذه المرحلة الانتقالية.',
                'tr_link' => 'اعرف المزيد عن نموذجنا',
                'steps' => [
                    ['t' => 'حرفيون ووحدات إنتاج تمّت مواكبتهم في كل أنحاء المغرب'],
                    ['t' => 'فضاء <b>إبداعات تويزا</b> من أجل ظهورهم'],
                    ['t' => 'بناءٌ تدريجيٌّ <b>لعوالم جديدة</b>'],
                    ['t' => 'الاندماج في عالَمهم الترابي أو في شُعبتهم'],
                ],
                'cr_eyebrow' => 'الأكثر مبيعًا',
                'cr_h' => 'اكتشف <em>إبداعاتهم</em>',
                'cr_all' => 'الكل',
                'cr_cta' => 'شاهد كل الإبداعات',
                'cr_empty' => 'لا توجد إبداعات متاحة في هذه الفئة حاليًا.',
                'co_eyebrow' => 'شركاؤنا',
                'co_h' => 'اكتشف <em>الشركاء</em>',
                'co_p' => 'خلف كل إبداعٍ نساءٌ ورجالٌ ومهارات.',
                'co_badge' => 'شريك تويزا',
                'co_count' => 'منتجًا متاحًا',
                'co_link' => 'اكتشف الشريك',
                'co_cta' => 'شاهد كل الشركاء',
                'fu_eyebrow' => 'انتقالٌ نحو',
                'fu_h' => 'عوالم <em>تويزا</em> المقبلة',
                'fu_p' => 'مع <b>تفعيل المناطق والشُّعب</b>، سينضمّ هؤلاء الحرفيون ووحدات الإنتاج <b>تدريجيًا</b> إلى العوالم الموافقة لمنطقتهم ومهارتهم.',
                'fu_strong' => 'حكايتهم مستمرّة. معًا.',
                'fu_cta' => 'اكتشف عوالمنا',
            ];
        }

        return [
            'hero_eyebrow' => 'Univers du Maroc',
            'hero_h1a' => 'Les créations',
            'hero_h1b' => 'TWIZA',
            'hero_h2' => 'Des savoir-faire rencontrés au fil de notre histoire.',
            'hero_p1' => "Avant de construire ses univers territoriaux, TWIZA a accompagné et travaillé avec des artisans et unités de production issus de différentes régions du Maroc.",
            'hero_p2' => "Cet espace rassemble leurs créations et continue de leur offrir la visibilité qu'elles méritent, en attendant leur intégration progressive dans les futurs univers TWIZA.",
            'hero_script1' => "Notre nouveau modèle n'efface pas notre histoire.",
            'hero_script2' => 'Il la prolonge.',
            'hero_cta1' => 'Découvrir leurs créations',
            'hero_cta2' => 'Voir les partenaires',
            'tr_h1' => 'Ils faisaient déjà partie de TWIZA.',
            'tr_h2' => "Ils continuent l'aventure avec nous.",
            'tr_p1' => "Au fil de nos programmes et de nos actions sur les territoires, nous avons rencontré, accompagné et intégré à TWIZA des unités de production et artisans aux savoir-faire multiples.",
            'tr_p2' => "Aujourd'hui, TWIZA évolue vers un modèle organisé autour des territoires, des filières emblématiques et d'univers structurés.",
            'tr_p3' => "Nous avons choisi de préserver la visibilité de ces partenaires historiques et de continuer à valoriser leurs créations pendant cette transition.",
            'tr_link' => 'En savoir plus sur notre modèle',
            'steps' => [
                ['t' => 'Artisans et unités de production accompagnés partout au Maroc'],
                ['t' => 'Espace <b>Les créations TWIZA</b> pour leur visibilité'],
                ['t' => 'Construction progressive des <b>nouveaux univers</b>'],
                ['t' => 'Intégration dans leur univers territorial ou filière'],
            ],
            'cr_eyebrow' => 'Meilleures ventes',
            'cr_h' => 'Découvrez <em>leurs créations</em>',
            'cr_all' => 'Tous',
            'cr_cta' => 'Voir toutes les créations',
            'cr_empty' => "Aucune création disponible dans cette famille pour le moment.",
            'co_eyebrow' => 'Nos partenaires',
            'co_h' => 'Découvrez les <em>partenaires</em>',
            'co_p' => 'Derrière chaque création, des femmes, des hommes et des savoir-faire.',
            'co_badge' => 'Partenaire TWIZA',
            'co_count' => 'produits disponibles',
            'co_link' => 'Découvrir le partenaire',
            'co_cta' => 'Voir tous les partenaires',
            'fu_eyebrow' => 'Une transition vers',
            'fu_h' => 'Les futurs <em>univers TWIZA</em>',
            'fu_p' => "Au fur et à mesure de <b>l'activation des territoires et des filières</b>, ces unités de production et artisans <b>rejoindront progressivement</b> les univers correspondant à leur territoire et à leur savoir-faire.",
            'fu_strong' => 'Leur histoire continue. Ensemble.',
            'fu_cta' => 'Découvrir nos univers',
        ];
    }

    /* =====================================================================
       TERRITOIRES HUB (CMS 14)

       The entry point that sits ABOVE the two per-territory experience pages
       (CMS 11/12): what a territory is worth, what TWIZA offers it, how one is
       activated, which ones are already on board and what they sell.

       Three of its sections are LIVE and therefore not editable as content:
         - §4 cards   : one per entry of COOPMAKER_TERRITOIRES, wearing that
                        territory's own hero photograph. Only the tagline and
                        the tag list are editable, paired BY POSITION with the
                        configured territories (same convention as the fixed
                        per-position icons elsewhere in this module).
         - §5 rails   : cooperative → id_territoire → assigned products. A
                        territory with no sellable product is ABSENT, not empty,
                        so the section grows on its own.
         - §6 coops   : CooperativeMaker's own records, which stay its property.

       The four hero figures come from the HOMEPAGE record (n_territoires,
       n_filieres, n_artisans, n_products) so the two pages can never quote
       different numbers; only their labels are edited here.
       ===================================================================== */

    private function territoiresScalarKeys()
    {
        return [
            'hero_eyebrow', 'hero_h1', 'hero_p', 'hero_quote', 'hero_cta1', 'hero_cta2', 'hero_map_alt',
            'off_num', 'off_eyebrow', 'off_h2', 'off_p1', 'off_p2', 'off_p3',
            'off_kick1', 'off_kick2', 'off_cta', 'off_badge',
            'act_num', 'act_eyebrow', 'act_h2', 'act_sub', 'act_note1', 'act_note2', 'imp_title', 'act_quote',
            'tr_num', 'tr_h2', 'tr_p1', 'tr_p2', 'tr_quote', 'tr_card_cta',
            'tr_soon_t', 'tr_soon_d', 'tr_soon_cta', 'tr_cta',
            'mk_num', 'mk_eyebrow', 'mk_h2', 'mk_p', 'mk_all', 'mk_disc', 'mk_see',
            'mk_by', 'mk_rail', 'mk_prev', 'mk_next',
            'co_num', 'co_h2', 'co_p', 'co_cta', 'co_badge', 'co_disc',
            'fin_h2', 'fin_sub', 'fin_p1', 'fin_p2', 'fin_flag',
            'fin_cta1', 'fin_cta2', 'fin_inst_t', 'fin_inst_d',
        ];
    }

    private function territoiresRepeatables()
    {
        return [
            // the figure itself comes from the homepage record — label only here
            'stats'      => ['l'],
            'off_panels' => ['t', 'd'],
            // c1..c3 are the three flow chips; the front resolver folds them
            // back into the `c` list the template walks
            'steps'      => ['t', 'g', 'd', 'c1', 'c2', 'c3'],
            'impacts'    => ['t', 'd'],
            // paired BY POSITION with COOPMAKER_TERRITOIRES; name, link and
            // photograph are live, so they are not repeated here
            'cards'      => ['tags', 'desc'],
            'fin_cards'  => ['t', 'd'],
            'reassure'   => ['t', 'd'],
        ];
    }

    private function territoiresImageMeta()
    {
        return [
            'map'    => $this->l('Héro — carte du Maroc (illustration à fournir)'),
            'final'  => $this->l('Photo — section finale'),
            'offer'  => $this->l('Offre — visuel entier (remplace les 4 panneaux)'),
            'panel0' => $this->l('Offre — panneau 1 (votre territoire)'),
            'panel1' => $this->l('Offre — panneau 2 (vos savoir-faire)'),
            'panel2' => $this->l('Offre — panneau 3 (vos produits)'),
            'panel3' => $this->l('Offre — panneau 4 (vos marchés)'),
            'step0'  => $this->l('Activation — étape 1 (identité)'),
            'step1'  => $this->l('Activation — étape 2 (filières)'),
            'step2'  => $this->l('Activation — étape 3 (labellisation)'),
            'step3'  => $this->l('Activation — étape 4 (digitalisation)'),
            'step4'  => $this->l('Activation — étape 5 (commercialisation)'),
        ];
    }

    private function territoiresFormGroups()
    {
        $text = 'text';
        $area = 'textarea';
        return [
            [
                'title' => $this->l('1 · Héro'),
                'scalars' => [
                    ['hero_eyebrow', $this->l('Surtitre'), $text],
                    ['hero_h1', $this->l('Titre principal (balise <em> autorisée)'), $area],
                    ['hero_p', $this->l('Texte (balise <br> autorisée)'), $area],
                    ['hero_quote', $this->l('Citation'), $area],
                    ['hero_cta1', $this->l('Bouton 1'), $text],
                    ['hero_cta2', $this->l('Bouton 2'), $text],
                    ['hero_map_alt', $this->l('Carte — texte alternatif (accessibilité)'), $area],
                ],
                'repeat' => [
                    ['grp' => 'stats', 'label' => $this->l('Chiffres clés — libellés (4 ; les nombres se règlent dans l\'onglet « Accueil »)'), 'cols' => [['l', $this->l('Libellé'), $text]]],
                ],
                'images' => ['map'],
                'note' => $this->l('La carte du Maroc composée de photos est une illustration à fournir : tant qu\'elle n\'est pas téléversée, le héro affiche une photographie de remplacement.'),
            ],
            [
                'title' => $this->l('2 · Notre offre aux territoires'),
                'scalars' => [
                    ['off_num', $this->l('Numéro de section'), $text],
                    ['off_eyebrow', $this->l('Surtitre'), $text],
                    ['off_h2', $this->l('Titre (balises <em> et <br> autorisées)'), $area],
                    ['off_p1', $this->l('Paragraphe 1'), $area],
                    ['off_p2', $this->l('Paragraphe 2 (balise <b> autorisée)'), $area],
                    ['off_p3', $this->l('Paragraphe 3'), $area],
                    ['off_kick1', $this->l('Accroche — ligne 1'), $text],
                    ['off_kick2', $this->l('Accroche — ligne 2 (orange)'), $text],
                    ['off_cta', $this->l('Bouton'), $text],
                    ['off_badge', $this->l('Médaillon rond (balises <b> et <br> autorisées)'), $area],
                ],
                'repeat' => [
                    ['grp' => 'off_panels', 'label' => $this->l('Panneaux (4 — icône + photo fixes selon la position)'), 'cols' => [['t', $this->l('Titre'), $text], ['d', $this->l('Sous-titre'), $text]]],
                ],
                'images' => ['offer', 'panel0', 'panel1', 'panel2', 'panel3'],
            ],
            [
                'title' => $this->l('3 · Le modèle d\'activation'),
                'scalars' => [
                    ['act_num', $this->l('Numéro de section'), $text],
                    ['act_eyebrow', $this->l('Surtitre'), $text],
                    ['act_h2', $this->l('Titre (balise <em> autorisée)'), $area],
                    ['act_sub', $this->l('Sous-titre'), $area],
                    ['act_note1', $this->l('Encart latéral — texte 1'), $area],
                    ['act_note2', $this->l('Encart latéral — texte 2 (balise <b> autorisée)'), $area],
                    ['imp_title', $this->l('Bandeau impact — titre'), $text],
                    ['act_quote', $this->l('Citation de fin (balise <em> autorisée)'), $area],
                ],
                'repeat' => [
                    ['grp' => 'steps', 'label' => $this->l('Étapes (5 — icône + photo fixes selon la position)'), 'cols' => [['t', $this->l('Titre'), $text], ['g', $this->l('Accroche'), $text], ['d', $this->l('Description'), $area], ['c1', $this->l('Jalon 1'), $text], ['c2', $this->l('Jalon 2'), $text], ['c3', $this->l('Jalon 3'), $text]]],
                    ['grp' => 'impacts', 'label' => $this->l('Impact mesurable (5 — icône fixe selon la position)'), 'cols' => [['t', $this->l('Titre'), $text], ['d', $this->l('Détail'), $text]]],
                ],
                'images' => ['step0', 'step1', 'step2', 'step3', 'step4'],
            ],
            [
                'title' => $this->l('4 · Des territoires qui nous font confiance'),
                'scalars' => [
                    ['tr_num', $this->l('Numéro de section'), $text],
                    ['tr_h2', $this->l('Titre (balise <em> autorisée)'), $area],
                    ['tr_p1', $this->l('Paragraphe 1'), $area],
                    ['tr_p2', $this->l('Paragraphe 2'), $area],
                    ['tr_quote', $this->l('Citation latérale'), $area],
                    ['tr_card_cta', $this->l('Libellé du lien des cartes'), $text],
                    ['tr_soon_t', $this->l('Carte « à venir » — titre'), $text],
                    ['tr_soon_d', $this->l('Carte « à venir » — texte'), $area],
                    ['tr_soon_cta', $this->l('Carte « à venir » — libellé'), $text],
                    ['tr_cta', $this->l('Bouton de fin'), $text],
                ],
                'repeat' => [
                    ['grp' => 'cards', 'label' => $this->l('Cartes territoire — une ligne par territoire, dans l\'ordre de la configuration CooperativeMaker'), 'cols' => [['tags', $this->l('Mots-clés (séparés par ·)'), $text], ['desc', $this->l('Texte'), $area]]],
                ],
                'images' => [],
                'note' => $this->l('Le nom, le lien et la photographie de chaque carte sont repris automatiquement de la page du territoire concerné. Un nouveau territoire apparaît tout seul sur la page ; il faut en revanche ajouter une ligne ici pour lui donner un texte.'),
            ],
            [
                'title' => $this->l('5 · La marketplace des territoires'),
                'scalars' => [
                    ['mk_num', $this->l('Numéro de section'), $text],
                    ['mk_eyebrow', $this->l('Surtitre'), $text],
                    ['mk_h2', $this->l('Titre (balise <em> autorisée)'), $area],
                    ['mk_p', $this->l('Texte'), $area],
                    ['mk_all', $this->l('Puce « tous les territoires »'), $text],
                    ['mk_disc', $this->l('Libellé « Découvrir »'), $text],
                    ['mk_see', $this->l('Libellé « Voir tous les produits de »'), $text],
                    ['mk_by', $this->l('Libellé « Par » (marque)'), $text],
                    ['mk_rail', $this->l('Accessibilité — nom du carrousel'), $text],
                    ['mk_prev', $this->l('Accessibilité — bouton précédent'), $text],
                    ['mk_next', $this->l('Accessibilité — bouton suivant'), $text],
                ],
                'repeat' => [],
                'images' => [],
                'note' => $this->l('Les produits sont repris automatiquement des coopératives rattachées à chaque territoire. Un territoire sans produit vendable n\'apparaît pas.'),
            ],
            [
                'title' => $this->l('6 · Les coopératives'),
                'scalars' => [
                    ['co_num', $this->l('Numéro de section'), $text],
                    ['co_h2', $this->l('Titre (balise <em> autorisée)'), $area],
                    ['co_p', $this->l('Texte'), $area],
                    ['co_badge', $this->l('Pastille des cartes'), $text],
                    ['co_disc', $this->l('Libellé du lien des cartes'), $text],
                    ['co_cta', $this->l('Bouton de fin'), $text],
                ],
                'repeat' => [],
                'images' => [],
                'note' => $this->l('Les coopératives affichées sont celles de CooperativeMaker ; elles se gèrent depuis son propre onglet.'),
            ],
            [
                'title' => $this->l('7 · Et si la prochaine histoire était la vôtre'),
                'scalars' => [
                    ['fin_h2', $this->l('Titre (balise <em> autorisée)'), $area],
                    ['fin_sub', $this->l('Sous-titre'), $area],
                    ['fin_p1', $this->l('Paragraphe 1 (balise <br> autorisée)'), $area],
                    ['fin_p2', $this->l('Paragraphe 2 (balise <b> autorisée)'), $area],
                    ['fin_flag', $this->l('Fanion sur la photo (balise <br> autorisée)'), $area],
                    ['fin_cta1', $this->l('Bouton 1'), $text],
                    ['fin_cta2', $this->l('Bouton 2'), $text],
                    ['fin_inst_t', $this->l('Encart institutions — titre'), $text],
                    ['fin_inst_d', $this->l('Encart institutions — texte (balise <b> autorisée)'), $area],
                ],
                'repeat' => [
                    ['grp' => 'fin_cards', 'label' => $this->l('Bénéfices (3 — icône fixe selon la position)'), 'cols' => [['t', $this->l('Titre'), $text], ['d', $this->l('Description'), $area]]],
                    ['grp' => 'reassure', 'label' => $this->l('Réassurance (5 — icône fixe selon la position)'), 'cols' => [['t', $this->l('Titre'), $text], ['d', $this->l('Détail'), $text]]],
                ],
                'images' => ['final'],
            ],
        ];
    }

    /** Internal object-shaped values (defaults ⊕ stored) for a language — used by front + BO form. */
    private function getTerritoiresStored($idLang)
    {
        $iso = $this->isoOf($idLang);
        $data = $this->territoiresDefaults($iso);

        $raw = Configuration::get('TWIZA_TERRITOIRES', (int) $idLang);
        if ($raw) {
            $decoded = base64_decode($raw, true);
            $stored = $decoded ? json_decode($decoded, true) : null;
            if (is_array($stored)) {
                $stored = $this->pruneEmpty($stored);
                $data = array_replace_recursive($data, $stored);
            }
        }
        return $data;
    }

    /**
     * Build the final content array for the Territoires hub in a given language:
     * editable copy ⊕ resolved images ⊕ the three live sections.
     */
    public function getTerritoiresContent($idLang)
    {
        $idLang = (int) $idLang;
        $link = $this->context->link;

        $data = $this->getTerritoiresStored($idLang);
        $out = $data;

        // steps: the three flat chip columns become the list the template walks
        $out['steps'] = [];
        foreach ((array) $data['steps'] as $step) {
            $chips = [];
            foreach (['c1', 'c2', 'c3'] as $col) {
                if (!empty($step[$col])) {
                    $chips[] = $step[$col];
                }
            }
            $step['c'] = $chips;
            $out['steps'][] = $step;
        }

        // hero figures: numbers from the homepage record, labels from this page
        $numbers = $this->sharedNumbers($idLang);
        $measured = $this->measuredNumbers();
        $order = ['n_territoires', 'n_filieres', 'n_artisans', 'n_products'];
        $iso = $this->isoOf($idLang);
        $stats = [];
        foreach (array_values((array) $data['stats']) as $i => $row) {
            $key = isset($order[$i]) ? $order[$i] : '';

            /* « Artisans & coopératives » SORT du bandeau, il ne se corrige pas :
               rien dans cette base ne compte une personne, donc aucun nombre ne
               peut être juste ici. Son libellé part avec lui — un compteur sans
               nombre est pire qu'un compteur absent. */
            if ($key === 'n_artisans') {
                continue;
            }

            $value = ($key !== '' && isset($numbers[$key])) ? $numbers[$key] : '';

            if ($value === '') {
                continue;
            }

            /* Un chiffre MESURÉ est exact, donc sans « + » : « 8+ territoires »
               quand on en compte huit annonce un neuvième qui n'existe pas. Le
               « + » ne reste que sur une valeur saisie à la main. */
            $stats[] = [
                'n' => isset($measured[$key])
                    ? $value
                    // Arabic reads the sign before the figure
                    : ($iso === 'ar' ? '+' . $value : $value . '+'),
                'l' => isset($row['l']) ? $row['l'] : '',
            ];
        }
        $out['stats'] = $stats;

        // ---- resolved images ----
        $imgMap = json_decode(Configuration::get('TWIZA_TERRITOIRES_IMG'), true) ?: [];
        $out['map_img'] = $this->resolveImg('territoires', 'map', self::TERRITOIRES_IMG_SLOTS['map'], $imgMap, $iso);
        $out['final_img'] = $this->resolveImg('territoires', 'final', self::TERRITOIRES_IMG_SLOTS['final'], $imgMap, $iso);
        $out['offer_img'] = $this->resolveImg('territoires', 'offer', self::TERRITOIRES_IMG_SLOTS['offer'], $imgMap, $iso);
        $out['panel_img'] = [];
        for ($i = 0; $i < 4; $i++) {
            $out['panel_img'][] = $this->resolveImg('territoires', 'panel' . $i, self::TERRITOIRES_IMG_SLOTS['panel' . $i], $imgMap, $iso);
        }
        $out['step_img'] = [];
        for ($i = 0; $i < 5; $i++) {
            $out['step_img'][] = $this->resolveImg('territoires', 'step' . $i, self::TERRITOIRES_IMG_SLOTS['step' . $i], $imgMap, $iso);
        }

        // ---- live sections ----
        $out['terr_cards'] = $this->territoiresCards($idLang, $data);
        $out['terr_rails'] = $this->territoiresRails($idLang, $out['terr_cards']);
        $out['coops'] = $this->territoiresCoops($idLang);
        $out['coops_url'] = $this->cooperativesListUrl();
        $out['marketplace_url'] = $link->getCategoryLink($this->mapId('marketplace'), null, $idLang);
        // « Valoriser mon territoire » and « Activer mon territoire » are a commune
        // or an institution offering to work with TWIZA, which is the partnership
        // form's « Territoire / Institution » profile — not a support question. The
        // brief TWIZA_Formulaire_Devenir_Partenaire_Redirection keeps those off the
        // contact form. « Échanger avec notre équipe », further down that same band,
        // really is support and stays on contact_url.
        $out['partner_url'] = $link->getModuleLink('twizacontent', 'partner', ['profil' => 'territoire'], null, $idLang);
        $out['contact_url'] = $link->getPageLink('contact', true, $idLang);

        return $out;
    }

    /**
     * The four figures the homepage and this page share. Defaults ⊕ stored, read
     * straight from the homepage record so neither page owns a second copy.
     *
     * @return array<string,string>
     */
    /** Le hook FIGURES_HOOK, créé s'il manque : c'est ce module qui pose la question. */
    public function installFiguresHook()
    {
        if ((int) Hook::getIdByName(self::FIGURES_HOOK) > 0) {
            return true;
        }

        $hook = new Hook();
        $hook->name = self::FIGURES_HOOK;
        $hook->title = 'TWIZA Content: public figures';
        $hook->description = 'Return [figure => number] for the figures your module can prove (cooperatives, territories, products, trades, universes).';

        return (bool) $hook->add();
    }

    /**
     * Les chiffres mesurés, demandés une fois par requête aux modules qui les
     * possèdent. Pour chaque chiffre, la première réponse l'emporte. Un module
     * absent, éteint ou qui échoue ne répond rien — et rien n'est affiché à
     * la place d'un chiffre inventé.
     *
     * @return array<string,int>
     */
    private function publicFigures()
    {
        static $figures = null;

        if ($figures !== null) {
            return $figures;
        }

        $figures = [];

        try {
            $answers = Hook::exec(self::FIGURES_HOOK, [], null, true);
        } catch (\Throwable $e) {
            $answers = [];
        }

        foreach (is_array($answers) ? $answers : [] as $answer) {
            foreach (is_array($answer) ? $answer : [] as $key => $value) {
                if (!isset($figures[$key]) && is_numeric($value)) {
                    $figures[(string) $key] = (int) $value;
                }
            }
        }

        return $figures;
    }

    /**
     * Les chiffres que la BOUTIQUE peut prouver, s'ils sont disponibles.
     *
     * Les cinq n_* sont saisis à la main depuis toujours, et ils ont dérivé :
     * « 25+ coopératives » en accueil, « 800+ » sur la page modèle, « 600+
     * artisans » sur trois pages, pendant que la base en comptait dix avec une
     * offre active. Le module twizasolidarity possède les coopératives et les
     * offres, donc il possède la réponse ; ce module la demande (FIGURES_HOOK)
     * et l'affiche.
     *
     * n_artisans ne revient PAS d'ici, et c'est délibéré : rien dans cette base
     * ne compte une personne. La valeur saisie reste ce qu'elle est — un
     * nombre sans source — et c'est au gabarit de ne plus l'afficher.
     *
     * Silencieux si le module est absent ou désactivé : une page d'accueil ne
     * doit pas tomber parce qu'un compteur manque.
     *
     * @return array<string,string>
     */
    private function measuredNumbers()
    {
        $f = $this->publicFigures();

        foreach (['cooperatives', 'territories', 'products', 'trades'] as $key) {
            if (!isset($f[$key])) {
                return [];
            }
        }

        return [
            'n_coops' => (string) $f['cooperatives'],
            'n_territoires' => (string) $f['territories'],
            'n_products' => (string) $f['products'],
            'n_filieres' => (string) $f['trades'],
        ];
    }

    private function sharedNumbers($idLang)
    {
        $keys = ['n_coops', 'n_artisans', 'n_territoires', 'n_products', 'n_filieres'];
        $defaults = $this->homeDefaults($this->isoOf($idLang));

        $out = [];
        foreach ($keys as $key) {
            $out[$key] = isset($defaults[$key]) ? (string) $defaults[$key] : '';
        }

        $raw = Configuration::get('TWIZA_HOME', (int) $idLang);
        if ($raw) {
            $decoded = base64_decode($raw, true);
            $stored = $decoded ? json_decode($decoded, true) : null;
            if (is_array($stored)) {
                foreach ($keys as $key) {
                    if (isset($stored[$key]) && trim((string) $stored[$key]) !== '') {
                        $out[$key] = trim((string) $stored[$key]);
                    }
                }
            }
        }
        /* Le mesuré passe EN DERNIER et gagne : une valeur saisie à la main
           qui contredit la base est une valeur périmée, pas une préférence. */
        foreach ($this->measuredNumbers() as $key => $value) {
            $out[$key] = $value;
        }

        return $out;
    }

    /** The territories CooperativeMaker knows about: [['id' => cms id, 'name' => …], …]. */
    private function configuredTerritoires()
    {
        $rows = json_decode((string) Configuration::get('COOPMAKER_TERRITOIRES'), true);
        if (!is_array($rows)) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            $idCms = isset($row['id']) ? (int) $row['id'] : 0;
            if ($idCms > 0) {
                $out[] = ['id' => $idCms, 'name' => isset($row['name']) ? (string) $row['name'] : ''];
            }
        }
        return $out;
    }

    /**
     * §4 — one card per configured territory. The name comes from the CMS page
     * itself so it is translated, and the photograph is that territory's own
     * hero: the hub never asks for a second upload of a picture the territory
     * page already owns.
     */
    private function territoiresCards($idLang, array $data)
    {
        $iso = $this->isoOf($idLang);
        $link = $this->context->link;
        $copy = isset($data['cards']) && is_array($data['cards']) ? array_values($data['cards']) : [];

        $cards = [];
        foreach ($this->configuredTerritoires() as $i => $territoire) {
            $idCms = (int) $territoire['id'];

            // The CMS title is the page's, not the territory's: in French it
            // carries a subtitle after a dash ("Khémisset — Territoire du tapis
            // Zemmour") that a card heading has no room for. Cut at the first
            // separator and a card reads "Khémisset", the way it is drawn — the
            // Arabic titles are already bare, so they pass through untouched.
            $name = $territoire['name'];
            $cms = new CMS($idCms, (int) $idLang);
            if (Validate::isLoadedObject($cms) && trim((string) $cms->meta_title) !== '') {
                $title = (string) $cms->meta_title;
                $short = preg_split('/\s+[—–\-:·]\s+/u', $title, 2);
                $name = ($short && trim($short[0]) !== '') ? trim($short[0]) : $title;
            }

            $terr = array_search($idCms, $this->terrCms(), true);
            $img = $this->themeImgUrl() . 'zarbia-wall.jpg';
            if ($terr !== false && isset(self::TERR_IMG_SLOTS[$terr]['hero'])) {
                $terrMap = json_decode((string) Configuration::get($this->terrImgKey($terr)), true) ?: [];
                $img = $this->resolveImg($terr, 'hero', self::TERR_IMG_SLOTS[$terr]['hero'], $terrMap, $iso);
            }

            $row = isset($copy[$i]) ? $copy[$i] : [];
            $tags = [];
            if (!empty($row['tags'])) {
                foreach (explode('·', (string) $row['tags']) as $tag) {
                    $tag = trim($tag);
                    if ($tag !== '') {
                        $tags[] = $tag;
                    }
                }
            }

            $cards[] = [
                'id' => $idCms,
                'name' => $name,
                'url' => $link->getCMSLink($idCms, null, null, (int) $idLang),
                'img' => $img,
                'tags' => $tags,
                'desc' => isset($row['desc']) ? (string) $row['desc'] : '',
            ];
        }
        return $cards;
    }

    /**
     * §5 — one product rail per territory that actually has something to sell.
     * Reuses the §4 cards for the name, link and tagline so a territory is
     * described the same way twice on the same page.
     */
    private function territoiresRails($idLang, array $cards)
    {
        $rails = [];
        foreach ($cards as $card) {
            $products = $this->territoireProducts((int) $card['id'], (int) $idLang);
            if (!$products) {
                continue;
            }
            $rails[] = [
                'id' => (int) $card['id'],
                'name' => $card['name'],
                'url' => $card['url'],
                'desc' => $card['desc'],
                'products' => $products,
            ];
        }
        return $rails;
    }

    /**
     * Products of a territory = products assigned to any active cooperative that
     * belongs to it. A product may be made by several cooperatives of the same
     * territory, hence the DISTINCT.
     */
    private function territoireProducts($idTerritoire, $idLang)
    {
        $idShop = (int) $this->context->shop->id;
        $sql = 'SELECT DISTINCT p.id_product, pl.name, pl.link_rewrite, p.id_manufacturer,
                       COALESCE(sale.sale_nbr, 0) AS sold, p.date_add
                FROM ' . _DB_PREFIX_ . 'cooperative c
                INNER JOIN ' . _DB_PREFIX_ . 'cooperative_product cp ON cp.id_cooperative = c.id_cooperative
                INNER JOIN ' . _DB_PREFIX_ . 'product p ON p.id_product = cp.id_product AND p.active = 1
                INNER JOIN ' . _DB_PREFIX_ . 'product_shop ps ON ps.id_product = p.id_product AND ps.id_shop = ' . $idShop . ' AND ps.active = 1
                INNER JOIN ' . _DB_PREFIX_ . 'product_lang pl ON pl.id_product = p.id_product AND pl.id_lang = ' . (int) $idLang . ' AND pl.id_shop = ' . $idShop . '
                LEFT JOIN ' . _DB_PREFIX_ . 'product_sale sale ON sale.id_product = p.id_product
                WHERE c.id_territoire = ' . (int) $idTerritoire . ' AND c.active = 1
                ORDER BY sold DESC, p.date_add DESC
                LIMIT ' . (int) self::TERRITOIRES_RAIL_LIMIT;
        $rows = Db::getInstance()->executeS($sql);
        if (!is_array($rows) || !$rows) {
            return [];
        }

        $link = $this->context->link;
        $locale = $this->context->getCurrentLocale();
        $currencyIso = $this->context->currency->iso_code;

        $out = [];
        foreach ($rows as $row) {
            $idProduct = (int) $row['id_product'];
            $cover = Product::getCover($idProduct);
            $img = (is_array($cover) && !empty($cover['id_image']))
                ? $link->getImageLink($row['link_rewrite'], $idProduct . '-' . (int) $cover['id_image'], 'home_default')
                : $this->themeImgUrl() . 'univers-cuivre.jpg';
            $price = Product::getPriceStatic($idProduct, true);

            $out[] = [
                'id' => $idProduct,
                'name' => $row['name'],
                'url' => $link->getProductLink($idProduct, $row['link_rewrite'], null, null, (int) $idLang),
                'img' => $img,
                'price' => $locale ? $locale->formatPrice($price, $currencyIso) : Tools::displayPrice($price),
                'brand' => ((int) $row['id_manufacturer'] > 0) ? Manufacturer::getNameById((int) $row['id_manufacturer']) : '',
            ];
        }
        return $out;
    }

    /** CooperativeMaker's module instance, or null when it is absent or off. */
    private function cooperativeMaker()
    {
        if (!Module::isInstalled('cooperativemaker') || !Module::isEnabled('cooperativemaker')) {
            return null;
        }
        $module = Module::getInstanceByName('cooperativemaker');

        return ($module && method_exists($module, 'prepareCooperatives')) ? $module : null;
    }

    private function cooperativesListUrl()
    {
        $module = $this->cooperativeMaker();

        return ($module && method_exists($module, 'getListUrl')) ? $module->getListUrl() : '';
    }

    /**
     * §6 — the cooperatives rail. These records belong to CooperativeMaker, so
     * they are read through its own presenter rather than re-queried here.
     */
    private function territoiresCoops($idLang)
    {
        $module = $this->cooperativeMaker();
        if (!$module) {
            return [];
        }
        if (!class_exists('Cooperative')) {
            $file = _PS_MODULE_DIR_ . 'cooperativemaker/classes/Cooperative.php';
            if (file_exists($file)) {
                require_once $file;
            }
        }
        if (!class_exists('Cooperative')) {
            return [];
        }

        $rows = Cooperative::getCooperatives((int) $idLang, true, self::TERRITOIRES_COOP_LIMIT);
        if (!is_array($rows) || !$rows) {
            return [];
        }
        $rows = $module->prepareCooperatives($rows);

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'name' => isset($row['name']) ? $row['name'] : '',
                'url' => isset($row['url']) ? $row['url'] : '',
                'img' => isset($row['image_url']) ? $row['image_url'] : '',
                'territoire' => isset($row['territoire_name']) ? $row['territoire_name'] : '',
                'desc' => $this->plainExcerpt(isset($row['description']) ? $row['description'] : '', 90),
            ];
        }
        return $out;
    }

    private function renderTerritoiresForm()
    {
        $langs = Language::getLanguages(true);
        $perLang = [];
        foreach ($langs as $l) {
            $perLang[(int) $l['id_lang']] = $this->getTerritoiresStored((int) $l['id_lang']);
        }

        $groups = $this->territoiresFormGroups();
        $imgMeta = $this->territoiresImageMeta();
        $imgMap = json_decode(Configuration::get('TWIZA_TERRITOIRES_IMG'), true) ?: [];

        foreach ($groups as &$g) {
            $imgs = [];
            foreach ($g['images'] as $slot) {
                $imgs[] = $this->boImageField('territoires', $slot, isset($imgMeta[$slot]) ? $imgMeta[$slot] : $slot, isset(self::TERRITOIRES_IMG_SLOTS[$slot]) ? self::TERRITOIRES_IMG_SLOTS[$slot] : '', $imgMap);
            }
            $g['images'] = $imgs;
        }
        unset($g);

        $this->context->smarty->assign([
            'tw_action' => $this->configureBaseUrl() . '&tw_page=territoires',
            'tw_langs' => $langs,
            'tw_ref_lang' => (int) $langs[0]['id_lang'],
            'tw_groups' => $groups,
            'tw_values' => $perLang,
            'tw_page_url' => $this->context->link->getCMSLink($this->mapId('territoires')),
            'tw_panel_title' => $this->l('Territoires (hub)'),
            'tw_submit_name' => 'submitTwizaTerritoires',
            'tw_terr' => '',
        ]);

        return $this->display(__FILE__, 'views/templates/admin/configure.tpl');
    }

    private function saveTerritoires()
    {
        $langs = Language::getLanguages(true);
        $post = Tools::getValue('m');
        if (!is_array($post)) {
            $post = [];
        }
        $scalarKeys = $this->territoiresScalarKeys();
        $repeatables = $this->territoiresRepeatables();

        $values = [];
        foreach ($langs as $l) {
            $id = (int) $l['id_lang'];
            $rec = [];
            foreach ($scalarKeys as $k) {
                $rec[$k] = isset($post[$k][$id]) ? trim($post[$k][$id]) : '';
            }
            foreach ($repeatables as $grp => $cols) {
                $rec[$grp] = [];
                $rows = isset($post[$grp]) && is_array($post[$grp]) ? $post[$grp] : [];
                foreach ($rows as $row) {
                    $r = [];
                    foreach ($cols as $c) {
                        $r[$c] = isset($row[$c][$id]) ? trim($row[$c][$id]) : '';
                    }
                    $rec[$grp][] = $r;
                }
            }
            $values[$id] = base64_encode(json_encode($rec, JSON_UNESCAPED_UNICODE));
        }
        Configuration::updateValue('TWIZA_TERRITOIRES', $values);

        // images
        $imgMap = json_decode(Configuration::get('TWIZA_TERRITOIRES_IMG'), true) ?: [];
        $errors = [];
        $imgMap = $this->applyImgUploads('territoires', array_keys(self::TERRITOIRES_IMG_SLOTS), $imgMap, $errors);
        Configuration::updateValue('TWIZA_TERRITOIRES_IMG', json_encode($imgMap, JSON_UNESCAPED_UNICODE));

        if ($errors) {
            return $this->displayError(implode('<br>', $errors));
        }
        return $this->displayConfirmation($this->l('Contenu de « Territoires » enregistré.'));
    }

    /** The theme's original Territoires copy (FR + AR), internal object shape. Ported from cms/_pages/territoires.tpl. */
    public function territoiresDefaults($iso)
    {
        if ($iso === 'ar') {
            return [
                'hero_eyebrow' => 'مناطقنا، ثروتنا',
                'hero_h1' => 'المغربُ كما ترويه <em>مناطقُه.</em>',
                'hero_p' => 'تمتلكُ كلُّ منطقةٍ حكايةً وهويةً ومهاراتٍ فريدة.<br>مع «تويزا»، انطلق في اكتشاف النساء والرجال الذين يمنحون الحياة للمنتجات الرمزية لجهتهم.',
                'hero_quote' => 'قبل أن تكون منتجًا، كلُّ إبداعٍ هو تعبيرٌ عن منطقة.',
                'hero_cta1' => 'استكشف المناطق',
                'hero_cta2' => 'اكتشف الشُّعَب',
                'hero_map_alt' => 'خريطةُ المغرب مؤلَّفةٌ من صورِ مناظرَ ومنتجاتٍ حرفية من كل منطقة.',
                'stats' => [
                    ['l' => 'منطقةً شريكة'],
                    ['l' => 'شُعبةً حِرفية'],
                    ['l' => 'حرفيًّا ووحدة إنتاج'],
                    ['l' => 'منتَجًا مُدرَجًا'],
                ],

                'off_num' => '02',
                'off_eyebrow' => 'عرضُنا للمناطق',
                'off_h2' => 'لمنطقتِك حكاية.<br><em>فلنجعلها تُشِعّ.</em>',
                'off_p1' => 'تمتلكُ كلُّ منطقةٍ منتجاتٍ رمزيةً ومهاراتٍ ونساءً ورجالًا يروون هويتها.',
                'off_p2' => 'تُحوّلُ «تويزا» هذه الثروة إلى رافعةٍ <b>للتسويق الترابي والتثمين الاقتصادي والنفاذ إلى الأسواق</b>.',
                'off_p3' => 'نروي حكاية منطقتِك من خلال منتجاتها، ونُثمّنُ من يصنعونها، ونربطهم بفرصٍ جديدة.',
                'off_kick1' => 'تعهدون إلينا بشُعبةٍ رمزية.',
                'off_kick2' => 'ومعًا، نُحوّلها إلى فرصٍ لمنطقتِكم.',
                'off_cta' => 'ثمِّن منطقتي مع تويزا',
                'off_badge' => 'منطقتُك<br><b>حكايةٌ تستحقُّ أن تُشِعّ.</b>',
                'off_panels' => [
                    ['t' => 'منطقتُكم', 'd' => 'هويةٌ فريدة'],
                    ['t' => 'مهاراتُكم', 'd' => 'إرثٌ حيّ'],
                    ['t' => 'منتجاتُكم', 'd' => 'كنوزٌ تُثمَّن'],
                    ['t' => 'أسواقُكم', 'd' => 'فرصٌ تُغتنم'],
                ],

                'act_num' => '03',
                'act_eyebrow' => 'نموذجُ التفعيل لدى تويزا',
                'act_h2' => 'من الهوية الترابية <em>إلى السوق</em>',
                'act_sub' => 'حلٌّ متكاملٌ لتحويل مهارةٍ محلية إلى فرصٍ اقتصادية.',
                'act_note1' => 'تتدخّلُ «تويزا» على امتداد سلسلة التثمين: من تحديد ثروات المنطقة إلى نفاذها إلى السوق.',
                'act_note2' => 'والهدف: أن تُشِعَّ المنطقة مع خلق <b>قيمةٍ أكبر</b> لمن يُحيون مهاراتها.',
                'steps' => [
                    ['t' => 'الهوية والسرد', 'g' => 'نكشفُ ونروي.', 'd' => 'نُحدّدُ المنتجات والمهارات الرمزية، ونبني الحكاية والهوية والمضامين التي تسمحُ للمنطقة بالتميّز والإشعاع.', 'c1' => 'منطقة', 'c2' => 'حكاية', 'c3' => 'هوية'],
                    ['t' => 'تفعيلُ الشُّعَب', 'g' => 'نُحدّدُ ونجمع.', 'd' => 'نُعبّئُ الحرفيين ووحدات الإنتاج والفاعلين المحليين لبناء منظومةٍ حول شُعبٍ واعدة.', 'c1' => 'شُعبة', 'c2' => 'حرفيون', 'c3' => 'منظومة'],
                    ['t' => 'المواكبة والعلامة', 'g' => 'نُهيكلُ ونُطوّر.', 'd' => 'نواكبُ الحرفيين في تحسين منتجاتهم وتنظيمهم وقدرتهم التجارية، عبر مسارٍ تدريجي لمنح علامة «تويزا».', 'c1' => 'مواكبة', 'c2' => 'تحسين', 'c3' => 'علامة'],
                    ['t' => 'الرقمنة والسوق', 'g' => 'نجعلها مرئيةً ومتاحة.', 'd' => 'نُنتجُ المضامين، ونُرقمنُ الكتالوجات، وندمجُ الحرفيين وحكاياتهم ومنتجاتهم في المنظومة الرقمية لـ«تويزا».', 'c1' => 'مضمون', 'c2' => 'كتالوج', 'c3' => 'سوق'],
                    ['t' => 'التسويق المندمج', 'g' => 'نربطُ بالأسواق.', 'd' => 'سوقٌ إلكترونية وتظاهراتٌ ومعارضُ ونقاطُ بيعٍ قريبة وتوزيعٌ تربطُ منتجات المنطقة بزبناءَ وأسواقٍ جديدة.', 'c1' => 'منتَج', 'c2' => 'سوق', 'c3' => 'فرصة'],
                ],
                'imp_title' => 'أثرٌ ترابيٌّ قابلٌ للقياس',
                'impacts' => [
                    ['t' => 'شُعبٌ مُفعَّلة', 'd' => 'هيكلةُ الإمكانات'],
                    ['t' => 'حرفيون ووحداتُ إنتاجٍ مُواكَبة', 'd' => 'تقويةُ المنظومة'],
                    ['t' => 'منتجاتٌ مُثمَّنة', 'd' => 'إبرازُ المهارة'],
                    ['t' => 'فرصٌ تجاريةٌ مُحدَثة', 'd' => 'خلقُ منافذ'],
                    ['t' => 'رقمُ معاملاتٍ للحرفيين', 'd' => 'خلقُ القيمة محليًّا'],
                ],
                'act_quote' => 'إشعاعُ منطقةٍ يُقاسُ كذلك <em>بالقيمة المُحدَثة</em> لمن يُحيونها.',

                'tr_num' => '04',
                'tr_h2' => 'مناطقُ <em>وثِقت بنا.</em>',
                'tr_p1' => 'معًا، نكشفُ الحكايات ونُثمّنُ المهارات ونخلقُ فرصًا جديدة للحرفيين ووحدات الإنتاج.',
                'tr_p2' => 'اكتشف أولى المناطق التي اختارت «تويزا» لإشعاع هويتها عبر منتجاتها الرمزية.',
                'tr_quote' => 'اختَر منطقةً. واكتشف الحكايات التي تحملُها.',
                'tr_card_cta' => 'اكتشف',
                'tr_soon_t' => 'المنطقةُ القادمة',
                'tr_soon_d' => 'حكايةٌ جديدة تصلُ قريبًا.',
                'tr_soon_cta' => 'قريبًا',
                'tr_cta' => 'شاهد كل المناطق',
                'cards' => [
                    ['tags' => 'زرابي · نسيج · مهارةٌ عريقة', 'desc' => 'مهارةُ زربية «زمّور» كما يرويها من يصونونها.'],
                    ['tags' => 'زرابي · نقوش · إرث', 'desc' => 'نقوشُ «بجعد»، إرثٌ حيٌّ في قلب حكايتنا.'],
                ],

                'mk_num' => '05',
                'mk_eyebrow' => 'سوقُ المناطق',
                'mk_h2' => 'لكلِّ منطقةٍ <em>إبداعاتُها.</em>',
                'mk_p' => 'تمتلكُ كلُّ منطقةٍ إبداعاتٍ رمزيةً تحملُ حكايتها ومهاراتها. اكتشف تشكيلتنا مباشرةً لدى الحرفيين ووحدات الإنتاج التي تُحييها.',
                'mk_all' => 'كل المناطق',
                'mk_disc' => 'اكتشف',
                'mk_see' => 'شاهد كل منتجات',
                'mk_by' => '',
                'mk_rail' => 'قائمة المنتجات، تمريرٌ أفقي',
                'mk_prev' => 'المنتجات السابقة',
                'mk_next' => 'المنتجات التالية',

                'co_num' => '06',
                'co_h2' => 'وراء كلِّ إبداعٍ نساءٌ ورجالٌ <em>شغوفون.</em>',
                'co_p' => 'تعرّف على الشركاء والحرفيين الذين يُحيون مهارات مناطقنا.',
                'co_cta' => 'شاهد كل الشركاء',
                'co_badge' => 'موثَّقٌ من تويزا',
                'co_disc' => 'اكتشف حكايته',

                'fin_h2' => 'وماذا لو كانت الحكايةُ القادمة هي حكايةَ <em>منطقتِكم</em>؟',
                'fin_sub' => 'معًا، لنُحيِ هذه الحكاية ونجعلها تُشِعّ.',
                'fin_p1' => 'حرفيوكم يمتلكون المهارة.<br>منتجاتُكم تحملُ هوية.<br>ومنطقتُكم تمتلكُ حكايةً فريدة.',
                'fin_p2' => 'تُواكبُكم <b>«تويزا»</b> لتحويل هذا التراث إلى حضورٍ وفرصٍ اقتصاديةٍ وأثرٍ مستدامٍ لمنطقتِكم.',
                'fin_flag' => 'تويزا<br>المغرب، حكاياتُنا.',
                'fin_cards' => [
                    ['t' => 'إشعاعٌ ترابي', 'd' => 'تثمينُ هوية منطقتكم ومهاراتها والتعريفُ بها أبعد.'],
                    ['t' => 'فرصٌ اقتصادية', 'd' => 'خلقُ منافذَ جديدة للحرفيين ووحدات الإنتاج وتحفيزُ الاقتصاد المحلي.'],
                    ['t' => 'أثرٌ قابلٌ للقياس', 'd' => 'تتبّعُ القيمة الاقتصادية والاجتماعية المُحدَثة وقياسُ الأثر على منطقتكم.'],
                ],
                'fin_cta1' => 'فعِّل منطقتي مع تويزا',
                'fin_cta2' => 'تحدَّث مع فريقنا',
                'fin_inst_t' => 'هل أنتم مؤسسةٌ أو جماعةٌ ترابية أو وكالةُ تنمية؟',
                'fin_inst_d' => 'تقترحُ «تويزا» <b>شراكاتٍ على المقاس</b> لتثمين مناطقكم وتعبئة المواهب المحلية وخلق أثرٍ مستدام.',
                'reassure' => [
                    ['t' => 'شراءٌ تضامني', 'd' => 'نموذجُنا يُوزّعُ الفرص بإنصافٍ بين الحرفيين.'],
                    ['t' => 'حرفيون بعلامة', 'd' => 'حرفيون ووحداتُ إنتاجٍ مُقيَّمون وفق ثلاثة مستويات للجودة.'],
                    ['t' => 'أداءٌ آمن', 'd' => 'معاملاتُكم مؤمَّنةٌ بنسبة 100%.'],
                    ['t' => 'توصيلٌ بعناية', 'd' => 'في كل المغرب وإلى الخارج.'],
                    ['t' => 'خدمةُ العملاء', 'd' => 'فريقٌ في خدمتكم قبل الشراء وبعده.'],
                ],
            ];
        }

        return [
            'hero_eyebrow' => 'Nos territoires, notre richesse',
            'hero_h1' => 'Le Maroc raconté par <em>ses territoires.</em>',
            'hero_p' => "Chaque territoire possède une histoire, une identité et des savoir-faire uniques.<br>À travers TWIZA, partez à la découverte des femmes et des hommes qui donnent vie aux produits emblématiques de leur région.",
            'hero_quote' => "Avant d'être un produit, chaque création est l'expression d'un territoire.",
            'hero_cta1' => 'Explorer les territoires',
            'hero_cta2' => 'Découvrir les filières',
            'hero_map_alt' => 'Carte du Maroc composée de photographies de paysages et de créations artisanales de chaque territoire.',
            'stats' => [
                ['l' => 'Territoires partenaires'],
                ['l' => 'Filières artisanales'],
                ['l' => 'Artisans & unités de production'],
                ['l' => 'Produits référencés'],
            ],

            'off_num' => '02',
            'off_eyebrow' => 'Notre offre aux territoires',
            'off_h2' => 'Votre territoire a une histoire.<br><em>Faisons-la rayonner.</em>',
            'off_p1' => "Chaque territoire possède des produits emblématiques, des savoir-faire et des femmes et des hommes qui racontent son identité.",
            'off_p2' => "TWIZA transforme cette richesse en un levier de <b>marketing territorial, de valorisation économique et d'accès aux marchés</b>.",
            'off_p3' => "Nous racontons l'histoire de votre territoire à travers ses produits, valorisons celles et ceux qui les créent et les connectons à de nouvelles opportunités.",
            'off_kick1' => 'Vous nous confiez une filière emblématique.',
            'off_kick2' => 'Ensemble, nous la transformons en opportunités pour votre territoire.',
            'off_cta' => 'Valoriser mon territoire avec TWIZA',
            'off_badge' => 'Votre territoire<br><b>Une histoire à faire rayonner.</b>',
            'off_panels' => [
                ['t' => 'Votre territoire', 'd' => 'Une identité unique'],
                ['t' => 'Vos savoir-faire', 'd' => 'Un héritage vivant'],
                ['t' => 'Vos produits', 'd' => 'Des trésors à valoriser'],
                ['t' => 'Vos marchés', 'd' => 'Des opportunités à saisir'],
            ],

            'act_num' => '03',
            'act_eyebrow' => "Le modèle d'activation TWIZA",
            'act_h2' => "De l'identité territoriale <em>au marché</em>",
            'act_sub' => 'Une solution intégrée pour transformer un savoir-faire local en opportunités économiques.',
            'act_note1' => "TWIZA intervient sur toute la chaîne de valorisation : de l'identification des richesses du territoire jusqu'à leur accès au marché.",
            'act_note2' => "L'objectif : faire rayonner le territoire tout en créant <b>davantage de valeur</b> pour celles et ceux qui font vivre ses savoir-faire.",
            'steps' => [
                ['t' => 'Identité & storytelling', 'g' => 'Révéler et raconter.', 'd' => "Nous identifions les produits et savoir-faire emblématiques et construisons l'histoire, l'identité et les contenus qui permettent au territoire de se différencier et de rayonner.", 'c1' => 'Territoire', 'c2' => 'Histoire', 'c3' => 'Identité'],
                ['t' => 'Activation des filières', 'g' => 'Identifier et fédérer.', 'd' => "Nous mobilisons les artisans, unités de production et acteurs locaux afin de structurer un écosystème autour des filières à potentiel.", 'c1' => 'Filière', 'c2' => 'Artisans', 'c3' => 'Écosystème'],
                ['t' => 'Accompagnement & labellisation', 'g' => 'Structurer et faire progresser.', 'd' => "Nous accompagnons les artisans dans l'amélioration de leurs produits, de leur organisation et de leur capacité commerciale, avec un parcours progressif de labellisation TWIZA.", 'c1' => 'Accompagner', 'c2' => 'Améliorer', 'c3' => 'Labelliser'],
                ['t' => 'Digitalisation & marketplace', 'g' => 'Rendre visible et accessible.', 'd' => "Nous créons les contenus, digitalisons les catalogues et intégrons les artisans, leurs histoires et leurs produits dans l'écosystème digital TWIZA.", 'c1' => 'Contenu', 'c2' => 'Catalogue', 'c3' => 'Marketplace'],
                ['t' => 'Commercialisation phygitale', 'g' => 'Connecter aux marchés.', 'd' => "Marketplace, événements, expositions, points de vente de proximité et distribution permettent de connecter les produits du territoire à de nouveaux clients et marchés.", 'c1' => 'Produit', 'c2' => 'Marché', 'c3' => 'Opportunité'],
            ],
            'imp_title' => 'Un impact territorial mesurable',
            'impacts' => [
                ['t' => 'Filières activées', 'd' => 'Structurer le potentiel'],
                ['t' => 'Artisans & unités de production accompagnés', 'd' => "Renforcer l'écosystème"],
                ['t' => 'Produits valorisés', 'd' => 'Révéler les savoir-faire'],
                ['t' => 'Opportunités commerciales générées', 'd' => 'Créer des débouchés'],
                ['t' => 'CA généré pour les artisans', 'd' => 'Créer de la valeur locale'],
            ],
            'act_quote' => "Le rayonnement d'un territoire se mesure aussi à la <em>valeur créée</em> pour celles et ceux qui le font vivre.",

            'tr_num' => '04',
            'tr_h2' => 'Des territoires <em>qui nous font confiance.</em>',
            'tr_p1' => 'Ensemble, nous révélons les histoires, valorisons les savoir-faire et créons de nouvelles opportunités pour les artisans et les unités de production.',
            'tr_p2' => "Découvrez les premiers territoires qui ont choisi TWIZA pour faire rayonner leur identité à travers leurs produits emblématiques.",
            'tr_quote' => "Choisissez un territoire. Découvrez les histoires qu'il porte.",
            'tr_card_cta' => 'Découvrir',
            'tr_soon_t' => 'Prochain territoire',
            'tr_soon_d' => 'Une nouvelle histoire arrive bientôt.',
            'tr_soon_cta' => 'Prochainement',
            'tr_cta' => 'Voir tous les territoires',
            'cards' => [
                ['tags' => 'Tapis · Tissage · Savoir-faire ancestral', 'desc' => 'Le savoir-faire du tapis Zemmour raconté par celles et ceux qui le perpétuent.'],
                ['tags' => 'Tapis · Motifs · Héritage', 'desc' => "Les motifs de Bejaâd, un héritage vivant au cœur de notre histoire."],
            ],

            'mk_num' => '05',
            'mk_eyebrow' => 'La marketplace des territoires',
            'mk_h2' => 'À chaque territoire, <em>ses créations.</em>',
            'mk_p' => "Chaque territoire possède des créations emblématiques façonnées par son histoire et ses savoir-faire. Découvrez notre sélection directement auprès des artisans et unités de production qui les font vivre.",
            'mk_all' => 'Tous les territoires',
            'mk_disc' => 'Découvrir',
            'mk_see' => 'Voir tous les produits de',
            'mk_by' => 'Par',
            'mk_rail' => 'Liste de produits, défilement horizontal',
            'mk_prev' => 'Produits précédents',
            'mk_next' => 'Produits suivants',

            'co_num' => '06',
            'co_h2' => 'Derrière chaque création, des femmes et des hommes <em>passionnés.</em>',
            'co_p' => 'Rencontrez les partenaires et les artisans qui perpétuent les savoir-faire de nos territoires.',
            'co_cta' => 'Voir tous les partenaires',
            'co_badge' => 'TWIZA certifié',
            'co_disc' => 'Découvrir son histoire',

            'fin_h2' => "Et si la prochaine histoire était celle de <em>votre territoire</em> ?",
            'fin_sub' => 'Ensemble, faisons vivre et rayonner cette histoire.',
            'fin_p1' => "Vos artisans ont le savoir-faire.<br>Vos produits portent une identité.<br>Votre territoire possède une histoire unique.",
            'fin_p2' => "<b>TWIZA</b> vous accompagne pour transformer ce patrimoine en visibilité, en opportunités économiques et en impact durable pour votre territoire.",
            'fin_flag' => 'TWIZA<br>Le Maroc, nos histoires.',
            'fin_cards' => [
                ['t' => 'Rayonnement territorial', 'd' => "Valoriser l'identité et les savoir-faire de votre territoire et les faire connaître plus loin."],
                ['t' => 'Opportunités économiques', 'd' => "Créer de nouveaux débouchés pour les artisans et unités de production et stimuler l'économie locale."],
                ['t' => 'Impact mesurable', 'd' => "Suivre la valeur économique et sociale générée et mesurer l'impact sur votre territoire."],
            ],
            'fin_cta1' => 'Activer mon territoire avec TWIZA',
            'fin_cta2' => 'Échanger avec notre équipe',
            'fin_inst_t' => 'Vous êtes une institution, une collectivité ou une agence de développement ?',
            'fin_inst_d' => "TWIZA propose des <b>partenariats sur mesure</b> pour valoriser vos territoires, mobiliser les talents locaux et générer un impact durable.",
            'reassure' => [
                ['t' => 'Achat solidaire', 'd' => 'Notre modèle favorise une répartition équitable des opportunités entre artisans.'],
                ['t' => 'Artisans labellisés', 'd' => 'Des artisans et unités de production évalués selon trois niveaux de qualité.'],
                ['t' => 'Paiement sécurisé', 'd' => 'Vos transactions sont 100% sécurisées.'],
                ['t' => 'Livraison soignée', 'd' => "Partout au Maroc et à l'international."],
                ['t' => 'Service client', 'd' => 'Une équipe à votre écoute avant et après votre achat.'],
            ],
        ];
    }

    /** The theme's original Univers copy (FR + AR), internal object shape. Ported from notre-univers.tpl. */
    public function universDefaults($iso)
    {
        $wrap = function (array $flat) {
            return array_map(function ($v) { return ['v' => $v]; }, $flat);
        };

        if ($iso === 'ar') {
            return [
                'hero_eyebrow' => 'عوالمنا',
                'hero_h1' => 'كلُّ عالَمٍ يولدُ من <em>حكاية</em>، ويحملُ منطقةً.',
                'hero_p1' => 'في «تويزا»، لا يُختزل العالَم في فئةٍ من المنتجات. إنه لقاءٌ بين <b>الحكاية</b> و<b>المنطقة</b> و<b>المهارة</b> و<b>الحرفيين</b> الذين يمنحونه الحياة.',
                'hero_p2' => 'يجمع كلُّ عالَمٍ أبرزَ إبداعات شُعبةٍ حِرفية للحفاظ على هويتها وفتح آفاقٍ اقتصادية جديدة أمامها.',
                'hero_cta1' => 'استكشف العوالم', 'hero_cta2' => 'اكتشف السوق',
                'sig_title' => 'منتَجٌ مميّز.', 'sig_sub' => 'مهارةٌ عريقة. منطقةٌ فخورة.',
                'sig_text' => 'تُبرز «تويزا» كنوز مناطقنا وتدعم من يصنعونها.',
                'stats' => [['n' => '+8', 'l' => 'عوالم'], ['n' => '+600', 'l' => 'حرفي'], ['n' => '+4', 'l' => 'مناطق']],
                'vis_eyebrow' => 'رؤيتنا',
                'vis_h2' => 'حكايةٌ تصبحُ <em>عالَمًا</em>.',
                'vis_p' => 'في «تويزا»، يتجذّر كلُّ عالَمٍ في حكايةٍ حقيقية. يولدُ من <b>منطقةٍ</b> ومن <b>مهارةٍ فريدة</b> ومن <b>نساءٍ ورجالٍ</b> شغوفين. من التقليد إلى الإبداع، نكشفُ ما يصنعُ روحَ المنطقة.',
                'vsteps' => [
                    ['t' => 'منطقة', 'd' => 'مكانٌ وطبيعةٌ وهويةٌ فريدة.'],
                    ['t' => 'منتَجٌ مميّز', 'd' => 'مهارةٌ فريدة تعكسُ روحَ المنطقة.'],
                    ['t' => 'حرفيون', 'd' => 'نساءٌ ورجالٌ يصونون هذه المهارة ويُبدعونها.'],
                    ['t' => 'عالَمُ تويزا', 'd' => 'عالَمٌ حيٌّ يجمعُ ويُثمّنُ ويُشِعُّ بمنظومةٍ كاملة.'],
                ],
                'vis_quote' => 'من ذاكرة المنطقة إلى قوة الجماعة، يخلقُ كلُّ عالَمٍ قيمةً ومعنًى وفُرصًا مستدامة.',
                'exp_eyebrow' => 'استكشف حسب العالَم',
                'exp_h2' => 'اختَر <em>عالَمَك</em>.',
                'exp_p' => 'تصفّح عوالمنا واكتشف إبداعاتٍ فريدة، حاملةً للحكاية <b>والتقليد والمهارة</b>.',
                'card_btn' => 'اكتشف',
                // The collection's card is named as on twiza.ma; the category keeps its own name (owner, 2026-10-14).
                'card_collection' => 'فن الزربية',
                'exp_cta_h' => 'ترغبُ في المزيد؟', 'exp_cta_p' => 'استكشف كلَّ عوالمنا وادعم حرفيي مناطقنا.',
                'cta_market' => 'استكشف السوق كاملًا',
                'sel_eyebrow' => 'تشكيلةٌ استثنائية',
                'sel_h2' => 'المنتجات <em>الأكثر تقديرًا</em>.',
                'sel_p' => 'اكتشف الإبداعات الحرفية المفضّلة لدى مجتمعنا، حسب كل عالَم.',
                'sel_all' => 'شاهد كل العالَم', 'sel_by' => '',
                'sel_cta_h' => 'ترغبُ في استكشاف كل عوالمنا؟', 'sel_cta_p' => 'آلاف الإبداعات الحرفية بانتظارك على «تويزا».',
                'rej_eyebrow' => 'انضمّ إلى مغامرة تويزا',
                'rej_h1' => 'معًا، لنمنحَ الحياةَ <em>للحكايات</em> وللمناطق.',
                'rej_p' => '«تويزا» أكثر بكثير من مجرّد سوق. <b>إنها حركةٌ جماعية</b> تُثمّن حرفيينا وتصون مهاراتنا وتخلق أثرًا إيجابيًا ومستدامًا.',
                'rej_badge_1' => 'استهلاكٌ مختلف', 'rej_badge_2' => 'دعمٌ مستدام',
                'pillars' => [
                    ['t' => 'ادعم الحرفيين', 'd' => 'كلُّ شراءٍ يدعمُ نساءً ورجالًا شغوفين.'],
                    ['t' => 'احفظ التراث', 'd' => 'لنصُن معًا مهاراتنا وتقاليدنا.'],
                    ['t' => 'أثّر إيجابًا', 'd' => 'مشترياتُك تخلقُ قيمةً للمناطق وساكنتها.'],
                    ['t' => 'اشترِ بثقة', 'd' => 'منتجاتٌ أصيلة، منتقاةٌ بعناية.'],
                    ['t' => 'انضمّ إلى المجتمع', 'd' => 'كُن جزءًا من مجتمعٍ ملتزمٍ ومتضامن.'],
                ],
                'rej_ban_h1' => 'لكلِّ شراءٍ معنى.', 'rej_ban_h2' => 'كلُّ خطوةٍ تبني الغد.',
                'rej_ban_script' => 'شكرًا لكونك جزءًا من الحكاية.',
                'rej_ban_r_h' => 'مستعدٌّ لإحداث الفرق؟', 'rej_ban_r_p' => 'استكشف، ادعم، شارك.',
                'trust' => $wrap(['دفعٌ آمن', 'توصيلٌ سريع', 'خدمة عملاء في خدمتك']),
            ];
        }

        // FR (default fallback)
        return [
            'hero_eyebrow' => 'Nos univers',
            'hero_h1' => "Chaque univers naît d'une <em>histoire</em>, porte un territoire.",
            'hero_p1' => "Chez TWIZA, un univers ne se résume pas à une catégorie de produits. C'est la rencontre entre <b>l'histoire</b>, <b>un territoire</b>, <b>un savoir-faire</b> et <b>les artisans</b> qui le font vivre.",
            'hero_p2' => "Chaque univers rassemble les créations phares d'une filière artisanale afin de préserver son identité et de lui ouvrir de nouvelles opportunités économiques.",
            'hero_cta1' => 'Explorer les univers', 'hero_cta2' => 'Découvrir la marketplace',
            'sig_title' => 'Un produit signature.', 'sig_sub' => 'Un savoir-faire ancestral. Un territoire fier.',
            'sig_text' => 'TWIZA met en lumière les trésors de nos régions et soutient ceux qui les créent.',
            'stats' => [['n' => '8+', 'l' => 'Univers'], ['n' => '600+', 'l' => 'Artisans'], ['n' => '4+', 'l' => 'Territoires']],
            'vis_eyebrow' => 'Notre vision',
            'vis_h2' => 'Une <em>histoire</em> devient un <em>univers</em>.',
            'vis_p' => "Chez TWIZA, chaque univers prend racine dans une histoire vraie. Il naît d'un <b>territoire</b>, d'un <b>savoir-faire unique</b> et de <b>femmes et d'hommes</b> passionnés. De la tradition à la création, nous révélons ce qui fait l'âme d'un territoire.",
            'vsteps' => [
                ['t' => 'Un territoire', 'd' => 'Un lieu, une nature, une identité unique.'],
                ['t' => 'Un produit signature', 'd' => "Un savoir-faire unique qui reflète l'âme du territoire."],
                ['t' => 'Des artisans', 'd' => 'Des femmes et des hommes qui perpétuent et subliment ce savoir-faire.'],
                ['t' => 'Un univers TWIZA', 'd' => 'Un univers vivant qui rassemble, valorise et fait rayonner tout un écosystème.'],
            ],
            'vis_quote' => "De la mémoire d'un territoire à la force d'un collectif, chaque univers crée de la valeur, du sens et des opportunités durables.",
            'exp_eyebrow' => 'Explorer par univers',
            'exp_h2' => 'Choisissez <em>votre univers</em>.',
            'exp_p' => "Parcourez nos univers et découvrez des créations uniques, porteuses d'histoire, <b>de tradition et de savoir-faire</b>.",
            'card_btn' => 'Découvrir',
            // As the Arabic card (« فن الزربية »); the category keeps « Tapis » (owner, 2026-10-14).
            'card_collection' => 'Art du Tapis',
            'exp_cta_h' => "Envie d'en voir plus ?", 'exp_cta_p' => 'Explorez tous nos univers et soutenez les artisans de nos régions.',
            'cta_market' => 'Explorer toute la marketplace',
            'sel_eyebrow' => "Sélection d'exception",
            'sel_h2' => 'Les produits <em>les plus appréciés</em>.',
            'sel_p' => 'Découvrez les créations artisanales préférées de notre communauté, par univers.',
            'sel_all' => "Voir tout l'univers", 'sel_by' => 'Par',
            'sel_cta_h' => "Envie d'explorer tous nos univers ?", 'sel_cta_p' => 'Des milliers de créations artisanales vous attendent sur TWIZA.',
            'rej_eyebrow' => "Rejoignez l'aventure TWIZA",
            'rej_h1' => 'Ensemble, donnons vie aux <em>histoires</em> et aux territoires.',
            'rej_p' => "TWIZA, c'est bien plus qu'une marketplace. <b>C'est un mouvement collectif</b> qui valorise nos artisans, préserve nos savoir-faire et crée un impact positif et durable.",
            'rej_badge_1' => 'Consommer autrement', 'rej_badge_2' => 'Soutenir durablement',
            'pillars' => [
                ['t' => 'Soutenez les artisans', 'd' => 'Chaque achat soutient des femmes et des hommes passionnés.'],
                ['t' => 'Préservez le patrimoine', 'd' => 'Préservons ensemble nos savoir-faire et nos traditions.'],
                ['t' => 'Impactez positivement', 'd' => 'Vos achats créent de la valeur pour les territoires et leurs habitants.'],
                ['t' => 'Achetez en confiance', 'd' => 'Des produits authentiques, sélectionnés avec exigence.'],
                ['t' => 'Rejoignez la communauté', 'd' => "Faites partie d'une communauté engagée et solidaire."],
            ],
            'rej_ban_h1' => 'Chaque achat a du sens.', 'rej_ban_h2' => "Chaque geste construit l'avenir.",
            'rej_ban_script' => "Merci de faire partie de l'histoire.",
            'rej_ban_r_h' => 'Prêt à faire la différence ?', 'rej_ban_r_p' => 'Explorez, soutenez, partagez.',
            'trust' => $wrap(['Paiement sécurisé', 'Livraison rapide', 'Service client à votre écoute']),
        ];
    }

    /**
     * ONE row: the marketplace root itself, holding ≥1 active product in its
     * tree (owner, 2026-10-06). It used to be the root's direct children — one
     * child, « Art du Maroc », until the trades under it were made top
     * categories and it was switched off; that would have turned « Sélection
     * TWIZA » and « Acheter par univers » into twelve rows. The owner chose one
     * row that opens the Marketplace, with the Marketplace's best sellers.
     */
    private function universCategories($idLang)
    {
        $idShop = (int) $this->context->shop->id;
        $sql = 'SELECT c.id_category, cl.name, cl.link_rewrite, cl.description,
                    (SELECT COUNT(DISTINCT cp2.id_product)
                     FROM ' . _DB_PREFIX_ . 'category_product cp2
                     INNER JOIN ' . _DB_PREFIX_ . 'category c2
                        ON c2.id_category = cp2.id_category AND c2.active = 1
                       AND c2.nleft >= c.nleft AND c2.nright <= c.nright
                     INNER JOIN ' . _DB_PREFIX_ . 'product_shop ps2
                        ON ps2.id_product = cp2.id_product AND ps2.id_shop = ' . $idShop . ' AND ps2.active = 1) AS nb_products
                FROM ' . _DB_PREFIX_ . 'category c
                INNER JOIN ' . _DB_PREFIX_ . 'category_lang cl
                    ON cl.id_category = c.id_category AND cl.id_lang = ' . (int) $idLang . ' AND cl.id_shop = ' . $idShop . '
                INNER JOIN ' . _DB_PREFIX_ . 'category_shop cs
                    ON cs.id_category = c.id_category AND cs.id_shop = ' . $idShop . '
                WHERE c.id_category = ' . (int) $this->mapId('marketplace') . '
                    AND c.active = 1
                    AND EXISTS (
                        SELECT 1 FROM ' . _DB_PREFIX_ . 'category_product cp
                        INNER JOIN ' . _DB_PREFIX_ . 'category c3
                            ON c3.id_category = cp.id_category AND c3.active = 1
                           AND c3.nleft >= c.nleft AND c3.nright <= c.nright
                        INNER JOIN ' . _DB_PREFIX_ . 'product p ON p.id_product = cp.id_product AND p.active = 1
                        INNER JOIN ' . _DB_PREFIX_ . 'product_shop ps ON ps.id_product = p.id_product AND ps.id_shop = ' . $idShop . ' AND ps.active = 1
                    )
                ORDER BY cs.position ASC, c.id_category ASC';
        $rows = Db::getInstance()->executeS($sql);

        return is_array($rows) ? $rows : [];
    }

    /**
     * The cards of « Choisissez votre univers » (Univers page, #explorer), as
     * on twiza.ma (owner, 2026-10-14): métal, the collection, the créations
     * TWIZA — in that order, all three from the id map. A category card shows
     * only while its category is on and holds an active product in its tree.
     * The créations card shows while its CMS page is on, even with its
     * category switched off: it opens the page, not the category.
     * The « Sélection » rows below keep the one Marketplace row (2026-10-06).
     */
    private function explorerCategories($idLang)
    {
        $idShop = (int) $this->context->shop->id;
        $creations = $this->mapId('creations_cat');
        $ids = array_values(array_unique(array_filter([
            $this->mapId('metal_cat'), $this->mapId('collection'), $creations,
        ])));
        $rows = Db::getInstance()->executeS('SELECT c.id_category, c.active, c.nleft, c.nright, cl.name, cl.link_rewrite, cl.description
            FROM ' . _DB_PREFIX_ . 'category c
            INNER JOIN ' . _DB_PREFIX_ . 'category_lang cl
                ON cl.id_category = c.id_category AND cl.id_lang = ' . (int) $idLang . ' AND cl.id_shop = ' . $idShop . '
            WHERE c.id_category IN (' . implode(',', array_map('intval', $ids)) . ')');
        $by = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $by[(int) $row['id_category']] = $row;
        }

        $out = [];
        foreach ($ids as $id) {
            if (!isset($by[$id])) {
                continue;
            }
            $row = $by[$id];
            if ($id === $creations) {
                $cms = new CMS($this->mapId('creations'));
                if (!Validate::isLoadedObject($cms) || !$cms->active) {
                    continue;
                }
            } elseif (!(int) $row['active'] || !Db::getInstance()->getValue('SELECT 1
                    FROM ' . _DB_PREFIX_ . 'category_product cp
                    INNER JOIN ' . _DB_PREFIX_ . 'category c3
                        ON c3.id_category = cp.id_category AND c3.active = 1
                       AND c3.nleft >= ' . (int) $row['nleft'] . ' AND c3.nright <= ' . (int) $row['nright'] . '
                    INNER JOIN ' . _DB_PREFIX_ . 'product_shop ps
                        ON ps.id_product = cp.id_product AND ps.id_shop = ' . $idShop . ' AND ps.active = 1')) {
                continue;
            }
            $out[] = $row;
        }

        return $out;
    }

    /** Widest edge of the generated cover, in px. 16:9, ~1.5× the widest card. */
    const COVER_W = 900;
    const COVER_H = 506;

    /** The listing sub-category rows: a small 6:5 crop for a ~130px-wide media strip. */
    const ROW_W = 360;
    const ROW_H = 300;

    /** Category image URL if a real image exists, else a themed fallback. */
    private function universCatImage($idCategory, $linkRewrite)
    {
        $file = _PS_CAT_IMG_DIR_ . (int) $idCategory . '.jpg';
        if (!file_exists($file)) {
            return $this->themeImgUrl() . 'univers-cuivre.jpg';
        }

        $wide = $this->coverCrop((int) $idCategory, $file);
        if ($wide) {
            return $wide;
        }

        return $this->context->link->getCatImageLink($linkRewrite, (int) $idCategory, 'category_default');
    }

    /**
     * A cover-cropped category image, generated once and cached beside the
     * original. PrestaShop's own category formats cannot be used here: the
     * largest is `category_default` at 141×180, and with the default
     * PS_IMAGE_GENERATION_METHOD every format is *fitted* into its box and
     * padded with white — so a landscape category photo comes back as a small
     * portrait thumbnail with white bands baked in. Fine behind a round tile that
     * crops them away, wrong under `object-fit:cover` on a 600px-wide card,
     * where the bands show and the photo is upscaled four times over.
     *
     * The suffix is ours, not a registered image type, so BO » regenerate
     * thumbnails neither maintains nor destroys it; the mtime check below
     * re-cuts the file whenever the merchant uploads a new category image.
     *
     * @return string|false URL, or false to fall back to the core format
     */
    private function coverCrop($idCategory, $sourceFile, $coverW = self::COVER_W, $coverH = self::COVER_H, $suffix = 'twizacover', $quality = 90)
    {
        $name = $idCategory . '-' . $suffix . '.jpg';
        $dest = _PS_CAT_IMG_DIR_ . $name;
        // getBaseURL(true), not _PS_BASE_URL_: the constant is the shop's
        // *non-SSL* base, so on an https page every cover came back as
        // http://… — mixed content the browser has to auto-upgrade, and a
        // broken image on any client that doesn't. It already carries the base
        // URI, so __PS_BASE_URI__ goes with it. Same helper as
        // moduleUploadsUrl()/themeImgUrl() below.
        $url = $this->context->shop->getBaseURL(true) . 'img/c/' . $name;

        if (file_exists($dest) && filemtime($dest) >= filemtime($sourceFile)) {
            return $url;
        }
        if (!function_exists('imagecreatetruecolor') || !is_writable(_PS_CAT_IMG_DIR_)) {
            return false;
        }
        // A 6000px original would blow the memory limit before we ever resized it.
        if (!ImageManager::checkImageMemoryLimit($sourceFile)) {
            return false;
        }

        $info = @getimagesize($sourceFile);
        if (!$info || $info[0] < 1 || $info[1] < 1) {
            return false;
        }
        $src = @imagecreatefromjpeg($sourceFile);
        if (!$src) {
            return false;
        }

        // Centre-crop the source to 16:9, then scale that crop to COVER_W/H —
        // the same geometry `object-fit:cover` would apply, done once at full
        // resolution instead of on an already-shrunken thumbnail.
        list($sw, $sh) = [$info[0], $info[1]];
        $target = $coverW / $coverH;
        if ($sw / $sh > $target) {
            $cw = (int) round($sh * $target);
            $ch = $sh;
        } else {
            $cw = $sw;
            $ch = (int) round($sw / $target);
        }
        $cx = (int) round(($sw - $cw) / 2);
        $cy = (int) round(($sh - $ch) / 2);

        // Never upscale past the source: a small original stays small and sharp
        // rather than being blown up to 900px of mush.
        $dw = min($coverW, $cw);
        $dh = (int) round($dw / $target);

        $dst = imagecreatetruecolor($dw, $dh);
        imagecopyresampled($dst, $src, 0, 0, $cx, $cy, $dw, $dh, $cw, $ch);
        $ok = imagejpeg($dst, $dest, (int) $quality);
        imagedestroy($src);
        imagedestroy($dst);

        return $ok ? $url : false;
    }

    /**
     * Cover-cropped thumbnails for the sub-category rows of a listing page.
     *
     * The core `category_default` format cannot be used there. With the shop's
     * PS_IMAGE_GENERATION_METHOD (« automatic / longest side ») every format is
     * FITTED into its 141×180 box and the remainder is painted white — so how
     * much of the tile is photograph depends on the aspect ratio of whatever was
     * uploaded. Measured on the three Marketplace children: Art du Cuivre kept
     * 109 of its 141px (17px of white on the left, 15 on the right), Art du
     * Maroc 123, Art du Tapis 138. Under `object-fit:cover` those white bands
     * are part of the picture, which is exactly why one card reads bigger than
     * its neighbours when every box measures identical.
     *
     * Same generator as the univers tiles, just a smaller 6:5 cut — see
     * coverCrop() for why the suffix is ours and how it re-cuts itself when the
     * merchant uploads a new category image.
     *
     * @return array id_category => URL (only for children that have an image)
     */
    private function subcatCovers($idCategory, $idLang)
    {
        $children = Category::getChildren((int) $idCategory, (int) $idLang, true, (int) $this->context->shop->id);
        if (!is_array($children) || !$children) {
            return [];
        }

        $out = [];
        foreach ($children as $child) {
            $id = (int) $child['id_category'];
            $file = _PS_CAT_IMG_DIR_ . $id . '.jpg';
            if (!file_exists($file)) {
                continue;
            }
            // 80, not the univers 90: this one is painted into a ~130px strip.
            $url = $this->coverCrop($id, $file, self::ROW_W, self::ROW_H, 'twizarow', 80);
            if ($url) {
                $out[$id] = $url;
            }
        }

        return $out;
    }

    /**
     * Sellable product count per direct child of a category.
     *
     * The subcategories block hides a child that has none: a row that leads to
     * an empty listing is a dead end, and the craft families of « Univers du
     * Maroc » are created before they are filled — the whole point being that
     * they appear, here and in the créations chip row, the day a product is
     * classified into them and not before.
     */
    private function subcatCounts($idCategory)
    {
        $idShop = (int) $this->context->shop->id;
        $sql = 'SELECT c.id_category, COUNT(DISTINCT cp.id_product) AS n
                FROM ' . _DB_PREFIX_ . 'category c
                LEFT JOIN ' . _DB_PREFIX_ . 'category_product cp ON cp.id_category = c.id_category
                LEFT JOIN ' . _DB_PREFIX_ . 'product_shop ps
                    ON ps.id_product = cp.id_product AND ps.id_shop = ' . $idShop . ' AND ps.active = 1
                WHERE c.id_parent = ' . (int) $idCategory . '
                    AND ps.id_product IS NOT NULL
                GROUP BY c.id_category';
        $rows = Db::getInstance()->executeS($sql);
        if (!is_array($rows)) {
            return [];
        }

        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['id_category']] = (int) $r['n'];
        }

        return $out;
    }

    /**
     * Top best-seller products in a category AND the active categories under
     * it (fallback: newest) — the Marketplace's own products are spread over
     * its tree, only a handful sit on it directly.
     */
    private function universBestSellers($idCategory, $idLang)
    {
        $idShop = (int) $this->context->shop->id;
        $root = Db::getInstance()->getRow('SELECT nleft, nright FROM ' . _DB_PREFIX_ . 'category WHERE id_category = ' . (int) $idCategory);
        if (!$root) {
            return [];
        }
        $sql = 'SELECT p.id_product, pl.name, pl.link_rewrite, p.id_manufacturer
                FROM ' . _DB_PREFIX_ . 'product p
                INNER JOIN (SELECT DISTINCT cp.id_product
                            FROM ' . _DB_PREFIX_ . 'category_product cp
                            INNER JOIN ' . _DB_PREFIX_ . 'category c
                                ON c.id_category = cp.id_category AND c.active = 1
                               AND c.nleft >= ' . (int) $root['nleft'] . ' AND c.nright <= ' . (int) $root['nright'] . ') tree
                    ON tree.id_product = p.id_product
                INNER JOIN ' . _DB_PREFIX_ . 'product_shop ps ON ps.id_product = p.id_product AND ps.id_shop = ' . $idShop . ' AND ps.active = 1
                INNER JOIN ' . _DB_PREFIX_ . 'product_lang pl ON pl.id_product = p.id_product AND pl.id_lang = ' . (int) $idLang . ' AND pl.id_shop = ' . $idShop . '
                LEFT JOIN ' . _DB_PREFIX_ . 'product_sale sale ON sale.id_product = p.id_product
                WHERE p.active = 1
                ORDER BY COALESCE(sale.sale_nbr, 0) DESC, p.date_add DESC
                LIMIT ' . (int) self::UNIVERS_SEL_LIMIT;
        $rows = Db::getInstance()->executeS($sql);
        if (!is_array($rows) || !$rows) {
            return [];
        }

        $link = $this->context->link;
        $locale = $this->context->getCurrentLocale();
        $currencyIso = $this->context->currency->iso_code;
        $out = [];
        foreach ($rows as $r) {
            $idProduct = (int) $r['id_product'];
            $cover = Product::getCover($idProduct);
            $imgUrl = (is_array($cover) && !empty($cover['id_image']))
                ? $link->getImageLink($r['link_rewrite'], $idProduct . '-' . (int) $cover['id_image'], 'home_default')
                : $this->themeImgUrl() . 'univers-cuivre.jpg';
            $price = Product::getPriceStatic($idProduct, true);
            $brand = ((int) $r['id_manufacturer'] > 0) ? Manufacturer::getNameById((int) $r['id_manufacturer']) : '';

            $out[] = [
                'id'    => $idProduct,
                'name'  => $r['name'],
                'url'   => $link->getProductLink($idProduct, $r['link_rewrite'], null, null, $idLang),
                'img'   => $imgUrl,
                'price' => $locale ? $locale->formatPrice($price, $currencyIso) : Tools::displayPrice($price),
                'brand' => $brand,
            ];
        }

        return $out;
    }

    /** Strip HTML/whitespace from a category description → short tagline. */
    private function plainExcerpt($html, $maxChars)
    {
        $text = trim(preg_replace('/\s+/', ' ', strip_tags((string) $html)));
        if ($text === '') {
            return '';
        }
        if (function_exists('mb_strlen') && mb_strlen($text) > $maxChars) {
            return rtrim(mb_substr($text, 0, $maxChars), " ,.;:") . '…';
        }
        if (strlen($text) > $maxChars) {
            return rtrim(substr($text, 0, $maxChars), " ,.;:") . '…';
        }
        return $text;
    }

    /** Build the final content array for the model page in a given language. */
    public function getModelContent($idLang)
    {
        $iso = $this->isoOf($idLang);
        $data = $this->modelDefaults($iso);

        $stored = $this->modelStored($idLang);
        if ($stored !== null) {
            // drop empty strings so blank fields fall back to the default copy
            $stored = $this->pruneEmpty($stored);
            // and drop anything the current schema does not declare, so a key
            // left over from an older editor can never reach the page
            $stored = $this->filterModelSchema($stored);
            $data = array_replace_recursive($data, $stored);
        }

        // images
        $imgMap = $this->modelImgMap();
        $dir = _PS_MODULE_DIR_ . $this->name . '/uploads/model/';
        $uplUrl = $this->moduleUploadsUrl();
        $themeImg = $this->themeImgUrl();

        // Same order as resolveImg(): the variant drawn for this page's language,
        // then the shared upload, then the theme file (twinned when a twin exists).
        $resolve = function ($slot, $default) use ($imgMap, $dir, $uplUrl, $themeImg, $iso) {
            foreach ([$this->imgVariantKey($slot, $iso), $slot] as $key) {
                if (!empty($imgMap[$key]) && file_exists($dir . $imgMap[$key])) {
                    return $uplUrl . $imgMap[$key];
                }
            }
            if ($default === '') {
                return '';
            }

            return $themeImg . $this->themeImgTwin($default, $iso);
        };

        // One photograph per illustrated band.
        foreach (['soul', 'terr', 'part', 'imp', 'tog'] as $slot) {
            $data[$slot . '_img'] = $resolve($slot, self::MODEL_IMG_SLOTS[$slot]);
        }

        // §1 hero medallions: an image per stats row.
        if (!empty($data['stats']) && is_array($data['stats'])) {
            foreach (array_keys($data['stats']) as $i) {
                $slot = 'stat' . $i;
                $default = isset(self::MODEL_IMG_SLOTS[$slot]) ? self::MODEL_IMG_SLOTS[$slot] : '';
                $data['stats'][$i]['img'] = $resolve($slot, $default);
                // helper key for BO preview lookup
                $data['statimg' . $i] = $data['stats'][$i]['img'];
            }
        }

        // Partner logos have no theme default: resolve to the uploaded file or '' (card falls back to text).
        if (!empty($data['partners']) && is_array($data['partners'])) {
            foreach (array_keys($data['partners']) as $i) {
                $slot = 'partner' . $i;
                $url = (!empty($imgMap[$slot]) && file_exists($dir . $imgMap[$slot])) ? $uplUrl . $imgMap[$slot] : '';
                $data['partners'][$i]['img'] = $url;
                // helper key for BO preview lookup
                $data['partimg' . $i] = $url;
            }
        }

        // §9's destinations. The template can build these from Smarty, the module
        // cannot — so the stored row carries a token and we turn it into a URL
        // here. Resolving it late also means a merchant renaming a card can never
        // break where it points.
        if (!empty($data['tog_paths']) && is_array($data['tog_paths'])) {
            $link = $this->context->link;
            $urls = [
                'shop' => $link->getCategoryLink($this->mapId('marketplace'), null, (int) $idLang),
                'univers' => $link->getCMSLink($this->mapId('univers'), null, null, (int) $idLang),
                'contact' => $link->getPageLink('contact', true, (int) $idLang),
                'terr' => $link->getPageLink('index', true, (int) $idLang) . '#territoires',
                // « Devenir partenaire » has its own page and its own form. The
                // brief TWIZA_Formulaire_Devenir_Partenaire_Redirection forbids
                // pointing that card at the customer-support contact form.
                'partner' => $link->getModuleLink('twizacontent', 'partner', [], null, (int) $idLang),
            ];
            foreach ($data['tog_paths'] as $i => $row) {
                $dest = isset($row['dest']) ? $row['dest'] : 'contact';
                $data['tog_paths'][$i]['u'] = isset($urls[$dest]) ? $urls[$dest] : $urls['contact'];
            }
        }

        return $data;
    }

    /**
     * The saved record for one language, or null when there is none to trust.
     *
     * Returns null both when nothing is saved and when what is saved was written
     * by an older schema generation (see MODEL_SCHEMA_V) — the caller then serves
     * modelDefaults() untouched.
     */
    private function modelStored($idLang)
    {
        $raw = Configuration::get('TWIZA_MODEL', (int) $idLang);
        if (!$raw) {
            return null;
        }
        $decoded = base64_decode($raw, true);
        $stored = $decoded ? json_decode($decoded, true) : null;
        if (!is_array($stored)) {
            return null;
        }
        $v = isset($stored['_v']) ? (int) $stored['_v'] : 1;
        unset($stored['_v']);

        return $v === self::MODEL_SCHEMA_V ? $stored : null;
    }

    /**
     * The uploaded-image map, or [] when it belongs to a previous schema.
     *
     * Uploads are bound to their slot by POSITION — `partner3` is whatever the
     * fourth partner row happens to be. When the section list is re-cut, those
     * positions stop meaning what they meant, and the page then shows one
     * organisation's logo under another's name, with the wrong name in its `alt`.
     * That is worse than showing no logo, so an unstamped map is not read. The
     * files are left on disk and the slots simply wait to be re-uploaded.
     */
    private function modelImgMap()
    {
        $map = json_decode(Configuration::get('TWIZA_MODEL_IMG'), true) ?: [];
        $v = isset($map['_v']) ? (int) $map['_v'] : 1;
        unset($map['_v']);

        return $v === self::MODEL_SCHEMA_V ? $map : [];
    }

    /** True when a text record exists but belongs to a previous schema generation. */
    private function modelStoredIsLegacy($idLang)
    {
        $raw = Configuration::get('TWIZA_MODEL', (int) $idLang);
        if (!$raw) {
            return false;
        }
        $decoded = base64_decode($raw, true);
        $stored = $decoded ? json_decode($decoded, true) : null;

        return is_array($stored) && (int) (isset($stored['_v']) ? $stored['_v'] : 1) !== self::MODEL_SCHEMA_V;
    }

    /** True when uploads exist but were made against a previous schema generation. */
    private function modelImgIsLegacy()
    {
        $map = json_decode(Configuration::get('TWIZA_MODEL_IMG'), true) ?: [];
        if (!$map) {
            return false;
        }

        return (int) (isset($map['_v']) ? $map['_v'] : 1) !== self::MODEL_SCHEMA_V;
    }

    /**
     * Keep only what the current schema declares: known scalars, and known
     * columns of known repeatables. Anything else is dropped.
     *
     * This is the guard that was missing when the page was rebuilt. A stored key
     * the template no longer reads is harmless, but one the template DOES read
     * under a new meaning is not — and neither is visible until someone notices
     * the page is wrong.
     */
    private function filterModelSchema(array $stored)
    {
        $scalars = array_flip($this->modelScalarKeys());
        $repeatables = $this->modelRepeatables();
        $out = [];

        foreach ($stored as $k => $v) {
            if (!is_array($v)) {
                if (isset($scalars[$k])) {
                    $out[$k] = $v;
                }
                continue;
            }
            if (!isset($repeatables[$k])) {
                continue;
            }
            $cols = array_flip($repeatables[$k]);
            $rows = [];
            foreach ($v as $i => $row) {
                if (!is_array($row)) {
                    continue;
                }
                $kept = array_intersect_key($row, $cols);
                if ($kept) {
                    $rows[$i] = $kept;
                }
            }
            if ($rows) {
                $out[$k] = $rows;
            }
        }

        return $out;
    }

    /** Recursively drop empty strings / empty arrays so blanks fall back to defaults. */
    private function pruneEmpty($arr)
    {
        foreach ($arr as $k => $v) {
            if (is_array($v)) {
                $v = $this->pruneEmpty($v);
                if (empty($v)) {
                    unset($arr[$k]);
                } else {
                    $arr[$k] = $v;
                }
            } elseif ($v === '' || $v === null) {
                unset($arr[$k]);
            }
        }
        return $arr;
    }

    private function isoOf($idLang)
    {
        $iso = Language::getIsoById((int) $idLang);
        return $iso ?: 'fr';
    }

    private function moduleUploadsUrl($sub = 'model')
    {
        return $this->context->shop->getBaseURL(true) . 'modules/' . $this->name . '/uploads/' . $sub . '/';
    }

    private function themeImgUrl()
    {
        return $this->context->shop->getBaseURL(true) . 'themes/twiza/assets/img/twiza/';
    }

    /* =====================================================================
       SCHEMA + DEFAULTS
       ===================================================================== */
    /**
     * Every text field the BO exposes for the model page.
     *
     * Kept in section order so it reads against modelFormGroups(). Anything
     * listed here is saved per language; anything NOT listed is either an upload
     * slot (see modelImageMeta) or a structural value the merchant must not edit
     * (see the note on `ic` and `dest` in modelDefaults).
     */
    private function modelScalarKeys()
    {
        return [
            'hero_eyebrow', 'hero_h1', 'hero_p1', 'hero_p2', 'hero_cta', 'hero_dia_alt',
            'soul_eyebrow', 'soul_h2', 'soul_quote', 'soul_cap',
            'sol_eyebrow', 'sol_h2', 'sol_script', 'sol_p1', 'sol_p2', 'sol_dia_alt',
            'sol_hl', 'sol_change_h', 'sol_cta', 'sol_cta_sub',
            'terr_eyebrow', 'terr_h2', 'terr_p1', 'terr_p2', 'terr_quote',
            'terr_bridge', 'terr_bridge_cta',
            'loop_eyebrow', 'loop_h2', 'loop_p1', 'loop_p2', 'loop_hl', 'loop_dia_alt',
            'univ_eyebrow', 'univ_h2', 'univ_p1', 'univ_p2', 'univ_card',
            'univ_cta', 'univ_cap', 'univ_dia_alt',
            'part_eyebrow', 'part_h2', 'part_p', 'part_quote', 'part_bar',
            'part_cta', 'part_cap', 'part_logos_h',
            'imp_eyebrow', 'imp_h2', 'imp_p', 'imp_more', 'imp_more_sub',
            'tog_eyebrow', 'tog_h2', 'tog_p',
        ];
    }

    /**
     * Repeatable rows → the columns the BO may edit.
     *
     * The row COUNT is fixed by modelDefaults(): the form renders one block per
     * default row and there is no add/remove control, which is what lets the
     * hidden per-row keys (`ic`, `dest`) survive a save — array_replace_recursive
     * merges by index, so a stored row missing them keeps the default's.
     * Adding a row here means adding it to modelDefaults() in BOTH languages.
     */
    private function modelRepeatables()
    {
        return [
            'stats'       => ['n', 'l', 's'],
            'soul_rows'   => ['t'],
            'sol_change'  => ['t', 'd'],
            'terr_cols'   => ['t', 'd'],
            'terr_stats'  => ['n', 'l'],
            'loop_traits' => ['t', 'd'],
            'part_cols'   => ['t', 'd'],
            'partners'    => ['n', 's'],
            'imp_stats'   => ['n', 'u', 'l'],
            'tog_paths'   => ['t', 's'],
        ];
    }

    private function modelImageMeta()
    {
        return [
            'stat0'    => $this->l('Médaillon 1 — Territoires'),
            'stat1'    => $this->l('Médaillon 2 — Artisans'),
            'stat2'    => $this->l('Médaillon 3 — Coopératives'),
            'stat3'    => $this->l('Médaillon 4 — Produits'),
            'soul'     => $this->l('Photo — L’esprit de TWIZA'),
            'terr'     => $this->l('Photo — Pourquoi TWIZA'),
            'part'     => $this->l('Photo — Nos partenaires'),
            'imp'      => $this->l('Photo — Notre impact'),
            'tog'      => $this->l('Photo — Ensemble'),
            'partner0' => $this->l('Logo — Partenaire 1'),
            'partner1' => $this->l('Logo — Partenaire 2'),
            'partner2' => $this->l('Logo — Partenaire 3'),
            'partner3' => $this->l('Logo — Partenaire 4'),
            'partner4' => $this->l('Logo — Partenaire 5'),
            'partner5' => $this->l('Logo — Partenaire 6'),
        ];
    }

    /** Field metadata used to render the BO form (grouped, labelled, typed). */
    private function modelFormGroups()
    {
        $t = ['text' => 'text', 'area' => 'textarea'];
        $htmlNote = $this->l('Les balises <br>, <b> et <em> sont autorisées dans les titres et les paragraphes.');
        $altNote = $this->l('Ce visuel est un schéma : son texte n’existe qu’en image. Le texte alternatif est donc la seule version lisible par un lecteur d’écran, un moteur de recherche et la version arabe — gardez-le fidèle au dessin.');
        $figNote = $this->l('⚠ Les chiffres repris des maquettes ne sont pas des données publiées et se contredisent d’une section à l’autre. À confirmer avant diffusion.');

        return [
            [
                'title' => $this->l('1 · Héro'),
                'note' => $htmlNote . ' ' . $figNote,
                'scalars' => [
                    ['hero_eyebrow', $this->l('Surtitre'), $t['text']],
                    ['hero_h1', $this->l('Titre principal'), $t['area']],
                    ['hero_p1', $this->l('Paragraphe 1'), $t['area']],
                    ['hero_p2', $this->l('Paragraphe 2'), $t['area']],
                    ['hero_cta', $this->l('Bouton'), $t['text']],
                    ['hero_dia_alt', $this->l('Schéma — texte alternatif'), $t['area']],
                ],
                'repeat' => [
                    ['grp' => 'stats', 'label' => $this->l('Médaillons (chiffres clés)'), 'cols' => [
                        ['n', $this->l('Chiffre'), $t['text']],
                        ['l', $this->l('Libellé'), $t['text']],
                        ['s', $this->l('Sous-titre'), $t['text']],
                    ]],
                ],
                'images' => ['stat0', 'stat1', 'stat2', 'stat3'],
            ],
            [
                'title' => $this->l('2 · L’esprit de TWIZA'),
                'scalars' => [
                    ['soul_eyebrow', $this->l('Surtitre'), $t['text']],
                    ['soul_h2', $this->l('Titre'), $t['area']],
                    ['soul_quote', $this->l('Citation'), $t['area']],
                    ['soul_cap', $this->l('Légende de la photo'), $t['text']],
                ],
                'repeat' => [
                    ['grp' => 'soul_rows', 'label' => $this->l('Lignes'), 'cols' => [
                        ['t', $this->l('Texte'), $t['area']],
                    ]],
                ],
                'images' => ['soul'],
            ],
            [
                'title' => $this->l('3 · La vente solidaire'),
                'note' => $altNote,
                'scalars' => [
                    ['sol_eyebrow', $this->l('Surtitre'), $t['text']],
                    ['sol_h2', $this->l('Titre'), $t['area']],
                    ['sol_script', $this->l('Ligne en italique'), $t['area']],
                    ['sol_p1', $this->l('Paragraphe 1'), $t['area']],
                    ['sol_p2', $this->l('Paragraphe 2'), $t['area']],
                    ['sol_dia_alt', $this->l('Schéma — texte alternatif'), $t['area']],
                    ['sol_hl', $this->l('Encadré'), $t['area']],
                    ['sol_change_h', $this->l('Titre « Ce que cela change »'), $t['text']],
                    ['sol_cta', $this->l('Bouton'), $t['text']],
                    ['sol_cta_sub', $this->l('Sous-titre du bouton'), $t['area']],
                ],
                'repeat' => [
                    ['grp' => 'sol_change', 'label' => $this->l('Ce que cela change'), 'cols' => [
                        ['t', $this->l('Titre'), $t['text']],
                        ['d', $this->l('Description'), $t['area']],
                    ]],
                ],
                'images' => [],
            ],
            [
                'title' => $this->l('4 · Pourquoi TWIZA'),
                'note' => $figNote,
                'scalars' => [
                    ['terr_eyebrow', $this->l('Surtitre'), $t['text']],
                    ['terr_h2', $this->l('Titre'), $t['area']],
                    ['terr_p1', $this->l('Paragraphe 1'), $t['area']],
                    ['terr_p2', $this->l('Paragraphe 2'), $t['area']],
                    ['terr_quote', $this->l('Citation'), $t['area']],
                    ['terr_bridge', $this->l('Bandeau « le pont »'), $t['area']],
                    ['terr_bridge_cta', $this->l('Bandeau — lien'), $t['text']],
                ],
                'repeat' => [
                    ['grp' => 'terr_cols', 'label' => $this->l('Colonnes'), 'cols' => [
                        ['t', $this->l('Titre'), $t['text']],
                        ['d', $this->l('Description'), $t['area']],
                    ]],
                    ['grp' => 'terr_stats', 'label' => $this->l('Panneau chiffré (sur la photo)'), 'cols' => [
                        ['n', $this->l('Chiffre'), $t['text']],
                        ['l', $this->l('Libellé'), $t['text']],
                    ]],
                ],
                'images' => ['terr'],
            ],
            [
                'title' => $this->l('5 · Le modèle intégré'),
                'note' => $altNote,
                'scalars' => [
                    ['loop_eyebrow', $this->l('Surtitre'), $t['text']],
                    ['loop_h2', $this->l('Titre'), $t['area']],
                    ['loop_p1', $this->l('Paragraphe 1'), $t['area']],
                    ['loop_p2', $this->l('Paragraphe 2'), $t['area']],
                    ['loop_hl', $this->l('Encadré'), $t['area']],
                    ['loop_dia_alt', $this->l('Roue — texte alternatif'), $t['area']],
                ],
                'repeat' => [
                    ['grp' => 'loop_traits', 'label' => $this->l('Caractéristiques'), 'cols' => [
                        ['t', $this->l('Titre'), $t['text']],
                        ['d', $this->l('Description'), $t['area']],
                    ]],
                ],
                'images' => [],
            ],
            [
                'title' => $this->l('6 · Nos univers'),
                'note' => $altNote,
                'scalars' => [
                    ['univ_eyebrow', $this->l('Surtitre'), $t['text']],
                    ['univ_h2', $this->l('Titre'), $t['area']],
                    ['univ_p1', $this->l('Paragraphe 1'), $t['area']],
                    ['univ_p2', $this->l('Paragraphe 2'), $t['area']],
                    ['univ_card', $this->l('Encadré « valeurs »'), $t['area']],
                    ['univ_cta', $this->l('Bouton'), $t['text']],
                    ['univ_cap', $this->l('Légende'), $t['text']],
                    ['univ_dia_alt', $this->l('Collage — texte alternatif'), $t['area']],
                ],
                'repeat' => [],
                'images' => [],
            ],
            [
                'title' => $this->l('7 · Nos partenaires'),
                'note' => $this->l('Chaque partenaire s’affiche sous forme de carte nommée. Déposez un logo pour remplacer le nom par l’image ; sans logo, le nom reste affiché — c’est le comportement voulu.'),
                'scalars' => [
                    ['part_eyebrow', $this->l('Surtitre'), $t['text']],
                    ['part_h2', $this->l('Titre'), $t['area']],
                    ['part_p', $this->l('Texte'), $t['area']],
                    ['part_quote', $this->l('Citation'), $t['area']],
                    ['part_bar', $this->l('Bandeau'), $t['area']],
                    ['part_cta', $this->l('Bouton'), $t['text']],
                    ['part_cap', $this->l('Légende sous le bouton'), $t['text']],
                    ['part_logos_h', $this->l('Titre de la liste des partenaires'), $t['text']],
                ],
                'repeat' => [
                    ['grp' => 'part_cols', 'label' => $this->l('Types de partenaires'), 'cols' => [
                        ['t', $this->l('Titre'), $t['text']],
                        ['d', $this->l('Description'), $t['area']],
                    ]],
                    ['grp' => 'partners', 'label' => $this->l('Partenaires'), 'cols' => [
                        ['n', $this->l('Nom'), $t['text']],
                        ['s', $this->l('Rôle'), $t['text']],
                    ]],
                ],
                'images' => ['part', 'partner0', 'partner1', 'partner2', 'partner3', 'partner4', 'partner5'],
            ],
            [
                'title' => $this->l('8 · Notre impact'),
                'note' => $figNote,
                'scalars' => [
                    ['imp_eyebrow', $this->l('Surtitre'), $t['text']],
                    ['imp_h2', $this->l('Titre'), $t['area']],
                    ['imp_p', $this->l('Texte'), $t['area']],
                    ['imp_more', $this->l('Bouton'), $t['text']],
                    ['imp_more_sub', $this->l('Sous-titre du bouton'), $t['area']],
                ],
                'repeat' => [
                    ['grp' => 'imp_stats', 'label' => $this->l('Chiffres'), 'cols' => [
                        ['n', $this->l('Chiffre'), $t['text']],
                        ['u', $this->l('Unité (ex. MDH+)'), $t['text']],
                        ['l', $this->l('Libellé'), $t['text']],
                    ]],
                ],
                'images' => ['imp'],
            ],
            [
                'title' => $this->l('9 · Ensemble'),
                'note' => $this->l('Les destinations des quatre cartes sont fixes (marketplace, territoires, contact) ; seuls les libellés sont modifiables.'),
                'scalars' => [
                    ['tog_eyebrow', $this->l('Surtitre'), $t['text']],
                    ['tog_h2', $this->l('Titre'), $t['area']],
                    ['tog_p', $this->l('Texte'), $t['area']],
                ],
                'repeat' => [
                    ['grp' => 'tog_paths', 'label' => $this->l('Cartes de fin'), 'cols' => [
                        ['t', $this->l('Verbe'), $t['text']],
                        ['s', $this->l('Complément'), $t['text']],
                    ]],
                ],
                'images' => ['tog'],
            ],
        ];
    }

    /**
     * The theme's original copy — used as the fallback layer and as the form
     * prefill. It MIRRORS the $T dictionary in
     * themes/twiza/templates/cms/_pages/notre-modele.tpl, which stays in place so
     * the page still renders with the module disabled. The two must agree: this
     * array was generated from that template, not retyped.
     *
     * NOT here, on purpose:
     *   - `ic` per row IS here but is never exposed in the BO form — the icons are
     *     looked up in the template's $IC map, so a free-text value would render an
     *     empty <svg>. They ride along so array_replace_recursive keeps them when a
     *     merchant saves a row.
     *   - the photographs (`soul_img`, `stats[].img`, …) are upload slots instead,
     *     resolved in getModelContent().
     *   - `tog_paths[].u` is stored as a `dest` token and resolved to a real URL in
     *     getModelContent(), because only PrestaShop's Link can build it.
     */
    public function modelDefaults($iso)
    {
        if ($iso === 'ar') {
            return [
                'hero_eyebrow' => 'نموذجنا',
                'hero_h1' => 'ليس المنتج هو ابتكارنا.<br><em>بل النموذج.</em>',
                'hero_p1' => 'الصناعة التقليدية تملك المهارة أصلًا.<br>والمناطق تزخر بالثروات أصلًا.<br>والأسواق قائمة أصلًا.',
                'hero_p2' => 'ابتكار «تويزا» هو ربط هذه الأبعاد الثلاثة داخل <b>نموذجٍ فريد</b> يحوّل المهارات الحرفية إلى <b>فرصٍ اقتصادية مستدامة</b>.',
                'hero_cta' => 'استكشف السوق',
                'hero_dia_alt' => 'رسمٌ توضيحي: الحرفيّون والمناطق والأسواق يجمعها نموذج «تويزا»، ومعها روافع النموذج الخمس — المواكبة، والتثمين، والتسويق، والبيع التضامني، والأثر.',
                'stats' => [
                    ['n' => '+30', 'l' => 'مناطق مثمَّنة', 's' => 'في كل أنحاء المغرب'],
                    ['n' => '+5 000', 'l' => 'حرفيّون مواكَبون', 's' => 'بشغفٍ والتزام'],
                    ['n' => '+800', 'l' => 'شركاء', 's' => 'نساءٌ ورجالٌ ملتزمون'],
                    ['n' => '+20 000', 'l' => 'منتجات مُدرَجة', 's' => 'أصيلة وذات جودة'],
                ],
                'soul_eyebrow' => 'روح تويزا',
                'soul_h2' => 'قبل الإنترنت بزمن،<br>كانت «تويزا» توصل<br>المجتمعات ببعضها.',
                'soul_rows' => [
                    ['ic' => 'users', 't' => 'في الثقافة الأمازيغية، تدلّ «تويزا» على تقليدٍ عريق قائم على <b>التعاون والتآزر</b>.'],
                    ['ic' => 'home', 't' => 'كان أفراد المجتمع <b>يوحّدون جهودهم</b> لبناء منزل أو حصاد الحقول أو إعانة أسرة.'],
                    ['ic' => 'heart', 't' => 'لم يكن أحدٌ ينجح وحده. كان الجميع يتقدّم <b>معًا</b>.'],
                ],
                'soul_quote' => 'روح «تويزا» هي الإيمان بأن القيمة تولد حين تتساند المواهب.',
                'soul_cap' => 'قيمٌ أمازيغية، بالأمس واليوم',
                'sol_eyebrow' => 'البيع التضامني',
                'sol_h2' => 'وماذا لو لم يتوقف التضامن<br><em>عند الشراء؟</em>',
                'sol_script' => 'في «تويزا»، نتقاسم أيضًا <em>فرص البيع</em>.',
                'sol_p1' => 'في المنصات التجارية التقليدية، تذهب المبيعات غالبًا إلى البائعين الأكثر ظهورًا.',
                'sol_p2' => '<b>في «تويزا»، تُوزَّع كل طلبية بإنصاف بفضل خوارزمية البيع التضامني.</b> تمنح الأولوية لمن استفادوا أقل، ليتمكّن كلٌّ من النمو والعيش من مهارته وإشعاع منطقته.',
                'sol_dia_alt' => 'رسمٌ توضيحي: البيع التضامني بالتناوب. تُوزَّع الطلبيات بالتناوب بين حرفيّينا — الطلبية «أ» إلى الحرفي الأول، و«ب» إلى الثاني، و«ج» إلى الثالث، و«د» إلى الرابع — فكل طلبيةٍ تدعم حرفيًّا مختلفًا. والدورة: تمرّ طلبيتك، فتدعم حرفيًّا، ثم تنتقل الطلبية إلى حرفيٍّ آخر، فينمو المجتمع كلّه معًا.',
                'sol_hl' => 'أكثر من مجرّد منصة تجارية، <b>«تويزا» محرّكُ فرصٍ</b> في خدمة <b>تجارةٍ أكثر عدلًا وإنسانية</b>.',
                'sol_change_h' => 'ما الذي يتغيّر',
                'sol_change' => [
                    ['ic' => 'users', 't' => 'مزيد من الإنصاف', 'd' => 'لكلٍّ فرصته في البيع والتقدّم.'],
                    ['ic' => 'chart', 't' => 'مزيد من الدخل', 'd' => 'مزيدٌ من الحرفيين ووحدات الإنتاج يعيشون من نشاطهم.'],
                    ['ic' => 'pin', 't' => 'مزيد من المناطق', 'd' => 'تبقى القيمة وتُخلق في الجهات الأكثر حاجةً إليها.'],
                    ['ic' => 'heart', 't' => 'مزيد من المعنى', 'd' => 'يصبح كل شراءٍ فعلًا تضامنيًا ومسؤولًا.'],
                    ['ic' => 'shield', 't' => 'مزيد من الثقة', 'd' => 'نظامٌ شفّاف وعادل ومسؤول.'],
                ],
                'sol_cta' => 'اجعل من مشترياتك المقبلة فرصة',
                'sol_cta_sub' => 'اكتشف المنتجات التي تمنح المناطق قيمةً أكبر.',
                'terr_eyebrow' => 'لماذا تويزا',
                'terr_h2' => 'لكل منطقة <em>حكاية.</em>',
                'terr_p1' => 'من جبال الأطلس إلى واحات الجنوب، ومن المدن العتيقة إلى أبعد القرى، تزخر كل منطقة مغربية بمهاراتٍ ومواهب وموارد فريدة.',
                'terr_p2' => 'وُجدت «تويزا» لتكشف هذه الثروة وتثمّنها وتفتح لها أبواب الأسواق.',
                'terr_cols' => [
                    ['ic' => 'mountain', 't' => 'ثروة محلية', 'd' => 'مهاراتٌ أصيلة وموارد فريدة.'],
                    ['ic' => 'users', 't' => 'مواهب محلية', 'd' => 'نساءٌ ورجالٌ شغوفون يُحيون منطقتهم.'],
                    ['ic' => 'network', 't' => 'ربطٌ بالأسواق', 'd' => 'نربط المناطق بفرص اليوم والغد.'],
                ],
                'terr_quote' => 'رسالتنا: أن نجعل من كل منطقة <b>فاعلًا اقتصاديًا</b> قويًا ومستدامًا.',
                'terr_stats' => [
                    ['ic' => 'pin', 'n' => '+12', 'l' => 'جهات مغطّاة'],
                    ['ic' => 'users', 'n' => '+1 000', 'l' => 'مجتمعات مواكَبة'],
                    ['ic' => 'handshake', 'n' => '+10 000', 'l' => 'حرفيّون ووحدات إنتاج مُعبَّؤون'],
                    ['ic' => 'globe', 'n' => '1', 'l' => 'هدفٌ واحد — تنمية المناطق عبر الاقتصاد المحلي'],
                ],
                'terr_bridge' => '«تويزا»، الجسر بين المناطق والعالم.',
                'terr_bridge_cta' => 'استكشف السوق',
                'loop_eyebrow' => 'نموذجنا',
                'loop_h2' => 'نموذجٌ متكامل<br>لخلق <em>قيمةٍ أكبر.</em>',
                'loop_p1' => 'تربط «تويزا» الحرفيين ووحدات الإنتاج والمناطق والأسواق عبر نموذجٍ متكامل يحوّل كل حلقة من سلسلة القيمة.',
                'loop_p2' => 'من المواكبة إلى التسويق، نبني منظومةً فعّالة وشاملة ومستدامة.',
                'loop_hl' => '<b>قوتنا: مقاربة 360°</b> تخلق القيمة في كل مرحلة.',
                'loop_dia_alt' => 'رسمٌ توضيحي: مراحل نموذج «تويزا» الست — المواكبة، والتثمين، والتسويق، والبيع التضامني، والتطوير، وتوليد الأثر — في دورةٍ متصلة.',
                'loop_traits' => [
                    ['ic' => 'target', 't' => 'متكامل', 'd' => 'منظومةٌ كاملة تغطي سلسلة القيمة بأكملها.'],
                    ['ic' => 'network', 't' => 'قابل للتوسّع', 'd' => 'نموذجٌ قابل للتكرار في كل المناطق والشُّعب.'],
                    ['ic' => 'shield', 't' => 'مستدام', 'd' => 'حلولٌ دائمة تُحدث أثرًا حقيقيًا وقابلًا للقياس.'],
                    ['ic' => 'users', 't' => 'شامل', 'd' => 'نموذجٌ يضع الإنسان والإنصاف والتضامن في صميم النمو.'],
                ],
                'univ_eyebrow' => 'عوالمنا',
                'univ_h2' => 'عوالمنا، مرآةُ<br>مناطقنا<br><em>ومواهبنا.</em>',
                'univ_p1' => 'كل عالمٍ في «تويزا» مُنتقًى بعناية ليمثّل جوهر تراثنا وغنى مهاراتنا وحاجات اليوم.',
                'univ_p2' => 'هذه العوالم هي أعمدتنا. تحكي من نحن وما ندافع عنه.',
                'univ_card' => 'الأصالة والجودة والأثر والاعتزاز المحلي: تلك هي <b>القيم</b> التي توجّه كل عالمٍ من عوالمنا.',
                'univ_cta' => 'اكتشف عوالمنا',
                'univ_cap' => 'اغمر نفسك في تنوّع شُعبنا المميّزة.',
                'univ_dia_alt' => 'تركيبةٌ مصوّرة لعوالمنا الحرفية — النباتات الطبية، والتطريز، والفخار، والزليج، وصناعة الخوص، وصناعة المعادن، والخزف المزخرف — والمناطق التي تأتي منها. وخلف كل عالمٍ نساءٌ ورجالٌ وحكاياتٌ ومناطق، ومستقبلٌ يُبنى.',
                'part_eyebrow' => 'شركاؤنا',
                'part_h2' => 'معًا، <em>نذهب أبعد</em><br>ونصنع أثرًا أكبر.',
                'part_p' => 'تعتمد «تويزا» على منظومة <b>شركاء ملتزمين</b> إلى جانبنا لدعم المقاولين و<b>تثمين المناطق</b> وبناء اقتصادٍ أكثر <b>إنسانية</b> و<b>استدامة</b>.',
                'part_cols' => [
                    ['ic' => 'users', 't' => 'مؤسسات', 'd' => 'هيئاتٌ عمومية تؤمن بالمقاولة وبتنمية المناطق.'],
                    ['ic' => 'handshake', 't' => 'منظمات', 'd' => 'جمعياتٌ ومؤسسات ملتزمة بالإدماج والتكوين والأثر الاجتماعي.'],
                    ['ic' => 'briefcase', 't' => 'شركات', 'd' => 'مقاولاتٌ مسؤولة تدعم الابتكار والصنع في المغرب والتشغيل.'],
                    ['ic' => 'expert', 't' => 'خبراء وشبكة', 'd' => 'خبراءُ ومرشدون يتقاسمون تجربتهم ويفتحون فرصًا جديدة.'],
                ],
                'part_quote' => 'شبكةُ ثقةٍ في خدمة رسالةٍ مشتركة:<br><b>تثمين الإنسان وبناء غدٍ أفضل.</b>',
                'part_bar' => 'لا قيمة لنموذجٍ ما لم يجمع<br><b>من يؤمنون به.</b>',
                'part_cta' => 'اكتشف شركاءنا',
                'part_cap' => 'اطّلع على جميع شركائنا والتزاماتهم',
                'part_logos_h' => 'يمنحوننا ثقتهم',
                'partners' => [
                    ['n' => 'Station A', 's' => 'حاضنة وابتكار'],
                    ['n' => 'ONSSA', 's' => 'شريك مؤسساتي'],
                    ['n' => 'Maroc PME', 's' => 'شريك مؤسساتي'],
                    ['n' => 'ANAPEC', 's' => 'شريك التشغيل'],
                    ['n' => 'Enabel', 's' => 'التعاون البلجيكي'],
                    ['n' => 'USAID', 's' => 'شريك التنمية'],
                ],
                'imp_eyebrow' => 'أثرنا',
                'imp_h2' => 'آثارٌ ملموسة،<br>وحياةٌ <em>تتغيّر.</em>',
                'imp_p' => 'كل فعلٍ على «تويزا» يولّد أثرًا إيجابيًا على الإنسان والمناطق والاقتصاد المحلي. وكل يومٍ يكبر هذا الأثر.',
                'imp_stats' => [
                    ['ic' => 'users', 'n' => '+12 000', 'u' => '', 'l' => 'أشخاص مواكَبون'],
                    ['ic' => 'briefcase', 'n' => '+2 000', 'u' => '', 'l' => 'مقاولون مموَّلون'],
                    ['ic' => 'chart', 'n' => '+3 000', 'u' => '', 'l' => 'مناصب شغل مُحدَثة'],
                    ['ic' => 'coins', 'n' => '+150', 'u' => 'مليون درهم', 'l' => 'أغلفة مالية مُعبَّأة'],
                    ['ic' => 'heart', 'n' => '+200', 'u' => 'مليون درهم', 'l' => 'رقم معاملات حقّقه مجتمعنا'],
                    ['ic' => 'pin', 'n' => '+12', 'u' => '', 'l' => 'أقاليم مشمولة'],
                ],
                'imp_more' => 'اطّلع على أثرنا بالتفصيل',
                'imp_more_sub' => 'استكشف نتائجنا وحكاياتنا والتغييرات التي نبنيها معًا.',
                'tog_eyebrow' => 'معًا',
                'tog_h2' => 'نؤمن بأن أجمل<br>الثروات هي تلك<br><em>التي تُتقاسَم.</em>',
                'tog_p' => 'وماذا لو كانت الحكاية القادمة التي نرويها هي حكاية <em>منطقتك</em>؟',
                'tog_paths' => [
                    ['ic' => 'bag', 't' => 'استكشف', 's' => 'السوق', 'dest' => 'shop'],
                    ['ic' => 'mountain', 't' => 'اكتشف', 's' => 'المناطق', 'dest' => 'terr'],
                    ['ic' => 'handshake', 't' => 'كن', 's' => 'شريكًا', 'dest' => 'partner'],
                    ['ic' => 'basket', 't' => 'انضمّ إلى', 's' => 'تويزا', 'dest' => 'partner'],
                ],
            ];
        }

        return [
                'hero_eyebrow' => 'Notre modèle',
                'hero_h1' => 'Le produit n’est pas notre innovation.<br><em>Le modèle l’est.</em>',
                'hero_p1' => 'L’artisanat possède déjà le talent.<br>Les territoires possèdent déjà les richesses.<br>Les marchés existent déjà.',
                'hero_p2' => 'L’innovation de TWIZA est de connecter ces trois dimensions au sein d’un <b>modèle unique</b> qui transforme les savoir-faire artisanaux en <b>opportunités économiques durables</b>.',
                'hero_cta' => 'Explorer la marketplace',
                'hero_dia_alt' => 'Schéma : les artisans, les territoires et les marchés reliés par le modèle TWIZA, et les cinq leviers du modèle — accompagnement, valorisation, commercialisation, vente solidaire, impact.',
                'stats' => [
                    ['n' => '30+', 'l' => 'Territoires valorisés', 's' => 'Partout au Maroc'],
                    ['n' => '5 000+', 'l' => 'Artisans accompagnés', 's' => 'Avec passion et engagement'],
                    ['n' => '800+', 'l' => 'Partenaires', 's' => 'Des femmes et des hommes engagés'],
                    ['n' => '20 000+', 'l' => 'Produits référencés', 's' => 'Authentiques et de qualité'],
                ],
                'soul_eyebrow' => 'L’esprit de TWIZA',
                'soul_h2' => 'Bien avant Internet,<br>TWIZA connectait<br>déjà les communautés.',
                'soul_rows' => [
                    ['ic' => 'users', 't' => 'Dans la culture amazighe, Twiza désigne une tradition ancestrale fondée sur <b>l’entraide et la coopération</b>.'],
                    ['ic' => 'home', 't' => 'Les membres d’une communauté <b>unissaient leurs forces</b> pour construire une maison, récolter les champs ou soutenir une famille.'],
                    ['ic' => 'heart', 't' => 'Personne ne réussissait seul. Tout le monde avançait <b>ensemble</b>.'],
                ],
                'soul_quote' => 'L’esprit de Twiza, c’est croire que la valeur naît quand les talents se soutiennent.',
                'soul_cap' => 'Valeurs amazighes, hier comme aujourd’hui',
                'sol_eyebrow' => 'La vente solidaire',
                'sol_h2' => 'Et si la solidarité ne s’arrêtait plus<br><em>à l’achat ?</em>',
                'sol_script' => 'Chez TWIZA, nous partageons aussi <em>les opportunités de vente</em>.',
                'sol_p1' => 'Dans les marketplaces traditionnelles, les ventes profitent souvent aux vendeurs les plus visibles.',
                'sol_p2' => '<b>Chez TWIZA, chaque commande est répartie équitablement grâce à notre algorithme de vente solidaire.</b> Il donne la priorité à ceux qui en ont le moins bénéficié, pour que chacun puisse grandir, vivre de son savoir-faire et faire rayonner son territoire.',
                'sol_dia_alt' => 'Schéma : la vente solidaire rotative. Les commandes sont distribuées à tour de rôle entre nos artisans — la commande A à l’artisan 1, la B à l’artisan 2, la C à l’artisan 3, la D à l’artisan 4 — et chaque commande soutient un artisan différent. Le cycle : vous passez votre commande, vous soutenez un artisan, la commande passe à un autre artisan, toute la communauté grandit ensemble.',
                'sol_hl' => 'Plus qu’une marketplace, <b>TWIZA est un moteur d’opportunités</b> au service <b>d’un commerce plus juste et plus humain</b>.',
                'sol_change_h' => 'Ce que cela change',
                'sol_change' => [
                    ['ic' => 'users', 't' => 'Plus d’équité', 'd' => 'Chacun a sa chance de vendre et de progresser.'],
                    ['ic' => 'chart', 't' => 'Plus de revenus', 'd' => 'Plus d’artisans et d’unités de production peuvent vivre de leur activité.'],
                    ['ic' => 'pin', 't' => 'Plus de territoires', 'd' => 'La valeur reste et se crée dans les régions qui en ont le plus besoin.'],
                    ['ic' => 'heart', 't' => 'Plus de sens', 'd' => 'Chaque achat devient un acte solidaire et responsable.'],
                    ['ic' => 'shield', 't' => 'Plus de confiance', 'd' => 'Un système transparent, juste et responsable.'],
                ],
                'sol_cta' => 'Faire de mon prochain achat une opportunité',
                'sol_cta_sub' => 'Découvrez les produits qui donnent plus de valeur aux territoires.',
                'terr_eyebrow' => 'Pourquoi TWIZA',
                'terr_h2' => 'Chaque territoire possède <em>une histoire.</em>',
                'terr_p1' => 'Des montagnes de l’Atlas aux oasis du Sud, des médinas aux villages les plus reculés, chaque territoire marocain regorge de savoir-faire, de talents et de ressources uniques.',
                'terr_p2' => 'TWIZA existe pour révéler cette richesse, la valoriser et lui ouvrir les portes des marchés.',
                'terr_cols' => [
                    ['ic' => 'mountain', 't' => 'Richesse locale', 'd' => 'Des savoir-faire authentiques et des ressources uniques.'],
                    ['ic' => 'users', 't' => 'Talents locaux', 'd' => 'Des femmes et des hommes passionnés qui font vivre leur territoire.'],
                    ['ic' => 'network', 't' => 'Connexion aux marchés', 'd' => 'Nous connectons les territoires aux opportunités d’aujourd’hui et de demain.'],
                ],
                'terr_quote' => 'Notre mission : faire de chaque territoire <b>un acteur économique</b> fort et durable.',
                'terr_stats' => [
                    ['ic' => 'pin', 'n' => '12+', 'l' => 'régions couvertes'],
                    ['ic' => 'users', 'n' => '1 000+', 'l' => 'communautés accompagnées'],
                    ['ic' => 'handshake', 'n' => '10 000+', 'l' => 'artisans et unités de production mobilisés'],
                    ['ic' => 'globe', 'n' => '1', 'l' => 'objectif — développer les territoires par l’économie locale'],
                ],
                'terr_bridge' => '<b>TWIZA</b>, le pont entre les territoires et le monde.',
                'terr_bridge_cta' => 'Explorer la marketplace',
                'loop_eyebrow' => 'Notre modèle',
                'loop_h2' => 'Un modèle intégré<br>pour créer<br><em>plus de valeur.</em>',
                'loop_p1' => 'TWIZA connecte les artisans, les unités de production, les territoires et les marchés à travers un modèle intégré qui transforme chaque maillon de la chaîne de valeur.',
                'loop_p2' => 'De l’accompagnement à la commercialisation, nous construisons un écosystème performant, inclusif et durable.',
                'loop_hl' => '<b>Notre force : une approche 360°</b> qui crée de la valeur à chaque étape.',
                'loop_dia_alt' => 'Schéma : les six étapes du modèle TWIZA — accompagner, valoriser, commercialiser, vendre solidaire, développer, générer l’impact — en boucle continue.',
                'loop_traits' => [
                    ['ic' => 'target', 't' => 'Intégré', 'd' => 'Un écosystème complet qui couvre toute la chaîne de valeur.'],
                    ['ic' => 'network', 't' => 'Scalable', 'd' => 'Un modèle réplicable sur tous les territoires et filières.'],
                    ['ic' => 'shield', 't' => 'Durable', 'd' => 'Des solutions pérennes qui créent un impact réel et mesurable.'],
                    ['ic' => 'users', 't' => 'Inclusif', 'd' => 'Un modèle qui place l’humain, l’équité et la solidarité au cœur de la croissance.'],
                ],
                'univ_eyebrow' => 'Nos univers',
                'univ_h2' => 'Nos univers,<br>reflets de nos territoires<br><em>et de nos talents.</em>',
                'univ_p1' => 'Chaque univers TWIZA est soigneusement choisi pour représenter l’essence de notre patrimoine, la richesse de nos savoir-faire et les besoins d’aujourd’hui.',
                'univ_p2' => 'Ces univers sont nos piliers. Ils racontent qui nous sommes et ce que nous défendons.',
                'univ_card' => 'Authenticité, qualité, impact et fierté locale : voilà les <b>valeurs</b> qui guident chacun de nos univers.',
                'univ_cta' => 'Découvrir nos univers',
                'univ_cap' => 'Plongez dans la diversité de nos filières emblématiques.',
                'univ_dia_alt' => 'Composition photographique de nos univers artisanaux — plantes médicinales, broderie, poterie, zellige, vannerie, travail du métal, céramique décorative — et des territoires dont ils viennent. Derrière chaque univers, il y a des femmes et des hommes, des histoires, des territoires. Et un avenir à construire.',
                'part_eyebrow' => 'Nos partenaires',
                'part_h2' => 'Ensemble, <em>nous allons plus loin</em><br>et créons plus d’impact.',
                'part_p' => 'TWIZA s’appuie sur un écosystème de <b>partenaires engagés</b> à nos côtés pour soutenir les entrepreneurs, <b>valoriser les territoires</b> et bâtir une économie plus <b>humaine</b> et <b>durable</b>.',
                'part_cols' => [
                    ['ic' => 'users', 't' => 'Institutions', 'd' => 'Des organismes publics qui croient en l’entrepreneuriat et au développement des territoires.'],
                    ['ic' => 'handshake', 't' => 'Organisations', 'd' => 'Des ONG et fondations engagées pour l’inclusion, la formation et l’impact social.'],
                    ['ic' => 'briefcase', 't' => 'Entreprises', 'd' => 'Des entreprises responsables qui soutiennent l’innovation, le Made in Morocco et l’emploi.'],
                    ['ic' => 'expert', 't' => 'Experts & réseau', 'd' => 'Des experts et mentors qui partagent leur expérience et ouvrent de nouvelles opportunités.'],
                ],
                'part_quote' => 'Un réseau de confiance au service d’une mission commune :<br><b>valoriser l’humain et construire un avenir meilleur.</b>',
                'part_bar' => 'Un modèle n’a de valeur que lorsqu’il rassemble<br><b>celles et ceux qui croient en lui.</b>',
                'part_cta' => 'Découvrir nos partenaires',
                'part_cap' => 'Voir tous nos partenaires et leurs engagements',
                'part_logos_h' => 'Ils nous font confiance',
                'partners' => [
                    ['n' => 'Station A', 's' => 'Incubateur & Innovation'],
                    ['n' => 'ONSSA', 's' => 'Partenaire institutionnel'],
                    ['n' => 'Maroc PME', 's' => 'Partenaire institutionnel'],
                    ['n' => 'ANAPEC', 's' => 'Partenaire emploi'],
                    ['n' => 'Enabel', 's' => 'Coopération belge'],
                    ['n' => 'USAID', 's' => 'Partenaire développement'],
                ],
                'imp_eyebrow' => 'Notre impact',
                'imp_h2' => 'Des impacts concrets,<br>des vies <em>transformées.</em>',
                'imp_p' => 'Chaque action sur TWIZA génère un impact positif sur l’humain, les territoires et l’économie locale. Et chaque jour, ces impacts grandissent.',
                'imp_stats' => [
                    ['ic' => 'users', 'n' => '12 000+', 'u' => '', 'l' => 'Personnes accompagnées'],
                    ['ic' => 'briefcase', 'n' => '2 000+', 'u' => '', 'l' => 'Entrepreneurs financés'],
                    ['ic' => 'chart', 'n' => '3 000+', 'u' => '', 'l' => 'Emplois créés'],
                    ['ic' => 'coins', 'n' => '150', 'u' => 'MDH+', 'l' => 'Enveloppes mobilisées'],
                    ['ic' => 'heart', 'n' => '200', 'u' => 'MDH+', 'l' => 'CA généré par notre communauté'],
                    ['ic' => 'pin', 'n' => '12+', 'u' => '', 'l' => 'Provinces impactées'],
                ],
                'imp_more' => 'Voir notre impact en détail',
                'imp_more_sub' => 'Explorez nos résultats, nos histoires et les changements que nous construisons ensemble.',
                'tog_eyebrow' => 'Ensemble',
                'tog_h2' => 'Nous croyons que<br>les plus belles richesses<br>sont celles qui<br><em>se partagent.</em>',
                'tog_p' => 'Et si la prochaine histoire que nous racontions était celle de <em>votre territoire</em> ?',
                'tog_paths' => [
                    ['ic' => 'bag', 't' => 'Explorer', 's' => 'la marketplace', 'dest' => 'shop'],
                    ['ic' => 'mountain', 't' => 'Découvrir', 's' => 'les territoires', 'dest' => 'terr'],
                    ['ic' => 'handshake', 't' => 'Devenir', 's' => 'partenaire', 'dest' => 'partner'],
                    ['ic' => 'basket', 't' => 'Rejoindre', 's' => 'TWIZA', 'dest' => 'partner'],
                ],
        ];
    }

    /* =====================================================================
       TERRITOIRE PAGES (CMS 11 = Khémisset · 12 = Bejaâd)
       Same engine as the model page, parametric over the territory.
       Internal storage keeps arrays as objects (form-friendly); the front
       resolver converts them to the flat shape territoire.tpl consumes.
       ===================================================================== */

    private function terrTextKey($terr)
    {
        return 'TWIZA_TERR_' . Tools::strtoupper($terr);
    }

    private function terrImgKey($terr)
    {
        return 'TWIZA_TERR_IMG_' . Tools::strtoupper($terr);
    }

    private function terrScalarKeys()
    {
        return [
            'loc', 'eyebrow', 'title', 'sub', 'desc', 'scroll',
            's1_kicker', 's1_h2', 's1_p1', 's1_p2', 's1_p3', 's1_cap',
            'sa_kicker', 'sa_h2', 'sa_p1', 'sa_p2', 'sa_p3',
            's2_kicker', 's2_h2', 's2_lead', 'f_tag',
            'fc_link', 'fb_p1', 'fb_p2', 'fb_btn', 'fb_url',
            's3_kicker', 's3_h2', 's3_badge', 's3_p1', 's3_p2', 's3_p3', 's3_quote',
            's3b_h2', 's3c_h2', 's3c_p', 's3c_btn', 's3c_url',
            's4_kicker', 's4_h2', 's5_kicker', 's5_h2', 'cta_line', 'cta_btn',
        ];
    }

    private function terrRepeatables()
    {
        return [
            'f'   => ['v'],             // filière name (Khémisset icon grid)
            'fc'  => ['t', 'd', 'u'],   // filière card (Bejaâd): title + description + link URL
            'imp' => ['t', 'd'],        // impact block: title + description
            'st'  => ['t', 'd'],        // création step: title + description
            'g'   => ['v'],             // gallery item title
        ];
    }

    private function terrImageMeta()
    {
        return [
            'hero' => $this->l('Photo — Héro'),
            'fig'  => $this->l('Photo — Histoire'),
            'arth' => $this->l('Photo — Histoire de l\'artisanat'),
            'fc0'  => $this->l('Filière — carte 1'),
            'fc1'  => $this->l('Filière — carte 2'),
            'fc2'  => $this->l('Filière — carte 3'),
            'fc3'  => $this->l('Filière — carte 4'),
            'feat' => $this->l('Photo — Filière accompagnée'),
            // Khémisset "Les filières du territoire" card photos (labels follow the default filière order).
            'fil0' => $this->l('Filière 1 · photo'),
            'fil1' => $this->l('Filière 2 · photo'),
            'fil2' => $this->l('Filière 3 · photo'),
            'fil3' => $this->l('Filière 4 · photo'),
            'fil4' => $this->l('Filière 5 · photo'),
            'fil5' => $this->l('Filière 6 · photo'),
            'fil6' => $this->l('Filière 7 · photo'),
            'fil7' => $this->l('Filière 8 · photo'),
            'step0' => $this->l('Étape 1'),
            'step1' => $this->l('Étape 2'),
            'step2' => $this->l('Étape 3'),
            'step3' => $this->l('Étape 4'),
            'step4' => $this->l('Étape 5'),
            's3c'  => $this->l('Bannière boutique'),
            'gal0' => $this->l('Galerie 1'),
            'gal1' => $this->l('Galerie 2'),
            'gal2' => $this->l('Galerie 3'),
            'gal3' => $this->l('Galerie 4'),
        ];
    }

    private function terrFormGroups($terr = 'khemisset')
    {
        $text = 'text';
        $area = 'textarea';
        $isBejaad = ($terr === 'bejaad');

        $groups = [
            [
                'title' => $this->l('1 · Héro'),
                'scalars' => [
                    ['loc', $this->l('Localisation'), $text],
                    ['eyebrow', $this->l('Surtitre'), $text],
                    ['title', $this->l('Titre (nom du territoire)'), $text],
                    ['sub', $this->l('Sous-titre'), $text],
                    ['desc', $this->l('Description'), $area],
                    ['scroll', $this->l('Libellé « défiler »'), $text],
                ],
                'repeat' => [],
                'images' => ['hero'],
            ],
            [
                'title' => $this->l('2 · Histoire'),
                'scalars' => [
                    ['s1_kicker', $this->l('Surtitre'), $text],
                    ['s1_h2', $this->l('Titre'), $text],
                    ['s1_p1', $this->l('Paragraphe 1'), $area],
                    ['s1_p2', $this->l('Paragraphe 2'), $area],
                    ['s1_p3', $this->l('Paragraphe 3'), $area],
                    ['s1_cap', $this->l('Légende photo'), $area],
                ],
                'repeat' => [],
                'images' => ['fig'],
            ],
        ];

        // 2b · Histoire de l'artisanat — Bejaâd only.
        if ($isBejaad) {
            $groups[] = [
                'title' => $this->l('2b · Histoire de l\'artisanat'),
                'scalars' => [
                    ['sa_kicker', $this->l('Surtitre'), $text],
                    ['sa_h2', $this->l('Titre'), $text],
                    ['sa_p1', $this->l('Paragraphe 1'), $area],
                    ['sa_p2', $this->l('Paragraphe 2'), $area],
                    ['sa_p3', $this->l('Paragraphe 3'), $area],
                ],
                'repeat' => [],
                'images' => ['arth'],
            ];
        }

        // 3 · Filières — Bejaâd = photo cards + banner; Khémisset = icon grid.
        if ($isBejaad) {
            $groups[] = [
                'title' => $this->l('3 · Filières artisanales'),
                'scalars' => [
                    ['s2_kicker', $this->l('Surtitre'), $text],
                    ['s2_h2', $this->l('Titre'), $text],
                    ['s2_lead', $this->l('Introduction'), $area],
                    ['fc_link', $this->l('Libellé du lien des cartes (« Découvrir cette filière »)'), $text],
                    ['fb_p1', $this->l('Bannière : texte'), $area],
                    ['fb_p2', $this->l('Bannière : texte (en gras)'), $area],
                    ['fb_btn', $this->l('Bannière : libellé du bouton'), $text],
                    ['fb_url', $this->l('Bannière : lien du bouton (URL — laisser vide = catégorie/marketplace)'), $text],
                ],
                'repeat' => [
                    ['grp' => 'fc', 'label' => $this->l('Cartes filières (photo + titre + description + lien)'), 'cols' => [['t', $this->l('Titre'), $text], ['d', $this->l('Description'), $area], ['u', $this->l('Lien (URL — laisser vide = catégorie/marketplace)'), $text]]],
                ],
                'images' => ['fc0', 'fc1', 'fc2', 'fc3'],
            ];
        } else {
            $groups[] = [
                'title' => $this->l('3 · Filières'),
                'scalars' => [
                    ['s2_kicker', $this->l('Surtitre'), $text],
                    ['s2_h2', $this->l('Titre'), $text],
                    ['s2_lead', $this->l('Introduction'), $area],
                    ['f_tag', $this->l('Étiquette « filière accompagnée »'), $text],
                ],
                'repeat' => [
                    ['grp' => 'f', 'label' => $this->l('Filières'), 'cols' => [['v', $this->l('Nom de la filière'), $text]]],
                ],
                'images' => ['fil0', 'fil1', 'fil2', 'fil3', 'fil4', 'fil5', 'fil6', 'fil7'],
            ];
        }

        $groups = array_merge($groups, [
            [
                'title' => $this->l('4 · Filière accompagnée'),
                'scalars' => [
                    ['s3_kicker', $this->l('Surtitre'), $text],
                    ['s3_h2', $this->l('Titre'), $text],
                    ['s3_badge', $this->l('Badge'), $text],
                    ['s3_p1', $this->l('Paragraphe 1'), $area],
                    ['s3_p2', $this->l('Paragraphe 2'), $area],
                    ['s3_p3', $this->l('Paragraphe 3'), $area],
                    ['s3_quote', $this->l('Citation'), $area],
                ],
                'repeat' => [],
                'images' => ['feat'],
            ],
            [
                'title' => $this->l('4b · Étapes de création & boutique'),
                'scalars' => [
                    ['s3b_h2', $this->l('Titre — étapes de création'), $text],
                    ['s3c_h2', $this->l('Bannière : titre'), $text],
                    ['s3c_p', $this->l('Bannière : texte'), $area],
                    ['s3c_btn', $this->l('Bannière : libellé du bouton'), $text],
                    ['s3c_url', $this->l('Bannière : lien du bouton (URL — laisser vide = catégorie Art du Textile)'), $text],
                ],
                'repeat' => [
                    ['grp' => 'st', 'label' => $this->l('Étapes de création (photo + titre + description)'), 'cols' => [['t', $this->l('Titre'), $text], ['d', $this->l('Description'), $area]]],
                ],
                'images' => ['step0', 'step1', 'step2', 'step3', 'step4', 's3c'],
            ],
            [
                'title' => $this->l('5 · Impact'),
                'scalars' => [
                    ['s4_kicker', $this->l('Surtitre'), $text],
                    ['s4_h2', $this->l('Titre'), $text],
                ],
                'repeat' => [
                    ['grp' => 'imp', 'label' => $this->l('Blocs impact'), 'cols' => [['t', $this->l('Titre'), $text], ['d', $this->l('Description'), $area]]],
                ],
                'images' => [],
            ],
            [
                'title' => $this->l('6 · Galerie & CTA'),
                'scalars' => [
                    ['s5_kicker', $this->l('Surtitre'), $text],
                    ['s5_h2', $this->l('Titre'), $text],
                    ['cta_line', $this->l('Phrase CTA'), $area],
                    ['cta_btn', $this->l('Bouton CTA'), $text],
                ],
                'repeat' => [
                    ['grp' => 'g', 'label' => $this->l('Titres galerie'), 'cols' => [['v', $this->l('Titre'), $text]]],
                ],
                'images' => ['gal0', 'gal1', 'gal2', 'gal3'],
            ],
        ]);

        // The "Étapes de création & boutique" band renders on Khémisset only — hide its editor elsewhere.
        if ($terr !== 'khemisset') {
            $groups = array_values(array_filter($groups, function ($g) {
                return strpos($g['title'], '4b ') !== 0;
            }));
        }

        return $groups;
    }

    /** Internal (object-shaped) defaults per language + territory. Ported from territoire.tpl. */
    private function terrDefaultsInternal($iso, $terr)
    {
        $all = $this->terrCopy();
        $lang = ($iso === 'ar') ? 'ar' : 'fr';
        return isset($all[$lang][$terr]) ? $all[$lang][$terr] : $all['fr']['bejaad'];
    }

    /** The theme's original territoire copy (FR + AR), in the internal object shape. */
    private function terrCopy()
    {
        $wrap = function (array $flat) {
            return array_map(function ($v) { return ['v' => $v]; }, $flat);
        };
        $imp = function (array $pairs) {
            return array_map(function ($p) { return ['t' => $p[0], 'd' => $p[1]]; }, $pairs);
        };
        $steps = $imp; // same [title, description] → [{t,d}] shape

        // Création steps (rug-making) — shared across territories, per language.
        $stepsFr = $steps([
            ['La matière première', 'La laine naturelle est sélectionnée avec soin pour sa qualité et sa résistance.'],
            ['Teinture naturelle', 'Les fils sont teints avec des pigments naturels pour des couleurs authentiques et durables.'],
            ['Le tissage à la main', 'Le tapis est tissé manuellement sur un métier traditionnel selon des gestes précis et maîtrisés.'],
            ['Les motifs & couleurs', 'Chaque motif et chaque couleur traduisent une histoire, une tradition, une identité.'],
            ['Les finitions', 'Les finitions sont réalisées avec soin pour garantir la qualité et la beauté de chaque pièce.'],
        ]);
        $stepsAr = $steps([
            ['المادة الأولية', 'يُنتقى الصوف الطبيعي بعناية لجودته ومتانته.'],
            ['الصباغة الطبيعية', 'تُصبغ الخيوط بأصباغ طبيعية للحصول على ألوان أصيلة ودائمة.'],
            ['النسج اليدوي', 'تُنسج الزربية يدويًا على منوال تقليدي وفق حركات دقيقة ومتقنة.'],
            ['الزخارف والألوان', 'كل زخرفة وكل لون يحكيان قصة وتقليدًا وهوية.'],
            ['اللمسات الأخيرة', 'تُنجز اللمسات الأخيرة بعناية لضمان جودة وجمال كل قطعة.'],
        ]);

        $frBejaad = [
            'loc' => 'Province de Khouribga · Maroc', 'eyebrow' => 'Territoire', 'title' => 'Bejaâd',
            'sub' => 'Le territoire du tapis Boujaâd',
            'desc' => 'Une tradition artisanale au croisement du patrimoine et de la création.',
            'scroll' => 'Découvrir',
            's1_kicker' => 'Histoire du territoire', 's1_h2' => 'Une ville de savoir et de transmission',
            's1_p1' => "Située dans la province de Khouribga, Bejaâd est une ville historique reconnue pour son héritage culturel, spirituel et artisanal. Fondée autour de grandes zaouïas et de centres de savoir, elle a longtemps joué un rôle important dans les échanges commerciaux et culturels entre les différentes régions du Maroc.",
            's1_p2' => "Au fil du temps, Bejaâd a développé une identité singulière fondée sur la transmission des savoirs, la vie communautaire et les métiers artisanaux. Les activités liées à l'élevage, à l'agriculture et au travail de la laine ont profondément marqué l'histoire économique et sociale du territoire.",
            's1_p3' => "Parmi les savoir-faire les plus représentatifs de la région figure le tapis Boujaâd, reconnu pour ses couleurs vibrantes, ses motifs spontanés et son authenticité. Véritable expression de la créativité des artisanes locales, il constitue aujourd'hui un symbole fort du patrimoine culturel de Bejaâd.",
            's1_cap' => 'Le tapis Boujaâd, expression vibrante de la créativité des artisanes locales.',
            'sa_kicker' => "Histoire de l'artisanat", 'sa_h2' => "L'histoire de l'artisanat à Bejaâd",
            'sa_p1' => "L'artisanat à Bejaâd est l'expression d'un savoir-faire ancestral transmis de génération en génération. Il reflète l'âme du territoire, son histoire et la richesse de ses traditions.",
            'sa_p2' => "Tissé, sculpté, ciselé ou façonné, chaque objet raconte le lien profond entre l'homme, la matière et la terre. Les artisanes et artisans de Bejaâd perpétuent des gestes précis et des techniques authentiques qui donnent naissance à des créations uniques.",
            'sa_p3' => "Aujourd'hui encore, l'artisanat demeure un pilier culturel et économique essentiel pour le territoire, porteur d'identité, de fierté et d'avenir.",
            's2_kicker' => 'Savoir-faire', 's2_h2' => 'Les filières artisanales de Bejaâd',
            's2_lead' => 'Bejaâd est un territoire riche de savoir-faire ancestraux transmis de génération en génération. Découvrez les principales filières artisanales qui font la renommée du territoire.',
            'f' => $wrap(['Tapis Boujaâd', 'Broderie traditionnelle', 'Travail du cuir', 'Poterie artisanale', 'Vannerie', "Produits issus de l'élevage", 'Artisanat décoratif']),
            'f_tag' => 'Accompagné par Twiza',
            'fc_link' => 'Découvrir cette filière',
            'fc' => [
                ['t' => 'Le tapis de Bejaâd', 'd' => "Symbole du territoire, le tapis de Bejaâd est tissé à la main avec des motifs ancestraux et une laine de qualité exceptionnelle.", 'u' => ''],
                ['t' => 'La poterie', 'd' => "Des pièces façonnées et décorées à la main, héritées d'un savoir-faire authentique qui allie utilité, esthétique et tradition.", 'u' => ''],
                ['t' => 'Le travail du métal', 'd' => "Cuivre, laiton, fer forgé… des créations ciselées et gravées qui témoignent d'un art raffiné et d'un savoir-faire transmis depuis des siècles.", 'u' => ''],
                ['t' => 'Matières naturelles', 'd' => "La laine, le bois, le palmier et d'autres matières locales sont transformés avec respect et créativité pour donner vie à des pièces uniques.", 'u' => ''],
            ],
            'fb_p1' => "Chaque filière incarne l'identité de Bejaâd et la passion de ses artisans.",
            'fb_p2' => 'En choisissant ces créations, vous soutenez un savoir-faire vivant et durable.',
            'fb_btn' => 'Découvrir toutes les filières', 'fb_url' => '',
            's3_kicker' => 'La filière accompagnée par Twiza', 's3_h2' => 'Le tapis Boujaâd', 's3_badge' => 'Filière accompagnée',
            's3_p1' => "À Bejaâd, Twiza accompagne la filière du tapis Boujaâd, l'un des savoir-faire les plus emblématiques du territoire.",
            's3_p2' => "Tissé à la main selon des techniques transmises depuis plusieurs générations, le tapis Boujaâd se distingue par sa richesse créative, ses couleurs expressives et son caractère unique.",
            's3_p3' => "À travers cette démarche, Twiza contribue à préserver un patrimoine artisanal exceptionnel, à renforcer les capacités des artisanes et à créer de nouvelles perspectives économiques pour les communautés locales.",
            's3_quote' => "Chaque pièce raconte une histoire et reflète l'identité culturelle de celles qui la fabriquent.",
            's3b_h2' => "Les étapes de création d'un tapis Boujaâd", 'st' => $stepsFr,
            's3c_h2' => 'Découvrez nos tapis Boujaâd', 's3c_p' => 'Des pièces uniques disponibles sur la marketplace TWIZA.', 's3c_btn' => 'Voir les produits', 's3c_url' => '',
            's4_kicker' => 'Impact territorial', 's4_h2' => 'Préserver, transmettre, créer de la valeur',
            'imp' => $imp([['Préserver', "Sauvegarde d'un patrimoine textile unique."], ['Transmettre', 'Transmission des savoir-faire aux nouvelles générations.'], ['Créer de la valeur', "Développement d'opportunités économiques durables pour les artisanes."]]),
            's5_kicker' => 'Collections', 's5_h2' => 'Les produits',
            'g' => $wrap(['Tapis Boujaâd traditionnel', 'Tapis Boujaâd contemporain', 'Pièces uniques', 'Collections signatures']),
            'cta_line' => 'Un patrimoine textile unique, façonné main au cœur de Bejaâd.', 'cta_btn' => 'Découvrir le savoir-faire',
        ];

        $frKhemisset = [
            'loc' => 'Pays Zemmour · Maroc', 'eyebrow' => 'Territoire', 'title' => 'Khémisset',
            'sub' => 'Le territoire du tapis Zemmour',
            'desc' => 'Au cœur du pays Zemmour, un savoir-faire ancestral transmis de génération en génération.',
            'scroll' => 'Découvrir',
            's1_kicker' => 'Histoire du territoire', 's1_h2' => 'Un héritage amazigh vivant',
            's1_p1' => "Khémisset est l'un des territoires historiques du pays Zemmour, situé entre Rabat et Meknès. Depuis des siècles, cette région constitue un espace de rencontre entre les communautés amazighes, les activités agricoles et les échanges commerciaux qui ont façonné son identité.",
            's1_p2' => "Le territoire s'est développé autour de l'agriculture, de l'élevage et de l'artisanat, activités qui ont longtemps constitué le cœur de son économie. Parmi les savoir-faire transmis de génération en génération, le travail de la laine occupe une place centrale dans la vie des familles et des communautés rurales.",
            's1_p3' => "Aujourd'hui encore, Khémisset est reconnue pour son riche patrimoine artisanal, notamment à travers le tapis Zemmour, véritable symbole de l'identité culturelle du territoire. Les artisanes perpétuent des techniques ancestrales de tissage qui racontent l'histoire, les traditions et les symboles du pays Zemmour.",
            's1_cap' => 'Le travail de la laine, geste fondateur des communautés du pays Zemmour.',
            's2_kicker' => 'Savoir-faire', 's2_h2' => 'Les filières du territoire',
            's2_lead' => 'Huit savoir-faire qui font vivre Khémisset, de la laine à la terre.',
            'f' => $wrap(['Tissage de laine', 'Tapis Zemmour', 'Broderie traditionnelle', 'Couture artisanale', 'Travail du bois', 'Poterie', 'Vannerie', 'Produits du terroir']),
            'f_tag' => 'Accompagné par Twiza',
            's3_kicker' => 'La filière accompagnée par Twiza', 's3_h2' => 'Le tapis Zemmour', 's3_badge' => 'Filière accompagnée',
            's3_p1' => "Parmi les différentes filières artisanales du territoire, Twiza accompagne le développement du tapis Zemmour, un savoir-faire emblématique profondément ancré dans l'histoire de Khémisset.",
            's3_p2' => "Réalisé à la main à partir de laine locale, le tapis Zemmour est l'expression d'un patrimoine vivant transmis par les artisanes du territoire.",
            's3_p3' => "À travers cette filière, Twiza contribue à préserver ce savoir-faire ancestral, à soutenir les artisanes et à renforcer l'attractivité économique et culturelle du territoire.",
            's3_quote' => "Chaque pièce porte les motifs, les couleurs et les symboles qui racontent l'identité culturelle de la région.",
            's3b_h2' => "Les étapes de création d'un tapis Zemmour", 'st' => $stepsFr,
            's3c_h2' => 'Découvrez nos tapis Zemmour', 's3c_p' => 'Des pièces uniques disponibles sur la marketplace TWIZA.', 's3c_btn' => 'Voir les produits', 's3c_url' => '',
            's4_kicker' => 'Impact territorial', 's4_h2' => 'Préserver, valoriser, développer',
            'imp' => $imp([['Préserver', 'Préservation des techniques traditionnelles de tissage.'], ['Valoriser', 'Promotion du patrimoine artisanal local.'], ['Développer', "Création d'opportunités économiques durables pour les artisanes."]]),
            's5_kicker' => 'Collections', 's5_h2' => 'Les produits',
            'g' => $wrap(['Tapis Zemmour traditionnel', 'Tapis Zemmour contemporain', "Pièces d'exception", 'Collections artisanales']),
            'cta_line' => 'Un patrimoine vivant, façonné main au cœur du pays Zemmour.', 'cta_btn' => 'Découvrir le savoir-faire',
        ];

        $arBejaad = [
            'loc' => 'إقليم خريبكة · المغرب', 'eyebrow' => 'منطقة', 'title' => 'بجعد',
            'sub' => 'أرض زربية بوجعد',
            'desc' => 'تقليدٌ حرفيٌّ يلتقي فيه التراث بالإبداع.',
            'scroll' => 'اكتشف',
            's1_kicker' => 'تاريخ المنطقة', 's1_h2' => 'مدينةُ علمٍ ونقلِ معرفة',
            's1_p1' => 'تقع بجعد بإقليم خريبكة، وهي مدينةٌ تاريخية معروفة بإرثها الثقافي والروحي والحرفي. تأسّست حول زواياها الكبرى ومراكز العلم، ولعبت طويلاً دورًا مهمًّا في المبادلات التجارية والثقافية بين مختلف جهات المغرب.',
            's1_p2' => 'ومع مرور الزمن، طوّرت بجعد هويةً متفرّدة قائمة على نقل المعارف والحياة المجتمعية والحِرف التقليدية. وقد طبعت أنشطةُ تربية الماشية والفلاحة وشغل الصوف تاريخها الاقتصادي والاجتماعي بعمق.',
            's1_p3' => 'ومن أبرز المهارات الممثّلة للمنطقة زربية بوجعد، المعروفة بألوانها الزاهية ونقوشها العفوية وأصالتها. وهي تعبيرٌ حقيقي عن إبداع الحرفيات المحليات، وتشكّل اليوم رمزًا قويًّا للتراث الثقافي لبجعد.',
            's1_cap' => 'زربية بوجعد، تعبيرٌ نابضٌ عن إبداع الحرفيات المحليات.',
            'sa_kicker' => 'تاريخ الصناعة التقليدية', 'sa_h2' => 'تاريخ الصناعة التقليدية ببجعد',
            'sa_p1' => 'تُعدّ الصناعة التقليدية ببجعد تعبيرًا عن مهارةٍ عريقة تتوارثها الأجيال، تعكس روح المنطقة وتاريخها وغنى تقاليدها.',
            'sa_p2' => 'نسجًا أو نحتًا أو نقشًا أو تشكيلًا، تحكي كل قطعةٍ عن الصلة العميقة بين الإنسان والمادة والأرض. يواصل حرفيّو وحرفيات بجعد إحياء حركاتٍ دقيقة وتقنياتٍ أصيلة تُنتج أعمالًا فريدة.',
            'sa_p3' => 'وما تزال الصناعة التقليدية إلى اليوم ركيزةً ثقافية واقتصادية أساسية للمنطقة، حاملةً للهوية والفخر والمستقبل.',
            's2_kicker' => 'مهارات', 's2_h2' => 'الحرف التقليدية ببجعد',
            's2_lead' => 'بجعد منطقةٌ غنيةٌ بمهاراتٍ عريقة تتوارثها الأجيال. اكتشف أبرز الحرف التقليدية التي تصنع شهرة المنطقة.',
            'f' => $wrap(['زربية بوجعد', 'التطريز التقليدي', 'صناعة الجلد', 'الفخار التقليدي', 'صناعة الخوص', 'منتجات تربية الماشية', 'الصناعة التزيينية']),
            'f_tag' => 'مواكَب من تويزا',
            'fc_link' => 'اكتشف هذه الحرفة',
            'fc' => [
                ['t' => 'زربية بوجعد', 'd' => 'رمز المنطقة، تُنسج زربية بوجعد يدويًا بزخارف عريقة وصوفٍ ذي جودة استثنائية.', 'u' => ''],
                ['t' => 'الفخار', 'd' => 'قطعٌ مُشكّلة ومُزخرفة يدويًا، موروثةٌ عن مهارةٍ أصيلة تجمع بين المنفعة والجمال والتقاليد.', 'u' => ''],
                ['t' => 'شغل المعدن', 'd' => 'نحاسٌ وصُفرٌ وحديدٌ مطروق… إبداعاتٌ منقوشة ومحفورة تشهد على فنٍّ راقٍ ومهارةٍ متوارثة منذ قرون.', 'u' => ''],
                ['t' => 'المواد الطبيعية', 'd' => 'الصوف والخشب والدوم وغيرها من المواد المحلية تُحوَّل باحترامٍ وإبداع لتمنح الحياة لقطعٍ فريدة.', 'u' => ''],
            ],
            'fb_p1' => 'كل حرفةٍ تجسّد هوية بجعد وشغف حرفييها.',
            'fb_p2' => 'باختيارك هذه الإبداعات، تدعم مهارةً حيّةً ومستدامة.',
            'fb_btn' => 'اكتشف جميع الحرف', 'fb_url' => '',
            's3_kicker' => 'الحرفة التي تواكبها تويزا', 's3_h2' => 'زربية بوجعد', 's3_badge' => 'حرفة مواكَبة',
            's3_p1' => 'في بجعد، تواكب تويزا حرفة زربية بوجعد، إحدى أكثر المهارات رمزيةً في المنطقة.',
            's3_p2' => 'تُنسج يدويًا وفق تقنياتٍ متوارثة منذ أجيال، وتتميّز زربية بوجعد بغناها الإبداعي وألوانها المعبّرة وطابعها الفريد.',
            's3_p3' => 'من خلال هذه المقاربة، تساهم تويزا في صون تراثٍ حرفيٍّ استثنائي، وتعزيز قدرات الحرفيات، وخلق آفاقٍ اقتصادية جديدة للمجتمعات المحلية.',
            's3_quote' => 'كل قطعةٍ تحكي حكاية وتعكس الهوية الثقافية لصانعاتها.',
            's3b_h2' => 'مراحل صناعة زربية بوجعد', 'st' => $stepsAr,
            's3c_h2' => 'اكتشف زرابي بوجعد', 's3c_p' => 'قطعٌ فريدة متوفّرة على منصة تويزا.', 's3c_btn' => 'عرض المنتجات', 's3c_url' => '',
            's4_kicker' => 'الأثر الترابي', 's4_h2' => 'الصون، النقل، خلق القيمة',
            'imp' => $imp([['الصون', 'صون تراثٍ نسيجيٍّ فريد.'], ['النقل', 'نقل المهارات إلى الأجيال الجديدة.'], ['خلق القيمة', 'تنمية فرصٍ اقتصادية مستدامة للحرفيات.']]),
            's5_kicker' => 'تشكيلات', 's5_h2' => 'المنتجات',
            'g' => $wrap(['زربية بوجعد تقليدية', 'زربية بوجعد معاصرة', 'قطعٌ فريدة', 'تشكيلات مميّزة']),
            'cta_line' => 'تراثٌ نسيجيٌّ فريد، يُصنع باليد في قلب بجعد.', 'cta_btn' => 'اكتشف المهارة',
        ];

        $arKhemisset = [
            'loc' => 'بلاد زمّور · المغرب', 'eyebrow' => 'منطقة', 'title' => 'الخميسات',
            'sub' => 'أرض زربية زمّور',
            'desc' => 'في قلب بلاد زمّور، مهارةٌ عريقة تتوارثها الأجيال.',
            'scroll' => 'اكتشف',
            's1_kicker' => 'تاريخ المنطقة', 's1_h2' => 'إرثٌ أمازيغيٌّ حيّ',
            's1_p1' => 'الخميسات إحدى المناطق التاريخية لبلاد زمّور، تقع بين الرباط ومكناس. منذ قرون، تشكّل هذه الجهة فضاءً للقاء بين القبائل الأمازيغية والأنشطة الفلاحية والمبادلات التجارية التي صاغت هويتها.',
            's1_p2' => 'تطوّرت المنطقة حول الفلاحة وتربية الماشية والصناعة التقليدية، وهي أنشطة شكّلت طويلاً قلب اقتصادها. ومن بين المهارات المتوارثة جيلاً عن جيل، يحتل شغل الصوف مكانةً مركزية في حياة العائلات والمجتمعات القروية.',
            's1_p3' => 'وما تزال الخميسات إلى اليوم معروفةً بتراثها الحرفي الغني، خاصةً عبر زربية زمّور، رمزِ الهوية الثقافية للمنطقة. تواصل النساء الحرفيات إحياء تقنيات النسج العريقة التي تروي تاريخ بلاد زمّور وتقاليدها ورموزها.',
            's1_cap' => 'شغل الصوف، الحركة المؤسِّسة لمجتمعات بلاد زمّور.',
            's2_kicker' => 'مهارات', 's2_h2' => 'حِرَف المنطقة',
            's2_lead' => 'ثماني مهارات تُحيي الخميسات، من الصوف إلى الطين.',
            'f' => $wrap(['نسج الصوف', 'زربية زمّور', 'التطريز التقليدي', 'الخياطة الحرفية', 'صناعة الخشب', 'الفخار', 'صناعة الخوص', 'منتجات الأرض']),
            'f_tag' => 'مواكَب من تويزا',
            's3_kicker' => 'الحرفة التي تواكبها تويزا', 's3_h2' => 'زربية زمّور', 's3_badge' => 'حرفة مواكَبة',
            's3_p1' => 'من بين مختلف الحرف التقليدية بالمنطقة، تواكب تويزا تطوير زربية زمّور، وهي مهارةٌ رمزية ضاربة في تاريخ الخميسات.',
            's3_p2' => 'تُنسج زربية زمّور يدويًا من صوفٍ محلي، وهي تعبيرٌ عن تراثٍ حيّ تتوارثه حرفيات المنطقة.',
            's3_p3' => 'من خلال هذه الحرفة، تساهم تويزا في صون هذه المهارة العريقة، ودعم الحرفيات، وتعزيز الجاذبية الاقتصادية والثقافية للمنطقة.',
            's3_quote' => 'كل قطعةٍ تحمل الزخارف والألوان والرموز التي تروي الهوية الثقافية للمنطقة.',
            's3b_h2' => 'مراحل صناعة زربية زمّور', 'st' => $stepsAr,
            's3c_h2' => 'اكتشف زرابي زمّور', 's3c_p' => 'قطعٌ فريدة متوفّرة على منصة تويزا.', 's3c_btn' => 'عرض المنتجات', 's3c_url' => '',
            's4_kicker' => 'الأثر الترابي', 's4_h2' => 'الصون، التثمين، التنمية',
            'imp' => $imp([['الصون', 'صون تقنيات النسج التقليدية.'], ['التثمين', 'التعريف بالتراث الحرفي المحلي وتثمينه.'], ['التنمية', 'خلق فرصٍ اقتصادية مستدامة للحرفيات.']]),
            's5_kicker' => 'تشكيلات', 's5_h2' => 'المنتجات',
            'g' => $wrap(['زربية زمّور تقليدية', 'زربية زمّور معاصرة', 'قطعٌ استثنائية', 'تشكيلات حرفية']),
            'cta_line' => 'تراثٌ حيّ، يُصنع باليد في قلب بلاد زمّور.', 'cta_btn' => 'اكتشف المهارة',
        ];

        return [
            'fr' => ['bejaad' => $frBejaad, 'khemisset' => $frKhemisset],
            'ar' => ['bejaad' => $arBejaad, 'khemisset' => $arKhemisset],
        ];
    }

    /** Internal object-shaped values (defaults ⊕ stored) for a language — used by the BO form. */
    private function getTerritoireStored($idLang, $terr)
    {
        $iso = $this->isoOf($idLang);
        $data = $this->terrDefaultsInternal($iso, $terr);

        $raw = Configuration::get($this->terrTextKey($terr), (int) $idLang);
        if ($raw) {
            $decoded = base64_decode($raw, true);
            $stored = $decoded ? json_decode($decoded, true) : null;
            if (is_array($stored)) {
                $stored = $this->pruneEmpty($stored);
                $data = array_replace_recursive($data, $stored);
            }
        }
        return $data;
    }

    /** Flat, front-ready content (text + resolved image URLs) for territoire.tpl. */
    public function getTerritoireContent($idLang, $terr)
    {
        $iso = $this->isoOf($idLang);
        $data = $this->getTerritoireStored($idLang, $terr);

        // arrays: object shape → flat shape the template expects
        $out = $data;
        $out['f'] = [];
        if (!empty($data['f']) && is_array($data['f'])) {
            foreach ($data['f'] as $row) { $out['f'][] = isset($row['v']) ? $row['v'] : ''; }
        }
        $out['g'] = [];
        if (!empty($data['g']) && is_array($data['g'])) {
            foreach ($data['g'] as $row) { $out['g'][] = isset($row['v']) ? $row['v'] : ''; }
        }
        $out['imp'] = [];
        if (!empty($data['imp']) && is_array($data['imp'])) {
            foreach ($data['imp'] as $row) {
                $out['imp'][] = [isset($row['t']) ? $row['t'] : '', isset($row['d']) ? $row['d'] : ''];
            }
        }
        // création steps: keep object shape {t,d} (template reads $T.st[i].t)
        $out['st'] = [];
        if (!empty($data['st']) && is_array($data['st'])) {
            foreach ($data['st'] as $row) {
                $out['st'][] = ['t' => isset($row['t']) ? $row['t'] : '', 'd' => isset($row['d']) ? $row['d'] : ''];
            }
        }
        // filière cards (Bejaâd): keep object shape {t,d,u} (template reads $T.fc[i].t)
        $out['fc'] = [];
        if (!empty($data['fc']) && is_array($data['fc'])) {
            foreach ($data['fc'] as $row) {
                $out['fc'][] = ['t' => isset($row['t']) ? $row['t'] : '', 'd' => isset($row['d']) ? $row['d'] : '', 'u' => isset($row['u']) ? $row['u'] : ''];
            }
        }

        // images
        $sub = 'terr_' . $terr;
        $imgMap = json_decode(Configuration::get($this->terrImgKey($terr)), true) ?: [];
        $slots = self::TERR_IMG_SLOTS[$terr];
        $out['hero_img'] = $this->resolveImg($sub, 'hero', $slots['hero'], $imgMap, $iso);
        $out['fig_img']  = $this->resolveImg($sub, 'fig', $slots['fig'], $imgMap, $iso);
        $out['feat_img'] = $this->resolveImg($sub, 'feat', $slots['feat'], $imgMap, $iso);
        // Bejaâd-only image slots (histoire de l'artisanat + 4 filière cards)
        if (isset($slots['arth'])) {
            $out['arth_img'] = $this->resolveImg($sub, 'arth', $slots['arth'], $imgMap, $iso);
        }
        if (isset($slots['fc0'])) {
            $out['fc_img'] = [
                $this->resolveImg($sub, 'fc0', $slots['fc0'], $imgMap, $iso),
                $this->resolveImg($sub, 'fc1', $slots['fc1'], $imgMap, $iso),
                $this->resolveImg($sub, 'fc2', $slots['fc2'], $imgMap, $iso),
                $this->resolveImg($sub, 'fc3', $slots['fc3'], $imgMap, $iso),
            ];
        }
        // Khémisset "Les filières du territoire" icon-card photos (fil0..fil7).
        if (isset($slots['fil0'])) {
            $out['fil_img'] = [];
            for ($i = 0; $i < 8; $i++) {
                $out['fil_img'][] = $this->resolveImg($sub, 'fil' . $i, $slots['fil' . $i], $imgMap, $iso);
            }
        }
        $out['step_img'] = [
            $this->resolveImg($sub, 'step0', $slots['step0'], $imgMap, $iso),
            $this->resolveImg($sub, 'step1', $slots['step1'], $imgMap, $iso),
            $this->resolveImg($sub, 'step2', $slots['step2'], $imgMap, $iso),
            $this->resolveImg($sub, 'step3', $slots['step3'], $imgMap, $iso),
            $this->resolveImg($sub, 'step4', $slots['step4'], $imgMap, $iso),
        ];
        $out['banner_img'] = $this->resolveImg($sub, 's3c', $slots['s3c'], $imgMap, $iso);
        $out['gal_img'] = [
            $this->resolveImg($sub, 'gal0', $slots['gal0'], $imgMap, $iso),
            $this->resolveImg($sub, 'gal1', $slots['gal1'], $imgMap, $iso),
            $this->resolveImg($sub, 'gal2', $slots['gal2'], $imgMap, $iso),
            $this->resolveImg($sub, 'gal3', $slots['gal3'], $imgMap, $iso),
        ];
        return $out;
    }

    /** Resolve one image slot → uploaded file URL if present, else the theme default. */
    /**
     * Key under which an image map holds the variant of $slot drawn for $iso.
     *
     * One slot is normally one picture for every language, which is right for a
     * photograph and wrong for artwork whose labels are painted into the pixels:
     * that only reads in the language it was drawn in. Such a slot carries
     * `slot__fr` / `slot__ar` beside the shared `slot`, and the front picks the
     * one matching the page. A language with no variant falls back to the shared
     * upload and then to the theme file, so supplying the French artwork alone
     * leaves the Arabic page exactly as it was.
     */
    private function imgVariantKey($slot, $iso)
    {
        return $slot . '__' . $iso;
    }

    /**
     * The theme's own twin of $file for $iso — `name-ar.webp` sitting beside
     * `name.webp` — or $file itself when that twin has not been drawn yet.
     *
     * This is the same idea as imgVariantKey() one level down: it lets a slot's
     * DEFAULT be translated by dropping a second file into the theme, with no
     * upload and no configuration record.
     */
    private function themeImgTwin($file, $iso)
    {
        if ($file === '' || $iso === '') {
            return $file;
        }
        $dot = strrpos($file, '.');
        if ($dot === false) {
            return $file;
        }
        $twin = substr($file, 0, $dot) . '-' . $iso . substr($file, $dot);

        return file_exists(_PS_ALL_THEMES_DIR_ . 'twiza/assets/img/twiza/' . $twin) ? $twin : $file;
    }

    /**
     * URL of $slot's picture for $iso: its language variant, else the shared
     * upload, else the theme file (itself twinned when a twin exists).
     *
     * $iso defaults to the context language, which is right on the front and is
     * the employee's language in the back office — the tab renders every variant
     * separately, so the shared preview only has to show something sensible.
     * A slot declared with an empty default resolves to '' rather than to the
     * image directory, so a template can test it.
     */
    /**
     * The home hero goes FULL FRAME — the photo under the whole hero, a dark
     * veil from the text side, the text in white — only when every slide can
     * fill a landscape frame sharply: wider than tall by at least 1.3, and at
     * least HERO_FULL_MIN_WIDTH pixels wide. The owner chose that look on
     * 2026-10-12 « after uploading landscape photos »; the three slides then
     * were portrait (896×1194, 1200×1600, 1080×1350), and stretched across a
     * 1440×787 frame they blurred and lost two thirds of their height. So it
     * switches itself on with the photos, and the « Accueil » tab says why it
     * is not on yet.
     *
     * @return array{on: bool, slides: array<string, array{w: int, h: int, fits: bool}>}
     */
    const HERO_FULL_MIN_WIDTH = 1920;

    public function heroFullFrame($iso)
    {
        $imgMap = json_decode((string) Configuration::get('TWIZA_HOME_IMG'), true) ?: [];
        $dir = _PS_MODULE_DIR_ . $this->name . '/uploads/home/';
        $out = ['on' => true, 'slides' => []];

        foreach (['hero1', 'hero2', 'hero3'] as $slot) {
            $path = '';
            foreach ([$this->imgVariantKey($slot, $iso), $slot] as $key) {
                if (!empty($imgMap[$key]) && file_exists($dir . $imgMap[$key])) {
                    $path = $dir . $imgMap[$key];
                    break;
                }
            }
            if ($path === '') {
                $path = _PS_ALL_THEMES_DIR_ . 'twiza/assets/img/twiza/' . $this->themeImgTwin(self::HOME_IMG_SLOTS[$slot], $iso);
            }
            $size = is_file($path) ? @getimagesize($path) : false;
            $w = $size ? (int) $size[0] : 0;
            $h = $size ? (int) $size[1] : 0;
            $fits = $w >= self::HERO_FULL_MIN_WIDTH && $h > 0 && $w >= $h * 1.3;
            $out['slides'][$slot] = ['w' => $w, 'h' => $h, 'fits' => $fits];
            $out['on'] = $out['on'] && $fits;
        }

        return $out;
    }

    private function resolveImg($sub, $slot, $default, $imgMap, $iso = null)
    {
        if ($iso === null) {
            $iso = $this->context->language ? $this->context->language->iso_code : 'fr';
        }
        $dir = _PS_MODULE_DIR_ . $this->name . '/uploads/' . $sub . '/';
        foreach ([$this->imgVariantKey($slot, $iso), $slot] as $key) {
            if (!empty($imgMap[$key]) && file_exists($dir . $imgMap[$key])) {
                return $this->moduleUploadsUrl($sub) . $imgMap[$key];
            }
        }
        if ($default === '') {
            return '';
        }

        return $this->themeImgUrl() . $this->themeImgTwin($default, $iso);
    }

    /**
     * Apply one image group's uploads and reset checkboxes to $imgMap.
     *
     * Every save routine used to carry its own copy of this loop. It now also
     * walks the per-language variants of each slot (see imgVariantKey), which is
     * what lets `reset_part` and `reset_part__fr` both work from the same form —
     * before, a variant could be neither replaced nor removed from the tab.
     */
    private function applyImgUploads($sub, array $slots, array $imgMap, array &$errors)
    {
        $this->ensureUploadDir($sub);
        $dir = _PS_MODULE_DIR_ . $this->name . '/uploads/' . $sub . '/';

        $keys = [];
        foreach ($slots as $slot) {
            $keys[] = $slot;
            foreach (Language::getLanguages(true) as $l) {
                $keys[] = $this->imgVariantKey($slot, $l['iso_code']);
            }
        }

        foreach ($keys as $key) {
            $field = 'img_' . $key;
            if (!empty($_FILES[$field]['name']) && empty($_FILES[$field]['error'])) {
                $err = ImageManager::validateUpload($_FILES[$field], 4 * 1024 * 1024);
                if ($err) {
                    $errors[] = $key . ': ' . $err;
                    continue;
                }
                $ext = strtolower(pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION));
                $ext = in_array($ext, ['jpg', 'jpeg', 'png', 'webp']) ? $ext : 'jpg';
                $filename = $key . '-' . time() . '.' . $ext;
                if (move_uploaded_file($_FILES[$field]['tmp_name'], $dir . $filename)) {
                    $this->dropImgFile($dir, $imgMap, $key);
                    $imgMap[$key] = $filename;
                } else {
                    $errors[] = $key . ': ' . $this->l('upload failed');
                }
            }
            if (Tools::getValue('reset_' . $key)) {
                $this->dropImgFile($dir, $imgMap, $key);
                unset($imgMap[$key]);
            }
        }

        return $imgMap;
    }

    /** Delete the file $imgMap[$key] points at, if it is still there. */
    private function dropImgFile($dir, array $imgMap, $key)
    {
        if (!empty($imgMap[$key]) && file_exists($dir . $imgMap[$key])) {
            @unlink($dir . $imgMap[$key]);
        }
    }

    /**
     * One image field for the back office: the shared slot, plus an upload row
     * per language so a French-only artwork can be seen, replaced and removed
     * from the tab it belongs to rather than only from code.
     *
     * $url overrides the shared preview for the tabs that already resolved it.
     */
    private function boImageField($sub, $slot, $label, $default, $imgMap, $url = null)
    {
        $dir = _PS_MODULE_DIR_ . $this->name . '/uploads/' . $sub . '/';
        $variants = [];
        $any = false;
        foreach (Language::getLanguages(true) as $l) {
            $key = $this->imgVariantKey($slot, $l['iso_code']);
            $has = !empty($imgMap[$key]) && file_exists($dir . $imgMap[$key]);
            $any = $any || $has;
            $variants[] = [
                'key' => $key,
                'iso' => $l['iso_code'],
                'name' => $l['name'],
                'url' => $has ? $this->moduleUploadsUrl($sub) . $imgMap[$key] : '',
            ];
        }

        return [
            'slot' => $slot,
            'label' => $label,
            'url' => $url === null ? $this->resolveImg($sub, $slot, $default, $imgMap) : $url,
            'variants' => $variants,
            'has_variant' => $any,
        ];
    }

    private function saveTerritoire($terr)
    {
        $langs = Language::getLanguages(true);
        $post = Tools::getValue('m');
        if (!is_array($post)) {
            $post = [];
        }
        $scalarKeys = $this->terrScalarKeys();
        $repeatables = $this->terrRepeatables();

        $values = [];
        foreach ($langs as $l) {
            $id = (int) $l['id_lang'];
            $rec = [];
            foreach ($scalarKeys as $k) {
                $rec[$k] = isset($post[$k][$id]) ? trim($post[$k][$id]) : '';
            }
            foreach ($repeatables as $grp => $cols) {
                $rec[$grp] = [];
                $rows = isset($post[$grp]) && is_array($post[$grp]) ? $post[$grp] : [];
                foreach ($rows as $row) {
                    $r = [];
                    foreach ($cols as $c) {
                        $r[$c] = isset($row[$c][$id]) ? trim($row[$c][$id]) : '';
                    }
                    $rec[$grp][] = $r;
                }
            }
            $values[$id] = base64_encode(json_encode($rec, JSON_UNESCAPED_UNICODE));
        }
        Configuration::updateValue($this->terrTextKey($terr), $values);

        // images
        $sub = 'terr_' . $terr;
        $imgMap = json_decode(Configuration::get($this->terrImgKey($terr)), true) ?: [];
        $errors = [];
        $imgMap = $this->applyImgUploads($sub, array_keys(self::TERR_IMG_SLOTS[$terr]), $imgMap, $errors);
        Configuration::updateValue($this->terrImgKey($terr), json_encode($imgMap, JSON_UNESCAPED_UNICODE));

        if ($errors) {
            return $this->displayError(implode('<br>', $errors));
        }
        $name = ($terr === 'khemisset') ? 'Khémisset' : 'Bejaâd';
        return $this->displayConfirmation($this->l('Contenu du territoire enregistré :') . ' ' . $name);
    }

    private function renderTerritoireForm($terr)
    {
        $langs = Language::getLanguages(true);
        $perLang = [];
        foreach ($langs as $l) {
            $perLang[(int) $l['id_lang']] = $this->getTerritoireStored((int) $l['id_lang'], $terr);
        }

        $groups = $this->terrFormGroups($terr);
        $imgMeta = $this->terrImageMeta();
        $sub = 'terr_' . $terr;
        $imgMap = json_decode(Configuration::get($this->terrImgKey($terr)), true) ?: [];
        $slots = self::TERR_IMG_SLOTS[$terr];

        foreach ($groups as &$g) {
            $imgs = [];
            foreach ($g['images'] as $slot) {
                $imgs[] = $this->boImageField($sub, $slot, isset($imgMeta[$slot]) ? $imgMeta[$slot] : $slot, isset($slots[$slot]) ? $slots[$slot] : '', $imgMap);
            }
            $g['images'] = $imgs;
        }
        unset($g);

        $cmsId = $this->mapId($terr);
        $name = ($terr === 'khemisset') ? 'Khémisset' : 'Bejaâd';

        $this->context->smarty->assign([
            'tw_action' => $this->configureBaseUrl() . '&tw_page=terr_' . $terr,
            'tw_langs' => $langs,
            'tw_ref_lang' => (int) $langs[0]['id_lang'],
            'tw_groups' => $groups,
            'tw_values' => $perLang,
            'tw_page_url' => $this->context->link->getCMSLink($cmsId),
            'tw_panel_title' => $this->l('Territoire') . ' — ' . $name,
            'tw_submit_name' => 'submitTwizaTerr',
            'tw_terr' => $terr,
        ]);

        return $this->display(__FILE__, 'views/templates/admin/configure.tpl');
    }

    /* =====================================================================
       HOMEPAGE (index.tpl — not a CMS page; hook keyed on the index controller)
       steps/values are already object-shaped in the template, so no flat
       conversion is needed. Coopérative cards stay owned by CooperativeMaker;
       we only pass their static fallback through so the hook keeps working.
       ===================================================================== */

    private function homeScalarKeys()
    {
        return [
            // hero_cta2 is no longer rendered (the hero shows the shop CTA and
            // hero_cta1); the key stays so older stored content is left alone.
            'hero_eyebrow', 'hero_h1', 'hero_sub', 'hero_cta1', 'hero_cta2', 'hero_cta_shop',
            're_t1', 're_d1', 're_t2', 're_d2', 're_t3', 're_d3',
            // the four homepage figures, plus n_filieres, which only the
            // Territoires hub (CMS 14) prints — they live together so the two
            // pages can never quote different numbers
            'n_coops', 'n_artisans', 'n_territoires', 'n_products', 'n_filieres',
            'trust1', 'trust2', 'trust3', 'badge_t', 'badge_d',
            'model_eyebrow', 'model_title', 'model_desc', 'model_link', 'model_cta_shop',
            'hub_eyebrow', 'hub_h2', 'hub_p1', 'hub_p2', 'hub_p3', 'hub_cta', 'hub_note',
            'hub_b1', 'hub_b2', 'hub_b3',
            'vs_pill', 'vs_h2', 'vs_p1', 'vs_p2', 'vs_cta', 'vs_url', 'vs_note',
            'vs_sales_lbl', 'vs_info_h', 'vs_imp_h', 'vs_imp_p',
            // uni1_*/uni2_* fed the two hand-wired univers cards, replaced by the
            // live shop_cats rail; the keys stay so stored content is untouched.
            'uni_eyebrow', 'uni_h2', 'uni1_kick', 'uni1_title', 'uni1_sub',
            'uni2_kick', 'uni2_title', 'uni2_sub', 'uni_link',
            'shop_eyebrow', 'shop_h2', 'shop_link', 'shop_card_btn',
            'sel_eyebrow', 'sel_h2', 'sel_link', 'sel_cta',
            'ban1_t', 'ban1_d', 'ban1_cta', 'ban1_url',
            'ban2_t', 'ban2_d', 'ban2_cta', 'ban2_url',
            'ban3_t', 'ban3_d', 'ban3_cta', 'ban3_url',
            'promo_eyebrow', 'promo_h2', 'promo_link', 'promo_cta',
            'best_eyebrow', 'best_h2', 'best_link', 'best_cta',
            'new_eyebrow', 'new_h2', 'new_link', 'new_cta',
            'story_eyebrow', 'story_h2', 'story_p', 'story_quote', 'story_by', 'story_role', 'story_cta',
            'coops_eyebrow', 'coops_h2', 'coops_link', 'coops_cta',
            'makers_eyebrow', 'makers_h2', 'makers_link', 'makers_cta',
            'terr_eyebrow', 'terr_h2', 'terr_region', 'terr1_name', 'terr1_sub', 'terr2_name', 'terr2_sub',
            'terr_soon', 'terr_cta', 'terr_cta_shop',
            'why_eyebrow', 'why_h2',
            'impact_p', 'impact_l1', 'impact_l2', 'impact_l3', 'impact_l4',
            'final_h2', 'final_p', 'final_cta',
        ];
    }

    private function homeRepeatables()
    {
        return [
            'steps'     => ['t', 's', 'd'],  // 6 value-chain steps (t=titre, s=sous-titre, d=description)
            'hub_nodes' => ['t', 'd'],  // 6 ecosystem-hub nodes (icon fixed per position — legacy, baked into image now)
            'values'    => ['t', 'd'],  // 4 "why TWIZA" cards
            'vsflow'    => ['t'],       // 4 "vente solidaire" flow steps (icon fixed per position)
            'vsart'     => ['n', 'c', 's'],  // 3 artisan demo cards (n=nom, c=nb ventes, s=statut)
        ];
    }

    private function homeImageMeta()
    {
        return [
            'hero1'    => $this->l('Héro — diapo 1'),
            'hero2'    => $this->l('Héro — diapo 2'),
            'hero3'    => $this->l('Héro — diapo 3'),
            'uni1'     => $this->l('Univers 1 (Textile)'),
            'uni2'     => $this->l('Univers 2 (Métal)'),
            'story'    => $this->l('Savoir-faire — photo'),
            'story_av' => $this->l('Savoir-faire — portrait'),
            'terr1'    => $this->l('Territoire 1'),
            'terr2'    => $this->l('Territoire 2'),
            'hub'      => $this->l('Écosystème — schéma « Pour les territoires »'),
            'vsart0'   => $this->l('Vente solidaire — artisan 1 (gauche)'),
            'vsart1'   => $this->l('Vente solidaire — artisan 2 (centre, mis en avant)'),
            'vsart2'   => $this->l('Vente solidaire — artisan 3 (droite)'),
        ];
    }

    private function homeFormGroups()
    {
        $text = 'text';
        $area = 'textarea';
        return [
            [
                'title' => $this->l('1 · Héro'),
                'scalars' => [
                    ['hero_eyebrow', $this->l('Surtitre'), $text],
                    ['hero_h1', $this->l('Titre principal (balise <em> autorisée)'), $area],
                    ['hero_sub', $this->l('Sous-titre'), $area],
                    ['hero_cta_shop', $this->l('Bouton principal — achat'), $text],
                    ['hero_cta1', $this->l('Bouton secondaire'), $text],
                ],
                'repeat' => [],
                'images' => ['hero1', 'hero2', 'hero3'],
            ],
            [
                'title' => $this->l('1b · Réassurance (bandeau sous le héro)'),
                'scalars' => [
                    ['re_t1', $this->l('Argument 1 — titre'), $text],
                    ['re_d1', $this->l('Argument 1 — détail'), $text],
                    ['re_t2', $this->l('Argument 2 — titre'), $text],
                    ['re_d2', $this->l('Argument 2 — détail'), $text],
                    ['re_t3', $this->l('Argument 3 — titre'), $text],
                    ['re_d3', $this->l('Argument 3 — détail'), $text],
                ],
                'repeat' => [],
                'images' => [],
            ],
            [
                'title' => $this->l('2 · Chiffres clés (héro + impact) & badge'),
                'scalars' => [
                    ['n_coops', $this->l('Nombre — coopératives'), $text],
                    ['n_artisans', $this->l('Nombre — artisans'), $text],
                    ['n_territoires', $this->l('Nombre — territoires'), $text],
                    ['n_products', $this->l('Nombre — produits'), $text],
                    ['n_filieres', $this->l('Nombre — filières (page Territoires)'), $text],
                    ['trust1', $this->l('Libellé héro 1'), $text],
                    ['trust2', $this->l('Libellé héro 2'), $text],
                    ['trust3', $this->l('Libellé héro 3'), $text],
                    ['badge_t', $this->l('Badge — titre'), $text],
                    ['badge_d', $this->l('Badge — description'), $area],
                ],
                'repeat' => [],
                'images' => [],
            ],
            [
                // « Notre modèle » is ONE section made of four bands: this
                // opening head, « vente solidaire », « pour les territoires »,
                // then the six steps. Bands 1 and 2 were removed on 2026-08-05
                // and restored the same day at the user's request.
                'title' => $this->l('3 · Notre modèle — ouverture'),
                'scalars' => [
                    ['model_eyebrow', $this->l('Surtitre'), $text],
                    ['model_title', $this->l('Titre (balise <br> autorisée)'), $area],
                    ['model_desc', $this->l('Texte'), $area],
                ],
                'repeat' => [],
                'images' => [],
            ],
            [
                'title' => $this->l('3a · Notre modèle — vente solidaire'),
                'scalars' => [
                    ['vs_pill', $this->l('Étiquette de bande'), $text],
                    ['vs_h2', $this->l('Titre'), $area],
                    ['vs_p1', $this->l('Paragraphe 1'), $area],
                    ['vs_p2', $this->l('Paragraphe 2'), $area],
                    ['vs_cta', $this->l('Bouton — libellé'), $text],
                    ['vs_url', $this->l('Bouton — lien (vide = Marketplace)'), $text],
                    ['vs_note', $this->l('Note sous le bouton'), $area],
                    ['vs_info_h', $this->l('Schéma — titre'), $text],
                    ['vs_sales_lbl', $this->l('Cartes artisans — libellé du compteur'), $text],
                    ['vs_imp_h', $this->l('Encart impact — titre'), $text],
                    ['vs_imp_p', $this->l('Encart impact — texte'), $area],
                ],
                'repeat' => [
                    ['grp' => 'vsflow', 'label' => $this->l('Schéma — étapes (4, icône fixe selon la position)'), 'cols' => [['t', $this->l('Titre'), $text]]],
                    ['grp' => 'vsart', 'label' => $this->l('Cartes artisans (3 — la 2e est mise en avant)'), 'cols' => [['n', $this->l('Nom'), $text], ['c', $this->l('Ventes'), $text], ['s', $this->l('Statut'), $text]]],
                ],
                'images' => ['vsart0', 'vsart1', 'vsart2'],
            ],
            [
                'title' => $this->l('3b · Notre modèle — pour les territoires'),
                'scalars' => [
                    ['hub_eyebrow', $this->l('Étiquette de bande'), $text],
                    ['hub_h2', $this->l('Titre'), $area],
                    ['hub_p1', $this->l('Paragraphe 1'), $area],
                    ['hub_p2', $this->l('Paragraphe 2'), $area],
                    ['hub_p3', $this->l('Paragraphe 3 (mis en valeur)'), $area],
                    ['hub_cta', $this->l('Bouton — libellé (vers la page « Notre modèle »)'), $text],
                    ['hub_note', $this->l('Note sous le bouton'), $area],
                ],
                'repeat' => [],
                'images' => ['hub'],
            ],
            [
                'title' => $this->l('3c · Notre modèle — étapes & boutons'),
                'scalars' => [
                    ['model_cta_shop', $this->l('Bouton principal — achat'), $text],
                    ['model_link', $this->l('Bouton secondaire — en savoir plus'), $text],
                ],
                'repeat' => [
                    ['grp' => 'steps', 'label' => $this->l('Étapes (6 — icône fixe selon la position)'), 'cols' => [['t', $this->l('Titre'), $text], ['s', $this->l('Sous-titre'), $text], ['d', $this->l('Description — non affichée sur l\'accueil'), $area]]],
                ],
                'images' => [],
            ],
            [
                'title' => $this->l('4 · Acheter par univers'),
                'note' => $this->l("Les univers affichés viennent du catalogue : chaque catégorie active de la Marketplace ayant au moins un produit actif. Photo et nom se modifient dans Catalogue ▸ Catégories."),
                'scalars' => [
                    ['shop_eyebrow', $this->l('Surtitre'), $text],
                    ['shop_h2', $this->l('Titre'), $text],
                    ['shop_card_btn', $this->l('Libellé bouton des cartes'), $text],
                    ['shop_link', $this->l('Libellé lien — tous les univers'), $text],
                ],
                'repeat' => [],
                'images' => [],
            ],
            [
                'title' => $this->l('5 · Sélection'),
                'scalars' => [
                    ['sel_eyebrow', $this->l('Surtitre'), $text],
                    ['sel_h2', $this->l('Titre'), $text],
                    ['sel_link', $this->l('Lien'), $text],
                    ['sel_cta', $this->l('Bouton'), $text],
                ],
                'repeat' => [],
                'images' => [],
            ],
            [
                'title' => $this->l('5a · Bannières commerciales'),
                'note' => $this->l("Trois mises en avant : une large, deux plus petites. Une bannière disparaît si son titre est vide. Lien vide → la Marketplace."),
                'scalars' => [
                    ['ban1_t', $this->l('Bannière large — titre'), $text],
                    ['ban1_d', $this->l('Bannière large — texte'), $area],
                    ['ban1_cta', $this->l('Bannière large — bouton'), $text],
                    ['ban1_url', $this->l('Bannière large — lien'), $text],
                    ['ban2_t', $this->l('Bannière 2 — titre'), $text],
                    ['ban2_d', $this->l('Bannière 2 — texte'), $area],
                    ['ban2_cta', $this->l('Bannière 2 — bouton'), $text],
                    ['ban2_url', $this->l('Bannière 2 — lien'), $text],
                    ['ban3_t', $this->l('Bannière 3 — titre'), $text],
                    ['ban3_d', $this->l('Bannière 3 — texte'), $area],
                    ['ban3_cta', $this->l('Bannière 3 — bouton'), $text],
                    ['ban3_url', $this->l('Bannière 3 — lien'), $text],
                ],
                'repeat' => [],
                'images' => ['ban1', 'ban2', 'ban3'],
            ],
            [
                'title' => $this->l('5b · Promos, meilleures ventes, nouveautés'),
                'note' => $this->l("Ces trois rayons viennent du catalogue. Chacun disparaît tant qu'il n'a rien à montrer : aujourd'hui seules les promotions ont des produits. Les meilleures ventes apparaîtront dès les premières commandes, les nouveautés dès qu'un produit entrera dans la fenêtre « nouveauté » (Préférences ▸ Produits)."),
                'scalars' => [
                    ['promo_eyebrow', $this->l('Promos — surtitre'), $text],
                    ['promo_h2', $this->l('Promos — titre'), $text],
                    ['promo_link', $this->l('Promos — lien'), $text],
                    ['promo_cta', $this->l('Promos — bouton'), $text],
                    ['best_eyebrow', $this->l('Meilleures ventes — surtitre'), $text],
                    ['best_h2', $this->l('Meilleures ventes — titre'), $text],
                    ['best_link', $this->l('Meilleures ventes — lien'), $text],
                    ['best_cta', $this->l('Meilleures ventes — bouton'), $text],
                    ['new_eyebrow', $this->l('Nouveautés — surtitre'), $text],
                    ['new_h2', $this->l('Nouveautés — titre'), $text],
                    ['new_link', $this->l('Nouveautés — lien'), $text],
                    ['new_cta', $this->l('Nouveautés — bouton'), $text],
                ],
                'repeat' => [],
                'images' => [],
            ],
            [
                'title' => $this->l('6 · Savoir-faire'),
                'scalars' => [
                    ['story_eyebrow', $this->l('Surtitre'), $text],
                    ['story_h2', $this->l('Titre'), $area],
                    ['story_p', $this->l('Texte'), $area],
                    ['story_quote', $this->l('Citation'), $area],
                    ['story_by', $this->l('Signature'), $text],
                    ['story_role', $this->l('Rôle'), $text],
                    ['story_cta', $this->l('Bouton'), $text],
                ],
                'repeat' => [],
                'images' => ['story', 'story_av'],
            ],
            [
                'title' => $this->l('7 · Acheter par coopérative & artisans (titres)'),
                'note' => $this->l('Les cartes viennent du module Coopératives (les six premières actives). Le libellé parle déjà des artisans, pour que des artisans individuels puissent rejoindre la même grille plus tard.'),
                'scalars' => [
                    ['makers_eyebrow', $this->l('Surtitre'), $text],
                    ['makers_h2', $this->l('Titre'), $text],
                    ['makers_link', $this->l('Lien'), $text],
                    ['makers_cta', $this->l('Bouton'), $text],
                ],
                'repeat' => [],
                'images' => [],
            ],
            [
                'title' => $this->l('8 · Territoires'),
                'scalars' => [
                    ['terr_eyebrow', $this->l('Surtitre'), $text],
                    ['terr_h2', $this->l('Titre'), $text],
                    ['terr_region', $this->l('Étiquette « région »'), $text],
                    ['terr1_name', $this->l('Territoire 1 — nom'), $text],
                    ['terr1_sub', $this->l('Territoire 1 — texte'), $text],
                    ['terr2_name', $this->l('Territoire 2 — nom'), $text],
                    ['terr2_sub', $this->l('Territoire 2 — texte'), $text],
                    ['terr_soon', $this->l('Bientôt — titre'), $text],
                    ['terr_cta_shop', $this->l('Bouton — vers la page Territoires'), $text],
                ],
                'repeat' => [],
                'images' => ['terr1', 'terr2'],
            ],
            [
                'title' => $this->l('9 · Pourquoi TWIZA & chiffres'),
                'scalars' => [
                    ['why_eyebrow', $this->l('Surtitre'), $text],
                    ['why_h2', $this->l('Titre'), $text],
                    ['impact_p', $this->l('Chiffres — texte d\'introduction'), $area],
                    ['impact_l1', $this->l('Stat 1 — libellé'), $text],
                    ['impact_l2', $this->l('Stat 2 — libellé'), $text],
                    ['impact_l3', $this->l('Stat 3 — libellé'), $text],
                    ['impact_l4', $this->l('Stat 4 — libellé'), $text],
                ],
                'repeat' => [
                    ['grp' => 'values', 'label' => $this->l('Valeurs'), 'cols' => [['t', $this->l('Titre'), $text], ['d', $this->l('Description'), $area]]],
                ],
                'images' => [],
            ],
            [
                'title' => $this->l('10 · CTA final'),
                'scalars' => [
                    ['final_h2', $this->l('Titre'), $area],
                    ['final_p', $this->l('Texte'), $area],
                    ['final_cta', $this->l('Bouton'), $text],
                ],
                'repeat' => [],
                'images' => [],
            ],
        ];
    }

    /** Front-ready homepage content (defaults ⊕ stored) + resolved image URLs. */
    public function getHomeContent($idLang)
    {
        $iso = $this->isoOf($idLang);
        $data = $this->homeDefaults($iso);

        $raw = Configuration::get('TWIZA_HOME', (int) $idLang);
        if ($raw) {
            $decoded = base64_decode($raw, true);
            $stored = $decoded ? json_decode($decoded, true) : null;
            if (is_array($stored)) {
                $stored = $this->pruneEmpty($stored);
                $data = array_replace_recursive($data, $stored);
            }
        }

        /* Les chiffres mesurés écrasent le saisi, ici comme sur la page
           Territoires — sinon l'accueil et Territoires se contrediraient
           encore, ce qui était le défaut de départ. */
        foreach ($this->measuredNumbers() as $key => $value) {
            $data[$key] = $value;
        }

        // images (steps/values/coops arrays already in the template's shape)
        $imgMap = json_decode(Configuration::get('TWIZA_HOME_IMG'), true) ?: [];
        foreach (self::HOME_IMG_SLOTS as $slot => $default) {
            $data[$slot . '_img'] = $this->resolveImg('home', $slot, $default, $imgMap, $iso);
        }
        // see heroFullFrame(): the full-frame hero waits for landscape photos
        $data['hero_full'] = $this->heroFullFrame($iso)['on'];

        // « Acheter par univers » — live, so the rail grows on its own as
        // categories gain products. Same source as the Univers page.
        $link = $this->context->link;
        $cats = [];
        // « Sélection TWIZA » rows are built in the SAME walk: the section shows
        // the per-univers rails the Univers page (CMS 13) shows in its
        // « Sélection d'exception », so the two can never disagree about what an
        // univers holds.
        $selection = [];
        foreach ($this->universCategories($idLang) as $c) {
            $id = (int) $c['id_category'];
            $url = $link->getCategoryLink($id, $c['link_rewrite'], $idLang);
            $raw = isset($c['description']) ? $c['description'] : '';
            $cats[] = [
                'id'    => $id,
                'name'  => $c['name'],
                // Same card, same destination as the Univers page's explorer
                // grid: « Univers du Maroc » is the pre-territorial catalogue
                // and opens the page that tells that story (CMS 16), not a bare
                // listing. The rail below keeps the listing link — a « voir
                // tout » under a row of products means those products.
                'url'   => $id === $this->mapId('creations_cat')
                    ? $link->getCMSLink($this->mapId('creations'), null, null, $idLang)
                    : $url,
                'img'   => $this->universCatImage($id, $c['link_rewrite']),
                // Cut at 60 like the Univers page's explorer_cats: §3 draws that
                // page's card now, so a longer excerpt would be the one thing
                // that gave the two away as different.
                'desc'  => $this->plainExcerpt($raw, 60),
            ];

            $products = $this->universBestSellers($id, $idLang);
            if ($products) {
                $selection[] = [
                    'id'       => $id,
                    'name'     => $c['name'],
                    'url'      => $url,
                    'desc'     => $this->plainExcerpt($raw, 60),
                    'products' => $products,
                ];
            }
        }
        $data['shop_cats']       = $cats;
        $data['marketplace_url'] = $link->getCategoryLink($this->mapId('marketplace'), null, $idLang);

        $data['selection'] = $selection;

        return $data;
    }

    private function saveHome()
    {
        $langs = Language::getLanguages(true);
        $post = Tools::getValue('m');
        if (!is_array($post)) {
            $post = [];
        }
        $scalarKeys = $this->homeScalarKeys();
        $repeatables = $this->homeRepeatables();

        $values = [];
        foreach ($langs as $l) {
            $id = (int) $l['id_lang'];
            $rec = [];
            foreach ($scalarKeys as $k) {
                $rec[$k] = isset($post[$k][$id]) ? trim($post[$k][$id]) : '';
            }
            foreach ($repeatables as $grp => $cols) {
                $rec[$grp] = [];
                $rows = isset($post[$grp]) && is_array($post[$grp]) ? $post[$grp] : [];
                foreach ($rows as $row) {
                    $r = [];
                    foreach ($cols as $c) {
                        $r[$c] = isset($row[$c][$id]) ? trim($row[$c][$id]) : '';
                    }
                    $rec[$grp][] = $r;
                }
            }
            $values[$id] = base64_encode(json_encode($rec, JSON_UNESCAPED_UNICODE));
        }
        Configuration::updateValue('TWIZA_HOME', $values);

        // images
        $imgMap = json_decode(Configuration::get('TWIZA_HOME_IMG'), true) ?: [];
        $errors = [];
        $imgMap = $this->applyImgUploads('home', array_keys(self::HOME_IMG_SLOTS), $imgMap, $errors);
        Configuration::updateValue('TWIZA_HOME_IMG', json_encode($imgMap, JSON_UNESCAPED_UNICODE));

        if ($errors) {
            return $this->displayError(implode('<br>', $errors));
        }
        return $this->displayConfirmation($this->l('Contenu de la page d\'accueil enregistré.'));
    }

    private function renderHomeForm()
    {
        $langs = Language::getLanguages(true);
        $perLang = [];
        foreach ($langs as $l) {
            $perLang[(int) $l['id_lang']] = $this->getHomeContent((int) $l['id_lang']);
        }

        $groups = $this->homeFormGroups();
        $imgMeta = $this->homeImageMeta();
        $imgMap = json_decode(Configuration::get('TWIZA_HOME_IMG'), true) ?: [];

        $hero = $this->heroFullFrame($this->isoOf((int) $langs[0]['id_lang']));
        foreach ($groups as &$g) {
            if (in_array('hero1', $g['images'], true)) {
                $g['note'] = $this->heroFullNote($hero);
            }
            $imgs = [];
            foreach ($g['images'] as $slot) {
                $imgs[] = $this->boImageField('home', $slot, isset($imgMeta[$slot]) ? $imgMeta[$slot] : $slot, isset(self::HOME_IMG_SLOTS[$slot]) ? self::HOME_IMG_SLOTS[$slot] : '', $imgMap);
            }
            $g['images'] = $imgs;
        }
        unset($g);

        $this->context->smarty->assign([
            'tw_action' => $this->configureBaseUrl() . '&tw_page=home',
            'tw_langs' => $langs,
            'tw_ref_lang' => (int) $langs[0]['id_lang'],
            'tw_groups' => $groups,
            'tw_values' => $perLang,
            'tw_page_url' => $this->context->shop->getBaseURL(true) . ($this->context->language->iso_code ? $this->context->language->iso_code . '/' : ''),
            'tw_panel_title' => $this->l('Page d\'accueil'),
            'tw_submit_name' => 'submitTwizaHome',
            'tw_terr' => '',
        ]);

        return $this->display(__FILE__, 'views/templates/admin/configure.tpl');
    }

    /** What the « Accueil » tab says about the full-frame hero. */
    private function heroFullNote(array $hero)
    {
        if ($hero['on']) {
            return $this->l('Photo plein cadre : ACTIVE. Les trois photos sont horizontales et assez grandes, la photo occupe tout le héro.');
        }
        $missing = [];
        foreach ($hero['slides'] as $slot => $sz) {
            if (!$sz['fits']) {
                $missing[] = sprintf($this->l('diapo %s : %s×%s'), substr($slot, -1), $sz['w'], $sz['h']);
            }
        }

        return sprintf(
            $this->l('Photo plein cadre : en attente. Elle s’active toute seule quand les trois diapos sont horizontales et larges d’au moins %s px (idéal 2400×1350). À remplacer : %s.'),
            self::HERO_FULL_MIN_WIDTH,
            implode(', ', $missing)
        );
    }

    /** The theme's original homepage copy (FR + AR). Ported from index.tpl. */
    public function homeDefaults($iso)
    {
        if ($iso === 'ar') {
            return [
                'hero_eyebrow' => 'تجارة تضامنية مغربية',
                'hero_h1' => 'الصناعة التقليدية المغربية التي تخلق قيمةً أكبر <em>للمناطق</em>.',
                'hero_sub' => 'تكشف «تويزا» غنى المناطق عبر تثمين المهارات الحِرفية، ومواكبة الحِرفيين والحِرفيات، وخلق مزيدٍ من الفرص الاقتصادية بفضل نموذجٍ مبتكر للتسويق والبيع التضامني.',
                'hero_cta1' => 'اكتشف نموذجنا', 'hero_cta2' => 'استكشف منتجاتنا',
                'hero_cta_shop' => 'تسوّق الآن',
                're_t1' => 'الدفع عند الاستلام', 're_d1' => 'تؤدّي الثمن عند وصول طلبك.',
                're_t2' => 'التوصيل إلى كل المغرب', 're_d2' => 'شحن سريع ومتابَع.',
                're_t3' => 'صناعة يدوية أصيلة', 're_d3' => 'قطع موقّعة من شركائنا.',
                'n_coops' => '25', 'n_artisans' => '600', 'n_territoires' => '4', 'n_products' => '500', 'n_filieres' => '12',
                'trust1' => 'شريك', 'trust2' => 'حِرفي', 'trust3' => 'مناطق',
                'badge_t' => '100% تضامني', 'badge_d' => 'كل عملية شراءٍ تدعم شريكًا بشكل مباشر.',
                'model_eyebrow' => 'نموذجنا', 'model_title' => 'شراؤك تضامني.<br>وطريقتنا في البيع كذلك.',
                'model_desc' => 'تحديد غنى المنطقة، ومواكبة الحِرفيين المنتِجين، وتثمين مهاراتهم، وربطهم بشكلٍ مستدام بالأسواق لتوليد أثرٍ اقتصادي شامل.',
                'model_link' => 'اعرف المزيد عن نموذجنا', 'model_cta_shop' => 'اكتشف إبداعاتنا',
                'hub_eyebrow' => 'من أجل المناطق', 'hub_h2' => 'لِمنطقتكم حكاية. ونساعدها على خلق قيمةٍ أكبر.',
                'hub_p1' => 'لديكم حِرفيون ووحدات إنتاج ومهاراتٌ فريدة ومنتجاتٌ تحمل هوية منطقتكم. ما ينقص أحيانًا ليس الإمكانات.',
                'hub_p2' => 'بل نموذجٌ قادرٌ على الكشف عن هذه الثروات وتثمينها وربطها بشكلٍ مستدام بالأسواق.',
                'hub_p3' => '«تويزا» صُمِّمت لهذا الغرض.',
                'hub_cta' => 'اكتشف كيف يمكننا مساعدتكم على إبراز منطقتكم',
                'hub_note' => 'الكنوز ليست دائمًا مخفية… أحيانًا تنتظر فقط من يكشفها.',
                'hub_b1' => 'مزيدٌ من الظهور', 'hub_b2' => 'مزيدٌ من المداخيل', 'hub_b3' => 'أثرٌ أكبر للمنطقة',
                'vs_pill' => 'البيع التضامني',
                'vs_h2' => 'البيع التضامني هو طريقتنا في البيع بشكلٍ مختلف.',
                'vs_p1' => 'في «تويزا»، تُوزَّع الطلبات بالتناوب لمنح الفرصة لجميع الحِرفيين، خاصةً الأكثر حاجةً إليها.',
                'vs_p2' => 'وهكذا، تساهم كل عملية بيعٍ في نموّ مزيدٍ من الحِرفيين ووحدات الإنتاج والمناطق.',
                'vs_cta' => 'اكتشف الإبداعات وادعم منطقةً بأكملها', 'vs_url' => '',
                'vs_note' => 'هنا، كل طلبٍ هو مصافحةٌ بين زبونٍ وحِرفيٍّ ومنطقة.',
                'vs_info_h' => 'كيف يعمل البيع التضامني في «تويزا»؟',
                'vs_sales_lbl' => 'عملية بيع',
                'vs_imp_h' => 'لشرائك أثر.',
                'vs_imp_p' => 'فهو يدعم الحِرفيين ووحدات الإنتاج، ويساهم في توزيعٍ أكثر إنصافًا للفرص الاقتصادية.',
                'uni_eyebrow' => 'استكشف حسب الصنف', 'uni_h2' => 'حِرفٌ فنية، ونفس مستوى الإتقان',
                'shop_eyebrow' => 'تسوّق حسب الصنف', 'shop_h2' => 'اختر عالمك',
                'shop_card_btn' => 'اكتشف', 'shop_link' => 'كل الأصناف',
                'uni1_kick' => 'فن النسيج', 'uni1_title' => 'الزربية الزمّورية', 'uni1_sub' => 'زرابي معقودة يدويًا من الصوف المندوف، بزخارف عريقة من هضاب الخميسات.',
                'uni2_kick' => 'فن المعادن', 'uni2_title' => 'منتجات نحاسية', 'uni2_sub' => 'أباريق وصواني ومصابيح مطروقة ومحفورة يدويًا على يد معلّمي النحاس.',
                'uni_link' => 'استكشف الصنف',
                'sel_eyebrow' => 'مختارات تويزا', 'sel_h2' => 'قطعٌ موقّعة من شركائنا', 'sel_link' => 'عرض كل المنتجات', 'sel_cta' => 'عرض كل المنتجات',
                // Rail labels, mirrored from the Univers page. Deliberately NOT
                // in homeScalarKeys: three are ARIA names and two are structural,
                // so they stay defaults instead of five more rows per language.
                'sel_all' => 'شاهد كل العالَم', 'sel_by' => '',
                'sel_prev' => 'المنتجات السابقة', 'sel_next' => 'المنتجات التالية',
                'sel_rail' => 'قائمة المنتجات، قابلة للتمرير أفقيًا',
                'ban1_t' => 'تشكيلة موقّعة', 'ban1_d' => 'قطعٌ أصيلة مختارة بعناية.', 'ban1_cta' => 'اكتشف التشكيلة', 'ban1_url' => '',
                'ban2_t' => 'الأكثر مبيعاً', 'ban2_d' => 'ما يفضّله زبناؤنا.', 'ban2_cta' => 'شاهد الأكثر مبيعاً', 'ban2_url' => '',
                'ban3_t' => 'وصل حديثاً', 'ban3_d' => 'آخر إبداعات حِرفيينا.', 'ban3_cta' => 'اكتشف الجديد', 'ban3_url' => '',
                'promo_eyebrow' => 'عروض', 'promo_h2' => 'تخفيضات هذا الأسبوع',
                'promo_link' => 'كل العروض', 'promo_cta' => 'شاهد كل العروض',
                'best_eyebrow' => 'الأكثر مبيعاً', 'best_h2' => 'القطع التي يفضّلها زبناؤنا',
                'best_link' => 'كل الأكثر مبيعاً', 'best_cta' => 'شاهد الأكثر مبيعاً',
                'new_eyebrow' => 'وصل حديثاً', 'new_h2' => 'آخر إبداعات حِرفيينا',
                'new_link' => 'كل الجديد', 'new_cta' => 'اكتشف الجديد',
                'story_eyebrow' => 'مهارة حيّة', 'story_h2' => 'وراء كل إبداع، مهارةٌ حيّة.',
                'story_p' => 'نساءٌ ورجالٌ يحافظون على مهاراتٍ فريدة عبر جهات المغرب. رسالتنا تحويل هذه المهارات إلى فرصٍ مستدامة عبر المواكبة والهيكلة والولوج إلى السوق.',
                'story_quote' => 'ما تُتقنه يداي صار له اليوم قيمةٌ حقيقية.',
                'story_by' => 'خديجة وحِرفيات الخميسات', 'story_role' => 'وحدة النسيج', 'story_cta' => 'اكتشف رسالتنا',
                'makers_eyebrow' => 'تسوّق حسب الصانع', 'makers_h2' => 'شركاء وحِرفيون وراء كل قطعة',
                'makers_link' => 'كل الشركاء', 'makers_cta' => 'تصفّح كل الشركاء',
                'coops_eyebrow' => 'الشركاء', 'coops_h2' => 'الشركاء الذين يمنحون الحياة لمنتجات «تويزا»', 'coops_link' => 'كل الشركاء',
                'coops_cta' => 'اكتشف كل الشركاء',
                'terr_eyebrow' => 'استكشف حسب المنطقة', 'terr_h2' => 'كل منتجٍ يحكي جهة', 'terr_region' => 'منطقة',
                'terr1_name' => 'الخميسات', 'terr1_sub' => 'الزربية الزمّورية — نسيج الصوف',
                'terr2_name' => 'بجعد', 'terr2_sub' => 'صناعة النحاس المطروق',
                'terr_soon' => 'مناطق أخرى قريبًا', 'terr_cta' => 'استكشف كل المناطق', 'terr_cta_shop' => 'تسوّق منتجات المناطق',
                'why_eyebrow' => 'لماذا تختار «تويزا»', 'why_h2' => 'تجارةٌ تفي بوعودها',
                'impact_p' => 'خلف الأرقام، ورشاتٌ تشتغل ومداخيلُ تبقى في البلد.',
                'impact_l1' => 'شركاء مُواكَبون', 'impact_l2' => 'حِرفيون مشاركون', 'impact_l3' => 'مناطق ممثَّلة', 'impact_l4' => 'منتجات مُثمَّنة',
                'final_h2' => 'تسوّق بشكلٍ مختلف. ثمّن بشكلٍ مستدام.',
                'final_p' => 'باختيارك «تويزا»، تدعم نموذجًا يواكب الشركاء، ويثمّن المهارات، ويخلق مزيدًا من الفرص للمناطق.',
                'final_cta' => 'استكشف منتجاتنا',
                'steps' => [
                    ['t' => 'المنطقة', 's' => 'الكشف عن الإمكانات', 'd' => 'نكشف الإمكانات الاقتصادية للمناطق عبر شُعَبها الحِرفية الأكثر رمزية.'],
                    ['t' => 'المواكبة', 's' => 'تعزيز الفاعلين', 'd' => 'نواكب الحِرفيين ووحدات الإنتاج لتعزيز كفاءاتهم وتطوير أنشطتهم.'],
                    ['t' => 'التثمين', 's' => 'خلق القيمة', 'd' => 'نثمّن المهارات عبر التصميم والسرد وهوية علامةٍ قوية.'],
                    ['t' => 'التوسيم', 's' => 'بناء الثقة', 'd' => 'نعزّز الثقة عبر معايير الجودة والأصالة والتتبّع.'],
                    ['t' => 'التطوير', 's' => 'فتح الأسواق', 'd' => 'نربط الحِرفيين بالأسواق عبر شبكة تسويقٍ ماديّة-رقمية.'],
                    ['t' => 'البيع التضامني', 's' => 'تقاسم الفرص', 'd' => 'نوزّع الطلبات بشكلٍ أكثر إنصافًا لخلق مزيدٍ من الفرص للحِرفيين ووحدات الإنتاج.'],
                ],
                'vsflow' => [
                    ['t' => 'استلام الطلب'],
                    ['t' => 'تحليل مستوى نشاط البائعين'],
                    ['t' => 'توزيعٌ عادلٌ وتناوبي'],
                    ['t' => 'مزيدٌ من الفرص للجميع'],
                ],
                'vsart' => [
                    ['n' => 'حِرفي أ', 'c' => '120', 's' => 'أولوية أقل'],
                    ['n' => 'حِرفي ب', 'c' => '12', 's' => 'أولوية ممنوحة'],
                    ['n' => 'حِرفي ج', 'c' => '45', 's' => 'أولوية متوسطة'],
                ],
                'hub_nodes' => [
                    ['t' => 'الحِرفيون', 'd' => 'مهاراتٌ حيّة'],
                    ['t' => 'المنتجات', 'd' => 'إبداعاتٌ تحمل روح المنطقة'],
                    ['t' => 'وحدات الإنتاج', 'd' => 'نساءٌ ورجالٌ ملتزمون'],
                    ['t' => 'المتجر الرقمي', 'd' => 'واجهةٌ رقمية وأسواقٌ مفتوحة'],
                    ['t' => 'المنطقة', 'd' => 'هويةٌ وتراث'],
                    ['t' => 'الزبناء', 'd' => 'مشترون واعون وملتزمون'],
                ],
                'values' => [
                    ['t' => 'شركاء مُواكَبون', 'd' => 'متابعة ميدانية مستمرة: هيكلة، وتكوين، ومطابقة للمعايير.'],
                    ['t' => 'جودة مراقَبة', 'd' => 'تُفحَص كل قطعة وتُوسَم قبل عرضها للبيع.'],
                    ['t' => 'منتجات قابلة للتتبّع', 'd' => 'المصدر والحِرفي والمنطقة موثّقون لكل طلب.'],
                    ['t' => 'توزيع عادل', 'd' => 'حصة عادلة تُمنح للحِرفيين، دون وسطاء غامضين.'],
                ],
                'coops' => [
                    ['name' => 'تعاونية تيفاوين', 'terr' => 'الخميسات', 'spec' => 'الزربية الزمّورية', 'txt' => 'خمس عشرة نسّاجة يُحيين النسج التقليدي لصوف هضاب زمّور.', 'img' => 'market-woman.jpg'],
                    ['name' => 'تعاونية النور', 'terr' => 'بجعد', 'spec' => 'نحاس محفور', 'txt' => 'معلّمو النحاس يصوغون الصواني والأباريق بالمطرقة والإزميل.', 'img' => 'market-man.jpg'],
                    ['name' => 'تعاونية الصفّارين', 'terr' => 'فاس', 'spec' => 'صناعة النحاس', 'txt' => 'ورشة تاريخية بالمدينة العتيقة، حارسة لصنعة النحاس الفاسي.', 'img' => 'portrait-man.jpg'],
                ],
            ];
        }

        // FR (default fallback)
        return [
            'hero_eyebrow' => 'Commerce solidaire marocain',
            'hero_h1' => "L'artisanat marocain qui crée plus de valeur pour les <em>territoires</em>.",
            'hero_sub' => "TWIZA révèle les richesses des territoires en valorisant les savoir-faire artisanaux, en accompagnant les artisans et artisanes et en créant davantage d'opportunités économiques grâce à un modèle innovant de commercialisation et de vente solidaire.",
            'hero_cta1' => 'Découvrir notre modèle', 'hero_cta2' => 'Explorer nos produits',
            'hero_cta_shop' => 'Acheter maintenant',
            're_t1' => 'Paiement à la livraison', 're_d1' => 'Vous payez à réception de votre commande.',
            're_t2' => 'Livraison partout au Maroc', 're_d2' => 'Expédition rapide et suivie.',
            're_t3' => 'Artisanat authentique', 're_d3' => 'Des pièces signées par nos partenaires.',
            'n_coops' => '25', 'n_artisans' => '600', 'n_territoires' => '4', 'n_products' => '500', 'n_filieres' => '12',
            'trust1' => 'partenaires', 'trust2' => 'artisans', 'trust3' => 'territoires',
            'badge_t' => '100% solidaire', 'badge_d' => 'Chaque achat soutient directement un partenaire.',
            'model_eyebrow' => 'Notre modèle', 'model_title' => "Votre achat est solidaire.<br>Notre façon de vendre l'est aussi.",
            'model_desc' => "Identifier les richesses d'un territoire, accompagner les artisans producteurs, valoriser leurs savoir-faire et les connecter durablement aux marchés pour générer un impact économique inclusif.",
            'model_link' => 'En savoir plus sur notre modèle', 'model_cta_shop' => 'Découvrir nos créations',
            'hub_eyebrow' => 'Pour les territoires', 'hub_h2' => "Votre territoire a une histoire. Nous l'aidons à créer plus de valeur.",
            'hub_p1' => "Vous avez des artisans, des unités de production, des savoir-faire uniques et des produits qui portent l'identité de votre région. Ce qui manque parfois, ce n'est pas le potentiel.",
            'hub_p2' => "C'est un modèle capable de révéler ces richesses, de les valoriser et de les connecter durablement aux marchés.",
            'hub_p3' => 'TWIZA est conçu pour cela.',
            'hub_cta' => 'Découvrez comment nous pouvons vous aider à faire rayonner votre territoire',
            'hub_note' => "Les trésors ne sont pas toujours cachés… parfois, ils attendent simplement d'être révélés.",
            'hub_b1' => 'Plus de visibilité', 'hub_b2' => 'Plus de revenus', 'hub_b3' => "Plus d'impact pour le territoire",
            'vs_pill' => 'Vente solidaire',
            'vs_h2' => "La vente solidaire, c'est notre façon de vendre autrement.",
            'vs_p1' => "Chez TWIZA, les commandes sont réparties de manière tournante pour donner leur chance à tous les artisans, surtout ceux qui en ont le plus besoin.",
            'vs_p2' => "Ainsi, chaque vente contribue à faire grandir plus d'artisans, plus d'unités de production et plus de territoires.",
            'vs_cta' => 'Découvrez les créations et soutenez tout un territoire', 'vs_url' => '',
            'vs_note' => "Ici, chaque commande est une poignée de main entre un client, un artisan et un territoire.",
            'vs_info_h' => 'Comment fonctionne la vente solidaire TWIZA ?',
            'vs_sales_lbl' => 'ventes réalisées',
            'vs_imp_h' => 'Votre achat a un impact.',
            'vs_imp_p' => "Il soutient les artisans et unités de production, et contribue à une répartition plus juste des opportunités économiques.",
            'uni_eyebrow' => 'Explorer par univers', 'uni_h2' => "Des métiers d'art, une même exigence",
            'shop_eyebrow' => 'Acheter par univers', 'shop_h2' => 'Choisissez votre univers',
            'shop_card_btn' => 'Découvrir', 'shop_link' => 'Tous les univers',
            'uni1_kick' => 'Art Textile', 'uni1_title' => 'Zarbia Zemmouria', 'uni1_sub' => 'Tapis noués main en laine cardée, motifs ancestraux des plateaux de Khémisset.',
            'uni2_kick' => 'Art du Métal', 'uni2_title' => 'Produits en cuivre', 'uni2_sub' => 'Théières, plateaux et lampes martelés et gravés à la main par les maâlems du cuivre.',
            'uni_link' => "Explorer l'univers",
            'sel_eyebrow' => 'Sélection TWIZA', 'sel_h2' => 'Pièces signées par nos partenaires', 'sel_link' => 'Voir tous les produits', 'sel_cta' => 'Voir tous les produits',
            // Rail labels, mirrored from the Univers page. Deliberately NOT in
            // homeScalarKeys: three are ARIA names and two are structural, so
            // they stay defaults instead of five more rows per language.
            'sel_all' => "Voir tout l'univers", 'sel_by' => 'Par',
            'sel_prev' => 'Produits précédents', 'sel_next' => 'Produits suivants',
            'sel_rail' => 'Liste de produits, défilement horizontal',
            'ban1_t' => 'Collection Signature', 'ban1_d' => 'Des créations authentiques sélectionnées avec soin.', 'ban1_cta' => 'Découvrir la collection', 'ban1_url' => '',
            'ban2_t' => 'Meilleures ventes', 'ban2_d' => 'Les pièces préférées de notre communauté.', 'ban2_cta' => 'Voir les best-sellers', 'ban2_url' => '',
            'ban3_t' => 'Nouveautés', 'ban3_d' => 'Les dernières créations de nos artisans.', 'ban3_cta' => 'Voir les nouveautés', 'ban3_url' => '',
            'promo_eyebrow' => 'Offres', 'promo_h2' => 'Les promotions du moment',
            'promo_link' => 'Toutes les offres', 'promo_cta' => 'Voir toutes les offres',
            'best_eyebrow' => 'Meilleures ventes', 'best_h2' => 'Les pièces préférées de nos clients',
            'best_link' => 'Tout le classement', 'best_cta' => 'Voir les meilleures ventes',
            'new_eyebrow' => 'Nouveautés', 'new_h2' => 'Les dernières créations de nos artisans',
            'new_link' => 'Toutes les nouveautés', 'new_cta' => 'Découvrir les nouveautés',
            'story_eyebrow' => 'Savoir-faire vivant', 'story_h2' => 'Derrière chaque création, un savoir-faire vivant.',
            'story_p' => "Des femmes et des hommes perpétuent des savoir-faire uniques à travers les régions du Maroc. Notre mission est de transformer ces savoir-faire en opportunités durables grâce à l'accompagnement, la structuration et l'accès au marché.",
            'story_quote' => "Ce que mes mains savent faire a aujourd'hui une vraie valeur.",
            'story_by' => 'Khadija & les artisanes de Khémisset', 'story_role' => 'Unité de tissage', 'story_cta' => 'Découvrir notre mission',
            'makers_eyebrow' => 'Acheter par partenaire & artisans', 'makers_h2' => 'Les mains derrière chaque pièce',
            'makers_link' => 'Tous les partenaires', 'makers_cta' => 'Parcourir les partenaires',
            'coops_eyebrow' => 'Les partenaires', 'coops_h2' => 'Les partenaires qui donnent vie aux produits TWIZA', 'coops_link' => 'Tous les partenaires',
            'coops_cta' => 'Découvrir tous les partenaires',
            'terr_eyebrow' => 'Explorer par territoire', 'terr_h2' => 'Chaque produit raconte une région', 'terr_region' => 'Région',
            'terr1_name' => 'Khémisset', 'terr1_sub' => 'Zarbia Zemmouria — tissage de laine',
            'terr2_name' => 'Bejaâd', 'terr2_sub' => 'Artisanat du cuivre martelé',
            'terr_soon' => "Bientôt d'autres territoires", 'terr_cta' => 'Explorer tous les territoires', 'terr_cta_shop' => 'Acheter les produits des territoires',
            'why_eyebrow' => 'Pourquoi choisir TWIZA', 'why_h2' => 'Un commerce qui tient ses promesses',
            'impact_p' => 'Derrière les chiffres, des ateliers qui tournent et des revenus qui restent au pays.',
            'impact_l1' => 'Partenaires accompagnés', 'impact_l2' => 'Artisans impliqués', 'impact_l3' => 'Territoires représentés', 'impact_l4' => 'Produits valorisés',
            'final_h2' => 'Acheter autrement. Valoriser durablement.',
            'final_p' => "En choisissant TWIZA, vous soutenez un modèle qui accompagne les partenaires, valorise les savoir-faire et crée davantage d'opportunités pour les territoires.",
            'final_cta' => 'Explorer nos produits',
            'steps' => [
                ['t' => 'Territoire', 's' => 'Révéler le potentiel', 'd' => 'Nous révélons le potentiel économique des territoires à travers leurs filières artisanales les plus emblématiques.'],
                ['t' => 'Accompagnement', 's' => 'Renforcer les acteurs', 'd' => 'Nous accompagnons les artisans et les unités de production pour renforcer leurs compétences et développer leurs activités.'],
                ['t' => 'Valorisation', 's' => 'Créer de la valeur', 'd' => 'Nous valorisons les savoir-faire grâce au design, au storytelling et à une identité de marque forte.'],
                ['t' => 'Labellisation', 's' => 'Inspirer confiance', 'd' => "Nous renforçons la confiance grâce à des standards de qualité, d'authenticité et de traçabilité."],
                ['t' => 'Développement', 's' => 'Ouvrir les marchés', 'd' => 'Nous connectons les artisans aux marchés grâce à un réseau de commercialisation phygital.'],
                ['t' => 'Vente solidaire', 's' => 'Partager les opportunités', 'd' => "Nous répartissons les commandes de manière plus équitable afin de créer davantage d'opportunités pour les artisans et les unités de production."],
            ],
            'hub_nodes' => [
                ['t' => 'Artisans', 'd' => 'Des savoir-faire vivants'],
                ['t' => 'Produits', 'd' => "Des créations qui portent l'âme du territoire"],
                ['t' => 'Unités de production', 'd' => 'Des femmes et des hommes engagés'],
                ['t' => 'Marketplace', 'd' => 'Une vitrine digitale et des marchés ouverts'],
                ['t' => 'Territoire', 'd' => 'Une identité, un patrimoine'],
                ['t' => 'Clients', 'd' => 'Des acheteurs sensibles et engagés'],
            ],
            'vsflow' => [
                ['t' => 'Commande reçue'],
                ['t' => "Analyse du niveau d'activité des vendeurs"],
                ['t' => 'Répartition équitable et tournante'],
                ['t' => "Plus d'opportunités pour tous"],
            ],
            'vsart' => [
                ['n' => 'Artisan A', 'c' => '120', 's' => 'Moins prioritaire'],
                ['n' => 'Artisan B', 'c' => '12', 's' => 'Priorité donnée'],
                ['n' => 'Artisan C', 'c' => '45', 's' => 'Priorité moyenne'],
            ],
            'values' => [
                ['t' => 'Partenaires accompagnés', 'd' => 'Un suivi de terrain continu : structuration, formation et mise aux normes.'],
                ['t' => 'Qualité contrôlée', 'd' => 'Chaque pièce est inspectée et labellisée avant sa mise en vente.'],
                ['t' => 'Produits traçables', 'd' => 'Origine, artisan et territoire documentés pour chaque commande.'],
                ['t' => 'Répartition équitable', 'd' => 'Une part juste reversée aux artisans, sans intermédiaires opaques.'],
            ],
            'coops' => [
                ['name' => 'Coopérative Tifawine', 'terr' => 'Khémisset', 'spec' => 'Zarbia Zemmouria', 'txt' => 'Quinze tisseuses perpétuant le nouage traditionnel de la laine des plateaux Zemmour.', 'img' => 'market-woman.jpg'],
                ['name' => 'Coopérative Annour', 'terr' => 'Bejaâd', 'spec' => 'Cuivre gravé', 'txt' => 'Maâlems du cuivre façonnant plateaux et théières au marteau et au ciselet.', 'img' => 'market-man.jpg'],
                ['name' => 'Coopérative Seffarine', 'terr' => 'Fès', 'spec' => 'Dinanderie', 'txt' => 'Un atelier historique de la médina, gardien du geste de la dinanderie fassie.', 'img' => 'portrait-man.jpg'],
            ],
        ];
    }

    /* =====================================================================
       FOOTER — schema + BO form + save

       The footer is chrome, not a page: it renders on EVERY front controller,
       so getFooterContent() is assigned unconditionally in the hook rather than
       behind a page test. It has no images and no repeatables — eighteen flat
       strings per language, which makes it the simplest schema here.

       LABELS ONLY. Every destination in footer.tpl is a resolved link
       ($link->getCMSLink($twiza_map.legal1|default:2), the module links, the
       #anchors) and stays in the template on purpose: a CMS id typed into a
       free-text field is a 404 nobody notices. Destinations that must be
       configurable are configurable in the « Pages & catégories » tab, where
       they are picked from a list of real pages instead of typed.
       ===================================================================== */

    /** Bumped when the key set is re-cut; an older record is ignored, not merged. */
    const FOOTER_SCHEMA_V = 1;

    private function footerScalarKeys()
    {
        return [
            'tagline',
            'discover', 'marketplace', 'univers', 'selection', 'regions',
            'coops', 'modele', 'our_coops', 'partner', 'label',
            'newsletter', 'news_desc',
            'rights', 'legal_1', 'legal_2', 'legal_3', 'legal_4',
        ];
    }

    private function footerFormGroups()
    {
        $text = 'text';
        $area = 'textarea';
        return [
            [
                'title' => $this->l('1 · Marque'),
                'scalars' => [
                    ['tagline', $this->l('Accroche sous le logo'), $area],
                ],
                'repeat' => [],
                'images' => [],
                'note' => $this->l('Le logo et les réseaux sociaux viennent des modules ps_socialfollow et des préférences de la boutique, pas d\'ici.'),
            ],
            [
                'title' => $this->l('2 · Colonne « Découvrir »'),
                'scalars' => [
                    ['discover', $this->l('Titre de la colonne'), $text],
                    ['marketplace', $this->l('Lien 1 — marketplace'), $text],
                    ['univers', $this->l('Lien 2 — univers'), $text],
                    ['selection', $this->l('Lien 3 — sélection'), $text],
                    ['regions', $this->l('Lien 4 — régions'), $text],
                ],
                'repeat' => [],
                'images' => [],
                'note' => $this->l('Libellés seulement — les destinations sont résolues par le thème et ne se modifient pas ici.'),
            ],
            [
                'title' => $this->l('3 · Colonne « Coopératives »'),
                'scalars' => [
                    ['coops', $this->l('Titre de la colonne'), $text],
                    ['modele', $this->l('Lien 1 — notre modèle'), $text],
                    ['our_coops', $this->l('Lien 2 — nos coopératives'), $text],
                    ['partner', $this->l('Lien 3 — devenir partenaire'), $text],
                    ['label', $this->l('Lien 4 — labellisation'), $text],
                ],
                'repeat' => [],
                'images' => [],
            ],
            [
                'title' => $this->l('4 · Newsletter'),
                'scalars' => [
                    ['newsletter', $this->l('Titre'), $text],
                    ['news_desc', $this->l('Texte d\'accompagnement'), $area],
                ],
                'repeat' => [],
                'images' => [],
                'note' => $this->l('Le champ e-mail et son bouton appartiennent au module ps_emailsubscription.'),
            ],
            [
                'title' => $this->l('5 · Bas de page'),
                'scalars' => [
                    ['rights', $this->l('Mention de droits (précédée de « © année boutique »)'), $text],
                    ['legal_1', $this->l('Lien légal 1 — mentions légales'), $text],
                    ['legal_2', $this->l('Lien légal 2 — confidentialité'), $text],
                    ['legal_3', $this->l('Lien légal 3 — CGV'), $text],
                    ['legal_4', $this->l('Lien légal 4 — retours'), $text],
                ],
                'repeat' => [],
                'images' => [],
            ],
        ];
    }

    /**
     * The theme's own footer copy (FR + AR), GENERATED from the $F dicts in
     * _partials/footer.tpl rather than retyped — the two drifting apart is what
     * breaks these editors (see the Notre-modèle round). Key order matches the
     * template's, and both languages carry the same key shape.
     */
    public function footerDefaults($iso)
    {
        if ($iso === 'ar') {
            return [
                'tagline'     => 'المتجر التضامني الذي يهيكل ويواكب ويسوّق الصناعة التقليدية لشركائه المغاربة.',
                'discover'    => 'اكتشف',
                'marketplace' => 'السوق',
                'univers'     => 'العوالم',
                'selection'   => 'مختارات تويزا',
                'regions'     => 'المناطق',
                'coops'       => 'الشركاء',
                'modele'      => 'نموذجنا',
                'our_coops'   => 'شركاؤنا',
                'partner'     => 'كن شريكًا',
                'label'       => 'علامة تويزا',
                'newsletter'  => 'النشرة البريدية',
                'news_desc'   => 'مجموعات جديدة، صور من حياة الحرفيين وكواليس شركائنا — مرة واحدة في الشهر.',
                'rights'      => 'جميع الحقوق محفوظة.',
                'legal_1'     => 'الإشعارات القانونية',
                'legal_2'     => 'سياسة الخصوصية',
                'legal_3'     => 'الشروط العامة',
                'legal_4'     => 'سياسة الإرجاع',
            ];
        }

        return [
            'tagline'     => 'La marketplace solidaire qui structure, accompagne et commercialise l\'artisanat de ses partenaires marocains.',
            'discover'    => 'Découvrir',
            'marketplace' => 'Marketplace',
            'univers'     => 'Univers',
            'selection'   => 'Sélection TWIZA',
            'regions'     => 'Régions',
            'coops'       => 'Partenaires',
            'modele'      => 'Notre modèle',
            'our_coops'   => 'Nos partenaires',
            'partner'     => 'Devenir partenaire',
            'label'       => 'Labellisation TWIZA',
            'newsletter'  => 'Newsletter',
            'news_desc'   => 'Nouvelles collections, portraits d\'artisans et coulisses de nos partenaires — une fois par mois.',
            'rights'      => 'Tous droits réservés.',
            'legal_1'     => 'Mentions légales',
            'legal_2'     => 'Politique de confidentialité',
            'legal_3'     => 'Conditions générales',
            'legal_4'     => 'Politique de retour',
        ];
    }

    /**
     * Stored record for a language, or null when there is none or it belongs to
     * an older generation. Null means "serve the template's own dictionary".
     */
    private function footerStored($idLang)
    {
        $raw = Configuration::get('TWIZA_FOOTER', (int) $idLang);
        if (!$raw) {
            return null;
        }
        $decoded = base64_decode($raw, true);
        $stored = $decoded ? json_decode($decoded, true) : null;
        if (!is_array($stored)) {
            return null;
        }
        $v = isset($stored['_v']) ? (int) $stored['_v'] : 1;
        unset($stored['_v']);

        return $v === self::FOOTER_SCHEMA_V ? $stored : null;
    }

    /** Defaults ⊕ stored, for a language — used by the front and by the BO form. */
    public function getFooterContent($idLang)
    {
        $data = $this->footerDefaults($this->isoOf($idLang));
        $stored = $this->footerStored($idLang);
        if (is_array($stored)) {
            $data = array_replace($data, $this->pruneEmpty($stored));
        }
        // Unknown keys from a hand-edited record must not reach the template.
        return array_intersect_key($data, array_flip($this->footerScalarKeys()));
    }

    private function renderFooterForm()
    {
        $langs = Language::getLanguages(true);
        $perLang = [];
        foreach ($langs as $l) {
            $perLang[(int) $l['id_lang']] = $this->getFooterContent((int) $l['id_lang']);
        }

        $this->context->smarty->assign([
            'tw_action' => $this->configureBaseUrl() . '&tw_page=footer',
            'tw_langs' => $langs,
            'tw_ref_lang' => (int) $langs[0]['id_lang'],
            'tw_groups' => $this->footerFormGroups(),
            'tw_values' => $perLang,
            'tw_page_url' => '',
            'tw_panel_title' => $this->l('Pied de page'),
            'tw_submit_name' => 'submitTwizaFooter',
            'tw_terr' => '',
        ]);

        return $this->display(__FILE__, 'views/templates/admin/configure.tpl');
    }

    private function saveFooter()
    {
        $langs = Language::getLanguages(true);
        $post = Tools::getValue('m');
        if (!is_array($post)) {
            $post = [];
        }
        $scalarKeys = $this->footerScalarKeys();

        $values = [];
        foreach ($langs as $l) {
            $id = (int) $l['id_lang'];
            $rec = [];
            foreach ($scalarKeys as $k) {
                $rec[$k] = isset($post[$k][$id]) ? trim($post[$k][$id]) : '';
            }
            $rec['_v'] = self::FOOTER_SCHEMA_V;
            $values[$id] = base64_encode(json_encode($rec, JSON_UNESCAPED_UNICODE));
        }
        Configuration::updateValue('TWIZA_FOOTER', $values);

        return $this->displayConfirmation($this->l('Contenu du pied de page enregistré.'));
    }

    /* =====================================================================
       DYNAMIC PAGE BUILDER
       A page = an ordered list of section instances. Each instance's `type`
       points at an entry in the section catalog below (schema + front template).
       Staff compose pages freely — add/reorder/delete sections, fill FR/AR text
       + images — without touching code.
       ===================================================================== */

    /**
     * The section-type catalog. Each entry defines a reusable, on-brand block:
     *   label/icon  — how it shows in the BO "add section" picker
     *   fields      — scalar text fields  [key, label, type(text|textarea), default?]
     *   repeat      — repeatable row groups; each col = [key, label, type(text|textarea|image)]
     *   images      — fixed image slots    [slot, label]
     *   settings    — layout options       [key, label, type(select), options[[val,label]], default]
     *   template    — front partial in views/templates/front/sections/{template}.tpl
     */
    public function sectionCatalog()
    {
        $t = 'text';
        $a = 'textarea';
        return [
            'hero' => [
                'label' => $this->l('Héro (pleine largeur)'),
                'icon' => 'photo',
                'fields' => [
                    ['key' => 'eyebrow', 'label' => $this->l('Surtitre'), 'type' => $t],
                    ['key' => 'title', 'label' => $this->l('Titre (balise <em> autorisée)'), 'type' => $a],
                    ['key' => 'subtitle', 'label' => $this->l('Sous-titre'), 'type' => $a],
                    ['key' => 'desc', 'label' => $this->l('Description'), 'type' => $a],
                ],
                'repeat' => [
                    ['grp' => 'ctas', 'label' => $this->l('Boutons'), 'max' => 2, 'cols' => [
                        ['label', $this->l('Libellé'), $t], ['href', $this->l('Lien (URL)'), $t],
                    ]],
                ],
                'images' => [['slot' => 'bg', 'label' => $this->l('Image de fond')]],
                'settings' => [
                    ['key' => 'align', 'label' => $this->l('Alignement du texte'), 'type' => 'select',
                        'options' => [['center', $this->l('Centré')], ['left', $this->l('Gauche')]], 'default' => 'center'],
                    ['key' => 'overlay', 'label' => $this->l('Voile sur l\'image'), 'type' => 'select',
                        'options' => [['dark', $this->l('Sombre')], ['light', $this->l('Clair')], ['none', $this->l('Aucun')]], 'default' => 'dark'],
                ],
                'template' => 'hero',
            ],
            'richtext' => [
                'label' => $this->l('Texte enrichi'),
                'icon' => 'align-left',
                'fields' => [
                    ['key' => 'kicker', 'label' => $this->l('Surtitre'), 'type' => $t],
                    ['key' => 'title', 'label' => $this->l('Titre'), 'type' => $t],
                ],
                'repeat' => [
                    ['grp' => 'paras', 'label' => $this->l('Paragraphes'), 'cols' => [['v', $this->l('Paragraphe'), $a]]],
                ],
                'images' => [],
                'settings' => [
                    ['key' => 'width', 'label' => $this->l('Largeur'), 'type' => 'select',
                        'options' => [['narrow', $this->l('Étroite')], ['wide', $this->l('Large')]], 'default' => 'narrow'],
                ],
                'template' => 'richtext',
            ],
            'text_image' => [
                'label' => $this->l('Texte + Image'),
                'icon' => 'columns',
                'fields' => [
                    ['key' => 'kicker', 'label' => $this->l('Surtitre'), 'type' => $t],
                    ['key' => 'title', 'label' => $this->l('Titre'), 'type' => $t],
                    ['key' => 'caption', 'label' => $this->l('Légende sous la photo'), 'type' => $a],
                ],
                'repeat' => [
                    ['grp' => 'paras', 'label' => $this->l('Paragraphes'), 'cols' => [['v', $this->l('Paragraphe'), $a]]],
                ],
                'images' => [['slot' => 'photo', 'label' => $this->l('Photo')]],
                'settings' => [
                    ['key' => 'side', 'label' => $this->l('Côté de la photo'), 'type' => 'select',
                        'options' => [['right', $this->l('Droite')], ['left', $this->l('Gauche')]], 'default' => 'right'],
                ],
                'template' => 'text_image',
            ],
            'cards' => [
                'label' => $this->l('Grille de cartes'),
                'icon' => 'th-large',
                'fields' => [
                    ['key' => 'kicker', 'label' => $this->l('Surtitre'), 'type' => $t],
                    ['key' => 'title', 'label' => $this->l('Titre'), 'type' => $t],
                    ['key' => 'lead', 'label' => $this->l('Introduction'), 'type' => $a],
                ],
                'repeat' => [
                    ['grp' => 'cards', 'label' => $this->l('Cartes'), 'cols' => [
                        ['t', $this->l('Titre'), $t], ['d', $this->l('Description'), $a],
                    ]],
                ],
                'images' => [],
                'settings' => [
                    ['key' => 'cols', 'label' => $this->l('Colonnes'), 'type' => 'select',
                        'options' => [['2', '2'], ['3', '3'], ['4', '4']], 'default' => '3'],
                ],
                'template' => 'cards',
            ],
            'steps' => [
                'label' => $this->l('Étapes numérotées'),
                'icon' => 'list-ol',
                'fields' => [
                    ['key' => 'kicker', 'label' => $this->l('Surtitre'), 'type' => $t],
                    ['key' => 'title', 'label' => $this->l('Titre'), 'type' => $t],
                    ['key' => 'lead', 'label' => $this->l('Introduction'), 'type' => $a],
                ],
                'repeat' => [
                    ['grp' => 'steps', 'label' => $this->l('Étapes'), 'cols' => [
                        ['t', $this->l('Titre'), $t], ['d', $this->l('Description'), $a],
                    ]],
                ],
                'images' => [],
                'settings' => [],
                'template' => 'steps',
            ],
            'stats' => [
                'label' => $this->l('Chiffres clés'),
                'icon' => 'bar-chart',
                'fields' => [
                    ['key' => 'kicker', 'label' => $this->l('Surtitre'), 'type' => $t],
                    ['key' => 'title', 'label' => $this->l('Titre'), 'type' => $t],
                ],
                'repeat' => [
                    ['grp' => 'stats', 'label' => $this->l('Chiffres'), 'cols' => [
                        ['num', $this->l('Nombre'), $t], ['label', $this->l('Libellé'), $t],
                    ]],
                ],
                'images' => [],
                'settings' => [],
                'template' => 'stats',
            ],
            'gallery' => [
                'label' => $this->l('Galerie photos'),
                'icon' => 'picture-o',
                'fields' => [
                    ['key' => 'kicker', 'label' => $this->l('Surtitre'), 'type' => $t],
                    ['key' => 'title', 'label' => $this->l('Titre'), 'type' => $t],
                ],
                'repeat' => [
                    ['grp' => 'items', 'label' => $this->l('Photos'), 'cols' => [
                        ['img', $this->l('Photo'), 'image'], ['cap', $this->l('Légende'), $t],
                    ]],
                ],
                'images' => [],
                'settings' => [
                    ['key' => 'cols', 'label' => $this->l('Colonnes'), 'type' => 'select',
                        'options' => [['2', '2'], ['3', '3'], ['4', '4']], 'default' => '4'],
                ],
                'template' => 'gallery',
            ],
            'quote' => [
                'label' => $this->l('Citation'),
                'icon' => 'quote-left',
                'fields' => [
                    ['key' => 'quote', 'label' => $this->l('Citation'), 'type' => $a],
                    ['key' => 'author', 'label' => $this->l('Auteur'), 'type' => $t],
                    ['key' => 'role', 'label' => $this->l('Rôle / précision'), 'type' => $t],
                ],
                'repeat' => [],
                'images' => [['slot' => 'avatar', 'label' => $this->l('Portrait (optionnel)')]],
                'settings' => [],
                'template' => 'quote',
            ],
            'cta' => [
                'label' => $this->l('Appel à l\'action'),
                'icon' => 'bullhorn',
                'fields' => [
                    ['key' => 'title', 'label' => $this->l('Titre'), 'type' => $a],
                    ['key' => 'text', 'label' => $this->l('Texte'), 'type' => $a],
                ],
                'repeat' => [
                    ['grp' => 'buttons', 'label' => $this->l('Boutons'), 'max' => 2, 'cols' => [
                        ['label', $this->l('Libellé'), $t], ['href', $this->l('Lien (URL)'), $t],
                    ]],
                ],
                'images' => [],
                'settings' => [
                    ['key' => 'style', 'label' => $this->l('Style de fond'), 'type' => 'select',
                        'options' => [['dark', $this->l('Sombre')], ['light', $this->l('Clair')], ['accent', $this->l('Accent')]], 'default' => 'dark'],
                ],
                'template' => 'cta',
            ],
        ];
    }

    /** Look up one catalog entry (null if the type is unknown / retired). */
    public function sectionType($type)
    {
        $cat = $this->sectionCatalog();
        return isset($cat[$type]) ? $cat[$type] : null;
    }

    /* =====================================================================
       DYNAMIC BUILDER — back-office action routing
       ===================================================================== */
    private function handleDynamic()
    {
        $out = '';

        // ---- page-level actions ----
        if (Tools::isSubmit('submitDynNewPage')) {
            $slug = TwizaBuilder::sanitizeSlug(Tools::getValue('dyn_slug'));
            $titles = $this->postTitles('dyn_title');
            if (TwizaBuilder::slugReserved($slug)) {
                $out .= $this->displayError($this->l('Identifiant d\'URL (slug) invalide ou réservé.'));
            } elseif (TwizaBuilder::slugExists($slug)) {
                $out .= $this->displayError($this->l('Ce slug existe déjà.'));
            } else {
                $id = TwizaBuilder::createPage($slug, $titles);
                $out .= $id
                    ? $this->displayConfirmation($this->l('Page créée.'))
                    : $this->displayError($this->l('Création impossible.'));
                if ($id) {
                    $this->dynSelected = $id;
                }
            }
        }

        if (Tools::isSubmit('submitDynPageMeta')) {
            $id = (int) Tools::getValue('dyn_page');
            $ok = TwizaBuilder::updatePage(
                $id,
                Tools::getValue('dyn_slug'),
                (int) Tools::getValue('dyn_active'),
                $this->postTitles('dyn_title'),
                $this->postTitles('dyn_meta_title'),
                $this->postTitles('dyn_meta_desc')
            );
            $out .= $ok
                ? $this->displayConfirmation($this->l('Réglages de la page enregistrés.'))
                : $this->displayError($this->l('Slug invalide ou déjà utilisé.'));
            $this->dynSelected = $id;
        }

        if (Tools::getValue('dynAction') === 'delPage' && ($id = (int) Tools::getValue('dyn_page'))) {
            TwizaBuilder::deletePage($id);
            $out .= $this->displayConfirmation($this->l('Page supprimée.'));
        }
        if (Tools::getValue('dynAction') === 'togglePage' && ($id = (int) Tools::getValue('dyn_page'))) {
            TwizaBuilder::togglePage($id);
            $this->dynSelected = $id;
        }

        // ---- section-level actions ----
        if (Tools::getValue('dynAction') === 'addSection') {
            $id = (int) Tools::getValue('dyn_page');
            $type = Tools::getValue('dyn_type');
            if ($id && $this->sectionType($type)) {
                TwizaBuilder::createSection($id, $type);
                $out .= $this->displayConfirmation($this->l('Section ajoutée.'));
            }
            $this->dynSelected = $id;
        }
        if (Tools::getValue('dynAction') === 'delSection' && ($sid = (int) Tools::getValue('dyn_section'))) {
            $s = TwizaBuilder::getSection($sid);
            TwizaBuilder::deleteSection($sid);
            $out .= $this->displayConfirmation($this->l('Section supprimée.'));
            if ($s) {
                $this->dynSelected = (int) $s['id_twiza_page'];
            }
        }
        if (Tools::getValue('dynAction') === 'toggleSection' && ($sid = (int) Tools::getValue('dyn_section'))) {
            $s = TwizaBuilder::getSection($sid);
            TwizaBuilder::toggleSection($sid);
            if ($s) {
                $this->dynSelected = (int) $s['id_twiza_page'];
            }
        }
        if (Tools::getValue('dynAction') === 'moveSection' && ($sid = (int) Tools::getValue('dyn_section'))) {
            $s = TwizaBuilder::getSection($sid);
            TwizaBuilder::moveSection($sid, Tools::getValue('dir') === 'up' ? 'up' : 'down');
            if ($s) {
                $this->dynSelected = (int) $s['id_twiza_page'];
            }
        }

        if (Tools::isSubmit('submitDynSection')) {
            $out .= $this->saveDynSection();
        }

        return $out;
    }

    /** id of the page to pre-open in the builder after an action. */
    private $dynSelected = 0;

    /** Collect a per-language POST field name[id_lang] => value. */
    private function postTitles($field)
    {
        $vals = Tools::getValue($field);
        $out = [];
        if (is_array($vals)) {
            foreach ($vals as $idLang => $v) {
                $out[(int) $idLang] = trim((string) $v);
            }
        }
        return $out;
    }

    /** Persist one section's text (FR/AR), settings, and uploaded/reset images. */
    private function saveDynSection()
    {
        $sid = (int) Tools::getValue('dyn_section');
        $section = TwizaBuilder::getSection($sid);
        if (!$section) {
            return $this->displayError($this->l('Section introuvable.'));
        }
        $def = $this->sectionType($section['type']);
        if (!$def) {
            return $this->displayError($this->l('Type de section inconnu.'));
        }
        $idPage = (int) $section['id_twiza_page'];
        $this->dynSelected = $idPage;

        $langs = Language::getLanguages(true);
        $post = Tools::getValue('s');
        if (!is_array($post)) {
            $post = [];
        }

        // ---- per-language payload (scalars + text repeatables) ----
        $payloadPerLang = [];
        foreach ($langs as $l) {
            $idLang = (int) $l['id_lang'];
            $rec = [];
            foreach ($def['fields'] as $f) {
                $k = $f['key'];
                $rec[$k] = isset($post[$k][$idLang]) ? trim($post[$k][$idLang]) : '';
            }
            foreach ($def['repeat'] as $rep) {
                $grp = $rep['grp'];
                $rec[$grp] = [];
                $rows = isset($post[$grp]) && is_array($post[$grp]) ? $post[$grp] : [];
                ksort($rows, SORT_NUMERIC);
                // Preserve the submitted row index so text rows stay aligned with
                // their image columns (which are keyed grp__index__col). Gaps are
                // harmless — the front resolver iterates by max index and templates
                // guard on empty values.
                foreach ($rows as $idx => $row) {
                    $r = [];
                    foreach ($rep['cols'] as $col) {
                        $ck = $col[0];
                        $ctype = isset($col[2]) ? $col[2] : 'text';
                        if ($ctype === 'image') {
                            continue; // images are language-neutral (handled below)
                        }
                        $r[$ck] = isset($row[$ck][$idLang]) ? trim($row[$ck][$idLang]) : '';
                    }
                    $rec[$grp][(int) $idx] = $r;
                }
            }
            $payloadPerLang[$idLang] = $rec;
        }

        // ---- settings (language-neutral) ----
        $settings = [];
        $sPost = Tools::getValue('opt');
        foreach ($def['settings'] as $st) {
            $k = $st['key'];
            $settings[$k] = (is_array($sPost) && isset($sPost[$k])) ? $sPost[$k] : (isset($st['default']) ? $st['default'] : '');
        }

        TwizaBuilder::saveSectionText($sid, $payloadPerLang, $settings);

        // ---- images (fixed slots + repeatable image cols) ----
        $errors = $this->saveDynSectionImages($sid, $section, $def);

        if ($errors) {
            return $this->displayError(implode('<br>', $errors));
        }
        return $this->displayConfirmation($this->l('Section enregistrée.'));
    }

    /** Handle uploads + resets for a section; returns an array of error strings. */
    private function saveDynSectionImages($sid, $section, $def)
    {
        $this->ensureUploadDir(TwizaBuilder::UPLOAD_SUB);
        $dir = TwizaBuilder::uploadDir();
        $imgMap = is_array($section['images']) ? $section['images'] : [];
        $errors = [];

        // gather the list of image slots: fixed + repeatable image cols present in POST
        $slots = [];
        foreach ($def['images'] as $im) {
            $slots[] = $im['slot'];
        }
        foreach ($def['repeat'] as $rep) {
            $grp = $rep['grp'];
            $hasImgCol = false;
            $imgCols = [];
            foreach ($rep['cols'] as $col) {
                if ((isset($col[2]) ? $col[2] : 'text') === 'image') {
                    $hasImgCol = true;
                    $imgCols[] = $col[0];
                }
            }
            if (!$hasImgCol) {
                continue;
            }
            // Collect every row index this group might touch: submitted text rows
            // (under s[grp]), rows with a file upload ($_FILES img_grp__i__col),
            // and rows that already have a stored image.
            $indices = [];
            $sPost = Tools::getValue('s');
            if (is_array($sPost) && isset($sPost[$grp]) && is_array($sPost[$grp])) {
                $indices = array_keys($sPost[$grp]);
            }
            foreach (array_keys($_FILES) as $fk) {
                if (strpos($fk, 'img_' . $grp . '__') === 0) {
                    $parts = explode('__', $fk);
                    if (isset($parts[1])) {
                        $indices[] = (int) $parts[1];
                    }
                }
            }
            foreach ($imgMap as $key => $_) {
                if (strpos($key, $grp . '__') === 0) {
                    $indices[] = (int) explode('__', $key)[1];
                }
            }
            $indices = array_unique(array_map('intval', $indices));
            foreach ($indices as $i) {
                foreach ($imgCols as $ck) {
                    $slots[] = $grp . '__' . $i . '__' . $ck;
                }
            }
        }

        foreach ($slots as $slot) {
            $field = 'img_' . $slot;
            if (!empty($_FILES[$field]['name']) && empty($_FILES[$field]['error'])) {
                $err = ImageManager::validateUpload($_FILES[$field], 4 * 1024 * 1024);
                if ($err) {
                    $errors[] = $slot . ': ' . $err;
                    continue;
                }
                $ext = strtolower(pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION));
                $ext = in_array($ext, ['jpg', 'jpeg', 'png', 'webp']) ? $ext : 'jpg';
                $filename = 's' . (int) $sid . '_' . preg_replace('/[^a-z0-9_]/i', '', $slot) . '_' . time() . '.' . $ext;
                if (move_uploaded_file($_FILES[$field]['tmp_name'], $dir . $filename)) {
                    if (!empty($imgMap[$slot]) && file_exists($dir . $imgMap[$slot])) {
                        @unlink($dir . $imgMap[$slot]);
                    }
                    $imgMap[$slot] = $filename;
                } else {
                    $errors[] = $slot . ': ' . $this->l('échec du téléversement');
                }
            }
            if (Tools::getValue('reset_' . $slot)) {
                if (!empty($imgMap[$slot]) && file_exists($dir . $imgMap[$slot])) {
                    @unlink($dir . $imgMap[$slot]);
                }
                unset($imgMap[$slot]);
            }
        }

        // Prune images for rows removed in the builder. For any image-col group
        // that also has a text col, live rows are always submitted under s[grp];
        // an img key whose index is absent there means its row was deleted.
        $sPost = Tools::getValue('s');
        foreach ($def['repeat'] as $rep) {
            $grp = $rep['grp'];
            $hasImgCol = false;
            $hasTextCol = false;
            foreach ($rep['cols'] as $col) {
                if ((isset($col[2]) ? $col[2] : 'text') === 'image') {
                    $hasImgCol = true;
                } else {
                    $hasTextCol = true;
                }
            }
            if (!$hasImgCol || !$hasTextCol) {
                continue; // can't reliably tell live rows for a pure-image group
            }
            $live = (is_array($sPost) && isset($sPost[$grp]) && is_array($sPost[$grp]))
                ? array_map('intval', array_keys($sPost[$grp])) : [];
            foreach (array_keys($imgMap) as $key) {
                if (strpos($key, $grp . '__') !== 0) {
                    continue;
                }
                $idx = (int) explode('__', $key)[1];
                if (!in_array($idx, $live, true)) {
                    if ($imgMap[$key] && file_exists($dir . $imgMap[$key])) {
                        @unlink($dir . $imgMap[$key]);
                    }
                    unset($imgMap[$key]);
                }
            }
        }

        TwizaBuilder::saveSectionImages($sid, $imgMap);
        return $errors;
    }

    /* =====================================================================
       DYNAMIC BUILDER — back-office rendering
       ===================================================================== */
    private function renderDynamic()
    {
        $langs = Language::getLanguages(true);
        $pages = TwizaBuilder::getPages();

        // which page is open? explicit selection > post-action selection > first page
        $sel = (int) Tools::getValue('dyn_page');
        if (!$sel && $this->dynSelected) {
            $sel = (int) $this->dynSelected;
        }
        $current = $sel ? TwizaBuilder::getPage($sel) : null;
        if (!$current && $pages) {
            $current = TwizaBuilder::getPage((int) $pages[0]['id_twiza_page']);
        }

        $catalog = $this->sectionCatalog();
        $catalogList = [];
        foreach ($catalog as $key => $def) {
            $catalogList[] = ['key' => $key, 'label' => $def['label'], 'icon' => isset($def['icon']) ? $def['icon'] : 'puzzle-piece'];
        }

        // build the section view models for the open page
        $sections = [];
        if ($current) {
            $raw = TwizaBuilder::getSections((int) $current['id_twiza_page']);
            $total = count($raw);
            $refLang = (int) $langs[0]['id_lang'];
            foreach ($raw as $idx => $s) {
                $def = $this->sectionType($s['type']);
                // Precompute the live row index list per repeatable group (union of
                // payload rows + image-key indices), so the template just iterates.
                $rowIdx = [];
                if ($def) {
                    foreach ($def['repeat'] as $rep) {
                        $grp = $rep['grp'];
                        $set = [];
                        $rows = isset($s['payload'][$refLang][$grp]) && is_array($s['payload'][$refLang][$grp])
                            ? $s['payload'][$refLang][$grp] : [];
                        foreach (array_keys($rows) as $k) {
                            $set[(int) $k] = true;
                        }
                        foreach (array_keys(is_array($s['images']) ? $s['images'] : []) as $imKey) {
                            if (strpos($imKey, $grp . '__') === 0) {
                                $parts = explode('__', $imKey);
                                if (isset($parts[1])) {
                                    $set[(int) $parts[1]] = true;
                                }
                            }
                        }
                        $keys = array_keys($set);
                        sort($keys, SORT_NUMERIC);
                        $rowIdx[$grp] = $keys;
                    }
                }
                $sections[] = [
                    'id' => (int) $s['id_twiza_section'],
                    'type' => $s['type'],
                    'active' => (int) $s['active'],
                    'known' => (bool) $def,
                    'label' => $def ? $def['label'] : $s['type'],
                    'is_first' => $idx === 0,
                    'is_last' => $idx === $total - 1,
                    'def' => $def,
                    'settings' => $s['settings'],
                    'images' => $s['images'],
                    'payload' => $s['payload'],
                    'rowidx' => $rowIdx,
                ];
            }
        }

        $base = $this->configureBaseUrl() . '&tw_page=dyn';
        $frontBase = $this->context->shop->getBaseURL(true) . 'index.php?fc=module&module=twizacontent&controller=page&slug=';

        $this->context->smarty->assign([
            'dyn_base' => $base,
            'dyn_front_base' => $frontBase,
            'dyn_upload_base' => TwizaBuilder::uploadUrl(),
            'dyn_langs' => $langs,
            'dyn_ref_lang' => (int) $langs[0]['id_lang'],
            'dyn_pages' => $pages,
            'dyn_current' => $current,
            'dyn_sections' => $sections,
            'dyn_catalog' => $catalogList,
        ]);

        return $this->display(__FILE__, 'views/templates/admin/dynamic.tpl');
    }

    /* =====================================================================
       DYNAMIC BUILDER — front resolution (called by the page controller)
       Returns an ordered list of resolved sections ready for the template.
       ===================================================================== */
    public function resolveDynamicPage($slug, $idLang)
    {
        TwizaBuilder::ensureTables();
        $page = TwizaBuilder::getPageBySlug($slug, true);
        if (!$page) {
            return null;
        }
        $out = ['page' => $page, 'sections' => []];
        foreach (TwizaBuilder::getSections((int) $page['id_twiza_page'], true) as $s) {
            $def = $this->sectionType($s['type']);
            if (!$def) {
                continue; // retired type — skip gracefully
            }
            $out['sections'][] = [
                'type' => $s['type'],
                'template' => $def['template'],
                'vm' => TwizaBuilder::resolveSection($s, $idLang, $def),
            ];
        }
        return $out;
    }
}
