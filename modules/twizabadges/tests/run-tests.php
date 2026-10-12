<?php
/**
 * TWIZA Badges — its own test runner.
 *
 * These topics test this module alone. They lived in twizasolidarity's
 * runner until 2026-10-06, when each module that left it took its own
 * tests; their numbers are kept so the decision log still points at them.
 * The topics that test how twizasolidarity USES this module stay there.
 *
 * Run:  php modules/twizabadges/tests/run-tests.php
 * Exit: 0 = all passed, 1 = at least one failure.
 *
 * SAFETY: no test opens a database connection, writes a file, or touches
 * store data. The bootstrap installs inert stand-ins for PrestaShop's API.
 *
 * Topics: 961, 971, 1067
 *
 * @license Proprietary
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';


function twiza_badges_dir(): string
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

$r = new TestRunner();


$r->test('961. One place decides what publishes, and the queries are not it',
function (TestRunner $r) {
    /* ┌──────────────────────────────────────────────────────────────────┐
       │  THE FAILURE THIS GUARDS AGAINST IS A WHERE CLAUSE.              │
       │                                                                  │
       │  Five surfaces read badges: the product card, the product page,  │
       │  the cooperative page, the category page and the cooperative's   │
       │  own view. The natural way to write each is a query that filters │
       │  out unverified claims — and then there are five copies of the   │
       │  publishing rule, and the day an expiry is added four of them    │
       │  still show an expired certificate to a customer.                │
       │                                                                  │
       │  So `BadgePublication` decides and nothing else does. This reads │
       │  the repository to make sure no SQL in it has an opinion.        │
       └──────────────────────────────────────────────────────────────────┘ */
    $publication = 'Twiza\\Badges\\Domain\\BadgePublication';
    $code = 'Twiza\\Badges\\Domain\\BadgeCode';
    $semantics = 'Twiza\\Badges\\Domain\\BadgeSemantics';

    foreach ([
        $publication,
        $code,
        'Twiza\\Badges\\Infrastructure\\BadgeRepository',
        'Twiza\\Badges\\Application\\BadgeCatalogueService',
        'Twiza\\Badges\\Application\\BadgeAssignmentService',
        'Twiza\\Badges\\Application\\BadgeAttestationService',
        'Twiza\\Badges\\Application\\BadgeDisplayService',
    ] as $class) {
        $r->assert(class_exists($class), $class . ' exists');
    }

    /* ── 1. FIVE STATES, AND « NOT PUBLISHED » IS FOUR OF THEM ─────────
       A boolean would make the admin screen impossible to write honestly:
       the employee who assigned a badge and cannot find it on the page
       needs to know WHICH of the four it is. */
    $now = '2026-09-25 12:00:00';
    $live = ['withdrawn_at' => null, 'expires_at' => null];

    $r->assertSame($publication::PUBLISHED,
        $publication::status(true, $semantics::DESCRIPTIVE, null, $now),
        'a description publishes with no attestation at all');

    $r->assertSame($publication::AWAITING_ATTESTATION,
        $publication::status(true, $semantics::CLAIM, null, $now),
        'and a claim assigned to something does NOT');

    $r->assertSame($publication::PUBLISHED,
        $publication::status(true, $semantics::CLAIM, $live, $now),
        'until somebody verifies it');

    $r->assertSame($publication::WITHDRAWN,
        $publication::status(true, $semantics::CLAIM,
            ['withdrawn_at' => '2026-09-01 08:00:00', 'expires_at' => null], $now),
        'and it stops the moment that is withdrawn');

    /* AN EXPIRY IS A REAL DATE ON A REAL CERTIFICATE. A verification that
       ran out is not a verification, and nothing has to be withdrawn by
       hand for it to stop showing. */
    $r->assertSame($publication::EXPIRED,
        $publication::status(true, $semantics::CLAIM,
            ['withdrawn_at' => null, 'expires_at' => '2026-09-24 23:59:59'], $now),
        'an expired verification publishes nothing');

    $r->assertSame($publication::PUBLISHED,
        $publication::status(true, $semantics::CLAIM,
            ['withdrawn_at' => null, 'expires_at' => '2026-12-31 23:59:59'], $now),
        'while one that has not run out still does');

    /* THE CATALOGUE SWITCH BEATS EVERYTHING. It is the emergency brake:
       one field, and the badge is gone from every surface at once. It
       would be a poor brake if a live attestation could override it. */
    $r->assertSame($publication::BADGE_INACTIVE,
        $publication::status(false, $semantics::CLAIM, $live, $now),
        'switching the badge off beats a live verification');
    $r->assertSame($publication::BADGE_INACTIVE,
        $publication::status(false, $semantics::DESCRIPTIVE, null, $now),
        'and beats a description too');

    $r->assert(!$publication::isPublished(true, $semantics::CLAIM, null, $now),
        'and the boolean is built out of the state, not beside it');

    /* ── 2. A CODE IS NEVER TRANSLATED, SO IT IS NEVER AMBIGUOUS ───────
       The collation here is case-insensitive: `bio` and `BIO` would
       collide inside the unique index and surface as an engine error at
       INSERT. Refusing lowercase turns that into a sentence. */
    $r->assertSame('', $code::refusalFor('HANDMADE'), 'a plain code is accepted');
    $r->assertSame('', $code::refusalFor('COOP_VERIFIED-2026'), 'and so are - and _');
    $r->assert($code::refusalFor('') !== '', 'an empty code is refused');

    /* NORMALISING AND VALIDATING LIVE IN ONE CLASS. They did not at first —
       this class refused `handmade` while the service quietly uppercased it,
       and a probe caught the two giving different answers to one question.
       `bio` and `BIO` are the same code, which the case-insensitive
       collation was going to decide anyway; deciding it here means the
       duplicate check names the badge that already holds it. */
    $r->assertSame('HANDMADE', $code::normalise('  handmade  '),
        'a code has exactly one stored form');
    $r->assertSame('', $code::refusalFor('handmade'),
        'so lowercase is normalised, not refused');
    $r->assert($code::refusalFor('HAS SPACE') !== '', 'a code has no spaces in it');

    /* And the service does not keep its own copy of that rule. */
    $catalogueSource = strip_php_comments((string) file_get_contents(
        twiza_badges_dir() . '/src/Application/BadgeCatalogueService.php'));

    $r->assert(strlen($catalogueSource) > 1000, 'the catalogue service was actually read');
    $r->assert(stripos($catalogueSource, 'strtoupper') === false,
        'BadgeCatalogueService normalises through BadgeCode, never beside it');
    $r->assert($code::refusalFor('2026BADGE') !== '', 'and one starting with a digit');
    $r->assert($code::refusalFor('صناعة يدوية') !== '',
        'a code is not a name — the name is the translated field');
    $r->assert($code::refusalFor(str_repeat('A', $code::MAX_LENGTH + 1)) !== '',
        'and one wider than its column');

    /* ── 3. THE REPOSITORY HAS NO OPINION ABOUT PUBLISHING ─────────────*/
    $repository = strip_php_comments((string) file_get_contents(
        twiza_badges_dir() . '/src/Infrastructure/BadgeRepository.php'));

    $r->assert(strlen($repository) > 2000, 'the repository was actually read');

    foreach (['descriptive', 'claim', 'BadgeSemantics', 'BadgePublication'] as $needle) {
        $r->assert(strpos($repository, $needle) === false,
            'no query in BadgeRepository decides anything by "' . $needle . '"');
    }

    /* ── 4. AND THE DISPLAY SERVICE INHERITS NOTHING ───────────────────
       A product shows the badges assigned to THAT PRODUCT. Not its
       category's, and not its cooperative's — TWIZA is the seller and the
       cooperative is a visible supplier, so « تعاونية موثقة » beside a
       price is a claim nobody made. Worse when a product has two
       cooperatives, which this catalogue already has.

       THE INVARIANT IS « NEVER ADDS », AND F6 MADE THE DIFFERENCE MATTER.

       This was a flat word ban, and the word ban WAS the guarantee: a file
       that never names anywhere to walk to cannot walk. F6 needed the
       service to REMOVE a badge — « من تعاونية شريكة » drawn on five products
       of a reseller — which required naming the product entity type and one
       gate. Suppression is the opposite of inheritance, but a word ban cannot
       tell them apart.

       So the ban stays, at full breadth, over the file with those two lines
       REMOVED — the pattern topic 630 already uses for the repositories that
       must name a catalogue write in order to look for one. And the two
       exempt lines are then asserted positively: the gate may only be read in
       a boolean position, and the ONLY thing appended to the output is a row
       that came back from this entity's own assignments. */
    $displayRaw = strip_php_comments((string) file_get_contents(
        twiza_badges_dir() . '/src/Application/BadgeDisplayService.php'));

    $r->assert(strlen($displayRaw) > 1000, 'the display service was actually read');

    /* The two lines F6 added, named here so the ban below cannot be widened by
       accident: if either disappears, `$exempt` stops matching and the ban
       reports the word it was hiding. */
    $exempt = [
        '$entityType === BadgeEntityType::PRODUCT',
        /* ADR-327: the maker gate is the partner module's, asked through the providers. */
        'Providers::mayDrawMakerBadges($wanted)',
        'use Twiza\Badges\Extension\Providers;',
        'use Twiza\Badges\Domain\BadgeEntityType;',
    ];

    $display = $displayRaw;

    foreach ($exempt as $line) {
        $r->assert(strpos($display, $line) !== false,
            'the exemption is still load-bearing: ' . $line);
        $display = str_replace($line, '', $display);
    }

    foreach (['categor', 'cooperativ', 'id_product', 'getParent', 'JOIN', 'Product', 'Category'] as $needle) {
        $r->assert(stripos($display, $needle) === false,
            'BadgeDisplayService has no way to reach a "' . $needle . '"');
    }

    /* NEVER ADDS. Everything appended to a product's badge list comes from the
       repository call for that product's own assignments — one append site,
       and the suppression is a `continue` rather than a second source. */
    $r->assertSame(1, substr_count($displayRaw, 'self::$cache[$bucket][(int) $id][] ='),
        'exactly one place appends a badge, and it is this entity own assignments');
    $r->assert(preg_match('~mayDrawMakerBadges\(\$wanted\)~', $displayRaw) === 1,
        'the gate is called once, for the batch');
    $r->assert(preg_match('~\$mayDrawMaker\[[^]]+\] \?\? true\) === false\s*\)\s*\{\s*continue;~s', $displayRaw) === 1,
        'and its answer can only skip a row — never introduce one');

    /* ── 5. A BADGE IS A WORD ON A PAGE ────────────────────────────────
       Not an input to stock, price, allocation or settlement — and not a
       reason to send anybody anything. This store sends nothing outward
       and the capability is not built, not even behind a flag. */
    $services = glob(twiza_badges_dir() . '/src/Application/*.php') ?: [];

    $r->assert(count($services) >= 4, 'every badge service is read, off the directory');

    foreach ($services as $path) {
        $source = strip_php_comments((string) file_get_contents($path));
        $name = basename($path);

        foreach ([
            'Mail::', 'mail(', 'whatsapp', 'curl_', 'file_get_contents(\'http',
            'Notifier', 'sendMessage',
        ] as $needle) {
            $r->assert(stripos($source, $needle) === false,
                $name . ' sends nothing outward ("' . $needle . '")');
        }

        /* ADR-327 §4 (owner, 2026-10-04) — a badge may now INFORM the
           allocation: a preferring badge tips a near tie, a gating badge
           admits its holders. It still never ALLOCATES: the word stays
           allowed only as the column and the read-only answer, and nothing
           here reads or writes stock, prices or settlements. */
        $allocationWord = in_array($name, ['AllocationPreference.php', 'BadgeCatalogueService.php'], true)
            ? [] : ['Allocation'];

        foreach (array_merge([
            'StockAvailable', 'ts_stock_movement', 'ts_ledger',
            'price', 'Settlement',
        ], $allocationWord) as $needle) {
            $r->assert(stripos($source, $needle) === false,
                $name . ' is display only, and never touches "' . $needle . '"');
        }

        if ($name === 'AllocationPreference.php') {
            foreach (['INSERT ', 'UPDATE ', 'DELETE ', 'ts_allocation'] as $write) {
                $r->assert(stripos($source, $write) === false,
                    'the preference only answers — it writes nothing and reads no allocation (' . trim($write) . ')');
            }
        }
    }
});


