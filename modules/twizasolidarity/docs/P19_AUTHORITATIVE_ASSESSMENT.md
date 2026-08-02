# P19 — `authoritative_twiza`: the governance assessment

ADR-190 (P15) reserved the authoritative modes for an explicit governance
decision. P19 is that decision.

**Outcome: REFUSED.** The evidence does not justify the transition. Nothing was
implemented.

---

## The evidence, gathered read-only on the live installation

### 1. Is there a ledger to be authoritative?

```
ts_cooperative                   0 rows
ts_sales_point                   0 rows
ts_storage_location              0 rows
ts_cooperative_product_offer     0 rows
ts_stock_batch                   0 rows
ts_stock_movement                0 rows
products TWIZA tracks            0

PrestaShop publishes             77 rows / 19 581 units
```

**TWIZA's ledger is empty.** Every table in it holds zero rows, and it tracks
zero products, while PrestaShop publishes 19 581 units across 77 rows.

"Authoritative" means *this system's number is the truth*. There is no number.
Declaring an empty ledger the authority over a live catalogue is not a decision
that can be justified — it is a decision about nothing.

### 2. Has the human-gated path ever been used?

```
publications ever created        0
publication lines ever written   0
recoveries ever run              0
parity snapshots ever recorded   0
parity runs ever recorded        0
coexistence mode                 observe
```

P15 built the attended write, P16 made it recoverable, P17 made the screen
usable, P18 bounded it to installations it can address. **None of it has ever
run in production once.** The store has never even left `observe`.

Removing the human from a path that has never executed with the human is not a
graduation. It is skipping the only evidence that would justify graduating.

### 3. What would an authoritative write do today?

```
not_tracked_by_twiza            77 rows
WOULD BE WRITTEN                 0 rows, +0 units
divergent rows measured          0
```

Every row is untracked, so `StockPublicationPolicy` refuses all 77. An
authoritative mode would write **nothing** — it would deliver zero operational
value while removing the only safeguard that distinguishes it from advisory.

### 4. What would trigger an unattended write?

```
hooks registered                 actionQuickOrderBeforeValidateOrder,
                                 actionValidateOrder,
                                 displayProductAdditionalInfo
listener on actionUpdateQuantity none
scheduled task in the module     none — no cron registration exists
```

**There is no trigger, and there is no mechanism to build one that has not
already been refused on the record.** `authoritative_twiza` is meaningless
without something to fire it, and the two candidates are:

- **a listener on `actionUpdateQuantity`** — the hook whose third-party
  listeners cause the interrupted-transaction failure P16 exists to recover
  from (ADR-194, ADR-197). `upgrade-1.6.0.php` refuses it in writing:
  *"Answering that hook with more writing would be the wrong lesson to draw
  from it."* Two systems would chase each other.
- **a scheduled task** — writing customer-facing quantities while nobody is
  looking, which is the exact thing every migration since 1.5.0 has been
  written to prevent.

Implementing the mode therefore requires undoing a decision taken deliberately
in three separate phases.

---

## The nine questions

| Question | Answer |
| --- | --- |
| **What does it mean operationally?** | TWIZA's sellable figure is written to `stock_available` with no plan, no approval and no person — continuously, on some trigger that does not exist. |
| **Which subsystem becomes authoritative?** | TWIZA's ledger — which currently holds nothing. |
| **Which becomes observational?** | PrestaShop's `stock_available`, which today is the only source of the 19 581 units the shop actually sells. |
| **Which data flows change?** | The write stops being operator-initiated and becomes event- or clock-initiated. Plan, approve, apply and revert collapse into one unattended act. |
| **Which invariants change?** | ADR-192 (a plan is read, then authorised, then written) is voided. ADR-193's revert loses the human who would notice a bad write. ADR-194's claim protects a run nobody started. |
| **Which ADRs are affected?** | ADR-190 (which reserved the decision), ADR-192, ADR-193, ADR-194, ADR-197, ADR-200. Six, of which four are safety invariants. |
| **Which risks are introduced?** | An unattended write to a customer-facing figure derived from an empty ledger; two systems reacting to each other's writes if hook-driven; a wrong quantity live for as long as it takes somebody to notice, with no approval record naming who caused it. |
| **Which migration paths exist?** | None required — the mode is a Configuration value. That is precisely the danger: the transition is one `updateValue` away and has no schema gate to slow it down. |
| **Which rollback paths exist?** | Setting the mode back, plus `revert()` per publication. But an unattended writer produces publications faster than an operator reverts them, and reverting only restores rows this module wrote. |

---

## The decision

**REFUSED**, on four independent grounds, any one of which is sufficient:

1. **There is nothing to be authoritative about.** The ledger is empty.
2. **The attended path has never run once.** Zero publications in production.
3. **It would do nothing today.** All 77 rows are untracked.
4. **It cannot be triggered without undoing a prior refusal.** No trigger
   exists, and both candidates were declined on the record.

## What would have to change before it is reconsidered

Not a promise that it would then be accepted — a list of what would make the
question answerable at all:

1. The ledger holds real stock: cooperatives, sales points, batches and
   movements, for a meaningful share of the catalogue.
2. `advisory` has run in production repeatedly, with publications applied,
   verified and — where needed — reverted, over a period long enough to show
   the divergence behaving predictably.
3. Parity has been measured on a schedule long enough to have a history
   (ADR-188 built the snapshots for exactly this and none exist).
4. A trigger is designed and accepted on its own terms, without listening to
   `actionUpdateQuantity`.
5. The shop-dimension question (ADR-200) is answered, because an unattended
   writer cannot ask an operator which shop it meant.
6. A bound on blast radius: how many rows one unattended run may change, and
   what stops it when the ledger is wrong.

## What P19 changed

Nothing operational. One read-only check —
`coexistence_unattended_mode_implemented` — which counts modes that are built
AND would write with nobody deciding. Zero while this decision stands, and it
can only become non-zero by editing `CoexistenceMode::implemented()`.

Four test topics pin the refusal, the absence of a trigger, the guard, and the
fact that P19 shipped no transition.
