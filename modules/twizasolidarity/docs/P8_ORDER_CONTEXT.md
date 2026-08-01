# P8 — Order context

Module `twizasolidarity` 0.8.0 · schema 7 · 2026-08-01

---

## 1. The binding

One row saying: *this PrestaShop order came from that quote.*

Written **only** after a real order exists. Never in anticipation, never
speculatively.

## 2. Two unique keys, saying two different things

```sql
UNIQUE KEY `uq_ts_order_context_order`   (`id_order`)
UNIQUE KEY `uq_ts_order_context_context` (`id_ts_cart_context`)
```

- One order cannot consume two contexts.
- One context cannot serve two orders.

Together they make a replayed token **impossible** rather than merely unlikely.
A PHP check would be a race where two requests both find nothing and both
insert; MySQL refuses the second, and `attach()` reports that as an outcome
instead of letting it throw (ADR-105).

## 3. The snapshot is copied, not joined

`sales_channel`, `fulfillment_mode`, `fulfillment_policy`,
`availability_policy_version` and `availability_calculated_at` are **copied**
from the context at attachment time.

A join would show *today's* context. This table has to show what was true when
the order was placed, even if the context row is later corrected. Diagnostic 35
reports drift between the two — as a warning, because a difference is
informative rather than automatically wrong.

## 4. Attachment recomputes nothing

A snapshot that gets recomputed is not a snapshot.

Attachment copies what the context recorded. If availability has changed since
the quote, that is a fact about the world, not a reason to rewrite history. The
service contains no `AvailabilityService` and builds no `AvailabilityQuery`, and
a test asserts both.

## 5. The verification, in order

Under one transaction, with the context locked `FOR UPDATE`:

1. is there a token at all? → `token_missing` (benign — most orders)
2. is it shaped like one? → `token_malformed`
3. does a context have that hash? → `token_unknown`
4. is this order already bound?
   - to the same context → **idempotent success**
   - to a different one → `order_already_attached`
5. already consumed? → `duplicate_order_unattached`
6. expired? → `token_expired`
7. presentable status? → `context_not_presentable`
8. has a plan? → `plan_missing`
9. does the stored payload still hash correctly? → `payload_hash_mismatch`
10. same cart, if the context had one? → `cart_mismatch`
11. same channel? → `channel_mismatch`
12. same number of lines? → `order_line_count_mismatch`
13. same product / combination / quantity? → the three `*_mismatch` codes

Then, and only then: insert the binding, mark the context consumed, commit.

## 6. Exact match, on every axis

No tolerance on quantity. No "close enough" on the combination.

A plan that does not describe the order is not this order's plan, whatever the
token said — and something rewriting the cart between quote and order is exactly
what this exists to notice (ADR-107).

The lines come from **`order_detail`**, not from the cart. The cart is what was
*asked for*; `order_detail` is what was *sold*. A pack expansion, or a
landing-page module rewriting the contents, shows up here as a mismatch. That is
the point.

## 7. Idempotency

Calling `attach()` twice with the same order and the same token leaves **one**
binding and reports success both times.

The decision is made by comparing the already-bound context id with the one the
token names — not by guessing, and not by catching a duplicate-key error and
hoping it meant the right thing.

## 8. Failures live elsewhere

`ts_order_context` means "this order is integrated". Refusals go in
`ts_order_context_failure`.

Putting them in the same table with a status column would mean every future
query had to remember to filter, and one that forgot would report refused orders
as attached. `id_order` is deliberately **not** unique in the failure table: a
double submission produces two orders and two rows, which is precisely the
evidence worth keeping.

---

## Amended by P8.5 — transport evidence, and an earlier refusal

`ts_order_context` gained `token_transport` (schema 8): `post` or
`legacy_cookie`, typed and indexed, so retiring the deprecated transport is a
query rather than a guess (ADR-113). The migration back-fills existing rows to
`legacy_cookie` rather than letting the default misreport history.

The verification order in §5 is unchanged, but it is no longer the *first*
check. On a contract-required entry point, `CartPlanPreValidator` runs before
`validateOrder()` and refuses a token that is missing, malformed, unknown,
expired, in an unusable state, or **already consumed** — so a double
submission's second request never becomes an order at all (ADR-115).

The pre-validator consumes nothing and takes no lock. Consumption still belongs
here, under `FOR UPDATE`, once the order is real: marking a context spent before
the order exists would leave a customer holding a used token and nothing to show
for it.

---

## Extended by P9

After attachment succeeds, the reservation for the same cart context is
**confirmed** and records the order context id.

Confirmed is not consumed: the stock is still held, still on the shelf, still
in the ledger (ADR-118). A different order context is refused as
`order_context_conflict`; a replay is idempotent.

If attachment fails, the reservation is released immediately with a typed
reason rather than left to its TTL (ADR-121). The order is untouched.

## P10 — the order context gains a fulfillment

`ts_order_fulfillment.id_ts_order_context` is UNIQUE. One order context, one
primary fulfillment. Two would each believe they own the reservation, and the
second consumption would find the stock already gone.

The context's `plan_payload_hash` is copied onto the fulfillment at planning
time and compared on every replay. A changed payload is a
`planning_conflict`, not a retry.

The context's `fulfillment_mode` must equal the fulfillment's `delivery_mode`,
and the fulfillment's `fulfillment_type` is derived from it. Two diagnostics
watch both directions.

`orderContextUsage()` now counts reservations and fulfillments: a context
cannot be cleaned up while either points at it.
