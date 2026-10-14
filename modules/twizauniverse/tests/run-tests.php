<?php
/**
 * TWIZA Universe — its own test runner.
 *
 * These topics test this module alone. They lived in twizasolidarity's
 * runner until 2026-10-06, when each module that left it took its own
 * tests; their numbers are kept so the decision log still points at them.
 * The topics that test how twizasolidarity USES this module stay there.
 *
 * Run:  php modules/twizauniverse/tests/run-tests.php
 * Exit: 0 = all passed, 1 = at least one failure.
 *
 * SAFETY: no test opens a database connection, writes a file, or touches
 * store data. The bootstrap installs inert stand-ins for PrestaShop's API.
 *
 * Topics: 27, 656, 657, 660, 661, 663, 848, 849, 850, 851, 1038, 1039, 1041, 1042, 1043, 1044, 1045, 1054, 1064, 1065, 1066, 1074
 *
 * @license Proprietary
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use Twiza\Universe\Geography\Infrastructure\RegionSeeder;

function twiza_universe_dir(): string
{
    return dirname(__DIR__);
}

/** The project's decision register — one log for every TWIZA module (ADR numbers are global). */
function twiza_decisions_md(): string
{
    return dirname(__DIR__, 2) . '/twizasolidarity/docs/DECISIONS.md';
}

function twiza_theme_dir(): string
{
    return dirname(__DIR__, 3) . '/themes';
}

final class TestRunner
{
    private int $passed = 0;
    private int $failed = 0;
    private string $current = '';
    /** @var string[] */
    private array $failures = [];

    public function test(string $name, callable $body): void
    {
        $this->current = $name;
        echo "\n  " . $name . "\n";

        try {
            $body($this);
        } catch (\Throwable $e) {
            $this->fail('threw ' . get_class($e) . ': ' . $e->getMessage());
        }
    }

    public function assert(bool $condition, string $description): void
    {
        if ($condition) {
            ++$this->passed;
            echo "    PASS  " . $description . "\n";

            return;
        }

        $this->fail($description);
    }

    public function assertSame($expected, $actual, string $description): void
    {
        $ok = $expected === $actual;
        $this->assert(
            $ok,
            $description . ($ok ? '' : sprintf(' (expected %s, got %s)', var_export($expected, true), var_export($actual, true)))
        );
    }

    private function fail(string $description): void
    {
        ++$this->failed;
        $this->failures[] = $this->current . ' :: ' . $description;
        echo "    FAIL  " . $description . "\n";
    }

    public function summary(): int
    {
        $total = $this->passed + $this->failed;
        echo "\n" . str_repeat('-', 68) . "\n";
        echo sprintf("  Assertions: %d   Passed: %d   Failed: %d\n", $total, $this->passed, $this->failed);

        if ($this->failed > 0) {
            echo "\n  Failures:\n";
            foreach ($this->failures as $failure) {
                echo "    - " . $failure . "\n";
            }
            echo "\n  RESULT: FAILED\n";

            return 1;
        }

        echo "  RESULT: ALL PASSED\n";

        return 0;
    }
}

function strip_php_comments(string $source): string
{
    $out = '';

    foreach (token_get_all($source) as $token) {
        if (is_array($token)) {
            if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $out .= $token[1];

            continue;
        }
        $out .= $token;
    }

    return $out;
}

/** Fresh maps and a fresh country id for every fixture. */
function ts_geo_reset(): void
{
    \Twiza\Universe\Geography\Infrastructure\GeoReferenceRepository::forgetCache();
    \Twiza\Universe\Geography\Application\CustomerLocalityResolver::forgetCountryCache();
}

final class GeoScriptedDb extends Db
{
    /** @var array<int, array<string, mixed>> */
    public $regions = [];

    /** @var array<int, array<string, mixed>> */
    public $provinces = [];

    /** @var array<int, array<string, mixed>> */
    public $cities = [];

    /** @var array<int, array<string, mixed>> */
    public $aliases = [];

    /** @var array<int, array<string, mixed>> */
    public $postcodes = [];

    /** @var array<int, array<string, mixed>> */
    public $addresses = [];

    /** @var int */
    public $moroccoId = 151;

    /** @var mixed */
    public $scalar = 0;

    /** @var string[] */
    public $seen = [];

    /** @var array<int, array{table: string, data: array<string, mixed>}> */
    public $written = [];

    /** @var int */
    public $nextId = 1;

    /**
     * Make one query explode.
     *
     * `CustomerLocalityResolver` is `final` — the same lesson `SspAuditService`
     * taught at SSP-2B — so a throwing resolver cannot be built by
     * subclassing. The failure has to be injected where a real one would
     * happen: at the database.
     *
     * @var string
     */
    public $throwOn = '';

    public function executeS($sql, $array = true, $useCache = true)
    {
        $sql = (string) $sql;
        $this->seen[] = $sql;

        if ($this->throwOn !== '' && stripos($sql, $this->throwOn) !== false) {
            throw new \RuntimeException('reference exploded');
        }

        if (stripos($sql, 'SHOW TABLES') !== false || stripos($sql, 'SHOW INDEX') !== false) {
            return [['t' => 'present', 'Non_unique' => 0]];
        }

        if (stripos($sql, 'iso_code') !== false && stripos($sql, 'country') !== false) {
            return $this->moroccoId > 0 ? [['id_country' => $this->moroccoId]] : [];
        }

        /* ── `idByCode()` HONOURS ITS WHERE CLAUSE.
              A double that ignored it returned the first row of the table for
              every code, so `MA-06-CAS` resolved to the Rabat province and a
              cross-region hierarchy validated cleanly — the test named the
              guard and never reached it. */
        if (preg_match('/`code` = \'([^\']*)\'/', $sql, $codeMatch)) {
            foreach ($this->bucketFor($sql) as $row) {
                if (strcasecmp((string) ($row['code'] ?? ''), $codeMatch[1]) === 0) {
                    return [['id' => (int) $row['id']]];
                }
            }

            return [];
        }

        if (stripos($sql, 'ts_geo_postcode') !== false) {
            return $this->postcodes;
        }

        if (stripos($sql, 'ts_geo_alias') !== false) {
            return $this->aliases;
        }

        if (stripos($sql, 'ts_geo_city') !== false) {
            return $this->byCode($sql, $this->cities);
        }

        if (stripos($sql, 'ts_geo_province') !== false) {
            return $this->byCode($sql, $this->provinces);
        }

        if (stripos($sql, 'ts_geo_region') !== false) {
            return $this->byCode($sql, $this->regions);
        }

        if (stripos($sql, 'address') !== false) {
            return $this->addresses;
        }

        if (stripos($sql, 'lang') !== false) {
            return [['id_lang' => 2, 'iso_code' => 'fr'], ['id_lang' => 3, 'iso_code' => 'ar']];
        }

        return [];
    }

    /**
     * Which reference the statement is asking about.
     *
     * Same precedence trap as `executeS()`: the city query names
     * `id_ts_geo_province` in its SELECT list, so city must be tested first.
     *
     * @return array<int, array<string, mixed>>
     */
    private function bucketFor(string $sql): array
    {
        if (stripos($sql, 'ts_geo_city') !== false) {
            return $this->cities;
        }

        if (stripos($sql, 'ts_geo_province') !== false) {
            return $this->provinces;
        }

        if (stripos($sql, 'ts_geo_region') !== false) {
            return $this->regions;
        }

        return [];
    }

    /**
     * Honour `WHERE \`code\` = '…'` instead of ignoring it.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  ADDED BECAUSE THE DOUBLE WAS LYING, AND THE TEST BELIEVED IT.    │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * `idByCode()` asks for one row by code. A double that returned the whole
     * list handed back the FIRST province for every code, so the fixture
     * naming a province in another region resolved to one in the right region
     * and `verifyHierarchy()` was never reached — the assertion passed on
     * `province_unknown` reasoning it had never exercised.
     *
     * @param array<int, array<string, mixed>> $rows
     *
     * @return array<int, array<string, mixed>>
     */
    private function byCode(string $sql, array $rows): array
    {
        if (!preg_match('/`code`\s*=\s*\'([^\']*)\'/i', $sql, $match)) {
            return $rows;
        }

        $wanted = $match[1];
        $out = [];

        foreach ($rows as $row) {
            if (isset($row['code']) && (string) $row['code'] === $wanted) {
                $out[] = $row;
            }
        }

        return $out;
    }

    public function getRow($sql, $useCache = true)
    {
        $this->seen[] = (string) $sql;

        return false;
    }

    public function getValue($sql, $useCache = true)
    {
        $this->seen[] = (string) $sql;

        return $this->scalar;
    }

    public function insert($table, $data, $nullValues = false, $useCache = true, $type = 0, $addPrefix = true)
    {
        $this->written[] = ['table' => (string) $table, 'data' => $data];
        $this->seen[] = 'INSERT ' . $table;

        return true;
    }

    public function update($table, $data, $where = '', $limit = 0, $nullValues = false, $useCache = true, $addPrefix = true)
    {
        $this->written[] = ['table' => (string) $table, 'data' => $data];
        $this->seen[] = 'UPDATE ' . $table;

        return true;
    }

    public function delete($table, $where = '', $limit = 0, $useCache = true, $addPrefix = true)
    {
        $this->written[] = ['table' => (string) $table, 'data' => ['__delete' => $where]];
        $this->seen[] = 'DELETE ' . $table;

        return true;
    }

    public function execute($sql, $useCache = true)
    {
        $this->seen[] = (string) $sql;

        return true;
    }

    public function Insert_ID()
    {
        return $this->nextId++;
    }

    public function Affected_Rows()
    {
        return 1;
    }

    /** A reference wired for the tests: two regions, two provinces, three cities. */
    public static function withReference(): self
    {
        $db = new self();

        $db->regions = [
            ['id' => 4, 'code' => 'MA-04', 'name' => 'Rabat-Salé-Kénitra'],
            ['id' => 6, 'code' => 'MA-06', 'name' => 'Casablanca-Settat'],
        ];

        $db->provinces = [
            ['id' => 40, 'region' => 4, 'code' => 'MA-04-RAB', 'name' => 'Rabat'],
            ['id' => 60, 'region' => 6, 'code' => 'MA-06-CAS', 'name' => 'Casablanca'],
        ];

        /* `Tahanaout` exists twice on purpose — once in each region — because
           ambiguity is the case the resolver must REFUSE rather than break. */
        $db->cities = [
            ['id' => 400, 'region' => 4, 'province' => 40, 'code' => 'RABAT', 'name' => 'Rabat'],
            ['id' => 600, 'region' => 6, 'province' => 60, 'code' => 'CASABLANCA', 'name' => 'Casablanca'],
            ['id' => 401, 'region' => 4, 'province' => 40, 'code' => 'TAHA-R', 'name' => 'Tahanaout'],
            ['id' => 601, 'region' => 6, 'province' => 60, 'code' => 'TAHA-C', 'name' => 'Tahanaout'],
        ];

        $db->aliases = [
            ['scope' => 'city', 'id_target' => 600, 'alias_normalised' => 'casa'],
            ['scope' => 'city', 'id_target' => 600, 'alias_normalised' => 'الدار البيضاء'],
            ['scope' => 'city', 'id_target' => 400, 'alias_normalised' => 'rbat ville'],
        ];

        $db->postcodes = [
            ['postcode' => '10000', 'id_ts_geo_region' => 4, 'id_ts_geo_province' => 40,
                'id_ts_geo_city' => 400, 'is_ambiguous' => 0],
            ['postcode' => '20000', 'id_ts_geo_region' => 6, 'id_ts_geo_province' => 60,
                'id_ts_geo_city' => null, 'is_ambiguous' => 1],
        ];

        return $db;
    }
}

$r = new TestRunner();


/* ── 27. The repository re-checks usage inside the transaction ────────── */
$r->test('27. Guarded deletion re-checks usage inside the transaction', function (TestRunner $r) {
    $source = (string) file_get_contents(twiza_universe_dir() . '/src/Geography/Infrastructure/GeographyRepository.php');

    foreach (['deleteRegion', 'deleteProvince', 'deleteCity'] as $method) {
        $r->assert(strpos($source, 'function ' . $method . '(') !== false, $method . '() exists');
    }

    /* Isolate the shared deletion path. */
    $start = strpos($source, 'private function guardedDelete(');
    $r->assert($start !== false, 'the shared guardedDelete() path exists');
    $body = substr($source, $start, 4000);

    $r->assert(strpos($body, 'START TRANSACTION') !== false, 'it opens a transaction');
    $r->assert(strpos($body, 'FOR UPDATE') !== false, 'it locks the row');
    $r->assert(strpos($body, 'COMMIT') !== false, 'it commits');
    $r->assert(substr_count($body, 'ROLLBACK') >= 4, 'every refusal path rolls back');

    /* The usage check must sit AFTER the transaction opens — that is the point. */
    $txPos = strpos($body, 'START TRANSACTION');
    $usagePos = strpos($body, '$usageResolver($id)');
    $deletePos = strpos($body, '$this->db->delete(');
    $r->assert($usagePos !== false, 'usage is resolved inside the path');
    $r->assert($txPos < $usagePos, 'usage is re-checked AFTER the transaction opens');
    $r->assert($usagePos < $deletePos, 'usage is checked BEFORE anything is deleted');

    /* Only owned tables may reach the delete path. Assert the guard logic rather
       than the wording of its error message, so rephrasing the message cannot
       silently disable the check. */
    $r->assert(
        strpos($body, '$owned = [') !== false && strpos($body, '!isset($owned[$table])') !== false,
        'it validates the table against an ownership whitelist'
    );
    $r->assert(
        strpos($body, '$owned[$table] !== $langTable') !== false,
        'and requires the lang table to match that whitelist entry'
    );

    /* Translations and the row go together, in that order. */
    $langPos = strpos($body, '$langTable');
    $r->assert($langPos < $deletePos + 400, 'translations are removed in the same transaction');
});


$r->test('656. Normalisation is deterministic, and it never transliterates',
function (TestRunner $r) {
    $N = \Twiza\Universe\Geography\Domain\GeoNormaliser::class;
    $P = \Twiza\Universe\Geography\Domain\PostcodeFormat::class;

    /* ── The fold that is safe: one word, several keyboards. ── */
    $r->assertSame('rabat', $N::normalise('Rabat'), 'plain');
    $r->assertSame('rabat', $N::normalise('  RABAT  '), 'case and padding');
    $r->assertSame('rabat', $N::normalise('Rabat.'), 'trailing punctuation');
    $r->assertSame('fes', $N::normalise('Fès'), 'Latin diacritics fold');
    $r->assertSame('sale', $N::normalise('Salé'), 'and again');
    $r->assertSame('sidi slimane', $N::normalise('Sidi-Slimane'), 'a hyphen separates, it does not vanish');
    $r->assertSame('l oriental', $N::normalise("L’Oriental"), 'a curly apostrophe is an apostrophe');

    /* ── IDEMPOTENCE. A key that depends on how many times it was computed
          cannot be reasoned about, and the reference stores it precomputed. ── */
    foreach (['Rabat', 'Fès', "L’Oriental", 'الدار البيضاء', 'Sidi-Slimane', '  '] as $sample) {
        $r->assertSame($N::normalise($sample), $N::normalise($N::normalise($sample)),
            'normalise() is idempotent for ' . $sample);
    }

    /* ── NO TRANSLITERATION. This is the invariant §7 asks for, and the
          reason cross-script equivalence needs an explicit alias row. ── */
    $r->assert($N::normalise('الدار البيضاء') !== $N::normalise('Casablanca'),
        'an Arabic name and a Latin name are NOT folded together');
    $r->assert($N::normalise('الرباط') !== $N::normalise('Rabat'), 'and again, for Rabat');
    $r->assertSame($N::SCRIPT_ARABIC, $N::script('الدار البيضاء'), 'Arabic is recognised as Arabic');
    $r->assertSame($N::SCRIPT_LATIN, $N::script('Casablanca'), 'Latin as Latin');
    $r->assert(!$N::scriptsAgree($N::SCRIPT_ARABIC, $N::SCRIPT_LATIN), 'and the two never agree');
    $r->assert(!$N::scriptsAgree($N::SCRIPT_MIXED, $N::SCRIPT_MIXED),
        'mixed input is sent to the alias table rather than matched directly');

    /* ── PLACEHOLDERS. Every one of these is a value this shop's software
          writes, and 643 of 853 Moroccan addresses carry the first. ── */
    foreach (['-', '--', '', '   ', '.', 'City', 'À définir', 'd', 'r'] as $placeholder) {
        $r->assert($N::isPlaceholder($placeholder),
            '"' . $placeholder . '" is the absence of an answer');
    }

    $r->assert(!$N::isPlaceholder('Rabat'), 'a real name is not a placeholder');
    $r->assert(!$N::isPlaceholder('Fès'), 'nor an accented one');
    $r->assert(!$N::isPlaceholder('الرباط'), 'nor an Arabic one');

    /* ── POSTCODE. `00000` is well-formed AND uninformative, and keeping the
          two questions apart is what lets a diagnostic count them. ── */
    $r->assertSame('10000', $P::normalise('10000'), 'five digits');
    $r->assertSame('10000', $P::normalise('10 000'), 'a space is not a digit');
    $r->assertSame('40000', $P::normalise('٤٠٠٠٠'), 'Arabic-Indic digits are the same number');
    $r->assertSame(null, $P::normalise('1000'), 'four digits is not a Moroccan postcode');
    $r->assertSame(null, $P::normalise('ABCDE'), 'nor five letters');
    $r->assert($P::isWellFormed('00000'), '00000 IS well formed');
    $r->assert($P::isPlaceholder('00000'), 'and it IS a software placeholder');
    $r->assert(!$P::isInformative('00000'), 'so it is never acted on');
    $r->assert($P::isInformative('10000'), 'while a real one is');
    $r->assertSame('software_placeholder', $P::classify('00000'), 'and classify() says which');
    $r->assertSame('absent', $P::classify(''), 'absent is its own answer');
    $r->assertSame('malformed', $P::classify('12'), 'and malformed is another');
});


