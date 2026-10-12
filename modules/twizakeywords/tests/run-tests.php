<?php
/**
 * TWIZA Keywords — its own test runner.
 *
 * Topic 982 lived in twizasolidarity's runner until the keywords left it at
 * 1.76.0; its number is kept so the decision log still points at it.
 *
 * Run:  php modules/twizakeywords/tests/run-tests.php
 * Exit: 0 = all passed, 1 = at least one failure.
 *
 * SAFETY: no test opens a database connection, writes a file, or touches
 * store data. The bootstrap installs inert stand-ins for PrestaShop's API.
 *
 * Topics: 982, 1048, 1049, 1050, 1051, 1052, 1053, 1055
 *
 * @license Proprietary
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once dirname(__DIR__) . '/twizakeywords.php';

use Twiza\Keywords\Domain\EffectiveKeywords;
use Twiza\Keywords\Domain\KeywordDiff;
use Twiza\Keywords\Domain\KeywordPolicy;
use Twiza\Keywords\Extension\KeywordSources;

function twiza_keywords_dir(): string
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

$r->test('982. CPS §16-2 — two flags are controls, two are answers, and R8 has a screen (moved from twizasolidarity at 1.76.0)', function (TestRunner $r) {
    $policy = KeywordPolicy::class;
    $flags = $policy::flags();
    $r->assertSame(4, count($flags), 'all four flags of §16-2 are accounted for');

    foreach (['visible_front', 'searchable', 'inheritable', 'language'] as $flag) {
        $r->assert(isset($flags[$flag]) && ($flags[$flag]['why'] ?? '') !== '', $flag . ' is named, with the reason it is answered that way');
    }

    /* Since twizakeywords, language is chosen for each word of a source: it
       became a control. The other two stay answers. */
    $r->assertSame(['inheritable', 'language'], $policy::editableFlags(), 'inheritable and language are controls');
    $r->assertSame('structural', $flags['visible_front']['source'], 'visible_front is structural: no template renders a product tag');
    $r->assertSame('measured', $flags['searchable']['source'], 'searchable is measured — a column could only disagree with the index');

    /* ── THE NORMALISER IS PRESTASHOP'S, character for character ── */
    $src = (string) file_get_contents(twiza_keywords_dir() . '/src/Domain/KeywordPolicy.php');
    $r->assert(strpos($src, 'Tools::replaceAccentedChars(mb_strtolower(trim($word)))') !== false,
        'the policy normalises as PrestaShop compares tags — identically');
    $r->assertSame('boujad', $policy::normalise('  Boujâd '), 'one key for « Boujâd » and « boujad »');
    $r->assertSame(KeywordPolicy::VERSION, 'cps-16-2-taxonomy-word-1.0.0', 'the policy version the stored rows carry is kept');

    /* ── absence is the default ── */
    $r->assert($policy::mayInherit('anything', []), 'a word with no decision is inheritable');
    $r->assert($policy::mayInherit('Boujâd', ['boujad' => false]) === false, 'a refusal is found through the normaliser');
    $r->assert($policy::isExcludedFor(1281, 'Soin', [1281 => ['soin' => true]]), 'R8 matches whatever case the word was typed in');
    $r->assert(!$policy::isExcludedFor(1282, 'Soin', [1281 => ['soin' => true]]), 'and it is per product');

    /* ── what may not be stored ── */
    foreach (['' => 'an empty word', '   ' => 'whitespace', 'a<b' => 'markup', 'tapis, rug' => 'a comma — Tag::addTags would read two words',
              str_repeat('x', 200) => 'a word longer than the column'] as $w => $what) {
        $r->assert($policy::refuseWord((string) $w) !== '', $what . ' is refused');
    }
    $r->assertSame('', $policy::refuseWord('zellige'), 'an ordinary word is allowed');
    $r->assertSame('', $policy::refuseWord('أركان'), 'and so is an Arabic one');
    $r->assertSame('', $policy::refuseWord('tapis & textile'), 'and an ampersand');

    /* ── the decisions repository: no DELETE, and guard 9 is why ── */
    $repo = (string) file_get_contents(twiza_keywords_dir() . '/src/Infrastructure/DecisionRepository.php');
    $code = strip_php_comments($repo);
    foreach (['INSERT INTO', 'UPDATE `', 'DELETE FROM', 'TRUNCATE', 'REPLACE INTO', 'addTags'] as $verb) {
        $r->assert(stripos($code, $verb) === false, 'no raw write verb, and no tag written, in the decisions repository: ' . $verb);
    }
    preg_match_all('~->(insert|update)\(([^,]+),~', $code, $writes);
    foreach ($writes[2] as $target) {
        $r->assert(strpos($target, 'self::TABLE_') === 0, 'every write targets its own table, not ' . trim($target));
    }
    $r->assert(strpos($repo, "'revoked_at' => pSQL(date(") !== false, 'an exclusion is REVOKED by a stamp, never removed');
    $r->assert(preg_match('~SELECT `id_product`, `word` FROM[^;]{0,180}WHERE `revoked_at` IS NULL~s', $repo) === 1,
        'the exclusions the engine applies are filtered on revocation, in that query');
    $r->assert(preg_match('~WHERE e\.`revoked_at` IS NULL~', $repo) === 1,
        'and the screen lists only the ones in force — the first screen offered « allow again » on revoked ones');
    $r->assert(preg_match('~if \(\$inheritable\) \{\s*return true;\s*\}~s', $repo) === 1, 'a first decision of « inheritable » writes no row at all');
    $r->assert(strpos($repo, '`inheritable` = 0') !== false && strpos($repo, 'public function refusalsInForce(): int') !== false,
        'the screen counts refusals in force, by the flag');

    /* ── the tables: names and rows kept ── */
    $sql = (string) file_get_contents(twiza_keywords_dir() . '/sql/install.sql');
    $r->assert(strpos($sql, 'GENERATED ALWAYS AS (IF(`revoked_at` IS NULL, `id_product`, NULL)) STORED') !== false
        && strpos($sql, 'UNIQUE KEY `uq_ts_taxonomy_exclusion` (`live_product_key`, `word`)') !== false,
        'one LIVE exclusion per (product, word), by the generated column');
});

