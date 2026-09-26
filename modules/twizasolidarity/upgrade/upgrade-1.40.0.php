<?php
/**
 * TWIZA Solidarity — 1.39.0 → 1.40.0 (the demonstration cooperatives leave the
 * storefront).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO SCHEMA CHANGE. SCHEMA STAYS AT 39. One flag on three rows.         │
 * │                                                                        │
 * │  Three cooperatives carry « (démo) » in their legal name and their     │
 * │  public pages answered HTTP 200 to anybody with the link:              │
 * │    1686 Coopérative Azilal des Huiles (démo)                            │
 * │    1687 Coopérative Tafraout d'Argan (démo)                             │
 * │    1688 Coopérative Chefchaouen du Tissage (démo)                       │
 * │                                                                        │
 * │  A FLAG, NEVER A DELETE. `active = 0` is the switch the storefront      │
 * │  already reads — CooperativeDirectoryService::all() and suppliersOf()   │
 * │  both filter on it — and the Back Office form exposes it, so the owner  │
 * │  turns them back on with a checkbox. Deleting them would destroy the    │
 * │  fixtures the demonstration data is made of, and the badge assignments  │
 * │  that were used to prove the attestation path.                          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT IS DELIBERATELY NOT TOUCHED
 *   · 303 « Coopérative Pilote TWIZA » — the pilot, and the only cooperative
 *     with a real order-line assignment. Not a demonstration.
 *   · 1536 « Test REC » — named like a test, but it carries an offer and may be
 *     a real receiving trial. Hiding it is an owner's call, not a script's.
 *   · their offers, their badge assignments, their products: all stay. Only the
 *     three cooperative rows change, and only in one column.
 *
 * IDEMPOTENT: a second run finds them already inactive and changes nothing.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param Module $module
 */
function upgrade_module_1_40_0($module): bool
{
    $moduleVersion = '1.40.0';
    $logger = new Logger();
    $db = Db::getInstance();
    $prefix = _DB_PREFIX_;

    /* Nommées une par une. « toutes celles dont le nom contient démo » ferait
       décider une chaîne de caractères à la place d'un humain, et le jour où
       une vraie coopérative s'appelle « Démo-Sud » elle disparaîtrait. */
    $ids = [1686, 1687, 1688];
    $hidden = 0;
    $already = 0;
    $missing = [];

    foreach ($ids as $id) {
        $row = $db->getRow(
            "SELECT legal_name, active FROM `{$prefix}ts_cooperative`
              WHERE id_ts_cooperative = " . (int) $id);

        if ($row === false || $row === null || $row === []) {
            $missing[] = $id;

            continue;
        }

        if ((int) $row['active'] === 0) {
            ++$already;

            continue;
        }

        /* Une vérification qui coûte une requête et évite de cacher la mauvaise
           coopérative : le nom doit bien porter la marque de démonstration. */
        if (stripos((string) $row['legal_name'], 'démo') === false
            && stripos((string) $row['legal_name'], 'demo') === false) {
            $logger->error(sprintf('twizasolidarity %s: cooperative %d is « %s » and carries no'
                . ' demonstration marker — refusing to hide it.',
                $moduleVersion, $id, (string) $row['legal_name']));

            return false;
        }

        $db->update('ts_cooperative', ['active' => 0], 'id_ts_cooperative = ' . (int) $id);
        ++$hidden;
    }

    /* ── relu depuis la base ── */
    $stillVisible = (int) $db->getValue(
        "SELECT COUNT(*) FROM `{$prefix}ts_cooperative`
          WHERE id_ts_cooperative IN (" . implode(',', $ids) . ') AND active = 1');

    $logger->warning(sprintf(
        'twizasolidarity %s: %d demonstration cooperative(s) hidden from the storefront,'
        . ' %d already hidden, %d still visible, %d not found (%s). Offers, badges and'
        . ' products untouched; the Back Office checkbox brings them back.',
        $moduleVersion, $hidden, $already, $stillVisible, count($missing),
        $missing === [] ? 'none' : implode(', ', $missing)));

    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return $stillVisible === 0;
}