$r->test('971. A card draws one pill, and the page draws them all', function (TestRunner $r) {
    /* WAVE A — A6, the CPS's T10. Three products were drawing three pills on
       their card. More than one wraps or clips, pushes the price down and turns
       a signal into wallpaper — so a card takes ONE and the product page takes
       everything, because someone reading a sheet asked for detail.

       A6 first set the limit to two, while the theme already hid every pill
       after the first: the markup counted two, the screen showed one. Two
       measured: in French « D’une coopérative partenaire » + « Série limitée »
       overflow the card at 1200, 768, 390 and 360px. So the limit is one, and
       the last assertion below ties it to the stylesheet's rule.

       Proven by EXECUTION against an in-memory Db, so no database is touched:
       forCard() is pure, and a test that only grepped for « array_slice »
       would pass on a slice of the wrong length or the wrong end. */
    require_once __DIR__ . '/InMemoryDb.php';

    $display = new \Twiza\Badges\Application\BadgeDisplayService(
        new \Twiza\Badges\Infrastructure\BadgeRepository(new InMemoryDb([])));

    $r->assertSame(1, \Twiza\Badges\Application\BadgeDisplayService::CARD_MAX,
        'a card takes one, as an Etsy card does (owner, 2026-10-12)');

    $four = [
        ['name' => 'first'], ['name' => 'second'], ['name' => 'third'], ['name' => 'fourth'],
    ];

    $capped = $display->forCard($four);

    $r->assertSame(1, count($capped), 'four badges become one on a card');
    $r->assertSame('first', $capped[0]['name'], 'and it is the FIRST one, in the order they arrived');

    /* Fewer than the limit passes through untouched, and none stays none —
       the card must not invent an empty pill row. */
    $r->assertSame(1, count($display->forCard([['name' => 'only']])), 'one stays one');
    $r->assertSame([], $display->forCard([]), 'none stays none');

    /* Keys are re-indexed: a list handed to Smarty with holes iterates oddly. */
    $sparse = [7 => ['name' => 'a'], 9 => ['name' => 'b'], 11 => ['name' => 'c']];
    $r->assertSame([0], array_keys($display->forCard($sparse)),
        'and the result is a list, not a map with holes');
    $r->assertSame('a', $display->forCard($sparse)[0]['name'],
        'whose first entry is the first that arrived');

    /* The ORDER the slice depends on is the repository's, and it has a
       tiebreak. Every badge carries position 0 today, so without the id the
       « first one » would be whatever the database felt like returning and the
       card would change between page loads. */
    $repo = (string) file_get_contents(
        twiza_badges_dir() . '/src/Infrastructure/BadgeRepository.php');
    $r->assert(strpos($repo, 'ORDER BY b.`position` ASC, b.`id_ts_badge` ASC') !== false,
        'the batch read orders by position AND id');

    /* The limit is applied in PHP, once, and handed to the card as its own
       list — four surfaces include the same partial, so a limit written in a
       template is a limit the other three do not have. */
    $main = (string) file_get_contents(twiza_badges_dir() . '/twizabadges.php');  /* ADR-327 */
    $r->assert(strpos($main, "['ts_badges_card'] =") !== false,
        'the presented product carries a separate card list');
    $r->assert(strpos($main, '->forCard($badges)') !== false,
        'built by the service that owns the number');
    $r->assert(strpos($main, "['ts_badges'] = \$badges") !== false,
        'while the full list stays for the page');

    $partial = (string) file_get_contents(
        twiza_badges_dir() . '/views/templates/hook/badges.tpl');
    $r->assert(strpos($partial, 'CARD_MAX') === false
        && strpos($partial, 'array_slice') === false
        && strpos($partial, '|slice') === false,
        'and the shared partial still decides nothing');

    $card = twiza_theme_dir() . '/twiza/templates/_partials/tw-product-card.tpl';

    if (is_file($card)) {
        $cardBody = (string) file_get_contents($card);
        $r->assert(strpos($cardBody, 'ts_badges_card') !== false,
            'the card reads the capped list');
        $r->assert(strpos($cardBody, 'default:$product.ts_badges') !== false,
            'and falls back to the full list if the hook never ran, rather than showing nothing');
    }

    /* The stylesheet hides every card pill after the Nth. That N must be
       CARD_MAX: a smaller one hides pills the module sent (what A6 shipped),
       a larger one lets through pills the card has no room for. */
    $css = twiza_theme_dir() . '/twiza/assets/css/twiza.4.css';

    if (is_file($css)) {
        $cssBody = (string) file_get_contents($css);
        $hideFrom = \Twiza\Badges\Application\BadgeDisplayService::CARD_MAX + 1;
        $r->assert(preg_match('/\.product \.tw-badges__list \.tw-badge:nth-child\(n\+(\d+)\)/', $cssBody, $m) === 1
            && (int) $m[1] === $hideFrom,
            'and the theme hides card pills from exactly CARD_MAX + 1');
    }

    /* A SECOND PILL IS NEVER CLIPPED: the theme hides one that would not fit
       whole. Without that script, two long pills on a phone are exactly the
       mid-word cut that once sent the card down to one. */
    $js = twiza_theme_dir() . '/twiza/assets/js/custom.4.js';

    if (is_file($js) && is_file($css)) {
        $jsBody = (string) file_get_contents($js);
        $r->assert(strpos($jsBody, 'function badgeFit()') !== false
            && strpos($jsBody, 'badgeFit();') !== false
            && strpos($jsBody, 'tw-badge--nofit') !== false,
            'the theme measures each card and marks a pill that does not fit');
        $r->assert(preg_match('/\.tw-badge--nofit\s*\{\s*display:\s*none/', $cssBody) === 1,
            'and the stylesheet hides what it marked');
    }
});

