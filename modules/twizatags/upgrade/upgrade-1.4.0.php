<?php
/**
 * twizatags 1.4.0 (2026-10-12) — answers twizatemplates' hook
 * `actionTwizaTemplateElements` with the collections a product template may
 * put a product in. Nothing in the database but the hook registration.
 *
 * @license Proprietary
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_4_0($module): bool
{
    return (bool) $module->registerHook('actionTwizaTemplateElements');
}
