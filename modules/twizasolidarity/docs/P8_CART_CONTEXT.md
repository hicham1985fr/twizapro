# P8 — Cart context

Module `twizasolidarity` 0.8.0 · schema 7 · 2026-08-01

---

## 1. What a context is

A record of **what a customer was told and what they asked for**, kept so that
when an order appears we can say which quote it came from.

That is the whole of it. It is not a hold, not a promise, and not a claim on
anything.

## 2. What a context is not

**It is not a reservation** (ADR-102).

Nothing in `ts_cart_context` holds stock, promises stock, or prevents anyone
else from buying the same units. Two customers can hold two contexts for the
last jar in the shop, and both quotes are honest: each is a faithful record of
what availability said at one instant, and neither is a claim about what will
still be true when they press the button.

There is deliberately **no `quantity_reserved` column**, and no column that
could grow into one. Adding it would make this a reservation table with a
misleading name — and reservation needs locking, expiry sweeps and a release
path that P8 does not have. That is P9's work.

**It contains no customer personal data** (ADR-109). No name, phone, email,
address or IP. PrestaShop already stores all of it and is the place a deletion
request is honoured; a second copy here would be a second place to forget.

## 3. The columns, and why

| Column | Why it exists |
|---|---|
| `id_cart` | NULL until submission — the quick-order flow builds its cart *during* the request, so at quote time there is nothing to point at. UNIQUE when present: one cart, one context. |
| `context_token_hash` | A **hash**. The plaintext is returned once and stored nowhere (ADR-104). UNIQUE, so the database refuses a collision rather than leaving two rows for one secret. |
| `context_status` | The lifecycle below. |
| `sales_channel` | Which door the order came in through. Constrained to the channels that actually work. |
| `origin_sales_point_id` | Where the goods would come **from**. |
| `pickup_sales_point_id` | Where the customer would collect them. Never confused with the above (ADR-093). |
| `kiosk_device_id` | Which machine. A kiosk estate that cannot say which machine sold what is not one anybody can run. |
| `fulfillment_mode` / `fulfillment_policy` | A declaration of **intent**, recorded so the phase that implements fulfilment can be told what was agreed rather than having to guess it back out of an address six weeks later. |
| `availability_policy_version` | Which rules produced the quote. Two figures from two versions must never be compared by accident. |
| `availability_calculated_at` | The single instant the answer was computed at (ADR-100). |
| `plan_version` | Inside the hashed payload, so an old token stops verifying loudly rather than verifying against new rules. |
| `expires_at` | A quote has a shelf life. A missing expiry is treated as **expired**, never as eternal. |
| `consumed_at` | Set once, when an order takes it. |

## 4. The lifecycle

```
   draft ──► quoted ──► submitted ──► attached_to_cart ──► order_created ──► consumed
              │            │                │                    │
              └────────────┴────────────────┴──────────► expired / failed / cancelled
```

`CartContextStatus` is a real state machine, written as a **transition map**
rather than a set of `if`s, because the interesting property is which
transitions are *absent* — and a map shows that at a glance.

All four terminal states (`consumed`, `expired`, `failed`, `cancelled`) have
deliberately **empty** successor lists. That is what makes "consumed once" a
property of the data rather than a promise in a comment (ADR-105).

### Presentable states

A token may be presented from `quoted`, `submitted` or `attached_to_cart`.

`quoted` is included because the quick-order form posts in one shot: there is
no separate "submit" step to move the context through first, so the token
arrives while the context is still merely quoted.

## 5. What the database enforces, and why not PHP

| Rule | Enforced by |
|---|---|
| One token, one context | `uq_ts_cart_context_token` |
| One cart, one context | `uq_ts_cart_context_cart` |
| One order, one context | `uq_ts_order_context_order` |
| One context, one order | `uq_ts_order_context_context` |

A PHP check would be a race: two concurrent requests can both find nothing and
both insert. Only a unique key makes "once" true under concurrency.

The status transition is likewise pinned in SQL — the `WHERE` clause names the
*current* status as well as the id, so two concurrent callers cannot both
believe they performed the same transition.

## 6. Related

[P8_CART_ITEM_PLAN.md](P8_CART_ITEM_PLAN.md) ·
[P8_PLAN_TOKEN.md](P8_PLAN_TOKEN.md) ·
[P8_ORDER_CONTEXT.md](P8_ORDER_CONTEXT.md) ·
[P8_PRIVACY.md](P8_PRIVACY.md)

---

## Extended by P9

A context may now hold **one** reservation. Two would double-count stock, and
a diagnostic (`duplicate_holding_reservation_per_context`) fails if it ever
happens.

The context is locked before a reservation is taken, so it cannot be consumed
underneath one. A live reservation under an already-consumed context is
reported as an error.

Cleanup order matters: allocations, then items, then reservations, then the
context. A context cannot be removed while a reservation points at it.
