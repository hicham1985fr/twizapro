# P5 — Movement Types

Module `twizasolidarity` 0.6.0 · schema 5 · 2026-08-01

A closed vocabulary. Free text is refused, and each type fixes the sign it may
carry.

---

## 1. Implemented in P5

| Type | Sign | Meaning |
|---|---|---|
| `opening_in` | **+** | administratively-authorised opening stock — **not a receipt** |
| `manual_adjustment_in` | **+** | a human adds stock, with a reason |
| `manual_adjustment_out` | **−** | a human removes stock, with a reason |
| `internal_transfer_out` | **−** | leaving a storage location |
| `internal_transfer_in` | **+** | arriving at another location of the same sales point |
| `correction_in` | **+** | compensates an outflow |
| `correction_out` | **−** | compensates an inflow |

A delta of **zero is refused**: a movement that changes nothing is not a
movement. A sign that contradicts its type is refused rather than stored, and a
diagnostic reports any that somehow exists.

---

## 2. Reserved, named but not usable

`receipt_in` · `sale_out` · `customer_return_in` · `supplier_return_out` ·
`damage_out` · `quarantine_transfer` · `fulfilment_out`

They are **named** so a later phase cannot invent a colliding string, and
**refused** by `isValid()` so nothing can post one before the workflow that owns
it exists. Attempting one produces *"This movement type is reserved for a later
phase and cannot be used yet."*

See [ADR-055](DECISIONS.md).

---

## 3. Reasons

`manual_adjustment_*` and `correction_*` **require a reason** — they are the
types a human posts by hand, and an unexplained manual change to stock is the
one an auditor will ask about.

`opening_in` also requires one, through the opening operation.

---

## 4. Actors

| Actor | `actor_id` |
|---|---|
| `employee` | **required** |
| `system` | NULL |
| `migration` | NULL |
| `fixture` | NULL |

The ledger stores an id, never a name: names change, and a stored name would
make the ledger a stale copy of the staff directory. The current name is
resolved at read time.

There is **no `customer` actor** in P5 — no customer action reaches the ledger,
and a vocabulary entry nothing can produce is an invitation.

---

## 5. References

`reference_type` is a closed vocabulary too: `manual`, `opening`, `transfer`,
`correction`, `fixture`.

A movement must not be able to claim it came from an *order* or a *receipt*
before those entities exist — that would produce a ledger which looks
reconcilable against records that were never written. P6 and P7 extend the list
as they build what it can name.

`reference_id` and `reference_line_id` stay **SQL NULL** when absent, never `0`,
which would read as "row 0".

---

## 5b. Opening provenance (P5.5)

`opening_in` may be recorded under exactly three reference types, each pinned to
one actor:

| `reference_type` | required `actor_type` | meaning |
| --- | --- | --- |
| `opening` | `employee` | administratively-authorised opening stock, entered in the Back Office |
| `migration` | `migration` | initial stock brought in by a controlled migration or CLI |
| `fixture` | `fixture` | a test fixture, removable only by the guarded cleaner |

`system` appears in none of them: no unattended process may create physical
stock. An employee opening must additionally name the employee. The pairing is
enforced by `StockLedgerService::validateOpeningProvenance()` and audited by
`stock_opening_reference_actor_mismatch`.

`MovementType::isOpening()` and `MovementType::isTransferSide()` exist so that
the two operations the generic paths must refuse can be recognised in one place
rather than by comparing strings at each call site.

P6's receiving will use `receipt_in`, which stays reserved and refused by
`isValid()`. It will not reuse `opening_in` (ADR-067).

## 5c. `receipt_in` (P6)

Promoted from reserved to usable. Eight types are now valid; six remain
reserved.

```
receipt_in   +1   posted only by a committed receiving session
```

| Field | Value |
| --- | --- |
| sign | always positive |
| `reference_type` | `receiving` |
| `reference_id` | the receiving session |
| `reference_line_id` | the receiving line |
| `correlation_key` | `receipt:<session-key>` — one per commit |
| `idempotency_key` | `receipt:<session-key>:l<line>.<disposition>` |
| actor | employee, or a controlled migration/fixture actor |

`MovementType::isReceipt()` exists so the one place that must refuse it —
`post()` — can recognise it without comparing strings, exactly as
`isOpening()` does.

**An opening is never used for receiving, and a receipt is never used for an
opening.** An opening *declares* stock that already exists; a receipt *records*
goods that arrived and were inspected. `stock_opening_reference_actor_mismatch`
and `receiving_opening_with_receiving_reference` audit both directions.

## 6. Related

- [P5_STOCK_LEDGER.md](P5_STOCK_LEDGER.md)
- [P5_TRANSFERS_AND_CORRECTIONS.md](P5_TRANSFERS_AND_CORRECTIONS.md)

## P10 — `sale_out` promoted

| | |
|---|---|
| Sign | −1, always |
| Posted by | `FulfillmentConsumptionService` only |
| Generic `post()` | refuses it |
| Reference | `fulfillment` / fulfillment id / **allocation** id |
| Reason | `fulfillment_handover` · `_pickup` · `_dispatch` |
| Actor | `employee`, required |

Nine usable types now: the seven from P5, the P6 receipt, and this.

Still reserved and still refused: `customer_return_in`, `supplier_return_out`,
`damage_out`, `quarantine_transfer`, `fulfilment_out`.