$r->test('657. Behaviour: what the resolver actually answers, and what it refuses',
function (TestRunner $r) {
    $Res = \Twiza\Universe\Geography\Application\CustomerLocalityResolver::class;
    $C = \Twiza\Universe\Geography\Domain\LocalityConfidence::class;

    ts_geo_reset();
    $db = GeoScriptedDb::withReference();
    $resolver = new $Res($db);

    $ma = 151;

    /* ── A. exact postcode → the whole chain ── */
    $a = $resolver->resolve(['id_country' => $ma, 'postcode' => '10000', 'city' => '-']);
    $r->assertSame($C::EXACT_POSTCODE, $a->confidence(), 'A: an informative postcode is the strongest signal');
    $r->assertSame(4, $a->idRegion(), 'A: region');
    $r->assertSame(40, $a->idProvince(), 'A: province');
    $r->assertSame(400, $a->idCity(), 'A: city');
    $r->assert($a->reason() !== '', 'A: and it carries a reason');

    /* ── B. exact city, no postcode ── */
    $b = $resolver->resolve(['id_country' => $ma, 'postcode' => '', 'city' => 'Casablanca']);
    $r->assertSame($C::EXACT_CITY, $b->confidence(), 'B: the city name alone resolves');
    $r->assertSame(6, $b->idRegion(), 'B: to the right region');
    $r->assertSame(600, $b->idCity(), 'B: and the right city');

    /* ── C. an accepted alias ── */
    $c = $resolver->resolve(['id_country' => $ma, 'postcode' => '', 'city' => 'Casa']);
    $r->assertSame($C::EXACT_ALIAS, $c->confidence(), 'C: an alias resolves, and says it was an alias');
    $r->assertSame(600, $c->idCity(), 'C: to the target somebody accepted');

    /* ── D. AMBIGUOUS — the case that must refuse ── */
    $d = $resolver->resolve(['id_country' => $ma, 'postcode' => '', 'city' => 'Tahanaout']);
    $r->assertSame($C::AMBIGUOUS, $d->confidence(), 'D: a name in two regions is ambiguous');
    $r->assertSame(null, $d->idRegion(), 'D: AND CARRIES NO REGION — not the first row, not the lowest id');
    $r->assert($d->isAmbiguous(), 'D: the flag says so too');
    $r->assert(!$C::resolvesRegion($C::AMBIGUOUS), 'D: ambiguity is not in the resolving set at all');

    /* ── E. postcode + city together resolve what neither could alone ── */
    $e = $resolver->resolve(['id_country' => $ma, 'postcode' => '20000', 'city' => 'Tahanaout']);
    $r->assertSame($C::EXACT_CITY, $e->confidence(), 'E: the combination is unambiguous');
    $r->assertSame(601, $e->idCity(), 'E: and picks the one inside the postcode region');
    $r->assertSame('city_postcode', $e->source(), 'E: the source names both signals');

    /* ── F. malformed postcode falls through to the city ── */
    $f = $resolver->resolve(['id_country' => $ma, 'postcode' => '1X', 'city' => 'Rabat']);
    $r->assertSame($C::EXACT_CITY, $f->confidence(), 'F: a malformed postcode is ignored, not guessed at');
    $r->assertSame(400, $f->idCity(), 'F: and the city still answers');

    /* ── G/H. city "-" and blank city ── */
    $g = $resolver->resolve(['id_country' => $ma, 'postcode' => '00000', 'city' => '-']);
    $r->assertSame($C::UNRESOLVED, $g->confidence(), 'G: a placeholder city and a placeholder postcode resolve nothing');
    $r->assertSame('address_carries_only_software_defaults', $g->reason(),
        'G: and the reason names the real cause — the checkout, not the customer');
    $h = $resolver->resolve(['id_country' => $ma, 'postcode' => '', 'city' => '']);
    $r->assertSame($C::UNRESOLVED, $h->confidence(), 'H: a blank city resolves nothing');
    $r->assertSame('city_absent', $h->reason(), 'H: and says which part was missing');

    /* ── I. Morocco, real name, not in the reference ── */
    $i = $resolver->resolve(['id_country' => $ma, 'postcode' => '', 'city' => 'Taroudant']);
    $r->assertSame($C::UNRESOLVED, $i->confidence(), 'I: an unknown real city resolves nothing');
    $r->assertSame('city_not_in_reference', $i->reason(), 'I: and the reason blames the reference, correctly');

    /* ── J. NOT MOROCCO — never forced into a Moroccan region ── */
    $j = $resolver->resolve(['id_country' => 8, 'postcode' => '75001', 'city' => 'Paris']);
    $r->assertSame($C::UNSUPPORTED_COUNTRY, $j->confidence(), 'J: a French address is answered, not forced');
    $r->assert(!$j->countrySupported(), 'J: and says the country is unsupported');
    $r->assertSame(null, $j->idRegion(), 'J: WITH NO MOROCCAN REGION');
    $r->assertSame('country_not_supported', $j->reason(), 'J: and the reason is the country');

    /* A French city that happens to share a Moroccan alias is still refused,
       because the country gate runs before any lookup. */
    $jb = $resolver->resolve(['id_country' => 8, 'postcode' => '10000', 'city' => 'Casa']);
    $r->assertSame($C::UNSUPPORTED_COUNTRY, $jb->confidence(),
        'J: the gate runs FIRST — a matching alias does not get a chance');

    /* ── K/L. Arabic and French aliases ── */
    $k = $resolver->resolve(['id_country' => $ma, 'postcode' => '', 'city' => 'الدار البيضاء']);
    $r->assertSame($C::EXACT_ALIAS, $k->confidence(), 'K: an Arabic alias resolves');
    $r->assertSame(600, $k->idCity(), 'K: to Casablanca, because a person said so');
    $l = $resolver->resolve(['id_country' => $ma, 'postcode' => '', 'city' => 'Rbat Ville']);
    $r->assertSame($C::EXACT_ALIAS, $l->confidence(), 'L: a French-side variant resolves through its alias');
    $r->assertSame(400, $l->idCity(), 'L: to Rabat');

    /* ── NO FUZZY AUTHORITATIVE MATCH. `Rbat` is one edit from `Rabat` and
          must NOT become it (§13). The suggestion is a separate answer. ── */
    $fuzzy = $resolver->resolve(['id_country' => $ma, 'postcode' => '', 'city' => 'Rbat']);
    $r->assertSame($C::UNRESOLVED, $fuzzy->confidence(), 'a one-edit near-miss resolves NOTHING');
    $r->assertSame(null, $fuzzy->idRegion(), 'and carries no region');
    $r->assertSame(null, $fuzzy->suggestion(), 'and resolve() offers no suggestion at all');
    $r->assertSame('rabat', $resolver->suggest('Rbat'),
        'the near-miss is available, but only from a method the resolution path never calls');

    /* ── AN AMBIGUOUS POSTCODE keeps its region and gives up its city ── */
    $amb = $resolver->resolve(['id_country' => $ma, 'postcode' => '20000', 'city' => '-']);
    $r->assertSame($C::REGION_ONLY, $amb->confidence(), 'an ambiguous postcode resolves the region only');
    $r->assertSame(6, $amb->idRegion(), 'the region it does know');
    $r->assertSame(null, $amb->idCity(), 'AND NO CITY — it cannot narrow, so it does not pretend to');

    /* ── PROVINCE-ONLY and REGION-ONLY, by name ── */
    ts_geo_reset();
    $bare = new GeoScriptedDb();
    $bare->regions = [['id' => 4, 'code' => 'MA-04', 'name' => 'Rabat-Salé-Kénitra']];
    $bare->provinces = [['id' => 40, 'region' => 4, 'code' => 'MA-04-KEN', 'name' => 'Kénitra']];
    $bareResolver = new $Res($bare);

    $prov = $bareResolver->resolve(['id_country' => $ma, 'postcode' => '', 'city' => 'Kenitra']);
    $r->assertSame($C::PROVINCE_ONLY, $prov->confidence(), 'a province name gives a province');
    $r->assertSame(40, $prov->idProvince(), 'the province');
    $r->assertSame(4, $prov->idRegion(), 'and its region, which follows from it');
    $r->assertSame(null, $prov->idCity(), 'BUT NO CITY — the customer named a province');

    $reg = $bareResolver->resolve(['id_country' => $ma, 'postcode' => '', 'city' => 'MA-04']);
    $r->assertSame($C::REGION_ONLY, $reg->confidence(), 'a region code gives a region');
    $r->assertSame(null, $reg->idProvince(), 'and no province is invented inside it');

    /* ── PRECEDENCE is a comparison, not an ordering of ifs ── */
    $r->assert($C::strongerThan($C::EXACT_POSTCODE, $C::EXACT_CITY), 'postcode outranks city');
    $r->assert($C::strongerThan($C::EXACT_CITY, $C::EXACT_ALIAS), 'canonical outranks alias');
    $r->assert($C::strongerThan($C::EXACT_ALIAS, $C::PROVINCE_ONLY), 'city outranks province');
    $r->assert($C::strongerThan($C::PROVINCE_ONLY, $C::REGION_ONLY), 'province outranks region');
    $r->assert(!$C::strongerThan($C::REGION_ONLY, $C::EXACT_POSTCODE),
        'AND WEAK EVIDENCE NEVER OUTRANKS STRONG — the §12 invariant');
    $r->assert(!$C::resolvesRegion($C::UNRESOLVED) && !$C::resolvesRegion($C::UNSUPPORTED_COUNTRY),
        'neither unresolved nor unsupported puts a region on the record');

    ts_geo_reset();
});


$r->test('660. Behaviour: the import gates refuse before they write',
function (TestRunner $r) {
    $Imp = \Twiza\Universe\Geography\Infrastructure\Import\GeographyImporter::class;
    $GeoRepo = \Twiza\Universe\Geography\Infrastructure\GeoReferenceRepository::class;

    /* ── THE TEMPLATE IS THE PARSER'S EXPECTATION, so a template that is
          written can always be imported. ── */
    $temp = sys_get_temp_dir() . '/ts-geo-' . getmypid();
    @mkdir($temp, 0700, true);

    ts_geo_reset();
    $db = GeoScriptedDb::withReference();
    $importer = new $Imp($db,
        new \Twiza\Universe\Geography\Infrastructure\GeographyRepository($db),
        new $GeoRepo($db));

    foreach ($Imp::kinds() as $kind) {
        $path = $temp . '/' . $kind . '.csv';
        $importer->writeTemplate($kind, $path);
        $header = trim((string) file_get_contents($path));
        $r->assertSame(implode(',', $Imp::headers()[$kind]), $header,
            'the ' . $kind . ' template names exactly the columns the parser wants');

        /* An empty file of the right shape validates and imports nothing. */
        $empty = $importer->import($kind, $path, false);
        $r->assertSame([], $empty['errors'], 'and a header-only ' . $kind . ' file is valid');
        $r->assertSame(0, $empty['applied'], 'and applies nothing');
    }

    $write = static function (string $path, array $lines): void {
        file_put_contents($path, implode("\n", $lines) . "\n");
    };

    /* ── `00000` IS REFUSED. The single most expensive row this phase could
          acquire: it would resolve 82.8% of this shop's addresses at the
          highest confidence the resolver has. ── */
    $path = $temp . '/postcodes.csv';
    $write($path, ['postcode,region_code,province_code,city_code,is_ambiguous',
        '00000,MA-04,MA-04-RAB,RABAT,0']);
    $placeholder = $importer->import($Imp::KIND_POSTCODES, $path, false);
    $r->assert($placeholder['errors'] !== [], '00000 is REFUSED by the importer');
    $r->assert(strpos(implode(' ', $placeholder['errors']), 'software_placeholder') !== false,
        'and the error names it as software output, not as a malformed number');
    $r->assertSame([], $db->written, 'and NOTHING was written — a bad file imports nothing at all');

    /* The repository refuses it too, so a caller that skips the importer
       still cannot store it. */
    ts_geo_reset();
    $direct = (new $GeoRepo(GeoScriptedDb::withReference()))
        ->storePostcode('00000', 4, 40, 400, false, 'manual');
    $r->assert(!$direct['stored'], 'and the repository refuses it independently of the importer');
    $r->assertSame('postcode_is_software_placeholder', $direct['reason'], 'for the same reason');

    /* ── AN AMBIGUOUS POSTCODE MAY NOT NAME A CITY (§9). ── */
    ts_geo_reset();
    $db2 = GeoScriptedDb::withReference();
    $importer2 = new $Imp($db2,
        new \Twiza\Universe\Geography\Infrastructure\GeographyRepository($db2), new $GeoRepo($db2));
    $write($path, ['postcode,region_code,province_code,city_code,is_ambiguous',
        '20000,MA-06,MA-06-CAS,CASABLANCA,1']);
    $ambiguous = $importer2->import($Imp::KIND_POSTCODES, $path, false);
    $r->assert(strpos(implode(' ', $ambiguous['errors']), 'ambiguous_postcode_cannot_name_a_city') !== false,
        'an ambiguous mapping that names a city is refused');
    $r->assertSame([], $db2->written, 'and again nothing was written');

    /* ── A CITY IN THE WRONG PROVINCE IS REFUSED (§6, §24). ── */
    ts_geo_reset();
    $db3 = GeoScriptedDb::withReference();
    $importer3 = new $Imp($db3,
        new \Twiza\Universe\Geography\Infrastructure\GeographyRepository($db3), new $GeoRepo($db3));
    $write($path, ['postcode,region_code,province_code,city_code,is_ambiguous',
        '10001,MA-04,MA-06-CAS,,0']);
    $crossed = $importer3->import($Imp::KIND_POSTCODES, $path, false);
    $r->assert(strpos(implode(' ', $crossed['errors']), 'province_belongs_to_another_region') !== false,
        'a province from another region is refused');

    ts_geo_reset();
    $db3b = GeoScriptedDb::withReference();
    $r->assertSame('city_belongs_to_another_region',
        (new $GeoRepo($db3b))->verifyHierarchy(4, 40, 600),
        'and a city from another region is refused by the hierarchy check itself');
    $r->assertSame('', (new $GeoRepo($db3b))->verifyHierarchy(4, 40, 400),
        'while a sound chain passes');

    /* ── AN ALIAS COLLISION FAILS THE WHOLE FILE (§8). ── */
    ts_geo_reset();
    $db4 = GeoScriptedDb::withReference();
    $importer4 = new $Imp($db4,
        new \Twiza\Universe\Geography\Infrastructure\GeographyRepository($db4), new $GeoRepo($db4));
    $aliasPath = $temp . '/aliases.csv';
    $write($aliasPath, ['scope,target_code,alias', 'city,RABAT,Dar', 'city,CASABLANCA,Dar']);
    $collision = $importer4->import($Imp::KIND_ALIASES, $aliasPath, false);
    $r->assert(strpos(implode(' ', $collision['errors']), 'alias_collision') !== false,
        'one alias pointing at two targets is a collision');
    $r->assertSame([], $db4->written, 'and the file imports NOTHING, not just the bad row');

    /* ── AND THE REPOSITORY REFUSES A COLLISION INDEPENDENTLY.
          ┌──────────────────────────────────────────────────────────────┐
          │  ADDED BECAUSE A MUTATION SURVIVED.                          │
          └──────────────────────────────────────────────────────────────┘
          Turning `storeAlias()`'s collision into `already_present` left the
          suite green: the importer's own file-level check still caught the
          two-row fixture above, so the second guard was never reached. A
          caller that skips the importer — a BO screen, a fixture — would have
          silently repointed an existing alias, changing how every historical
          address resolves without anybody deciding to. ── */
    ts_geo_reset();
    $db5 = GeoScriptedDb::withReference();
    $repo5 = new $GeoRepo($db5);

    $r->assertSame('alias_collision',
        $repo5->storeAlias('city', 400, 'Casa', 'manual')['reason'],
        'an alias already pointing elsewhere is refused at the repository, not repointed');
    $r->assertSame([], $db5->written, 'and no row was written by the refusal');
    $r->assertSame('already_present',
        $repo5->storeAlias('city', 600, 'Casa', 'manual')['reason'],
        'while the SAME target is merely already present — the two answers are distinct');

    /* A placeholder can never become an alias, or `-` would resolve. */
    $r->assertSame('alias_not_meaningful',
        $repo5->storeAlias('city', 400, '-', 'manual')['reason'],
        'a placeholder is refused as an alias');
    $r->assertSame('target_missing',
        $repo5->storeAlias('city', 999999, 'Nowhere', 'manual')['reason'],
        'and an alias pointing at nothing is refused');

    /* ── A DUPLICATE CANONICAL CODE FAILS THE FILE (§6). Two rows sharing a
          code are one place written twice, and importing both would make
          every address in it permanently ambiguous. ── */
    ts_geo_reset();
    $db7 = GeoScriptedDb::withReference();
    $importer7 = new $Imp($db7,
        new \Twiza\Universe\Geography\Infrastructure\GeographyRepository($db7), new $GeoRepo($db7));
    $provincePath = $temp . '/provinces.csv';
    $write($provincePath, ['province_code,region_code,area_type,name_fr,name_ar,name_en,position',
        'MA-04-NEW,MA-04,province,Khemisset,الخميسات,Khemisset,1',
        'MA-04-NEW,MA-04,province,Sidi Kacem,سيدي قاسم,Sidi Kacem,2']);
    $duplicate = $importer7->import($Imp::KIND_PROVINCES, $provincePath, false);
    $r->assert(strpos(implode(' ', $duplicate['errors']), 'duplicate_code') !== false,
        'two provinces sharing a code is refused');
    $r->assertSame([], $db7->written, 'and the file imports nothing');

    /* And two DIFFERENT codes whose NAMES normalise together inside one
       region are the same failure wearing a different hat. */
    ts_geo_reset();
    $db8 = GeoScriptedDb::withReference();
    $importer8 = new $Imp($db8,
        new \Twiza\Universe\Geography\Infrastructure\GeographyRepository($db8), new $GeoRepo($db8));
    $write($provincePath, ['province_code,region_code,area_type,name_fr,name_ar,name_en,position',
        'MA-04-A,MA-04,province,Khémisset,الخميسات,Khemisset,1',
        'MA-04-B,MA-04,province,KHEMISSET,الخميسات,Khemisset,2']);
    $variant = $importer8->import($Imp::KIND_PROVINCES, $provincePath, false);
    $r->assert(strpos(implode(' ', $variant['errors']), 'name_collides_within_region') !== false,
        'a spelling variant does not become a second canonical entity');

    /* ── A DUPLICATE CANONICAL CODE FAILS THE FILE (§6). Two rows claiming
          one code are one place written twice, and importing both would make
          every address in it permanently ambiguous. ── */
    ts_geo_reset();
    $db7 = GeoScriptedDb::withReference();
    $importer7 = new $Imp($db7,
        new \Twiza\Universe\Geography\Infrastructure\GeographyRepository($db7), new $GeoRepo($db7));
    $provincePath = $temp . '/provinces.csv';
    $write($provincePath, ['province_code,region_code,area_type,name_fr,name_ar,name_en,position',
        'MA-04-XXX,MA-04,province,Alpha,ألفا,Alpha,1',
        'MA-04-XXX,MA-04,province,Beta,بيتا,Beta,2']);
    $duplicate = $importer7->import($Imp::KIND_PROVINCES, $provincePath, false);
    $r->assert(strpos(implode(' ', $duplicate['errors']), 'duplicate_code') !== false,
        'two provinces sharing a code are refused');
    $r->assertSame([], $db7->written, 'and the file imports nothing at all');

    /* The city file has its own code check, and its own mutation: the first
       version of this topic tested only provinces, so removing the CITY
       duplicate-code guard left the suite green. */
    ts_geo_reset();
    $db9 = GeoScriptedDb::withReference();
    $importer9 = new $Imp($db9,
        new \Twiza\Universe\Geography\Infrastructure\GeographyRepository($db9), new $GeoRepo($db9));
    $cityPath = $temp . '/cities.csv';
    $write($cityPath, ['city_code,region_code,province_code,name_fr,name_ar,name_en,postal_code,position',
        'MA-04-CTY,MA-04,MA-04-RAB,Alpha,ألفا,Alpha,,1',
        'MA-04-CTY,MA-04,MA-04-RAB,Beta,بيتا,Beta,,2']);
    $duplicateCity = $importer9->import($Imp::KIND_CITIES, $cityPath, false);
    $r->assert(strpos(implode(' ', $duplicateCity['errors']), 'duplicate_code') !== false,
        'two cities sharing a code are refused too');
    $r->assertSame([], $db9->written, 'and that file imports nothing either');

    /* Two DIFFERENT codes whose NAMES normalise together inside one region are
       the same trap wearing a different hat. */
    ts_geo_reset();
    $db8 = GeoScriptedDb::withReference();
    $importer8 = new $Imp($db8,
        new \Twiza\Universe\Geography\Infrastructure\GeographyRepository($db8), new $GeoRepo($db8));
    $write($provincePath, ['province_code,region_code,area_type,name_fr,name_ar,name_en,position',
        'MA-04-AAA,MA-04,province,Kénitra,القنيطرة,Kenitra,1',
        'MA-04-BBB,MA-04,province,KENITRA,القنيطرة,Kenitra,2']);
    $collided = $importer8->import($Imp::KIND_PROVINCES, $provincePath, false);
    $r->assert(strpos(implode(' ', $collided['errors']), 'name_collides_within_region') !== false,
        'and so are two spellings of one name inside one region');

    /* ── A HEADER THAT DOES NOT MATCH IS REFUSED WHOLE. ── */
    $write($path, ['postcode,region_code', '10000,MA-04']);
    ts_geo_reset();
    $db6 = GeoScriptedDb::withReference();
    $bad = (new $Imp($db6, new \Twiza\Universe\Geography\Infrastructure\GeographyRepository($db6),
        new $GeoRepo($db6)))->import($Imp::KIND_POSTCODES, $path, false);
    $r->assert(strpos(implode(' ', $bad['errors']), 'header_mismatch') !== false,
        'a file with the wrong columns is refused before a single row is read');
    $r->assertSame(0, $bad['rows'], 'and no row was even parsed');

    foreach (glob($temp . '/*') ?: [] as $file) {
        @unlink($file);
    }

    @rmdir($temp);
    ts_geo_reset();
});


