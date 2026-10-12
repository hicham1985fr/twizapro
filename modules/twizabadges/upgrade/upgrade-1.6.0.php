<?php
/**
 * twizabadges 1.6.0 (2026-10-12) — a deleted product takes its badges with
 * it (`actionProductDelete`); a verified one stays, as `remove()` decides.
 * Nothing in the database but the hook registration: the orphans already
 * there are listed by the integrity check, not touched here.
 *
 * @license Proprietary
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_6_0($module): bool
{
    return (bool) $module->registerHook('actionProductDelete');
}
