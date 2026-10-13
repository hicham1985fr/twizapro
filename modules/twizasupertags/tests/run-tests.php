<?php
/**
 * TWIZA Super Tags — its own test runner.
 *
 * Phase 1 of the module (owner, 2026-10-06): the rule of the tags, the screen.
 * Topic numbers continue the project's single sequence.
 *
 * Run:  php modules/twizasupertags/tests/run-tests.php
 * Exit: 0 = all passed, 1 = at least one failure.
 *
 * SAFETY: no test opens a database connection, writes a file, or touches
 * store data. The bootstrap installs inert stand-ins for PrestaShop's API.
 *
 * Topics: 1056, 1057, 1058, 1059, 1060, 1061, 1062, 1063
 *
 * @license Proprietary
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__) . '/twizasupertags.php';

use Twiza\SuperTags\Domain\TagRules;
use Twiza\SuperTags\Domain\TagFilters;
use Twiza\SuperTags\Infrastructure\ThemeSupport;

function twiza_supertags_dir(): string
{
    return dirname(__DIR__);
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

/** The same idea for SQL: `--` lines and block comments carry prose. */
function strip_sql_comments(string $sql): string
{
    $sql = preg_replace('#/\*.*?\*/#s', '', $sql) ?? $sql;

    return preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
}

$r = new TestRunner();

$r->test('1056. A category chooses its tags among its parent\'s, at every level; a tag taken off a parent leaves the categories under it (owner, 2026-10-06)', function (TestRunner $r) {
    $R = TagRules::class;
    /* home 2 → 186 → 188 → 134 ; 2 → 202 → 203 */
    $parents = [186 => 2, 188 => 186, 134 => 188, 202 => 2, 203 => 202, 2 => 1];

    $r->assertSame([1, 2, 3], $R::allowed(true, [], [3, 1, 2]), 'a top category chooses among every tag');
    $r->assertSame([1, 2], $R::allowed(false, [2, 1], [1, 2, 3]), 'a child among its parent\'s, and only those');
    $r->assertSame([], $R::allowed(false, [], [1, 2, 3]), 'a parent with no tag leaves its child nothing to choose');

    $ok = [186 => [1, 2], 188 => [1], 134 => [1]];
    $r->assertSame([], $R::prune($parents, $ok, [2]), 'a tree that follows the rule has nothing to take away');
    $r->assertSame([134 => [2]], $R::prune($parents, [186 => [1, 2], 188 => [1], 134 => [1, 2]], [2]),
        'a grandchild carrying what its parent does not is pruned — even when the grandparent has it');
    $r->assertSame([134 => [1], 188 => [1]], $R::prune($parents, [186 => [2], 188 => [1], 134 => [1]], [2]),
        'pruned top-down: a tag lost at one level is lost below it');

    /* « Tapis » (134) moved under « Familles commerciales » › 203, which carries only 3 */
    $moved = $parents;
    $moved[134] = 203;
    $r->assertSame([134 => [1]], $R::prune($moved, [186 => [1, 2], 188 => [1], 134 => [1], 202 => [3], 203 => [3]], [2]),
        'a category moved under a parent that lacks its tag loses it');

    /* A CONTAINER (owner, 2026-10-06: « Art du Maroc » only groups the trades): it carries no tag, its children are top. */
    $r->assertSame([186 => [1]], $R::prune($parents, [186 => [1], 188 => [1]], [2, 186]), 'a container carries no tag — what it was given is taken away');
    $r->assertSame([], $R::prune($parents, [188 => [1, 3], 134 => [1]], [2, 186]), 'its children are top: they choose among all, and their children among theirs');
    $r->assertSame([134 => [3]], $R::prune($parents, [188 => [1], 134 => [1, 3]], [2, 186]), 'and the rule holds below them');

    $r->assertSame([134, 186, 188], $R::cascade(186, 1, $parents, $ok), 'a tag taken off a parent: it, and every category under it that carries it');
    $r->assertSame([134, 188], $R::cascade(188, 1, $parents, $ok), 'from the middle: it and below, never above');
    $r->assertSame([], $R::cascade(203, 1, $parents, $ok), 'a category that does not carry the tag loses nothing');
    $r->assert($R::isUnder(134, 186, $parents) && !$R::isUnder(186, 134, $parents) && !$R::isUnder(203, 186, $parents), 'under means under');

    $r->assertSame('', $R::refuseName('Cadeaux'), 'a name');
    $r->assertSame('', $R::refuseName('هدايا'), 'an Arabic name');
    foreach (['' => 'empty', 'a<b' => 'markup', 'x=y' => 'an equals sign', str_repeat('x', 129) => 'too long'] as $bad => $what) {
        $r->assert($R::refuseName((string) $bad) !== '', $what . ' is refused');
    }
    $r->assert($R::isValidCode('occasion') && $R::isValidCode('style_2') && !$R::isValidCode('Occasion') && !$R::isValidCode('2x') && !$R::isValidCode('a'),
        'a type code: lower case, digits, _, from a letter');
});

