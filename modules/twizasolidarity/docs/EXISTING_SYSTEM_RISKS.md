# Existing System Risks

> Compiled during **P0.5** on 2026-07-31. These are **pre-existing** conditions of the TWIZA store.
> None was created by the TWIZA Solidarity project.
>
> **Nothing in this document was acted upon.** No module was disabled, uninstalled, modified or
> removed; no override was deleted; no orphan table was dropped. Every entry ends with an explicit
> *"Actions not taken"* list so the boundary is auditable.

---

## R-01 — `deleteorders` v1.0.0 — **active in production**

| | |
| --- | --- |
| **Current status** | Installed and **active** (`qb0j_module`: `active = 1`) |
| **Path** | `modules/deleteorders/` |

**Why it matters.** A module whose stated purpose is deleting orders is enabled on a store holding
**595 real orders**. Order deletion in PrestaShop cascades across `order_detail`, `order_history`,
`order_carrier`, invoices and payment records. Once TWIZA Solidarity exists, a deleted order also
orphans `OrderFulfillment`, `FulfillmentItem` and — most seriously — `SettlementItem` rows, meaning
**a cooperative's proven earnings could vanish while the stock movement that consumed the batch
remains**. That is a financial integrity failure, not just a data-cleanliness one.

**Does it affect P1?** **No.** P1 is infrastructure only and creates no business rows. The risk
becomes real from **P10 (Fulfillment)** and is severe from **P12 (Settlements)**.

**Recommended operational control (now).**
- Restrict access: Back Office → Team → Permissions → remove this module's tab from every profile
  except SuperAdmin.
- Agree a written rule that orders are **cancelled by status**, never deleted.
- Ensure a database backup is taken before any bulk order operation (`backup-db.sh`).

**Recommended later remediation (P10+, requires approval).**
- Add a defensive listener that blocks deletion of any order carrying a TWIZA fulfilment, or at
  minimum records a tombstone (order reference, totals, fulfilment and settlement links) into a
  TWIZA audit table before the delete proceeds.
- Preferred end state: uninstall the module once operations confirm it is unused.

**Actions not taken.** Not disabled. Not uninstalled. Not modified. Permissions not changed. No
listener added.

---

## R-02 — `purgeorders` v1.0.0 — **active in production**

| | |
| --- | --- |
| **Current status** | Installed and **active** |
| **Path** | `modules/purgeorders/` |

**Why it matters.** Same class of risk as R-01 but worse in kind: "purge" implies **bulk**
operation. A single mis-click could remove a large slice of order history. Combined with the fact
that — before P0.5 — there was no database backup at all, this was an unbounded-loss risk. It is
now bounded by the backup established in `ROLLBACK_PLAN.md` §2, but a restore still loses every
order placed after the dump.

**Does it affect P1?** **No.** Same reasoning as R-01. Severe from **P12**.

**Recommended operational control (now).**
- Same permission restriction as R-01.
- **Mandatory rule: run `backup-db.sh` immediately before any purge**, and verify the dump trailer.
- Schedule the backup script (daily via cron) so the maximum data loss window is one day.

**Recommended later remediation.** Uninstall once confirmed unused, or gate behind a maintenance
window with a fresh verified backup as a precondition.

**Actions not taken.** Not disabled, not uninstalled, not modified. No cron was created.

---

## R-03 — `cooperativemaker` v1.0.1 — destructive uninstall

| | |
| --- | --- |
| **Current status** | Installed and **active**; owns `qb0j_cooperative` (9 rows), `qb0j_cooperative_lang`, `qb0j_cooperative_product` (12 rows) |
| **Evidence** | `modules/cooperativemaker/sql/uninstall.sql` contains three unconditional `DROP TABLE IF EXISTS` statements |