$r->test('1048. The words a product should carry: the union of its sources, minus the refused, each word with its sources (CPS §7)', function (TestRunner $r) {
    $E = EffectiveKeywords::class;
    $words = [
        'category:134' => [['word' => 'tapis', 'key' => 'tapis', 'lang' => 0], ['word' => 'Rug', 'key' => 'rug', 'lang' => 0]],
        'feature_value:145' => [['word' => 'Hanbel', 'key' => 'hanbel', 'lang' => 0], ['word' => 'tapis', 'key' => 'tapis', 'lang' => 0],
                                ['word' => 'حنبل', 'key' => 'حنبل', 'lang' => 3]],
        'universe:3' => [['word' => 'Zemmour', 'key' => 'zemmour', 'lang' => 2]],
    ];
    $out = $E::compute([7 => ['category:134', 'feature_value:145', 'universe:3'], 8 => ['category:134']], $words, [], [], [1, 2, 3]);

    $r->assertSame(['tapis', 'rug', 'hanbel', 'حنبل', 'zemmour'], array_keys($out[7]), 'every source hands down its words, once each');
    $r->assertSame(['category:134', 'feature_value:145'], $out[7]['tapis']['sources'], 'a word from two sources knows both (§7.1 provenance)');
    $r->assertSame([1, 2, 3], $out[7]['tapis']['langs'], 'a word for every language is written in every language');
    $r->assertSame([3], $out[7]['حنبل']['langs'], 'a word for one language only in that one');
    $r->assertSame([2], $out[7]['zemmour']['langs'], 'whichever source it comes from');
    $r->assertSame(['tapis', 'rug'], array_keys($out[8]), 'a product gets only its own sources');

    $refused = $E::compute([7 => ['category:134', 'feature_value:145']], $words, ['tapis' => false], [], [1, 2, 3]);
    $r->assert(!isset($refused[7]['tapis']), 'a word declared not inheritable leaves, whichever source hands it down');
    $r->assert(isset($refused[7]['rug']), 'and only that word');

    $excluded = $E::compute([7 => ['category:134'], 8 => ['category:134']], $words, [], [7 => ['rug' => true]], [1, 2, 3]);
    $r->assert(!isset($excluded[7]['rug']) && isset($excluded[8]['rug']), 'R8: refused on this product, carried by the others');

    $none = $E::compute([7 => ['category:999']], $words, [], [], [1, 2, 3]);
    $r->assertSame([], $none, 'a source with no word hands down nothing');
    $r->assertSame([7 => ['tapis' => ['word' => 'tapis', 'langs' => [2], 'sources' => ['category:134']]]],
        $E::compute([7 => ['category:134']], ['category:134' => [['word' => 'tapis', 'key' => 'tapis', 'lang' => 0]]], [], [], [2]),
        'the languages are the shop\'s');
});

