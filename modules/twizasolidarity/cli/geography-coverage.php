<?php
/**
 * TWIZA Solidarity — how much of this shop's real geography can be resolved.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  STRICTLY READ-ONLY. IT RESOLVES EVERY MOROCCAN ADDRESS AND WRITES     │
 * │  NONE OF THEM BACK (§16, §27).                                         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * §28 forbids inventing a coverage target and asks for a measurement first.
 * This is the measurement, and it separates two questions that look like one:
 *
 *   · how many addresses CARRY information a resolver could use?
 *   · how many of those did the resolver actually resolve?
 *
 * The first is a fact about the checkout that collected them and cannot be
 * improved by any amount of reference data. The second is a fact about the
 * reference data. Reporting only the product of the two would blame the
 * resolver for a form field that does not exist.
 *
 *   php cli/geography-coverage.php
 *   php cli/geography-coverage.php --orders     only addresses used by orders
 *   php cli/geography-coverage.php --suggest    include near-miss suggestions
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Application\Geography\CustomerLocalityResolver;
use Twiza\Solidarity\Domain\Geography\GeoNormaliser;
use Twiza\Solidarity\Domain\Geography\PostcodeFormat;
use Twiza\Solidarity\Infrastructure\Persistence\GeoReferenceRepository;

if (PHP_SAPI !== 'cli') {
    header('HTTP/1.1 403 Forbidden');
    exit("This tool is CLI only.\n");
}

$root = dirname(__DIR__, 3);

if (!defined('_PS_ADMIN_DIR_')) {
    define('_PS_ADMIN_DIR_', $root . '/adminstationa');
}

require $root . '/config/config.inc.php';
require_once _PS_MODULE_DIR_ . 'twizasolidarity/twizasolidarity.php';

$ordersOnly = in_array('--orders', $argv, true);
$withSuggestions = in_array('--suggest', $argv, true);

$db = Db::getInstance();
$resolver = new CustomerLocalityResolver($db);
$reference = new GeoReferenceRepository($db);
$counts = $reference->counts();
$morocco = $resolver->moroccoId();

echo "\n══ REFERENCE DATA ══\n\n";

foreach ($counts as $label => $count) {
    printf("  %-12s %d\n", $label, $count);
}

if (!$reference->hasSubRegionalReference()) {
    echo "\n  NOTE: no province, city or postcode reference exists. The resolver is\n";
    echo "        correct and cannot resolve anything narrower than a region name.\n";
    echo "        Coverage below measures the ADDRESSES, not the resolver.\n";
}

/* ── The addresses ───────────────────────────────────────────────────────── */

$sql = $ordersOnly
    ? 'SELECT a.`id_address`, a.`id_country`, a.`postcode`, a.`city`
         FROM `' . _DB_PREFIX_ . 'orders` o
         INNER JOIN `' . _DB_PREFIX_ . 'address` a ON a.`id_address` = o.`id_address_delivery`'
    : 'SELECT `id_address`, `id_country`, `postcode`, `city`
         FROM `' . _DB_PREFIX_ . 'address`';

$rows = (array) $db->executeS($sql);

$total = count($rows);
$moroccan = 0;
$byConfidence = [];
$bySource = [];
$byReason = [];
$carriesPostcode = 0;
$carriesCity = 0;
$carriesEither = 0;
$postcodeClasses = [];
$suggestions = [];
$resolvedRegion = 0;
$resolvedProvince = 0;
$resolvedCity = 0;

$started = microtime(true);

