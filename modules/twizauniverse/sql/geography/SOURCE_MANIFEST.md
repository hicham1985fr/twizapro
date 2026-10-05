# Morocco geography reference — source manifest

**Status: candidate identified and validated. NOT IMPORTED. Owner approval required.**

This manifest records exactly what was assessed, so a production import is
reproducible and reviewable. **No source data is committed to this repository**
— see *Licence* below.

---

## Candidate source

| | |
|---|---|
| **Publisher** | Poste Maroc / Barid Al-Maghrib — the national postal operator |
| **Portal** | [data.gov.ma](https://data.gov.ma) — Morocco's official open data portal |
| **Dataset** | *Codes postaux des localités* |
| **Dataset page** | `https://data.gov.ma/data/fr/dataset/codes-postaux-des-localites` |
| **Resource used** | `codes-postaux-localites-2018.xlsx` |
| **Resource URL** | `https://data.gov.ma/data/fr/dataset/c90aaa8f-5ad0-41d3-a9d2-f8f87ec538e0/resource/3aa9c2ce-bd68-4f91-86af-d4eeb3b8e6d1/download/codes-postaux-localites-2018.xlsx` |
| **Licence** | Open Data Commons Open Database License (**ODbL**) |
| **Portal last modified** | 2021-12-13 |
| **Data content date** | September 2018 |
| **Acquired for assessment** | 2026-08-14 |
| **sha256 (xlsx)** | `d4565bfb2af29674817bbb2f9f16c8214184d04c52c5d4c98f33ca13ed1ae85c` |
| **Format** | XLSX, one sheet, 1770 data rows |
| **Columns** | `REGION_POSTALE` · `PROVINCE` · `LOCALITE` · `NOUVEAU CODE POSTAL` |
| **Languages** | French/Latin transcription only — **no Arabic** |
| **Scope** | Rural and secondary localities. **Not** urban postcodes — see *Limitations* |

### Companion resources inspected and not used

| Resource | sha256 | Why not used |
|---|---|---|
| `codes-postaux-des-villes-2018.xlsx` | `850f5f85b98b200560805b8ea30db39d30b141b4f9cdfbbac42bc5f73caa951a` | 34 city names, **no postcode column at all** |
| `codes-postaux-agences-2018.xlsx` | `8f8c9e71c775835f7d82ba982f5b85febafe11f26396651d06c0e8f741286bf4` | 2037 **agency** codes. Carries the urban `10`/`20` series the locality file lacks, but its `REGION_POSTALE` uses the **pre-2015 postal regions** (`RABAT`, `AGADIR`), which need a separate and harder mapping. A candidate for a follow-up phase. |
| `codes-postaux-des-localites-fev-2011…csv` | `7ca3de5cd93bfc18c37108b7e1397927c7ab3727a761bd0025a64fc99830f281` | Superseded by 2018, and uses pre-2015 postal region names |

### Licence — the owner decision

ODbL permits reuse and redistribution **with attribution and share-alike**.
Share-alike attaches to a derived *database*, which is what an import would
create. That is a licensing decision about TWIZA's own data, not an engineering
one, so:

- the **source data is not committed** to this repository;
- the **transformer, the mapping, the tests and this manifest are**;
- attribution text must accompany any published use of the derived geography.

## Reproducing the assessment

```bash
# 1. Download the resource (owner action; the module never fetches anything)
curl -L -o codes-postaux-localites-2018.xlsx "<resource URL above>"
sha256sum codes-postaux-localites-2018.xlsx     # must match the manifest

# 2. Convert to CSV with any spreadsheet tool, preserving the four column
#    headers exactly. The transformer refuses a file whose header differs.

# 3. Transform (writes four CSVs; touches no database, makes no request)
php modules/twizasolidarity/cli/geography-transform-bam.php \
    --source=loc2018.csv --out=/some/dir

# 4. Dry run (writes nothing)
php modules/twizasolidarity/cli/geography-import.php --kind=provinces --file=/some/dir/provinces.csv

# 5. ONLY AFTER OWNER APPROVAL — apply, in this order
php modules/twizasolidarity/cli/geography-import.php --kind=provinces --file=… --apply
php modules/twizasolidarity/cli/geography-import.php --kind=cities    --file=… --apply
php modules/twizasolidarity/cli/geography-import.php --kind=postcodes --file=… --apply
php modules/twizasolidarity/cli/geography-import.php --kind=aliases   --file=… --apply
```

## Transform result — measured 2026-08-14

| | |
|---|---|
| source rows | 1770 |
| **regions mapped** | **12 of 12 governed**, from 14 source labels |
| provinces | **75** — matching Morocco's official 13 prefectures + 62 provinces |
| cities | 1723 |
| postcode mappings | 1724, **all unambiguous** |
| aliases | 0 — the source supplies none, and none is invented |
| **refused rows** | **46**, all one province (see below) |
| referential orphans | **0** — every chain closes |
| determinism | two runs, byte-identical output |

### The one contradiction, refused not guessed

`ERRACHIDIA` is labelled `DRAA TAFILALET` (MA-08) on **45** rows and
`FES MEKNES` (MA-03) on **1** — line 637, locality `JBIYEL`, postcode `52476`.
Every 52xxx code in the file belongs to the Errachidia series.

All 46 rows are refused. A 45-to-1 majority is still a guess, and §11 forbids
guessing a parent. **Correct the source row (or supply an owner-approved
override) and re-run**; the transformer will not outvote its input.

### Source spelling defects, folded

The source spells one place several ways: `"TAOURIRT "` / `TAOURIRT`,
`"OUJDA  ANGAD"` / `"OUJDA ANGAD"`, `"BOUARFA FIGUIG "` / `"BOUARFA FIGUIG"`,
`"EL KELÂA DES SRAGHNA"` / `"EL KELAA DES SRAGHNA"`, `M'diq-Fnideq` /
`M'diq Fnideq`. Identity folds whitespace, accents and punctuation exactly as
`GeoNormaliser` does, so one place gets one code.

It folds no further: `EL KELAA DES SRAGHNAS` (plural, 7 rows) stays a **separate
province** from the singular. Merging them is a judgement, not a fold — an owner
decision, not the transformer's.

## Limitations of this source

1. **No urban postcodes.** Measured: the file contains no `10000`, `20000`,
   `30000`, `40000`, `80000` or `90000`, and its prefixes skip the `10` and `20`
   series entirely. It is a rural/secondary-locality register.
2. **No Arabic names.** Arabic city input cannot resolve through canonical
   matching and would need accepted aliases (ADR-235). No transliteration.
3. **No official codes.** Identity is TWIZA-assigned, `TSP-`/`TSC-` prefixed so
   it cannot be mistaken for an administrative code (§13).
4. **2018 content.** Any administrative change since is absent.
5. **Province vs prefecture not distinguished.** The source does not say which,
   so every second-level unit is imported as `area_type = province`.

---

# Source B — urban postcodes (GEO-DATA-1B, 2026-08-14)

| | |
|---|---|
| **Publisher** | Poste Maroc / Barid Al-Maghrib |
| **Portal** | [data.gov.ma](https://data.gov.ma) |
| **Dataset** | *Codes postaux des quartiers* — "Liste des codes postaux des quartiers du Maroc (par ville)" |
| **Dataset page** | `https://www.data.gov.ma/data/fr/dataset/codes-postaux-des-quartiers` |
| **Resource** | `codes-postaux-quartiers-2018.xlsx` |
| **Resource URL** | `https://data.gov.ma/data/fr/dataset/e0093dbf-38f0-440a-91da-ad3f0243f378/resource/7f257007-d512-4a2e-9f7f-ba29ee4ac8b1/download/codes-postaux-quartiers-2018.xlsx` |
| **Licence** | Open Data Commons Open Database License (**ODbL**) |
| **Portal last modified** | 2021-12-13 · content September 2018 |
| **Acquired for assessment** | 2026-08-14 |
| **sha256** | `1cbf06f99add1467863478f5925f0c756b52a328c979113409a02e727e5ef092` |
| **Shape** | 10 026 rows · `VILLE` · `QUARTIER` · `NOUVEAU CODE POSTAL` |
| **Contents** | 34 cities · 279 distinct postcodes · **carries the `10` and `20` urban series Source A lacks** |
| **Semantics** | `quartier_postcode` — addressable, mergeable with Source A's locality codes |
| **Languages** | French/Latin only — **no Arabic**, same as Source A |

## What it does and does not give

**Gives:** every round urban code, each naming exactly one city — `10000`
Rabat, `11000` Salé, `14000` Kénitra, `20000` Casablanca, `30000` Fès, `40000`
Marrakech, `50000` Meknès, `80000` Agadir, `90000` Tanger. These are official
postal codes, not ecommerce convention.

**Does not give: any parent.** No region column, no province column. 10 of its
34 cities — Rabat, Casablanca, Tanger, Agadir, Oujda, Temara, Mohammadia,
El Jadida, Inezgane, Tiflet — have no parent in Source A either, because those
prefectures have no rural localities to appear there.

**Measured consequence: Source B alone resolves 0.0% of every population.**

## Source C — REQUIRED, and not yet sourced

An authoritative **city → province** crosswalk for roughly eleven prefecture
seats. Measured worth: it takes QO-GEO-1-compliant coverage from **23.6% to
80.9%** — more than either postal register contributes, from about eleven rows.

Candidate authorities to assess in a follow-up: HCP's administrative division
publications, the 2015 regionalisation decree schedules, or an official
administrative dataset on data.gov.ma. **Not assessed in this phase.**

## Companion register re-assessed and still excluded

`codes-postaux-agences-2018.xlsx` (sha256
`8f8c9e71c775835f7d82ba982f5b85febafe11f26396651d06c0e8f741286bf4`) carries the
urban series **and** a province column — but its postcodes are **agency office
codes**, a different postal concept from a delivery locality, and its
`REGION_POSTALE` is a **pre-2015 postal region** (`RABAT`, `MEKNES`, `AGADIR`).
Excluded on semantics, not on authority.

Its one genuine contribution is evidentiary: it shows every Errachidia agency
under the pre-2015 label `MEKNES`, which is what identifies Source A's line 637
as relabelling residue rather than a competing classification.

## Composite licence position

Both sources are ODbL from the same publisher. A composite derived database
inherits share-alike from both. Unchanged from Source A's assessment: **no
source data is committed**, and the licensing decision is the owner's.

---

# Source C — administrative crosswalk (GEO-DATA-1B.1, 2026-08-14)

**Artefact:** `crosswalk-city-province.csv` — committed, 10 rows.

| | |
|---|---|
| **Primary authority** | **HCP** (Haut-Commissariat au Plan), through its regional directorates' published composition of each region |
| **Legal basis cited by HCP** | **décret n° 2-15-40 du 20 février 2015**, Bulletin Officiel n° 6340 (5 March 2015) — fixed the 12 regions and the prefectures and provinces composing them |
| **Corroborating authority** | Barid Al-Maghrib **agency register** (`codes-postaux-agences-2018.xlsx`, sha256 `8f8c9e71…`), which carries a province column |
| **Acquired** | 2026-08-14 |
| **Status** | **Proposed. Not imported.** Owner decision **D8**. |

## Why this artefact IS committed while the postal registers are not

It is a **derived mapping of ten factual administrative relationships**, each
with its citation — not a copy of any source's database. §10 permits committing
a derived mapping where the licence allows; ten statements of the form "Rabat is
the seat of the Prefecture of Rabat, which is in Rabat-Salé-Kénitra" are facts
about public administration, recorded with provenance.

The ODbL registers themselves remain uncommitted.

## The ten rows, and their two independent authorities

| Source B spelling | canonical parent | type | region | HCP | BAM agency register |
|---|---|---|---|---|---|
| RABAT | Rabat | prefecture | MA-04 | ✓ | `RABAT` |
| CASABLANCA | Casablanca | prefecture | MA-06 | ✓ | `CASABLANCA` |
| TANGER | Tanger-Assilah | prefecture | MA-01 | ✓ | `TANGER ASSILAH` |
| AGADIR | Agadir Ida-Outanane | prefecture | MA-09 | ✓ | `AGADIR IDA OU TANAN` |
| OUJDA | Oujda-Angad | prefecture | MA-02 | ✓ | `OUJDA ANGAD` |
| TEMARA | Skhirate-Témara | prefecture | MA-04 | ✓ | `SKHIRATE-TEMARA` |
| MOHAMMADIA | Mohammedia | prefecture | MA-06 | ✓ | `MOHAMMEDIA` |
| ELJADIDA | El Jadida | province | MA-06 | ✓ | `EL JADIDA` |
| INEZGANE | Inezgane-Aït Melloul | prefecture | MA-09 | ✓ | `INEZGANE AIT MELLOUL` |
| TIFLET | Khémisset | province | MA-04 | ✓ | `KHEMISSET` |

**Two independent authorities agree on all ten.** No conflicts.

### Spelling reconciliations, explicit and not folded

- `MOHAMMADIA` (Source B) vs **`MOHAMMEDIA`** (HCP, agency register) — differ by
  a letter; they do **not** normalise together, which is exactly why a row is
  needed rather than a fold.
- `ELJADIDA` (Source B) vs **`EL JADIDA`** — differ by a space; a normaliser
  does not insert one.

### Prefecture vs province, preserved

Eight rows are **prefectures** (Rabat, Casablanca, Tanger-Assilah, Agadir
Ida-Outanane, Oujda-Angad, Skhirate-Témara, Mohammedia, Inezgane-Aït Melloul)
and two are **provinces** (El Jadida, Khémisset). No province was invented to
hold a city; Tiflet sits inside Khémisset because that is where it is.

## Coverage this buys — measured, not projected

| population | A + B | **A + B + Source C** |
|---|---|---|
| all Moroccan addresses (853) | 2.5% | **8.9%** |
| addresses used by orders (602) | 0.0% | 0.5% |
| historical Quick Order (708) | 0.0% | 0.8% |
| **QO-GEO-1-compliant (89)** | **23.6%** | **80.9%** |

Ten rows, +57 points on the population that represents future checkouts. The
sourced artefact reproduces the GEO-DATA-1B analytical projection exactly.

## Proposed Errachidia correction — recorded, inert, and separate

Recorded in `CityProvinceCrosswalk::proposedErrachidiaCorrection()`.
`errachidiaCorrectionApplies()` returns **false**, and no transform reads it.

| | |
|---|---|
| source | Source A (`codes-postaux-localites-2018`) |
| province | `ERRACHIDIA` |
| observed | 45 rows `DRAA TAFILALET`, 1 row `FES MEKNES` (line 637, JBIYEL, 52476) |
| authoritative region | **Drâa-Tafilalet / MA-08** |
| provenance | HCP Drâa-Tafilalet; décret n° 2-15-40 — Errachidia is a province of Drâa-Tafilalet and its chef-lieu |
| corroboration | BAM 2011 edition and agency register both carry the row under the **pre-2015 postal region `MEKNES`** |
| classification | pre-2015 postal-region relabelling residue |
| recovers | 46 Source A rows: 1 province, 46 localities, 46 postcodes |
| coverage delta on this shop | **+0.0%** — no customer is in Errachidia; the value is reference completeness |
| status | **proposed, awaiting D4** |

## Reproducing

The HCP regional composition statements are published on each regional
directorate's site under `hcp.ma/region-*`. The corroborating province column is
in the BAM agency register already recorded above. `crosswalk-city-province.csv`
carries the citation for every row; `CityProvinceCrosswalk::load()` refuses any
row whose provenance is empty, names an excluded source class, or quotes an
authority *through* one.