$r->test('1049. What to write and what to take out: never a word somebody typed, and a synonym taken out of its source leaves (T08)', function (TestRunner $r) {
    $D = KeywordDiff::class;
    $expected = [7 => ['tapis' => ['word' => 'tapis', 'langs' => [1, 2, 3], 'sources' => ['category:134']],
                       'hanbal' => ['word' => 'Hanbal', 'langs' => [1, 2, 3], 'sources' => ['feature_value:145']]]];
    $current = [7 => ['tapis' => [1 => 11, 2 => 12, 3 => 13], 'hanbal' => [2 => 22],
                      'boujad' => [1 => 31, 2 => 32, 3 => 33], 'cadeau maman' => [2 => 41]]];
    $d = $D::between($expected, $current, ['boujad' => true, 'tapis' => true, 'hanbal' => true]);

    $r->assertSame(1, $d->kept, 'a word carried in every language it should be is kept');
    $r->assertSame([1 => ['Hanbal'], 3 => ['Hanbal']], $d->add[7], 'a word missing in some languages is added in those');
    $r->assertSame(['boujad' => [31, 32, 33]], $d->remove[7], 'a managed word no source hands down any more leaves — T08');
    $r->assertSame(1, $d->human, 'a word a person typed is counted and left alone');
    $r->assert(!isset($d->remove[7]['cadeau maman']), 'and never in the list to take out');
    $r->assertSame([7], $d->products(), 'the products touched');
    $r->assertSame(2, $d->wordsToAdd(), 'words to add are counted per language');
    $r->assertSame(3, $d->linksToRemove(), 'and links to take out per tag');

    $perLang = $D::between([7 => ['zemmour' => ['word' => 'Zemmour', 'langs' => [2], 'sources' => ['universe:3']]]],
        [7 => ['zemmour' => [1 => 51, 2 => 52]]], ['zemmour' => true]);
    $r->assertSame(['zemmour' => [51]], $perLang->remove[7], 'a word moved to one language leaves the others');

    $r->assert($D::between([], [], [])->isEmpty(), 'nothing to do is nothing to write');
    $r->assertSame([], $d->only([8])->products(), 'a plan kept to other products is empty');
});

