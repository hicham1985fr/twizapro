# P9 — Locking and concurrency

Module `twizasolidarity` 0.9.0 · 2026-08-01

---

## 1. The failure this prevents

Two customers, one jar left. Both requests compute "one free". Both insert.
Both are told they have it.

## 2. The sequence

```
 1. START TRANSACTION
 2. lock the CartContext                     (FOR UPDATE on its token hash)
 3. lock any live reservation for it         (one context holds stock once)
 4. read candidates UNLOCKED                 ← decides nothing; learns what to lock
 5. lock batches       ascending by id       FOR UPDATE
 6. lock locations     ascending by id       FOR UPDATE
 7. lock reservations already holding them   FOR UPDATE
 8. RE-READ candidates                       ← this is the read that decides
 9. rank, allocate
10. insert reservation, item, allocations
11. COMMIT
```

**Step 4 decides nothing.** Its only job is to learn which rows exist so they
can be locked. Everything that matters is recomputed at step 8, after the locks
are held.

## 3. Why the order is the whole protection

Batches before locations, both **ascending by id**.

Two requests taking the same rows in the same order queue behind each other.
Two requests taking them in opposite orders deadlock. There is no third option,
which is why the order is asserted by a test rather than left to convention
(ADR-120).

Step 7 matters as much as 5 and 6: without it, a concurrent **release** could
remove an allocation between our count and our insert, and the arithmetic would
be right about a world that no longer existed.

## 4. `executeS`, never `getRow`

PrestaShop appends `LIMIT 1` to `getRow()`, which lands *after* `FOR UPDATE`
and is a SQL syntax error. Every locked read uses `executeS`, and a test scans
for the mistake.

## 5. The master connection, always

`Db::getInstance()` with no argument. A replica read here would be a stale
answer to the one question that must not be stale.

## 6. What the database enforces, not PHP

| Rule | Enforced by |
|---|---|
| One idempotency key, one reservation | `uq_ts_reservation_idempotency` |
| One reservation code | `uq_ts_reservation_code` |
| Not over-reserved | the recompute under lock, plus diagnostic `batch_location_over_reserved` |

A PHP check alone would be a race. The unique key catches the request that lost
the race, and the service reports that as `already_reserved` rather than as an
error — because it is the correct outcome, not a failure.

## 7. Verified

10 units. Reserve 6 → 4 free. A second context asking 5 refused; asking 4
granted; a further 1 refused. Release the second → 4 free again. Every step
recomputed under lock, and zero movements written throughout.
