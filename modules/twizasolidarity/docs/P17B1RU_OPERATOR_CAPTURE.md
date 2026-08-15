# P17-B.1RU — Operator cancellation evidence capture

**Built:** an operator can now record structured cancellation evidence, on the
order page, through a governed path.

**Not built:** any scoring, ranking, backfill, core patch or third-party patch.

## 1. Transition surfaces, and the one boundary that covers them

| Path | Reaches the observer? |
|---|---|
| `orderworkflowphases` AJAX transition screen | **Yes** — it calls `OrderHistory::changeIdOrderState()` |
| PrestaShop native status dropdown | **Yes** — same method |
| SuperAdmin bypassing workflow enforcement | **Yes** — the bypass skips *permission*, not `OrderHistory` |
| Programmatic / contextless | **Yes**, with no employee — the event becomes outstanding, no actor is fabricated |

All four write the same `order_history` row. The panel reads **events**, not
transitions, so there is one reason model rather than one per UI.

## 2. Why capture never blocks

Blocking is not universally possible: the workflow module exempts SuperAdmin and
any context without an employee, and the native dropdown has no field to collect
a reason in. The transition always succeeds; missing evidence becomes visible
outstanding work. Order operations cannot be stopped by this phase.

## 3. Integration mechanism — no core, no third-party patch

`displayAdminOrderMainBottom`, a PrestaShop-provided module hook, plus a
module-owned POST endpoint on `AdminTsOrderOutcomes`. Nothing in PrestaShop core
or in `orderworkflowphases` was modified.

## 4. Activation cutoff

`TS_CAPTURE_ACTIVATED_AT` = **2026-08-15 17:12:32**, in configuration, not
schema. A **timestamp**, because an order id is not reproducible. Events at the
exact cutoff are historical — they cannot be shown to have happened while
operators had the form.

**Result: 0 governed outstanding, 156 grandfathered.** No backlog is dumped on
operators, and `decision_events_awaiting_reason` now counts only post-cutoff
events, so it can actually reach zero.

## 5. The form

Reason and evidence kind, both read from the canonical taxonomy — the template
hard-codes no code. Note required only for `other`. **No employee field** (actor
from session), **no party selector** (derived, shown read-only), **no seller
selector** (this store cannot identify one). No scoring language.

## 6. Security

POST required explicitly — PrestaShop's token protects the URL, not the method.
Permission checked. Actor from `context->employee->id`. All validation in the
application service; the controller never touches the repository.

## 7. Verification

**15 202 assertions / 0** · **710 diagnostics / 0 errors** (4 warnings, all
pre-existing or by design) · FR + AR at **1578 units** · live verification
passed with **zero fingerprint drift across 18 tables** and **zero residue**
(both the fixture decision and the fixture event removed).

**Mutations: 7 of 8 caught.** Two needed a live service suite, because the unit
suite runs against `test_` stubs and cannot drive a service that needs real
order history.

**One survivor, reported honestly:** removing the service's
`employeeExists()` check. It is defence-in-depth — the load-bearing guard is in
the controller, where the actor is read from the session, and the mutation that
trusts a request-supplied employee id **is** caught. I could not construct a
case where the service guard alone decides the outcome, so I have not claimed it
is covered.

## 8. Limitations

- The service's employee-existence check is not independently mutation-covered
  (above).
- Correction UX is deliberately absent (§24): a mistaken decision stays, and an
  append-only correction flow belongs to a later governed phase.
- The 156 historical events remain unclassified for ever unless the owner asks
  otherwise.
