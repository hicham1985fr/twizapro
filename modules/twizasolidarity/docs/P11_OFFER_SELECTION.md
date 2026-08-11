# P11 — Offer selection

`OFFER_SELECTION_POLICY_V1`

## 1. It recommends. A person chooses.

The service returns a ranked list with an explanation per rank. It **attaches
nothing** to a request and writes nothing at all. Nothing downstream treats
rank 1 as a decision, and the result says so in two fields:

```php
'is_decision' => false,
'requires_employee_confirmation' => true,
```

Choosing a cooperative is choosing whose work gets bought, and that is not
arithmetic (ADR-145).

## 2. Ranking

1. exact combination offer
2. product-level offer only as an explicit, **flagged** fallback
3. shortest **maximum** preparation delay
4. shortest minimum preparation delay
5. lowest purchase price
6. oldest offer
7. lowest offer id

Only approved, eligible, active offers from approved, verified, active
cooperatives are candidates at all.

### Price is fourth

A replenishment exists because a shelf is empty, and the cheapest jar that
arrives in three weeks does not fill it. Ranking by price first would also,
quietly, become the cheapest-cooperative-always rule — and no fairness policy
has been decided yet (that is P17).

### The maximum before the minimum

The worst case is what a shelf actually waits for; the best case is a hope.

### The exact combination first

A product-level offer for a 500g jar might be a 1kg jar. Ordering the wrong
size is worse than ordering slowly, so an exact match outranks even a much
faster fallback — and the fallback is flagged when it is used.

## 3. Total comparator

Every tie is broken, and the last tie-break is a primary key, so no two
distinct offers compare equal. `usort` is not stable in PHP; an unstable
"explanation" would differ on every page load.

## 4. No fairness scoring

Nothing balances work between cooperatives. A scoring function invented in a
supply phase would become the policy.

## 5. Eligibility is revalidated at approval

Not trusted from the draft. It can lapse between a draft being prepared and
somebody approving it (ADR-147).

## Both eligibility reads are one function now (SSP-3A, 2026-08-11)

`eligibleOffers()` and `validateSelection()` each carried their own copy of the
conditions, and **neither looked at `product.active`**. Both now call
`OfferSupplyEligibility` — `filter()` when selecting, `decide()` when
revalidating at approval.

§5 above is why the second one matters and why SSP-3A refused to fix only the
listing readers: eligibility is revalidated at approval precisely because it can
lapse between a draft being prepared and somebody approving it (ADR-147), and a
product being switched off is one of the ways it lapses. Fixing selection alone
would have left a request approvable against an offer selection had already
begun refusing.

The reason codes callers already receive — `offer_not_eligible` and
`cooperative_not_eligible` — are **mapped** from the new reasons, not replaced.
`product_inactive` and `product_missing` surface under their own names, because
nothing was reporting them before. See
[SSP3A_ELIGIBILITY.md](SSP3A_ELIGIBILITY.md) and ADR-212.
