# P17-B — The real allocation opportunity record

**Phase.** P17-B. **Date.** 2026-08-13. **Status.** done.
**Schema.** 21 → **22**. **Module version.** 1.11.0 → **1.12.0**. **Migration:** `upgrade-1.12.0.php`.
**Observation is installed OFF.** Nothing is being recorded on production.

**This phase records. It controls nothing.** No order is routed, no seller is
chosen, no stock moves, and there is no button anywhere that would change that.

---

## 1. The observation point, and why there are two

Traced through the real lifecycle rather than invented:

```
TWIZA quote → cart context → actionQuickOrderBeforeValidateOrder → reservation
                                        ↓
                             PrestaShop order created
                                        ↓
                          actionValidateOrder   ← DEMAND SEEN (observed here)
                                        ↓
                     actionOrderStatusPostUpdate ← OUTCOME (observed here)
```

**`actionValidateOrder`** is the only point with real volume. The module already
listened on it, and its existing body **returns early** for any order without a
TWIZA plan token — which today is every one of the 602. So the observation is
placed **first, in its own `try`, before that return**, or it would never see a
real customer.

**`actionOrderStatusPostUpdate`** is new, and observational only. It fills an
outcome timestamp and returns.

**`demand_seen` and `demand_confirmed` are not collapsed**, because the
architecture review measured why: 602 orders, **246** reached *Confirmée*, **144**
reached *Livré*. Allocating at placement would spend roughly three in five
opportunities on orders that never happen. **Q2 is now answerable with counts
instead of intuition**, and P17-B deliberately answers it for nobody.

---

## 2. Persistence — three append-only tables

| Table | Holds |
|---|---|
| `ts_allocation_opportunity` | one real order **line**: source ids, quantity, value, geography as known, counts, provenance, stage + outcome timestamps, `operation_key` |
| `ts_allocation_candidate` | one row per cooperative considered: the canonical verdict, its reason, serveability, and **snapshotted facts** |
| `ts_allocation_shadow` | what an **experimental** P17-C policy *would* have said |

**No column touches a PrestaShop core table.** No column on `ps_order` or
`ps_order_detail` was added or considered acceptable (ADR-225).

**Append-only, with exactly three write-once fields.** `confirmed_at`,
`cancelled_at` and `delivered_at` are filled by an `UPDATE` that carries
`IS NULL` in its `WHERE`, so a replayed event can fill a value and can never
move one. Everything else is written once at insert.

---

## 3. Opportunity ≠ assignment (ADR-226)

The shadow column is **`would_select_id_ts_cooperative`**. The repository has no
`assign()`, `select()`, `allocate()` or `decide()`. The Back Office panel has
**no action of any kind**. `ObservationMode::operationalModes()` returns an
**empty array**, and a test asserts it stays empty.

Two modes exist — `off` and `observe` — and there is deliberately no
`recommend`, `assisted` or `automatic`. Those belong to P17-D, and a constant
that exists before its governance is an invitation.

---

## 4. Candidate discovery reuses the canonical rule

Discovery starts from **real approved offers on the product**, then asks
`OfferSupplyEligibility::decide()` — the SSP-3A rule, unchanged (ADR-212). The
adapter restates none of the conjunction, and a test asserts that
`CooperativeStatus::APPROVED`, `VerificationStatus::VERIFIED`,
`OfferStatus::APPROVED` and `OfferEligibility::ELIGIBLE` appear nowhere in
discovery.

**Every candidate is retained, including the excluded ones**, with the
production reason **verbatim** — `cooperative_not_verified`,
`offer_not_approved`. A record that lists only the survivors cannot answer *why
not me*.

Allocation-only checks sit strictly **after** the canonical rule: quantity
against min/max, then **capacity for made-to-order or stock for stock-backed —
never both, never summed** (ADR-091). A fact that could not be obtained is
recorded as `fact_unavailable`, which is evidence about the **system**, not
about the seller.

---

## 5. Geography — recorded, never invented

The observer stores `id_country`, `id_state` and `postcode` as the shop holds
them. **`customer_region_resolved` is NULL and is expected to stay NULL**: no
resolver from a PrestaShop address to a TWIZA region exists, `ts_geo_province`
and `ts_geo_city` are empty, and 580 of 788 addresses carry `city = "-"`.

`locality_resolution` is `unresolved`, honestly. A test asserts the geography
method names no city, no region table and no fuzzy matcher, and a mutation that
fabricates region 6 is caught.

**Category specialisation is not a gate.** No relation exists, and the approved
offer remains authoritative for a specific product.

---

## 6. Idempotency

