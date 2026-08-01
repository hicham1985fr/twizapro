# P8 — The failure matrix

Module `twizasolidarity` 0.8.0 · schema 7 · 2026-08-01

---

## 1. The governing rule

**By the time attachment runs, the customer's order exists.**

`actionValidateOrder` fires from *inside* `PaymentModule::validateOrder()`,
after the order row has been written and while PrestaShop is still finishing it.

An exception thrown there does not "fail the attachment". It tears through the
middle of order creation for an order the customer has already placed.

So every path below ends in the same place: **the order stands**, TWIZA records
that it could not attach, and a diagnostic says so. An unattached order is a
nuisance. An order destroyed by our bookkeeping would be a disaster (ADR-106).

The hook body is wrapped whole, and even the error logging is allowed to fail.

## 2. The twenty states

| # | State | Code | Detected | Order survives |
|---|---|---|---|---|
| 1 | Quote created, never submitted | — | diag 15 (`submitted_never_attached`), diag 6 (`expired_but_active`) | n/a |
| 2 | Quote expired | `token_expired` | at attachment; diag 6 | ✅ |
| 3 | Token missing | `token_missing` | at attachment (**benign**) | ✅ |
| 4 | Token malformed | `token_malformed` | at attachment | ✅ |
| 5 | Token unknown | `token_unknown` | at attachment | ✅ |
| 6 | Payload changed after quoting | `payload_hash_mismatch` | at attachment; diag 34 | ✅ |
| 7 | Token reused | `duplicate_order_unattached` | at attachment; diag 36 | ✅ |
| 8 | Cart mismatch | `cart_mismatch` | at attachment; diag 13 | ✅ |
| 9 | Product mismatch | `product_mismatch` | at attachment; diag 30 | ✅ |
| 10 | Combination mismatch | `combination_mismatch` | at attachment; diag 31 | ✅ |
| 11 | Quantity mismatch | `quantity_mismatch` | at attachment; diag 32 | ✅ |
| 12 | Attachment succeeds | `none` | `ts_order_context` row | ✅ |
| 13 | Attachment fails | the code above | `ts_order_context_failure` row | ✅ |
| 14 | The hook itself throws | `unexpected_error` | caught, logged, recorded | ✅ |
| 15 | Duplicate order, double submission | `duplicate_order_unattached` | §5 below | ✅ (both) |
| 16 | PHP dies after the order, before attachment | — | diag 7 / diag 8 | ✅ |
| 17 | Context consumed, no OrderContext | — | diag 7 | ✅ |
| 18 | OrderContext exists, context not consumed | — | diag 8 | ✅ |
| 19 | `validateOrder()` fails before the order exists | — | no context consumed; it expires | n/a |
| 20 | Customer/cart/address created but no order | — | no context consumed; it expires | n/a |

States 19 and 20 need no special handling by design: if no order was created,
nothing consumed the context, and it expires on its own schedule.

## 3. Benign is not the same as fine

`token_missing` and `none` are classified **benign**.

Almost every order on this shop today is placed by someone who never saw a TWIZA
quote — the quote path is opt-in and off by default. Counting those alongside
real refusals would bury every genuine signal under ordinary business.

Diagnostic 37 counts only the non-benign codes.

## 4. Three token findings, deliberately distinct

`token_missing`, `token_malformed` and `token_unknown` are three different
facts:

- **missing** — ordinary business, or a channel that is not wired up;
- **malformed** — a broken client, or something tampering with the field;
- **unknown** — an expired-and-purged context, or a forged token.

Collapsing them into "bad token" would make the matrix useless exactly when
somebody needed it.

## 5. The double-submission limitation

**P8 protects the TWIZA context. It does not fix quickorder's order creation.**

`quickorder` 1.4.1 has no idempotency key and no in-flight guard. Two rapid
POSTs can still create **two real PrestaShop orders**, both of which will be
prepared and delivered unless somebody notices.

What P8 guarantees:

- exactly **one** of them gets the context;
- the second is recorded as `duplicate_order_unattached`, with the first
  order's id in the detail;
- the context is **never** attached to both.

What P8 does not do: prevent the second order. That needs an idempotency key in
`quickorder` itself, which is a separate, separately-approved change.

This is written down rather than hidden because somebody will eventually find
two orders and need to know whether TWIZA caused them. It did not, and it says
so.

## 6. Where to look

- Back Office → Stock ledger → **Cart and order contexts**, and its
  *Attachment failures* table.
- The diagnostics screen — 45 context checks, zero is healthy for all of them.
- `OrderContextReconciliationService::report()` for the torn-attachment states
  (17 and 18) in one pass.

---

## Amended by P8.5 — two new codes, and one state removed

### Two new codes

| Code | Meaning | Benign? |
|---|---|---|
| `cookie_post_mismatch` | POST and cookie named different contexts; the POST was used and the order attached | **yes** — evidence about a stale cookie, not a refusal |
| `contract_token_required` | A page that declared `ts_contract_required` submitted without a token | no — TWIZA rendered that page and issued a token |

An ordinary tokenless order stays `token_missing` and stays benign. The
distinction is the whole point: legacy traffic is not a fault, and a contract
page failing its own contract is.

### State 15 is no longer only detectable

§5 said P8 could not prevent a double submission's second order — only diagnose
it. With `actionQuickOrderBeforeValidateOrder`, a submission carrying an
already-consumed token is refused **before** `validateOrder()`, on a
contract-required entry point.

Two caveats, stated plainly:

- **Legacy entry points are unchanged.** Without the marker TWIZA refuses
  nothing, so two orders are still possible there.
- **It is not general idempotency.** Two *deliberate* submissions with two
  different valid plans are two legitimate orders, and always were.

---

## P9 additions

| State | Outcome |
|---|---|
| Not enough free stock at submission | refused **before** the order — `insufficient_free_stock` |
| Availability changed since the quote | refused before the order — `availability_changed` |
| Order created, attachment failed | reservation released at once, order untouched |
| Order created, attachment succeeded | reservation confirmed, still holding |
| Reservation expired before confirmation | confirmation refused; nothing was held |
| A different order tries to confirm | `order_context_conflict` |

The first two are new **preventions**, not new failures: the customer is told
before an order exists (ADR-121).

## P10 — planning failures after the order exists

`actionValidateOrder` fires after the order row exists, so nothing here may
throw. A planning failure is logged as `fulfillment_planning_failed` and the
order continues.

| Failure | The order | The reservation | The stock |
|---|---|---|---|
| `reservation_missing` | untouched | — | untouched |
| `reservation_not_confirmed` | untouched | unchanged | untouched |
| `order_line_mismatch` | untouched | still confirmed | still held |
| `allocation_sum_mismatch` | untouched | still confirmed | still held |
| `planning_conflict` | untouched | still confirmed | still held |
| any exception | untouched | still confirmed | still held |

In every row the stock is still held by the confirmed reservation, so nothing
has been given away and reconciliation can retry safely (ADR-136).
