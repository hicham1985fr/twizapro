# Rollback Plan

> Established during **P0.5** on 2026-07-31, before any TWIZA Solidarity code executes against
> the store. **Git is a code rollback mechanism only — it is not, and must never be treated as,
> a database rollback mechanism.**

---

## 0. What is protected by what

| Asset | Mechanism | Coverage |
| --- | --- | --- |
| Application code (PrestaShop core, modules, themes, `vendor/`) | **Git** — `master`, baseline commit `820ba63` | ✅ Full |
| Database schema + data | **`mariadb-dump`** to `/home/u811419378/twiza-backups/` | ✅ Point-in-time |
| Product / CMS images (`img/`, 1.2 GB) | ⚠️ **Neither** — excluded from git, not in the DB dump | ❌ **Gap** |
| Module uploads (`modules/*/uploads/`, ~170 MB) | ⚠️ **Neither** | ❌ **Gap** |
| `modules/orderdeliverydocs/` | Embedded git repo → gitlink, not in the baseline. **Interim `tar` archive taken in P0.5** | ⚠️ Partial |
| Secrets (`parameters.php`, `settings.inc.php`) | Deliberately untracked; exist only on disk | ⚠️ Manual copy required |
| Runtime caches, logs, sessions (`var/`) | Not protected — regenerated | ✅ By design |

The remaining ❌ gaps (media and module uploads) are documented in §7. **They must be closed before
any phase that writes to media.** No TWIZA phase currently does — the first is P16.

---

## 1. File rollback

### 1.1 Baseline

```bash
cd /home/u811419378/domains/twiza.pro/public_html && git log --oneline -1
```

Expected: `820ba63 chore: establish TWIZA PrestaShop baseline before solidarity module`

### 1.2 Inspect what changed since the baseline

```bash
cd /home/u811419378/domains/twiza.pro/public_html && git status --short
```

```bash
cd /home/u811419378/domains/twiza.pro/public_html && git diff --stat
```

### 1.3 Revert a single file

```bash
cd /home/u811419378/domains/twiza.pro/public_html && git checkout -- path/to/file.php
```

### 1.4 Revert the whole tracked tree to the baseline

⚠️ Discards every uncommitted tracked change. Read `git status --short` first.

```bash
cd /home/u811419378/domains/twiza.pro/public_html && git reset --hard 820ba63
```

### 1.5 Remove files added after the baseline

⚠️ Run the dry-run first. `-n` lists, `-f` deletes. Never add `-x` — that would delete ignored
files, i.e. your media, uploads and secrets.

```bash
cd /home/u811419378/domains/twiza.pro/public_html && git clean -nd
```

```bash
cd /home/u811419378/domains/twiza.pro/public_html && git clean -fd
```

### 1.6 After any file rollback

Clear the compiled caches — they may hold stale class maps:

```bash
rm -rf /home/u811419378/domains/twiza.pro/public_html/var/cache/prod
```

---

## 2. Database rollback

### 2.1 Current backup

| Property | Value |
| --- | --- |
| Path | `/home/u811419378/twiza-backups/twiza-db-20260731-155902.sql.gz` |
| Location | **Outside** `public_html` — not web-reachable |
| Size | 6.0 MB gzip → ≈ 47 MB raw |
| Permissions | `-rw-------` (0600), directory `drwx------` (0700) |
| Contents | 372 `CREATE TABLE`, 311 `INSERT INTO`, routines + triggers + events |
| Verified | `gzip -t` OK; `-- Dump completed on 2026-07-31 15:59:05` trailer present |
| Method | `mariadb-dump --single-transaction --quick --routines --triggers --events --hex-blob` |
| In git? | **No** — `/home/u811419378/twiza-backups/` is outside the repository *and* `*.sql.gz` is in `.gitignore` |

`--single-transaction` gives a consistent snapshot across all InnoDB tables **without locking**,
so the dump was taken with zero impact on the live store. Every table in this database is InnoDB.

### 2.2 Taking a new backup

