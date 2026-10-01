<?php
/**
 * TWIZA Solidarity — creating a main tag, renaming it, and putting products on it.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EVERY WRITE HERE GOES THROUGH PRESTASHOP'S OWN OBJECTS.               │
 * │                                                                        │
 * │  A tag is a Category, and a product carries it through                 │
 * │  `category_product`. `Category::add()` keeps the nested tree right and │
 * │  `Product::addToCategories()` / `deleteCategory()` keep positions and │
 * │  fire the hooks the faceted search listens to. An INSERT here would    │
 * │  do none of that, and a product would sit in a category the filters   │
 * │  do not know it is in.                                                 │
 * │                                                                        │
 * │  A product never loses its DEFAULT category through this screen: the   │
 * │  default is where its URL and breadcrumb live, and a tag is a door,    │
 * │  not an address.                                                       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Tag;

use Twiza\Solidarity\Domain\Tag\TagContext;
use Twiza\Solidarity\Infrastructure\Persistence\TagRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\FacetCache;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class TagCatalogueService
{
    /** @var TagRepository */
    private $repository;

    public function __construct(?TagRepository $repository = null)
    {
        $this->repository = $repository ?: new TagRepository();
    }

    /**
     * Create a tag under the tag branch, named in every language given.
     *
     * @param array<int, string> $names id_lang => name
     *
     * @return array{ok: bool, message: string, id?: int}
     */
    public function create(array $names): array
    {
        $root = TagRepository::tagRoot();

        if ($root < 1) {
            return ['ok' => false, 'message' => 'The tag branch is not configured.'];
        }

        $names = array_filter(array_map('trim', $names), 'strlen');

        if ($names === []) {
            return ['ok' => false, 'message' => 'A tag needs a name in at least one language.'];
        }

        $fallback = reset($names);
        $category = new \Category();
        $category->id_parent = $root;
        $category->active = 1;

        foreach (\Language::getLanguages(false) as $language) {
            $id = (int) $language['id_lang'];
            $name = $names[$id] ?? $fallback;
            $category->name[$id] = $name;
            $category->link_rewrite[$id] = \Tools::str2url($names[2] ?? $fallback) ?: 'tag';
        }

        if (!$category->add()) {
            return ['ok' => false, 'message' => 'The tag could not be created.'];
        }

        return ['ok' => true, 'message' => 'Tag created.', 'id' => (int) $category->id];
    }

    /**
     * @param array<int, string> $names id_lang => name
     *
     * @return array{ok: bool, message: string}
     */
    public function rename(int $idTag, array $names, bool $active): array
    {
        if (!$this->repository->isTag($idTag)) {
            return ['ok' => false, 'message' => 'That is not a tag.'];
        }

        $category = new \Category($idTag);

        foreach ($names as $idLang => $name) {
            if (trim((string) $name) !== '') {
                $category->name[(int) $idLang] = trim((string) $name);
            }
        }

        $category->active = $active ? 1 : 0;

        return $category->update()
            ? ['ok' => true, 'message' => 'Tag saved.']
            : ['ok' => false, 'message' => 'The tag could not be saved.'];
    }

    /**
     * @param int[] $productIds
     *
     * @return array{ok: bool, message: string, changed: int}
     */
    public function tagProducts(int $idTag, array $productIds, bool $add): array
    {
        if (!$this->repository->isTag($idTag)) {
            return ['ok' => false, 'message' => 'That is not a tag.', 'changed' => 0];
        }

        $changed = 0;

        foreach (array_unique(array_map('intval', $productIds)) as $idProduct) {
            if ($idProduct < 1) {
                continue;
            }

            $product = new \Product($idProduct);

            if (!\Validate::isLoadedObject($product)) {
                continue;
            }

            $has = in_array($idTag, array_map('intval', \Product::getProductCategories($idProduct)), true);

            if ($add && !$has) {
                $changed += $product->addToCategories([$idTag]) ? 1 : 0;
            } elseif (!$add && $has && (int) $product->id_category_default !== $idTag) {
                $changed += $product->deleteCategory($idTag) ? 1 : 0;
            }
        }

        if ($changed > 0) {
            FacetCache::invalidate();
        }

        return ['ok' => true, 'message' => '', 'changed' => $changed];
    }

    /** @return array{ok: bool, message: string} */
    public function place(int $idTag, int $idContext, int $position, int $employee): array
    {
        $why = TagContext::refusal($idTag, $idContext, TagRepository::tagRoot(), TagRepository::universeRoot());

        if ($why !== '') {
            return ['ok' => false, 'message' => $why];
        }

        if (!$this->repository->isTag($idTag)) {
            return ['ok' => false, 'message' => 'That is not a tag.'];
        }

        return $this->repository->place($idTag, $idContext, $position, $employee)
            ? ['ok' => true, 'message' => 'The tag is shown there.']
            : ['ok' => false, 'message' => 'The placement could not be saved.'];
    }
}
