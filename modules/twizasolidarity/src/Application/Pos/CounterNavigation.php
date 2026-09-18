<?php
/**
 * TWIZA Solidarity — moving between the three counter screens, keeping the
 * showroom you are standing in.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A LINK IS NEVER WORTH AN EXCEPTION ON A SCREEN SERVING A CUSTOMER.    │
 * │                                                                        │
 * │  `getAdminLink()` reaches the Symfony router, which is not available   │
 * │  in every context these controllers render from — `AdminTsPos` already │
 * │  learned that and wraps its order links the same way. A screen that    │
 * │  could not build its navigation still has to sell, so a failure here   │
 * │  costs that one entry and nothing else.                                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Pos;

use Twiza\Solidarity\Domain\Pos\CounterScreen;

final class CounterNavigation
{
    /** @var callable */
    private $translator;

    /** @var \Link */
    private $link;

    public function __construct(callable $translator, ?\Link $link = null)
    {
        $this->translator = $translator;
        $this->link = $link ?: \Context::getContext()->link;
    }

    /**
     * The three screens, with the showroom carried across in each one's own
     * word for it.
     *
     * A showroom of 0 means none is chosen yet, and then the links carry no
     * showroom at all rather than `0` — a picker asking a question is the
     * right screen to land on, and `?point=0` would look like an answer.
     *
     * @return array<int, array<string, mixed>>
     */
    public function screens(string $current, int $idSalesPoint): array
    {
        $out = [];

        foreach (CounterScreen::all() as $screen) {
            $parameters = [];
            $name = CounterScreen::pointParameter($screen);

            if ($idSalesPoint > 0 && $name !== '') {
                $parameters[$name] = $idSalesPoint;
            }

            try {
                $url = (string) $this->link->getAdminLink($screen, true, [], $parameters);
            } catch (\Throwable $e) {
                continue;
            }

            $out[] = [
                'controller' => $screen,
                'url' => $url,
                'label' => (string) call_user_func($this->translator, CounterScreen::label($screen)),
                'current' => $screen === $current,
            ];
        }

        return $out;
    }
}