$r->test('1067. A partner asks for a badge: the list TWIZA keeps, the four common boxes and each badge\'s own, decided only by whoever may verify (owner, 2026-10-11: « يختار الشريك الشارة … من لائحة شارات محددة … كل شارة لها خانات »)', function (TestRunner $r) {
    $F = \Twiza\Badges\Domain\BadgeRequestForm::class;
    $T = \Twiza\Badges\Domain\BadgeFieldType::class;
    $today = '2026-10-11';
    $codes = static function (array $errors): array {
        return array_map(static function (array $e): string {
            return $e['code'] . '@' . ($e['field'] > 0 ? $e['field'] : $e['box']);
        }, $errors);
    };

    /* ── the four common boxes ── */
    $r->assertSame(['reference', 'issuer', 'expires_on', 'note'], $F::COMMON, 'four boxes on every request: reference, issuer, end date, note');
    $r->assertSame(['reference_missing@reference', 'expiry_missing@expires_on'], $codes($F::refuse('claim', [], [], [], [], $today)),
        'a CLAIM\'s request carries the reference and the end date — approving it records a verification, and every claim expires');
    $r->assertSame([], $F::refuse('descriptive', [], [], [], [], $today), 'a description\'s request asks for none of them');
    $r->assertSame(['expiry_past@expires_on'], $codes($F::refuse('claim', ['reference' => 'X', 'expires_on' => $today], [], [], [], $today)), 'an end date today is already past');
    $r->assertSame(['expiry_invalid@expires_on'], $codes($F::refuse('descriptive', ['expires_on' => '2027-02-30'], [], [], [], $today)), 'a date that does not exist is refused');
    $r->assertSame(['too_long@note'], $codes($F::refuse('descriptive', ['note' => str_repeat('a', 1001)], [], [], [], $today)), 'the note has a limit');

    /* ── the badge's own boxes ── */
    $fields = [
        ['id_ts_badge_field' => 1, 'field_type' => 'text', 'required' => 1, 'choices' => []],
        ['id_ts_badge_field' => 2, 'field_type' => 'choice', 'required' => 1, 'choices' => ['a', 'b', 'c']],
        ['id_ts_badge_field' => 3, 'field_type' => 'number', 'required' => 0, 'choices' => []],
        ['id_ts_badge_field' => 4, 'field_type' => 'date', 'required' => 0, 'choices' => []],
        ['id_ts_badge_field' => 5, 'field_type' => 'file', 'required' => 1, 'choices' => []],
    ];
    $r->assertSame(['field_missing@1', 'field_missing@2', 'field_missing@5'], $codes($F::refuse('descriptive', [], $fields, [], [], $today)), 'a required box is required; an optional one is not');
    $r->assertSame(['field_choice@2', 'field_number@3', 'field_date@4', 'file_type@5'],
        $codes($F::refuse('descriptive', [], $fields, [1 => 'ok', 2 => '4', 3 => '12 kg', 4 => '11/10/2026'], [5 => ['name' => 'x.pdf', 'mime' => 'text/x-php', 'bytes' => 10]], $today)),
        'a list answer is one of its options, a number is a number, a date is a date, and a file is what finfo says it is — not what its name says');
    $r->assertSame([], $F::refuse('descriptive', [], $fields, [1 => 'ok', 2 => '3', 3 => '12,5', 4 => '2026-01-31'], [5 => ['name' => 'scan.JPG', 'mime' => 'image/jpeg', 'bytes' => 1000]], $today),
        'a complete answer passes (« 12,5 » is a number)');
    $r->assertSame(['file_size@5'], $codes($F::refuse('descriptive', [], $fields, [1 => 'ok', 2 => '1'], [5 => ['name' => 'a.pdf', 'mime' => 'application/pdf', 'bytes' => 10485761]], $today)), 'ten megabytes at most');
    $r->assertSame('12.5', $F::clean('number', ' 12,5 '), 'a number is stored with a dot');
    $r->assertSame(['Coopérative', 'Association'], $T::choicesOf("Coopérative\r\n\n  Association \n"), 'a list\'s options are its non-blank lines');
    $r->assertSame(['text', 'date', 'number', 'choice', 'file'], $T::all(), 'five kinds of box, a closed list');

    /* ── the data ── */
    $dir = twiza_badges_dir();
    $sql = (string) file_get_contents($dir . '/sql/install.sql');
    foreach (['ts_badge_field', 'ts_badge_field_lang', 'ts_badge_request', 'ts_badge_request_value'] as $table) {
        $r->assert(strpos($sql, 'CREATE TABLE IF NOT EXISTS `PREFIX_' . $table . '`') !== false, 'the table ' . $table . ' is created');
    }
    $r->assert(strpos($sql, "IF(`status` = 'pending', CONCAT(`id_ts_badge`, ':', `entity_type`, ':', `entity_id`), NULL)") !== false
        && strpos($sql, 'UNIQUE KEY `uq_ts_badge_request_pending` (`pending_key`)') !== false, 'ONE waiting request per badge and holder, held by the database');
    $r->assert(strpos($sql, '`requestable` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0') !== false, 'nothing is requestable until an employee says so');
    $main = (string) file_get_contents($dir . '/twizabadges.php');
    $r->assert(preg_match("~MODULE_VERSION = '([0-9.]+)'~", $main, $v) === 1 && version_compare($v[1], '1.4.0', '>=') && is_file($dir . '/upgrade/upgrade-1.4.0.php'), '1.4.0 or later, with its upgrade');

    /* ── the doors ── */
    $svc = strip_php_comments((string) file_get_contents($dir . '/src/Application/BadgeRequestService.php'));
    $r->assert(strpos($svc, '$this->assignments->assign(') !== false && strpos($svc, '$this->attestations->approve(') !== false && strpos($svc, '$this->attestations->renew(') !== false,
        'granting goes through the assignment and verification doors that already exist, with every check they make');
    $r->assert(strpos($svc, '$this->assignments->remove($idAssignment);') !== false, 'and an assignment made for a request whose verification failed is taken off again');
    $r->assert(strpos($svc, 'Providers::holder($entityType) === null') !== false, 'only a holder a provider owns may ask (a product or a category cannot)');
    $r->assert(strpos($svc, "new \\finfo(FILEINFO_MIME_TYPE)") !== false && strpos($svc, "'brq-' . bin2hex(random_bytes(20))") !== false, 'a file is checked by what it is, and kept under a random name');
    $repo = strip_php_comments((string) file_get_contents($dir . '/src/Infrastructure/BadgeRequestRepository.php'));
    $r->assert(strpos($repo, "'/var/twiza-badge-files'") !== false, 'files are kept under var/, which the web server refuses');
    $r->assert(strpos($repo, "' AND `status` = \\'' . BadgeRequestStatus::PENDING . '\\''") !== false && strpos($repo, 'Affected_Rows() === 1') !== false,
        'a request is closed only while it waits: two decisions at once leave exactly one');
    $c = strip_php_comments((string) file_get_contents($dir . '/controllers/admin/AdminTwizaBadgesController.php'));
    $r->assert(strpos($c, "'approve_request' => 'edit',") !== false && strpos($c, "'refuse_request' => 'edit',") !== false
        && strpos($c, "'save_field' => 'add',") !== false && strpos($c, "'remove_field' => 'delete',") !== false,
        'deciding a request is VERIFYING (the edit grant); the form is the catalogue (add), removing a box is delete');
    $r->assert(strpos($c, "header('Content-Disposition: attachment;") !== false && strpos($c, "header('X-Content-Type-Options: nosniff');") !== false,
        'a partner\'s file is always an attachment, never rendered in the back office');
    $r->assert(strpos(strip_php_comments((string) file_get_contents($dir . '/src/Application/BadgeCatalogueService.php')), 'A badge a partner may ask for must be one a partner can carry.') !== false,
        'a badge no partner can carry cannot be made requestable');

    /* ── the screen speaks French and Arabic ── */
    $missing = [];
    foreach (['badges.tpl', '_box_form.tpl'] as $t) {
        preg_match_all("~\{l s='((?:[^'\\\\]|\\\\.)*)' d='Modules.Twizabadges.Admin'~", (string) file_get_contents($dir . '/views/templates/admin/' . $t), $m);
        foreach (['fr-FR', 'ar-SA'] as $loc) {
            $xlf = (string) file_get_contents($dir . '/translations/' . $loc . '/ModulesTwizabadgesAdmin.' . $loc . '.xlf');
            foreach (array_unique($m[1]) as $s) {
                if (strpos($xlf, 'id="' . sha1(stripslashes($s)) . '"') === false) { $missing[] = $loc . ': ' . $s; }
            }
            foreach (array_merge(\Twiza\Badges\Domain\BadgeFieldType::labels(), \Twiza\Badges\Domain\BadgeRequestStatus::labels()) as $s) {
                if (strpos($xlf, 'id="' . sha1($s) . '"') === false) { $missing[] = $loc . ': ' . $s; }
            }
        }
    }
    $r->assertSame([], array_values(array_unique($missing)), 'the requests and the request forms speak French and Arabic, every word');
});

