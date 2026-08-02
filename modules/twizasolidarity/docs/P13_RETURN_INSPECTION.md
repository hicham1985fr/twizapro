# P13 — Return inspection

> Returned goods are never sellable because they arrived. They are sellable
> because somebody looked at them and said so, with their name attached.

## Decisions

| Decision | Creates stock | Meaning |
|---|---|---|
| `restock_sellable` | yes | back on a shelf customers buy from |
| `restock_general` | yes | back in stock, not on sale |
| `quarantine` | yes | held pending somebody else's decision |
| `damaged` | yes | physically back, commercially finished |
| `reject_return` | **no** | not accepted at all |
| `partial` | yes | different units, different answers |

## Findings

`opened_package`, `used_item`, `visible_damage`, `missing_parts`,
`wrong_product`, `wrong_combination`, `expired`, `contaminated`, `resellable`,
`other`.

A finding is an **observation**, not a decision. What it does is make certain
decisions a contradiction rather than a judgement call.

### Critical findings block a sellable restock

`visible_damage`, `contaminated`, `expired`, `missing_parts`, `used_item`.

Not "should be reviewed" — **cannot**. A contaminated or expired item on a
shelf is a person getting ill, and no operational convenience is worth leaving
that to somebody's judgement at the end of a long day.

### Identity mismatches block it too, for a different reason

`wrong_product`, `wrong_combination`. What came back is not what left, so
putting it into the original batch would put somebody else's product under this
cooperative's name.

`opened_package` and `resellable` block nothing on their own.

## The decision must describe the numbers

A summary that disagrees with its numbers is worse than no summary.

- `reject_return` with accepted units — refused.
- `restock_sellable` with only quarantined units — refused.
- more than one destination without `partial` — refused
  (`several_destinations_need_partial`).
- `partial` with one destination — refused
  (`partial_needs_several_destinations`).
- nothing disposed at all — refused (`nothing_disposed`).

## Each destination must be the right KIND of place

| Units | Allowed location types |
|---|---|
| accepted | `sellable`, `general`, `returns`, `display`, `receiving` |
| quarantined | `quarantine` only |
| damaged | `damaged` only |

Damaged goods in a sellable location is the same failure as an uninspected
restock, by another route.

## No automation

No badge, no certification, no rule that infers a decision from a finding. The
inspector decides; the code refuses the combinations that cannot be true.
