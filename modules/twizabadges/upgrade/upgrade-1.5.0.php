<?php
/**
 * twizabadges 1.5.0 (2026-10-12) — answers twizatemplates' hook
 * `actionTwizaTemplateElements` with the badges a product template may give.
 * Nothing in the database but the hook registration.
 *
 * @license Proprietary
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_5_0($module): bool
{
    return (bool) $module->registerHook('actionTwizaTemplateElements');
}
