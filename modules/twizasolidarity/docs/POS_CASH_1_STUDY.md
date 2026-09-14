# POS-CASH-1 — A cash model inside TWIZA: study

Module `twizasolidarity` 1.26.0 · schema 35 · 2026-09-13
**Nothing here is implemented.** This is a study, and it ends in five
decisions that are the owner's, not the code's.

---

## 0. The question, and why it is not the one it looks like

The counter was described in this project as recording *a handover, never a
payment*. `PosSaleService`'s own header says so:

> PAYMENT IS DELIBERATELY OUTSIDE. On the owner's instruction, this records a
> HANDOVER, never a payment. The module has no cash model, no drawer and no
> till reconciliation, and inventing one to make a screen feel complete would
> put a money claim in the ledger that nothing could verify.

**The database says something else, and this is the finding that reframes the
study.** Measured on the nine counter sales that exist:

| order | reference | payment | module | total_paid | total_paid_real | state |
|---|---|---|---|---|---|---|
| 5791 | OPPUGEQSZ | Vente au comptoir | ps_cashondelivery | 500.000000 | **500.000000** | 5 |
| 5789 | LOQCMJDTQ | Vente au comptoir | ps_cashondelivery | 1880.000000 | **1880.000000** | 5 |
| … | | | | | | |

Nine orders, nine rows in `order_payment`, every one asserting the full amount
was received. State 5 is «تم التسليم» with `paid = 1` and `logable = 1`.

The claim is made here, in `CounterCustomer`:

```php
$payment->validateOrder(
    (int) $cart->id,
    (int) \Configuration::get('PS_OS_DELIVERED'),
    (float) $cart->getOrderTotal(true, \Cart::BOTH),   // ← the amount PAID
    'Vente au comptoir', …
);
```

So the situation is not « TWIZA has no money claim ». It is:

> **TWIZA already makes a money claim on every counter sale, through
> PrestaShop's ordinary order machinery, and nothing in the module verifies
> it, reconciles it, or could tell you at the end of a day whether the cash in
> the drawer matches it.**

That is worse than either honest position. The decision is not *whether* to
have a money claim — there is one — but whether to own it.

---

## 1. What already exists that a cash model would build on

Three things, and they are the reason this is a smaller job than it looks.

### 1.1 The money arithmetic is already solved (P12)

`P12_FINANCIAL_ARITHMETIC.md` is not advice, it is enforced:

- every money figure is a **decimal string at scale 6**, computed with bcmath;
- **no float, no double, no `round()` on an amount**, asserted by tests over
  seven files;
- one spelling per amount, compared by identity rather than by value;
- an amount is always positive and the **type** carries the sign.

A cash model inherits all of that for free.

**One thing it does not inherit, and I first wrote this up as a defect it is
not.** The counter passes `(float) $cart->getOrderTotal(…)` to
`validateOrder()`. That looks like exactly the cast the standard forbids —
until you read the signature it is passed to:

```php
public function validateOrder($id_cart, $id_order_state, $amount_paid, …)
```

`$amount_paid` is a float by PrestaShop's own API. A decimal string cannot be
passed there, so the cast is **forced at the boundary**, not chosen by the
module. The tests that forbid float casts are scoped to the Reversal and
Settlement trees, and `src/Application/Pos/` was never in scope — correctly.

The real obligation is narrower and further in: whatever a cash model records
about a tender must be a scale-6 string in ITS OWN tables from the first line,
and must never be derived by reading the float back out of `orders`.

### 1.2 A money-in-motion table already exists, and is the right shape

`ts_settlement_payment` records money leaving TWIZA toward a cooperative:

```
amount decimal(20,6) · currency_iso · payment_method · payment_reference
paid_at · recorded_by_employee · notes_internal · operation_key · created_at
```

`recorded_by_employee` and `operation_key` are the two columns that make a
money row answerable and idempotent. A counter-cash row needs the same two and
almost nothing else new.

### 1.3 Settlement does **not** read the sale price

This is the most important structural fact in the study.
`ts_settlement_line` carries `unit_purchase_price` and `line_amount`, keyed to
the stock movement, the batch and the allocation. What a cooperative is owed
is computed from **what TWIZA agreed to pay them**, frozen on the batch — never
from what a customer handed over at a counter.

**So a cash model cannot disturb settlement.** The fear that modelling the till
would ripple into what cooperatives are paid is unfounded, and that removes
the single largest risk from this option.

---

## 2. What a full cash model actually requires

Seven pieces. They are not equally hard, and three of them are the whole job.

