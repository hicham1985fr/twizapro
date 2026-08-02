# P7A — The Availability Service

Module `twizasolidarity` 0.7.1 · schema 6 · 2026-08-01

---

## 1. Shape

```
AvailabilityQuery   →  AvailabilityService::answer()  →  AvailabilityResult
                              │
                              ├── AvailabilityRepository   (2 grouped queries)
                              ├── AvailabilityPolicy       (what "sellable" means)
                              └── Clock                    (injected; decides expiry)
```

The service computes and forgets. It writes nothing — not a movement, not a
batch, not `stock_available`, not a cache — and a test asserts that no file the
phase owns contains an `INSERT`, `UPDATE`, `DELETE` or a call to `insert()`,
`update()` or `delete()`.

## 2. The query, and its two geographies

```php
new AvailabilityQuery(
    $idProduct,                 // required
    $idProductAttribute,        // 0 = the whole product (sentinel, never NULL)
    $availabilitySalesPointId,  // WHERE THE GOODS ARE
    $idCooperative,
    $originRegionId,            // WHERE THE GOODS CAME FROM
    $originCityId,
    $requestedQuantity          // 0 = "just tell me what there is"
);
```

"Made in Fès" and "in stock in Fès" are different questions. A single
`region_id` would silently answer whichever the implementation felt like, so
the two dimensions are separate fields applied to different tables — the sales
point filter to the storage location, the origin filter to the cooperative
(ADR-093).

A query restricted to one sales point **stays** restricted. Other points are
offered as a separate summary, never folded into the local figure.

## 3. Product and combination specificity

The P4 rules, unchanged:

- a question about a combination sees only batches whose snapshot names that
  combination;
- a question about the whole product (`0`) sees only product-level batches;
- neither sweeps up the other, because the batch snapshot is matched exactly;
- a combination question may be **supplied** by a combination-specific offer or
  by the product-level one — but that is future supply, not stock (ADR-096).

## 4. Status

```php
AvailabilityStatus::decide($sellable, $physical, $requested, $ordinary, $madeToOrder, $catalogueValid)
```

Order matters and is deliberate: a broken catalogue reference is not an
availability answer; sellable stock beats everything; **stock present with none
sellable** is the honest and easily-missed case; and an ordinary offer is
reported ahead of a made-to-order one, because the weaker promise must not be
dressed up as the stronger.

| Situation | Status |
| --- | --- |
| requested 5, sellable 7 | `sellable_now` |
| requested 5, sellable 3 | `partially_sellable` |
| sellable 0, physical 12 | `physically_present_not_sellable` |
| sellable 0, ordinary offer | `future_supply` |
| sellable 0, made-to-order offer | `made_to_order` |
| nothing at all | `unavailable` |
| product does not resolve | `invalid_catalogue_reference` |

## 5. Expiry

`expiry_date < today` excludes a batch, where **today** comes from an injected
`Clock` reading the store's timezone (ADR-092).

The service **never** changes a batch status, posts a movement, or writes
anything at all when it finds expired stock. It reports it and moves on.
Near-expiry is metadata, never a refusal. A batch with no expiry never expires —
absence of a date is not an expired date.

Verified: the same batch is sellable under a clock fixed at 2026-07-01 and
excluded under one fixed at 2026-08-01, with the batch status unchanged and the
movement count unmoved.

## 6. Related

- [P7A_AVAILABILITY_POLICY.md](P7A_AVAILABILITY_POLICY.md) — what "sellable" means
- [P7A_FUTURE_SUPPLY.md](P7A_FUTURE_SUPPLY.md) — what happens when none is sellable
- [P7A_PERFORMANCE.md](P7A_PERFORMANCE.md) — the query budget
- ADR-086, ADR-092, ADR-093, ADR-096 in [DECISIONS.md](DECISIONS.md)

---

## Amended by P7A.5 — the service no longer decides anything

The shape above is still accurate about what the service *produces*. It is no
longer accurate about how.

