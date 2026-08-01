# P7A.5 — The summary contract

A summary is a **compact view of the same answer**. It may show less. It may
never decide differently.

That sentence is the whole document; the rest is what it means in code, and
how it is enforced.

## The three read paths

| Path | Method | Question |
|---|---|---|
| Detailed | `answer(AvailabilityQuery)` | one product or combination, in full |
| Product summary | `summariseProducts(int[])` | many products, totals only |
| Per-point summary | `salesPointSummary(int)` | one product, split by sales point |

All three fetch the **same factual row shape**, classify it with the **same
policy**, at the **same instant**. They differ only in what they keep.

## The guarantee

For any product, at one instant:

```
detailed.physical            == summary.physical            == Σ points.physical
detailed.sellable            == summary.sellable            == Σ points.sellable
detailed.excluded            == summary.excluded            == Σ points.excluded
detailed.excluded_by_reason  == summary.excluded_by_reason   (key by key)
```

Verified live across every stocked product, and by
`AvailabilityParityProbe::compareProduct()` on demand.

### Where no guarantee is made

The summary is **product-wide**; the detailed answer honours combination
specificity (ADR-096). Asked about one combination, the probe reports
`comparable: false` and asserts nothing, because a difference there is correct
behaviour. A check that fails when the code is right teaches people to ignore
it — and then it is worth nothing on the day it is right.

## The product summary payload

Keyed by product id. Every key is **always present**, so a caller never writes
`?? 0` and hides a genuine zero behind a missing key.

```php
[
  'id_product'         => 1240,
  'physical'           => 45,      // every unit the ledger holds
  'sellable'           => 7,       // what policy V1 would let a shop sell
  'excluded'           => 38,      // physical − sellable, itemised below
  'excluded_by_reason' => [        // one reason per quantity; these sum to `excluded`
      'location_quarantine'           => 2,
      'location_display'              => 3,
      'location_damaged'              => 1,
      'location_general_non_sellable' => 4,
      'location_inactive'             => 8,
      'batch_blocked'                 => 5,
      'batch_expired'                 => 6,
      'sales_point_inactive'          => 9,
  ],
  'by_bucket'          => [        // the disposition axis; sums to `physical`
      'sellable' => 7, 'quarantine' => 2, 'receiving' => 0, 'display' => 3,
      'damaged'  => 1, 'returns'    => 0, 'general'   => 4, 'excluded_other' => 28,
  ],
  'by_combination'     => [        // sizes are not interchangeable (ADR-096)
      0  => ['physical' => 38, 'sellable' => 7],
      55 => ['physical' => 7,  'sellable' => 0],
  ],
  'warnings'           => [],      // e.g. near expiry — never a refusal
  'policy_version'     => 'AVAILABILITY_POLICY_V1',
]
```

A product with no stock is **absent** from the result rather than present with
zeros — "no rows" and "zero units" are different facts, and flattening them
would lose the distinction.

### Two invariants worth stating separately

- `physical == sellable + excluded`
- `physical == sum(by_bucket)`

Both are checked by diagnostics 15 and by the reconciliation the detailed
answer already performs. If either fails, some quantity was counted twice or
not at all, and the breakdown has stopped explaining the number above it.

## The per-point summary payload

```php
[
  'id_ts_sales_point'  => 14,
  'point_code'         => 'TEST-SP-P7A5',
  'physical'           => 36,
  'sellable'           => 7,
  'excluded'           => 29,
  'excluded_by_reason' => ['location_quarantine' => 2, ...],
  'policy_version'     => 'AVAILABILITY_POLICY_V1',
]
```

This path previously returned only `physical` and `sellable`, computed by a SQL
`CASE WHEN` ending `expiry_date >= CURDATE()`. It now returns facts from SQL
and totals them through the policy in PHP, like everything else (ADR-100).

The admin ledger tab shows the excluded column, so the gap between physical and
sellable is never left unexplained on screen.

## Why a summary must explain itself

The old summary returned two integers. Asked "why is it 7 and not 45?", it had
nothing to say, and the only way to find out was to open the detailed screen
for each product in turn.

A total nobody can account for is worse than no total: it looks authoritative
and cannot be checked. Every figure above is accompanied by the reasons behind
it, in the same vocabulary the detailed answer uses, under a named policy
version — so two figures produced by two versions of the rules can never be
compared by accident.

## How the contract is kept

- **One row shape.** `factualColumns()` and `factualJoins()` are defined once
  and used by all three queries. The summary's short SELECT list is how the
  snapshot rules went quiet in P7A; a diagnostic now checks the fetched row
  against `AvailabilityEligibilityPolicy::requiredFields()`.
- **One policy.** `classify()` is the only decider. A diagnostic scans for
  eligibility vocabulary anywhere else.
- **One aggregator.** `AvailabilityBreakdown::absorb()` fills every axis in one
  call, so no caller has to remember four — forgetting one is how the axes
  drift apart.
- **One instant.** Read once per request and passed down (ADR-100).
- **Regression tests.** Topics 237, 238 and 239 are the three original defects
  written as tests. Mutation-testing confirmed they bite: deleting the
  product-snapshot rule failed 228 and 237; replacing the passed-in date with
  `date('Y-m-d')` failed 226 and 238.

## Adding a rule later

1. Add it to `AvailabilityEligibilityPolicy::classify()`, in the right position
   in the order — the position decides which reason a doubly-excluded quantity
   is reported under.
2. If it needs a new column, add it to `requiredFields()` **and** to
   `factualColumns()`. Diagnostic 6 fails if you add one without the other.
3. Add the reason to `AvailabilityReason` with a human label.
4. That is all. There is no second place, and there must never be one again.
