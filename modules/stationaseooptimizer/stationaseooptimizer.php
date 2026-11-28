<?php
/**
 * Station A - SEO Image Optimizer
 *
 * Ce module est uniquement l'INTERFACE PrestaShop du projet. Le moteur
 * d'optimisation (compression + generation des metadonnees SEO via
 * Gemini) vit dans une application Django totalement independante,
 * appelee ici via une simple requete HTTP :
 *
 *   PrestaShop (ce module) --HTTP/API--> Django (compression + Gemini) --JSON--> PrestaShop
 *
 * Voir README.md pour le schema complet.
 *
 * IMPORTANT - Independance volontaire vis-a-vis du catalogue PrestaShop :
 * ce module NE MODIFIE JAMAIS le fichier image produit stocke par
 * PrestaShop (aucune ecriture dans _PS_PROD_IMG_DIR_, aucun remplacement
 * automatique). Il se contente de proposer le telechargement de l'image
 * optimisee (bouton "Telecharger" cote navigateur, a partir du base64
 * renvoye par l'API Django) : c'est ensuite a l'administrateur de la
 * boutique de decider, manuellement, de remplacer ou non l'image produit
 * dans PrestaShop.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class StationASeoOptimizer extends Module
{
    const CONFIG_API_URL = 'STATIONASEO_API_URL';
    const CONFIG_API_KEY = 'STATIONASEO_API_KEY';
    const CONFIG_LANG    = 'STATIONASEO_LANG';

    const CONTROLLER_NAME = 'AdminStationASeoOptimizer';

    public function __construct()
    {
        $this->name = 'stationaseooptimizer';
        $this->tab = 'administration';
        $this->version = '1.0.0';
        $this->author = 'Station A';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Station A - SEO Image Optimizer');
        $this->description = $this->l('Optimise et genere automatiquement les metadonnees SEO de vos images produits via un moteur IA externe.');
        $this->confirmUninstall = $this->l('Voulez-vous vraiment desinstaller ce module ? La configuration (URL et cle API) sera perdue.');
        $this->ps_versions_compliancy = ['min' => '1.7', 'max' => _PS_VERSION_];
    }

    /**
     * install() :
     *  1) installation standard du module (parent::install(), qui gere
     *     aussi l'enregistrement des hooks declares plus bas si besoin)
     *  2) creation de l'onglet menu Admin -> "SEO Image Optimizer"
     *  3) creation de la table d'historique des optimisations
     *  4) valeurs de configuration par defaut
     */
    public function install()
    {
        return parent::install()
            && $this->installTab()
            && $this->installTable()
            && Configuration::updateValue(self::CONFIG_API_URL, 'http://127.0.0.1:8000')
            && Configuration::updateValue(self::CONFIG_API_KEY, '')
            && Configuration::updateValue(self::CONFIG_LANG, 'fr');
    }

    public function uninstall()
    {
        return $this->uninstallTab()
            && Configuration::deleteByName(self::CONFIG_API_URL)
            && Configuration::deleteByName(self::CONFIG_API_KEY)
            && Configuration::deleteByName(self::CONFIG_LANG)
            && parent::uninstall();
        // Remarque volontaire : on NE supprime PAS la table d'historique
        // (ps_stationaseo_log) a la desinstallation, pour ne jamais perdre
        // un historique d'optimisations en cas de desinstallation accidentelle.
        // Un administrateur peut la supprimer manuellement s'il le souhaite.
    }

    private function installTab()
    {
        // Evite un doublon si le module est reinstalle.
        $id_tab_existant = (int) Tab::getIdFromClassName(self::CONTROLLER_NAME);
        if ($id_tab_existant) {
            return true;
        }

        $tab = new Tab();
        $tab->class_name = self::CONTROLLER_NAME;
        $tab->module = $this->name;
        $tab->icon = 'auto_awesome';

        // "Catalogue" est le parent le plus logique (le module agit sur les
        // images produits). On retombe sur le menu racine si l'ID parent
        // n'est pas trouve, plutot que d'echouer l'installation.
        $id_parent = (int) Tab::getIdFromClassName('AdminParentCatalog');
        $tab->id_parent = $id_parent > 0 ? $id_parent : 0;

        foreach (Language::getLanguages(false) as $lang) {
            $tab->name[(int) $lang['id_lang']] = 'SEO Image Optimizer';
        }

        return $tab->add();
    }

    private function uninstallTab()
    {
        $id_tab = (int) Tab::getIdFromClassName(self::CONTROLLER_NAME);
        if ($id_tab) {
            $tab = new Tab($id_tab);
            return $tab->delete();
        }
        return true;
    }

    /**
     * Table d'historique : trace chaque optimisation (image, produit,
     * metadonnees SEO recues, statistiques de compression) pour affichage
     * dans l'onglet "Historique" du module, et pour audit.
     */
    private function installTable()
    {
        $sql = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'stationaseo_log` (
            `id_log` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_product` INT UNSIGNED NOT NULL,
            `id_image` INT UNSIGNED NOT NULL,
            `filename` VARCHAR(255) NOT NULL DEFAULT "",
            `alt_text` TEXT NULL,
            `image_title` VARCHAR(255) NULL,
            `tags` TEXT NULL,
            `lang` VARCHAR(5) NOT NULL DEFAULT "fr",
            `compression_ratio` DECIMAL(6,2) NULL,
            `ssim` DECIMAL(6,4) NULL,
            `size_kb` DECIMAL(10,2) NULL,
            `image_replaced` TINYINT(1) NOT NULL DEFAULT 0,
            `id_employee` INT UNSIGNED NULL,
            `date_add` DATETIME NOT NULL,
            PRIMARY KEY (`id_log`),
            KEY `id_product` (`id_product`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4';

        return Db::getInstance()->execute($sql);
    }

    /**
     * Lien direct utilise par la vignette du module dans "Gestionnaire de
     * modules" (bouton "Configurer") : on redirige simplement vers le
     * controleur d'admin du module, qui gere config + liste produits +
     * historique dans un seul ecran a onglets.
     */
    public function getContent()
    {
        Tools::redirectAdmin(
            $this->context->link->getAdminLink(self::CONTROLLER_NAME)
        );
    }
}
