# P5 — Idempotency

Module `twizasolidarity` 0.6.0 · schema 5 · 2026-08-01

---

## 1. The problem this solves

P0 recorded risk **R2**: `quickorder` has no idempotency guard, so a
double-submitted form creates two orders today. Once stock hangs off that path,
a double submit would **consume stock twice**.

The ledger therefore refuses to record the same operation more than once.

---

## 2. The guarantee is in the database

`idempotency_key` is **UNIQUE** in the schema.

That is deliberate: a PHP check can be overtaken by a concurrent request, but
two inserts cannot both win a unique index. The application check is an
optimisation; the index is the guarantee.

---

## 3. Key rules

| Rule | Why |
|---|---|
| **Stable** — the same logical operation produces the same key on every retry | a key that changes on the retry defeats the entire mechanism |
| **Never derived from the clock alone** | the clock changes on the retry |
| At least 8 characters, printable | so it can be logged and put in a URL |
| Unique | enforced by the index |
| Never reused for a different operation | detected and refused |

The Back Office derives its key by hashing **what the form actually asked for**
— batch, location, quantity, direction, reason — so a double-submitted form
produces the same key and the second attempt is recognised as a retry.

---

## 4. Same key, different payload

Beside the key sits a `payload_fingerprint`.

| Case | Result |
|---|---|
| same key + **same** payload | `already_applied` — the existing movement is returned, nothing is written |
| same key + **different** payload | `idempotency_conflict` — refused, and logged |

The fingerprint covers batch, location, type, delta, the movement being
reversed, and the reference. It deliberately **excludes the timestamp and the
actor**: retrying a minute later, or from a different session, is still the same
operation, and including them would make every retry look like a conflict.

---

## 5. Transfers

A transfer is one operation that writes two movements, so each side needs its
own unique key — but both must be reproducible from the same operation key, or a
retry would generate new ones and duplicate.

`IdempotencyKey::derive($operationKey, 'out' | 'in')` does that, hashing when
the result would exceed the column while keeping a readable prefix.

Corrections derive `rev0`, `rev1`, … the same way, so correcting a transfer pair
is equally retry-safe.

---

## 6. Verified live

| Step | Result |
|---|---|
| Post an opening balance of 10 with key `P5-OPEN-001` | balance 10, one movement |
| Re-send the **same key, same payload** | `already_applied`, **still one movement**, balance 10 |
| Re-send the **same key, different payload** | `idempotency_conflict`, balance 10 |

---

## 6b. Transfer corrections and openings (P5.5)

A transfer correction has a **derived** identity — the one case where the key is
not supplied by the caller at all:

```
transfer-correction:<original-correlation-key>
transfer-correction:<original-correlation-key>:source
transfer-correction:<original-correlation-key>:destination
```

This is what makes the operation idempotent *from either side*: a request
through the OUT movement and a request through the IN movement compute the same
three strings, so the second finds the first's pair. Correcting through the
second movement returns `already_applied` with the same two ids — in P5 it
returned `already_reversed`, a refusal, which is not idempotence.

The repeat is confirmed by fingerprint, not by presence alone. Because
`IdempotencyKey::fingerprint()` excludes the reason and the actor, a second
operator correcting the same transfer with different wording gets the same pair
rather than a spurious conflict; a request that would write a *different* pair
under the same keys gets `idempotency_conflict`; and a half-recorded previous
correction gets `malformed_transfer` rather than being quietly completed.

An **opening** is idempotent on its supplied key in the ordinary way, with one
addition: a *different* key on a batch that already has an opening is
`opening_conflict`, not a second movement.

## 7. Related

- [P5_STOCK_LEDGER.md](P5_STOCK_LEDGER.md)
- [P5_LOCKING_AND_CONCURRENCY.md](P5_LOCKING_AND_CONCURRENCY.md)
- [DECISIONS.md](DECISIONS.md) — ADR-057
