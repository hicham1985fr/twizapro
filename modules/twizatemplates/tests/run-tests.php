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
    $r->assertSame(6, substr_count($sql, 'CREATE TABLE IF NOT EXISTS `PREFIX_ts_product_template'), 'it creates its six tables (four, and two for bulk runs since 1.3.0)');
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
    $r->assertSame(7, substr_count($tpl, 'method="post"'), 'and the seven forms that write are POST (template, on/off, delete, new product, bulk start, run step, undo)');

    foreach (['->update(', '->add(', 'addToCategories', 'category_product`', 'feature_product`'] as $write) {
        $r->assert(strpos($ctl, $write) === false, 'the screen never writes ' . trim($write, '(`>-'));
    }

    $main = (string) file_get_contents(tt_dir() . '/twizatemplates.php');
    $r->assert(strpos($main, "const RIGHTS_FROM = 'AdminProducts'") !== false && strpos($main, '$this->inheritAccess(self::RIGHTS_FROM, self::TAB_CLASS)') !== false,
        'whoever may manage products may manage templates');
});

$r->test('1085. A new product from a template asks only what is its own, and says what is missing in words (step 2)', function (TestRunner $r) {
    require_once tt_dir() . '/src/Domain/NewProductInput.php';
    $In = \Twiza\Templates\Domain\NewProductInput::class;
    $in = $In::fromPost(['template' => '4', 'name' => [2 => ' Tapis ', 3 => 'زربية'], 'price' => '1 250,50', 'quantity' => '3', 'reference' => 'TP-1',
        'description' => [2 => "  \n ", 3 => 'نص'], 'active' => '1'], [2, 3]);
    $r->assertSame(1250.5, $in['price'], 'a price typed « 1 250,50 » is 1250.5');
    $r->assertSame(3, $in['quantity'], 'a quantity');
    $r->assertSame(null, $in['description'][2], 'an empty text adds nothing');
    $r->assertSame(true, $in['active'], 'publish now, when ticked');
    $r->assertSame([], $In::problems($in, [2, 3]), 'a sound product has no problem');
    $r->assertSame(false, $In::fromPost(['template' => '4'], [2, 3])['active'], 'and switched off when not');

    $cases = [
        'Choose a template.' => ['name' => [2 => 'A', 3 => 'ب'], 'price' => '1'],
        'Give the product a name in every language.' => ['template' => 1, 'name' => [2 => 'A'], 'price' => '1'],
        'A product name is 128 characters at most, without < > ; = # { }.' => ['template' => 1, 'name' => [2 => 'A<b>', 3 => 'ب'], 'price' => '1'],
        'Give the selling price.' => ['template' => 1, 'name' => [2 => 'A', 3 => 'ب']],
        'The price is a number of dirhams, 0 or more.' => ['template' => 1, 'name' => [2 => 'A', 3 => 'ب'], 'price' => 'cher'],
        'The quantity is a whole number, 0 or more.' => ['template' => 1, 'name' => [2 => 'A', 3 => 'ب'], 'price' => '1', 'quantity' => '2.5'],
        'A reference is 64 characters at most, without < > ; = { }.' => ['template' => 1, 'name' => [2 => 'A', 3 => 'ب'], 'price' => '1', 'reference' => 'a;b'],
    ];

    foreach ($cases as $expected => $post) {
        $r->assert(in_array($expected, $In::problems($In::fromPost($post, [2, 3]), [2, 3]), true), '« ' . $expected . ' »');
    }
});

