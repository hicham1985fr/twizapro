# GEO-DATA-1B — urban Morocco postcodes and composite source governance

**No schema change · no version change · no production import · 2026-08-14**

**Status: two authoritative sources validated. A third is required, and it is
small. Owner approval needed on seven decisions.**

---

## 1. What GEO-DATA-1 left open

Source A (*Codes postaux des localités*) is authoritative and imports cleanly,
and resolves **0% of order addresses** because it is a rural register. This
phase went looking for the urban half.

## 2. Source B — found, and it is the right shape

| | |
|---|---|
| **Publisher** | Poste Maroc / Barid Al-Maghrib |
| **Portal** | data.gov.ma |
| **Dataset** | *Codes postaux des quartiers* — "codes postaux des quartiers du Maroc (par ville)" |
| **Resource** | `codes-postaux-quartiers-2018.xlsx` |
| **Licence** | **ODbL** · portal modified 2021-12-13 · content September 2018 |
| **sha256** | `1cbf06f99add1467863478f5925f0c756b52a328c979113409a02e727e5ef092` |
| **Shape** | 10 026 rows · `VILLE` · `QUARTIER` · `NOUVEAU CODE POSTAL` |
| **Coverage** | 34 cities · 279 postcodes · **includes the `10` and `20` series** |

## 3. The round codes are official (§9)

This was the question that most needed evidence, and the answer is clean.
Every "round" code customers type appears in Barid Al-Maghrib's own quartiers
register, each naming **exactly one city**:

| code | city | code | city |
|---|---|---|---|
| `10000` | Rabat | `40000` | Marrakech |
| `11000` | Salé | `50000` | Meknès |
| `14000` | Kénitra | `80000` | Agadir |
| `20000` | Casablanca | `90000` | Tanger |
| `30000` | Fès | | |

They are **canonical postal codes for those cities' central quartiers**, not an
ecommerce convention. D6 is therefore not "should we alias them" but "they are
already canonical".

278 of Source B's 279 postcodes name exactly one city. The single exception —
`26450`, shared by Settat and Berrechid — stays **ambiguous**.

## 4. The composite blocker

**Source B carries no region and no province. At all.**

Its only parent column is `VILLE`. So it can be attached to the governed
hierarchy only if something else says which region each city is in, and:

| Source B's 34 cities | |
|---|---|
| attachable via a Source A province name | 23 |
| ambiguous (Errachidia) | 1 |
| **unattachable — no parent anywhere in Source A** | **10** |

And the ten are the ones that matter: **Rabat, Casablanca, Tanger, Agadir,
Oujda, Temara, Mohammadia, El Jadida, Inezgane, Tiflet** — prefecture seats
with no *rural* localities, so they never appear in Source A.

Two distinct causes, and only one is a spelling problem:

- `ELJADIDA` (B) vs `El Jadida` (A) — a cross-source spelling difference that
  identity folding correctly does **not** merge, because inserting a space is a
  judgement rather than a fold;
- Rabat, Casablanca, Tanger, Oujda — genuinely absent from Source A.

## 5. Demand-weighted coverage — the decision metric

Measured read-only, in the resolver's own vocabulary.

| scenario | all addresses (853) | **orders (602)** | historical QO (708) | **QO-GEO-1-compliant (89)** |
|---|---|---|---|---|
| nothing (today) | 0.0% | 0.0% | 0.0% | 0.0% |
| **A only** | 2.3% | **0.0%** | 0.0% | **22.5%** |
| **B only** | 0.0% | 0.0% | 0.0% | **0.0%** |
| **A + B** | 2.5% | **0.0%** | 0.0% | **23.6%** |
| **A + B + crosswalk\*** | 8.9% | 0.5% | 0.8% | **80.9%** |

\* hypothetical: eleven city→province rows, measured but imported nowhere.

Three things follow, and they are not what row counts would suggest.

**Source B alone resolves 0.0% of everything.** A city with no region is
dropped by `LocalityResolution::resolved()`. Ten thousand rows buy nothing
without a parent.

**A+B barely moves — 22.5% → 23.6%** — because the ten biggest cities have no
parent.