$r->test('661. GEO-DATA-1: how an external source maps onto governed geography',
function (TestRunner $r) {
    /* ┌──────────────────────────────────────────────────────────────────┐
       │  BOTH DEFECTS FOUND WHILE BUILDING THE TRANSFORM WERE DECISIONS  │
       │  OF EXACTLY THIS KIND, AND BOTH WERE INVISIBLE IN A SCRIPT THAT  │
       │  ONLY PRINTED TOTALS.                                            │
       └──────────────────────────────────────────────────────────────────┘ */
    $M = \Twiza\Universe\Geography\Infrastructure\Import\BamSourceMapping::class;

    /* ── THE TWELVE ACCEPTED REGIONS ARE THE TARGET, AND THE ONLY TARGET.
          §4: external data maps INTO them; it never replaces them. ── */
    $r->assertSame(12, count($M::targetRegions()), 'the mapping targets exactly twelve regions');

    $seeded = \Twiza\Universe\Geography\Infrastructure\RegionSeeder::regions();
    $seededCodes = array_column($seeded, 'code');
    sort($seededCodes);
    $targets = $M::targetRegions();
    sort($targets);

    $r->assertSame($seededCodes, $targets,
        'and they are EXACTLY the codes RegionSeeder accepted at P2 — no new region is invented');

    /* ── AN UNMAPPED LABEL IS REFUSED, NEVER MATCHED TO THE NEAREST. ── */
    foreach (['ATLANTIS', 'CASA', 'MARRAKESH', 'TANGIER', '', '   ', 'MA-06'] as $unknown) {
        $r->assertSame('', $M::regionFor($unknown),
            'an unmapped label resolves to nothing: "' . $unknown . '"');
    }

    /* ── THE LOOKUP IS KEYED THE WAY THE INPUT IS KEYED.
          ┌────────────────────────────────────────────────────────────┐
          │  WRITTEN BECAUSE THIS EXACT BUG COST A WHOLE REGION.       │
          └────────────────────────────────────────────────────────────┘
          `identity("L'ORIENTAL")` folds the apostrophe to a space. Against a
          table still keyed with the apostrophe, all 142 rows of that region
          were refused as unmapped and the transform produced ELEVEN regions
          while reporting success. ── */
    $r->assertSame('MA-02', $M::regionFor("L'ORIENTAL"), "L'ORIENTAL maps, apostrophe and all");
    $r->assertSame('MA-02', $M::regionFor('L ORIENTAL'), 'and so does its folded form');
    $r->assertSame('MA-02', $M::regionFor("l'oriental"), 'and its lower case');

    foreach ($M::regionLabels() as $label => $code) {
        $r->assertSame($code, $M::regionFor($label),
            'every label in the table resolves through the lookup: ' . $label);
    }

    /* Two labels, one region — a localisation issue, not a second region. */
    $r->assertSame('MA-06', $M::regionFor('CASABLANCA SETTAT'), 'the current label');
    $r->assertSame('MA-06', $M::regionFor('GRAND CASABLANCA SETTAT'),
        'and the pre-2015 one, mapping to the SAME region');
    $r->assertSame(14, count($M::regionLabels()), 'fourteen labels');
    $r->assertSame(12, count($M::targetRegions()), 'twelve regions — the surplus is spelling');

    /* ── IDENTITY IS SPELLING-INSENSITIVE AND NOTHING MORE. ── */
    $r->assertSame($M::identity('TAOURIRT'), $M::identity('TAOURIRT '),
        'a trailing space is spelling');
    $r->assertSame($M::identity('OUJDA ANGAD'), $M::identity('OUJDA  ANGAD'),
        'a double space is spelling');
    $r->assertSame($M::identity('EL KELAA DES SRAGHNA'), $M::identity('EL KELÂA DES SRAGHNA'),
        'an accent is spelling');
    $r->assertSame($M::identity("M'diq Fnideq"), $M::identity('M\'diq-Fnideq'),
        'a hyphen is spelling');

    /* AND IT FOLDS NO FURTHER. Merging these would be a judgement. */
    $r->assert($M::identity('EL KELAA DES SRAGHNA') !== $M::identity('EL KELAA DES SRAGHNAS'),
        'singular and plural are NOT merged — that is a judgement, not a fold');
    $r->assert($M::identity('RABAT') !== $M::identity('RBAT'),
        'and a near miss is not merged either');
    $r->assert($M::identity('CASABLANCA') !== $M::identity('الدار البيضاء'),
        'NOR ARE TWO SCRIPTS — no transliteration, here or anywhere');

    /* The identity must agree with the normaliser the importer and resolver
       key on, or codes collide at import for names the resolver treats as
       one. */
    $N = \Twiza\Universe\Geography\Domain\GeoNormaliser::class;

    foreach (['M\'diq-Fnideq', 'EL KELÂA DES SRAGHNA', 'TAOURIRT ', "L'ORIENTAL",
        'Sidi   Slimane', 'الدار البيضاء'] as $sample) {
        $r->assertSame(strtoupper($N::normalise($sample)), $M::identity($sample),
            'identity() agrees with GeoNormaliser for ' . $sample);
    }

    /* ── ASSIGNED CODES: deterministic, and unmistakably TWIZA's. ── */
    $first = $M::provinceCode('MA-04', 'Kénitra');
    $r->assertSame($first, $M::provinceCode('MA-04', 'Kénitra'), 'a province code is deterministic');
    $r->assertSame($first, $M::provinceCode('MA-04', 'KENITRA '),
        'and depends on identity, not spelling — so a re-import creates no duplicate');
    $r->assert(strpos($first, 'TSP-') === 0, 'it is prefixed TSP, never an official-looking code');
    $r->assert($M::provinceCode('MA-04', 'Kénitra') !== $M::provinceCode('MA-03', 'Kénitra'),
        'the same name in two regions is two provinces');

    $city = $M::cityCode('MA-06', 'Casablanca', 'Bouskoura');
    $r->assert(strpos($city, 'TSC-') === 0, 'a city code is prefixed TSC');
    $r->assert($M::cityCode('MA-06', 'Casablanca', 'Bouskoura')
        !== $M::cityCode('MA-06', 'Nouaceur', 'Bouskoura'),
        'the same locality name under two provinces is two cities');

    $V = \Twiza\Universe\Geography\Domain\GeographyValidator::class;

    foreach ([$first, $city, $M::provinceCode('MA-01', "M'diq-Fnideq"),
        $M::cityCode('MA-08', 'Errachidia', 'Arhbalou Nkerdouss')] as $generated) {
        $r->assert((bool) preg_match($V::CODE_PATTERN, $generated),
            'the generated code passes the schema rule: ' . $generated);
        $r->assert(strlen($generated) <= 32, 'and fits the column: ' . $generated);
    }

    /* ── DISPLAY IS PRESENTATION, AND FEEDS NOTHING. ── */
    $r->assertSame('Casablanca', $M::displayName('CASABLANCA'), 'the source shouts; display does not');
    $r->assert($M::displayName('CASABLANCA') !== $M::identity('CASABLANCA'),
        'and display is never the identity');

    /* ── THE CLI IS A CLI, AND WRITES NO DATABASE. ── */
    $cli = strip_php_comments((string) file_get_contents(
        twiza_universe_dir() . '/cli/geography-transform-bam.php'));

    $r->assert(strpos($cli, "PHP_SAPI !== 'cli'") !== false, 'the transformer refuses the web');

    foreach (['->insert(', '->update(', '->delete(', 'INSERT INTO', 'UPDATE `', 'DELETE FROM'] as $write) {
        $r->assert(strpos($cli, $write) === false,
            'and issues no ' . trim($write) . ' — it writes CSV, nothing else');
    }

    foreach (['curl_', 'file_get_contents(\'http', 'fopen(\'http', 'fsockopen'] as $network) {
        $r->assert(strpos($cli, $network) === false,
            'and makes no network request (' . $network . ') — §5 forbids runtime scraping');
    }
});


