<?php
/**
 * TWIZA Templates — the suite. Pure where it can be (TemplateSpec), and
 * reading the sources where the rule is a boundary: no database is touched.
 *
 *   php modules/twizatemplates/tests/run-tests.php
 *
 * @license Proprietary
 */

declare(strict_types=1);

if (!defined('_PS_VERSION_')) {
    define('_PS_VERSION_', '8.2.0');
}

require_once dirname(__DIR__) . '/config/autoload.php';

use Twiza\Templates\Domain\TemplateSpec;

function tt_dir(): string
{
    return dirname(__DIR__);
}

function tt_read(string $relative): string
{
    return (string) @file_get_contents(dirname(__DIR__, 2) . '/' . $relative);
}

/** PHP without its comments, so a rule written in a comment does not pass for code. */
function tt_code(string $src): string
{
    $out = '';

    foreach (token_get_all($src) as $t) {
        if (is_array($t) && in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }

        $out .= is_array($t) ? $t[1] : $t;
    }

    return $out;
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

$r = new TestRunner();
echo "TWIZA Templates — tests\n";

$r->test('1080. A template is read from its form: every part optional, « not set » kept apart from « nothing », the default category always among the categories', function (TestRunner $r) {
    $spec = TemplateSpec::fromPost([
        'name' => [2 => '  Tapis berbère ', 3 => 'زربية'],
        'categories' => ['12', '12', 'x', '-4', '30'],
        'default_category' => '45',
        'features' => ['7' => '56', '4' => '0', '9' => '120'],
        'elements' => ['badges' => ['98', '0'], 'collections' => ['203'], 'stranger' => ['1']],
        'description_short' => [2 => "  \r\n ", 3 => 'نص'],
        'tax' => '', 'visibility' => 'both', 'condition' => '', 'weight' => '2,5',
    ], [2, 3], ['badges', 'collections']);

    $r->assertSame('Tapis berbère', $spec['names'][2], 'names are trimmed');
    $r->assertSame([12, 30, 45], $spec['categories'], 'categories: positive, unique, and the default added by itself');
    $r->assertSame(45, $spec['default_category'], 'the default category is kept');
    $r->assertSame([7 => 56, 9 => 120], $spec['features'], 'one value per feature; a 0 is « not set », not a value');
    $r->assertSame(['badges' => [98], 'collections' => [203]], $spec['elements'], 'only the answering providers\' keys are read');
    $r->assertSame(null, $spec['description_short'][2], 'an empty text is NOT SET, so the product\'s own is kept');
    $r->assertSame('نص', $spec['description_short'][3], 'a written one is kept');
    $r->assertSame(null, $spec['tax'], 'an empty select is not set');
    $r->assertSame('both', $spec['visibility'], 'a chosen one is set');
    $r->assertSame(2.5, $spec['weight'], 'a decimal comma is read');
    $r->assertSame(false, $spec['active'], 'an unticked box is off');

    $empty = TemplateSpec::fromPost(['name' => [2 => 'A', 3 => 'ب']], [2, 3], []);
    $r->assertSame(0, TemplateSpec::setCount($empty), 'a template may set nothing at all');
    $r->assertSame(8, TemplateSpec::setCount($spec), 'and this one sets 8 parts: categories, 2 features, 2 element lists, a text, visibility, weight');
});

$r->test('1081. What cannot be saved is said, in words: a missing name in any language, a category or value that no longer exists, a badge that can no longer be given', function (TestRunner $r) {
    $known = ['langs' => [2, 3], 'categories' => [12, 30], 'features' => [7 => [56, 57]], 'taxes' => [56], 'options' => ['badges' => [98], 'collections' => [203]]];
    $good = TemplateSpec::fromPost(['name' => [2 => 'A', 3 => 'ب'], 'categories' => [12], 'features' => [7 => 56],
        'elements' => ['badges' => [98]], 'tax' => '56', 'weight' => '1'], [2, 3], ['badges', 'collections']);
    $r->assertSame([], TemplateSpec::problems($good, $known), 'a sound template has no problem');

    $cases = [
        'Give the template a name in every language.' => ['name' => [2 => 'A', 3 => '']],
        'A chosen category no longer exists.' => ['name' => [2 => 'A', 3 => 'ب'], 'categories' => [99]],
        'A chosen value does not belong to its feature.' => ['name' => [2 => 'A', 3 => 'ب'], 'features' => [7 => 120]],
        'A chosen badge or collection can no longer be given.' => ['name' => [2 => 'A', 3 => 'ب'], 'elements' => ['badges' => [35]]],
        'The chosen tax rule does not exist.' => ['name' => [2 => 'A', 3 => 'ب'], 'tax' => '3'],
        'Unknown visibility.' => ['name' => [2 => 'A', 3 => 'ب'], 'visibility' => 'everywhere'],
        'The weight is a number of kilograms, 0 or more.' => ['name' => [2 => 'A', 3 => 'ب'], 'weight' => 'heavy'],
    ];

    foreach ($cases as $expected => $post) {
        $spec = TemplateSpec::fromPost($post, [2, 3], ['badges', 'collections']);
        $r->assert(in_array($expected, TemplateSpec::problems($spec, $known), true), '« ' . $expected . ' »');
    }
});

$r->test('1082. The module stands alone: its own four tables, never another module\'s — badges and collections are asked through its hook, and given through their owners\' doors', function (TestRunner $r) {
    $code = '';

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(tt_dir(), FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() === 'php' && strpos($file->getPathname(), '/tests/') === false) {
            $code .= tt_code((string) file_get_contents($file->getPathname()));
        }
    }

    foreach (['ts_badge', 'ts_tag_placement', 'ts_cooperative', 'ts_geo_', 'ts_keyword'] as $table) {
        $r->assert(strpos($code, $table) === false, 'twizatemplates never names ' . $table);
    }

    $sql = (string) file_get_contents(tt_dir() . '/sql/install.sql');
    $r->assertSame(4, substr_count($sql, 'CREATE TABLE IF NOT EXISTS `PREFIX_ts_product_template'), 'it creates its four tables');
    $r->assert(stripos($sql, 'DROP TABLE') === false, 'and never drops one');

    $badges = tt_code(tt_read('twizabadges/src/Infrastructure/TemplateBadgeProvider.php'));
    $r->assert(strpos($badges, 'BadgeSemantics::DESCRIPTIVE') !== false && strpos($badges, "(int) \$b['asserts_maker'] === 0") !== false
        && strpos($badges, 'BadgeScope::admits(') !== false,
        'a template gives only descriptive product badges that assert no maker');
    $r->assert(strpos($badges, '$service->assign(') !== false, 'through BadgeAssignmentService, the screen\'s own door');

    $tags = tt_code(tt_read('twizatags/src/Infrastructure/TemplateCollectionProvider.php'));
    $r->assert(strpos($tags, '->tagProducts($idTag, [$idProduct], true)') !== false, 'a collection through TagCatalogueService, so the family\'s shelves follow');

    foreach (['twizabadges/twizabadges.php', 'twizatags/twizatags.php'] as $f) {
        $main = tt_read($f);
        $r->assert(strpos($main, "'actionTwizaTemplateElements'") !== false && strpos($main, "interface_exists('Twiza\\\\Templates\\\\Extension\\\\TemplateElementProvider')") !== false,
            $f . ' answers the hook, and only when twizatemplates is there');
    }
});

