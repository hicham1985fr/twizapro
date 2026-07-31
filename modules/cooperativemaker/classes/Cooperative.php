<?php
/**
 * TWIZA — Cooperative entity.
 *
 * A cooperative has a name + description (per language), an image, a territoire
 * (a reference to one of the theme's territoire CMS pages, e.g. 11=Khémisset,
 * 12=Bejaâd) and a set of assigned products. A product may belong to several
 * cooperatives, so a product can display one badge per cooperative it makes.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class Cooperative extends ObjectModel
{
    /** @var int territoire = CMS page id (see Configuration COOPMAKER_TERRITOIRES) */
    public $id_territoire;
    /** @var bool */
    public $active = 1;
    /** @var int */
    public $position;
    public $date_add;
    public $date_upd;

    /** @var string|array lang */
    public $name;
    /** @var string|array lang */
    public $description;
    /** @var string|array lang */
    public $link_rewrite;

    public static $definition = [
        'table' => 'cooperative',
        'primary' => 'id_cooperative',
        'multilang' => true,
        'fields' => [
            'id_territoire' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'active' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'position' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'date_add' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            'date_upd' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            // lang
            'name' => ['type' => self::TYPE_STRING, 'lang' => true, 'validate' => 'isGenericName', 'required' => true, 'size' => 128],
            'description' => ['type' => self::TYPE_HTML, 'lang' => true, 'validate' => 'isCleanHtml', 'size' => 4000],
            'link_rewrite' => ['type' => self::TYPE_STRING, 'lang' => true, 'validate' => 'isLinkRewrite', 'size' => 128],
        ],
    ];

    /* -------------------------------------------------------------------- */
    /* Product assignment                                                    */
    /* -------------------------------------------------------------------- */

    /** @return int[] ids of assigned products */
    public function getProductIds()
    {
        if (!$this->id) {
            return [];
        }
        $rows = Db::getInstance()->executeS(
            'SELECT id_product FROM `' . _DB_PREFIX_ . 'cooperative_product`
             WHERE id_cooperative = ' . (int) $this->id . ' ORDER BY position ASC'
        );

        return $rows ? array_map('intval', array_column($rows, 'id_product')) : [];
    }

    /**
     * Replace the product set for this cooperative. A product may belong to
     * several cooperatives, so this only touches the rows for this cooperative
     * and never detaches a product from the others.
     *
     * @param int[] $ids
     */
    public function setProducts(array $ids)
    {
        if (!$this->id) {
            return false;
        }
        $db = Db::getInstance();
        $db->delete('cooperative_product', 'id_cooperative = ' . (int) $this->id);

        $ids = array_unique(array_filter(array_map('intval', $ids)));
        if (!$ids) {
            return true;
        }

        $pos = 0;
        $values = [];
        foreach ($ids as $idp) {
            $values[] = ['id_cooperative' => (int) $this->id, 'id_product' => $idp, 'position' => $pos++];
        }

        return $db->insert('cooperative_product', $values);
    }

    /**
     * Active cooperatives a given product is assigned to.
     *
     * @return array list of ['id_cooperative','name','link_rewrite']
     */
    public static function getProductCooperatives($id_product, $id_lang)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT c.id_cooperative, cl.name, cl.link_rewrite
             FROM `' . _DB_PREFIX_ . 'cooperative_product` cp
             INNER JOIN `' . _DB_PREFIX_ . 'cooperative` c ON c.id_cooperative = cp.id_cooperative
             INNER JOIN `' . _DB_PREFIX_ . 'cooperative_lang` cl
                ON cl.id_cooperative = c.id_cooperative AND cl.id_lang = ' . (int) $id_lang . '
             WHERE cp.id_product = ' . (int) $id_product . ' AND c.active = 1
             ORDER BY cp.position ASC, c.position ASC'
        );

        return $rows ?: [];
    }

    /**
     * First active cooperative a product is assigned to (or null). Kept for
     * callers that only need a single cooperative.
     *
     * @return array|null ['id_cooperative','name','link_rewrite']
     */
    public static function getProductCooperative($id_product, $id_lang)
    {
        $rows = self::getProductCooperatives($id_product, $id_lang);

        return $rows ? $rows[0] : null;
    }

    /* -------------------------------------------------------------------- */
    /* Listing                                                               */
    /* -------------------------------------------------------------------- */

    /**
     * @return array list of cooperatives with their lang fields + territoire id
     */
    public static function getCooperatives($id_lang, $only_active = true, $limit = null)
    {
        $sql = 'SELECT c.id_cooperative, c.id_territoire, c.active, cl.name, cl.description, cl.link_rewrite
                FROM `' . _DB_PREFIX_ . 'cooperative` c
                INNER JOIN `' . _DB_PREFIX_ . 'cooperative_lang` cl
                    ON cl.id_cooperative = c.id_cooperative AND cl.id_lang = ' . (int) $id_lang . '
                ' . ($only_active ? 'WHERE c.active = 1' : '') . '
                ORDER BY c.position ASC, c.id_cooperative DESC';
        if ($limit !== null) {
            $sql .= ' LIMIT ' . (int) $limit;
        }

        return Db::getInstance()->executeS($sql) ?: [];
    }

    /** Count of products assigned to this cooperative */
    public function countProducts()
    {
        return (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'cooperative_product` WHERE id_cooperative = ' . (int) $this->id
        );
    }

    public function delete()
    {
        Db::getInstance()->delete('cooperative_product', 'id_cooperative = ' . (int) $this->id);
        @unlink(self::getImageDir() . (int) $this->id . '.jpg');

        return parent::delete();
    }

    /* -------------------------------------------------------------------- */
    /* Image                                                                 */
    /* -------------------------------------------------------------------- */

    public static function getImageDir()
    {
        return _PS_MODULE_DIR_ . 'cooperativemaker/views/img/';
    }

    public function hasImage()
    {
        return $this->id && file_exists(self::getImageDir() . (int) $this->id . '.jpg');
    }

    public function getImageUrl()
    {
        $base = _MODULE_DIR_ . 'cooperativemaker/views/img/';
        if ($this->hasImage()) {
            return $base . (int) $this->id . '.jpg?t=' . (int) @filemtime(self::getImageDir() . (int) $this->id . '.jpg');
        }

        return _MODULE_DIR_ . 'cooperativemaker/views/img/placeholder.svg';
    }
}
