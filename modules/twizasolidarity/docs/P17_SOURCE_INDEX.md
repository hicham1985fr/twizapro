# P17 — The module reads its own source once

## What was measured, before anything was changed

```
StockParityService::compare()                6.0 ms
DiagnosticsService::integrityChecks()      1037.6 ms   (597 checks)
renderView() — the whole health screen      875.6 ms   (228 KB)
```

Per repository:

```
ParityIntegrity      494.0 ms   30 checks    <<<
StockIntegrity       177.6 ms   52 checks    <<<
ReceivingIntegrity    40.5 ms   49 checks
ReversalIntegrity     35.2 ms   60 checks
...
TOTAL                888.6 ms
```

Two repositories, 672 ms, 76% of the total — for 82 of the 597 checks. Every
other repository ran 50–70 checks for under 40 ms. The outliers were the two
that scan source.

## Root cause

Eight diagnostics asked questions about the shipped code rather than about the
data. Each walked the module tree itself, read every PHP file itself, and ran
`token_get_all()` over each one itself.

The worst was quadratic. `ParityIntegrityRepository::rawSource($basename)`
walked the **whole** tree to find one file by name — and was called once per
file, inside a loop over every file:

```
211 files  ×  211 directory visits  ≈  44 500 visits per page load
```

That helper was added in P15, by this project, to fix a scanner that was reading
its own documentation as a breach. The fix was right; the way it found the file
was not.

## The correction

`Infrastructure\Source\ModuleSourceIndex` — one class, read-only, no database:

| guarantee | |
| --- | --- |
| one directory walk per directory | per request |
| one `file_get_contents` per file | per request |
| one `token_get_all` per file **per form** | per request |

Three forms, because three different questions get asked of a file:

- **raw** — as it is on disk;
- **without comments** — for "does this file DO something", because a rule
  described in a docblock is not a rule the code follows;
- **without comments and strings** — for "does this file CALL something",
  because a mention inside a quoted string is not a call.

The file list is **sorted**, so two scanners asking the same question get the
same order. And it is keyed by **path**, not basename — the old map silently
kept whichever of two same-named files came last.

## Result

```
                              before      after
health screen               875.6 ms   308.4 ms
integrityChecks()          1037.6 ms   351.6 ms
ParityIntegrity              494.0 ms    52.2 ms
StockIntegrity               177.6 ms   145.6 ms

index: 212 files read, 3 directory walks, 0 read more than once
```

## Proving it changed nothing

An optimisation that changes an answer is a defect. All 597 checks — key,
severity, count and sample — were hashed before and after:

```
before  5b12fbe40ea7701bb48fb42fc6d5e048
after   5b12fbe40ea7701bb48fb42fc6d5e048
diff    CHECK OUTPUT IDENTICAL, line for line
```

And the scanners were proven to still bite. Two deliberate breaches were written
into the live module tree and removed again:

```
[ok] TsP17RawSqlWrite.php is caught by the coexistence boundary scan
[ok] TsP17RawSqlWrite.php is caught by the P5 stock boundary scan
[ok] TsP17ApiCall.php    is caught by the coexistence boundary scan
[ok] TsP17ApiCall.php    is caught by the P5 stock boundary scan
[ok] and the tree is clean again once the mutants are removed
```

## What guards it

| Check | Fires when |
| --- | --- |
| `module_source_walked_outside_index` | any file other than the index walks the module tree |
| `module_source_read_more_than_once` | the index opened a file twice in one run |

The first was proven to fire on a rogue scanner added to the tree, and to return
to zero when it was removed. The second is zero whenever the index is used as
intended — it is what makes "read once" a measured claim rather than an
intention.

The first check searched for `RecursiveDirectoryIterator` and **found its own
search term**, in a string literal two lines below itself. Fourth occurrence of
that shape here. Fixed by stripping strings — judge the tokens, not the prose.

## What was deliberately not done

- **Six diagnostics still tokenise directly.** They read a handful of named
  files each, not the tree, and measure at 9–30 ms — mostly database work.
  Converting them is refactoring without a measured justification.
- **No timing display on the health screen.** It was proposed and declined by
  the phase owner. The two checks appear on the existing integrity table, which
  is where an operator already looks.
- **No schema change, no version change, no migration, no write.** P17 moved
  reading, not judging.
