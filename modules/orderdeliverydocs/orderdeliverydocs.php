<?php
/**
 * Order Delivery Documents Module
 *
 * Allows uploading PDF delivery documents from external carriers
 * on the admin order page.
 *
 * Compatible with PrestaShop 8.x
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class OrderDeliveryDocs extends Module
{
    const UPLOAD_DIR = 'upload/order_delivery_docs/';

    public function __construct()
    {
        $this->name = 'orderdeliverydocs';
        $this->tab = 'shipping_logistics';
        $this->version = '1.0.0';
        $this->author = 'Twiza';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = [
            'min' => '1.7.7.0',
            'max' => '8.99.99',
        ];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Order Delivery Documents');
        $this->description = $this->l('Upload and manage PDF delivery documents from external carriers on order pages.');
        $this->confirmUninstall = $this->l('Are you sure? All uploaded delivery documents data will be removed.');
    }

    public function install()
    {
        $sql = file_get_contents(dirname(__FILE__) . '/sql/install.sql');
        $sql = str_replace('PREFIX_', _DB_PREFIX_, $sql);

        $statements = array_filter(array_map('trim', explode(';', $sql)));
        foreach ($statements as $statement) {
            if (!empty($statement)) {
                if (!Db::getInstance()->execute($statement)) {
                    return false;
                }
            }
        }

        // Create upload directory
        $uploadDir = _PS_ROOT_DIR_ . '/' . self::UPLOAD_DIR;
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
            // Protect directory
            file_put_contents($uploadDir . '.htaccess', "deny from all\n<FilesMatch \"\\.pdf$\">\n    allow from all\n</FilesMatch>");
            file_put_contents($uploadDir . 'index.php', '<?php header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");header("Last-Modified: ".gmdate("D, d M Y H:i:s")." GMT");header("Cache-Control: no-store, no-cache, must-revalidate");header("Cache-Control: post-check=0, pre-check=0", false);header("Pragma: no-cache");header("Location: ../");exit;');
        }

        return parent::install()
            && $this->registerHook('displayAdminOrderMain')
            && $this->registerHook('actionAdminControllerSetMedia');
    }

    public function uninstall()
    {
        $sql = file_get_contents(dirname(__FILE__) . '/sql/uninstall.sql');
        $sql = str_replace('PREFIX_', _DB_PREFIX_, $sql);

        $statements = array_filter(array_map('trim', explode(';', $sql)));
        foreach ($statements as $statement) {
            if (!empty($statement)) {
                Db::getInstance()->execute($statement);
            }
        }

        return parent::uninstall();
    }

    /**
     * Add CSS/JS for admin
     */
    public function hookActionAdminControllerSetMedia()
    {
        $controller = Tools::getValue('controller');
        if ($controller === 'AdminOrders') {
            $this->context->controller->addCSS($this->_path . 'views/css/admin_order.css');
        }
    }

    /**
     * Display upload form and document list on order page
     */
    public function hookDisplayAdminOrderMain($params)
    {
        $orderId = (int) $params['id_order'];

        // Handle upload
        if (Tools::isSubmit('submitDeliveryDoc') && (int) Tools::getValue('delivery_doc_order_id') === $orderId) {
            $this->processUpload($orderId);
        }

        // Handle delete
        if (Tools::isSubmit('deleteDeliveryDoc') && (int) Tools::getValue('delivery_doc_order_id') === $orderId) {
            $this->processDelete($orderId);
        }

        $documents = $this->getDocuments($orderId);
        $uploadUrl = $this->context->link->getAdminLink('AdminOrders', true, ['route' => 'admin_orders_view', 'orderId' => $orderId]);

        $this->context->smarty->assign([
            'delivery_documents' => $documents,
            'order_id' => $orderId,
            'upload_url' => $uploadUrl,
            'download_token' => Tools::getAdminTokenLite('AdminOrderDeliveryDocs'),
            'download_controller' => 'AdminOrderDeliveryDocs',
            'module_dir' => $this->_path,
            'max_upload_size' => $this->getMaxUploadSize(),
        ]);

        return $this->display(__FILE__, 'views/templates/hook/admin_order.tpl');
    }

    /**
     * Process PDF upload
     */
    private function processUpload($orderId)
    {
        if (!isset($_FILES['delivery_doc_file']) || $_FILES['delivery_doc_file']['error'] !== UPLOAD_ERR_OK) {
            $this->context->controller->errors[] = $this->l('Error uploading file. Please try again.');
            return;
        }

        $file = $_FILES['delivery_doc_file'];

        // Validate file type
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($file['tmp_name']);
        if ($mimeType !== 'application/pdf') {
            $this->context->controller->errors[] = $this->l('Only PDF files are allowed.');
            return;
        }

        // Validate file size (max 10MB)
        $maxSize = 10 * 1024 * 1024;
        if ($file['size'] > $maxSize) {
            $this->context->controller->errors[] = $this->l('File size must not exceed 10 MB.');
            return;
        }

        // Validate file extension
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($ext !== 'pdf') {
            $this->context->controller->errors[] = $this->l('Only PDF files are allowed.');
            return;
        }

        $carrierName = pSQL(Tools::getValue('delivery_doc_carrier', ''));
        $docReference = pSQL(Tools::getValue('delivery_doc_reference', ''));

        // Generate unique filename
        $uniqueName = 'order_' . $orderId . '_' . uniqid() . '.pdf';
        $uploadPath = _PS_ROOT_DIR_ . '/' . self::UPLOAD_DIR . $uniqueName;

        if (!move_uploaded_file($file['tmp_name'], $uploadPath)) {
            $this->context->controller->errors[] = $this->l('Failed to save file. Please check directory permissions.');
            return;
        }

        // Save to database
        $result = Db::getInstance()->insert('order_delivery_docs', [
            'id_order' => (int) $orderId,
            'filename' => pSQL($uniqueName),
            'original_filename' => pSQL(pathinfo($file['name'], PATHINFO_FILENAME) . '.pdf'),
            'carrier_name' => $carrierName,
            'doc_reference' => $docReference,
            'file_size' => (int) $file['size'],
            'id_employee' => (int) $this->context->employee->id,
            'date_add' => date('Y-m-d H:i:s'),
        ]);

        if ($result) {
            $this->context->controller->confirmations[] = $this->l('Delivery document uploaded successfully.');
        } else {
            @unlink($uploadPath);
            $this->context->controller->errors[] = $this->l('Failed to save document information.');
        }
    }

    /**
     * Process document deletion
     */
    private function processDelete($orderId)
    {
        $docId = (int) Tools::getValue('delivery_doc_id');

        $doc = Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . 'order_delivery_docs` WHERE `id_order_delivery_doc` = ' . $docId . ' AND `id_order` = ' . (int) $orderId
        );

        if (!$doc) {
            $this->context->controller->errors[] = $this->l('Document not found.');
            return;
        }

        $filePath = _PS_ROOT_DIR_ . '/' . self::UPLOAD_DIR . $doc['filename'];
        if (file_exists($filePath)) {
            @unlink($filePath);
        }

        Db::getInstance()->delete('order_delivery_docs', 'id_order_delivery_doc = ' . $docId);

        $this->context->controller->confirmations[] = $this->l('Document deleted successfully.');
    }

    /**
     * Get documents for an order
     */
    public function getDocuments($orderId)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT d.*, e.firstname, e.lastname
             FROM `' . _DB_PREFIX_ . 'order_delivery_docs` d
             LEFT JOIN `' . _DB_PREFIX_ . 'employee` e ON e.id_employee = d.id_employee
             WHERE d.id_order = ' . (int) $orderId . '
             ORDER BY d.date_add DESC'
        );

        if (!$rows) {
            return [];
        }

        foreach ($rows as &$row) {
            $row['file_size_formatted'] = $this->formatFileSize((int) $row['file_size']);
            $row['employee_name'] = $row['firstname'] . ' ' . $row['lastname'];
        }

        return $rows;
    }

    /**
     * Format file size
     */
    private function formatFileSize($bytes)
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024, 2) . ' KB';
        }
        return $bytes . ' B';
    }

    /**
     * Get max upload size
     */
    private function getMaxUploadSize()
    {
        $maxUpload = (int) ini_get('upload_max_filesize');
        $maxPost = (int) ini_get('post_max_size');
        $moduleMax = 10; // 10 MB module limit
        return min($maxUpload, $maxPost, $moduleMax);
    }
}
