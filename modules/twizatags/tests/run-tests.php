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
 * Topics: 1019, 1020, 1031, 1032, 1034, 1035, 1036, 1023, 1025, 1046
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
    $r->assert(strpos($provider, '$full = $this->inner->runQuery($context, $all);') !== false
        && strpos($provider, '$this->inner = $inner ?: $core;') !== false,
        'the matches are the shop\'s own search, through the filters\' provider when the search page has filters (ADR-340)');
    $r->assert(strpos($provider, "\$this->inner !== \$this->core && \$query->getSortOrder()->getField() === 'position'") !== false
        && strpos($provider, "new SortOrder('product', 'position', 'desc')") !== false
        && strpos($provider, '$this->core->runQuery($context, $ranking)') !== false,
        '« Le plus pertinent » under the filters is the shop\'s own ranking, not the catalogue position');
    $r->assert(strpos($provider, '$result->setFacetCollection($full->getFacetCollection());') !== false
        && strpos($provider, '$result->setEncodedFacets($full->getEncodedFacets());') !== false,
        'the filters\' facets and their state are handed on');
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
    $r->assert(strpos($hook, '$this->filtersProvider($query)') !== false
        && strpos($main, "Module::isEnabled('ps_facetedsearch')") !== false
        && strpos($main, '->hookProductSearchProvider([\'query\' => $query])') !== false,
        'the filters\' provider is asked for this search, and nothing when the module is off or the search page has no filter set');
    $r->assert(strpos($main, '&& $this->searchProviderFirst()') !== false
        && strpos((string) file_get_contents($tags . '/upgrade/upgrade-1.5.0.php'), 'return $module->searchProviderFirst();') !== false
        && strpos($main, 'SET `position` = 1 WHERE `id_hook` = ') !== false,
        'this module answers the search before ps_facetedsearch, on install and from 1.5.0');
    $faceted = strip_php_comments((string) file_get_contents($tags . '/src/Infrastructure/FacetedCollectionSearchProvider.php'));
    $r->assert(strpos($faceted, 'implements ProductSearchProviderInterface, FacetsRendererInterface') !== false
        && strpos($faceted, 'return $this->search->runQuery($context, $query);') !== false
        && strpos($faceted, '$this->renderer->renderFacets($context, $result)') !== false
        && strpos($faceted, '$this->renderer->renderActiveFilters($context, $result)') !== false,
        'with filters, the search is the collection search and the filters are drawn by ps_facetedsearch (the theme\'s facets.tpl), not the core fallback');
    $r->assert(strpos($main, '? new FacetedCollectionSearchProvider($search, $filters)') !== false
        && strpos($main, ': $search;') !== false, 'without filters, the collection search alone, as before');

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
    /* 2026-10-13 (ADR-340 step 2): the bar left its row; the collections are
       the « Sélections » entry of the categories menu, inside the header. */
    $menu = (string) file_get_contents($theme . '/templates/_partials/tw-categories.tpl');
    $r->assert(strpos($header, "{include file='_partials/tw-categories.tpl'}") !== false
        && strpos($header, '_partials/tw-categories.tpl') < strpos($header, '</header>')
        && strpos($menu, '$ts_collection_bar|default:$st_header_bar|default:[]') !== false,
        'and the collections are the categories menu\'s « Sélections », inside the fixed header');

    $css = (string) file_get_contents($theme . '/assets/css/twiza.4.css');
    $r->assert(strpos($css, ':root:has(#tw-catbar){ --tw-top:calc(var(--tw-header-h) + var(--tw-catbar-h)); }') !== false
        && strpos($css, 'body{ padding-top:calc(var(--tw-top) + 1px); }') !== false,   /* + the header's 1px border, 2026-10-13 */
        'the page moves down by the bar only when the bar is there');
    $r->assert(strpos($css, 'body{ padding-top:var(--tw-header-h); }') === false, 'no offset still reads the one-row height');
    $r->assert(strpos($css, '.tw-catbar__list{') !== false && strpos($css, 'overflow-x:auto') !== false, 'names that do not fit scroll sideways');

    foreach (['fr-FR', 'ar-SA'] as $loc) {
        $xlf = (string) file_get_contents($tags . '/translations/' . $loc . '/ModulesTwizatagsShop.' . $loc . '.xlf');
        $r->assert(strpos($xlf, 'id="' . sha1('Collections') . '"') !== false, $loc . ' names the bar');
    }
    $r->assert(strpos((string) file_get_contents(twiza_decisions_md()), 'ADR-330') !== false, 'DECISIONS.md records ADR-330');
});


