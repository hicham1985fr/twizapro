# P9 — Allocation policy V1

`ALLOCATION_POLICY_V1` · 2026-08-01

---

## 1. Deterministic and explainable, in that order

The same free stock and the same request must always produce the same
allocation — on any machine, in any order the database returns rows.

An allocation nobody can reproduce is one nobody can audit. A cooperative
asking *"why did that order come from my batch and not hers?"* deserves a
better answer than "the query happened to sort that way" (ADR-122).

## 2. The ordering

1. **Expiry ascending**, and a batch with **no expiry sorts LAST**.
2. Then the **older batch** (creation date), so stock rotates.
3. Then the **lower batch id**.
4. Then the **lower storage-location id**.

No expiry goes last not because that stock is worse, but because everything
with a date is on a clock and it is not — spending the dated stock first is the
only way it does not become waste.

Rules 3 and 4 are arbitrary, and that is the point: an arbitrary rule applied
identically everywhere beats a "natural" order that depends on what the query
planner felt like.

## 3. The comparator is TOTAL

Every tie is broken, and the last tie-break is a primary key, so no two
distinct candidates can ever compare equal.

That is not fussiness. `usort` is **not a stable sort** in PHP, so a comparator
returning 0 for distinct rows reorders them unpredictably — the ordering would
be *usually* the same, which is the worst kind of the same. A mutation test
proves it: replacing the last tie-break with `return 0` fails the suite.

## 4. This is NOT FEFO

It is expiry-first, and it is deliberately not called FEFO.

FEFO decides with production dates and quality state understood. Here expiry is
often NULL, production dates are optional, and quality inspection has its own
vocabulary. Calling it FEFO would promise a discipline the data cannot support
yet.

## 5. No fairness scoring

Nothing here balances work between cooperatives, and nothing should until
somebody decides what fair means — that is P17. A scoring function invented
here would quietly become the policy.

## 6. What each allocation reports

| Field | Why |
|---|---|
| `allocation_rank` | 1..n, contiguous — a candidate with nothing free is skipped without consuming a rank |
| `allocation_reason` | `earliest_expiry` or `no_expiry_last`, so one row explains itself |
| `allocation_policy_version` | so two policies can never be compared by accident |

## 7. Proven

Against the live ledger: batch A expiring 2026-09-01 with 5 units and batch B
expiring 2026-12-01 with 4; a request for 7 took **all 5 from A** at rank 1 and
**2 from B** at rank 2. Shuffling the input produces the same output.
