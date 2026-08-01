# P12 — Adjustments

An adjustment is how a settlement is corrected without anything being
overwritten.

## Types

| Type | Sign | Meaning |
|---|---|---|
| `credit` | + | TWIZA owes more |
| `debit` | − | TWIZA owes less |
| `manual_correction` | + | a correction that increases the amount |
| `commercial_dispute` | − | withheld pending a dispute |
| `rounding_adjustment` | + | a rounding difference agreed with the cooperative |

The amount is **always positive**. The type carries the sign (ADR-163).

## Append-only

There is no update and no delete. `ts_settlement_adjustment` has no
`updated_at` and no `updated_by`, because there is no update. The repository
has no `updateAdjustment` and no `deleteAdjustment`.

A wrong adjustment is answered by another adjustment. The trail shows what was
thought at each point, which is what an audit needs; an edited row shows only
what somebody last thought.

## Required

- a **type** from the declared list;
- a **positive amount**;
- a **reason code** — an empty one is refused;
- an **employee**, from the session, never from a form field.

`reason_note` is free text and optional.

## Blocked after approval

`addAdjustment()` refuses with `statement_frozen` on any statement that is not
mutable. Approved, locked and archived statements are not mutable.

Once approved, the figure has been agreed, and a later adjustment would move an
agreed number (ADR-160). If a correction is genuinely needed after approval,
that is a conversation somebody has to have — not something a form does.

## Effect on the totals

The statement's `adjustment_amount` is recomputed in SQL from the adjustment
rows, and `net_amount` becomes `gross + adjustments`. `gross_amount` never
moves: it is what the sales came to, and no adjustment changes what was sold.
