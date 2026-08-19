<?php
/**
 * Copyright since 2007 PrestaShop SA and Contributors
 * PrestaShop is an International Registered Trademark & Property of PrestaShop SA
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License 3.0 (AFL-3.0)
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * @author    PrestaShop SA <contact@prestashop.com>
 * @copyright Since 2007 PrestaShop SA and Contributors
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 */

// require _PS_MODULE_DIR_.'psgdpr/psgdpr.php';

class HTMLTemplatePSGDPRModule extends HTMLTemplate
{
    /**
     * @var array
     */
    public $personalData;

    /**
     * @var bool
     */
    public $available_in_your_account = false;

    /**
     * @var Context
     */
    public $context;

    /**
     * @param array $personalData
     * @param Smarty $smarty
     *
     * @throws PrestaShopException
     */
    public function __construct($personalData, Smarty $smarty)
    {
        $this->personalData = $personalData;
        $this->smarty = $smarty;
        $this->context = Context::getContext();

        $firstname = $this->personalData['prestashopData']['customerInfo']['firstname'];
        $lastname = $this->personalData['prestashopData']['customerInfo']['lastname'];
        $this->title = $firstname . ' ' . $lastname;
        $this->date = Tools::displayDate(date('Y-m-d H:i:s'));

        $this->shop = new Shop((int) Context::getContext()->shop->id);
    }

    /**
     * Returns the template's HTML header
     *
     * TWIZA — brief « Modifications UX Compte Client » §7e. Same data as the
     * shared pdf/header.tpl, laid out so the logo survives the Arabic mirror.
     *
     * @return string HTML header
     *
     * @throws SmartyException
     */
    public function getHeader()
    {
        $this->assignCommonHeaderData();
        $this->smarty->assign([
            'shop_name' => Configuration::get('PS_SHOP_NAME'),
            'is_rtl' => (bool) $this->context->language->is_rtl,
        ]);

        return $this->smarty->fetch($this->getGDPRTemplate('personalData.header'));
    }

    /**
     * Returns the template's HTML footer
     *
     * @return string HTML footer
     *
     * @throws SmartyException
     */
    public function getFooter()
    {
        $shop_address = $this->getShopAddress();
        $this->smarty->assign([
            'available_in_your_account' => $this->available_in_your_account,
            'shop_address' => $shop_address,
            'shop_fax' => Configuration::get('PS_SHOP_FAX'),
            'shop_phone' => Configuration::get('PS_SHOP_PHONE'),
            'shop_details' => Configuration::get('PS_SHOP_DETAILS'),
            /* ps_shop.name is still PrestaShop's installer default « My shop »
               on this installation; the name customers know is PS_SHOP_NAME. */
            'shop_name' => Configuration::get('PS_SHOP_NAME'),
            'free_text' => '',
        ]);

        /* TWIZA — brief « Modifications UX Compte Client » §7e. The shared
           pdf/footer.tpl also foots the invoice and the delivery slip, so this
           document carries its own instead of restyling three to fix one. */
        return $this->smarty->fetch($this->getGDPRTemplate('personalData.footer'));
    }

    /**
     * Returns the template's HTML content
     *
     * @return string HTML content
     *
     * @throws SmartyException
     */
    public function getContent()
    {
        // Generate smarty data
        $this->smarty->assign([
            'customerInfo' => $this->personalData['prestashopData']['customerInfo'],
            'addresses' => $this->personalData['prestashopData']['addresses'],
            'orders' => $this->personalData['prestashopData']['orders'],
            'carts' => $this->personalData['prestashopData']['carts'],
            'messages' => $this->personalData['prestashopData']['messages'],
            'connections' => $this->personalData['prestashopData']['connections'],
            'modules' => $this->personalData['modulesData'],
        ]);

        // Generate templates after, to be able to reuse data above
        $this->smarty->assign([
            'style_tab' => $this->smarty->fetch($this->getGDPRTemplate('personalData.style-tab')),
            'generalInfo_tab' => $this->smarty->fetch($this->getGDPRTemplate('personalData.generalInfo-tab')),
            'orders_tab' => $this->smarty->fetch($this->getGDPRTemplate('personalData.orders-tab')),
            'carts_tab' => $this->smarty->fetch($this->getGDPRTemplate('personalData.carts-tab')),
            'addresses_tab' => $this->smarty->fetch($this->getGDPRTemplate('personalData.addresses-tab')),
            'messages_tab' => $this->smarty->fetch($this->getGDPRTemplate('personalData.messages-tab')),
            'connections_tab' => $this->smarty->fetch($this->getGDPRTemplate('personalData.connections-tab')),
            'modules_tab' => $this->smarty->fetch($this->getGDPRTemplate('personalData.modules-tab')),
        ]);

        return $this->smarty->fetch($this->getGDPRTemplate('personalData'));
    }

    /**
     * Returns the template filename
     *
     * @return string filename
     */
    public function getFilename()
    {
        return 'personalData-' . date('Y-m-d') . '.pdf';
    }

    /**
     * Returns the template filename
     *
     * @return string filename
     */
    public function getBulkFilename()
    {
        return 'personalData-' . date('Y-m-d') . '.pdf';
    }

    /**
     * If the template is not present in the theme directory, it will return the default template
     * in _PS_PDF_DIR_ directory
     *
     * @param string $template_name
     *
     * @return string
     */
    protected function getGDPRTemplate($template_name)
    {
        return _PS_MODULE_DIR_ . 'psgdpr/views/templates/front/pdf/' . $template_name . '.tpl';
    }
}