Credentials are read from `parameters.php` into a temporary 0600 defaults-file, so they never
appear in the process list, in shell history, or in any log.

```bash
bash /home/u811419378/twiza-backups/backup-db.sh
```

The script is listed in §8. It must be used instead of typing a password on the command line.

### 2.3 Verifying a backup — always, before trusting it

```bash
gzip -t /home/u811419378/twiza-backups/twiza-db-20260731-155902.sql.gz && echo OK
```

```bash
zcat /home/u811419378/twiza-backups/twiza-db-20260731-155902.sql.gz | tail -2
```

A trustworthy dump ends with `-- Dump completed on <timestamp>`. **A dump without that line is
truncated and must not be used.**

### 2.4 Restoring — the procedure, deliberately not executed

> ⚠️ **Restoring overwrites live data.** Between the dump and the restore, real customers may have
> placed real orders; those orders are **lost** by a restore. A restore is a last resort, and the
> decision belongs to the business owner, not to a developer or an agent.

**Step 1 — take a fresh dump of the current (broken) state first.** You may need it to recover
orders placed after the backup.

```bash
bash /home/u811419378/twiza-backups/backup-db.sh
```

**Step 2 — put the shop into maintenance** via Back Office → Shop Parameters → General →
Maintenance, so no new order arrives mid-restore.

**Step 3 — restore into a scratch database first and inspect it.** Never restore straight over
production. Create an empty secondary database in hPanel, then:

```bash
zcat /home/u811419378/twiza-backups/twiza-db-20260731-155902.sql.gz | mariadb --defaults-extra-file=/home/u811419378/twiza-backups/.restore.cnf
```

The dump was taken with `--databases`, so it contains `CREATE DATABASE IF NOT EXISTS` and
`USE <db>`. **To redirect it to a different database you must strip those two lines**, otherwise
it will write straight back into production:

```bash
zcat /home/u811419378/twiza-backups/twiza-db-20260731-155902.sql.gz | grep -vE '^(CREATE DATABASE|USE )' | mariadb --defaults-extra-file=/home/u811419378/twiza-backups/.restore.cnf scratch_db
```

**Step 4 — only after the scratch restore is verified**, repeat against production, with the shop
in maintenance mode.

**Step 5 — clear caches and verify** (§6).

### 2.5 Hostinger-side backups

The hosting account also has hPanel → *Files* → *Backups*, which offers periodic database and file
backups managed by Hostinger. Status at the time of writing: **not verified from the shell** — the
only artefact found on disk is `/home/u811419378/backup-mysql-cpanel_1047834_mystatio_2024-12-16_16-21-30`,
which is from **December 2024** and belongs to a *different* database (`mystatio`). It is **not**
a usable rollback point for this store.

**Action required from the store owner:** confirm in hPanel that automatic database backups are
enabled, note their retention period, and record it here. Until that is confirmed, the dump in
§2.1 is the **only** verified database rollback point.

---

## 3. Module rollback (`twizasolidarity`)

**Status since P1 (2026-07-31): the module IS installed and enabled**, at version 0.2.0 /
schema 1. `P0_LOCK` no longer exists. Its rollback is therefore no longer purely a file operation —
use the ladder below, and prefer the lowest level that solves the problem.

File-only rollback (valid when the module is not installed):

```bash
cd /home/u811419378/domains/twiza.pro/public_html && git checkout -- modules/twizasolidarity
```

From P1 onward, once the module can install, the ladder is:

| Level | Action | Data impact |
| --- | --- | --- |
| 1 | **Disable** the module in Back Office | None. Hooks stop firing; all data retained |
| 2 | **Standard uninstall** | Technical registrations removed (hooks, tabs, `TS_*` config). **Business tables and rows retained** |
| 3 | **Destructive purge** | **NOT IMPLEMENTED.** No button, no parameter, no code path. See `UNINSTALL_POLICY.md` |
| 4 | **File revert** + database restore | Full rollback to the baseline |