$r->test('1057. The module: its tables and nothing else, assignments checked before written and logged when taken away, a screen per right, FR + AR', function (TestRunner $r) {
    $dir = twiza_supertags_dir();
    $sql = strip_sql_comments((string) file_get_contents($dir . '/sql/install.sql'));
    preg_match_all('~CREATE TABLE IF NOT EXISTS `PREFIX_([a-z_]+)`~', $sql, $m);
    $r->assertSame(\TwizaSuperTags::TABLES, $m[1], 'the module creates exactly the tables it declares');
    $raw = (string) file_get_contents($dir . '/sql/install.sql');
    $r->assertSame(0, preg_match('~/\*(?:(?!\*/).)*;\s*\n(?:(?!\*/).)*\*/~s', $raw), 'no semicolon inside a comment');

    $service = strip_php_comments((string) file_get_contents($dir . '/src/Application/AssignmentService.php'));
    $r->assert(strpos($service, 'if (!in_array($idTag, $this->allowedFor($idCategory), true)) {') < strpos($service, '$this->repository->assign('),
        'the rule is checked before a tag is given');
    $r->assert(strpos($service, "'cascade from ' . \$idCategory") !== false, 'a cascade is logged with its reason');
    $repo = strip_php_comments((string) file_get_contents($dir . '/src/Infrastructure/SuperTagRepository.php'));
    $r->assert(substr_count($repo, "->delete('") === 1 && strpos($repo, "->delete('ts_stag_category'") !== false,
        'the only thing deleted is an assignment — and the log keeps it');
    $r->assert(strpos($repo, "\$this->log('unassign'") !== false && strpos($repo, "\$this->log('assign'") !== false, 'both acts are logged');
    $r->assert(strpos($repo, 'p.`id_category_default` = c.`id_category`') !== false, 'a category\'s products are those whose DEFAULT category it is');
    $r->assert(strpos($repo, '\\Tools::str2url(preg_match(\'~\\p{Arabic}~u\', $name) === 1 ? $name : \\Tools::replaceAccentedChars($name))') !== false,
        'a tag\'s address: a Latin name with its accents folded (maison-decoration, never maison-décoration), an Arabic one kept Arabic');

    $main = strip_php_comments((string) file_get_contents($dir . '/twizasupertags.php'));
    $r->assert(stripos($main, 'DROP TABLE') === false, 'an uninstall drops no table');

    $c = (string) file_get_contents($dir . '/controllers/admin/AdminTwizaSuperTagsController.php');
    $r->assert(strpos($c, "\$this->table = 'ts_stag';") !== false, 'the table is a LITERAL — a module class before parent::__construct() is a hard 500');
    $r->assert(strpos($c, "REQUEST_METHOD'] !== 'POST'") !== false && strpos($c, '$this->context->employee->id') !== false, 'POST only, by the session\'s employee');
    foreach (["'assign' => 'edit'", "'unassign' => 'delete'", "'repair' => 'edit'", "'save_type' => \$id > 0 ? 'edit' : 'add'"] as $grant) {
        $r->assert(strpos($c, $grant) !== false, 'a grant for ' . $grant);
    }
    $tpl = (string) file_get_contents($dir . '/views/templates/admin/supertags.tpl');
    $r->assert(substr_count($tpl, '{if') === substr_count($tpl, '{/if}'), 'the template is balanced');
    $r->assert(strpos($tpl, "onsubmit=\"return confirm(") !== false, 'taking a tag off a parent asks first, with the count');

    $strings = [];
    preg_match_all("~\{l s='((?:[^'\\\\]|\\\\.)*)'~", $tpl, $mm);
    foreach ($mm[1] as $s) { $strings[stripslashes($s)] = true; }
    preg_match_all("~->t\('((?:[^'\\\\]|\\\\.)*)'~", $c, $mm);
    foreach ($mm[1] as $s) { $strings[stripslashes($s)] = true; }
    $missing = [];
    foreach (['fr-FR', 'ar-SA'] as $loc) {
        $xlf = (string) file_get_contents($dir . '/translations/' . $loc . '/ModulesTwizasupertagsAdmin.' . $loc . '.xlf');
        foreach (array_keys($strings) as $s) {
            if (strpos($xlf, 'id="' . sha1($s) . '"') === false) { $missing[] = $loc . ': ' . $s; }
        }
    }
    $r->assert(count($strings) > 40, 'the screen\'s sentences were read');
    $r->assertSame([], $missing, 'every one speaks French and Arabic');
});

