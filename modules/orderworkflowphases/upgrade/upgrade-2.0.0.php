<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_2_0_0($module)
{
    $sqlFile = _PS_MODULE_DIR_ . 'orderworkflowphases/sql/upgrade-2.0.0.sql';
    if (!file_exists($sqlFile)) {
        return false;
    }

    $sql = file_get_contents($sqlFile);
    $sql = str_replace(['PREFIX_', 'ENGINE_TYPE'], [_DB_PREFIX_, _MYSQL_ENGINE_], $sql);

    $queries = preg_split('/;\s*[\r\n]+/', $sql);
    foreach ($queries as $query) {
        $query = trim($query);
        if (!empty($query) && strpos($query, '--') !== 0) {
            try {
                Db::getInstance()->execute($query);
            } catch (Exception $e) {
                PrestaShopLogger::addLog('OWP upgrade 2.0.0: ' . $e->getMessage(), 2);
            }
        }
    }

    $newHooks = [
        'actionOrderStatusUpdate',
        'displayAdminOrderTabContent',
        'displayAdminOrderTabLink',
        'displayAdminOrderTop',
    ];
    foreach ($newHooks as $hook) {
        try {
            $module->registerHook($hook);
        } catch (Exception $e) {
            // ignore
        }
    }

    $languages = Language::getLanguages(false);
    $parentTabId = (int) Tab::getIdFromClassName('AdminOrderWorkflow');
    if ($parentTabId && !Tab::getIdFromClassName('AdminOrderWorkflowPermissions')) {
        $tab = new Tab();
        $tab->active = 1;
        $tab->class_name = 'AdminOrderWorkflowPermissions';
        $tab->module = $module->name;
        $tab->id_parent = $parentTabId;
        foreach ($languages as $lang) {
            $tab->name[$lang['id_lang']] = 'Phase Permissions';
        }
        $tab->add();
    }

    Configuration::updateValue('OWP_ENFORCE_WORKFLOW', 1);
    Configuration::updateValue('OWP_ENFORCE_PERMISSIONS', 0);
    Configuration::updateValue('OWP_LOG_DENIED', 1);
    Configuration::updateValue('OWP_SHOW_PROGRESS_BAR', 1);
    Configuration::updateValue('OWP_SHOW_AUDIT_TAB', 1);

    return true;
}