$r->test('1093. A deleted product takes its badges with it — every one through remove(), so a VERIFIED one is refused and stays, the record of who verified it surviving its subject; registered on actionProductDelete, never blocking the deletion (owner, 2026-10-12)', function (TestRunner $r) {
    /* Executed against a few rows held in memory: product 2220 carries
       assignments 5 (descriptive) and 6 (verified once). No database. */
    $db = new class extends Db {
        public $deleted = [];
        public function executeS($sql, $array = true, $use_cache = true)
        {
            return strpos($sql, "`entity_type` = 'product' AND `entity_id` = 2220") !== false
                ? [['id_ts_badge_assignment' => '5'], ['id_ts_badge_assignment' => '6']] : [];
        }
        public function getRow($sql, $useCache = true)
        {
            return preg_match('~`id_ts_badge_assignment` = ([56])\b~', $sql, $m) === 1 ? ['id_ts_badge_assignment' => $m[1]] : false;
        }
        public function getValue($sql, $use_cache = true)
        {
            return strpos($sql, 'COUNT(*)') !== false && strpos($sql, '`id_ts_badge_assignment` = 6') !== false ? '1' : '0';
        }
        public function delete($table, $where = '', $limit = 0, $use_cache = true, $add_prefix = true)
        {
            $this->deleted[] = $table . ' WHERE ' . $where;

            return true;
        }
    };
    $service = new \Twiza\Badges\Application\BadgeAssignmentService(new \Twiza\Badges\Infrastructure\BadgeRepository($db));

    $r->assertSame(['removed' => 1, 'kept' => 1], $service->forgetEntity('product', 2220), 'the descriptive one goes, the verified one stays');
    $r->assertSame(['ts_badge_assignment WHERE `id_ts_badge_assignment` = 5'], $db->deleted, 'exactly one row deleted, and not the verified one');
    $r->assertSame(['removed' => 0, 'kept' => 0], $service->forgetEntity('product', 0), 'no id, nothing touched');
    $r->assertSame(['removed' => 0, 'kept' => 0], $service->forgetEntity('category', 2220), 'only the deleted thing\'s own kind');

    $main = strip_php_comments((string) file_get_contents(twiza_badges_dir() . '/twizabadges.php'));
    $r->assert(strpos($main, "'actionProductDelete',") !== false && strpos($main, 'public function hookActionProductDelete($params)') !== false, 'registered, and answered');
    $hook = substr($main, (int) strpos($main, 'public function hookActionProductDelete'), 700);
    $r->assert(strpos($hook, 'try {') !== false && strpos($hook, 'catch (\Throwable $e)') !== false && strpos($hook, 'BadgeEntityType::PRODUCT') !== false,
        'a failure is logged, never thrown into PrestaShop\'s deletion');
    $r->assert(is_file(twiza_badges_dir() . '/upgrade/upgrade-1.6.0.php')
        && strpos((string) file_get_contents(twiza_badges_dir() . '/upgrade/upgrade-1.6.0.php'), "registerHook('actionProductDelete')") !== false, '1.6.0 registers it on a shop already installed');
});

