<?php
/**
 * TWIZA Allocation — test bootstrap.
 *
 * The allocator stands on twizasolidarity (ADR-343), so its suite stands on
 * that module's bootstrap: the same inert stand-ins for PrestaShop's API, the
 * same rule that no test opens a database connection, truncates a table,
 * resets PrestaShop, removes a module, or touches customer or order data.
 * That bootstrap also registers both modules' autoloaders.
 *
 * @license Proprietary
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/twizasolidarity/tests/bootstrap.php';
require_once dirname(__DIR__) . '/config/autoload.php';
