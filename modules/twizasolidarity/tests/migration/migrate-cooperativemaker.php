<?php
/**
 * TWIZA Solidarity — bring the cooperativemaker directory into the module.
 *
 * Lives under `tests/` and not `cli/` for the reason set out in ADR-285: it
 * creates and deletes business rows, and four structural guards correctly
 * object to that inside shipped module code — one of them being the P4 rule
 * that the module never creates a cooperative on its own. That rule is right,
 * and this is a one-time operator-invoked migration rather than runtime code,
 * so it moved instead of the guard being widened.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NOTHING HERE CAN SEND MAIL.                                           │
 * │                                                                        │
 * │  Every row is written with a direct INSERT. The PrestaShop object      │
 * │  model is never used, so no hook fires: no welcome mail, no newsletter │
 * │  subscription, no WhatsApp notifier, no carrier action. Accounts are   │
 * │  created inactive, with newsletter and optin off, on the reserved      │
 * │  `.invalid` domain (RFC 2606) which cannot be routed anywhere.         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 *   php tests/migration/migrate-cooperativemaker.php --dry-run     (default)
 *   php tests/migration/migrate-cooperativemaker.php --commit --employee=<id>
 *   php tests/migration/migrate-cooperativemaker.php --rollback    (removes what it made)
 *
 * WHAT IS CARRIED, AND WHAT CANNOT BE
 *
 * The source holds a name, a description in three languages, and a product
 * list. It holds no address, no phone, no email, and no geography — every one
 * of the 195 rows carries `id_territoire = 11`, a constant that was never
 * populated.
 *
 * So geography is NOT invented. Each cooperative is pointed at an INACTIVE
 * placeholder region meaning "not yet recorded", which exists so the
 * `cooperative_missing_region` diagnostic stays honest rather than silent, and
 * which turns "SELECT cooperatives in that region" into the operator's to-do
 * list. Assigning a real region is a human act, and the locality stage of the
 * fairness policy is exactly why it must not be guessed.
 *
 * Every cooperative arrives `draft` / `unverified` / `inactive`. In that state
 * it can never be selected by the allocator — proven in P17-E4 — so nothing
 * imported here can affect a real order until somebody approves it
 * deliberately.
 *
 * @license Proprietary
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("This tool is CLI-only.\n");
}

require dirname(__DIR__, 4) . '/config/config.inc.php';
require_once dirname(__DIR__, 2) . '/twizasolidarity.php';

use Twiza\Solidarity\Domain\Access\CooperativeRole;

const SOURCE = 'cooperativemaker';

/** RFC 2606 reserves `.invalid`. Mail to it cannot leave the building. */
const MAIL_DOMAIN = 'cooperatives.twiza.invalid';

/** The region row meaning "nobody has recorded this yet". */
const PLACEHOLDER_REGION_CODE = 'NON-RENSEIGNEE';

$opts = getopt('', ['commit', 'dry-run', 'rollback', 'employee:', 'limit:']);
$commit = isset($opts['commit']) && !isset($opts['dry-run']);
$db = Db::getInstance();
$p = _DB_PREFIX_;
$now = date('Y-m-d H:i:s');

/* ── rollback ────────────────────────────────────────────────────────────── */

