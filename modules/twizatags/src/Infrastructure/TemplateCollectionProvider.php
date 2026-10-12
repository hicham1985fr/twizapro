<?php
/**
 * TWIZA Tags — the collections a product TEMPLATE may put a product in
 * (twizatemplates, 2026-10-12).
 *
 * A collection is a category (ADR-328), but putting a product in one is
 * more than a category link: its family's shelves follow (ShelfMap) and the
 * facet cache is dropped. So twizatemplates never writes `category_product`
 * for a collection: it asks this class, which goes through
 * TagCatalogueService::tagProducts — the door the bulk tool uses.
 *
 * Only loaded when twizatemplates fires its hook.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Tags\Infrastructure;

use Twiza\Tags\Application\TagCatalogueService;
use Twiza\Templates\Extension\TemplateElementProvider;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class TemplateCollectionProvider implements TemplateElementProvider
{
    /** @var TagRepository */
    private $repository;

    public function __construct(?TagRepository $repository = null)
    {
        $this->repository = $repository ?: new TagRepository();
    }

    public function key(): string
    {
        return 'collections';
    }

    /** @return array<int, string> every collection, a switched-off one marked */
    public function options(int $idLang): array
    {
        $out = [];

        foreach ($this->repository->tags($idLang) as $t) {
            $out[(int) $t['id_category']] = (string) $t['name'] . ((int) $t['active'] === 1 ? '' : ' (off)');
        }

        return $out;
    }

    /** @return int[] */
    public function onProduct(int $idProduct): array
    {
        $collections = array_keys($this->options((int) \Configuration::get('PS_LANG_DEFAULT')));
        $mine = array_map('intval', \Product::getProductCategories($idProduct));

        return array_values(array_intersect($collections, $mine));
    }

    /** @return array{ok: bool, changed: int, message: string} */
    public function apply(int $idProduct, array $ids, int $idEmployee): array
    {
        $service = new TagCatalogueService($this->repository);
        $changed = 0;
        $failed = [];

        foreach (array_unique(array_map('intval', $ids)) as $idTag) {
            $r = $service->tagProducts($idTag, [$idProduct], true);

            if (!empty($r['ok'])) {
                $changed += (int) $r['changed'];
            } else {
                $failed[] = $idTag;
            }
        }

        return [
            'ok' => $failed === [],
            'changed' => $changed,
            'message' => $failed === [] ? '' : 'Not a collection: ' . implode(', ', $failed),
        ];
    }

    /** @return array{ok: bool, changed: int, message: string} */
    public function revert(int $idProduct, array $ids, int $idEmployee): array
    {
        $service = new TagCatalogueService($this->repository);
        $changed = 0;

        foreach (array_unique(array_map('intval', $ids)) as $idTag) {
            $r = $service->tagProducts($idTag, [$idProduct], false);
            $changed += (int) ($r['changed'] ?? 0);
        }

        return ['ok' => true, 'changed' => $changed, 'message' => ''];
    }
}
