# P15 — integrity rules

593 runtime checks, 0 problems, in **both** implemented modes. Everything below
is checked at runtime by `DiagnosticsService`, not only by the test suite.

## The boundary

| Check | Fires when | Severity |
| --- | --- | --- |
| `coexistence_module_writes_stock_available` | any file contains an SQL write against `stock_available` | error |
| `coexistence_module_calls_stockavailable_api` | any file **other than `StockAvailableWriter`** calls the `StockAvailable` API | error |
| `stock_available_written_by_twiza` | the same, from the P5 scan over `src/` | error |
| `coexistence_write_would_be_permitted` | `permitWrite()` returns `true` for a mode **other than `advisory`** | error |

The last one is the one that matters most. Before P15 it asked "is a write
permitted at all", and the answer was always no. Now that one mode legitimately
permits a write, the question becomes "is a write permitted somewhere it was
never granted" — which is exactly what a quiet edit to `permitWrite()` would
look like.

### The scanners strip strings as well as comments

A file that DOCUMENTS the boundary names the API in a sentence.
`StockPublicationPolicy::describe()` tells an operator, in words, that the write
goes *"Through PrestaShop's own `StockAvailable::setQuantity()`, never by SQL"* —
and a scanner reading that sentence reported the one file documenting the
boundary as the file crossing it.

This is the third time this shape of defect has appeared: `SettlementIntegrity`
found its own search terms, the P14 refund scan fired on `ReversalPolicy::
describe()`, and now this. The fix this time is to strip string literals via
`token_get_all()` rather than to exempt one more file by name — the class of
defect, not the instance.

## Structure

| Check | Fires when |
| --- | --- |
| `publication_table_missing` | either P15 table is absent |
| `publication_unique_key_missing` | either `UNIQUE` operation key is absent |

A missing unique key would fail nothing until the day a publication was applied
twice, which is the worst possible day to find out.

## Operations

| Check | Fires when | Severity |
| --- | --- | --- |
| `publication_stuck_applying` | a publication is still `applying` | error |
| `publication_applied_without_date` | a line has `applied = 1` and no `applied_at` | error |
| `publication_reverted_without_quantity` | a line has `reverted = 1` and no `restored_quantity` | error |
| `publication_never_verified` | a written publication has no `parity_run_after` | warning |

A publication left claimed may have moved some quantities before it stopped, so
it is an error and not a curiosity: somebody has to decide whether to put those
quantities back. The pairs in the middle two are written in one update, so a gap
means a hand-edited row.

## What is deliberately NOT checked

**"This shop is in advisory mode."** A check was written and then removed.
`integrityProblemCount()` counts warnings as problems, so it left the health
screen permanently unclean for a configuration the module supports and an
operator chose deliberately — and a screen that is never clean is a screen
nobody reads (ADR-195). The mode is already named, in words, in the panel
directly above.

## Invariants the code enforces structurally

- **One sellability decision.** `AvailabilityRepository` defines the SELECT list
  and the joins once; four readers use both. Test 253 asserts the two counts are
  equal and match the number of readers, so a fifth reader with its own list is
  a test failure (ADR-189).
- **One writer.** Asserted by name, in both the suite and the diagnostics.
- **One transaction in `apply()`.** Asserted by counting `START TRANSACTION` in
  the method body — a second one would commit the first and drop the lock
  (ADR-194).
- **Lock, then claim, then write.** Asserted by comparing the positions of
  `lockByCode(`, `StockPublicationStatus::APPLYING` and `writer->publish(`.
- **`FOR UPDATE` never through `getRow()`.** Asserted for all three locking
  methods; PrestaShop appends `LIMIT 1` and the statement becomes a syntax
  error (ADR-118).
- **Two publish calls in the whole service.** One applies, one puts back.
- **Every reason has a label.** Asserted by reflecting over the `REASON_`
  constants and requiring a matching entry in `reasonLabels()` — in both
  directions, so a label for a reason that does not exist also fails.
