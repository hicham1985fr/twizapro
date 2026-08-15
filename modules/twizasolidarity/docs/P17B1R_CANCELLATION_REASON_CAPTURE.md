# P17-B.1R — Cancellation reason and responsibility capture

**Built:** a governed, versioned, append-only evidence model that separates six
facts — outcome, reason, party, evidence, actor, timestamp.

**Not built:** any seller score, penalty, ranking or allocation weight; any
historical classification; and — see §9 — the operator-facing capture screen.

---

## 1. The workflow, as discovered

| Question | Answer, measured |
|---|---|
| Who can trigger a cancellation | Employees only: profiles 5 Confirmation/CRM, 6 Logistique, 2 Logisticien, 4 Vendeur, 1 SuperAdmin |
| From which UI | Two: `orderworkflowphases`' AJAX transition screen, and PrestaShop's native status dropdown |
| POST or GET | Both POST, both with the admin token |
| Authorisation | PrestaShop employee session; `orderworkflowphases` adds phase/role checks and **throws** `PrestaShopException` (`OWP_ENFORCE_PERMISSIONS=1`, `OWP_ENFORCE_WORKFLOW=1`) |
| Explanation captured today | **None.** No reason field, no reason column, 1060 log notes reduce to 16 machine-generated strings |
| Employee identifiable | **Yes** — `order_history.id_employee` |
| Customer can trigger | **No** — `PS_ORDER_RETURN = 0`, 0 returns, no front-office path |
| Module triggers automatically | **No** — only intake (quickorder at state 13); the `whatsappalarm` cron only *reads* `current_state` |
| Carrier identifiable | Per order yes (587/602 — Digylog, FORCELOG, Ozon Express); **0 tracking numbers**, so no carrier-side evidence |
| Seller identifiable | **No** — unchanged from P17-B.1A |

**The decisive structural fact:** every path funnels through
`OrderHistory::changeIdOrderState()`, so *observation* can be universal. But
*blocking* cannot: the workflow module exempts SuperAdmin and any context
without an employee, and the native dropdown has no field to collect a reason
in. Making capture a precondition of the transition would have broken order
management for the operators who use it most (§14).

---

## 2. Taxonomy, derived not invented

This store already has a reason vocabulary — in its own state names. Of nine
ending states, **five say why** (`Numéro non valide`, `Blacklist`, `Doublon`,
`Pas de réponse`, `Remboursé`) and **four do not**: 6, 17, 22, 23 — **156
orders**. Those four are the entire problem and the only transitions governed.

`p17b1r-reason-taxonomy-1.0.0` — six codes:
`customer_unreachable`, `customer_refused`, `invalid_contact`,
`duplicate_order`, `delivery_failed`, `other` (note required).

**Deliberately absent:** no `seller_*` — no order can reach a cooperative, so
no operator could answer it. No `address_problem` — plausible and unevidenced;
`other` plus its note will reveal it, and `decision_other_overused` measures
whether the taxonomy is wrong (§20).

---

## 3. Reason ≠ responsibility

`ReasonPartyPolicy` (`p17b1r-reason-party-1.0.0`) is a **whitelist of three
combinations**, not a mapping table:

| Reason | Evidence | Party |
|---|---|---|
| `customer_unreachable` | `workflow_fact` | CUSTOMER |
| `customer_refused` | `customer_statement` | CUSTOMER |
| `duplicate_order` | `system_fact` | **NOT_APPLICABLE** |

Everything else — every other pair, and every future code — yields
**UNDETERMINED**. `delivery_failed` never convicts the carrier: with 0 tracking
numbers nothing separates a failed carrier from a wrong address from a customer
who was out. `invalid_contact` never convicts the customer: the operator
recording it may have mistyped it. `other` names nobody by construction.

**Evidence kinds carry a ceiling.** Recorded facts (`system_fact`,
`workflow_fact`) may reach the level that names a party; a person's account
(`operator_observation`, `customer_statement`) stops at MEDIUM. Without that
asymmetry one tired click could manufacture an attribution.

---

## 4. Persistence

`ts_order_outcome_decision`, **schema 26 / module 1.16.0**, append-only, keyed
to the **order-history event** — 16 orders revisit a state, so one order can
hold two cancellations with different reasons.

Separate from `ts_order_outcome` on purpose: that log records what the governed
map read from a state, automatically; this records what a **person** decided.
Different provenance, actor, version and lifetime.

The party is **derived at write time** from the policy and never read from the
caller. Idempotency is a fingerprint over event + reason + party + evidence +
note + both versions, enforced by a unique index.

---

## 5. Historical data

**Nothing classified.** 156 events sit in the governed states with no recorded
reason, and `decision_events_awaiting_reason` reports exactly that. A zero there
would mean somebody had backfilled.

---

## 6. Firewalls

No reason, under any evidence, can yield SELLER — asserted by
`neverProposesSeller()`, tested, and mutation-tested. The repository refuses
SELLER explicitly anyway. `decision_reachable_from_seller_scoring` proves the
reason layer is unreachable from `src/Simulation` and the allocation layers.
Observation remains `observe`.

---

## 7. Diagnostics, tests, mutations

**15 new diagnostics** (707 total, **0 errors**, 5 warnings — 3 pre-existing,
1 translation conflict, 1 the 156 outstanding by design).

**12 new tests, 430 assertions. 15 157 total, 0 failing.**

**10/10 mutations caught.** One survivor first time: dropping the taxonomy and
policy versions from the fingerprint — the same class of gap P17-B.1A found
with the map version, and it means a re-classification would be swallowed as a
duplicate. Fixed and pinned.

`decision_actor_from_request` first reported this phase's own service, because
the regex matched `$this->db->getValue('SELECT id_employee')` — a database read,
not a request read. It now matches `Tools::getValue`, which is the whole
distinction the check exists to make.

---

## 8. Live verification

All 19 checks passed against production, **zero fingerprint drift** across
seventeen tables, **zero residue**. Verified: derived party, authenticated
actor, persisted taxonomy version, exact event linkage, `other` refused without
a note, free text naming nobody, duplicate saying NOBODY not unknown, spoofed
employee refused, replay writing nothing, superseded transition refused.

---

## 9. Limitation — why this is PARTIAL

**There is no operator-facing capture surface.** The domain, policy,
persistence, service, diagnostics and tests are complete and verified, but no
employee can record a decision in production yet.

This was not an omission of convenience. §13 asks that the existing workflow
request the information, and the existing workflow is a **third-party module**
plus a **PrestaShop core Symfony controller**. Integrating into either means
modifying code this phase does not own, on a live store, where a mistake stops
order management outright (§14). That decision deserves its own governed phase
with its own backup, rollback and verification — not to be appended to a phase
that had already changed the schema.

Until then the model is inert and safe: it writes nothing on its own, blocks
nothing, and counts what is outstanding.

---

## 10. Future use — documented, NOT implemented

This evidence could later distinguish seller-attributable failures from
customer-, carrier-, platform-attributable and non-attributable ones. It must
not become `cancellations / orders`: that formula punishes a seller for a
customer who did not answer the phone.

Note what the data will actually support at first: **zero** seller-attributable
events, because no reason can name a seller and no order can identify one. Any
future reliability metric must treat "no attributable failures" and "no
measurement" as different, or every cooperative will start with a perfect score
that means nothing.
