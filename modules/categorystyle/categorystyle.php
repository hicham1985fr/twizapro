<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class CategoryStyle extends Module
{
    const TABLE = 'category_style';

    public function __construct()
    {
        $this->name = 'categorystyle';
        $this->tab = 'front_office_features';
        $this->version = '1.0.0';
        $this->author = 'Station A';
        $this->ps_versions_compliancy = ['min' => '1.7.6.0', 'max' => '8.99.99'];
        $this->bootstrap = true;
        parent::__construct();
        $this->displayName = $this->l('Category Style');
        $this->description = $this->l('Customize the style, layout and CSS class of each product category page from the Back Office.');
    }

    /* ═══════════════════ Install / Uninstall ═══════════════════ */

    public function install()
    {
        return parent::install()
            && $this->installDb()
            && $this->registerHook('displayBackOfficeCategory')
            && $this->registerHook('actionAfterUpdateCategoryFormHandler')
            && $this->registerHook('actionAfterCreateCategoryFormHandler')
            && $this->registerHook('actionFrontControllerSetMedia')
            && $this->registerHook('displayHeader');
    }

    public function uninstall()
    {
        Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . self::TABLE . '`');
        return parent::uninstall();
    }

    private function installDb()
    {
        $sql = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . self::TABLE . '` (
            `id_category` INT(10) UNSIGNED NOT NULL,
            `custom_css`  TEXT,
            `layout`      VARCHAR(32) NOT NULL DEFAULT \'default\',
            `extra_class` VARCHAR(255) NOT NULL DEFAULT \'\',
            PRIMARY KEY (`id_category`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4;';
        return Db::getInstance()->execute($sql);
    }

    /* ═══════════════════ Back Office: Render Fields ═══════════════════ */

    public function hookDisplayBackOfficeCategory($params)
    {
        $idCategory = (int) Tools::getValue('categoryId');
        if (!$idCategory) {
            $idCategory = (int) Tools::getValue('id_category');
        }

        $data = [
            'custom_css' => '',
            'layout' => 'default',
            'extra_class' => '',
        ];

        if ($idCategory > 0) {
            $row = Db::getInstance()->getRow(
                'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
                 WHERE `id_category` = ' . $idCategory
            );
            if ($row) {
                $data = $row;
            }
        }

        $this->context->smarty->assign([
            'categorystyle_custom_css' => $data['custom_css'],
            'categorystyle_layout' => $data['layout'],
            'categorystyle_extra_class' => $data['extra_class'],
            'categorystyle_layout_options' => [
                'default' => $this->l('Default (theme layout)'),
                'full-width' => $this->l('Full Width (no sidebar)'),
                'sidebar-left' => $this->l('Sidebar Left'),
                'sidebar-right' => $this->l('Sidebar Right'),
            ],
        ]);

        return $this->fetch('module:categorystyle/views/templates/hook/bo_category_fields.tpl');
    }

    /* ═══════════════════ Back Office: Save Data ═══════════════════ */

    public function hookActionAfterUpdateCategoryFormHandler($params)
    {
        $this->saveStyleData((int) $params['id']);
    }

    public function hookActionAfterCreateCategoryFormHandler($params)
    {
        $this->saveStyleData((int) $params['id']);
    }

    private function saveStyleData($idCategory)
    {
        if ($idCategory < 1) {
            return;
        }

        $customCss = Tools::getValue('categorystyle_custom_css');
        $layout = Tools::getValue('categorystyle_layout');
        $extraClass = Tools::getValue('categorystyle_extra_class');

        // Sanitize CSS: remove script/html tags, keep CSS only
        $customCss = strip_tags($customCss);
        $customCss = preg_replace('/@import\b/i', '/* import */', $customCss);
        $customCss = preg_replace('/expression\s*\(/i', '/* expr */(', $customCss);
        $customCss = preg_replace('/javascript\s*:/i', '/* js */', $customCss);
        $customCss = preg_replace('/url\s*\(\s*["\']?\s*data\s*:/i', 'url(/* data */', $customCss);

        // Validate layout
        $allowedLayouts = ['default', 'full-width', 'sidebar-left', 'sidebar-right'];
        if (!in_array($layout, $allowedLayouts)) {
            $layout = 'default';
        }

        // Sanitize extra class: only allow safe characters
        $extraClass = preg_replace('/[^a-zA-Z0-9\s\-_]/', '', $extraClass);
        $extraClass = trim(preg_replace('/\s+/', ' ', $extraClass));

        $sql = 'INSERT INTO `' . _DB_PREFIX_ . self::TABLE . '`
                (`id_category`, `custom_css`, `layout`, `extra_class`)
                VALUES (' . $idCategory . ', \'' . pSQL($customCss, true) . '\', \'' . pSQL($layout) . '\', \'' . pSQL($extraClass) . '\')
                ON DUPLICATE KEY UPDATE
                    `custom_css` = \'' . pSQL($customCss, true) . '\',
                    `layout` = \'' . pSQL($layout) . '\',
                    `extra_class` = \'' . pSQL($extraClass) . '\'';

        Db::getInstance()->execute($sql);
    }

    /* ═══════════════════ Front Office: Inject CSS + Classes ═══════════════════ */

    public function hookActionFrontControllerSetMedia($params)
    {
        if ($this->context->controller->php_self !== 'category') {
            return;
        }

        $idCategory = (int) Tools::getValue('id_category');
        if ($idCategory < 1) {
            return;
        }

        $row = $this->getStyleData($idCategory);
        if (!$row) {
            return;
        }

        if ($row['layout'] !== 'default') {
            $this->context->controller->registerStylesheet(
                'categorystyle-layouts',
                'modules/' . $this->name . '/views/css/categorystyle-layouts.css',
                ['media' => 'all', 'priority' => 150]
            );
        }
    }

    public function hookDisplayHeader($params)
    {
        if ($this->context->controller->php_self !== 'category') {
            return '';
        }

        $idCategory = (int) Tools::getValue('id_category');
        if ($idCategory < 1) {
            return '';
        }

        $row = $this->getStyleData($idCategory);
        if (!$row) {
            return '';
        }

        // Modify body classes via Smarty variable (before body tag renders)
        $page = $this->context->smarty->getTemplateVars('page');
        if ($page) {
            if (!empty($row['extra_class'])) {
                foreach (explode(' ', $row['extra_class']) as $cls) {
                    $cls = trim($cls);
                    if ($cls) {
                        $page['body_classes'][$cls] = true;
                    }
                }
            }
            if ($row['layout'] !== 'default') {
                $page['body_classes']['layout-' . $row['layout']] = true;
            }
            $this->context->smarty->assign('page', $page);
        }

        // Inject custom CSS
        $output = '';
        if (!empty(trim($row['custom_css']))) {
            $output .= '<style>' . $row['custom_css'] . '</style>';
        }

        return $output;
    }

    /* ═══════════════════ Helper ═══════════════════ */

    private function getStyleData($idCategory)
    {
        static $cache = [];
        if (isset($cache[$idCategory])) {
            return $cache[$idCategory];
        }

        $row = Db::getInstance(_PS_USE_SQL_SLAVE_)->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `id_category` = ' . (int) $idCategory
        );

        $cache[$idCategory] = $row ?: null;
        return $cache[$idCategory];
    }
}
