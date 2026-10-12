<?php
/**
 * twizatemplates 1.2.0 (2026-10-12) — step 3: the « Modèle » field in the
 * product page, applied on save. Nothing in the database.
 *
 * @license Proprietary
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_2_0($module): bool
{
    return (bool) $module->registerHook('actionProductFormBuilderModifier')
        && (bool) $module->registerHook('actionAfterUpdateProductFormHandler');
}
