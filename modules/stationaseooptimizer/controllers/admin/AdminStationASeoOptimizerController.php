<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Ecran unique (onglets cote client) du module :
 *   - Configuration  : URL de l'API Django + cle API + langue
 *   - Optimisation   : liste des produits/images + bouton "Optimiser avec l'IA"
 *   - Historique     : journal des optimisations deja effectuees
 *
 * Toute la logique d'appel HTTP vers Django est ici (callDjangoApi()).
 *
 * Ce que ce controleur ecrit reellement dans PrestaShop, apres optimisation :
 *   - le texte alternatif (image_lang.legend) de l'image, pour toutes les
 *     langues de la boutique (mettreAJourAltText()) ;
 *   - une ligne d'historique (ps_stationaseo_log), pour l'audit.
 * Il n'ecrit et ne remplace JAMAIS le fichier image produit lui-meme sur le
 * disque de PrestaShop : l'image optimisee (base64 renvoye par Django)
 * n'est que proposee au telechargement cote navigateur (bouton
 * "Telecharger"). Remplacer l'image du produit reste une action manuelle,
 * a la discretion de l'administrateur.
 */
class AdminStationASeoOptimizerController extends ModuleAdminController
{
    /** Nombre de produits affiches par page dans l'onglet "Optimisation". */
    const PRODUITS_PAR_PAGE = 20;

    /** Nombre de lignes affichees par page dans l'onglet "Historique". */
    const HISTORIQUE_PAR_PAGE = 15;

    public function __construct()
    {
        $this->bootstrap = true;
        $this->table = 'product';
        $this->className = 'Product';
        parent::__construct();
    }

    // ============================================================
    // AFFICHAGE
    // ============================================================

    public function initContent()
    {
        $this->addCSS($this->module->getPathUri() . 'views/css/admin.css');
        $this->addJS($this->module->getPathUri() . 'views/js/admin.js');

        $idLangDefault = (int) $this->context->language->id;

        $search = trim((string) Tools::getValue('seo_search', ''));
        $page = max(1, (int) Tools::getValue('seo_page', 1));

        $historyPage = max(1, (int) Tools::getValue('seo_history_page', 1));

        $this->context->smarty->assign([
            'seo_ajax_url' => $this->context->link->getAdminLink('AdminStationASeoOptimizer'),
            'seo_token' => $this->token,
            'seo_settings' => [
                'api_url' => Configuration::get(StationASeoOptimizer::CONFIG_API_URL),
                'api_key' => Configuration::get(StationASeoOptimizer::CONFIG_API_KEY),
                'lang' => Configuration::get(StationASeoOptimizer::CONFIG_LANG) ?: 'fr',
            ],
            'seo_search' => $search,
            'seo_products' => $this->getProductsWithCover($idLangDefault, $search, $page),
            'seo_pagination' => $this->getPagination($search, $page),
            'seo_history' => $this->getHistory($historyPage),
            'seo_history_pagination' => $this->getHistoryPagination($historyPage),
        ]);

        $this->content .= $this->context->smarty->fetch(
            $this->module->getLocalPath() . 'views/templates/admin/configure.tpl'
        );

        parent::initContent();
    }

    // ============================================================
    // DONNEES : LISTE PRODUITS + IMAGE DE COUVERTURE
    // ============================================================

    private function getProductsWithCover($idLang, $search, $page)
    {
        $idShop = (int) $this->context->shop->id;
        $offset = (self::PRODUITS_PAR_PAGE) * ($page - 1);

        $sql = 'SELECT p.id_product, pl.name, i.id_image
                FROM `' . _DB_PREFIX_ . 'product` p
                LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                    ON pl.id_product = p.id_product
                    AND pl.id_lang = ' . (int) $idLang . '
                    AND pl.id_shop = ' . $idShop . '
                LEFT JOIN `' . _DB_PREFIX_ . 'image` i
                    ON i.id_product = p.id_product AND i.cover = 1';

        if ($search !== '') {
            $sql .= ' WHERE pl.name LIKE "%' . pSQL($search) . '%"';
        }

        $sql .= ' ORDER BY pl.name ASC LIMIT ' . (int) $offset . ', ' . (int) self::PRODUITS_PAR_PAGE;

        $rows = Db::getInstance()->executeS($sql);
        if (!$rows) {
            return [];
        }

        foreach ($rows as &$row) {
            $row['thumb_url'] = $row['id_image']
                ? $this->context->link->getImageLink($row['name'] ?: 'produit', (int) $row['id_product'] . '-' . (int) $row['id_image'], 'small_default')
                : Tools::getShopDomainSsl(true) . _PS_IMG_ . 'p/default-small_default.jpg';
        }

        return $rows;
    }

