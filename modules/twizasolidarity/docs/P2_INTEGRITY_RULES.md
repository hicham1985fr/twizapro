# P2 — Integrity Rules

> The invariants this phase guarantees, where each is enforced, and how a
> violation is surfaced.
>
> **Nothing is ever repaired automatically.** Diagnostics report; humans fix.

---

## 1. Where rules live

| Layer | Responsibility |
| --- | --- |
| **Database** | Uniqueness (`code`, `(external_source, external_id)`), NOT NULL, indexes |
| **Domain** (`GeographyValidator`, `CooperativeValidator`, status classes) | Pure rules, no I/O. Testable without a database |
| **Repository** | Guarded writes: `setActive()` refuses illegal activation, `archive()` forces deactivation, no delete method exists |
| **Controller** | Permission, POST-only, CSRF; delegates validation to the domain |
| **Diagnostics** | Continuous read-only detection of anything that slipped through, or that became invalid later |

The last layer matters: a record valid at save time can become invalid
afterwards — a city gets re-parented, a region is disabled, the legacy module is
uninstalled. Save-time validation alone would never notice.

## 2. Referential rules

**There are no database foreign keys and no cascades in this module.**

| Rule | Enforced at save | Detected continuously |
| --- | --- | --- |
| A province belongs to an existing region | ✅ | ✅ *Provinces linked to a region that no longer exists* |
| A city belongs to an existing region | ✅ | — |
| A city's province, if set, is in the same region | ✅ | ✅ *Cities whose province belongs to a different region* |
| A cooperative belongs to an existing region | ✅ | ✅ *Cooperatives linked to a region that no longer exists* |
| A cooperative's province, if set, is in the same region | ✅ | ✅ *Cooperatives whose province belongs to a different region* |
| A cooperative's city, if set, is in the same region | ✅ | ✅ *Cooperatives whose city belongs to a different region* |
| A cooperative's city, if both set, is in that province | ✅ | — |

Why no FKs: `ON DELETE CASCADE` would let deleting a region silently destroy
cooperatives, and from P5 their stock batches. `ON DELETE RESTRICT` would be
safer but would still tie TWIZA's integrity to tables another module may drop.
The application enforces the rules, and diagnostics prove they hold (ADR-026).

## 3. Deletion rules — guarded since P2.5

| Entity | Delete | Condition | Removal operation |
| --- | --- | --- | --- |
| Region | ✅ guarded | zero usage **and** not one of the 12 seeded codes | disable, or delete when unused |
| Province / prefecture | ✅ guarded | zero usage | disable, or delete when unused |
| City | ✅ guarded | zero usage | disable, or delete when unused |
| Cooperative | ❌ never in normal BO | — | **archive** |

Guarded deletion (ADR-030) re-checks usage **inside the deletion transaction**
under `SELECT … FOR UPDATE`, removes translations and the row together, refuses
any table the repository does not own, and reports four distinct outcomes:
`deleted`, `blocked_in_use`, `not_found`, `protected_seed`. It requires POST, the
delete permission and an explicit confirmation.

Disabling a still-referenced geography row remains **allowed** and warns.
Archiving a cooperative always forces `active = 0`.

The **only** way a cooperative row is ever removed is `FixtureCleaner`
(ADR-032): CLI-only, `TEST-` codes only, exact code, archived + inactive +
unlinked + unreferenced. It is unreachable from the Back Office.

The only `DROP TABLE` in the module is the whitelisted failed-install rollback
(`UNINSTALL_POLICY.md`). Every `delete()` call is scoped by a primary key — a
translation rewrite, or a guarded deletion inside its transaction. There is no
wildcard delete and no cascade anywhere.

## 4. State rules

| Rule | Where |
| --- | --- |
| `status` ∈ {draft, pending_review, approved, suspended, archived} | `CooperativeStatus::isValid()` |
| `verification_status` ∈ {unverified, pending, verified, rejected, expired} | `VerificationStatus::isValid()` |
| **Only `approved` may be `active`** | validator **and** `setActive()` |
| Status changes follow the declared transition table | validator, on edit |
| Archiving forces `active = 0` | `archive()` |
| `archived → draft` is allowed | transition table — an archive is reversible |

## 5. Identity rules

