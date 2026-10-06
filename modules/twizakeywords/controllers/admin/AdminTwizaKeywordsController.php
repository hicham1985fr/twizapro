<?php
/**
 * TWIZA Keywords — Back Office: the words a product inherits, where they come
 * from, and the engine that writes them.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  FIVE THINGS ON ONE SCREEN, each with its own right:                    │
 * │   · the engine — what it would change, and the switch (edit);           │
 * │   · the sources — a category, a Type, a term in a name, a univers,     │
 * │     and the words each hands down (add / delete);                      │
 * │   · the words — may this word be inherited at all (edit);              │
 * │   · R8 — this product refuses this word (add / delete);                │
 * │   · one product explained: every word, and where it comes from.        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The screen of twizasolidarity it replaces recorded decisions and said « run
 * the inheritance pass ». This one runs it: on a click, or by itself once the
 * owner switches the engine on.
 *
 * NOTHING HERE SENDS ANYTHING.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Keywords\Application\KeywordEngine;
use Twiza\Keywords\Domain\KeywordPolicy;
use Twiza\Keywords\Domain\SourceType;
use Twiza\Keywords\Extension\KeywordSources;
use Twiza\Keywords\Infrastructure\DecisionRepository;
use Twiza\Keywords\Infrastructure\SourceLabels;
use Twiza\Keywords\Infrastructure\SourceRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTwizaKeywordsController extends ModuleAdminController
{
    /** Products written per click: the host kills a long request without a word. */
    public const APPLY_BATCH = 120;

    /** @var DecisionRepository */
    private $decisions;

    /** @var SourceRepository */
    private $sources;

    public function __construct()
    {
        $this->bootstrap = true;
        /* The LITERAL: parent::__construct() runs before the module autoloader. */
        $this->table = 'ts_keyword_source';
        $this->lang = false;
        parent::__construct();

        $this->decisions = new DecisionRepository();
        $this->sources = new SourceRepository();
    }

    public function initContent()
    {
        $this->handleActions();

        $idLang = (int) $this->context->language->id;
        $engine = new KeywordEngine();
        $plan = $engine->plan();
        $labels = new SourceLabels();

        /* ── the sources and their words ── */
        $types = $this->sourceTypes($idLang);
        $current = (string) Tools::getValue('tk_type', SourceType::CATEGORY);

        if (!isset($types[$current])) {
            $current = SourceType::CATEGORY;
        }

        $live = $this->sources->liveWords($current);
        $names = $labels->forKeys(array_keys($live), $idLang);
        $isoByLang = $this->isoByLang();
        $sourceRows = [];

        foreach ($live as $key => $words) {
            [, $id] = SourceType::split($key);
            $sourceRows[] = [
                'id' => $id,
                'name' => $names[$key]['name'] ?? ('#' . $id),
                'words' => array_map(static function (array $w) use ($isoByLang): array {
                    $w['lang_label'] = $w['lang'] === 0 ? '' : ($isoByLang[$w['lang']] ?? '?');

                    return $w;
                }, $words),
            ];
        }

        usort($sourceRows, static function (array $a, array $b): int {
            return strcmp($a['name'], $b['name']);
        });

        /* ── the words the catalogue carries ── */
        $search = trim((string) Tools::getValue('ts_word_search'));
        $words = $this->decisions->words($search, 200);

        foreach ($words as &$word) {
            $codes = [];

            foreach (explode(',', (string) $word['lang_ids']) as $id) {
                if (isset($isoByLang[(int) $id])) {
                    $codes[] = $isoByLang[(int) $id];
                }
            }

            $word['languages_label'] = $codes === [] ? '—' : implode(' · ', $codes);
        }
        unset($word);

        /* ── one product, explained ── */
        $idProduct = (int) Tools::getValue('tk_product');
        $explained = $idProduct > 0 ? $engine->explain($idProduct) : null;
        $explainLabels = [];

        if ($explained !== null) {
            $keys = [];

            foreach ($explained['expected'] as $entry) {
                foreach ($entry['sources'] as $k) {
                    $keys[$k] = true;
                }
            }

            $explainLabels = $labels->forKeys(array_keys($keys), $idLang);
        }

        $this->context->smarty->assign([
            'tk_plan' => $plan === null ? null : [
                'products' => count($plan->products()),
                'add' => $plan->wordsToAdd(),
                'remove' => $plan->linksToRemove(),
                'kept' => $plan->kept,
                'human' => $plan->human,
                'sample' => $this->sample($plan, $idLang),
            ],
            'tk_auto' => KeywordEngine::isAutomatic(),
            'tk_scope' => KeywordEngine::categoryScope(),
            'tk_batch' => self::APPLY_BATCH,
            'tk_types' => $types,
            'tk_type' => $current,
            'tk_choices' => $current === SourceType::NAME_TERM ? [] : $labels->choices($current, $idLang),
            'tk_sources' => $sourceRows,
            'tk_languages' => $isoByLang,
            'tk_product' => $idProduct,
            'tk_explained' => $explained,
            'tk_explain_labels' => $explainLabels,
            'tk_product_name' => $idProduct > 0 ? (string) Product::getProductName($idProduct, null, $idLang) : '',
            'ts_words' => $words,
            'ts_word_search' => $search,
            'ts_exclusions' => $this->decisions->exclusionRows($idLang, 200, (int) Tools::getValue('tk_excl_product')),
            'ts_revoked' => $this->decisions->revokedCount(),
            'ts_flags' => array_map(function (array $flag): array {
                $flag['why'] = $this->module->t((string) $flag['why']);

                return $flag;
            }, KeywordPolicy::flags()),
            'ts_decided_count' => $this->decisions->refusalsInForce(),
            'tk_can_edit' => $this->access('edit'),
            'tk_can_add' => $this->access('add'),
            'tk_can_delete' => $this->access('delete'),
            'tk_action' => self::$currentIndex . '&token=' . $this->token,
            'tk_token' => $this->token,
        ]);

        $this->content .= $this->context->smarty->fetch(_PS_MODULE_DIR_ . 'twizakeywords/views/templates/admin/keywords.tpl');

        parent::initContent();
    }

    /** @return array<string, string> type => name, the built-in kinds first */
    private function sourceTypes(int $idLang): array
    {
        return [
            SourceType::CATEGORY => $this->module->t('Category'),
            SourceType::FEATURE_VALUE => $this->module->t('Feature value'),
            SourceType::NAME_TERM => $this->module->t('Term in the name'),
        ] + KeywordSources::types($idLang);
    }

    /** @return array<int, string> active languages, id => iso */
    private function isoByLang(): array
    {
        $out = [];

        foreach (Language::getLanguages(true) as $language) {
            $out[(int) $language['id_lang']] = (string) $language['iso_code'];
        }

        return $out;
    }

    /** The first products the plan would change, named, with what changes. */
    private function sample(\Twiza\Keywords\Domain\KeywordDiff $plan, int $idLang): array
    {
        $out = [];

        foreach (array_slice($plan->products(), 0, 12) as $idProduct) {
            $add = [];

            foreach ($plan->add[$idProduct] ?? [] as $words) {
                foreach ($words as $w) {
                    $add[KeywordPolicy::normalise($w)] = $w;
                }
            }

            $out[] = [
                'id' => $idProduct,
                'name' => (string) Product::getProductName($idProduct, null, $idLang),
                'add' => array_values($add),
                'remove' => array_keys($plan->remove[$idProduct] ?? []),
            ];
        }

        return $out;
    }

    /* ═══════════════════════════ actions ═══════════════════════════ */

    private function handleActions(): void
    {
        if (!Tools::isSubmit('submitTwizaKeywords') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        $employee = (int) $this->context->employee->id;
        $action = (string) Tools::getValue('tk_do');
        $needs = [
            'apply' => 'edit',
            'set_auto' => 'edit',
            'add_word' => 'add',
            'remove_word' => 'delete',
            'set_inheritable' => 'edit',
            'add_exclusion' => 'add',
            'remove_exclusion' => 'delete',
        ];

        if (!isset($needs[$action])) {
            $this->errors[] = $this->module->t('That action is not available.');

            return;
        }

        if (!$this->access($needs[$action])) {
            $this->errors[] = $this->module->t('You do not have permission to do that here.');

            return;
        }

        switch ($action) {
            case 'apply':
                $this->applyNow();
                break;
            case 'set_auto':
                KeywordEngine::setAutomatic((int) Tools::getValue('tk_auto') === 1);
                $this->confirmations[] = KeywordEngine::isAutomatic()
                    ? $this->module->t('The engine now writes by itself: when a product is saved, and every few minutes while the back office is in use.')
                    : $this->module->t('The engine no longer writes by itself. Nothing changes until you apply.');
                break;
            case 'add_word':
                $this->addWords($employee);
                break;
            case 'remove_word':
                if ($this->sources->remove((int) Tools::getValue('tk_row'), $employee)) {
                    $this->confirmations[] = $this->wrote($this->module->t('The word is taken out of this source. The record is kept.'));
                } else {
                    $this->errors[] = $this->module->t('That word could not be taken out.');
                }
                break;
            case 'set_inheritable':
                $this->setInheritable($employee);
                break;
            case 'add_exclusion':
                $this->addExclusion($employee);
                break;
            case 'remove_exclusion':
                if ($this->decisions->revokeExclusion((int) Tools::getValue('ts_id_product'), (string) Tools::getValue('ts_word'),
                    $employee, (string) Tools::getValue('ts_reason'))) {
                    $this->confirmations[] = $this->wrote($this->module->t('The word is allowed here again, and the record that it was refused is kept.'));
                } else {
                    $this->errors[] = $this->module->t('That exclusion could not be lifted.');
                }
                break;
        }
    }

    /** A confirmation, and what happens next — said, never implied. */
    private function wrote(string $message): string
    {
        return $message . ' ' . (KeywordEngine::isAutomatic()
            ? $this->module->t('The engine will carry it to the products within a few minutes.')
            : $this->module->t('It reaches the products when you apply.'));
    }

    private function applyNow(): void
    {
        $engine = new KeywordEngine();
        $plan = $engine->plan();

        if ($plan === null) {
            $this->errors[] = $this->module->t('A module that hands down words did not answer, so nothing was written. Nothing is taken out on a silence.');

            return;
        }

        if ($plan->isEmpty()) {
            $this->confirmations[] = $this->module->t('Every product already carries its words. Nothing to write.');

            return;
        }

        $r = $engine->apply($plan, self::APPLY_BATCH);
        $left = count($plan->products()) - $r['products'];
        $this->confirmations[] = sprintf($this->module->t('%1$d products written: %2$d words added, %3$d links taken out, each product reindexed.'),
            $r['products'], $r['added'], $r['removed'])
            . ($left > 0 ? ' ' . sprintf($this->module->t('%d products are left: apply again.'), $left) : '');

        foreach (array_slice($r['failures'], 0, 5) as $failure) {
            $this->warnings[] = $failure;
        }
    }

    /** One or several words — one per line or separated by « ; » — for one source. */
    private function addWords(int $employee): void
    {
        $type = (string) Tools::getValue('tk_type');
        $idLang = (int) Tools::getValue('tk_lang');
        $sourceId = (int) Tools::getValue('tk_source');

        if ($type === SourceType::NAME_TERM) {
            $sourceId = $this->sources->termId((string) Tools::getValue('tk_term'));

            if ($sourceId < 1) {
                $this->errors[] = $this->module->t('Enter the term to look for in a product name.');

                return;
            }
        }

        $added = 0;

        foreach (preg_split('~[\r\n;]+~u', (string) Tools::getValue('tk_words')) as $word) {
            if (trim($word) === '') {
                continue;
            }

            $why = $this->sources->add($type, $sourceId, $idLang, $word, $employee);

            if ($why === '') {
                ++$added;
            } else {
                $this->errors[] = trim($word) . ' — ' . $this->module->t($why);
            }
        }

        if ($added > 0) {
            $this->confirmations[] = $this->wrote(sprintf($this->module->t('%d words recorded for this source.'), $added));
        }
    }

    private function setInheritable(int $employee): void
    {
        $word = (string) Tools::getValue('ts_word');
        $why = KeywordPolicy::refuseWord($word);

        if ($why !== '') {
            $this->errors[] = $this->module->t($why);

            return;
        }

        /* The STATE ASKED FOR, not a toggle: two employees on this screen would
           otherwise flip each other's decision. */
        $inheritable = (int) Tools::getValue('ts_inheritable') === 1;

        if (!$this->decisions->setInheritable($word, $inheritable, $employee, (string) Tools::getValue('ts_note'))) {
            $this->errors[] = $this->module->t('That decision could not be recorded.');

            return;
        }

        $this->confirmations[] = $this->wrote($inheritable
            ? $this->module->t('Recorded: this word may be inherited again.')
            : $this->module->t('Recorded: this word will not be inherited.'));
    }

    private function addExclusion(int $employee): void
    {
        $idProduct = (int) Tools::getValue('ts_id_product');
        $word = (string) Tools::getValue('ts_word');
        $why = KeywordPolicy::refuseWord($word);

        if ($why !== '') {
            $this->errors[] = $this->module->t($why);

            return;
        }

        if (!$this->decisions->productExists($idProduct)) {
            $this->errors[] = $this->module->t('There is no product with that identifier.');

            return;
        }

        if (!$this->decisions->addExclusion($idProduct, $word, (string) Tools::getValue('ts_reason'), $employee)) {
            $this->errors[] = $this->module->t('That exclusion could not be recorded.');

            return;
        }

        $this->confirmations[] = $this->wrote($this->module->t('Exclusion recorded.'));
    }
}
