<?php
/**
 * TWIZA Tags — seasonal collections, opened and closed on their days
 * (ADR-328 §5).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO CRON. The windows are read when the shop is shown: the storefront │
 * │  header calls applyIfDue(), which looks at most once every            │
 * │  CHECK_EVERY seconds, and saving a window applies it at once. A       │
 * │  collection is switched on or off through PrestaShop's Category, so   │
 * │  the menu, the filters, the sitemap and its own page all follow.      │
 * │                                                                        │
 * │  Its products are never touched.                                       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Tags\Application;

use Twiza\Tags\Domain\SeasonWindow;
use Twiza\Tags\Infrastructure\FacetCache;
use Twiza\Tags\Infrastructure\SeasonRepository;
use Twiza\Tags\Infrastructure\TagRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class SeasonService
{
    /** How often the storefront looks at the windows, at most. */
    public const CHECK_EVERY = 600;

    /** When it last looked (a Unix time). */
    public const CFG_CHECKED = 'TS_TAGS_SEASON_CHECKED';

    /** @var SeasonRepository */
    private $seasons;

    /** @var TagRepository */
    private $tags;

    public function __construct(?SeasonRepository $seasons = null, ?TagRepository $tags = null)
    {
        $this->seasons = $seasons ?: new SeasonRepository();
        $this->tags = $tags ?: new TagRepository();
    }

    /** @return array{ok: bool, message: string, params?: array<string, mixed>} */
    public function save(int $idTag, string $startsOn, string $endsOn, int $employee): array
    {
        if (!$this->tags->isTag($idTag)) {
            return ['ok' => false, 'message' => 'That is not a tag.'];
        }

        $why = SeasonWindow::refusal($startsOn, $endsOn);

        if ($why !== '') {
            return ['ok' => false, 'message' => $why];
        }

        if (!$this->seasons->save($idTag, SeasonWindow::day($startsOn), SeasonWindow::day($endsOn), $employee)) {
            return ['ok' => false, 'message' => 'The season could not be saved.'];
        }

        $this->apply($idTag);

        return ['ok' => true, 'message' => SeasonWindow::day($startsOn) === null && SeasonWindow::day($endsOn) === null
            ? 'The collection is no longer seasonal.' : 'Season saved.'];
    }

    /** The storefront's call: apply the windows, at most once every CHECK_EVERY seconds. */
    public function applyIfDue(int $now): void
    {
        if ($now - (int) \Configuration::get(self::CFG_CHECKED) < self::CHECK_EVERY) {
            return;
        }

        \Configuration::updateValue(self::CFG_CHECKED, $now);
        $this->apply();
    }

    /**
     * Switch every seasonal collection — or one — on or off as its window says.
     *
     * @return array{on: int[], off: int[]}
     */
    public function apply(?int $onlyTag = null): array
    {
        $done = ['on' => [], 'off' => []];
        $today = date('Y-m-d');

        foreach ($this->seasons->all() as $idTag => $season) {
            if ($onlyTag !== null && $idTag !== $onlyTag) {
                continue;
            }

            $state = SeasonWindow::state($season['starts_on'], $season['ends_on'], $today);
            $action = SeasonWindow::decide($state, $season['active'], $season['hidden_by_season']);

            if ($action === SeasonWindow::LEAVE || !$this->tags->isTag($idTag)) {
                continue;
            }

            $category = new \Category($idTag);
            $category->active = $action === SeasonWindow::TURN_ON ? 1 : 0;

            if (!$category->update()) {
                continue;
            }

            $this->seasons->setHidden($idTag, $action === SeasonWindow::TURN_OFF);
            $done[$action === SeasonWindow::TURN_ON ? 'on' : 'off'][] = $idTag;
        }

        if ($done['on'] !== [] || $done['off'] !== []) {
            FacetCache::invalidate();
            \PrestaShopLogger::addLog(sprintf('twizatags: seasons — switched on %s; switched off %s.',
                implode(', ', $done['on']) ?: 'none', implode(', ', $done['off']) ?: 'none'), 1);
        }

        return $done;
    }

    /**
     * Each collection's window and state, for the screen.
     *
     * @return array<int, array{starts_on: ?string, ends_on: ?string, state: string, hidden_by_season: bool}>
     */
    public function windows(): array
    {
        $out = [];
        $today = date('Y-m-d');

        foreach ($this->seasons->all() as $idTag => $season) {
            $out[$idTag] = $season + ['state' => SeasonWindow::state($season['starts_on'], $season['ends_on'], $today)];
        }

        return $out;
    }

    /** An employee switched the collection on or off by hand: the season no longer owns that state. */
    public function releaseByHand(int $idTag): void
    {
        $this->seasons->setHidden($idTag, false);
    }
}
