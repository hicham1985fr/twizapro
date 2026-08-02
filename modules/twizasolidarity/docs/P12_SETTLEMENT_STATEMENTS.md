# P12 — Settlement statements

One statement is what **one cooperative** is owed for **one period** in **one
currency**. That is enforced by `uq_ts_settlement_statement_scope`, not by
convention: without it two statements could each hold part of the same debt,
and whichever was paid first would look complete.

## Lifecycle

```
draft ──▶ calculated ──▶ under_review ──▶ approved ──▶ locked ──▶ archived
                              │              ▲
                              └──▶ disputed ─┘
```

| Status | Mutable | Approved | Accepts payment |
|---|---|---|---|
| `draft` | yes | no | no |
| `calculated` | yes | no | no |
| `under_review` | yes | no | no |
| `disputed` | yes | no | no |
| `approved` | **no** | yes | **yes** |
| `locked` | **no** | yes | **yes** |
| `cancelled` | no | no | no |
| `archived` | no | yes | no |

"Mutable" means adjustments may still be added. It stops at approval, because
after approval the figure has been agreed and a later adjustment would move an
agreed number (ADR-160).

## The stored figures

| Column | Meaning |
|---|---|
| `gross_amount` | sum of the line amounts |
| `adjustment_amount` | sum of the signed adjustments |
| `net_amount` | gross + adjustments |
| `eligible_quantity` | units settled |
| `line_count` | lines |
| `payment_status` | **derived** from payments against net |
| `payload_hash` | NULL until approval, then frozen |

All four totals are recomputed in SQL by `recomputeStatementTotals()` and
compared against an independent bcmath sum at approval. Two arithmetics that
disagree stop the approval rather than pick a winner.

## Approval

Inside one transaction, with the statement locked:

1. recompute the totals from the lines and adjustments that exist now;
2. sum them again independently in bcmath;
3. refuse on any disagreement (`gross_mismatch`, `adjustment_mismatch`);
4. compute the payload hash;
5. move the status and write the hash together.

There is no path that sets one without the other.

## Payload hash

SHA-256 over the statement's totals, its lines and its adjustments, in a stable
order. 64 lowercase hex characters.

It covers **no payment** — see [P12_PAYMENTS.md](P12_PAYMENTS.md) for why.

A stored hash that no longer matches the recomputed one is REPORTED as
`approved_statement_payload_mismatch` and is **never rewritten**. Rewriting it
would hide the change rather than report it, which is the opposite of what a
fingerprint is for.

## An approved statement when goods come back (P13)

It stays exactly as it was — approved, paid, whatever it is. A credit does not
reduce its gross, adjustments or net; does not change its payment status; and
does not rewrite its payload hash.

Verified live against a PAID statement: after a credit, the line was still
3 × 10 = 30, the statement still 30, still marked paid, and its frozen hash
unmoved.

The credit is directed at a DIFFERENT statement — the next open period's, or a
supplemental one. Directing it at the statement it reverses is refused as
`same_statement`.

See [P13_APPROVED_STATEMENT_BOUNDARY.md](P13_APPROVED_STATEMENT_BOUNDARY.md).
