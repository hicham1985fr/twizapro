# Uninstall Policy

> Implements ADR-021. Enforced in code by
> `Twiza\Solidarity\Infrastructure\Installation\UninstallPolicy`.

---

## The three levels

| Level | Operation | Removes | Retains | Available |
| --- | --- | --- | --- | --- |
| **1** | **Disable** | Nothing | Everything | Always |
| **2** | **Standard uninstall** | Technical registrations only | All business data, the schema registry | Always — this is the default |
| **3** | **Destructive purge** | Business tables and data | Nothing | **Not implemented** |

The guiding rule, from project principle 19:

> Uninstalling a module is an operational act. Destroying a cooperative's settlement history is a
> business act. **They must never be the same button.**

---

## Level 1 — Disable

Removes nothing at all. Hook registrations stop firing; configuration, schema, tabs and data remain
untouched. Re-enabling restores full function with no reinstall.

The tab is deliberately **not** deleted on disable. PrestaShop hides a disabled module's tab on its
own, and deleting the row would drop the employee permission rows attached to it — which a later
re-enable cannot restore.

Verified live: `active` moved 1 → 0 → 1 with every other counter unchanged.

## Level 2 — Standard uninstall

### Removed

| Item | Detail |
| --- | --- |
| Hook registrations | Owned by this module. P1 and P2 register none, so this is currently a no-op |
| Tabs `AdminTwizaSolidarity`, `AdminTsCooperatives`, `AdminTsGeography` | Removed by `TabInstaller::remove()`, children first; idempotent when already absent. Guarded against removing a tab this module does not own |
| `TS_MODULE_VERSION` | Marked `remove` in the configuration inventory |
| `TS_LOG_LEVEL` | Marked `remove` |
| The module row | Handled by PrestaShop core via `parent::uninstall()` |

### Retained

| Item | Why |
| --- | --- |
| **Every business table and row** | Principle 19. **P2 has 8** — geography and cooperatives. Verified live: 12 regions, 36 translations, 1 province, 1 city and 1 archived cooperative all survived a standard uninstall |
| `<prefix>ts_schema_version` **and its history** | It is the retained-schema signal. Deleting it would make a later reinstall believe it is starting fresh and re-apply migrations |
| `TS_SCHEMA_VERSION` | Fallback mirror, so schema state survives even if the table is later lost |
| Employee permissions | Where PrestaShop keeps them |

### Safety properties

- **No wildcard deletion.** `ConfigurationInstaller::removeKey()` refuses any key outside its
  declared inventory. There is no `DELETE ... WHERE name LIKE 'TS_%'` anywhere.
- **No table is dropped.** Standard uninstall has no code path that reaches `dropCreatedTable()`.
- **Unknown structures are never touched.** If a `ts_*` table exists that the module does not
  declare in `OWNED_TABLES`, it is ignored, not removed.
- **Failures are reported, not swallowed.** Every failure adds a module error and `uninstall()`
  returns false.

Verified live (P1 and again in P2): after uninstall the module row and all tabs were gone,
`TS_MODULE_VERSION` and `TS_LOG_LEVEL` were gone, and **every table** — the schema registry with its
history rows plus every geography and cooperative row — survived, along with `TS_SCHEMA_VERSION`.

**As of P5** the retained set is **18 tables**: 1 technical + 17 business, now
including `ts_stock_batch` and the append-only `ts_stock_movement` — a stock
ledger is business history of the same kind as the price journal, and an
operational act must never destroy it. It also includes
`ts_cooperative_product_offer` and the append-only `ts_offer_price_history` —
an acquisition-price journal is exactly the kind of financial history a standard
uninstall must never destroy. It also includes
`ts_sales_point`, `ts_sales_point_lang`, `ts_sales_point_hours`, `ts_storage_location` and
`ts_storage_location_lang`. `TS_DEFAULT_SALES_POINT_ID` is classified `remove` — it is a
pointer, not data, and the sales points it named survive the uninstall.

## Level 3 — Destructive purge — NOT IMPLEMENTED

`UninstallPolicy::PURGE_IMPLEMENTED === false`, and `isAvailable(LEVEL_DESTRUCTIVE_PURGE)` always
returns `false`.

There is deliberately:

- **no accessible destructive button** — the health page renders the reason it is unavailable;
- **no automatic table drop**;
- **no query parameter** that enables one;
- **no hidden configuration** that activates one;
- **no `DROP TABLE`** against a business table anywhere in the module.

### The one guarded DROP, and why it is not a purge