| # | Piece | Why it is needed | Difficulty |
|---|---|---|---|
| 1 | **Tender** — amount given, change due | The only way the drawer can ever be counted | small |
| 2 | **Payment method at the counter** — cash / card / mixed | A single « Vente au comptoir » cannot be reconciled against two different physical things | small |
| 3 | **Till session** — opened by a named employee with a float, closed with a count | The unit of reconciliation. Without it there is nothing to reconcile *to* | **large** |
| 4 | **Z report** — expected versus counted, with the difference named | The output of 3, and the reason 3 exists | medium |
| 5 | **Receipt** | A legal document in Morocco, and see §3 | medium |
| 6 | **Counter refund** | A return handed back across the same counter, with money out | **large** |
| 7 | **Discount on a line** | Changes the money claim, so it changes settlement's *independence* — see §4 | medium |

### The shape 3 would take

Modelled on what already works:

```
ts_till_session
  id_ts_sales_point · opened_by_employee · opened_at · opening_float
  closed_by_employee · closed_at · counted_amount · expected_amount
  difference · difference_reason · status · operation_key

ts_till_movement
  id_ts_till_session · id_order (nullable) · type (sale|refund|payin|payout)
  amount decimal(20,6) · tender_amount · change_amount · method
  recorded_by_employee · occurred_at · operation_key
```

Every counter sale would attach to an open session. **That is the rule that
makes the whole thing worth having, and it is also the rule that breaks the
counter the first time somebody forgets to open one.** See decision D-3.

---

## 3. What blocks a receipt, and it is not the code

Measured: **972 products, and every one of them resolves to tax rate
`0.000`.**

A receipt is a fiscal document. Printing one that states 0% VAT on 972
products is either correct or a serious misstatement, and which one depends on
a decision recorded as *deliberate but TEMPORARY* by the owner on 2026-09-08.

**A receipt cannot ship before the VAT question is answered.** This is the same
gate that holds SSP-7, and it is not a coincidence: both are the point where
the system stops describing goods and starts making claims about money to a
third party.

Pieces 1–4 and 6 are **not** blocked by it. Only 5 is.

---

## 4. The one place a cash model could damage something

§1.3 says settlement reads purchase price, not sale price, so the till cannot
disturb it. **Piece 7 — discounts — is where that stops being true**, and the
danger is subtle:

A discount does not change what the cooperative is owed, because that is the
purchase price. So a cashier discounting 30% reduces **TWIZA's margin only**,
to zero and then past it, and nothing in the system would object. Today that
cannot happen because there is no discount field.

If discounts are built, they need a floor rule — *never below the purchase
price frozen on the batch* — and that rule has to live in the domain, beside
`OfferSupplyEligibility`, not in the screen.

**Recommendation: build 1–4, defer 6, and do not build 7 until somebody has
decided what a cashier may give away.**

---

## 5. What this would cost, honestly

| Work | Estimate |
|---|---|
| Tender + method | small — one service, one form, existing arithmetic |
| Till session + movements + migration | the bulk of it — a new aggregate with an open/close state machine |
| Z report screen | medium |
| Integrity checks (open session with no movements, a sale with no session, a session closed twice, a difference with no reason) | medium, and non-optional |
| Receipt | blocked, see §3 |
| Counter refund | its own phase — it touches P13 returns |

The integrity checks are listed as non-optional on purpose. Every other money
surface in this module has them, and a till without them is a till whose
numbers nobody will trust the first time they disagree.

---

## 6. The five decisions

**D-1 · Does TWIZA own the money claim it is already making?**
Today `validateOrder()` asserts full payment on every counter sale and nothing
verifies it. Either own it (build this) or stop asserting it (book counter
sales in a state that is not `paid`, which changes nine existing orders and
every report that reads them).

**D-2 · Is the till session mandatory or advisory?**
Mandatory means a counter with no open session cannot sell — clean books, and
a shop that stops when somebody forgets. Advisory means sales attach to a
session when one exists, and the Z report says how many did not — reconciles
most days, honest about the rest. *Recommendation: advisory first, mandatory
once one showroom has run a month without unattached sales.*

**D-3 · Who may open and close a till?**
`sales_point:sell` now exists. Opening a session is a different act — it names
the person the drawer is counted against. *Recommendation: a fifth operation,
`sales_point:till`, granted separately on the same screen.*

**D-4 · Cash only, or card too?**
Card at the counter means a terminal, and a terminal means either a reference
typed by hand (cheap, unverifiable) or an integration (expensive, and out of
scope for a module that touches no gateway).

**D-5 · Discounts: yes, and with what floor?**
See §4. The safe answer is « not yet ».

---

## 7. What I would do first

**D-1, because every other question is downstream of it**, and because the
current position is the only one that is indefensible: nine orders assert that
money was received, and nothing in the module could tell you whether it was.

Owning the claim (build 1–4) and dropping it (book counter sales unpaid) are
both honest. Asserting it and not owning it is not.

**One correction I owe this document.** Its first draft opened §7 by calling
`(float) $cart->getOrderTotal(…)` a defect to fix before anything else. It is
not: `validateOrder()` declares `$amount_paid` as a float, so the cast is
forced at the boundary. Checking the signature took one command and removed a
recommendation that would have wasted a day. It is left recorded here because
the next person to read `CounterCustomer` beside `P12_FINANCIAL_ARITHMETIC.md`
will reach for the same wrong conclusion.

