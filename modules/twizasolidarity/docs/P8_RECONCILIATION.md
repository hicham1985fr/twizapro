# P8 — Reconciliation

Module `twizasolidarity` 0.8.0 · schema 7 · 2026-08-01

---

## 1. It reports. It does not repair.

`OrderContextReconciliationService` is entirely read-only. Every method is a
`SELECT`.

It allocates no stock, writes no `sale_out`, changes no product quantity,
deletes no order and merges no duplicates — and a test scans the file to keep it
that way.

Its own report says so: `is_read_only: true`, `repairs_performed: 0`.

## 2. Why there is no automatic retry

The tempting feature is obvious. An order arrived without a token; there is one
unconsumed context for the same product, from the same minute; bind them.

**It would work most of the time.** The times it did not, it would bind a
customer's order to a stranger's quote — silently — and the error would surface
weeks later when somebody read a report, if at all.

The brief permits an idempotent retry only under four conditions: exact order
line match, exact cart match, context not consumed elsewhere, and *no
ambiguity*. The first three are checkable. The fourth is the problem: with no
token, "this is the right context" is a **guess** dressed as a lookup, and the
evidence for it (same product, same minute) is exactly the evidence that would
also be true for the wrong customer during a busy hour.

So P8 ships the diagnostic-only implementation the brief explicitly allows
(ADR-110).

## 3. What `candidatesFor()` returns

```php
[
  'id_order'             => 4711,
  'already_attached'     => false,
  'candidates'           => [ …every context matching the line EXACTLY… ],
  'unambiguous'          => false,
  'recommended'          => null,
  'reason'               => '3 contexts match equally well; refusing to choose.',
  'auto_repair_available' => false,
]
```

- **Exactly one** exact match → `unambiguous: true`, and `recommended` is a
  recommendation a person can act on.
- **Two or more** → reported as two or more. Never picked between.
- **Zero** → said plainly.

`auto_repair_available` is `false` **even when the answer is unambiguous**. A
recommendation is for a person to act on; acting is a separate, permissioned,
POSTed and logged operation that this phase does not implement.

## 4. What is not a candidate

- anything already consumed;
- anything expired;
- anything whose quantity differs — a near-match is **not** a candidate;
- anything belonging to a multi-line order (reconciling one would mean deciding
  which line the plan belongs to, which is a decision, not a lookup).

Nothing anywhere matches on a time window, a phone number or a customer detail.
Tests assert the absence of all three.

## 5. The torn-attachment states

`report()` covers, in one pass:

| Finding | Meaning |
|---|---|
| `consumed_without_binding` | The context believes it was spent but no order claims it. It will refuse any future order. |
| `bound_without_consumption` | The more dangerous half — the context still looks live, so a second order could try to take it. |
| `stale_submitted` | Submitted long ago, never resolved. Mostly customers who changed their mind. |
| `orphan_plans` | A plan whose context is gone. |
| `contexts_without_plan` | A context that never got its line. |

The transaction around attachment should make the first two impossible. A
non-zero count is therefore a **real** finding, not routine noise — which is
precisely why they are worth counting.

## 6. If a repair is ever needed

Do it by hand, with the report open, having read the order. Any future
automated repair must be explicit, permissioned, POSTed and logged — and must
still refuse the ambiguous case, because ambiguity does not become safer by
being handled automatically.

---

## Amended by P8.5 — fewer things left to reconcile

Reconciliation is unchanged: still read-only, still refusing to guess (ADR-110).

What changed is how much there is to reconcile. Two of its findings become
rarer by construction:

- **Ambiguous candidates.** Under the cookie, a second tab's quote could leave
  an order attachable only by inference. With the token in the submission,
  an order that carries one is bound to *its own* plan.
- **Unattached orders on a contract page.** A spent or expired token is now
  refused before `validateOrder()`, so it never becomes an order for anybody to
  reconcile (ADR-115).

The torn-attachment findings are untouched, and so is the refusal to act on an
ambiguous match. Being rarer is not the same as being impossible.
