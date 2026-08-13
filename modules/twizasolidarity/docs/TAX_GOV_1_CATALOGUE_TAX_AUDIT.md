# TAX-GOV-1 — Catalogue tax configuration audit & correction plan

**Phase.** TAX-GOV-1. **Date.** 2026-08-13. **Status.** governance / evidence only.
**Module version.** 1.11.0 · **schema** 21 — **neither bumped.** No migration.
**Business data written: none.** No tax, no product, no price, no order, no
`stock_available`, no ledger row was modified.

This document is the evidence for a correction that has **not** been authorised
and has **not** been performed.

---

## 0. The finding in four sentences

The store was **installed as a United States shop** — `PS_LOCALE_COUNTRY = 'us'`
— and PrestaShop seeded the 52 US state tax groups. Sixty-five of sixty-nine
products, including **all sixteen active ones**, point at group #52,
*US-DC Rate (6%)*, whose single rule matches **country 21 / state 56** only.

Morocco is country **151**. **No rule in that group matches any Moroccan
address**, so PrestaShop resolves the rate to **0%** and charges nothing — which
is exactly what all **598 real orders** record.

The store is therefore **not overcharging anybody, and never has**. What it has
is a catalogue that is silently on a zero-rate path *by accident*, a rate nobody
approved, that would become 6% the moment a Washington-DC address appeared.

---

## 1. Preflight

| Fact | Measured |
|---|---|
| Branch / HEAD | `master` · `e2725ba9` · **0 remotes** |
| PrestaShop / PHP / MariaDB | 8.2.0 · 8.1.34 · 11.8.8-MariaDB-log |
| DB prefix / admin dir / theme | `qb0j_` · `adminstationa` · `twiza` |
| Module / schema | **1.11.0 / 21** — constant, `ps_module` and `TS_SCHEMA_VERSION` all agree |
| `_PS_MODE_DEV_` | **false** in file *and* runtime; never changed |
| Coexistence mode | `observe` |
| Tests / diagnostics | **11 858 / 0** · **646 checks / 3 known warnings** |
| Products | **69 total, 16 active**, 6 combinations, 22 specific prices |
| Orders / customers / addresses | **598** · 1 074 · 787 |
| Multistore | **1 shop, 1 shop group, `PS_MULTISHOP_FEATURE_ACTIVE = false`** — tax configuration cannot differ by shop |
| `ets_marketplace` | 0 rows in `ps_module` |

**Drift.** Inside the module: only `config_fr.xml`, PrestaShop-generated and
untracked. Outside: `cooperativemaker/config_fr.xml`,
`quickorder/config_fr.xml`, `orderdeliverydocs` — all pre-existing and
untouched. **No tracked drift affects tax or pricing code or catalogue data.**
No STOP condition.

**Live-store movement since the SSP-5 preflight:** orders **597 → 598**. That is
a real customer buying something, not drift. It is recorded because §14's
rollback design has to assume exactly this kind of movement between a correction
and its reversal.

**Pilot 1 invariants** read, not altered: offer #289 · batch #677 · 1 ledger
movement · publication `reverted` · product #1253 active · membership #140↔#303.

---

## 2. Backup

**NO DATABASE WRITE PLANNED — NO NEW BACKUP REQUIRED FOR TAX-GOV-1**

Project policy requires a verified backup **before the first persistent write**.
This phase performs none, so none was taken.

**This does not waive anything.** TAX-FIX-1 writes business data on a live store
and its own fresh, verified backup is gate 6 of §15. The most recent backup on
disk, `pre-ssp5-20260813-065932.sql.gz`, belongs to SSP-5 and is **not** valid
cover for a later correction.

---

## 3. The tax model as it actually exists

### 3.1 `ps_tax` — 57 rows

| Range | Content |
|---|---|
| #1 … #52 | `Sales-taxes US-XX …` — one per US state plus DC. Rates 0 % … 8.25 % |
| #53 … #57 | `TVA MA 20%` · `TVA MA 14%` · `TVA MA 10%` · **`TVA MA 7%`** · `TVA MA 0%` |

All 57 are `active = 1`, `deleted = 0`.

### 3.2 `ps_tax_rules_group` — 56 rows, all active, none deleted

| Range | Content | Products |
|---|---|---|
| #1 … #52 | `US-AL Rate (4%)` … **`US-DC Rate (6%)`** | 0 each, **except #52** |
| **#52** | **`US-DC Rate (6%)`** | **65 total, 16 active** |
| #53 | `MA Standard Rate (20%)` | **0** |
| #54 | `MA Reduced Rate (14%)` | **0** |
| #55 | `MA Reduced Rate (10%)` | **0** |
| #56 | `MA Zero Rate (0%)` | **0** |

Every group is attached to shop 1 in `tax_rules_group_shop`.

### 3.3 `ps_tax_rule` — 56 rows, one per group

**The name is not the rule.** Read literally, from the table:

```
group #52  "US-DC Rate (6%)"
  rule #52  id_country = 21 (US)   id_state = 56 (DC)   zip 0..0   behavior = 1   tax #52 = 6.000 %

group #53  "MA Standard Rate (20%)"
  rule #53  id_country = 151 (MA)  id_state = 0         zip 0..0   behavior = 0   tax #53 = 20.000 %

group #56  "MA Zero Rate (0%)"
  rule #56  id_country = 151 (MA)  id_state = 0         zip 0..0   behavior = 0   tax #57 = 0.000 %
```

Only **two** countries are referenced by any rule: **21 (US)** and **151 (MA)**.
Morocco has **4** rules — all four MA groups.

### 3.4 A defect in the Morocco localization pack

`localization/ma.xml` declares **five** taxes and **five** `taxRulesGroup`
blocks, but two of them carry the **same name**:

```xml
<taxRulesGroup name="MA Reduced Rate (10%)">   <taxRule … id_tax="3" />   <!-- 10 % -->
<taxRulesGroup name="MA Reduced Rate (10%)">   <taxRule … id_tax="4" />   <!-- 7 %, mislabelled -->
```

