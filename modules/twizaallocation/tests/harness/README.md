# Live harnesses — the invariants the stub suite cannot see

`tests/run-tests.php` runs against in-memory stubs with **no database**. That
is deliberate and makes it fast, but it means it cannot see a transaction, a
row lock, a unique index, or two processes racing. Six P17-E4 mutations
survived everything the unit suite could say, for exactly that reason.

These harnesses close that gap. They talk to the real database, they create
and destroy clearly-marked synthetic fixtures, and they print
`Failed: N` so the hardened mutation harness can read their result.

**They are here, in the repository, because they are load-bearing.** A future
developer must be able to reproduce the concurrency, oversell, rollback and
kill-switch proofs without an undocumented script in somebody's home
directory.

They live under `tests/` rather than `cli/` because they delete business rows
to clean up after themselves. Four structural guards correctly object to that
inside `src/`, `controllers/` or `cli/` — and `tests/` is excluded from every
one of those scans by architecture, not by exemption.

## Running them

```
php modules/twizaallocation/tests/harness/e4-suite.php        # 25 checks — the E4 transaction path
php modules/twizaallocation/tests/harness/e5-suite.php        # 40 checks — E5 rollout governance
php modules/twizaallocation/tests/harness/e4-scarcity-suite.php   # the scarcity race, repeated
```

Each rebuilds its own fixtures and restores the safe operational default when
it finishes. Run them on a development environment only.

## What each one proves

| Harness | Invariant |
|---|---|
| `e4-fixtures.php` | builds/destroys synthetic cooperatives, offers, governed stock, orders and opportunities. Everything else depends on it |
| `e4-suite.php` | transaction opened and committed, dry run writes nothing, gate refusals, rollback after failure injection, race, scarcity, stale winner, policy drift, bounded retry |
| `e5-suite.php` | authorization, malformed configuration failing closed, kill switch, scope, execution-mode rollout, monitoring read-only-ness, calibration honesty, drift guard, safe-default reset |
| `e4-race.php` | two OS processes, one order line → exactly one assignment |
| `e4-oversell.php` | two order lines, one unit of stock |
| `e4-scarcity-suite.php` | that race repeated — one race can serialise by luck |
| `e4-stale.php` | a winner withdrawn between snapshot and commit |
| `e4-rollback.php` | failure after the assignment insert leaves nothing partial |
| `e4-scenarios.php` | manual assignment conflict, undeclared execution mode, stock exhausted before commit |

## Using them as mutation targets

```
MUTATE_SUITE=modules/twizaallocation/tests/harness/e4-suite.php \
  bash mutate1.sh <file> <needle> <replacement> <label>
```

Without this, mutating a `START TRANSACTION`, a `COMMIT` or a `FOR UPDATE`
survives — the stub suite has no transaction to lose.

## Convenience tooling kept outside the repository

`../twiza-tools/e4-perf.php` measures the §66 performance breakdown. It is
measurement, not a regression guard: nothing about correctness depends on it,
so it stays external and is recorded here rather than committed.