$r->test('1023. Three more families become shelves — by the Type a person entered, never by a name', function (TestRunner $r) {
    /* From the mockup `ex_twiza.jpeg`, approved by the owner on 2026-10-02 for
       Mode & Accessoires (207), Beauté & Soin (214) and Produits du terroir
       (215). The method is the one « Tapis & Textile » proved (topic 1020 and
       bin/catalog/split-tapis-textile.php); this guards that it was copied
       whole, not in part. */

    $split = (string) file_get_contents(twiza_tags_dir() . '/bin/catalog/split-family.php');
    $facets = (string) file_get_contents(twiza_tags_dir() . '/bin/catalog/facets-family.php');

    $r->assert($split !== '' && $facets !== '', 'both scripts exist');

    /* The map itself moved into Domain\Tag\ShelfMap (ADR-326, topic 1024):
       the script reads it, and these assertions read it there. */
    $SM = \Twiza\Tags\Domain\ShelfMap::class;
    $familyShelves = [];

    foreach ([207, 214, 215] as $idFamily) {
        foreach ($SM::shelves($idFamily) as $slug => $shelf) {
            $familyShelves[$slug . '@' . $idFamily] = $shelf + ['slug' => $slug];
        }
    }

    /* ── THE DISTRIBUTION IS READ, NOT INVENTED ── */
    $r->assert(strpos($split, 'const FEATURE_TYPE = \Twiza\Tags\Domain\ShelfMap::FEATURE_TYPE;') !== false
        && $SM::FEATURE_TYPE === 7, 'it reads the Type feature, id 7');
    $r->assert(strpos($split, 'product_lang') === false,
        'and never a product NAME — the Type a person entered is the only thing that decides');
    $r->assert(strpos($split, "ARRÊT : la somme ne retombe pas sur le nombre de produits.") !== false,
        'placed + unplaced must equal the family, or it stops before writing');
    $r->assert(strpos($split, 'range sur {$seen[$t]} et sur {$slug}') !== false,
        'a Type that ranges onto two shelves stops it — the order of an array must not decide');

    /* The approved list completes the Type; it never contradicts it. */
    $r->assert(strpos($split, "--extra=") !== false, 'an approved list can be applied later with --extra');
    $r->assert(strpos($split, 'la liste ne le contredit pas') !== false,
        'and a row aimed at a product that carries a Type is ignored');

    /* ── WHAT IS DELIBERATELY NOT PLACED ── */
    $allTypes = array_merge(...array_values(array_map(static function (array $shelf) {
        return $shelf['types'];
    }, $familyShelves)));
    $r->assert($allTypes !== [] && !in_array('Coffret', $allTypes, true),
        'a coffret holds several shelves, so it is placed on none (it stays in Cadeaux & Coffrets)');

    /* ── THE NESTED SET ── */
    $r->assert(strpos($split, 'new Category()') !== false && preg_match('~INSERT\s+INTO\s+`?\{?\$?P?\}?category`~i', $split) === 0,
        'categories are created through the Category object, never an INSERT');
    $regen = strpos($split, 'Category::regenerateEntireNtree();');
    $r->assert($regen !== false, 'the tree is regenerated');
    $r->assert($regen !== false && strpos($split, 'ARBRE INCOHÉRENT', $regen) !== false,
        'and ASSERTED afterwards: inverted nodes, duplicate nleft, a child outside its parent');

    /* ── THE LEDGER COMES FIRST ── */
    $ledgerAt = strpos($split, '$saveLedger();');
    $createAt = strpos($split, '$category->add()');
    $r->assert($ledgerAt !== false && $createAt !== false && $ledgerAt < $createAt,
        'the rollback ledger is written before the first category is created');
    $r->assert(strpos($split, "\$ledger['runs'] = (array) (\$previous['runs'] ?? []);") !== false,
        'and it accumulates — the 203 ledger was once overwritten by its own second run');

    /* 214 holds eight since « Maquillage » (owner, 2026-10-02). */
    foreach ([207 => 7, 214 => 8, 215 => 7] as $family => $shelfCount) {
        $ledger = json_decode((string) @file_get_contents(twiza_tags_dir() . '/bin/catalog/rollback-family-' . $family . '.json'), true);
        $r->assert(is_array($ledger) && (int) ($ledger['parent'] ?? 0) === $family
            && count((array) ($ledger['categories'] ?? [])) === $shelfCount && count((array) ($ledger['links'] ?? [])) > 0,
            'the ledger of ' . $family . ' records its ' . $shelfCount . ' shelves and their links');
    }

    /* ── EVERY SHELF IS NAMED IN ARABIC ── */
    $r->assertSame(22, count($familyShelves), 'twenty-two shelves are declared');

    foreach ($familyShelves as $shelf) {
        $r->assert(preg_match('~\p{Arabic}~u', (string) ($shelf['name']['ar'] ?? '')) === 1,
            '« ' . $shelf['name']['fr'] . ' » has an Arabic name');
    }

    /* ── THE FILTERS, AND THE COLUMN THAT MADE THEM INVISIBLE ── */
    $r->assert(strpos($facets, "'controller' => 'category',") !== false,
        "every layered_category row carries controller = 'category', or the front reads none of them");
    $r->assert(strpos($facets, 'invalidateLayeredFilterBlockCache()') !== false
        && stripos($facets, 'DELETE FROM') === false,
        "the faceted search's cache is invalidated through its own API, never by a DELETE of ours");
    $r->assert(strpos($facets, "'type' => 'category', 'id_value' => 0, 'position' => 0") !== false,
        'the family gains « Catégories » at the top');

    /* ── EVERY NEW SLUG HAS ITS ICON ── */
    $tpl = (string) file_get_contents(twiza_theme_dir() . '/twiza/templates/catalog/_partials/tw-shelf-strip.tpl');
    $slugs = array_column($familyShelves, 'slug');
    $r->assertSame(22, count($slugs), 'twenty-two slugs');

    foreach ($slugs as $slug) {
        $r->assert(strpos($tpl, "\$shelf.slug == '" . $slug . "'") !== false,
            'the strip draws an icon for « ' . $slug . ' » rather than the neutral one');
    }

    /* ── THE SHELVES ARE NOT TAGS ──
       Tag inheritance (ADR-323) feeds the FAMILIES from the rayons. A shelf is
       a grandchild of 202; were it a tag, a rule could be pointed at it and
       the engine would start adding and taking back shelf links. */
    $repo = (string) file_get_contents(twiza_tags_dir() . '/src/Infrastructure/TagRepository.php');
    $at = strpos($repo, 'public function isTag(int $idCategory): bool');
    $body = $at === false ? '' : substr($repo, $at, 500);
    $r->assert(strpos($body, '`id_parent` = \' . $root') !== false && strpos($body, 'nleft') === false,
        'isTag() is the DIRECT children of the tag root only — never its subtree');
});


