# P11 — Integrity rules

Fifty read-only checks in `ReplenishmentIntegrityRepository`. **SELECT only.**
Empty before schema 11.

## The three that matter most

They are the three that would **hide** a need:

| Check | What it means |
|---|---|
| `replenishment_need_arithmetic_mismatch` | a snapshot edited by hand; every decision downstream rests on a number that was never calculated |
| `replenishment_stale_inbound_counted` | supply nobody is sending, counted as real |
| `replenishment_closed_remainder_mismatch` | a closure claiming more than was ever expected |

Each makes a shop believe goods are coming that nobody is sending — so it does
not order, and then it has nothing, and the cooperative that could have
supplied it was never asked (ADR-143).

Every other check describes bookkeeping that is wrong. Those three describe an
empty shelf nobody saw coming.

## The one that proves approval is human

`replenishment_approved_without_employee` — an approved request with no
approving employee means something approved itself (ADR-144).

## Groups

| Group | Count |
|---|---|
| Policies | 8 |
| Needs and inbound | 9 |
| Requests | 13 |
| Offers and frozen terms | 9 |
| Conversion links | 7 |
| Boundaries (source scans) | 4 |

## Boundary scans

`p11_created_stock` · `p11_product_modification` · `p11_unapproved_hook` ·
`p11_settlement_entity`

Expected empty forever. They **strip comments first**, with the tokeniser: every
P11 file explains in prose that it never posts a receipt, and a scan that read
the prose reported the explanation as the violation — which it did on its first
run.

## Totals

| | |
|---|---|
| P1–P10 checks | 387 |
| P11 checks | 50 |
| **Total** | **437 / 0 problems** |

## P11.5 — twenty more, and half of them read code

| Group | Count |
|---|---|
| Source scans on the age policy | 6 |
| Shipment date quality | 5 |
| Quantities and closure | 3 |
| Acknowledgement and versioning | 2 |
| P11.5 boundaries | 3 |
| Test fixtures | 1 |

Half read **source**, because the defect was a line of code: no data check
could have found `updated_at` being used as an age reference (ADR-151).

`inbound_age_uses_updated_at` is the one that would catch a regression of the
original defect. `inbound_age_policy_not_applied` catches the repository
drifting back to deciding for itself.

Running total: **457 checks / 0 problems**.
