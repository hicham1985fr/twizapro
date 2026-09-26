<?php
/**
 * TWIZA Solidarity — 1.38.0 → 1.39.0 (« Fait main » and « Série limitée »
 * become claims, because that is what they are).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO SCHEMA CHANGE. SCHEMA STAYS AT 39. One column on two rows.         │
 * │                                                                        │
 * │  Both badges shipped as `descriptive`, which publishes on assignment    │
 * │  with nothing to verify. But « Fait main » is an assertion about how    │
 * │  an object was made, and « Série limitée » an assertion about how many  │
 * │  exist — a customer can hold TWIZA to either one. A description says   │
 * │  what a thing IS; these say what TWIZA GUARANTEES about it.            │
 * │                                                                        │
 * │  AFTER THIS MIGRATION THEY STOP SHOWING, and that is the point, not a  │
 * │  side effect. 52 assignments carry them and none has an attestation,   │
 * │  so `BadgePublication::status()` answers `awaiting_attestation` and the │
 * │  storefront draws nothing. They come back one at a time, each with a    │
 * │  recorded verification basis — which is the whole reason the           │
 * │  attestation path exists.                                              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE DIRECTION MATTERS, AND THIS FILE ENFORCES IT.
 * `descriptive → claim` hides things until they are verified: safe.
 * `claim → descriptive` would publish 52 unverified assertions at once, and
 * `BadgeCatalogueService::refuse()` blocks it in the admin screen. A migration
 * must not be the hole in that rule, so it refuses the same direction itself
 * and returns false rather than writing.
 *
 * IDEMPOTENT: a second run finds them already claims and changes nothing.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Domain\Badge\BadgeSemantics;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param Module $module
 */
function upgrade_module_1_39_0($module): bool
{
    $moduleVersion = '1.39.0';
    $logger = new Logger();
    $db = Db::getInstance();
    $prefix = _DB_PREFIX_;

    /* Les deux codes, et rien d'autre : une migration qui balaierait « tous les
       badges dont le nom ressemble à une affirmation » déciderait à la place
       d'un humain. */
    $codes = ['DEMO-HANDMADE', 'DEMO-LIMITED'];
    $converted = 0;
    $already = 0;

    foreach ($codes as $code) {
        $row = $db->getRow(
            "SELECT id_ts_badge, semantics FROM `{$prefix}ts_badge`
              WHERE code = '" . pSQL($code) . "'");

        if ($row === false || $row === null || $row === []) {
            $logger->warning(sprintf('twizasolidarity %s: badge %s not found — nothing converted.',
                $moduleVersion, $code));

            continue;
        }

        $id = (int) $row['id_ts_badge'];
        $was = (string) $row['semantics'];

        if ($was === BadgeSemantics::CLAIM) {
            ++$already;

            continue;
        }

        if ($was !== BadgeSemantics::DESCRIPTIVE) {
            $logger->error(sprintf('twizasolidarity %s: badge %s carries an unknown semantics'
                . ' « %s » — refusing to touch it.', $moduleVersion, $code, $was));

            return false;
        }

        $db->update('ts_badge', [
            'semantics' => pSQL(BadgeSemantics::CLAIM),
            'updated_at' => date('Y-m-d H:i:s'),
        ], 'id_ts_badge = ' . $id);

        ++$converted;
    }

    /* ── relu depuis la base : on ne rapporte pas ce qu'on croit avoir écrit ── */
    $claims = 0;
    $awaiting = 0;

    foreach ($codes as $code) {
        $semantics = (string) $db->getValue(
            "SELECT semantics FROM `{$prefix}ts_badge` WHERE code = '" . pSQL($code) . "'");

        if ($semantics === BadgeSemantics::CLAIM) {
            ++$claims;
        }

        $awaiting += (int) $db->getValue(
            "SELECT COUNT(*) FROM `{$prefix}ts_badge_assignment` a
               JOIN `{$prefix}ts_badge` b ON b.id_ts_badge = a.id_ts_badge AND b.code = '" . pSQL($code) . "'
              WHERE NOT EXISTS (
                    SELECT 1 FROM `{$prefix}ts_badge_attestation` t
                     WHERE t.id_ts_badge_assignment = a.id_ts_badge_assignment
                       AND t.withdrawn_at IS NULL)");
    }

    $logger->warning(sprintf(
        'twizasolidarity %s: %d badge(s) converted descriptive → claim, %d already claims.'
        . ' %d assignment(s) now await an attestation and show nothing on the storefront.'
        . ' Reverting the direction is refused: it would publish them all unverified.',
        $moduleVersion, $converted, $already, $awaiting));

    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    /* Succès = les deux sont bien des claims, relu, pas supposé. */
    return $claims === count($codes);
}
