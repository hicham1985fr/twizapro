<?php
/**
 * Cooperative Maker.
 *
 * Adds a lightweight cooperative catalog with BO management, product
 * assignment, homepage display, and product-card badges.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/classes/Cooperative.php';

class Cooperativemaker extends Module
{
    const CONFIG_TERRITOIRES = 'COOPMAKER_TERRITOIRES';

    /** Landing page (list page) editable content — per-language base64 JSON. */
    const CONFIG_LANDING = 'COOPMAKER_LANDING';
    /** Landing page image map (language-neutral) — slot => uploaded filename. */
    const CONFIG_LANDING_IMG = 'COOPMAKER_LANDING_IMG';

    /**
     * Image slots for the list-page landing sections.
     * Default value = filename inside themes/twiza/assets/img/twiza/ (mapped to
     * the closest existing theme photo; the BO can override each with an upload).
     */
    const LANDING_IMG_SLOTS = [
        'hero'  => 'loom-zarbia.jpg',
        'band'  => 'souk-ceramics.jpg',
        'prob0' => 'ceramic.jpg',
        'prob1' => 'market-man.jpg',
        'prob2' => 'zarbia-shop.jpg',
        'prob3' => 'woman-street.jpg',
        // §3 and §4 illustrate themselves when a picture is supplied and read
        // exactly as before when it is not — hence no theme default here.
        'resp'  => '',
        'crea'  => '',
    ];

    public function __construct()
    {
        $this->name = 'cooperativemaker';
        $this->tab = 'front_office_features';
        $this->version = '1.0.3';
        $this->author = 'Ali Bouhtak';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Cooperative Maker');
        $this->description = $this->l('Manage TWIZA cooperatives and assign products to them.');
        $this->ps_versions_compliancy = ['min' => '1.7.0.0', 'max' => _PS_VERSION_];
        $this->confirmUninstall = $this->l('Uninstalling will remove all cooperative data.');
    }

    public function install()
    {
        return parent::install()
            && $this->installDb()
            && $this->installConfig()
            && $this->installTab()
            && $this->registerHook('displayHeader')
            && $this->registerHook('displayCooperativesHome')
            && $this->registerHook('displayProductAdditionalInfo')
            && $this->registerHook('actionPresentProductListing')
            && $this->registerHook('actionPresentProduct')
            && $this->registerHook('actionProductDelete');
    }

    public function uninstall()
    {
        return $this->uninstallTab()
            && $this->uninstallDb()
            && Configuration::deleteByName(self::CONFIG_TERRITOIRES)
            && Configuration::deleteByName(self::CONFIG_LANDING)
            && Configuration::deleteByName(self::CONFIG_LANDING_IMG)
            && parent::uninstall();
    }

    protected function installDb()
    {
        return $this->executeSqlFile('install');
    }

    protected function uninstallDb()
    {
        return $this->executeSqlFile('uninstall');
    }

    protected function executeSqlFile($name)
    {
        $file = __DIR__ . '/sql/' . $name . '.sql';
        if (!file_exists($file)) {
            return false;
        }

        $sql = str_replace(
            ['PREFIX_', 'ENGINE_TYPE'],
            [_DB_PREFIX_, _MYSQL_ENGINE_],
            file_get_contents($file)
        );
        $statements = preg_split('/;\s*[\r\n]+/', $sql);

        foreach ($statements as $statement) {
            $statement = trim($statement);
            if ($statement !== '' && !Db::getInstance()->execute($statement)) {
                return false;
            }
        }

        return true;
    }

    protected function installConfig()
    {
        $territoires = [
            ['id' => 11, 'name' => 'Khémisset'],
            ['id' => 12, 'name' => 'Bejaâd'],
        ];

        return Configuration::updateValue(self::CONFIG_TERRITOIRES, json_encode($territoires));
    }

    protected function installTab()
    {
        $idParent = (int) Tab::getIdFromClassName('AdminCatalog');
        if (!$idParent) {
            $idParent = 0;
        }

        $tab = new Tab();
        $tab->active = 1;
        $tab->class_name = 'AdminCooperatives';
        $tab->module = $this->name;
        $tab->id_parent = $idParent;
        $tab->name = [];

        foreach (Language::getLanguages(true) as $lang) {
            $tab->name[(int) $lang['id_lang']] = 'Coopératives';
        }

        return $tab->add();
    }

    protected function uninstallTab()
    {
        $idTab = (int) Tab::getIdFromClassName('AdminCooperatives');
        if ($idTab) {
            $tab = new Tab($idTab);
            return $tab->delete();
        }

        return true;
    }

    /**
     * TEMPORARY: hides the territoire badge on the front-office cooperative
     * cards (home section, list page, detail page). Front-office display
     * only — the back office keeps showing and editing the territoire.
     * Flip to false to bring the badge back everywhere at once.
     */
    const HIDE_TERRITOIRE_BADGE = true;

    public static function getTerritoires()
    {
        $decoded = json_decode((string) Configuration::get(self::CONFIG_TERRITOIRES), true);
        if (!is_array($decoded) || !$decoded) {
            $decoded = [
                ['id' => 11, 'name' => 'Khémisset'],
                ['id' => 12, 'name' => 'Bejaâd'],
            ];
        }

        return $decoded;
    }

    public static function getTerritoireName($idTerritoire)
    {
        foreach (self::getTerritoires() as $territoire) {
            if ((int) $territoire['id'] === (int) $idTerritoire) {
                return $territoire['name'];
            }
        }

        return '';
    }

    public function hookDisplayHeader()
    {
        // The asset is served behind a 7-day CDN cache. registerStylesheet emits
        // a query-less URL, so the CDN keeps serving stale CSS after edits. Emit
        // the <link> ourselves with an mtime version so every CSS change yields a
        // fresh URL (new cache key) and the CDN/browser re-fetch automatically.
        $version = (int) @filemtime(_PS_MODULE_DIR_ . $this->name . '/views/css/front.css');
        $href = $this->getPathUri() . 'views/css/front.css?v=' . $version;

        return '<link rel="stylesheet" href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" media="all">';
    }

    public function hookDisplayCooperativesHome($params)
    {
        // The homepage section is a shop-by-maker entry point now, so it shows
        // six (two rows of the 3-column grid) and puts cooperatives that
        // actually have products first — several active ones hold none yet, and
        // a "0 produit(s)" card invites a click onto an empty shelf. Ordering
        // rather than filtering: if none had products the section would vanish,
        // and the cooperatives are worth showing either way.
        $cooperatives = $this->prepareCooperatives(
            Cooperative::getCooperatives((int) $this->context->language->id, true)
        );
        usort($cooperatives, function ($a, $b) {
            return (int) $b['products_count'] <=> (int) $a['products_count'];
        });
        $cooperatives = array_slice($cooperatives, 0, 6);

        $this->context->smarty->assign([
            'cooperatives' => $cooperatives,
            'fallback_cooperatives' => isset($params['fallback']) ? $params['fallback'] : [],
            'fallback_img' => isset($params['fallback_img']) ? $params['fallback_img'] : '',
            'pin' => isset($params['pin']) ? $params['pin'] : '',
            'hide_territoire' => self::HIDE_TERRITOIRE_BADGE,
        ]);

        return $this->display(__FILE__, 'views/templates/hook/home_cooperatives.tpl');
    }

    /**
     * Product page: show a "made by this cooperative" badge under the
     * add-to-cart form for each cooperative the product is assigned to.
     */
    public function hookDisplayProductAdditionalInfo($params)
    {
        $idProduct = 0;
        if (!empty($params['product'])) {
            $product = $params['product'];
            if (is_array($product) && isset($product['id_product'])) {
                $idProduct = (int) $product['id_product'];
            } elseif (is_array($product) && isset($product['id'])) {
                $idProduct = (int) $product['id'];
            } elseif (is_object($product) && isset($product->id)) {
                $idProduct = (int) $product->id;
            }
        }

        if (!$idProduct) {
            return '';
        }

        $rows = Cooperative::getProductCooperatives($idProduct, (int) $this->context->language->id);
        if (!$rows) {
            return '';
        }

        $badges = [];
        foreach ($rows as $row) {
            /* Not `new Cooperative(...)`: the id belongs to twizasolidarity now,
               and the ObjectModel would look for it in the retired table, find
               nothing, and leave every card without an image or a count. */
            $cooperative = Cooperative::viewOf((int) $row['id_cooperative']);
            if (!Validate::isLoadedObject($cooperative)) {
                continue;
            }
            $badges[] = [
                'name' => trim((string) $row['name']),
                'url' => $this->getCooperativeUrl($row),
                'image_url' => $cooperative->getImageUrl(),
            ];
        }

        if (!$badges) {
            return '';
        }

        $this->context->smarty->assign([
            'coop_badges' => $badges,
        ]);

        return $this->display(__FILE__, 'views/templates/hook/product_badge.tpl');
    }

    /**
     * A deleted product must not stay assigned to a cooperative.
     *
     * PrestaShop knows nothing about cooperative_product, so without this the
     * row survives its product — and it is not merely untidy: the home page
     * ranks cooperatives by how many rows they hold and shows the top six, so
     * orphans inflate a cooperative's rank and can float an empty one onto the
     * front page.
     */
    public function hookActionProductDelete($params)
    {
        $idProduct = 0;
        if (isset($params['id_product'])) {
            $idProduct = (int) $params['id_product'];
        } elseif (!empty($params['product']) && isset($params['product']->id)) {
            $idProduct = (int) $params['product']->id;
        }

        if (!$idProduct) {
            return;
        }

        Db::getInstance()->delete('cooperative_product', 'id_product = ' . $idProduct);
    }

    public function hookActionPresentProductListing($params)
    {
        $this->addCooperativeToPresentedProduct($params);
    }

    public function hookActionPresentProduct($params)
    {
        $this->addCooperativeToPresentedProduct($params);
    }

    protected function addCooperativeToPresentedProduct(&$params)
    {
        if (empty($params['presentedProduct'])) {
            return;
        }

        $idProduct = 0;
        if (isset($params['presentedProduct']['id_product'])) {
            $idProduct = (int) $params['presentedProduct']['id_product'];
        } elseif (isset($params['presentedProduct']['id'])) {
            $idProduct = (int) $params['presentedProduct']['id'];
        }

        if (!$idProduct) {
            return;
        }

        $rows = Cooperative::getProductCooperatives($idProduct, (int) $this->context->language->id);
        if (!$rows) {
            return;
        }

        $cooperatives = [];
        foreach ($rows as $row) {
            $cooperatives[] = [
                'id_cooperative' => (int) $row['id_cooperative'],
                'name' => $row['name'],
                'url' => $this->getCooperativeUrl($row),
            ];
        }

        // Full list for templates that show every cooperative, plus a single
        // entry for backward-compatible card badges that expect one.
        $params['presentedProduct']['cooperatives'] = $cooperatives;
        $params['presentedProduct']['cooperative'] = $cooperatives[0];
    }

    public function prepareCooperatives(array $rows)
    {
        foreach ($rows as &$row) {
            $row = $this->applyLangFallback($row);
            $row['name'] = trim((string) $row['name']);
            $row['image_url'] = $this->getPathUri() . 'views/img/placeholder.svg';
            /* Not `new Cooperative(...)`: the id belongs to twizasolidarity now,
               and the ObjectModel would look for it in the retired table, find
               nothing, and leave every card without an image or a count. */
            $cooperative = Cooperative::viewOf((int) $row['id_cooperative']);
            if (Validate::isLoadedObject($cooperative)) {
                $row['image_url'] = $cooperative->getImageUrl();
                $row['products_count'] = $cooperative->countProducts();
            } else {
                $row['products_count'] = 0;
            }
            // TEMPORARY: every cooperative sits in territoire 11 (Khémisset), so
            // the badge repeats the same word on every card and says nothing.
            // Blanked here rather than in getTerritoireName() — the BO list
            // column and the territoire dropdown still need the real name.
            $row['territoire_name'] = self::HIDE_TERRITOIRE_BADGE
                ? ''
                : self::getTerritoireName((int) $row['id_territoire']);
            $row['url'] = $this->getCooperativeUrl($row);
        }
        unset($row);

        return $rows;
    }

    protected function applyLangFallback(array $row)
    {
        if (!empty($row['name']) && !empty($row['description']) && !empty($row['link_rewrite'])) {
            return $row;
        }

        $fallback = Db::getInstance()->getRow(
            'SELECT name, description, link_rewrite
             FROM `' . _DB_PREFIX_ . 'cooperative_lang`
             WHERE id_cooperative = ' . (int) $row['id_cooperative'] . '
             AND (name != "" OR description != "" OR link_rewrite != "")
             ORDER BY id_lang = ' . (int) Configuration::get('PS_LANG_DEFAULT') . ' DESC, id_lang ASC'
        );

        if ($fallback) {
            foreach (['name', 'description', 'link_rewrite'] as $field) {
                if (empty($row[$field]) && !empty($fallback[$field])) {
                    $row[$field] = $fallback[$field];
                }
            }
        }

        return $row;
    }

    public function getCooperativeUrl(array $cooperative)
    {
        return $this->context->link->getModuleLink($this->name, 'detail', [
            'id_cooperative' => (int) $cooperative['id_cooperative'],
            'rewrite' => isset($cooperative['link_rewrite']) ? $cooperative['link_rewrite'] : '',
        ]);
    }

    public function getListUrl()
    {
        return $this->context->link->getModuleLink($this->name, 'list');
    }

    /* =====================================================================
       LANDING PAGE (list page) — BO editor + front content
       Mirrors the twizacontent editor recipe: *Defaults(iso) ⊕ stored
       (base64 JSON per lang) + resolved images/hrefs. Icons are template-side
       by position; imagery maps to existing theme photos by default.
       ===================================================================== */

    public function getContent()
    {
        $output = '';
        if (Tools::isSubmit('submitCoopLanding')) {
            $output .= $this->saveLanding();
        }

        return $output . $this->renderLandingForm();
    }

    private function configureBaseUrl()
    {
        return AdminController::$currentIndex . '&configure=' . $this->name
            . '&token=' . Tools::getAdminTokenLite('AdminModules');
    }

    private function ensureLandingDir()
    {
        $dir = _PS_MODULE_DIR_ . $this->name . '/uploads/landing/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        if (is_dir($dir) && !file_exists($dir . 'index.php')) {
            @file_put_contents($dir . 'index.php', "<?php\nheader('Location: ../');\n");
        }

        return is_dir($dir);
    }

    private function landingUploadsUrl()
    {
        return $this->context->shop->getBaseURL(true) . 'modules/' . $this->name . '/uploads/landing/';
    }

    private function landingThemeImgUrl()
    {
        return $this->context->shop->getBaseURL(true) . 'themes/twiza/assets/img/twiza/';
    }

    private function landingIsoOf($idLang)
    {
        $iso = Language::getIsoById((int) $idLang);

        return $iso ?: 'fr';
    }

    /**
     * Key under which the image map holds the variant of $slot drawn for $iso.
     *
     * One slot is normally one picture for every language, which is right for a
     * photograph and wrong for artwork whose labels are painted into the pixels:
     * that only reads in the language it was drawn in. Such a slot carries
     * `slot__fr` / `slot__ar` beside the shared `slot`. A language with no
     * variant falls back to the shared upload and then to the theme file, so
     * French-only artwork leaves the Arabic page exactly as it was.
     * (twizacontent carries the same convention, slot for slot.)
     */
    private function landingImgVariantKey($slot, $iso)
    {
        return $slot . '__' . $iso;
    }

    /** The theme's own twin of $file for $iso — `name-ar.jpg` beside `name.jpg`. */
    private function landingThemeImgTwin($file, $iso)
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
     * upload, else the theme file. A slot declared with an empty default
     * resolves to '' rather than to the image directory, so the template can
     * test it and leave the section as it was.
     */
    private function landingResolveImg($slot, $default, $imgMap, $iso = null)
    {
        if ($iso === null) {
            $iso = $this->context->language ? $this->context->language->iso_code : 'fr';
        }
        $dir = _PS_MODULE_DIR_ . $this->name . '/uploads/landing/';
        foreach ([$this->landingImgVariantKey($slot, $iso), $slot] as $key) {
            if (!empty($imgMap[$key]) && file_exists($dir . $imgMap[$key])) {
                return $this->landingUploadsUrl() . $imgMap[$key];
            }
        }
        if ($default === '') {
            return '';
        }

        return $this->landingThemeImgUrl() . $this->landingThemeImgTwin($default, $iso);
    }

    /**
     * One image field for the back office: the shared slot, plus an upload row
     * per language so a French-only artwork can be seen, replaced and removed
     * from the tab it belongs to rather than only from code.
     */
    private function landingBoImageField($slot, $label, $default, $imgMap)
    {
        $dir = _PS_MODULE_DIR_ . $this->name . '/uploads/landing/';
        $variants = [];
        $any = false;
        foreach (Language::getLanguages(true) as $l) {
            $key = $this->landingImgVariantKey($slot, $l['iso_code']);
            $has = !empty($imgMap[$key]) && file_exists($dir . $imgMap[$key]);
            $any = $any || $has;
            $variants[] = [
                'key' => $key,
                'iso' => $l['iso_code'],
                'name' => $l['name'],
                'url' => $has ? $this->landingUploadsUrl() . $imgMap[$key] : '',
            ];
        }

        return [
            'slot' => $slot,
            'label' => $label,
            'url' => $this->landingResolveImg($slot, $default, $imgMap),
            'variants' => $variants,
            'has_variant' => $any,
        ];
    }

    /** Delete the file $imgMap[$key] points at, if it is still there. */
    private function landingDropImg($dir, array $imgMap, $key)
    {
        if (!empty($imgMap[$key]) && file_exists($dir . $imgMap[$key])) {
            @unlink($dir . $imgMap[$key]);
        }
    }

    private function landingPruneEmpty($arr)
    {
        foreach ($arr as $k => $v) {
            if (is_array($v)) {
                $v = $this->landingPruneEmpty($v);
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

    /** Internal object-shaped values (defaults ⊕ stored) for a language. */
    private function getLandingStored($idLang)
    {
        $iso = $this->landingIsoOf($idLang);
        $data = $this->landingDefaults($iso);

        $raw = Configuration::get(self::CONFIG_LANDING, (int) $idLang);
        if ($raw) {
            $decoded = base64_decode($raw, true);
            $stored = $decoded ? json_decode($decoded, true) : null;
            if (is_array($stored)) {
                $stored = $this->landingPruneEmpty($stored);
                $data = array_replace_recursive($data, $stored);
            }
        }

        return $data;
    }

    /** Front-facing resolved content: editable copy + image URLs + CTA hrefs. */
    public function getLandingContent($idLang)
    {
        $idLang = (int) $idLang;
        $out = $this->getLandingStored($idLang);

        // trust: flat list of strings on the front → unwrap {v} rows.
        $out['r_trust'] = [];
        $stored = $this->getLandingStored($idLang);
        if (!empty($stored['r_trust']) && is_array($stored['r_trust'])) {
            foreach ($stored['r_trust'] as $row) {
                $out['r_trust'][] = isset($row['v']) ? $row['v'] : '';
            }
        }

        // resolved images
        $imgMap = json_decode(Configuration::get(self::CONFIG_LANDING_IMG), true) ?: [];
        $out['img'] = [];
        foreach (self::LANDING_IMG_SLOTS as $slot => $default) {
            $out['img'][$slot] = $this->landingResolveImg($slot, $default, $imgMap, $this->landingIsoOf($idLang));
        }

        // resolved CTA hrefs (labels are editable, targets resolved here)
        $link = $this->context->link;
        $out['contact_url'] = $link->getPageLink('contact', true, $idLang);
        // « Rejoindre l'écosystème TWIZA » is a maker asking to sell, and the
        // brief TWIZA_Formulaire_Devenir_Partenaire_Redirection is explicit that
        // a partnership CTA — « dans le menu, le footer ou toute autre zone du
        // site » — must open the partnership form, never the customer-support
        // one. twizacontent owns that page; ?profil=artisan arrives at the form
        // with « Artisan / Coopérative » already selected.
        $out['partner_url'] = $link->getModuleLink('twizacontent', 'partner', ['profil' => 'artisan'], null, $idLang);
        $out['anchor_coops'] = '#coop-createurs';
        $out['anchor_reponse'] = '#coop-reponse';

        return $out;
    }

    /* ----- schema ----- */

    private function landingScalarKeys()
    {
        return [
            // 1 · hero
            'h_eyebrow', 'h_h1', 'h_p1', 'h_p2', 'h_cta1', 'h_cta2',
            // 2 · pourquoi inventer twiza
            'q_eyebrow', 'q_h2', 'q_sub',
            'q_band_l_label', 'q_band_l_sub', 'q_band_l_amount', 'q_band_l_note',
            'q_band_c_title', 'q_band_c_note1', 'q_band_c_note2',
            'q_band_r_label', 'q_band_r_amount', 'q_band_r_note', 'q_band_r_sub',
            'q_cards_head',
            'q_ban_pill1', 'q_ban_pill2', 'q_ban_text', 'q_ban_cta',
            // 3 · notre réponse
            'r_eyebrow', 'r_h1', 'r_sub', 'r_p', 'r_cta',
            // 4 · nos créateurs
            'c_eyebrow', 'c_h2', 'c_sub',
        ];
    }

    private function landingRepeatables()
    {
        return [
            'stats'    => ['n', 'l'], // hero key figures (icon fixed per position)
            'q_flow'   => ['t'],      // 4 value-chain steps (icon fixed per position)
            'q_cards'  => ['t', 'd'], // 4 problem cards (icon + photo fixed per position)
            'r_pillars' => ['t', 'd'],// 5 pillars (icon fixed per position)
            'r_trust'  => ['v'],      // 4 bottom reassurance items (icon fixed per position)
        ];
    }

    private function landingImageMeta()
    {
        return [
            'hero'  => $this->l('Héro — photo principale'),
            'band'  => $this->l('Chaîne de valeur — fond du bandeau'),
            'prob0' => $this->l('Carte problème 1 — savoir-faire'),
            'prob1' => $this->l('Carte problème 2 — intermédiaires'),
            'prob2' => $this->l('Carte problème 3 — marchés'),
            'prob3' => $this->l('Carte problème 4 — revenus'),
            'resp'  => $this->l('Notre réponse — visuel (optionnel)'),
            'crea'  => $this->l('Nos créateurs — visuel (optionnel)'),
        ];
    }

    private function landingFormGroups()
    {
        $text = 'text';
        $area = 'textarea';

        return [
            [
                'title' => $this->l('1 · Héro'),
                'scalars' => [
                    ['h_eyebrow', $this->l('Surtitre'), $text],
                    ['h_h1', $this->l('Titre principal (2e ligne entre <em>…</em> = orange)'), $area],
                    ['h_p1', $this->l('Paragraphe 1 (balise <b> autorisée)'), $area],
                    ['h_p2', $this->l('Paragraphe 2 (balise <b> autorisée)'), $area],
                    ['h_cta1', $this->l('Bouton 1 (plein)'), $text],
                    ['h_cta2', $this->l('Bouton 2 (contour)'), $text],
                ],
                'repeat' => [
                    ['grp' => 'stats', 'label' => $this->l('Chiffres clés (4 — icône fixe selon la position)'), 'cols' => [['n', $this->l('Nombre'), $text], ['l', $this->l('Libellé'), $text]]],
                ],
                'images' => ['hero'],
            ],
            [
                'title' => $this->l('2 · Pourquoi inventer TWIZA'),
                'scalars' => [
                    ['q_eyebrow', $this->l('Surtitre'), $text],
                    ['q_h2', $this->l('Titre (2e ligne entre <em>…</em> = orange)'), $area],
                    ['q_sub', $this->l('Chapô'), $area],
                    ['q_band_l_label', $this->l('Bandeau — bloc gauche : titre'), $text],
                    ['q_band_l_sub', $this->l('Bandeau — bloc gauche : sous-texte'), $area],
                    ['q_band_l_amount', $this->l('Bandeau — bloc gauche : montant'), $text],
                    ['q_band_l_note', $this->l('Bandeau — bloc gauche : note'), $text],
                    ['q_band_c_title', $this->l('Bandeau — centre : titre du flux'), $text],
                    ['q_band_c_note1', $this->l('Bandeau — centre : note ligne 1'), $text],
                    ['q_band_c_note2', $this->l('Bandeau — centre : note ligne 2 (orange)'), $text],
                    ['q_band_r_label', $this->l('Bandeau — bloc droit : titre'), $text],
                    ['q_band_r_amount', $this->l('Bandeau — bloc droit : montant'), $text],
                    ['q_band_r_note', $this->l('Bandeau — bloc droit : note'), $text],
                    ['q_band_r_sub', $this->l('Bandeau — bloc droit : sous-texte'), $area],
                    ['q_cards_head', $this->l('Titre des cartes (partie entre <em>…</em> = orange)'), $text],
                    ['q_ban_pill1', $this->l('Bandeau final — pastille ligne 1'), $text],
                    ['q_ban_pill2', $this->l('Bandeau final — pastille ligne 2 (orange)'), $text],
                    ['q_ban_text', $this->l('Bandeau final — texte'), $area],
                    ['q_ban_cta', $this->l('Bandeau final — bouton'), $text],
                ],
                'repeat' => [
                    ['grp' => 'q_flow', 'label' => $this->l('Étapes de la chaîne de valeur (4 — icône fixe selon la position)'), 'cols' => [['t', $this->l('Libellé'), $text]]],
                    ['grp' => 'q_cards', 'label' => $this->l('Cartes « pertes » (4 — icône + photo fixes selon la position)'), 'cols' => [['t', $this->l('Titre'), $text], ['d', $this->l('Description'), $area]]],
                ],
                'images' => ['band', 'prob0', 'prob1', 'prob2', 'prob3'],
            ],
            [
                'title' => $this->l('3 · Notre réponse'),
                'scalars' => [
                    ['r_eyebrow', $this->l('Surtitre'), $text],
                    ['r_h1', $this->l('Titre (partie entre <em>…</em> = orange)'), $area],
                    ['r_sub', $this->l('Sous-titre'), $text],
                    ['r_p', $this->l('Texte (balise <b> autorisée)'), $area],
                    ['r_cta', $this->l('Bouton central'), $text],
                ],
                'repeat' => [
                    ['grp' => 'r_pillars', 'label' => $this->l('Piliers (5 — icône fixe selon la position)'), 'cols' => [['t', $this->l('Titre'), $text], ['d', $this->l('Description'), $text]]],
                    ['grp' => 'r_trust', 'label' => $this->l('Réassurance (4 — icône fixe selon la position)'), 'cols' => [['v', $this->l('Libellé'), $text]]],
                ],
                'images' => ['resp'],
            ],
            [
                'title' => $this->l('4 · Nos créateurs (chapeau de la liste)'),
                'scalars' => [
                    ['c_eyebrow', $this->l('Surtitre'), $text],
                    ['c_h2', $this->l('Titre (2e ligne entre <em>…</em> = orange)'), $area],
                    ['c_sub', $this->l('Texte (balise <b> autorisée)'), $area],
                ],
                'repeat' => [],
                'images' => ['crea'],
                'note' => $this->l('La liste des coopératives est affichée automatiquement sous ce chapeau.'),
            ],
        ];
    }

    private function renderLandingForm()
    {
        $langs = Language::getLanguages(true);
        $perLang = [];
        foreach ($langs as $l) {
            $perLang[(int) $l['id_lang']] = $this->getLandingStored((int) $l['id_lang']);
        }

        $groups = $this->landingFormGroups();
        $imgMeta = $this->landingImageMeta();
        $imgMap = json_decode(Configuration::get(self::CONFIG_LANDING_IMG), true) ?: [];

        foreach ($groups as &$g) {
            $imgs = [];
            foreach ($g['images'] as $slot) {
                $imgs[] = $this->landingBoImageField($slot, isset($imgMeta[$slot]) ? $imgMeta[$slot] : $slot, isset(self::LANDING_IMG_SLOTS[$slot]) ? self::LANDING_IMG_SLOTS[$slot] : '', $imgMap);
            }
            $g['images'] = $imgs;
        }
        unset($g);

        $this->context->smarty->assign([
            'tw_action' => $this->configureBaseUrl(),
            'tw_langs' => $langs,
            'tw_ref_lang' => (int) $langs[0]['id_lang'],
            'tw_groups' => $groups,
            'tw_values' => $perLang,
            'tw_page_url' => $this->getListUrl(),
            'tw_panel_title' => $this->l('Page « Artisans & Coopératives »'),
            'tw_submit_name' => 'submitCoopLanding',
        ]);

        return $this->display(__FILE__, 'views/templates/admin/configure.tpl');
    }

    private function saveLanding()
    {
        $langs = Language::getLanguages(true);
        $post = Tools::getValue('m');
        if (!is_array($post)) {
            $post = [];
        }
        $scalarKeys = $this->landingScalarKeys();
        $repeatables = $this->landingRepeatables();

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
            // base64 so PrestaShop's SQL/HTML escaping never mangles JSON that
            // legitimately contains HTML (<em>/<b>).
            $values[$id] = base64_encode(json_encode($rec, JSON_UNESCAPED_UNICODE));
        }
        Configuration::updateValue(self::CONFIG_LANDING, $values);

        // images
        $this->ensureLandingDir();
        $dir = _PS_MODULE_DIR_ . $this->name . '/uploads/landing/';
        $imgMap = json_decode(Configuration::get(self::CONFIG_LANDING_IMG), true) ?: [];
        $errors = [];
        // The shared slot and its per-language variants come from the same form
        // and live in the same map, so one pass over both handles upload, replace
        // and reset — a variant used to be removable only from code.
        $keys = [];
        foreach (array_keys(self::LANDING_IMG_SLOTS) as $slot) {
            $keys[] = $slot;
            foreach (Language::getLanguages(true) as $l) {
                $keys[] = $this->landingImgVariantKey($slot, $l['iso_code']);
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
                    $this->landingDropImg($dir, $imgMap, $key);
                    $imgMap[$key] = $filename;
                } else {
                    $errors[] = $key . ': ' . $this->l('upload failed');
                }
            }
            if (Tools::getValue('reset_' . $key)) {
                $this->landingDropImg($dir, $imgMap, $key);
                unset($imgMap[$key]);
            }
        }
        Configuration::updateValue(self::CONFIG_LANDING_IMG, json_encode($imgMap, JSON_UNESCAPED_UNICODE));

        if ($errors) {
            return $this->displayError(implode('<br>', $errors));
        }

        return $this->displayConfirmation($this->l('Contenu de la page « Artisans & Coopératives » enregistré.'));
    }

    /** FR + AR default copy (internal object shape). Ported from the mockups. */
    public function landingDefaults($iso)
    {
        if ($iso === 'ar') {
            return [
                'h_eyebrow' => 'الحرفيون والتعاونيات',
                'h_h1' => "التراث لا يُحفَظ.\n<em>بل يُبعَث حيًّا.</em>",
                'h_p1' => 'في تويزا، نؤمن أن <b>المهارات</b> لا تكتسب قيمتها الكاملة إلا حين تخلق <b>فرصًا</b> لمن يحملونها.',
                'h_p2' => 'نبني <b>منظومة</b> يساهم فيها <b>الحرفيون والتعاونيات والمؤسسات والشركاء</b> و<b>المستهلكون</b> معًا في إحياء هذا التراث وتنمية مناطقنا.',
                'h_cta1' => 'انضمّ إلى منظومة تويزا',
                'h_cta2' => 'اكتشف الحرفيين والتعاونيات',
                'stats' => [
                    ['n' => '+800', 'l' => 'حرفي مُواكَب'],
                    ['n' => '+60', 'l' => 'تعاونية شريكة'],
                    ['n' => '+15', 'l' => 'منطقة ممثَّلة'],
                    ['n' => 'أثر', 'l' => 'اقتصادي واجتماعي وثقافي مستدام'],
                ],
                'q_eyebrow' => 'لماذا كان لا بدّ من ابتكار تويزا؟',
                'q_h2' => "المواهب موجودة. والأسواق كذلك.\n<em>ومع ذلك، نادرًا ما يلتقيان.</em>",
                'q_sub' => 'يملك المغرب أحد أعرق أشكال التراث الحرفي في العالم. ومع ذلك، لا يتيح النموذج الحالي لمن يصنعون هذه الثروة أن يعيشوا منها بكرامة.',
                'q_band_l_label' => 'هي تخلق القيمة',
                'q_band_l_sub' => "ثلاثة أيام من العمل\n100% صناعة يدوية",
                'q_band_l_amount' => '150 درهم',
                'q_band_l_note' => 'للحرفي(ة)',
                'q_band_c_title' => 'بين أيادٍ كثيرة…',
                'q_band_c_note1' => 'في كل مرحلة، ترتفع القيمة.',
                'q_band_c_note2' => 'إلا لمن يصنعها.',
                'q_band_r_label' => 'وتُباع للمستهلك',
                'q_band_r_amount' => '800 درهم',
                'q_band_r_note' => 'أو أكثر',
                'q_band_r_sub' => "دون اسمه،\nدون حكايته،\nدون منطقته.",
                'q_cards_head' => 'نموذجٌ يخلق <em>خسائر</em> للجميع',
                'q_ban_pill1' => 'المشكلة ليست في الموهبة.',
                'q_ban_pill2' => 'بل في طريقة ربطها بالسوق.',
                'q_ban_text' => 'حان وقت تغيير النموذج. حان وقت إعادة ربط القيمة بمن يصنعونها.',
                'q_ban_cta' => 'اكتشف كيف تغيّر تويزا قواعد اللعبة',
                'q_flow' => [
                    ['t' => 'وسطاء متعددون'],
                    ['t' => 'هوامش متتالية'],
                    ['t' => 'النقل والتخزين'],
                    ['t' => 'التسويق والتوزيع'],
                ],
                'q_cards' => [
                    ['t' => 'مهارة مبخوسة القيمة', 'd' => 'سنوات من الخبرة والشغف وإتقان الصنعة تُباع بثمن لا يعكس لا الوقت ولا الجودة ولا القيمة الحقيقية.'],
                    ['t' => 'الوسطاء يستحوذون على القيمة', 'd' => 'وسطاء كثر وهوامش كثيرة. يبقى الحرفي(ة) آخر السلسلة والأقلّ أجرًا.'],
                    ['t' => 'أسواق يصعب الوصول إليها', 'd' => 'قلة الظهور، قلة الفرص، وقلة الوسائل للوصول مباشرة إلى الزبناء المناسبين.'],
                    ['t' => 'دخل غير مستقر', 'd' => 'دخل ضعيف وغير منتظم، ونقص في الحماية والأدوات والمواكبة للتطور والاستثمار في المستقبل.'],
                ],
                'r_eyebrow' => 'جوابنا',
                'r_h1' => 'تغيير <em>قواعد</em> اللعبة.',
                'r_sub' => 'وماذا لو استعاد الحرفي أخيرًا مكانته كاملةً؟',
                'r_p' => 'نؤمن أن الحرفيين لم يعُد عليهم التكيّف مع نظام يُجحف بحقهم. <b>بل النظام هو الذي يجب أن يتطوّر.</b> تربط تويزا <b>الحرفيين والتعاونيات والمناطق والمؤسسات والشركاء</b> و<b>المستهلكين</b> ضمن نموذج فريد يخلق فيه كلٌّ منهم <b>قيمة أكبر</b>.',
                'r_cta' => 'لنبنِ حرفةً أكثر عدلاً',
                'r_pillars' => [
                    ['t' => 'التثمين', 'd' => 'إبراز المهارة.'],
                    ['t' => 'المواكبة', 'd' => 'تطوير الكفاءات.'],
                    ['t' => 'التسويق', 'd' => 'فتح أسواق جديدة.'],
                    ['t' => 'المشاركة', 'd' => 'توزيع الفرص.'],
                    ['t' => 'التنمية', 'd' => 'تنمية المناطق.'],
                ],
                'r_trust' => [
                    ['v' => 'قيمة أكبر للمبدعين'],
                    ['v' => 'فرص أكثر للجميع'],
                    ['v' => 'أسواق أوسع لمواهبنا'],
                    ['v' => 'أثر أكبر للمغرب'],
                ],
                'c_eyebrow' => 'مُبدعونا',
                'c_h2' => "لكل حرفيٍّ حكاية.\n<em>ولكل تعاونية الآن متجرها الخاص.</em>",
                'c_sub' => 'في تويزا، لا نكتفي بعرض المنتجات على الإنترنت. بل نُنشئ واجهات رقمية حقيقية يستطيع فيها كل حرفي وكل تعاونية <b>سرد حكايتهم وإبراز مهاراتهم</b> و<b>تنمية نشاطهم</b> أمام مجتمع متفاعل.',
            ];
        }

        return [
            'h_eyebrow' => 'Artisans & Coopératives',
            'h_h1' => "Le patrimoine ne se conserve pas.\n<em>Il se fait vivre.</em>",
            'h_p1' => 'Chez TWIZA, nous croyons que les <b>savoir-faire</b> ne prennent toute leur valeur que lorsqu’ils créent des <b>opportunités</b> pour celles et ceux qui les portent.',
            'h_p2' => 'Nous construisons un <b>écosystème</b> où <b>artisans, coopératives, institutions, partenaires</b> et <b>consommateurs</b> contribuent ensemble à faire vivre ce patrimoine et à développer nos territoires.',
            'h_cta1' => 'Rejoindre l’écosystème TWIZA',
            'h_cta2' => 'Découvrir les artisans & coopératives',
            'stats' => [
                ['n' => '800+', 'l' => 'Artisans accompagnés'],
                ['n' => '60+', 'l' => 'Coopératives partenaires'],
                ['n' => '15+', 'l' => 'Territoires représentés'],
                ['n' => 'Un impact', 'l' => 'économique, social et culturel durable'],
            ],
            'q_eyebrow' => 'Pourquoi fallait-il inventer TWIZA ?',
            'q_h2' => "Les talents existent. Les marchés aussi.\n<em>Pourtant, ils se rencontrent rarement.</em>",
            'q_sub' => 'Le Maroc possède l’un des plus grands patrimoines artisanaux au monde. Pourtant, le modèle actuel ne permet pas à ceux qui créent cette richesse d’en vivre pleinement.',
            'q_band_l_label' => 'Elle crée de la valeur',
            'q_band_l_sub' => "3 jours de travail\n100% fait main",
            'q_band_l_amount' => '150 DH',
            'q_band_l_note' => 'pour l’artisan(e)',
            'q_band_c_title' => 'Entre de nombreuses mains…',
            'q_band_c_note1' => 'À chaque étape, la valeur augmente.',
            'q_band_c_note2' => 'Sauf pour celui qui crée.',
            'q_band_r_label' => 'Elle est vendue au consommateur',
            'q_band_r_amount' => '800 DH',
            'q_band_r_note' => 'ou plus',
            'q_band_r_sub' => "Sans son nom,\nsans son histoire,\nsans son territoire.",
            'q_cards_head' => 'Un modèle qui crée <em>des pertes</em> pour tous',
            'q_ban_pill1' => 'Le problème n’est pas le talent.',
            'q_ban_pill2' => 'C’est la manière dont il est connecté au marché.',
            'q_ban_text' => 'Il est temps de changer le modèle. Il est temps de reconnecter la valeur à ceux qui la créent.',
            'q_ban_cta' => 'Découvrez comment TWIZA change les règles du jeu',
            'q_flow' => [
                ['t' => 'Intermédiaires multiples'],
                ['t' => 'Marges successives'],
                ['t' => 'Transport et stockage'],
                ['t' => 'Marketing et distribution'],
            ],
            'q_cards' => [
                ['t' => 'Le savoir-faire sous-valorisé', 'd' => 'Des années d’expérience, de passion et de maîtrise artisanale vendues à un prix qui ne reflète ni le temps, ni la qualité, ni la valeur réelle.'],
                ['t' => 'Les intermédiaires captent la valeur', 'd' => 'Trop d’intermédiaires, trop de marges. L’artisan(e) reste le dernier de la chaîne et le moins payé(e).'],
                ['t' => 'Des marchés difficiles d’accès', 'd' => 'Peu de visibilité, peu d’opportunités, peu de moyens pour atteindre directement les bons clients.'],
                ['t' => 'Des revenus instables', 'd' => 'Revenus faibles et irréguliers, manque de protection, d’outils et d’accompagnement pour se développer et investir dans l’avenir.'],
            ],
            'r_eyebrow' => 'Notre réponse',
            'r_h1' => 'Changer les <em>règles</em> du jeu.',
            'r_sub' => 'Et si l’artisan retrouvait enfin toute sa place ?',
            'r_p' => 'Nous croyons que les artisans ne doivent plus s’adapter à un système qui les désavantage. <b>C’est le système qui doit évoluer.</b> TWIZA connecte les <b>artisans, les coopératives, les territoires, les institutions, les partenaires</b> et les <b>consommateurs</b> au sein d’un modèle unique où chacun <b>crée davantage de valeur</b>.',
            'r_cta' => 'Construisons un artisanat plus juste',
            'r_pillars' => [
                ['t' => 'Valoriser', 'd' => 'Révéler le savoir-faire.'],
                ['t' => 'Accompagner', 'd' => 'Développer les compétences.'],
                ['t' => 'Commercialiser', 'd' => 'Ouvrir de nouveaux marchés.'],
                ['t' => 'Partager', 'd' => 'Répartir les opportunités.'],
                ['t' => 'Développer', 'd' => 'Faire grandir les territoires.'],
            ],
            'r_trust' => [
                ['v' => 'Plus de valeur pour les créateurs'],
                ['v' => 'Plus d’opportunités pour tous'],
                ['v' => 'Plus de marchés pour nos talents'],
                ['v' => 'Plus d’impact pour le Maroc'],
            ],
            'c_eyebrow' => 'Nos créateurs',
            'c_h2' => "Chaque artisan a une histoire.\n<em>Chaque coopérative possède désormais sa boutique.</em>",
            'c_sub' => 'Chez TWIZA, nous ne mettons pas seulement les produits en ligne. Nous créons de véritables vitrines digitales où chaque artisan et chaque coopérative peuvent <b>raconter leur histoire, présenter leur savoir-faire</b> et <b>développer leur activité</b> auprès d’une communauté engagée.',
        ];
    }
}