$r->test('1025. The catalogue pages follow the mockup — a trail without the internal grouping, one row over the products, facets that fold', function (TestRunner $r) {
    /* Owner, 2026-10-02: « موافق، ابدأ بالأربعة » — the four changes drawn in
       ex_twiza.jpeg. Three of them live in the theme, one variable in this
       module; this topic guards the seams between the two, and the traps each
       change walked past. */
    $theme = twiza_theme_dir() . '/twiza/templates';
    $read = static function (string $path): string {
        return is_file($path) ? (string) file_get_contents($path) : '';
    };
    $noComments = static function (string $tpl): string {
        return (string) preg_replace('~\{\*.*?\*\}~su', '', $tpl);
    };

    /* ── 2 · THE BREADCRUMB ──
       « Familles commerciales » (202) is a grouping, not a place. The module
       names it as a URL; the theme drops whatever it is handed. */
    /* ADR-328: twizatags hands them over, beside the families. */
    $main = strip_php_comments((string) file_get_contents(twiza_tags_dir() . '/twizatags.php'));
    $r->assert(strpos($main, "'ts_internal_crumbs'") !== false, 'the module hands over the crumbs to drop');
    $r->assert(preg_match('~\'ts_internal_crumbs\',\s*\[\s*\$this->context->link->getCategoryLink\(self::FAMILIES_ROOT~', $main) === 1,
        'as the link of FAMILIES_ROOT — the same constant the shelf strip reads, not a second copy of 202');

    $crumbs = $read($theme . '/_partials/tw-crumbs.tpl');
    $r->assert($crumbs !== '', 'the trail is decided in one partial');
    $r->assert(strpos($crumbs, '$ts_internal_crumbs|default:[]') !== false, 'it reads the module\'s list, and survives the module\'s absence');
    $r->assert(strpos($crumbs, '$twiza_map.marketplace|default:2') !== false, 'Marketplace is the map\'s category, as everywhere else in the theme');
    $r->assert(strpos($crumbs, "'السوق'") !== false && strpos($crumbs, "'Marketplace'") !== false,
        'the crumb reads « السوق » in Arabic — the main menu\'s word — and « Marketplace » in French');
    $r->assert(preg_match('~\b(202|203|186|194)\b~', $noComments($crumbs)) !== 1, 'and the partial names no category id');

    $visible = $read($theme . '/_partials/breadcrumb.tpl');
    $jsonld = $read($theme . '/_partials/microdata/head-jsonld.tpl');
    foreach (['breadcrumb.tpl' => $visible, 'head-jsonld.tpl' => $jsonld] as $what => $tpl) {
        $r->assert(strpos($tpl, "{include file='_partials/tw-crumbs.tpl'}") !== false && strpos($tpl, '$twCrumbs') !== false,
            $what . ' prints the shared trail, so the page and its structured data cannot disagree');
        $r->assert(strpos($noComments($tpl), '$breadcrumb.links') === false, $what . ' no longer reads the raw trail');
    }
    $r->assert(strpos($jsonld, '|json_encode:256 nofilter') !== false, 'the JSON-LD names are JSON-encoded, not HTML-escaped into the JSON');

    $listing = $read($theme . '/catalog/listing/category.tpl');
    $r->assert(strpos($listing, "{include file='_partials/breadcrumb.tpl' twBcTop=true}") !== false,
        'below the root the trail is printed above the hero');
    $r->assert(strpos($noComments($listing), "{block name='breadcrumb'}") === false,
        'and the block named « breadcrumb » is never overridden: the partial declares one of that name, and the override recursed until PHP segfaulted');

    /* ── 1 · THE HERO ── no copy is written, the parent's picture is borrowed
       only below the root's children, and the badges still come through the
       one partial (topic 963 counts that surface). */
    $header = $read($theme . '/catalog/_partials/category-header.tpl');
    $r->assert(strpos($header, 'tw-cat-hero--card') !== false && strpos($header, '$category.is_root_category') !== false,
        'the card is decided on the core\'s root flag, present on the ajax re-render where no module variable is');
    $r->assert(strpos($header, '$category.level_depth > 2') !== false && strpos($header, '$category.id_parent') !== false,
        'a category borrows its parent\'s image only when the parent is not the Marketplace root');
    $r->assert(strpos($header, '{$category.description nofilter}') !== false && substr_count($noComments($header), 'tw-cat-hero__desc') === 1,
        'the description is the category\'s own field and nothing else');

    /* ── 3 · « SOUS-CATÉGORIES » ── dropped where the strip or the chips
       already show the children, kept where it is the only door. */
    $r->assert(preg_match('~\{block name=\'subcategory_list\'\}.*?ts_shelf_strip.*?ts_is_marketplace.*?\{\$smarty\.block\.parent\}~s', $listing) === 1,
        'the list is skipped on families, shelves and the entrance — and rendered by the parent block everywhere else');

    $entry = $read($theme . '/catalog/_partials/tw-entry-blocks.tpl');
    $r->assert(strpos($noComments($entry), "Shop by family") === false && strpos($noComments($entry), "Our universes") === false,
        'the entrance headings are no longer English source strings the core catalogue never held');
    $r->assert(strpos($entry, 'تصفّح حسب المجال') !== false && strpos($entry, 'عوالمنا') !== false
        && strpos($entry, 'Parcourir par famille') !== false && strpos($entry, 'Nos univers') !== false,
        'they read in Arabic (« مجال », the owner\'s word for a family) and in French');

    /* ── 4 · THE ROW, AND THE FACETS ── both are re-rendered by
       ps_facetedsearch at every filter click, so anything bound to them is
       bound by delegation. */
    $top = $read($theme . '/catalog/_partials/products-top.tpl');
    $r->assert(strpos($top, 'tw-ctrlbar__title') !== false && strpos($top, '$category.name') !== false,
        'the row opens with the category\'s name, read from the controller\'s own variable');

    $facets = $read(twiza_theme_dir() . '/twiza/modules/ps_facetedsearch/views/templates/front/catalog/facets.tpl');
    $js = (string) file_get_contents(twiza_theme_dir() . '/twiza/assets/js/custom.4.js');
    /* ADR-340 step 4: every section open, as on Etsy — a title the list is
       labelled by, never a list hidden behind a button */
    $r->assert(strpos($facets, '<h3 class="tw-facet__title" id="facet_h_{$_expand_id}">') !== false
        && substr_count($facets, 'aria-labelledby="facet_h_{$_expand_id}"') === 3
        && strpos($facets, '{if !$twFacetOpen} hidden{/if}') === false,
        'each facet is always open, its list labelled by its title');
    $r->assert(strpos($noComments($facets), 'data-toggle="collapse"') === false, 'bootstrap\'s collapse no longer fights the theme for it');
    $r->assert(strpos($facets, '<section class="facet clearfix tw-facet is-open{if !$_collapse} has-active{/if}"') !== false,
        'every facet is open (ADR-340), and one holding an active value is still marked so');

    /* The owner, the same day: « لا أنسى أني أريد نفس الفلتر الذي جاء في الصورة ». */
    $r->assert(strpos($facets, '{foreach from=[0,1,2,3,4,5,6,7,8,9] item=twRank}') !== false,
        'the column is ordered as drawn: Catégorie, Univers, Type, Style, Matière, Couleur, Dimensions, the rest, Prix last');
    /* « أضف خانتي اللون والمقاس للزرابي » — Couleur then Dimensions, right after Matière. */
    $colourAt = strpos($facets, "['Couleur principale', 'اللون الرئيسي']");
    $sizeAt = strpos($facets, "['Dimensions', 'المقاس']");
    $r->assert($colourAt !== false && $sizeAt !== false && $colourAt < $sizeAt
        && strpos($facets, '{assign var=twR value=5}', $colourAt) < $sizeAt,
        'Couleur principale ranks 5 and Dimensions 6, in French and in Arabic');
    $rug = (string) @file_get_contents(twiza_tags_dir() . '/bin/catalog/rug-colour-size.php');
    $r->assert(strpos($rug, 'Rien n\'est estimé d\'après une photo') !== false && strpos($rug, '--rollback') !== false,
        'rug sizes are copied from the product sheet, never estimated, and the script can take back what it wrote');
    foreach (['Catégorie', 'التصنيف', 'Univers', 'العوالم', 'Type de tapis', 'نوع الزربية', 'Style / Collection', 'النمط / المجموعة', 'Réinitialiser tout', 'إعادة تعيين الكل'] as $label) {
        $r->assert(strpos($facets, $label) !== false, 'the column says « ' . $label . ' »');
    }
    $r->assert(strpos($noComments($facets), 'id_feature') === false,
        'facets are recognised by type and name, never by a feature id');
    $r->assert(strpos($facets, 'data-name="{$facet.label}"') !== false,
        'only the visible title is renamed: data-name keeps the label the filter URLs are built from');
    $r->assert(strpos($facets, '$ts_shelf_strip') !== false && strpos($facets, 'tw-facet--shelves') !== false,
        'a shelf ticks itself among its siblings, from the strip\'s own list');
    /* ADR-340 step 4 (2026-10-13): in the drawer, « Catégories » is a tree of
       links (the way up, this one, its children) — the shelf block and the
       category boxes are not drawn beside it */
    $r->assert(strpos($js, "col.classList.toggle('has-dcat', !!nav)") !== false && strpos($js, "document.getElementById('tw-catnav')") !== false,
        'and in the drawer a tree of links takes its place, read from the bar\'s own JSON');
    $r->assert(strpos($facets, '{if $displayedFacets|count || $activeFilters|count}') !== false,
        'the panel and its reset stay while a filter is active, even with no facet left to offer');

    $chips = $read(twiza_theme_dir() . '/twiza/modules/ps_facetedsearch/views/templates/front/catalog/active-filters.tpl');
    $r->assert(strpos($chips, 'id="js-active-search-filters"') !== false && strpos($chips, 'class="js-search-link tw-chip"') !== false
        && strpos($chips, 'js-search-filters-clear-all') !== false,
        'the chips keep the id and the two hooks classic\'s script swaps and listens to');
    $r->assert(strpos($chips, 'Tout effacer') !== false && strpos($chips, 'مسح الكل') !== false,
        '« Tout effacer » / « مسح الكل »');

    /* owner, 2026-10-13: a choice applies AT ONCE — the module's own
       handlers do it; nothing intercepts them, nothing is held pending */
    $fd2 = substr($js, (int) strpos($js, 'function filterDrawer()'), (int) strpos($js, 'function quickChips()') - (int) strpos($js, 'function filterDrawer()'));
    $r->assert(strpos($fd2, 'stopPropagation') === false && strpos($fd2, 'from-xhr') === false && strpos($fd2, 'candidate') === false,
        'a choice in the filters applies at once, through the module\'s own handlers');
    /* 2026-10-12 — the filters as on Etsy (owner, Marketplace step 2): the
       column became a drawer opened from « Tous les filtres » and from quick
       chips. Its button and chips are replaced with #js-product-list-top at
       every click, so they are delegated and rebuilt, like the accordion. */
    $r->assert(preg_match('~function filterDrawer\(\).*?document\.addEventListener\(\'click\'.*?prestashop\.on\(\'updateProductList\'~s', $js) === 1,
        'the filter drawer too — its button is replaced with #js-product-list-top at every click');
    /* owner, 2026-10-13: « يجب ان يظهر جزء من الصفحة و ليس بوب آب » — no
       window over the page: a labelled region beside the products (under
       the bar on a phone), shown and hidden by « Tous les filtres » */
    $fd = substr($js, (int) strpos($js, 'function filterDrawer()'), (int) strpos($js, 'function quickChips()') - (int) strpos($js, 'function filterDrawer()'));
    $r->assert(strpos($fd, "col.setAttribute('role', 'region')") !== false && strpos($fd, "'aria-modal'") === false
        && strpos($fd, "body.classList.toggle('tw-filters-open', open)") !== false && strpos($fd, "var open = false;") !== false,
        'the filters are part of the page — a region under the bar, hidden until « Tous les filtres », never a modal window');
    /* the search page review (2026-10-13): three faults found on category pages too */
    $r->assert(strpos($fd, "history.replaceState({ current_url: location.href }, '', location.href)") !== false && strpos($fd, '!history.state') !== false,
        '« Précédent » after a filter comes back to the page as it first came (classic reloads a state\'s current_url; the first entry had none)');
    $r->assert(strpos($fd, "document.addEventListener('focusin'") !== false && strpos($fd, 'function refocus()') !== false
        && strpos($fd, 'paintPrices(); place(); refocus(); }') !== false && strpos($fd, 'target.focus({ preventScroll: true })') !== false,
        'the keyboard focus stays on the value just ticked when the module redraws the filters');
    $r->assert(strpos($fd, 'cats.hidden = !nav;') !== false, 'no empty « Catégories » region where there is no tree (the search page)');
    $drawerCss = $read(twiza_theme_dir() . '/twiza/assets/css/twiza.4.css');
    $r->assert(strpos($js, "body.classList.add('tw-drawer-ready')") !== false
        && strpos($drawerCss, "body:not(.tw-drawer-ready) .tw-tb__all,\nbody:not(.tw-drawer-ready) .tw-tb__chips{ display:none; }") !== false,   /* ADR-340 step 3 */
        'without the script the column stays a column and no dead chip is drawn');
    $top = $read(twiza_theme_dir() . '/twiza/templates/catalog/_partials/products-top.tpl');
    $r->assert(strpos($top, 'id="tw_filters_open"') !== false && strpos($top, 'id="search_filter_toggler"') === false,
        'the drawer button is not classic\'s toggler, whose script would hide the listing on a phone');
    foreach (['Tous les filtres', 'كل عوامل التصفية', 'Masquer les filtres', 'إخفاء عوامل التصفية', 'Réinitialiser', 'Toutes les catégories'] as $label) {
        $r->assert(strpos($top, $label) !== false, 'the drawer says « ' . $label . ' »');
    }
    $sort = $read(twiza_theme_dir() . '/twiza/templates/catalog/_partials/sort-orders.tpl');
    /* the spec's words since ADR-340 step 3 (2026-10-13) */
    foreach (['Le plus pertinent', 'Prix croissant', 'Prix décroissant', 'Plus récents', 'Meilleures ventes',
              'الأكثر صلة', 'السعر تصاعديًا', 'السعر تنازليًا', 'الأحدث', 'الأكثر مبيعاً'] as $label) {
        $r->assert(strpos($sort, $label) !== false, 'the sort offers « ' . $label . ' »');
    }
    $r->assert(strpos($sort, 'product.date_add.desc') !== false && strpos($sort, "'reference") === false,
        'newest first is offered, a sort by reference is not');
    /* 2026-10-12 — the filters' logic as on Etsy (owner, Marketplace step 3):
       six values and « Voir plus », a find box on long lists, the price as
       ranges and a typed min / max — sent the way the module's slider sends
       it, so its ajax and its URL stay the module's. */
    foreach (['Voir plus (', 'عرض المزيد (', 'Voir moins', 'عرض أقل', 'Chercher dans', 'ابحث في',
              'Prix minimum', 'أدنى سعر', 'Appliquer', 'تطبيق', 'En dirhams, livraison gratuite', 'بالدرهم، والتوصيل مجاني'] as $label) {
        $r->assert(strpos($facets, $label) !== false, 'the panel says « ' . $label . ' »');
    }
    $r->assert(strpos($facets, '{if $twIdx > 6 && !$filter.active} class="tw-facet__extra"{/if}') !== false,
        'a ticked value is never folded behind « Voir plus »');
    $r->assert(strpos($fd2, 'data-slider-encoded-url') !== false && strpos($fd2, "window.prestashop.emit('updateFacets', url)") !== false
        && strpos($fd2, 'function refresh() { words(); buildCats(); restoreMore();') !== false && strpos($fd2, "prestashop.on('updateProductList', function () { setTimeout(refresh, 0); })") !== false,
        'the price is sent as the slider sends it, and « Voir plus » survives a re-render');
    $r->assert(strpos($drawerCss, 'body:not(.tw-drawer-ready) :is(.tw-facet__find,.tw-facet__more,.tw-price){ display:none; }') !== false,
        'without the script every value shows and the slider stays');
    /* 2026-10-12 — the home hero goes full frame (owner: option A « after I
       upload landscape photos »). It must switch on with the photos, never
       before: the slides were portrait, and stretched they blurred. */
    $idx = $read(twiza_theme_dir() . '/twiza/templates/index.tpl');
    $r->assert(strpos($idx, '<section class="hero bg-cream{if !empty($T.hero_full)} hero--full{/if}">') !== false,
        'the hero takes hero--full only when twizacontent says so');
    $r->assert(strpos($drawerCss, '.twiza-home .hero--full .hero__media{ position:absolute; inset:0; z-index:0; }') !== false,
        'and only that class lays the photo under the whole hero');
    $tc = $read(dirname(twiza_tags_dir()) . '/twizacontent/twizacontent.php');
    $r->assert(strpos($tc, 'const HERO_FULL_MIN_WIDTH = 1920;') !== false && strpos($tc, '$w >= $h * 1.3') !== false
        && strpos($tc, "\$data['hero_full'] = \$this->heroFullFrame(\$iso)['on'];") !== false,
        'full frame needs every slide landscape (≥1.3) and ≥1 920px wide');
    /* 2026-10-12 — Marketplace step 6, measured with axe-core (WCAG 2.2 AA):
       0 violations left in the card, drawer, chips, sort, search box and
       showcase. The two tokens that got there must not drift back. */
    $r->assert(strpos($drawerCss, '--muted:#6B6157;') !== false, '--muted is #6B6157 (5.66:1 on cream; #7C7167 was 4.45)');
    $r->assert(strpos($drawerCss, '--accent-ink:#A8560A;') !== false, '--accent-ink carries orange TEXT and focus rings (5.25:1); --accent-deep is 2.9:1');
    $etsy = substr($drawerCss, (int) strpos($drawerCss, 'PRODUCT CARD — AS ON ETSY'));
    $r->assert(strpos($etsy, 'var(--accent-deep)') === false, 'nothing written for the Marketplace since uses the 2.9:1 orange');
    $r->assert(strpos($drawerCss, '@media (pointer:coarse)') !== false && strpos($drawerCss, '.facet-label a{ display:flex; align-items:center; flex:1 1 auto; min-height:28px; }') !== false,
        'a filter row is 28px tall, 40px under a finger (2.5.8 target size)');
    /* 2026-10-12 — the top of the Marketplace (owner, Marketplace step 5):
       « Vus récemment » kept in the visitor's own browser, never a price. */
    $home = $read(twiza_theme_dir() . '/twiza/templates/catalog/_partials/tw-market-home.tpl');
    $prod = $read(twiza_theme_dir() . '/twiza/templates/catalog/product.tpl');
    $r->assert(strpos($home, 'id="tw-mk-seen" hidden') !== false && strpos($home, "{l s='Recently viewed' d='Modules.Twizatags.Shop'}") !== false,
        'the row is drawn hidden, and shows only once the script has something to put in it');
    $r->assert(strpos($prod, 'id="tw-seen-me"') !== false && strpos($prod, "'price'") === false && strpos($prod, '|json_encode nofilter') !== false,
        'a product page leaves its id, name, address and photo — never a price that may no longer be true');
    $r->assert(preg_match("~function recentlyViewed\\(\\).*?localStorage.*?MAX = 12|MAX = 12.*?localStorage~s", $js) === 1
        && strpos($js, "nm.textContent = x.name") !== false && strpos($js, "localStorage.removeItem(KEY)") !== false,
        'kept in this browser only, 12 at most, written as text, and « Effacer » forgets them');
    foreach (['fr-FR' => ['Vus récemment', 'Effacer'], 'ar-SA' => ['شاهدتها مؤخراً', 'مسح']] as $loc => $words) {
        $xlf = $read(twiza_tags_dir() . "/translations/$loc/ModulesTwizatagsShop.$loc.xlf");
        foreach ($words as $w) {
            $r->assert(strpos($xlf, '<target>' . $w . '</target>') !== false, $loc . ' says « ' . $w . ' »');
        }
    }
    $r->assert(strpos($js, "btn.addEventListener('click'") === false, 'no listener is left on an element the faceted search replaces');

    /* ── AND THE CHANGE REACHES THE VISITOR ── the CDN keeps one copy per
       Accept-Encoding well past max-age, so the theme's own files carry
       their mtime. */
    foreach (['stylesheets.tpl', 'javascript.tpl'] as $partial) {
        $r->assert(strpos($read($theme . '/_partials/' . $partial), "{include file='_partials/tw-asset-stamp.tpl'") !== false,
            $partial . ' stamps the theme\'s own files');
    }
    $stamp = $read($theme . '/_partials/tw-asset-stamp.tpl');
    $r->assert(strpos($stamp, "'/themes/twiza/'") !== false && strpos($stamp, 'filemtime(') !== false && strpos($stamp, '{strip}') !== false,
        'only this theme\'s files, by their mtime, and without a stray space inside the URL');
});


