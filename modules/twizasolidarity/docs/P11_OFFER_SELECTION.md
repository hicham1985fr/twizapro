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
