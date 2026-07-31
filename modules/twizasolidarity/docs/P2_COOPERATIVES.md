# P2 — Cooperatives

> A cooperative is a **supply counterparty and an attribution entity**. It is not
> a seller, not a storefront, and not a marketplace vendor (project principle 1).

---

## 1. What a cooperative is in P2

An administrative record: who they are, where they are, what state their file is
in. Nothing about what they supply, at what price, or in what quantity.

Deliberately **absent**, and enforced absent by the test suite:

| Absent | Arrives in |
| --- | --- |
| Ownership mode (`consignment` / `purchased` / `made_to_order`) | P4 — it belongs to the *offer*, not the cooperative (ADR-029) |
| Purchase / acquisition price | P4–P5 — it belongs to the *batch* (ADR-020) |
| Production capacity | later, if it ever proves real |
| Product linkage | P4 |
| Settlement or commission data | P12 |
| Bank details (IBAN, RIB, SWIFT) | not stored until there is a settlement to pay |
| Document uploads | P16, with badge evidence |
| CIN or any national identifier | never on this entity |

`CooperativeValidator::detectForbiddenFields()` rejects any payload carrying one
of these keys, so scope creep fails a request rather than quietly shipping.

## 2. Tables

| Table | Purpose |
| --- | --- |
| `<prefix>ts_cooperative` | identity, contact, geography, state, external link |
| `<prefix>ts_cooperative_lang` | `display_name` (required in the default language), `short_description` |

Indexed on `code` (unique), `(external_source, external_id)` (unique), the three
geography ids, `status`, `verification_status`, `active` and `external_source`.

**No foreign keys, no cascades** — same reasoning as geography.

## 3. Identity

| Field | Rule |
| --- | --- |
| `code` | **Unique**, `/^[A-Z0-9][A-Z0-9_-]{1,31}$/`. Stable identifier, assigned by a human, never derived from a database id |
| `legal_name` | Required. The registered name, distinct from the display name |
| `display_name_fallback` | Optional plain-text fallback |
| `display_name` (per language) | **Required in the store default language**; other languages optional |
| `registration_number`, `tax_identifier`, `ice` | Optional |
| `phone`, `email`, `website` | Optional; email and URL are format-validated when present. **Not unique** — cooperatives legitimately share a village phone |

## 4. Status and verification

Two independent axes. Both are administrative flags in P2: there is **no workflow
engine, no approval queue and no evidence document**.

**`status`** — `draft` → `pending_review` → `approved` → `suspended` → `archived`

Legal transitions:

| From | To |
| --- | --- |
| `draft` | pending_review, approved, archived |
| `pending_review` | draft, approved, archived |
| `approved` | suspended, archived, pending_review |
| `suspended` | approved, archived |
| `archived` | **draft** |

`archived → draft` is deliberately allowed: an archive is a filing decision, not
a tombstone, and mis-archiving a real cooperative must be correctable without
touching the database by hand.

**`verification_status`** — `unverified` · `pending` · `verified` · `rejected` ·
`expired`.

### The activation invariant

> **Only an `approved` cooperative may be `active`.**

Enforced in the validator *and* in `CooperativeRepository::setActive()`, which
refuses rather than silently producing an active draft. Archiving always forces
`active = 0`.

This matters because from P5 onward, `active` is what later phases will read to
decide whether a cooperative may supply stock. A half-entered draft must never
pass that test.

## 5. No hard delete

**There is no delete action, in the repository, the controller or the UI.**
Archiving is the removal operation (ADR-027).

`CooperativeRepository` has no `delete()`, `remove()` or `destroy()` method. The
only `delete()` calls it makes target the translation table, scoped by primary
key, as part of rewriting a record's translations — the test suite asserts that
every `delete()` call in the file is exactly that.

The reason is forward-looking: from P5 a cooperative is referenced by stock
batches, and from P12 by settlement lines that record what it is owed. Deleting
one would orphan a financial trail. Fixing that rule now costs nothing; fixing it
after a year of settlements would be a data-recovery exercise.

### The one exception, and why it is not one

P2.5 added `FixtureCleaner` (ADR-032) to remove the verification record P2 left
behind. It is **not** a delete feature: it runs from the CLI only, refuses any
code not starting with `TEST-`, requires the exact code, and requires the record
to be archived, inactive, unlinked and unreferenced. No controller calls it and
no route reaches it — asserted by test. It cannot touch a real cooperative even
if asked.

## 6. External link to the legacy module

`external_source` + `external_id`, **informational only**.

- **No database foreign key** to `cooperativemaker` (ADR-025). Its uninstall runs
  `DROP TABLE`, so a real FK would either block that uninstall or cascade into
  TWIZA's data.
- **Invariant:** an `external_id` requires an `external_source`. Clearing the
  source also clears the id, so a half-cleared form cannot leave an orphan id.
- **Unique** on `(external_source, external_id)` — MySQL allows repeated NULLs,
  so unlinked records are unconstrained while linked ones cannot collide.
- **Nothing is imported automatically** and the legacy record is never modified
  or deleted.
- A dangling link is a *warning*, not an error. See
  `P2_LEGACY_COOPERATIVE_REVIEW.md`.

### What the form shows (P2.5)

The edit form resolves the link live and displays one of five states: **link
exists** (with the legacy name), **link broken**, **source recorded but no id**,
**source cannot be checked automatically**, or **record not linked**. Saving a
link already claimed by another cooperative is refused **by name**, before the
unique index fails, so the operator learns which record holds it.

The form states plainly that the link is informational and **not synchronised**:
nothing is imported, no field is ever copied from the legacy record, and that
record is never modified or deleted.

## 7. Back-office screen

**TWIZA Solidarité → Coopératives** (`AdminTsCooperatives`), with its own
employee permissions.

**Listing columns:** code · name · region · city · status · verification ·
active · external link state · updated date.

**Filters:** free-text search (code, legal name, display name) · region · status ·
verification · active · *broken external link only*.

**Actions:** create · edit · activate/deactivate · archive. No delete.

The controller contains **no SQL** — every read and write goes through
`CooperativeRepository` and `GeographyRepository`, which the test suite enforces.
All write actions are POST-only, permission-checked and CSRF-protected.

## 8. Geography consistency

A cooperative requires a **region**. Province and city are optional, but when
given:

- the province must belong to the selected region;
- the city must belong to the selected region;
- if both are given, the city must belong to that province.

Checked in the validator on save, and re-checked continuously by three standing
integrity checks — so a record that becomes inconsistent later (because a city
was re-parented, say) still gets reported.

## 9. Known limitations

- Status changes are unaudited: there is no history of who approved what and
  when. Worth adding when there is a real approval process to audit.
- Verification carries no evidence and no expiry job. `expired` must be set by
  hand until badge evidence arrives in P16.
- There is no merge tool for accidental duplicates. The unique `code` prevents
  exact collisions; near-duplicates are a human review task.
- Contact fields are single-valued — one phone, one email. Real cooperatives
  often have several contacts.