$r->test('1046. The business tree under the home category (« Art du Maroc » until ADR-334): a product placed by what it IS, read from its Type, its trade, its matter — never guessed (owner, 2026-10-06)', function (TestRunner $r) {
    $f = twiza_tags_dir() . '/bin/taxonomy/business-tree.php';
    $r->assert(is_file($f), 'the script is kept with the module');
    $src = (string) file_get_contents($f);
    $code = strip_php_comments($src);

    /* ADR-334 (owner, 2026-10-06): 186 flattened and off — the tree grows under the home category */
    $r->assert(strpos($code, "define('ROOT', (int) Configuration::get('PS_HOME_CATEGORY'));") !== false && strpos($code, 'const ROOT = 186;') === false,
        'the tree grows under the home category, read from the shop\'s setting, no longer under « Art du Maroc » (186)');
    $r->assert(strpos($code, '$rename(ROOT') === false, 'the root is never renamed: it is the Marketplace (decision 4 was applied once to 186, the ledger keeps it)');
    $r->assert(strpos($code, '$c->groupBox = array_map(') !== false && substr_count($code, 'moveCategory(') >= 3,
        'a moved category keeps its access groups — Category::update() resets them from an empty groupBox — on apply and on rollback');
    $r->assert(strpos($code, 'const F_TYPE = 7;') !== false && strpos($code, 'const F_MATTER = 4;') !== false,
        'it reads the Type (feature 7) and the matter (feature 4)');

    /* the rules, in their order: a shared Type by the trade, a craft object by its Type, an object of no stated matter by its matter */
    $r->assert(strpos($code, "'Huile' => 'huiles'") !== false && strpos($code, "'Huile' => 'huiles-vinaigres'") !== false,
        'an oil goes by its trade: cosmetic oil to « Huiles », food oil to « Huiles & vinaigres »');
    $r->assert(strpos($code, "'Plateau' => '?'") !== false, 'a tray is decided by its matter');
    $r->assert(strpos($code, "array_intersect(\$matters, ['Cuivre', 'Laiton', 'Argent'])") !== false, 'copper, brass and silver are dinanderie');
    $r->assert(strpos($code, "\$type === 'Boîte' ? 'decoration' : null") !== false, 'and what the matter does not decide is not placed');
    $r->assert(strpos($code, "\$unplaced[\$type === '' ? '(no Type)' : \$type][]") !== false, 'what is not placed is listed, not guessed');

    /* additive and undoable */
    $r->assert(strpos(substr($code, (int) strpos($code, '$L = [\'applied_at\'')), "->delete('category_product'") === false,
        'ADDITIVE: applying it never removes a product\'s link');
    $r->assert(strpos($code, "\$L['positions'] = (array) \$db->executeS(") !== false, 'the positions are photographed before anything moves');
    $r->assert(strpos($code, "foreach (\$L['positions'] ?? [] as \$p)") !== false, 'and the rollback puts them back');
    $r->assert(substr_count($code, '$save();') >= 4, 'each change is written to the ledger before it is made');
    $r->assert(strpos($code, 'new Category()') !== false && strpos($code, '$c->add()') !== false && strpos($code, '$c->update()') !== false,
        'categories are created and moved through PrestaShop\'s own object, which keeps the nested tree');
    $r->assert(strpos($code, 'WHERE nleft >= nright') !== false, 'and the tree is checked after');

    /* the default category, in its two rows, through one function */
    $r->assertSame(3, substr_count($code, 'setDefaultCategory('), 'the default category is written by one function, used twice (apply, rollback)');
    $r->assertSame(1, substr_count($code, 'product_shop'), 'the shop table is named once, inside it');
    /* The script is twizatags' since the bin/ scripts left twizasolidarity, so the
       pricing boundary's scan (637) no longer reaches it: the guarantee it gave
       is held here — the one write to the shop row sets the default category
       and nothing else, never a price. */
    preg_match('/function setDefaultCategory\([^)]*\)[^{]*\{(.*?)\n\}/s', $code, $fn);
    preg_match_all('/->update\(\$t, \[([^\]]*)\]/', $fn[1] ?? '', $writes);
    $r->assertSame(["'id_category_default' => \$idCategory"], array_map('trim', $writes[1]),
        'and its only write there is id_category_default');
    /* « 'type' => 'price' » is the price FILTER of a category page, a value, not a column. */
    foreach (['price', 'wholesale_price', 'ecotax', 'unit_price'] as $column) {
        $r->assert(preg_match('~[\'`]' . $column . '[\'`]\s*(=>|=|,\s*\'?\$)~', $code) !== 1, 'it never writes ' . $column);
    }

    /* the ledger is not public */
    $ht = (string) file_get_contents(dirname(__DIR__, 3) . '/.htaccess');
    $r->assert(strpos($ht, 'RewriteRule \.applied\.json - [F,L,NC]') !== false && strpos($ht, 'RewriteRule ^modules/[^/]+/(bin|cli|tests)/ - [F,L,NC]') !== false,
        'the script and its ledger answer 403 on the web');
    $ledger = json_decode((string) @file_get_contents(dirname($f) . '/business-tree.applied.json'), true);
    $r->assert(is_array($ledger) && isset($ledger['defaults'], $ledger['links'], $ledger['created'], $ledger['positions'], $ledger['unplaced']),
        'the ledger of the 2026-10-06 run is kept, so it can be undone');
    $r->assert(strpos((string) file_get_contents(twiza_decisions_md()), 'business tree — 2026-10-06') !== false, 'DECISIONS.md records it');
});