$r->test('1058. Phase 2 — the field in the category form: the parent\'s tags only, checked again on save, a cascade for what is unchecked, a deletion forgotten', function (TestRunner $r) {
    $dir = twiza_supertags_dir();
    $E = \Twiza\SuperTags\Application\CategoryFormExtension::class;
    $data = ['tops' => [2], 'carried' => [186 => [1, 2], 188 => [1]], 'all' => [1, 2, 3]];
    $r->assertSame([1, 2, 3], $E::allowedUnder(2, $data), 'under the home: every tag');
    $r->assertSame([1], $E::allowedUnder(188, $data), 'under a category: what it carries');
    $r->assertSame([], $E::allowedUnder(203, $data), 'under a category that carries none: nothing');
    $r->assertSame([1, 2, 3], $E::allowedUnder(186, ['tops' => [2, 186]] + $data), 'under a container: every tag');

    $main = strip_php_comments((string) file_get_contents($dir . '/twizasupertags.php'));
    foreach (['actionCategoryFormBuilderModifier', 'actionAfterCreateCategoryFormHandler', 'actionAfterUpdateCategoryFormHandler',
              'displayBackOfficeCategory', 'actionCategoryDelete'] as $hook) {
        $r->assert(strpos($main, "'" . $hook . "'") !== false && stripos($main, 'function hook' . $hook . '(') !== false, $hook . ' is registered and answered');
    }
    $r->assert(strpos($main, "'multiple' => true") !== false && strpos($main, "'expanded' => true") !== false && strpos($main, "'required' => false") !== false,
        'checkboxes, none required');
    $r->assert(strpos($main, "'data' => \$extension->carried((int) (\$params['id'] ?? 0))") !== false, 'what the category carries is checked when it opens');
    $r->assert(substr_count($main, 'catch (\Throwable $e)') >= 4, 'nothing the tags do may break saving or deleting a category');

    $ext = strip_php_comments((string) file_get_contents($dir . '/src/Application/CategoryFormExtension.php'));
    $taken = strpos($ext, '$this->service->unassign(');
    $repair = strpos($ext, '$this->service->repair(');
    $given = strpos($ext, '$this->service->assign(');
    $r->assert($taken !== false && $repair !== false && $given !== false && $taken < $repair && $repair < $given,
        'on save: unchecked taken away (with its cascade), the subtree brought under the rule, then the checked given — through the service that checks the rule');
    $r->assert(strpos($ext, "'category deleted'") !== false, 'a deleted category\'s assignments go, with the reason logged');

    $tpl = (string) file_get_contents($dir . '/views/templates/hook/category_form.tpl');
    $r->assert(strpos($tpl, "[name\$=\"[id_parent]\"]") !== false && strpos($tpl, 'box.checked = false;') !== false,
        'the script follows the parent and unchecks what it hides');
    $r->assert(strpos($tpl, '{$st_script_data nofilter}') !== false && strpos($tpl, '|json_encode nofilter') !== false,
        'its data and its sentence arrive JSON-encoded');
    $up = (string) file_get_contents($dir . '/upgrade/upgrade-1.1.0.php');
    $r->assert(strpos($up, 'foreach (TwizaSuperTags::HOOKS as $hook)') !== false, 'upgrade 1.1.0 registers every hook');
});