$r->test('663. GEO-DATA-1B.1: the crosswalk, and the provenance it refuses to do without',
function (TestRunner $r) {
    $X = \Twiza\Universe\Geography\Infrastructure\Import\CityProvinceCrosswalk::class;
    $M = \Twiza\Universe\Geography\Infrastructure\Import\BamSourceMapping::class;

    $crosswalk = new $X();
    $r->assert($crosswalk->exists(), 'the crosswalk artefact is committed');

    $loaded = $crosswalk->load();
    $r->assertSame([], $loaded['errors'], 'and it loads with no errors');
    $r->assertSame(10, count($loaded['rows']), 'carrying the ten cities Source B cannot place');

    /* ── EVERY ROW TARGETS ONE OF THE GOVERNED TWELVE. ── */
    $governed = array_flip($M::targetRegions());

    foreach ($loaded['rows'] as $key => $row) {
        $r->assert(isset($governed[$row['twiza_region_code']]),
            $row['source_city_name'] . ' targets a governed region');
        $r->assert($row['canonical_parent'] !== '',
            $row['source_city_name'] . ' has a province or prefecture parent');
        $r->assert(in_array($row['area_type'], ['province', 'prefecture'], true),
            $row['source_city_name'] . ' says which of the two it is');
        $r->assertSame($X::STATUS_CONFIRMED, $row['mapping_status'],
            $row['source_city_name'] . ' is confirmed, not assumed');
    }

    /* ── ONE CITY, ONE PARENT — enforced by the loader, not by hope. ── */
    $r->assertSame(count($loaded['rows']), count(array_unique(array_keys($loaded['rows']))),
        'no source city key appears twice');

    /* ── PREFECTURE AND PROVINCE ARE BOTH REPRESENTED AND KEPT DISTINCT. ── */
    $types = array_count_values(array_column($loaded['rows'], 'area_type'));
    $r->assert(($types['prefecture'] ?? 0) > 0, 'prefecture seats are typed as prefectures');
    $r->assert(($types['province'] ?? 0) > 0, 'and cities inside provinces as provinces');
    $r->assertSame('prefecture', $loaded['rows'][$M::identity('RABAT')]['area_type'],
        'Rabat is a PREFECTURE, not a province invented to hold it');
    $r->assertSame('province', $loaded['rows'][$M::identity('TIFLET')]['area_type'],
        'while Tiflet sits inside the province of Khemisset');
    $r->assertSame('Khémisset', $loaded['rows'][$M::identity('TIFLET')]['canonical_parent'],
        'and names that province');

    /* ── SPELLING IS RECONCILED EXPLICITLY, NEVER BY A FOLD. ── */
    $mohammadia = $loaded['rows'][$M::identity('MOHAMMADIA')];
    $r->assertSame('MOHAMMADIA', $mohammadia['source_city_name'], 'Source B spells it MOHAMMADIA');
    $r->assertSame('Mohammedia', $mohammadia['canonical_city_name'], 'the authority spells it MOHAMMEDIA');
    $r->assert($M::identity('MOHAMMADIA') !== $M::identity('MOHAMMEDIA'),
        'AND THE TWO DO NOT FOLD TOGETHER — which is exactly why an explicit row is needed');

    $elJadida = $loaded['rows'][$M::identity('ELJADIDA')];
    $r->assertSame('El Jadida', $elJadida['canonical_city_name'], 'ELJADIDA reconciles to El Jadida');
    $r->assert($M::identity('ELJADIDA') !== $M::identity('EL JADIDA'),
        'and those do not fold together either — a space is not punctuation to insert');

    /* ── A CITY NOBODY SOURCED RESOLVES TO NOTHING. ── */
    foreach (['NOWHERE', 'RBAT', 'CASA', '', 'MARRAKECH'] as $absent) {
        $r->assertSame('', $crosswalk->regionFor($absent),
            'the crosswalk is silent about "' . $absent . '" rather than guessing');
    }

    $r->assertSame('MA-04', $crosswalk->regionFor('RABAT'), 'while a sourced city resolves');
    $r->assertSame('MA-04', $crosswalk->regionFor('rabat '),
        'and the lookup keys on identity, so spelling noise does not lose it');

    /* ── PROVENANCE IS NOT OPTIONAL, AND NOT ANY OLD STRING. ── */
    foreach ($loaded['rows'] as $row) {
        $r->assert($X::provenanceIsAcceptable($row['source_reference']),
            $row['source_city_name'] . ' cites an acceptable authority');
        $r->assert($row['corroboration'] !== '',
            $row['source_city_name'] . ' records a second, independent agreement');
    }

    foreach (['', '   ', 'manually mapped', 'manual', 'assumed', 'inferred',
        'Wikipedia', 'from a GitHub repo', 'cybo.com', 'postcodebase'] as $bad) {
        $r->assert(!$X::provenanceIsAcceptable($bad),
            'a citation of "' . $bad . '" is REFUSED');
    }

    foreach (['HCP Direction Régionale Souss-Massa',
        'décret n° 2-15-40 du 20 février 2015', 'data.gov.ma administrative dataset',
        'Bulletin Officiel n° 6340'] as $good) {
        $r->assert($X::provenanceIsAcceptable($good), 'while "' . $good . '" is accepted');
    }

    /* ── LAUNDERING.
          ┌────────────────────────────────────────────────────────────┐
          │  WRITTEN BECAUSE A MUTATION SURVIVED.                       │
          └────────────────────────────────────────────────────────────┘
          Deleting the exclusion list changed nothing for `Wikipedia` or
          `manually mapped`, because the acceptance whitelist already refuses
          anything that names no authority. The exclusion list earns its place
          only against a citation that names BOTH — "HCP figures, via
          Wikipedia" — which is precisely how an excluded source gets in
          wearing an authority's name. ── */
    foreach ([
        'HCP figures via Wikipedia',
        'décret n° 2-15-40, transcribed from a GitHub repo',
        'data.gov.ma dataset as republished by cybo.com',
        'HCP — manually mapped by me',
        'Bulletin Officiel, inferred',
    ] as $laundered) {
        $r->assert(!$X::provenanceIsAcceptable($laundered),
            'an authority quoted THROUGH an excluded source is still refused: "' . $laundered . '"');
    }

    /* ── ROW ORDER DOES NOT CHANGE THE RESULT. ── */
    $first = $crosswalk->load();
    $second = $crosswalk->load();
    $r->assertSame(array_keys($first['rows']), array_keys($second['rows']),
        'loading twice gives the same keys in the same order');
    $r->assertSame($first['rows'], $second['rows'], 'and the same rows');

    /* ── REMOVING THE CROSSWALK COSTS COVERAGE. The point of the artefact. ── */
    $missing = new $X('/nonexistent/crosswalk.csv');
    $absent = $missing->load();
    $r->assertSame([], $absent['rows'], 'without the file there are no mappings');
    $r->assert($absent['errors'] !== [], 'and its absence is reported, not silently tolerated');
    $r->assertSame('', $missing->regionFor('RABAT'),
        'so Rabat resolves to nothing — which is the 23.6%-vs-80.9% difference');

    /* ── ERRACHIDIA: RECORDED, INERT, AND SEPARATE. ── */
    /* ┌──────────────────────────────────────────────────────────────────┐
       │  RESTATED AT GEO-DATA-1C. D4 WAS ANSWERED.                       │
       └──────────────────────────────────────────────────────────────────┘

       These two assertions pinned "still a proposal" and "not applied", which
       was the accepted invariant until the owner approved D4. The invariant
       that MATTERS is not that the correction is inert — it is that it can
       never become a generic "majority wins" rule. That is what is asserted
       now, and it is a stronger claim than the one it replaces. */
    $correction = $X::proposedErrachidiaCorrection();
    $r->assertSame('MA-08', $correction['twiza_region_code'], 'the correction names Drâa-Tafilalet');
    $r->assertSame('approved_d4_geo_data_1c', $correction['status'],
        'and records the approval that made it applicable');
    $r->assert(isset($correction['approved']) && $correction['approved'] !== '',
        'naming when and by which decision');
    $r->assert(strpos($correction['provenance'], '2-15-40') !== false,
        'citing the decree that fixed the regions');
    $r->assert(strpos($correction['provenance'], 'HCP') !== false, 'and HCP');
    $r->assert(strpos($correction['corroboration'], 'MEKNES') !== false,
        'with the pre-2015 label that identifies it as relabelling residue');
    $r->assert($X::errachidiaCorrectionApplies(), 'and it is now applied');

    /* ── AND IT IS STILL NOT A MAJORITY RULE. ──
       The policy did not change its mind: a 45-to-1 split still settles
       nothing. What changed is that a person decided, for one source and one
       province, with the evidence recorded. */
    $P = \Twiza\Universe\Geography\Infrastructure\Import\CompositeSourcePolicy::class;
    $r->assertSame('', $P::settleProvinceContradiction(['MA-08' => 45, 'MA-03' => 1]),
        'a 45-to-1 split STILL settles nothing by itself');

    $r->assert($X::appliesTo($P::SOURCE_LOCALITIES, 'ERRACHIDIA'),
        'the correction applies to Source A / Errachidia');
    $r->assert($X::appliesTo($P::SOURCE_LOCALITIES, 'errachidia '),
        'keyed on identity, so spelling noise does not lose it');
    $r->assert(!$X::appliesTo($P::SOURCE_QUARTIERS, 'ERRACHIDIA'),
        'AND NOT TO ANOTHER SOURCE');
    $r->assert(!$X::appliesTo($P::SOURCE_LOCALITIES, 'TAOURIRT'),
        'NOR TO ANOTHER PROVINCE — it is one row, not a mechanism');
    $r->assertSame('MA-08', $X::correctedRegionFor($P::SOURCE_LOCALITIES, 'ERRACHIDIA'),
        'and it yields exactly the approved region');
    $r->assertSame('', $X::correctedRegionFor($P::SOURCE_LOCALITIES, 'BERKANE'),
        'while any other contradicted province would still be refused');

    $r->assert(!isset($loaded['rows'][\Twiza\Universe\Geography\Infrastructure\Import\BamSourceMapping::identity('ERRACHIDIA')]),
        'the correction is NOT smuggled into the crosswalk — it is a different kind of claim');

    /* The transformer must not consult it either. */
    $transformer = strip_php_comments((string) file_get_contents(
        twiza_universe_dir() . '/cli/geography-transform-bam.php'));
    $r->assert(strpos($transformer, 'errachidiaCorrectionApplies') === false
        && strpos($transformer, 'proposedErrachidiaCorrection') === false,
        'and no transform reads it');

    /* ── THE LOADER'S REFUSALS, DRIVEN WITH REAL BAD FILES.
          ┌────────────────────────────────────────────────────────────┐
          │  WRITTEN BECAUSE FOUR MUTATIONS SURVIVED.                   │
          └────────────────────────────────────────────────────────────┘
          Every gate below was unreachable from the suite: the committed
          artefact is clean, so asserting the DATA is good says nothing about
          what happens when it is not. Deleting the status check, the conflict
          check, the governed-region check and the excluded-provenance check
          all passed the entire suite. ── */
    $temp = sys_get_temp_dir() . '/geo-crosswalk-' . getmypid();
    @mkdir($temp, 0700, true);

    $header = implode(',', $X::COLUMNS);

    $writeCrosswalk = static function (string $path, array $dataRows) use ($header): void {
        file_put_contents($path, $header . "\n" . implode("\n", $dataRows) . "\n");
    };

    $sound = 'RABAT,Rabat,Rabat,prefecture,Rabat-Salé-Kénitra,MA-04,'
        . 'HCP Direction Régionale Rabat-Salé-Kénitra,2015-02-20,BAM agency register,confirmed';

    $loadWith = static function (array $dataRows) use ($temp, $writeCrosswalk, $X) {
        $path = $temp . '/case.csv';
        $writeCrosswalk($path, $dataRows);

        return (new $X($path))->load();
    };

    $control = $loadWith([$sound]);
    $r->assertSame(1, count($control['rows']), 'the control row loads');
    $r->assertSame([], $control['errors'], 'with no errors');

    /* An unknown status is not "confirmed by default". */
    $unknownStatus = $loadWith([str_replace(',confirmed', ',probably', $sound)]);
    $r->assertSame(0, count($unknownStatus['rows']), 'an unknown status is REFUSED');
    $r->assert(strpos(implode(' ', $unknownStatus['errors']), 'status_unknown') !== false,
        'and named as unknown');

    /* A row the sources disagreed about is recorded and NOT mapped. */
    $conflict = $loadWith([str_replace(',confirmed', ',conflict', $sound)]);
    $r->assertSame(0, count($conflict['rows']), 'a CONFLICT row is not mapped');
    $r->assert(strpos(implode(' ', $conflict['errors']), 'conflict_not_mapped') !== false,
        'and says so rather than disappearing');

    /* A thirteenth region cannot arrive through the file. */
    $ungoverned = $loadWith([str_replace(',MA-04,', ',MA-13,', $sound)]);
    $r->assertSame(0, count($ungoverned['rows']), 'an ungoverned region code is REFUSED');
    $r->assert(strpos(implode(' ', $ungoverned['errors']), 'region_not_governed') !== false,
        'because nothing external supplies a region');

    /* Excluded provenance is refused at load, not only by the helper. */
    foreach (['manually mapped', 'Wikipedia', 'a GitHub repo', ''] as $badSource) {
        $bad = $loadWith([str_replace(',HCP Direction Régionale Rabat-Salé-Kénitra,',
            ',' . $badSource . ',', $sound)]);
        $r->assertSame(0, count($bad['rows']),
            'a row sourced "' . ($badSource === '' ? '(empty)' : $badSource) . '" is REFUSED at load');
        $r->assert(strpos(implode(' ', $bad['errors']), 'provenance_unacceptable') !== false,
            'and the reason names the provenance');
    }

    /* A missing parent, an invalid area type, a duplicate city. */
    $noParent = $loadWith([str_replace(',Rabat,prefecture,', ',,prefecture,', $sound)]);
    $r->assertSame(0, count($noParent['rows']), 'a row with no parent is REFUSED');

    $badType = $loadWith([str_replace(',prefecture,', ',commune,', $sound)]);
    $r->assertSame(0, count($badType['rows']), 'an area type outside province/prefecture is REFUSED');

    $duplicate = $loadWith([$sound, str_replace(',MA-04,', ',MA-06,', $sound)]);
    $r->assertSame(0, count($duplicate['rows']),
        'a city claimed twice keeps NEITHER row — a second row is a contradiction, not an update');
    $r->assert(strpos(implode(' ', $duplicate['errors']), 'duplicate_source_city') !== false,
        'and the duplication is reported');

    /* A wrong header is refused whole. */
    file_put_contents($temp . '/bad-header.csv', "city,region\nRabat,MA-04\n");
    $badHeader = (new $X($temp . '/bad-header.csv'))->load();
    $r->assertSame(0, count($badHeader['rows']), 'a file with the wrong columns is refused whole');
    $r->assert(strpos(implode(' ', $badHeader['errors']), 'header_mismatch') !== false,
        'before a single row is read');

    foreach (glob($temp . '/*') ?: [] as $file) {
        @unlink($file);
    }

    @rmdir($temp);

    /* ── THE ARTEFACT AND THE LOADER ARE PURE OF I/O BEYOND THE FILE. ── */
    $code = strip_php_comments((string) file_get_contents(
        twiza_universe_dir() . '/src/Geography/Infrastructure/Import/CityProvinceCrosswalk.php'));

    foreach (['Db::', '->insert(', '->update(', '->delete(', 'curl_', 'Configuration::'] as $forbidden) {
        $r->assert(strpos($code, $forbidden) === false,
            'the crosswalk performs no ' . $forbidden);
    }
});


$r->test('848. The region adjacency map is structurally sound',
function (TestRunner $r) {
    $A = \Twiza\Universe\Geography\Domain\RegionAdjacency::class;

    $r->assertSame(12, count($A::borders()), 'all twelve regions are present');
    $r->assertSame([], $A::asymmetricBorders(),
        'every border is admitted by both sides — the commonest typo here');
    $r->assertSame([], $A::malformedEntries(),
        'no region borders itself, duplicates an edge, or names a region that does not exist');
    $r->assert($A::isConnected(),
        'the country is one connected whole, so no region silently returns UNKNOWN');

    /* Region ids must line up with ISO 3166-2:MA, which is what the geography
       table stores. If they ever drift, every distance is quietly wrong. */
    foreach (array_keys($A::borders()) as $id) {
        $r->assert($id >= 1 && $id <= 12, 'region id ' . $id . ' is within MA-01..MA-12');
    }
});


$r->test('849. Distance is symmetric, reflexive and honest about the unknown',
function (TestRunner $r) {
    $A = \Twiza\Universe\Geography\Domain\RegionAdjacency::class;

    $r->assertSame($A::SAME, $A::distance(6, 6), 'a region is zero borders from itself');

    /* Symmetry over every pair, not a sample: the map is small enough to
       check exhaustively, so there is no reason to check it partially. */
    foreach (array_keys($A::borders()) as $a) {
        foreach (array_keys($A::borders()) as $b) {
            $r->assertSame($A::distance($a, $b), $A::distance($b, $a),
                'distance ' . $a . '↔' . $b . ' reads the same in both directions');
        }
    }

    /* UNKNOWN is null and never a large number. A caller that received 999
       would sort it as "very far" rather than "not comparable", which is the
       same defect FeatureValue exists to prevent elsewhere in the module. */
    $r->assertSame($A::UNKNOWN, $A::distance(null, 6), 'an unknown side yields UNKNOWN');
    $r->assertSame($A::UNKNOWN, $A::distance(6, null), 'in either position');
    $r->assertSame($A::UNKNOWN, $A::distance(6, 99), 'and so does a region that does not exist');
    $r->assertSame(null, $A::UNKNOWN, 'UNKNOWN is null, never a sentinel integer');
});


$r->test('850. Nearness is ordered, complete and reproducible',
function (TestRunner $r) {
    $A = \Twiza\Universe\Geography\Domain\RegionAdjacency::class;

    /* From Casablanca-Settat, where the only real cooperative sits. */
    $near = $A::nearestTo(6);

    $r->assertSame(12, count($near), 'every region is reachable from Casablanca-Settat');
    $r->assertSame(6, array_key_first($near), 'and the nearest region is its own');
    $r->assertSame(0, $near[6], 'at zero borders');

    /* Monotonic: the list never gets nearer as it goes on. */
    $previous = -1;
    foreach ($near as $id => $d) {
        $r->assert($d >= $previous, 'region ' . $id . ' is not nearer than the one before it');
        $previous = $d;
    }

    /* The three regions that share a border with Casablanca-Settat. */
    foreach ([4, 5, 7] as $neighbour) {
        $r->assert($A::areAdjacent(6, $neighbour), 'region ' . $neighbour . ' borders Casablanca-Settat');
        $r->assertSame(1, $near[$neighbour], 'and is exactly one border away');
    }

    $r->assert(!$A::areAdjacent(6, 12), 'while Dakhla-Oued Ed-Dahab does not');

    /* Reproducible: the same question twice gives the same sequence, because
       an allocation decision has to be explainable after the fact. */
    $r->assertSame(json_encode($near), json_encode($A::nearestTo(6)), 'asked twice, answered identically');
    $r->assertSame([], $A::nearestTo(null), 'and an unknown region ranks nothing');
});


$r->test('851. Sourced geography carries WHO said so, not just a boolean',
function (TestRunner $r) {
    $A = \Twiza\Universe\Geography\Domain\RegionAdjacency::class;

    /* The map shipped inert on 2026-08-23 and was confirmed by the owner the
       same day. What is asserted here is not that the borders are RIGHT —
       no test can establish that — but that the claim has an author and a
       date, so a future reader can weigh it instead of inheriting it. */
    $r->assert($A::isSourced(), 'the adjacency has been confirmed');
    $r->assert(defined($A . '::SOURCE'), 'and the confirmation names its author');
    $r->assert(strlen(trim($A::SOURCE)) > 30,
        'with enough detail to be checked again: ' . $A::SOURCE);
    $r->assert(preg_match('/\d{4}-\d{2}-\d{2}/', $A::SOURCE) === 1,
        'including a date, because a territorial division can change');

    /* A sourced map must not still be calling itself unsourced. */
    $r->assert(strpos($A::VERSION, 'UNSOURCED') === false,
        'the version no longer carries the warning');
    $r->assertSame('geo2-region-adjacency-1.0.0', $A::VERSION,
        'and the version moved when the meaning did');

    /* ┌──────────────────────────────────────────────────────────────────┐
       │  WHAT THIS TEST DOES NOT PROVE, STATED SO NOBODY INFERS IT.      │
       │                                                                  │
       │  The structural checks in test 848 catch a mistyped border. They │
       │  cannot catch a border that is wrong on the ground. A green      │
       │  suite is not independent evidence about Moroccan geography —    │
       │  the SOURCE constant is the only evidence, and it is a human     │
       │  claim.                                                          │
       └──────────────────────────────────────────────────────────────────┘ */
    $r->assertSame([], $A::asymmetricBorders(), 'the structure still holds after activation');
    $r->assert($A::isConnected(), 'and the country is still one whole');
});


