<?php
/**
 * TWIZA Universe — what the « Origine » filter must change for one univers
 * (ADR-331 step 3b). Pure.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE FILTER MIRRORS THE UNIVERS. The theme shows the product feature  │
 * │  « Origine » as the « Univers » filter, so a product carries a        │
 * │  univers' value exactly when it is in that univers — by the rule or   │
 * │  by hand — and the univers is open. A closed univers is in no filter. │
 * │                                                                        │
 * │  Only the values mapped to a univers are ever touched; any other      │
 * │  « Origine » value a product carries is left as it is.                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Universe\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class OriginPlan
{
    /** @var int[] */
    public $add = [];

    /** @var int[] */
    public $remove = [];

    /**
     * @param int[] $members  the univers' products
     * @param int[] $carrying the products carrying its value today
     */
    public static function of(array $members, array $carrying, bool $open): self
    {
        $members = $open ? array_values(array_unique(array_map('intval', $members))) : [];
        $carrying = array_values(array_unique(array_map('intval', $carrying)));
        $plan = new self();
        $plan->add = array_values(array_diff($members, $carrying));
        $plan->remove = array_values(array_diff($carrying, $members));
        sort($plan->add);
        sort($plan->remove);

        return $plan;
    }

    public function isEmpty(): bool
    {
        return $this->add === [] && $this->remove === [];
    }
}