The second is plainly meant to be *MA Reduced Rate (7%)*. The importer collapsed
the duplicate name, so **`TVA MA 7%` (tax #56) exists with zero `tax_rule` rows
and no group** — measured, not inferred.

`localization/ma.xml` is a **PrestaShop core file**, present in the baseline
commit `820ba63e` and shipped alongside 95 sibling packs. **It was not modified
by this phase and must not be.** If Morocco's 7 % rate is ever needed, the group
is created in the Back Office, not by editing a core pack.

### 3.5 Countries and zones

**One country is active: #151 MA**, zone 4 *Africa*, no states, zip required,
format `NNNNN`. The other 240 are inactive — including **US (#21)**, whose state
DC is the only thing group #52 would ever match.

### 3.6 Shop tax configuration

| Key | Value | Meaning |
|---|---|---|
| `PS_TAX` | `1` | tax is globally **enabled** |
| `PS_TAX_DISPLAY` | `1` | tax **shown** in the front office |
| `PS_TAX_ADDRESS_TYPE` | `id_address_delivery` | **the delivery address decides the rate** |
| `PS_SHOP_COUNTRY_ID` / `PS_COUNTRY_DEFAULT` | `151` / `151` | Morocco |
| `PS_CURRENCY_DEFAULT` | `2` = **MAD** (USD #1 exists, `active = 0`) | |
| `PS_LANG_DEFAULT` | `3` = ar | |
| `PS_ROUND_TYPE` / `PS_PRICE_ROUND_MODE` | `2` / `2` | per line · half-up |
| `PS_USE_ECOTAX` | `0` | no ecotax |
| `PS_ORDER_RECALCULATE_PRICES` | **not set** | **PrestaShop will not re-price an existing order** |
| `PS_INVOICE` | `1` | invoices generated |

Only **five** `%TAX%` configuration rows exist in total. There is **no
`PS_TAX_RULES_GROUP`** key — PrestaShop stores no default tax group anywhere.

### 3.7 HT / TTC — customer price display

`ps_product.price` is stored **tax-excluded (HT)**, always; that is PrestaShop's
model, not a choice this store made. What a customer *sees* is decided
per **customer group**:

| Group | Name | `price_display_method` | Members | Shows |
|---|---|---|---|---|
| #1 | زائر (unidentified) | `1` | 15 | **tax excluded** |
| #2 | زائر (guest) | `1` | 140 | **tax excluded** |
| #3 | العميل (customer) | `1` | 435 | **tax excluded** |
| **#4** | **ClientQO** | **`0`** | **519** | **tax included** |

**The store is split.** The largest group by membership — 519 customers, the
`quickorder` group — sees **tax-included** prices; the three native groups see
**tax-excluded** ones. Today the two are numerically identical, because the tax
is 0 %. **They stop being identical the moment a non-zero rate applies**, and
that is the single most important consequence in this document.

---

## 4. The current product mapping — proved, not repeated

### 4.1 Distribution

| Group | Products | Active |
|---|---|---|
| **#52 US-DC Rate (6%)** | **65** | **16** |
| **0 (no group)** | **4** | **0** |
| #53 … #56 (all Moroccan) | **0** | **0** |

`ps_product_shop` carries the identical distribution and **0 mismatch rows**
against `ps_product`.

### 4.2 The prior claim

> "16/16 active products use US-DC Rate (6%)"

**CONFIRMED against current data.** Every active product, measured today:

| id | Name | trg | Price HT | Order lines | TWIZA |
|---|---|---|---|---|---|
| 1240 | قنينة النحاس النقي 100% | 52 | 199.00 | 1 | no |
| 1242 | Bracelet en Cuivre | 52 | 100.00 | 3 | no |
| 1244 | Tapis Berbère de Boujaad | 52 | 4 000.00 | 1 | no |
| 1245 | Tapis Khemisset Berbère | 52 | 6 000.00 | 0 | no |
| 1248 | Théière Nomade en Cuivre | 52 | 500.00 | 1 | no |
| 1249 | Théière Artisanale Marocaine | 52 | 350.00 | 1 | no |
| 1250 | Tapis Boucherouite | 52 | 3 999.00 | 1 | no |
| 1251 | Tapis Azilal | 52 | 3 500.00 | 1 | no |
| 1252 | Gourde Artisanale en Cuivre | 52 | 180.00 | 0 | no |
| **1253** | **Bracelet en cuivre artisanal** | **52** | **100.00** | **0** | **YES — Pilot 1** |
| 1254 | Mug en cuivre élégant | 52 | 199.00 | 0 | no |
| 1255 | Bracelet en cuivre authentique | 52 | 199.00 | 0 | no |
| 1256 | Tapis Berbère de Beni Ouarain | 52 | 2 555.00 | 0 | no |
| 1257 | Tapis Berbère de Taznakht | 52 | 2 549.00 | 0 | no |
| 1258 | Set en cuivre élégant | 52 | 199.00 | 0 | no |
| 1260 | Gobelet Artisanal en Cuivre | 52 | 250.00 | 0 | no |

**16 of 16 on group #52. 0 on any Moroccan group.** Σ HT = **24 879.00 MAD**.
**7** have sales, **9** do not. **No active product has combinations.**

### 4.3 Products in TWIZA offers

**One.** Offer #289 → product **#1253**, catalogue price 100.00, cooperative
purchase price **60.000000 MAD**, status `approved`. Its tax group is **#52**.

### 4.4 Pilot product #1253

`active = 1` · `price = 100.000000` · `wholesale_price = 0.000000` ·
`id_tax_rules_group = 52` · `id_category_default = 133` · `reference` **empty** ·
`ecotax = 0` · `on_sale = 0` · `available_for_order = 1` · `show_price = 1` ·
`date_add 2026-07-08` · `date_upd 2026-07-10` · **0 order lines** ·
**0 specific prices**.

### 4.5 The four products with no group at all

#1148, #1150, #1160, #1186 — all `active = 0`, created 2026-03-25 … 2026-04-19.
Two of them account for **221 order lines**, so `id_tax_rules_group = 0` has
been used in production and behaves as *no tax*, resolving to 0 % everywhere.

### 4.6 Combination and specific-price pricing

Six combinations exist, on products **#1186** (group 0) and **#1235** (group 52)
— **both inactive**. **No active product has a combination**, so combination
price impact is not in scope for any correction.

Twenty-two `specific_price` rows. Three touch **active** products —
#1254, #1255, #1258 — and all three carry **`reduction_tax = 1`**, meaning *the
reduction applies to the tax-included price*. Today that is indistinguishable
from `0`, because the tax is 0 %. Under a non-zero rate **it stops being
indistinguishable**, and those three discounts change value.

---

## 5. Why this group is being used — root cause

### 5.1 What the evidence says

| Evidence | Measured |
|---|---|
| **`PS_LOCALE_COUNTRY = 'us'`** | **the shop was installed with the United States localization pack** |
| `PS_LOCALE_LANGUAGE = 'ar'` | Arabic was chosen, the country was not |
| `PS_INSTALL_VERSION` / `PS_VERSION_DB` | 8.2.0 / 8.2.0 — the install is original, not migrated |
| tax groups #1 … #52 | **contiguous, and 52 of 52 are named `US-…`** — install fixtures |
| tax groups #53 … #56 | Moroccan, **higher ids** — imported afterwards, from `localization/ma.xml` |
| `PS_LOCALE_COUNTRY` after that import | **still `'us'`** |
| **#52 is the last id in the US block** | `US-DC Rate (6%)` |
| Any module writing `id_tax_rules_group` | **none.** The only module naming the column outside `twizasolidarity` is `ps_facetedsearch`, which reads |
| Any hard-coded `52` or `'US-DC'` in module code | **none.** Every match in `twizasolidarity` is prose, a diagnostic needle, or a *forbidden-field* list |
| `PS_TAX_RULES_GROUP` config key | **does not exist** — PrestaShop stores no default |
| Product chronology | the **first** product created (#1137, 2026-03-25 10:21) already carries group 52; the four exceptions carry 0 and are interleaved, not a distinct era |

### 5.2 Classification

| Class | Verdict |
|---|---|
| **A — demo-data inheritance** | **CONFIRMED, and it is the root cause.** The group exists, is offered by the Back Office, and sits last in the US block because the shop was installed as a US shop and never re-localised |
| B — import mapping | **Ruled out.** No import script, mapping or CSV in the repository writes the column |
| C — explicit business configuration | **Ruled out.** No document, ADR or commit records a decision to tax at 6 %. Every mention since P0 calls it a leftover |
| D — code default | **Ruled out.** No module writes it; PrestaShop stores no default; no literal 52 in any owned module |
| E — historical manual configuration | **PARTIAL.** The four `trg = 0` products required somebody to actively pick *No tax*, so at least four deliberate manual choices exist |
| **F — unknown** | **The per-product mechanism.** Whether 52 was selected once and carried by duplication, or re-selected each time, **is not recorded anywhere.** The repository has no product-creation log, and I will not invent one |

**Honest summary.** *Why the group is available* is proved. *Why each product
points at it* is not, and cannot be from this repository. It does not need to be:
the correction is decided by what the tax **should** be, not by who clicked what
in March.

---

## 6. What tax PrestaShop actually applies

Measured through PrestaShop's own `TaxManagerFactory` / `TaxRulesTaxManager` /
`TaxCalculator`, on unpersisted `Address` value objects. Nothing was saved.

Every context below resolved through **`TaxRulesTaxManager`**.

| Context | Group #52 US-DC | Group #53 MA 20% | Group #56 MA 0% |
|---|---|---|---|
| **A.** Moroccan address, country 151, no state, zip 20000 | **0 %** — no rule matches | 20 % | 0 % *(rule matches, rate is zero)* |
| **B.** Moroccan address, zip 40000 | **0 %** | 20 % | 0 % |
| **C.** No address at all | **0 %** | **0 %** | **0 %** |
| **D.** US / Washington DC (21 / 56) | **6 %** | 0 % | 0 % |
| **E.** US / California (21 / 8) | **0 %** | 0 % | 0 % |

`100.00 HT` becomes `100.00` under A, B, C and E, and `106.00` under D.

### 6.1 The four things this separates

1. **Group association** — every active product is associated with #52. True.
2. **Applicable rule for an address** — for a Moroccan address, **there is
   none**. Group #52's only rule requires country 21 *and* state 56.
3. **Price display** — decided by the customer group's `price_display_method`,
   *not* by the tax group. Groups 1/2/3 show HT; group 4 shows TTC.
4. **Actually charged tax** — **zero**, on every order this store has taken.

**"6 % is charged to every Moroccan customer" is false.** No matching rule means
**no tax**, not a default rate. That is PrestaShop's documented behaviour and it
is what the calculator returned above.

### 6.2 Note the difference between "no rule" and "a zero rule"

Under group #52 a Moroccan address gets `taxes = []`. Under group #56 it gets
`taxes = [0.000]`. Both charge nothing. **They are not the same thing**: the
first is an accident of a non-matching foreign rule, the second is a Moroccan
zero rate somebody chose. An invoice, an audit and an accountant care about the
difference; the customer's total does not.

### 6.3 Real address exposure

| Country | Addresses |
|---|---|
| **151 MA** | **782** |
| 21 US | 3 |
| 8 FR | 2 |

Only **3** addresses have a non-zero `id_state`: New York ×2, Florida ×1. They
belong to customers 0 and 2 — PrestaShop's demo addresses — and have **0 orders**.

**No Washington-DC address exists.** **No order has ever been delivered to a
non-Moroccan country** (measured: 0). The 6 % has therefore never been reachable
in practice — but it is one address form away, and **US is not an active
country**, which is the only thing currently preventing it.

---

## 7. Morocco business model — what the repository does and does not establish

Searched across every project document for TVA, VAT, HT, TTC, tax, fiscal,
invoice, cooperative taxation and marketplace fiscal model.

**What the repository establishes:**

- The current configuration is a **demo leftover**, recorded since P0
  (`EXISTING_SYSTEM_RISKS.md` R-06, ADR-017).
- Correction is the **owner's**, never automatic: *"No automatic correction is
  authorised. Not now, not in a later phase, not as a 'migration helper'"*
  (ADR-017), reaffirmed by ADR-209 and ADR-127.
- Correcting taxes **needs a commercial decision about whether prices are
  TTC-inclusive** — R-06 says so in those words.
- ADR-209 gates cooperative **financial visibility** on it.

**What the repository does *not* establish:**

- Whether TWIZA's catalogue prices are meant to be HT or TTC.
- Which Moroccan VAT rate applies to artisanal copper and Berber rugs.
- TWIZA's own VAT registration status.
- Whether cooperatives' fiscal statuses affect the **customer** sale.

The store's own configuration **contradicts itself** on the first point: 590
customers in groups that display HT, 519 in a group that displays TTC. That is
not a documented decision; it is two defaults that never had to agree because
the rate has always been zero.

> **OWNER / ACCOUNTING DECISION REQUIRED.**

---

## 8. External legal and accounting facts

**No external research was performed**, and none was requested.

> **Repository evidence cannot determine the legally correct VAT rate or
> treatment.**

The repository can prove what is configured, what is charged and what would
change. It cannot prove what Moroccan law requires of this seller for these
goods. See §20 for the questions that must go to the owner and their accountant.

---

## 9. Selling price vs cooperative purchase price — they do not meet

The two money layers, traced column by column:

```
CUSTOMER LAYER      ps_product.price (HT)  →  cart  →  order_detail  →  invoice
                       ↑ tax rules group applies HERE, and only here

TWIZA LAYER         ts_cooperative_product_offer.purchase_price   DECIMAL(20,6)
                       ↓ snapshotted at receiving (ADR-020)
                    ts_stock_batch.purchase_price_snapshot        DECIMAL(20,6)
                       ↓ copied onto the line, never looked up again
                    ts_settlement_line.unit_purchase_price        DECIMAL(20,6)
                       ↓
                    SettlementPolicy::lineAmount(qty, unitPrice)
```

**Which tax rule affects which layer:** the tax rules group affects the
**customer layer only**. It appears in the cart, the order line and the invoice.
It appears **nowhere** in the TWIZA layer.

### 9.1 Does TWIZA settlement math incorporate tax?

**No. Measured, not asserted:**

- Searching `src/Application/Settlement`, `src/Domain/Settlement` and
  `SettlementRepository` for *tax*, *TVA*, *VAT*, *HT* or *TTC* returns
  **zero matches** in any identifier, string or comment.
- The whole of the money arithmetic is one line:
  ```php
  public static function lineAmount(int $quantity, string $unitPrice): string
  {
      return bcmul((string) $quantity, self::normalise($unitPrice), self::SCALE);
  }
  ```
- **No TWIZA class reads `ps_product.price` at all.** The catalogue's selling
  price is never an input to a settlement, a batch, a movement or a statement.

**Settlement is quantity × snapshotted purchase price, in `bcmul`, with no tax
term.** It relies only on snapshots.

### 9.2 A correction to the record

ADR-017 and R-06 both say *"any HT/TTC margin computed today is arithmetically
wrong"*, and ADR-209 inherits it. **No margin is computed today** — the module
computes no margin at all, and never has. The sentence was written in P0 before
the settlement arithmetic existed, and the code that eventually arrived did not
contain the thing it warned about.

**This does not dissolve the ADR-209 gate**, and the gate is not being reopened
here. What survives is the real reason, and it is a governance reason rather
than an arithmetic one:

> Showing a cooperative what TWIZA sold its goods for, next to what TWIZA owes
> it, requires the store's own price to mean a settled thing. Today it means one
> number to 519 customers and the same number under a different label to 590
> others, at a rate nobody chose. That is not a foundation to publish financial
> figures on.

**Purchase price must not be assumed to inherit the customer tax rule.** It is a
supplier price in MAD, and whether it is HT or TTC is a **separate** question
from the catalogue's — §20, question 6.

---

## 10. Downstream impact of a hypothetical correction

### 10.1 Catalogue — **WOULD** change

| Surface | Effect at MA 20 % |
|---|---|
| Displayed price, groups #1/#2/#3 (590 customers) | **label unchanged at 100.00** — they display HT — but the cart adds 20 % |
| **Displayed price, group #4 ClientQO (519 customers)** | **100.00 → 120.00.** Visible, immediate, on every product page |
| Cart total | +20 % on every line |
| Order-line tax | `tax_rate` 0.000 → 20.000, `tax_name` populated |
| Invoice | first non-zero `order_invoice_tax` rows this store has ever had |
| Combination pricing | **no effect** — no active product has a combination |
| The 3 active specific prices | **`reduction_tax = 1` starts to bite** — the discount is taken off the TTC price, changing the net |

Whole active catalogue: Σ HT **24 879.00** → Σ TTC **29 854.80**, **+4 975.80
(+20.00 %)**. Under MA 0 % (group #56): **no numeric change anywhere**.

### 10.2 Existing orders — **WOULD NOT** change

Proved from stored data, not from expectation:

- `ps_order_detail` **snapshots** `id_tax_rules_group`, `tax_rate`,
  `tax_computation_method`, `unit_price_tax_excl`, `unit_price_tax_incl`,
  `total_price_tax_excl`, `total_price_tax_incl`, `original_product_price` —
  20 tax/price columns, **populated at order time, never derived on read**.
- **377** order-detail rows carry `id_tax_rules_group = 52` and **221** carry
  `0`. Those are historical facts already written down.
- `PS_ORDER_RECALCULATE_PRICES` is **not set**.
- Updating `ps_product.id_tax_rules_group` writes `ps_product` and
  `ps_product_shop`. **It cannot reach** `ps_order_detail`,
  `ps_order_detail_tax`, `ps_order_invoice`, `ps_order_invoice_tax` or
  `ps_orders` — no foreign key, no trigger, no view, no cascade.

**A correction is prospective only.**

### 10.3 TWIZA — **WOULD NOT** change

| Component | Reads `id_tax_rules_group`? | Effect |
|---|---|---|
| Availability | no | none |
| Ledger / movements | no | none |
| Batches / purchase-price snapshots | no | none |
| Reservations · fulfilment · settlements · returns | no | none |
| Publication | no | none |
| Product proposals | **names it only to forbid it** | none |
| Offers / revisions | **names it only to forbid it** | none |

**Every module site that touches the column, exhaustively:**

1. `ProductCatalogue` — **reads** it in three `SELECT`s and passes it to
   `isRiskyTaxGroup()`, which produces a **non-blocking warning** (ADR-050).
2. `OfferIntegrityRepository::productWithTaxQualityWarning()` — **reads** it in a
   diagnostic join.
3. `ProductProposalValidator::forbiddenFields()` — **names it to refuse it**.
4. `OfferRevisionValidator` — **names it to refuse it**.

**No module writes it.** That is enforced by the `proposal_module_writes_catalogue`
ERROR diagnostic and by a test walking every non-test PHP file (ADR-207,
ADR-221). Correcting the group therefore changes **one** observable module
behaviour: `offer_product_tax_quality_warning` and
`product_tax_group_warning` stop firing.

---

## 11. Historical order safety

`ps_order_detail` preserves, per line: `product_price`,
`unit_price_tax_excl`, `unit_price_tax_incl`, `total_price_tax_excl`,
`total_price_tax_incl`, `tax_rate`, `tax_name`, `tax_computation_method`,
`id_tax_rules_group`, `original_product_price`, `original_wholesale_price`,
`reduction_amount_tax_incl/excl`, `total_shipping_price_tax_incl/excl`,
`ecotax`, `ecotax_tax_rate`, `total_refunded_tax_incl/excl` — all
`DECIMAL(20,6)` except the rates.

**What the 598 real orders record:**

| Measure | Value |
|---|---|
| Σ `total_paid_tax_incl` | **129 663.000000** |
| Σ `total_paid_tax_excl` | **129 663.000000** |
| Σ difference | **0.000000** |
| Orders where incl ≠ excl | **0** |
| Order-detail lines where incl ≠ excl | **0 of 598** |
| Distinct `order_detail.tax_rate` | **`0.000`** — one value |
| Distinct `order_detail.tax_name` | **empty string** — one value |
| `order_detail_tax` rows | **0** |
| `order_invoice` rows / Σ(incl−excl) | 249 / **0.000000** |
| `order_invoice_tax` rows | **0** |
| Distinct `carrier_tax_rate` | `0.000` |
| Currency / conversion rate | `2` (MAD) / `1.000000` — one value each |
| Date range | 2026-04-04 … **2026-08-13** |

**Not one dirham of tax has ever been charged or invoiced by this store.**

**Risk flagged.** Nothing in PrestaShop recalculates a historical order on a
catalogue tax change; the only code paths that rewrite `order_detail` tax
columns are explicit Back-Office order edits and refunds, which are operator
actions on one order at a time. TAX-FIX-1 must not perform any such action, and
gate 13 of §15 says so. **No historical order was recalculated in this phase.**

---

## 12. Target options

Each option is stated with its **business assumption first**, because the
assumption is the part the repository cannot supply.

### OPTION A — a Moroccan tax-rules group at the approved rate

- **Assumption:** TWIZA is VAT-liable and these goods carry Moroccan VAT
  (20 %, 14 %, 10 % or 7 %).
- **Rows:** 16 active — and a decision on the 49 inactive and the 4 on group 0.
- **Customer price:** group #4 (**519 customers**) sees prices rise by the rate.
  Groups #1/#2/#3 see the same label and pay more at checkout. **Unless the HT
  prices are lowered so the TTC price is preserved — a separate, larger change.**
- **Orders:** historical untouched; all future orders carry real tax.
- **SSP/TWIZA:** no effect except the warning clearing.
- **Implementation:** trivial — group #53/#54/#55 already exists and is correct.
  **7 % has no group** and would have to be created in the BO (§3.4).
- **Rollback:** trivial — restore per-product ids.
- **Risks:** **the highest.** Real price changes for real customers, real fiscal
  obligations, and the HT/TTC split between customer groups becomes visible and
  must be resolved first.

### OPTION B — the Moroccan zero-rate group (#56)

- **Assumption:** these sales are legitimately not VAT-bearing, *or* the correct
  rate is not yet determined and the store should say **explicitly** what it is
  already doing implicitly.
- **Rows:** the same 16.
- **Customer price:** **no numeric change whatsoever.** 0 % → 0 %.
- **Orders:** historical untouched; future orders record a Moroccan zero rate
  with a real `tax_name` instead of a silent nothing.
- **SSP/TWIZA:** no effect; `offer_product_tax_quality_warning` clears.
- **Implementation:** trivial — group #56 exists, correct, unused.
- **Rollback:** trivial.
- **Risks:** **the lowest.** It changes the *meaning* of the configuration
  without changing a single price. **It does not answer the VAT question** — it
  makes the current answer explicit and auditable, and closes the US-DC exposure.

### OPTION C — different groups by product type

- **Assumption:** Moroccan VAT differs across copperware, textiles and food.
- **Rows:** 16, individually classified — **requires a per-product fiscal
  determination that does not exist**.
- **Everything else:** as Option A, per subset.
- **Implementation / rollback:** same mechanics, more decisions.
- **Risks:** only worth doing if the accountant says the rates genuinely differ.

### OPTION D — keep #52, rename or reconfigure it

- **Assumption:** the rule never applies in Morocco, so only the name misleads.
- **Rows:** zero product rows change.
- **Customer price / orders / TWIZA:** no change.
- **Implementation:** rename the group, or delete rule #52.
- **Rollback:** trivial.
- **Risks:** **rejected as a target, and this is not a preference.** The store
  would still be on a **US** group with a **live 6 % rule for Washington DC**.
  Activating the US country — one Back-Office checkbox, entirely plausible for a
  store selling Moroccan crafts abroad — would immediately charge 6 % US sales
  tax to a DC customer, computed by a Moroccan seller who never chose it.
  Renaming a group hides that; it does not remove it. **Option D leaves the only
  live defect live.**

### Not recommending between A, B and C

A, B and C differ **only** by the business and legal premise in §7 and §8, which
the repository does not contain. Recommending one would be manufacturing that
premise. §20 asks for it instead.

---

## 13. Correction candidate set — READ-ONLY

**No product was updated.** `PROPOSED_TARGET = UNDECIDED` throughout, because
§20 question 2 is unanswered.

| id | Name | Active | Old group | Proposed | Price HT | Sales lines | TWIZA | Risk |
|---|---|---|---|---|---|---|---|---|
| 1240 | قنينة النحاس النقي 100% | 1 | 52 | **UNDECIDED** | 199.00 | 1 | no | MEDIUM |
| 1242 | Bracelet en Cuivre | 1 | 52 | **UNDECIDED** | 100.00 | 3 | no | MEDIUM |
| 1244 | Tapis Berbère de Boujaad | 1 | 52 | **UNDECIDED** | 4 000.00 | 1 | no | MEDIUM |
| 1245 | Tapis Khemisset Berbère | 1 | 52 | **UNDECIDED** | 6 000.00 | 0 | no | LOW |
| 1248 | Théière Nomade en Cuivre | 1 | 52 | **UNDECIDED** | 500.00 | 1 | no | MEDIUM |
| 1249 | Théière Artisanale Marocaine | 1 | 52 | **UNDECIDED** | 350.00 | 1 | no | MEDIUM |
| 1250 | Tapis Boucherouite | 1 | 52 | **UNDECIDED** | 3 999.00 | 1 | no | MEDIUM |
| 1251 | Tapis Azilal | 1 | 52 | **UNDECIDED** | 3 500.00 | 1 | no | MEDIUM |
| 1252 | Gourde Artisanale en Cuivre | 1 | 52 | **UNDECIDED** | 180.00 | 0 | no | LOW |
| **1253** | **Bracelet en cuivre artisanal** | 1 | 52 | **UNDECIDED** | 100.00 | 0 | **YES** | **HIGH — Pilot 1** |
| 1254 | Mug en cuivre élégant | 1 | 52 | **UNDECIDED** | 199.00 | 0 | no | LOW · **specific price `reduction_tax=1`** |
| 1255 | Bracelet en cuivre authentique | 1 | 52 | **UNDECIDED** | 199.00 | 0 | no | LOW · **specific price `reduction_tax=1`** |
| 1256 | Tapis Berbère de Beni Ouarain | 1 | 52 | **UNDECIDED** | 2 555.00 | 0 | no | LOW |
| 1257 | Tapis Berbère de Taznakht | 1 | 52 | **UNDECIDED** | 2 549.00 | 0 | no | LOW |
| 1258 | Set en cuivre élégant | 1 | 52 | **UNDECIDED** | 199.00 | 0 | no | LOW · **specific price `reduction_tax=1`** |
| 1260 | Gobelet Artisanal en Cuivre | 1 | 52 | **UNDECIDED** | 250.00 | 0 | no | LOW |

**Risk key.** HIGH = carries a TWIZA offer, so it is the one product where a
catalogue change and the SSP pilot meet. MEDIUM = has sales history, so any
price change is visible to returning customers. LOW = neither.

**Deliberately out of the candidate set, pending an owner decision:** the **49
inactive products on group #52** and the **4 products on group 0**. They sell
nothing today. Including them multiplies the blast radius by four for no
customer-visible benefit; excluding them leaves the catalogue internally
inconsistent the day one is reactivated. **That is a scope question for the
owner, not a technical one** — §20, question 3.

---

## 14. Rollback design

Designed before the correction exists, per §14 of the brief.

### 14.1 Export before touching anything

```sql
-- TAX-FIX-1 step 1, BEFORE any UPDATE.
SELECT p.id_product, p.id_tax_rules_group AS original_trg,
       ps.id_shop, ps.id_tax_rules_group AS original_trg_shop
FROM   qb0j_product p
JOIN   qb0j_product_shop ps ON ps.id_product = p.id_product
ORDER  BY p.id_product, ps.id_shop;
```

Written to a timestamped CSV **outside** the web root, mode 600, alongside the
`mysqldump`. **Both tables**, because `ps_product_shop` carries its own copy and
today the two agree in **0 mismatch rows** — a rollback that restores only
`ps_product` would break that agreement.

### 14.2 Fingerprints, before and after

The same md5-over-ordered-rows method used throughout this programme.
**Measured now**, and to be re-measured at both ends of TAX-FIX-1:

| Table / projection | md5 | Rows |
|---|---|---|
| `product(id, active, price, trg)` | `09446c12ce1663dbc465ac0b9a9449b5` | 69 |
| `product_shop(id, shop, trg, active, price)` | `69de82c68f469e4a2f239af49163b253` | 69 |
| `tax` | `72d51aa6ca3efcad21befbd9721e49a7` | 57 |
| `tax_rule` | `531a81aad2ad72127f88e388e2c2eaab` | 56 |
| `tax_rules_group` | `c929768b260d5c190541dceaebb4a199` | 56 |
| `stock_available` | `f2377618b5eaef060c94b5d3904a833e` | 77 |
| `ts_cooperative_product_offer` | `819eb684f210507e2274a43948f25aa2` | 1 |
| `ts_stock_movement` | `3268bfddb9d88406c011bb63455ab353` | 1 |
| `ts_stock_batch` | `6bb3df0a4eb2bc181c07aacc122c65bd` | 1 |
| `specific_price` | `26481acc6f2edd592d21ae5a209b7f8f` | 22 |

Expected outcome of TAX-FIX-1: **only the first two move.** Everything else,
including `tax`, `tax_rule` and `tax_rules_group` themselves, must be identical
— a correction reassigns products, it does not edit the tax model.

### 14.3 Rollback restores rows, not the database

```sql
-- One statement per exported row. Explicit id, explicit value, no wildcard.
UPDATE qb0j_product      SET id_tax_rules_group = :original_trg      WHERE id_product = :id;
UPDATE qb0j_product_shop SET id_tax_rules_group = :original_trg_shop WHERE id_product = :id AND id_shop = :shop;
```

**Why not restore the dump.** The store took an order **today**, mid-audit
(597 → 598). Between a correction and a rollback the shop keeps selling, and a
full restore would **destroy every order, customer and cart created in that
window**. The dump is the disaster floor; **the per-row restore is the actual
rollback**.

### 14.4 Rollback under concurrent live activity

- Restore **only the `id_product` values in the export**. A product created
  after the correction is not in the export and **must not be touched** — it was
  created under the new configuration deliberately.
- **Never** `UPDATE … WHERE id_tax_rules_group = <new>` — that would sweep up
  products a human assigned in the meantime.
- Re-verify the two product fingerprints against §14.2 afterwards. They must
  match **only if no product was created or edited in the window**; if they do
  not, diff row-by-row against the export rather than assuming failure.
- Orders placed in the window keep the tax they were charged (§10.2). **A
  rollback of the catalogue is not a refund**, and if real tax was charged and
  the decision is reversed, that is an accounting matter, not a database one.
  **This must be understood before, not after.**

---

## 15. TAX-FIX-1 execution gates

None executed. All thirteen must clear.

| # | Gate | Status |
|---|---|---|
| 1 | Owner explicitly approves the target tax model | **OPEN** — §20 Q1–Q4 |
| 2 | Accountant / legal confirmation of the Moroccan treatment | **OPEN** — §20 Q2, Q5 |
| 3 | Exact target group and rate identified by id | **OPEN** — depends on 1 & 2. If 7 % is chosen, **the group must be created first** (§3.4) |
| 4 | All affected products enumerated | **READY** — §13, 16 active; the 49+4 inactive still a scope decision (Q3) |
| 5 | Before-values exported, both tables, off web root, mode 600 | **DESIGNED** — §14.1 |
| 6 | **Fresh verified DB backup** — gzip tested, `-- Dump completed`, table count, md5 | **REQUIRED. The SSP-5 backup does not count** |
| 7 | Controlled window decision | **OPEN** — the store is taking orders daily; a correction mid-checkout splits a cart's pricing |
| 8 | **One** representative product corrected and verified before the bulk | **DESIGNED** — §16 |
| 9 | No code hard-codes the old group | **CLEARED NOW** — §5.1; re-verify at execution |
| 10 | Rollback script prepared and dry-run | **DESIGNED** — §14.3 |
| 11 | Post-change cart / price / invoice smoke test | **DESIGNED** — §16 |
| 12 | SSP / TWIZA regression: suite, 646 diagnostics, Pilot 1, `stock_available` | **DESIGNED** — §16 |
| 13 | **No historical order rewritten** | **DESIGNED** — §16, and proved possible by §10.2 |

---

## 16. Verification plan for TAX-FIX-1

**Before**

1. Export §14.1; record the ten fingerprints of §14.2.
2. Full suite, 646 diagnostics, Pilot 1 counters, `stock_available` md5.
3. Record Σ HT of the 16 active products (**24 879.00** today).

**One product first — gate 8**

4. Correct **exactly one LOW-risk product with no sales and no specific price**
   — **#1245**, **#1252**, **#1256**, **#1257** or **#1260**. **Not #1253**: it
   carries the Pilot 1 offer. **Not #1254/#1255/#1258**: `reduction_tax = 1`.
5. Re-resolve through `TaxManagerFactory` under: Moroccan address, Moroccan
   address with a different postcode, **no address**, and guest.
6. Confirm the displayed price in **both** display modes — group #3 (HT) and
   **group #4 ClientQO (TTC, 519 customers)**.
7. Build a cart with it and confirm the totals; **do not place an order**
   (standing constraint: no test orders on twiza.pro).
8. Confirm the other 15 products are **unchanged**.
9. **If any number moved that the owner was not told would move — STOP and
   report.** §12's price tables are the prediction; this is the check against it.

**Bulk**

10. Remaining products in one transaction, explicit id list, `ps_product` **and**
    `ps_product_shop`.
11. Re-verify all ten fingerprints: the two product ones **changed as predicted,
    row for row**; the other eight **identical**.

**After — nothing else may have moved**

12. **Existing orders untouched** — re-measure §11's table. Σ incl, Σ excl,
    Σ difference, distinct `tax_rate`, `order_detail_tax` rows, `order_invoice_tax`
    rows must be **exactly** as recorded there, allowing only for orders genuinely
    placed in the window, which are listed individually.
13. **Pilot 1 unchanged** — offer #289 at 60.000000, batch #677 snapshot,
    1 ledger movement, publication `reverted`, membership #140↔#303.
14. **`stock_available` md5 identical** — `f2377618b5eaef060c94b5d3904a833e`.
15. **TWIZA offer / batch / ledger fingerprints identical.**
16. Full suite; **646 diagnostics** with
    `offer_product_tax_quality_warning` **now at 0** — that is the gate ADR-209
    named, and the only diagnostic that should change.
17. Module version and schema **unchanged at 1.11.0 / 21** — a business-data
    correction is not a module release.

**Explicit price-change acknowledgement**

18. If the target is A or C, **§12's per-product before/after table is signed off
    by the owner before step 4**, not discovered afterwards. Under Option B the
    prediction is *no number changes*, and any number that does is a defect.

---

## 17. Diagnostic assessment

### 17.1 What the two checks actually test

**`offer_product_tax_quality_warning`** — `OfferIntegrityRepository`, severity
**WARNING**, currently **count = 1**, sample `PILOT-OFFER-001`:

```sql
FROM ts_cooperative_product_offer o
INNER JOIN product p           ON p.id_product = o.id_product
INNER JOIN tax_rules_group trg ON trg.id_tax_rules_group = p.id_tax_rules_group
WHERE trg.name LIKE 'US-%' OR trg.name LIKE '%United States%'
```

**`product_tax_group_warning`** — `ProductCatalogue::isRiskyTaxGroup()`,
non-blocking, via `RISKY_TAX_GROUP_PATTERN = '/^US-|United States|US-DC/i'`.

### 17.2 Assessment

| Question | Answer |
|---|---|
| Tied to name, id, country or applicable rule? | **The group's NAME. Nothing else.** Both are string matches |
| Can it distinguish a bad-looking name from actually-wrong tax? | **No.** It never reads `tax_rule`, never reads `id_country`, and never asks what rate a Moroccan address would resolve to |
| **Is its current wording truthful?** | **Yes.** *"Offers whose product uses a flagged tax rules group"* and *"a data-quality risk"*. It claims a **flagged group**, which is exactly what it detects. It does **not** claim wrong tax is being charged |
| Does it fire correctly today? | **Yes** — 1 offer, product #1253, group #52 |
| Severity | **WARNING, non-blocking, ADR-050.** Correct: this is a business decision, not a module defect |

**No factual defect in the check. It is therefore not modified in this phase**,
per §17 of the brief.

### 17.3 Two blind spots, documented for later

1. **A wrongly-rated Moroccan group is invisible.** Move every product to
   *MA Standard Rate (20%)* and then edit tax #53 to 2 %, and both checks go
   quiet — the name still starts with `MA`. The check would report a clean
   catalogue that charges the wrong rate.
2. **Group 0 is invisible.** `isRiskyTaxGroup()` returns `false` for
   `<= 0`, and the diagnostic's `INNER JOIN` drops those rows entirely. **Four
   products, 221 order lines**, on no tax group at all — reported by nothing.

**Proposed later improvement — NOT implemented here.** A check that resolves the
**actual applicable rate for the shop's own default country** through the
`tax_rule` table, and reports a product whose group yields *no matching rule*.
That would catch #52 for the real reason, catch group 0, and stay silent on a
correctly-configured Moroccan group at any rate. It belongs to TAX-FIX-1 or a
successor, where the expected answer is known — writing it now would require
encoding a target rate that §20 has not yet supplied.

---

## 18. No business write — closure verification

| Invariant | State |
|---|---|
| Product tax groups | **unchanged** — `09446c12ce1663dbc465ac0b9a9449b5` |
| `product_shop` | **unchanged** — `69de82c68f469e4a2f239af49163b253` |
| Product prices | **unchanged** (same fingerprint) |
| `tax` / `tax_rule` / `tax_rules_group` | **unchanged** — `72d51aa6…` / `531a81aa…` / `c9297682…` |
| `specific_price` | **unchanged** — `26481acc…` |
| Order data | **unchanged** — 598 orders / 598 order-detail rows |
| `stock_available` | **unchanged** — `f2377618b5eaef060c94b5d3904a833e`, 77 rows |
| TWIZA ledger / batches / offers | **unchanged** — `3268bfdd…` / `6bb3df0a…` / `819eb684…` |
| Pilot 1 | **unchanged** |
| Settlements | **unchanged** — 0 rows, as before |
| Product proposals | **0 rows** |
| Migration | **none created** |
| Module version / schema | **1.11.0 / 21 — not bumped** |
| Tax configuration | **not written** |
| `_PS_MODE_DEV_` | **false throughout — never changed** |
| Core / theme / `quickorder` / `cooperativemaker` / `orderdeliverydocs` | **untouched**, including `localization/ma.xml` despite the defect in §3.4 |

Everything measured in this phase was measured with `SELECT`. The only files
written are documentation.

---

## 19. Owner decisions required

Only what the repository cannot answer.

1. **Are customer-facing TWIZA prices intended to be TTC or HT?**
   The store currently answers **both**: 590 customers in groups displaying HT,
   **519 in ClientQO displaying TTC**. Today they coincide because the rate is
   zero. They will not coincide after any non-zero correction, and **this must be
   settled before, not after** (§3.7).

2. **What Moroccan VAT treatment is legally correct for artisanal copperware and
   Berber rugs?** Available: 20 %, 14 %, 10 %, 0 % as groups; **7 % exists as a
   tax with no group** (§3.4). *Repository evidence cannot determine the legally
   correct VAT rate or treatment.*

3. **Does one treatment apply to all products, and does the correction include
   the inactive ones?** 16 active, **49 inactive on #52**, **4 on group 0**
   (§13).

4. **Should displayed final prices stay numerically unchanged after the
   correction, or should tax be added on top?** Unchanged ⇒ HT prices must be
   **lowered** so TTC lands on today's number — a second, larger change touching
   `ps_product.price`, out of scope here. Added on top ⇒ ClientQO's 519 customers
   see prices rise by the rate on the day of the change.

5. **Is TWIZA VAT-registered, and what accounting treatment applies?** The store
   has **never charged or invoiced tax** — 598 orders, Σ tax `0.000000`,
   `order_invoice_tax` empty. If registration was required earlier, that is an
   accounting matter beyond a configuration fix, and this audit raises it rather
   than resolving it.

6. **Do cooperatives' own fiscal statuses affect the CUSTOMER sale, or only
   supplier settlement?** The code answers the *implementation* half — settlement
   is `quantity × purchase_price_snapshot` with **no tax term**, and no TWIZA
   class reads the catalogue price (§9). Whether `purchase_price` is HT or TTC,
   and whether a cooperative invoices VAT to TWIZA, is **not** answered anywhere
   and is a different question from the customer rate.

**One recommendation is made, because it needs no premise:** whatever the answer
to 1–6, **group #52 should not remain**. It is a US group with a live 6 % rule
that only Washington DC triggers, on a Moroccan store. Activating the US
country — one Back-Office checkbox — makes it real. **Option B (`MA Zero Rate
(0%)`) changes not one displayed price, removes that exposure, and makes the
store's actual behaviour explicit and auditable.** It is the smallest safe move
and it does not pre-empt questions 1–6; it can be superseded by Option A or C the
day the accountant answers.

---

## 20. Files changed

| File | Change |
|---|---|
| `docs/TAX_GOV_1_CATALOGUE_TAX_AUDIT.md` | **new** — this document |
| `docs/ROADMAP.md` | forward-only entry |
| `docs/WORK_LOG.md` | forward-only entry |

**No ADR was created.** This phase surfaced a **business decision** and produced
evidence; it established no durable architectural decision. ADR-017, ADR-050,
ADR-127, ADR-207 and ADR-209 are **unchanged and not rewritten**. §9.2's
correction to the ADR-017/R-06 wording is recorded **here**, as evidence,
without editing accepted history — and the ADR-209 gate stands.

**No code, schema, migration, test, diagnostic or translation was changed.**