$r->test('1094. A badge issued by an institution (2026-10-12, owner): only a claim, only one a product can carry, its institution named in every language that names it — refused otherwise, with the reason; stored in its own column and words; watched by two integrity checks', function (TestRunner $r) {
    require_once __DIR__ . '/InMemoryDb.php';
    $svc = new \Twiza\Badges\Application\BadgeCatalogueService(new \Twiza\Badges\Infrastructure\BadgeRepository(new InMemoryDb([])));
    $base = ['code' => 'CERT-TEST', 'entity_scope' => 3, 'semantics' => 'claim', 'display_tone' => 'verified', 'display_icon' => 'check', 'institutional' => true,
        'translations' => [2 => ['name' => 'Agréé', 'institution' => 'ONSSA'], 3 => ['name' => 'معتمد', 'institution' => 'أونسا']]];
    $r->assertSame('', $svc->refuse($base), 'a claim a product can carry, named in both languages, is accepted');

    $cases = [
        'Only a claim can be issued by an institution: its word is never shown before TWIZA has verified it.' => ['semantics' => 'descriptive'],
        'A badge issued by an institution hangs on a product\'s photo, so a product must be able to carry it.' => ['entity_scope' => 2],
        'Give the institution\'s short name in every language that names the badge.' => ['translations' => [2 => ['name' => 'Agréé', 'institution' => 'ONSSA'], 3 => ['name' => 'معتمد', 'institution' => ' ']]],
        'An institution\'s short name is 24 characters at most.' => ['translations' => [2 => ['name' => 'Agréé', 'institution' => str_repeat('O', 25)], 3 => ['name' => 'معتمد', 'institution' => 'أونسا']]],
    ];

    foreach ($cases as $why => $change) {
        $r->assertSame($why, $svc->refuse(array_merge($base, $change)), '« ' . $why . ' »');
    }

    $plain = array_merge($base, ['semantics' => 'descriptive', 'institutional' => false, 'translations' => [2 => ['name' => 'Fait main']]]);
    $r->assertSame('', $svc->refuse($plain), 'a badge that is not institutional needs no institution');

    $dir = twiza_badges_dir();
    $sql = (string) file_get_contents($dir . '/sql/install.sql');
    $r->assert(strpos($sql, '`institutional` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0') !== false && strpos($sql, '`institution` VARCHAR(24) NOT NULL DEFAULT \'\'') !== false, 'a fresh install has both columns, empty by default');
    $up = (string) file_get_contents($dir . '/upgrade/upgrade-1.7.0.php');
    $r->assert(strpos($up, 'SHOW COLUMNS FROM') !== false && strpos($up, 'UPDATE') === false, '1.7.0 adds them only when missing, and marks no badge: which is institutional is a catalogue decision');

    $repo = strip_php_comments((string) file_get_contents($dir . '/src/Infrastructure/BadgeRepository.php'));
    $r->assert(substr_count($repo, "'institutional' =>") >= 1 && strpos($repo, "\$values['institutional']") !== false && strpos($repo, "'institution' => pSQL(trim(") !== false, 'written on create, update and with the words');
    $ctl = (string) file_get_contents($dir . '/controllers/admin/AdminTwizaBadgesController.php');
    $r->assert(strpos($ctl, "Tools::getValue('ts_institutional')") !== false && strpos($ctl, "Tools::getValue('ts_institution_' . \$idLang") !== false, 'read from the badges screen');

    $chk = (string) file_get_contents($dir . '/src/Infrastructure/BadgeIntegrityRepository.php');
    foreach (['badge_institutional_not_claim' => 'SEVERITY_ERROR', 'badge_institutional_without_institution' => 'SEVERITY_WARNING'] as $key => $sev) {
        $r->assert(strpos($chk, "\$this->count('" . $key . "', self::" . $sev) !== false, $key . ' is checked, as ' . $sev);
        $r->assert(strpos((string) file_get_contents($dir . '/../twizasolidarity/src/Service/DiagnosticsService.php'), "'" . $key . "' =>") !== false, $key . ' has its words on the diagnostics screen');
    }

    foreach (['fr-FR', 'ar-SA'] as $loc) {
        $x = (string) file_get_contents($dir . "/translations/$loc/ModulesTwizabadgesAdmin.$loc.xlf");
        foreach (array_keys($cases) as $s) {
            $r->assert(strpos($x, 'id="' . sha1($s) . '"') !== false, "$loc: « $s »");
        }
    }
});

