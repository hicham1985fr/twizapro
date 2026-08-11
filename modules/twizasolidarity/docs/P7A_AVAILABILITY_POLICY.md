# P7A — Availability Policy V1

Module `twizasolidarity` 0.7.1 · schema 6 · 2026-08-01

---

## 1. Physical stock is not sellable stock

Seventeen units on hand can be seven units sellable. The other ten are
quarantined, on display, damaged, or in a general store that policy does not
publish. Collapsing those into one word called "available" is how a shop sells
goods it is holding for a reason (ADR-087).

So P7A has twelve named quantities and no single `available`:

```
physical_on_hand      accepted_on_hand      quarantined_on_hand
display_on_hand       damaged_on_hand       returns_on_hand
general_on_hand       sellable_candidate    blocked_quantity
expired_quantity      future_supply_possible   made_to_order_possible
```

## 2. What V1 counts

A unit is a **sellable candidate** when all of these hold:

| Condition | Excluded under |
| --- | --- |
| the location type is `sellable` | the type's own reason |
| the location is active | `location_inactive` |
| the sales point is active | `sales_point_inactive` |
| the sales point can store stock | `sales_point_without_storage_capability` |
| the batch is `open` | `batch_blocked` / `batch_closed` / `batch_archived` / `batch_draft` |
| the batch has not expired | `batch_expired` |
| the product snapshot still resolves | `invalid_product_snapshot` |
| the combination snapshot still resolves | `invalid_combination_snapshot` |
| the balance is positive | `negative_or_zero_balance` |

Physical quantity is `SUM(quantity_delta)` over the ledger, grouped by batch and
location — the same arithmetic P5 has always used. There is no stored
availability anywhere (ADR-086).

## 3. What V1 excludes, and why

| Location type | Reason |
| --- | --- |
| `quarantine` | held pending a decision — the point of P6's quarantine disposition |
| `receiving` | still on the dock; the receipt may not even be committed |
| `damaged` | set aside; selling it would be a complaint waiting to happen |
| `returns` | not yet re-inspected |
| `display` | a shop window is not saleable stock |
| `general` | **excluded on purpose** (ADR-088) |

`general` is the interesting one. A general store is where things are put when
nobody has decided what they are for, and publishing it would sell goods on the
strength of an absent decision. If a future policy wants it, that policy is V2.

## 4. The version is the point

`AVAILABILITY_POLICY_V1` is stamped onto every result. A report read next year
can therefore still be explained after the rules change — which is the only way
"why did it say seven?" stays answerable.

**Changing any rule above means minting V2, not editing V1.**

## 5. What the policy is not

- not a reservation — nothing is held for anyone;
- not an allocation — nothing is assigned to an order;
- not synchronised with `stock_available` (ADR-097);
- not consulted by checkout, the cart, or the front office (ADR-094).

Every result says all four in its own payload, so nothing downstream can claim
it did not know.

## 6. Related

- [P7A_AVAILABILITY_SERVICE.md](P7A_AVAILABILITY_SERVICE.md) — how the question is answered
- [P7A_EXPLAINABILITY.md](P7A_EXPLAINABILITY.md) — how the answer accounts for itself
- [P7A_STOCKAVAILABLE_BOUNDARY.md](P7A_STOCKAVAILABLE_BOUNDARY.md) — the line, and the tests that hold it
- ADR-086 … ADR-088 in [DECISIONS.md](DECISIONS.md)

---

## Superseded by P7A.5 — one implementation

This document describes the **rules**. It no longer describes where they live.

P7A shipped three implementations of them, and two were proven to disagree on
the live ledger. Every rule described above is now applied in exactly one
place, `AvailabilityEligibilityPolicy::classify()`, over one shared factual row
shape, at one instant per request.

The rules themselves are unchanged. What changed is that there is now only one
copy, and a set of diagnostics that fail if a second appears.

See [P7A_5_POLICY_PARITY.md](P7A_5_POLICY_PARITY.md) and ADR-098.

---

## Unchanged by P9

P9 subtracts live reservations to report `free_to_reserve`. It adds **no rule**
about what may be sold: eligibility is still this policy, decided by the one
canonical implementation (ADR-098, ADR-119).

The reservation candidate query applies the same eligibility for its join, and
a diagnostic re-checks every live allocation against it — an allocation against
a batch this policy would now exclude is reported, never silently corrected
(ADR-125).

## Supply eligibility moved out of this file (SSP-3A, 2026-08-11)

Two different questions used to live here. **Are there units, and of what
quality** is still this policy, unchanged: thirteen factual columns, the same
classification, the same diagnostic.

**Is the offer behind them a supply candidate at all** is no longer answered
here. `AvailabilityRepository::supplyOffers()` used to restate the six offer and
cooperative conditions in its own `WHERE` clause — and never joined `ps_product`
at all, so a product TWIZA had switched off still yielded supply options. It now
selects the eight facts and calls `OfferSupplyEligibility::filter()`.

The two answers are deliberately independent. An offer can be a perfectly
eligible supply candidate with **no stock at all** — that is what
`made_to_order` means (ADR-091) — and units can exist behind an offer that is no
longer a candidate, which is exactly what a withdrawn product produces. See
[SSP3A_ELIGIBILITY.md](SSP3A_ELIGIBILITY.md), ADR-208 and ADR-212.
