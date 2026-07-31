<?php
/**
 * AdminProductLandingController.
 *
 * Hidden admin controller (no menu entry) used exclusively for AJAX
 * image upload/delete operations from the Product Landing tab.
 *
 * Endpoints (via ajax=1):
 *   action=uploadImage   — Upload a feature or review image.
 *   action=deleteImage   — Delete an uploaded image file.
 *
 * @author  Hicham Hamami - StationA
 * @license MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminProductLandingController extends ModuleAdminController
{
    /** @var string Absolute path to the module uploads directory */
    private $uploadDir;

    public function __construct()
    {
        parent::__construct();

        $this->ajax = true;
        $this->uploadDir = _PS_MODULE_DIR_ . 'landingpagecod/uploads/';
    }

    /**
     * AJAX: Upload an image (feature icon or review avatar).
     *
     * Expected POST params:
     *   - id_product (int)
     *   - image_type (string) "feature" or "review"
     *   - image_index (int) Item index (0-3 for features, 0-2 for reviews)
     *   - image (FILE)
     */
    public function ajaxProcessUploadImage()
    {
        $idProduct = (int) Tools::getValue('id_product');
        $imageType = Tools::getValue('image_type');
        $imageIndex = (int) Tools::getValue('image_index');

        // Validate inputs
        if (!$idProduct || !in_array($imageType, array('feature', 'review', 'pack'), true)) {
            $this->ajaxDie(json_encode(array(
                'success' => false,
                'message' => 'Invalid parameters.',
            )));
        }

        // Enforce index limits (features: 0-3, reviews: 0-49, packs: 0-19)
        if ($imageType === 'feature') {
            $maxIndex = 3;
        } elseif ($imageType === 'pack') {
            $maxIndex = 19;
        } else {
            $maxIndex = 49;
        }
        if ($imageIndex < 0 || $imageIndex > $maxIndex) {
            $this->ajaxDie(json_encode(array(
                'success' => false,
                'message' => 'Index out of range.',
            )));
        }

        // Check file — accept both 'image_file' (JS field name) and 'image' (legacy)
        $fileKey = isset($_FILES['image_file']) ? 'image_file' : 'image';
        if (!isset($_FILES[$fileKey]) || $_FILES[$fileKey]['error'] !== UPLOAD_ERR_OK) {
            $this->ajaxDie(json_encode(array(
                'success' => false,
                'message' => 'No valid file uploaded.',
            )));
        }

        // Validate image type (only jpg, png, gif, webp)
        $allowedMime = array('image/jpeg', 'image/png', 'image/gif', 'image/webp');
        $fileMime = mime_content_type($_FILES[$fileKey]['tmp_name']);

        if (!in_array($fileMime, $allowedMime, true)) {
            $this->ajaxDie(json_encode(array(
                'success' => false,
                'message' => 'Invalid image format. Allowed: JPG, PNG, GIF, WEBP.',
            )));
        }

        // Max file size: 2 MB
        if ($_FILES[$fileKey]['size'] > 2 * 1024 * 1024) {
            $this->ajaxDie(json_encode(array(
                'success' => false,
                'message' => 'File too large. Maximum 2 MB.',
            )));
        }

        // Ensure uploads directory exists
        if (!is_dir($this->uploadDir)) {
            @mkdir($this->uploadDir, 0755, true);
        }

        // Build unique filename: {id_product}_{type}_{index}.{ext}
        $ext = pathinfo($_FILES[$fileKey]['name'], PATHINFO_EXTENSION);
        $ext = Tools::strtolower($ext);

        if (!in_array($ext, array('jpg', 'jpeg', 'png', 'gif', 'webp'), true)) {
            $ext = 'jpg';
        }

        $filename = $idProduct . '_' . $imageType . '_' . $imageIndex . '.' . $ext;

        // Remove any previous file for this slot (might have different extension)
        $this->deleteSlotFiles($idProduct, $imageType, $imageIndex);

        // Move uploaded file
        $destination = $this->uploadDir . $filename;
        if (!move_uploaded_file($_FILES[$fileKey]['tmp_name'], $destination)) {
            $this->ajaxDie(json_encode(array(
                'success' => false,
                'message' => 'Failed to save file.',
            )));
        }

        $this->ajaxDie(json_encode(array(
            'success'  => true,
            'filename' => $filename,
        )));
    }

    /**
     * AJAX: Delete an uploaded image.
     *
     * Expected POST params:
     *   - id_product (int)
     *   - image_type (string)
     *   - image_index (int)
     */
    public function ajaxProcessDeleteImage()
    {
        $idProduct = (int) Tools::getValue('id_product');
        $imageType = Tools::getValue('image_type');
        $imageIndex = (int) Tools::getValue('image_index');

        if (!$idProduct || !in_array($imageType, array('feature', 'review', 'pack'), true)) {
            $this->ajaxDie(json_encode(array(
                'success' => false,
                'message' => 'Invalid parameters.',
            )));
        }

        $this->deleteSlotFiles($idProduct, $imageType, $imageIndex);

        $this->ajaxDie(json_encode(array(
            'success' => true,
        )));
    }

    /**
     * Delete all files matching a given slot (handles unknown extensions).
     *
     * @param int    $idProduct
     * @param string $type
     * @param int    $index
     */
    private function deleteSlotFiles($idProduct, $type, $index)
    {
        $pattern = $this->uploadDir . (int) $idProduct . '_' . $type . '_' . (int) $index . '.*';

        foreach (glob($pattern) as $file) {
            @unlink($file);
        }
    }
}
