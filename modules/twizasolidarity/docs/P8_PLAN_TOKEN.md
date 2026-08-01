# P8 — The plan token

Module `twizasolidarity` 0.8.0 · schema 7 · 2026-08-01

---

## 1. What it is

Thirty-two random bytes, rendered as sixty-four hex characters. Nothing else.

## 2. What it deliberately is not

Not an encoded product id. Not a signed JSON blob. Not a timestamp. Not a cart
id, an order id, or anything derived from one.

A token that **encodes** something can be decoded, and a token that can be
decoded invites someone to edit it and re-present it. Here there is nothing to
edit: the plan lives on the server and the token only names it (ADR-104).

The prohibition is checked, not merely stated — a test scans `PlanToken.php`
for `json_encode`, `base64_encode`, `serialize`, `id_product` and `id_cart`.

## 3. Only the hash is stored

Exactly as a password would be:

```
   client holds   ──►  a1b2c3…  (plaintext, 64 hex chars, in the cookie)
   database holds ──►  sha256(a1b2c3…)  (context_token_hash CHAR(64))
```

A database dump, a slow-query log or a support screenshot therefore reveals
nothing that could be replayed. The one copy of the plaintext lives in the
customer's browser for the few minutes between quote and submission.

`CartContextRepository` takes a **hash** in every method that looks a context
up. That is not a stylistic preference: it keeps the plaintext out of a
slow-query log, out of a stack trace, and out of anything a `var_dump` in that
layer could ever print.

## 4. Entropy

`ENTROPY_BYTES = 32` — 256 bits. The contract asks for at least 128; doubling
it costs 32 bytes of cookie and removes any argument about birthday bounds on
the hash column.

`random_bytes()` throws when it cannot produce cryptographically secure output,
and that exception is deliberately **not caught**. A weak token is worse than
no token, because it would look like it worked.

## 5. Lifetime

| Channel | Lifetime |
|---|---|
| `online_web` | 30 minutes |
| `kiosk`, `assisted_kiosk` | 10 minutes |

A kiosk stands in a public place; its quotes must not linger after the customer
walks away.

**A missing expiry counts as expired.** A context with no recorded lifetime is
a defect, and the safe reading of a defect is "do not honour this" — never
"honour it forever".

## 6. Single logical use

Enforced in three places, and only the third is load-bearing:

1. the context status machine — `consumed` has no successors;
2. the service — it checks `consumed_at` under a lock;
3. **the database** — `uq_ts_order_context_context`.

The first two can race. The third cannot.

## 7. Comparison

`hash_equals()` throughout, for both the token hash and the payload hash.
Lookup is by indexed equality on the hash column, so this is belt and braces —
but there is no reason to reach for the version that leaks timing when
comparing a value derived from a secret.

## 8. Fingerprints

Twelve hex characters **of the hash** — never of the plaintext.

Enough to match a row against a log line by eye; far too little to reverse; safe
to put on a Back Office screen or in a support ticket (ADR-109).

Diagnostic 38 fails if anything longer than sixteen characters ever appears in
the fingerprint column, which is the mechanical way of catching a whole hash
being stored where a fingerprint belongs.

## 9. Where it travels

See [P8_QUICKORDER_CONTRACT.md](P8_QUICKORDER_CONTRACT.md). Briefly: the POST
field `ts_plan_token` is read first and takes precedence; failing that, the
PrestaShop cookie. Never a URL.

---

## Amended by P8.5 — where it travels

§9 said the POST field was read first and that nothing posted it. Something does
now.

`quickorder` 1.4.2 provides a generic extension point; TWIZA's contract block
listens and appends `ts_plan_token` to the request that creates the order. The
cookie remains only as a deprecated fallback, and every attachment records which
transport it used (ADR-112, ADR-113).

**Each tab holds its own token**, in that tab's own hidden input and closure. The
DOM copy is blanked as soon as it is read: it has served its purpose by then,
and a token sitting in the page is one more place for an extension or a
screenshot to find it.

Never `localStorage`, never `sessionStorage`, never a URL, never a log.
