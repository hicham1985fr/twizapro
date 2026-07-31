# P2 — Legacy Cooperative Review

> Read-only survey of `cooperativemaker`'s data. Surveyed 2026-07-31 (P2),
> expanded into a full decision matrix 2026-07-31 (P2.5).
>
> **Nothing was imported. No link was created. No legacy row was modified or
> deleted.** This document exists so a human can decide, record by record.

---

## 1. What exists in the legacy module

`cooperativemaker` v1.0.1, installed and active. Three tables:

| Table | Rows |
| --- | --- |
| `<prefix>cooperative` | **9** |
| `<prefix>cooperative_lang` | 27 (9 × 3 languages) |
| `<prefix>cooperative_product` | **12** product associations |

### Available fields — the complete set

| `cooperative` | `cooperative_lang` |
| --- | --- |
| `id_cooperative`, `id_territoire`, `active`, `position`, `date_add`, `date_upd` | `id_cooperative`, `id_lang`, `name`, `description`, `link_rewrite` |

There is **no** legal name, registration number, ICE, phone, email, address,
postal code or coordinate anywhere in the source.

## 2. Data-quality findings

| Finding | Count |
| --- | --- |
| Arabic name byte-identical to the French (never translated) | **9 / 9** |
| Leading or trailing whitespace in the name | **8 / 9** |
| Name entirely in capitals | 5 / 9 |
| Duplicate names (normalised) | **0** |
| Records with a French description | 9 / 9 |
| Records whose `id_territoire` is `11` | **9 / 9** |
| Records with product associations | 4 / 9 (12 links total) |

### `id_territoire` is not geography

All nine carry `id_territoire = 11`. That value is a **CMS page id**, not a
geographic entity: `COOPMAKER_TERRITOIRES` maps `11 → Khémisset` and
`12 → Bejaâd`, and only `11` is in use.

> **No TWIZA geography is inferred from it.** A cooperative filed under an
> editorial landing page named after a town is not evidence that the cooperative
> is located there. Every geography cell below reads *unknown*.

---

## 3. Decision matrix

Columns: **Rec.** = recommendation · **Conf.** = confidence · **Decision** = human
decision status.

### ID 1

| Field | Value |
| --- | --- |
| **Original name** | `" Coopérative Al Qods "` |
| **Normalised proposal** | `Coopérative Al Qods` |
| **Data-quality problems** | leading + trailing whitespace; AR identical to FR |
| **Description (FR, 220 ch.)** | "La Coopérative Al Qods vous ouvre les portes d'un univers authentique où le savoir-faire ancestral du tapis marocain…" |
| **CMS territory** | `11` |
| **Geography known?** | **No** |
| **Proposed region / province / city** | unknown / unknown / unknown |
| **Proposed code** | `COOP-ALQODS` |
| **Rec.** | `create_and_link` |
| **Conf.** | **medium** |
| **Reason** | Self-identifies as a cooperative and the description is specific to the entity. Identity is credible; legal name, ICE and region must still be confirmed before the record leaves `draft`. |
| **Decision** | `pending` |

### ID 2

| Field | Value |
| --- | --- |
| **Original name** | `"COOPÉRATIVE ADAR NIGHARIWAN "` |
| **Normalised proposal** | `Coopérative Adar Nighariwan` |
| **Data-quality problems** | trailing whitespace; ALL CAPS; AR identical to FR |
| **Description (FR, 299 ch.)** | Generic text about how a traditional rug is made — not specific to this entity |
| **CMS territory** | `11` |
| **Geography known?** | **No** |
| **Proposed region / province / city** | unknown / unknown / unknown |
| **Proposed code** | `COOP-ADARNIGH` |
| **Rec.** | `create_and_link` |
| **Conf.** | **medium** |
| **Reason** | Self-identifies as a cooperative, so the entity is credible. The description is boilerplate and should not be carried across as a `short_description` without rewriting. |
| **Decision** | `pending` |

### ID 3