foreach ($rows as $row) {
    $resolution = $resolver->resolve($row);

    $confidence = $resolution->confidence();
    $byConfidence[$confidence] = ($byConfidence[$confidence] ?? 0) + 1;

    if ((int) $row['id_country'] !== $morocco) {
        continue;
    }

    ++$moroccan;

    $bySource[$resolution->source()] = ($bySource[$resolution->source()] ?? 0) + 1;
    $byReason[$resolution->reason()] = ($byReason[$resolution->reason()] ?? 0) + 1;

    $postcodeClass = PostcodeFormat::classify((string) $row['postcode']);
    $postcodeClasses[$postcodeClass] = ($postcodeClasses[$postcodeClass] ?? 0) + 1;

    $hasPostcode = PostcodeFormat::isInformative((string) $row['postcode']);
    $hasCity = !GeoNormaliser::isPlaceholder((string) $row['city']);

    $hasPostcode && ++$carriesPostcode;
    $hasCity && ++$carriesCity;
    ($hasPostcode || $hasCity) && ++$carriesEither;

    $resolution->idRegion() !== null && ++$resolvedRegion;
    $resolution->idProvince() !== null && ++$resolvedProvince;
    $resolution->idCity() !== null && ++$resolvedCity;

    if ($withSuggestions && !$resolution->isResolved() && $hasCity) {
        $near = $resolver->suggest((string) $row['city']);

        if ($near !== null) {
            $key = trim((string) $row['city']) . ' -> ' . $near;
            $suggestions[$key] = ($suggestions[$key] ?? 0) + 1;
        }
    }
}

$elapsed = microtime(true) - $started;

$pct = static function (int $n, int $of): string {
    return $of === 0 ? '  n/a' : sprintf('%5.1f%%', 100 * $n / $of);
};

printf("\n══ ADDRESSES (%s) ══\n\n", $ordersOnly ? 'delivery addresses on orders' : 'all addresses');
printf("  total                       %d\n", $total);
printf("  Moroccan                    %d\n", $moroccan);

echo "\n── WHAT THE ADDRESS CARRIES (a fact about checkout, not about the resolver) ──\n\n";
printf("  informative postcode        %-6d %s\n", $carriesPostcode, $pct($carriesPostcode, $moroccan));
printf("  usable city name            %-6d %s\n", $carriesCity, $pct($carriesCity, $moroccan));
printf("  either                      %-6d %s   <- the ceiling on any resolver\n",
    $carriesEither, $pct($carriesEither, $moroccan));

echo "\n  postcode classification\n";

foreach ($postcodeClasses as $class => $count) {
    printf("    %-24s %-6d %s\n", $class, $count, $pct($count, $moroccan));
}

echo "\n── WHAT THE RESOLVER RESOLVED ──\n\n";
printf("  region                      %-6d %s\n", $resolvedRegion, $pct($resolvedRegion, $moroccan));
printf("  province                    %-6d %s\n", $resolvedProvince, $pct($resolvedProvince, $moroccan));
printf("  city                        %-6d %s\n", $resolvedCity, $pct($resolvedCity, $moroccan));

echo "\n  by confidence class (all countries)\n";
arsort($byConfidence);

foreach ($byConfidence as $class => $count) {
    printf("    %-24s %-6d %s\n", $class, $count, $pct($count, $total));
}

echo "\n  by source (Moroccan only)\n";
arsort($bySource);

foreach ($bySource as $source => $count) {
    printf("    %-24s %-6d %s\n", $source, $count, $pct($count, $moroccan));
}

echo "\n  by reason (Moroccan only)\n";
arsort($byReason);

foreach ($byReason as $reason => $count) {
    printf("    %-40s %-6d %s\n", $reason, $count, $pct($count, $moroccan));
}

if ($withSuggestions && $suggestions !== []) {
    echo "\n── NEAR MISSES — CANDIDATE ALIASES FOR A HUMAN TO ACCEPT ──\n";
    echo "   (suggestions only; none of these resolved anything)\n\n";
    arsort($suggestions);

    foreach (array_slice($suggestions, 0, 25, true) as $pair => $count) {
        printf("    %-52s %d\n", $pair, $count);
    }
}

printf("\n── PERFORMANCE ──\n\n");
printf("  %d addresses resolved in %.3fs  (%.3f ms each)\n\n",
    $total, $elapsed, $total === 0 ? 0 : 1000 * $elapsed / $total);