`AvailabilityService` used to contain the eligibility rules twice: an ordered
`if` chain in `judge()` for the detailed answer, and a shorter boolean in
`judgeSummaryRow()` for the multi-product summary. Both are gone. The service
now fetches rows, hands each to `AvailabilityEligibilityPolicy::classify()`,
and totals what comes back through `AvailabilityBreakdown::absorb()`.

Two further changes:

- **One instant per request.** `answer()` calls `$this->clock->now()` once, at
  the top, and passes the date down. Nothing else in the read path reads a
  clock, and no SQL calls one (ADR-100).
- **`salesPointSummary()` no longer delegates its arithmetic to SQL.** The
  repository method it calls was renamed `salesPointRows()` and returns facts;
  the totalling happens in PHP, through the same policy.

An `if` about a batch, a location or an expiry date does not belong in this
file. A diagnostic checks for it.

See [P7A_5_SUMMARY_CONTRACT.md](P7A_5_SUMMARY_CONTRACT.md), ADR-098, ADR-100.

---

## Its first real consumer, added by P8

`CartPlanService` calls `answer()` to build a quote, and P8 is the first thing
in the module that keeps the result.

Three properties of this service turned out to matter more than expected:

- **The injected clock.** `CartPlanService` hands the service *its own* clock,
  so the quote's instant and the availability calculation's instant are one
  instant rather than two readings a few milliseconds apart (ADR-100).
- **`computedAt()` and `policyVersion()`.** Both are copied into the context and
  frozen. A figure produced under one policy version can never be compared with
  one produced under another by accident.
- **`INVALID_CATALOGUE_REFERENCE`.** A quote for a product that does not resolve
  is refused outright rather than stored as "zero available", because those two
  statements mean very different things to whoever reads them later.

The service itself is unchanged. It remains read-only, and nothing P8 added
gives it a write path.

---

## Wrapped, not changed, by P9

`ReservationAwareAvailabilityService` subtracts live reservations and adds two
figures — `actively_reserved` and `free_to_reserve`.

It adds **arithmetic, not policy**. Eligibility remains
`AVAILABILITY_POLICY_V1`, decided by the one canonical implementation
(ADR-098), and this service is still able to answer the pure physical and
sellable question on its own — "how much is there" and "how much can I still
have" are different questions, and a screen that conflates them can explain
neither (ADR-119).

The wrapper hands its own clock to this service, so sellable and reserved are
computed for one instant rather than two (ADR-100).

## P10 — what changes after a sale

P7A remains the canonical physical/sellable service. Nothing in P10 computes
availability itself.

After a `sale_out`:

- the **ledger balance** falls;
- P7A's **physical** and **sellable** figures fall with it, because they are
  derived from the ledger;
- P9's **actively reserved** falls only when the reservation becomes
  `consumed`.

Both happen inside the same transaction, so there is no instant in which one
has moved and the other has not.

### No double subtraction

`free_to_reserve = ledger_balance − allocations of HOLDING reservations`

A `consumed` reservation is not holding, so its allocations stop being
subtracted at exactly the moment the ledger stops containing those units.
Subtracting both would report free stock as `balance − 2 × sold`.

Verified live: batch of 10, order of 6 → ledger 4, actively reserved 0,
free-to-reserve **4** — not 10, and not −2.

## P11 — replenishment reads it, and re-implements nothing

`ReplenishmentNeedService` asks P7A for the sellable candidate and P9 for
free-to-reserve. It contains no availability arithmetic of its own: no
`AvailabilityPolicy` reference, no `quantity_delta` sum, no second opinion.

Re-implementing any of it would create two answers to "what is on the shelf",
and they would disagree on the day it mattered (ADR-142).

The need uses **free-to-reserve**, not sellable: stock somebody has already
claimed will not fill this shelf.

P11 does not publish anything to the front office and does not change what P7A
reports.

## Availability and the shop's figure (P14)

P7A answers what TWIZA believes is available. P14 compares that belief against
what PrestaShop publishes and reports the difference; neither replaces the
other.

A customer is still offered what `stock_available` says, today and in V1. P14's
answer is for an operator looking at a health screen, not for a product page.
