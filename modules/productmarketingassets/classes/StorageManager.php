<?php
/**
 * StorageManager — Handles file uploads to external cloud providers.
 *
 * Supports: Amazon S3, Wasabi, Backblaze B2, Dropbox, Google Drive.
 * S3/Wasabi/B2 use the S3-compatible REST API (Signature V4).
 * Dropbox uses their content upload HTTP API.
 * Google Drive uses the REST v3 upload API.
 *
 * @author  Internal
 * @license AFL-3.0
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class PmaStorageManager
{
    /** @var ProductMarketingAssets */
    protected $module;

    /** @var int Max upload size in bytes (200 MB) */
    const MAX_FILE_SIZE = 209715200;

    /** @var string[] Allowed MIME types */
    const ALLOWED_MIME_TYPES = [
        // Images
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
        'image/svg+xml',
        'image/bmp',
        'image/tiff',
        // Videos
        'video/mp4',
        'video/quicktime',
        'video/x-msvideo',
        'video/webm',
        'video/x-matroska',
        'video/mpeg',
        // Documents
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.ms-powerpoint',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'text/plain',
        'text/csv',
        'application/zip',
        'application/x-rar-compressed',
    ];

    /** @var string[] Allowed file extensions */
    const ALLOWED_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'bmp', 'tiff', 'tif',
        'mp4', 'mov', 'avi', 'webm', 'mkv', 'mpeg', 'mpg',
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx',
        'txt', 'csv', 'zip', 'rar',
    ];

    /** @var array S3-compatible endpoint mapping */
    const S3_ENDPOINTS = [
        's3' => 's3.{region}.amazonaws.com',
        'wasabi' => 's3.{region}.wasabisys.com',
        'b2' => 's3.{region}.backblazeb2.com',
    ];

    public function __construct(ProductMarketingAssets $module)
    {
        $this->module = $module;
    }

    /* ==================================================================
     *  PUBLIC API
     * ================================================================== */

    /**
     * Upload a file to the configured storage provider.
     *
     * @param array  $file           $_FILES entry
     * @param string $provider       s3|wasabi|b2|dropbox|drive
     * @param int    $idProduct      Product ID (used for path)
     * @param string $subfolder      Optional subfolder (e.g. 'videos')
     *
     * @return array ['success' => bool, 'url' => string, 'error' => string]
     */
    public function upload(array $file, string $provider, int $idProduct, string $subfolder = ''): array
    {
        // Validate file
        $validation = $this->validateFile($file);
        if ($validation !== true) {
            return ['success' => false, 'error' => $validation];
        }

        // Generate a safe remote path
        $remotePath = $this->buildRemotePath($idProduct, $file['name'], $subfolder);

        switch ($provider) {
            case 's3':
            case 'wasabi':
            case 'b2':
                return $this->uploadS3Compatible($file, $provider, $remotePath);

            case 'dropbox':
                return $this->uploadDropbox($file, $remotePath);

            case 'drive':
                return $this->uploadGoogleDrive($file, $remotePath);

            default:
                return ['success' => false, 'error' => 'Unknown storage provider: ' . $provider];
        }
    }

    /* ==================================================================
     *  FILE VALIDATION
     * ================================================================== */

    /**
     * @param array $file $_FILES entry
     * @return true|string true if valid, error message otherwise
     */
    protected function validateFile(array $file)
    {
        // Check upload errors
        if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
            $errors = [
                UPLOAD_ERR_INI_SIZE => 'File exceeds server upload limit.',
                UPLOAD_ERR_FORM_SIZE => 'File exceeds form upload limit.',
                UPLOAD_ERR_PARTIAL => 'File was only partially uploaded.',
                UPLOAD_ERR_NO_FILE => 'No file was uploaded.',
                UPLOAD_ERR_NO_TMP_DIR => 'Server missing temporary folder.',
                UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
                UPLOAD_ERR_EXTENSION => 'Upload blocked by server extension.',
            ];
            $code = $file['error'] ?? -1;
            return $errors[$code] ?? 'Unknown upload error.';
        }

        // Check file exists and was uploaded via HTTP POST
        if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return 'Invalid upload — file not found.';
        }

        // Check size
        if ($file['size'] > self::MAX_FILE_SIZE) {
            return 'File too large. Maximum: ' . (self::MAX_FILE_SIZE / 1048576) . ' MB.';
        }

        if ($file['size'] === 0) {
            return 'File is empty.';
        }

        // Check extension
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            return 'File type not allowed: .' . $extension;
        }

        // Check MIME type (from actual file content)
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($file['tmp_name']);
        if (!in_array($mimeType, self::ALLOWED_MIME_TYPES, true)) {
            return 'MIME type not allowed: ' . $mimeType;
        }

        // Sanitize filename
        if (!Validate::isFileName($file['name'])) {
            return 'Invalid filename.';
        }

        return true;
    }

    /* ==================================================================
     *  PATH BUILDER
     * ================================================================== */

    /**
     * Build a safe remote path: marketing-assets/{product_id}/{subfolder}/{timestamp}_{safe_name}
     */
    protected function buildRemotePath(int $idProduct, string $originalName, string $subfolder = ''): string
    {
        $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($originalName));
        $safeName = substr($safeName, 0, 200); // Limit filename length
        $timestamp = date('Ymd_His');
        $unique = bin2hex(random_bytes(4));

        $path = 'marketing-assets/' . $idProduct;
        if (!empty($subfolder)) {
            $path .= '/' . preg_replace('/[^a-zA-Z0-9_-]/', '', $subfolder);
        }
        $path .= '/' . $timestamp . '_' . $unique . '_' . $safeName;

        return $path;
    }

    /* ==================================================================
     *  S3-COMPATIBLE UPLOAD (S3, Wasabi, Backblaze B2)
     * ================================================================== */

    /**
     * Upload to S3-compatible storage using AWS Signature V4.
     */
    protected function uploadS3Compatible(array $file, string $provider, string $remotePath): array
    {
        // Get credentials
        $accessKey = '';
        $secretKey = '';
        $bucket = '';
        $region = '';

        switch ($provider) {
            case 's3':
                $accessKey = $this->module->getDecryptedConfig('S3_ACCESS_KEY');
                $secretKey = $this->module->getDecryptedConfig('S3_SECRET_KEY');
                $bucket = Configuration::get('PMA_S3_BUCKET');
                $region = Configuration::get('PMA_S3_REGION') ?: 'us-east-1';
                break;
            case 'wasabi':
                $accessKey = $this->module->getDecryptedConfig('WASABI_ACCESS_KEY');
                $secretKey = $this->module->getDecryptedConfig('WASABI_SECRET_KEY');
                $bucket = Configuration::get('PMA_WASABI_BUCKET') ?: Configuration::get('PMA_S3_BUCKET');
                $region = Configuration::get('PMA_WASABI_REGION') ?: 'us-east-1';
                break;
            case 'b2':
                $accessKey = $this->module->getDecryptedConfig('B2_APP_KEY_ID');
                $secretKey = $this->module->getDecryptedConfig('B2_APP_KEY');
                $bucket = Configuration::get('PMA_B2_BUCKET') ?: Configuration::get('PMA_S3_BUCKET');
                $region = Configuration::get('PMA_B2_REGION') ?: 'us-west-004';
                break;
        }

        if (empty($accessKey) || empty($secretKey) || empty($bucket)) {
            return [
                'success' => false,
                'error' => 'Storage credentials not configured for ' . strtoupper($provider)
                    . '. Go to Modules → Product Marketing Assets → Configure.',
            ];
        }

        // Build endpoint
        $endpointTemplate = self::S3_ENDPOINTS[$provider] ?? self::S3_ENDPOINTS['s3'];
        $host = str_replace('{region}', $region, $endpointTemplate);
        $url = 'https://' . $bucket . '.' . $host . '/' . $remotePath;

        // Read file
        $fileContent = file_get_contents($file['tmp_name']);
        $contentType = mime_content_type($file['tmp_name']) ?: 'application/octet-stream';
        $contentHash = hash('sha256', $fileContent);

        // AWS Signature V4
        $dateTime = gmdate('Ymd\THis\Z');
        $dateShort = gmdate('Ymd');
        $service = 's3';
        $scope = $dateShort . '/' . $region . '/' . $service . '/aws4_request';

        $canonicalHeaders = "content-type:" . $contentType . "\n"
            . "host:" . $bucket . '.' . $host . "\n"
            . "x-amz-content-sha256:" . $contentHash . "\n"
            . "x-amz-date:" . $dateTime . "\n";

        $signedHeaders = 'content-type;host;x-amz-content-sha256;x-amz-date';

        $canonicalRequest = "PUT\n"
            . '/' . $remotePath . "\n"
            . "\n"
            . $canonicalHeaders . "\n"
            . $signedHeaders . "\n"
            . $contentHash;

        $stringToSign = "AWS4-HMAC-SHA256\n"
            . $dateTime . "\n"
            . $scope . "\n"
            . hash('sha256', $canonicalRequest);

        $signingKey = hash_hmac('sha256', 'aws4_request',
            hash_hmac('sha256', $service,
                hash_hmac('sha256', $region,
                    hash_hmac('sha256', $dateShort, 'AWS4' . $secretKey, true),
                    true),
                true),
            true);

        $signature = hash_hmac('sha256', $stringToSign, $signingKey);

        $authorization = 'AWS4-HMAC-SHA256 Credential=' . $accessKey . '/' . $scope
            . ',SignedHeaders=' . $signedHeaders
            . ',Signature=' . $signature;

        // Execute PUT request
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => 'PUT',
            CURLOPT_POSTFIELDS => $fileContent,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 300,
            CURLOPT_CONNECTTIMEOUT => 30,
            CURLOPT_HTTPHEADER => [
                'Content-Type: ' . $contentType,
                'Host: ' . $bucket . '.' . $host,
                'x-amz-content-sha256: ' . $contentHash,
                'x-amz-date: ' . $dateTime,
                'Authorization: ' . $authorization,
            ],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($httpCode === 200 || $httpCode === 201) {
            return [
                'success' => true,
                'url' => $url,
                'provider' => $provider,
                'path' => $remotePath,
            ];
        }

        PrestaShopLogger::addLog(
            'PMA StorageManager: S3 upload failed — HTTP ' . $httpCode . ' — ' . $curlError . ' — ' . substr($response, 0, 500),
            3, null, 'PmaStorageManager', 0, true
        );

        return [
            'success' => false,
            'error' => 'Upload to ' . strtoupper($provider) . ' failed (HTTP ' . $httpCode . '). Check credentials and bucket configuration.',
        ];
    }

    /* ==================================================================
     *  DROPBOX UPLOAD
     * ================================================================== */

    /**
     * Upload to Dropbox using Content Upload API v2.
     */
    protected function uploadDropbox(array $file, string $remotePath): array
    {
        $token = $this->module->getDecryptedConfig('DROPBOX_TOKEN');

        if (empty($token)) {
            return [
                'success' => false,
                'error' => 'Dropbox access token not configured. Go to Modules → Product Marketing Assets → Configure.',
            ];
        }

        $dropboxPath = '/' . ltrim($remotePath, '/');
        $fileContent = file_get_contents($file['tmp_name']);

        $apiArg = json_encode([
            'path' => $dropboxPath,
            'mode' => 'add',
            'autorename' => true,
            'mute' => false,
        ]);

        // Upload file
        $ch = curl_init('https://content.dropboxapi.com/2/files/upload');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $fileContent,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 300,
            CURLOPT_CONNECTTIMEOUT => 30,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $token,
                'Dropbox-API-Arg: ' . $apiArg,
                'Content-Type: application/octet-stream',
            ],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($httpCode !== 200) {
            PrestaShopLogger::addLog(
                'PMA StorageManager: Dropbox upload failed — HTTP ' . $httpCode . ' — ' . $curlError,
                3, null, 'PmaStorageManager', 0, true
            );
            return [
                'success' => false,
                'error' => 'Dropbox upload failed (HTTP ' . $httpCode . '). Check your access token.',
            ];
        }

        $result = json_decode($response, true);
        $dropboxFilePath = $result['path_display'] ?? $dropboxPath;

        // Create a shared link so we get a public URL
        $ch = curl_init('https://api.dropboxapi.com/2/sharing/create_shared_link_with_settings');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode([
                'path' => $dropboxFilePath,
                'settings' => [
                    'requested_visibility' => 'public',
                ],
            ]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $token,
                'Content-Type: application/json',
            ],
        ]);

        $linkResponse = curl_exec($ch);
        $linkHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $externalUrl = '';

        if ($linkHttpCode === 200) {
            $linkResult = json_decode($linkResponse, true);
            $externalUrl = $linkResult['url'] ?? '';
            // Convert to direct download link
            $externalUrl = str_replace('www.dropbox.com', 'dl.dropboxusercontent.com', $externalUrl);
            $externalUrl = str_replace('?dl=0', '', $externalUrl);
        } elseif ($linkHttpCode === 409) {
            // Shared link may already exist — retrieve it
            $ch = curl_init('https://api.dropboxapi.com/2/sharing/list_shared_links');
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode([
                    'path' => $dropboxFilePath,
                    'direct_only' => true,
                ]),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_HTTPHEADER => [
                    'Authorization: Bearer ' . $token,
                    'Content-Type: application/json',
                ],
            ]);

            $existingResponse = curl_exec($ch);
            curl_close($ch);

            $existingResult = json_decode($existingResponse, true);
            if (!empty($existingResult['links'][0]['url'])) {
                $externalUrl = $existingResult['links'][0]['url'];
                $externalUrl = str_replace('www.dropbox.com', 'dl.dropboxusercontent.com', $externalUrl);
                $externalUrl = str_replace('?dl=0', '', $externalUrl);
            }
        }

        if (empty($externalUrl)) {
            // Fallback: use Dropbox path-based reference
            $externalUrl = 'https://www.dropbox.com/home' . $dropboxFilePath;
        }

        return [
            'success' => true,
            'url' => $externalUrl,
            'provider' => 'dropbox',
            'path' => $dropboxFilePath,
        ];
    }

    /* ==================================================================
     *  GOOGLE DRIVE UPLOAD
     * ================================================================== */

    /**
     * Upload to Google Drive via PmaGoogleDriveService.
     *
     * Supports both Service Account (automatic tokens) and legacy OAuth.
     * The PmaGoogleDriveService handles authentication mode routing internally.
     */
    protected function uploadGoogleDrive(array $file, string $remotePath): array
    {
        $gdriveService = new PmaGoogleDriveService($this->module);
        $authMode = $gdriveService->getAuthMode();

        // Service Account mode: use the google/apiclient SDK
        if ($authMode === 'service_account') {
            return $gdriveService->uploadFile($file, $remotePath);
        }

        // Legacy OAuth mode: use raw cURL with manual token
        return $this->uploadGoogleDriveLegacy($file, $remotePath);
    }

    /**
     * Legacy Google Drive upload using manual OAuth token and raw cURL.
     *
     * @deprecated Use Service Account mode instead.
     */
    protected function uploadGoogleDriveLegacy(array $file, string $remotePath): array
    {
        $token = $this->module->getDecryptedConfig('DRIVE_TOKEN');

        if (empty($token)) {
            return [
                'success' => false,
                'error' => 'Google Drive OAuth token not configured (legacy mode). '
                    . 'Switch to Service Account mode in Module → Configure → Google Drive.',
            ];
        }

        $fileName = basename($remotePath);
        $mimeType = mime_content_type($file['tmp_name']) ?: 'application/octet-stream';
        $fileContent = file_get_contents($file['tmp_name']);

        // Multipart upload: metadata + file content
        $boundary = 'pma_boundary_' . bin2hex(random_bytes(8));

        $metadata = ['name' => $fileName];

        // Include folder ID if configured
        $folderId = Configuration::get('PMA_GDRIVE_FOLDER_ID');
        if (!empty($folderId)) {
            $metadata['parents'] = [$folderId];
        }

        $metadataJson = json_encode($metadata);

        $body = "--{$boundary}\r\n"
            . "Content-Type: application/json; charset=UTF-8\r\n\r\n"
            . $metadataJson . "\r\n"
            . "--{$boundary}\r\n"
            . "Content-Type: {$mimeType}\r\n\r\n"
            . $fileContent . "\r\n"
            . "--{$boundary}--";

        $ch = curl_init('https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&fields=id,webViewLink,webContentLink');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 300,
            CURLOPT_CONNECTTIMEOUT => 30,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $token,
                'Content-Type: multipart/related; boundary=' . $boundary,
                'Content-Length: ' . strlen($body),
            ],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($httpCode !== 200) {
            PrestaShopLogger::addLog(
                'PMA StorageManager: Google Drive legacy upload failed — HTTP ' . $httpCode . ' — ' . $curlError,
                3, null, 'PmaStorageManager', 0, true
            );
            return [
                'success' => false,
                'error' => 'Google Drive upload failed (HTTP ' . $httpCode . '). Legacy OAuth token may have expired. Switch to Service Account mode.',
            ];
        }

        $result = json_decode($response, true);
        $externalUrl = $result['webViewLink']
            ?? $result['webContentLink']
            ?? ('https://drive.google.com/file/d/' . ($result['id'] ?? '') . '/view');

        return [
            'success' => true,
            'url' => $externalUrl,
            'provider' => 'drive',
            'path' => $result['id'] ?? $remotePath,
        ];
    }
}