$r->test('1038. The univers are entities with pages of their own; the univers categories send on to them (ADR-331 step 2)', function (TestRunner $r) {
    $u = twiza_universe_dir();
    $S = \Twiza\Universe\Universe\Domain\Scope::class;

    /* ── a scope is a set of places; containment is ancestry ── */
    $azilal = ['city:900', 'province:98', 'region:5', 'country:0'];
    $r->assertSame('country:0', $S::key($S::COUNTRY, 42), 'the country is one place, whatever id is passed');
    $r->assert($S::holds(['province:98'], $azilal), 'a city is in the scope of its province');
    $r->assert($S::holds(['country:0'], $azilal), 'everything is in « Maroc »');
    $r->assert(!$S::holds(['province:131'], $azilal), 'and not in another province');
    $r->assert($S::inside(['country:0'], ['province:105' => ['province:105', 'region:2', 'country:0'],
        'province:166' => ['province:166', 'region:2', 'country:0']]), 'a two-province univers lies inside « Maroc »');
    $r->assert(!$S::inside(['province:105'], ['province:105' => ['province:105', 'region:2', 'country:0'],
        'province:166' => ['province:166', 'region:2', 'country:0']]), 'but not inside one of its own two provinces');
    $r->assert(!$S::inside(['country:0'], []), 'an empty scope is inside nothing');
    $r->assert(!$S::isLevel('douar') && $S::isLevel($S::LOCALITY), 'a douar is a locality, not a level');

    /* ── the tables, never dropped ── */
    $sql = (string) file_get_contents($u . '/sql/install.sql');
    foreach (['ts_universe', 'ts_universe_lang', 'ts_universe_place', 'ts_universe_category', 'ts_universe_product'] as $t) {
        $r->assert(strpos($sql, 'CREATE TABLE IF NOT EXISTS `PREFIX_' . $t . '`') !== false, $t . ' is created only if absent');
    }

    /* ── the addresses ── */
    $main = strip_php_comments((string) file_get_contents($u . '/twizauniverse.php'));
    $r->assert(strpos($main, "public const HOOKS = ['moduleRoutes', 'actionDispatcher', 'actionTwizaKeywordSources'];") !== false,
        'the module hooks the routes and the dispatcher (and, since 1.9.0, answers twizakeywords)');
    $r->assert(preg_match("/MODULE_VERSION = '([0-9.]+)'/", $main, $v) === 1 && version_compare($v[1], '1.2.0', '>=')
        && is_file($u . '/upgrade/upgrade-1.2.0.php'),
        '1.2.0 registers them on an installed shop');
    $r->assert(strpos($main, "'rule' => 'univers'") !== false && strpos($main, "'rule' => 'univers/{rewrite}'") !== false,
        '/univers and /univers/{rewrite}');
    $r->assert(strpos($main, "'controller_class'] ?? '') !== 'CategoryController'") !== false
        && strpos($main, "'HTTP/1.1 301 Moved Permanently'") !== false,
        'an old univers category answers 301, before its controller runs');

    /* ── one univers ── */
    $page = strip_php_comments((string) file_get_contents($u . '/controllers/front/universe.php'));
    $r->assert(strpos($page, 'extends ProductListingFrontController') !== false, 'a univers lists its products as the shop does');
    $r->assert(strpos($page, "\$this->module = Module::getInstanceByName('twizauniverse');") !== false,
        'a listing is not a module controller: it fetches its module itself');
    $r->assert(strpos($page, 'php_self') === false,
        'and sets no php_self — the canonical redirect would build its link without the rewrite and throw (500)');
    $r->assert(strpos($page, "header('HTTP/1.1 404 Not Found');") !== false && strpos($page, "Tools::redirect('index.php?controller=404')") === false,
        'an unknown univers answers 404 where it was asked');
    $r->assert(strpos($page, "(int) \$row['is_root'] === 1") !== false, '« Maroc » is the Marketplace for now');
    foreach (['maker', 'cooperative', 'partner'] as $who) {
        $r->assert(stripos((string) preg_replace('/\{\*.*?\*\}/s', '', (string) file_get_contents($u . '/views/templates/front/universe.tpl')), $who) === false,
            'the univers page names no ' . $who);
    }

    /* ── the readers ask the module ── */
    foreach (['twizatags/src/Application/MarketplaceShowcase.php', 'twizasolidarity/twizasolidarity.php',
              'twizasolidarity/src/Application/Directory/PublicFiguresService.php'] as $reader) {
        $r->assert(strpos((string) file_get_contents(_PS_MODULE_DIR_ . $reader), 'UniverseDirectory') !== false,
            $reader . ' reads the univers from twizauniverse');
    }

    /* ── the redirects, as applied ── */
    $script = (string) file_get_contents($u . '/bin/univers-redirects.php');
    $r->assert(strpos($script, '--rollback') !== false && strpos($script, "'redirects_before'") !== false
        && strpos($script, "'menu' => \$menu") !== false, 'the redirects are applied with a ledger and can be undone');

    /* ── French and Arabic ── */
    $missing = [];
    $tpl = '';
    foreach (glob($u . '/views/templates/front/*.tpl') as $f) { $tpl .= file_get_contents($f); }
    preg_match_all("/l s='([^']*)' d='Modules\\.Twizauniverse\\.Shop'/", $tpl, $m);
    preg_match_all("/tShop\\('([^']*)'/", (string) file_get_contents($u . '/controllers/front/universe.php')
        . file_get_contents($u . '/controllers/front/universes.php'), $m2);
    $strings = array_unique(array_merge($m[1], $m2[1]));
    $r->assert(count($strings) >= 10, 'the visitor\'s strings are found');
    foreach (['fr-FR', 'ar-SA'] as $loc) {
        $xlf = (string) file_get_contents($u . '/translations/' . $loc . '/ModulesTwizauniverseShop.' . $loc . '.xlf');
        foreach ($strings as $s) {
            if (strpos($xlf, 'id="' . sha1($s) . '"') === false) { $missing[] = $loc . ': ' . $s; }
        }
    }
    $r->assertSame([], $missing, 'the univers pages speak French and Arabic');
    $ar = (string) file_get_contents($u . '/translations/ar-SA/ModulesTwizauniverseShop.ar-SA.xlf');
    $r->assert(strpos($ar, '<target>عدد الإبداعات: %count%</target>') !== false, 'the Arabic count never puts the number before the noun');

    $r->assert(strpos((string) file_get_contents(twiza_decisions_md()), 'Step 2 done — 2026-10-05') !== false,
        'DECISIONS.md records step 2');
});


$r->test('1039. The univers screen: the rules a save obeys, the story it cleans, the root it protects (ADR-331 step 2c)', function (TestRunner $r) {
    $u = twiza_universe_dir();
    $R = \Twiza\Universe\Universe\Domain\UniverseRules::class;
    $H = \Twiza\Universe\Universe\Domain\StoryHtml::class;
    $S = \Twiza\Universe\Universe\Domain\Scope::class;

    /* ── codes and addresses ── */
    foreach (['cuivre-de-fes', 'maroc', 'tapis-d-azilal', 'a1'] as $ok) {
        $r->assert($R::isValidCode($ok), $ok . ' is a code');
    }
    foreach (['Maroc', 'a', 'cuivre--fes', '-fes', 'fès', 'cuivre_fes', str_repeat('a', 49)] as $bad) {
        $r->assert(!$R::isValidCode($bad), json_encode($bad) . ' is not a code');
    }
    $r->assert($R::isValidRewrite('tapis_d-azilal') && !$R::isValidRewrite('sonde-2c-fès') && !$R::isValidRewrite('مسبار'),
        'an address is what the route admits: no accent, no Arabic');
    $r->assertSame(['tagline'], $R::tooLong(['name' => 'x', 'tagline' => str_repeat('é', 256)]), 'lengths are counted in characters, against the column');

    /* ── the scope a save writes ── */
    $r->assertSame([['level' => 'country', 'id_place' => 0]], $R::scopeToSave(true, [['level' => 'province', 'id_place' => 9]]),
        'the root keeps the whole country, whatever is posted');
    $r->assertSame([['level' => 'province', 'id_place' => 9]],
        $R::scopeToSave(false, [['level' => 'province', 'id_place' => 9], ['level' => 'province', 'id_place' => 9],
            ['level' => 'douar', 'id_place' => 3], ['level' => 'city', 'id_place' => 0]]),
        'duplicates, unknown levels and empty places are dropped');
    $r->assert(!$R::mayDeactivate(true) && $R::mayDeactivate(false), '« Maroc » is never switched off');
    $r->assert(!$R::mayDelete(1, true, []), 'nor deleted');
    $r->assert(!$R::mayDelete(4, false, ['197' => 4]) && $R::mayDelete(8, false, ['197' => 4]),
        'a univers an old address leads to is not deleted; another is');
    $r->assertSame(['city:1909'], $S::redundant([
        'city:1909' => ['city:1909', 'province:129', 'region:4', 'country:0'],
        'province:129' => ['province:129', 'region:4', 'country:0'],
        'region:5' => ['region:5', 'country:0']]), 'a city beside its own province is marked as already covered');

    /* ── the story ── */
    $dirty = '<p class="MsoNormal" style="x"><span lang=FR>Les <b onclick="a()">tisserandes</b></span></p><script>alert(1)</script>'
        . '<a href="javascript:alert(1)">x</a><a href="https://ex.ma" target="_blank">ok</a><a href="//evil">e</a>'
        . '<img src=x onerror=alert(1)><iframe src=x></iframe><style>p{}</style>';
    $clean = $H::clean($dirty);
    $r->assertSame('<p>Les <b>tisserandes</b></p>x<a href="https://ex.ma" rel="noopener">ok</a>e', $clean, 'Word, scripts, frames and unsafe links do not survive');
    foreach (['script', 'onclick', 'onerror', 'style', 'iframe', 'javascript:', '<img', 'class='] as $gone) {
        $r->assert(stripos($clean, $gone) === false, $gone . ' is removed from a story');
    }
    $r->assertSame("<p>Un<br>\ndeux</p>\n<p>Trois &lt;3</p>", $H::clean("Un\ndeux\n\nTrois <3"), 'plain text: blank lines are paragraphs, and a « < » is text');
    $r->assertSame('', $H::clean("  \n "), 'an empty story stays empty');

    /* ── the screen ── */
    $ctl = strip_php_comments((string) file_get_contents($u . '/controllers/admin/AdminTwizaUniverseController.php'));
    $r->assert(strpos($ctl, "\$_SERVER['REQUEST_METHOD'] !== 'POST'") !== false && strpos($ctl, '$this->access($right)') !== false,
        'every write is POST and permission-checked');
    $r->assert(strpos($ctl, "\$right = \$action === 'submitTsUniverseDelete' ? 'delete'") !== false
        && strpos($ctl, "(string) Tools::getValue('confirm_delete') !== '1'") !== false, 'a deletion needs the delete right and a confirmation');
    $r->assert(strpos($ctl, 'PrestaShopLogger::addLog(') !== false && strpos($ctl, '$this->redirect_after') !== false,
        'every write is logged and answered by a redirect');
    $r->assert(strpos($ctl, 'StoryHtml::clean(') !== false, 'the story is cleaned on save');
    $r->assert(strpos($ctl, "(string) \$row['source'] !== 'manual'") !== false, 'a product the rule added is not removed by hand');
    $r->assert(strpos($ctl, 'Tools::replaceAccentedChars(') !== false && strpos($ctl, "&& \$idLang === \$this->defaultLangId") !== false,
        'an address is made from the default name without accents; another language takes the default one');
    $r->assert(preg_match('/function process(Save|Delete|Add|Update|Status)\(/', $ctl) !== 1,
        'no method reuses one of AdminController\'s public process*() names (a fatal error at load)');
    $r->assert(strpos($ctl, 'self::DONE[$done]') !== false, 'a confirmation in the URL is only ever a known key');
    $store = (string) file_get_contents($u . '/src/Universe/Infrastructure/HeroImageStore.php');
    $r->assert(strpos($store, "_PS_IMG_DIR_ . 'twizauniverse/'") !== false && strpos($store, 'getimagesize(') !== false
        && strpos($store, 'move_uploaded_file(') !== false, 'photos go to img/twizauniverse/, checked by their content');
    $main = (string) file_get_contents($u . '/twizauniverse.php');
    $r->assert(strpos($main, "public const UNIVERSE_TAB_CLASS = 'AdminTwizaUniverse';") !== false
        && strpos($main, '$this->inheritAccess(self::GEOGRAPHY_TAB_CLASS, self::UNIVERSE_TAB_CLASS);') !== false
        && is_file($u . '/upgrade/upgrade-1.3.0.php'), 'the screen is installed beside the geography one, with its rights (1.3.0)');
    $dir = (string) file_get_contents($u . '/src/Universe/Application/UniverseDirectory.php');
    $r->assert(strpos($dir, "(int) \$row['is_root'] === 1 || (int) \$row['products'] < 1 ? 0 : 1") !== false,
        'the public count is the univers a visitor can open: not the empty ones');

    /* ── French and Arabic ── */
    $tpl = (string) file_get_contents($u . '/views/templates/admin/universe.tpl');
    preg_match_all("/l s='([^']*)' d='Modules\\.Twizauniverse\\.Admin'/", $tpl, $m);
    preg_match_all("/->t\\('([^']*)'/", $ctl, $m2);
    preg_match_all("/=> '([A-Z][^']*\\.)'/", $ctl, $m3);
    preg_match_all("/return '([A-Z][^']*)'/", $store, $m4);
    $strings = array_unique(array_merge($m[1], $m2[1], $m3[1], $m4[1]));
    $r->assert(count($strings) >= 80, 'the screen\'s strings are found');
    $missing = [];
    foreach (['fr-FR', 'ar-SA'] as $loc) {
        $xlf = (string) file_get_contents($u . '/translations/' . $loc . '/ModulesTwizauniverseAdmin.' . $loc . '.xlf');
        foreach ($strings as $s) {
            if (strpos($xlf, 'id="' . sha1($s) . '"') === false) { $missing[] = $loc . ': ' . $s; }
        }
    }
    $r->assertSame([], $missing, 'the univers screen speaks French and Arabic');

    $r->assert(strpos((string) file_get_contents(twiza_decisions_md()), 'Step 2c done — 2026-10-05') !== false,
        'DECISIONS.md records step 2c');
});


$r->test('1041. A univers admits product types beside its categories: category OR type (ADR-331 step 3, owner\'s option 1)', function (TestRunner $r) {
    $u = twiza_universe_dir();
    $Q = \Twiza\Universe\Universe\Infrastructure\MembershipRuleQuery::class;

    $r->assertSame('', $Q::productCondition([], []), 'neither a category nor a type: no product');
    $both = $Q::productCondition([134], [144, 145]);
    $r->assert(strpos($both, 'category_product') !== false && strpos($both, '`id_feature_value` IN (144, 145)') !== false
        && strpos($both, ') OR EXISTS (') !== false, 'a category OR a type');
    $types = $Q::productCondition([], [144]);
    $r->assert(strpos($types, 'category_product') === false && strpos($types, 'IN (144)') !== false, 'types alone are enough');
    $r->assert(strpos($Q::productCondition([0, -3], [0]), 'IN') === false && $Q::productCondition([0], [0]) === '', 'empty ids are dropped');
    $rule = strip_php_comments((string) file_get_contents($u . '/src/Universe/Infrastructure/MembershipRuleQuery.php'));
    $r->assert(strpos($rule, "if (\$places === [] || \$what === '')") !== false, 'the geographic condition still stands with it');

    $engine = (string) file_get_contents($u . '/src/Universe/Application/MembershipEngine.php');
    $r->assert(strpos($engine, '$this->rule->find($places, $categories, $types)') !== false, 'the engine passes the types');
    $sql = (string) file_get_contents($u . '/sql/install.sql');
    $r->assert(strpos($sql, 'CREATE TABLE IF NOT EXISTS `PREFIX_ts_universe_feature`') !== false && is_file($u . '/upgrade/upgrade-1.5.0.php'),
        'ts_universe_feature, created only if absent (1.5.0)');
    $repo = (string) file_get_contents($u . '/src/Universe/Infrastructure/UniverseRepository.php');
    $r->assert(strpos($repo, "'ts_universe_exclusion', 'ts_universe_feature', 'ts_universe_category'") !== false, 'deleting a univers deletes its types');

    $script = (string) file_get_contents($u . '/bin/univers-types.php');
    $r->assert(strpos($script, "'tapis-d-azilal' => ['types' => [['Type', 'Zerbia']], 'drop' => [134]]") !== false,
        '« Tapis d’Azilal » admits Zerbia alone, not « Univers du Tapis » — where a boucherouite sits');
    $r->assert(strpos($script, "'cuivre-de-fes' => ['types' => [['Matière', 'Cuivre']], 'drop' => []]") !== false, '« Cuivre de Fès » keeps its category and admits copper');
    $r->assert(strpos($script, "fl.`name` = \\'' . pSQL(\$feature)") !== false && strpos($script, '--rollback') !== false,
        'types are found by name, never by id, and the change can be undone');
    $r->assert(stripos(strip_php_comments($script), 'ts_universe_product') === false, 'the script changes what univers admit, never who is in them');

    $ctl = strip_php_comments((string) file_get_contents($u . '/controllers/admin/AdminTwizaUniverseController.php'));
    $r->assert(strpos($ctl, "'ready' => \$plan['places'] > 0 && (\$plan['categories'] > 0 || \$plan['types'] > 0)") !== false,
        'the screen calls a univers ready with a scope and a category or a type');
    $r->assert(substr_count($ctl, '$this->followRule($id);') === 4, 'a change of types is followed by the rule too');

    $tpl = (string) file_get_contents($u . '/views/templates/admin/universe.tpl');
    preg_match_all("/l s='([^']*)' d='Modules\\.Twizauniverse\\.Admin'/", $tpl, $m);
    preg_match_all("/->t\\('([^']*)'/", $ctl, $m2);
    preg_match_all("/=> '([A-Z][^']*\\.)'/", $ctl, $m3);
    $missing = [];
    foreach (['fr-FR', 'ar-SA'] as $loc) {
        $xlf = (string) file_get_contents($u . '/translations/' . $loc . '/ModulesTwizauniverseAdmin.' . $loc . '.xlf');
        foreach (array_unique(array_merge($m[1], $m2[1], $m3[1])) as $s) {
            if (strpos($xlf, 'id="' . sha1($s) . '"') === false) { $missing[] = $loc . ': ' . $s; }
        }
    }
    $r->assertSame([], $missing, 'the whole univers screen speaks French and Arabic');

    $r->assert(strpos((string) file_get_contents(twiza_decisions_md()), 'Option 1 done — 2026-10-05') !== false,
        'DECISIONS.md records the owner\'s option 1');
});


