# P18 — The installations the publication path may serve

## The defect, reproduced first

`stock_available` is keyed by **(product, combination, shop)**. TWIZA's ledger is
not — a batch sits at a storage location belonging to a sales point, and a sales
point is not a PrestaShop shop. Neither `AvailabilityService` nor
`AvailabilityRepository` contains the string `id_shop`.

Run against the real `StockParityRepository` with an injected connection, no
live data touched:

```
two stock_available rows were handed to shopQuantities():
   shop 1 -> quantity 199
   shop 2 -> quantity 7

the map it returned holds 1 entry:
   key 1240:0       quantity 7     id_shop 2

[DEFECT REPRODUCED] one shop's row silently replaced the other.
The other shop is now invisible to the comparison entirely.
```

Three findings:

| | |
| --- | --- |
| the map collides | keyed on (product, combination), so the last row read wins |
| the line key is shop-derived | a plan can only ever address the shop that survived |
| the fallback is hard-coded | a tracked product with no row defaults to `id_shop => 1` |

On a two-shop store this publishes TWIZA's sellable figure into an arbitrary
shop, leaves the other untouched, and reports neither.

## The decision

**More than one shop → planning, applying and recovering are refused.**

`ShopScopePolicy` is a pure function of two numbers — shop count and whether the
multistore feature is on. No clock, no configuration, no database, so it is
testable without a shop.

It reads the **shop count**, not the feature flag: two shop rows resolve
`stock_available` per shop whether or not multistore is switched on. And it
counts from the `shop` table, not `Shop::getShops()`, which filters by the active
context and would answer 1 on a multi-shop store viewed from inside one shop —
the reading that keeps the defect invisible.

## Why refuse rather than fix

Giving the ledger a shop dimension is **not a bug fix**. It is a modelling
decision — does a sales point map to one shop, several, or none? — and it would
change what a batch means. That is a phase with its own contract, not something
to invent inside a safety patch.

Until somebody takes that decision, the honest behaviour is the one this module
uses everywhere: refuse what it cannot do correctly, and say why.

## What still works

- **Everything that does not write.** The ledger, receiving, reservations,
  fulfilment, settlements and returns never touch `stock_available`.
- **Measuring.** Knowing the two systems disagree is useful even where the
  module may not act. `compare()` still runs and now reports `shops` and
  `measurement_trustworthy`, so the figures are not mistaken for a shop-by-shop
  answer.
- **Reverting.** A publication that wrote on a store that has since become
  multi-shop can still be put back — a revert writes only what that publication
  itself put there.

## Where the gate sits

Outermost, in all three writing acts, before the mode, the status and the lock:

```
plan()     -> shopScope() -> permitWrite() -> openPlan()   -> transaction
apply()    -> shopScope() -> permitWrite() -> lock, claim  -> write
recover()  -> shopScope() -> permitWrite() -> lock, reclaim -> write
```

Checked at apply time as well as at plan time: a shop can be added between the
two, and the approval an operator gave was for an installation that no longer
exists.

## Diagnostics

| Check | Fires when |
| --- | --- |
| `coexistence_multi_shop_unsupported` | the installation has more than one shop |
| `coexistence_products_span_shops` | products whose `stock_available` rows span shops |

The second is the concrete evidence rather than the configuration — countable on
any installation, zero on this one.

## Live verification

All 33 checks passed. The refusals were proven against the real services with a
connection reporting two shops:

```
plan()     refused — multi_shop_not_supported
apply()    refused on an already-approved plan
recover()  refused
NOT ONE QUANTITY MOVED through any of the three refusals
compare()  still runs, reports shops=2, measurement_trustworthy=false
apply()    still works on one shop, wrote a line, and reverted
STOCK_AVAILABLE IS EXACTLY WHAT IT WAS
```

## A defect introduced and caught during the phase

The first version of the gate asked `$this->repository->shopCount()` —
and `$this->repository` is the **publication** repository, which has no such
method. A fatal on every plan, apply and recover.

The static suite could not see it. The live installation showed it on the first
call, which is the entire argument for rule 9.

## Mutation verification

```
baseline                                   Failed: 0
mutant 1 — apply() gate removed            Failed: 3
mutant 2 — two shops declared supported    Failed: 3
mutant 3 — policy reaches the database     Failed: 2
restored                                   Failed: 0
```

## Limitations

- **Multi-shop stores get no publication at all.** That is the point, but it
  means the feature is unavailable there until the modelling decision is taken.
- **The gate is a count, not a mapping.** It cannot tell a store that would be
  safe (one shop per sales point, cleanly partitioned) from one that would not.
  Treating them differently requires the same modelling decision.
- **`compare()` still returns collapsed figures** on multi-shop. They are marked
  untrustworthy rather than corrected, because correcting them means the ledger
  answering per shop — which it cannot.