$r->test('1050. The engine: the old one\'s rules, a plan that is NULL on a silence, and nothing written until somebody applies', function (TestRunner $r) {
    $dir = twiza_keywords_dir();
    $engine = strip_php_comments((string) file_get_contents($dir . '/src/Application/KeywordEngine.php'));
    $sources = strip_php_comments((string) file_get_contents($dir . '/src/Extension/KeywordSources.php'));
    $query = strip_php_comments((string) file_get_contents($dir . '/src/Infrastructure/ProductSourceQuery.php'));
    $main = strip_php_comments((string) file_get_contents($dir . '/twizakeywords.php'));

    $r->assert(strpos($engine, "if (!KeywordSources::complete()) {\n            return null;") !== false, 'a provider that does not answer makes the plan NULL');
    $r->assert(strpos($engine, "if (\$membership === null) {\n            return null;") !== false, 'and so does a membership it could not ask');
    $r->assert(strpos($query, 'if ($members === null) {') !== false, 'which the query reports rather than reading it as « no member »');
    $r->assert(strpos($sources, "self::\$complete = !\$failed && \$answered >= self::registered();") !== false,
        'complete means every module registered on the hook answered, enabled or not');

    /* apply(): the registry before the removals, the orphans only on a full pass */
    $r->assert(strpos($engine, '$this->sources->register($written);') < strpos($engine, '$this->tags->unlink('),
        'the registry grows by what was written, before anything is taken out');
    $r->assert(strpos($engine, '$orphans = $batch === 0 ? $this->tags->deleteOrphans() : 0;') !== false,
        'orphan tags are deleted only on a full pass: a batch would delete a tag the next batch reuses');
    $r->assert(strpos($engine, '$this->tags->reindex((int) $idProduct);') !== false, 'R10: the touched products are reindexed, they alone');

    /* off when installed, the owner switches it on */
    $r->assert(strpos($main, "Configuration::updateValue(KeywordEngine::CFG_AUTO, '0');") !== false, 'installed with the automatic engine OFF');
    $r->assert(strpos($main, 'if (self::$running || $idProduct < 1 || !KeywordEngine::isAutomatic()) {') !== false,
        'a product save writes nothing unless it is switched on');
    $r->assert(strpos($engine, 'if (!self::isAutomatic() || $now - (int) Configuration::get(self::CFG_CHECKED) < self::CHECK_EVERY) {') !== false,
        'and neither does the background pass');
    $r->assert(strpos($main, "if (!defined('_PS_ADMIN_DIR_') || self::\$running) {") !== false, 'which runs in the back office only — no visitor waits for it');
    $r->assert(strpos($main, "'actionAfterUpdateProductFormHandler'") !== false && strpos($main, "'actionAdminProductsControllerSaveAfter'") !== false,
        'a save is followed AFTER the form wrote its categories, on both product pages');

    /* categories: the subtree (R4), or the old direct link */
    $r->assert(strpos($query, 'c.`nleft` >= src.`nleft` AND c.`nright` <= src.`nright`') !== false, 'a category hands its words to its whole subtree');
    $r->assert(strpos($main, 'SourceType::SCOPE_SUBTREE') !== false, 'which is the scope installed');
    $r->assert(strpos($query, '(?<![\p{L}\p{N}])') !== false, 'a name term matches on word boundaries — « set » once matched inside « Khemisset »');
    $r->assert(substr_count($query, 'p.`active` = 1') >= 3, 'only active products are read');

    /* the silence, in behaviour */
    KeywordSources::reset([], false);
    $r->assert(!KeywordSources::complete(), 'a registered module that does not answer: incomplete');
    KeywordSources::reset([]);
    $r->assert(KeywordSources::complete(), 'no module registered at all is complete — there is nothing to wait for');
    $r->assertSame(null, KeywordSources::members('universe', [3], null), 'and a kind nobody answers for is NULL, never « no member »');
    $r->assertSame([], KeywordSources::types(2), 'and offers no kind on the screen');
    KeywordSources::reset();
});

