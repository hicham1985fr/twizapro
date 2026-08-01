# P7A.5 — One canonical availability policy

## Why this phase existed

P7A produced a correct availability service and three copies of its rules.

Nobody set out to write three. They arrived the way duplicates always do: the
detailed answer needed an ordered `if` chain, the multi-product list needed
something cheaper, and the per-sales-point totals were easiest to express in
SQL. Each was reasonable on the day it was written.

They disagreed. Before a line of P7A.5 was written, the disagreement was
reproduced on the live ledger with `TEST-` fixtures:

```
PROBE A — a batch whose product snapshot no longer resolves
    detailed sellable : 0
    summary  sellable : 7          ← the summary had no snapshot rule

PROBE B — salesPointSummary() against a clock frozen at 2026-07-01
    detailed sellable : 13
    summary  sellable : 0          ← the SQL read CURDATE(), not the clock

PROBE C — explainability in the summary
    summary row keys: physical, sellable
                                   ← no reasons, no buckets, no version

PROBE D — totals for the same product, both paths, today
    detailed physical=45 sellable=7
    summary  physical=45 sellable=7
                                   ← they agree TODAY
```

Probe D is the one worth dwelling on. On the day of the audit the two paths
agreed on the headline numbers, and any reasonable spot-check would have
passed. Agreement today is not parity. Parity is a claim about **every**
input, and three separate implementations cannot make it.

## What was wrong, precisely

The summary was not missing a rule because someone deleted one. Its query
selected fewer columns:

| Column | Detailed query | Summary query (before) |
|---|---|---|
| `balance`, `batch_status`, `expiry_date` | yes | yes |
| `location_type`, `location_active` | yes | yes |
| `point_status`, `can_store_stock` | yes | yes |
| `point_active` | yes | **no** |
| `product_found` | yes | **no** |
| `combination_found`, `combination_product` | yes | **no** |

A rule cannot be applied to a column that was never fetched. The rules did not
rot; the data narrowed, and the rules went quiet. That is the failure mode this
phase is built to prevent, and it is why the fix is a shared **row shape** and
not merely a shared function.

## The shape of the fix

```
   ┌───────────────────────┐
   │ AvailabilityRepository│   SELECT facts. Decide nothing.
   │  factualColumns()     │   ONE select list, ONE join clause,
   │  factualJoins()       │   three callers.
   └───────────┬───────────┘
               │  the same factual row, whichever question was asked
               ▼
   ┌───────────────────────────────┐
   │ AvailabilityEligibilityPolicy │   The ONLY thing that decides.
   │   classify(row, date)         │   No query. No state. No clock.
   └───────────┬───────────────────┘
               │  AvailabilityClassification
               ▼
   ┌───────────────────────┐
   │ AvailabilityBreakdown │   ONE aggregation step: absorb().
   │   absorb()            │
   └───────────┬───────────┘
               │
     ┌─────────┴─────────┬──────────────────┐
     ▼                   ▼                  ▼
  detailed answer    product summary   per-point summary
```

Three read paths, one policy, one aggregator, one instant.

### The policy decides, and does nothing else

`AvailabilityEligibilityPolicy` performs no query, holds no state, mutates
nothing and reads no clock. The evaluation date is passed **in**.

Each of those is a rule with a reason behind it. A policy that can query can be
given a different answer by the database than by its arguments. A policy that
reads the clock cannot be told which instant to judge against, so a test cannot
move it and two calls a second apart can disagree. A policy with state has a
history, and the same row stops meaning the same thing.

### The order of the checks decides which reason is reported

The checks run in the order a person would use them:

1. Is there anything there? (`balance <= 0`)
2. Is it somewhere it could be sold from at all? (location type)
3. Is that place open? (location active, point active and open, point can store)
4. Is the batch in a state to sell? (batch status)
5. Has it expired? (against the passed-in date)
6. Does the catalogue still know what it is? (product, then combination)

A quarantined **and** blocked **and** expired batch in a **closed** point is
reported as `location_quarantine` — one reason, the first and most useful one.
Reporting all four would make the exclusion totals add to four times the
quantity, and the breakdown would stop reconciling to the physical total.

**One quantity, one reason.** That invariant is what makes the totals add up.

### Two axes, deliberately not collapsed

Every classified quantity lands on two axes:

- the **place** axis (`by_location_type`) — where the goods physically are;
- the **disposition** axis (`by_classification_bucket`) — what may be done
  with them.

Five units of a blocked batch standing in a sellable location are
*sellable-location stock* on the first axis and *`excluded_other`* on the
second. Collapsing the two would break what the receiving screens mean by
"accepted on hand", which is a statement about **where** stock is, not about
whether it may be sold today.