Levels 1 and 2 are always preferred and are always reversible. Level 3 is never used as a rollback
technique — it is a decommissioning operation.

---

## 4. Failed-install rollback

`install()` must be written so that it rolls back **only what that install attempt created**, and
nothing that pre-existed.

Required behaviour from P1:

1. Record a *pre-install fingerprint*: which `ts_*` tables already exist, which `TS_*` configuration
   keys already exist, which tabs already exist.
2. Execute install steps in a defined order, appending each successful step to an in-memory journal.
3. On failure, walk the journal **backwards** and undo only the journalled steps.
4. **Never** drop a table that existed in the pre-install fingerprint — that is a retained business
   table from an earlier install, and destroying it is the single worst possible failure mode.
5. Report the failure with the step that failed; leave the store usable.

Manual recovery if an install fails and leaves partial state:

```bash
cd /home/u811419378/domains/twiza.pro/public_html && git checkout -- modules/twizasolidarity
```

Then inspect leftovers (read-only) before deciding anything:

```sql
SHOW TABLES LIKE 'qb0j_ts\_%';
SELECT name FROM qb0j_configuration WHERE name LIKE 'TS\_%';
SELECT id_tab, class_name FROM qb0j_tab WHERE class_name LIKE 'AdminTs%';
SELECT id_hook FROM qb0j_hook_module hm JOIN qb0j_module m ON m.id_module = hm.id_module WHERE m.name = 'twizasolidarity';
```

---

## 5. Failed-migration rollback

Migrations (`upgrade/upgrade-X.Y.Z.php`) run automatically when PrestaShop detects a version bump,
which means **they can fire without anyone explicitly asking**. Rules:

1. **Take a database backup before deploying any code containing a new migration.** This is
   non-negotiable — `mariadb-dump` is fast (5 s) and the store is 104 MB.
2. Every migration must be **idempotent**: `CREATE TABLE IF NOT EXISTS`, `ADD COLUMN` guarded by an
   information-schema check, `INSERT … ON DUPLICATE KEY UPDATE`. Re-running must be a no-op.
3. Migrations must be **additive only**. Never `DROP COLUMN`, never `DROP TABLE`, never a
   destructive `UPDATE` inside a migration. To retire a column, stop writing it and remove it in a
   separate, explicitly approved operation.
4. An explicit `ts_schema_version` record is maintained so a partially-applied migration is
   detectable rather than silent.
5. Because rule 3 makes migrations additive, **rolling back a migration means rolling back the
   code, not the schema.** A leftover unused table or column is harmless; a dropped one is not.

If a migration fails:

```bash
cd /home/u811419378/domains/twiza.pro/public_html && git checkout -- modules/twizasolidarity && rm -rf var/cache/prod
```

Then inspect `ts_schema_version` and the module's log, and decide whether the partial schema is
safe to leave in place (usually yes, given rule 3).

---

## 6. Verification after any rollback

Run all six. A rollback is not complete until every one passes.

**1 — Store responds:**

```bash
curl -s -o /dev/null -w "HTTP %{http_code} in %{time_total}s\n" -L https://twiza.pro/
```

**2 — Back office responds** (expect a 200 or a login redirect, never a 500):

```bash
curl -s -o /dev/null -w "HTTP %{http_code}\n" -L https://twiza.pro/adminstationa/
```

**3 — Data counters match expectations:**

```bash
cd /home/u811419378/domains/twiza.pro/public_html && php -r '$p=require "app/config/parameters.php";$c=$p["parameters"];$m=new mysqli($c["database_host"],$c["database_user"],$c["database_password"],$c["database_name"]);$x=$c["database_prefix"];foreach(["orders","customer","product","stock_available"] as $t){echo "  $t = ".$m->query("SELECT COUNT(*) c FROM {$x}$t")->fetch_assoc()["c"]."\n";}'
```

Baseline at 2026-07-31: **orders 595 · customers 1071 · products 69 · stock_available 77**.

**4 — Working tree is clean:**

```bash
cd /home/u811419378/domains/twiza.pro/public_html && git status --short
```