    private function getPagination($search, $page)
    {
        $idShop = (int) $this->context->shop->id;
        $sql = 'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'product` p
                LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                    ON pl.id_product = p.id_product AND pl.id_shop = ' . $idShop;
        if ($search !== '') {
            $sql .= ' WHERE pl.name LIKE "%' . pSQL($search) . '%"';
        }
        $total = (int) Db::getInstance()->getValue($sql);

        return [
            'page' => $page,
            'total_pages' => max(1, (int) ceil($total / self::PRODUITS_PAR_PAGE)),
        ];
    }

    /**
     * Historique des optimisations (onglet "Historique").
     *
     * La colonne affichee montre toujours le nom du fichier optimise
     * (l.filename), jamais le nom produit : c'est le nom SEO reellement
     * genere/telecharge qui interesse l'operateur ici, pas le nom du
     * produit PrestaShop (qui peut de toute facon changer ou disparaitre).
     */
    private function getHistory($page)
    {
        $offset = self::HISTORIQUE_PAR_PAGE * ($page - 1);

        $sql = 'SELECT l.*,
                    COALESCE(NULLIF(l.filename, ""), "-") AS product_name
                FROM `' . _DB_PREFIX_ . 'stationaseo_log` l
                ORDER BY l.date_add DESC
                LIMIT ' . (int) $offset . ', ' . (int) self::HISTORIQUE_PAR_PAGE;

        return Db::getInstance()->executeS($sql) ?: [];
    }

    private function getHistoryPagination($page)
    {
        $total = (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'stationaseo_log`'
        );

        $totalPages = max(1, (int) ceil($total / self::HISTORIQUE_PAR_PAGE));
        $page = min($page, $totalPages);