$r->test('1083. Every sentence on the screen speaks French and Arabic, and no Arabic count stands before its noun', function (TestRunner $r) {
    $sources = [];
    $ctl = (string) file_get_contents(tt_dir() . '/controllers/admin/AdminTwizaTemplatesController.php');
    preg_match_all("~\\\$this->t\\('((?:[^'\\\\]|\\\\.)*)'~", $ctl, $m);
    $sources = array_merge($sources, array_map('stripslashes', $m[1]));
    $tpl = (string) file_get_contents(tt_dir() . '/views/templates/admin/templates.tpl');
    preg_match_all("~\\{l s='((?:[^'\\\\]|\\\\.)*)'~", $tpl, $m);
    $sources = array_merge($sources, array_map('stripslashes', $m[1]));
    $dom = (string) file_get_contents(tt_dir() . '/src/Domain/TemplateSpec.php');
    preg_match_all("~\\\$out\\[\\] = '((?:[^'\\\\]|\\\\.)*)'~", $dom, $m);
    $sources = array_values(array_unique(array_merge($sources, array_map('stripslashes', $m[1]))));
    $r->assert(count($sources) > 60, 'the strings were found (' . count($sources) . ')');

    foreach (['fr-FR', 'ar-SA'] as $loc) {
        $xml = simplexml_load_file(tt_dir() . "/translations/$loc/ModulesTwizatemplatesAdmin.$loc.xlf");
        $targets = [];

        foreach ($xml->file->body->{'trans-unit'} as $u) {
            $r->assertSame(sha1((string) $u->source), (string) $u['id'], $loc . ' id = sha1(source): ' . mb_substr((string) $u->source, 0, 40));
            $targets[(string) $u->source] = (string) $u->target;
        }

        $missing = array_filter($sources, static function ($s) use ($targets) { return ($targets[$s] ?? '') === ''; });
        $r->assertSame([], array_values($missing), $loc . ' translates every string');
    }

    $ar = simplexml_load_file(tt_dir() . '/translations/ar-SA/ModulesTwizatemplatesAdmin.ar-SA.xlf');

    foreach ($ar->file->body->{'trans-unit'} as $u) {
        $r->assert(preg_match('~^%n%\s~u', (string) $u->target) !== 1, 'no Arabic count before its noun: « ' . $u->target . ' »');
    }
});