| Rule | Enforcement |
| --- | --- |
| Region code unique | DB unique index + save-time check + *Duplicate region codes* |
| Province code unique | DB unique index |
| Cooperative code unique | DB unique index + save-time check + *Duplicate cooperative codes* |
| Codes match `/^[A-Z0-9][A-Z0-9_-]{1,31}$/` | validators |
| Codes never encode a database id | seeder uses ISO codes; cooperative codes are assigned by a human |
| Display name required in the store default language | validators + *Cooperatives without a name in the store default language* |
| Email / phone **not** unique | deliberate — cooperatives share contacts |

## 6. External link rules

| Rule | Enforcement |
| --- | --- |
| An `external_id` requires an `external_source` | `ExternalLink::isValidPair()` |
| Clearing the source clears the id | `ExternalLink::normalise()` |
| `(external_source, external_id)` unique | DB unique index + *Duplicate external links* |
| A `cooperativemaker` link may dangle | by design — *Broken links…* reports it as a **warning** |
| An unrecognised source is reported | *Unknown external sources* |
| No FK, no import, no modification of the legacy record | ADR-025 |

## 7. Scope rules

`CooperativeValidator::forbiddenFields()` rejects payloads carrying ownership
mode, purchase price, production capacity, product ids, settlement or commission
data, bank details, document paths, CIN, or credentials.

Test 20 additionally asserts that the **`ts_cooperative` table itself** declares
no such column, and that no `ts_product`, `ts_offer`, `ts_stock`, `ts_batch`,
`ts_sales_point`, `ts_storage` or `ts_settlement` table is owned in P2.

## 8. The eighteen integrity checks

Run on the health page. Read-only: `IntegrityRepository` issues `SELECT`
statements only, and test 23 asserts it contains no write statement and no
`->insert(`, `->update(`, `->delete(` or `->execute(` call.

| # | Check | Severity |
| --- | --- | --- |
| 1 | Cooperatives without a name in the store default language | error |
| 2 | Cooperatives linked to a region that no longer exists | error |
| 3 | Provinces linked to a region that no longer exists | error |
| 4 | Cities whose province belongs to a different region | error |
| 5 | Cooperatives whose province belongs to a different region | error |
| 6 | Cooperatives whose city belongs to a different region | error |
| 7 | Active cooperatives sitting on disabled geography | warning |
| 8 | Duplicate external links | error |
| 9 | Broken links to `cooperativemaker` records | warning |
| 10 | Unknown external sources | warning |
| 11 | Duplicate region codes | error |
| 12 | Duplicate cooperative codes | error |
| 13 | **Test fixture records still present** (code starts with `TEST-`) | warning |
| 14 | Non-seeded regions that nothing references | warning |
| 15 | Disabled geography still used by an active cooperative | warning |
| 16 | Archived cooperatives that are still active | error |
| 17 | External ids recorded without an external source | error |
| 18 | Translation rows whose parent record is missing | error |

Each reports a **count**, a **severity**, up to five **sample identifiers**, and
the **admin screen** where it can be corrected by hand.

**Errors** mean the data contradicts itself and something will misbehave.
**Warnings** mean the data is legal but probably not what you meant — a dangling
legacy link is expected once `cooperativemaker` is uninstalled, so it is a
warning by design, not a failure.

Check 13 is the **baseline-cleanliness gate**: a production database must report
zero. Check 18 proves guarded deletion left nothing behind.

**Current state on the development store: 0 problems across all 18 checks.**

> **Superseded count.** P4 added 24 offer checks, taking the health page to **65**.
> P3 added 19 sales-point and storage-location checks, taking
> the health page to **37**. The 18 documented here are unchanged; the new ones are
> described in [P3_INTEGRITY_RULES.md](P3_INTEGRITY_RULES.md).

## 9. What is deliberately not enforced

- **Geographic completeness.** Provinces and cities may be missing; this is not
  an error (ADR-028).
- **A city's province.** Optional by design (ADR-024).
- **Coordinates.** Optional, but must be paired and in range when present.
- **Legal identifiers.** `ICE`, registration and tax numbers are optional in P2;
  they become material at P12, when settlements need an invoiceable counterparty.
- **Contact reachability.** Email format is validated; nothing is sent or probed.
