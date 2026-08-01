# P9 — Expiry and release

Module `twizasolidarity` 0.9.0 · 2026-08-01

---

## 1. A TTL is a promise to everybody else

While one customer holds stock, nobody else can buy it. Too short and a slow
checkout loses its goods mid-payment; too long and one abandoned basket
sterilises the last jar for an hour (ADR-123).

| Channel | TTL |
|---|---|
| `online_web` | 10 minutes |
| `kiosk` | 15 minutes |
| `assisted_kiosk` | 20 minutes — a person is typing, which is slower |
| anything unlisted | 10 minutes — the **shortest**, not the longest |

Hard-coded under `RESERVATION_TTL_POLICY_V1`. Four configuration keys would be
four more things to get wrong before anybody has run this in anger.

## 2. A missing expiry counts as EXPIRED

Never as eternal. A reservation with no lifetime is a defect, and the safe
reading of a defect is "this holds nothing" — the alternative is stock held for
ever by a row nobody can explain.

## 3. No cron is required for correctness

Expiry is evaluated **in the query**, against the instant of the request:

```sql
WHERE reservation_status IN ('active','confirmed')
  AND expires_at >= '<the instant this request chose>'
```

A row that says `active` but lapsed an hour ago holds nothing, whatever its
status column says. A shop that never runs the command still sells correctly.

The condition is defined **once**, in `ReservationRepository::holdingCondition()`,
and used by every subtracting query. Two spellings of "still holding" would
eventually disagree — and the phase before this one was entirely about two
spellings of one policy disagreeing.

## 4. What the command buys

```bash
php modules/twizasolidarity/cli/reservations-expire.php
```

A status column that **agrees with the arithmetic**, so the Back Office and the
diagnostics do not tell two stories about the same row. Idempotent, and it
creates no stock movement.

`--dry-run` reports what would change without writing.

## 5. Release

Explicit, typed and idempotent. Fourteen declared reasons; a free-text reason is
one nobody can count.

**The first reason wins.** Releasing an already-released reservation reports
`already_released` and does not rewrite the original — that is what actually
happened, and a second call is a repeat (ADR-124).

**Allocations are kept.** Releasing does not delete them: the record of what was
held for whom survives, and the status is what stops it counting. A deleted
allocation is a question nobody can answer afterwards (ADR-125).

## 6. A confirmed reservation cannot simply be released

It belongs to a real order. Releasing it would take back stock the customer has
been told is theirs — an order-cancellation workflow, which P9 does not have and
must not improvise. The attempt is refused as `confirmed_release_blocked`, and
the limitation is reported rather than worked around.

## 7. Known failures release NOW

When order creation fails in a way we can see, the reservation is released
immediately rather than left to its TTL (ADR-121). Seven typed reasons cover
the known failure points, from `validation_failed` to `validate_order_failed`.

Waiting ten minutes for a failure we already knew about helps nobody.