$r->test('1084. The screen: rights per act, every write a POST, nothing touches a product in step 1', function (TestRunner $r) {
    $ctl = tt_code((string) file_get_contents(tt_dir() . '/controllers/admin/AdminTwizaTemplatesController.php'));
    $r->assert(strpos($ctl, "\$this->can(\$id > 0 ? 'edit' : 'add')") !== false && strpos($ctl, "\$this->can('delete')") !== false,
        'add, edit and delete are each checked');
    $r->assert(strpos($ctl, 'return (bool) parent::access($action);') !== false, 'with PrestaShop\'s own rights, not a re-implementation');

    foreach (['submitTwizaTemplate', 'submitTwizaTemplateDelete', 'submitTwizaTemplateToggle'] as $act) {
        $r->assert(strpos($ctl, "Tools::isSubmit('" . $act . "')") !== false, $act . ' is a submit');
    }

    $tpl = (string) file_get_contents(tt_dir() . '/views/templates/admin/templates.tpl');
    $r->assertSame(substr_count($tpl, 'name="submitTwizaTemplate'), substr_count($tpl, 'type="submit" name="submitTwizaTemplate'), 'every write button submits a form');
    $r->assertSame(3, substr_count($tpl, 'method="post"'), 'and the three forms that write are POST');

    foreach (['->update(', '->add(', 'addToCategories', 'category_product`', 'feature_product`'] as $write) {
        $r->assert(strpos($ctl, $write) === false, 'the screen never writes ' . trim($write, '(`>-'));
    }

    $main = (string) file_get_contents(tt_dir() . '/twizatemplates.php');
    $r->assert(strpos($main, "const RIGHTS_FROM = 'AdminProducts'") !== false && strpos($main, '$this->inheritAccess(self::RIGHTS_FROM, self::TAB_CLASS)') !== false,
        'whoever may manage products may manage templates');
});

exit($r->summary());