| Field | Value |
| --- | --- |
| **Original name** | `"KILIM MAROCAIN "` |
| **Normalised proposal** | `Kilim Marocain` |
| **Data-quality problems** | trailing whitespace; ALL CAPS; AR identical to FR; **name/description mismatch** |
| **Description (FR, 112 ch.)** | "La couture est l'art de créer ou réparer des vêtements en assemblant des tissus…" — about **sewing/clothing**, unrelated to kilims |
| **CMS territory** | `11` |
| **Geography known?** | **No** |
| **Proposed region / province / city** | unknown / unknown / unknown |
| **Proposed code** | *(none proposed)* |
| **Rec.** | `needs_business_confirmation` |
| **Conf.** | **low** |
| **Reason** | The name is a **product type**, not an entity name, and the description is about an unrelated craft. This looks like an editorial/catalogue entry rather than a real cooperative. Confirm whether a legal entity exists at all before creating anything. |
| **Decision** | `pending` |

### ID 4

| Field | Value |
| --- | --- |
| **Original name** | `"COOPÉRATIVE ZARABI WIAM "` |
| **Normalised proposal** | `Coopérative Zarabi Wiam` |
| **Data-quality problems** | trailing whitespace; ALL CAPS; AR identical to FR |
| **Description (FR, 110 ch.)** | "Tapis artisanaux fabriqués à la main, reflétant un savoir-faire ancestral et des motifs traditionnels uniques." |
| **CMS territory** | `11` |
| **Geography known?** | **No** |
| **Proposed region / province / city** | unknown / unknown / unknown |
| **Proposed code** | `COOP-ZARABIWIAM` |
| **Rec.** | `create_and_link` |
| **Conf.** | **medium** |
| **Reason** | Self-identifies as a cooperative; has one product association. Legal name and region still required. |
| **Decision** | `pending` |

### ID 5

| Field | Value |
| --- | --- |
| **Original name** | `"YEMMA CRAFT "` |
| **Normalised proposal** | `Yemma Craft` |
| **Data-quality problems** | trailing whitespace; ALL CAPS; AR identical to FR |
| **Description (FR, 324 ch.)** | "Ce **projet** vise à préserver, valoriser et moderniser le tissage artisanal traditionnel en tant que patrimoine…" |
| **CMS territory** | `11` |
| **Geography known?** | **No** |
| **Proposed region / province / city** | unknown / unknown / unknown |
| **Proposed code** | *(none proposed)* |
| **Rec.** | `needs_business_confirmation` |
| **Conf.** | **low** |
| **Reason** | The description calls it a **project**, not an organisation. A project may be run *by* a cooperative rather than *being* one. Confirm the legal form and whether the counterparty is Yemma Craft or its parent. |
| **Decision** | `pending` |

### ID 6

| Field | Value |
| --- | --- |
| **Original name** | `"COOPÉRATIVE NISSAE AL KHIR "` |
| **Normalised proposal** | `Coopérative Nissae Al Khir` |
| **Data-quality problems** | trailing whitespace; ALL CAPS; AR identical to FR |
| **Description (FR, 244 ch.)** | "Coopérative Nissae Al Khir perpétue l'art ancestral du tapis marocain à travers une fabrication artisanale…" |
| **CMS territory** | `11` |
| **Geography known?** | **No** |
| **Proposed region / province / city** | unknown / unknown / unknown |
| **Proposed code** | `COOP-NISSAEKHIR` |
| **Rec.** | `create_and_link` |
| **Conf.** | **medium** |
| **Reason** | Self-identifies as a cooperative and the description names the entity explicitly. The name suggests a women's cooperative, which may matter for badges later (P16) — worth confirming. |
| **Decision** | `pending` |

### ID 7

| Field | Value |
| --- | --- |
| **Original name** | `"Tazrart Tapis "` |
| **Normalised proposal** | `Tazrart Tapis` |
| **Data-quality problems** | trailing whitespace; AR identical to FR |
| **Description (FR, 153 ch.)** | "Sublimez votre intérieur… **Tazrart Tapis sélectionne** des pièces artisanales…" |
| **CMS territory** | `11` |
| **Geography known?** | **No** |
| **Proposed region / province / city** | unknown / unknown / unknown |
| **Proposed code** | *(none proposed)* |
| **Rec.** | `needs_business_confirmation` |
| **Conf.** | **low** |
| **Reason** | The wording is retail marketing and says the entity **selects** pieces — that describes a reseller, not a producer. A reseller is not a supply counterparty under principle 1. Confirm whether it produces. |
| **Decision** | `pending` |