`operation_key = sha1('p17b' | source | opening stage | id_order_detail |
id_order | id_product)` — derived from the **source**, never from a clock or a
sequence. A replayed hook produces the same key, finds the row and stops.

**Guarded twice**: in `record()` and again in `open()`, plus a UNIQUE index. A
mutation removing either alone is survivable; removing **both is caught** —
defence in depth, reported rather than weakened.

---

## 7. Failure isolation (ADR-228)

Both observers wrap every public entry point in `catch (\Throwable)`, rethrow
nothing, and return no customer-facing string — so neither can produce the veto
the `quickorder` bridge honours. Failures are **logged, not silently swallowed**.

A test asserts the observation block sits **before** the early return and inside
its own `try`, and that neither observer names `ReservationService`,
`FulfillmentPlanningService`, `stock_available`, `sale_out`, `validateOrder`,
`new Order` or `new Cart`, nor issues any write against an operational table.

**Reading the ledger is legitimate** — sellable stock is `SUM(quantity_delta)`
and there is no other honest way to ask. The invariant is on the verbs.

---

## 8. Privacy

The opportunity table holds **no name, email, phone, street or city — and not
even an `id_customer`**. Traceability runs through `id_order`, which the shop
already owns.

**And the observer never *selects* PII either.** Not storing a name is not the
same as not asking for one: a query that selects it has already put it in memory
and in a log. A mutation adding `firstname`, `lastname` and `phone` to the
geography query passed every other assertion in the suite, and the check that
now catches it exists because of that.

---

## 9. Shadow policies — off the request path

`cli/allocation-shadow.php` reads opportunities the observer already recorded and
writes what each P17-C policy would have said. It runs **long after the customer
has gone**, for two structural reasons: P17-C's isolation invariant forbids
production code from naming the simulation namespace, and five policies inside
checkout is latency a customer pays for to produce a number nobody reads until
later. `TS_ALLOCATION_SHADOW_POLICIES` is installed at `0`.

A policy may legitimately answer `INSUFFICIENT_REAL_DATA`. **No rating is
synthesised, no geography fabricated, no capacity invented.**

---

## 10. Performance

Per order line the observer issues: one table check, one line query, one
geography query, two scalar reads, one offer query, and one prior-count query
per candidate — then one transaction. **No N+1 across lines**, and the shadow
policies are not in the request at all. The live harness ran the full path
against a real order with two candidates in well under the noise floor of a
page load; the honest statement is that it adds a handful of indexed queries and
nothing that scans.

---

## 11. Evidence

**Tests — 12 604 assertions / 0**, up 620. Topics 647–650: observing ≠
assigning, canonical reuse and retained exclusions, checkout isolation and PII,
and a **behavioural** topic driving both observers and the repository against a
scripted database that remembers every row it was asked to write.

**Lint — 301 module PHP files clean.**

**Diagnostics — 653 checks / 3 problems**, the same three warnings as preflight.
Six added, all returning zero: `observation_behaves_like_allocation` (ERROR),
`opportunity_candidate_contradicts_eligibility` (ERROR),
`opportunity_written_while_observation_off` (ERROR),
`opportunity_without_source_identity`, `opportunity_candidate_orphan`,
`shadow_without_policy_version`.

**Migration — run three times, zero drift** across 81 column and index facts, no
rows created, no backfill.

**Mutations — 16 injected, 15 caught, 296 files byte-identical.**

| Mutation | Result |
|---|---|
| discovery bypasses canonical eligibility | caught |
| ineligible seller marked eligible | **survived first pass** → caught |
| duplicate event duplicates the opportunity | **survives alone — redundantly guarded**; both guards removed → **caught** |
| shadow writes an assignment-shaped column | **survived first pass** → caught |
| observer gains an assignment method | **survived first pass** → caught |
| an operational mode appears | caught |
| observer narrows its catch | **survived first pass** → caught |
| observer SELECTS customer PII | **survived first pass** → caught |
| excluded candidate loses its reason | caught |
| policy version omitted | caught |
| outcome stops being write-once | caught |
| impossible stage sequence allowed | caught |
| geography fabricated | caught |
| observation OFF still writes rows | caught |

**Six mutations survived the first pass**, and every one was invisible to a
source scan — the seventh time this programme has learned that lesson, and the
reason topic 650 drives the real classes against a double and measures the rows
that would reach MySQL.

**Live — 33 checks, 0 failures, residue: none.** Driven against a real
historical order **read-only**, with TEST cooperatives supplying the candidates:
off writes nothing · observe records both candidates with the production reason
· replay adds nothing · outcome is write-once · **editing the offer afterwards
does not rewrite the snapshot** · no PII column exists · every fixture removed.

