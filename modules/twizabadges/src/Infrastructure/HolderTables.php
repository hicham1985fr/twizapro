<?php
/**
 * TWIZA Badges — where each kind of holder lives.
 *
 * A product and a category are PrestaShop's, and known here. Any other holder
 * (a partner) is the table its owning module named through a provider; with
 * no provider it resolves to nothing, and nothing is checked against it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Badges\Infrastructure;

use Twiza\Badges\Domain\BadgeEntityType;
use Twiza\Badges\Extension\Providers;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class HolderTables
{
    /** Returned WITHOUT the prefix. */
    public static function tableFor(string $type): string
    {
        $own = BadgeEntityType::tableFor($type);

        if ($own !== '') {
            return $own;
        }

        return (string) (Providers::holder($type)['table'] ?? '');
    }

    public static function keyFor(string $type): string
    {
        $own = BadgeEntityType::keyFor($type);

        if ($own !== '') {
            return $own;
        }

        return (string) (Providers::holder($type)['key'] ?? '');
    }
}
