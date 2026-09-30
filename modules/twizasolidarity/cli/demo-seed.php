<?php
/**
 * TWIZA Solidarity — the demo seeder.
 *
 *   php cli/demo-seed.php --status          what the gate sees, what exists
 *   php cli/demo-seed.php --allow           declare THIS database a demo one
 *   php cli/demo-seed.php --forbid          withdraw that declaration
 *   php cli/demo-seed.php --dry-run         what would be written, nothing is
 *   php cli/demo-seed.php --apply           write it
 *   php cli/demo-seed.php --apply --only=cooperatives,offers
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THREE PROPERTIES, AND EACH ONE IS A REFUSAL RATHER THAN A PROMISE.    │
 * │                                                                        │
 * │  1. IT REFUSES TO RUN where it has not been explicitly allowed, and    │
 * │     the allowance names the database it was granted for.               │
 * │  2. IT REFUSES TO DOUBLE. Every step asks the database what it holds   │
 * │     before writing, so a second run completes rather than repeats.     │
 * │  3. IT REFUSES TO OVERWRITE. A row that exists but is not marked as    │
 * │     ours is reported and left alone — never adopted, never edited.     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * `--apply` is the only mode that writes, and it is never the default: a
 * seeder whose no-argument behaviour is « write » is one bash-history arrow
 * key away from writing when somebody meant to look.
 *
 * WHAT IT WILL NOT DO, EVER: send mail, WhatsApp or any outward message;
 * place an order through the storefront; switch the allocator on; touch the
 * 196 cooperatives, 909 offers or 1 646 orders already on record.
 *
 * @license Proprietary
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("This tool is CLI-only.\n");
}

require dirname(__DIR__, 3) . '/config/config.inc.php';
require_once dirname(__DIR__) . '/twizasolidarity.php';

/* ── THE CONTAINER, BECAUSE ONE STEP PLACES A REAL ORDER ──
   `validateOrder()` reaches services that live in the Symfony container,
   and a CLI process has none: the sale was refused with « Kernel
   Container is not available » AFTER the quote had already succeeded and
   reserved nothing. Booted here rather than inside the step, because it
   is a property of running outside a request and not of selling.
   The employee is set for the same reason — PrestaShop's own stock
   movement inside `validateOrder` has a NOT NULL `id_employee`. */
$kernel = new \AppKernel('prod', false);
$kernel->boot();
$demoContext = \Context::getContext();
$demoContext->container = $kernel->getContainer();
$demoContext->employee = new \Employee(1);
$demoContext->currency = new \Currency((int) \Configuration::get('PS_CURRENCY_DEFAULT'));
$demoContext->language = new \Language((int) \Configuration::get('PS_LANG_DEFAULT'));

use Twiza\Solidarity\Demo\DemoSeedGuard;
use Twiza\Solidarity\Demo\Step\AccountsStep;
use Twiza\Solidarity\Demo\Step\CapabilitiesStep;
use Twiza\Solidarity\Demo\Step\CooperativesStep;
use Twiza\Solidarity\Demo\Step\OffersStep;
use Twiza\Solidarity\Demo\Step\BadgesStep;
use Twiza\Solidarity\Demo\Step\PartnerRolesStep;
use Twiza\Solidarity\Demo\Step\PortalStep;
use Twiza\Solidarity\Demo\Step\ReplenishmentStep;
use Twiza\Solidarity\Demo\Step\ReturnStep;
use Twiza\Solidarity\Demo\Step\RoleFunctionsStep;
use Twiza\Solidarity\Demo\Step\SalesStep;
use Twiza\Solidarity\Demo\Step\SettlementStep;
use Twiza\Solidarity\Demo\Step\SharedSpaceStep;
use Twiza\Solidarity\Demo\Step\ShipmentsStep;

$opts = getopt('', ['status', 'allow', 'forbid', 'dry-run', 'apply', 'only:', 'credentials:', 'help']);

/* ── A FATAL MUST NOT LOOK LIKE A SHORT REPORT ──
   The first run of this file died inside a step and printed a header
   with nothing under it, which reads exactly like « no steps yet ».
   PHP writes fatals to the log here, not to the terminal, so the
   terminal has to be told. */
register_shutdown_function(static function (): void {
    $error = error_get_last();

    if ($error === null || !in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        return;
    }

    printf("\nFATAL — nothing further was attempted\n  %s\n  at %s:%d\n\n",
        $error['message'], basename((string) $error['file']), (int) $error['line']);
});

/** Every step, in the order the story happens. */
$steps = [
    new CooperativesStep(),
    new AccountsStep(),
    new OffersStep(),
    new CapabilitiesStep(),
    new ShipmentsStep(),
    new SalesStep(),
    new SettlementStep(),
    new ReturnStep(),
    new ReplenishmentStep(),
    new PortalStep(),
    new BadgesStep(),
    /* 1.49.0 / 1.50.0 — the roles that supply nothing, and commission.
       After accounts, because each role gets a sign-in there. */
    new PartnerRolesStep(),
    /* 1.53.0 / ADR-303 — every shared function of the space, for every
       role. Last, because it writes as the accounts and partners above. */
    new SharedSpaceStep(),
    /* ADR-304 … ADR-314 — each role's own functions, one row of each
       state. After the shared space: it writes as the same sign-ins. */
    new RoleFunctionsStep(),
];