$r->test('1062. The row under the header: the collections chosen in the back office, in the order typed (owner, 2026-10-14, ADR-341 step 1)', function (TestRunner $r) {
    require_once twiza_tags_dir() . '/src/Domain/TopRow.php';
    $T = \Twiza\Tags\Domain\TopRow::class;
    $known = [203, 204, 214, 215, 249];

    $r->assertSame([203, 215, 214], $T::fromForm([214 => '1', 203 => '1', 215 => '1'], [214 => '', 203 => '1', 215 => '2'], $known),
        'by the number typed; a ticked collection without a number comes after the numbered ones');
    $r->assertSame([214, 203], $T::fromForm([214 => '1', 203 => '1'], [], $known), 'no numbers at all: as listed on the screen');
    $r->assertSame([203], $T::fromForm([203 => '1', 999 => '1', 204 => '', -5 => '1'], [], $known),
        'an unknown id, an unticked box and a negative id are dropped');
    $r->assertSame([], $T::fromForm([], [], $known), 'nothing ticked: an empty row');
    $many = array_fill_keys(range(1, 30), '1');
    $r->assertSame($T::MAX, count($T::fromForm($many, [], range(1, 30))), 'at most MAX (' . $T::MAX . ')');
    $r->assertSame([203, 215], $T::decode('[203,"215",203,0,-1]'), 'the stored value is read back clean, each once');
    $r->assertSame([], $T::decode('not json'), 'an unreadable value is an empty row');
    $r->assertSame('[203,214]', $T::encode([203, '214', 203]), 'and written back the same way');

    $repo = strip_php_comments((string) file_get_contents(twiza_tags_dir() . '/src/Infrastructure/TopRowRepository.php'));
    $r->assert(strpos($repo, "public const CFG = 'TS_TOP_ROW';") !== false && strpos($repo, 'ts_tag_placement') === false,
        'one setting of its own: the placements are not touched');
    $r->assert(strpos($repo, '$this->tags->tags($idLang, true)') !== false && strpos($repo, "(int) \$tag['products'] > 0") !== false,
        'a visitor sees only collections switched on that hold a visible product, in the chosen order');
    $r->assert(stripos($repo, 'price') === false, 'and no price is read');

    $ctl = (string) file_get_contents(twiza_tags_dir() . '/controllers/admin/AdminTwizaTagsController.php');
    $r->assert(strpos($ctl, "'save_top_row' => 'edit',") !== false && strpos($ctl, "case 'save_top_row':") !== false
        && strpos($ctl, "TopRow::fromForm((array) Tools::getValue('ts_top', [])") !== false,
        'saving needs the edit right, and goes through TopRow');
    $tpl = (string) file_get_contents(twiza_tags_dir() . '/views/templates/admin/tags.tpl');
    $r->assert(strpos($tpl, 'id="ts-top-row"') !== false && strpos($tpl, 'name="ts_top[{$tag.id_category|intval}]"') !== false
        && strpos($tpl, 'name="ts_top_pos[{$tag.id_category|intval}]"') !== false && strpos($tpl, '<label for="ts-top-') !== false,
        'the screen: a box and a number per collection, each box labelled by the collection\'s name');

    $missing = [];
    foreach (['fr-FR', 'ar-SA'] as $loc) {
        $xlf = (string) file_get_contents(twiza_tags_dir() . '/translations/' . $loc . '/ModulesTwizatagsAdmin.' . $loc . '.xlf');
        preg_match_all("~\\{l s='((?:[^'\\\\]|\\\\.)*)' d='Modules\\.Twizatags\\.Admin'~", substr($tpl, (int) strpos($tpl, 'id="ts-top-row"') - 200, 4000), $m);
        $strings = array_merge(array_map('stripslashes', $m[1]), [
            'The row under the header is empty: it is not shown.',
            'The row under the header is saved: %count% collection(s).',
            'The row under the header could not be saved.',
        ]);
        foreach (array_unique($strings) as $s) {
            if (strpos($xlf, 'id="' . sha1($s) . '"') === false) { $missing[] = $loc . ': ' . $s; }
        }
    }
    $r->assertSame([], $missing, 'every string of the panel, in French and Arabic');
});