$r->test('1095. The medals reach the product from the rows already read (step 2, ADR-339): at most two, only verified institutional badges with an institution named, in the catalogue\'s order; the card\'s pill goes to the next badge; a whole page is still ONE query', function (TestRunner $r) {
    /* Executed against rows held in memory, counting every query. Products
       7 and 8; badge 95 ONSSA (verified), 96 BIO (verified), 97 a third
       verified institutional one, 98 descriptive, 99 ONSSA-like but its
       verification withdrawn (so not published at all). */
    $row = static function (int $product, int $badge, string $sem, int $inst, string $name, string $institution, ?int $att, ?string $withdrawn = null) {
        return ['id_ts_badge_assignment' => $product * 100 + $badge, 'entity_id' => $product, 'note_internal' => '', 'id_ts_badge' => $badge, 'code' => 'B' . $badge,
            'active' => 1, 'semantics' => $sem, 'asserts_maker' => 0, 'institutional' => $inst, 'display_tone' => 'verified', 'display_icon' => 'check', 'position' => 0,
            'name' => $name, 'short_description' => '', 'institution' => $institution, 'id_ts_badge_attestation' => $att, 'basis' => 'document',
            'approved_at' => '2026-10-01 00:00:00', 'expires_at' => null, 'withdrawn_at' => $withdrawn];
    };
    $rows = [
        $row(7, 95, 'claim', 1, 'Agréé ONSSA', 'ONSSA', 1),
        $row(7, 96, 'claim', 1, 'Bio certifié', 'BIO', 2),
        $row(7, 97, 'claim', 1, 'Troisième', 'X', 3),
        $row(7, 98, 'descriptive', 0, 'Fait main', '', null),
        $row(8, 99, 'claim', 1, 'Retiré', 'ONSSA', 4, '2026-10-02 00:00:00'),
        $row(8, 98, 'descriptive', 0, 'Fait main', '', null),
    ];
    $db = new class($rows) extends Db {
        public $queries = 0;
        private $rows;
        public function __construct(array $rows) { $this->rows = $rows; }
        public function executeS($sql, $array = true, $use_cache = true)
        {
            $this->queries++;

            return strpos($sql, 'a.`entity_id` IN (') !== false ? $this->rows : [];
        }
    };
    \Twiza\Badges\Application\BadgeDisplayService::forget();
    $svc = new \Twiza\Badges\Application\BadgeDisplayService(new \Twiza\Badges\Infrastructure\BadgeRepository($db));
    $svc->prime('product', [7, 8], 2);
    $r->assertSame(1, $db->queries, 'two products primed in one query');

    $seven = $svc->forEntity('product', 7, 2);
    $eight = $svc->forEntity('product', 8, 2);
    $r->assertSame(1, $db->queries, 'and read back with no other query: the medals cost nothing');

    $m = $svc->medals($seven);
    $r->assertSame(2, \Twiza\Badges\Application\BadgeDisplayService::MEDAL_MAX, 'two at most (owner, 2026-10-12)');
    $r->assertSame(['ONSSA', 'BIO'], array_column($m, 'institution'), 'the first two verified institutional badges, in the catalogue\'s order, the third left off');
    $r->assertSame([], $svc->medals($eight), 'a withdrawn verification hangs nothing; a descriptive badge never does');

    $card = $svc->forCard($seven);
    $r->assertSame(['Troisième'], array_column($card, 'name'), 'the card\'s pill is not one of its medals: the next badge takes it');
    $r->assertSame(['Fait main'], array_column($svc->forCard($eight), 'name'), 'with no medal the pill is unchanged');

    $nameless = $seven;
    $nameless[0]['institution'] = ' ';
    $r->assertSame(['BIO', 'X'], array_column($svc->medals($nameless), 'institution'), 'a medal with no institution in this language is not hung empty');
    \Twiza\Badges\Application\BadgeDisplayService::forget();

    $main = strip_php_comments((string) file_get_contents(twiza_badges_dir() . '/twizabadges.php'));
    $r->assert(strpos($main, "\$params['presentedProduct']['ts_medals'] = \$display->medals(\$badges);") !== false, 'every presented product carries its medals, page and card alike');
});

