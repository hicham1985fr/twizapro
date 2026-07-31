<?php
/**
 * LpcodProductLanding ObjectModel.
 *
 * Maps to ps_product_landing table. Uses id_product as the primary key so there
 * is exactly one landing configuration per product. JSON fields (features, reviews)
 * are stored as TEXT and decoded/encoded at the application layer.
 *
 * IMPORTANT: Because the primary key is id_product (not an auto-increment),
 * we override add() to force the id and use REPLACE INTO semantics via save().
 *
 * @author  Hicham Hamami - StationA
 * @license MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class LpcodProductLanding extends ObjectModel
{
    /** @var int Product ID — also the primary key */
    public $id_product;

    /** @var bool Enable landing page mode */
    public $enable_landing = 0;

    /** @var bool Hide default description & product-details tabs */
    public $hide_tabs = 0;

    /** @var bool Hide related-products / same-category-products section */
    public $hide_related = 0;

    /** @var bool Hide "Products from the same category" section (ps_categoryproducts) */
    public $hide_category_products = 0;

    /** @var bool Hide page chrome: header, nav, breadcrumb, and footer (DOM removal) */
    public $hide_chrome = 0;

    /** @var string JSON-encoded features array */
    public $features;

    /** @var string JSON-encoded reviews array */
    public $reviews;

    /** @var string JSON-encoded quantity packs config */
    public $qty_packs;

    /** @var string Date added */
    public $date_add;

    /** @var string Date updated */
    public $date_upd;

    /**
     * ObjectModel definition.
     *
     * 'primary' is set to id_product — this is intentional because each product
     * has at most one landing-page row.
     */
    public static $definition = array(
        'table'   => 'product_landing',
        'primary' => 'id_product',
        'fields'  => array(
            'id_product'     => array(
                'type' => self::TYPE_INT,
                'validate' => 'isUnsignedId',
                'required' => true,
            ),
            'enable_landing' => array(
                'type' => self::TYPE_BOOL,
                'validate' => 'isBool',
            ),
            'hide_tabs' => array(
                'type' => self::TYPE_BOOL,
                'validate' => 'isBool',
            ),
            'hide_related' => array(
                'type' => self::TYPE_BOOL,
                'validate' => 'isBool',
            ),
            'hide_category_products' => array(
                'type' => self::TYPE_BOOL,
                'validate' => 'isBool',
            ),
            'hide_chrome' => array(
                'type' => self::TYPE_BOOL,
                'validate' => 'isBool',
            ),
            'features' => array(
                'type' => self::TYPE_HTML,
                'validate' => 'isCleanHtml',
            ),
            'reviews' => array(
                'type' => self::TYPE_HTML,
                'validate' => 'isCleanHtml',
            ),
            'qty_packs' => array(
                'type' => self::TYPE_HTML,
                'validate' => 'isCleanHtml',
            ),
            'date_add' => array(
                'type' => self::TYPE_DATE,
                'validate' => 'isDate',
            ),
            'date_upd' => array(
                'type' => self::TYPE_DATE,
                'validate' => 'isDate',
            ),
        ),
    );

    /**
     * Load a LpcodProductLanding row by product ID.
     *
     * @param int      $idProduct
     * @param int|null $idLang  Unused — kept for ObjectModel signature compatibility.
     * @param int|null $idShop  Unused.
     */
    public function __construct($idProduct = null, $idLang = null, $idShop = null)
    {
        parent::__construct($idProduct, $idLang, $idShop);
    }

    /**
     * Check whether a landing-page row exists for a given product.
     *
     * @param int $idProduct
     *
     * @return bool
     */
    public static function landingExists($idProduct)
    {
        $result = Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'product_landing`
             WHERE `id_product` = ' . (int) $idProduct
        );

        return (bool) $result;
    }

    /**
     * Load by product ID — factory helper.
     *
     * @param int $idProduct
     *
     * @return LpcodProductLanding
     */
    public static function loadByProduct($idProduct)
    {
        $idProduct = (int) $idProduct;

        if (self::landingExists($idProduct)) {
            return new self($idProduct);
        }

        // Return a blank object with the product ID pre-set
        $obj = new self();
        $obj->id_product = $idProduct;

        return $obj;
    }

    /**
     * Save (insert or update). Handles the non-auto-increment PK.
     *
     * @param bool $nullValues
     * @param bool $autoDate
     *
     * @return bool
     */
    public function save($nullValues = false, $autoDate = true)
    {
        if (self::landingExists($this->id_product)) {
            // Row exists — force the object id so ObjectModel uses UPDATE
            $this->id = $this->id_product;

            return $this->update($nullValues);
        }

        // New row — force INSERT with our id_product as PK
        $this->id = $this->id_product;
        $this->date_add = date('Y-m-d H:i:s');
        $this->date_upd = date('Y-m-d H:i:s');

        // We must use a raw INSERT because ObjectModel::add() expects auto-increment
        $data = array(
            'id_product'     => (int) $this->id_product,
            'enable_landing' => (int) $this->enable_landing,
            'hide_tabs'      => (int) $this->hide_tabs,
            'hide_related'   => (int) $this->hide_related,
            'hide_category_products' => (int) $this->hide_category_products,
            'hide_chrome'    => (int) $this->hide_chrome,
            'features'       => pSQL($this->features, true),
            'reviews'        => pSQL($this->reviews, true),
            'qty_packs'      => pSQL($this->qty_packs, true),
            'date_add'       => pSQL($this->date_add),
            'date_upd'       => pSQL($this->date_upd),
        );

        $columns = implode('`, `', array_keys($data));
        $values = "'" . implode("', '", array_values($data)) . "'";

        return Db::getInstance()->execute(
            'INSERT INTO `' . _DB_PREFIX_ . 'product_landing` (`' . $columns . '`) VALUES (' . $values . ')'
        );
    }

    /**
     * Override update to refresh date_upd.
     */
    public function update($nullValues = false)
    {
        $this->date_upd = date('Y-m-d H:i:s');

        return parent::update($nullValues);
    }

    /**
     * Decode the features JSON into a PHP array.
     *
     * @return array
     */
    public function getFeatures()
    {
        if (empty($this->features)) {
            return array();
        }

        $decoded = json_decode($this->features, true);

        return is_array($decoded) ? $decoded : array();
    }

    /**
     * Decode the reviews JSON into a PHP array.
     *
     * @return array
     */
    public function getReviews()
    {
        if (empty($this->reviews)) {
            return array();
        }

        $decoded = json_decode($this->reviews, true);

        return is_array($decoded) ? $decoded : array();
    }

    /**
     * Decode the qty_packs JSON into a PHP array.
     *
     * Returns ['enabled' => bool, 'packs' => array] or defaults.
     *
     * @return array
     */
    public function getQtyPacks()
    {
        $defaults = array('enabled' => false, 'packs' => array());

        if (empty($this->qty_packs)) {
            return $defaults;
        }

        $decoded = json_decode($this->qty_packs, true);

        if (!is_array($decoded)) {
            return $defaults;
        }

        return array(
            'enabled' => !empty($decoded['enabled']),
            'packs'   => isset($decoded['packs']) && is_array($decoded['packs'])
                         ? $decoded['packs']
                         : array(),
        );
    }

    /**
     * Check if landing is enabled for a product (static helper for front hooks).
     *
     * @param int $idProduct
     *
     * @return bool
     */
    public static function isLandingEnabled($idProduct)
    {
        $val = Db::getInstance()->getValue(
            'SELECT `enable_landing` FROM `' . _DB_PREFIX_ . 'product_landing`
             WHERE `id_product` = ' . (int) $idProduct
        );

        return (bool) $val;
    }

    /**
     * Delete landing data and associated uploaded images for a product.
     *
     * @param int    $idProduct
     * @param string $uploadDir Absolute path to the module uploads directory.
     *
     * @return bool
     */
    public static function deleteByProduct($idProduct, $uploadDir = '')
    {
        $idProduct = (int) $idProduct;

        // Clean up uploaded images
        if ($uploadDir && is_dir($uploadDir)) {
            $pattern = $uploadDir . $idProduct . '_*';
            foreach (glob($pattern) as $file) {
                @unlink($file);
            }
        }

        return Db::getInstance()->execute(
            'DELETE FROM `' . _DB_PREFIX_ . 'product_landing`
             WHERE `id_product` = ' . $idProduct
        );
    }
}
