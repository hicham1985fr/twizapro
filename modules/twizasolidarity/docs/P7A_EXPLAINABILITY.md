# P7A — Explainability

Module `twizasolidarity` 0.7.1 · schema 6 · 2026-08-01

---

## 1. The requirement, in one sentence

The report must be able to say:

> There are 12 physically, but 7 are sellable; 2 are quarantined and 3 are on
> display.

A total nobody can account for is worse than no total, so every unit the
service looks at leaves with a reason (ADR-089).

## 2. Every result carries

| Field | What it is |
| --- | --- |
| `requested_quantity` | what was asked for, or 0 |
| `physical_on_hand` | every unit the ledger holds, wherever and whatever |
| `sellable_candidate` | what policy V1 would let a shop sell |
| the ten named quantities | quarantined, display, damaged, returns, general, receiving, accepted, blocked, expired |
| `breakdown.by_location_type` | every unit, bucketed |
| `breakdown.by_sales_point` | physical and sellable, per point |
| `breakdown.by_cooperative` | physical and sellable, per cooperative |
| `breakdown.excluded_by_reason` | **why** each excluded unit was excluded |
| `supply_options` | what could supply it, if nothing can be sold |
| `preparation` | a range, in calendar days, with delivery excluded |
| `computed_at` | when |
| `evaluated_for_date` | the store date the expiry rule used |
| `policy_version` | which rules produced this |
| `reconciles` | whether the arithmetic holds |

## 3. Reconciliation

Two identities must hold, and the result computes both:

```
sum(by_location_type)                  = physical_on_hand
sellable_candidate + total_excluded    = physical_on_hand
sum(by_sales_point.physical)           = physical_on_hand
sellable_candidate                    <= physical_on_hand
```

If any fails, `reconciles` is false and
`availability_breakdown_not_reconciled` fires. The report says it is lying
rather than the number quietly being wrong.

## 4. The reasons

A closed list of eighteen, each with a human label. `included_sellable` is the
only one that counts a unit **in**, and it can never be recorded as an
exclusion — a guard in `addExclusion()` refuses it.

An unknown reason is a defect: `availability_unknown_exclusion_reason` looks
for one on every live answer.

## 5. Worked example

The controlled verification built exactly the brief's example:

```
sellable location   7        quarantine   2
display             3        damaged      1
general             4
                            ─────────────────
physical                    17
sellable candidate           7

excluded_by_reason:
  location_quarantine              2
  location_display                 3
  location_damaged                 1
  location_general_non_sellable    4
                                  ──
                                  10

7 + 10 = 17   ✓ reconciles
```

Blocking the sellable batch moved that to `sellable_candidate 0`,
`physical 17`, status `physically_present_not_sellable`, `blocked_quantity 7` —
and it still reconciled.

## 6. The policy version

Every result is stamped `AVAILABILITY_POLICY_V1`. Without it, a saved report
becomes unexplainable the moment the rules change: nobody could tell whether an
old "7" was computed under the same definition as today's. The rule is that a
changed rule is a new version, never an edit.

## 7. Related

- [P7A_AVAILABILITY_POLICY.md](P7A_AVAILABILITY_POLICY.md) — the rules being versioned
- [DIAGNOSTICS.md](DIAGNOSTICS.md) — the checks that watch the arithmetic
- ADR-089 in [DECISIONS.md](DECISIONS.md)

---

## Extended by P7A.5 — the summary explains itself too

The requirement above was met for the detailed answer only. The multi-product
summary returned two integers — `physical` and `sellable` — and could not say
why the second was smaller than the first.

It now carries the same explanation in less detail: the excluded total, the
reason map, the bucket map, the per-combination split, any warnings, and the
policy version. The per-sales-point summary carries the excluded total and its
reasons, and the admin ledger tab displays them.

Two additions to the vocabulary:

- **`AvailabilityClassification`** — the verdict on one row, carrying the
  quantity, whether it counts physically, whether it counts as sellable, its
  bucket, its single reason and any warnings. Once the policy has spoken, no
  caller reinterprets the raw row; doing so is how a second policy starts.
- **`by_classification_bucket`** — the disposition axis, alongside the existing
  place axis. Five units of a blocked batch in a sellable location are
  sellable-location stock on one and `excluded_other` on the other. Both axes
  total the same physical quantity.

**One quantity, one reason** remains the invariant that makes the totals add
up: a quarantined, blocked, expired batch in a closed sales point is reported
once, under the first and most useful reason.

A **parity representation** is also available to administration and diagnostics
only — `AvailabilityParityProbe` — reporting both paths' totals, their
differences by axis, the policy version and the instant. It is never exposed to
the front office.

See [P7A_5_SUMMARY_CONTRACT.md](P7A_5_SUMMARY_CONTRACT.md) and ADR-099.

---

## What P8 keeps, and what it deliberately drops

A quote stores the **totals and the status**, not the full breakdown:
`quoted_status`, `quoted_physical_quantity`, `quoted_sellable_candidate`, the
preparation range, and the future-supply type.

The per-reason breakdown is *not* copied into the plan. That is a deliberate
choice: the breakdown explains a moment, and re-reading it months later would
invite somebody to treat it as a current fact. What the plan needs to answer is
"what was this customer told", and the totals plus the policy version answer
exactly that.

`quoted_is_delivery_promise` is always 0, and the canonical payload hard-codes
it to `false` rather than reading the column — so if a future edit ever sets it
to 1, the hash stops matching and attachment refuses (ADR-092b, ADR-103).

---

## Two more numbers, added by P9

`actively_reserved` and `free_to_reserve`, from
`ReservationAwareAvailabilityService`.

The discipline is the same one this document set out: **never one number called
"available"**. Physical, sellable, reserved and free answer four different
questions, and a screen that collapses them can explain none of them
(ADR-119).

Each allocation also explains itself — rank and reason — so "why that batch"
has an answer without re-deriving the ranking (ADR-122).
