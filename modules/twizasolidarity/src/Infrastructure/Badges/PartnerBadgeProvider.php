<?php
/**
 * TWIZA Solidarity — what twizabadges needs to know about partners (ADR-327).
 *
 * twizabadges owns badges and knows products and categories. A partner is
 * this module's, so this module answers for it: where a partner lives, what
 * an employee calls it, and the maker gate of ADR-291 — a badge that states
 * WHO MADE a product is not drawn, nor verified, when the product's supplier
 * declared it makes nothing and named nobody.
 *
 * Returned from `hookActionTwizaBadgesProviders`. Loaded only when
 * twizabadges asks, so this module runs the same without it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Badges;

use Twiza\Badges\Extension\HolderProvider;
use Twiza\Solidarity\Application\Offer\ProducerDisclosureGate;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PartnerBadgeProvider implements HolderProvider
{
    /** The holder type twizabadges stores for a partner. */
    public const TYPE = 'cooperative';

    public function holderTypes(): array
    {
        return [self::TYPE => ['table' => 'ts_cooperative', 'key' => 'id_ts_cooperative']];
    }

    public function labels(string $type, array $ids, int $idLang): array
    {
        $list = [];

        foreach ($ids as $id) {
            if ((int) $id > 0) {
                $list[(int) $id] = (int) $id;
            }
        }

        if ($type !== self::TYPE || $list === []) {
            return [];
        }

        $rows = \Db::getInstance()->executeS('SELECT c.`id_ts_cooperative` AS `id`, COALESCE(l.`display_name`, c.`code`) AS `label`
              FROM `' . _DB_PREFIX_ . 'ts_cooperative` c
              LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` l
                     ON l.`id_ts_cooperative` = c.`id_ts_cooperative`
                    AND l.`id_lang` = ' . (int) $idLang . '
             WHERE c.`id_ts_cooperative` IN (' . implode(',', $list) . ')');
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $label = trim((string) $row['label']);

            if ($label !== '') {
                $out[(int) $row['id']] = $label;
            }
        }

        return $out;
    }

    public function mayDrawMakerBadges(array $productIds): array
    {
        return (new ProducerDisclosureGate())->mayDrawMakerBadge($productIds);
    }

    public function refuseMakerClaim(array $badge, string $entityType, int $entityId): string
    {
        return (new ProducerDisclosureGate())->refuseMakerClaim($badge, $entityType, $entityId);
    }
}
