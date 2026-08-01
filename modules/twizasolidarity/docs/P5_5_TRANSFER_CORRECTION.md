# P5.5 — Transfer Correction

Module `twizasolidarity` 0.6.0 · schema 5 · 2026-08-01

---

## 1. What P5 got wrong

P5 shipped a correction path that could reverse **one side of a transfer**.
`correct()` took a movement id, and if that movement happened to be an
`internal_transfer_out` it wrote a single compensating `internal_transfer_in` at
the source — leaving the destination still holding goods that, according to the
ledger, had never left anywhere.

Two further gaps came with it:

- the correction's identity was **supplied by the caller**, so correcting from
  the OUT side and correcting from the IN side produced two different
  operations;
- requesting the correction through the second movement returned
  `already_reversed` — a **refusal**, where an idempotent operation must return
  the same result.

Reproduced before any code was written:

```
PROBE C — correcting a transfer from each side, with different operation keys
    correct via OUT : ok id=17
    correct via IN  : already_reversed id=0   (refused, not idempotent)
```

## 2. A transfer is one operation

A transfer is **one logical operation represented by two movements** sharing a
`correlation_key` (ADR-064). It follows that it is corrected as one operation
too. The single-movement path now refuses a transfer side outright:

| Path | Given a transfer side | Given anything else |
| --- | --- | --- |
| `correct()` | `transfer_pair_required` | compensates the one movement |
| `correctTransfer()` | corrects the pair | `invalid` |

`correct()` refuses **before** opening a transaction. It does not silently
redirect to `correctTransfer()`: the operator asked for one operation and got
another, and hiding that would make the ledger's audit trail disagree with what
the Back Office was told.

## 3. Identity

The correction of a transfer has a derived, stable identity (ADR-065):

```
operation key  = transfer-correction:<original-correlation-key>
source key     = <operation-key>:source
destination key= <operation-key>:destination
```

Nothing in it comes from the clock, from a random source, or from which side the
operator happened to click. Both requests therefore compute **byte-identical**
keys, and the second finds the first's work instead of duplicating it.

The prefix lives in `IdempotencyKey::TRANSFER_CORRECTION_PREFIX`. The service
writes it and the integrity SQL reads it, so the two cannot drift apart.

The correction pair is linked to, and distinguishable from, the transfer it
reverses: the correction correlation key **contains** the original key but is
not equal to it, each compensation carries `reverses_movement_id` naming its
original, and its `reference_type` is `correction`, not `transfer`.

## 4. Pair validation

Before anything is written, the whole pair is resolved from the correlation key
and checked. Every condition is evaluated and reported — someone investigating a
broken transfer needs the whole picture, not the first thing that failed:

| Condition | Refusal |
| --- | --- |
| exactly two original movements | one side, or more than two, is refused |
| one OUT and one IN | two outbound sides is refused |
| same batch | a pair spanning two batches is refused |
| different locations | source equal to destination is refused |
| opposite quantities | a pair that does not cancel is refused |
| pair sum zero | stated separately, checked separately |
| same correlation key | mismatched keys are refused |

A malformed transfer returns `malformed_transfer` and **no compensation at
all**. A partial compensation would turn one broken record into two (P5.5.3).
There is no automatic repair button, in the Back Office or anywhere else.

## 5. The compensating pair

```
correction_in    +n   at the ORIGINAL SOURCE          reverses the out movement
correction_out   −n   at the ORIGINAL DESTINATION     reverses the in movement
```

Written in **one transaction**. If either insert fails, neither persists.

Order of operations inside `correctTransfer()`:

1. resolve the pair, validate it — before any transaction opens;
2. build the compensating pair; check whether it already exists;
3. `START TRANSACTION`;
4. lock the batch `FOR UPDATE`, then **both** locations ascending by id
   (ADR-059);
5. re-check for an existing correction, now under the lock;
6. refuse if either original already carries a reversal;
7. validate both compensations against the world as it is now;
8. check the destination can give the goods back — **after** the locks;
9. insert both; roll back unless both succeed;
10. `COMMIT`.

Step 8 matters: the goods may already have moved on from the destination.
Reversing the transfer anyway would drive that location negative, so it is
refused with `insufficient_stock` rather than allowed.

## 6. Outcomes

| Status | Meaning |
| --- | --- |
| `ok` | the compensating pair was written |
| `already_applied` | this transfer was already corrected; the same pair is returned |
| `idempotency_conflict` | a *different* correction is recorded under these keys |
| `malformed_transfer` | the pair is not sound, or a previous correction is half-recorded |
| `already_reversed` | one original side already carries a reversal |
| `insufficient_stock` | the destination no longer holds the quantity |
| `transfer_pair_required` | returned by `correct()`, not by this path |
| `invalid` / `failed` | not a transfer / could not be written |

`already_applied` is decided by comparing the stored `payload_fingerprint`
against the fingerprint of what this request *would* write. The fingerprint
excludes the reason and the actor, so a second operator correcting the same
transfer with different wording gets the same pair rather than a conflict.

## 7. Verified live

Fixtures only. `TEST-BATCH-P55`, opening 10 at `MAIN`, transfer 3 to
`TEST-LOC-P55B`:

```
6/7  transfer accepted            source 7   destination 3   total 10
     single-side correction       transfer_pair_required     movements 3
8/9  correct via the OUT id       ok  in=#32 out=#33
     source 10   destination 0   total 10   originals unchanged
     compensating pair            n=2  sum=0  reference_type=correction
10   correct via the IN id        already_applied  in=#32 out=#33
     no additional movement       movements 5
11   a second correction          already_applied, nothing written
12   second insert forced to fail failed; neither side persists; balances unchanged
     retry after the failure      ok; balances return to 10 / 0
13   a lone transfer side         malformed_transfer; no compensation written
14   diagnostics                  stock_transfer_incomplete_pair fires
```

Step 12 used a `Db` subclass that fails the second `INSERT` into
`ts_stock_movement` — a real transaction against the real database, with a real
failure in the middle of the pair.

## 8. Related

- [P5_TRANSFERS_AND_CORRECTIONS.md](P5_TRANSFERS_AND_CORRECTIONS.md) — the transfer itself
- [P5_5_OPENING_BALANCE.md](P5_5_OPENING_BALANCE.md) — the other P5.5 closure
- [P5_IDEMPOTENCY.md](P5_IDEMPOTENCY.md) — how keys and fingerprints work
- [P5_LOCKING_AND_CONCURRENCY.md](P5_LOCKING_AND_CONCURRENCY.md) — lock ordering
- [P5_INTEGRITY_RULES.md](P5_INTEGRITY_RULES.md) — what the diagnostics check
- ADR-064, ADR-065 in [DECISIONS.md](DECISIONS.md)
