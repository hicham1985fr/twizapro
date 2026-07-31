<?php
/**
 * Copyright since 2007 PrestaShop SA and Contributors
 * PrestaShop is an International Registered Trademark & Property of PrestaShop SA
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Open Software License (OSL 3.0)
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/OSL-3.0
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade PrestaShop to newer
 * versions in the future. If you wish to customize PrestaShop for your
 * needs please refer to https://devdocs.prestashop.com/ for more information.
 *
 * @author    PrestaShop SA and Contributors <contact@prestashop.com>
 * @copyright Since 2007 PrestaShop SA and Contributors
 * @license   https://opensource.org/licenses/OSL-3.0 Open Software License (OSL 3.0)
 */

use PrestaShop\PrestaShop\Core\Util\Sorter;

/**
 * @since 1.5
 */
class HTMLTemplateDeliverySlipCore extends HTMLTemplate
{
    /**
     * @var Order
     */
    public $order;

    /** @var OrderInvoice Order invoice */
    public $order_invoice;

    /**
     * @param OrderInvoice $order_invoice
     * @param Smarty $smarty
     * @param bool $bulk_mode
     *
     * @throws PrestaShopException
     */
    public function __construct(OrderInvoice $order_invoice, Smarty $smarty, $bulk_mode = false)
    {
        $this->order_invoice = $order_invoice;
        $this->order = new Order($this->order_invoice->id_order);
        $this->smarty = $smarty;

        // If shop_address is null, then update it with current one.
        // But no DB save required here to avoid massive updates for bulk PDF generation case.
        // (DB: bug fixed in 1.6.1.1 with upgrade SQL script to avoid null shop_address in old orderInvoices)
        if (empty($this->order_invoice->shop_address)) {
            $this->order_invoice->shop_address = OrderInvoice::getCurrentFormattedShopAddress((int) $this->order->id_shop);
            if (!$bulk_mode) {
                OrderInvoice::fixAllShopAddresses();
            }
        }

        // header informations
        // The date MUST be the delivery slip date and not the invoice date …
        // In case of empty date, use the old one …
        $this->date = Tools::displayDate($order_invoice->delivery_date) ?: Tools::displayDate($order_invoice->date_add);
        $prefix = Configuration::get('PS_DELIVERY_PREFIX', Context::getContext()->language->id);
        $this->title = sprintf(HTMLTemplateDeliverySlip::l('%1$s%2$06d'), $prefix, $this->order_invoice->delivery_number);

        // footer informations
        $this->shop = new Shop((int) $this->order->id_shop);
    }

    /**
     * Returns the template's HTML header.
     *
     * @return string HTML header
     */
    public function getHeader()
    {
        return '';
    }

    public function getFooter()
    {
        return '';
    }

    public function getPagination()
    {
        return '';
    }

