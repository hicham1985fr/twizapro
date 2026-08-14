# Production import receipt — GEO-DATA-1C

**The approved composite Morocco reference geography is live in production.**

Reproducible record of the first production import. No secrets are recorded here.

---

## Owner approvals acted on

| decision | subject | status |
|---|---|---|
| **D1** | Source A — Poste Maroc *Codes postaux des localités* | **APPROVED** |
| **D2** | Source B — Poste Maroc *Codes postaux des quartiers*, jointly with C | **APPROVED** |
| **D3** | Composite precedence model | **APPROVED** |
| **D4** | Errachidia correction with documented provenance | **APPROVED** |
| **D8** | Source C — HCP / décret n° 2-15-40 administrative crosswalk | **APPROVED** |
| D5 | official bilingual labels | not applicable — no source supplies Arabic |
| D6 | round urban codes | already canonical (GEO-DATA-1B), not aliases |
| **D7** | user-input alias layer | **DEFERRED — nothing imported** |

## Source artefacts

| source | artefact | sha256 | tracked? |
|---|---|---|---|
| **A** | `codes-postaux-localites-2018.xlsx` | `d4565bfb2af29674817bbb2f9f16c8214184d04c52c5d4c98f33ca13ed1ae85c` | external (ODbL) |
| **B** | `codes-postaux-quartiers-2018.xlsx` | `1cbf06f99add1467863478f5925f0c756b52a328c979113409a02e727e5ef092` | external (ODbL) |
| **C** | `crosswalk-city-province.csv` | `8d6e94c2f900cf1c5a06aa153df1a19a27019a252c8e0947f734dc303230041b` | **repository-tracked** |

Every checksum was verified against `SOURCE_MANIFEST.md` immediately before the
import. The ODbL registers remain outside the repository; only the derived
crosswalk, the transformers, the importer and the manifests are tracked.

### Generated intermediate files

| file | sha256 |
|---|---|
| `provinces.csv` | `a516dc980a865fd7219e78e90aed0373d8114ce89035911b2d4d91d1c78a3cde` |
| `cities.csv` | `33bdb5b444b1c4e5c799aaf477ca51bf2e3e29ebefee06a6dd418f952a84f466` |
| `postcodes.csv` | `595b9e61557f91946600aa8283e9785637f9a0f9fd81fa9621beea5992344f4e` |
| `aliases.csv` | `3203414acd603f4e51328ac86df40f42c623bf9f748756bb33cb777d77f3e9be` (header only) |

## Import

| | |
|---|---|
| **timestamp** | 2026-08-14 22:45:27 |
| **transformer** | `cli/geography-transform-composite.php` |
| **importer** | `cli/geography-import-composite.php` (single transaction) |
| **module** | twizasolidarity 1.14.0, schema 24 — **unchanged; this is data, not migration** |
| **backup** | `twiza-db-20260814-222604.sql.gz` · 6 063 871 B · 441 tables · sha256 `3dd12b2259dc784cecf330523194612c8f6910578c5d9f9ba71069fe797d514c` |
| **operator** | Claude Opus 5, under GEO-DATA-1C |

### Counts

| | before | after |
|---|---|---|
| regions | 12 | **12 (unchanged)** |
| provinces / prefectures | 0 | **79** — 71 provinces, 8 prefectures |
| cities / localities | 0 | **1 803** |
| postcode mappings | 0 | **2 025** |
| aliases | 0 | **0 (D7 deferred)** |

### Per-source contribution

| source | provinces | cities | postcodes |
|---|---|---|---|
| A | 76 | 1 769 | 1 770 |
| C | 3 new + **5 `area_type` upgrades** | — | — |
| B | — | 34 | 265 |

### Refusals, conflicts and corrections

| | |
|---|---|
| refused rows | **0** |
| Errachidia rows recovered by D4 | **46** |
| A/B postcode region conflicts | **10 — mapping removed entirely** |
| ambiguous postcode mappings | 0 |
| referential orphans | **0** |
| postcode `00000` | **absent** |

The ten conflicts are codes where the two registers name different regions:
`51050`, `12013`, `51100`, `86150`, `31052`, `36122`, `50022`, `87052`,
`35052`, `34050`. Precedence decides who wins a fact one source can see; it
does not make a contested region unambiguous, so nothing about those codes is
kept.

## Idempotency

Re-run twice after the import: **0 applied, all rows skipped, zero semantic
drift** across all seven geography tables.

## Coverage measured after import

| population | rows | resolved | projected at GEO-DATA-1B.1 |
|---|---|---|---|
| all Moroccan addresses | 853 | **8.9%** | 8.9% |
| addresses used by orders | 602 | **0.5%** | 0.5% |
| historical Quick Order | 708 | **0.8%** | 0.8% |
| **QO-GEO-1-compliant** | 89 | **80.9%** | 80.9% |

Every projection reproduced exactly.

## Verification

65/65 referential, resolver and performance checks · 13 626 twizasolidarity
assertions / 0 · 185 quickorder / 0 · 671 diagnostics / the 3 known unrelated
warnings · resolution 0.02 ms per address on 3 919 reference rows.