$r->test('1086. The template\'s text and the product\'s own become the description: escaped, in paragraphs, the template\'s first', function (TestRunner $r) {
    require_once tt_dir() . '/src/Domain/ProductText.php';
    $T = \Twiza\Templates\Domain\ProductText::class;
    $r->assertSame(null, $T::html(null, '  '), 'nothing to write is NULL: the product\'s field is left alone');
    $r->assertSame('<p>Base</p>' . "\n" . '<p>Own</p>', $T::html('Base', 'Own'), 'the template\'s text, then the product\'s');
    $r->assertSame('<p>a<br>' . "\n" . 'b</p>' . "\n" . '<p>c</p>', $T::html("a\nb\n\nc", null), 'an empty line is a paragraph, a single break a line break');
    $r->assertSame('<p>&lt;script&gt;x&lt;/script&gt; &amp; &quot;y&quot;</p>', $T::html('<script>x</script> & "y"', null), 'nothing typed can become markup');
});

$r->test('1087. Made the way PrestaShop\'s product page makes a product — whole or not at all, switched off unless asked, never by someone who may not create products', function (TestRunner $r) {
    $svc = tt_code((string) file_get_contents(tt_dir() . '/src/Application/ProductFromTemplate.php'));

    foreach (['AddProductCommand', 'UpdateProductCommand', 'SetAssociatedProductCategoriesCommand', 'SetProductFeatureValuesCommand', 'UpdateProductStockAvailableCommand', 'AddProductImageCommand'] as $c) {
        $r->assert(strpos($svc, 'new ' . $c . '(') !== false, 'through PrestaShop\'s ' . $c);
    }

    $r->assert(strpos($svc, 'new DeleteProductCommand($idProduct, $shop)') !== false, 'a product PrestaShop refused half-way is deleted');
    $r->assert(strpos($svc, "\$update->setActive(!empty(\$input['active']));") !== false, 'switched off unless « publish now »');
    $r->assert(strpos($svc, '\\Tools::str2url(\\Tools::replaceAccentedChars(') !== false, 'an ASCII address, as the shop rebuilt them on 2026-10-05');
    $r->assert(strpos($svc, "\\Hook::exec('actionAfterUpdateProductFormHandler'") !== false, 'the product page\'s save hook: search words and shelves follow');
    $r->assert(strpos($svc, '$provider->apply(') !== false && strpos($svc, 'category_product') === false && strpos($svc, 'ts_badge') === false,
        'collections and badges through their modules, never their tables');
    $r->assert(strpos($svc, 'getTotalRate()') !== false, 'the typed price includes tax; PrestaShop stores it without');

    $ctl = tt_code((string) file_get_contents(tt_dir() . '/controllers/admin/AdminTwizaTemplatesController.php'));
    $r->assert(strpos($ctl, "Access::isGranted('ROLE_MOD_TAB_ADMINPRODUCTS_CREATE'") !== false, 'creating a product needs the right to create products');
    $r->assert(strpos($ctl, 'ImageManager::validateUpload(') !== false && strpos($ctl, 'move_uploaded_file(') !== false && strpos($ctl, '@unlink($tmp)') !== false,
        'photos are checked as PrestaShop checks them, and the temporary files removed');

    $main = tt_code((string) file_get_contents(tt_dir() . '/twizatemplates.php'));
    $r->assert(strpos($main, "\$route !== 'admin_products_index'") !== false, 'the « Produits » button shows on the product list only');
});

$r->test('1088. A template applied to an existing product sets what it sets and takes nothing away (step 3)', function (TestRunner $r) {
    $ap = tt_code((string) file_get_contents(tt_dir() . '/src/Application/TemplateApplier.php'));
    $r->assert(strpos($ap, "array_values(array_unique(array_merge(\$now['categories'], \$plan['categories_add'])))") !== false,
        'categories: the template\'s are ADDED to the product\'s own');
    $r->assert(strpos($ap, 'RemoveAllAssociatedProductCategoriesCommand') === false && strpos($ap, 'deleteCategory') === false,
        'no category is ever removed');
    $r->assert(strpos($ap, '$merged[$idFeature] = $to;') !== false && strpos($ap, "\$merged = \$now['features'];") !== false && strpos($ap, '\\Product::getFeaturesStatic($idProduct)') !== false,
        'features: the template\'s value for the features it names, the others kept');
    $r->assert(strpos($ap, "trim(strip_tags((string) (\$now[\$field][(int) \$idLang] ?? ''))) === ''") !== false,
        'texts: written only where the product has none');

    foreach (['setLocalizedNames', 'setPrice', 'AddProductImageCommand', 'UpdateProductStockAvailableCommand', 'setActive'] as $never) {
        $r->assert(strpos($ap, $never) === false, 'never ' . $never . ': names, price, photos, stock and status stay the product\'s');
    }

    $r->assert(strpos($ap, '$provider->apply(') !== false && strpos($ap, '$this->templates->link($idProduct') !== false,
        'collections and badges through their modules, and the product remembers the template');
});