### ID 8

| Field | Value |
| --- | --- |
| **Original name** | `"Soufiane Bronze "` |
| **Normalised proposal** | `Soufiane Bronze` |
| **Data-quality problems** | trailing whitespace; AR identical to FR |
| **Description (FR, 134 ch.)** | "Soufiane Bronze met en valeur l'héritage artisanal marocain à travers une collection raffinée de produits en cuivre…" |
| **CMS territory** | `11` |
| **Geography known?** | **No** |
| **Proposed region / province / city** | unknown / unknown / unknown |
| **Proposed code** | `COOP-SOUFIANEBRONZE` *(provisional)* |
| **Rec.** | `needs_business_confirmation` |
| **Conf.** | **medium** |
| **Reason** | **The largest supplier in the legacy data — 5 of the 12 product links.** But the name is a person plus a material, which reads as an artisan workshop rather than a cooperative. Commercially important, so confirm the legal form first; if it is not a cooperative, the TWIZA model needs a decision about non-cooperative suppliers. |
| **Decision** | `pending` |

### ID 9

| Field | Value |
| --- | --- |
| **Original name** | `"Dar Fonoun"` |
| **Normalised proposal** | `Dar Fonoun` |
| **Data-quality problems** | AR identical to FR *(the only record with clean whitespace)* |
| **Description (FR, 602 ch.)** | "Dar Fonoun, qui se traduit par « la maison des arts », est bien plus qu'une simple **boutique**. Installée dans une…" |
| **CMS territory** | `11` |
| **Geography known?** | **No** |
| **Proposed region / province / city** | unknown / unknown / unknown |
| **Proposed code** | *(none proposed)* |
| **Rec.** | `needs_business_confirmation` |
| **Conf.** | **low** |
| **Reason** | The description explicitly calls it a **boutique** — a shop, not a producer cooperative. It also holds 5 of the 12 product links, so it matters commercially. Confirm whether it produces, resells, or hosts several cooperatives. |
| **Decision** | `pending` |

---

## 4. Summary

### Ready for manual creation *(identity credible; legal name + region still required)*

| ID | Proposed code | Name |
| --- | --- | --- |
| 1 | `COOP-ALQODS` | Coopérative Al Qods |
| 2 | `COOP-ADARNIGH` | Coopérative Adar Nighariwan |
| 4 | `COOP-ZARABIWIAM` | Coopérative Zarabi Wiam |
| 6 | `COOP-NISSAEKHIR` | Coopérative Nissae Al Khir |

**4 records.** All self-identify as cooperatives. None can be created until a
human supplies the legal name and confirms the region — both are required fields
and neither exists in the source.

### Needs name correction

**All 9.** Eight carry whitespace damage, five are in capitals, and **all nine
have an Arabic name that is a copy of the French**. The Arabic display name must
be **written**, not migrated — TWIZA requires a name in the store default
language, which is Arabic.

### Needs geographical confirmation

**All 9.** `id_territoire = 11` is a CMS page id and is not treated as evidence
of location. Region is mandatory on a TWIZA cooperative, so no record can be
created until someone confirms where each one actually is.

### Possible duplicates

**None.** No two records share a normalised French name. `reject_as_duplicate`
applies to no record.

### Cannot be imported safely without confirmation

| ID | Name | Why |
| --- | --- | --- |
| 3 | Kilim Marocain | Name is a product type; description is about sewing. May not be an entity at all |
| 5 | Yemma Craft | Described as a *project*, not an organisation |
| 7 | Tazrart Tapis | Reads as a reseller ("sélectionne des pièces"), not a producer |
| 8 | Soufiane Bronze | Reads as an artisan workshop; **5 product links**, so commercially significant |
| 9 | Dar Fonoun | Explicitly described as a *boutique*; **5 product links** |

**5 records**, holding **10 of the 12** product associations between them. The
commercially important half of the legacy data is precisely the half whose legal
form is unclear — which is why none of it was imported automatically.

---

## 5. What can and cannot be carried across

