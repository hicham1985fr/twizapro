<?php
/**
 * TWIZA Solidarity — Back Office tab installation.
 *
 * P1 installs exactly ONE top-level tab, leading to the health/configuration
 * page. No child tabs: business entities get their own tabs from P2 onward.
 *
 * Idempotency: a tab with the same class_name is adopted, never duplicated.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Infrastructure\Installation;

if (!defined('_PS_VERSION_')) {
    exit;
}

class TabInstaller
{
    /** Stable technical class name. Renaming it would orphan employee permissions. */
    public const PARENT_TAB_CLASS = 'AdminTwizaSolidarity';

    /** @var string */
    private $moduleName;

    /** @var string[] */
    private $errors = [];

    public function __construct(string $moduleName)
    {
        $this->moduleName = $moduleName;
    }

    /** @return string[] */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Localised tab labels. Arabic and French are the store's active languages;
     * English is inactive here but supplied as a safe fallback.
     *
     * @return array<string, string> iso => label
     */
    public static function labels(): array
    {
        return [
            'fr' => 'TWIZA Solidarité',
            'ar' => 'تويزة للتضامن',
            'en' => 'TWIZA Solidarity',
        ];
    }

    public function tabExists(): bool
    {
        return (int) \Tab::getIdFromClassName(self::PARENT_TAB_CLASS) > 0;
    }

    /**
     * Create the parent tab, or adopt it if it already exists.
     */
    public function install(InstallJournal $journal): bool
    {
        $existingId = (int) \Tab::getIdFromClassName(self::PARENT_TAB_CLASS);

        if ($existingId > 0) {
            /* Retained from a previous installation — re-point it at this module
               and make sure it is visible again, but do NOT recreate it. */
            $journal->recordAdopted(InstallJournal::KIND_TAB, self::PARENT_TAB_CLASS);

            try {
                $tab = new \Tab($existingId);
                $tab->module = $this->moduleName;
                $tab->active = 1;
                $tab->update();
            } catch (\Throwable $e) {
                $this->errors[] = sprintf(
                    'Existing tab "%s" could not be re-activated: %s',
                    self::PARENT_TAB_CLASS,
                    $e->getMessage()
                );

                return false;
            }

            return true;
        }

        try {
            $tab = new \Tab();
            $tab->class_name = self::PARENT_TAB_CLASS;
            $tab->module = $this->moduleName;
            $tab->id_parent = 0; // top-level entry
            $tab->active = 1;
            $tab->icon = 'store';
            $tab->name = $this->buildNamePerLanguage();

            if (!$tab->add()) {
                $this->errors[] = sprintf('Tab "%s" could not be created.', self::PARENT_TAB_CLASS);

                return false;
            }
        } catch (\Throwable $e) {
            $this->errors[] = sprintf(
                'Tab "%s" creation threw: %s',
                self::PARENT_TAB_CLASS,
                $e->getMessage()
            );

            return false;
        }

        $journal->recordCreated(
            InstallJournal::KIND_TAB,
            self::PARENT_TAB_CLASS,
            ['id_tab' => (int) $tab->id]
        );

        return true;
    }

    /**
     * Remove the tab. Called by standard uninstall and by failed-install
     * rollback. Removing a tab destroys no business data — the tab is a pure
     * navigation entry — so this is safe at uninstall time.
     */
    public function remove(): bool
    {
        $id = (int) \Tab::getIdFromClassName(self::PARENT_TAB_CLASS);

        if ($id <= 0) {
            return true; // already absent — idempotent
        }

        try {
            $tab = new \Tab($id);

            if (!\Validate::isLoadedObject($tab)) {
                return true;
            }

            return (bool) $tab->delete();
        } catch (\Throwable $e) {
            $this->errors[] = sprintf('Tab "%s" could not be removed: %s', self::PARENT_TAB_CLASS, $e->getMessage());

            return false;
        }
    }

    /**
     * Number of tab rows carrying our class name. Anything other than 0 or 1
     * means a duplication bug, which the lifecycle test asserts against.
     */
    public function countTabRows(): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'tab`'
            . ' WHERE `class_name` = \'' . pSQL(self::PARENT_TAB_CLASS) . '\''
        );
    }

    /**
     * Tab names keyed by id_lang, for every installed language.
     *
     * @return array<int, string>
     */
    private function buildNamePerLanguage(): array
    {
        $labels = self::labels();
        $names = [];

        foreach (\Language::getLanguages(false) as $language) {
            $iso = strtolower((string) $language['iso_code']);
            $names[(int) $language['id_lang']] = $labels[$iso] ?? $labels['en'];
        }

        if ($names === []) {
            $names[(int) \Configuration::get('PS_LANG_DEFAULT')] = $labels['en'];
        }

        return $names;
    }
}
