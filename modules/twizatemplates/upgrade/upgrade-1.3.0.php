<?php
/**
 * twizatemplates 1.3.0 (2026-10-12) — step 4: a template applied to many
 * products, with a preview and an undo. Two tables: the runs, and each
 * product's state before (what the undo puts back).
 *
 * @license Proprietary
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_3_0($module): bool
{
    return (bool) $module->installTables();
}