/* ── the modes that are not seeding ───────────────────────────────────────── */

if (isset($opts['help']) || $opts === []) {
    $doc = (string) file_get_contents(__FILE__);
    preg_match('~/\*\*(.*?)\*/~s', $doc, $m);
    echo preg_replace('~^\s*\*ime?~m', '', str_replace(' * ', '  ', $m[1] ?? '')), "\n";
    exit(0);
}

if (isset($opts['allow'])) {
    $granted = DemoSeedGuard::allow();
    printf("\nALLOWED\n  token    : %s\n  database : %s\n\n"
        . "  This installation is now declared a demo environment.\n"
        . "  Withdraw it with --forbid. Withdrawing closes the door; it\n"
        . "  deletes nothing.\n\n", $granted['token'], $granted['database']);
    exit(0);
}

if (isset($opts['forbid'])) {
    DemoSeedGuard::forbid();
    echo "\nFORBIDDEN\n  The seeder will refuse until --allow is run again.\n"
        . "  No demo data was removed.\n\n";
    exit(0);
}

/* ── from here on, the gate ───────────────────────────────────────────────── */

$state = DemoSeedGuard::state();

if (isset($opts['status'])) {
    printf("\nGATE\n  opt-in      : %s\n  granted for : %s\n  database    : %s\n  verdict     : %s\n",
        $state['enabled'] === '' ? '(none)' : $state['enabled'],
        $state['granted_for'] === '' ? '(none)' : $state['granted_for'],
        $state['database'],
        $state['refusal'] === '' ? 'may run' : 'REFUSED — ' . $state['refusal']);

    echo "\nSTEPS\n";

    foreach ($steps as $step) {
        $existing = $step->existing();
        $plan = $step->plan();

        printf("  %-16s %-52s %s\n", $step->key(), $step->title(),
            $plan === [] ? 'complete' : count($plan) . ' to write');

        foreach ($existing as $label => $value) {
            if (is_array($value)) {
                $value = $value === [] ? '(none)'
                    : implode(', ', array_map(
                        static function ($v, $k) { return is_int($k) ? (string) $v : $k . '=' . $v; },
                        $value, array_keys($value)));
            }

            printf("      %-14s %s\n", $label, (string) $value);
        }
    }

    echo "\n";
    exit(0);
}

if ($state['refusal'] !== '') {
    printf("\nREFUSED\n  %s\n\n", $state['refusal']);
    exit(1);
}

/* ── one credential, handed over once ─────────────────────────────────────
   Separate from --apply on purpose. Seeding and handing out a password
   are two different acts, and only one of them should happen because
   somebody typed --apply. Nothing is stored and nothing is logged: the
   password exists in this terminal and nowhere else. */
if (isset($opts['credentials'])) {
    $minted = (new AccountsStep())->mintPassword((string) $opts['credentials']);

    if (empty($minted['ok'])) {
        printf("\nREFUSED\n  %s\n\n", $minted['message']);
        exit(1);
    }

    printf("\nNEW PASSWORD — shown once\n  account  : %s\n  password : %s\n\n  %s\n\n",
        $minted['email'], $minted['password'], $minted['message']);
    exit(0);
}

/* ── seeding ──────────────────────────────────────────────────────────────── */

$only = isset($opts['only'])
    ? array_filter(array_map('trim', explode(',', (string) $opts['only'])))
    : [];

$dryRun = isset($opts['dry-run']);

if (!$dryRun && !isset($opts['apply'])) {
    echo "\nNothing was done. Pass --dry-run to look, or --apply to write.\n\n";
    exit(1);
}

printf("\n%s\n%s\n\n", $dryRun ? 'DRY RUN — nothing is written' : 'APPLYING',
    str_repeat('=', $dryRun ? 28 : 8));

$totalPlanned = 0;
$totalWritten = 0;
$totalRefused = 0;

foreach ($steps as $step) {
    if ($only !== [] && !in_array($step->key(), $only, true)) {
        continue;
    }

    printf("%s — %s\n", $step->key(), $step->title());

    $plan = $step->plan();
    $totalPlanned += count($plan);

    if ($plan === []) {
        echo "  already complete, nothing to do\n\n";

        continue;
    }

    foreach ($plan as $line) {
        printf("  · %s\n", $line);
    }

    if ($dryRun) {
        echo "\n";

        continue;
    }

    $result = $step->apply();

    foreach ($result['written'] as $line) {
        printf("  ✓ %s\n", $line);
        ++$totalWritten;
    }

    foreach ($result['refused'] as $line) {
        printf("  ✗ REFUSED %s\n", $line);
        ++$totalRefused;
    }

    /* Verified by looking, not by trusting what apply() returned. */
    $left = $step->plan();

    if ($left !== []) {
        printf("  ! %d item(s) still outstanding after applying\n", count($left));
    }

    echo "\n";
}

printf("%s: %d planned, %d written, %d refused\n\n",
    $dryRun ? 'DRY RUN' : 'DONE', $totalPlanned, $totalWritten, $totalRefused);