$r->test('1051. The sources table: seeded once from inherit.php\'s vocabulary, a word taken out is stamped, the screen with the old screen\'s rights', function (TestRunner $r) {
    $dir = twiza_keywords_dir();
    $sql = strip_sql_comments((string) file_get_contents($dir . '/sql/install.sql'));
    preg_match_all('~CREATE TABLE IF NOT EXISTS `PREFIX_([a-z_]+)`~', $sql, $m);
    $r->assertSame(\TwizaKeywords::TABLES, $m[1], 'the module creates exactly the tables it declares');
    $raw = (string) file_get_contents($dir . '/sql/install.sql');
    $r->assertSame(0, preg_match('~/\*(?:(?!\*/).)*;\s*\n(?:(?!\*/).)*\*/~s', $raw), 'no semicolon inside a comment: the installer splits on them');
    $r->assert(strpos($raw, "CONCAT(`source_type`, ':', `source_id`, ':', `id_lang`), NULL)) STORED") !== false,
        'one LIVE row per (source, language, word); a removed one coexists');

    $repo = strip_php_comments((string) file_get_contents($dir . '/src/Infrastructure/SourceRepository.php'));
    $r->assert(stripos($repo, 'DELETE') === false, 'a source word is never deleted');
    $r->assert(strpos($repo, "'removed_at' => pSQL(date('Y-m-d H:i:s'))") !== false, 'it is stamped removed');
    $r->assert(strpos($repo, 'INSERT IGNORE INTO') !== false, 'the registry only grows');

    $seed = strip_php_comments((string) file_get_contents($dir . '/src/Infrastructure/VocabularySeeder.php'));
    $r->assert(strpos($seed, 'if (!$this->sources->isEmpty() || !is_file($vocabularyFile)) {') !== false, 'seeded ONCE: a table holding a row is never re-seeded');
    $r->assert(strpos($seed, "return (string) \$r['value'] === (string) \$value;") !== false,
        'a feature value matched EXACTLY, as inherit.php\'s array lookup did — the collation ignores accents');
    $V = require $dir . '/data/seed-vocabulary.php';
    $r->assertSame(['synonyms', 'name_synonyms', 'category_synonyms'], array_keys($V), 'the seed holds the three keyword lists, nothing else');
    $r->assert(in_array('hanbal', $V['synonyms']['Hanbel'] ?? [], true) && isset($V['name_synonyms']['argan']),
        'T06 (« Hanbal ») and D4 (argan by the name) are in it');
    $r->assert(is_file($dir . '/bin/legacy/inherit.php') && is_file($dir . '/bin/legacy/managed-words.json'),
        'the old engine and its registry are kept as history');

    $main = (string) file_get_contents($dir . '/twizakeywords.php');
    $r->assert(strpos($main, "public const LEGACY_TAB_CLASS = 'AdminTsTaxonomy';") !== false
        && strpos($main, '$this->inheritAccess(self::LEGACY_TAB_CLASS, self::TAB_CLASS);') !== false,
        'the screen inherits the old screen\'s rights');
    $r->assert(strpos($main, 'public function uninstall()') !== false && stripos(strip_php_comments($main), 'DROP TABLE') === false,
        'an uninstall drops no table');
});

$r->test('1052. The screen and the product page: rights per act, POST only, a confirmation that says what happens next, « tags hérités » read-only', function (TestRunner $r) {
    $dir = twiza_keywords_dir();
    $c = (string) file_get_contents($dir . '/controllers/admin/AdminTwizaKeywordsController.php');
    $r->assert(strpos($c, "\$this->table = 'ts_keyword_source';") !== false, 'the table is a LITERAL — a module class before parent::__construct() is a hard 500');
    $r->assert(strpos($c, "REQUEST_METHOD'] !== 'POST'") !== false && strpos($c, '$this->context->employee->id') !== false,
        'every action is a POST, by the employee of the session');
    foreach (["'apply' => 'edit'", "'set_auto' => 'edit'", "'add_word' => 'add'", "'remove_word' => 'delete'",
              "'set_inheritable' => 'edit'", "'add_exclusion' => 'add'", "'remove_exclusion' => 'delete'"] as $grant) {
        $r->assert(strpos($c, $grant) !== false, 'a grant for ' . $grant);
    }
    $r->assert(strpos($c, 'return $message . \' \' . (KeywordEngine::isAutomatic()') !== false, 'a confirmation says when the change reaches the products');
    $r->assert(strpos($c, 'foreach (Language::getLanguages(true) as $language) {') !== false,
        'the screen lists the ACTIVE languages only — the switched-off English printed « en » on every row of the old one');
    $r->assert(strpos($c, 'public const APPLY_BATCH = 120;') !== false && strpos($c, '$engine->apply($plan, self::APPLY_BATCH)') !== false,
        'a click writes a batch: the host kills a long request without a word');

    $tpl = (string) file_get_contents($dir . '/views/templates/admin/keywords.tpl');
    $r->assert(strpos($tpl, 'name="ts_inheritable" value="{if $w.inheritable}0{else}1{/if}"') !== false, 'the form posts the state asked for, not a toggle');
    $r->assert(strpos($tpl, 'value={if ') === false, 'no {if} inside an attribute value');
    $r->assert(substr_count($tpl, '{if') === substr_count($tpl, '{/if}'), 'the template is balanced');

    $hook = (string) file_get_contents($dir . '/views/templates/hook/product_keywords.tpl');
    $r->assert(strpos($hook, '<form') === false && strpos($hook, '<input') === false, 'the product page shows the words, edits none');
    $explained = (string) file_get_contents($dir . '/views/templates/hook/_explained.tpl');
    $r->assert(substr_count($explained, '{if') === substr_count($explained, '{/if}'), 'the shared part is balanced');
});

