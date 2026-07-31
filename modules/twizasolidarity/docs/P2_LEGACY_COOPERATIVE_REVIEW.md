# P2 — Legacy Cooperative Review

> Read-only survey of `cooperativemaker`'s data, taken 2026-07-31.
>
> **Nothing was imported. No link was created. No legacy row was read into TWIZA,
> modified or deleted.** This document exists so that a human can decide, record
> by record, what to link — which is exactly what P2.12 asks for.

---

## 1. What exists in the legacy module

`cooperativemaker` v1.0.1, installed and active. Three tables:

| Table | Rows |
| --- | --- |
| `<prefix>cooperative` | **9** |
| `<prefix>cooperative_lang` | 27 (9 × 3 languages) |
| `<prefix>cooperative_product` | **12** product associations |

### Available fields

| `cooperative` | `cooperative_lang` |
| --- | --- |
| `id_cooperative`, `id_territoire`, `active`, `position`, `date_add`, `date_upd` | `id_cooperative`, `id_lang`, `name`, `description`, `link_rewrite` |

That is the **entire** field set. There is no legal name, no registration number,
no ICE, no phone, no email, no address, no postal code and no coordinates.

## 2. The 9 records

| # | Name (FR) | AR name | Description FR/AR | Products | Active | `id_territoire` |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | ` Coopérative Al Qods ` | identical to FR | 543 / 211 | 1 | ✅ | 11 |
| 2 | `COOPÉRATIVE ADAR NIGHARIWAN ` | identical to FR | 503 / 242 | 0 | ✅ | 11 |
| 3 | `KILIM MAROCAIN ` | identical to FR | 223 / 115 | 0 | ✅ | 11 |
| 4 | `COOPÉRATIVE ZARABI WIAM ` | identical to FR | 221 / 96 | 1 | ✅ | 11 |
| 5 | `YEMMA CRAFT ` | identical to FR | 435 / 268 | 0 | ✅ | 11 |
| 6 | `COOPÉRATIVE NISSAE AL KHIR ` | identical to FR | 355 / 230 | 0 | ✅ | 11 |
| 7 | `Tazrart Tapis ` | identical to FR | 234 / 154 | 0 | ✅ | 11 |
| 8 | `Soufiane Bronze ` | identical to FR | 226 / 156 | 5 | ✅ | 11 |
| 9 | `Dar Fonoun` | identical to FR | 713 / 471 | 5 | ✅ | 11 |

## 3. Data quality