**5 — No new PHP errors:**

```bash
tail -20 /home/u811419378/domains/twiza.pro/public_html/var/logs/prod-$(date +%Y-%m-%d).log 2>/dev/null; tail -10 /home/u811419378/domains/twiza.pro/public_html/error_log
```

**6 — A real order flow still works.** Place one test quick order through the front end and confirm
it appears in Back Office → Orders. Automated checks do not cover the `quickorder` path.

---

## 7. Assets NOT covered by git — separate handling required

### 7.1 Business media — ~1.4 GB

`img/p/` (159 MB product images), `img/cms/` (107 MB), `modules/*/uploads/` (~170 MB across
`landingpagecod`, `ps_productlanding`, `twizacontent`), `upload/`, `download/`.

These are excluded from git deliberately: they are business data, not source code, and versioning
1.4 GB of binaries would make the repository unusable. They are **not** in the database dump either.

**Required control.** A periodic archive, outside the web root and outside git:

```bash
tar -czf /home/u811419378/twiza-backups/media-$(date +%Y%m%d).tar.gz -C /home/u811419378/domains/twiza.pro/public_html img/p img/cms img/c img/m img/su img/st modules/landingpagecod/uploads modules/ps_productlanding/uploads modules/twizacontent/uploads modules/cooperativemaker/uploads
```

`img/tmp/` (916 MB) is excluded on purpose — it is regenerated thumbnails. If lost, regenerate from
Back Office → Design → Image Settings → *Regenerate thumbnails*.

**No TWIZA Solidarity phase writes to these paths**, so this gap does not block P1. It must be
closed before any phase that handles cooperative document uploads (P16, badge evidence).

### 7.2 `modules/orderdeliverydocs/` — embedded git repository

This module contains its own `.git` directory, so git recorded it as a **gitlink**: the commit
stores a pointer, **not the module's file contents**. It therefore has **no rollback protection**
from this baseline.

It was left untouched on purpose — P0.5 forbids modifying existing modules, and removing its `.git`
would be exactly that.

**Status: interim control APPLIED in P0.5.** A verified archive now exists at
`/home/u811419378/twiza-backups/orderdeliverydocs-20260731.tar.gz` (107 entries, `gzip -t` OK,
mode 0600). The module itself was not modified — `tar` only reads.

**Recommended remediation** (requires explicit approval, not done here): either archive the module
separately, or — with the owner's consent — remove `modules/orderdeliverydocs/.git` and re-commit
so its contents join the baseline.

Interim control — archive it separately:

```bash
tar -czf /home/u811419378/twiza-backups/orderdeliverydocs-$(date +%Y%m%d).tar.gz -C /home/u811419378/domains/twiza.pro/public_html modules/orderdeliverydocs
```

### 7.3 Secrets

`app/config/parameters.php` and `config/settings.inc.php` are untracked by design. If either is
lost, the store cannot connect to its database and git will **not** help.

**Required control** — one manual copy into the private backup directory:

```bash
cp -p /home/u811419378/domains/twiza.pro/public_html/app/config/parameters.php /home/u811419378/twiza-backups/parameters.php.bak && chmod 600 /home/u811419378/twiza-backups/parameters.php.bak
```

This file contains live credentials. It stays at 0600, outside `public_html`, and is never
committed, never printed and never transmitted.

### 7.4 Runtime state not worth protecting

`var/cache/`, `var/logs/`, `var/sessions/`, `img/tmp/`, `themes/*/assets/cache/` — all regenerated.
Deleting them is a repair technique, not a loss. Note that clearing `var/sessions/` logs every
signed-in customer and employee out; harmless, but do it deliberately.

---

## 8. Backup helper script

Stored at `/home/u811419378/twiza-backups/backup-db.sh`, mode 0700. It reads credentials from
`parameters.php` into a temporary 0600 defaults-file and shreds it afterwards, so **no credential
ever appears in argv, in shell history, or in output**.