$r->test('1059. Phase 3 — a tag\'s page: products by their default category, chips that narrow, the bar under the header, one address per language', function (TestRunner $r) {
    $dir = twiza_supertags_dir();
    $q = strip_php_comments((string) file_get_contents($dir . '/src/Infrastructure/TagProductsQuery.php'));
    $r->assert(strpos($q, "p.`id_category_default` IN (' . \$in(\$this->categoriesOf(\$idTag)) . ')") !== false,
        'a product is in a tag by its DEFAULT category (owner)');
    $r->assert(strpos($q, "AND p.`id_category_default` IN (' . \$in(\$this->categoriesOf(\$idChip)) . ')") !== false, 'a chip narrows to the products of both');
    $r->assert(substr_count($q, "p.`active` = 1 AND p.`visibility` IN (\\'both\\', \\'catalog\\')") >= 3, 'only products the shop shows, everywhere');
    $r->assert(strpos($q, '`place_chips` = 1') !== false && strpos($q, 'HAVING n > 0') !== false, 'chips: a type shown as chips, and never an empty one');

    $c = strip_php_comments((string) file_get_contents($dir . '/controllers/front/tag.php'));
    $r->assert(strpos($c, "\$this->module = Module::getInstanceByName('twizasupertags');") < strpos($c, 'parent::__construct();'),
        'the module is fetched before the parent constructor (a listing controller is not a module one)');
    $r->assert(strpos($c, 'php_self') === false, 'no php_self — the univers lesson: a 500 on the web only');
    $r->assert(strpos($c, "header('HTTP/1.1 404 Not Found');") !== false && strpos($c, "'HTTP/1.1 301 Moved Permanently'") !== false,
        'an unknown tag is a 404, a wrong name a 301');
    $r->assert(strpos($c, '$this->chip = in_array($chip, $chips, true) ? $chip : 0;') !== false, 'a chip that is not this page\'s is ignored, never an empty page');
    $r->assert(strpos($c, "\$page['meta']['robots'] = 'noindex';") !== false, 'a narrowed page is not indexed: one address for search engines');

    $main = strip_php_comments((string) file_get_contents($dir . '/twizasupertags.php'));
    $r->assert(strpos($main, "'rule' => 'tag/{id_stag}-{rewrite}'") !== false, 'the address is /tag/{id}-{name}');
    $r->assert(strpos($main, "'[_a-zA-Z0-9\\x{0600}-\\x{06FF}\\pL\\pS-]*'") !== false, 'with PrestaShop\'s own pattern, so an Arabic name is an address');
    $r->assert(strpos($main, "\$this->context->smarty->assign('st_header_bar', []);") !== false, 'the bar never breaks a page');

    $theme = (string) @file_get_contents(dirname($dir, 2) . '/themes/twiza/templates/_partials/header.tpl');
    /* 2026-10-13 (ADR-340 step 2): the theme draws the header's tags inside
       its categories menu — « Sélections », and per trade — instead of a row */
    $menu = (string) @file_get_contents(dirname($dir, 2) . '/themes/twiza/templates/_partials/tw-categories.tpl');
    $r->assert(strpos($theme, "{include file='_partials/tw-categories.tpl'}") !== false
        && strpos($menu, '$ts_collection_bar|default:$st_header_bar|default:[]') !== false && strpos($menu, '$st_menu_tags|default:[]') !== false,
        'the theme draws the tags in its categories menu, never beside the old collection bar');
    $r->assert(strpos($main, '$this->context->smarty->assign(\'st_menu_tags\', []);') !== false
        && strpos((string) file_get_contents($dir . '/src/Application/TagPages.php'), 'public const MENU_TTL = 600;') !== false,
        'the menu\'s tags never break a page, and are counted again every ten minutes at most');
    foreach (['front/tag.tpl', 'hook/header_bar.tpl'] as $t) {
        $tpl = (string) file_get_contents($dir . '/views/templates/' . $t);
        $r->assert(substr_count($tpl, '{if') === substr_count($tpl, '{/if}'), $t . ' is balanced');
    }

    $strings = [];
    foreach (['front/tag.tpl', 'hook/header_bar.tpl'] as $t) {
        preg_match_all("~\{l s='((?:[^'\\\\]|\\\\.)*)' d='Modules.Twizasupertags.Shop'~", (string) file_get_contents($dir . '/views/templates/' . $t), $m);
        foreach ($m[1] as $s) { $strings[stripslashes($s)] = true; }
    }
    $missing = [];
    foreach (['fr-FR', 'ar-SA'] as $loc) {
        $xlf = (string) file_get_contents($dir . '/translations/' . $loc . '/ModulesTwizasupertagsShop.' . $loc . '.xlf');
        foreach (array_keys($strings) + ['x' => 'Newest first'] as $s) {
            if (strpos($xlf, 'id="' . sha1((string) $s) . '"') === false) { $missing[] = $loc . ': ' . $s; }
        }
    }
    $r->assertSame([], $missing, 'what a visitor reads speaks French and Arabic');
    $ar = (string) file_get_contents($dir . '/translations/ar-SA/ModulesTwizasupertagsShop.ar-SA.xlf');
    $r->assert(strpos($ar, '<target>إبداعات: %count%</target>') !== false, 'and an Arabic count never stands before its noun');
});


