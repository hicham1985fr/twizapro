# P11 — Approval

## 1. Approval is human

`approve(int $idRequest, int $idEmployee, ...)` requires an employee id and
refuses without one. No policy calculation calls it, no schedule calls it, and
nothing derives an approval from a suggestion.

A policy can say *"you are low"*. Only a person can commit TWIZA to asking a
cooperative to make something (ADR-144).

A diagnostic fires on any approved request with no approving employee — an
approval with nobody's name on it means something approved itself.

## 2. Sequence

1. Lock the request.
2. Lock the lines, ascending.
3. For each line: an offer is required.
4. **Revalidate** the offer and its cooperative — eligibility can lapse.
5. **Recompute** the current need, not the snapshot.
6. Refuse if every line is already covered, unless overridden with a reason.
7. Freeze offer, price, currency, supply mode and preparation range.
8. Transition to approved, recording who and when.
9. Commit.

## 3. The need is recomputed, never trusted

The shelf may have been restocked since the draft was raised, and approving on
a stale snapshot would order goods nobody needs.

If **every** line is covered, approval is refused with `need_already_met` and
`override_available => true`. An override requires a written reason, which is
appended to the request's notes. The Back Office surfaces this as a warning
rather than applying it silently.

## 4. The terms are frozen

| Frozen at approval |
|---|
| `quoted_purchase_price` |
| `quoted_currency_iso` |
| `quoted_supply_mode` |
| `quoted_preparation_days_min` |
| `quoted_preparation_days_max` |

When the cooperative later raises its price, the approved request keeps saying
what was agreed. *"What did we agree"* and *"what does the offer say today"* are
different questions, and only the first one settles a dispute (ADR-147).

**A frozen price is not an amount owed.** Nothing here is a settlement, an
invoice or a payment. That is P12's, and P12 does not exist.

A diagnostic reports where a quote and a current offer differ — not as an
error, but so an operator can see it.

## Two kinds of approval

A **replenishment** approval commits TWIZA to asking for goods. A **settlement**
approval agrees what TWIZA owes for goods that already left. They share a shape
— an employee from the session, one transaction, a status that only moves
forward — and nothing else.

Settlement approval additionally verifies its arithmetic **twice**, in SQL and
in bcmath, and refuses on any disagreement rather than picking a winner. It
then freezes a payload hash, after which the statement takes no adjustment and
no line (ADR-160).

A period is approved only when every statement in it is (ADR-170), and
approving the period approves no statement itself.