$r->test('1096. The medal on the product page\'s photo (step 3, ADR-339): one partial that decides nothing, a sentence for each medal (« Agréé ONSSA — vérifié par TWIZA ») shown on hover and focus, hung at the corner opposite PrestaShop\'s flags with logical properties only, and still for anyone who asked for less motion', function (TestRunner $r) {
    $tpl = (string) file_get_contents(twiza_badges_dir() . '/views/templates/hook/medals.tpl');
    $code = preg_replace('~\{\*.*?\*\}~s', '', $tpl);
    foreach (['semantics', 'institutional', 'attestation', 'published'] as $word) {
        $r->assert(strpos($code, $word) === false, 'the partial decides nothing: no « ' . $word . ' »');
    }
    $r->assert(strpos($code, '{if !empty($medals)}') !== false, 'no medal, no markup');
    $r->assert(strpos($code, 'aria-labelledby="{$twMedalId') !== false && strpos($code, 'role="tooltip" id="{$twMedalId') !== false, 'each medal is named by its sentence');
    $r->assert(substr_count($code, 'aria-hidden="true"') === 2 && strpos($code, 'tabindex="0"') !== false, 'the disc and ribbon are decoration; the medal takes focus, so a tap shows its words');
    $r->assert(substr_count($code, "|escape:'html':'UTF-8'") >= 7, 'every value printed is escaped');

    $theme = dirname(twiza_badges_dir(), 2) . '/themes/twiza';
    $page = (string) file_get_contents($theme . '/templates/catalog/product.tpl');
    $r->assert(strpos($page, "{block name='product_cover_thumbnails' append}") !== false
        && strpos($page, "medals=\$product.ts_medals|default:[]") !== false, 'the product page appends it to classic\'s cover block, never rewriting the cover');
    foreach (['Certifications vérifiées par TWIZA', 'vérifié par TWIZA', 'شهادات تحقّقت منها تويزا', 'تحقّقت منها تويزا'] as $words) {
        $r->assert(strpos($page, $words) !== false, 'FR/AR: « ' . $words . ' »');
    }

    $css = (string) file_get_contents($theme . '/assets/css/twiza.4.css');
    $from = strpos($css, '/* ── MEDALS');
    $block = substr($css, (int) $from, (int) strpos($css, 'RECHERCHE SANS RÉSULTAT', (int) $from) - (int) $from);
    $r->assert($from !== false && strpos($block, 'inset-inline-end:') !== false, 'hung inline-end, opposite the flags');
    $r->assert(preg_match('~(^|[;{\s])(left|right|margin-left|margin-right|padding-left|padding-right)\s*:~m', $block) !== 1, 'logical properties only: Arabic mirrors by itself');
    $r->assert(strpos($block, '@media (prefers-reduced-motion: no-preference)') !== false, 'the sway only for whoever did not ask for less motion');
    $r->assert(strpos($block, '.tw-medal:focus .tw-medal__tip') !== false && strpos($block, '.tw-medal:focus-visible .tw-medal__disc') !== false, 'focus shows the words and a ring');
});

