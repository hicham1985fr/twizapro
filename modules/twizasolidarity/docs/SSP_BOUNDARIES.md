# SSP-0 — Boundaries

Module `twizasolidarity` 1.6.0 · schema 16 · 2026-08-08

What the self-service workstream may touch, what it may not, and why each line
is where it is. Nothing here is implemented.

---

## 1. The shape of the boundary

> The cooperative-facing world **reads** from the existing model and **requests**
> into it. It never writes a ledger, receiving, reservation, fulfilment,
> settlement, return or publication row, and it never writes `stock_available`.

Everything else in this document follows from that one sentence (ADR-204).

**Why it holds.** Every safety guarantee proved in EXEC-P15 … EXEC-P19 is
phrased as *"a named employee"*. Keeping the cooperative outside those tables
keeps every one of those sentences literally true, rather than true-looking.

---

## 2. Supply model — frozen

| Rule | Status |
| --- | --- |
| Stock and production capacity are different things | already enforced |
| Production capacity is **planning information** | ADR-091 |
| Preparation time is **not a delivery promise** | ADR-092b |
| `made_to_order` is **not physical stock** | `SupplyOptionType` — only `in_stock_candidate` carries a quantity |
| Physical stock stays ledger-backed | ADR-005, ADR-155 |
| **No capacity value may be projected into `stock_available`** | ADR-091 |
| **No self-service path may create stock** | ADR-204 |
| **No self-service path may publish stock** | ADR-190, ADR-204 |

An approved offer makes a cooperative a **candidate supply source**. It does not
guarantee an allocation.

**Fair allocation is outside SSP entirely** and remains `PRODUCT-P17`. SSP may
record what information a future allocation engine would need; it may not invent
fairness criteria, which the roadmap has recorded since P17 as political rather
than technical.

---

## 3. Financial model — frozen, except commission RECORDING (ADR-292)

```
purchase_price → frozen on StockBatch → sale_out → settlement entitlement
```

- **Commission is recorded, never paid by code.** Unfrozen on 2026-09-27 by the
  owner (ADR-292): signed agreements and append-only accruals, carried on the
  statement as their own category. The purchase-price chain above is untouched,
  and the two rules below stand word for word.
- **No seller balance.** A mutable balance field would contradict an
  append-only ledger; the entitlement is derived, not stored.
- **No withdrawal workflow.**
- **No cooperative ability to rewrite a historical purchase price.** The price
  is snapshotted onto the batch (ADR-020) and re-verified against it by
  `SettlementReconciliationService`.
- **ADR-020 and ADR-155 are unchanged.**
- **Seller acknowledgement and bilateral settlement acceptance remain
  deferred** — the statement has `reviewed_by_employee` and
  `approved_by_employee` and no counterparty column, and that stays true in V1.

Several cooperatives supplying the same product at different purchase prices is
**already supported** and needs nothing new: each batch carries its own
snapshot, and each settlement line carries its own cooperative and unit price.

---

## 4. Catalogue boundary

- TWIZA owns the canonical catalogue and the retail price (D4).
- The module writes nothing to `ps_product` (D1, ADR-207).
- A cooperative may **select** an existing product, or **propose** a candidate.
  It may never publish one.
- A proposal is invisible to customers, generates no orders, and permits no
  stock, at every state before `materialized`.

---

## 5. Boundaries inherited unchanged

| Boundary | Source | Effect on SSP |
| --- | --- | --- |
| Multi-shop refused | ADR-200, `ShopScopePolicy` | no `id_shop` in any SSP table; Multistore is not tenant identity |
| `authoritative_twiza` refused | ADR-201 | untouched; SSP does not publish at all |
| Publication is attended | ADR-190, ADR-192, ADR-193 | untouched |
| `quickorder` unchanged | standing constraint | untouched; its contract proof gates SSP-6 |
| Buyer privacy | ADR-109 | untouched; extended by ADR-206, not weakened |
| Core, theme, third-party modules | standing constraint | untouched |
| Zero overrides | ADR-001 lineage | SSP adds none; hooks and front controllers only |

---

## 6. Phase gates