**The crosswalk is worth more than either dataset.** Eleven rows take the
compliant population from 23.6% to **80.9%**, +57 points. It is by a wide
margin the highest-value missing piece, and it is also the smallest.

### Top destination cities

| city | count | A | B | A+B | A+B+crosswalk |
|---|---|---|---|---|---|
| **Rabat** | **47** | – | – | – | **exact_city** |
| Casablanca | 3 | – | – | – | **exact_city** |
| Marrakech | 3 | province_only | – | **exact_city** | exact_city |
| Fès | 2 | province_only | – | **exact_city** | exact_city |
| Salé | 2 | province_only | – | **exact_city** | exact_city |
| Kénitra | 1 | province_only | – | **exact_city** | exact_city |

Source B's real contribution is visible here: it upgrades `province_only` to
`exact_city`. But Rabat — 47 of the shop's usable city inputs, more than every
other city combined — needs the crosswalk.

## 6. Errachidia, settled by independent evidence (§13)

| evidence | says |
|---|---|
| HCP, and decree **n° 2-15-40 of 20 February 2015** | Errachidia is in **Drâa-Tafilalet**, and is its capital |
| Source A, 45 rows | `DRAA TAFILALET` |
| Source A, 1 row (line 637, `JBIYEL`, `52476`) | `FES MEKNES` |
| Source A **2011 edition**, same row | `MEKNES` — the **pre-2015 postal region** |
| Agency register, **all** Errachidia agencies | `MEKNES` — same pre-2015 label |

**Diagnosis: line 637 is residue of an incomplete 2015 relabelling.** BAM
renamed its postal regions to the new administrative names; one row kept the
mechanical `MEKNES → FES MEKNES` translation instead of moving to
Drâa-Tafilalet.

The evidence is strong. **All 46 rows remain refused**, and
`CompositeSourcePolicy::settleProvinceContradiction()` returns nothing for a
45-to-1 split — a tool that outvotes its source once will do it again where
nobody is looking. The correction belongs in an owner-approved override with
its provenance, which is decision **D4**.

## 7. Source precedence

| fact | owner |
|---|---|
| region identity | **TWIZA only** — no external source may supply one |
| hierarchy | crosswalk > Source A |
| province identity | Source A > crosswalk |
| city identity | Source A > Source B |
| postcode | Source A > Source B |
| label | Source A > Source B |
| alias | **OWNER only** |

A disagreement between two addressable sources about one postcode resolves to
**ambiguous**, never to a winner. Precedence is order-independent: asking
`winner(fact, A, B)` and `winner(fact, B, A)` gives the same answer.

## 8. Postcode semantics (§16)

| source | semantics | mergeable with a locality code? |
|---|---|---|
| Source A | `locality_postcode` | — |
| Source B | `quartier_postcode` | **yes** — both answer "where is this address" |
| Agencies | `agency_postcode` | **no** — it answers "which office handles it" |
| anything else | `uncertain` | **no** |

**No modelling gap found.** `ts_geo_postcode` can hold A and B together because
both are addressable. The agency register is excluded on semantics, not on
authority — which is also why it is not the answer to the urban gap despite
carrying the `10`/`20` series.

## 9. Pre-2015 postal regions (§6)

The agency register's `REGION_POSTALE` reads `RABAT`, `MEKNES`, `AGADIR` — the
postal regions abolished in 2015. `isCurrentAdministrativeLabel()` returns
**false** for it, so it can never determine a current region. Treating one as
administrative is precisely the error Source A carries on line 637.

## 10. What was not done

No production import. No schema change. No version change. No customer address
touched. No seller geography inferred. No alias imported. No allocation weight,
score or ranking. No ODbL source data committed — only the transformer,
mapping, policy, tests and manifests.

## 11. Limitations

- The crosswalk is **not sourced yet**; the eleven rows used in the projection
  are an analytical device and are imported nowhere.
- Source B has **no Arabic names** either. Arabic input still resolves only
  through owner-accepted aliases.
- Both sources are **2018**.
- Historical order addresses remain unresolvable at ~0% under every scenario;
  only new QO-GEO-1 checkouts benefit.
- `EL KELAA DES SRAGHNAS` would still import as a second province.
