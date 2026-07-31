<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'cooperativemaker/classes/Cooperative.php';
require_once _PS_MODULE_DIR_ . 'cooperativemaker/cooperativemaker.php';

class AdminCooperativesController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        $this->table = 'cooperative';
        $this->className = 'Cooperative';
        $this->identifier = 'id_cooperative';
        $this->lang = true;
        $this->position_identifier = 'id_cooperative';
        $this->explicitSelect = true;

        parent::__construct();

        $this->actions = ['edit', 'delete'];
        $this->fields_list = [
            'id_cooperative' => [
                'title' => $this->l('ID'),
                'align' => 'center',
                'class' => 'fixed-width-xs',
            ],
            'name' => [
                'title' => $this->l('Name'),
                'filter_key' => 'b!name',
            ],
            'id_territoire' => [
                'title' => $this->l('Territoire'),
                'callback' => 'renderTerritoireName',
                'orderby' => false,
                'search' => false,
            ],
            'active' => [
                'title' => $this->l('Active'),
                'active' => 'status',
                'type' => 'bool',
                'align' => 'center',
                'class' => 'fixed-width-sm',
            ],
            'position' => [
                'title' => $this->l('Position'),
                'align' => 'center',
                'class' => 'fixed-width-sm',
            ],
        ];
    }

    public function renderTerritoireName($idTerritoire)
    {
        return Cooperativemaker::getTerritoireName((int) $idTerritoire);
    }

    public function renderForm()
    {
        if (!($this->loadObject(true))) {
            return '';
        }

        $territoires = [];
        foreach (Cooperativemaker::getTerritoires() as $territoire) {
            $territoires[] = [
                'id' => (int) $territoire['id'],
                'name' => $territoire['name'],
            ];
        }

        $imageHint = '';
        if ($this->object->id && $this->object->hasImage()) {
            $imageHint = '<img src="' . htmlspecialchars($this->object->getImageUrl(), ENT_QUOTES, 'UTF-8') . '" style="max-width:180px;height:auto;border:1px solid #ddd;padding:4px;background:#fff" alt="" />';
        }

        $this->fields_form = [
            'legend' => [
                'title' => $this->l('Cooperative'),
                'icon' => 'icon-users',
            ],
            'input' => [
                [
                    'type' => 'switch',
                    'label' => $this->l('Active'),
                    'name' => 'active',
                    'is_bool' => true,
                    'values' => [
                        ['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')],
                        ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')],
                    ],
                ],
                [
                    'type' => 'select',
                    'label' => $this->l('Territoire'),
                    'name' => 'id_territoire',
                    'options' => [
                        'query' => $territoires,
                        'id' => 'id',
                        'name' => 'name',
                    ],
                    'required' => true,
                ],
                [
                    'type' => 'text',
                    'label' => $this->l('Name'),
                    'name' => 'name',
                    'lang' => true,
                    'required' => true,
                    'maxlength' => 128,
                ],
                [
                    'type' => 'text',
                    'label' => $this->l('URL rewrite'),
                    'name' => 'link_rewrite',
                    'lang' => true,
                    'maxlength' => 128,
                    'hint' => $this->l('Leave empty to generate it from the name.'),
                ],
                [
                    'type' => 'textarea',
                    'label' => $this->l('Description'),
                    'name' => 'description',
                    'lang' => true,
                    'autoload_rte' => true,
                    'rows' => 10,
                ],
                [
                    'type' => 'file',
                    'label' => $this->l('Image'),
                    'name' => 'image',
                    'display_image' => true,
                    'desc' => $this->l('Uploaded image is saved as modules/cooperativemaker/views/img/{id_cooperative}.jpg.') . $imageHint,
                ],
                [
                    'type' => 'select',
                    'label' => $this->l('Assigned products'),
                    'name' => 'product_ids[]',
                    'multiple' => true,
                    'class' => 'chosen fixed-width-xxl',
                    'options' => [
                        'query' => $this->getProductOptions(),
                        'id' => 'id_product',
                        'name' => 'name',
                    ],
                    'desc' => $this->l('Select one or more active products. A product can belong to several cooperatives.'),
                ],
            ],
            'submit' => [
                'title' => $this->l('Save'),
            ],
        ];

        $this->fields_value['product_ids[]'] = $this->object->id ? $this->object->getProductIds() : [];

        return parent::renderForm();
    }

    protected function getProductOptions()
    {
        $idLang = (int) $this->context->language->id;
        $idShop = (int) $this->context->shop->id;

        $rows = Db::getInstance()->executeS(
            'SELECT p.id_product, pl.name,
                    GROUP_CONCAT(cp.id_cooperative ORDER BY cp.id_cooperative SEPARATOR ", ") AS cooperatives
             FROM `' . _DB_PREFIX_ . 'product` p
             INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps
                ON ps.id_product = p.id_product AND ps.id_shop = ' . $idShop . ' AND ps.active = 1
             INNER JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                ON pl.id_product = p.id_product AND pl.id_lang = ' . $idLang . ' AND pl.id_shop = ' . $idShop . '
             LEFT JOIN `' . _DB_PREFIX_ . 'cooperative_product` cp
                ON cp.id_product = p.id_product
             GROUP BY p.id_product, pl.name
             ORDER BY pl.name ASC'
        );

        foreach ($rows as &$row) {
            $suffix = !empty($row['cooperatives']) ? ' - ' . sprintf($this->l('cooperative(s): #%s'), $row['cooperatives']) : '';
            $row['name'] = '#' . (int) $row['id_product'] . ' - ' . $row['name'] . $suffix;
        }
        unset($row);

        return $rows ?: [];
    }

    public function processAdd()
    {
        $this->normalizeLinkRewrite();
        $object = parent::processAdd();
        $this->afterSave($object);

        return $object;
    }

    public function processUpdate()
    {
        $this->normalizeLinkRewrite();
        $object = parent::processUpdate();
        $this->afterSave($object);

        return $object;
    }

    protected function normalizeLinkRewrite()
    {
        foreach (Language::getLanguages(false) as $lang) {
            $idLang = (int) $lang['id_lang'];
            $rewriteKey = 'link_rewrite_' . $idLang;
            $nameKey = 'name_' . $idLang;
            if (!Tools::getValue($rewriteKey) && Tools::getValue($nameKey)) {
                $_POST[$rewriteKey] = Tools::link_rewrite(Tools::getValue($nameKey));
            }
        }
    }

    protected function afterSave($object)
    {
        if (!Validate::isLoadedObject($object)) {
            return;
        }

        $object->setProducts($this->parseProductIds(Tools::getValue('product_ids')));
        $this->processImageUpload($object);
    }

    protected function parseProductIds($value)
    {
        if (is_array($value)) {
            $ids = $value;
        } else {
            $ids = preg_split('/\s*,\s*/', (string) $value, -1, PREG_SPLIT_NO_EMPTY);
        }

        return array_unique(array_filter(array_map('intval', $ids)));
    }

    protected function processImageUpload(Cooperative $cooperative)
    {
        if (empty($_FILES['image']['tmp_name']) || !is_uploaded_file($_FILES['image']['tmp_name'])) {
            return;
        }

        $dir = Cooperative::getImageDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $destination = $dir . (int) $cooperative->id . '.jpg';
        if (!ImageManager::resize($_FILES['image']['tmp_name'], $destination, 900, 600, 'jpg')) {
            $this->errors[] = $this->l('Image upload failed.');
        }
    }
}
