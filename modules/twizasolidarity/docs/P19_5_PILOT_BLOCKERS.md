# P19.5 — Pilot blockers, classified

Every item below was **measured**, not assumed. No business data was corrected.

| Class | Meaning |
| --- | --- |
| **Business-owned** | a person outside engineering must decide or supply it |
| **Configuration-owned** | a setting exists and is unset or wrong |
| **Code-owned** | something must be built or changed |
| **Governance-owned** | a decision has been taken and stands |
| **Operational** | a working practice or environment gap |

---

## 1. Tax — merchant PrestaShop configuration, not a module blocker

**Class: Business-owned. NOT a twizasolidarity blocker (ADR-275).**

**Re-measured 2026-08-27**, and both the figure and the classification below
had gone stale. The catalogue had grown roughly thirteen-fold since this
document was written:

| | then (2026-08-13) | now (2026-08-27) |
|---|---|---|
| active products | 69 | **910** |
| on `US-DC Rate (6%)` | 16 | **23** |
| **with no tax rule group at all** | not recorded | **887** |

The earlier wording — *"blocks anything computing money"* — is **withdrawn**.
Product taxation is governed entirely by native PrestaShop (ADR-224, ADR-275):
tax rule groups, tax rules, address resolution and order computation. This
module consumes the values PrestaShop stores and never recomputes them, never
infers a missing group, and never treats the absence of one as an eligibility
condition. Verified in code: `TaxCalculator`, `TaxManager` and `getTaxes`
appear in zero files, and both tax diagnostics are non-blocking warnings.

**Does it block THIS pilot?** No — and not for the reason first given. The
managed inventory pilot publishes a quantity and excludes settlement, but even
where money is computed the authority is PrestaShop's.

**Must not** be corrected automatically. It is merchant catalogue
configuration: if a merchant wants tax applied to a product, they configure it
natively.

**What is still worth surfacing.** A genuinely invalid financial state on an
*actual order* remains an operational issue if it is ever found. What is closed
is the *catalogue* question.

## 2. No product reference, EAN or UPC

**Class: Business-owned.** Measured: **69 of 69** products carry none of the
three.

Blocks in-store scanning, which is `PRODUCT-P15` and out of scope.

**Does it block this pilot?** No — the runbook selects a product by
`id_product`.

## 3. No isolated test environment

**Class: Operational.** The pilot runs on the live store.

This is the most serious *operational* item, and it is inherent to the pilot
being real. Mitigation is procedural, not technical: small quantity, a product
with no sales velocity, a short applied window, and verify-before-revert
(runbook steps 13–15).

## 4. Media not in Git or the database backup

**Class: Operational.** Measured: 121 MB + 30 MB + 19 MB in module upload
directories, with 3 ignore rules covering them.

**Does it block this pilot?** No. The pilot creates no media.

It does mean a full restore would not restore images — relevant to disaster
recovery, not to this pilot.

## 5. `TS_DEFAULT_SALES_POINT_ID` empty

**Class: Configuration-owned.** Measured: present, empty.

**Does it block this pilot?** No. The runbook names the sales point explicitly
at every step. The default matters for the checkout path, which is out of scope.

**Do not set it** during the pilot — it would change behaviour nothing here
verifies.

## 6. Contract-entry configuration absent

**Class: Configuration-owned.** Measured: `TS_CONTRACT_ENTRY_POINT` and
`TS_CONTRACT_REQUIRED` **do not exist** as configuration rows.

Consequence: `hookDisplayProductAdditionalInfo` returns immediately; no cart
context, no plan token, no reservation is created for any real order.

**Does it block this pilot?** No — and it is a **safety property here**. With
the entry point off, a real purchase during the pilot cannot half-create TWIZA
records. It blocks the *next* pilot (a real linked order), not this one.

**Must not** be enabled by this phase (explicit no-code boundary).

## 7. Unresolved quickorder proofs

**Class: Business-owned + Code-owned (split).** Six proofs open since P9.
Proofs 4 and 13 require changes **inside `quickorder`**, which the standing
constraints forbid this project from making.

**Does it block this pilot?** No — no order is placed through TWIZA.

## 8. Empty production ledger

**Class: Operational — and it is the pilot's purpose.** Measured: 0
cooperatives, 0 batches, 0 movements.

This is not a blocker. Filling it with one real cooperative and one small real
batch **is** the pilot, and it is precondition #1 for ever reconsidering
ADR-201.

## 9. Multi-shop refusal

**Class: Governance-owned.** ADR-200. Measured: **1 shop** — the installation is
supported.

Not a blocker today. It becomes one the moment a second shop is created, and
publication would then refuse outright.

## 10. `authoritative_twiza` refused

**Class: Governance-owned.** ADR-201, with six preconditions.

Not a blocker: the pilot uses `advisory`, which is built, accepted and proven
live.

---

## The one risk that is specific to this pilot

**Between step 13 (apply) and step 15 (revert), a real product's quantity is
customer-visible on a live store.**

If a customer buys during that window:

1. PrestaShop decrements `stock_available` normally;
2. TWIZA's ledger does **not** know — there is no contract entry point (item 6);
3. at revert, `PublicationRecoveryPolicy` / ADR-193 sees `current !=
   published` and **refuses to restore that line** — correctly, because
   restoring would overwrite a real sale.

The publication would then be **partially reverted**, and the pilot could not
return the store to its exact prior state by itself.

**Mitigations, all procedural:**

- choose a product with no recent sales;
- keep the quantity small and the window to minutes;
- run step 14 (verify) immediately before step 15 (revert);
- if a line refuses to revert, **stop and report** — do not correct it by hand.

## Summary

| Blocker | Class | Blocks this pilot? |
| --- | --- | --- |
| Tax group | Business | No |
| No reference/EAN/UPC | Business | No |
| No isolated environment | Operational | No — but it is the main risk |
| Media outside backup | Operational | No |
| `TS_DEFAULT_SALES_POINT_ID` | Configuration | No |
| Contract entry absent | Configuration | No — protective here |
| quickorder proofs | Business + Code | No |
| Empty ledger | Operational | No — it is the purpose |
| Multi-shop | Governance | No — 1 shop |
| `authoritative_twiza` | Governance | No — advisory is used |

**Nothing in this list blocks the managed inventory pilot as scoped.** Every
item blocks something *outside* that scope.