**Why it matters.** Uninstalling this **editorial** module executes `DROP TABLE` on all three
cooperative tables. Today that loses 9 cooperative descriptions — recoverable content. The danger
is architectural: if TWIZA Solidarity were to store commercial data (acquisition prices,
settlements, batch ownership) in those tables, **an unrelated editorial module's uninstall would
silently destroy financial history.**

This is precisely why **ADR-004** was decided the way it was: `TsCooperative` is an independent
entity with a *nullable* foreign key to the editorial record. The FK must be nullable and the
TWIZA side must degrade gracefully when the editorial record disappears.

**Does it affect P1?** **No.** But it is a **hard design constraint on P2 (Cooperatives)**: P2 must
never place a `NOT NULL` foreign key onto `qb0j_cooperative`, and must never write business data
into `cooperativemaker`'s tables.

**Recommended operational control (now).**
- Do not uninstall `cooperativemaker`. Disabling it is safe; uninstalling is not.
- The 9 rows are captured in the database backup taken in P0.5.

**Recommended later remediation.**
- In P2, implement the link as `id_cm_cooperative INT NULL` with a consistency report that flags
  broken links rather than failing.
- Optionally propose an upstream fix making `cooperativemaker`'s uninstall non-destructive by
  default — **separate, explicitly approved work**, not part of this project.

**Actions not taken.** Module not disabled, not uninstalled, not modified. `uninstall.sql` not
edited. No table renamed, copied or dropped.

---

## R-04 — `ets_marketplace` v3.8.6 — orphan override and orphan tables

| | |
| --- | --- |
| **Current status** | Installed but **inactive** (`active = 0`) |
| **Orphan override** | `override/classes/PaymentModule.php` — **still present and live on disk**, dated 2026-03-24, attributed to `ets_marketplace` v3.8.6 |
| **Orphan tables** | ~40 tables matching `qb0j_ets_mp_*` |

**Why it matters — two distinct problems.**

*The override.* PrestaShop's override autoloader loads `override/classes/PaymentModule.php`
**regardless of whether the owning module is active**. The file currently declares only
`public $errors = [];`, so its runtime effect is benign today. But it means the `PaymentModule`
override slot is **already occupied**. Any future attempt to override `PaymentModule` — a natural
temptation when integrating order creation — would collide with a class already redefined by a
disabled module. This is independent confirmation that the project's no-override rule (ADR-011,
principle 16) is correct, and it removes overriding as a fallback option entirely.

*The tables.* ~40 orphan tables represent a **classic multi-vendor marketplace** data model —
sellers, per-seller commissions, withdrawals, seller orders. That is conceptually the *opposite* of
the TWIZA model, where the customer buys from TWIZA and cooperatives are supply-and-attribution
entities, not storefronts (principle 1). Their presence invites future confusion about which model
is authoritative, and about whether `ets_mp_seller` and `ts_cooperative` should be reconciled. They
should not be.

**Does it affect P1?** **No** for the tables. **Indirectly yes** for the override: P1 must confirm
that `twizasolidarity` adds no override and that its presence does not interact with the existing
one. That is a check, not a change.

**Recommended operational control (now).**
- Do **not** delete the override file: on this store the owning module is merely disabled, not
  uninstalled, and removing the file could break a future re-enable. Leave it and document it.
- Do **not** drop the orphan tables: they are the only remaining record of any historical
  marketplace data, and dropping 40 tables is exactly the destructive operation the safety rules
  forbid. They cost ~a few MB.
- Record in the team's conventions that `PaymentModule` must never be overridden.

**Recommended later remediation (requires approval and a verified backup).**
1. Confirm with the owner that `ets_marketplace` will never be re-enabled.
2. Export the `qb0j_ets_mp_*` tables to an archive dump stored outside the web root.
3. Only then, uninstall the module cleanly through the Back Office so it removes its own override
   and tables through its own uninstall routine — **never by hand-deleting files or tables.**