$r->test('1053. Every sentence on the screens speaks French and Arabic, and no Arabic count stands before its noun', function (TestRunner $r) {
    $dir = twiza_keywords_dir();
    $strings = [];
    foreach (glob($dir . '/views/templates/*/*.tpl') as $f) {
        preg_match_all("~\{l s='((?:[^'\\\\]|\\\\.)*)'~", (string) file_get_contents($f), $m);
        foreach ($m[1] as $s) { $strings[stripslashes($s)] = true; }
    }
    foreach ([$dir . '/controllers/admin/AdminTwizaKeywordsController.php', $dir . '/twizakeywords.php'] as $f) {
        preg_match_all("~->t\('((?:[^'\\\\]|\\\\.)*)'~", (string) file_get_contents($f), $m);
        foreach ($m[1] as $s) { $strings[stripslashes($s)] = true; }
    }
    $r->assert(count($strings) > 80, 'the screens\' sentences were read');
    $missing = [];
    foreach (['fr-FR', 'ar-SA'] as $loc) {
        $xlf = (string) file_get_contents($dir . '/translations/' . $loc . '/ModulesTwizakeywordsAdmin.' . $loc . '.xlf');
        foreach (array_keys($strings) as $s) {
            if (strpos($xlf, 'id="' . sha1($s) . '"') === false) { $missing[] = $loc . ': ' . $s; }
        }
    }
    $r->assertSame([], $missing, 'every one has a French and an Arabic target');
    $ar = simplexml_load_file($dir . '/translations/ar-SA/ModulesTwizakeywordsAdmin.ar-SA.xlf');
    $before = [];
    foreach ($ar->file->body->{'trans-unit'} as $u) {
        if (preg_match('~%(\d\$)?d\s+\p{Arabic}~u', (string) $u->target)) { $before[] = (string) $u->target; }
    }
    $r->assertSame([], $before, 'no Arabic number placed before the noun it counts');
});

