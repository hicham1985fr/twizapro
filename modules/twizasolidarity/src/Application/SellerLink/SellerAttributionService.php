<?php
/**
 * TWIZA Solidarity — a followed selling link is remembered, and an order
 * keeps it (ADR-315).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NEITHER STEP MAY EVER BREAK A PAGE OR AN ORDER.                       │
 * │                                                                        │
 * │  `remember()` runs on the storefront header; `attribute()` runs when   │
 * │  an order is validated. Both are called inside their own try/catch by  │
 * │  the module: a commission is not worth one broken checkout.            │
 * │                                                                        │
 * │  Only a CODE and a TIME go into the shop's cookie — nothing about the  │
 * │  visitor. A code that names no live revendeur is ignored, not stored. │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\SellerLink;

use Twiza\Solidarity\Domain\SellerLink\SellerLinkRules;
use Twiza\Solidarity\Infrastructure\Persistence\SellerLinkRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class SellerAttributionService
{
    /** @var SellerLinkRepository */
    private $links;

    public function __construct(?SellerLinkRepository $links = null)
    {
        $this->links = $links ?: new SellerLinkRepository();
    }

    /** A visit carrying « ?tw=CODE »: remember it, if it names a live revendeur. */
    public function remember(string $code, \Cookie $cookie, int $now): bool
    {
        $code = strtolower(trim($code));

        if (!SellerLinkRules::isCode($code) || $this->links->liveByCode($code) === null) {
            return false;
        }

        $cookie->{SellerLinkRules::COOKIE_FIELD} = SellerLinkRules::remember($code, $now);
        $cookie->write();

        return true;
    }

    /**
     * An order was validated: keep the code with it, if one is remembered,
     * still live, and not the revendeur buying for itself.
     *
     * @return string what happened: attributed, none, expired, dead, self
     */
    public function attribute(int $idOrder, int $idCustomer, \Cookie $cookie, int $now): string
    {
        $stored = (string) ($cookie->{SellerLinkRules::COOKIE_FIELD} ?? '');

        if ($idOrder < 1 || $stored === '') {
            return 'none';
        }

        $code = SellerLinkRules::recall($stored, $now);

        if ($code === '') {
            return 'expired';
        }

        $link = $this->links->liveByCode($code);

        if ($link === null) {
            return 'dead';
        }

        if ($this->links->isMember($idCustomer, (int) $link['id_ts_cooperative'])) {
            return 'self';
        }

        $at = (int) explode(':', $stored)[1];

        return $this->links->attribute($idOrder, $link, date('Y-m-d H:i:s', $at)) ? 'attributed' : 'none';
    }
}
