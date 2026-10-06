<?php
/**
 * TWIZA Tags — its own test runner.
 *
 * These topics test this module alone. They lived in twizasolidarity's
 * runner until 2026-10-06, when each module that left it took its own
 * tests; their numbers are kept so the decision log still points at them.
 * The topics that test how twizasolidarity USES this module stay there.
 *
 * Run:  php modules/twizatags/tests/run-tests.php
 * Exit: 0 = all passed, 1 = at least one failure.
 *
 * SAFETY: no test opens a database connection, writes a file, or touches
 * store data. The bootstrap installs inert stand-ins for PrestaShop's API.
 *
 * Topics: 1019, 1020, 1031, 1032, 1034, 1035, 1036
 *
 * @license Proprietary
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';


function twiza_tags_dir(): string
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

$r->test('1019. A tag link written outside a product save drops the faceted-search cache — once, and only for a real change', function (TestRunner $r) {
    $fc = strip_php_comments((string) file_get_contents(twiza_tags_dir() . '/src/Infrastructure/FacetCache.php'));
    $r->assert(strpos($fc, "getInstanceByName('ps_facetedsearch')") !== false && strpos($fc, 'invalidateLayeredFilterBlockCache()') !== false,
        'the cache is dropped by asking ps_facetedsearch, its owner');
    $r->assert(stripos($fc, 'TRUNCATE') === false && stripos($fc, 'layered_filter_block') === false, 'never by touching its table');
    $r->assert(strpos($fc, 'catch (\Throwable $e)') !== false, 'and never throws: a stale count is not worth a failed save');

    /* ADR-328: no inheritance run any more. A product's save shelves that
       product (twizatags) and the CLI shelves them all; each drops the cache
       once, and only when a shelf link was written. */
    $main = strip_php_comments((string) file_get_contents(twiza_tags_dir() . '/twizatags.php'));
    $r->assert((bool) preg_match('~if \(\(int\) \$report\[\'written\'\] > 0\) \{\s*FacetCache::invalidate\(\);~', $main),
        'a product\'s save drops it only when a shelf link was written (ADR-326) — not on a save that changed nothing');
    $r->assertSame(1, substr_count($main, 'FacetCache::invalidate()'), 'once per save, never per shelf');
    $cli = strip_php_comments((string) file_get_contents(twiza_tags_dir() . '/cli/shelves.php'));
    $r->assert(strpos($cli, "if (\$apply && (int) \$report['written'] > 0) {") !== false,
        'the CLI drops it once, when it applied and wrote');

    $cat = strip_php_comments((string) file_get_contents(twiza_tags_dir() . '/src/Application/TagCatalogueService.php'));
    $r->assert((bool) preg_match('~if \(\$changed \+ \(int\) \$shelves\[\'written\'\] > 0\) \{\s*FacetCache::invalidate\(\);~', $cat),
        'the screen\'s direct add or removal drops it when it changed a link — a shelf link included (ADR-326)');

    $r->assert(strpos((string) file_get_contents(twiza_decisions_md()), 'ADR-324') !== false, 'DECISIONS.md records ADR-324');
});