$r->test('1060. Phase 4 — the filter beside a tag\'s products: Univers, Type, Matière, Prix, as on a category page; every value a link (owner « اوكي », 2026-10-06)', function (TestRunner $r) {
    $F = ['univers' => 6, 'type' => 7, 'matiere' => 4];
    $f = TagFilters::fromQuery(['type' => '59,56,56,-3,x', 'matiere' => '64', 'other' => '9', 'prix' => '100-500'], $F);
    $r->assertSame([56, 59], $f->values('type'), 'ids read once, sorted, positive only');
    $r->assertSame([], $f->values('other'), 'an unknown key is no filter');
    $r->assertSame([100.0, 500.0], $f->price(), 'a price is « min-max »');
    $r->assertSame(['matiere' => '64', 'type' => '56,59', 'prix' => '100-500'], $f->toQuery(), 'the address, in a stable order');
    $r->assertSame(['features' => [7 => [56, 59], 4 => [64]], 'categories' => [], 'price' => [100.0, 500.0]], $f->forQuery($F), 'the query reads features by id');
    $r->assertSame(null, TagFilters::fromQuery(['prix' => '500-100'], $F)->price(), 'a reversed « min-max » is no price');
    $r->assertSame([100.0, 500.0], TagFilters::fromQuery(['prix_min' => '500', 'prix_max' => '100'], $F)->price(), 'the two boxes, typed in either order');
    $r->assertSame(null, TagFilters::fromQuery(['prix_min' => 'abc', 'prix_max' => '100'], $F)->price(), 'a box that is not a number is no price');
    $r->assert(TagFilters::fromQuery([], $F)->isEmpty(), 'no address, no filter');

    $t = $f->toggled('type', 56);
    $r->assertSame([59], $t->values('type'), 'a ticked value unticks');
    $r->assertSame([56, 59], $f->values('type'), 'and the filters it came from are untouched');
    $r->assertSame([12], $f->toggled('univers', 12)->values('univers'), 'an unticked value ticks');
    $r->assertSame([], $f->toggled('matiere', 64)->toQuery()['matiere'] ?? [], 'the last value of a facet takes the facet away');
    $r->assertSame([56], $f->keepOnly(['type' => [56, 57], 'matiere' => []])->values('type'), 'a value no product carries any more is dropped');
    $r->assertSame([], $f->keepOnly(['type' => [56]])->values('matiere'), 'with its facet when nothing is left');
    $r->assertSame(null, $f->withPrice(null)->price(), 'the price comes off alone');

    $dir = twiza_supertags_dir();
    $q = strip_php_comments((string) file_get_contents($dir . '/src/Infrastructure/TagProductsQuery.php'));
    $r->assert(strpos($q, "if ((int) \$idFeature === \$exceptFeature || \$values === []) {") !== false,
        'a facet counts its values with the OTHER filters applied');
    $r->assert(strpos($q, "`id_feature_value` IN (' . \$in(\$values) . '))'") !== false, 'a facet\'s values are OR\'d, the facets AND\'d (one EXISTS each)');
    $r->assert(strpos($q, "'layered_price_index` lpi") !== false && strpos($q, 'getPrice') === false && strpos($q, 'specific_price') === false,
        'the price is ps_facetedsearch\'s own index — this module computes no price');

    $a = strip_php_comments((string) file_get_contents($dir . '/src/Application/TagFacets.php'));
    $r->assert(strpos($a, "public const FACETS = ['univers' => 6, 'type' => 7, 'matiere' => 4];") !== false,
        'Univers (« Origine », kept by twizauniverse), Type, Matière — the category page\'s order');
    $r->assert(strpos($a, 'if (count($values) > 1 || $filters->values($key) !== [] || ') !== false, 'a facet with one value and nothing ticked narrows nothing: not drawn');
    $r->assert(strpos($a, "+ (\$idChip > 0 ? ['chip' => (string) \$idChip] : [])") !== false, 'the price form keeps the chip (a GET form drops its action\'s query)');

    $c = strip_php_comments((string) file_get_contents($dir . '/controllers/front/tag.php'));
    $r->assert(strpos($c, "getLayoutPath('layout-left-column')") !== false, 'the category page\'s layout: the filter in the side column');
    $r->assert(strpos($c, 'protected function renderFacets(ProductSearchResult $result)') !== false
        && strpos($c, 'protected function renderActiveFilters(ProductSearchResult $result)') !== false,
        'the panel and the chips go where PrestaShop puts a category\'s — so the drawer and the ajax refresh work');
    $r->assert(strpos($c, '$this->filters->forQuery(TagFacets::FACETS)') !== false, 'the products follow the filters');
    $r->assert(preg_match("~views/css/tag\\.\\d+\\.css'~", $c) === 1, 'the stylesheet\'s name carries a number: the CDN ignores mtime');

    $tag = (string) file_get_contents($dir . '/views/templates/front/tag.tpl');
    $r->assert(strpos($tag, "{block name='left_column'}") !== false && strpos($tag, 'id="search_filters_wrapper"') !== false
        && strpos($tag, 'id="search_filter_controls"') !== false, 'ps_facetedsearch\'s wrapper, for the phone drawer');
    $r->assert(strpos($tag, "No creation matches these filters.") !== false, 'filters that leave nothing say so, with the way back');
    $strings = [];
    foreach (['front/tag.tpl', 'front/facets.tpl', 'front/active-filters.tpl'] as $t) {
        $tpl = (string) file_get_contents($dir . '/views/templates/' . $t);
        $r->assert(substr_count($tpl, '{if') === substr_count($tpl, '{/if}') && substr_count($tpl, '{foreach') === substr_count($tpl, '{/foreach}'), $t . ' is balanced');
        preg_match_all("~\{l s='((?:[^'\\\\]|\\\\.)*)' d='Modules.Twizasupertags.Shop'~", $tpl, $m);
        foreach ($m[1] as $s) { $strings[stripslashes($s)] = true; }
    }
    $r->assert(strpos((string) file_get_contents($dir . '/views/templates/front/facets.tpl'), '<form method="post"') === false, 'nothing posts: a filter is an address');
    $missing = [];
    foreach (['fr-FR', 'ar-SA'] as $loc) {
        $xlf = (string) file_get_contents($dir . '/translations/' . $loc . '/ModulesTwizasupertagsShop.' . $loc . '.xlf');
        foreach (array_merge(array_keys($strings), ['Univers', 'Type', 'Material', 'Price']) as $s) {
            if (strpos($xlf, 'id="' . sha1((string) $s) . '"') === false) { $missing[] = $loc . ': ' . $s; }
        }
    }
    $r->assertSame([], $missing, 'the filter speaks French and Arabic');
    $ar = (string) file_get_contents($dir . '/translations/ar-SA/ModulesTwizasupertagsShop.ar-SA.xlf');
    foreach (['العوالم', 'النوع', 'المادّة', 'السعر'] as $w) {
        $r->assert(strpos($ar, '<target>' . $w . '</target>') !== false, 'the Arabic facet names are the category page\'s: ' . $w);
    }
});

