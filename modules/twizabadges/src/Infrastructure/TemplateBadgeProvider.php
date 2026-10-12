<?php
/**
 * TWIZA Badges — what a product TEMPLATE may give (twizatemplates, 2026-10-12).
 *
 * Only what a template can honestly give to every product made from it:
 *   · a PRODUCT badge (its scope includes products),
 *   · DESCRIPTIVE — published as soon as it is assigned; a claim (ONSSA,
 *     organic, « verified ») needs proof per product and is never handed
 *     out in bulk,
 *   · that does not ASSERT A MAKER — a product page never names one
 *     (business model, 2026-09-30),
 *   · active.
 *
 * Giving goes through BadgeAssignmentService, the same door as the screen:
 * the same refusals, the same record of who assigned it. This class is only
 * loaded when twizatemplates fires its hook.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Badges\Infrastructure;

use Twiza\Badges\Application\BadgeAssignmentService;
use Twiza\Badges\Domain\BadgeEntityType;
use Twiza\Badges\Domain\BadgeScope;
use Twiza\Badges\Domain\BadgeSemantics;
use Twiza\Templates\Extension\TemplateElementProvider;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class TemplateBadgeProvider implements TemplateElementProvider
{
    /** @var BadgeRepository */
    private $repository;

    public function __construct(?BadgeRepository $repository = null)
    {
        $this->repository = $repository ?: new BadgeRepository();
    }

    public function key(): string
    {
        return 'badges';
    }

    /** @return array<int, string> */
    public function options(int $idLang): array
    {
        $out = [];

        foreach ($this->repository->catalogue($idLang) as $b) {
            if (self::giveable($b)) {
                $out[(int) $b['id_ts_badge']] = (string) ($b['name'] !== null && $b['name'] !== '' ? $b['name'] : $b['code']);
            }
        }

        return $out;
    }

    /** @return int[] */
    public function onProduct(int $idProduct): array
    {
        $giveable = array_keys($this->options((int) \Configuration::get('PS_LANG_DEFAULT')));
        $out = [];

        foreach ($this->repository->forEntity(BadgeEntityType::PRODUCT, $idProduct, (int) \Configuration::get('PS_LANG_DEFAULT'), false) as $row) {
            $id = (int) $row['id_ts_badge'];

            if (in_array($id, $giveable, true)) {
                $out[] = $id;
            }
        }

        return array_values(array_unique($out));
    }

    /** @return array{ok: bool, changed: int, message: string} */
    public function apply(int $idProduct, array $ids, int $idEmployee): array
    {
        $giveable = array_keys($this->options((int) \Configuration::get('PS_LANG_DEFAULT')));
        $service = new BadgeAssignmentService($this->repository);
        $changed = 0;
        $refused = [];

        foreach (array_unique(array_map('intval', $ids)) as $idBadge) {
            if (!in_array($idBadge, $giveable, true)) {
                $refused[] = $idBadge;
                continue;
            }

            if ($this->repository->assignmentOf($idBadge, BadgeEntityType::PRODUCT, $idProduct) !== null) {
                continue;
            }

            $r = $service->assign($idBadge, BadgeEntityType::PRODUCT, $idProduct, 'twizatemplates', $idEmployee);

            if (!empty($r['ok'])) {
                ++$changed;
            } else {
                $refused[] = $idBadge;
            }
        }

        return [
            'ok' => $refused === [],
            'changed' => $changed,
            'message' => $refused === [] ? '' : 'Some badges could not be given: ' . implode(', ', $refused),
        ];
    }

    /** @return array{ok: bool, changed: int, message: string} */
    public function revert(int $idProduct, array $ids, int $idEmployee): array
    {
        $service = new BadgeAssignmentService($this->repository);
        $changed = 0;

        foreach (array_unique(array_map('intval', $ids)) as $idBadge) {
            $row = $this->repository->assignmentOf($idBadge, BadgeEntityType::PRODUCT, $idProduct);

            if ($row !== null && !empty($service->remove((int) $row['id_ts_badge_assignment'])['ok'])) {
                ++$changed;
            }
        }

        return ['ok' => true, 'changed' => $changed, 'message' => ''];
    }

    /** @param array<string, mixed> $b a catalogue() row */
    public static function giveable(array $b): bool
    {
        return (int) $b['active'] === 1
            && (string) $b['semantics'] === BadgeSemantics::DESCRIPTIVE
            && (int) $b['asserts_maker'] === 0
            && BadgeScope::admits((int) $b['entity_scope'], BadgeEntityType::PRODUCT);
    }
}