$r->test('1042. The « Univers » filter mirrors the univers: the « Origine » values follow membership (ADR-331 step 3b)', function (TestRunner $r) {
    $u = twiza_universe_dir();
    $O = \Twiza\Universe\Universe\Domain\OriginPlan::class;

    $p = $O::of([1, 2, 3], [2, 3, 9], true);
    $r->assertSame([1], $p->add, 'a member without the value gets it');
    $r->assertSame([9], $p->remove, 'a product carrying it without being a member loses it');
    $r->assertSame([2, 9], $O::of([], [2, 9], false)->remove, 'a closed univers is in no filter');
    $r->assert($O::of([4], [4], true)->isEmpty(), 'equal is nothing to do');

    $sync = strip_php_comments((string) file_get_contents($u . '/src/Universe/Infrastructure/OriginSync.php'));
    $r->assert(strpos($sync, "AND `id_feature_value` = ' . \$value") !== false && strpos($sync, "Configuration::get(self::CFG_FEATURE)") !== false,
        'only the value mapped to a univers is touched, on the feature named by configuration');
    $r->assert(strpos($sync, "(int) \$u['is_root'] === 1") !== false, '« Maroc » has no value');
    $r->assert(strpos($sync, "'needs_value' => \$value < 1 && \$open && \$members !== []") !== false,
        'a univers gets its value when it is open and has a first member');
    $r->assert(strpos($sync, 'self::invalidateFacets();') !== false && strpos($sync, 'START TRANSACTION') === false,
        'the filter cache is dropped after a change, never inside a transaction');

    $engine = strip_php_comments((string) file_get_contents($u . '/src/Universe/Application/MembershipEngine.php'));
    $r->assert(substr_count($engine, '(new OriginSync())->sync();') === 3, 'the filter follows a run, the hourly repair and an undo');
    $ctl = strip_php_comments((string) file_get_contents($u . '/controllers/admin/AdminTwizaUniverseController.php'));
    $r->assert(strpos($ctl, '(new OriginSync())->sync();') !== false && strpos($ctl, '(new OriginSync())->release($id);') < strpos($ctl, '$this->repository->purge($id);'),
        'every screen write is followed, and a deleted univers leaves the filter first');

    $script = (string) file_get_contents($u . '/bin/origin-v1.php');
    $r->assert(strpos($script, "`name` = \\'Origine\\'") !== false && strpos($script, "'tapis-d-azilal' => 'Azilal'") !== false,
        'the feature and the five values are found by name, the names kept');
    $r->assert(strpos($script, "'rows' => (array) \$db->executeS(") !== false && strpos($script, '--rollback') !== false,
        'every « Origine » row is kept in the ledger and can be put back');
    $r->assert(strpos($script, 'Miel de Daghmous') !== false, 'the honey that left the filter is named where the change is made');
    $sql = (string) file_get_contents($u . '/sql/install.sql');
    $r->assert(strpos($sql, '`id_feature_value` INT UNSIGNED NULL DEFAULT NULL,') !== false && is_file($u . '/upgrade/upgrade-1.6.0.php'),
        'a univers knows its value (1.6.0)');
    $theme = (string) @file_get_contents(_PS_ROOT_DIR_ . '/themes/twiza/modules/ps_facetedsearch/views/templates/front/catalog/facets.tpl');
    $r->assert(strpos($theme, "in_array(\$twFc.label, ['Origine', 'المنشأ'])") !== false, 'the theme still shows « Origine » as the « Univers » filter');

    $xlf = (string) file_get_contents($u . '/translations/ar-SA/ModulesTwizauniverseAdmin.ar-SA.xlf');
    $r->assert(strpos($xlf, 'id="' . sha1('The « Univers » filter could not follow; it will at the next automatic run.') . '"') !== false, 'its warning speaks Arabic');
    $r->assert(strpos((string) file_get_contents(twiza_decisions_md()), 'Step 3b done — 2026-10-05') !== false, 'DECISIONS.md records step 3b');
});


$r->test('1043. The pages of the regions and cities: one template, written in the module, computed from the shop (ADR-331 step 4)', function (TestRunner $r) {
    $u = twiza_universe_dir();
    $R = \Twiza\Universe\Universe\Domain\PlacePageRules::class;

    /* ── who has a page ── */
    $r->assert($R::exists('region', 'MA-03', 0, null), 'every region has a page');
    $r->assert(!$R::exists('region', 'NON-RENSEIGNEE', 50, null), '« Non renseignée » is not a region');
    $r->assert($R::exists('city', 'MA-03', 12, null), 'a city with products has a page');
    $r->assert(!$R::exists('city', 'MA-03', 0, null), 'a city with nothing has none — no 1 800 empty pages');
    $r->assert($R::exists('city', 'MA-03', 0, true), 'unless an editor published one');
    $r->assert(!$R::exists('city', 'MA-03', 12, false) && !$R::exists('region', 'MA-03', 0, false), 'a page switched off is no page at all');
    $r->assert($R::indexable(1, false) && $R::indexable(0, true) && !$R::indexable(0, false), 'indexed only with products or written words');
    $r->assertSame('ville', $R::segment('city'), 'a city lives at /ville/');

    /* ── the products of a place: the membership rule's terms ── */
    $q = strip_php_comments((string) file_get_contents($u . '/src/Universe/Infrastructure/PlaceProductsQuery.php'));
    $r->assert(substr_count($q, 'Partners::supply()') === 1 && substr_count($q, 'Partners::partners()') === 1 && strpos($q, 'ts_cooperative') === false,
        'never a demonstration partner, the same offer states: the same answer as the membership rule, no partner table read');
    $r->assert(strpos($q, "p.`active` = 1 AND p.`visibility` IN (\\'both\\', \\'catalog\\')") !== false, 'only products the shop shows');

    /* ── the page ── */
    $view = strip_php_comments((string) file_get_contents($u . '/src/Universe/Application/PlacePages.php'));
    $r->assert(strpos($view, "'partners' => \$this->products->partners(") !== false && stripos($view, 'legal_name') === false
        && stripos($view, 'display_name') === false, 'partners are counted, never named');
    $r->assert(strpos($view, "\$story = \$published ? trim(") !== false, 'what an editor wrote shows only while published');
    $r->assert(strpos($view, 'RegionAdjacency::borders()') !== false, 'a region links the regions around it');
    $ctl = strip_php_comments((string) file_get_contents($u . '/src/Universe/Front/PlaceListingController.php'));
    $r->assert(strpos($ctl, 'extends \\ProductListingFrontController') !== false && strpos($ctl, 'php_self') === false
        && strpos($ctl, "\\Module::getInstanceByName('twizauniverse')") !== false,
        'a listing with the univers page\'s two lessons: no php_self, the module fetched');
    $r->assert(strpos($ctl, "header('HTTP/1.1 404 Not Found');") !== false && strpos($ctl, "'HTTP/1.1 301 Moved Permanently'") !== false,
        'no page answers 404; a wrong name answers 301');
    $r->assert(strpos($ctl, "\$page['meta']['robots'] = 'noindex';") !== false, 'a thin page is kept out of search engines');
    $main = (string) file_get_contents($u . '/twizauniverse.php');
    $r->assert(strpos($main, "'rule' => 'region/{id_place}-{rewrite}'") !== false && strpos($main, "'rule' => 'ville/{id_place}-{rewrite}'") !== false,
        '/region/{id}-{name} and /ville/{id}-{name}');
    $tpl = (string) file_get_contents($u . '/views/templates/front/place.tpl');
    foreach (['{if $ts_place.story}', '{if $ts_place.universes}', '{if $ts_place.cards}', '{if $listing.products|count}', '{if $ts_place.cities}', '{if $ts_place.regions}'] as $guard) {
        $r->assert(strpos($tpl, $guard) !== false, 'an empty part is not drawn: ' . $guard);
    }
    $r->assert(stripos((string) preg_replace('/\{\*.*?\*\}/s', '', $tpl), 'maker') === false, 'the template names no maker');

    /* ── the screen ── */
    $adm = strip_php_comments((string) file_get_contents($u . '/controllers/admin/AdminTwizaPlacePageController.php'));
    $r->assert(substr_count($adm, 'StoryHtml::clean(') === 2, 'story and card texts are cleaned on save');
    $r->assert(strpos($adm, "(int) \$card['id_ts_place_page'] !== \$idPage") !== false, 'a card is only ever edited through its own page');
    $r->assert(strpos($adm, 'HeroImageStore::CARD_MIN_WIDTH') !== false && strpos($adm, "['submitTsPlacePageDelete', 'submitTsPlaceMapDelete'], true) ? 'delete' : 'edit'") !== false,
        'card pictures may be smaller; deleting needs the delete right');
    $r->assert(preg_match('/function process(Save|Delete|Add|Update|Status)\(/', $adm) !== 1, 'no clash with AdminController\'s public process*()');
    $r->assert(strpos($main, '$this->inheritAccess(self::GEOGRAPHY_TAB_CLASS, self::PLACE_TAB_CLASS);') !== false && is_file($u . '/upgrade/upgrade-1.7.0.php'),
        'the screen is installed with the geography screen\'s rights (1.7.0)');
    $sql = (string) file_get_contents($u . '/sql/install.sql');
    foreach (['ts_place_page', 'ts_place_page_lang', 'ts_place_card', 'ts_place_card_lang'] as $t) {
        $r->assert(strpos($sql, 'CREATE TABLE IF NOT EXISTS `PREFIX_' . $t . '`') !== false, $t . ' is created only if absent');
    }

    /* ── French and Arabic ── */
    $missing = [];
    foreach (['Shop' => [$u . '/views/templates/front/place.tpl', $u . '/views/templates/front/universes.tpl'], 'Admin' => [$u . '/views/templates/admin/place.tpl']] as $domain => $files) {
        $strings = [];
        foreach ($files as $f) {
            preg_match_all("/l s='([^']*)' d='Modules\\.Twizauniverse\\." . $domain . "'/", (string) file_get_contents($f), $m);
            $strings = array_merge($strings, $m[1]);
        }
        if ($domain === 'Shop') {
            preg_match_all("/tShop\\('([^']*)'/", $ctl, $m);
            $strings = array_merge($strings, $m[1]);
        } else {
            preg_match_all("/->t\\('([^']*)'/", $adm, $m);
            preg_match_all("/=> '([A-Z][^']*\\.)'/", $adm, $m2);
            $strings = array_merge($strings, $m[1], $m2[1]);
        }
        foreach (['fr-FR', 'ar-SA'] as $loc) {
            $xlf = (string) file_get_contents($u . '/translations/' . $loc . '/ModulesTwizauniverse' . $domain . '.' . $loc . '.xlf');
            foreach (array_unique($strings) as $s) {
                if (strpos($xlf, 'id="' . sha1($s) . '"') === false) { $missing[] = $loc . ' ' . $domain . ': ' . $s; }
            }
        }
    }
    $r->assertSame([], $missing, 'the place pages and their screen speak French and Arabic');

    $r->assert(strpos((string) file_get_contents(twiza_decisions_md()), 'Step 4 done — 2026-10-05') !== false, 'DECISIONS.md records step 4');
});


$r->test('1044. The map of Morocco: the owner\'s SVG cleaned to an allowlist, its regions found by their codes, coloured by their univers (ADR-331 step 5)', function (TestRunner $r) {
    $u = twiza_universe_dir();
    $M = \Twiza\Universe\Universe\Domain\RegionMapSvg::class;

    $r->assertSame(['MA-01', 'MA-12'], [$M::code('ma1'), $M::code('MA_12')], 'a region code is read however the drawing spells it');
    $r->assertSame('', $M::code('MA-13'), 'there are twelve regions');
    $r->assert(!$M::clean('')['ok'], 'an empty file is refused without an error (PHP 8 throws on it)');

    $hostile = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="100" height="50" onload="alert(1)">'
        . '<script>alert(2)</script><style>p{}</style><g id="MA-03" onclick="x()" style="fill:red"><path d="M0 0L9 9" fill="url(http://evil/x)"/></g>'
        . '<a xlink:href="javascript:alert(3)"><path id="ma-1" d="M1 1"/></a><foreignObject><div>x</div></foreignObject>'
        . '<image href="http://evil/i.png"/><path data-region="MA12" d="M2 2"/></svg>';
    $c = $M::clean($hostile);
    $r->assert($c['ok'], 'a drawing with regions is accepted');
    $r->assertSame(['MA-01', 'MA-03', 'MA-12'], $c['found'], 'regions are found by id or data-region, even inside a link');
    foreach (['<script', 'onload', 'onclick', 'style', 'javascript', 'url(', 'foreignObject', '<image', 'href', 'width=', '<a'] as $gone) {
        $r->assert(stripos($c['svg'], $gone) === false, $gone . ' does not survive the cleaning');
    }
    $r->assert(strpos($c['svg'], 'viewBox="0 0 100 50"') !== false, 'a size becomes a viewBox: the page sizes the map');
    $r->assertSame(9, count($c['missing']), 'what the drawing lacks is reported');
    $r->assert(!$M::clean('<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg"><path id="MA01">&x;</path></svg>')['ok'],
        'an entity is never expanded: the file is refused');
    $r->assert(!$M::clean('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"><path id="x" d="M0 0"/></svg>')['ok'], 'a drawing with no region is refused');

    /* ── stored, drawn ── */
    $dir = sys_get_temp_dir() . '/twiza-map-test-' . getmypid();
    $map = new \Twiza\Universe\Universe\Application\RegionMap($dir);
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 10"><rect id="MA-01" width="9" height="9"/><rect id="MA-02" x="10" width="9" height="9"/><rect id="MA-09" x="20" width="9" height="9"/></svg>';
    $r->assert($map->store($svg)['ok'] && $map->exists(), 'a map is stored');
    $html = $map->render([
        'MA-01' => ['name' => 'Nord', 'url' => '/fr/region/1-nord', 'universes' => 2, 'products' => 5],
        'MA-02' => ['name' => 'Est', 'url' => '/fr/region/2-est', 'universes' => 0, 'products' => 3],
    ], ['universes' => 'Univers: %count%', 'products' => '%count% creations', 'none' => 'No univers yet']);
    $r->assert(strpos($html, 'href="/fr/region/1-nord"') !== false && strpos($html, 'href="/fr/region/2-est"') !== false, 'each region links its page');
    $r->assert(preg_match('/data-region="MA-01"[^>]*class="[^"]*is-on/', $html) === 1 || preg_match('/class="[^"]*is-on[^"]*"[^>]*data-region="MA-01"/', $html) === 1,
        'a region with univers is coloured');
    $r->assert(strpos($html, 'is-off') !== false && strpos($html, 'is-unknown') !== false, 'one without is grey; one the shop does not know is neither');
    $r->assert(strpos($html, '<title>Nord — Univers: 2 · 5 creations</title>') !== false, 'its title names it and counts');
    $map->delete();
    @rmdir($dir);
    $r->assert(!$map->exists(), 'and is deleted');

    /* ── where it lives, who draws it ── */
    $rm = (string) file_get_contents($u . '/src/Universe/Application/RegionMap.php');
    $r->assert(strpos($rm, 'HeroImageStore::dir()') !== false, 'the map lives in img/twizauniverse/, not in the module');
    $r->assert(strpos($rm, '$status = $this->status();') !== false, 'it is cleaned again every time it is read');
    $ctl = strip_php_comments((string) file_get_contents($u . '/controllers/front/universes.php'));
    $r->assert(strpos($ctl, '$map->exists() ? $map->render(') !== false, 'no map uploaded, no map drawn: the list stays');
    $adm = strip_php_comments((string) file_get_contents($u . '/controllers/admin/AdminTwizaPlacePageController.php'));
    $r->assert(strpos($adm, "is_uploaded_file((string) \$file['tmp_name'])") !== false && strpos($adm, "'submitTsPlaceMapDelete'], true) ? 'delete'") !== false,
        'an upload is a real upload; deleting needs the delete right and a confirmation');

    $missing = [];
    foreach (['Shop' => ['No univers yet', 'With univers'], 'Admin' => ['Map of Morocco', 'Upload the map', 'The map must be an SVG drawing.',
        'No region was found: each region must carry its code (MA-01 to MA-12) as its id.', 'Missing: %codes%']] as $domain => $strings) {
        foreach (['fr-FR', 'ar-SA'] as $loc) {
            $xlf = (string) file_get_contents($u . '/translations/' . $loc . '/ModulesTwizauniverse' . $domain . '.' . $loc . '.xlf');
            foreach ($strings as $s) {
                if (strpos($xlf, 'id="' . sha1($s) . '"') === false) { $missing[] = $loc . ' ' . $s; }
            }
        }
    }
    $r->assertSame([], $missing, 'the map speaks French and Arabic');
    $r->assert(strpos((string) file_get_contents(twiza_decisions_md()), 'Step 5 ready — 2026-10-05') !== false, 'DECISIONS.md records step 5');
});