```bash
#!/usr/bin/env bash
# TWIZA database backup - credentials never touch argv, history or stdout.
set -euo pipefail
BK=/home/u811419378/twiza-backups
PS=/home/u811419378/domains/twiza.pro/public_html
mkdir -p "$BK"; chmod 700 "$BK"
TS=$(date +%Y%m%d-%H%M%S)
CNF=$(mktemp "$BK/.cnf.XXXXXX"); chmod 600 "$CNF"
trap 'shred -u "$CNF" 2>/dev/null || rm -f "$CNF"; rm -f "$CNF.db"' EXIT
php -r '
$p = require $argv[2] . "/app/config/parameters.php";
$c = $p["parameters"];
$h = $c["database_host"]; $port = 3306;
if (strpos($h, ":") !== false) { list($h, $port) = explode(":", $h, 2); }
file_put_contents($argv[1], "[client]\nhost=$h\nport=$port\nuser=" . $c["database_user"] . "\npassword=\"" . $c["database_password"] . "\"\n");
file_put_contents($argv[1] . ".db", $c["database_name"]);
' "$CNF" "$PS"
DB=$(cat "$CNF.db")
OUT="$BK/twiza-db-$TS.sql.gz"
mariadb-dump --defaults-extra-file="$CNF" \
    --single-transaction --quick --routines --triggers --events \
    --default-character-set=utf8mb4 --hex-blob \
    --databases "$DB" | gzip -6 > "$OUT"
chmod 600 "$OUT"
gzip -t "$OUT"
zcat "$OUT" | tail -1 | grep -q "Dump completed" \
    && echo "OK  $OUT  ($(du -h "$OUT" | cut -f1))" \
    || { echo "FAIL: dump is truncated"; exit 1; }
# retention: keep the 14 most recent
ls -1t "$BK"/twiza-db-*.sql.gz | tail -n +15 | xargs -r rm -f
```

---

## 8b. A version-state mismatch (P5.75)

A mismatch between the declared version, `PREFIX_module`.`version` and
`TS_MODULE_VERSION` is **not** a rollback situation. Nothing is broken: the
schema is whatever the history says it is, and the data is untouched. What is
wrong is a number PrestaShop reads to decide whether to offer an upgrade.

Diagnose first, on the health page or from the CLI:

```bash
php modules/twizasolidarity/cli/upgrade.php --dry-run
```

Then:

| What the dry run says | Do |
| --- | --- |
| preconditions pass, state incoherent | run `cli/upgrade.php` — it completes the lifecycle |
| preconditions fail | **stop**. The schema is incomplete, ahead of the code, or duplicated. Read the listed problems; this is a real rollback or restore question |
| module row *ahead* of the code | the deployed code is older than the installation. Deploy the right code; do not reconcile downwards |
| coherent | nothing to do |

The reconciler refuses rather than writing when it cannot prove the schema is
complete, so an incoherent state stays visible instead of being papered over
(ADR-071).

**Restoring a backup does not fix this by itself.** A dump taken before P5.75
carries the stale row, so a restore reintroduces it — correct, since the dump is
a faithful record. Run `cli/upgrade.php` again after any restore from before
2026-08-01.

## 9. Rollback decision table

| Situation | Correct action | Database restore needed? |
| --- | --- | --- |
| A code edit broke a page | `git checkout -- <file>`, clear cache | No |
| Module install failed midway | Revert files, inspect leftovers (§4) | No |
| Migration failed | Revert code; leave additive schema (§5) | No |
| Wrong data written by a TWIZA service | Compensating entries via the append-only ledger | No |
| Business data mass-corrupted | ⚠️ Owner decision; dump current state first, then restore (§2.4) | **Yes** |
| Media lost | Restore from the media archive (§7.1) | No |
| `parameters.php` lost | Restore from §7.3 | No |

**Default answer is "no database restore".** Because the TWIZA stock ledger is append-only and its
migrations are additive, almost every foreseeable failure is repairable forward. A restore loses
every order placed since the dump and is reserved for genuine data corruption.
