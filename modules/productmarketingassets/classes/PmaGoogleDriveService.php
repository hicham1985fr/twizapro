<?php
/**
 * PmaGoogleDriveService — Google Drive integration via Service Account.
 *
 * Wraps google/apiclient to provide:
 *   - Automatic Service Account authentication (no manual token)
 *   - Automatic token generation and refresh
 *   - File upload, shared-link creation, folder targeting
 *   - Backwards-compatible legacy OAuth token fallback
 *
 * @author  Internal
 * @license AFL-3.0
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class PmaGoogleDriveService
{
    /** @var string Google Drive API scope */
    const DRIVE_SCOPE = 'https://www.googleapis.com/auth/drive';

    /** @var string Application name sent with API requests */
    const APP_NAME = 'PrestaShop-ProductMarketingAssets';

    /** @var string Safe directory name for storing credentials */
    const CREDENTIALS_DIR = 'pma_credentials';

    /** @var ProductMarketingAssets */
    protected $module;

    /** @var Google_Client|null Cached client instance */
    protected $client = null;

    /** @var Google\Service\Drive|null Cached Drive service */
    protected $driveService = null;

    /** @var array Last error details */
    protected $lastError = [];

    public function __construct(ProductMarketingAssets $module)
    {
        $this->module = $module;
    }

    /* ==================================================================
     *  AUTHENTICATION
     * ================================================================== */

    /**
     * Get the current authentication mode.
     *
     * @return string 'service_account' | 'oauth_legacy'
     */
    public function getAuthMode(): string
    {
        $mode = Configuration::get('PMA_GDRIVE_AUTH_MODE');

        return in_array($mode, ['service_account', 'oauth_legacy'], true)
            ? $mode
            : 'service_account';
    }

    /**
     * Build and return an authenticated Google_Client using Service Account.
     *
     * @return Google_Client
     *
     * @throws \Exception If credentials are missing or invalid
     */
    public function getClient(): Google_Client
    {
        if ($this->client !== null) {
            return $this->client;
        }

        $this->ensureAutoloaderLoaded();

        $mode = $this->getAuthMode();

        if ($mode === 'oauth_legacy') {
            return $this->buildLegacyOAuthClient();
        }

        // Service Account mode
        $jsonPath = $this->getCredentialsFilePath();

        if (empty($jsonPath) || !is_file($jsonPath) || !is_readable($jsonPath)) {
            throw new \RuntimeException(
                'Google Service Account JSON file not found or not readable. '
                . 'Upload it in Modules → Product Marketing Assets → Configure.'
            );
        }

        // Validate JSON structure before using it
        $this->validateServiceAccountJson($jsonPath);

        $client = new Google_Client();
        $client->setApplicationName(self::APP_NAME);
        $client->setAuthConfig($jsonPath);
        $client->setScopes([self::DRIVE_SCOPE]);

        // Access type: offline for server-to-server
        $client->setAccessType('offline');

        // The library handles token generation & refresh automatically.
        // When we call $client->authorize() or use it with a service,
        // it creates a JWT, signs it with the private key, exchanges it
        // for an access token, and caches/refreshes it as needed.

        $this->client = $client;

        return $client;
    }

    /**
     * Build a Google_Client from a manually pasted OAuth token (deprecated path).
     *
     * @return Google_Client
     *
     * @throws \RuntimeException If token is empty
     */
    protected function buildLegacyOAuthClient(): Google_Client
    {
        $token = $this->module->getDecryptedConfig('DRIVE_TOKEN');

        if (empty($token)) {
            throw new \RuntimeException(
                'Google Drive OAuth token not configured (legacy mode). '
                . 'Switch to Service Account mode or paste a token in Configure.'
            );
        }

        $this->ensureAutoloaderLoaded();

        $client = new Google_Client();
        $client->setApplicationName(self::APP_NAME);
        $client->setScopes([self::DRIVE_SCOPE]);
        $client->setAccessToken($token);

        // Attempt refresh if token has expired (only works if refresh_token was included)
        if ($client->isAccessTokenExpired()) {
            $refreshToken = $client->getRefreshToken();
            if ($refreshToken) {
                $client->fetchAccessTokenWithRefreshToken($refreshToken);
            } else {
                throw new \RuntimeException(
                    'OAuth token has expired and no refresh token is available. '
                    . 'Please switch to Service Account authentication.'
                );
            }
        }

        $this->client = $client;

        return $client;
    }

    /**
     * Get an authenticated Google Drive service instance.
     *
     * @return Google\Service\Drive
     */
    public function getDriveService(): Google\Service\Drive
    {
        if ($this->driveService !== null) {
            return $this->driveService;
        }

        $client = $this->getClient();
        $this->driveService = new Google\Service\Drive($client);

        return $this->driveService;
    }

    /* ==================================================================
     *  FILE UPLOAD
     * ================================================================== */

    /**
     * Upload a file to Google Drive.
     *
     * @param array  $file       $_FILES entry
     * @param string $remotePath Desired file name / path label
     *
     * @return array ['success' => bool, 'url' => string, 'error' => string, 'file_id' => string]
     */
    public function uploadFile(array $file, string $remotePath): array
    {
        try {
            $service = $this->getDriveService();
        } catch (\Exception $e) {
            PrestaShopLogger::addLog(
                'PMA GDrive: Auth failed — ' . $e->getMessage(),
                3, null, 'PmaGoogleDriveService', 0, true
            );
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }

        $fileName = basename($remotePath);
        $mimeType = mime_content_type($file['tmp_name']) ?: 'application/octet-stream';

        // Build file metadata
        $fileMetadata = new Google\Service\Drive\DriveFile([
            'name' => $fileName,
            'description' => 'Uploaded by Product Marketing Assets — Path: ' . $remotePath,
        ]);

        // Target folder (if configured)
        $folderId = Configuration::get('PMA_GDRIVE_FOLDER_ID');
        if (!empty($folderId)) {
            $fileMetadata->setParents([$folderId]);
        }

        try {
            $uploadedFile = $service->files->create($fileMetadata, [
                'data' => file_get_contents($file['tmp_name']),
                'mimeType' => $mimeType,
                'uploadType' => 'multipart',
                'fields' => 'id, webViewLink, webContentLink',
            ]);

            $fileId = $uploadedFile->getId();

            // Make the file accessible via link (anyone with link can view)
            $this->setFilePermission($service, $fileId);

            $externalUrl = $uploadedFile->getWebViewLink()
                ?: $uploadedFile->getWebContentLink()
                ?: 'https://drive.google.com/file/d/' . $fileId . '/view';

            return [
                'success' => true,
                'url' => $externalUrl,
                'provider' => 'drive',
                'path' => $fileId,
                'file_id' => $fileId,
            ];
        } catch (Google\Service\Exception $e) {
            $errors = $e->getErrors();
            $msg = !empty($errors[0]['message']) ? $errors[0]['message'] : $e->getMessage();

            PrestaShopLogger::addLog(
                'PMA GDrive: Upload failed — ' . $msg,
                3, null, 'PmaGoogleDriveService', 0, true
            );

            // Provide actionable error messages
            if (stripos($msg, 'notFound') !== false || stripos($msg, '404') !== false) {
                $msg = 'Target folder not found. Verify the Folder ID and ensure it is shared with the Service Account email.';
            } elseif (stripos($msg, 'forbidden') !== false || stripos($msg, '403') !== false) {
                $msg = 'Permission denied. Share the target Drive folder with the Service Account email address.';
            }

            return [
                'success' => false,
                'error' => 'Google Drive upload failed: ' . $msg,
            ];
        } catch (\Exception $e) {
            PrestaShopLogger::addLog(
                'PMA GDrive: Upload exception — ' . $e->getMessage(),
                3, null, 'PmaGoogleDriveService', 0, true
            );

            return [
                'success' => false,
                'error' => 'Google Drive upload failed: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Set "anyone with link" read permission on a file.
     *
     * @param Google\Service\Drive $service
     * @param string               $fileId
     */
    protected function setFilePermission(Google\Service\Drive $service, string $fileId): void
    {
        try {
            $permission = new Google\Service\Drive\Permission([
                'type' => 'anyone',
                'role' => 'reader',
            ]);

            $service->permissions->create($fileId, $permission, [
                'fields' => 'id',
            ]);
        } catch (\Exception $e) {
            // Non-fatal: file uploaded but sharing may fail if domain policy restricts it.
            PrestaShopLogger::addLog(
                'PMA GDrive: Could not set public permission on file ' . $fileId . ' — ' . $e->getMessage(),
                2, null, 'PmaGoogleDriveService', 0, true
            );
        }
    }

    /* ==================================================================
     *  CREDENTIAL FILE MANAGEMENT
     * ================================================================== */

    /**
     * Get the absolute directory path where credentials are stored.
     * Located outside public web root: _PS_ROOT_DIR_/var/pma_credentials/
     *
     * @return string
     */
    public function getCredentialsDir(): string
    {
        return _PS_ROOT_DIR_ . '/var/' . self::CREDENTIALS_DIR;
    }

    /**
     * Get the stored path to the Service Account JSON file.
     *
     * @return string Empty string if not configured
     */
    public function getCredentialsFilePath(): string
    {
        return (string) Configuration::get('PMA_GDRIVE_SA_JSON_PATH');
    }

    /**
     * Process an uploaded Service Account JSON file.
     *
     * - Validates JSON structure
     * - Moves to secure directory outside web root
     * - Sets restrictive file permissions (0600)
     * - Stores the path in Configuration
     *
     * @param array $uploadedFile $_FILES entry
     *
     * @return array ['success' => bool, 'error' => string, 'email' => string]
     */
    public function processUploadedCredentials(array $uploadedFile): array
    {
        // Check upload status
        if (!isset($uploadedFile['error']) || $uploadedFile['error'] !== UPLOAD_ERR_OK) {
            return ['success' => false, 'error' => 'File upload failed.'];
        }

        if (!is_uploaded_file($uploadedFile['tmp_name'])) {
            return ['success' => false, 'error' => 'Invalid upload.'];
        }

        // Verify extension
        $ext = strtolower(pathinfo($uploadedFile['name'], PATHINFO_EXTENSION));
        if ($ext !== 'json') {
            return ['success' => false, 'error' => 'Only .json files are accepted.'];
        }

        // Read and parse
        $jsonContent = file_get_contents($uploadedFile['tmp_name']);
        if ($jsonContent === false || strlen($jsonContent) > 50000) {
            return ['success' => false, 'error' => 'File could not be read or is too large (max 50 KB).'];
        }

        $parsed = json_decode($jsonContent, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return ['success' => false, 'error' => 'Invalid JSON: ' . json_last_error_msg()];
        }

        // Validate required Service Account fields
        $requiredKeys = ['type', 'project_id', 'private_key_id', 'private_key', 'client_email'];
        foreach ($requiredKeys as $key) {
            if (empty($parsed[$key])) {
                return ['success' => false, 'error' => 'Invalid Service Account JSON — missing field: ' . $key];
            }
        }

        if ($parsed['type'] !== 'service_account') {
            return [
                'success' => false,
                'error' => 'JSON "type" must be "service_account". Got: "' . htmlspecialchars($parsed['type']) . '"',
            ];
        }

        // Validate private key format (PEM)
        if (strpos($parsed['private_key'], '-----BEGIN') === false) {
            return ['success' => false, 'error' => 'Invalid private key format in JSON.'];
        }

        // Create secure storage directory
        $dir = $this->getCredentialsDir();
        if (!is_dir($dir)) {
            if (!mkdir($dir, 0700, true)) {
                return ['success' => false, 'error' => 'Failed to create credentials directory: ' . $dir];
            }

            // Write .htaccess to block web access
            file_put_contents($dir . '/.htaccess', "Deny from all\n");
            chmod($dir . '/.htaccess', 0644);
        }

        // Remove old credentials file if it exists
        $oldPath = $this->getCredentialsFilePath();
        if (!empty($oldPath) && is_file($oldPath)) {
            unlink($oldPath);
        }

        // Generate a unique filename (prevents guessing)
        $filename = 'sa_' . bin2hex(random_bytes(16)) . '.json';
        $destPath = $dir . '/' . $filename;

        // Move the file
        if (!move_uploaded_file($uploadedFile['tmp_name'], $destPath)) {
            return ['success' => false, 'error' => 'Failed to move credentials file to secure location.'];
        }

        // Set restrictive permissions: owner read/write only
        chmod($destPath, 0600);

        // Store the path in configuration
        Configuration::updateValue('PMA_GDRIVE_SA_JSON_PATH', $destPath);

        return [
            'success' => true,
            'email' => $parsed['client_email'],
            'project' => $parsed['project_id'],
        ];
    }

    /**
     * Delete the stored Service Account credentials file and clear config.
     *
     * @return bool
     */
    public function removeCredentials(): bool
    {
        $path = $this->getCredentialsFilePath();

        if (!empty($path) && is_file($path)) {
            // Overwrite with zeros before deleting (defense in depth)
            $size = filesize($path);
            if ($size > 0) {
                $fh = fopen($path, 'w');
                if ($fh) {
                    fwrite($fh, str_repeat("\0", $size));
                    fclose($fh);
                }
            }
            unlink($path);
        }

        Configuration::deleteByName('PMA_GDRIVE_SA_JSON_PATH');

        return true;
    }

    /* ==================================================================
     *  VALIDATION & DIAGNOSTICS
     * ================================================================== */

    /**
     * Validate the JSON structure of a Service Account credentials file.
     *
     * @param string $jsonPath Absolute file path
     *
     * @throws \RuntimeException If validation fails
     */
    protected function validateServiceAccountJson(string $jsonPath): void
    {
        $content = file_get_contents($jsonPath);

        if ($content === false) {
            throw new \RuntimeException('Cannot read Service Account JSON file.');
        }

        $parsed = json_decode($content, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \RuntimeException('Service Account JSON is corrupted: ' . json_last_error_msg());
        }

        if (($parsed['type'] ?? '') !== 'service_account') {
            throw new \RuntimeException(
                'Invalid credentials type. Expected "service_account", got "' . ($parsed['type'] ?? 'unknown') . '".'
            );
        }

        if (empty($parsed['private_key']) || empty($parsed['client_email'])) {
            throw new \RuntimeException('Service Account JSON is missing private_key or client_email.');
        }
    }

    /**
     * Get diagnostic info about the current Service Account configuration.
     *
     * @return array ['configured' => bool, 'email' => string, 'project' => string, 'folder_id' => string, 'error' => string]
     */
    public function getDiagnostics(): array
    {
        $result = [
            'configured' => false,
            'email' => '',
            'project' => '',
            'folder_id' => Configuration::get('PMA_GDRIVE_FOLDER_ID') ?: '',
            'auth_mode' => $this->getAuthMode(),
            'error' => '',
        ];

        if ($result['auth_mode'] === 'oauth_legacy') {
            $token = $this->module->getDecryptedConfig('DRIVE_TOKEN');
            $result['configured'] = !empty($token);
            if (!$result['configured']) {
                $result['error'] = 'No OAuth token configured.';
            }
            return $result;
        }

        // Service Account mode
        $jsonPath = $this->getCredentialsFilePath();

        if (empty($jsonPath)) {
            $result['error'] = 'No Service Account JSON uploaded yet.';
            return $result;
        }

        if (!is_file($jsonPath)) {
            $result['error'] = 'Credentials file not found at: ' . $jsonPath;
            return $result;
        }

        if (!is_readable($jsonPath)) {
            $result['error'] = 'Credentials file is not readable. Check file permissions.';
            return $result;
        }

        $content = file_get_contents($jsonPath);
        $parsed = json_decode($content, true);

        if (json_last_error() !== JSON_ERROR_NONE || ($parsed['type'] ?? '') !== 'service_account') {
            $result['error'] = 'Credentials file is corrupted or not a valid Service Account JSON.';
            return $result;
        }

        $result['configured'] = true;
        $result['email'] = $parsed['client_email'] ?? '';
        $result['project'] = $parsed['project_id'] ?? '';

        return $result;
    }

    /**
     * Test the Service Account connection by listing files (limit 1).
     *
     * @return array ['success' => bool, 'message' => string]
     */
    public function testConnection(): array
    {
        try {
            $service = $this->getDriveService();

            $params = ['pageSize' => 1, 'fields' => 'files(id, name)'];

            $folderId = Configuration::get('PMA_GDRIVE_FOLDER_ID');
            if (!empty($folderId)) {
                $params['q'] = "'" . addcslashes($folderId, "'\\") . "' in parents and trashed = false";
            }

            $results = $service->files->listFiles($params);

            $msg = 'Connection successful.';
            if (!empty($folderId)) {
                $files = $results->getFiles();
                $count = count($files);
                $msg .= ' Found ' . $count . ' file(s) in the configured folder.';
            }

            return ['success' => true, 'message' => $msg];
        } catch (Google\Service\Exception $e) {
            $errors = $e->getErrors();
            $msg = !empty($errors[0]['message']) ? $errors[0]['message'] : $e->getMessage();

            if (stripos($msg, '404') !== false || stripos($msg, 'notFound') !== false) {
                $msg = 'Folder not found. Check the Folder ID and ensure it is shared with the Service Account email.';
            }

            return ['success' => false, 'message' => 'Google Drive API error: ' . $msg];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => 'Connection failed: ' . $e->getMessage()];
        }
    }

    /* ==================================================================
     *  INTERNAL HELPERS
     * ================================================================== */

    /**
     * Ensure the Composer autoloader is loaded.
     */
    protected function ensureAutoloaderLoaded(): void
    {
        $autoload = _PS_MODULE_DIR_ . 'productmarketingassets/vendor/autoload.php';

        if (!class_exists('Google_Client') && file_exists($autoload)) {
            require_once $autoload;
        }

        if (!class_exists('Google_Client')) {
            throw new \RuntimeException(
                'Google API Client library not found. Run "composer install" in the module directory.'
            );
        }
    }
}