$r->test('1020. The shelf strip shows a family whole, including the shelves that are still empty', function (TestRunner $r) {
    /* From the mockup `ex_twiza.jpeg`: seven tiles under the hero, the one you
       are inside underlined. The data comes from the module — the theme carries
       no category id — and the partial renders nothing when it is absent. */

    /* ADR-328: the strip is twizatags' since 1.73.0. */
    $module = (string) file_get_contents(twiza_tags_dir() . '/twizatags.php');

    /* ── IT KEEPS THE EMPTY SHELVES, AND THAT IS THE WHOLE POINT ──
       `branchChildren()` excludes a branch with no products on purpose, and its
       two callers depend on that. Poufs and Tentures murales were created EMPTY
       on the owner's decision so the family's shape is visible before it is
       filled; reusing `branchChildren()` here would have undone that decision
       in a SELECT. */
    $r->assert(strpos($module, 'protected function shelfStrip(int $idLang): array') !== false,
        'the strip has a reader of its own');
    $r->assert(preg_match('~shelfStrip.{0,4000}?LEFT JOIN `\' \. _DB_PREFIX_ \. \'category_product`~s', $module) === 1,
        'and it LEFT JOINs, so a shelf with nothing on it still has a tile');

    /* The other reader must stay strict — a card leading nowhere is worse than
       no card, and TWIZA Design and TWIZA Gift are empty on purpose. */
    /* Mutation 2 survived the first version: it looked for « JOIN », which is
       a substring of « LEFT JOIN », so turning the strict reader lax was
       invisible to it. The guard now reads branchChildren BODY and asserts
       the absence of a LEFT JOIN there. */
    $bodyAt = strpos($module, 'protected function branchChildren(int $idParent, int $idLang): array');
    $r->assert($bodyAt !== false, 'branchChildren was found');
    $branchBody = substr($module, $bodyAt, 1600);

    $r->assert(strpos($branchBody, 'LEFT JOIN') === false,
        'branchChildren has NO left join — a branch with no product must stay out of it');
    $r->assert(substr_count($branchBody, 'JOIN `') >= 3,
        'and it still joins the product tables strictly');

    /* ── WHERE IT APPEARS, AND NOWHERE ELSE ── */
    $r->assert(strpos($module, "Tools::getValue('controller') !== 'category'") !== false,
        'it answers nothing outside a category page');
    $r->assert(strpos($module, 'public const FAMILIES_ROOT = 202;') !== false,
        'the families branch is named once rather than repeated');
    /* Counted inside the strip's own reader: since 2026-10-02 the breadcrumb
       reads the same constant for `ts_internal_crumbs` (topic 1025), and a
       count over the whole file would call that third reader a copy. */
    $stripAt = (int) strpos($module, 'protected function shelfStrip(int $idLang): array');
    $stripEnd = strpos($module, 'function ', $stripAt + 40);
    $stripBody = substr($module, $stripAt, $stripEnd === false ? 4000 : $stripEnd - $stripAt);
    $r->assertSame(2, substr_count($stripBody, 'self::FAMILIES_ROOT'),
        'and both tests — on a family, and on one of its shelves — read that name');

    /* The icon is keyed on the slug, never on the translated name: the Arabic
       site must draw the same pictures as the French one. */
    $r->assert(strpos($module, "'slug' => (string) \$row['link_rewrite']") !== false,
        'each tile carries its slug, which is what the icon is chosen on');

    /* ── THE PARTIAL ── */
    $tpl = (string) file_get_contents(twiza_theme_dir() . '/twiza/templates/catalog/_partials/tw-shelf-strip.tpl');

    $r->assert(strpos($tpl, '{if !empty($ts_shelf_strip)}') !== false,
        'an absent variable renders nothing at all');
    $r->assert(preg_match('~\$shelf\.slug == \x27tapis\x27~', $tpl) === 1,
        'the icons branch on the slug');
    $r->assert(strpos($tpl, '{$shelf.name|escape:\'html\':\'UTF-8\'}') !== false,
        'and the NAME is the translated one, escaped');

    /* A slug nobody drew gets the neutral icon rather than nothing: a tile with
       no image would break the alignment of the whole row. */
    $r->assert(preg_match('~\{else\}\s*<svg~s', $tpl) === 1,
        'an unknown slug still gets an icon');

    /* The count is printed even at zero. An empty shelf presenting itself as
       full is the only lie this strip could tell. */
    $r->assert(strpos($tpl, '{$shelf.count|intval}') !== false, 'the count is printed');
    $r->assert(strpos($tpl, 'tw-shelves__count--none') !== false,
        'and a zero is marked rather than hidden');

    /* Arabic is the shop's default language. */
    $r->assert(strpos($tpl, "tw-shelves--rtl") !== false, 'the strip knows right-to-left');

    /* ── THE TRAP THE TAG ROW ALREADY DOCUMENTS ──
       `ps_facetedsearch` re-renders `#js-product-list-header` without passing
       through the module's header hook. Anything of ours inside it disappears
       at the first filter click. */
    $category = (string) file_get_contents(
        twiza_theme_dir() . '/twiza/templates/catalog/listing/category.tpl');

    $r->assert(strpos($category, "{include file='catalog/_partials/tw-shelf-strip.tpl'}") !== false,
        'the category page includes the strip');

    $headerBlock = (string) (preg_split('~\{block name=\x27product_list_header\x27\}~', $category)[1] ?? '');
    $r->assert($headerBlock !== '', 'the product_list_header block was found');
    $r->assert(strpos($headerBlock, 'tw-shelf-strip.tpl') !== false,
        'and includes it in product_list_header — outside #js-product-list-header,'
        . ' or the faceted search would erase it on the first filter click');

    /* ── THE STYLESHEET ── */
    $css = (string) file_get_contents(twiza_theme_dir() . '/twiza/assets/css/twiza.4.css');

    $r->assert(strpos($css, '.tw-shelves__list') !== false, 'the strip is styled');
    $r->assert(strpos($css, 'overflow-x: auto') !== false,
        'it scrolls sideways rather than wrapping — seven stacked tiles would push'
        . ' the products below the fold on a phone');
    $r->assert(strpos($css, 'border-bottom: 2px solid transparent') !== false,
        'every tile reserves the active underline, so the row does not jump');
    $r->assert(strpos($css, '.tw-shelves--rtl .tw-shelves__list') !== false,
        'and the right-to-left case is styled, not left to the browser');
});