**Actions not taken.** Module not enabled, not disabled further, not uninstalled. Override file not
read into any runtime, not edited, not moved, not deleted. No `ets_mp_*` table was dropped,
truncated, renamed or exported.

---

## R-05 — `modules/orderdeliverydocs/` — embedded git repository *(discovered in P0.5)*

| | |
| --- | --- |
| **Current status** | Installed and **active**; contains its own `.git` directory |
| **Effect** | Recorded in the P0.5 baseline commit as a **gitlink**, so the module's file contents are **not** in the baseline |

**Why it matters.** This module has **no filesystem rollback protection**. If its files are damaged,
`git checkout` cannot restore them — the baseline commit stores only a pointer. It is the single
blind spot in an otherwise complete code baseline.

**Does it affect P1?** **No.** P1 does not touch this module. But it weakens the safety net that
P0.5 exists to establish, so it is recorded as an open gap rather than a solved problem.

**Recommended operational control (now).** ✅ **Applied in P0.5** —
`/home/u811419378/twiza-backups/orderdeliverydocs-20260731.tar.gz` (107 entries, verified, 0600).
Re-run after any change to this module:

```bash
tar -czf /home/u811419378/twiza-backups/orderdeliverydocs-$(date +%Y%m%d).tar.gz -C /home/u811419378/domains/twiza.pro/public_html modules/orderdeliverydocs
```

**Recommended later remediation.** With the owner's consent, remove the nested
`modules/orderdeliverydocs/.git` and re-commit so the contents join the baseline — or keep it as a
genuine submodule with a recorded remote. Either way it is a deliberate decision, not a silent fix.

**Actions not taken.** The nested `.git` was **not** removed. The module was not modified, not
disabled, not archived automatically.

---

## R-06 — Catalogue data quality *(context for R-01/R-02 severity)*

| | |
| --- | --- |
| **Tax configuration** | **65 of 69 products** assigned to tax rules group *"US-DC Rate (6%)"* — a demo-data leftover. Morocco's groups (20% / 14% / 10% / 0%) exist and are **unused**. 4 products have no tax group |
| **Product identifiers** | **Zero** products carry a `reference`, `ean13` or `upc` |

**Why it matters.** Any HT/TTC margin computed today is arithmetically wrong, which makes
cooperative settlement figures wrong. Missing references make in-store barcode scanning impossible
and make batch identification depend entirely on TWIZA's own `batch_ref`.

**Does it affect P1?** **No.** Per the corrected gate in `DECISIONS.md` ADR-017, this is a
data-quality risk that blocks **financial validation and pilot release**, not infrastructure work.
It blocks acceptance of **P12 (Settlements)** and in-store scanning in **P15**.

**Recommended operational control (now).** Treat as a business task with a named owner and a
deadline ahead of P12. Correcting taxes changes displayed prices, so it needs a commercial decision
about whether prices are TTC-inclusive.

**Recommended later remediation.** A reviewed, backed-up, batched correction performed by the store
owner — never an automatic mass update.

**Actions not taken.** **No tax was changed.** No product was modified. No reference, EAN or UPC was
generated or written. No mass update of any kind was executed.

---

## Summary

| ID | Risk | Blocks P1? | First phase genuinely at risk |
| --- | --- | --- | --- |
| R-01 | `deleteorders` active | No | P10, severe at P12 |
| R-02 | `purgeorders` active | No | P10, severe at P12 |
| R-03 | `cooperativemaker` destructive uninstall | No | **Design constraint on P2** |
| R-04 | `ets_marketplace` orphan override + tables | No | Confirms no-override rule; check in P1 |
| R-05 | `orderdeliverydocs` embedded git repo | No | Ongoing rollback blind spot |
| R-06 | Tax configuration + missing references | No | **P12** (and P15 scanning) |

**None of these six risks blocks P1.** Three of them (R-01, R-02, R-06) must be resolved before the
financial phases, and R-03 is a permanent design constraint rather than a task to complete.
