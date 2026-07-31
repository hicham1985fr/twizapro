<?php
/**
 * AdminProductMarketingAssetsController
 *
 * Handles AJAX CRUD operations for product marketing assets.
 * All actions are protected by employee authentication and CSRF tokens.
 *
 * @author  Internal
 * @license AFL-3.0
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminProductMarketingAssetsController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        $this->table = 'product_marketing_assets';
        $this->identifier = 'id_asset';
        $this->className = 'ProductMarketingAsset';
        $this->allow_export = false;

        parent::__construct();

        // Ensure only authenticated BO employees can access
        if (!$this->context->employee || !$this->context->employee->id) {
            Tools::redirectAdmin($this->context->link->getAdminLink('AdminLogin'));
        }
    }

    /**
     * Process AJAX requests.
     */
    public function ajaxProcess()
    {
        // Require POST for all mutations
        $action = Tools::getValue('ajax_action');

        switch ($action) {
            case 'list':
                $this->ajaxProcessList();
                break;
            case 'create':
                $this->ajaxProcessCreate();
                break;
            case 'get':
                $this->ajaxProcessGet();
                break;
            case 'update':
                $this->ajaxProcessUpdate();
                break;
            case 'delete':
                $this->ajaxProcessDelete();
                break;
            case 'upload':
                $this->ajaxProcessUpload();
                break;
            default:
                $this->ajaxDie(json_encode([
                    'success' => false,
                    'error' => 'Unknown action.',
                ]));
        }
    }

    /* ------------------------------------------------------------------
     *  AJAX HANDLERS
     * ------------------------------------------------------------------ */

    /**
     * List all assets for a product.
     */
    protected function ajaxProcessList(): void
    {
        $idProduct = (int) Tools::getValue('id_product');

        if (!$idProduct || !Validate::isUnsignedId($idProduct)) {
            $this->ajaxDie(json_encode([
                'success' => false,
                'error' => 'Invalid product ID.',
            ]));
        }

        $assets = ProductMarketingAsset::getByProduct($idProduct);

        // Escape output
        foreach ($assets as &$asset) {
            $asset['title'] = htmlspecialchars($asset['title'], ENT_QUOTES, 'UTF-8');
            $asset['description'] = htmlspecialchars($asset['description'] ?? '', ENT_QUOTES, 'UTF-8');
            $asset['tags'] = htmlspecialchars($asset['tags'] ?? '', ENT_QUOTES, 'UTF-8');
            $asset['employee_name'] = htmlspecialchars(
                ($asset['firstname'] ?? '') . ' ' . ($asset['lastname'] ?? ''),
                ENT_QUOTES,
                'UTF-8'
            );
        }
        unset($asset);

        $this->ajaxDie(json_encode([
            'success' => true,
            'data' => $assets,
        ]));
    }

    /**
     * Create a new asset.
     */
    protected function ajaxProcessCreate(): void
    {
        if (!$this->validateToken()) {
            $this->ajaxDie(json_encode([
                'success' => false,
                'error' => 'Invalid security token.',
            ]));
        }

        $idProduct = (int) Tools::getValue('id_product');

        if (!$idProduct || !Validate::isUnsignedId($idProduct)) {
            $this->ajaxDie(json_encode([
                'success' => false,
                'error' => 'Invalid product ID.',
            ]));
        }

        $externalUrl = trim(Tools::getValue('external_url'));

        if (!ProductMarketingAsset::isValidExternalUrl($externalUrl)) {
            $this->ajaxDie(json_encode([
                'success' => false,
                'error' => 'Invalid URL. Must be a valid HTTPS URL pointing to an external resource.',
            ]));
        }

        $thumbnailUrl = trim(Tools::getValue('thumbnail_url'));
        if (!empty($thumbnailUrl) && !ProductMarketingAsset::isValidExternalUrl($thumbnailUrl)) {
            $this->ajaxDie(json_encode([
                'success' => false,
                'error' => 'Invalid thumbnail URL.',
            ]));
        }

        $asset = new ProductMarketingAsset();
        $asset->id_product = $idProduct;
        $asset->asset_type = pSQL(Tools::getValue('asset_type'));
        $asset->title = pSQL(Tools::getValue('title'));
        $asset->description = pSQL(Tools::getValue('description'));
        $asset->storage_provider = pSQL(Tools::getValue('storage_provider'));
        $asset->external_url = pSQL($externalUrl);
        $asset->thumbnail_url = !empty($thumbnailUrl) ? pSQL($thumbnailUrl) : null;
        $asset->tags = pSQL(Tools::getValue('tags'));
        $asset->created_by = (int) $this->context->employee->id;

        if (!$asset->validateFields(false) || !$asset->validateEnums()) {
            $this->ajaxDie(json_encode([
                'success' => false,
                'error' => 'Validation failed. Please check all fields.',
            ]));
        }

        try {
            if ($asset->add()) {
                $this->ajaxDie(json_encode([
                    'success' => true,
                    'message' => 'Asset created successfully.',
                    'id_asset' => (int) $asset->id,
                ]));
            }
        } catch (Exception $e) {
            PrestaShopLogger::addLog(
                'ProductMarketingAssets: Create failed — ' . $e->getMessage(),
                3,
                null,
                'ProductMarketingAsset',
                0,
                true
            );
        }

        $this->ajaxDie(json_encode([
            'success' => false,
            'error' => 'Failed to create asset.',
        ]));
    }

    /**
     * Get a single asset for editing.
     */
    protected function ajaxProcessGet(): void
    {
        $idAsset = (int) Tools::getValue('id_asset');

        if (!$idAsset || !Validate::isUnsignedId($idAsset)) {
            $this->ajaxDie(json_encode([
                'success' => false,
                'error' => 'Invalid asset ID.',
            ]));
        }

        $asset = new ProductMarketingAsset($idAsset);

        if (!Validate::isLoadedObject($asset)) {
            $this->ajaxDie(json_encode([
                'success' => false,
                'error' => 'Asset not found.',
            ]));
        }

        $this->ajaxDie(json_encode([
            'success' => true,
            'data' => [
                'id_asset' => (int) $asset->id,
                'id_product' => (int) $asset->id_product,
                'asset_type' => $asset->asset_type,
                'title' => htmlspecialchars($asset->title, ENT_QUOTES, 'UTF-8'),
                'description' => htmlspecialchars($asset->description ?? '', ENT_QUOTES, 'UTF-8'),
                'storage_provider' => $asset->storage_provider,
                'external_url' => $asset->external_url,
                'thumbnail_url' => $asset->thumbnail_url,
                'tags' => htmlspecialchars($asset->tags ?? '', ENT_QUOTES, 'UTF-8'),
                'created_by' => (int) $asset->created_by,
                'created_at' => $asset->created_at,
                'updated_at' => $asset->updated_at,
            ],
        ]));
    }

    /**
     * Update an existing asset.
     */
    protected function ajaxProcessUpdate(): void
    {
        if (!$this->validateToken()) {
            $this->ajaxDie(json_encode([
                'success' => false,
                'error' => 'Invalid security token.',
            ]));
        }

        $idAsset = (int) Tools::getValue('id_asset');

        if (!$idAsset || !Validate::isUnsignedId($idAsset)) {
            $this->ajaxDie(json_encode([
                'success' => false,
                'error' => 'Invalid asset ID.',
            ]));
        }

        $asset = new ProductMarketingAsset($idAsset);

        if (!Validate::isLoadedObject($asset)) {
            $this->ajaxDie(json_encode([
                'success' => false,
                'error' => 'Asset not found.',
            ]));
        }

        $externalUrl = trim(Tools::getValue('external_url'));

        if (!ProductMarketingAsset::isValidExternalUrl($externalUrl)) {
            $this->ajaxDie(json_encode([
                'success' => false,
                'error' => 'Invalid URL. Must be a valid HTTPS URL.',
            ]));
        }

        $thumbnailUrl = trim(Tools::getValue('thumbnail_url'));
        if (!empty($thumbnailUrl) && !ProductMarketingAsset::isValidExternalUrl($thumbnailUrl)) {
            $this->ajaxDie(json_encode([
                'success' => false,
                'error' => 'Invalid thumbnail URL.',
            ]));
        }

        $asset->asset_type = pSQL(Tools::getValue('asset_type'));
        $asset->title = pSQL(Tools::getValue('title'));
        $asset->description = pSQL(Tools::getValue('description'));
        $asset->storage_provider = pSQL(Tools::getValue('storage_provider'));
        $asset->external_url = pSQL($externalUrl);
        $asset->thumbnail_url = !empty($thumbnailUrl) ? pSQL($thumbnailUrl) : null;
        $asset->tags = pSQL(Tools::getValue('tags'));

        if (!$asset->validateFields(false) || !$asset->validateEnums()) {
            $this->ajaxDie(json_encode([
                'success' => false,
                'error' => 'Validation failed. Please check all fields.',
            ]));
        }

        try {
            if ($asset->update()) {
                $this->ajaxDie(json_encode([
                    'success' => true,
                    'message' => 'Asset updated successfully.',
                ]));
            }
        } catch (Exception $e) {
            PrestaShopLogger::addLog(
                'ProductMarketingAssets: Update failed — ' . $e->getMessage(),
                3,
                null,
                'ProductMarketingAsset',
                $idAsset,
                true
            );
        }

        $this->ajaxDie(json_encode([
            'success' => false,
            'error' => 'Failed to update asset.',
        ]));
    }

    /**
     * Delete an asset.
     */
    protected function ajaxProcessDelete(): void
    {
        if (!$this->validateToken()) {
            $this->ajaxDie(json_encode([
                'success' => false,
                'error' => 'Invalid security token.',
            ]));
        }

        $idAsset = (int) Tools::getValue('id_asset');

        if (!$idAsset || !Validate::isUnsignedId($idAsset)) {
            $this->ajaxDie(json_encode([
                'success' => false,
                'error' => 'Invalid asset ID.',
            ]));
        }

        $asset = new ProductMarketingAsset($idAsset);

        if (!Validate::isLoadedObject($asset)) {
            $this->ajaxDie(json_encode([
                'success' => false,
                'error' => 'Asset not found.',
            ]));
        }

        try {
            if ($asset->delete()) {
                $this->ajaxDie(json_encode([
                    'success' => true,
                    'message' => 'Asset deleted successfully.',
                ]));
            }
        } catch (Exception $e) {
            PrestaShopLogger::addLog(
                'ProductMarketingAssets: Delete failed — ' . $e->getMessage(),
                3,
                null,
                'ProductMarketingAsset',
                $idAsset,
                true
            );
        }

        $this->ajaxDie(json_encode([
            'success' => false,
            'error' => 'Failed to delete asset.',
        ]));
    }

    /* ------------------------------------------------------------------
     *  FILE UPLOAD
     * ------------------------------------------------------------------ */

    /**
     * Upload a file to the selected storage provider and return the URL.
     */
    protected function ajaxProcessUpload(): void
    {
        if (!$this->validateToken()) {
            $this->ajaxDie(json_encode([
                'success' => false,
                'error' => 'Invalid security token.',
            ]));
        }

        $idProduct = (int) Tools::getValue('id_product');
        $provider = pSQL(Tools::getValue('storage_provider'));

        if (!$idProduct || !Validate::isUnsignedId($idProduct)) {
            $this->ajaxDie(json_encode([
                'success' => false,
                'error' => 'Invalid product ID.',
            ]));
        }

        if (!in_array($provider, ProductMarketingAsset::$allowedProviders, true)) {
            $this->ajaxDie(json_encode([
                'success' => false,
                'error' => 'Invalid storage provider.',
            ]));
        }

        // Check that a file was uploaded
        if (!isset($_FILES['pma_file']) || $_FILES['pma_file']['error'] === UPLOAD_ERR_NO_FILE) {
            $this->ajaxDie(json_encode([
                'success' => false,
                'error' => 'No file received.',
            ]));
        }

        // Determine subfolder from asset type
        $assetType = pSQL(Tools::getValue('asset_type'));
        $subfolder = in_array($assetType, ProductMarketingAsset::$allowedAssetTypes, true) ? $assetType : '';

        // Use StorageManager to upload
        $module = Module::getInstanceByName('productmarketingassets');
        if (!$module) {
            $this->ajaxDie(json_encode([
                'success' => false,
                'error' => 'Module not found.',
            ]));
        }

        require_once _PS_MODULE_DIR_ . 'productmarketingassets/classes/StorageManager.php';

        $storageManager = new PmaStorageManager($module);
        $result = $storageManager->upload($_FILES['pma_file'], $provider, $idProduct, $subfolder);

        $this->ajaxDie(json_encode($result));
    }

    /* ------------------------------------------------------------------
     *  SECURITY
     * ------------------------------------------------------------------ */

    /**
     * Validate the CSRF token sent with AJAX requests.
     *
     * @return bool
     */
    protected function validateToken(): bool
    {
        $token = Tools::getValue('pma_token');

        if (empty($token)) {
            return false;
        }

        $expected = Tools::getAdminTokenLite('AdminProductMarketingAssets');

        return hash_equals($expected, $token);
    }
}
