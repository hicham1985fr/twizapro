# P8.5 — The verification harness

`cli/verification-harness.php` · 2026-08-01

---

## 1. Why it exists

P8's verification was piped through `head`. When `head` closed the pipe, PHP
took SIGPIPE and died — **after** creating nine orders and **before** its
cleanup ran. The shop sat at 605 orders instead of 596 until the next run
happened to notice.

Relying on a process reaching its last line is not a cleanup strategy. It is a
hope (ADR-116).

## 2. What it does differently

1. **Identity first.** A run writes its id to disk *before* it creates
   anything. A run that dies right after that leaves an empty ledger entry,
   which is harmless; a run that dies without one leaves rows nobody can find.
2. **Recorded on creation.** Every cart and order id is persisted the moment it
   exists, not at the end of a batch.
3. **`try/finally`.** Cleanup runs on the normal path *and* on an exception.
4. **A standalone cleanup.** `--cleanup-run=<id>` needs nothing from the
   process that made the rows.
5. **Idempotent.** Running it twice removes nothing the second time.

## 3. Usage

```bash
php cli/verification-harness.php --list
```

```bash
php cli/verification-harness.php --cleanup-run=p85verify-20260801-173858-9020bd
```

```bash
php cli/verification-harness.php --cleanup-all
```

`--list` exits **non-zero** while any run is still open, so an interrupted run
is something CI can fail on rather than something a human has to remember.

**Never pipe a run through `head`.** There is no example in this repository
that does, and a diagnostic scans the harness for generic purge helpers.

## 4. What cleanup will and will not touch

| | |
|---|---|
| **Matches** | rows whose `payment` equals `TS-VERIFY-<runId>` exactly |
| **Never matches** | a prefix, a date range, "recent test-looking orders" — every one of those eventually deletes something real |
| **Refuses** | any order an invoice, slip or return points at: somebody downstream has already treated it as genuine |
| **Contexts** | only those the run explicitly **claimed** through `trackContext()` |

Cart contexts have to be claimed rather than inferred, because the harness does
not create them — the verification script does, through the real service.
"Contexts newer than X" would, on a live shop, eventually mean somebody's real
quote.

A context an order still points at is left alone, so cleanup cannot leave a
live binding dangling.

## 5. Proven by interruption

A run was killed deliberately after creating two orders. `--list` found it,
reported it open, printed the exact cleanup command and exited 1; the standalone
cleanup removed both rows and closed the ledger entry.

## 6. Diagnostics

| Check | Fails when |
|---|---|
| `verification_run_left_open` | a ledger entry is still open |
| `verification_orders_present` | `TS-VERIFY-%` orders exist, whatever the ledger says |
| `harness_uses_generic_purge` | the harness reaches for a generic order-purging helper |

Check 55 asks the **data**, not the bookkeeping — so a deleted ledger file
cannot hide leftover rows.

## 7. Better still: do not create orders

The harness exists for the cases that need a real `orders` row to attach to.
Everything that can be tested without one — the payload hash, the token, the
vocabulary, the transport resolution — is a unit test and creates nothing.
