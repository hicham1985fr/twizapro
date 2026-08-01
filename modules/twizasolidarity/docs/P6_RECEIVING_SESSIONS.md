# P6 — Receiving Sessions and Lines

Module `twizasolidarity` 0.7.0 · schema 6 · 2026-08-01

---

## 1. A count is not stock

A receiving session records what someone saw on the dock. The ledger learns
nothing until the session is committed, and then it learns it all at once
(ADR-074). `ReceivingSessionService` — which owns counting and inspection —
contains no call that writes a movement or a batch; that is
`ReceivingCommitService`, and the split is what makes the rule enforceable
rather than merely stated.

## 2. Session lifecycle

```
draft → counting → inspection → ready_to_commit → committed
                                               ↘ failed → ready_to_commit
     ↘ cancelled
```

`committed` leads nowhere. That is the point of it.

`failed` returns to `ready_to_commit`, **not** to `draft`: the count and the
inspection are still valid, and re-doing them would invite someone to change
the numbers until the commit succeeded.

| Rule | How |
| --- | --- |
| one **active** session per shipment | checked under the shipment lock in `start()` (ADR-083) |
| the session's sales point matches the shipment | it is copied from the shipment, so they cannot disagree |
| no session on a cancelled, completed or draft shipment | `ShipmentStatus::acceptsReceiving()` |
| no session when nothing is outstanding | `outstandingQuantity() <= 0` refuses |
| `idempotency_key` unique | UNIQUE index; a re-sent start returns the session already open |
| committed sessions are immutable | every write path checks `SessionStatus::isEditable()` |

## 3. The line, and its arithmetic

```
accepted + quarantined + rejected = received
shortage = max(expected - received, 0)
excess   = max(received - expected, 0)
```

Shortage and excess are **derived on every write**, whatever the caller sent.
`shortage_quantity` and `excess_quantity` are in
`ReceivingValidator::detectForbiddenFields()`, so a payload that tries to
supply them is refused outright. A submitted shortage is an opinion; a derived
one is arithmetic.

Receiving **more** than expected is allowed and must be explained: an excess
with no line note is refused, and the same rule is re-checked cumulatively at
commit time.

## 4. Where goods may go

| Disposition | Location | Type |
| --- | --- | --- |
| accepted | required | `sellable` or `general` |
| quarantined | required | `quarantine` |
| rejected | **none** | — |

Every location must be active, belong to the **shipment's** sales point, and —
for accepted goods — belong to a point that can store stock.

`display` is deliberately not an accepted type: a display shelf is a shop
window, not a receiving destination, and P6 takes the strict position offered by
the brief (ADR-079).

A wholly rejected line that nevertheless names a location is refused: rejected
goods never enter the ledger, so a destination for them is a contradiction.

**Expired goods cannot be accepted** into a sellable or general location. They
may be quarantined or refused. Near-expiry is a finding, not a refusal.

## 5. Snapshots

`supplier_lot_reference_snapshot`, `production_date_snapshot` and
`expiry_date_snapshot` freeze what was on the goods that actually arrived. The
batch created at commit takes these first, falling back to what the shipment
item predicted. The pallet is the truth.

## 6. Verified live

```
count 10: accept 7, quarantine 2, reject 1
  shortage derived 0, excess derived 0
  0 movements — a count is not stock
  accepted into a quarantine location   → refused
  quarantined into a sellable location  → refused
  8 + 2 + 1 for a received 10           → refused
```

## 7. Related

- [P6_QUALITY_INSPECTION.md](P6_QUALITY_INSPECTION.md) — the verdict
- [P6_RECEIPT_COMMIT.md](P6_RECEIPT_COMMIT.md) — where the ledger is told
- [P6_INTEGRITY_RULES.md](P6_INTEGRITY_RULES.md) — what the diagnostics check
- ADR-074, ADR-079, ADR-083 in [DECISIONS.md](DECISIONS.md)
