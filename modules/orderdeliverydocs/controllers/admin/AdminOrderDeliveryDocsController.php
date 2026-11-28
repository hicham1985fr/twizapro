<?php
/**
 * Admin controller for downloading delivery documents securely.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminOrderDeliveryDocsController extends ModuleAdminController
{
    public function __construct()
    {
        parent::__construct();
        $this->bootstrap = true;
    }

    public function initContent()
    {
        $action = Tools::getValue('action');

        if ($action === 'download') {
            $this->processDownload();
        }

        // Redirect back if no valid action
        Tools::redirectAdmin($this->context->link->getAdminLink('AdminOrders'));
    }

    private function processDownload()
    {
        $docId = (int) Tools::getValue('id_doc');

        if (!$docId) {
            die($this->module->l('Invalid document ID.'));
        }

        $doc = Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . 'order_delivery_docs`
             WHERE `id_order_delivery_doc` = ' . $docId
        );

        if (!$doc) {
            die($this->module->l('Document not found.'));
        }

        $filePath = _PS_ROOT_DIR_ . '/upload/order_delivery_docs/' . $doc['filename'];

        if (!file_exists($filePath)) {
            die($this->module->l('File not found on server.'));
        }

        // Validate the file is actually a PDF
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($filePath);
        if ($mimeType !== 'application/pdf') {
            die($this->module->l('Invalid file type.'));
        }

        // Serve the file
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . basename($doc['original_filename']) . '"');
        header('Content-Length: ' . filesize($filePath));
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('Pragma: public');

        readfile($filePath);
        exit;
    }
}
