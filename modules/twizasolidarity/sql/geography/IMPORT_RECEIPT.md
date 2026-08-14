# Production import receipt — GEO-DATA-1C

**The approved composite Morocco reference geography is live in production.**

---

## What was imported

| | |
|---|---|
| **Timestamp** | 2026-08-14 |
| **Operator** | Claude Opus 5, under owner approvals D1–D4 and D8 |
| **Transformer** | `cli/geography-transform-composite.php` |
| **Import driver** | `cli/geography-import-composite.php` (transactional) |
| **Schema** | 24 — **unchanged**; reference-data import is not a migration |
| **Module version** | twizasolidarity 1.14.0 — **unchanged** |

## Source artefacts and integrity

| Source | Artefact | sha256 | Tracked? |
|---|---|---|---|
| **A** | `codes-postaux-localites-2018.xlsx` | `d4565bfb2af29674817bbb2f9f16c8214184d04c52c5d4c98f33ca13ed1ae85c` | external, checksum-pinned |
| **B** | `codes-postaux-quartiers-2018.xlsx` | `1cbf06f99add1467863478f5925f0c756b52a328c979113409a02e727e5ef092` | external, checksum-pinned |
| **C** | `crosswalk-city-province.csv` | `8d6e94c2f900cf1c5a06aa153df1a19a27019a252c8e0947f734dc303230041b` | **repository-tracked** |
| — | agency register (evidence only) | `8f8c9e71c775835f7d82ba982f5b85febafe11f26396651d06c0e8f741286bf4` | external, not imported |

All three verified against `SOURCE_MANIFEST.md` immediately before the import.
**No source changed since governance approval.**

### Derived artefacts actually imported

| File | sha256 |
|---|---|
| `provinces.csv` | `6a3e082ed1da20821afe458c72c1bf20` (md5) |
| `cities.csv` | `6207be603c79f2197ecb4a05458254cc` (md5) |
| `postcodes.csv` | `2300e458b6c20d8af68b3099d40560d1` (md5) |
| `aliases.csv` | `af28948abf46b84e414db11e7c265dc3` (md5) — empty header only |

Re-running the transform from a clean checkout reproduces all four **byte-identically**.

### Licence boundary — unchanged

The ODbL registers remain **external and uncommitted**. Repository-tracked:
the transformer, the import driver, the mapping, the policy, the crosswalk,
the manifests and the tests. The derived database inherits ODbL share-alike;
attribution accompanies any published use.

## Backup

`twiza-db-20260814-222604.sql.gz` — 6 063 871 B, mode 600, **441 tables**,
gzip OK, `Dump completed on 2026-08-14 22:26:07`, **0 bytes** stderr,
md5 `be47f147103d81a3d1731393af863f6b`,
sha256 `3dd12b2259dc784cecf330523194612c8f6910578c5d9f9ba71069fe797d514c`.

Taken immediately before the first geography write.

## Counts

| | before | after |
|---|---|---|
| regions | 12 | **12 — unchanged** |
| provinces / prefectures | 0 | **79** (71 provinces + 8 prefectures) |
| cities | 0 | **1803** |
| postcode mappings | 0 | **2025** |
| aliases | 0 | **0** — D7 deferred |

**Per-source contribution:** Source A 76 provinces, 1769 cities, 1770
postcodes · Source C 3 provinces Source A does not have, plus 5 `area_type`
corrections · Source B 34 cities, 265 postcodes.

**Refused: 0. Referential orphans: 0. Ambiguous mappings: 0.**

**A/B postcode conflicts: 10, mapping removed entirely** — `51050`, `12013`,
`51100`, `86150`, `31052`, `36122`, `50022`, `87052`, `35052`, `34050`. The two
registers name different regions for each, so no administrative level is
unambiguous and nothing is kept.

## Errachidia (D4)

**Applied. 46 Source A rows recovered** — 1 province, 46 localities, 46
postcodes. Errachidia sits in **MA-08 Drâa-Tafilalet**, verified in the live
reference.

Provenance: HCP; **décret n° 2-15-40 du 20 février 2015** (BO n° 6340);
corroborated by the BAM 2011 edition and the agency register, both carrying the
disputed row under the pre-2015 postal region `MEKNES`.

It is **not** a majority rule: `settleProvinceContradiction()` still returns
nothing for a 45-to-1 split, and `appliesTo()` matches on both source and
province, so no other contradiction gains anything.

## Transaction and idempotency

One transaction for all four kinds, revalidated inside it against nine
invariants before commit, with rollback on any failure.

**Imported once, then re-run four more times: 0 applied, everything skipped,
zero semantic drift** across all seven geography tables.

## Verification

**65/65** referential, resolver and performance checks. All nine canonical
urban codes resolve to the right city and region. Ambiguity preserved where the
reference records it. Arabic input resolves nothing — no source supplies Arabic
labels, and nothing transliterates.

**Resolution: 0.0005–0.0224 ms** per address. First map load 63 ms (5 queries
over 3919 rows), then cached for the request.

## Coverage — actual, against live data

| population | before | **after** | projected |
|---|---|---|---|
| all Moroccan addresses (853) | 0.0% | **8.9%** | 8.9% ✓ |
| addresses used by orders (602) | 0.0% | **0.5%** | 0.5% ✓ |
| historical Quick Order (708) | 0.0% | **0.8%** | 0.8% ✓ |
| **QO-GEO-1-compliant (89)** | 0.0% | **80.9%** | 80.9% ✓ |
| created since QO-GEO-1 | — | 0 rows yet | — |

**Every GEO-DATA-1B.1 projection reproduced exactly.**

## What did not change

`ps_address` byte-identical · orders byte-identical · P17-B observations
untouched and still `observe` · seller geography untouched (cooperative #303
unchanged) · quickorder 1.5.0 unchanged · schema 24 · no alias imported · no
Arabic fabricated · no allocation weight, score or ranking.

Zero TEST residue. The 3907 imported rows are **canonical approved reference**,
not fixtures.