| Field | Confidence | Note |
| --- | --- | --- |
| French display name | **High** after trimming | Casing normalised by a human, not a script |
| FR / AR description | **High** | Maps to `short_description`; several are boilerplate and deserve rewriting |
| Arabic display name | **None** | It is a copy of the French. It must be written |
| Region | **None** | Not inferred from `id_territoire` |
| Province / city | **None** | Absent from the source |
| `code` | **None** | Assigned by a human; the legacy id is not a code |
| `legal_name` | **None** | Absent from the source, and required by TWIZA |
| ICE, registration, tax id | **None** | Absent |
| Phone, email, address | **None** | Absent |
| Active flag | **Low** | Legacy `active` is *editorial visibility*. TWIZA `active` means "may supply stock" — a different question |
| Product associations | **Out of scope** | Product offers are P4 |

## 6. Manual linking procedure

For each approved record, in **Back Office → TWIZA Solidarité → Coopératives**:

1. **`code`** — assign a stable code from the matrix. Never the legacy id.
2. **`legal_name`** — the real registered name. Ask the cooperative.
3. **Display name FR** — the normalised proposal from the matrix.
4. **Display name AR** — **write it**. Do not copy the French.
5. **Region** — confirmed with the business, not inferred.
6. **Province / city** — create them in the Geography screen first; both optional.
7. **Status** — `draft` until the legal name and identifiers are confirmed. Only
   an `approved` cooperative can be activated.
8. **Verification** — `unverified` until documents are seen.
9. **External source / id** — `cooperativemaker` + the legacy id. The form shows
   live whether that link resolves, is broken, or is absent.

The link is **informational only**: no foreign key, no cascade, no import
(ADR-025).

## 7. Linking status

| Legacy # | Name (FR) | TWIZA code | Recommendation | Confidence | Decision |
| --- | --- | --- | --- | --- | --- |
| 1 | Coopérative Al Qods | `COOP-ALQODS` | create_and_link | medium | **pending** |
| 2 | Coopérative Adar Nighariwan | `COOP-ADARNIGH` | create_and_link | medium | **pending** |
| 3 | Kilim Marocain | — | needs_business_confirmation | low | **pending** |
| 4 | Coopérative Zarabi Wiam | `COOP-ZARABIWIAM` | create_and_link | medium | **pending** |
| 5 | Yemma Craft | — | needs_business_confirmation | low | **pending** |
| 6 | Coopérative Nissae Al Khir | `COOP-NISSAEKHIR` | create_and_link | medium | **pending** |
| 7 | Tazrart Tapis | — | needs_business_confirmation | low | **pending** |
| 8 | Soufiane Bronze | `COOP-SOUFIANEBRONZE` *(provisional)* | needs_business_confirmation | medium | **pending** |
| 9 | Dar Fonoun | — | needs_business_confirmation | low | **pending** |

**Cooperatives currently in TWIZA: 0.** The P2 verification record was removed in
P2.5 through the guarded fixture path.

**Confirmed manual links: none.**
**Deliberately left unlinked: none yet** — all nine await the decisions above.

> This table is the P2 gate deliverable. Only a human fills in the *Decision*
> column.

## 8. What was explicitly not done

- **No import.** Not one legacy row was copied into `ts_cooperative`.
- **No automatic linking.** No `external_source` / `external_id` was populated,
  and none is proposed on the basis of a similar name.
- **No modification of the legacy tables.** No `INSERT`, `UPDATE` or `DELETE`
  touched them. Row counts (9 / 27 / 12) and `MAX(date_upd)` were identical
  before and after all P2 and P2.5 work.
- **No whitespace or casing cleanup** of the legacy names — correcting another
  module's data is not this project's call.
- **No geography inferred** from `id_territoire`.

## 9. A standing risk

`cooperativemaker`'s `sql/uninstall.sql` executes `DROP TABLE` on all three of
its tables (`EXISTING_SYSTEM_RISKS.md` R-03). If it is ever uninstalled:

- TWIZA loses **nothing** — there is no foreign key and no imported data;
- every `external_source = cooperativemaker` link becomes dangling, which the
  *"Broken links to cooperativemaker records"* check reports as a **warning**,
  not an error.

That is the designed outcome (ADR-025, ADR-031), and it is why the link is a
loose pair instead of a foreign key.