$r->test('1031. A collection is filled with tools, not rules — the bulk filter, the suggestion and the completeness list (ADR-328 §3)', function (TestRunner $r) {
    $tags = twiza_tags_dir();
    $S = \Twiza\Tags\Domain\CollectionSuggestion::class;

    /* ── THE SUGGESTION: only clear evidence, never what the product already has ── */
    $r->assertSame(5, $S::MIN_PEERS, 'five peers at least');
    $r->assertSame(0.7, $S::MIN_SHARE, 'and seventy per cent of them');
    $r->assertSame([], $S::offer([], [209 => 4], 4), 'four peers say nothing, however unanimous');
    $r->assertSame([209 => 1.0], $S::offer([], [209 => 5], 5), 'five unanimous peers offer the collection');
    $r->assertSame([209 => 0.7], $S::offer([], [209 => 7, 204 => 6], 10), 'seventy per cent offers it; sixty does not');
    $r->assertSame([], $S::offer([209 => true], [209 => 9], 9), 'a collection the product is in is never offered');
    $r->assertSame([205 => 0.9, 209 => 0.8], $S::offer([], [209 => 8, 205 => 9], 10), 'the strongest first');
    $r->assertSame(['type', 121], $S::basisOf(121, 186), 'a product with a Type is compared on its Type');
    $r->assertSame(['category', 186], $S::basisOf(0, 186), 'without one, on its default category');

    /* ── the product is not its own peer ── */
    $facts = [];
    for ($i = 1; $i <= 6; ++$i) {
        $facts[$i] = ['default' => 186, 'type' => 7, 'in' => [209 => true]];
    }
    $facts[7] = ['default' => 186, 'type' => 7, 'in' => []];
    $offers = \Twiza\Tags\Application\CompletenessService::offers($facts);
    $r->assertSame([7 => [209 => 1.0]], $offers, 'six peers in « Gifts » offer it to the seventh, and to no one already there');
    $facts[8] = ['default' => 186, 'type' => 9, 'in' => []];
    $r->assert(!isset(\Twiza\Tags\Application\CompletenessService::offers($facts)[8]), 'a Type alone in its group is offered nothing');

    /* ── IT WRITES NOTHING BY ITSELF ── */
    foreach (['/src/Domain/CollectionSuggestion.php', '/src/Application/CompletenessService.php', '/src/Infrastructure/CompletenessRepository.php'] as $file) {
        $code = strip_php_comments((string) file_get_contents($tags . $file));
        $r->assert(preg_match('~->(insert|update|delete)\(|INSERT\s|DELETE\s|UPDATE\s|REPLACE\s|addToCategories|deleteCategory~i', $code) === 0,
            basename($file) . ' writes nothing');
        $r->assert(stripos($code, 'price') === false, basename($file) . ' reads no price');
    }

    /* ── accepting goes through the one door, with the edit right ── */
    $ctrl = strip_php_comments((string) file_get_contents($tags . '/controllers/admin/AdminTwizaTagsController.php'));
    $r->assert(strpos($ctrl, "'accept_suggestions' => 'edit'") !== false, 'accepting a suggestion needs the edit right');
    $at = strpos($ctrl, "case 'accept_suggestions':");
    $body = $at === false ? '' : substr($ctrl, $at, 1600);
    $r->assert(strpos($body, "preg_match('~^(\\d+):(\\d+)$~'") !== false, 'only « product:collection » pairs are read');
    $r->assert(strpos($body, '$this->service->tagProducts($idCollection, $productIds, true)') !== false,
        'and each collection is filled through tagProducts(), so its shelves follow and the cache drops once');

    /* ── THE BULK FILTER ── */
    $repo = strip_php_comments((string) file_get_contents($tags . '/src/Infrastructure/TagRepository.php'));
    $at = strpos($repo, 'public function candidates(');
    $cand = $at === false ? '' : substr($repo, $at, 4000);
    foreach (["\$filter['category']", "\$filter['type']", "\$filter['badge']", "\$filter['search']", "\$filter['members']"] as $key) {
        $r->assert(strpos($cand, $key) !== false, 'the bulk tool filters by ' . trim($key, "\$filter[']"));
    }
    $r->assert(strpos($cand, "pSQL(trim((string) \$filter['search']))") !== false, 'a typed name is escaped');
    $r->assert(stripos($cand, 'price') === false, 'and no filter reads a price: the module reads none');
    $r->assert(strpos($cand, "return ['rows' => [], 'total' => 0];") !== false,
        'without twizabadges, the badge filter finds nothing rather than failing');
    $r->assert(strpos($ctrl, "\$narrowed = \$filter['category'] > 0 || \$filter['type'] > 0 || \$filter['badge'] > 0 || \$filter['search'] !== '';") !== false,
        'a list is drawn only once something narrows it');

    /* ── the screen says it, in both languages ── */
    $tpl = (string) file_get_contents($tags . '/views/templates/admin/tags.tpl');
    $r->assert(strpos($tpl, 'name="ts_accept[]"') !== false && strpos($tpl, "value=\"{\$row.id_product|intval}:{\$sug.id|intval}\"") !== false,
        'each suggestion is a box a person ticks');
    $sources = [];
    preg_match_all("~\\{l s='((?:[^'\\\\]|\\\\.)*)'[^}]*d='Modules\\.Twizatags\\.Admin'~", $tpl, $m);
    foreach ($m[1] as $s) { $sources[stripslashes($s)] = true; }
    foreach (['%count% product(s) added to the collection.', '%count% product(s) removed from the collection.', '%count% suggestion(s) accepted.'] as $s) {
        $r->assert(strpos($ctrl, "'" . $s . "'") !== false, 'the screen says « ' . $s . ' »');
        $sources[$s] = true;
    }
    $missing = [];
    foreach (['fr-FR', 'ar-SA'] as $loc) {
        $xlf = (string) file_get_contents($tags . '/translations/' . $loc . '/ModulesTwizatagsAdmin.' . $loc . '.xlf');
        foreach (array_keys($sources) as $s) {
            if (strpos($xlf, 'id="' . sha1($s) . '"') === false) { $missing[] = $loc . ': ' . $s; }
        }
    }
    $r->assertSame([], $missing, 'every sentence of the screen has its French and Arabic unit');

    $r->assert(strpos((string) file_get_contents(twiza_decisions_md()), 'Step 3 done') !== false,
        'DECISIONS.md records step 3');
});


