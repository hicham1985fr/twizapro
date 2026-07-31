<?php
/**
 * Upgrade to 3.0.2
 *
 * Registers the actionEmailSendBefore hook so the "Replace Email Notifications"
 * option can suppress the native order-status email when WhatsApp handles the
 * notification. Existing installs (< 3.0.2) do not have this hook registered,
 * so it must be added here.
 *
 * @param Module $module
 *
 * @return bool
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_3_0_2($module)
{
    $success = true;

    if (!$module->isRegisteredInHook('actionEmailSendBefore')) {
        $success = $module->registerHook('actionEmailSendBefore') && $success;
    }

    return $success;
}
