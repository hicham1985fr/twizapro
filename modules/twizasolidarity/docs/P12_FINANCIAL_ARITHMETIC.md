# P12 — Financial arithmetic

## Decimal strings, always

Every money figure is a decimal string at **scale 6**, computed with bcmath and
stored in `DECIMAL(20,6)`.

No float. No double. No `round()` on an amount. Not because floats are
inaccurate in an abstract way, but because a float error does not produce a
wrong row — it produces a row that is wrong by a centime, *sometimes*, and
nobody finds it until a cooperative does its own arithmetic and gets a
different answer (ADR-159).

```
3 × 0.1        = 0.300000     exactly
1000 × 0.1     = 100.000000   exactly
3 × 6.999999   = 20.999997    exactly
3 × 0.000001   = 0.000003     the sixth decimal survives
```

## Why six decimals

A dirham has two. A unit price does not. A cooperative selling at 0.166667 per
unit is not selling at 0.17, and three thousand units of that difference is
real money.

## Rounding

Exists only for **display**: `forDisplay()`, ROUND_HALF_UP, two decimals. It
never round-trips into storage. Nothing computed from a rounded figure is ever
written back.

## One spelling per amount

`normalise()` pads numeric input to full scale. "20", "20.0" and "20.000000"
are the same money, and until P12.5 they were three different strings.

That mattered in exactly two places, and both are places this phase compares
amounts by IDENTITY rather than by value:

- the **payment idempotency key**, a SHA-256 of the amount and reference — one
  payment spelled two ways produced two keys and therefore two payment rows;
- the **approved payload hash** — one statement whose figures arrived spelled
  differently produced two fingerprints.

Non-numeric input is returned trimmed rather than forced to `0.000000`.
Turning unreadable input into a confident zero would hide it (ADR-171).

## Signs

An adjustment amount is always positive; the **type** carries the sign. A
negative amount on a credit would silently become a debit, and the row would
still read "credit" to anyone scanning the table (ADR-163).

`remaining()` never returns a negative. What is left to pay is zero or more;
"minus four dirhams remaining" is not a thing an operator should ever read.

## Enforcement

- a source scan in the production diagnostics (`settlement_float_arithmetic`);
- tests over seven files asserting no float cast and no float rounding;
- a mutation replacing `bcmul` with float multiplication, which is caught.

## Credit arithmetic (P13)

A credit amount is `quantity × the original line's unit price`, computed by
`SettlementPolicy::lineAmount` — the same bcmath path as the line itself, at
scale 6.

No float on the reverse path either: no `(float)`, no `floatval(`, no
`round()` on an amount, across every file in `src/Domain/Reversal/`,
`src/Application/Reversal/` and the reversal repository. A source scan in the
production diagnostics (`reversal_float_arithmetic`) enforces it.

`ROUND(quantity * unit_purchase_price, 6) <> ROUND(amount, 6)` is a diagnostic
in its own right, so a credit that disagrees with its own arithmetic is found
rather than paid.