$r->test('1032. A seasonal collection opens and closes on its days, and the module only undoes what it did (ADR-328 §5)', function (TestRunner $r) {
    $tags = twiza_tags_dir();
    $W = \Twiza\Tags\Domain\SeasonWindow::class;

    /* ── WHERE TODAY STANDS: both days included ── */
    $r->assertSame('always', $W::state(null, null, '2026-10-04'), 'no days: not seasonal');
    $r->assertSame('upcoming', $W::state('2026-10-05', '2026-10-09', '2026-10-04'), 'before the start: upcoming');
    $r->assertSame('open', $W::state('2026-10-04', '2026-10-09', '2026-10-04'), 'the first day is open');
    $r->assertSame('open', $W::state('2026-10-01', '2026-10-04', '2026-10-04'), 'and so is the last');
    $r->assertSame('ended', $W::state('2026-10-01', '2026-10-03', '2026-10-04'), 'the day after the end: ended');
    $r->assertSame('open', $W::state(null, '2026-10-04', '2026-10-04'), 'no start: open until the end');
    $r->assertSame('open', $W::state('2026-10-01', null, '2027-05-01'), 'no end: open from the start on');

    /* ── WHAT TO DO: only undo what the season did ── */
    $r->assertSame('off', $W::decide('ended', true, false), 'an active collection out of season is switched off');
    $r->assertSame('on', $W::decide('open', false, true), 'one the season switched off comes back in season');
    $r->assertSame('leave', $W::decide('open', false, false), 'one a PERSON switched off stays off, whatever its days');
    $r->assertSame('leave', $W::decide('open', true, false), 'an active one in season is left');
    $r->assertSame('leave', $W::decide('upcoming', false, true), 'and one already off out of season');
    $r->assertSame('on', $W::decide('always', false, true), 'clearing the days gives back what the season took');

    /* ── what cannot be saved ── */
    $r->assert($W::refusal('2026-10-09', '2026-10-04') !== '', 'an end before the start is refused');
    $r->assert($W::refusal('04/10/2026', '') !== '', 'and a date not written YYYY-MM-DD');
    $r->assert($W::refusal('2026-02-30', '') !== '', 'and a day that does not exist');
    $r->assertSame('', $W::refusal('', ''), 'two empty days clear the season');

    /* ── NO CRON: the storefront looks, at most every ten minutes, and never breaks a page ── */
    $svc = strip_php_comments((string) file_get_contents($tags . '/src/Application/SeasonService.php'));
    $r->assertSame(600, \Twiza\Tags\Application\SeasonService::CHECK_EVERY, 'at most once every ten minutes');
    $r->assert(strpos($svc, '$now - (int) \Configuration::get(self::CFG_CHECKED) < self::CHECK_EVERY') !== false,
        'the time of the last look is kept and read');
    $main = strip_php_comments((string) file_get_contents($tags . '/twizatags.php'));
    $r->assert((bool) preg_match('~try \{\s*\(new SeasonService\(\)\)->applyIfDue\(time\(\)\);\s*\} catch \(\\\\Throwable \$e\)~', $main),
        'the header applies the seasons inside a try: a late season never takes a page down');
    $r->assert(strpos($svc, 'new \Category($idTag)') !== false && strpos($svc, '$category->update()') !== false,
        'a collection is switched through PrestaShop\'s Category, so menus, filters and its page follow');
    $r->assert(stripos($svc, 'category_product') === false && strpos($svc, 'addToCategories') === false && strpos($svc, 'deleteCategory') === false,
        'and its products are never touched');
    $r->assert(strpos($svc, 'FacetCache::invalidate();') !== false, 'the filter counts are dropped when a collection changes');

    /* ── a person's change wins ── */
    $ctrl = strip_php_comments((string) file_get_contents($tags . '/controllers/admin/AdminTwizaTagsController.php'));
    $r->assert(strpos($ctrl, "'save_season' => 'edit'") !== false, 'saving a season needs the edit right');
    $r->assert(strpos($ctrl, 'if ($active !== $wasActive) {') !== false && strpos($ctrl, '$this->seasons->releaseByHand($idTag);') !== false,
        'switching a collection on or off by hand takes it from the season; a rename alone does not');

    /* ── the table, kept ── */
    $sql = (string) file_get_contents($tags . '/sql/install.sql');
    $r->assert(strpos($sql, 'CREATE TABLE IF NOT EXISTS `PREFIX_ts_tag_season`') !== false && strpos($sql, '`hidden_by_season`') !== false,
        'install.sql creates ts_tag_season');
    $repo = strip_php_comments((string) file_get_contents($tags . '/src/Infrastructure/SeasonRepository.php'));
    $r->assert(stripos($repo, 'DELETE') === false && strpos($repo, '->delete(') === false, 'a season is cleared by emptying its days, never deleted');
    $r->assert(strpos((string) file_get_contents($tags . '/upgrade/upgrade-1.1.0.php'), 'ts_tag_season') !== false
        && preg_match("~public const MODULE_VERSION = '([0-9.]+)';~", $main, $v) === 1 && version_compare($v[1], '1.1.0', '>='),
        'twizatags 1.1.0 creates it on upgrade');

    /* ── the screen, in both languages ── */
    $tpl = (string) file_get_contents($tags . '/views/templates/admin/tags.tpl');
    $r->assert(strpos($tpl, 'name="ts_starts_on"') !== false && strpos($tpl, 'name="ts_ends_on"') !== false, 'the screen asks for the two days');
    $sources = [];
    preg_match_all("~\\{l s='((?:[^'\\\\]|\\\\.)*)'[^}]*d='Modules\\.Twizatags\\.Admin'~", $tpl, $m);
    foreach ($m[1] as $s) { $sources[stripslashes($s)] = true; }
    preg_match_all("~(?:'message' => |\\? |: |return )'((?:[^'\\\\]|\\\\.)+\\.)'~", $svc . strip_php_comments((string) file_get_contents($tags . '/src/Domain/SeasonWindow.php')), $m);
    foreach ($m[1] as $s) { $sources[stripslashes($s)] = true; }
    $missing = [];
    foreach (['fr-FR', 'ar-SA'] as $loc) {
        $xlf = (string) file_get_contents($tags . '/translations/' . $loc . '/ModulesTwizatagsAdmin.' . $loc . '.xlf');
        foreach (array_keys($sources) as $s) {
            if (strpos($xlf, 'id="' . sha1($s) . '"') === false) { $missing[] = $loc . ': ' . $s; }
        }
    }
    $r->assert(isset($sources['Season saved.'], $sources['The end cannot come before the start.']), 'the season\'s sentences are read');
    $r->assertSame([], $missing, 'and every one has its French and Arabic unit');

    $r->assert(strpos((string) file_get_contents(twiza_decisions_md()), 'Step 4 done') !== false,
        'DECISIONS.md records step 4');
});