$r->test('1045. The map on /univers: the owner\'s kit read by its slugs, the drawing credited, the section that leads to every univers (ADR-331 step 5)', function (TestRunner $r) {
    $u = twiza_universe_dir();
    $M = \Twiza\Universe\Universe\Domain\RegionMapSvg::class;

    $r->assertSame('MA-03', $M::code('fes-meknes'), 'a region is read from its slug as the kit spells it');
    $r->assertSame('MA-02', $M::code('oriental'), '« oriental »');
    $r->assertSame('MA-02', $M::code('l-oriental'), 'and as this shop spells it');
    $r->assertSame(12, count(array_unique($M::SLUGS)), 'twelve regions, each named');

    $kit = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><style>a:hover{}</style>'
        . '<a href="/regions/fes-meknes" data-region="fes-meknes" aria-label="Fès"><title>Fès-Meknès</title><path class="region" d="M0 0"/></a>'
        . '<a href="/regions/souss-massa" data-region="souss-massa"><path d="M1 1"/><path d="M2 2"/></a></svg>';
    $c = $M::clean($kit);
    $r->assertSame(['MA-03', 'MA-09'], $c['found'], 'the region named by its link passes to its shape');
    $r->assertSame(1, substr_count($c['svg'], 'data-region="MA-09"'), 'and to its first shape only');
    $r->assert(strpos($c['svg'], '<title') === false && strpos($c['svg'], '<style') === false && strpos($c['svg'], 'href') === false,
        'the link\'s title, the style and the links do not survive: the page writes its own');

    $source = $u . '/views/img/map/regions-du-maroc-2016.svg';
    $r->assert(is_file($source), 'the drawing as received is kept with its provenance');
    $r->assertSame([], $M::clean((string) file_get_contents($source))['missing'], 'and all twelve regions are found in it');
    $readme = (string) file_get_contents($u . '/views/img/map/README.md');
    $r->assert(strpos($readme, 'Abdelmajid FETTAH') !== false && strpos($readme, 'CC BY-SA 4.0') !== false, 'its author and licence are recorded');
    $script = (string) file_get_contents($u . '/bin/map-v1.php');
    $r->assert(strpos($script, 'Abdelmajid FETTAH, CC BY-SA 4.0') !== false && strpos($script, '--rollback') !== false,
        'the install credits the author and the licence, and can be undone');

    $rm = (string) file_get_contents($u . '/src/Universe/Application/RegionMap.php');
    $r->assert(strpos($rm, "preg_match('~^https://[^\\s<>\"]+\$~i', \$url)") !== false, 'the credit links only to an https address');
    $tpl = (string) file_get_contents($u . '/views/templates/front/universes.tpl');
    $r->assert(strpos($tpl, '{if $ts_map_credit.text}') !== false && strpos($tpl, 'rel="noopener license"') !== false, 'the credit is printed under the map');
    $r->assert(strpos($tpl, '{foreach from=$tsR.links item=tsL}') !== false, 'each region in the list leads to its univers');
    $r->assert(substr_count($tpl, '{if') === substr_count($tpl, '{/if}'), 'the template is balanced (an unbalanced splice cost ten minutes of 500 on 2026-10-05)');
    $ctl = (string) file_get_contents($u . '/controllers/front/universes.php');
    $r->assert(strpos($ctl, "registerJavascript('tw-region-map'") !== false && strpos($ctl, 'if ((new RegionMap())->exists())') !== false,
        'the tooltip script is loaded only with a map');
    $js = (string) file_get_contents($u . '/views/js/region-map.js');
    $r->assert(strpos($js, 'innerHTML') === false && strpos($js, 'textContent') !== false, 'the tooltip writes text, never HTML');

    $missing = [];
    foreach (['Shop' => ['Explore Morocco region by region', 'Choose a region on the map or in the list: its page gathers its univers, its crafts and its creations.'],
              'Admin' => ['Credit shown under the map', 'Credit saved.', 'Its address (https)']] as $domain => $strings) {
        foreach (['fr-FR', 'ar-SA'] as $loc) {
            $xlf = (string) file_get_contents($u . '/translations/' . $loc . '/ModulesTwizauniverse' . $domain . '.' . $loc . '.xlf');
            foreach ($strings as $s) {
                if (strpos($xlf, 'id="' . sha1($s) . '"') === false) { $missing[] = $loc . ' ' . $s; }
            }
        }
    }
    $r->assertSame([], $missing, 'the section and the credit speak French and Arabic');
    $r->assert(strpos((string) file_get_contents(twiza_decisions_md()), 'Step 5 done — 2026-10-05') !== false, 'DECISIONS.md records step 5');
});

$r->test('1054. The univers hand search words down: twizakeywords asks, this module answers which univers exist and who belongs (1.9.0)', function (TestRunner $r) {
    $dir = twiza_universe_dir();
    $p = strip_php_comments((string) file_get_contents($dir . '/src/Universe/Infrastructure/UniverseKeywordProvider.php'));
    $main = strip_php_comments((string) file_get_contents($dir . '/twizauniverse.php'));
    $r->assert(strpos($p, 'final class UniverseKeywordProvider implements KeywordSourceProvider') !== false, 'a KeywordSourceProvider');
    $r->assert(strpos($p, "if ((int) \$row['is_root'] !== 1) {") !== false && strpos($p, 'u.`is_root` = 0') !== false,
        '« Maroc », the root, holds everything and hands down nothing');
    $r->assert(strpos($p, 'p.`active` = 1') !== false, 'only active products are members');
    $r->assert(strpos($p, 'ts_keyword') === false, 'it writes no word: the words are twizakeywords\'');
    $r->assert(strpos($main, "if (!interface_exists('\\\\Twiza\\\\Keywords\\\\Extension\\\\KeywordSourceProvider')) {") !== false,
        'it answers only when twizakeywords is there to define the interface');
    $up = (string) file_get_contents($dir . '/upgrade/upgrade-1.9.0.php');
    $r->assert(strpos($up, "\$module->registerHook('actionTwizaKeywordSources')") !== false, 'upgrade 1.9.0 registers the answer');
});
$r->test('1064. A univers says where it stands, and what it needs next — on the list and on its screen (owner, 2026-10-09: « تحسن احترافي »)', function (TestRunner $r) {
    $H = \Twiza\Universe\Universe\Domain\UniverseHealth::class;
    $ok = ['root' => false, 'active' => true, 'places' => 1, 'categories' => 0, 'types' => 1, 'partners' => 4,
        'found' => 2, 'members' => 2, 'on_sale' => 2, 'add' => 0, 'remove' => 0];
    $state = static function (array $diff) use ($H, $ok): string { return $H::of($diff + $ok)['state']; };
    $r->assertSame('ready', $state([]), 'a univers with a scope, a type, partners and products on sale is online');
    $r->assertSame('marketplace', $state(['root' => true, 'places' => 0, 'types' => 0]), '« Maroc » is the Marketplace, whatever its facts');
    $r->assertSame('off', $state(['active' => false]), 'switched off says so first');
    $r->assertSame('no_scope', $state(['places' => 0]), 'no place: the scope is what it needs');
    $r->assertSame('nothing_admitted', $state(['types' => 0, 'categories' => 0]), 'nothing admitted: a category or a type');
    $r->assertSame('partners_unknown', $state(['partners' => null, 'found' => null]), 'a silent partner module is unknown, never « nobody »');
    $r->assertSame('no_partner', $state(['partners' => 0, 'found' => 0, 'members' => 0, 'on_sale' => 0]), 'no partner in the scope (Cuivre de Fès, 2026-10-09)');
    $r->assertSame('no_offer', $state(['found' => 0, 'members' => 0, 'on_sale' => 0]), 'partners there, but none offers what it admits');
    $r->assertSame('pending', $state(['add' => 1]), 'the rule has changes waiting');
    $r->assertSame('hidden', $state(['on_sale' => 0]), 'members, none on sale: hidden');
    $r->assertSame('ready', $state(['partners' => 0, 'found' => 0]), 'products put in by hand keep it online without a partner');
    $r->assertSame('scope', $H::of(['places' => 0] + $ok)['fix'], 'each verdict points at the section that fixes it');
    $r->assertSame(['page' => true, 'scope' => true, 'admitted' => true, 'partners' => false, 'products' => false],
        $H::steps(['partners' => 0, 'on_sale' => 0] + $ok), 'the five steps, done or not');
    foreach ($H::STATES as $s => [$tone, $fix]) {
        $r->assert(in_array($tone, ['ok', 'info', 'warning', 'muted'], true) && in_array($fix, ['', 'page', 'scope', 'admitted', 'rule', 'products'], true), $s . ': a known tone and section');
    }

    $dir = twiza_universe_dir();
    $tpl = (string) file_get_contents($dir . '/views/templates/admin/universe.tpl');
    $partial = (string) file_get_contents($dir . '/views/templates/admin/_health.tpl');
    foreach (array_keys($H::STATES) as $s) {
        $r->assert($s === 'ready' || strpos($partial, "\$h.state == '" . $s . "'") !== false, 'the partial words « ' . $s . ' »');
    }
    foreach (['page', 'scope', 'admitted', 'rule', 'products'] as $section) {
        $r->assert(strpos($tpl, 'id="ts-uv-' . $section . '"') !== false, 'the section « ' . $section . ' » can be reached');
    }
    $r->assert(strpos($tpl, 'step 3') === false, 'no help speaks of « step 3 » any more: the rule runs');
    $r->assert(substr_count($tpl, '{if') === substr_count($tpl, '{/if}') && substr_count($partial, '{if') === substr_count($partial, '{/if}'), 'the templates are balanced');
    foreach (['— Choose a category —', '— Choose a product type —', '— Choose a province —'] as $ph) {
        $r->assert(strpos($tpl, $ph) !== false, 'a picker starts empty: ' . $ph);
    }

    $c = strip_php_comments((string) file_get_contents($dir . '/controllers/admin/AdminTwizaUniverseController.php'));
    $r->assert(strpos($c, 'in_array($idCategory, $this->wholeCatalogue(), true)') !== false
        && strpos($c, "Configuration::get('PS_HOME_CATEGORY')") !== false, 'no univers but « Maroc » admits the whole catalogue');
    $r->assert(strpos($c, '$inScope += Partners::standsIn($p, $places) ? 1 : 0;') !== false, 'the partners in its scope, by the partner module\'s own test');

    $js = (string) file_get_contents($dir . '/views/js/admin-universe.js');
    $r->assert(strpos($js, "form.addEventListener('invalid'") !== false && strpos($js, 'tabs.hidden = false;') !== false,
        'languages as tabs, only with JavaScript, and a refused field opens its tab');
    $r->assert(strpos($js, 'if (!typed) { code.value = slug(source.value); }') !== false, 'a new univers\' code follows its name until typed');

    $missing = [];
    preg_match_all("~\{l s='((?:[^'\\\\]|\\\\.)*)' d='Modules.Twizauniverse.Admin'~", $tpl . $partial, $m);
    foreach (['fr-FR', 'ar-SA'] as $loc) {
        $xlf = (string) file_get_contents($dir . '/translations/' . $loc . '/ModulesTwizauniverseAdmin.' . $loc . '.xlf');
        foreach (array_unique($m[1]) as $s) {
            if (strpos($xlf, 'id="' . sha1(stripslashes($s)) . '"') === false) { $missing[] = $loc . ': ' . $s; }
        }
    }
    $r->assertSame([], $missing, 'the univers screen speaks French and Arabic, every word of it');
});

$r->test('1065. The geography screen: one bar of sections and one filter on top, forms folded until they edit, « Edit » lands on its form (owner, 2026-10-10: « ابدأ بشاشة الجغرافيا »)', function (TestRunner $r) {
    $dir = twiza_universe_dir();
    $tpl = (string) file_get_contents($dir . '/views/templates/admin/geography.tpl');
    $c = strip_php_comments((string) file_get_contents($dir . '/controllers/admin/AdminTwizaGeographyController.php'));
    $js = (string) file_get_contents($dir . '/views/js/admin-geography.js');

    foreach (['regions', 'provinces', 'cities', 'localities'] as $section) {
        $r->assert(strpos($tpl, 'id="ts-geo-' . $section . '"') !== false && strpos($tpl, 'href="#ts-geo-' . $section . '"') !== false,
            'the bar leads to « ' . $section . ' »');
    }
    $r->assert(substr_count($tpl, 'name="filter_region"') === 1 && substr_count($tpl, 'name="filter_province"') === 1 && substr_count($tpl, 'name="filter_city"') === 1,
        'ONE filter for the whole screen: the provinces\' own and the cities\' own are gone');
    $r->assert(strpos($tpl, '<input type="hidden" name="controller" value="AdminTwizaGeography" />') !== false,
        'the GET filter carries its controller and token as fields (a GET form drops its action\'s query)');
    $r->assert(strpos($c, "'ts_all_provinces' => \$this->repository->listProvinces(\$idLang),") !== false, 'every province in the filter, whatever the region');

    foreach (['region', 'province', 'city', 'locality'] as $k) {
        $r->assert(strpos($tpl, 'id="ts-geo-' . $k . '-form"{if $ts_open.' . $k . '} open{/if}') !== false, 'the ' . $k . ' form folds, and opens to edit or after a refused save');
        $r->assert(strpos($tpl, '&amp;edit_' . $k . '=') !== false && strpos($tpl, '#ts-geo-' . $k . '-form"') !== false, '« Edit » a ' . $k . ' lands on its form, the filters kept');
    }
    $r->assert(substr_count($tpl, '<details') === substr_count($tpl, '</details>') && substr_count($tpl, '<form') === substr_count($tpl, '</form>')
        && substr_count($tpl, '{if') === substr_count($tpl, '{/if}'), 'the template is balanced');
    $r->assert(strpos($tpl, 'btn-danger') === false && substr_count($tpl, 'ts-geo-delete') === 4, '« Delete » is a quiet link on all four tables');
    $r->assert(strpos($tpl, "ts-badge ts-ok\">{l s='Not used'") === false, '« Not used » is neutral, not « good »');
    $r->assert(substr_count($tpl, "onsubmit=\"return confirm(") === 4, 'and every deletion is still confirmed');
    $r->assert(strpos($c, "\$this->addJS(\$this->module->assetUri('views/js/admin-geography.js'));") !== false, 'the screen loads its script');
    $r->assert(strpos($js, "o.getAttribute('data-region') === r") !== false && strpos($js, "province.value = '0'") !== false,
        'a region leaves only its provinces, and lets go of another region\'s');

    $missing = [];
    preg_match_all("~\{l s='((?:[^'\\\\]|\\\\.)*)' d='Modules.Twizauniverse.Admin'~", $tpl, $m);
    foreach (['fr-FR', 'ar-SA'] as $loc) {
        $xlf = (string) file_get_contents($dir . '/translations/' . $loc . '/ModulesTwizauniverseAdmin.' . $loc . '.xlf');
        foreach (array_unique($m[1]) as $s) {
            if (strpos($xlf, 'id="' . sha1(stripslashes($s)) . '"') === false) { $missing[] = $loc . ': ' . $s; }
        }
    }
    $r->assertSame([], $missing, 'the geography screen speaks French and Arabic, every word of it');
});

