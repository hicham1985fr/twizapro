<?php
/**
 * TWIZA Super Tags — the field in PrestaShop's category form (phase 2).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  « من خلال التعديل أو أثناء إنشاء تصنيف ستكون هناك خانة … تمكننا من      │
 * │  تعيين عدد من الوسوم » (owner, 2026-10-06).                              │
 * │                                                                        │
 * │  The field lists every tag, grouped by type; a script shows only the   │
 * │  ones the chosen PARENT carries (every one under the shop's home), and │
 * │  follows the parent as it changes in the form's tree. The script is a  │
 * │  convenience: the save checks the rule again, writes only what it     │
 * │  allows, and takes away — with its cascade — what was unchecked.       │
 * │  A category moved under another parent loses, with its subtree, what   │
 * │  the new parent does not carry (prune).                                │
 * └────────────────────────────────────────────────────────────────────────┘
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

final class CategoryFormExtension
{
    /** The field's name in the category form. */
    public const FIELD = 'twiza_supertags';

    /** @var SuperTagRepository */
    private $repository;

    /** @var AssignmentService */
    private $service;

    public function __construct(?SuperTagRepository $repository = null)
    {
        $this->repository = $repository ?: new SuperTagRepository();
        $this->service = new AssignmentService($this->repository);
    }

    /**
     * The choices, grouped by type: [type name => [tag name => id]].
     *
     * @return array<string, array<string, int>>
     */
    public function choices(int $idLang): array
    {
        $types = $this->repository->types();
        $label = static function (array $names) use ($idLang): string {
            return (string) ($names[$idLang] ?? (reset($names) ?: '—'));
        };
        $out = [];

        foreach ($this->repository->tags() as $id => $tag) {
            $type = $types[(int) $tag['id_ts_stag_type']] ?? null;
            $group = $type ? $label($type['names']) : '—';
            $name = $label($tag['names']) . ((int) $tag['active'] === 1 ? '' : ' (—)');
            $out[$group][$name] = (int) $id;
        }

        return $out;
    }

    /** @return int[] what a category carries now */
    public function carried(int $idCategory): array
    {
        return $idCategory > 0 ? ($this->repository->assignments()[$idCategory] ?? []) : [];
    }

    /**
     * What the script needs: every category's tags, and the containers (the
     * home included). A child of a container may choose any tag.
     *
     * @return array{tops: int[], carried: array<int, int[]>, all: int[]}
     */
    public function scriptData(): array
    {
        return [
            'tops' => AssignmentService::containers(),
            'carried' => $this->repository->assignments(),
            'all' => array_keys($this->repository->tags()),
        ];
    }

    /**
     * After the category was saved: give what was checked and allowed, take
     * away what was unchecked (with its cascade), then bring the subtree back
     * under the rule in case the parent changed.
     *
     * @param int[] $checked
     *
     * @return array{given: int[], refused: int[], taken: int[], pruned: int}
     */
    public function save(int $idCategory, array $checked, int $idEmployee): array
    {
        $checked = array_values(array_unique(array_filter(array_map('intval', $checked))));
        $before = $this->carried($idCategory);
        $result = ['given' => [], 'refused' => [], 'taken' => [], 'pruned' => 0];

        foreach (array_diff($before, $checked) as $idTag) {
            $this->service->unassign((int) $idTag, $idCategory, $idEmployee);
            $result['taken'][] = (int) $idTag;
        }

        /* the parent may have changed: the category and its subtree first */
        $result['pruned'] = array_sum(array_map('count', $this->service->repair($idEmployee)));
        $now = $this->carried($idCategory);

        foreach (array_diff($checked, $now) as $idTag) {
            if ($this->service->assign((int) $idTag, $idCategory, $idEmployee) === '') {
                $result['given'][] = (int) $idTag;
            } else {
                $result['refused'][] = (int) $idTag;
            }
        }

        return $result;
    }

    /**
     * A category deleted, and the children deleted with it: their
     * assignments go, each logged.
     *
     * @param int[] $idCategories
     */
    public function forget(array $idCategories, int $idEmployee): int
    {
        $assigned = $this->repository->assignments();
        $n = 0;

        foreach (array_unique(array_map('intval', $idCategories)) as $id) {
            foreach ($assigned[$id] ?? [] as $idTag) {
                $this->repository->unassign((int) $idTag, $id, 'category deleted', $idEmployee);
                ++$n;
            }
        }

        return $n;
    }

    /** @return int[] for a category under this parent, the tags it may choose */
    public static function allowedUnder(int $idParent, array $data): array
    {
        return TagRules::allowed(in_array($idParent, array_map('intval', $data['tops']), true), $data['carried'][$idParent] ?? [], $data['all']);
    }
}
