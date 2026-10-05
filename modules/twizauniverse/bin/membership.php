<?php
/**
 * ADR-331 step 3 — the membership rule, from the command line.
 *
 *   php modules/twizauniverse/bin/membership.php                  dry run, every univers
 *   php modules/twizauniverse/bin/membership.php --universe=CODE  dry run, one univers
 *   php modules/twizauniverse/bin/membership.php --apply          write it (one run, in the ledger)
 *   php modules/twizauniverse/bin/membership.php --runs           the last runs
 *   php modules/twizauniverse/bin/membership.php --rollback=ID    undo the newest run (pauses the automatic runs)
 *
 * Partner names are printed for the dry run only; never on the storefront.
 * Nothing is sent outward; no price is read.
 */
define('_PS_ADMIN_DIR_', '/home/u811419378/domains/twiza.pro/public_html/adminstationa');
chdir('/home/u811419378/domains/twiza.pro/public_html');
require_once 'config/config.inc.php';
Module::getInstanceByName('twizauniverse');

use Twiza\Universe\Universe\Application\MembershipEngine;
use Twiza\Universe\Universe\Infrastructure\MembershipRepository;
use Twiza\Universe\Universe\Infrastructure\UniverseRepository;

$opt = getopt('', ['apply', 'universe:', 'runs', 'rollback:']);
$engine = new MembershipEngine();
$repo = new UniverseRepository();
$idLang = (int) Configuration::get('PS_LANG_DEFAULT');

if (isset($opt['runs'])) {
    foreach ((new MembershipRepository())->runs(20) as $r) {
        printf("run %d  %s  %-6s employee %d  +%d -%d%s\n", $r['id_ts_universe_run'], $r['created_at'], $r['trigger'],
            $r['id_employee'], $r['added'], $r['removed'], $r['rolled_back_at'] ? '  UNDONE ' . $r['rolled_back_at'] : '');
    }
    printf("automatic runs: %s\n", MembershipEngine::isAutomatic() ? 'ON' : 'off');
    exit(0);
}

if (isset($opt['rollback'])) {
    $res = $engine->rollback((int) $opt['rollback'], 0);
    exit($res['ok'] ? sprintf("Run %d undone: %d change(s) put back, %d left (touched since). Automatic runs paused.\n",
        (int) $opt['rollback'], $res['undone'], $res['skipped']) : "Only the newest run not yet undone can be undone.\n");
}

$only = isset($opt['universe']) ? $repo->idByCode((string) $opt['universe']) : null;

if ($only === 0) {
    exit("No univers with that code.\n");
}

$names = static function (array $ids) use ($idLang): string {
    if ($ids === []) {
        return '';
    }
    $rows = Db::getInstance()->executeS('SELECT `id_product`, `name` FROM `' . _DB_PREFIX_ . 'product_lang` WHERE `id_lang` = '
        . $idLang . ' AND `id_shop` = 1 AND `id_product` IN (' . implode(',', array_map('intval', $ids)) . ')');
    $by = array_column(is_array($rows) ? $rows : [], 'name', 'id_product');

    return implode("\n", array_map(static function ($id) use ($by) {
        return '        #' . $id . ' ' . mb_substr((string) ($by[$id] ?? '?'), 0, 60);
    }, $ids));
};

printf("%s\n", isset($opt['apply']) ? 'APPLYING' : 'DRY RUN (add --apply)');

foreach ($engine->plan($only) as $id => $p) {
    $u = $repo->get($id, $idLang);
    $plan = $p['plan'];
    printf("\n%s (%s): scope %d place(s), %d categor(y/ies), %d type(s) — rule finds %d; +%d, -%d; kept by hand %d; excluded %d\n",
        $u['name'], $u['code'], $p['places'], $p['categories'], $p['types'], count($p['evidence']), count($plan->add), count($plan->remove),
        count($plan->manual), count($plan->excluded));

    if ($plan->add !== []) {
        echo "    + add\n", $names($plan->add), "\n";
        foreach ($plan->add as $idProduct) {
            printf("        #%d via %s\n", $idProduct, implode(', ', $p['evidence'][$idProduct]));
        }
    }
    if ($plan->remove !== []) {
        echo "    - take out\n", $names($plan->remove), "\n";
    }
}

if (!isset($opt['apply'])) {
    exit(0);
}

$run = $engine->run('cli', 0, $only);
printf("\n%s\n", $run > 0 ? 'APPLIED as run ' . $run . ' (undo: --rollback=' . $run . ')' : 'Nothing to write.');
