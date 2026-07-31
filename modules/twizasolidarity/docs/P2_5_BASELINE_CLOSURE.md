# P2.5 — Baseline and Test-Data Closure

> Executed 2026-07-31 following the review verdict
> *`P2 PARTIALLY ACCEPTED — TECHNICAL IMPLEMENTATION ACCEPTED, BASELINE CLOSURE REQUIRED`*.
>
> Four objectives: a safe cleanup policy for unused reference data, removal of the
> P2 verification records, a human-review matrix for the nine legacy
> cooperatives, and a formal statement of the no-FK integrity strategy.

---

## 1. What P2 left behind, and why it mattered

P2 ended with three records on the production database:

| Record | Type | State |
| --- | --- | --- |
| `TEST-KHEMISSET` | province | disabled |
| `TEST-TIFLET` | city | disabled |
| `TEST-COOP-01` | cooperative | archived |

P2 documented them and left them in place, because no approved path could remove
them: geography was *disable-only* (ADR-026) and cooperatives are *archive-only*
(ADR-027). The review was right to reject that. A permanent `TEST-` row in a
production table is a trap for whoever reads the data next, and a rule that makes
a clean baseline impossible is a rule with a gap in it.

## 2. The gap, and how it was closed

The rules were not wrong — they were **too broad**. "Never delete" is correct for
data something depends on. It is wrong for a record nothing points at.

Two narrow capabilities were added, each with its own guard:

| Capability | Scope | Guard |
| --- | --- | --- |
| **Guarded deletion** (ADR-030) | region / province / city | zero usage, re-checked in the transaction; seeded regions never |
| **Fixture cleanup** (ADR-032) | cooperatives only, `TEST-` codes only | CLI-only, exact code, archived + inactive + unlinked + unreferenced |

Neither weakens the original guarantee. A referenced record still cannot be
deleted, and a real cooperative still cannot be deleted at all.

## 3. Guarded deletion — the design

```
deleteProvince(id) / deleteCity(id) / deleteRegion(id, protectedCodes)
        │
        ├─ region only: is the code one of the 12 seeded? → PROTECTED_SEED
        │
        └─ guardedDelete()
             ├─ is this a table this repository owns?        → else FAILED
             ├─ START TRANSACTION
             ├─ SELECT … FOR UPDATE                          → gone? NOT_FOUND
             ├─ re-verify the seeded-code guard              → PROTECTED_SEED
             ├─ re-check usage UNDER THE LOCK                → used? BLOCKED_IN_USE
             ├─ delete translations, then the row
             └─ COMMIT                                       → DELETED
```

**Why the usage check sits inside the transaction.** Checking before opening it is
the tempting shortcut and it is wrong: between an operator reading the screen and
clicking delete, another request can attach a city or a cooperative. Re-checking
under `FOR UPDATE`, in the same transaction that performs the delete, is the whole
point of the design.

**Why four outcomes and not a boolean.** `false` cannot tell an operator whether
the record was already gone, is still referenced, or is protected reference data.
`DeletionOutcome` carries the reason and, when blocked, the non-zero dependency
counts, so the message names what is actually in the way.

**Back Office requirements:** POST, the **delete** permission (not merely edit),
and an explicit confirmation. The delete button only renders for a record whose
usage count is zero and, for regions, whose code is not seeded — so the common
case never reaches a refusal.

## 4. Fixture cleanup — five guards

`FixtureCleaner::removeCooperativeFixture()` is **not** a delete feature and
cannot become one:

1. **Context** — refuses any SAPI other than `cli`.
2. **Marker** — refuses any code not starting with `TEST-`.
3. **Exact code** — no wildcard, no pattern argument, no "delete all" mode.
4. **State** — the record must be `archived`, inactive, and carry no external
   link. A linked record represents a human decision; removing it silently would
   discard that decision.
5. **Usage** — zero references, re-checked inside the transaction.

`cooperativeUsage()` is the single registration point where P4 and P5 add their
counts, so the guard strengthens automatically as the schema grows.

Nothing in the Back Office references it — asserted by test.

## 5. Cleanup performed

Order matters: the cooperative referenced the city, which referenced the province.

| # | Action | Path | Outcome |
| --- | --- | --- | --- |
| 0 | *Guard demonstration* — `--cooperative=COOP-ALQODS` | FixtureCleaner | **FAILED** — "does not start with the fixture marker" |
| 1 | Remove `TEST-COOP-01` | FixtureCleaner (CLI) | **DELETED** — id 1 and its 2 translations |
| 2 | Remove `TEST-TIFLET` (now unused) | guarded delete | **DELETED** |
| 3 | Remove `TEST-KHEMISSET` (now unused) | guarded delete | **DELETED** |

No ad-hoc SQL was used at any point.

### Guarded-delete behaviour, demonstrated live

