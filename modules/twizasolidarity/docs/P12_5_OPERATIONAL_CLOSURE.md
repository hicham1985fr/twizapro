# P12.5 — Settlement operational and assurance closure

P12 built the financial core and shipped it without an administration screen,
without a reconciliation service, without tests, without translations and
without documentation. This phase closed those six gaps and changed no accepted
financial rule.

## What was added

| | |
|---|---|
| `SettlementReconciliationService` | 22 findings, 3 safe derived-value actions |
| `AdminTsSettlements` | period listing, statement listing, read-only line view |
| Tests | 392 → 460 topics, 7058 → 7683 assertions |
| Mutations | 12, all caught by the topic that should have noticed |
| Translations | 108 new strings, FR and AR, 1017 → 1125 units each |
| Documents | 12 new, 15 updated, ADR-155 … ADR-171 |

## What was NOT added

No schema version. The parity audit found zero differences between fresh
install and live, so nothing needed correcting, and inventing a migration to
record "we looked" would put a no-op in every shop's history.

No Returns, no Order Cancellation, no Financial Reversal. P13 was not started.

## Two real defects, both found by writing tests

**`normalise()` did not canonicalise.** "20", "20.0" and "20.000000" were three
different strings for the same money. Two places in this phase compare amounts
by identity — the payment idempotency key and the approved payload hash — so
one payment spelled two ways produced two payment rows. Fixed by padding
numeric input to full scale through bcmath (ADR-171).

**`draftPeriod()` wrote NULL into a NOT NULL column.** `opened_at` is
`NOT NULL`; a draft now records when its window was proposed and `openDraft()`
overwrites it with when it was actually opened (ADR-169).

Neither had ever run in production — the settlement tables have never held a
row on this shop.

## The mutation harness had to be fixed before it meant anything

Its first run reported **12/12 caught** while every one was being "caught" by
an unrelated failure that was already present: the parity document had not been
written yet, so the suite was red before any mutation was applied.

Twelve vacuous passes looked exactly like twelve real ones.

The harness now refuses to run unless the baseline is green, and requires the
**specific topic** that should have noticed to be among the failures. With that
in place four of the twelve turned out to be uncovered:

| Mutation | Why it survived |
|---|---|
| `if (false && !isMutable($status))` | the test matched both names appearing near each other; a disabled guard still contains both |
| `$hash = null` before the write | the scan asked who *assigns* `payload_hash`; the assignment still said `=> $hash` |
| `if (false)` on the approve() employee guard | nothing tested that approval must be attributable at all |
| float multiplication | caught, but by the wrong topic |

## Back Office

Ten states render clean, plus the same screen in French and in Arabic:
empty, draft period, calculated, under review, approved unpaid, approved
partially paid, approved paid, disputed, and the detail view before and after
approval.

The render harness asserts the **absence** of nine control names in every
state — `ts_price`, `ts_quantity`, `ts_unit_purchase_price`, `ts_line_amount`,
`delete_line`, `edit_line`, `execute_transfer`, `ts_iban`, `ts_account` — and
that the "recording is not a transfer" notice appears in all of them.

Every form is POST, every form carries the admin token, every write checks the
edit permission, and the employee comes from the session. The action switch has
no fall-through: an unlisted action is an error, not a surprise.

## Controlled verification

29 steps against the live store, all TEST fixtures, cleaned in dependency
order. Consignment sale of 3 at 10 → statement of 30 → debit 2 and credit 3 →
net 31 → approved with a 64-character hash → 20 recorded (partial, 11
remaining) → 11 recorded (paid) → overpayment refused → late movement not
appended and reported as late.

Ended with every settlement and transactional table empty, diagnostics
**507 / 0**, and every business counter and both fingerprints back at baseline:
orders 596, carts 667, order_detail 595, customers 1071, products 69,
`qo_notifications` 541, `stock_available` 77 rows / 19 581 units, md5
`628dec40e47a9d0e4229cf3fa32ee90c`.

## One leftover found and removed

An interrupted verification run had left two TEST orders and an open harness
run behind. The diagnostics caught both —
`verification_run_left_open` and `verification_orders_present` — which is
precisely what those two checks exist for. Removed via
`P85Harness::cleanupRun()`, which matches the run's exact marker and refuses to
delete anything a real invoice, credit slip or delivery points at.

## Late-movement policy, formalised

An eligible sale inside an already-approved period is **not appended**. It stays
unsettled, is eligible for the next open period whose window covers it, and is
reported as `late_movement_in_approved_period` — distinct from a merely
unsettled sale, because a merged finding would be dismissed as normal backlog.

`occurred_at` is never changed to make it fit. An approved statement is never
reopened automatically. Periods may not overlap while live, and gaps between
them are permitted — which is what makes this rule workable (ADR-166).