$r->test('1034. A collection opens like an Etsy category, and a search narrows by collection (ADR-328 §6)', function (TestRunner $r) {
    $tags = twiza_tags_dir();
    $theme = twiza_theme_dir() . '/twiza';
    $F = \Twiza\Tags\Domain\FacetQuery::class;

    /* ── the `q=` of ps_facetedsearch, written and read the same way ── */
    $r->assertSame('Type-Bracelet', $F::serialize(['Type' => ['Bracelet']]), 'a chip writes the « Type » filter\'s own query');
    $r->assertSame('Type-Tapis\-de\-table/Prix-10-20', $F::serialize(['Type' => ['Tapis-de-table'], 'Prix' => ['10', '20']]),
        'a dash inside a value is escaped, groups are split by a slash');
    $r->assertSame(['النوع' => ['a-b', 'c']], $F::unserialize($F::serialize(['النوع' => ['a-b', 'c']])), 'and it reads back what it wrote, in Arabic too');
    $r->assert($F::selects('Type-Bracelet/Prix-Dh-10-20', 'Type', 'Bracelet'), 'the chip of a chosen Type is marked');
    $r->assert(!$F::selects('Type-Collier', 'Type', 'Bracelet'), 'and only that one');

    /* ── the round chips: a collection with no shelves, at least two Types ── */
    $main = strip_php_comments((string) file_get_contents($tags . '/twizatags.php'));
    $at = strpos($main, 'protected function typeCircles(int $idLang): array');
    $body = $at === false ? '' : substr($main, $at, 2400);
    $r->assert(strpos($body, 'ShelfMap::hasShelves($idCollection)') !== false && strpos($body, '!== self::FAMILIES_ROOT') !== false,
        'only on a collection, and not on one that already has its strip of shelves');
    $r->assert(strpos($body, 'count($types) < 2') !== false, 'one Type alone is not worth a row');
    $r->assert(strpos($body, "'home_default'") !== false && strpos($body, 'FacetQuery::serialize([$label => [$type[\'name\']]])') !== false,
        'each chip shows a product\'s photo and opens this page filtered by its Type');
    $repo = strip_php_comments((string) file_get_contents($tags . '/src/Infrastructure/CollectionTypesRepository.php'));
    $r->assert(strpos($repo, 'p.`active` = 1') !== false && strpos($repo, "p.`visibility` IN (\\'both\\', \\'catalog\\')") !== false,
        'counting only the products a visitor can see');
    $r->assert(preg_match('~INSERT|UPDATE |DELETE|->insert\(|->update\(|->delete\(~i', $repo) === 0 && stripos($repo, 'price') === false,
        'reading nothing but names, counts and a photo');

    /* ── the search: the shop's own, narrowed ── */
    $provider = strip_php_comments((string) file_get_contents($tags . '/src/Infrastructure/CollectionSearchProvider.php'));
    $r->assert((bool) preg_match('~try \{\s*return \$this->narrowed\(\$context, \$query\);\s*\} catch \(\\\\Throwable \$e\) \{\s*return \$this->core->runQuery\(\$context, \$query\);~', $provider),
        'on any failure the search answers exactly as the shop would');
    $r->assert(strpos($provider, '$this->core->runQuery($context, $all)') !== false,
        'the matches and their order are the shop\'s own search');
    $r->assert(strpos($provider, "public const PARAM = 'tw_c';") !== false && strpos($provider, '$params + [self::PARAM => $idCollection]') !== false,
        'a chip keeps the words typed and names its collection');
    $r->assert(strpos($provider, 'array_slice($products, ($page - 1) * $perPage, $perPage)') !== false
        && strpos($provider, 'setTotalProductsCount(count($products))') !== false, 'the page asked for is cut from what remains');
    $r->assert(stripos(preg_replace('~/\*.*?\*/~s', '', $provider), 'price') === false, 'and no price is read');
    $at = strpos($main, 'public function hookProductSearchProvider($params)');
    $hook = $at === false ? '' : substr($main, $at, 900);
    $r->assert(strpos($hook, "->getQueryType() !== 'search'") !== false, 'only a search is taken: a category stays ps_facetedsearch\'s');
    $r->assert(strpos($main, "'productSearchProvider',") !== false
        && strpos((string) file_get_contents($tags . '/upgrade/upgrade-1.3.0.php'), "registerHook('productSearchProvider')") !== false,
        'twizatags 1.3.0 registers it');

    /* ── the theme draws both, outside what the filters rewrite ── */
    $category = (string) file_get_contents($theme . '/templates/catalog/listing/category.tpl');
    $r->assert(strpos($category, "{include file='module:twizatags/views/templates/hook/type_circles.tpl' circles=\$ts_type_circles|default:[]}") !== false,
        'the category page includes the round chips');
    $search = (string) file_get_contents($theme . '/templates/catalog/listing/search.tpl');
    $r->assert(strpos($search, 'tags=$ts_search_collections|default:[]') !== false, 'the search page includes the collection chips');
    $css = (string) file_get_contents($theme . '/assets/css/twiza.4.css');
    $r->assert(strpos($css, '.tw-circles__photo{') !== false && strpos($css, 'border-radius:50%') !== false
        && strpos($css, 'overflow-x:auto') !== false, 'round photos, in a row that scrolls sideways');

    /* ── in both languages ── */
    $missing = [];
    foreach (['fr-FR', 'ar-SA'] as $loc) {
        $xlf = (string) file_get_contents($tags . '/translations/' . $loc . '/ModulesTwizatagsShop.' . $loc . '.xlf');
        foreach (['Browse by type', 'Refine by collection', 'All', 'Browse by tag'] as $s) {
            if (strpos($xlf, 'id="' . sha1($s) . '"') === false) { $missing[] = $loc . ': ' . $s; }
        }
    }
    $r->assertSame([], $missing, 'every word a visitor reads has its French and Arabic unit');

    $r->assert(strpos((string) file_get_contents(twiza_decisions_md()), 'Step 6 done') !== false,
        'DECISIONS.md records step 6');
});