---

## 8. The decisions as taken — owner, 2026-09-13 and 2026-09-14

Recorded here rather than in a commit message, because a commit message is
read by whoever is looking at that commit and this has to be read by whoever
is looking at the till.

| | Question | Taken |
|---|---|---|
| **D-1** | Does TWIZA own the money claim? | **Yes.** Built: 1.27.0. |
| **D-2** | Session mandatory or advisory? | **Advisory**, with the uncounted sales listed on the Z report rather than hidden. `TillPolicy::sessionIsMandatory()` is the one line that reverses it. |
| **D-3** | Who may open and close a till? | Deferred in practice: `sales_point:till` exists as an operation, but `SalesPointAuthorization::permits()` returns one boolean per (employee, point), so a grant covers all five operations. Separating it is a change to the authorization MODEL, not a line. |
| **D-4** | Cash only, or card too? | **Cash, card, and mixed.** See below — it is the largest of the four. |
| **D-5** | Discounts, and with what floor? | **By authorization, no ceiling.** The responsibility is a name in the ledger rather than a number in a policy. |
| **Receipt** | What does it print while VAT is 0? | **The prices as charged, with the rate stated explicitly.** Not hidden, not omitted. |
| **Refund** | Money out of the drawer, or settled later? | **Settled later.** Stock returns at the counter; the money goes through P13. |

### What D-4 costs, and the modelling point inside it

« Mixed » is **not a payment method**. It is a count of tenders. A method is
what one tender *is* — cash, card — and a sale paid two ways has two tenders,
not a third kind of method. Modelling « mixed » as a method value would put a
word in the column that no single payment could ever be, and every report
reading that column would have to special-case it.

So: `ts_till_movement` stays ONE row per sale, carrying the sale's amount, and
`ts_till_tender` holds the parts beneath it.

### And what that does to the drawer

`TillPolicy::expectedAmount()` added the full amount of every sale to the
drawer, which was right while every sale was cash. It is wrong the moment a
card is accepted: that money never enters the drawer.

The general rule, which the cash-only case satisfies as a special case:

```
cash into the drawer  =  cash tendered  −  change given
```

A sale of 35 with 50 handed over and 15 back gives 35 — exactly what the old
rule computed. A sale of 100 paid 40 by card and 100 in cash gives 100 − 40 =
60, which is the truth and is what the old rule got wrong by 40.

`cash_amount` is stored on the movement, NULLABLE: null means the row predates
the distinction and was all cash, which is true of every movement written
before 1.29.0. Absent is not zero here either.

### And the one thing a card may not do

Give change. A card tender greater than the amount due is refused: the
terminal did not hand over more money than the sale, and a drawer that
believed it had would be short by the difference with no row explaining it.

---

## 9. All seven, built — 2026-09-14

§3 of this document said « a receipt cannot ship before the VAT question is
answered ». It was answered, and this section exists so that §3 is not read on
its own by somebody who then goes looking for a receipt that is already there.

| # | Piece | Where | Note |
|---|---|---|---|
| 1 | Tender | 1.27.0 | and generalised to several tenders in 1.29.0 |
| 2 | Payment method | 1.29.0 | cash, card, mixed — D-4 |
| 3 | Till session | 1.27.0 | advisory, D-2 |
| 4 | Z report | 1.28.0 | `AdminTsTill`, and it lists what no drawer counted |
| 5 | Receipt | `a7add709` | the prices as charged, with the rate stated |
| 6 | Counter return | `22285f3d` | a door into P13; no money at the counter |
| 7 | Discount | 1.30.0 | by authorization, no ceiling — D-5 |

### What §4 worried about, resolved

« A discount changes the money claim, so it changes settlement's independence
from the sale price. » IT DOES NOT, and the reason is structural rather than
lucky: `SettlementCalculationService` reads `unit_purchase_price` off the batch
snapshot, and no settlement path reads an order total, a catalogue price or a
cart rule. A counter may sell at a loss without the cooperative being paid one
dirham less. That is asserted in the suite now, not assumed.

### What is still open, and is not software

**D-3 — who may open a till, authorize a discount, or sell.** Six operations
are named and `permits()` returns ONE boolean per (employee, point), so a
grant covers all six. Separating them is a change to the authorization MODEL,
not a line, and nobody has yet said it is wanted.

**The VAT rate itself.** 972 products at 0%, deliberate and temporary since
2026-09-08. Receipts now print the rate that applied ON THE DAY, so the switch
is safe whenever it comes — old receipts keep saying 0% because that is what
was charged.

**`TillPolicy::sessionIsMandatory()`.** False. The Z report lists the counter
sales no drawer counted; when that list stays empty for a month at one
showroom, this becomes one line and a test.

**A sales point's legal name.** « Showroom TWIZA Marrakech (fixture) » is now
printed on documents customers walk out with.
