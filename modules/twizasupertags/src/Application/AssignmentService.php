<?php
/**
 * TWIZA Super Tags — giving a category a tag, and taking it away, under the
 * rule of TagRules. Every change is logged, a cascade with its reason.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\SuperTags\Application;

use Twiza\SuperTags\Domain\TagRules;
use Twiza\SuperTags\Infrastructure\SuperTagRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class AssignmentService
{
    /** @var SuperTagRepository */
    private $repository;

    public function __construct(?SuperTagRepository $repository = null)
    {
        $this->repository = $repository ?: new SuperTagRepository();
    }

    /** The categories the owner made containers (besides the home). */
    public const CFG_CONTAINERS = 'TS_STAG_CONTAINERS';

    /** The shop's home category. */
    public static function home(): int
    {
        return (int) \Configuration::get('PS_HOME_CATEGORY') ?: 2;
    }

    /**
     * The home and the containers: their children are the top categories,
     * which choose among every tag, and they carry no tag themselves.
     *
     * @return int[]
     */
    public static function containers(): array
    {
        $ids = array_filter(array_map('intval', explode(',', (string) \Configuration::get(self::CFG_CONTAINERS))));

        return array_values(array_unique(array_merge([self::home()], $ids)));
    }

    /** Only a child of the home may be made a container. @param int[] $ids */
    public function setContainers(array $ids): void
    {
        $parents = $this->repository->parents();
        $keep = array_values(array_filter(array_unique(array_map('intval', $ids)), static function (int $id) use ($parents): bool {
            return ($parents[$id] ?? 0) === self::home();
        }));
        \Configuration::updateValue(self::CFG_CONTAINERS, implode(',', $keep));
    }

    /** @return int[] the tags this category may choose among */
    public function allowedFor(int $idCategory): array
    {
        $parents = $this->repository->parents();
        $parent = $parents[$idCategory] ?? 0;

        return TagRules::allowed(in_array($parent, self::containers(), true), $this->repository->assignments()[$parent] ?? [],
            array_keys($this->repository->tags()));
    }

    /** '' when given, otherwise why not. */
    public function assign(int $idTag, int $idCategory, int $idEmployee): string
    {
        $tags = $this->repository->tags();

        if (!isset($tags[$idTag])) {
            return 'This tag does not exist.';
        }

        $parents = $this->repository->parents();

        if (!isset($parents[$idCategory]) || $idCategory === self::home()) {
            return 'This category cannot carry a tag.';
        }

        if (in_array($idCategory, self::containers(), true)) {
            return 'This category is a container: it carries no tag, its children choose among all.';
        }

        if (!in_array($idTag, $this->allowedFor($idCategory), true)) {
            return 'Its parent category does not carry this tag: give it to the parent first.';
        }

        return $this->repository->assign($idTag, $idCategory, $idEmployee) ? '' : 'The tag could not be given.';
    }

    /**
     * Take a tag off a category — and off every category under it that
     * carries it. @return int[] every category that lost it
     */
    public function unassign(int $idTag, int $idCategory, int $idEmployee): array
    {
        $lost = TagRules::cascade($idCategory, $idTag, $this->repository->parents(), $this->repository->assignments());

        foreach ($lost as $id) {
            $this->repository->unassign($idTag, $id, $id === $idCategory ? 'taken off' : 'cascade from ' . $idCategory, $idEmployee);
        }

        return $lost;
    }

    /** What taking a tag off would take with it, before doing it. @return int[] */
    public function cascadeOf(int $idTag, int $idCategory): array
    {
        return TagRules::cascade($idCategory, $idTag, $this->repository->parents(), $this->repository->assignments());
    }

    /**
     * Bring the assignments back under the rule after the tree moved (a
     * category put under another parent). @return array<int, int[]> what was taken away
     */
    public function repair(int $idEmployee): array
    {
        $remove = TagRules::prune($this->repository->parents(), $this->repository->assignments(), self::containers());

        foreach ($remove as $idCategory => $tags) {
            foreach ($tags as $idTag) {
                $this->repository->unassign($idTag, $idCategory, 'tree moved', $idEmployee);
            }
        }

        return $remove;
    }
}
