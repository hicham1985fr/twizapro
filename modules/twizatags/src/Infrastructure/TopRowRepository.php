<?php
/**
 * TWIZA Tags — where the row under the header is kept (ADR-341).
 *
 * One setting, `TS_TOP_ROW`: the chosen collections' category ids, in order,
 * as JSON. Kept apart from `ts_tag_placement` on purpose: the placements say
 * where a collection is a door on a page; this row is one list for the whole
 * shop, and choosing it must not touch them.
 *
 * Nothing is shown until someone chooses: an empty setting is an empty row.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Tags\Infrastructure;

use Twiza\Tags\Domain\TopRow;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class TopRowRepository
{
    public const CFG = 'TS_TOP_ROW';

    /** @var TagRepository */
    private $tags;

    public function __construct(?TagRepository $tags = null)
    {
        $this->tags = $tags ?: new TagRepository();
    }

    /** @return int[] the chosen collections, in order */
    public function ids(): array
    {
        return TopRow::decode((string) \Configuration::get(self::CFG));
    }

    /** @param int[] $ids */
    public function save(array $ids): bool
    {
        return (bool) \Configuration::updateValue(self::CFG, TopRow::encode($ids));
    }

    /**
     * What a visitor sees: the chosen collections that are switched on and
     * hold at least one visible product, in the chosen order.
     *
     * @return array<int, array{id: int, name: string, link_rewrite: string, products: int}>
     */
    public function entries(int $idLang): array
    {
        $chosen = $this->ids();

        if ($chosen === []) {
            return [];
        }

        $byId = [];

        foreach ($this->tags->tags($idLang, true) as $tag) {
            if ((int) $tag['products'] > 0) {
                $byId[(int) $tag['id_category']] = $tag;
            }
        }

        $out = [];

        foreach ($chosen as $id) {
            if (isset($byId[$id])) {
                $out[] = [
                    'id' => $id,
                    'name' => (string) $byId[$id]['name'],
                    'link_rewrite' => (string) $byId[$id]['link_rewrite'],
                    'products' => (int) $byId[$id]['products'],
                ];
            }
        }

        return $out;
    }
}