---

## 12. Production safety

`stock_available`, products, tax, offers, batches, ledger, publication and
memberships **all byte-identical**. Pilot 1 unchanged: offer #289 60.000000
approved/eligible, batch #677 open, ledger +3, membership #140↔#303.
**No order, cart, reservation or fulfilment was created.** `_PS_MODE_DEV_` false
throughout. **Zero fixture residue.**

**Observation is OFF**, and all three tables hold **0 rows**.

---

## 13. Limitations

1. **No production opportunity has been captured**, because observation is off
   and fabricating an order to close a phase is not acceptable. Turning it on is
   a one-key owner decision.
2. **The outcome mapping uses PrestaShop's canonical states** — `PS_OS_PAYMENT`,
   `PS_OS_DELIVERED`, `PS_OS_CANCELED`, `PS_OS_ERROR`. This shop's workflow is
   mostly **custom**: of its cancellations, only 2 transitions used the canonical
   state while *Raison Valable* (97), *Pas de réponse* (43), *Doublon* (28) and
   *Blacklist* (5) did not. **Most real cancellations will therefore record no
   outcome.** Guessing would be worse than silence, and a configurable mapping is
   an owner decision, not an observer's.
3. **Locality is unresolved for every real order**, and will be until a
   postcode→region resolver exists.
4. **No capability layer.** `allocation.participate` does not exist; approved +
   active + verified is the observable baseline.
5. **Shadow policies are not yet run** on real opportunities — the command
   exists and is switched off.
6. **Attribution is not computed.** Raw outcome facts are collected; no seller
   reliability score is derived, and none should be until Q7 is answered.

---

## 14. Owner decisions now measurable

| Q | Question | What P17-B makes measurable |
|---|---|---|
| **Q2** | Allocate at placement or confirmation? | `demand_seen` and `confirmed_at` are separate columns — the ratio becomes a query |
| **Q3** | Fairness in opportunities or in value? | every opportunity carries `line_value_tax_excl` beside its count |
| **Q4** | How local is local? | `locality_resolution` will read `unresolved` until the resolver exists — the gap is now counted rather than argued |
| **Q5** | Newcomer guarantee | `prior_opportunity_count` starts at 0 for everyone, honestly (ADR-227) |
| **Q7** | Which outcomes count against a seller? | raw outcomes only; limitation 2 shows the custom states this shop actually uses |

**One decision is needed to start collecting:** set
`TS_ALLOCATION_OBSERVATION_MODE` to `observe`.

---

## 15. Recommended next phase

**Turn observation on, and wait.** The next engineering phase is worth nothing
without data, and the data costs one configuration key and some weeks.

Before P17-D, two small phases are worth more than the engine: the **outcome
mapping** for this shop's real workflow (limitation 2), and the
**postcode→region resolver** (limitation 3). Both are narrow, both remove a
limitation the record itself will otherwise keep reporting, and neither routes
an order.

**Not started.**

---

## Addendum — P17-B.2 gave the observer a resolver (2026-08-14)

Until schema 24 this document said `customer_region_resolved` was NULL and
expected to stay NULL, because no path existed from a PrestaShop address to a
TWIZA region. `CustomerLocalityResolver` is that path. Three things about it
matter to a reader of an opportunity row:

**1. `locality_resolution` changed meaning, and nothing was migrated.** It used
to hold a `LocalityFact` and wrote `same_region` whenever a region resolved —
which claimed a customer/seller comparison no seller had taken part in, at a
level where no seller is in view. It never fired, because the region was always
NULL. It now carries the **confidence class** (`exact_postcode`, `exact_city`,
`exact_alias`, `province_only`, `region_only`, `ambiguous`, `unresolved`,
`unsupported_country`), which is what the column name always said. The
customer/seller comparison is unchanged and stays on `ts_allocation_candidate`.`locality_fact`.

**2. A region never appears without its provenance.** `locality_source`,
`locality_reason`, `locality_ambiguous` and `locality_resolver_version` are
written together with it, and a diagnostic
(`geo_locality_without_provenance`) counts any row where one is present without
the others (ADR-239).

**3. Locality is never a precondition.** An address that resolves to nothing
still produces an opportunity, and a resolver that throws still produces one with
`locality_reason = resolver_exception`. This is asserted behaviourally at topic
659 and watched by `geo_observer_requires_locality`, because the failure mode —
a well-meaning `if (!$resolution->isResolved()) return;` — would silently drop
99% of this shop's orders from the record and the bias would be invisible.

**Rows recorded before schema 24 keep NULL in all seven columns.** There is no
backfill and there will not be one without its own governance (ADR-241).