$r->test('1066. The place pages\' screen: the story shown as written, the languages as tabs, each card one line until opened, a card\'s deletion confirmed (owner, 2026-10-10: « ابدأ بشاشة صفحات الأماكن »)', function (TestRunner $r) {
    $H = \Twiza\Universe\Universe\Domain\StoryHtml::class;
    $story = "<p>Un.</p>\n<p>Deux &amp; trois d’Aïn.</p>";
    $r->assertSame("Un.\n\nDeux & trois d’Aïn.", $H::editable($story), 'paragraphs come back as the text the help asks for: a blank line between them');
    $r->assertSame($H::clean($story), $H::clean($H::editable($story)), 'and saving that text gives the same story again');
    foreach (['<p>A <strong>gras</strong></p>', '<p>2 &lt; 3</p>', '<ul><li>x</li></ul>', '<p>voir <a href="/x">ici</a></p>'] as $rich) {
        $r->assertSame($rich, $H::editable($rich), 'richer HTML stays HTML, nothing lost: ' . $rich);
    }
    $r->assertSame('', $H::editable(''), 'an empty story stays empty');

    $dir = twiza_universe_dir();
    $pc = strip_php_comments((string) file_get_contents($dir . '/controllers/admin/AdminTwizaPlacePageController.php'));
    $uc = strip_php_comments((string) file_get_contents($dir . '/controllers/admin/AdminTwizaUniverseController.php'));
    $r->assert(strpos($pc, "\$fields[\$idL]['story'] = StoryHtml::editable(\$fields[\$idL]['story']);") !== false
        && strpos($pc, "StoryHtml::editable((string) (\$tr[\$idL]['text'] ?? ''))") !== false, 'the place\'s story and its cards\' texts are shown as written');
    $r->assert(strpos($uc, "\$fields[\$idL]['story'] = StoryHtml::editable((string) \$fields[\$idL]['story']);") !== false, 'and so is a univers\' story');
    $r->assert(substr_count($pc, 'if (!$posted) {') >= 1 && substr_count($uc, 'if (!$posted) {') >= 1, 'a refused save shows back what was typed, untouched');

    $tpl = (string) file_get_contents($dir . '/views/templates/admin/place.tpl');
    $r->assert(strpos($tpl, 'data-ts-langtabs hidden') !== false && strpos($tpl, 'data-ts-lang-watch') !== false, 'the page\'s languages as tabs, the dot watching its line');
    $r->assert(strpos($tpl, '<details class="ts-uv-card" id="ts-pl-card-') !== false && strpos($tpl, '<details class="ts-uv-card-add"{if !$ts_cards} open{/if}>') !== false,
        'each card folds to a line; « Add a card » folds too, open when there is none');
    $r->assert(strpos($tpl, "name=\"submitTsPlaceCardDelete\"") !== false && strpos($tpl, "onclick=\"return confirm('{l s='Delete this card?") !== false, 'deleting a card asks first');
    foreach (['place.tpl', 'universe.tpl'] as $t) {
        $x = (string) file_get_contents($dir . '/views/templates/admin/' . $t);
        $r->assert(strpos($x, "{if \$lang.iso_code == 'ar'}dir=\"rtl\"{/if}") === false && strpos($x, "dir=\"{if \$lang.iso_code == 'ar'}rtl{else}ltr{/if}\"") !== false,
            $t . ': each language box carries its own direction (French no longer runs right to left on the Arabic screen)');
    }
    $r->assert(substr_count($tpl, '<details') === substr_count($tpl, '</details>') && substr_count($tpl, '<form') === substr_count($tpl, '</form>')
        && substr_count($tpl, '{if') === substr_count($tpl, '{/if}'), 'the template is balanced');
    $js = (string) file_get_contents($dir . '/views/js/admin-universe.js');
    $r->assert(strpos($js, "p.querySelector('[data-ts-lang-watch]') || p.querySelector('input[name^=\"name_\"]')") !== false, 'the tabs work on a page with no name field');

    $missing = [];
    preg_match_all("~\{l s='((?:[^'\\\\]|\\\\.)*)' d='Modules.Twizauniverse.Admin'~", $tpl, $m);
    foreach (['fr-FR', 'ar-SA'] as $loc) {
        $xlf = (string) file_get_contents($dir . '/translations/' . $loc . '/ModulesTwizauniverseAdmin.' . $loc . '.xlf');
        foreach (array_unique($m[1]) as $s) {
            if (strpos($xlf, 'id="' . sha1(stripslashes($s)) . '"') === false) { $missing[] = $loc . ': ' . $s; }
        }
    }
    $r->assertSame([], $missing, 'the place pages\' screen speaks French and Arabic, every word of it');
});

$r->test('1074. « Nos univers » is the category page again; the univers, region and city pages are kept, unpublished — 404 to a visitor, shown to a logged-in employee, never indexed (owner, 2026-10-12: « أعيد صفحة عوالم كما كانت سابقا … في صفحة غير منشورة »)', function (TestRunner $r) {
    $dir = twiza_universe_dir();
    $vis = strip_php_comments((string) file_get_contents($dir . '/src/Universe/Front/PageVisibility.php'));
    $r->assert(strpos($vis, "public const CFG = 'TS_UNIVERSE_PAGES_PUBLIC';") !== false, 'one switch says whether the pages are published');
    $r->assert(strpos($vis, "\$value === false || \$value === null || \$value === ''") !== false, 'a shop that never chose keeps its pages public');
    $r->assert(strpos($vis, "(new \\Cookie('psAdmin'))->id_employee") !== false && strpos($vis, '(int) $employee->active === 1') !== false,
        'an employee is recognised as PrestaShop does through maintenance: the encrypted back-office cookie, an active employee');

    $gate = 'PageVisibility::hiddenFromThisVisitor()';
    foreach (['controllers/front/universe.php', 'src/Universe/Front/PlaceListingController.php'] as $file) {
        $code = strip_php_comments((string) file_get_contents($dir . '/' . $file));
        $init = strpos($code, 'public function init()');
        $r->assert($init !== false && strpos($code, $gate, $init) !== false && strpos($code, '$this->notFound = true;', strpos($code, $gate, $init)) !== false,
            basename($file) . ': unpublished answers 404 to a visitor');
    }
    $place = strip_php_comments((string) file_get_contents($dir . '/src/Universe/Front/PlaceListingController.php'));
    $uni = strip_php_comments((string) file_get_contents($dir . '/controllers/front/universe.php'));
    $r->assert(strpos($place, "!PageVisibility::isPublic()") !== false && strpos($uni, "PageVisibility::isPublic()) {\n            \$page['meta']['robots'] = 'noindex';") !== false,
        'what an employee previews is never indexed');
    $r->assert(strpos((string) file_get_contents($dir . '/controllers/front/universes.php'), 'PageVisibility') === false, 'the /univers index stays open (owner\'s choice)');

    $c = strip_php_comments((string) file_get_contents($dir . '/controllers/admin/AdminTwizaUniverseController.php'));
    $r->assert(strpos($c, "'submitTsUniversePages'") !== false && strpos($c, 'PageVisibility::CFG') !== false, 'the univers screen publishes and unpublishes them');
    $tpl = (string) file_get_contents($dir . '/views/templates/admin/universe.tpl');
    $r->assert(strpos($tpl, 'name="submitTsUniversePages"') !== false, 'with one button');

    $sol = strip_php_comments((string) file_get_contents(dirname($dir) . '/twizasolidarity/twizasolidarity.php'));
    $r->assert(strpos($sol, "PageVisibility::isPublic())\n                ? (new \\Twiza\\Universe\\Universe\\Application\\UniverseDirectory())->cards(\$idLang)\n                : \$this->branchChildren(194, \$idLang);") !== false,
        'unpublished, the Marketplace\'s univers cards are « Nos Univers » (194) again — no card leads a visitor to a 404');

    $missing = [];
    preg_match_all("~\{l s='((?:[^'\\\\]|\\\\.)*)' d='Modules.Twizauniverse.Admin'~", $tpl, $m);
    foreach (['fr-FR', 'ar-SA'] as $loc) {
        $xlf = (string) file_get_contents($dir . '/translations/' . $loc . '/ModulesTwizauniverseAdmin.' . $loc . '.xlf');
        foreach (array_unique($m[1]) as $s) {
            if (strpos($xlf, 'id="' . sha1(stripslashes($s)) . '"') === false) { $missing[] = $loc . ': ' . $s; }
        }
    }
    $r->assertSame([], $missing, 'the univers screen speaks French and Arabic, every word of it');
});

$r->test('1110. The univers list, clearer: whether visitors can open the pages said first, one status in words, what each takes in by name (owner, 2026-10-14, ADR-342 step 1)', function (TestRunner $r) {
    $u = twiza_universe_dir();
    $tpl = (string) file_get_contents($u . '/views/templates/admin/universe.tpl');
    $list = substr($tpl, (int) strpos($tpl, "{if \$ts_view == 'list'}"), (int) strpos($tpl, 'id="ts-uv-auto"') - (int) strpos($tpl, "{if \$ts_view == 'list'}"));
    $health = (string) file_get_contents($u . '/views/templates/admin/_health.tpl');
    $ctl = (string) file_get_contents($u . '/controllers/admin/AdminTwizaUniverseController.php');

    $r->assert(strpos($list, 'id="ts-uv-pages"') !== false && strpos($list, 'id="ts-uv-pages"') < strpos($list, 'class="table ts-table ts-uv-list"'),
        'the publication of the pages comes first, above the list it governs');
    $r->assert(strpos($list, 'name="submitTsUniversePages"') !== false && strpos($list, 'name="submitTsUniverseToggle"') !== false,
        'the same two actions as before: publish the pages, switch a univers on or off');
    $r->assert(strpos($list, "{l s='Position' d=") === false && strpos($list, "{l s='Active' d=") === false && strpos($list, '$u.code') === false,
        'no position number, no second « active » column, no technical code in the list');
    $r->assert(strpos($list, "{l s='What it takes in' d=") !== false && strpos($list, "{', '|implode:\$u.admits|escape:'html':'UTF-8'}") !== false
        && strpos($ctl, "'admits' => \$this->admitsLabels(\$uid, \$idLang, \$typeLabels),") !== false,
        'what a univers takes in, by name (categories, then « Type : Zerbia »), escaped');
    $r->assert(strpos($list, "{l s='The whole catalogue' d=") !== false, '« Maroc » takes in the whole catalogue, said so');
    $r->assert(strpos($health, "{elseif !(\$ts_pages_public|default:true)}{capture assign=tsHLabel}{l s='Ready — pages not published'") !== false
        && strpos($health, "{if \$h.state == 'ready' && !(\$ts_pages_public|default:true)}{assign var=tsHTone value='info'}{/if}") !== false
        && strpos($ctl, "'ts_pages_public' => \\Twiza\\Universe\\Universe\\Front\\PageVisibility::isPublic(),") !== false,
        '« Online » only when visitors can open it; otherwise « Ready — pages not published », not green — on the list and on its own page');
    $r->assert(strpos($list, "{if \$u.is_root || \$ts_pages_public}{l s='View' d='Modules.Twizauniverse.Admin'}{else}{l s='Preview' d='Modules.Twizauniverse.Admin'}{/if}") !== false,
        'an unpublished page is a preview, and the button says so');
    $css = (string) file_get_contents($u . '/views/css/admin.css');
    $r->assert(strpos($css, '.ts-uv .ts-muted, .ts-uv .help-block { color: #55656c; }') !== false
        && strpos($css, 'html body .ts-admin.ts-uv .btn.btn-primary:not(:disabled) { background-color: #0f6b80;') !== false,
        'readable at 4.5:1 on this screen only (axe-core: no contrast fault)');
    $r->assert(strpos($tpl, "\\'") === false, 'no escaped apostrophe in a string: the French/Arabic check could not see it');
});

$r->test('1111. One univers, in five numbered sections, each saying how it is saved; every field named (owner, 2026-10-14, ADR-342 step 2)', function (TestRunner $r) {
    $u = twiza_universe_dir();
    $tpl = (string) file_get_contents($u . '/views/templates/admin/universe.tpl');
    $edit = substr($tpl, (int) strpos($tpl, '{assign var=tsId value=$ts_id}'));

    $at = [];
    foreach (['#ts-uv-page', '#ts-uv-scope', '#ts-uv-admitted', '#ts-uv-products', '#ts-uv-advanced'] as $i => $anchor) {
        $at[] = strpos($edit, '<a href="' . $anchor . '"><span class="ts-uv-nav__n">' . ($i + 1) . '</span>');
    }
    $r->assert(!in_array(false, $at, true) && $at === array_values(array_unique($at)), 'a navigation of the five sections, in order');
    $order = array_map(static function (string $id) use ($edit) { return strpos($edit, 'id="' . $id . '"'); }, ['ts-uv-s1', 'ts-uv-s2', 'ts-uv-s3', 'ts-uv-s4', 'ts-uv-s5']);
    $sorted = $order; sort($sorted);
    $r->assert(!in_array(false, $order, true) && $order === $sorted, 'five numbered section titles, in the same order');

    $page = substr($edit, (int) strpos($edit, '<form id="ts-uv-page"'), (int) strpos($edit, '</form>', (int) strpos($edit, '<form id="ts-uv-page"')) - (int) strpos($edit, '<form id="ts-uv-page"'));
    $r->assert(strpos($page, "    {if !\$ts_universe}\n    <div class=\"row\">\n      <div class=\"col-lg-3\">\n        <label>{l s='Code'") !== false,
        'the code, position and « active » come first only when creating');
    $adv = substr($edit, (int) strpos($edit, 'id="ts-uv-advanced"'), 3000);
    $r->assert(strpos($adv, 'name="position" min="0" value="{$ts_universe.position|intval}" form="ts-uv-page"') !== false
        && strpos($adv, 'name="active" form="ts-uv-page"') !== false
        && strpos($adv, '<button type="submit" form="ts-uv-page" name="submitTsUniverse"') !== false,
        'afterwards they live in « Advanced », still posted with the presentation (form="ts-uv-page"): one save, one handler, unchanged');
    $r->assert(strpos($page, "{l s='Save the presentation' d=") !== false && strpos($page, "{l s='Create the univers' d=") !== false
        && strpos($page, "{l s='This button saves the presentation, in every language, and the photo.' d=") !== false,
        'the button says what it saves');
    $r->assert(strpos($edit, "{l s='The places it covers. Each place is saved as soon as you add or remove it.' d=") !== false
        && strpos($edit, "{l s='Its categories and its product types. Each is saved as soon as you add or remove it.' d=") !== false,
        'the sections that save at once say so');
    $r->assert(strpos($edit, '<div class="ts-uv-subblock" id="ts-uv-types">') !== false && strpos($edit, 'id="ts-uv-types"') > strpos($edit, 'id="ts-uv-admitted"')
        && strpos($edit, 'class="panel" id="ts-uv-types"') === false, 'categories and product types in one panel');
    $r->assert(strpos($edit, '<details class="ts-uv-seo"') !== false, 'the search-engine fields fold away (open when filled)');
    foreach (['name="submitTsUniverse"', 'name="submitTsUniversePlace"', 'name="submitTsUniverseCategory"', 'name="submitTsUniverseType"',
              'name="submitTsUniverseProductRemove"', 'name="submitTsUniverseExclude"', 'name="submitTsUniverseDelete"'] as $action) {
        $r->assert(strpos($edit, $action) !== false, 'still there: ' . $action);
    }
    foreach (['ts-uv-name-', 'ts-uv-rw-', 'ts-uv-line-', 'ts-uv-story-', 'ts-uv-mt-', 'ts-uv-md-'] as $id) {
        $r->assert(strpos($edit, 'for="' . $id . '{$tsL}"') !== false && strpos($edit, 'id="' . $id . '{$tsL}"') !== false, 'labelled field: ' . $id);
    }
    $r->assert(strpos($edit, 'name="hero_image" aria-label=') !== false && strpos($edit, 'name="id_category" required aria-label=') !== false
        && strpos($edit, 'name="id_feature_value" required aria-label=') !== false, 'every list and the photo field are named (axe-core: no violation)');
    $r->assert(strpos($edit, "What it admits") === false, 'one word for one thing: « What it takes in », on the status and the section');
});

$r->test('1112. The rule and its updates in plain words; undoing one says what it does and asks first (owner, 2026-10-14, ADR-342 step 3)', function (TestRunner $r) {
    $u = twiza_universe_dir();
    $tpl = (string) file_get_contents($u . '/views/templates/admin/universe.tpl');
    $r->assert(strpos($tpl, "{l s='Membership rule' d=") === false && strpos($tpl, "{l s='Automatic runs' d=") === false
        && strpos($tpl, "<h4>{l s='Runs' d=") === false && strpos($tpl, "{l s='Command line' d=") === false,
        'no « membership rule », « runs » or « command line » left on the screen');
    $r->assert(strpos($tpl, "{l s='Automatic update of the products' d=") !== false && strpos($tpl, "{l s='Latest updates' d=") !== false
        && strpos($tpl, "{l s='A technical script' d=") !== false, 'an automatic update, its latest updates, who started each');
    $r->assert(strpos($tpl, "onsubmit=\"return window.confirm(this.getAttribute('data-ask'));\" data-ask=\"{\$tsUndoAsk|escape:'html':'UTF-8'}\"") !== false
        && strpos($tpl, "'%added%' => \$run.added|intval, '%removed%' => \$run.removed|intval") !== false
        && strpos($tpl, 'name="submitTsUniverseUndo"') !== false,
        'undoing an update asks first, with what it takes out and puts back (escaped into an attribute, not into script)');
    $r->assert(strpos($tpl, "{l s='The rule finds %found% product(s); %hand% added by hand. In all, %total% product(s) in this univers, %sale% of them on sale.' d=") !== false
        && strpos($tpl, "{if \$tsM.source == 'manual'}{assign var=tsByHand value=\$tsByHand+1}{/if}") !== false,
        'a univers says its products as a sum: found by the rule, added by hand, in all, on sale');
    $r->assert(strpos($tpl, 'name="submitTsUniverseAuto"') !== false && strpos($tpl, 'name="submitTsUniverseRule"') !== false,
        'the same actions as before: switch the update, apply the rule');
    $css = (string) file_get_contents($u . '/views/css/admin.css');
    $r->assert(strpos($css, '.btn.btn-default:not(:disabled):focus, html body .ts-admin.ts-uv .btn.btn-default:not(:disabled):active') !== false,
        'a focused button stays readable (axe-core: none)');
});

exit($r->summary());
