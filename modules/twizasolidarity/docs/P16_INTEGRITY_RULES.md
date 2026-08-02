# P16 — integrity rules

597 runtime checks, 0 problems, in **both** implemented modes.

## New in P16

| Check | Fires when | Severity |
| --- | --- | --- |
| `publication_recovery_never_finished` | an attempt has `started_at` and no `finished_at` | error |
| `publication_recovery_counts_disagree` | written + adopted + skipped + failed ≠ pending | error |
| `publication_recovery_orphaned` | an attempt names a publication that does not exist | error |
| `publication_recovery_attempt_duplicated` | one publication has two attempts with the same number | error |

The first is the one that matters most: a recovery that stops halfway is the
same problem one level up, and without this check the operator would see only
"something is stuck" and not "the thing meant to unstick it is stuck too".

The last can only be non-zero if the `UNIQUE` operation key was bypassed, since
that key is derived from exactly the pair it groups by. It is there because a
constraint you never check is a constraint you find out about the hard way.

`publication_table_missing` and `publication_unique_key_missing` now cover the
recovery table and its unique key too.

## The declaration is checked against the code

`ParityIntegrityRepository::keys()` declares what the file checks. P15 added six
checks to `runAll()` and none of them to `keys()`, and the test pinned
`count === 20` — which stayed green for a whole phase while the declared list
described two thirds of the file (ADR-198).

The test now reads the source and asserts, in both directions, that every key
declared is produced and every key produced is declared — matching **both**
emitters, `result()` and `staticResult()`. A first version of that check knew
only about `staticResult()` and reported nine correctly-declared keys as
undeclared, which is the same class of defect it was looking for.

Every declared key must also have a label in `DiagnosticsService`, so nothing
reaches the health screen as a bare machine code.

## Invariants the code enforces structurally

- **One write loop.** `writeLines()` is defined once and called twice — by
  `apply()` and by `recover()`. A second copy for recovery is exactly the
  mistake P15 opened by removing (ADR-098, ADR-189).
- **One finished-status rule.** `finalStatusFor()` is defined once and used by
  both, so the two runs can never disagree about what "finished" means.
- **The loop opens no transaction.** Asserted by counting `START TRANSACTION`
  inside it: one there would commit the caller's and drop the row lock.
- **Lock, then claim, then write** — asserted for `apply()` and again for
  `recover()`, by comparing the positions of `lockByCode(`, `APPLYING` and
  `writeLines(`.
- **Exactly one transaction per run** — asserted separately for each.
- **Recovery creates no publication** — asserted by the absence of `nextCode(`,
  `repository->create(`, `createLine(` and `derivedLineKey(` from its body.
- **Recovery never reaches the writer directly** — it has no `writer->publish(`;
  it goes through the shared loop.
- **The quantity read never uses `new StockAvailable()`** — topic 511 already
  pins the single API caller, and ADR-196 removed the entity-cache read from
  the one place it remained.
