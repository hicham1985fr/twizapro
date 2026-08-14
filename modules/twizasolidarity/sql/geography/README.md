# Moroccan geography reference — import specification

**Status: awaiting an owner-supplied dataset.**

This directory holds the exact shape a Moroccan province / city / postcode /
alias dataset must have to be imported into TWIZA. It holds **no data**, and
P17-B.2 deliberately did not create any.

## Why there is no data here

§5 and §33 of the P17-B.2 brief forbid populating national reference geography
from memory, and the repository was searched before that rule was applied. What
exists:

| Source | Verdict |
|---|---|
| `src/Infrastructure/Installation/RegionSeeder.php` | The **12 regions**, accepted at P2. Authoritative, already installed, untouched by P17-B.2. |
| `modules/landingpagecod/.../PromptBuilder.php` | A prompt hint naming 20 cities. It is instruction text for a language model, not a dataset — no codes, no parents, no postcodes. |
| `modules/twizacontent/twizacontent.php` | Editorial copy that mentions one province in a sentence. |
| `module_expemplaire/ets_marketplace/sample-import-file.csv` | Third-party module. Out of bounds, and it is a product sample rather than geography. |
| PrestaShop `state` table | **0 rows** for Morocco. `contains_states` is off, and no address on this shop carries a state. |

Nothing above is an authoritative province, city or postcode list, so the
reference tables were created empty and the phase stopped short of filling them
(ADR-238).

## The four files

Import in this order — a city needs its province, a postcode needs its city, an
alias needs its target:

```
provinces → cities → postcodes → aliases
```

Header rows are generated from the parser itself, so they cannot drift:

```bash
php modules/twizasolidarity/cli/geography-import.php --templates=/some/dir
```

### `provinces.template.csv`

```
province_code,region_code,area_type,name_fr,name_ar,name_en,position
```

- `province_code` — a stable identifier, `[A-Z0-9][A-Z0-9_-]{1,31}`. Suggested
  convention `MA-06-CAS`. **Not** the display name (§6).
- `region_code` — must be one of the twelve already installed: `MA-01` … `MA-12`.
- `area_type` — `province` or `prefecture`. Blank means `province`. The two are
  the same administrative level for the resolver (§4).
- At least one of `name_fr` / `name_ar` is required.

### `cities.template.csv`

```
city_code,region_code,province_code,name_fr,name_ar,name_en,postal_code,position
```

- `province_code` may be blank if genuinely unknown; the resolver will then
  answer `exact_city` with a NULL province, and a diagnostic counts those rows.
- `postal_code` is the city's *principal* postcode and is optional. It does not
  create a postcode mapping — use `postcodes.csv` for that, because one postcode
  can cover several localities and a city column cannot say so.
- No latitude or longitude column exists. This phase computes no distance (§19)
  and does no geocoding (§5).

### `postcodes.template.csv`

```
postcode,region_code,province_code,city_code,is_ambiguous
```

- `postcode` — exactly five digits.
- `is_ambiguous` — `1` when the postcode covers more than one locality. Then
  `city_code` **must be blank**: an ambiguous postcode keeps its region and
  gives up its city (§9). A row with both is refused.
- **`00000` is refused.** It is not a postcode; `quickorder` writes it as a
  literal default on every address its checkout creates, and 706 of this shop's
  853 Moroccan addresses carry it. A mapping for it would resolve four fifths of
  the shop to one region at the highest confidence the resolver has.

### `aliases.template.csv`

```
scope,target_code,alias
```

- `scope` — `city`, `province` or `region`.
- One alias maps to exactly **one** target within its scope. A file containing
  two targets for the same alias is refused whole (§8).
- Cross-script equivalence lives here and only here. `الدار البيضاء → CASABLANCA`
  is an alias somebody accepted; the module transliterates nowhere (§7).
- Seed aliases from evidence, not imagination. `cli/geography-coverage.php
  --suggest` lists the near-misses actually present in this shop's addresses.

## How to import

Validation is separate from writing, and a file that fails any check imports
**nothing**:

```bash
php modules/twizasolidarity/cli/geography-import.php --kind=provinces --file=provinces.csv
php modules/twizasolidarity/cli/geography-import.php --kind=provinces --file=provinces.csv --apply
```

## Before it is worth doing

Measured on 2026-08-14 against this shop's real data:

| | all addresses | delivery addresses on orders |
|---|---|---|
| Moroccan | 853 | 602 |
| informative postcode | 37 (4.3%) | 3 (0.5%) |
| usable city name | 95 (11.1%) | 2 (0.3%) |
| **either — the ceiling on any resolver** | **99 (11.6%)** | **4 (0.7%)** |

A complete, perfect national dataset would resolve at most **0.7%** of the
addresses attached to orders, because `quickorder`'s one-page checkout collects
no postcode and defaults the city to `-`. The dataset is necessary and it is not
sufficient; the address form is the larger of the two problems.

Re-measure with:

```bash
php modules/twizasolidarity/cli/geography-coverage.php --orders
```