        return [
            'page' => $page,
            'total_pages' => $totalPages,
            'has_prev' => $page > 1,
            'has_next' => $page < $totalPages,
            'prev_page' => max(1, $page - 1),
            'next_page' => min($totalPages, $page + 1),
        ];
    }

    // ============================================================
    // AJAX : TEST DE CONNEXION AU MOTEUR DJANGO
    // ============================================================

    public function ajaxProcessTestConnection()
    {
        header('Content-Type: application/json');

        $apiUrl = rtrim((string) Tools::getValue('api_url'), '/');
        $apiKey = (string) Tools::getValue('api_key');

        if (!$apiUrl || !$apiKey) {
            die(json_encode(['success' => false, 'error' => "URL de l'API et cle API requises."]));
        }

        $ch = curl_init($apiUrl . '/api/health/');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'X-Api-Key: ' . $apiKey,
        'ngrok-skip-browser-warning: true'
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        $body = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            die(json_encode(['success' => false, 'error' => 'Connexion impossible : ' . $curlError]));
        }

        $data = json_decode($body, true);
        if ($httpCode !== 200 || empty($data['success'])) {
            die(json_encode(['success' => false, 'error' => ($data['error'] ?? ('Reponse HTTP ' . $httpCode))]));
        }

        die(json_encode(['success' => true]));
    }

    // ============================================================
    // AJAX : SAUVEGARDE DE LA CONFIGURATION
    // ============================================================

    public function ajaxProcessSaveSettings()
    {
        header('Content-Type: application/json');

        Configuration::updateValue(StationASeoOptimizer::CONFIG_API_URL, rtrim((string) Tools::getValue('api_url'), '/'));
        Configuration::updateValue(StationASeoOptimizer::CONFIG_API_KEY, (string) Tools::getValue('api_key'));
        Configuration::updateValue(StationASeoOptimizer::CONFIG_LANG, Tools::getValue('lang') === 'ar' ? 'ar' : 'fr');

        die(json_encode(['success' => true]));
    }

    // ============================================================
    // AJAX : OPTIMISATION D'UNE IMAGE (coeur du module)
    // ============================================================

    public function ajaxProcessOptimizeImage()
{
    header('Content-Type: application/json');

    $idImage = (int)Tools::getValue('id_image');

    if (!$idImage) {
        die(json_encode([
            'success' => false,
            'error'   => 'Paramètre id_image manquant.'
        ]));
    }

    $lang = Tools::getValue('lang');

    if (!in_array($lang, ['fr', 'ar'], true)) {
        $lang = Configuration::get(StationASeoOptimizer::CONFIG_LANG) ?: 'fr';
    }

    // =====================================================
    // Localiser l'image PrestaShop
    // =====================================================

    $located = $this->locateImageFile($idImage);

    if (!$located) {
        die(json_encode([
            'success' => false,
            'error'   => "Image introuvable."
        ]));
    }

    // =====================================================
    // Appel Django
    // =====================================================

    $apiResponse = $this->callDjangoApi(
        $located['path'],
        $lang
    );

    if (
        empty($apiResponse)
        || empty($apiResponse['success'])
    ) {

        die(json_encode([
            'success' => false,
            'error'   => $apiResponse['error']
                ?? 'Erreur renvoyée par Django.'
        ]));

    }

    // =====================================================
    // Vérification : le moteur Django a répondu "success" mais
    // a-t-il vraiment renvoyé une image ?
    // =====================================================
    //
    // C'est le coeur du bug rapporté : sans ce controle, un
    // "success: true" avec image_base64 vide/absent faisait quand
    // meme afficher "Optimisation terminée" côté PrestaShop, alors
    // qu'il n'y avait rien à télécharger. On traite maintenant ce
    // cas comme une vraie erreur, avec un message explicite.

    if (empty($apiResponse['image_base64'])) {

        die(json_encode([
            'success' => false,
            'error'   => "Le moteur Django a répondu sans renvoyer d'image "
                . "(champ image_base64 vide). Vérifiez les logs du serveur "
                . "Django pour ce fichier."
        ]));

    }

    // =====================================================
    // SEO
    // =====================================================

    $seo = $apiResponse['seo'] ?? [];

    $altText =
        $seo['alt_text']
        ?? '';

    $this->mettreAJourAltText(
        $idImage,
        $altText
    );

    // =====================================================
    // Nom SEO généré
    // =====================================================
    //
    // Le champ "filename" renvoyé par le moteur Django n'est pas
    // fiable a 100% (selon les cas il peut contenir un nom technique
    // du type "image-optimisee-1", "image-optimisee-2"... au lieu du
    // vrai nom SEO). On reconstruit donc toujours ce nom, cote module,
    // a partir du titre SEO genere par l'IA (seo.image_title / title),
    // qui lui est correct. Le champ "filename" de l'API n'est utilise
    // qu'en tout dernier recours, si aucun titre SEO n'est exploitable.
    // (Aucune modification du projet Django n'est necessaire.)

    $filename = $this->genererNomFichierSeo($seo, $apiResponse, $idImage, (int) $located['id_product']);

    // =====================================================
    // Historique
    // =====================================================

    $this->enregistrerHistorique(
        $located['id_product'],
        $idImage,
        $apiResponse,
        $lang,
        false,
        $filename
    );

    // =====================================================
    // Réponse finale
    // =====================================================

    die(json_encode([

        'success' => true,

        'filename' => $filename,

        'api' => [

            'filename'          => $filename,
            'format'            => $apiResponse['format'] ?? 'webp',
            'size_kb'           => $apiResponse['size_kb'] ?? 0,
            'compression_ratio' => $apiResponse['compression_ratio'] ?? 0,
            'ssim'              => $apiResponse['ssim'] ?? 0,
            'image_base64'      => $apiResponse['image_base64'] ?? '',
            'seo'               => $seo

        ],

        'id_image'     => $idImage,
        'image_added'  => false

    ]));
}

    // ============================================================
    // LOGIQUE METIER
    // ============================================================

    /**
     * Force un slug 100% ASCII (a-z, 0-9, tirets), quelle que soit la
     * configuration "URLs accentuees/non-latines" de la boutique
     * PrestaShop (PS_ALLOW_ACCENTED_CHARS_URL). Tools::link_rewrite()
     * seul ne suffit PAS : selon cette config, il peut laisser passer
     * des caracteres non-latins (arabe, etc.) tels quels au lieu de les
     * translitterer/supprimer. Un nom de fichier telecharge doit rester
     * lisible et fonctionner partout, independamment de la langue des
     * metadonnees SEO -> on nettoie nous-memes, sans compter sur la
     * config du site.
     */
    private function slugAsciiSeo($texte)
    {
        $texte = (string) $texte;

        if (function_exists('iconv')) {
            $translitere = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texte);
            if ($translitere !== false && $translitere !== '') {
                $texte = $translitere;
            }
        }

        $texte = strtolower($texte);
        $texte = preg_replace('/[^a-z0-9]+/', '-', $texte);

        return trim((string) $texte, '-');
    }

    /**
     * Construit le nom de fichier SEO final affiche/telecharge dans
     * PrestaShop.
     *
     * Priorite :
     *   1) Le nom de fichier renvoye par le moteur Django (api.filename).
     *      C'est la SOURCE FIABLE : le prompt IA impose deja un slug
     *      strictement latin (meme en mode arabe, ou les metadonnees SEO
     *      elles sont bien en arabe), et Django le nettoie une deuxieme
     *      fois de son cote. On l'utilise en priorite plutot que le titre
     *      SEO (etape 2), car ce dernier est volontairement redige dans
     *      la langue choisie (arabe inclus) et n'est pas fait pour servir
     *      de nom de fichier.
     *   2) A defaut, le titre SEO genere par l'IA (seo.image_title, puis
     *      seo.title), passe dans notre propre nettoyeur ASCII (voir
     *      slugAsciiSeo ci-dessus) : Tools::link_rewrite() seul ne suffit
     *      pas a garantir l'absence de caracteres arabes selon la config
     *      "URLs accentuees" de la boutique.
     *   3) A defaut encore, le nom du produit PrestaShop.
     *   4) En tout dernier recours seulement, un nom generique suffixe de
     *      l'id_image, pour ne jamais renvoyer un nom de fichier vide.
     *
     * IMPORTANT (SEO) : contrairement a une version precedente, l'id_image
     * n'est PLUS ajoute systematiquement en suffixe du nom SEO genere par
     * l'IA (etapes 1 et 2) : un numero technique ajoute a chaque nom va a
     * l'encontre des criteres de nommage SEO definis dans le prompt (nom
     * "court, descriptif et naturel", uniquement des elements visibles
     * dans l'image). L'id_image ne sert plus que de repli generique final
     * (etape 4), quand aucun nom exploitable n'a pu etre produit.
     *
     * Consequence acceptee : si l'IA genere deux fois exactement le meme
     * slug pour deux images differentes, les deux fichiers telecharges
     * porteront le meme nom (le navigateur les renommera alors lui-meme
     * "xxx (1).ext", "xxx (2).ext"). C'est un compromis assume au profit
     * de noms 100% conformes aux criteres SEO.
     */
    private function genererNomFichierSeo(array $seo, array $apiResponse, $idImage, $idProduct = 0)
    {
        $extension = strtolower((string) ($apiResponse['format'] ?? 'webp'));
        $extension = $extension !== '' ? $extension : 'webp';

        $slug = '';

        if (!empty($apiResponse['filename'])) {
            $nomSansExtension = pathinfo((string) $apiResponse['filename'], PATHINFO_FILENAME);
            $slug = $this->slugAsciiSeo($nomSansExtension);
        }

        if ($slug === '') {
            $titreSeo = trim((string) ($seo['image_title'] ?? $seo['title'] ?? ''));
            if ($titreSeo !== '') {
                $slug = $this->slugAsciiSeo($titreSeo);
            }
        }

        if ($slug === '' && $idProduct > 0) {
            $nomProduit = $this->nomProduit($idProduct);
            if ($nomProduit !== '') {
                $slug = $this->slugAsciiSeo($nomProduit);
            }
        }

        if ($slug === '') {
            // Seul cas ou l'id_image apparait : aucun nom exploitable du
            // tout (ni Django, ni titre SEO, ni nom produit).
            $slug = 'image-' . (int) $idImage;
        }

        return $slug . '.' . $extension;
    }

    /**
     * Nom du produit dans la langue courante du back-office, utilise comme
     * repli fiable pour le nom de fichier quand l'IA n'a pas pu generer de
     * titre SEO exploitable. Renvoie une chaine vide si le produit n'existe
     * plus / n'a pas de nom dans cette langue, plutot que de faire planter
     * l'optimisation pour un simple probleme de nommage.
     */
    private function nomProduit($idProduct)
    {
        $nom = Product::getProductName((int) $idProduct, null, (int) $this->context->language->id);
        return $nom ? trim((string) $nom) : '';
    }

    /**
     * Retrouve le fichier physique (pleine resolution) d'une image produit
     * PrestaShop a partir de son id_image, quelle que soit son extension.
     */
    private function locateImageFile($idImage)
    {
        $image = new Image($idImage);
        if (!Validate::isLoadedObject($image)) {
            return null;
        }

        $folder = _PS_PROD_IMG_DIR_ . $image->getImgFolder();

        foreach (['jpg', 'jpeg', 'png', 'webp', 'avif'] as $ext) {
            $path = $folder . $image->id . '.' . $ext;
            if (file_exists($path)) {
                return [
                    'path' => $path,
                    'ext' => $ext,
                    'id_product' => (int) $image->id_product,
                ];
            }
        }

        return null;
    }

    /**
     * Appelle POST {api_url}/api/optimiser-image/ avec le fichier en
     * multipart/form-data et la cle API en en-tete. Renvoie le tableau
     * JSON decode (ou un tableau ['success' => false, 'error' => ...]
     * en cas d'echec reseau).
     */
    private function callDjangoApi($filePath, $lang)
    {
        $apiUrl = rtrim((string) Configuration::get(StationASeoOptimizer::CONFIG_API_URL), '/');
        $apiKey = (string) Configuration::get(StationASeoOptimizer::CONFIG_API_KEY);

        if (!$apiUrl || !$apiKey) {
            return ['success' => false, 'error' => "Le module n'est pas configure (URL/cle API manquante)."];
        }

        $ch = curl_init($apiUrl . '/api/optimiser-image/');

        $cfile = curl_file_create($filePath);
        $postFields = [
            'image' => $cfile,
            'lang' => $lang,
        ];

        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'X-Api-Key: ' . $apiKey,
        'ngrok-skip-browser-warning: true'
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 90);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);

        $body = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false) {
            return ['success' => false, 'error' => 'Connexion impossible au moteur Django : ' . $curlError];
        }

        $data = json_decode($body, true);

        if (!is_array($data)) {
            return ['success' => false, 'error' => 'Reponse invalide du moteur Django (HTTP ' . $httpCode . ').'];
        }

        return $data;
    }

    

    private function mettreAJourAltText($idImage, $altText)
    {
        foreach (Language::getLanguages(false) as $lang) {
            Db::getInstance()->update(
                'image_lang',
                ['legend' => pSQL($altText)],
                'id_image = ' . (int) $idImage . ' AND id_lang = ' . (int) $lang['id_lang']
            );
        }
    }

    private function enregistrerHistorique($idProduct, $idImage, array $apiResponse, $lang, $imageReplaced, $filename = '')
    {
        $seo = $apiResponse['seo'] ?? [];
        $tags = $seo['tags'] ?? '';
        if (is_array($tags)) {
            $tags = implode(', ', $tags);
        }

        Db::getInstance()->insert('stationaseo_log', [
            'id_product' => (int) $idProduct,
            'id_image' => (int) $idImage,
            'filename' => pSQL($filename !== '' ? $filename : ($apiResponse['filename'] ?? '')),
            'alt_text' => pSQL($seo['alt_text'] ?? '', true),
            'image_title' => pSQL($seo['image_title'] ?? ''),
            'tags' => pSQL($tags, true),
            'lang' => pSQL($lang),
            'compression_ratio' => (float) ($apiResponse['compression_ratio'] ?? 0),
            'ssim' => (float) ($apiResponse['ssim'] ?? 0),
            'size_kb' => (float) ($apiResponse['size_kb'] ?? 0),
            'image_replaced' => (int) $imageReplaced,
            'id_employee' => (int) $this->context->employee->id,
            'date_add' => date('Y-m-d H:i:s'),
        ]);
    }
}