$r->test('1061. Phase 5 — the tags of a type placed « on the Marketplace » are its row of families, never beside twizatags\' (owner: « نعم، ابدأ بالمرحلة الخامسة », 2026-10-06)', function (TestRunner $r) {
    $dir = twiza_supertags_dir();
    $p = strip_php_comments((string) file_get_contents($dir . '/src/Application/TagPages.php'));
    $r->assert(strpos($p, "\$this->products->placed('place_marketplace') as \$id => \$count") !== false,
        'the Marketplace\'s tags: a type placed there, a tag that holds a product (placed() has HAVING on products)');

    $main = strip_php_comments((string) file_get_contents($dir . '/twizasupertags.php'));
    $r->assert(strpos($main, "(int) Tools::getValue('id_category') === (int) Configuration::get('PS_HOME_CATEGORY')") !== false
        && strpos($main, "Tools::getValue('controller') === 'category'") !== false, 'only on the shop\'s root category, named by the shop\'s setting, not an id');
    $r->assert(strpos($main, "\$this->context->smarty->assign('st_marketplace', []);") !== false, 'a row of links never breaks the page');

    $theme = dirname($dir, 2) . '/themes/twiza/templates/catalog';
    $e = (string) @file_get_contents($theme . '/_partials/tw-entry-blocks.tpl');
    $r->assert(strpos($e, "{if !empty(\$ts_families)}\n  {assign var=twEnFamilyList value=\$ts_families}\n{else}\n  {assign var=twEnFamilyList value=\$st_marketplace|default:[]}") !== false,
        'twizatags\' families win if it is switched back on: never two rows');
    $r->assert(strpos($e, '{foreach from=$twEnFamilyList item=family}') !== false && strpos($e, '{foreach from=$ts_families') === false, 'the row draws whichever list is there');
    $r->assert(substr_count($e, '{if') === substr_count($e, '{/if}'), 'tw-entry-blocks.tpl is balanced');
    $c = (string) @file_get_contents($theme . '/listing/category.tpl');
    $r->assert(strpos($c, '!empty($st_marketplace)') !== false, 'the subcategory list stays hidden when the tags are the way in');
});

