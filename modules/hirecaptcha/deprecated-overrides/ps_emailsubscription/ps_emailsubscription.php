<?php
/**
 * 2012 - 2025 HiPresta
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License 3.0 (AFL-3.0).
 * It is also available through the world-wide-web at this URL: https://opensource.org/licenses/AFL-3.0
 *
 * @author    HiPresta <support@hipresta.com>
 * @copyright HiPresta 2025
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 *
 * @website   https://hipresta.com
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class Ps_EmailsubscriptionOverride extends Ps_Emailsubscription
{
    public function getWidgetVariables($hookName = null, array $configuration = [])
    {
        $hirecaptcha = Module::getInstanceByName('hirecaptcha');
        if ($hirecaptcha && $hirecaptcha->active && Tools::isSubmit('submitNewsletter')) {
            if (!$hirecaptcha->validateNewsletterForm()) {
                $this->error = $this->trans('Please verify you are not a robot.', [], 'Modules.Emailsubscription.Shop');

                $variables = [];
                $variables['value'] = Tools::getValue('email', '');
                $variables['msg'] = '';
                $variables['conditions'] = Configuration::get('NW_CONDITIONS', $this->context->language->id);
                $variables['msg'] = $this->error;
                $variables['nw_error'] = true;

                return $variables;
            }

            if ($hirecaptcha->isBlacklisted(Tools::getValue('email'))) {
                $this->error = $this->trans('You can\'t subscribe using this email address.', [], 'Modules.Emailsubscription.Shop');

                $variables = [];
                $variables['value'] = Tools::getValue('email', '');
                $variables['msg'] = '';
                $variables['conditions'] = Configuration::get('NW_CONDITIONS', $this->context->language->id);
                $variables['msg'] = $this->error;
                $variables['nw_error'] = true;

                return $variables;
            }
        }

        return parent::getWidgetVariables($hookName, $configuration);
    }
}