$r->test('1063. The row under the header, drawn: on the category pages and the search results, in the page\'s flow, the current collection marked (owner, 2026-10-14, ADR-341 step 2)', function (TestRunner $r) {
    $main = strip_php_comments((string) file_get_contents(twiza_tags_dir() . '/twizatags.php'));
    $at = strpos($main, 'protected function assignTopRow()');
    $fn = $at === false ? '' : substr($main, $at, 1600);
    $r->assert(strpos($main, "\$this->assignCollectionBar();\n        \$this->assignTopRow();") !== false, 'assigned with the other rows, from displayHeader');
    $r->assert(strpos($fn, "in_array(\$controller, ['category', 'search'], true)") !== false, 'only on the category pages (the Marketplace is one) and the search results');
    $r->assert(strpos($fn, '(new TopRowRepository())->entries($idLang)') !== false && strpos($fn, "'current' => \$entry['id'] === \$current || \$entry['id'] === \$parent") !== false,
        'the chosen collections, in order; the one being read, or whose shelf is read, is current');
    $r->assert(strpos($fn, "smarty->assign('ts_top_row', \$row)") !== false && strpos($fn, 'catch (\Throwable $e)') !== false, 'as $ts_top_row, silent on failure');

    $theme = twiza_theme_dir() . '/twiza';
    $tpl = (string) file_get_contents($theme . '/templates/_partials/tw-toprow.tpl');
    $header = (string) file_get_contents($theme . '/templates/_partials/header.tpl');
    $r->assert(strpos($tpl, '{if !empty($ts_top_row)}') !== false && strpos($tpl, '<nav class="tw-toprow" aria-label="{if $language.iso_code == \'ar\'}المجموعات{else}Collections{/if}">') !== false,
        'nothing chosen, nothing drawn; a named navigation, in French and Arabic');
    $r->assert(strpos($tpl, '{if $twTr.current} aria-current="page"{/if}') !== false && strpos($tpl, "{\$twTr.name|escape:'html':'UTF-8'}") !== false,
        'the current one says so to a screen reader; names are escaped');
    $r->assert(strpos($header, "</header>\n\n{* ADR-341") !== false && strpos($header, "{include file='_partials/tw-toprow.tpl'}") !== false,
        'outside the fixed header: it scrolls away with the page');
    $css = (string) file_get_contents($theme . '/assets/css/twiza.4.css');
    $r->assert(strpos($css, 'justify-content:safe center') !== false && strpos($css, '#header .tw-toprow__list{') !== false
        && strpos($css, 'overflow-x:auto; scrollbar-width:none;') !== false && strpos($css, 'display:inline-flex; align-items:center; min-height:40px; padding:0 14px;') !== false,
        'centred, scrolling sideways on a phone with the first link reachable, 40px targets');
    /* owner, 2026-10-14: each link a small card — a pale orange ground under the pointer, a frame when pressed and on the current one */
    $r->assert(strpos($css, 'border:2px solid transparent; border-radius:10px;') !== false
        && strpos($css, '#header .tw-toprow__link:hover{ color:var(--tw-x-text); background:var(--orange-soft); text-decoration:none; }') !== false
        && strpos($css, "#header .tw-toprow__link:active,\n#header .tw-toprow__link[aria-current=\"page\"]{ border-color:var(--accent-deep); background:var(--orange-tint); }") !== false,
        'hover: pale orange; pressed and current: an orange frame, its room kept so nothing moves');
    $r->assert(strpos($css, '#header .tw-toprow__link:focus:not(:focus-visible){ outline:none; }') !== false
        && strpos($css, '#header .tw-toprow__link:focus-visible{ outline:2px solid var(--tw-x-text); outline-offset:2px; }') !== false,
        'a click shows the frame only; the keyboard keeps its ring');
    $r->assert(strpos($css, 'body:has(#header .tw-toprow) #wrapper{ padding-top:12px; }') !== false, 'it takes the gap that stood under the header');
    /* step 3: wider than the screen, the side with more fades, as on Etsy */
    $js = (string) file_get_contents($theme . '/assets/js/custom.4.js');
    $r->assert(strpos($js, 'function topRowFade()') !== false && strpos($js, 'var pos = Math.abs(l.scrollLeft);') !== false
        && strpos($js, "    quickChips();\n    topRowFade();") !== false, 'the fade follows the scroll, RTL included (scrollLeft runs negative there)');
    $r->assert(strpos($css, '#header .tw-toprow__list.has-more-end{') !== false && strpos($css, 'body.lang-rtl #header .tw-toprow__list.has-more-end:not(.has-more-start){') !== false,
        'and is drawn on the right side in both directions');
});

exit($r->summary());
