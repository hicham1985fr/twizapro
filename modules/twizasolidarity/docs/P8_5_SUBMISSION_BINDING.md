# P8.5 — Binding the plan to the submission

Module `twizasolidarity` 0.8.1 · schema 8 · `quickorder` 1.4.2 · 2026-08-01

---

## 1. What was wrong

P8 bound the plan to the **browser**, through a cookie. Reproduced before
anything was changed:

```
  tab A quotes qty 2   → cookie holds A
  tab B quotes qty 5   → cookie holds B; A's token is GONE
  tab A submits qty 2  → the cookie hands over B's token
                       → REFUSED as quantity_mismatch
```

An honest order, from a customer who did nothing wrong, rejected because a
second tab spoke over the first.

The cookie was never a design preference. quickorder 1.4.1 built its `FormData`
field by field and never serialised the page, so a hidden input could not be
sent — the cookie was the only channel available.

## 2. The three root causes, each proven

| Claim | How it was shown |
|---|---|
| A hidden input is never transmitted | The submit handler's `append()` list extracted from source: ten fields, none of them ours, and **no** construction of a `FormData` from a DOM node. |
| A second quote overwrites the cookie | Two quotes, then read the cookie: only the second token remains. |
| The first tab's order is then refused | Simulated order for tab A's quantity; attachment refused as `quantity_mismatch`. |

The detector for the first claim was deliberately narrowed after a first pass
reported a false positive: `new FormData()` with **no argument** is an empty
container, and `querySelectorAll` used for variant syncing is not a request
body. A loose match on either would have made the whole finding untrustworthy.

## 3. The fix

`quickorder` 1.4.2 dispatches a generic event immediately before its request;
TWIZA listens and adds `ts_plan_token`. See
[P8_5_QUICKORDER_EXTENSION.md](P8_5_QUICKORDER_EXTENSION.md).

```
  one submission  →  one ts_plan_token  →  one immutable CartContext
```

The token is in the POST body of the exact request that creates the order. A
tab cannot be spoken over by another tab, because nothing is shared.

## 4. Precedence

| Order | Source | Transport recorded |
|---|---|---|
| 1 | `Tools::getValue('ts_plan_token')` | `post` |
| 2 | the PrestaShop cookie | `legacy_cookie` |
| 3 | nothing | `none` |

**The POST always wins.** When both are present and name different contexts,
the POST is used, the disagreement is recorded as `cookie_post_mismatch`, and
the cookie is cleared.

That code is classified **benign**. The submission carried the right token and
the order attached; it is evidence about a lingering cookie, not a refusal.
Counting it as a failure would make the failure count rise every time a stale
cookie hung around.

## 5. Why the transport is a column

`token_transport` is typed and indexed on `ts_order_context` and
`ts_order_context_failure` (schema 8).

Retiring the fallback means answering "is anything still using it?" — and that
is a query, not a grep. A free-text note would have made it a grep.

The migration **back-fills** existing bindings to `legacy_cookie` rather than
letting the `post` default apply. A retirement metric that is wrong in the
reassuring direction is worse than no metric at all.

## 6. What is still true

- **The cookie still works.** A page cached before this deploy, or any caller
  that has not migrated, keeps attaching. It is never preferred, always
  counted, and marked deprecated (ADR-113).
- **A context is still consumed at most once**, enforced by the same two unique
  keys and the same `FOR UPDATE` lock.
- **The order still survives every failure.** Nothing in the attachment path
  can abort an order that already exists (ADR-106).
- **Nothing is reserved.** A plan bound to a submission is still not a hold on
  stock (ADR-102).

## 7. Related

[P8_5_QUICKORDER_EXTENSION.md](P8_5_QUICKORDER_EXTENSION.md) ·
[P8_5_MULTI_TAB_CONTRACT.md](P8_5_MULTI_TAB_CONTRACT.md) ·
[P8_5_VERIFICATION_HARNESS.md](P8_5_VERIFICATION_HARNESS.md)

---

## What P9 does with the binding

The pre-validation hook that P8.5 added now also **reserves**. The token proves
which plan the submission belongs to; the reservation holds the stock that plan
described.

ADR-117 warned that reservation must never rely on browser-session token state.
It does not: the reservation is keyed on the **context**, taken under a lock,
and released on an expiry the server owns. The token identifies a submission; it
never keeps stock alive.
