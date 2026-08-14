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
