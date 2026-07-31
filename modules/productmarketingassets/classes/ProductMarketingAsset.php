<?php
/**
 * ProductMarketingAsset ObjectModel
 *
 * Represents a single marketing/creative asset linked to a product.
 * Assets are metadata-only — no binary files are stored on the server.
 *
 * @author  Internal
 * @license AFL-3.0
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class ProductMarketingAsset extends ObjectModel
{
    /** @var int */
    public $id_asset;

    /** @var int */
    public $id_product;

    /** @var string video|image|document|ad_copy|brief */
    public $asset_type;

    /** @var string */
    public $title;

    /** @var string|null */
    public $description;

    /** @var string s3|wasabi|b2|drive|dropbox */
    public $storage_provider;

    /** @var string */
    public $external_url;

    /** @var string|null */
    public $thumbnail_url;

    /** @var string|null */
    public $tags;

    /** @var int employee id */
    public $created_by;

    /** @var string */
    public $visibility = 'internal_only';

    /** @var string */
    public $created_at;

    /** @var string */
    public $updated_at;

    /**
     * @see ObjectModel::$definition
     */
    public static $definition = [
        'table' => 'product_marketing_assets',
        'primary' => 'id_asset',
        'fields' => [
            'id_product' => [
                'type' => self::TYPE_INT,
                'validate' => 'isUnsignedId',
                'required' => true,
            ],
            'asset_type' => [
                'type' => self::TYPE_STRING,
                'validate' => 'isGenericName',
                'required' => true,
                'values' => ['video', 'image', 'document', 'ad_copy', 'brief'],
                'size' => 20,
            ],
            'title' => [
                'type' => self::TYPE_STRING,
                'validate' => 'isCleanHtml',
                'required' => true,
                'size' => 255,
            ],
            'description' => [
                'type' => self::TYPE_HTML,
                'validate' => 'isCleanHtml',
                'size' => 65535,
            ],
            'storage_provider' => [
                'type' => self::TYPE_STRING,
                'validate' => 'isGenericName',
                'required' => true,
                'values' => ['s3', 'wasabi', 'b2', 'drive', 'dropbox'],
                'size' => 20,
            ],
            'external_url' => [
                'type' => self::TYPE_STRING,
                'validate' => 'isUrl',
                'required' => true,
                'size' => 2048,
            ],
            'thumbnail_url' => [
                'type' => self::TYPE_STRING,
                'validate' => 'isUrl',
                'size' => 2048,
            ],
            'tags' => [
                'type' => self::TYPE_STRING,
                'validate' => 'isCleanHtml',
                'size' => 255,
            ],
            'created_by' => [
                'type' => self::TYPE_INT,
                'validate' => 'isUnsignedId',
                'required' => true,
            ],
            'visibility' => [
                'type' => self::TYPE_STRING,
                'validate' => 'isGenericName',
                'values' => ['internal_only'],
                'size' => 20,
            ],
            'created_at' => [
                'type' => self::TYPE_DATE,
                'validate' => 'isDate',
                'required' => true,
            ],
            'updated_at' => [
                'type' => self::TYPE_DATE,
                'validate' => 'isDate',
                'required' => true,
            ],
        ],
    ];

    /* ------------------------------------------------------------------
     *  ALLOWED VALUES (used for validation)
     * ------------------------------------------------------------------ */

    /** @var string[] */
    public static $allowedAssetTypes = ['video', 'image', 'document', 'ad_copy', 'brief'];

    /** @var string[] */
    public static $allowedProviders = ['s3', 'wasabi', 'b2', 'drive', 'dropbox'];

    /* ------------------------------------------------------------------
     *  LIFECYCLE
     * ------------------------------------------------------------------ */

    /**
     * @param bool $auto_date
     * @param bool $null_values
     *
     * @return bool
     *
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public function add($auto_date = true, $null_values = true)
    {
        $now = date('Y-m-d H:i:s');
        $this->created_at = $now;
        $this->updated_at = $now;
        $this->visibility = 'internal_only';

        if (!$this->validateEnums()) {
            return false;
        }

        return parent::add($auto_date, $null_values);
    }

    /**
     * @param bool $null_values
     *
     * @return bool
     *
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public function update($null_values = true)
    {
        $this->updated_at = date('Y-m-d H:i:s');
        $this->visibility = 'internal_only';

        if (!$this->validateEnums()) {
            return false;
        }

        return parent::update($null_values);
    }

    /* ------------------------------------------------------------------
     *  CUSTOM VALIDATION
     * ------------------------------------------------------------------ */

    /**
     * Validate ENUM fields against allowed values.
     *
     * @return bool
     */
    public function validateEnums(): bool
    {
        if (!in_array($this->asset_type, self::$allowedAssetTypes, true)) {
            return false;
        }

        if (!in_array($this->storage_provider, self::$allowedProviders, true)) {
            return false;
        }

        if ($this->visibility !== 'internal_only') {
            return false;
        }

        return true;
    }

    /**
     * Validate the external URL more strictly than the default isUrl.
     *
     * @param string $url
     *
     * @return bool
     */
    public static function isValidExternalUrl(string $url): bool
    {
        if (empty($url)) {
            return false;
        }

        // Must start with https://
        if (strpos($url, 'https://') !== 0) {
            return false;
        }

        // Standard filter_var validation
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        // Block internal/private networks
        $host = parse_url($url, PHP_URL_HOST);
        if (!$host) {
            return false;
        }

        $ip = gethostbyname($host);
        if ($ip && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            // Allow non-resolvable hostnames (cloud providers) but block private IPs
            if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                return false;
            }
        }

        return true;
    }

    /* ------------------------------------------------------------------
     *  QUERY HELPERS
     * ------------------------------------------------------------------ */

    /**
     * Get all assets for a given product.
     *
     * @param int    $idProduct
     * @param string $orderBy
     * @param string $orderWay
     *
     * @return array
     */
    public static function getByProduct(int $idProduct, string $orderBy = 'updated_at', string $orderWay = 'DESC'): array
    {
        $allowedOrderBy = ['id_asset', 'asset_type', 'title', 'storage_provider', 'updated_at', 'created_at'];
        $allowedOrderWay = ['ASC', 'DESC'];

        if (!in_array($orderBy, $allowedOrderBy, true)) {
            $orderBy = 'updated_at';
        }
        if (!in_array(strtoupper($orderWay), $allowedOrderWay, true)) {
            $orderWay = 'DESC';
        }

        $query = new DbQuery();
        $query->select('a.*, e.firstname, e.lastname');
        $query->from('product_marketing_assets', 'a');
        $query->leftJoin('employee', 'e', 'a.created_by = e.id_employee');
        $query->where('a.id_product = ' . (int) $idProduct);
        $query->orderBy('a.' . bqSQL($orderBy) . ' ' . pSQL($orderWay));

        $result = Db::getInstance(_PS_USE_SQL_SLAVE_)->executeS($query);

        return $result ?: [];
    }

    /**
     * Count assets for a given product.
     *
     * @param int $idProduct
     *
     * @return int
     */
    public static function countByProduct(int $idProduct): int
    {
        $query = new DbQuery();
        $query->select('COUNT(*)');
        $query->from('product_marketing_assets');
        $query->where('id_product = ' . (int) $idProduct);

        return (int) Db::getInstance(_PS_USE_SQL_SLAVE_)->getValue($query);
    }

    /**
     * Delete all assets for a given product (used when a product is deleted).
     *
     * @param int $idProduct
     *
     * @return bool
     */
    public static function deleteByProduct(int $idProduct): bool
    {
        return Db::getInstance()->delete(
            'product_marketing_assets',
            'id_product = ' . (int) $idProduct
        );
    }
}
