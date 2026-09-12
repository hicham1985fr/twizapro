# Diagnostics and Health Page

> Back Office → **TWIZA Solidarité / تويزة للتضامن**
> Controller `AdminTwizaSolidarityController`, service `Twiza\Solidarity\Service\DiagnosticsService`.

---

## 1. What the page is

A **read-only** report. It answers "is this module correctly installed, and what is the environment
it will have to work in?" It never repairs anything, and it never claims to.

The single action it offers — **Run non-destructive diagnostics** — recomputes the report. It writes
nothing: no configuration key, no timestamp, no log row, no table. That was a deliberate choice over
recording a "last diagnostics run" timestamp, because a read-only page is trivially safe to expose
and needs no justification.

## 2. What it reports

### Environment

| Row | Source |
| --- | --- |
| Module version | `TwizaSolidarity::MODULE_VERSION` |
| Schema version | `SchemaVersionRepository::currentVersion()`, or *not installed* |
| PrestaShop version | `_PS_VERSION_` |
| PHP version | `PHP_VERSION` |
| Database server | `SELECT VERSION()`, first whitespace-delimited token only |

### Installation state

Module installed · module enabled · schema registry present · schema history entry count · retained
tables · Back Office tab row counts (**per tab**, flagged as an error if any is missing or
duplicated) · autoloading · registered hook count · destructive purge availability · reference-data
counters.

Two of these are assertions rather than facts: the **per-tab row counts** are flagged as an error if
any tab is missing or appears more than once (either would be an installation bug), and
**autoloading** is an error when PSR-4 fails to resolve the module's own classes.

### Environment checks

| Check | Healthy value | Why it matters |
| --- | --- | --- |
| Quick Order module | Installed and enabled | It is TWIZA's future integration partner (P8) |
| Advanced Stock Management | Disabled | ADR-018 — enabling it would seize control of `StockAvailable` |
| Multistore | Disabled | ADR-002 — it would fragment the single national catalogue |
| Development mode | Disabled in production | Informational |
| Writable `var/logs`, `var/cache` | Yes | PrestaShop's own requirements |

### Known risks — informational only

Carried over from the P0/P0.5 audit. This module neither created them nor fixes them:

- no automated test environment;
- the `quickorder` integration contract is not established (planned for P8);
- the orphan `ets_marketplace` `PaymentModule` override is present;
- destructive order modules (`deleteorders`, `purgeorders`) are enabled;
- catalogue tax and reference quality is a business gate blocking settlements (P12).

Full detail in `EXISTING_SYSTEM_RISKS.md`.

### Configuration inventory

Each key with its presence, value, owner and uninstall disposition. See `docs/INSTALLATION.md` §4.

### Data integrity (added in P2)

Read-only checks covering translation completeness, geography consistency, external-link
health and code uniqueness. Each reports a count, a severity, sample identifiers and the admin
screen where it is corrected by hand. **Nothing is repaired automatically.**

**P5 raised the total to 105**, adding 37 checks for the stock ledger: batch
snapshot integrity, movement sign and vocabulary, transfer pair balance, double
reversal, negative balances, and three that check the GUARDS rather than the
data — a usage guard that stopped counting, a mutation method appearing on the
ledger repository, and any write to `stock_available`. See
`P5_INTEGRITY_RULES.md`.

**P4.5 raised the total to 68**, adding three checks for failures that are
silent by nature: the product selector service being absent, the migration
error collector being absent, and an intended NULL persisted as a misleading
zero. See `P4_5_NULL_PERSISTENCE_AUDIT.md`.

**P4 raised the total to 65.** The 24 checks it added cover cooperative product
offers: broken product and combination references, cooperative eligibility,
price-history integrity, the activation invariant, catalogue data-quality
warnings, and a check on the cooperative usage guard itself. See
`P4_INTEGRITY_RULES.md`.

**P3 raised the total to 37.** The 19 added checks cover sales points and storage
locations: broken geography references, the status/active invariant, capability
dependencies, storage locations without a parent, duplicate location codes,
invalid opening-hours rows, an ineligible default fulfilment point, and leftover
`TEST-` fixtures. They return an empty result when `ts_sales_point` is absent, so
the page still renders on an install that has not been upgraded to schema 3.

Full rule lists and rationale: `P2_INTEGRITY_RULES.md` §8 and
`P3_INTEGRITY_RULES.md`.

The **test-fixture check is the baseline gate**: a production database must report
zero. The **orphan-translation check** proves guarded deletion removed a record
and its translations together.