| Phase | Gate that must clear first |
| --- | --- |
| SSP-1 | SSP-0 accepted |
| SSP-2 | SSP-1 shipped and its isolation tests passing |
| **SSP-3** | ~~the `product.active` eligibility gap resolved~~ (D6, ADR-208) — **CLEARED by SSP-3A, 2026-08-11** (ADR-212, [SSP3A_ELIGIBILITY.md](SSP3A_ELIGIBILITY.md)) |
| SSP-4 | SSP-3 |
| SSP-5 | SSP-4; manual materialization procedure written (ADR-207) |
| **SSP-6** | **`quickorder` contract proof, and a real downstream order-chain proof** — the reservation, fulfilment, settlement and return tables hold **zero rows** today, and `TS_CONTRACT_ENTRY_POINT` does not exist |
| **SSP-7** | ~~**correct tax configuration** (D8, ADR-209) **and** explicit governance authorising cooperative participation in settlement~~ — **CLEARED 2026-09-29** (ADR-302): Moroccan tax group on every active product, tax warning zero, and the owner's authorisation. Read-only: agreement for every member, decided statements for owners |

---

## 7. Relation to the existing roadmap

`SSP-*` is a **third namespace**, beside `PRODUCT-*` and `EXEC-*`. No historical
phase is renumbered, no report renamed, no ADR reference rewritten.

| Existing work | Relation |
| --- | --- |
| `PRODUCT-P13` / `P14` / `P15` — kiosk | **separate.** SSP neither enables nor blocks them |
| `PRODUCT-P17` — fair allocation | **separate and explicitly out of scope** |
| `PRODUCT-P18` — hardening | **cross-cutting.** SSP adds the module's first front-office surface, which widens what P18 must cover |
| `EXEC-P15` … `EXEC-P19` — publication | **untouched** |
| `EXEC-P19.5` — product model | **extended** by ADR-203 |

---

## 8. Stop conditions

Work stops and returns for a decision if an implementation is found to require:
weakening ledger immutability · a cooperative approving itself, its own product
or its own offer · Back Office access for cooperatives · one cooperative's
commercial data reaching another · production capacity treated as stock ·
a historical settlement value changing · bypassing publication governance ·
enabling `authoritative_twiza` · changing `quickorder` · modifying core, theme
or third-party modules · rewriting an accepted ADR · invalidating Pilot 1's
records · deciding made-to-order semantics silently · deciding allocation
fairness silently.

**None of these was triggered by SSP-0.**

## The first write surface — boundary restated before it is built (SSP-3B review, 2026-08-11)

`writableResources()` already returns `OFFER` and `PRODUCT_PROPOSAL`, written in
SSP-1 for this phase. `neverWritableResources()` already blocks the ledger,
receiving, reservation, fulfilment, settlement, return, publication, parity,
catalogue product, replenishment, price history, membership and the audit log.
None of that changes.

Three gaps the review found, none of them a defect today:

1. **`OwnedResource` has no revision type.** An unknown type fails closed, which
   is right — but it means the revision resource must be added deliberately,
   with a class and an owner column.
2. **The role model has no action dimension.** `CooperativeRole::mayReach()`
   answers *role × resource*; "operator may edit a draft but may not submit it"
   is not expressible.
3. **`OfferRepository::save()` writes the whole row**, `status`,
   `eligibility_status` and `active` included. It is an employee-facing writer
   and SSP must never reach it.

The invariant for every future write, unchanged from
`CooperativeAccessPolicy::describe()`: a client-supplied identifier may name a
row; it can never establish the context that judges it.

See [SSP3B_GOVERNANCE_REVIEW.md](SSP3B_GOVERNANCE_REVIEW.md) §9.

## The first write surface, as built (SSP-3B, 2026-08-12)

The three gaps the governance review found are closed, and none of them by
widening anything:

1. **`OwnedResource::OFFER_REVISION`** was added deliberately, cooperative-owned
   with its own owner column. `writableResources()` is now three entries — and
   the offer itself still has **no** cooperative-facing writer: a cooperative
   writes a proposal, TWIZA promotes it (ADR-213).
2. **The role model gained an action dimension** — `CooperativeAction` and
   `CooperativeAccessPolicy::mayPerform()`, strictly narrower than `mayWrite()`.
   SSP-1's answers are unchanged (ADR-214).
3. **`OfferRepository::save()` is unreachable** from every customer-facing
   class, asserted by a test and by a diagnostic (ADR-215).

`neverWritableResources()` is unchanged: the ledger, receiving, reservation,
fulfilment, settlement, return, publication, parity, catalogue product,
replenishment, price history, membership and the audit log itself.

The invariant survived first contact with a write: a client-supplied identifier
may name a row; it can never establish the context that judges it.

## The employee side, as built (SSP-4, 2026-08-13)

`writableResources()` is unchanged at three, and the cooperative gained no new
privilege: `approve` and `reject` are not `CooperativeAction` verbs and never
become any role's.

