# P17-D5.0 — Module-shop enablement recovery

**Status:** recovered · **Change:** one row in `qb0j_module_shop`
**Backup:** `twiza-p17d50-20260817-002514.sql.gz` (445 tables, sha256 `821ef595…`)

---

## 1. The state that looked healthy

```
qb0j_module.active        = 1          ← what everyone checks
qb0j_module_shop rows     = 0          ← what PrestaShop actually reads
Module::isInstalled()     = true
Module::isEnabled()       = false
BO tabs active            = 13         ← still worked
hook_module registrations = 6          ← all inert
```

`Module::isEnabled()` does not read `module.active` at all:

```php
if (Db::getInstance()->getValue('SELECT `id_module` FROM `'._DB_PREFIX_.'module_shop`
    WHERE `id_module` = '.(int)$id_module.' AND `id_shop` = '.(int)Context::getContext()->shop->id)) {
    $active = true;
}
```

Tabs are independent of `module_shop`, so the admin screens — diagnostics
included — kept working perfectly. **That is why three phases passed with the
module switched off and every check green.**

## 2. Root cause — proven in part, UNKNOWN in part

**Proven.** `ModuleCore::runUpgradeModule()` disables a module whose upgrade
script returns false:

```php
} else {
    $upgrade['version_fail'] = $file_detail['version'];
    $this->disable();     // deletes module_shop, then clears active
    break;
}
```

The P17-D2.1 `upgrade-1.19.0.php` did return false (the MariaDB
`COLUMN_DEFAULT = 'NULL'` string defect), so `disable()` ran. That accounts for
the **missing row**.

**Not proven.** It does not account for `active = 1`. `disable()` clears
`active` whenever no association remains, and `hasShopAssociations()` reads the
database live — no cache to be stale. And `enable()` in this environment
**does** insert the row: `Shop::getContextListShopID()` was measured returning
`[1]` in a bare CLI process, so the "empty shop list" theory is refuted, not
assumed.

Nothing in `twizasolidarity` writes `module` or `module_shop` — verified by
grep across `src/`, `cli/`, `controllers/` and the main class. **No module code
can reproduce this.**

So the second half is **UNKNOWN**: some operation set `active = 1` without
going through `enable()`. Stating it as certain would be inventing a story that
fits.

**Corroboration that it is not unique:** `hirecaptcha` (id 200) is in the same
state — `active = 1`, no `module_shop` row — and was never touched by any TWIZA
phase. Of the 44 installed modules without a shop association, those two are the
only ones with `active = 1`; the other 42 are ordinary disabled modules.

## 3. What became live

| Hook | Path | Reads | Writes | External | Failure |
|---|---|---|---|---|---|
| `actionValidateOrder` | order | `order_detail` | `ts_allocation_opportunity`, `ts_allocation_candidate` | none | swallowed, logged |
| `actionOrderStatusPostUpdate` | order | order state | outcome observation | none | swallowed |
| `actionQuickOrderBeforeValidateOrder` | order | POST | reservation *(gated)* | none | can return a message |
| `displayProductAdditionalInfo` | product page | quote | — | none | swallowed, logged |
| `displayCustomerAccount` | account | membership | — | none | swallowed |
| `displayAdminOrderMainBottom` | BO | order | — | none | swallowed |

**The gates, measured live before enabling:**

- `TS_CONTRACT_ENTRY_POINT` — **not set**. The product hook returns `''` on its
  first line, so the contract block never renders and the
  `ts_contract_required` field is never emitted.
- `contractRequired()` reads `Tools::getValue('ts_contract_required') === '1'`.
  With no page emitting it, natural traffic can never set it — so the
  quickorder hook returns `''` and the validate hook returns after observing.
- `TS_ALLOCATION_OBSERVATION_MODE = observe`, `TS_ALLOCATION_SHADOW_POLICIES = 0`,
  `TS_STOCK_COEXISTENCE_MODE = observe`.
- `ObservationMode::operationalModes()` returns `[]` — **no mode exists in which
  the module may choose a seller for a real order.**

So the only thing that executes on live traffic is two observers writing
research records. **No email, no WhatsApp, no HTTP call exists anywhere in the
module** — verified by grep for `Mail::Send`, `curl_exec`, `wasender`, and
remote `file_get_contents`.

## 4. Repair mechanism

| | Option | Verdict |
|---|---|---|
| A | **native `Module::enable()`** | **chosen** |
| B | project reconciler | none exists; building one to fix one row is larger than the defect |
| C | direct `INSERT` | smallest keystroke, but bypasses the invariants — and the missing row was already the symptom of something bypassing them |

`enable()` needs the Symfony container for its final `loadBuiltInTranslations()`
cache clear, which throws `ContainerNotFoundException` in a bare CLI process —
*after* the row is committed. Rather than accept a half-run mechanism, the
kernel was booted first (`AppKernel('prod', false)`), so the entire supported
path ran. The module ships no overrides, so `getOverrides()` is null and the
override branch was skipped.

**Predicted, then observed:** one `INSERT` into `module_shop`, a no-op `UPDATE`
of an already-correct `active`, one Symfony cache clear.

## 5. Verification

- Fresh process: `isEnabled() = true`, `module_shop` = `{229, 1, enable_device 7}`,
  version 1.19.0 / schema 29 coherent, observation still `observe`.
- Storefront `/` → 200 (redirects to `/ar/`), product page → 200, no fatals,
  **no `ts_contract` block** in either body. BO login → 200.
- Unit suite **16 426 / 0 failures**; five live verifiers **307 assertions / 0
  failures**; diagnostics **761 checks / 0 errors**.
- Fingerprints: **exactly one table changed** — `module_shop` 76 → 77. Orders,
  order history, assignments, stock, batches, movements, offers, fulfilments,
  shipments, receiving sessions: all unchanged.

## 6. The recurrence guard

`module_shop_enablement_mismatch` (check 13 in `VersionIntegrityRepository`)
reports the pair that no supported operation can produce:

- `active = 1` with **no** association — enabled everywhere and nowhere at once;
- `active = 0` with an association — disabled while still bound.

It counts the **pair**, never the shops. A module deliberately enabled in two
shops out of five is a normal configuration, and a check that punished
multistore would be switched off within a week. Six assertions and five
mutations pin exactly that.

It reports and never repairs: enabling a module is a production change with an
owner, not something a health screen decides on its own.

## 7. Rollback

`$module->disable()` — deletes the association and clears `active`. That lands
on `active = 0` + no row, which is the *coherent* form of "not enabled" rather
than the incoherent pair found at the start. Restoring the exact prior state
would mean deliberately recreating the defect; the backup above is the route if
that is ever genuinely wanted.

## 8. Remaining risk

1. **The `active = 1` half is unexplained.** If the unknown operation recurs,
   check 13 now catches it — but does not prevent it.
2. **`hirecaptcha` is in the same state** and was left untouched: it is a
   third-party module, out of scope, and its diagnostics are not TWIZA's screen.
   Worth an owner's decision.
3. **No natural order has passed through the hooks yet**, so the observers are
   proven by structure and by their own tests, not yet by production traffic.
