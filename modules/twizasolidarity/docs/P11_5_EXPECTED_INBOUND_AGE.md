# P11.5 — Expected inbound age

`ExpectedInboundAgePolicy` · `EXPECTED_INBOUND_POLICY_V1`

## 1. The defect this closes

P11 measured staleness with:

```php
$isStale = (string) $row['updated_at'] < $staleBefore;
```

`updated_at` says when somebody last touched the **row**. Adding an internal
note touches the row. Fixing a typo in an external reference touches the row.

Reproduced on the live store before any code was written: a shipment expected
40 days ago, 7 units outstanding, correctly stale. Change **only**
`notes_internal` — and 7 stale units became supply again, while `expected_at`
never moved. A shop would stop ordering because somebody annotated a shipment
(ADR-151).

## 2. One policy, and it is pure

| Property | |
|---|---|
| Database access | none |
| Clock of its own | none — the evaluation date is injected |
| Mutation | none |
| Determinism | same shipment, same date, same answer everywhere |

Three places computing staleness three ways is how a screen and a calculation
come to disagree about one shelf (ADR-153). The service, the Back Office and
the diagnostics all read this one component.

## 3. Output

```
reference_date          the date age is measured from
reference_source        which column it came from
age_days                negative when not yet due
days_until_expected     set only for a future date
freshness_status        fresh | stale | future | closed | resolved
counts_as_projected_supply
uses_created_at_fallback
reason                  in words
policy_version
```

`counts_as_projected_supply` is read by callers, never recomputed — so no
caller can reach a different conclusion than the policy did.

## 4. Reference-date precedence

**`expected` / `in_transit`**

1. `expected_at` — the promised date is the promise
2. `shipped_at` — the next best evidence
3. `created_at` — labelled fallback

**`arrived` / `receiving` / `partially_received`**

1. `arrived_at` — an expected date from six weeks ago says nothing about a
   shipment that turned up on Tuesday
2. `expected_at`
3. `shipped_at`
4. `created_at` — labelled fallback

**`updated_at` appears in neither list**, and there is no branch that could
reach it. It is displayed on the Back Office in a column labelled *"audit
only"*, and takes no part in any arithmetic.

## 5. What changes an age, and what does not

| Change | Effect |
|---|---|
| `expected_at` edited | **yes** — the promise moved |
| `arrived_at` recorded | **yes** — the goods are here |
| status `in_transit → arrived` | **yes** — a different date becomes authoritative |
| notes edited | no |
| external reference edited | no |
| acknowledgement recorded | no |
| any other metadata | no |

## 6. Verified live

Fourteen sections, all passing: a 40-day-overdue shipment stale and excluded;
notes and external-reference edits changing nothing; a future date fresh with
`days_until_expected`; an arrived shipment fresh from its arrival despite a
40-day-old promise; a partially received remainder stale from arrival; closure
excluding regardless of age; the `created_at` fallback labelled; the 30-day
boundary tested exactly on both sides; the need following the classification;
and P6 and P11 agreeing on the outstanding quantity.
