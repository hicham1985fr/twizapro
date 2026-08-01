# P6 — Partial Receipts

Module `twizasolidarity` 0.7.0 · schema 6 · 2026-08-01

---

## 1. A lorry can arrive in halves

A shipment may be received across **several committed sessions** (ADR-083).
The brief offered a simpler one-session design as a fallback; it was not
needed, and the preferred design is what P6 implements.

Only one session may be **active** at a time. Several may be **committed**.

## 2. What is outstanding is always derived

```
received(item)      = SUM(receiving lines of COMMITTED sessions for that item)
outstanding(item)   = max(expected - received, 0)
outstanding(ship)   = SUM over its items
```

Nothing is stored. `ShipmentRepository::outstandingQuantity()` and
`receivedForItem()` compute it on demand, and `receivedForItem()` can exclude
one session — which is what the commit uses to ask "what would remain if this
session counted?" without having committed it yet.

An open session's counts are deliberately invisible to these totals: they are
somebody's work in progress, not a fact about the shipment.

## 3. Guards

| Rule | Where |
| --- | --- |
| a new session needs something outstanding | `ReceivingSessionService::start()` |
| only one active session at a time | checked under the shipment lock |
| each session has its own idempotency key | UNIQUE index |
| cumulative received beyond expected needs a reason | `buildPlan()`, re-checked at commit |
| the shipment status is derived after every commit | `ShipmentStatus::afterCommit()` |

The cumulative check is not the same as the per-line one. A line may be within
its own expectation while the **total across sessions** exceeds it, and that is
exactly the case an excess reason exists to explain.

## 4. Status after a commit

```
outstanding > 0  → partially_received
outstanding = 0  → completed        (no further session is possible)
```

Derived inside the transaction, so it sees the lines this commit just made
authoritative.

Cancelling the remaining quantity of a partly received shipment is a deliberate
closure action, and P6 does not build one: the shipment stays
`partially_received` until someone decides. Inventing an automatic closure would
be guessing at a commercial decision.

## 5. Verified live

```
expected 12
  session 1   received 5, accepted 5    committed
              shipment partially_received · outstanding 7 · received 5
  session 2   received 7, accepted 7    committed
              shipment completed · outstanding 0 · received 12
              separate batches from session 1 (#22 vs #23)
  session 3   refused — "A shipment in status "completed" cannot be received."

excess, expected 4
  received 6, no note   → refused, "Record why in the line note."
  received 6, with note → accepted, excess derived 2, shortage 0
```

## 6. Related

- [P6_SHIPMENTS.md](P6_SHIPMENTS.md) — where the totals come from
- [P6_RECEIPT_COMMIT.md](P6_RECEIPT_COMMIT.md) — the commit that moves the status
- ADR-083 in [DECISIONS.md](DECISIONS.md)

## P11 — closing the remainder

P6 had no way to say *"the rest is not coming"*, so an outstanding quantity
counted as expected supply forever.

`ReplenishmentConversionService::closeRemainder()` is the smallest thing that
fixes it: an **append-only** row in `ts_shipment_remainder_closure` recording
the quantity, the reason, the employee and the time.

| It does | It does not |
|---|---|
| record a decision | create stock |
| stop the remainder counting as supply | alter a committed receiving line |
| — | delete a shipment item |
| — | change P6's shipment lifecycle |

Allowed only for `arrived`, `receiving` and `partially_received`, and refused
while any receiving session is open — closing underneath somebody counting
would change the arithmetic they are working from.

One closure per line, by unique index. Closing twice is reported as a replay.

A separate table rather than columns on the shipment, deliberately: P6 is
accepted and in use, and a side table changes nothing that exists (ADR-146).

## P11.5 — an aged remainder

A partially received shipment ages from its **arrival**, and its unresolved
remainder goes stale like any other promise. Stale means excluded from
projected supply — the shop stops assuming the rest is coming.

A closure still wins over every date: once a person says the rest is not
coming, no arithmetic overrides them.

Two new checks: a closure larger than the shipment ever expected, and a line
received beyond its expected quantity.
