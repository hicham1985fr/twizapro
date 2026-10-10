<?php
/**
 * TWIZA Universe — where a univers stands, and what it needs next
 * (owner, 2026-10-09: « قم بتحسين الأدمن في تجربة المستخدم … تحسن احترافي »).
 *
 * A univers can be empty for five different reasons — no scope, nothing
 * admitted, no partner inside its scope, partners whose offers are not
 * admitted, products none of which is on sale — and the screen used to show
 * none of them: an empty univers looked like any other. This names the FIRST
 * thing that stands in the way, in the order a univers is built, and the
 * section of its screen that fixes it.
 *
 * PURE: facts in, a verdict out.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Universe\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class UniverseHealth
{
    /** state => [tone, the screen's section that fixes it ('' = none)] */
    public const STATES = [
        'marketplace' => ['info', ''],
        'off' => ['muted', 'page'],
        'no_scope' => ['warning', 'scope'],
        'nothing_admitted' => ['warning', 'admitted'],
        'partners_unknown' => ['warning', ''],
        'no_partner' => ['warning', 'scope'],
        'no_offer' => ['warning', 'admitted'],
        'pending' => ['info', 'rule'],
        'hidden' => ['warning', 'products'],
        'ready' => ['ok', ''],
    ];

    /**
     * @param array{
     *   root: bool, active: bool, places: int, categories: int, types: int,
     *   partners: int|null, found: int|null, members: int, on_sale: int,
     *   add: int, remove: int
     * } $f  partners/found null = the partner module did not answer
     *
     * @return array{state: string, tone: string, fix: string}
     */
    public static function of(array $f): array
    {
        $state = self::state($f);

        return ['state' => $state, 'tone' => self::STATES[$state][0], 'fix' => self::STATES[$state][1]];
    }

    /**
     * The steps of building a univers, each done or not, for the checklist
     * at the top of its screen.
     *
     * @return array<string, bool> page, scope, admitted, partners, products
     */
    public static function steps(array $f): array
    {
        return [
            'page' => true,
            'scope' => $f['root'] || $f['places'] > 0,
            'admitted' => $f['root'] || $f['categories'] + $f['types'] > 0,
            'partners' => $f['root'] || ($f['partners'] ?? 0) > 0,
            'products' => $f['root'] || $f['on_sale'] > 0,
        ];
    }

    private static function state(array $f): string
    {
        if ($f['root']) {
            return 'marketplace';
        }

        if (!$f['active']) {
            return 'off';
        }

        if ($f['places'] < 1) {
            return 'no_scope';
        }

        if ($f['categories'] + $f['types'] < 1) {
            return 'nothing_admitted';
        }

        if ($f['partners'] === null || $f['found'] === null) {
            return 'partners_unknown';
        }

        if ($f['partners'] < 1 && $f['members'] < 1) {
            return 'no_partner';
        }

        if ($f['found'] < 1 && $f['members'] < 1) {
            return 'no_offer';
        }

        if ($f['add'] + $f['remove'] > 0) {
            return 'pending';
        }

        return $f['on_sale'] < 1 ? 'hidden' : 'ready';
    }
}
