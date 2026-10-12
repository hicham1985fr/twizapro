<?php
/**
 * twizatemplates 1.1.0 (2026-10-12) — step 2: a new product made from a
 * template. The « Produits » page gets the button through
 * displayDashboardToolbarTopMenu. Nothing in the database.
 *
 * @license Proprietary
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_1_0($module): bool
{
    return (bool) $module->registerHook('displayDashboardToolbarTopMenu');
}