| Finding | Detail |
| --- | --- |
| **Arabic names are not translated** | **9 of 9** Arabic names are byte-identical to the French. The Arabic *descriptions* are genuinely different text, so someone translated the bodies but copied the titles |
| **Whitespace damage** | **8 of 9** names carry a leading and/or trailing space. `#1` has both |
| **Inconsistent casing** | Four are SHOUTED (`COOPÉRATIVE ZARABI WIAM`), five are title case (`Dar Fonoun`) |
| **Duplicates** | **None.** No two records share a normalised French name |
| **Geography is a CMS page id** | All 9 carry `id_territoire = 11`. That is **not** a geographic entity — it is a CMS page id. `COOPMAKER_TERRITOIRES` maps `11 → Khémisset` and `12 → Bejaâd`, and only `11` is used |
| **Product links** | 12 associations across 4 cooperatives (#1, #4, #8, #9). Five cooperatives have none |
| **Legal identity** | Absent for all 9 — the table has no such column |

## 4. Geography: what can and cannot be inferred

`id_territoire = 11` means **Khémisset**, which sits in **Rabat-Salé-Kénitra
(`MA-04`)**. That inference is safe for the *region*, and it is the only
geographic fact the legacy data supports.

It does **not** establish:

- which province or prefecture each cooperative belongs to — Khémisset is itself
  a province, but nothing says these cooperatives are *in* it rather than merely
  filed under that landing page;
- which city each is in;
- any address or coordinates.

**Do not treat `id_territoire` as a geography column.** It is an editorial
grouping that happens to be named after a place.

## 5. What can be carried across with confidence

| Field | Confidence | Note |
| --- | --- | --- |
| French display name | **High** — after trimming whitespace | Casing should be normalised by a human, not a script |
| French / Arabic description | **High** | Maps to `short_description`; may need shortening |
| Arabic display name | **None** | It is a copy of the French. It must be **written**, not migrated |
| Region | **Medium** | `MA-04` is a reasonable default for all 9, to be confirmed per record |
| Province / city | **None** | Not present in the source |
| `code` | **None** | TWIZA codes must be assigned by a human; the legacy id is not a code |
| Legal name, ICE, registration, phone, email, address | **None** | Not present in the source |
| Active flag | **Low** | All 9 are active in an *editorial* sense. TWIZA `active` means "may supply stock", which is a different question |
| Product associations | **Out of scope** | Product offers are P4. They are **not** part of P2 |

## 6. Proposed manual linking plan

For each legacy record, a human creates a TWIZA cooperative in
**Back Office → TWIZA Solidarité → Coopératives** and sets:

1. **`code`** — assign a stable code, e.g. `COOP-ALQODS`. Never the legacy id.
2. **`legal_name`** — the real registered name. Ask the cooperative; the legacy
   name is a display label, not a legal one.
3. **Display name FR** — the trimmed legacy name, casing normalised.
4. **Display name AR** — **write it**. Do not copy the French.
5. **Region** — `MA-04` unless the cooperative says otherwise.
6. **Province / city** — create the province and city first in the Geography
   screen, then select them. Leave blank if unknown; both are optional.
7. **Status** — start at `draft`. Move to `approved` only once the legal name and
   identifiers are confirmed. Only an approved cooperative can be activated.
8. **Verification** — `unverified` until documents are seen.
9. **External source / id** — set `external_source = cooperativemaker` and
   `external_id = <legacy id>`. This records the provenance and lets the
   integrity check spot the link if the legacy record later disappears.

The link is **informational only**: no foreign key, no cascade, no import
(ADR-025).

## 7. Linking status — to be filled in during review

| Legacy # | Legacy name (FR) | TWIZA code | Status | Decision |
| --- | --- | --- | --- | --- |
| 1 | Coopérative Al Qods | — | not linked | pending review |
| 2 | COOPÉRATIVE ADAR NIGHARIWAN | — | not linked | pending review |
| 3 | KILIM MAROCAIN | — | not linked | pending review |
| 4 | COOPÉRATIVE ZARABI WIAM | — | not linked | pending review |
| 5 | YEMMA CRAFT | — | not linked | pending review |
| 6 | COOPÉRATIVE NISSAE AL KHIR | — | not linked | pending review |
| 7 | Tazrart Tapis | — | not linked | pending review |
| 8 | Soufiane Bronze | — | not linked | pending review |
| 9 | Dar Fonoun | — | not linked | pending review |

**Cooperatives currently in TWIZA:** 1 — `TEST-COOP-01`, the archived P2
verification record (§9 of `P2_MIGRATION.md`). It is deliberately **not** linked
to anything.

**Confirmed manual links:** none.
**Deliberately left unlinked:** none yet — all 9 are awaiting review.

> This table is the P2 gate deliverable. It is filled in by a human during the
> review, not by this project.

## 8. What was explicitly not done

- **No import.** Not one legacy row was copied into `ts_cooperative`.
- **No automatic linking.** No `external_source`/`external_id` was populated.
- **No modification of the legacy tables.** No `INSERT`, `UPDATE` or `DELETE`
  touched `cooperative`, `cooperative_lang` or `cooperative_product`. Their
  schema fingerprints were identical before and after the whole P2 lifecycle run.
- **No whitespace or casing "cleanup"** of the legacy names — correcting another
  module's data is not this project's call.
- **No product association was read into TWIZA.** Product offers are P4.

## 9. A standing risk

`cooperativemaker`'s `sql/uninstall.sql` executes `DROP TABLE` on all three of
its tables (`EXISTING_SYSTEM_RISKS.md` R-03). If it is ever uninstalled:

- TWIZA loses **nothing** — there is no foreign key and no imported data;
- every `external_source = cooperativemaker` link becomes dangling, which the
  **"Broken links to cooperativemaker records"** integrity check reports as a
  warning rather than an error.

That is the designed outcome (ADR-025), and it is why the link is a loose pair
instead of a foreign key.