### Reference-data counters (added in P2)

Seeded regions (against the expected 12), provinces/prefectures, cities and cooperatives. The
region counter warns when it does not read 12 / 12.

### Schema history and hooks

The full append-only history from `ts_schema_version`, and the list of registered hooks — still
empty at the end of P3, stated explicitly rather than left blank.

### The CLI fixture cleaner (added in P2.5, extended in P3)

`bin/cleanup-fixtures.php` is the only way to remove a verification fixture. It
refuses any SAPI other than `cli`, is linked from nothing in the Back Office, and
**cannot touch a record whose code lacks the `TEST-` marker** ([ADR-032](DECISIONS.md)).

```bash
php modules/twizasolidarity/bin/cleanup-fixtures.php --list
```

Targets: `--cooperative=CODE`, `--province=ID`, `--city=ID`, `--region=ID`,
`--sales-point=CODE`, `--location=ID`, `--offer=CODE`, and since P5
`--batch=CODE` (which removes the batch's ledger movements with it). Add `--dry-run` to report
without changing anything.

Removing a sales point fixture requires it to be archived, inactive, not the
default fulfilment point, and to have no storage locations left — so the cleanup
runs in dependency order or not at all. Every removal re-checks usage inside the
transaction under `SELECT … FOR UPDATE` and returns a `DeletionOutcome`, not a
boolean.

### Transfer correction and opening balance (P5.5)

Fifteen checks added in P5.5, all `error` severity, all targeting
`AdminTsStockLedger`:

- transfer shape — `stock_transfer_too_many_sides`,
  `stock_transfer_pair_cross_batch`;
- half-corrected transfers — `stock_transfer_side_corrected_alone`,
  `stock_transfer_partial_reversal`, `stock_transfer_corrected_twice`;
- compensation pairs — `stock_correction_pair_incomplete`,
  `stock_correction_pair_not_balanced`;
- openings — `stock_batch_multiple_openings`,
  `stock_batch_open_without_opening`, `stock_batch_draft_with_balance`,
  `stock_opening_on_ineligible_batch`, `stock_opening_missing_reason`,
  `stock_opening_employee_without_actor`,
  `stock_opening_reference_actor_mismatch`,
  `stock_opening_conflicting_payload`.

`stock_transfer_incomplete_pair` was narrowed to mean a correlation with exactly
one side; more than two sides is now reported separately.

Each was verified against injected data: quiet before, firing during, quiet
again after removal. A check that never matches anything passes silently
forever, which is worth less than no check at all.

The stock section now runs **52** checks.

### Module version state (P5.75)

Ten checks on the module's own version bookkeeping — the one thing nothing was
watching, which is how `PREFIX_module`.`version` sat two versions behind the
code for two phases without a single warning.

| Key | Detects |
| --- | --- |
| `module_row_missing` | the module reports installed but has no module row |
| `module_row_version_invalid` | the module row holds something that is not a version |
| `module_version_row_mismatch` | the declared version differs from the module row |
| `module_version_config_mismatch` | the declared version differs from `TS_MODULE_VERSION` |
| `schema_version_config_mismatch` | `TS_SCHEMA_VERSION` differs from the schema registry |
| `schema_history_ahead_of_code` | the history names a module version newer than the code |
| `module_version_stale_schema_current` | the row is behind the code while the schema is already current — a phantom pending upgrade |
| `upgrade_file_missing` | a transition the history implies has no upgrade file |
| `upgrade_file_above_declared` | an upgrade file exists above the declared version |
| `schema_history_duplicate_version` | one schema version recorded more than once |

Each reports the **actual values** in its sample — "code declares 0.6.0, module
row reads 0.4.0" — because naming a disagreement without naming the values is
not a diagnostic. Only version strings and file names are exposed; no
credential, path or key.

None of them repairs anything, and none offers a button that would (ADR-072).
These values disagree for a reason, and the reasons need different responses: a
stale row after a CLI upgrade means the harness was wrong, a history ahead of
the code means the wrong code is deployed, a missing file means the release is
incomplete.

The health page now runs **130** checks.

### Receiving and quality inspection (P6)

Forty-nine checks in five groups: the shape of the shipment, the shape of the
session, the arithmetic of the lines, the agreement between an inspection and
its quantities, and the correspondence between what a committed session decided
and what the ledger actually holds.

That last group is the one that matters most — it is the only thing that can
catch a commit which half-happened, or data changed underneath the application.
It checks that every receipt movement is positive, references its session and
its line, landed where the line said, has a batch whose snapshots match the
offer, and that accepted and quarantined quantities never share one.

Three shapes are worth calling out because they encode decisions rather than
mere consistency:

- `receiving_committed_without_inspection` — the rule the whole phase turns on;
- `receiving_critical_finding_fully_accepted` — a critical finding cannot sit
  alongside full acceptance (ADR-081);
- `receiving_rejected_created_stock` — rejected goods never enter the ledger
  (ADR-076).

Sixteen were driven against injected defects on live fixtures: quiet, firing,
quiet again once the injection was undone.

The full list is in [P6_INTEGRITY_RULES.md](P6_INTEGRITY_RULES.md). The health
page now runs **179** checks.

### Availability and its boundary (P7A)

Twenty-eight checks in three groups.

**Stock in states the policy must exclude** — a sellable location under a
blocked, expired or archived batch; quantity in an inactive location, under an
inactive sales point, or at a point that cannot store stock; a product or
combination snapshot that no longer resolves; a negative derived balance. Worth
knowing about even though the service handles them all correctly.

Two are **warnings by design rather than defects**:
`availability_general_location_excluded_quantity` and
`availability_display_location_excluded_quantity` report real, sound stock that
policy V1 does not publish (ADR-088). They exist so nobody is surprised by the
gap between physical and sellable.

**The service's own arithmetic**, run live over every product that holds stock:
the breakdown reconciles, sellable never exceeds physical, no amount is
negative, no unknown exclusion reason appears, the policy version is stamped,
and the query count stays inside `QUERY_BUDGET` — measured, not asserted in
prose.

**The boundary**, scanned in source rather than data:

- `availability_writes_stock_available`
- `availability_registers_hook`
- `availability_front_office_output`
- `availability_reservation_entity`

They scan by directory, so a file added tomorrow is covered without anyone
registering it. They exist because the most dangerous change to this phase is
the one that looks helpful (ADR-094).

The health page now runs **207** checks.

## 3. Status vocabulary

| Status | Meaning |
| --- | --- |
| `ok` | Correct |
| `info` | A fact, neither good nor bad |
| `warning` | Worth knowing; **no action is taken automatically** |
| `error` | Something is genuinely wrong with this module's installation |

A warning is never "fixed" by the page. If a warning disappears, it is because a human changed
something.

## 4. Security

| Control | Implementation |
| --- | --- |
| **Authentication** | `ModuleAdminController` — an unauthenticated request never reaches the controller |
| **Authorisation** | `viewAccess()` checked before the action runs; the tab is governed by standard PrestaShop employee permissions (Back Office → Team → Permissions) |
| **CSRF** | The admin token is validated by `AdminController`; the form posts to `self::$currentIndex . '&token=' . $this->token` |
| **Method** | The action is **POST-only** and additionally re-checks `$_SERVER['REQUEST_METHOD']`, so it cannot be triggered by a link, an `<img>` tag or a bookmark |
| **Mutation** | None. There is no write path in the controller or the service |
| **Destructive actions** | None offered, because none exists (`UninstallPolicy::PURGE_IMPLEMENTED === false`) |
| **Output escaping** | Every Smarty variable is `escape:'html':'UTF-8'` |

### Secret handling

The diagnostics service **never reads** `_DB_PASSWD_`, `_DB_USER_`, `_COOKIE_KEY_` or
`parameters.php`. Test 11 asserts this against the source of both the service and the template.

The database version is deliberately reduced to its first whitespace-delimited token, so a server
banner containing a hostname cannot reach the page.

Verified live: the rendered page (10 720 bytes) was searched for the values of `_DB_PASSWD_`,
`_DB_USER_` and `_COOKIE_KEY_` — **no credential appeared**.

## 5. Logging

`Twiza\Solidarity\Infrastructure\PrestaShop\Logger` is a thin wrapper over `PrestaShopLogger`, not a
framework.

- **Destination:** PrestaShop's own log table, `<prefix>log` — Back Office → Advanced Parameters →
  **Logs**, object type `TwizaSolidarity`.
- **Retention:** governed by PrestaShop. This module never purges the log table and never writes log
  files of its own.
- **Levels:** 1 info · 2 warning · 3 error · 4 critical. The minimum persisted level is
  `TS_LOG_LEVEL`, defaulting to **warning** when the key is missing — the module must log usefully
  both before and after its configuration exists.
- **Redaction:** context keys matching `password`, `secret`, `token`, `email`, `phone`, `address`,
  `firstname`, `lastname` and similar are replaced with `[redacted]`. Free-text messages are scrubbed
  for `key=value` credential patterns and for DSNs carrying credentials.
- **Nested structures are never serialised** — an array is logged as `[array:3]`, an object as
  `[object]`. This is what prevents request payloads leaking into the log.
- Messages are capped at 900 characters.

## 6. Reading diagnostics without the Back Office

The service is plain PHP and can be driven from a script that boots the kernel
(`INSTALLATION.md` §5):

```php
$module = Module::getInstanceByName('twizasolidarity');
$diagnostics = new \Twiza\Solidarity\Service\DiagnosticsService(
    $module,
    $module->getInstaller(),
    static function ($id) use ($module) { return $module->t((string) $id); }
);
print_r($diagnostics->installationState());
```

`TwizaSolidarity::t()` exists because `ModuleCore::trans()` is protected and cannot be called from
outside the module class.

## P7A.5 — parity checks (17)

`AvailabilityParityRepository`. Read-only: `SELECT` and `file_get_contents()`,
nothing else. Zero is the healthy answer for every one, and each names what it
found.

Nine read the **source**, because the risk is not today's code but the
reasonable-looking edit that adds "just one condition" to a summary:

| key | fails when |
|---|---|
| `parity_eligibility_decided_outside_policy` | eligibility vocabulary appears outside the two deciders |
| `parity_sellability_computed_in_sql` | a SQL `CASE WHEN` decides eligibility |
| `parity_sql_reads_its_own_clock` | built SQL calls `CURDATE`/`NOW`/`CURRENT_DATE`/… |
| `parity_policy_queries_database` | the policy can be told a different answer by the database |
| `parity_policy_reads_clock_itself` | the policy cannot be moved by a test |
| `parity_factual_row_missing_columns` | a fetched row lacks a column the policy declares it needs |
| `parity_bucket_not_declared` | a bucket outside the closed list |
| `parity_location_type_without_bucket` | stock that would land in no bucket |
| `parity_policy_version_declared_twice` | more than one declared policy version |

Eight run **both paths over the real ledger** and compare:

| key | fails when |
|---|---|
| `parity_physical_total_differs` | the two paths disagree on physical |
| `parity_sellable_total_differs` | …on sellable |
| `parity_excluded_total_differs` | …on excluded |
| `parity_exclusion_reason_differs` | …on any single reason, or the summary lacks a contract key |
| `parity_sales_point_total_differs` | the per-point totals drift from the summary |
| `parity_buckets_do_not_partition_physical` | quantity counted twice or not at all |
| `parity_fallback_marked_guaranteed` | a product-level fallback reported as guaranteed |
| `parity_probe_unavailable` | the self-check could not run at all |

Comments are stripped before every scan, and the clock scan reads **string
literals only** — a file explaining why it no longer calls `CURDATE()` must not
be reported for calling `CURDATE()`, or the honest comment becomes the thing
that trips the alarm. "Reads the clock" is defined precisely: `date($fmt,
$timestamp)` is deterministic arithmetic on a value the caller supplied;
`date($fmt)` alone asks the machine what day it is.

Three fired on their first run. Two were the checks being too blunt and were
narrowed. The third was real: `AvailabilityIntegrityRepository` was still
asking the database server what day it is, and now takes the same clock the
service answers with.

Total: **224** read-only checks.

## P8 — cart and order context checks (45)

`CartContextIntegrityRepository`. `SELECT` and `file_get_contents()` only. Zero
is the healthy answer for all of them; before schema 7 exists the whole set
returns empty rather than forty-five errors about missing tables.

The full table is in [P8_INTEGRITY_RULES.md](P8_INTEGRITY_RULES.md). In summary:

| Group | # | What it watches |
|---|---|---|
| Structure and lifecycle | 1–15 | orphans, duplicates, torn attachments, stale contexts |
| Closed vocabularies | 16–29 | statuses, channels, modes, policies, sentinels, **a quote calling itself a delivery promise** |
| Plan versus order | 30–37 | product, combination, quantity, line count, **payload hash recomputed from our own rows** |
| Privacy and fixtures | 38–40 | token material, personal-data columns, TEST contexts |
| The boundary | 41–45 | `stock_available` writes, reservation, the stock ledger, `sale_out`, front-office output |

Checks 4, 9 and 10 duplicate what unique keys already enforce — deliberately, so
that a future migration dropping a key is *noticed* rather than discovered.

Checks 7 and 8 are the two halves of a torn attachment. The transaction should
make both impossible, which is exactly why a non-zero count is a real finding
rather than routine noise.

Check 37 deliberately excludes `token_missing`: almost every order on this shop
is placed by someone who never saw a quote, and counting those alongside real
refusals would bury every genuine signal under ordinary business.

Total across the module: **269** read-only checks.

## P8.5 — submission binding and transport (18)

Added to `CartContextIntegrityRepository`; same contract, `SELECT` and
`file_get_contents()` only. The full table is in
[P8_INTEGRITY_RULES.md](P8_INTEGRITY_RULES.md).

Grouped by what they watch:

| Group | Checks | Question answered |
|---|---|---|
| Transport retirement | 46–49, 61 | is anything still using the cookie? |
| The contract entry point | 50, 53, 56, 57 | is it on, consistent, and honoured? |
| The quickorder contract | 51, 52, 62 | are the extension points still there? |
| The verification harness | 54, 55, 59 | did a run leave anything behind? |
| Privacy and boundary | 58, 63 | is a token or a storefront figure leaking? |
| Informational | 60 | several live contexts is normal multi-tab |

Checks 46–49 are warnings by design: the cookie still working is the *intended*
state during migration. What would be an error is it working unnoticed.

Total across the module: **287** read-only checks.

## P9 — reservations and allocation (50)

`ReservationIntegrityRepository`. `SELECT` and `file_get_contents()` only.
Empty before schema 9. Full table in
[P9_INTEGRITY_RULES.md](P9_INTEGRITY_RULES.md).

**`batch_location_over_reserved` matters more than the rest.** It compares live
allocations against the ledger balance per batch and location; if it fires, two
customers have been promised the same jar. It deliberately answers three of the
brief's checks at once — over-reserved, negative free-to-reserve, and two
reservations exceeding the balance are the same condition from three angles,
and reporting it once beats three checks that always fire together.

`reservation_consumed_without_fulfillment` fails if a reservation is marked
`consumed` with no completed fulfilment behind it.
That word means stock has left the ledger, and nothing in P9 may say so.

The eligibility checks (`allocation_batch_ineligible`,
`allocation_location_inactive`, `allocation_sales_point_inactive`) are
**warnings**. A batch blocked after confirmation is a real operational event,
and P9 deliberately does not reallocate — it must be visible, not silently
corrected (ADR-125).

Total across the module: **337** read-only checks.

## P10 — Fulfillment checks (50)

Read-only. Empty before schema 10. See `P10_INTEGRITY_RULES.md` for the full
list.

| Group | Count |
|---|---|
| Structure | 12 |
| Vocabulary | 10 |
| Quantities | 10 |
| Movements | 9 |
| Reservations | 5 |
| Boundaries (source scans) | 4 |

**`duplicate_sale_for_allocation`** is the one that matters most: stock that
left the ledger twice for one order.

**`reservation_confirmed_despite_consumption`** is the double subtraction —
everything left, and the reservation is still holding it back.

Running total: **387 checks / 0 problems**.

## P11 — Replenishment checks (50)

Read-only. Empty before schema 11. See `P11_INTEGRITY_RULES.md`.

| Group | Count |
|---|---|
| Policies | 8 |
| Needs and inbound | 9 |
| Requests | 13 |
| Offers and frozen terms | 9 |
| Conversion links | 7 |
| Boundaries (source scans) | 4 |

The three that matter most are the ones that would **hide** a need:
`replenishment_need_arithmetic_mismatch`, `replenishment_stale_inbound_counted`
and `replenishment_closed_remainder_mismatch`.

`replenishment_approved_without_employee` is the one that proves approval is
human.

The boundary scans strip comments with the tokeniser before reading source —
every P11 file explains in prose that it never posts a receipt, and a scan that
read the prose reported the explanation as the violation.

Running total: **437 checks / 0 problems**.

## P11.5 — Inbound age checks (20)

Six read **source code**, because the defect they close was a line of code:
`updated_at` used as an age reference. No data check could have found it
(ADR-151).

`inbound_age_uses_updated_at` · `inbound_age_duplicated_calculation` ·
`inbound_age_sql_date_arithmetic` · `inbound_age_policy_impure` ·
`inbound_age_policy_unavailable` · `inbound_age_policy_not_applied`

The remaining fourteen check shipment date quality, quantities, closure,
acknowledgement, versioning, the P11.5 boundaries, and leftover fixtures.

**A scan corrected at the same time.** `stock_available_written_by_twiza` had
matched `UPDATE` inside the word `updated_at` since P5 — no word boundary, no
comment stripping. It fired on this phase's own detector. The same gap was in
the P2 legacy-cooperative scan and in fifteen scans across the test suite.

Running total: **457 checks / 0 problems**.

## P12.5 — reconciliation is not diagnostics

**507 checks / 0 problems** on a clean store, of which 50 are the settlement
checks described in [P12_INTEGRITY_RULES.md](P12_INTEGRITY_RULES.md).

The diagnostics remain **read-only**: no `->execute(`, no `->insert(`, no
`->update(`, no `->delete(`, no transaction — only `executeS()` and
`getValue()`.

`SettlementReconciliationService` is a separate thing and is reached from the
settlements screen, not from the health screen. It answers a per-entity
question and carries `expected` and `actual` on every finding; the diagnostics
answer a shop-wide one and carry a count.

Two checks earned their keep during P12.5 verification:
`verification_run_left_open` and `verification_orders_present` found two TEST
orders an interrupted run had abandoned. They were removed with
`P85Harness::cleanupRun()`, which matches the run's exact marker and refuses to
touch anything a real invoice or delivery points at.

## P13 — sixty checks on the reverse path

**567 checks / 0 problems** on a clean store, of which 60 are described in
[P13_INTEGRITY_RULES.md](P13_INTEGRITY_RULES.md). Read-only like the rest: no
`->execute(`, no `->insert(`, no `->update(`, no `->delete(`, no transaction.

Five read SOURCE rather than rows. The refund scan had to be rewritten before it
was worth having — its first version matched the word "refund" and fired on
the policy text that says TWIZA executes none. A scan that flags the sentence
denying the thing is a scan nobody will keep.

The single most important check is `sale_out_reversed_or_deleted`: a sale with
a non-negative delta, or one carrying a `reverses_movement_id`.

`CancellationReturnReconciliationService` is separate and reached from the
returns screen. It answers a per-entity question and carries expected and actual
on every finding; the diagnostics answer a shop-wide one and carry a count.

## P14 — twenty checks on coexistence

**587 checks / 0 problems** on a clean store, of which 20 are described in
[P14_INTEGRITY_RULES.md](P14_INTEGRITY_RULES.md).

Two of them scan the WHOLE module — not just P14's files — for a write to
`stock_available` or a call to the `StockAvailable` API. The guarantee is that
nothing in TWIZA writes that table, and a scan of only the new code would miss
the file that broke it.

A divergence is reported as a WARNING. It is a fact about two systems, not a
defect in this module, and an error would put the health screen permanently red
for the condition P14 exists to observe rather than to fix. A negative ledger
stays an error.

## SSP-3A — two checks on the eligibility rule itself

**615 checks / 3 known warnings** on this installation. Both are described in
[SSP3A_ELIGIBILITY.md](SSP3A_ELIGIBILITY.md).

`offer_approved_product_inactive` — **WARNING**, one SQL count. An approved,
eligible, active offer whose catalogue product is inactive. **Not an error.**
Since SSP-3A the situation is handled correctly everywhere: the offer keeps its
approval, its stock stays in the ledger, and every consumer refuses it as
`product_inactive` (ADR-208, ADR-212). It is reported because a cooperative
sitting on approved terms it cannot supply is a fact an operator should know —
sometimes the deactivation is deliberate and temporary, and sometimes the
product was switched off and forgotten.

`offer_eligibility_rule_duplicated` — **ERROR**, and it reads SOURCE rather than
rows. It looks for a second implementation of the supply-eligibility rule. The
signature of a duplicate is a file that tests **both** an offer's eligibility
state **and** a cooperative's verification in the same place; that combination
*is* the rule, and nothing else has a reason to write it.
`OfferSupplyEligibility.php` and this repository are exempt — the rule, and the
file that must name the columns in order to look for them.

It walks the tree through `ModuleSourceIndex` (ADR-199) and strips comments
first (ADR-165). Both constraints were learned the expensive way, and both were
tested here: its own first draft instantiated `RecursiveDirectoryIterator`
directly and topic 561 failed it.

## SSP-3B — twelve checks on the first write surface

Both the data and the code that writes it. Six read rows; six read SOURCE
through `ModuleSourceIndex` with comments stripped, because the guarantees this
phase makes are about what the code *cannot* do (ADR-199, ADR-165).

`revision_cardinality_guard_missing` — **ERROR**, and the first thing to fix:
every other revision check assumes the generated column and its unique index
exist. D7 makes one-pending-per-offer the database's rule, and a hand-edited
schema or a restore from a mid-migration dump turns that guarantee into a hope.

`revision_two_pending_for_offer` — **ERROR**. Redundant with the index, and
worth having for exactly that reason.

`revision_without_offer` · `revision_cooperative_mismatch` ·
`revision_fingerprint_incomplete` — **ERROR**. The module holds ids across
boundaries without foreign keys, so integrity is asserted rather than enforced.

`revision_base_moved` — **WARNING**. A pending proposal whose offer has changed
since it was drafted. Not a defect: SSP-4 will refuse it as a conflict, and an
operator seeing it early can tell the cooperative before the review is spent.

`revision_customer_path_reaches_offer_writer` ·
`revision_read_by_supply_consumer` ·
`revision_write_surface_trusts_request_tenant` ·
`revision_action_matrix_widened` — **ERROR**, all four source scans. They watch
the four sentences this phase's safety rests on, so a future edit that quietly
unsays one is reported rather than discovered.

`revision_decided_without_employee` — **ERROR**. Nothing in SSP-3B writes a
decision; if a row ever carries one with no employee behind it, something
outside the accepted design wrote it.

`revision_test_fixtures` — **WARNING**. Fixtures left behind by a verification
run.

## SSP-4 — nine checks on the decision and the promotion

**636 checks / 3 known warnings.** Five read rows, four read source.

`revision_approved_not_promoted` — **ERROR**, and the one the transaction exists
to prevent: an approved revision whose terms never reached the offer. Compared
column by column with `<=>`, so NULL is a value rather than an absence of
opinion.

`revision_decision_without_employee` — **ERROR**. Every terminal state except
`withdrawn` is TWIZA's act; `withdrawn` is excluded because no employee is
involved in it.

`revision_open_but_decided` — **ERROR**. The reverse fault: a decision written
without the state change, leaving a revision reviewable a second time by
somebody who cannot see it was already answered.

`revision_price_change_unjournalled` — **ERROR**. An approved price change with
no journal row behind it. Only checked where schema 20 exists — before it, the
link is not recorded and guessing would produce false findings.

`revision_price_provenance_mismatch` — **ERROR**. A price row whose provenance
points at another offer's revision, which would attribute one cooperative's
price change to another's proposal.

`revision_promotion_skips_fingerprint` — **ERROR**, source. That `approve()`
compares the fingerprint, that the offer is locked, that the comparison uses the
locked row, that the locks are taken revision-then-offer, and that comparing
precedes promoting.

Its first version compared file positions and reported the service as broken:
the lock lives in `loadUnderLock()`, declared at the bottom of the class, while
the comparison is in `approve()` near the top. Text position is not execution
order, and each claim is now made against the method that has to satisfy it.

`revision_promotion_writes_forbidden_column` — **ERROR**, source. `promoteTerms()`
naming any column outside the promotable eight.

`revision_review_action_unguarded` — **ERROR**, source. A review action missing
from the tab's guarded write list, or the tab no longer requiring POST.

`revision_customer_path_reaches_promotion` — **ERROR**, source. A
customer-facing file naming `OfferPromotionRepository` or
`OfferRevisionReviewService`.

## SSP-5 — ten checks on proposals and the catalogue boundary

**646 checks / 3 known warnings.** Eight read rows, two read source.

`proposal_materialized_without_result` — **ERROR**. A materialised proposal
missing its product, its offer, its employee or its timestamp: a transaction
that was not one.

`proposal_product_missing` — **ERROR**. A proposal pointing at a catalogue
product that no longer exists. The module holds `id_product` across a boundary
it does not own and without a foreign key, so a deletion reports here.

`proposal_offer_cooperative_mismatch` — **ERROR**. A seeded offer whose
cooperative or product disagrees with the proposal that produced it.

`proposal_decision_without_employee` — **ERROR**. Every state past `submitted`
except `withdrawn` is TWIZA's act; `withdrawn` is excluded because the
cooperative takes it.

`proposal_linked_before_materialisation` — **ERROR**. A proposal carrying a
product or an offer before it is materialised, which would mean a link written
outside the only transaction allowed to write one.

`proposal_seeded_offer_not_draft` — **ERROR**. A seeded offer that arrived
approved, eligible or active would have skipped the third approval entirely
(ADR-205). Only offers still carrying the seeding note are examined, so an offer
legitimately approved later is not reported forever.

`proposal_module_writes_catalogue` — **ERROR**, source. Any catalogue write
anywhere in the module. It reported itself on its first run — its own search
needles — and now skips the file that must name them (ADR-165, for the seventh
time).

`proposal_surface_trusts_request_tenant` — **ERROR**, source. The SSP-1
invariant held against the newest surface.

`proposal_submitted_incomplete` — **WARNING**. A submitted proposal a reviewer
cannot decide on. A warning rather than an error: submission validates, and this
catches rows that predate the rule.

`proposal_test_fixtures` — **WARNING**. Fixtures left by a verification run.

---

## Catalogue tax quality — what these two checks do and do not claim

`offer_product_tax_quality_warning` — **WARNING**, `OfferIntegrityRepository`.
Counts offers whose catalogue product uses a tax rules group whose **name**
matches `US-%` or `%United States%`. Currently **1** (Pilot 1, product #1253 on
`US-DC Rate (6%)`).

`product_tax_group_warning` — non-blocking, `ProductCatalogue::isRiskyTaxGroup()`,
shown beside a product on the offers screen.

**What the warning means.** *Catalogue tax configuration requires owner and
accountant validation before any financial output that depends on tax can be
considered production-trustworthy.* It is a **catalogue/accounting**
configuration issue (ADR-017, ADR-050), and **not** a claim that this module
should compute VAT — it never was, and ADR-224 makes that explicit.

**What it does not detect**, established by TAX-GOV-1 and unchanged:

- a **Moroccan** group carrying a wrong rate — the name still starts with `MA`;
- `id_tax_rules_group = 0` — `isRiskyTaxGroup()` returns `false` for `<= 0` and
  the diagnostic's `INNER JOIN` drops those rows. **Four products, 224 order
  lines, reported by nothing.**

**The designed improvement**, deferred deliberately: resolve the *actual*
applicable rule for `PS_SHOP_COUNTRY_ID` rather than matching a group name, and
distinguish a foreign group, an absent group, an unexpected rate and a
not-yet-approved classification. It is **not implemented**, because the expected
rate is exactly what remains undecided — writing the check now would encode an
answer nobody has given. **The existing warning is not weakened or removed in
the meantime.**

## P17-B.2 — geography reference and resolver (11 checks, schema 24)

Added by `GeographyIntegrityRepository`. `province_missing_region` and
`city_province_region_mismatch` already existed since P2 and were **not**
duplicated. All eleven read zero on this installation, because the reference is
empty — they guard failures that become possible the moment a dataset arrives.

| key | severity | what it catches |
|---|---|---|
| `geo_city_without_province` | warning | an active city hanging off a region with no province between |
| `geo_alias_target_missing` | error | an alias pointing at a canonical entry that was deleted |
| `geo_alias_not_normalised` | error | a stored key the normaliser would not produce — it matches nothing, silently |
| `geo_reference_guard_missing` | error | the UNIQUE index behind "one alias, one target" or "one mapping per postcode" is gone |
| `geo_postcode_chain_invalid` | error | a mapping whose province or city sits in another region |
| `geo_postcode_ambiguous_names_city` | error | `is_ambiguous = 1` with a city — a precision the flag denies |
| `geo_postcode_placeholder_mapped` | error | **a mapping for `00000`** |
| `geo_duplicate_canonical_code` | error | two provinces or two cities sharing a code |
| `geo_locality_without_provenance` | error | an observation carrying a region with no record of how it was resolved |
| `geo_resolver_writes_address` | error | source: the geography layer contains a write to `address` |
| `geo_observer_requires_locality` | error | source: the observer treats an unresolved locality as a reason to stop |

**Read `geo_postcode_placeholder_mapped` first.** `quickorder` writes `00000` on
every address its checkout creates and 706 of this shop's 853 Moroccan addresses
carry it. One mapping row would resolve four fifths of the shop to a single
region at the strongest confidence the resolver has, and every locality statistic
taken afterwards would be wrong in a way that looks like data. It is refused by
`GeoReferenceRepository::storePostcode()` and by the importer; this check exists
for the row that arrives another way.

**`geo_resolver_writes_address` is a source check** because §16's guarantee is the
kind broken by a well-meaning "while we are here, let us tidy the city field"
edit, and it produces no bad row until it has already rewritten a customer's
address.