$r->test('1089. The « Modèle » field in PrestaShop\'s product page: on the edit page only, applied on save only when ticked, once, by whoever may', function (TestRunner $r) {
    $main = tt_code((string) file_get_contents(tt_dir() . '/twizatemplates.php'));
    $r->assert(strpos($main, "'actionProductFormBuilderModifier'") !== false && strpos($main, "'actionAfterUpdateProductFormHandler'") !== false,
        'both hooks are the module\'s');
    $r->assert(strpos($main, "if (\$idProduct < 1 || !is_object(\$builder) || !\$builder->has('description') || !\$this->mayUse('READ'))") !== false,
        'the field is added to an existing product\'s « Description » tab, for whoever may see templates');
    $r->assert(strpos($main, "\$description->add('twiza_template',") !== false && strpos($main, "\$description->add('twiza_template_apply',") !== false
        && strpos($main, "'data' => false,") !== false,
        'a choice and a box, the box never ticked by itself');
    $r->assert(strpos($main, "empty(\$data['twiza_template_apply'])") !== false && strpos($main, "!\$this->mayUse('UPDATE')") !== false,
        'nothing happens on save unless the box was ticked, by whoever may edit templates');
    $r->assert(strpos($main, 'self::$applying = true;') !== false && strpos($main, 'self::$applying = false;') !== false
        && strpos($main, "\\Hook::exec('actionAfterUpdateProductFormHandler'") !== false,
        'the save hook is fired once more so search words and shelves follow, and the module does not apply twice');
    $up = (string) file_get_contents(tt_dir() . '/upgrade/upgrade-1.2.0.php');
    $r->assert(strpos($up, "registerHook('actionProductFormBuilderModifier')") !== false && strpos($up, "registerHook('actionAfterUpdateProductFormHandler')") !== false,
        'upgrade 1.2.0 registers them');
});

$r->test('1090. The preview says exactly what a template would add or set on a product — and that a product already carrying it has nothing to change (step 4)', function (TestRunner $r) {
    require_once tt_dir() . '/src/Domain/ProductText.php';
    require_once tt_dir() . '/src/Application/TemplateApplier.php';
    $A = \Twiza\Templates\Application\TemplateApplier::class;
    $spec = ['categories' => [134, 203], 'default_category' => 134, 'features' => [7 => 144, 5 => 54],
        'elements' => ['badges' => [98], 'collections' => [203]], 'tax' => 56, 'visibility' => null, 'condition' => 'new', 'weight' => null,
        'description_short' => [2 => 'Base', 3 => null], 'description' => []];
    $now = ['categories' => [2, 203], 'default_category' => 2, 'features' => [7 => 140, 6 => 55], 'tax' => 56, 'visibility' => 'both',
        'condition' => 'new', 'weight' => 0.0, 'description_short' => [2 => '', 3 => ''], 'description' => [], 'elements' => ['badges' => [], 'collections' => [203]]];
    $plan = $A::plan($spec, $now);
    $r->assertSame([134], $plan['categories_add'], 'only the categories the product lacks are added');
    $r->assertSame([2, 134], $plan['default'], 'the default category changes, from → to');
    $r->assertSame([7 => [140, 144], 5 => [0, 54]], $plan['features'], 'a feature value changes, a missing one is set; feature 6 is left alone');
    $r->assertSame([], $plan['settings'], 'a setting already right is not « changed »');
    $r->assertSame([2], $plan['texts']['description_short'], 'a text only where the product has none, and only where the template has one');
    $r->assertSame(['badges' => [98]], $plan['elements'], 'a collection the product is already in is not added again');
    $r->assert(!$A::isEmpty($plan), 'so this product would change');

    $carrying = ['categories' => [2, 134, 203], 'default_category' => 134, 'features' => [7 => 144, 5 => 54], 'tax' => 56, 'visibility' => 'both',
        'condition' => 'new', 'weight' => 0.0, 'description_short' => [2 => '<p>Mine</p>'], 'description' => [], 'elements' => ['badges' => [98], 'collections' => [203]]];
    $r->assert($A::isEmpty($A::plan($spec, $carrying)), 'a product already carrying it has nothing to change, and is skipped');
});