$r->test('1035. The Marketplace opens as Etsy opens its home — every section read from the catalogue (ADR-329)', function (TestRunner $r) {
    $tags = twiza_tags_dir();
    $theme = twiza_theme_dir() . '/twiza';
    $svc = strip_php_comments((string) file_get_contents($tags . '/src/Application/MarketplaceShowcase.php'));
    $repo = strip_php_comments((string) file_get_contents($tags . '/src/Infrastructure/ShowcaseRepository.php'));
    $main = strip_php_comments((string) file_get_contents($tags . '/twizatags.php'));

    /* ── only on the Marketplace's first, unfiltered page; never breaks it ── */
    $at = strpos($main, 'protected function assignShowcase()');
    $body = $at === false ? '' : substr($main, $at, 1100);
    $r->assert(strpos($body, "(int) Configuration::get('PS_HOME_CATEGORY')") !== false
        && strpos($body, "(int) Tools::getValue('page', 1) > 1") !== false && strpos($body, "(string) Tools::getValue('q') !== ''") !== false,
        'the showcase is the Marketplace\'s first page with no filter, and only that');
    $r->assert(strpos($body, 'catch (\Throwable $e)') !== false, 'a failure there leaves the listing as it was');

    /* ── read from the catalogue: no id, the featured collection by season, then by slug ── */
    $r->assert(strpos($svc, "public const FEATURED_SLUG = 'cadeaux-coffrets';") !== false
        && strpos($svc, 'SeasonWindow::OPEN') !== false, 'the featured collection is the one in season, else Cadeaux & Coffrets by its slug, else the largest');
    $r->assert(preg_match('~\b(20[0-9]|21[0-9]|19[0-9])\b~', preg_replace('~/\*.*?\*/~s', '', $svc . $repo)) === 0,
        'no category id is written in the showcase');
    $r->assert(strpos($svc, 'TagRepository::tagRoot()') !== false && strpos($svc, 'TagRepository::universeRoot()') !== false,
        'collections and univers come from their configured roots');

    /* ── prices only through PrestaShop's presenter; the repository reads none ── */
    $r->assert(strpos($svc, 'new \ProductPresenterFactory($this->context)') !== false && strpos($svc, 'new \ProductAssembler($this->context)') !== false,
        'products are presented by PrestaShop\'s own presenter, as every card');
    $r->assert(stripos($repo, 'price') === false, 'the showcase\'s queries read no price');
    $r->assert(preg_match('~INSERT|UPDATE |DELETE|->insert\(|->update\(|->delete\(~i', $repo) === 0, 'and write nothing');
    $r->assert(strpos($repo, "p.`visibility` IN (\\'both\\', \\'catalog\\')") !== false && strpos($repo, 'p.`active` = 1') !== false,
        'only products a visitor can see');

    /* ── photos: chosen to fill, never repeated ── */
    $r->assert(strpos($repo, 'min(min($size[0], $size[1]), 1000) - abs(log($size[0] / $size[1])) * 300') !== false,
        'a photo is judged on its original file: its short side, less a penalty for an extreme ratio');
    $r->assert(strpos($svc, 'withGoodPhotos(') !== false && strpos($svc, '$this->used[] = $best;') !== false,
        'small originals are left out, and a photo is shown once on the page');

    /* ── the theme: the showcase takes the photo band's place; the listing stays ── */
    $category = (string) file_get_contents($theme . '/templates/catalog/listing/category.tpl');
    $r->assert(strpos($category, "{if !empty(\$category.is_root_category) && !empty(\$ts_market)}") !== false
        && strpos($category, "{include file='catalog/_partials/tw-market-home.tpl'}") !== false, 'the Marketplace root draws the showcase');
    $r->assert(strpos($category, "{if !empty(\$ts_is_marketplace) && empty(\$ts_market)}") !== false,
        'and the family chips only when there is no showcase');
    $tpl = (string) file_get_contents($theme . '/templates/catalog/_partials/tw-market-home.tpl');
    $r->assert(preg_match('~\b(20[0-9]|19[0-9])\b~', preg_replace('~\{\*.*?\*\}~s', '', $tpl)) === 0, 'the template names no id');
    $r->assert(strpos($tpl, "{l s='Delivery is free everywhere in Morocco, and you pay in cash on delivery.'") !== false,
        'what TWIZA is states the commerce facts: free delivery in Morocco, cash on delivery');

    /* ── every heading in both languages ── */
    preg_match_all("~\\{l s='((?:[^'\\\\]|\\\\.)*)' d='Modules\\.Twizatags\\.Shop'~", $tpl, $m);
    $missing = [];
    foreach (['fr-FR', 'ar-SA'] as $loc) {
        $xlf = (string) file_get_contents($tags . '/translations/' . $loc . '/ModulesTwizatagsShop.' . $loc . '.xlf');
        foreach ($m[1] as $s) {
            if (strpos($xlf, 'id="' . sha1(stripslashes($s)) . '"') === false) { $missing[] = $loc . ': ' . $s; }
        }
    }
    $r->assert(count($m[1]) >= 12, 'the showcase\'s sentences are read');
    $r->assertSame([], $missing, 'and every one has its French and Arabic unit');

    $r->assert(strpos((string) file_get_contents(twiza_decisions_md()), 'ADR-329') !== false, 'DECISIONS.md records ADR-329');
});