$r->test('1097. The medal on the cards (step 4, ADR-339): the same partial at card size, printed right after the heart and hung at the corner opposite it; the name never split, the sentence kept inside the narrowest card (152px), ids unique even when a product appears twice on a page', function (TestRunner $r) {
    $theme = dirname(twiza_badges_dir(), 2) . '/themes/twiza';
    $card = (string) file_get_contents($theme . '/templates/_partials/tw-product-card.tpl');
    $heart = strpos($card, '<button class="wish"');
    $medal = strpos($card, "module:twizabadges/views/templates/hook/medals.tpl");
    $r->assert($heart !== false && $medal !== false && $medal > $heart && $medal < strpos($card, '<a href="{$product.url}" class="product__imglink">'),
        'printed in the card\'s media, after the heart, before the photo link');
    $r->assert(strpos($card, "medals=\$product.ts_medals|default:[]") !== false && strpos($card, "size='card'") !== false && strpos($card, 'uid="c`$product.id_product`"') !== false, 'card size, the presenter\'s medals, a per-product prefix');

    /* ONE card on the whole site: every listing, row and slider goes through
       miniatures/product.tpl → tw-product-card.tpl, so no surface is missed. */
    $hearts = 0;
    foreach (array_merge(glob($theme . '/templates/{,*/,*/*/,*/*/*/}*.tpl', GLOB_BRACE) ?: [], glob(dirname(twiza_badges_dir()) . '/*/views/templates/{,*/,*/*/}*.tpl', GLOB_BRACE) ?: []) as $f) {
        $hearts += substr_count((string) file_get_contents($f), 'data-wish=');
    }
    $r->assertSame(1, $hearts, 'a single card template draws every card on the site');

    $tpl = (string) file_get_contents(twiza_badges_dir() . '/views/templates/hook/medals.tpl');
    $r->assert(strpos($tpl, "{counter name='twMedalGroup' assign='twMedalSeq' print=false}") !== false, 'a page-wide counter keeps the tooltip ids unique');

    $css = (string) file_get_contents($theme . '/assets/css/twiza.4.css');
    $from = (int) strpos($css, '/* ── MEDALS');
    $block = substr($css, $from, (int) strpos($css, 'RECHERCHE SANS RÉSULTAT', $from) - $from);
    foreach ([
        '.tw-medals--card {' => 'a card size',
        'inset-inline-start: 10px;' => 'opposite the heart, which sits inline-end',
        '.tw-medals--card .tw-medal { position: static; }' => 'the sentence hangs from the group, not the second medal',
        'overflow-wrap: normal;' => 'a short name breaks only at a space (« ONSSA », never « ONS / SA »)',
        '.tw-medals--card .tw-medal__tip { max-inline-size: 132px;' => 'under 576px the sentence fits the narrowest card (152px)',
    ] as $needle => $why) {
        $r->assert(strpos($block, $needle) !== false, $why);
    }
});

$r->test('1098. The Arabic guide for whoever verifies badges (step 5, ADR-339) says what the code does: two medals at most, a 24-character institution, a warning 30 days ahead — so the guide breaks the day the code changes', function (TestRunner $r) {
    $guide = (string) file_get_contents(twiza_badges_dir() . '/docs/guide-medals-ar.md');
    $r->assert($guide !== '', 'docs/guide-medals-ar.md exists');
    $r->assertSame(2, \Twiza\Badges\Application\BadgeDisplayService::MEDAL_MAX, 'the guide says « وسامان على الأكثر »');
    $r->assert(strpos($guide, 'وسامان على الأكثر') !== false, '… and so it does');
    $r->assertSame(24, \Twiza\Badges\Application\BadgeCatalogueService::INSTITUTION_MAX, 'the guide says 24 characters');
    $r->assert(strpos($guide, '24 حرفًا') !== false, '… and so it does');
    $r->assertSame(30, \Twiza\Badges\Domain\BadgeExpiry::WARNING_DAYS, 'the guide says 30 days');
    $r->assert(strpos($guide, '30 يومًا') !== false, '… and so it does');
    $r->assert(is_file(twiza_badges_dir() . '/docs/index.php'), 'the folder is guarded like every other');
});

exit($r->summary());