| Case | Outcome |
| --- | --- |
| Delete an **unused** city | `DELETED` |
| Delete an **unused** province | `DELETED` |
| Delete the same record again | `NOT_FOUND` — no crash |
| Delete a province **still used** | `BLOCKED_IN_USE` — `{"cooperatives":1,"cities":1}` |
| Delete a city **still used** | `BLOCKED_IN_USE` — `{"cooperatives":1}` |
| Delete seeded `MA-04` | `PROTECTED_SEED` |
| Delete seeded `MA-01` | `PROTECTED_SEED` |
| Delete a used region with the seed list empty | `BLOCKED_IN_USE` — the usage guard still holds |
| Orphan translations after all of the above | **0** |

## 6. Resulting baseline

| Check | Value | Expected |
| --- | --- | --- |
| `TEST-*` cooperatives / provinces / cities | 0 / 0 / 0 | 0 |
| Seeded regions | **12** | 12 |
| Region translations | **36** | 36 |
| Provinces / cities / cooperatives | 0 / 0 / 0 | 0 |
| Orphan translations (all four lang tables) | **0** | 0 |
| Duplicate region codes | 0 | 0 |
| Integrity checks run | **18** | — |
| Integrity problems | **0** | 0 |
| `TEST-*` diagnostic | **0** | 0 |

Store data unchanged throughout: orders 595 · customers 1071 · products 69 ·
stock_available 77 rows / 19 582 units · `qo_notifications` 540.

Legacy module untouched: `cooperative` 9 · `cooperative_lang` 27 ·
`cooperative_product` 12 · `MAX(date_upd)` still `2026-07-13 19:36:06`.

## 7. Two defects found during verification

Neither was visible to static tests.

1. **`FOR UPDATE` was silently broken.** PrestaShop's `Db::getValue()` and
   `getRow()` append `LIMIT 1`, which is a syntax error after `FOR UPDATE`. Every
   guarded delete failed with a MariaDB 1064. The locking read now uses
   `executeS()`, which appends nothing. (`quickorder` carries a comment about the
   same trap — it is a known PrestaShop sharp edge.)

2. **An error message read like SQL.** `'Refused to delete from an unmanaged
   table.'` tripped the destructive-SQL scanner, because the phrase *delete from*
   appeared in executable code. The message was reworded. A scanner that cannot
   tell prose from a statement is a scanner that will eventually be silenced, so
   the ambiguity was removed rather than the check weakened.

Three test defects were also corrected: the cascade scan and the destructive-SQL
scan now strip comments before scanning, the ownership guard is asserted through
its logic rather than its error string, and the legacy-review check parses each
record's own section instead of counting strings across the whole document.

## 8. New integrity checks

Twelve → **eighteen**. The six added:

| Check | Severity | Purpose |
| --- | --- | --- |
| Test fixture records still present | warning | **Must read 0 on a clean baseline** |
| Non-seeded regions nothing references | warning | Candidates for guarded deletion |
| Disabled geography still used by an active cooperative | warning | Reported from the geography side, so it points at the record to re-enable |
| Archived cooperatives still active | error | Only reachable by direct DB editing |
| External ids without a source | error | Re-checks the `ExternalLink` invariant |
| Orphan translation rows | error | Proves guarded deletion left nothing behind |

Still `SELECT`-only. Still no repair button anywhere.

## 9. Legacy review

All nine records reviewed read-only, each with a recommendation, a confidence and
a pending human decision. Full matrix in `P2_LEGACY_COOPERATIVE_REVIEW.md`.

**Four** are recommended for `create_and_link` at medium confidence — they
self-identify as cooperatives. **Five** need business confirmation, and between
them they hold **10 of the 12** product associations: the commercially important
half of the legacy data is exactly the half whose legal form is unclear. That is
the finding that most justifies not having automated any of it.

No geography was inferred from `id_territoire = 11` — it is a CMS page id, not a
place.

## 10. What P2.5 did not do

- **No P3 entity.** No sales point, storage location, offer, price, stock, batch,
  movement, reservation, fulfilment, settlement, badge or kiosk. Still 9 owned
  tables, 8 of them business tables, schema version 2.
- **No hook.** Still zero.
- **No front-office output.**
- **No schema change to introduce foreign keys** (ADR-031 §7).
- **No import and no link created** — not one `external_source` was populated.
- **No modification of `quickorder`, core, the theme, `cooperativemaker`,
  `orderdeliverydocs` or any existing override.**
- **No standard uninstall** — lifecycle behaviour did not change, so there was
  nothing to re-verify.
- **No general hard delete for cooperatives.** They remain archive-only.

## 11. Known limitations

- **Repair tooling does not exist** (ADR-031 §7). Diagnostics detect
  inconsistencies but nothing corrects them, deliberately. A repair tool is itself
  a destructive capability and needs its own approval — required **before** the
  first bulk import.
- **The nine legacy decisions are pending.** Nothing can be linked until a human
  fills in the *Decision* column and supplies each legal name and region.
- **Guarded deletion has no undo.** A deleted unused record is gone; the database
  backup is the only recovery. This is why the guard is a zero-usage rule and not
  a confirmation dialogue alone.
- **`cooperativeUsage()` is currently empty** because no entity references a
  cooperative yet. It must gain entries in P4 and P5, or the fixture guard silently
  weakens. A test asserts the method exists; no test can yet assert it is complete.