$r->test('1062. The « Catégorie » facet first on a tag\'s page, and a renamed tag keeps its filters (owner: « نعم، أضف عامل التصنيف », 2026-10-06)', function (TestRunner $r) {
    $F = ['univers' => 6, 'type' => 7, 'matiere' => 4];
    $f = TagFilters::fromQuery(['categorie' => '283,134', 'type' => '56'], $F);
    $r->assertSame([134, 283], $f->values(TagFilters::CATEGORY), 'the categories are read from the address');
    $r->assertSame(['features' => [7 => [56]], 'categories' => [134, 283], 'price' => null], $f->forQuery($F),
        'they go to the query apart from the features: a category is not a feature');
    $r->assertSame(['categorie' => '134,283', 'type' => '56'], $f->toQuery(), 'and back into the address');
    $r->assertSame([134], $f->keepOnly(['categorie' => [134], 'type' => [56]])->values('categorie'), 'a category not on the page is dropped');

    $dir = twiza_supertags_dir();
    $q = strip_php_comments((string) file_get_contents($dir . '/src/Infrastructure/TagProductsQuery.php'));
    $r->assert(strpos($q, "if (!\$exceptCategory && !empty(\$filters['categories'])) {") !== false
        && strpos($q, "' AND p.`id_category_default` IN (' . \$in(\$filters['categories']) . ')'") !== false,
        'a category narrows by DEFAULT category, the module\'s one rule of membership');
    $r->assert(strpos($q, "\$this->where(\$idTag, \$idChip, \$filters, 0, false, true)") !== false, 'the categories are counted with the OTHER filters applied');
    $a = strip_php_comments((string) file_get_contents($dir . '/src/Application/TagFacets.php'));
    $r->assert(strpos($a, '$lists = [TagFilters::CATEGORY => $this->query->categoryValues(') !== false, '« Catégorie » first, as on a category page');
    $r->assert(strpos($a, '|| ($key === TagFilters::CATEGORY && $values !== [])) {') !== false,
        '« Catégorie » is drawn even with one category: it says where the page\'s products come from (owner, 2026-10-06)');
    $c = strip_php_comments((string) file_get_contents($dir . '/controllers/front/tag.php'));
    $r->assert(strpos($c, "'categorie' => \$this->module->tShop('Category'),") !== false, 'its label');
    $r->assert(strpos($c, "\$keep = array_diff_key(\$_GET, array_flip(['fc', 'module', 'controller', 'id_stag', 'rewrite', 'isolang', 'id_lang']));") !== false,
        'a renamed tag 301s with its chip, filters, sort and page');
    foreach (['fr-FR' => 'Catégorie', 'ar-SA' => 'التصنيف'] as $loc => $word) {
        $xlf = (string) file_get_contents($dir . '/translations/' . $loc . '/ModulesTwizasupertagsShop.' . $loc . '.xlf');
        $r->assert(strpos($xlf, 'id="' . sha1('Category') . '"') !== false && strpos($xlf, '<target>' . $word . '</target>') !== false, $loc . ': ' . $word);
    }
});

