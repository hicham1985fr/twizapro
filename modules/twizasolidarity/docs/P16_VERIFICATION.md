# P16 — live verification

Run against the live installation at `twiza.pro` on 2026-08-02, on a **real
catalogue product** (1240), stranding a real publication and recovering it, with
the quantity put back afterwards and proven byte-identical.

## The store, before and after

| | before | after |
| --- | --- | --- |
| orders | 596 | 596 |
| carts | 667 | 667 |
| customers | 1071 | 1071 |
| products | 69 | 69 |
| `stock_available` rows / units | 77 / 19 581 | 77 / 19 581 |
| `stock_available` md5 | `628dec40e47a9d0e4229cf3fa32ee90c` | `628dec40e47a9d0e4229cf3fa32ee90c` |
| coexistence mode | `observe` | `observe` |

## Backup

`/home/u811419378/twiza-backups/twiza-db-p16-20260802-181919.sql.gz` —
6 269 788 bytes, taken before the first schema modification. `gunzip -t` clean,
427 `CREATE TABLE`, `Dump completed` marker, and the tables this phase touches
all captured with their data.

## Part 1 — the defect, reproduced first (`p16-repro.php`)

```
A. The process dies mid-apply and nothing committed
   status after the connection dropped          approved
   stock_available unchanged                    yes
   [SAFE] one transaction means an ordinary crash strands nothing

B. A listener commits our transaction, then the process dies
   status                                       applying
   the line was written and marked              applied = 1
   stock_available changed and COMMITTED        yes
   can apply() finish it?                       NO — publication_not_applicable
   can revert() undo it?                        yes — but that abandons it
   [DEFECT REPRODUCED]

C. The same, but the commit lands BEFORE the line is marked
   status                                       applying
   the line records nothing                     applied = 0
   but PrestaShop was already changed           10
   can apply() finish it?                       NO — publication_not_applicable
   can revert() undo it?                        reported ok, restored 0 line(s)
   PrestaShop quantity after revert             10
   [DEFECT REPRODUCED] cannot be finished, cannot be undone
   the shop is left at                          10, not 199
```

The cleanup had to force the quantity back itself — proof that the module could
not.

### And a second defect, found on the way

`StockAvailableWriter::currentQuantity()` read through `new StockAvailable($id)`,
which goes through PrestaShop's `EntityMapper` entity cache. After a `ROLLBACK`:

```
raw SQL                        99
getQuantityAvailableByProduct  99
new StockAvailable(1184)      106      <- the one the writer used
```

Fixed first, because recovery decides whether a crashed run already wrote a row
by asking exactly this question (ADR-196). After the fix the writer agrees with
the database at rest, inside a transaction, and after a rollback — while
`new StockAvailable()` still returns the stale value, so the fix is aimed at the
entity cache and nothing else moved.

## Part 2 — the fix, demonstrated (`p16-verify.php`)

### 0. Recovery is a write, and is gated like one
- refused while the shop is observing; nothing written
- an unknown code is refused as unknown

### 1. The severe shape — a committed write nothing recorded
- stranded in `applying`, line `applied = 0`, shop already at 10
- the claim carries a time
- **a claim taken seconds ago is NOT taken over** — `claim_too_fresh`, and the
  message says *"Wait 300 more second(s), in case it is still running"*
- once the claim is stale it recovers, outcome `completed`
- `pending 1, written 0, already done 1, skipped 0, failed 0`
- **it ADOPTED the row and wrote nothing itself**
- **NOT ONE QUANTITY MOVED during recovery**
- the publication is `applied`; the stranded line is now `applied = 1` with
  reason `already_written_by_interrupted_run`

### 2. Recovery never creates a publication
- one publication before, one after (`0 -> 1`)
- exactly one attempt recorded: `applying -> applied`, `completed`, claim age 3960s
- the attempt counts add up to what was pending, and it names who ran it
- **the database itself refuses a second record of the same attempt**

### 3. Idempotent
- a finished publication is not recovered again — `publication_not_recoverable`
- not one quantity moved; no second attempt recorded

### 4. Reversible — the point of adopting
- the recovered publication reverts, restoring the adopted line
- PrestaShop back to **199** — what it said before any of this
- `stock_available` byte-identical to the start

### 5. The other shape — written and recorded, never finalised
- recovers with outcome `finalised_only`, nothing pending, not one quantity moved
- the publication becomes `applied`

### 6. Independently verifiable
- the two systems agree, 10 = 10, divergence 0, measured by P14's code
- a parity run is recorded against the publication

### 7. Retry
- an apply skipped a stale line and landed `partially_applied`
- the retry re-claims and writes it
- **still no publication was created by a recovery** — 3 publications for 3 plans

### Cleanup
3 publications, 231 lines and 3 recovery records removed; fixtures cleaned in
dependency order; mode restored; and:

```
STOCK_AVAILABLE IS EXACTLY WHAT IT WAS
no publication survives the fixture
and no recovery record either
and no parity snapshot
```

## Regression

```
p16-verify   ALL P16 CHECKS PASSED
p15-verify   ALL P15 CHECKS PASSED
p14-verify   ALL P14 CHECKS PASSED
p13-verify   ALL P13 CHECKS PASSED
p125-verify  ALL P12.5 CHECKS PASSED
p12-verify   ALL P12 CHECKS PASSED
p10-core     ALL CORE CHECKS PASSED
p15-repro    NO DIVERGENCE — one sellability decision, reached by both paths
RENDER OK IN EVERY LANGUAGE (en, fr, ar)
Assertions: 9078   Passed: 9078   Failed: 0
diagnostics: 597 checks, 0 problems — in observe AND in advisory
```

## Migration

Proven idempotent by rewinding `ps_module.version` to 1.5.0 and re-running: no
duplicate history row, no duplicate column, `stock_available` md5 identical, and
the coexistence mode untouched.
