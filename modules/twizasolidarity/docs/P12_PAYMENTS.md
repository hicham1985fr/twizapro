# P12 — Payments

## Recording is not paying

TWIZA records that somebody paid. **It does not pay.**

There is no bank API, no payment gateway, no account number, no IBAN, no BIC,
no sort code, no card field, no token, no credential — not in the module, not
in the schema, not on the screen. An employee observed a transfer happening
somewhere else and wrote down its reference (ADR-161).

Every result carries `money_moved => false` and
`bank_operation_executed => false`, so a caller can assert it rather than trust
a comment.

The Back Office says so in a banner on **every** state, again above the payment
table, and once more as a warning **after** a successful recording — because a
green "Payment recorded" is precisely where somebody would assume a transfer
had left the bank (ADR-167).

## Methods

| Method | Label shown |
|---|---|
| `bank_transfer_external` | Bank transfer made outside TWIZA |
| `cash` | Cash handed over |
| `cheque` | Cheque given |
| `offset_against_balance` | Offset against an existing balance |

Each label says where the money actually moved. "Bank transfer" on its own is
exactly the phrase that would let somebody believe TWIZA had made one.

## Only against an approved statement

`acceptsPayment()` is true for `approved` and `locked` only. Paying against an
unapproved statement would pay a figure nobody agreed.

## Idempotency

The operation key is derived from the **statement, the amount and the
reference** — never from the clock.

A double-clicked button records one payment. A genuinely second payment of the
same amount needs a different reference, which is how a bank statement
distinguishes them too.

The amount is normalised before it is keyed, so "20" and "20.000000" are one
payment (ADR-171). `uq_ts_settlement_payment_operation` enforces it in the
database as well.

## Overpayment is refused

Recording more than the net is **refused**, not warned about. An overpayment
would make a cooperative appear to owe TWIZA money, and no workflow in this
module can resolve that. The refusal reports the net, the total paid and what
remains.

## Status is derived

| Condition | Status |
|---|---|
| net is zero | `not_applicable` |
| nothing recorded | `unpaid` |
| some recorded, less than net | `partially_paid` |
| recorded equals net | `paid` |

`payment_status` is **computed**, never assigned. A settable status would let a
statement be marked paid with nothing recorded against it, and the cooperative
would have no way to show otherwise.

One micro-dirham short is `partially_paid`, not `paid`.

## Payments do not change the obligation

The approved payload hash covers the statement's totals, its lines and its
adjustments — **not** its payments.

The obligation is frozen at approval: this is what TWIZA owes. A payment
answers that obligation; it does not change what was owed. If payments were in
the payload, the fingerprint of an agreed figure would move every time somebody
paid part of it, and "has this changed since we agreed?" would become
unanswerable (ADR-162).

## Payments are never rewritten by a reversal (P13)

A credit does not remove or alter a payment record, and does not change a
statement's payment status.

The reason is the same one that keeps payments out of the approved payload: the
payment record says a specific figure was paid, and reducing that figure
afterwards makes the record disagree with what it paid. Neither number could
then be trusted, and the cooperative's arithmetic would stop matching TWIZA's.

An approved credit against a paid statement leaves a credit due FROM the
cooperative, directed at a future payable statement. V1 does not net it
automatically — somebody chooses the statement, with their employee id on the
choice.
