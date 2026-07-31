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

class PasswordController extends PasswordControllerCore
{
    protected function sendRenewPasswordLink()
    {
        $hirecaptcha = Module::getInstanceByName('hirecaptcha');
        if ($hirecaptcha && $hirecaptcha->active && !$hirecaptcha->validatePasswordForm()) {
            $this->errors[] = $this->trans('Please verify you are not a robot.', [], 'Shop.Notifications.Error');
        } else {
            parent::sendRenewPasswordLink();
        }
    }
}