$r->test('1091. Applied in batches, the state BEFORE kept first, and taken back exactly — only by whoever may edit templates and products', function (TestRunner $r) {
    $run = tt_code((string) file_get_contents(tt_dir() . '/src/Application/BulkRunner.php'));
    $keep = strpos($run, "'before_json' => json_encode(\$before)");
    $apply = strpos($run, '$this->applier->apply($spec, $idProduct');
    $r->assert($keep !== false && $apply !== false && $keep < $apply, 'each product\'s state is on its row BEFORE the template touches it');
    $r->assert(strpos($run, 'const BATCH = 12;') !== false && strpos($run, "array_slice(\$queue, 0, self::BATCH)") !== false, 'a few products per request');
    $r->assert(strpos($run, "\$this->runs->items(\$idRun, 'applying', self::BATCH)") !== false && strpos($run, 'if (!$resumed) {') !== false,
        'a product interrupted mid-way resumes, its BEFORE kept');
    $r->assert(strpos($run, "'state' => 'skipped'") !== false, 'a product with nothing to change is not even re-saved');
    $r->assert(strpos($run, '$this->applier->restore(') !== false, 'the undo writes the BEFORE back');

    $ap = tt_code((string) file_get_contents(tt_dir() . '/src/Application/TemplateApplier.php'));
    $r->assert(strpos($ap, '$provider->revert($idProduct') !== false && strpos($ap, "\$out['added'][\$key] = array_values(array_intersect(\$ids, \$after));") !== false,
        'only the collections and badges this run added are taken back');

    foreach (['twizabadges/src/Infrastructure/TemplateBadgeProvider.php' => '$service->remove(', 'twizatags/src/Infrastructure/TemplateCollectionProvider.php' => '->tagProducts($idTag, [$idProduct], false)'] as $f => $door) {
        $r->assert(strpos(tt_code(tt_read($f)), 'public function revert(') !== false && strpos(tt_read($f), $door) !== false, $f . ' takes back through its own door');
    }

    $ctl = tt_code((string) file_get_contents(tt_dir() . '/controllers/admin/AdminTwizaTemplatesController.php'));
    $r->assert(strpos($ctl, "Access::isGranted('ROLE_MOD_TAB_ADMINPRODUCTS_UPDATE'") !== false && strpos($ctl, 'private function canBulk(): bool') !== false,
        'bulk needs the right to edit templates AND products');

    foreach (['submitTwizaBulkStart', 'submitTwizaRunStep', 'submitTwizaRunUndo'] as $act) {
        $r->assert(strpos($ctl, "Tools::isSubmit('" . $act . "')") !== false, $act . ' is a POST');
    }

    $sql = (string) file_get_contents(tt_dir() . '/sql/install.sql');
    $r->assert(strpos($sql, '`before_json` MEDIUMTEXT NULL') !== false && strpos($sql, 'UNIQUE KEY `run_product`') !== false, 'one row per product per run, with its state before');
});