`SchemaInstaller::dropCreatedTable()` contains a single `DROP TABLE IF EXISTS`. It is not a purge
because:

1. it is **whitelisted** — the name must appear in `SchemaInstaller::OWNED_TABLES`;
2. it is **shape-validated** against `/^[a-z0-9_]+$/`, so a corrupted journal cannot become an
   arbitrary DROP;
3. it is **reachable only** from `Installer::rollbackFailedInstall()`, within a single failing
   install attempt;
4. it only ever fires for a table that **that same attempt created** — a table journalled as
   *adopted* is never passed to it.

Test 9 asserts there is exactly one such statement in the whole module, that it carries the
whitelist guard and the shape check, and that no other file contains `TRUNCATE`, `DELETE FROM`,
`DROP DATABASE`, `DROP COLUMN` or an unguarded `DROP TABLE` in executable code.

---

## How this policy applies to business tables

These rules were fixed in P1, before there was data to lose. **P2 is the first phase they actually
bind**, and the live uninstall/reinstall cycle confirmed every one of them holds.

1. A **business table** is any table holding cooperative, sales point, offer, batch, movement,
   reservation, fulfilment or settlement data.
2. Standard uninstall **must not** drop, truncate or empty any business table.
3. Standard uninstall **must** leave the schema registry intact, so a reinstall recognises the
   retained schema and skips already-applied migrations.
4. Reinstall **must** adopt retained tables rather than recreating them: every `CREATE` is
   `IF NOT EXISTS`, every column addition is guarded by an information-schema check.
5. Only a Level 3 purge may remove business data, and only through a dedicated administrative
   screen requiring an explicit configuration flag **plus** a typed confirmation.
6. A purge **must be refused outright while any settlement row exists** — settlement data is a
   financial record of what a cooperative is owed.
7. Migrations remain **additive only**: no `DROP COLUMN`, no `DROP TABLE`, no destructive `UPDATE`.

New business tables are added to `SchemaInstaller::BUSINESS_TABLES`, which is what the uninstall
path consults to know what it must never touch. **P2 populated it with all 8 tables**; the technical
registry is deliberately excluded from that list, since it is infrastructure rather than business
data (though it is retained too, for retained-schema detection).

---

## What this policy explicitly does **not** promise

A standard uninstall does **not** return the database to its pre-install state, and it is not
supposed to. Orphan technical tables are recoverable; deleted settlements are not.

This supersedes the original P0 acceptance criterion *"install → uninstall → reinstall leaves the
database identical"*, which was withdrawn in P0.5 for contradicting principle 19.

---

## Receiving data (P6)

The six schema-6 tables are **business data** and are retained on uninstall,
like every other business table:

```
ts_stock_shipment          ts_stock_shipment_item
ts_receiving_session       ts_receiving_line
ts_quality_inspection      ts_quality_inspection_finding
```

Retaining them is not a convenience. A committed receiving session is the record
of what a cooperative delivered, what was found wrong with it, who decided, and
which batch resulted. Dropping that on uninstall would destroy the provenance of
stock that still exists in `ts_stock_batch` — which is also retained.

Only the schema registry is technical; everything else the module owns is
someone's business record.

There is still no destructive purge, and `UninstallPolicy::PURGE_IMPLEMENTED`
remains false.

## P12.5 — settlement data on uninstall

The five settlement tables are **module-owned** and follow the existing policy:
they are dropped only on an explicit purge, never on a plain uninstall.

A settlement statement is a financial record. An uninstall that silently
removed what TWIZA had agreed it owed cooperatives would destroy the only
record of it.

`deleteStatementCascadeForFixture()` exists for verification fixtures and says
so in its name. It is not an operator-facing delete, and there is no
operator-facing delete for any settlement row.

## P13 — reverse-path data on uninstall

All seven reverse-path tables are **module-owned and business data**: they are
dropped only on an explicit purge, never on a plain uninstall.

A committed return is the explanation for stock that exists. A financial
reversal is the record of what TWIZA agreed to credit. An uninstall that
silently removed either would leave stock nobody can account for and a credit
nobody can check.

`deleteCaseCascadeForFixture()` and `deleteReturnLedgerForFixture()` exist for
verification fixtures and say so in their names. There is no operator-facing
delete for any reverse-path record.

## P14 — parity snapshots on uninstall

`ts_stock_parity_snapshot` is module-owned and business data: dropped only on
an explicit purge, never on a plain uninstall.

A snapshot is evidence of what two systems said on a day. An uninstall that
silently removed it would remove the record that a divergence once existed —
and that record is most useful precisely when somebody is asking why the two
figures were allowed to drift.