$r->test('1055. Arabic search: a word with ع or ء is searched as the index holds it — the search page transliterated twice and lost them (1.1.0)', function (TestRunner $r) {
    $file = twiza_keywords_dir() . '/override/classes/Search.php';
    $r->assert(is_file($file), 'the module ships an override of Search');

    /* A stand-in for PrestaShop's sanitize(): what the real one does to these
       two marks — PREG_CLASS_SEARCH_EXCLUDE turns them into spaces — and
       nothing else. The override must hand them back. */
    if (!class_exists('SearchCore', false)) {
        eval('class SearchCore { public static function sanitize($string, $id_lang, $indexation = false, $iso_code = false, $keepHyphens = false) {
            return trim(preg_replace("~\s+~", " ", str_replace(["\u{02BF}", "\u{02BE}"], " ", mb_strtolower((string) $string))));
        } }');
    }
    if (!class_exists('TwizaSearchUnderTest', false)) {
        eval(str_replace(['<?php', 'class Search extends SearchCore'], ['', 'class TwizaSearchUnderTest extends SearchCore'], (string) file_get_contents($file)));
    }

    $r->assertSame('sl', SearchCore::sanitize("\u{02BF}sl", 3), 'what the search page did to « عسل » (ʿsl): « sl », too short, so nothing found');
    $r->assertSame("\u{02BF}sl", TwizaSearchUnderTest::sanitize("\u{02BF}sl", 3), 'now ʿsl, as the index holds it');
    $r->assertSame("z\u{02BF}fran", TwizaSearchUnderTest::sanitize("Z\u{02BF}fran", 3), 'zʿfran, not « z fran » — which found every word starting with fran');
    $r->assertSame("azya\u{02BE}", TwizaSearchUnderTest::sanitize("azya\u{02BE}", 3), 'and the hamza: azyaʾ (أزياء)');
    $r->assertSame('honey', TwizaSearchUnderTest::sanitize('Honey', 3), 'a query without either mark goes through untouched');
    $r->assertSame('', TwizaSearchUnderTest::sanitize('', 3), 'and an empty one stays empty');

    $code = strip_php_comments((string) file_get_contents($file));
    $r->assert(strpos($code, 'return parent::sanitize($string, $id_lang, $indexation, $iso_code, $keepHyphens);') !== false,
        'every other string is PrestaShop\'s own sanitize, untouched');
    $up = (string) file_get_contents(twiza_keywords_dir() . '/upgrade/upgrade-1.1.0.php');
    $r->assert(strpos($up, "\$module->addOverride('Search')") !== false && strpos($up, "strpos(\$installed, 'qxtwzaynxq') !== false") !== false,
        'upgrade 1.1.0 installs it once — a fresh install gets it from Module::install()');
});

