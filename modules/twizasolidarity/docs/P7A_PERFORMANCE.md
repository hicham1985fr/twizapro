# P7A — Performance

Module `twizasolidarity` 0.7.1 · schema 6 · 2026-08-01

---

## 1. Grouped, never per batch

One availability answer costs **two grouped queries** plus at most two
catalogue lookups, whatever the number of batches:

1. every batch/location balance for the question, with its location, sales
   point, batch, offer and cooperative context joined in;
2. every eligible supply offer.

A query per batch would be the classic N+1: a product with a hundred batches
would cost a hundred round trips, and the page would get slower exactly as the
business succeeded (ADR-095).

## 2. Measured, not asserted

`AvailabilityRepository` counts its own queries. `QUERY_BUDGET` is 6, and
`availability_query_budget_exceeded` runs the service over every product that
holds stock and fails if any answer costs more.

That is a diagnostic rather than a comment, because a comment saying "no N+1
here" stays true-looking after someone adds a loop.

Measured on the controlled verification, with five batches across five location
types:

```
one product answer          3 queries
two-product summary         1 query
```

Three, not two, because the answer also verified the product and the
combination against the catalogue — bounded lookups, not per-batch ones.

## 3. The three supported shapes

| Shape | Cost |
| --- | --- |
| one product | 2 grouped queries + up to 2 catalogue lookups |
| many products, for an administration list | **one** query for all of them |
| a summary by sales point | one query |

`summariseProducts()` exists precisely so a list screen never loops over
`answer()`.

## 4. No cache

There is none, deliberately. A cache is a second copy of a truth the ledger
already owns, and it would need invalidating on every movement, every batch
status change, and every midnight when an expiry passes.

The brief's instruction was not to cache before measuring the need. The measured
cost is three queries. If a real workload ever proves otherwise, the fix is a
cache with an explicit invalidation contract — and a policy version to explain
what the cached numbers meant.

## 5. Related

- [P7A_AVAILABILITY_SERVICE.md](P7A_AVAILABILITY_SERVICE.md) — the two queries
- [DIAGNOSTICS.md](DIAGNOSTICS.md) — the budget check
- ADR-095 in [DECISIONS.md](DECISIONS.md)