    /**
     * Returns the template's HTML content.
     *
     * @return string HTML content
     */
    public function getContent()
    {
        $delivery_address = new Address((int) $this->order->id_address_delivery);
        $formatted_delivery_address = AddressFormat::generateAddress($delivery_address, [], '<br />', ' ');
        $formatted_invoice_address = '';

        if ($this->order->id_address_delivery != $this->order->id_address_invoice) {
            $invoice_address = new Address((int) $this->order->id_address_invoice);
            $formatted_invoice_address = AddressFormat::generateAddress($invoice_address, [], '<br />', ' ');
        }

        $carrier = new Carrier($this->order->id_carrier);
        $carrier->name = ($carrier->name == '0' ? Configuration::get('PS_SHOP_NAME') : $carrier->name);

        $order_details = $this->order_invoice->getProducts();
        if (Configuration::get('PS_PDF_IMG_DELIVERY')) {
            foreach ($order_details as &$order_detail) {
                if ($order_detail['image'] != null) {
                    $name = 'product_mini_' . (int) $order_detail['product_id'] . (isset($order_detail['product_attribute_id']) ? '_' . (int) $order_detail['product_attribute_id'] : '') . '.jpg';
                    $path = _PS_PRODUCT_IMG_DIR_ . $order_detail['image']->getExistingImgPath() . '.jpg';

                    $order_detail['image_tag'] = preg_replace(
                        '/\.*' . preg_quote(__PS_BASE_URI__, '/') . '/',
                        _PS_ROOT_DIR_ . DIRECTORY_SEPARATOR,
                        ImageManager::thumbnail($path, $name, 45, 'jpg', false),
                        1
                    );

                    if (file_exists(_PS_TMP_IMG_DIR_ . $name)) {
                        $order_detail['image_size'] = getimagesize(_PS_TMP_IMG_DIR_ . $name);
                    } else {
                        $order_detail['image_size'] = false;
                    }
                }
            }
        }

        // Sort products by Reference ID (and if equals (like combination) by Supplier Reference)
        $sorter = new Sorter();
        $order_details = $sorter->natural($order_details, Sorter::ORDER_DESC, 'product_reference', 'product_supplier_reference');

        $this->smarty->assign([
            'order' => $this->order,
            'order_details' => $order_details,
            'delivery_address' => $formatted_delivery_address,
            'invoice_address' => $formatted_invoice_address,
            'order_invoice' => $this->order_invoice,
            'carrier' => $carrier,
            'display_product_images' => Configuration::get('PS_PDF_IMG_DELIVERY'),
        ]);

        $tpls = [
            'style_tab' => $this->smarty->fetch($this->getTemplate('delivery-slip.style-tab')),
            'addresses_tab' => $this->smarty->fetch($this->getTemplate('delivery-slip.addresses-tab')),
            'summary_tab' => $this->smarty->fetch($this->getTemplate('delivery-slip.summary-tab')),
            'product_tab' => $this->smarty->fetch($this->getTemplate('delivery-slip.product-tab')),
            'payment_tab' => $this->smarty->fetch($this->getTemplate('delivery-slip.payment-tab')),
        ];
        $this->smarty->assign($tpls);

        
        // === COD_PATCH_START ===
        $cod_order = $this->order;
        $cod_carrier = new Carrier((int) $cod_order->id_carrier, (int) $cod_order->id_lang);
        $cod_address = new Address((int) $cod_order->id_address_delivery);
        $cod_country = new Country((int) $cod_address->id_country, (int) $cod_order->id_lang);
        $cod_phone = !empty($cod_address->phone_mobile) ? $cod_address->phone_mobile : $cod_address->phone;
        $cod_city = !empty($cod_address->city) ? $cod_address->city : $cod_address->address1;
        $cod_products = $cod_order->getProducts();
        $cod_lines = array();
        foreach ($cod_products as $p) {
            $cod_lines[] = $p['product_name'] . ' x' . (int) $p['product_quantity'];
        }
        // Get order note/comment - only show real customer comments
        // Skip auto-generated notes from Quick Order module and system change logs
        $cod_note = '';
        if (!empty($cod_order->note)) {
            $note_text = $cod_order->note;
            // Skip entirely if it's a Quick Order auto-generated note
            $is_auto_note = (strpos($note_text, '[QUICK ORDER]') !== false);
            if (!$is_auto_note) {
                // Remove "CHANGES DETECTED" blocks
                if (strpos($note_text, '--- CHANGES DETECTED') !== false) {
                    $note_text = preg_replace('/\s*---\s*CHANGES DETECTED\s*---.*$/s', '', $note_text);
                }
                $cod_note = trim($note_text);
            }
        }
        // Fallback: check customer messages (non-private, non-employee)
        if (empty($cod_note)) {
            $messages = Message::getMessagesByOrderId((int) $cod_order->id, false);
            if (!empty($messages)) {
                foreach ($messages as $msg) {
                    if (empty($msg['id_employee'])) {
                        $cod_note = $msg['message'];
                        break;
                    }
                }
            }
        }

        // Get logo path - use the active shop logo (PS_LOGO), not the default invoice logo
        $ps_logo = Configuration::get('PS_LOGO');
        $logo_path = _PS_IMG_DIR_ . $ps_logo;
        if (empty($ps_logo) || !file_exists($logo_path)) {
            $logo_path = _PS_IMG_DIR_ . 'logo.jpg';
        }

        // Generate barcode images (TCPDF <barcode> HTML tag doesn't work in writeHTML)
        $ref = $cod_order->reference;
        $barcode_1d_path = _PS_TMP_IMG_DIR_ . 'delivery_barcode_' . $ref . '.png';
        $barcode_qr_path = _PS_TMP_IMG_DIR_ . 'delivery_qr_' . $ref . '.png';

        $barcode1d = new TCPDFBarcode($ref, 'C128');
        file_put_contents($barcode_1d_path, $barcode1d->getBarcodePngData(2, 50));

        $barcode2d = new TCPDF2DBarcode($ref, 'QRCODE,M');
        file_put_contents($barcode_qr_path, $barcode2d->getBarcodePngData(6, 6));

        $this->smarty->assign(array(
            'shop_name'        => (string) Configuration::get('PS_SHOP_NAME'),
            'shop_phone'       => (string) Configuration::get('PS_SHOP_PHONE'),
            'client_firstname' => $cod_address->firstname,
            'client_lastname'  => $cod_address->lastname,
            'client_address'   => $cod_address->address1,
            'client_address2'  => $cod_address->address2,
            'client_city'      => $cod_city,
            'client_postcode'  => $cod_address->postcode,
            'client_phone'     => $cod_phone,
            'client_country'   => $cod_country->name,
            'order_reference'  => $ref,
            'order_date'       => date('Y-m-d H:i', strtotime($cod_order->date_add)),
            'delivery_number'  => $this->order_invoice->delivery_number,
            'carrier_name'     => $cod_carrier->name,
            'total_weight'     => $cod_order->getTotalWeight(),
            'shipping_cost'    => number_format((float) $cod_order->total_shipping_tax_incl, 2, '.', ''),
            'cod_amount'       => number_format((float) $cod_order->total_paid_tax_incl, 2, '.', ''),
            'payment_method'   => $cod_order->payment,
            'products_summary' => implode(' | ', $cod_lines),
            'order_comment'    => $cod_note,
            'logo_path'        => $logo_path,
            'barcode_1d_path'  => $barcode_1d_path,
            'barcode_qr_path'  => $barcode_qr_path,
        ));
        // === COD_PATCH_END ===

        return $this->smarty->fetch($this->getTemplate('delivery-slip'));
    }

    /**
     * Returns the template filename when using bulk rendering.
     *
     * @return string filename
     */
    public function getBulkFilename()
    {
        return 'deliveries.pdf';
    }

    /**
     * Returns the template filename.
     *
     * @return string filename
     */
    public function getFilename()
    {
        return Configuration::get('PS_DELIVERY_PREFIX', Context::getContext()->language->id, null, $this->order->id_shop) . sprintf('%06d', $this->order_invoice->delivery_number) . '.pdf';
    }
}