One class may write an offer's commercial terms —
`OfferPromotionRepository` — and it is employee-side, in its own file, with a
literal eight-column list. `OfferRepository::save()` remains unreachable from
every customer-facing path, now asserted by a diagnostic as well as a test.

The review inherits its authorization rather than declaring any: PrestaShop's
employee authentication and admin token, then the offers tab's own
`tabAccess['edit']` and POST requirement. A review action outside that guarded
list is an ERROR-level diagnostic.

What the review still may not touch is unchanged and now proven by mutation:
`eligibility_status`, `active`, offer identity, the catalogue, the sale price,
tax configuration, `stock_available`, the ledger, publications, reservations,
fulfilments and settlements.

## The catalogue boundary, as built (SSP-5, 2026-08-13)

§4 above said the module writes nothing to `ps_product`. SSP-5 is the phase that
had a motive to, and did not.

A cooperative proposes a product in words and terms. TWIZA approves the idea —
creating nothing. A TWIZA employee then creates or selects the canonical product
in PrestaShop's own catalogue screens, where the tax rules group, the customer
price, the category and the translations are all visible and all TWIZA's, and
enters the resulting id. Only then is the proposal `materialized`, and what it
produces is a **draft** offer.

`writableResources()` is unchanged at three. `PRODUCT_PROPOSAL` has been on that
list since SSP-1 and this is the phase that activated it, with the same
operator/owner action split SSP-3B established.

Newly enforced rather than merely stated: `proposal_module_writes_catalogue`
(ERROR) scans the module for a catalogue write, and topic 630 walks every
non-test PHP file for the same. Both exempt only the two repositories that must
name those statements in order to look for them.

## The pricing boundary, stated as a boundary (TAX/PRICING closure, 2026-08-13)

§4 said the module writes nothing to `ps_product`. That was a *catalogue* rule.
The tax work turned it into a *pricing* rule, which is stronger and which
ADR-224 now records:

> Customer-facing catalogue pricing and tax calculation are delegated to native
> PrestaShop pricing APIs and tax-rule mechanisms. TWIZA owns the commercial
> target selling price; `twizasolidarity` does not independently calculate the
> final customer price or VAT.

**Three prices, never merged.** The cooperative's **purchase price** is this
module's. TWIZA's **commercial selling price** is the owner's, in the Back
Office. The **tax** is PrestaShop's. A cooperative may propose the first and
nothing else; no cooperative action reaches the second or the third.

**Measured, not asserted.** The module contains no `getPriceStatic`, no
`TaxCalculator`, no `TaxManagerFactory`, no `addTaxes` / `removeTaxes`, no
`price_display_method`, and **never selects a catalogue price column at all** —
`ProductCatalogue` reads identity, `active` and the tax *group*, so it can warn
about it. Money arithmetic exists in exactly two files, `SettlementPolicy` and
`OfferSelectionPolicy`, both on the cooperative's purchase price.

`writableResources()` is unchanged at three. `neverWritableResources()` is
unchanged. What is new is that the *reason* the catalogue product is off-limits
is now the same reason the customer price is: **a second implementation of a
price is a second answer.**

Enforced by topic 637, which walks every non-test PHP file and was proved against
six mutations.

## The vendor foundation (SSP-2B, 2026-08-14)

`writableResources()` was three for two phases. It is now **four**:
`OFFER` · `OFFER_REVISION` · `PRODUCT_PROPOSAL` · **`COOPERATIVE`**.

That is a deliberate widening and is recorded as one. What the fourth entry
actually reaches is narrowed twice more:

- **the action matrix** grants the resource only `VIEW` and `EDIT` — never
  `CREATE` (a cooperative is created by TWIZA), never `SUBMIT` or `WITHDRAW`
  (a profile is not a proposal);
- **`ProfileFieldPolicy`** keeps `status`, `verification_status`, `active`,
  `code`, the coordinates and the external link out of every writer a
  cooperative can call, and an **unclassified column fails closed to
  governance** — so a column added next year is not editable by accident today.

**Geography is reviewed, not self-service.** A region is a lever on future
solidarity allocation, so a cooperative proposes it and an employee applies it
(ADR-232). The verified value is never overwritten by a proposal.

**Craft specialisation is descriptive** (ADR-233). It creates no offer, makes no
product supply-eligible, and `OfferSupplyEligibility` has never heard of it. An
approved offer remains the only authority on what a vendor may supply.

`neverWritableResources()` is unchanged: the ledger, receiving, reservation,
fulfilment, settlement, return, publication, parity, catalogue product,
replenishment, price history, **membership** and the audit log.

**No allocation engine was introduced**, no order was assigned, and P17-B
observation remained `observe` throughout.
