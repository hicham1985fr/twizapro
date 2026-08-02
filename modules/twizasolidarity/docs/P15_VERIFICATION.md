# P15 — live verification

Everything below was run against the live installation at `twiza.pro`, on
2026-08-02, on a **real catalogue product**, with the quantity put back
afterwards and the result proven byte-identical.

## The store, before and after

| | before | after |
| --- | --- | --- |
| orders | 596 | 596 |
| carts | 667 | 667 |
| order_detail | 595 | 595 |
| customers | 1071 | 1071 |
| products | 69 | 69 |
| `qo_notifications` | 541 | 541 |
| `stock_available` rows | 77 | 77 |
| `stock_available` units | 19 581 | 19 581 |
| `stock_available` md5 | `628dec40e47a9d0e4229cf3fa32ee90c` | `628dec40e47a9d0e4229cf3fa32ee90c` |
| coexistence mode | `observe` | `observe` |
| products updated today | 0 | 0 |

## Backup

`/home/u811419378/twiza-backups/twiza-db-p15-20260802-152440.sql.gz` —
6 268 571 bytes, taken before the first schema modification.
Verified: `gunzip -t` clean, 425 `CREATE TABLE` statements, `Dump completed`
marker present, and every table this phase touches captured
(`stock_available`, `ts_stock_movement`, `ts_stock_batch`,
`ts_stock_parity_snapshot`, `ts_sales_point`, `orders`).

## The nine sections

Run by `p15-verify.php`. Every line below is an assertion that passed.

### 0. The mode is the first gate
- planning is refused while the shop is observing — `twiza_does_not_write_stock_available`
- and nothing was written
- advisory permits a write — `twiza_writes_only_what_was_approved`

### 1. A fixture the shop and the ledger disagree about
Product 1240: PrestaShop said 199, TWIZA held 10 sellable.

### 2. DETERMINISTIC
- a plan was made; planning wrote no quantity; `stock_available` untouched
- a second plan is refused while one is open — `plan_already_open`
- **two plans over the same state are line-for-line identical** (77 lines each)

### 3. FULLY EXPLAINABLE
```
corrects_divergence                   1 line(s)
not_tracked_by_twiza                 76 line(s)
```
- the fixture line carries TWIZA's sellable figure of 10, what PrestaShop said
  before anything moved, what it would become, and the size of the change
- **no line anywhere in the plan is unexplained**
- the 76 products TWIZA holds no batch for are refused by name, not by silence

### 4. Nothing is written until somebody approves it
- a draft cannot be applied — `publication_not_applicable`
- approving writes no quantity; `stock_available` still untouched after approval
- the record names the employee who authorised it

### 5. The write itself
- applied `PUB-20260802-F6EC61`; 1 line written; PrestaShop now says **10**
- `stock_available` genuinely changed, **without creating or destroying a row**
- counts: planned 77, applied 1, skipped 76, failed 0, units −189 — **they add up**
- the writer is named

### 6. IDEMPOTENT
- a second apply is refused; **not one quantity moved**
- a third attempt is the same
- the writer reports a no-op when the row is already right, having written nothing
- **the database itself refuses a second line for the same row** (the `UNIQUE`
  key, proven by attempting the insert, not asserted)

### 7. INDEPENDENTLY VERIFIABLE
- a fresh parity measurement was taken — `PAR-20260802-9F3B14`
- **the two systems now agree: 10 = 10, divergence 0**, measured by P14's code

### 8. REVERSIBLE
- a row somebody else changed to 99 is **NOT** restored; the line records why
- the stranger's 99 is still standing
- once the row is its own again, it restores: PrestaShop back to **199**
- the publication says `reverted`, naming who did it

### 9. A stale plan refuses rather than overwriting
- planned again against the quantity the shop holds right now
- somebody else writes 99 between the approval and the apply
- **the stale line was not written** — `shop_quantity_moved_since_plan`
- it recorded that it observed 99, and the other party's number is intact
- the publication reports honestly: `partially_applied`

### Cleanup
3 publications and 231 lines removed; fixtures cleaned in dependency order; mode
restored; and:

```
STOCK_AVAILABLE IS EXACTLY WHAT IT WAS
and holds the same number of rows
no publication row survives the fixture
and no line either
and no parity snapshot
```

## Regression across every earlier phase

```
p15-verify   ALL P15 CHECKS PASSED
p14-verify   ALL P14 CHECKS PASSED
p13-verify   ALL P13 CHECKS PASSED
p125-verify  ALL P12.5 CHECKS PASSED
p12-verify   ALL P12 CHECKS PASSED
p10-core     ALL CORE CHECKS PASSED
p15-repro    NO DIVERGENCE — one sellability decision, reached by both paths
RENDER OK IN EVERY LANGUAGE (en, fr, ar)
Assertions: 8883   Passed: 8883   Failed: 0
diagnostics: 593 checks, 0 problems — in observe AND in advisory
```

## One thing that went wrong, and was fixed

The P14 verification script sets the coexistence mode to `advisory` to prove it
is refused. Once P15 implemented advisory, that step **succeeded**, and the
script — which never restored the mode — left the live store in `advisory`.

Nothing was published: `ts_stock_publication` held 0 rows throughout and the
`stock_available` md5 never moved. The mode was restored to `observe` and the
script was corrected to prove advisory can be chosen *and* to put the mode back.

It is recorded here because it is exactly the class of defect P15 is about: a
verification that mutates a live setting and does not undo it.