$r->test('1036. The collections stand under the header, as Etsy\'s sections — beside PrestaShop\'s main menu, never instead of it (ADR-330)', function (TestRunner $r) {
    $tags = twiza_tags_dir();
    $theme = twiza_theme_dir() . '/twiza';
    $main = strip_php_comments((string) file_get_contents($tags . '/twizatags.php'));
    $at = strpos($main, 'protected function assignCollectionBar()');
    $body = $at === false ? '' : substr($main, $at, 2600);
    $r->assert(strpos($body, '`id_parent` = \' . self::FAMILIES_ROOT . \' AND c.`active` = 1') !== false
        && strpos($body, "p.`visibility` IN (\\'both\\', \\'catalog\\')") !== false,
        'every active collection holding a visible product');
    $r->assert(strpos($body, 'ORDER BY c.`position` ASC') !== false, 'in the back office\'s category order, which the owner moves');
    $r->assert(strpos($body, '$id === $current || $id === $parent') !== false, 'the collection being read, or whose shelf is read, is marked');
    $r->assert(strpos($body, 'catch (\Throwable $e)') !== false, 'a failure leaves a page without the bar, never a broken page');

    $header = (string) file_get_contents($theme . '/templates/_partials/header.tpl');
    $r->assert(strpos($header, "{widget name='ps_mainmenu'}") !== false, 'PrestaShop\'s main menu is still drawn');
    $r->assert(strpos($header, "{include file='module:twizatags/views/templates/hook/collection_bar.tpl' collections=\$ts_collection_bar|default:[]}") !== false
        && strpos($header, 'collection_bar.tpl') > strpos($header, "{widget name='ps_mainmenu'}") && strpos($header, 'collection_bar.tpl') < strpos($header, '</header>'),
        'and the collection bar is a second row inside the fixed header, under it');

    $css = (string) file_get_contents($theme . '/assets/css/twiza.4.css');
    $r->assert(strpos($css, ':root:has(#tw-catbar){ --tw-top:calc(var(--tw-header-h) + var(--tw-catbar-h)); }') !== false
        && strpos($css, 'body{ padding-top:var(--tw-top); }') !== false,
        'the page moves down by the bar only when the bar is there');
    $r->assert(strpos($css, 'body{ padding-top:var(--tw-header-h); }') === false, 'no offset still reads the one-row height');
    $r->assert(strpos($css, '.tw-catbar__list{') !== false && strpos($css, 'overflow-x:auto') !== false, 'names that do not fit scroll sideways');

    foreach (['fr-FR', 'ar-SA'] as $loc) {
        $xlf = (string) file_get_contents($tags . '/translations/' . $loc . '/ModulesTwizatagsShop.' . $loc . '.xlf');
        $r->assert(strpos($xlf, 'id="' . sha1('Collections') . '"') !== false, $loc . ' names the bar');
    }
    $r->assert(strpos((string) file_get_contents(twiza_decisions_md()), 'ADR-330') !== false, 'DECISIONS.md records ADR-330');
});

exit($r->summary());
