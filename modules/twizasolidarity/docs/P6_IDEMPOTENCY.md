# P6 — Idempotency

Module `twizasolidarity` 0.7.0 · schema 6 · 2026-08-01

---

## 1. What must survive a lost response

A receiving screen is used on a phone in a warehouse doorway. The response gets
lost, the operator presses the button again, and nothing may happen twice.

| Operation | Key | Repeat |
| --- | --- | --- |
| start a session | supplied `idempotency_key`, UNIQUE | `already_started`, same session |
| save a count | (session, item) UNIQUE | updates the same line, never a second |
| commit | the session's key | `already_committed`, same batches and movements |
| create a batch | derived code, UNIQUE | resolved, not created again |
| post a receipt | derived key, UNIQUE | `already_applied` from the ledger |

## 2. Everything a commit creates is derived

```
operation key    receipt:<session-key>
movement key     receipt:<session-key>:l<line-id>.<disposition>
correlation key  receipt:<session-key>
batch code       RCV-<shipment>-<A|Q>-<sha256(shipment|session|item|disposition)>
```

Nothing reads the clock or a random source — `ReceiptIdentity` contains no
`time()`, `date()`, `uniqid()`, `rand()` or `microtime()`, and a test asserts
that. A timestamp would change on the retry and defeat the entire mechanism,
the same trap the ledger's keys avoid (ADR-057).

The hash is over the full material and the readable prefix is what gets
truncated to fit, never the hash: a truncated hash is a collision waiting to
happen.

## 3. Same key, different payload

The ledger's existing rule applies unchanged: same key + same
`payload_fingerprint` returns the existing movement; same key + different
payload is `idempotency_conflict`, which the commit surfaces rather than
swallowing.

Because the receipt payload is derived entirely from immutable records — the
line, the item, the offer — a conflict means something changed underneath the
application, which is exactly when a loud refusal is wanted.

## 4. A replay rewrites nothing

`describeCommitted()` reads the movements written under the commit's
correlation key and returns them. It performs no insert, no update, no status
change and no batch resolution, so the actor, the timestamps, the inspection
and the reason recorded by the execution that actually did the work are left
alone (ADR-084).

## 5. Verified live

```
start   re-sent with the same key    already_started, same session
        second key, session open     session_conflict
commit  replayed                     already_committed, movements 69,70 — the same two
                                     0 new movements, 0 new batches
                                     completed_by_employee unchanged
                                     completed_at unchanged
receipt posted through post()        invalid — "Commit a receiving session instead."
```

## 6. Related

- [P5_IDEMPOTENCY.md](P5_IDEMPOTENCY.md) — the ledger's rules, which P6 inherits
- [P6_RECEIPT_COMMIT.md](P6_RECEIPT_COMMIT.md) — where the keys are used
- ADR-082, ADR-084 in [DECISIONS.md](DECISIONS.md)