$r->test('1063. On a theme that does not draw them, the module brings its own styles, toggle, bar and Marketplace row — never both (owner: « اجعل الموديل يحمل تنسيقه بنفسه على twiza.ma », 2026-10-07)', function (TestRunner $r) {
    $r->assert(ThemeSupport::declares("{include file='module:twizasupertags/views/templates/hook/header_bar.tpl' bar=\$x}"), 'a header that draws the bar is a theme that knows the module');
    $r->assert(!ThemeSupport::declares('<header class="tw-header">{widget name=\'ps_mainmenu\'}</header>'), 'one that does not, does not');
    $r->assert(!ThemeSupport::aware(''), 'no theme directory, no claim');

    $dir = twiza_supertags_dir();
    $main = strip_php_comments((string) file_get_contents($dir . '/twizasupertags.php'));
    foreach (['displayWrapperTop', 'displayContentWrapperTop'] as $hook) {
        $r->assert(strpos($main, "'" . $hook . "',") !== false, $hook . ' is registered');
    }
    $r->assert(substr_count($main, 'if (ThemeSupport::aware() || empty(') === 2, 'the bar and the row are drawn only where the theme does not draw them');
    $r->assert(strpos($main, "if (!ThemeSupport::aware() && isset(\$this->context->controller)) {") !== false
        && preg_match("~views/css/standalone\\.\\d+\\.css'~", $main) === 1 && preg_match("~views/js/standalone\\.\\d+\\.js'~", $main) === 1,
        'the copied styles and the toggle load only on such a theme, under numbered names (the CDN ignores mtime)');

    $css = '';
    foreach (glob($dir . '/views/css/standalone.*.css') as $f) { $css = (string) file_get_contents($f); }
    $r->assert(substr_count($css, '{') === substr_count($css, '}'), 'the stylesheet is balanced');
    foreach (['.tw-catbar__link', '.tw-tag.is-current', '.tw-facet__toggle', '.tw-facet__nav', '#main .tw-chip', '.tw-entry__card a'] as $sel) {
        $r->assert(strpos($css, $sel) !== false, 'it styles ' . $sel);
    }
    $r->assert(strpos($css, 'COPIED, NOT WRITTEN') !== false, 'and says whose rules they are');

    $js = '';
    foreach (glob($dir . '/views/js/standalone.*.js') as $f) { $js = (string) file_get_contents($f); }
    $r->assert(strpos($js, "closest('#search_filters .tw-facet__toggle')") !== false && strpos($js, "setAttribute('hidden', '')") !== false, 'the toggle opens and closes a facet');
    $r->assert(strpos($js, "if (pos === 'fixed' || pos === 'sticky') return el;") !== false && strpos($js, 'if (Math.abs(delta) <= 1) return;') !== false,
        'the bar is put right under whatever header is fixed at the top (twiza.ma\'s product page has its own, 56px)');
    $r->assert(strpos($js, 'wrapper.insertBefore(bar, wrapper.firstElementChild)') !== false,
        'the bar goes first in #wrapper: classic draws the notifications block, where the category band lives, before displayWrapperTop');
    $r->assert(strpos($js, 'var want = head.offsetTop + head.offsetHeight;') !== false && strpos($js, 'new ResizeObserver(placeBar).observe(head)') !== false,
        'the header is measured in the layout, not on screen (twiza.ma\'s product-page header slides in), and again when it resizes');
    $r->assert(strpos($css, '#wrapper > .tw-catbar{ margin:-1.563rem 0 1.563rem; }') !== false,
        'and without JavaScript the usual pages are right: the bar climbs into #wrapper\'s padding, the category band lands under it');

    $row = (string) file_get_contents($dir . '/views/templates/hook/marketplace_row.tpl');
    $r->assert(strpos($row, 'class="tw-entry__card"') !== false && substr_count($row, '{if') === substr_count($row, '{/if}'), 'the row is the theme\'s markup, balanced');
    foreach (['fr-FR' => 'Parcourir par famille', 'ar-SA' => 'تصفّح حسب المجال'] as $loc => $w) {
        $x = (string) file_get_contents($dir . '/translations/' . $loc . '/ModulesTwizasupertagsShop.' . $loc . '.xlf');
        $r->assert(strpos($x, 'id="' . sha1('Browse by family') . '"') !== false && strpos($x, '<target>' . $w . '</target>') !== false, $loc . ': ' . $w);
    }
});
exit($r->summary());
