<?php
/**
 * TWIZA Universe — what the membership rule would change in one univers
 * (ADR-331 step 3). Pure: given what the rule finds, what the univers holds
 * and what is excluded, it says what to add and what to take out.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE RULE (owner, ADR-331 §4): a product is in a univers when a        │
 * │  partner located INSIDE its scope offers it — approved or draft offer, │
 * │  never an archived one — AND the product lies in one of the univers'   │
 * │  admitted categories, with their subtrees.                             │
 * │                                                                        │
 * │  A PERSON OVERRIDES THE RULE, BOTH WAYS:                                │
 * │   · a product put in by hand stays, rule or no rule — the rule never    │
 * │     touches a « manual » row;                                          │
 * │   · an excluded product is never added, and a « rule » row for it is   │
 * │     taken out.                                                         │
 * │                                                                        │
 * │  The rule only ever takes out what the rule put in.                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Universe\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class MembershipPlan
{
    public const MANUAL = 'manual';
    public const RULE = 'rule';

    /** @var int[] */
    public $add;

    /** @var int[] */
    public $remove;

    /** @var int[] products the rule finds that a person already put in: left as they are */
    public $manual;

    /** @var int[] products the rule finds that a person excluded: left out */
    public $excluded;

    /**
     * @param int[]               $found    what the rule finds
     * @param array<int, string>  $current  id_product => source, as the univers holds them
     * @param int[]               $excluded the univers' exclusions
     */
    public static function of(array $found, array $current, array $excluded): self
    {
        $found = array_values(array_unique(array_map('intval', $found)));
        $excluded = array_values(array_unique(array_map('intval', $excluded)));
        $plan = new self();
        $plan->add = [];
        $plan->remove = [];
        $plan->manual = [];
        $plan->excluded = [];

        foreach ($found as $id) {
            if (in_array($id, $excluded, true)) {
                $plan->excluded[] = $id;
            } elseif (!isset($current[$id])) {
                $plan->add[] = $id;
            } elseif ($current[$id] === self::MANUAL) {
                $plan->manual[] = $id;
            }
        }

        foreach ($current as $id => $source) {
            if ($source === self::RULE && (!in_array((int) $id, $found, true) || in_array((int) $id, $excluded, true))) {
                $plan->remove[] = (int) $id;
            }
        }

        sort($plan->add);
        sort($plan->remove);
        sort($plan->manual);
        sort($plan->excluded);

        return $plan;
    }

    public function isEmpty(): bool
    {
        return $this->add === [] && $this->remove === [];
    }
}
