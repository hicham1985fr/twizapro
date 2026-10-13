<?php
/**
 * twizacontent 1.6.0 (2026-10-13) — the header's categories menu: its tree
 * is cached, and these hooks empty the cache whenever a category changes.
 * Nothing in the database but the hook registrations; the two new map keys
 * (univers_cat, families_cat) take their shipped defaults until set in the
 * « Pages & catégories » tab.
 *
 * @license Proprietary
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_6_0($module)
{
    return (bool) $module->registerHook(Twizacontent::CATMENU_HOOKS);
}
