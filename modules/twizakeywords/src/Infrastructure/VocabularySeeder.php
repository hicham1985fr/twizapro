<?php
/**
 * TWIZA Keywords — the sources table seeded ONCE from the vocabulary
 * inherit.php used to read (data/seed-vocabulary.php), and the registry from
 * the words it wrote (bin/legacy/managed-words.json).
 *
 * A feature-value synonym was keyed by the value's French NAME, among five
 * features (Matière, Technique, Origine, Type, Style), and inherit.php gave it
 * to every product carrying a value of that name. The seed keeps exactly
 * that: the words go to EVERY value of that name among the five features.
 *
 * Never runs on a table that already holds a row: once seeded, the table is
 * the truth and the file is history.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Keywords\Infrastructure;

use Db;
use Twiza\Keywords\Domain\SourceType;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class VocabularySeeder
{
    /** The five features inherit.php read, by their French names. */
    public const FEATURES = ['Matière', 'Technique', 'Origine', 'Type', 'Style'];

    /** @var SourceRepository */
    private $sources;

    /** @var Db */
    private $db;

    public function __construct(?SourceRepository $sources = null, ?Db $db = null)
    {
        $this->sources = $sources ?: new SourceRepository();
        $this->db = $db ?: Db::getInstance();
    }

    /** @return array{seeded: bool, words: int, refused: string[], unmatched: string[], managed: int} */
    public function seed(string $vocabularyFile, string $managedFile): array
    {
        $report = ['seeded' => false, 'words' => 0, 'refused' => [], 'unmatched' => [], 'managed' => 0];

        if (!$this->sources->isEmpty() || !is_file($vocabularyFile)) {
            return $report;
        }

        $V = require $vocabularyFile;
        $put = function (string $type, int $id, array $words) use (&$report): void {
            foreach ($words as $word) {
                $why = $this->sources->add($type, $id, 0, (string) $word, 0);

                if ($why === '') {
                    ++$report['words'];
                } elseif ($why !== 'This source already hands down that word.') {
                    $report['refused'][] = $type . ':' . $id . ' ' . $word . ' (' . $why . ')';
                }
            }
        };

        /* feature values, by name, among the five features */
        $idFr = (int) \Language::getIdByIso('fr') ?: (int) \Configuration::get('PS_LANG_DEFAULT');
        $names = implode(', ', array_map(static function (string $n): string {
            return '\'' . pSQL($n) . '\'';
        }, self::FEATURES));

        foreach ((array) ($V['synonyms'] ?? []) as $value => $words) {
            /* EXACT, as inherit.php's array lookup was: the column's collation
               ignores case and accents, so « = » alone would also take a value
               spelled differently. */
            $rows = array_filter((array) $this->db->executeS('SELECT DISTINCT fv.`id_feature_value`, vl.`value`
                  FROM `' . _DB_PREFIX_ . 'feature_value` fv
                  JOIN `' . _DB_PREFIX_ . 'feature_value_lang` vl ON vl.`id_feature_value` = fv.`id_feature_value` AND vl.`id_lang` = ' . $idFr . '
                  JOIN `' . _DB_PREFIX_ . 'feature_lang` fl ON fl.`id_feature` = fv.`id_feature` AND fl.`id_lang` = ' . $idFr . '
                 WHERE fl.`name` IN (' . $names . ') AND vl.`value` = \'' . pSQL((string) $value) . '\''),
                static function (array $r) use ($value): bool {
                    return (string) $r['value'] === (string) $value;
                });
            $ids = array_values(array_unique(array_map('intval', array_column($rows, 'id_feature_value'))));

            if ($ids === []) {
                $report['unmatched'][] = (string) $value;
            }

            foreach ($ids as $id) {
                $put(SourceType::FEATURE_VALUE, $id, (array) $words);
            }
        }

        foreach ((array) ($V['category_synonyms'] ?? []) as $idCategory => $words) {
            $put(SourceType::CATEGORY, (int) $idCategory, (array) $words);
        }

        foreach ((array) ($V['name_synonyms'] ?? []) as $term => $words) {
            $id = $this->sources->termId((string) $term);

            if ($id > 0) {
                $put(SourceType::NAME_TERM, $id, (array) $words);
            }
        }

        if (is_file($managedFile)) {
            $managed = array_values(array_unique(array_map('strval', (array) json_decode((string) file_get_contents($managedFile), true))));
            $this->sources->register($managed, 'legacy');
            $report['managed'] = count($managed);
        }

        $report['seeded'] = true;

        return $report;
    }
}
