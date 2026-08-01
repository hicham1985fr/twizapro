# P5.5 — Opening Balance

Module `twizasolidarity` 0.6.0 · schema 5 · 2026-08-01

---

## 1. What P5 got wrong

P5 had an opening operation but no opening **lifecycle**. Two defects,
reproduced before any code was written:

```
PROBE A — a SECOND opening with a different key
    first opening  : ok balance=10
    second opening : ok balance=15   *** ACCEPTED — DEFECT
    opening_in movements now: 2 (must be 1)

PROBE B — opening_in posted directly through post()
    post(opening_in): ok              *** ACCEPTED — DEFECT
    opening_in movements now: 3
```

The cause of A: `BatchStatus::accepts(open, opening_in)` returns true and
nothing counted the openings a batch already had. The cause of B: `post()` is a
generic path and had no idea an opening was special.

## 2. An opening is not receiving

An opening balance **declares stock that already exists**. It is not a receipt
from a cooperative, and it never has been (ADR-067). It exists for three
reasons and no others:

| Reference | Actor | When |
| --- | --- | --- |
| `opening` | `employee` | an administratively-authorised opening balance, entered in the Back Office |
| `migration` | `migration` | initial stock brought in by a controlled migration or CLI |
| `fixture` | `fixture` | a test fixture, removable only by the guarded fixture cleaner |

`system` appears in no row of that table. No unattended process may silently
bring physical stock into existence. An `opening_in` recorded by a `system`
actor is refused by the service and reported by
`stock_opening_reference_actor_mismatch`.

An opening implies **nothing** else: no receiving, no quality acceptance, no
customer availability, no `stock_available` synchronisation. P6's receiving will
use `receipt_in`, which is reserved and still refused by `MovementType::isValid()`.

## 3. The lifecycle

```
create batch in draft
  → validate the opening request        quantity > 0, reason, reference/actor
  → lock the batch FOR UPDATE
  → refuse a second opening             openingCount() > 0 → opening_conflict
  → refuse an ineligible batch          not draft and not open → batch_refused
  → validate against the world now      location active, eligible, storage-capable
  → insert the opening_in
  → transition the batch to open
  → COMMIT
```

The movement is written **before** the transition and both are inside one
transaction, so the batch cannot end up open with an empty ledger. Every refusal
and every failure rolls back.

`openBatchWithOpeningBalance()` is the only way in. `post()` refuses
`movement_type = opening_in` outright, before opening a transaction:

> An opening balance cannot be posted as a plain movement. Use the opening
> operation.

A **later increase** is a `manual_adjustment_in`, not a second opening.

## 4. One opening per batch

| Request | Outcome |
| --- | --- |
| the first opening | `ok` |
| the **same** operation re-sent (same idempotency key, same payload) | `already_applied`, the existing movement is returned |
| the same key with a **different** payload | `idempotency_conflict` |
| a **different** second opening (different key) | `opening_conflict` |
| an opening on a blocked, closed or archived batch | `batch_refused` |

The count is taken **inside the transaction, after the batch lock**, so two
operators clicking at once cannot both pass it. The idempotency check runs twice
— once cheaply before any lock, once under it.

### Why blocked is refused explicitly

`BatchStatus::accepts(blocked, opening_in)` returns **true**: blocking stops
goods leaving, not arriving. That is right for a receipt and wrong for an
opening, because an opening is a claim about the past and blocking exists
precisely because that past is in doubt. The opening operation therefore does
not consult `accepts()` for this; it requires the status to be `draft` or
`open`. Test 176 asserts both facts, so the difference cannot be mistaken for an
oversight.

### Why a status change cannot open a draft

`draft → open` is a legal transition, and the Back Office offers it. Using it
would produce an open batch with no opening movement — the one state this
lifecycle exists to prevent. The controller therefore refuses it when the batch
has no opening:

> A draft batch is opened by declaring its opening balance, not by changing its
> status.

## 5. Back Office

The opening has its own section, labelled **Administrative opening balance**,
which states that it is not a receipt of goods. It requires a storage location,
a positive quantity, a reason, a ticked confirmation
(`I confirm this is an administrative declaration of existing stock, not a
receipt of goods`) — enforced server-side, not only by the form — and a
JavaScript confirmation before submitting.

Once a batch has its opening, **the form is not rendered at all**. There is no
"add another opening" anywhere in the interface. In its place:

> This batch already has its opening balance. A batch has exactly one, and it is
> never replaced. Use an adjustment or a correction instead.

Every write is POST + admin token + `edit` permission, as before.

## 6. Diagnostics

Eight read-only checks, all proven to fire on the defect they claim to detect
and to go quiet again once it is removed:

| Key | Detects |
| --- | --- |
| `stock_batch_multiple_openings` | more than one opening on a batch |
| `stock_batch_open_without_opening` | a non-draft batch in use with no opening |
| `stock_batch_draft_with_balance` | a draft that already holds stock |
| `stock_opening_on_ineligible_batch` | an opening declared onto a blocked, closed or archived batch |
| `stock_opening_missing_reason` | an opening with neither reason note nor reason code |
| `stock_opening_employee_without_actor` | an employee opening naming no employee |
| `stock_opening_reference_actor_mismatch` | reference and actor disagree, or `system` declared stock |
| `stock_opening_conflicting_payload` | two openings on one batch that disagree about what they declare |

## 7. Verified live

Fixtures only, `TEST-BATCH-P55`:

```
2/3  opening 10                    ok    one opening_in   batch open   balance 10
4    the same operation re-sent    already_applied  same movement  balance 10
5    a different second opening    opening_conflict         balance 10
     opening_in through post()     invalid                  balance 10
```

## 8. Related

- [P5_STOCK_BATCHES.md](P5_STOCK_BATCHES.md) — the batch and its statuses
- [P5_MOVEMENT_TYPES.md](P5_MOVEMENT_TYPES.md) — `opening_in` and the reserved types
- [P5_5_TRANSFER_CORRECTION.md](P5_5_TRANSFER_CORRECTION.md) — the other P5.5 closure
- [P5_STOCKAVAILABLE_BOUNDARY.md](P5_STOCKAVAILABLE_BOUNDARY.md) — why an opening changes no availability
- ADR-066, ADR-067 in [DECISIONS.md](DECISIONS.md)
