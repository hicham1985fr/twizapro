<?php
/**
 * TWIZA Solidarity — Back Office: the vocabulary the search inherits.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  CPS §16-2 ASKS FOR FOUR FLAGS. THIS SCREEN WRITES ONE, AND SAYS WHY   │
 * │  FOR THE OTHER THREE.                                                  │
 * │                                                                        │
 * │    inheritable   STORED   — the engine may add this word, or may not   │
 * │    searchable    MEASURED — it is in the index or it is not            │
 * │    language      MEASURED — `ps_tag.id_lang`, already native           │
 * │    visible_front STRUCTURAL — no template renders a product tag        │
 * │                                                                        │
 * │  A screen with four checkboxes would have been faithful to the LETTER  │
 * │  and a lie in three places: two of them cannot disagree with what they │
 * │  report, and the third would be a switch wired to nothing. The         │
 * │  distinction is `TaxonomyWordPolicy::flags()`, and this screen renders │
 * │  it rather than restating it.                                          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * AND R8, WHICH EXISTED AND WAS UNUSABLE
 *
 * « Possibilité d'exclure un tag hérité au niveau produit » has been in
 * `bin/taxonomy/inherit.php` since phase 6, reading a hardcoded array that was
 * always empty. The mechanism worked and nobody but a developer could reach it.
 * This screen is the « au niveau produit » half of that sentence.
 *
 * NOTHING HERE WRITES A TAG. The taxonomy scripts own `ps_tag`, and a second
 * writer would be a second answer to what a product carries. This screen
 * records DECISIONS; `inherit.php` applies them on its next run, and the screen
 * says so rather than pretending a toggle reindexed the catalogue.
 *
 * AND NOTHING HERE SENDS ANYTHING.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Domain\Taxonomy\TaxonomyWordPolicy;
use Twiza\Solidarity\Infrastructure\Persistence\TaxonomyWordRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\FormLanguages;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsTaxonomyController extends ModuleAdminController
{
    /** @var TaxonomyWordRepository */
    private $repository;

    public function __construct()
    {
        $this->bootstrap = true;
        /* The LITERAL, not the repository constant: `parent::__construct()`
           derives `$this->identifier` from it and the module autoloader is not
           registered until the parent has run — naming a module class here is a
           hard 500 (ADR-204's lesson, and the badges controller carries the
           same note). */
        $this->table = 'ts_taxonomy_word';
        $this->lang = false;
        parent::__construct();

        $this->repository = new TaxonomyWordRepository();
    }

    public function initContent()
    {
        $this->handleActions();

        $idLang = (int) $this->context->language->id;
        $search = trim((string) Tools::getValue('ts_word_search'));

        $words = $this->repository->words($search, 200);

        /* The language column shows ISO codes, not ids: « 1, 2, 3 » is a row
           nobody can check. And only the ACTIVE ones: the switched-off
           English printed « en » on every row of a column nobody can act on.
           A word written only in a hidden language reads « — ». */
        $isoByLang = [];

        foreach (FormLanguages::active() as $language) {
            $isoByLang[(int) $language['id_lang']] = (string) $language['iso_code'];
        }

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

        $this->context->smarty->assign([
            'ts_words' => $words,
            'ts_word_search' => $search,
            'ts_exclusions' => $this->repository->exclusionRows($idLang, 200),
            /* The four flags and how each is answered — rendered from the
               policy so the screen cannot describe them differently from the
               code that applies them. */
            /* The « why » column is a sentence an employee reads, not a key. */
            'ts_flags' => array_map(function (array $flag): array {
                $flag['why'] = $this->module->t((string) $flag['why']);

                return $flag;
            }, TaxonomyWordPolicy::flags()),
            'ts_editable_flags' => TaxonomyWordPolicy::editableFlags(),
            /* REFUSALS IN FORCE, not rows. A decision is never deleted, so a
               word refused and later allowed again still has a row — counting
               rows would report a refusal that was lifted. */
            'ts_decided_count' => $this->repository->refusalsInForce(),
            /* Two permissions, two different acts: deciding a word is not
               inheritable is a vocabulary change, excluding one from a product
               is a catalogue change. */
            'ts_can_decide' => $this->access('edit'),
            'ts_can_exclude' => $this->access('add'),
            'ts_can_clear' => $this->access('delete'),
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
            'ts_token' => $this->token,
        ]);

        $this->content .= $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/taxonomy.tpl'
        );

        parent::initContent();
    }

    private function handleActions(): void
    {
        if (!Tools::isSubmit('submitTsTaxonomyAction') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        /* From the session, never the form: an exclusion changes what a
           customer can find, and « who decided this » is the one column on
           this screen whose whole value is the name on it. */
        $employee = (int) $this->context->employee->id;
        $action = (string) Tools::getValue('ts_action');

        $needs = [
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
            case 'set_inheritable':
                $this->setInheritable($employee);
                break;

            case 'add_exclusion':
                $this->addExclusion($employee);
                break;

            case 'remove_exclusion':
                $this->revokeExclusion($employee);
                break;
        }
    }

    private function setInheritable(int $employee): void
    {
        $word = (string) Tools::getValue('ts_word');
        $why = TaxonomyWordPolicy::refuseWord($word);

        if ($why !== '') {
            $this->errors[] = $this->module->t($why);

            return;
        }

        /* The posted value is the STATE ASKED FOR, not a toggle of whatever the
           row happens to say now: two employees on the same screen would
           otherwise flip each other's decision and neither would see it. */
        $inheritable = (int) Tools::getValue('ts_inheritable') === 1;

        if (!$this->repository->setInheritable($word, $inheritable,
                $employee, (string) Tools::getValue('ts_note'))) {
            $this->errors[] = $this->module->t('That decision could not be recorded.');

            return;
        }

        $this->confirmations[] = $inheritable
            ? $this->module->t('Recorded: this word may be inherited again. Run the inheritance pass to apply it.')
            : $this->module->t('Recorded: this word will not be inherited. Run the inheritance pass to apply it.');
    }

    private function addExclusion(int $employee): void
    {
        $idProduct = (int) Tools::getValue('ts_id_product');
        $word = (string) Tools::getValue('ts_word');
        $why = TaxonomyWordPolicy::refuseWord($word);

        if ($why !== '') {
            $this->errors[] = $this->module->t($why);

            return;
        }

        /* Checked because an exclusion on a product that does not exist is a
           row nobody can read and nothing will ever apply. */
        if (!$this->repository->productExists($idProduct)) {
            $this->errors[] = $this->module->t('There is no product with that identifier.');

            return;
        }

        if (!$this->repository->addExclusion($idProduct, $word,
                (string) Tools::getValue('ts_reason'), $employee)) {
            $this->errors[] = $this->module->t('That exclusion could not be recorded.');

            return;
        }

        $this->confirmations[] = $this->module->t('Exclusion recorded. Run the inheritance pass to apply it.');
    }

    /**
     * Allow the word here again — without erasing that it was refused.
     *
     * The repository REVOKES rather than deletes: an exclusion changed what a
     * customer could find, so « why was this not searchable in March » must
     * have an answer in April. Guard 9 forbids a DELETE here for exactly that
     * reason, and the first version of this screen had one.
     */
    private function revokeExclusion(int $employee): void
    {
        $idProduct = (int) Tools::getValue('ts_id_product');
        $word = (string) Tools::getValue('ts_word');

        if (!$this->repository->revokeExclusion($idProduct, $word,
                $employee, (string) Tools::getValue('ts_reason'))) {
            $this->errors[] = $this->module->t('That exclusion could not be lifted.');

            return;
        }

        $this->confirmations[] = $this->module->t('The word is allowed here again, and the record that it was refused is kept. Run the inheritance pass to apply it.');
    }
}
