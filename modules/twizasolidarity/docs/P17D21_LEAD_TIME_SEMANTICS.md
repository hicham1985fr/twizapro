# P17-D2.1 — Offer lead-time nullability & semantic repair

**Status:** accepted · **Contract:** `p17d21-offer-lead-time-1.0.0`
**Schema:** 28 → **29** · **Module:** 1.18.0 → **1.19.0**

---

## 1. The defect

`preparation_days_min` / `preparation_days_max` were `NOT NULL DEFAULT 0`, and
every write path reached them through `max(0, (int) ($x ?? 0))`. Since
`(int) '' === 0` in PHP, a blank form field was stored **identically** to an
explicit same-day promise.

P17-D2 captured the pair faithfully onto each assignment and still could not say
which of the two it had captured, so it refused to read `0–0` as a capability.
Correct — and it made a real fact unavailable.

## 2. What the trace found

| Question | Answer (measured) |
|---|---|
| How many tables carry the pair? | **Three** — offer, offer *revision*, product *proposal* |
| Does eligibility use lead time? | **No.** `OfferSupplyEligibility::requiredFields()` names eight fields; neither is among them |
| Does anything **rank** by lead time? | **Yes** — `OfferSelectionPolicy` (P11 replenishment), pre-existing |
| Could the operator leave it blank? | No — the BO form pre-filled `0` and `|intval` rendered NULL as `0` |
| Write paths coercing absence → 0 | **10 sites** across 4 repositories |
| Read paths coercing NULL → 0 | **5 sites** across 3 services |
| Is zero a legitimate business value? | **Yes** — made-to-order must declare ≥ 1 day; everything else may declare none |

The revision and proposal tables matter because a proposal becomes a revision
becomes an offer: repairing only the offer would have left `NOT NULL DEFAULT 0`
upstream, and the first approval would write a zero straight back.

## 3. The contract

```
NULL / NULL   nothing was declared        (not a promise of speed)
0    / 0      explicitly same day          (legitimate; forbidden for made-to-order)
N    / N      exactly N days
N    / M      a declared range, N ≤ M
NULL / N      REFUSED — not repaired
N    / NULL   REFUSED — not repaired
7    / 3      REFUSED — not reordered
negative      REFUSED
```

`OfferLeadTime::readDays()` detects absence **before any cast**, and the class
contains no `?? 0` and no `?: 0`. Malformed pairs are refused rather than
repaired: turning `NULL/5` into `0/5` would invent the promise this work removes.

## 4. Existing data — nothing converted

Measured before writing: **one offer exists, declaring 1–3 days**. There are
**zero** `0/0` offers, zero revisions and zero proposals.

So the legacy-ambiguity question has an **empty population** here. The migration
still refuses to convert anything, because the next installation's may not be —
under the old schema an explicit `0/0` and an undeclared pair were
observationally identical, and rewriting either way would be a guess about
intent. No activation boundary was needed: there is no ambiguous row to bound.

## 5. Ranking — silence is not speed

`OfferSelectionPolicy` read `(int) ($row[…] ?? 0)`, harmless while the column
could not be NULL and a real defect the moment it could: an offer that declared
nothing would have sorted **ahead** of one promising one-day preparation.

`speedRank()` puts undeclared **last**. No existing ordering changes — every
offer in this installation declares a pair, and declared values rank exactly as
before. This is P11 replenishment ordering, not seller allocation; the
assignment candidate list remains unranked and unchanged.

## 6. Limitations

1. **Existing `0/0` anywhere else remains ambiguous by design.** None exists
   here; the rule is stated for installations where one does.
2. **Zero is still unverifiable.** `0/0` now means "declared same-day", but
   nothing measures whether the cooperative achieves it.
3. **`ts_allocation_candidate` snapshots were already nullable** and are
   untouched.
4. **The authenticated BO smoke test is deferred** — no natural eligible
   production assignment exists (measured in P17-D2, unchanged).

## 7. Related

- [P17D2_ASSIGNMENT_SNAPSHOT.md](P17D2_ASSIGNMENT_SNAPSHOT.md)
- [P17D1_SELLER_PERFORMANCE_FACTS.md](P17D1_SELLER_PERFORMANCE_FACTS.md)
- [P4_CAPACITY_AND_PREPARATION.md](P4_CAPACITY_AND_PREPARATION.md)