Both axes total the same physical quantity. A diagnostic checks it.

## The parity contract

> For any product, at any one instant, the detailed answer and the summary
> **must** report the same physical total, the same sellable total, the same
> excluded total, and the same quantity under each exclusion reason.

The summary may report **less**. It may never report **differently**.

`AvailabilityParityProbe` computes both and returns the input, both sets of
totals, the differences by axis, the policy version and the instant. It decides
nothing and reconciles nothing — a probe that could paper over a difference
would be worthless as a probe. It is administration and diagnostics only, never
the front office.

Two details in it are deliberate:

- It reads the **breakdown**, not the headline figures. `AvailabilityResult`
  clamps its published totals at zero, because a customer-facing "-3 in stock"
  is nonsense; the ledger can genuinely net negative, and that is a defect the
  diagnostics exist to surface. Comparing a clamped total against an unclamped
  one would report a difference where both paths agreed.
- It compares the **union** of reason keys. Comparing only the detailed side's
  keys would let the summary invent a reason unnoticed — which is exactly the
  class of defect this phase closed.

## What the checks look for

Nine of the seventeen diagnostics read the **source**, not the data, because
the risk is not today's code — it is the reasonable-looking edit six months
from now that adds "just one condition" to a summary.

| # | Check | Catches |
|---|---|---|
| 1 | `parity_eligibility_decided_outside_policy` | eligibility vocabulary outside the two deciders |
| 2 | `parity_sellability_computed_in_sql` | a `CASE WHEN` over eligibility columns |
| 3 | `parity_sql_reads_its_own_clock` | `CURDATE`, `NOW`, `CURRENT_DATE`, … in built SQL |
| 4 | `parity_policy_queries_database` | a policy that can be told a different answer |
| 5 | `parity_policy_reads_clock_itself` | a policy that cannot be moved by a test |
| 6 | `parity_factual_row_missing_columns` | a rule with no column to judge |
| 7 | `parity_bucket_not_declared` | a bucket outside the closed list |
| 8 | `parity_location_type_without_bucket` | stock that lands nowhere |
| 9 | `parity_policy_version_declared_twice` | two versions of one policy |
| 10–13 | `parity_*_differs` | physical, sellable, excluded, and each reason |
| 14 | `parity_sales_point_total_differs` | the third path drifting |
| 15 | `parity_buckets_do_not_partition_physical` | quantity counted twice or not at all |
| 16 | `parity_fallback_marked_guaranteed` | a possibility rendered as a promise |
| 17 | `parity_probe_unavailable` | the self-check silently not running |

Comments are stripped before every scan, and the clock scan reads **string
literals only**. A file that explains why it no longer calls `CURDATE()` must
not be reported for calling `CURDATE()` — otherwise the honest comment is the
thing that trips the alarm, and people stop writing them.

"Reads the clock" is defined precisely rather than by keyword:
`date($format, $timestamp)` is arithmetic on a value the caller supplied and is
entirely deterministic; `date($format)` alone asks the machine what day it is.
Only the second is an offence.

### Three checks fired on the first run

Two were the checks being too blunt. A repository that *selects*
`can_store_stock` is doing its job — the policy cannot judge a column nobody
fetched — so the vocabulary list was narrowed to verbs and constants. And
`AvailabilityIntegrityRepository` names the same vocabulary to hunt anomalies
("is there stock in a sellable location under a closed sales point?") without
ever computing a sellable total; it is exempt from check 1 and says why in the
code.

The third was real. That same file was still asking the database server what
day it is — one `CURDATE()` away from the bug this phase exists to close. It
now takes the same clock the service answers with, and is **not** exempt from
check 3.

## What this phase did not do

No reservation. No allocation. No cart or order interception. No stock hook. No
synchronisation with `stock_available`, and no write to it — a test fails if
any write path appears. Nothing in PrestaShop consults any of this, and no
availability figure from here reaches the front office (ADR-094, ADR-097).

No schema change: no table, no column, no migration. The module stays at
`0.7.1` because nothing about it needs deploying differently.

---

## Confirmed by P8

P8 is the first consumer outside the availability namespace, and it took the
canonical policy without needing an exception.

`CartPlanService` asks `AvailabilityService::answer()` and stores
`policyVersion()` and `computedAt()` verbatim. It does not re-derive
sellability, does not apply a rule of its own, and does not recompute anything
at attachment time — a snapshot that gets recomputed is not a snapshot.

The parity diagnostics are unaffected: P8 adds no second reader of the ledger
and no fourth path through the policy. The 17 parity checks and the 45 context
checks are disjoint, and both report zero.
