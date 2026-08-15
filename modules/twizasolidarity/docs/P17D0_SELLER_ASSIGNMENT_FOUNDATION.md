
---

# P17-D0 completion — verification, tests, diagnostics, mutations

## The gap, restated precisely

The batch chain (fulfilment → item → allocation → batch → offer → cooperative)
**does resolve** and is preserved. It answers **"whose stock was consumed"**,
after the fact, only where stock existed. `ts_order_line_assignment` answers
**"who was selected"** — with a decision time, an employee, an offer, a quantity
and a lifecycle. Both are true; they are not interchangeable, and
`assignment_batch_cooperative_mismatch` reports it when they disagree rather
than repairing it.

## Fixture design, from the measured schema

The previous attempt guessed. This one read the schema first:
`ts_cooperative` requires `code, legal_name, id_ts_geo_region, created_at,
updated_at`; `ts_cooperative_product_offer` requires `code, id_ts_cooperative,
id_product, created_at, updated_at` and enforces **UNIQUE (cooperative,
product, attribute)** and **UNIQUE (code)**. The earlier failure was a missing
`updated_at` and a collision on that triple.

An assignment row was first **proven inert**: it fires no hook and contains zero
references to stock, orders, reservations or fulfilment. Only then was a real
order line used — **read-only** — as the demand anchor, with two TEST
cooperatives and five TEST offers created in TWIZA-owned tables.

## Live verification — 44 checks, all passed

Refusals proven behaviourally: ineligible offer · fabricated cooperative ·
fabricated offer · offer owned by another cooperative · offer for another
product · offer for an **inactive** product · unapproved cooperative · zero ·
negative · over-quantity · spoofed employee. **Not one refusal wrote a row.**

Success proven: exact line, cooperative, offer, quantity, `active_line_key`,
`assigned` status, employee actor, and `OFFER_SUPPLY_ELIGIBILITY_V1` recorded.

**Concurrency**: a second ACTIVE row inserted directly was **rejected by the
database's unique key**, not by the service — the guarantee holds where two
employees race.

**Supersession**: both rows survive, the old one is `superseded`, its
cooperative id **unchanged**, it released the line, the superseding employee is
recorded, and the new row names what it replaced.

**Involvement** resolves to the assigned cooperative and **survives
cancellation** — a cooperative that held a line was involved even after the
line is released.

## Diagnostics — 15 checks, 725 total, 0 errors

`assignment_involvement_treated_as_responsibility` took three attempts, each
instructive: proximity matching reported the file that *enforces* the rule;
same-line matching missed a violation split across statements; the operator is
what separates them (assigning derives, comparing enforces); and the namespace
prefix had to be optional. `assignment_seller_identity_rewritten` likewise
missed `DELETE FROM ... tableName()` until the accessor was matched too.

## Mutations — 13 applicable, all caught

Eligibility bypass · arbitrary cooperative · wrong offer owner · wrong product ·
over-assignment · duplicate active · zero/negative quantity · everything-active ·
declined-proves-involvement · provenance dropped from identity · involvement→
responsibility (short name **and** fully qualified) · real DELETE against
history.

## Residue and fingerprints

**Zero residue**: 0 TEST cooperatives, 0 TEST offers, 0 assignments. Pilot 1
offer #289 and batch #677 untouched. **Zero drift across 23 tables.**

## Remaining gap

**No operator-facing assignment screen exists.** The governed path is the
service; an employee cannot yet reach it from the Back Office. Assignment is
therefore inert in production — nothing writes to it — but no operator can use
it either.
