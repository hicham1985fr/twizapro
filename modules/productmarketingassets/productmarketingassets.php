<?php
/**
 * Product Marketing Assets Module
 *
 * Back-Office-only vault for marketing & creative assets linked to products.
 * Assets are stored as metadata with external URLs — no binary files on hosting.
 *
 * @author  Internal
 * @license AFL-3.0
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/classes/ProductMarketingAsset.php';
require_once __DIR__ . '/classes/StorageManager.php';
require_once __DIR__ . '/classes/PmaGoogleDriveService.php';

class ProductMarketingAssets extends Module
{
    /** @var string Configuration key prefix */
    const CONFIG_PREFIX = 'PMA_';

    /** @var string Encryption cipher */
    const CIPHER_METHOD = 'aes-256-cbc';

    public function __construct()
    {
        $this->name = 'productmarketingassets';
        $this->tab = 'administration';
        $this->version = '1.0.0';
        $this->author = 'Internal Team';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = [
            'min' => '1.7.8',
            'max' => '8.99.99',
        ];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Product Marketing Assets');
        $this->description = $this->l(
            'Manage marketing & creative assets (videos, images, docs, briefs, ad copies) per product. Back Office only.'
        );
        $this->confirmUninstall = $this->l(
            'Are you sure? This will remove all marketing asset data from the database.'
        );
    }

    /* ==================================================================
     *  INSTALL / UNINSTALL
     * ================================================================== */

    public function install(): bool
    {
        return parent::install()
            && $this->executeSqlFile('install')
            && $this->registerHook('displayAdminProductsExtra')
            && $this->registerHook('actionProductDelete')
            && $this->registerHook('displayBackOfficeHeader')
            && $this->installTab()
            && $this->installGoogleDriveConfig();
    }

    /**
     * Initialize Google Drive configuration keys with defaults.
     */
    protected function installGoogleDriveConfig(): bool
    {
        Configuration::updateValue('PMA_GDRIVE_AUTH_MODE', 'service_account');
        Configuration::updateValue('PMA_GDRIVE_SA_JSON_PATH', '');
        Configuration::updateValue('PMA_GDRIVE_FOLDER_ID', '');

        return true;
    }

    public function uninstall(): bool
    {
        // Securely remove Service Account credentials file
        $gdriveService = new PmaGoogleDriveService($this);
        $gdriveService->removeCredentials();

        return $this->uninstallTab()
            && $this->executeSqlFile('uninstall')
            && $this->removeConfiguration()
            && parent::uninstall();
    }

    /**
     * Execute a SQL file from /sql directory.
     */
    protected function executeSqlFile(string $name): bool
    {
        $file = dirname(__FILE__) . '/sql/' . $name . '.sql';

        if (!file_exists($file)) {
            return false;
        }

        $sql = file_get_contents($file);
        $sql = str_replace('PREFIX_', _DB_PREFIX_, $sql);
        $sql = str_replace('ENGINE_TYPE', _MYSQL_ENGINE_, $sql);

        $statements = preg_split('/;\s*[\r\n]+/', $sql);

        foreach ($statements as $statement) {
            $statement = trim($statement);
            if (!empty($statement)) {
                if (!Db::getInstance()->execute($statement)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Install the hidden admin tab (required for the AJAX controller).
     */
    protected function installTab(): bool
    {
        $tab = new Tab();
        $tab->active = 1;
        $tab->class_name = 'AdminProductMarketingAssets';
        $tab->module = $this->name;
        $tab->id_parent = -1; // Hidden tab — no sidebar entry
        $tab->name = [];

        foreach (Language::getLanguages(true) as $lang) {
            $tab->name[$lang['id_lang']] = 'Marketing Assets (AJAX)';
        }

        return $tab->add();
    }

    /**
     * Remove the hidden admin tab.
     */
    protected function uninstallTab(): bool
    {
        $idTab = (int) Tab::getIdFromClassName('AdminProductMarketingAssets');

        if ($idTab) {
            $tab = new Tab($idTab);
            return $tab->delete();
        }

        return true;
    }

    /**
     * Remove all module configuration values.
     */
    protected function removeConfiguration(): bool
    {
        $keys = [
            self::CONFIG_PREFIX . 'ENCRYPTION_KEY',
            self::CONFIG_PREFIX . 'S3_ACCESS_KEY',
            self::CONFIG_PREFIX . 'S3_SECRET_KEY',
            self::CONFIG_PREFIX . 'S3_BUCKET',
            self::CONFIG_PREFIX . 'S3_REGION',
            self::CONFIG_PREFIX . 'WASABI_ACCESS_KEY',
            self::CONFIG_PREFIX . 'WASABI_SECRET_KEY',
            self::CONFIG_PREFIX . 'WASABI_BUCKET',
            self::CONFIG_PREFIX . 'WASABI_REGION',
            self::CONFIG_PREFIX . 'B2_APP_KEY_ID',
            self::CONFIG_PREFIX . 'B2_APP_KEY',
            self::CONFIG_PREFIX . 'B2_BUCKET',
            self::CONFIG_PREFIX . 'B2_REGION',
            self::CONFIG_PREFIX . 'DROPBOX_TOKEN',
            self::CONFIG_PREFIX . 'DRIVE_TOKEN',
            self::CONFIG_PREFIX . 'DELETE_DATA_ON_UNINSTALL',
            // Google Drive Service Account keys
            'PMA_GDRIVE_AUTH_MODE',
            'PMA_GDRIVE_SA_JSON_PATH',
            'PMA_GDRIVE_FOLDER_ID',
        ];

        foreach ($keys as $key) {
            Configuration::deleteByName($key);
        }

        return true;
    }

    /* ==================================================================
     *  MODULE CONFIGURATION PAGE
     * ================================================================== */

    public function getContent(): string
    {
        $output = '';

        // Handle main storage config form
        if (Tools::isSubmit('submitPMAConfig')) {
            $output .= $this->processConfigForm();
        }

        // Handle Google Drive config form
        if (Tools::isSubmit('submitPMAGoogleDrive')) {
            $output .= $this->processGoogleDriveForm();
        }

        // Handle Service Account JSON upload
        if (Tools::isSubmit('submitPMAUploadSA')) {
            $output .= $this->processServiceAccountUpload();
        }

        // Handle "Remove SA credentials" action
        if (Tools::isSubmit('submitPMARemoveSA')) {
            $output .= $this->processRemoveServiceAccount();
        }

        // Handle "Test Connection"
        if (Tools::isSubmit('submitPMATestGDrive')) {
            $output .= $this->processTestGoogleDrive();
        }

        // Ensure encryption key exists
        $this->ensureEncryptionKey();

        // Render: GDrive diagnostics panel + GDrive config form + main storage form
        return $output
            . $this->renderGoogleDriveDiagnostics()
            . $this->renderGoogleDriveConfigForm()
            . $this->renderConfigForm();
    }

    protected function processConfigForm(): string
    {
        $errors = [];

        // S3
        $this->saveEncryptedConfig('S3_ACCESS_KEY', Tools::getValue(self::CONFIG_PREFIX . 'S3_ACCESS_KEY'));
        $this->saveEncryptedConfig('S3_SECRET_KEY', Tools::getValue(self::CONFIG_PREFIX . 'S3_SECRET_KEY'));
        Configuration::updateValue(
            self::CONFIG_PREFIX . 'S3_BUCKET',
            pSQL(Tools::getValue(self::CONFIG_PREFIX . 'S3_BUCKET'))
        );
        Configuration::updateValue(
            self::CONFIG_PREFIX . 'S3_REGION',
            pSQL(Tools::getValue(self::CONFIG_PREFIX . 'S3_REGION'))
        );

        // Wasabi
        $this->saveEncryptedConfig('WASABI_ACCESS_KEY', Tools::getValue(self::CONFIG_PREFIX . 'WASABI_ACCESS_KEY'));
        $this->saveEncryptedConfig('WASABI_SECRET_KEY', Tools::getValue(self::CONFIG_PREFIX . 'WASABI_SECRET_KEY'));
        Configuration::updateValue(
            self::CONFIG_PREFIX . 'WASABI_BUCKET',
            pSQL(Tools::getValue(self::CONFIG_PREFIX . 'WASABI_BUCKET'))
        );
        Configuration::updateValue(
            self::CONFIG_PREFIX . 'WASABI_REGION',
            pSQL(Tools::getValue(self::CONFIG_PREFIX . 'WASABI_REGION'))
        );

        // B2
        $this->saveEncryptedConfig('B2_APP_KEY_ID', Tools::getValue(self::CONFIG_PREFIX . 'B2_APP_KEY_ID'));
        $this->saveEncryptedConfig('B2_APP_KEY', Tools::getValue(self::CONFIG_PREFIX . 'B2_APP_KEY'));
        Configuration::updateValue(
            self::CONFIG_PREFIX . 'B2_BUCKET',
            pSQL(Tools::getValue(self::CONFIG_PREFIX . 'B2_BUCKET'))
        );
        Configuration::updateValue(
            self::CONFIG_PREFIX . 'B2_REGION',
            pSQL(Tools::getValue(self::CONFIG_PREFIX . 'B2_REGION'))
        );

        // Dropbox token
        $this->saveEncryptedConfig('DROPBOX_TOKEN', Tools::getValue(self::CONFIG_PREFIX . 'DROPBOX_TOKEN'));

        // Legacy Google Drive token (only if in legacy mode)
        $authMode = Configuration::get('PMA_GDRIVE_AUTH_MODE') ?: 'service_account';
        if ($authMode === 'oauth_legacy') {
            $this->saveEncryptedConfig('DRIVE_TOKEN', Tools::getValue(self::CONFIG_PREFIX . 'DRIVE_TOKEN'));
        }

        if (empty($errors)) {
            return $this->displayConfirmation($this->l('Settings saved successfully.'));
        }

        return $this->displayError(implode('<br>', $errors));
    }

    /* ==================================================================
     *  GOOGLE DRIVE SERVICE ACCOUNT — CONFIG PROCESSING
     * ================================================================== */

    /**
     * Process Google Drive configuration form (auth mode + folder ID).
     */
    protected function processGoogleDriveForm(): string
    {
        $authMode = Tools::getValue('PMA_GDRIVE_AUTH_MODE');

        if (!in_array($authMode, ['service_account', 'oauth_legacy'], true)) {
            return $this->displayError($this->l('Invalid authentication mode.'));
        }

        Configuration::updateValue('PMA_GDRIVE_AUTH_MODE', $authMode);

        // Folder ID
        $folderId = trim(Tools::getValue('PMA_GDRIVE_FOLDER_ID'));
        if (!empty($folderId)) {
            // Basic validation: alphanumeric + hyphens + underscores only
            if (!preg_match('/^[a-zA-Z0-9_-]+$/', $folderId)) {
                return $this->displayError($this->l('Invalid Google Drive Folder ID format.'));
            }
        }
        Configuration::updateValue('PMA_GDRIVE_FOLDER_ID', pSQL($folderId));

        return $this->displayConfirmation($this->l('Google Drive settings saved.'));
    }

    /**
     * Process the Service Account JSON file upload.
     */
    protected function processServiceAccountUpload(): string
    {
        if (!isset($_FILES['PMA_GDRIVE_SA_JSON']) || $_FILES['PMA_GDRIVE_SA_JSON']['error'] === UPLOAD_ERR_NO_FILE) {
            return $this->displayError($this->l('No file selected. Please choose a Service Account JSON file.'));
        }

        $gdriveService = new PmaGoogleDriveService($this);
        $result = $gdriveService->processUploadedCredentials($_FILES['PMA_GDRIVE_SA_JSON']);

        if (!$result['success']) {
            return $this->displayError($this->l('Upload failed: ') . $result['error']);
        }

        // Auto-switch to service_account mode
        Configuration::updateValue('PMA_GDRIVE_AUTH_MODE', 'service_account');

        return $this->displayConfirmation(
            $this->l('Service Account credentials uploaded successfully.')
            . '<br><strong>' . $this->l('Service Account Email: ') . '</strong>'
            . htmlspecialchars($result['email'], ENT_QUOTES, 'UTF-8')
            . '<br><strong>' . $this->l('Project: ') . '</strong>'
            . htmlspecialchars($result['project'], ENT_QUOTES, 'UTF-8')
            . '<br><br><i class="icon-info-circle"></i> '
            . $this->l('Share your Google Drive folder with the Service Account email above to grant upload access.')
        );
    }

    /**
     * Remove stored Service Account credentials.
     */
    protected function processRemoveServiceAccount(): string
    {
        $gdriveService = new PmaGoogleDriveService($this);
        $gdriveService->removeCredentials();

        return $this->displayConfirmation($this->l('Service Account credentials removed.'));
    }

    /**
     * Test Google Drive connection.
     */
    protected function processTestGoogleDrive(): string
    {
        $gdriveService = new PmaGoogleDriveService($this);
        $result = $gdriveService->testConnection();

        if ($result['success']) {
            return $this->displayConfirmation(
                '<i class="icon-check"></i> ' . htmlspecialchars($result['message'], ENT_QUOTES, 'UTF-8')
            );
        }

        return $this->displayError(htmlspecialchars($result['message'], ENT_QUOTES, 'UTF-8'));
    }

    /* ==================================================================
     *  GOOGLE DRIVE — RENDER DIAGNOSTICS PANEL
     * ================================================================== */

    /**
     * Render a status panel showing Google Drive SA configuration state.
     */
    protected function renderGoogleDriveDiagnostics(): string
    {
        $gdriveService = new PmaGoogleDriveService($this);
        $diag = $gdriveService->getDiagnostics();

        $html = '<div class="panel">';
        $html .= '<h3><i class="icon-google"></i> '
            . $this->l('Google Drive — Connection Status') . '</h3>';

        if ($diag['auth_mode'] === 'service_account') {
            $html .= '<p><strong>' . $this->l('Mode:') . '</strong> '
                . $this->l('Service Account') . ' <span class="badge badge-success">'
                . $this->l('Recommended') . '</span></p>';

            if ($diag['configured']) {
                $html .= '<div class="alert alert-success">';
                $html .= '<i class="icon-check-circle"></i> '
                    . $this->l('Service Account is configured and ready.') . '<br>';
                $html .= '<strong>' . $this->l('Email:') . '</strong> '
                    . htmlspecialchars($diag['email'], ENT_QUOTES, 'UTF-8') . '<br>';
                $html .= '<strong>' . $this->l('Project:') . '</strong> '
                    . htmlspecialchars($diag['project'], ENT_QUOTES, 'UTF-8');

                if (!empty($diag['folder_id'])) {
                    $html .= '<br><strong>' . $this->l('Target Folder ID:') . '</strong> '
                        . htmlspecialchars($diag['folder_id'], ENT_QUOTES, 'UTF-8');
                }

                $html .= '</div>';

                // "Test Connection" button
                $html .= '<form method="post" action="'
                    . htmlspecialchars(AdminController::$currentIndex . '&configure=' . $this->name . '&token=' . Tools::getAdminTokenLite('AdminModules'), ENT_QUOTES)
                    . '" style="display:inline;">';
                $html .= '<button type="submit" name="submitPMATestGDrive" class="btn btn-default">';
                $html .= '<i class="icon-plug"></i> ' . $this->l('Test Connection');
                $html .= '</button></form> ';

                // "Remove Credentials" button
                $html .= '<form method="post" action="'
                    . htmlspecialchars(AdminController::$currentIndex . '&configure=' . $this->name . '&token=' . Tools::getAdminTokenLite('AdminModules'), ENT_QUOTES)
                    . '" style="display:inline;" onsubmit="return confirm(\''
                    . addslashes($this->l('Are you sure? This will delete the Service Account credentials.'))
                    . '\');">';
                $html .= '<button type="submit" name="submitPMARemoveSA" class="btn btn-danger">';
                $html .= '<i class="icon-trash"></i> ' . $this->l('Remove Credentials');
                $html .= '</button></form>';
            } else {
                $html .= '<div class="alert alert-warning">';
                $html .= '<i class="icon-warning"></i> ' . htmlspecialchars($diag['error'], ENT_QUOTES, 'UTF-8');
                $html .= '</div>';
            }
        } else {
            $html .= '<p><strong>' . $this->l('Mode:') . '</strong> '
                . $this->l('Legacy OAuth Token') . ' <span class="badge badge-warning">'
                . $this->l('Deprecated') . '</span></p>';

            if ($diag['configured']) {
                $html .= '<div class="alert alert-info">';
                $html .= $this->l('A manual OAuth token is configured. This mode is deprecated and tokens expire. Switch to Service Account for automatic authentication.');
                $html .= '</div>';
            } else {
                $html .= '<div class="alert alert-danger">';
                $html .= $this->l('No OAuth token configured.');
                $html .= '</div>';
            }
        }

        $html .= '</div>';

        return $html;
    }

    /* ==================================================================
     *  GOOGLE DRIVE — RENDER CONFIG FORM
     * ================================================================== */

    /**
     * Render the Google Drive configuration form:
     * - Auth mode toggle
     * - Service Account JSON upload
     * - Folder ID field
     */
    protected function renderGoogleDriveConfigForm(): string
    {
        $currentMode = Configuration::get('PMA_GDRIVE_AUTH_MODE') ?: 'service_account';
        $folderId = Configuration::get('PMA_GDRIVE_FOLDER_ID') ?: '';
        $formAction = AdminController::$currentIndex . '&configure=' . $this->name
            . '&token=' . Tools::getAdminTokenLite('AdminModules');

        $html = '<div class="panel">';
        $html .= '<h3><i class="icon-cloud-upload"></i> '
            . $this->l('Google Drive — Authentication Settings') . '</h3>';
        $html .= '<p class="help-block">'
            . $this->l('Configure how this module authenticates with Google Drive. Service Account is recommended — it provides automatic, unattended token management.')
            . '</p>';

        // --- Auth Mode Toggle ---
        $html .= '<form method="post" action="' . htmlspecialchars($formAction, ENT_QUOTES) . '">';
        $html .= '<div class="form-group">';
        $html .= '<label class="control-label col-lg-3">' . $this->l('Authentication Mode') . '</label>';
        $html .= '<div class="col-lg-9">';
        $html .= '<select name="PMA_GDRIVE_AUTH_MODE" class="form-control fixed-width-xxl">';
        $html .= '<option value="service_account"'
            . ($currentMode === 'service_account' ? ' selected' : '') . '>'
            . $this->l('Service Account (Recommended)') . '</option>';
        $html .= '<option value="oauth_legacy"'
            . ($currentMode === 'oauth_legacy' ? ' selected' : '') . '>'
            . $this->l('Legacy OAuth Token (Deprecated)') . '</option>';
        $html .= '</select>';
        $html .= '<p class="help-block">'
            . $this->l('Service Account: Automatic token management, no expiry. OAuth: Requires manual token, expires frequently.')
            . '</p>';
        $html .= '</div></div>';

        // --- Folder ID ---
        $html .= '<div class="form-group">';
        $html .= '<label class="control-label col-lg-3">' . $this->l('Google Drive Folder ID') . '</label>';
        $html .= '<div class="col-lg-9">';
        $html .= '<input type="text" name="PMA_GDRIVE_FOLDER_ID" value="'
            . htmlspecialchars($folderId, ENT_QUOTES, 'UTF-8')
            . '" class="form-control fixed-width-xxl" placeholder="e.g. 1BxiMVs0XRA5nFMdKvBdBZjgmUUqptlbs74OgVE2wtEs">';
        $html .= '<p class="help-block">'
            . $this->l('Optional. Files will be uploaded to this folder. Extract the ID from the folder URL: https://drive.google.com/drive/folders/{FOLDER_ID}')
            . '</p>';
        $html .= '</div></div>';

        $html .= '<div class="panel-footer">';
        $html .= '<button type="submit" name="submitPMAGoogleDrive" class="btn btn-default pull-right">';
        $html .= '<i class="process-icon-save"></i> ' . $this->l('Save Google Drive Settings');
        $html .= '</button><div class="clearfix"></div>';
        $html .= '</div>';
        $html .= '</form>';

        // --- Service Account JSON Upload (separate form for enctype) ---
        $html .= '<hr>';
        $html .= '<h4><i class="icon-key"></i> ' . $this->l('Service Account Credentials') . '</h4>';
        $html .= '<p class="help-block">'
            . $this->l('Upload the JSON key file generated from Google Cloud Console → IAM → Service Accounts → Keys → Add Key → JSON.')
            . '<br>'
            . $this->l('The file is stored securely outside the web root with restricted permissions (0600).')
            . '</p>';

        $html .= '<form method="post" action="' . htmlspecialchars($formAction, ENT_QUOTES)
            . '" enctype="multipart/form-data">';
        $html .= '<div class="form-group">';
        $html .= '<label class="control-label col-lg-3">'
            . $this->l('Service Account JSON File') . '</label>';
        $html .= '<div class="col-lg-9">';
        $html .= '<input type="file" name="PMA_GDRIVE_SA_JSON" accept=".json" class="form-control">';
        $html .= '<p class="help-block">'
            . $this->l('Accepted: .json files only (max 50 KB). Previous credentials will be replaced.')
            . '</p>';
        $html .= '</div></div>';

        $html .= '<div class="panel-footer">';
        $html .= '<button type="submit" name="submitPMAUploadSA" class="btn btn-primary pull-right">';
        $html .= '<i class="process-icon-upload"></i> ' . $this->l('Upload Service Account JSON');
        $html .= '</button><div class="clearfix"></div>';
        $html .= '</div>';
        $html .= '</form>';

        $html .= '</div>'; // .panel

        return $html;
    }

    protected function renderConfigForm(): string
    {
        $fields = [
            'form' => [
                'legend' => [
                    'title' => $this->l('Storage Credentials'),
                    'icon' => 'icon-cogs',
                ],
                'description' => $this->l(
                    'All credentials are AES-256-CBC encrypted before storage. Never share these values.'
                ),
                'input' => [
                    // Amazon S3
                    ['type' => 'html', 'name' => 'html_s3', 'html_content' => '<h3>Amazon S3</h3><hr>'],
                    [
                        'type' => 'text',
                        'label' => $this->l('S3 Access Key'),
                        'name' => self::CONFIG_PREFIX . 'S3_ACCESS_KEY',
                        'size' => 64,
                    ],
                    [
                        'type' => 'password',
                        'label' => $this->l('S3 Secret Key'),
                        'name' => self::CONFIG_PREFIX . 'S3_SECRET_KEY',
                        'size' => 64,
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('S3 Bucket'),
                        'name' => self::CONFIG_PREFIX . 'S3_BUCKET',
                        'size' => 64,
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('S3 Region'),
                        'name' => self::CONFIG_PREFIX . 'S3_REGION',
                        'size' => 32,
                    ],
                    // Wasabi
                    ['type' => 'html', 'name' => 'html_wasabi', 'html_content' => '<h3>Wasabi</h3><hr>'],
                    [
                        'type' => 'text',
                        'label' => $this->l('Wasabi Access Key'),
                        'name' => self::CONFIG_PREFIX . 'WASABI_ACCESS_KEY',
                        'size' => 64,
                    ],
                    [
                        'type' => 'password',
                        'label' => $this->l('Wasabi Secret Key'),
                        'name' => self::CONFIG_PREFIX . 'WASABI_SECRET_KEY',
                        'size' => 64,
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Wasabi Bucket'),
                        'name' => self::CONFIG_PREFIX . 'WASABI_BUCKET',
                        'size' => 64,
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Wasabi Region'),
                        'name' => self::CONFIG_PREFIX . 'WASABI_REGION',
                        'size' => 32,
                        'desc' => $this->l('e.g. us-east-1, eu-central-1'),
                    ],
                    // Backblaze B2
                    ['type' => 'html', 'name' => 'html_b2', 'html_content' => '<h3>Backblaze B2</h3><hr>'],
                    [
                        'type' => 'text',
                        'label' => $this->l('B2 Application Key ID'),
                        'name' => self::CONFIG_PREFIX . 'B2_APP_KEY_ID',
                        'size' => 64,
                    ],
                    [
                        'type' => 'password',
                        'label' => $this->l('B2 Application Key'),
                        'name' => self::CONFIG_PREFIX . 'B2_APP_KEY',
                        'size' => 64,
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('B2 Bucket'),
                        'name' => self::CONFIG_PREFIX . 'B2_BUCKET',
                        'size' => 64,
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('B2 Region'),
                        'name' => self::CONFIG_PREFIX . 'B2_REGION',
                        'size' => 32,
                        'desc' => $this->l('e.g. us-west-004'),
                    ],
                    // Dropbox
                    ['type' => 'html', 'name' => 'html_dropbox', 'html_content' => '<h3>Dropbox</h3><hr>'],
                    [
                        'type' => 'password',
                        'label' => $this->l('Dropbox Access Token'),
                        'name' => self::CONFIG_PREFIX . 'DROPBOX_TOKEN',
                        'size' => 128,
                    ],
                    // Google Drive (Legacy OAuth — only visible when in legacy mode)
                    ['type' => 'html', 'name' => 'html_drive', 'html_content' => $this->getGDriveLegacyFormHtml()],
                ],
                'submit' => [
                    'title' => $this->l('Save'),
                ],
            ],
        ];

        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $helper->title = $this->displayName;
        $helper->submit_action = 'submitPMAConfig';

        // Pre-fill non-secret fields
        $helper->fields_value = [
            self::CONFIG_PREFIX . 'S3_ACCESS_KEY' => $this->getDecryptedConfig('S3_ACCESS_KEY'),
            self::CONFIG_PREFIX . 'S3_SECRET_KEY' => '', // Never pre-fill passwords
            self::CONFIG_PREFIX . 'S3_BUCKET' => Configuration::get(self::CONFIG_PREFIX . 'S3_BUCKET'),
            self::CONFIG_PREFIX . 'S3_REGION' => Configuration::get(self::CONFIG_PREFIX . 'S3_REGION'),
            self::CONFIG_PREFIX . 'WASABI_ACCESS_KEY' => $this->getDecryptedConfig('WASABI_ACCESS_KEY'),
            self::CONFIG_PREFIX . 'WASABI_SECRET_KEY' => '',
            self::CONFIG_PREFIX . 'WASABI_BUCKET' => Configuration::get(self::CONFIG_PREFIX . 'WASABI_BUCKET'),
            self::CONFIG_PREFIX . 'WASABI_REGION' => Configuration::get(self::CONFIG_PREFIX . 'WASABI_REGION'),
            self::CONFIG_PREFIX . 'B2_APP_KEY_ID' => $this->getDecryptedConfig('B2_APP_KEY_ID'),
            self::CONFIG_PREFIX . 'B2_APP_KEY' => '',
            self::CONFIG_PREFIX . 'B2_BUCKET' => Configuration::get(self::CONFIG_PREFIX . 'B2_BUCKET'),
            self::CONFIG_PREFIX . 'B2_REGION' => Configuration::get(self::CONFIG_PREFIX . 'B2_REGION'),
            self::CONFIG_PREFIX . 'DROPBOX_TOKEN' => '',
        ];

        return $helper->generateForm([$fields]);
    }

    /**
     * Generate the HTML for the Google Drive legacy section in the main config form.
     * Shows active SA info or a password field for legacy token.
     */
    protected function getGDriveLegacyFormHtml(): string
    {
        $authMode = Configuration::get('PMA_GDRIVE_AUTH_MODE') ?: 'service_account';

        $html = '<h3>Google Drive</h3><hr>';

        if ($authMode === 'service_account') {
            $html .= '<div class="alert alert-info">'
                . '<i class="icon-check-circle"></i> '
                . $this->l('Google Drive is configured via Service Account (see settings above). No manual token needed.')
                . '</div>';
        } else {
            $html .= '<div class="alert alert-warning">'
                . '<i class="icon-warning"></i> '
                . $this->l('Legacy OAuth mode is active. Tokens expire frequently. Switch to Service Account above for automatic authentication.')
                . '</div>'
                . '<div class="form-group">'
                . '<label class="control-label col-lg-3">' . $this->l('Google Drive Token') . '</label>'
                . '<div class="col-lg-9">'
                . '<input type="password" name="' . self::CONFIG_PREFIX . 'DRIVE_TOKEN" value="" '
                . 'class="form-control fixed-width-xxl" placeholder="' . $this->l('Paste OAuth access token') . '">'
                . '<p class="help-block">' . $this->l('Leave empty to keep the current token.') . '</p>'
                . '</div></div>';
        }

        return $html;
    }

    /* ==================================================================
     *  ENCRYPTION HELPERS
     * ================================================================== */

    /**
     * Ensure a random encryption key exists in configuration.
     */
    protected function ensureEncryptionKey(): void
    {
        $key = Configuration::get(self::CONFIG_PREFIX . 'ENCRYPTION_KEY');

        if (empty($key)) {
            $key = bin2hex(random_bytes(32));
            Configuration::updateValue(self::CONFIG_PREFIX . 'ENCRYPTION_KEY', $key);
        }
    }

    /**
     * Get the encryption key.
     */
    protected function getEncryptionKey(): string
    {
        return Configuration::get(self::CONFIG_PREFIX . 'ENCRYPTION_KEY');
    }

    /**
     * Encrypt and save a configuration value.
     */
    protected function saveEncryptedConfig(string $shortKey, string $value): void
    {
        if (empty($value)) {
            // Don't overwrite with empty — allows partial saves
            return;
        }

        $key = hex2bin($this->getEncryptionKey());
        $iv = random_bytes(openssl_cipher_iv_length(self::CIPHER_METHOD));
        $encrypted = openssl_encrypt($value, self::CIPHER_METHOD, $key, 0, $iv);

        // Store as base64(iv):base64(ciphertext)
        $stored = base64_encode($iv) . ':' . $encrypted;

        Configuration::updateValue(self::CONFIG_PREFIX . $shortKey, $stored);
    }

    /**
     * Decrypt a configuration value.
     */
    public function getDecryptedConfig(string $shortKey): string
    {
        $stored = Configuration::get(self::CONFIG_PREFIX . $shortKey);

        if (empty($stored) || strpos($stored, ':') === false) {
            return '';
        }

        $parts = explode(':', $stored, 2);
        $iv = base64_decode($parts[0]);
        $ciphertext = $parts[1];
        $key = hex2bin($this->getEncryptionKey());

        $decrypted = openssl_decrypt($ciphertext, self::CIPHER_METHOD, $key, 0, $iv);

        return $decrypted !== false ? $decrypted : '';
    }

    /* ==================================================================
     *  HOOKS
     * ================================================================== */

    /**
     * Inject CSS/JS into the Back Office header (only on product pages).
     */
    public function hookDisplayBackOfficeHeader(): string
    {
        $controller = Tools::getValue('controller');

        // Only load assets on product-related admin pages
        if (!in_array($controller, ['AdminProducts', 'AdminProductMarketingAssets'])) {
            return '';
        }

        $this->context->controller->addCSS($this->_path . 'views/css/admin-marketing-assets.css');
        $this->context->controller->addJS($this->_path . 'views/js/admin-marketing-assets.js');

        // Pass config to JS
        Media::addJsDef([
            'pma_ajax_url' => $this->context->link->getAdminLink('AdminProductMarketingAssets'),
            'pma_token' => Tools::getAdminTokenLite('AdminProductMarketingAssets'),
        ]);

        return '';
    }

    /**
     * Display the "Marketing & Creatives" tab on the product edit page.
     *
     * @param array $params
     *
     * @return string
     */
    public function hookDisplayAdminProductsExtra(array $params): string
    {
        $idProduct = (int) ($params['id_product'] ?? Tools::getValue('id_product', 0));

        $assets = [];
        $assetCount = 0;

        if ($idProduct > 0) {
            $assets = ProductMarketingAsset::getByProduct($idProduct);
            $assetCount = count($assets);
        }

        // Escape for Smarty
        foreach ($assets as &$asset) {
            $asset['title'] = htmlspecialchars($asset['title'], ENT_QUOTES, 'UTF-8');
            $asset['description'] = htmlspecialchars($asset['description'] ?? '', ENT_QUOTES, 'UTF-8');
            $asset['tags'] = htmlspecialchars($asset['tags'] ?? '', ENT_QUOTES, 'UTF-8');
            $asset['employee_name'] = htmlspecialchars(
                trim(($asset['firstname'] ?? '') . ' ' . ($asset['lastname'] ?? '')),
                ENT_QUOTES,
                'UTF-8'
            );
        }
        unset($asset);

        $this->context->smarty->assign([
            'pma_id_product' => $idProduct,
            'pma_assets' => $assets,
            'pma_asset_count' => $assetCount,
            'pma_ajax_url' => $this->context->link->getAdminLink('AdminProductMarketingAssets'),
            'pma_token' => Tools::getAdminTokenLite('AdminProductMarketingAssets'),
            'pma_asset_types' => ProductMarketingAsset::$allowedAssetTypes,
            'pma_providers' => ProductMarketingAsset::$allowedProviders,
            'pma_module_path' => $this->_path,
        ]);

        return $this->display(__FILE__, 'views/templates/admin/product_tab.tpl');
    }

    /**
     * Clean up assets when a product is deleted.
     *
     * @param array $params
     */
    public function hookActionProductDelete(array $params): void
    {
        $idProduct = (int) ($params['id_product'] ?? 0);

        if ($idProduct > 0) {
            ProductMarketingAsset::deleteByProduct($idProduct);
        }
    }
}