$r->test('1056. Suggestions under the search box: Arabic stays Arabic, a word meets its fragment, the answer is read-only JSON and the theme draws it as a combobox (owner, 2026-10-12, Marketplace step 4)', function (TestRunner $r) {
    require_once twiza_keywords_dir() . '/src/Domain/SuggestMatch.php';
    $M = \Twiza\Keywords\Domain\SuggestMatch::class;

    $r->assertSame('metal', $M::fold('Métal'), 'case and accents set aside');
    $r->assertSame('زربيه', $M::fold('زربيّة'), 'the shadda goes and ة is ه — still Arabic, not « zrbyt »');
    $r->assertSame('اركان', $M::fold('أركان'), 'أ is ا');
    $r->assertSame($M::fold('أَرْكَان'), $M::fold('اركان'), 'the short vowels a shopper never types do not count');
    $r->assert($M::isArabic('زربية') && !$M::isArabic('tapis'), 'the script of what was typed is told apart');

    $r->assertSame(3, $M::score('tap', 'Tapis & Textile'), 'the label begins with it');
    $r->assertSame(2, $M::score('tex', 'Tapis & Textile'), 'one of its words does');
    $r->assertSame(1, $M::score('xti', 'Tapis & Textile'), 'it is inside');
    $r->assertSame(0, $M::score('cuir', 'Tapis & Textile'), 'or not at all');
    $r->assertSame(0, $M::score('', 'Tapis'), 'an empty fragment meets nothing');

    $svc = (string) file_get_contents(twiza_keywords_dir() . '/src/Application/SuggestionService.php');
    $code = strip_php_comments($svc);
    foreach (['INSERT', 'UPDATE', 'DELETE', 'REPLACE'] as $verb) {
        $r->assert(stripos($code, $verb . ' ') === false, 'the suggestions never ' . $verb);
    }
    $r->assert(strpos($code, '\\Search::find(') !== false, 'products come from the shop\'s own search — the results page\'s, fuzzy included');
    $r->assert(strpos($code, "ps.`active` = 1") !== false && strpos($code, "(int) \$row['n'] < 1") !== false,
        'only active products, and never a category with none');
    $r->assert(strpos($code, 'isset($taken[$key])') !== false && strpos($code, '$byName') !== false,
        'a word that repeats a category is dropped, and one line per category name');

    $ctl = strip_php_comments((string) file_get_contents(twiza_keywords_dir() . '/controllers/front/suggest.php'));
    $r->assert(strpos($ctl, '$this->ajax = true;') !== false && strpos($ctl, "parent::__construct();") < strpos($ctl, '$this->ajax = true;'),
        'the answer is JSON whatever the URL says — set after FrontController reads `ajax` from the request');
    $r->assert(strpos($ctl, 'application/json') !== false && strpos($ctl, 'noindex') !== false, 'served as JSON, never indexed');

    /* 1.2.0 — typo tolerance (PS_SEARCH_FUZZY on) corrects a TYPO, not any
       word: PrestaShop alone accepted 8 edits, and « xqzw » found 156
       products. Measured after: xqzw and qwerty → nothing; tapsi → tapis,
       argna → argan, zrbyh → zrbyt. TwizaSearchUnderTest is the override,
       loaded by test 1055. */
    if (class_exists('TwizaSearchUnderTest', false)) {
        $r->assertSame(1, TwizaSearchUnderTest::twizaTypoBudget('xqzw'), 'four letters may cost one edit — « xqzw » is 3 from « trz » and is not corrected');
        $r->assertSame(2, TwizaSearchUnderTest::twizaTypoBudget('tapsi'), 'five to eight may cost two — a swap, « tapsi » → tapis');
        $r->assertSame(3, TwizaSearchUnderTest::twizaTypoBudget('bijouterie'), 'longer words three');
    }
    $ov = strip_php_comments((string) file_get_contents(twiza_keywords_dir() . '/override/classes/Search.php'));
    $r->assert(strpos($ov, 'parent::findClosestWeightestWord($context, $queryString)') !== false
        && strpos($ov, 'levenshtein($closest, (string) $queryString) <= self::twizaTypoBudget') !== false,
        'PrestaShop chooses the closest word; the override only refuses one that is not a typo of it');
    $up12 = (string) file_get_contents(twiza_keywords_dir() . '/upgrade/upgrade-1.2.0.php');
    $r->assert(strpos($up12, "\$module->removeOverride('Search')") !== false && strpos($up12, "\$module->addOverride('Search')") !== false
        && strpos($up12, "'twizaTypoBudget') !== false") !== false,
        'upgrade 1.2.0 replaces the installed override once');

    $theme = dirname(twiza_keywords_dir(), 2) . '/themes/twiza';
    $tpl = (string) @file_get_contents($theme . '/modules/ps_searchbar/ps_searchbar.tpl');
    $js = (string) @file_get_contents($theme . '/assets/js/custom.4.js');
    if ($tpl !== '' && $js !== '') {
        $r->assert(strpos($tpl, "getModuleLink('twizakeywords', 'suggest')") !== false && strpos($tpl, 'type="search"') !== false,
            'the box asks this endpoint, and is not the type="text" ps_searchbar\'s own autocomplete binds');
        foreach (['Recherches suggérées', 'عمليات بحث مقترحة', 'Catégories', 'الأصناف', 'Créations', 'منتجات', 'Voir les %n% résultats', 'عرض كل النتائج (%n%)'] as $label) {
            $r->assert(strpos($tpl, $label) !== false, 'the box says « ' . $label . ' »');
        }
        $r->assert(preg_match("~function searchSuggest\\(\\).*?setAttribute\\('role', 'combobox'\\).*?aria-activedescendant.*?'Escape'~s", $js) === 1,
            'a combobox: the input owns the list, arrows move, Escape closes');
        $r->assert(strpos($js, 'innerHTML') === false || preg_match('~function searchSuggest\(\)(?:(?!function facetAccordion).)*innerHTML~s', $js) !== 1,
            'nothing the server sends is parsed as HTML');
    }
});

exit($r->summary());