if (isset($opts['rollback'])) {
    $ids = array_column((array) $db->executeS('SELECT `id_ts_cooperative` id
        FROM `' . $p . 'ts_cooperative` WHERE `external_source` = "' . pSQL(SOURCE) . '"'), 'id');

    if ($ids === []) {
        exit("Nothing imported from " . SOURCE . " to remove.\n");
    }

    $in = implode(',', array_map('intval', $ids));
    $customers = array_column((array) $db->executeS('SELECT `id_customer` id
        FROM `' . $p . 'ts_cooperative_user` WHERE `id_ts_cooperative` IN (' . $in . ')'), 'id');

    $db->execute('DELETE FROM `' . $p . 'ts_cooperative_user` WHERE `id_ts_cooperative` IN (' . $in . ')');
    $db->execute('DELETE FROM `' . $p . 'ts_cooperative_lang` WHERE `id_ts_cooperative` IN (' . $in . ')');
    $db->execute('DELETE FROM `' . $p . 'ts_cooperative` WHERE `id_ts_cooperative` IN (' . $in . ')');

    /* Only accounts this tool made, recognised by the unroutable domain. */
    if ($customers !== []) {
        $db->execute('DELETE FROM `' . $p . 'customer`
            WHERE `id_customer` IN (' . implode(',', array_map('intval', $customers)) . ')
              AND `email` LIKE "%@' . pSQL(MAIL_DOMAIN) . '"');
    }

    printf("removed %d cooperatives and their accounts\n", count($ids));

    exit(0);
}

/* ── the placeholder region ──────────────────────────────────────────────── */

$regionId = (int) $db->getValue('SELECT `id_ts_geo_region` FROM `' . $p . 'ts_geo_region`
    WHERE `code` = "' . pSQL(PLACEHOLDER_REGION_CODE) . '"');

if ($regionId === 0 && $commit) {
    $db->insert('ts_geo_region', ['code' => pSQL(PLACEHOLDER_REGION_CODE), 'active' => 0,
        'position' => 999, 'created_at' => pSQL($now), 'updated_at' => pSQL($now)], false);
    $regionId = (int) $db->Insert_ID();

    foreach ([['id' => 1, 'name' => 'Non renseignée'], ['id' => 2, 'name' => 'Non renseignée'],
              ['id' => 3, 'name' => 'غير محدَّدة']] as $lang) {
        $db->insert('ts_geo_region_lang', ['id_ts_geo_region' => $regionId,
            'id_lang' => $lang['id'], 'name' => pSQL($lang['name'])], false);
    }

    printf("placeholder region created (inactive): #%d %s\n", $regionId, PLACEHOLDER_REGION_CODE);
}

/* ── the source ──────────────────────────────────────────────────────────── */

$limit = isset($opts['limit']) ? ' LIMIT ' . (int) $opts['limit'] : '';

$source = (array) $db->executeS('SELECT c.`id_cooperative`, c.`active`, c.`date_add`,
        l2.`name` AS name_fr, l1.`name` AS name_en, l3.`name` AS name_ar,
        l2.`description` AS descr_fr, l1.`description` AS descr_en, l3.`description` AS descr_ar
    FROM `' . $p . 'cooperative` c
    LEFT JOIN `' . $p . 'cooperative_lang` l1 ON l1.`id_cooperative` = c.`id_cooperative` AND l1.`id_lang` = 1
    LEFT JOIN `' . $p . 'cooperative_lang` l2 ON l2.`id_cooperative` = c.`id_cooperative` AND l2.`id_lang` = 2
    LEFT JOIN `' . $p . 'cooperative_lang` l3 ON l3.`id_cooperative` = c.`id_cooperative` AND l3.`id_lang` = 3
    ORDER BY c.`id_cooperative`' . $limit);

$employee = isset($opts['employee']) ? (int) $opts['employee'] : 0;

if ($commit && !$db->getValue('SELECT `id_employee` FROM `' . $p . 'employee`
        WHERE `id_employee` = ' . $employee . ' AND `active` = 1')) {
    exit("--employee=<id> must name an active employee: a migration of this size needs "
        . "somebody's name on it.\n");
}

/* ── run ─────────────────────────────────────────────────────────────────── */

printf("\n%s  %d cooperatives from %s\n\n",
    $commit ? '=== COMMIT ===' : '--- DRY RUN ---', count($source), SOURCE);

$made = ['cooperatives' => 0, 'translations' => 0, 'customers' => 0, 'memberships' => 0];
$skipped = [];

foreach ($source as $row) {
    $externalId = (int) $row['id_cooperative'];
    $name = trim((string) ($row['name_fr'] ?: $row['name_en'] ?: $row['name_ar']));

    if ($name === '') {
        $skipped[] = $externalId . ': no name in any language';
        continue;
    }

    if ((int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_cooperative`
        WHERE `external_source` = "' . pSQL(SOURCE) . '" AND `external_id` = ' . $externalId) > 0) {
        $skipped[] = $externalId . ': already imported';
        continue;
    }

    $code = 'CM-' . str_pad((string) $externalId, 4, '0', STR_PAD_LEFT);
    $email = 'coop-' . $externalId . '@' . MAIL_DOMAIN;

    if (!$commit) {
        $made['cooperatives']++;
        continue;
    }

    $db->insert('ts_cooperative', [
        'code' => pSQL($code),
        'legal_name' => pSQL(mb_substr($name, 0, 255)),
        'display_name_fallback' => pSQL(mb_substr($name, 0, 255)),
        'id_ts_geo_region' => $regionId,

        /* Draft, unverified, inactive — all three are required for
           eligibility, so an imported row can never be allocated to until a
           human has looked at it. The source's own `active` flag governed a
           public directory listing, not a supply decision, so it is not
           carried across as approval. */
        'status' => 'draft',
        'verification_status' => 'unverified',
        'active' => 0,

        'external_source' => pSQL(SOURCE),
        'external_id' => $externalId,
        'created_at' => pSQL((string) ($row['date_add'] ?: $now)),
        'updated_at' => pSQL($now),
    ], true);

    $id = (int) $db->Insert_ID();
    $made['cooperatives']++;

    foreach ([1 => ['name_en', 'descr_en'], 2 => ['name_fr', 'descr_fr'],
              3 => ['name_ar', 'descr_ar']] as $lang => $cols) {
        $display = trim((string) $row[$cols[0]]) ?: $name;

        $db->insert('ts_cooperative_lang', [
            'id_ts_cooperative' => $id,
            'id_lang' => $lang,
            'display_name' => pSQL(mb_substr($display, 0, 255)),
            'short_description' => pSQL((string) $row[$cols[1]], true),
        ], true);

        $made['translations']++;
    }

    /* ── the account ─────────────────────────────────────────────────────
       Written straight to the table. `Customer::add()` would fire hooks that
       mail people, and there is nobody to mail: the source carries no
       addresses. So the account exists, is inactive, and its address is on a
       domain that cannot receive anything. Somebody replacing it with a real
       address is the moment the cooperative gets access. */
    if ((int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'customer`
        WHERE `email` = "' . pSQL($email) . '"') === 0) {
        $parts = preg_split('/\s+/', $name, 2);

        $db->insert('customer', [
            'id_shop_group' => 1,
            'id_shop' => 1,
            'id_gender' => 0,
            'id_default_group' => (int) Configuration::get('PS_CUSTOMER_GROUP'),
            'firstname' => pSQL(mb_substr($parts[0] ?? 'Cooperative', 0, 255)),
            'lastname' => pSQL(mb_substr($parts[1] ?? $name, 0, 255)),
            'email' => pSQL($email),

            /* Not a usable credential. There is no plaintext anywhere and no
               way to derive one; access begins with a deliberate reset. */
            'passwd' => pSQL(md5(uniqid('twiza-no-login-', true))),

            'active' => 0,
            'newsletter' => 0,
            'optin' => 0,
            'is_guest' => 0,
            'deleted' => 0,
            'note' => pSQL('TWIZA Solidarity — imported from ' . SOURCE . ' #' . $externalId
                . '. Inactive, non-deliverable address, never contacted.'),
            'date_add' => pSQL($now),
            'date_upd' => pSQL($now),
        ], true);

        $idCustomer = (int) $db->Insert_ID();
        $made['customers']++;

        $db->insert('ts_cooperative_user', [
            'id_customer' => $idCustomer,
            'id_ts_cooperative' => $id,
            'role' => pSQL(CooperativeRole::OWNER),
            'active' => 1,
            'granted_by_employee' => $employee,
            'granted_at' => pSQL($now),
            'note' => pSQL('Migrated from ' . SOURCE . ' before its removal.'),
            'created_at' => pSQL($now),
            'updated_at' => pSQL($now),
            'active_customer_key' => $idCustomer,
        ], true);

        $made['memberships']++;
    }
}

printf("cooperatives : %d\ntranslations : %d\naccounts     : %d\nmemberships  : %d\n",
    $made['cooperatives'], $made['translations'], $made['customers'], $made['memberships']);

if ($skipped !== []) {
    printf("\nskipped (%d):\n", count($skipped));
    foreach (array_slice($skipped, 0, 10) as $s) { printf("  %s\n", $s); }
}

if (!$commit) {
    printf("\nDry run. Nothing was written. Add --commit --employee=<id> to proceed.\n");
}

printf("\nNo mail was sent, and none can be: accounts are inactive, newsletter and\n"
    . "optin are off, and every address is on the reserved .invalid domain.\n");

exit(0);
