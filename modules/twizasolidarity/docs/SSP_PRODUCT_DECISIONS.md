# SSP-0 — Product-owner decisions

Module `twizasolidarity` 1.6.0 · schema 16 · 2026-08-08

Eight decisions, supplied by the product owner and recorded here as the
authoritative answer to the questions the SSP-0 audit could not answer from
evidence. Each names the ADR that carries it, so a reader who disagrees knows
which decision to reopen rather than which code to change.

**Nothing in this document was implemented.** SSP-0 is documentation and
governance only.

---

## D1 — Materializing an approved product proposal is a manual act

**Decision.** TWIZA staff create or select the canonical PrestaShop product by
hand. The module must **not** `INSERT` into `ps_product` when a cooperative's
product proposal is approved.

```
proposal approved
  → employee creates or selects the canonical catalogue product
  → employee links resulting_id_product
  → proposal becomes `materialized`
  → a draft CooperativeProductOffer may then be created from the accepted terms
```

**Why.** TWIZA owns the canonical catalogue, the retail price, the tax
configuration and publication quality. The audit added three measured reasons:
the module has never written to `ps_product` (zero write statements in 236
files); the store is live; and all 16 active products sit on a US-DC 6% tax
group, which a code-created product would inherit.

**Reversible.** Automated materialization is deferred, not refused. → **ADR-207**

---

## D2 — A cooperative user is a PrestaShop `Customer` plus a TWIZA relation

**Decision.**

```
Customer  ↕  ts_cooperative_user  ↕  ts_cooperative
```

**Forbidden:** PrestaShop `Employee` accounts for cooperatives; a separate
password or authentication system; Multistore as tenant identity.

**Why.** It reuses authentication that is already hardened and already subject
to PrestaShop's own erasure and session handling, instead of inventing a second
credential store. Multistore is excluded because ADR-200 refuses multi-shop and
`ShopScopePolicy::isSupported()` enforces it in code.

The self-service surface stays separate from the Back Office, which remains
TWIZA's administrative and governance surface. → **ADR-203**

---

## D3 — Proposal-to-offer coupling: option C

**Decision.** A product proposal may carry the production and commercial
information needed to *evaluate* it — requested purchase price, preparation and
production lead time, production capacity, capacity period, proposed supply
mode, and any other field already compatible with the offer model.

Those values remain **proposal data** while no canonical product exists.

When TWIZA (1) approves the proposal and (2) manually creates and links the
canonical product, the system may use the approved proposal data to create a
`CooperativeProductOffer(status = draft)`.

**That offer is not approved.** It passes the ordinary independent review.

> **Product proposal approval ≠ offer approval.**

**Why C and not B.** B would place a row in `ts_cooperative_product_offer`
before a valid `id_product` exists. That breaks the unique index
`uq_ts_offer_coop_product_attr` — which keys on `id_product` — and would fire
the `offer_missing_product` diagnostic for every pending proposal. C achieves
the same intent without putting invalid rows in the commercial table.

Traceability proposal → canonical product → draft offer is mandatory and
permanent. → **ADR-205**, **ADR-207**

---

## D4 — TWIZA alone controls the retail price

**Decision.** The cooperative proposes a **purchase price**. It never sets the
customer-facing selling price. No seller-specific public prices are introduced.

For a cooperative-proposed product, TWIZA sets the retail price manually when
the canonical product is created or reviewed.

**Already true in code.** The offer column is named `purchase_price`; there is
no selling-price column anywhere in the 56 owned tables; and the module writes
nothing to `ps_product.price`. → **ADR-207**

---

## D5 — One offer per cooperative × product × combination

**Decision.** The V1 uniqueness rule stands. Multiple concurrent offers for the
same cooperative and product — for instance to represent two supply modes — are
**not** introduced.

**Already enforced.** The unique index `uq_ts_offer_coop_product_attr` covers
(`id_ts_cooperative`, `id_product`, `id_product_attribute`). This decision
changes nothing; it records that the constraint is intentional rather than
incidental.

If operations later need several concurrent offers, that is a separate product
and governance decision. → **ADR-205**

---

## D6 — An inactive catalogue product is not an eligible supply source

**Decision.** `product.active` becomes part of operational product and offer
eligibility.

**The gap it closes, measured.** `AvailabilityRepository::supplyOffers()` does
not join `ps_product` at all, and `AvailabilityEligibilityPolicy` requires
`product_found` — existence — but never activity. A deactivated product
therefore still yields supply options today, and no diagnostic reports it.

**Derived, not mutated.** Ineligibility is computed at read time. `OfferStatus`
is not cascaded and `eligibility_status` is not rewritten, because a
deactivation is usually temporary, happens outside this module's transaction,
and destroying the cooperative's real commercial state would leave nothing to
restore when the product is switched back on.

**Required before SSP-3 ships. Not implemented in SSP-0.** → **ADR-208**

**Implemented in SSP-3A (2026-08-11) → ADR-212.** D6 is unchanged; what changed
is the count. It was written expecting one eligibility read to be corrected;
there were **five**, and the fifth revalidates at approval time rather than
selection time. See [SSP3A_ELIGIBILITY.md](SSP3A_ELIGIBILITY.md).

---

## D7 — Business-entity data is a distinct class from buyer personal data

**Decision.** ADR-109's privacy boundary protects **buyer** personal data.
Cooperative legal and business identity — legal name, ICE, registration number,
tax identifier, legal address, documents, representative contact where
legitimately required — is a different class, and storing it does not breach it.

**Distinct is not public.** Least privilege; tenant isolation; TWIZA-reviewer
access only where required; secure document storage outside the web root;
auditability; no exposure to another cooperative; no public exposure unless
deliberately intended.

**ADR-109 is not rewritten.** → **ADR-206**

---

## D8 — Tax-quality gate

**Decision.** No tax data is corrected in SSP-0. A gate is recorded instead:

> Financial visibility, or cooperative participation in settlement workflows,
> must not be enabled while the catalogue tax configuration is known
> unreliable.

**Evidence.** 16 of 16 active products use the `US-DC Rate (6%)` group.

**Blocks:** SSP-7.
**Does not block:** identity, tenant authorization, catalogue browsing, draft
offers, product proposals, non-financial onboarding.

Tax correction remains business-owned. → **ADR-209**

---

## What none of these decisions changed

The ledger and its accounting invariants · `ActorType` · the publication
governance of EXEC-P15 … EXEC-P19 · ADR-020 · ADR-155 · ADR-200 · ADR-201 ·
ADR-109 · `quickorder` · the theme · PrestaShop core · Pilot 1's records.