$r->test('1092. The review in Arabic and the error paths (step 5): every problem said at once, a fake photo stopped before a product exists, a deleted template named as such, the change read in the language\'s direction, and contrast in the panels', function (TestRunner $r) {
    require_once tt_dir() . '/src/Domain/NewProductInput.php';
    $In = \Twiza\Templates\Domain\NewProductInput::class;
    $p = $In::problems(['template' => 7, 'names' => [2 => '', 3 => 'a<b'], 'price' => 10.0, 'quantity' => 0, 'reference' => ''], [2, 3]);
    $r->assert(in_array('Give the product a name in every language.', $p, true) && in_array('A product name is 128 characters at most, without < > ; = # { }.', $p, true),
        'a missing French name AND a malformed Arabic one, in one round trip');
    $t = TemplateSpec::problems(TemplateSpec::fromPost(['name' => [2 => '', 3 => str_repeat('ب', 129)]], [2, 3], []),
        ['langs' => [2, 3], 'categories' => [], 'features' => [], 'taxes' => [], 'options' => []]);
    $r->assert(in_array('Give the template a name in every language.', $t, true) && in_array('A template name is 128 characters at most.', $t, true), 'the same for a template');

    $ctl = tt_code((string) file_get_contents(tt_dir() . '/controllers/admin/AdminTwizaTemplatesController.php'));
    $valid = strpos($ctl, 'ImageManager::validateUpload(');
    $real = strpos($ctl, '@getimagesize((string) $file[\'tmp_name\']) === false');
    $r->assert($valid !== false && $real !== false && $real > $valid, 'a text file named .jpg is read as a picture, and refused, before any product is made');
    $r->assert(strpos($ctl, "\$arrow = empty(\$this->context->language->is_rtl) ? ' → ' : ' ← ';") !== false && strpos($ctl, ' . $to . ') === false,
        'from → to points the way the language reads — and is not the loop\'s own $to');
    $r->assert(strpos($ctl, "'weight' => \$this->t('Weight (kg)')") !== false, 'a setting is named in words, not by its key');
    $start = substr($ctl, (int) strpos($ctl, "if (Tools::isSubmit('submitTwizaBulkStart'))"), 600);
    $r->assert(strpos($start, "\$this->templates->get(\$idTemplate) === null") < strpos($start, "Choose at least one product."), 'a template deleted before the run starts is named as such');

    $main = tt_code((string) file_get_contents(tt_dir() . '/twizatemplates.php'));
    $r->assert(strpos($main, "'invalid_message' => \$this->trans('That template no longer exists. Choose another one, or none.'") !== false, 'in the product page, the refused save says why');
    $r->assert(preg_match("~if \(\\\$spec === null\) \{\s*\\\$this->flash\('error'~", $main) === 1, 'and a template gone after the check is said, not silently skipped');

    $tpl = (string) file_get_contents(tt_dir() . '/views/templates/admin/templates.tpl');
    $r->assert(strpos($tpl, 'name="tb_products[]" value="{$row.id_product|intval}" aria-label="{$row.name|escape:\'html\':\'UTF-8\'}"') !== false, 'each product box is named by its product');
    $css = (string) file_get_contents(tt_dir() . '/views/css/admin.css');
    foreach (['.tt-panel .help-block' => '#5c6b70', '#content .tt-panel .btn-default' => '#3f4d52', '#content .tt-panel .btn-primary' => '#0f7184'] as $sel => $c) {
        $r->assert(strpos($css, $sel) !== false && strpos($css, $c) !== false, $sel . ' is dark enough (≥ 4.5:1)');
    }

    foreach (['fr-FR', 'ar-SA'] as $loc) {
        $x = (string) file_get_contents(tt_dir() . "/translations/$loc/ModulesTwizatemplatesAdmin.$loc.xlf");
        foreach (['this file is not a photo.', 'That template no longer exists. Choose another one, or none.'] as $s) {
            $r->assert(strpos($x, 'id="' . sha1($s) . '"') !== false, "$loc: « $s »");
        }
    }
});

exit($r->summary());
