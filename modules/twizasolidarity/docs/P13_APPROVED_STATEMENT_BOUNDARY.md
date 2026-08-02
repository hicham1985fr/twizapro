# P13 — The approved-statement boundary

An approved settlement statement is immutable (ADR-160). P13 does not weaken
that by one row.

## What a credit does NOT do

- It does not reduce the statement's gross, adjustments or net.
- It does not touch the settlement line it credits.
- It does not change the payment status.
- It does not rewrite the payload hash.
- It does not remove or alter a payment record.

Verified live against a **paid** statement: after a credit of 1 × 10, the line
was still 3 × 10 = 30, the statement was still 30, still marked paid, and its
frozen payload hash had not moved.

## Where the credit goes instead

`directToStatement()` attaches the approved credit to a **different**
statement — the next open period's, or a supplemental one.

Directing it at the statement it reverses is refused as `same_statement`. That
would be editing that statement by another name, and a diagnostic
(`settlement_reversal_settles_on_own_statement`) watches for it happening
anyway.

## Why a paid statement is never reduced

The payment record says a specific figure was paid. Reducing the figure
afterwards makes the payment record disagree with what it paid, and neither
number can then be trusted. The cooperative's own arithmetic would stop
matching TWIZA's, which is the situation the whole settlement design exists to
prevent.

## The balance that results

An approved credit against a paid statement leaves a **credit due from the
cooperative** — money TWIZA has already paid for goods that came back. V1
records that obligation and directs it at a future payable statement, where it
offsets what is owed next.

**V1 does not net it automatically.** Somebody chooses the statement, and the
choice is recorded with their employee id.

## The reconciliation finding

`paid_statement_reversed_without_downstream_treatment` reports an approved
credit against a paid statement that has not been directed anywhere. It offers
**no repair** — directing a credit is a financial decision, and the obvious
automatic answer (reduce the paid statement) is precisely the thing this
document forbids.
