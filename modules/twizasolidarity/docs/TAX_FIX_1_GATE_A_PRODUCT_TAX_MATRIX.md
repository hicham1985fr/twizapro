# TAX-FIX-1 — Gate A — Moroccan product tax classification & TTC governance

**Phase.** TAX-FIX-1, **Gate A only**. **Date.** 2026-08-13.
**Module version.** 1.11.0 · **schema** 21 — **neither bumped.** No migration.
**Business data written: none.** No product, price, tax group, tax rule, customer
group, specific price, order, `stock_available` or ledger row was modified.

Follows [TAX_GOV_1_CATALOGUE_TAX_AUDIT.md](TAX_GOV_1_CATALOGUE_TAX_AUDIT.md).
Gate B is **not** entered in this run.

---

## 0. What Gate A found that Gate A was not looking for

1. **`ps_product.price` and `ps_product_shop.price` disagree on product #1240** —
   199.000000 vs **189.000000**. PrestaShop reads `product_shop` in shop context,
   so **189 is the real price**, and TAX-GOV-1's inventory — which read
   `ps_product.price` — was wrong for that one row. Corrected throughout.
2. **The TTC-preserving correction is arithmetically exact** for all 16 active
   products at all four Moroccan rates, and **also preserves every discounted
   price**, because all three active specific prices are `reduction_tax = 1`.
3. **Exempt and zero-rated *are* distinguishable in PrestaShop**, and the
   distinction survives into order history via `order_detail.tax_name`.
4. **The customer group that matters is already correct.** ClientQO —
   **491 of 495 buyers, 599 of 605 order rows** — displays tax-included. Its
   label does not move. The three tax-excluded groups have **4 buyers between
   them, ever**.
5. **The catalogue is two businesses**, and D2 is not hypothetical: 16 active
   Moroccan artisanal crafts, 53 inactive imported consumer goods.

---

## 1. Fresh preflight — measured, not inherited

| Fact | Measured |
|---|---|
| Branch / HEAD | `master` · `30d96d5d` · **0 remotes** |
| PrestaShop / PHP / MariaDB | 8.2.0 · 8.1.34 · 11.8.8-MariaDB |
| Prefix / admin / theme | `qb0j_` · `adminstationa` · `twiza` |
| Module / `ps_module` / schema | **1.11.0 / 1.11.0 / 21** — all agree |
| `TS_STOCK_COEXISTENCE_MODE` | `observe` |
| `_PS_MODE_DEV_` | **false**, file *and* runtime |
| Tests | **11 858 / 11 858 / 0 failed** |
| Diagnostics | **646 checks / 3 problems** — the same three as TAX-GOV-1 |
| Lint | **273 module PHP files clean** |
| Products | **69 total / 16 active** · 6 combinations · 22 specific prices |
| Orders / order_detail / customers | **602 / 603 / 1 075** |
| Newest order | **#1406 `PLEKNHBKD` 2026-08-13 17:08:04** |
| Tax / tax_rule / tax_rules_group | **57 / 56 / 56** |
| Active countries / shop country | **1** / 151 MA (default 151) |
| `PS_TAX` · `PS_TAX_DISPLAY` · address type | `1` · `1` · `id_address_delivery` |
| `PS_ROUND_TYPE` / `PS_PRICE_ROUND_MODE` | **2 (`ROUND_LINE`)** / 2 (half-up) |
| Compute / display precision | **6 / 2**; MAD precision **2** |
| Currency | MAD default, active; USD inactive |
| TWIZA | 1 cooperative · 1 membership · 1 offer · **0 revisions · 0 proposals** · 1 batch · 1 movement · 1 publication · 0 reservations/fulfilments/settlements/returns/shipments |
| Pilot 1 | offer #289 **60.000000 approved/eligible active=1 coop=303 product=1253** · batch #677 snapshot **60.000000 open** · ledger **1 movement, +3** · membership **#140↔#303 operator** |

### 1.1 Drift analysis

**Module drift: none.** Only `config_fr.xml`, PrestaShop-generated, untracked.
Outside the module: `cooperativemaker/config_fr.xml`, `quickorder/config_fr.xml`,
`orderdeliverydocs` — pre-existing, untouched.

**Live-shop movement since TAX-GOV-1 closed, all explained:**

| Measure | TAX-GOV-1 | Now | Explanation |
|---|---|---|---|
| Orders | 599 | **602** | three real customer orders, newest #1406 at 17:08 today |
| `order_detail` | 600 | **603** | their lines |
| Customers | 1 074 | **1 075** | one new registration |
| ClientQO members | 519 | **520** | that registration joined `quickorder`'s group |
| `stock_available` md5 | `d3110463…` | **`846e6ce1…`** | those orders decremented stock |
| Product #1253 name | *Bracelet en cuivre artisanal* | ***Bracelet Magnétique Artisanal*** | **an owner edit in the Back Office** |
| Product #1240 FR name | — | *Prenez soin de votre santé* | pre-existing; the AR name is the copper one |

**None of it is module drift**, and none of it touches tax configuration. Every
tax-relevant fingerprint is **byte-identical to TAX-GOV-1**:
`product` `09446c12…` · `product_shop` `69de82c6…` · `tax` `72d51aa6…` ·
`tax_rule` `531a81aa…` · `tax_rules_group` `c9297682…` ·
`specific_price` `26481acc…` · `group` `c4551c42…`.

**Product #1253 was renamed by the owner while TAX-GOV-1 was closing.** Flagged
because Wave 5 depends on that row and its identity must be re-confirmed at
execution time, not assumed from this document.

---

## 2. The real PrestaShop price equation

Reconstructed at runtime through `Product::getPriceStatic()` — the same call the
front office makes — under a Moroccan context. Nothing persisted.

```
ps_product_shop.price                  ← the base, stored TAX-EXCLUDED
  × tax rules group resolved for the delivery address   (TaxRulesTaxManager)
  − specific price / reduction          (adjusted for reduction_tax)
  − group reduction                     (all four groups: 0.00)
  → rounded per PS_ROUND_TYPE=ROUND_LINE, PS_PRICE_ROUND_MODE=half-up, 2 dp
  = the number shown, and the number charged
```

**Two independent switches, routinely confused:**

- **the tax rules group** decides the *rate*;
- **`Group::price_display_method`** decides *which of the two numbers is shown*.

**The amount charged at checkout is always the tax-included one.** The display
method never changes what is paid.

### 2.1 Measured today, all 16 active products

`Product::getPriceStatic()`, 6 decimals, Moroccan context:

| id | `product.price` | `product_shop.price` | HT | TTC | with reduction |
|---|---|---|---|---|---|
| 1240 | 199.00 | **189.00** | 189.0000 | **189.0000** | — |
| 1242 | 100.00 | 100.00 | 100.0000 | 100.0000 | — |
| 1244 | 4 000.00 | 4 000.00 | 4 000.0000 | 4 000.0000 | — |
| 1245 | 6 000.00 | 6 000.00 | 6 000.0000 | 6 000.0000 | — |
| 1248 | 500.00 | 500.00 | 500.0000 | 500.0000 | — |
| 1249 | 350.00 | 350.00 | 350.0000 | 350.0000 | — |
| 1250 | 3 999.00 | 3 999.00 | 3 999.0000 | 3 999.0000 | — |
| 1251 | 3 500.00 | 3 500.00 | 3 500.0000 | 3 500.0000 | — |
| 1252 | 180.00 | 180.00 | 180.0000 | 180.0000 | — |
| **1253** | 100.00 | 100.00 | 100.0000 | **100.0000** | — |
| 1254 | 199.00 | 199.00 | 199.0000 | 199.0000 | **159.0000** |
| 1255 | 199.00 | 199.00 | 199.0000 | 199.0000 | **169.0000** |
| 1256 | 2 555.00 | 2 555.00 | 2 555.0000 | 2 555.0000 | — |
| 1257 | 2 549.00 | 2 549.00 | 2 549.0000 | 2 549.0000 | — |
| 1258 | 199.00 | 199.00 | 199.0000 | 199.0000 | **169.0000** |
| 1260 | 250.00 | 250.00 | 250.0000 | 250.0000 | — |

**Σ active TTC today = 24 869.00 MAD.** TAX-GOV-1 reported 24 879.00; the 10 MAD
difference is product #1240, and **this figure is the correct one**.

### 2.2 Per customer group, product #1253

| Group | pdm | Displays | **Charged** |
|---|---|---|---|
| #1 / #2 / #3 | 1 = tax excl | 100.00 | **100.00** |
| #4 ClientQO | 0 = tax incl | 100.00 | **100.00** |

Identical today, because the resolved rate is 0 %.

### 2.3 Address contexts

| Context | Rate under group #52 | 100.00 HT → |
|---|---|---|
| Moroccan address (151) | **0 %** | 100.00 |
| No address / default | **0 %** | 100.00 |
| US Washington DC (21/56) | **6 %** | 106.00 |

---

## 3. The TTC preservation invariant

Formalising D1:

> **`TARGET_FINAL_TTC(P)` = the price the customer is expected to pay** = the
> tax-included price `Product::getPriceStatic()` returns **today**, per §2.1.

After correction, for every product P and every Moroccan address:

```
ps_round( TaxCalculator(target_group)->addTaxes( new_base_price ), 2 )
    == TARGET_FINAL_TTC(P)
```

with `new_base_price = TaxCalculator(target_group)->removeTaxes(TARGET_FINAL_TTC(P))`
stored at the column's full `DECIMAL(20,6)`.

**This is PrestaShop's own arithmetic**, not a reimplementation — `removeTaxes()`
and `addTaxes()` are the methods `Product::priceCalculation()` itself calls.

### 3.1 The round-trip verified, all 16 products × all 4 rates

Computed and checked back. **Every one returns the target TTC exactly at 2 dp.**

| id | TARGET TTC | HT @ 20 % | HT @ 14 % | HT @ 10 % | HT @ 0 % |
|---|---|---|---|---|---|
| 1240 | **189.00** | 157.500000 | 165.789474 | 171.818182 | 189.000000 |
| 1242 | 100.00 | 83.333333 | 87.719298 | 90.909091 | 100.000000 |
| 1244 | 4 000.00 | 3 333.333333 | 3 508.771930 | 3 636.363636 | 4 000.000000 |
| 1245 | 6 000.00 | 5 000.000000 | 5 263.157895 | 5 454.545455 | 6 000.000000 |
| 1248 | 500.00 | 416.666667 | 438.596491 | 454.545455 | 500.000000 |
| 1249 | 350.00 | 291.666667 | 307.017544 | 318.181818 | 350.000000 |
| 1250 | 3 999.00 | 3 332.500000 | 3 507.894737 | 3 635.454545 | 3 999.000000 |
| 1251 | 3 500.00 | 2 916.666667 | 3 070.175439 | 3 181.818182 | 3 500.000000 |
| 1252 | 180.00 | 150.000000 | 157.894737 | 163.636364 | 180.000000 |
| **1253** | **100.00** | **83.333333** | 87.719298 | 90.909091 | 100.000000 |
| 1254 | 199.00 | 165.833333 | 174.561404 | 180.909091 | 199.000000 |
| 1255 | 199.00 | 165.833333 | 174.561404 | 180.909091 | 199.000000 |
| 1256 | 2 555.00 | 2 129.166667 | 2 241.228070 | 2 322.727273 | 2 555.000000 |
| 1257 | 2 549.00 | 2 124.166667 | 2 235.964912 | 2 317.272727 | 2 549.000000 |
| 1258 | 199.00 | 165.833333 | 174.561404 | 180.909091 | 199.000000 |
| 1260 | 250.00 | 208.333333 | 219.298246 | 227.272727 | 250.000000 |

**At 0 % the base price does not change at all** — the correction is then purely
a change of fiscal label, with no price write.

**No product's displayed final price becomes 120 where it was 100.** That
outcome is what D1 forbids, and this construction is what prevents it.

---

## 4. Complete inventory — all 69 products

**Every product appears. Nothing is hidden.** `trg` and price are read from
`product_shop`, which is what PrestaShop uses. `rate` is the rate actually
resolved for a Moroccan address. All 69 currently resolve to **0 %**.

### 4.1 The 16 active products

| id | ref | Name (fr) | trg | shop.price | TTC today | sold | offer | batch | sp / reduction_tax | comb |
|---|---|---|---|---|---|---|---|---|---|---|
| 1240 | — | Prenez soin de votre santé *(ar: قنينة النحاس النقي 100%)* | 52 | **189.00** | 189.00 | 3 | — | — | 0 | 0 |
| 1242 | — | Bracelet en Cuivre | 52 | 100.00 | 100.00 | 3 | — | — | 0 | 0 |
| 1244 | — | Tapis Berbère de Boujaad | 52 | 4 000.00 | 4 000.00 | 3 | — | — | 0 | 0 |
| 1245 | — | Tapis Khemisset Berbère | 52 | 6 000.00 | 6 000.00 | **0** | — | — | 0 | 0 |
| 1248 | — | Théière Nomade en Cuivre | 52 | 500.00 | 500.00 | 1 | — | — | 0 | 0 |
| 1249 | — | Théière Artisanale Marocaine | 52 | 350.00 | 350.00 | 1 | — | — | 0 | 0 |
| 1250 | — | Tapis Boucherouite | 52 | 3 999.00 | 3 999.00 | 2 | — | — | 0 | 0 |
| 1251 | — | Tapis Azilal | 52 | 3 500.00 | 3 500.00 | 1 | — | — | 0 | 0 |
| 1252 | — | Gourde Artisanale en Cuivre | 52 | 180.00 | 180.00 | **0** | — | — | 0 | 0 |
| **1253** | — | **Bracelet Magnétique Artisanal** | 52 | 100.00 | 100.00 | 0 | **YES** | **YES** | 0 | 0 |
| 1254 | — | Mug en cuivre élégant | 52 | 199.00 | 199.00 | 0 | — | — | **1 / tax=1** | 0 |
| 1255 | — | Bracelet en cuivre authentique | 52 | 199.00 | 199.00 | 0 | — | — | **1 / tax=1** | 0 |
| 1256 | — | Tapis Berbère de Beni Ouarain | 52 | 2 555.00 | 2 555.00 | **0** | — | — | 0 | 0 |
| 1257 | — | Tapis de Taznakht | 52 | 2 549.00 | 2 549.00 | **0** | — | — | 0 | 0 |
| 1258 | — | Set en cuivre élégant | 52 | 199.00 | 199.00 | 0 | — | — | **1 / tax=1** | 0 |
| 1260 | — | Gobelet Artisanal en Cuivre | 52 | 250.00 | 250.00 | **0** | — | — | 0 | 0 |

**Σ = 24 869.00 MAD.** **Zero of 69 products carry a `reference`.**

### 4.2 The 53 inactive products — summarised, not omitted

| Group | Count | Sales lines | Notes |
|---|---|---|---|
| **trg 52**, inactive | **49** | 361 | #1148 excluded below; includes #1232 (100 lines), #1234 (98), #1188 (46), #1202 (27), #1139 (16), #1236 (15), #1172 (13), #1237 (10) |
| **trg 0**, inactive | **4** | **224** | **#1148 (223 lines)**, #1150 (0), #1160 (1), #1186 (0, **3 combinations**) |

Two inactive products carry **3 combinations each**: **#1186** (trg 0) and
**#1235** (trg 52). **No active product has a combination**, so combination
pricing is out of scope for Waves 1–5.

Two inactive products have `price = 0.00`: **#1207** and **#1239**.

**These 53 rows are a different catalogue.** The active 16 are Moroccan artisanal
copperware and Berber rugs. The inactive 53 are imported consumer goods — vacuum
sealers, mosquito rackets, nail clippers, posture chairs. **They may well carry a
different fiscal treatment, and that is D2 in the data rather than in principle.**

---

## 5. Fiscal classification model

### 5.1 The vocabulary

The repository has no existing tax vocabulary — the module names tax only to
**forbid** it. So this is defined here, at governance level, and is **not code**:

| Classification | Meaning | PrestaShop representation |
|---|---|---|
| `MA_STANDARD_20` | Moroccan standard VAT | group **#53** *MA Standard Rate (20%)* |
| `MA_REDUCED_14` | Moroccan reduced rate | group **#54** *MA Reduced Rate (14%)* |
| `MA_REDUCED_10` | Moroccan reduced rate | group **#55** *MA Reduced Rate (10%)* |
| `MA_REDUCED_7` | Moroccan reduced rate | **NO GROUP EXISTS** — §6.2 |
| `MA_ZERO_RATE` | Taxable, rate 0 % | group **#56** *MA Zero Rate (0%)* |
| `MA_EXEMPT` | Outside the scope of VAT / exonéré | **needs its own group** — §5.3 |
| `TAX_CLASSIFICATION_REQUIRED` | Not yet determined | **no write permitted** |

### 5.2 `EXEMPT != ZERO_RATE`, and PrestaShop can prove it

Verified through `TaxCalculator` and `TaxCalculator::getTaxesName()`, which is
the method `OrderDetail` calls at `classes/order/OrderDetail.php:596`:

| Representation | Manager | Rate | `taxes[]` | **`order_detail.tax_name`** |
|---|---|---|---|---|
| `id_tax_rules_group = 0` | `TaxRulesTaxManager` | 0 % | `[]` | **`""`** |
| group **#56** *MA Zero Rate* | `TaxRulesTaxManager` | 0 % | `[0.000]` | **`"TVA MA 0%"`** |
| group #53 *MA Standard* | `TaxRulesTaxManager` | 20 % | `[20.000]` | `"TVA MA 20%"` |
| group #52 *US-DC*, MA address | `TaxRulesTaxManager` | 0 % | `[]` | **`""`** |

**The distinction is representable and it survives into order history**, because
every order line snapshots both `id_tax_rules_group` and `tax_name`. Two products
that both charge zero can be told apart on the invoice and in the ledger.

### 5.3 The modelling gap — reported, not worked around

**Mapping `MA_EXEMPT` to `id_tax_rules_group = 0` is not acceptable**, and the
evidence is in this very database: **four products already sit on group 0 by
accident** (#1148, #1150, #1160, #1186). A deliberate exemption and a
never-configured product would become **indistinguishable**, and 224 historical
order lines already carry that ambiguous value.

**The clean representation** is a dedicated group — e.g. *"MA Exonéré (0%)"* —
bound to its own 0 % tax named *"Exonéré TVA MA"*. It costs one tax row and one
group row, changes no existing configuration, and makes every future order line
say **why** it charged nothing.

**Creating it is a Gate B / Wave 0 action requiring owner approval, and it has
not been created.** PrestaShop can represent the distinction; this installation
currently cannot express `MA_EXEMPT` unambiguously. **That is a prerequisite, not
a blocker, and not a workaround.**

---

## 6. Moroccan tax-group integrity

### 6.1 Verified against `ps_tax_rule`

| Group | Rule | Country | State | Zip | Behavior | Tax | Rate | Resolved for a Moroccan address | Products |
|---|---|---|---|---|---|---|---|---|---|
| **#53** MA Standard Rate (20%) | #53 | **151** | 0 | 0..0 | 0 | #53 *TVA MA 20%* | 20.000 | **20 %** | **0** |
| **#54** MA Reduced Rate (14%) | #54 | **151** | 0 | 0..0 | 0 | #54 *TVA MA 14%* | 14.000 | **14 %** | **0** |
| **#55** MA Reduced Rate (10%) | #55 | **151** | 0 | 0..0 | 0 | #55 *TVA MA 10%* | 10.000 | **10 %** | **0** |
| **#56** MA Zero Rate (0%) | #56 | **151** | 0 | 0..0 | 0 | **#57** *TVA MA 0%* | 0.000 | **0 %** | **0** |

All four groups `active = 1, deleted = 0`; all four taxes `active = 1,
deleted = 0`; **no state scope, no postcode restriction** (`0..0` = unrestricted),
`behavior = 0`. **All four resolve correctly for a Moroccan address.**

**The four existing Moroccan groups are sound and usable as they stand.**

### 6.2 The 7 % gap — confirmed, not repaired

`tax #56 "TVA MA 7%"` is `active = 1, deleted = 0` and referenced by
**0 `tax_rule` rows**. No group name duplicates any other today — the importer
collapsed the duplicate at install and there is nothing left to collide.

**Consequence:** `MA_REDUCED_7` **cannot be assigned to any product today.** If
the accountant classifies any product at 7 %, a tax rules group must be created
first (Wave 0). **`localization/ma.xml` is a core file and was not touched.**

### 6.3 Sufficiency

| Classification | Representable today? |
|---|---|
| `MA_STANDARD_20` · `MA_REDUCED_14` · `MA_REDUCED_10` · `MA_ZERO_RATE` | **yes** |
| `MA_REDUCED_7` | **no — group must be created** |
| `MA_EXEMPT`, unambiguously | **no — group must be created** |

---

## 7. Customer-group display policy

### 7.1 Who actually buys

| Group | pdm | Members | **Distinct buyers** | **Order rows** | Shows today | Shows at 20 % | Charged |
|---|---|---|---|---|---|---|---|
| #1 زائر | 1 excl | 15 | **0** | **0** | 100.00 | **83.33** | 100.00 |
| #2 زائر | 1 excl | 140 | **0** | **0** | 100.00 | **83.33** | 100.00 |
| #3 العميل | 1 excl | 435 | **4** | **6** | 100.00 | **83.33** | 100.00 |
| **#4 ClientQO** | **0 incl** | **520** | **491** | **599** | **100.00** | **100.00** | 100.00 |

**All group reductions are 0.00.**

### 7.2 Answers

**Should all customer-facing TWIZA contexts display TTC?** Under D1, yes — a
displayed price that is not the price paid contradicts the decision. But note
what the numbers say: the group where **99.0 % of orders** happen **already
does**.

**Is ClientQO's behaviour the desired model?** **Yes** — `price_display_method = 0`
is exactly D1 expressed in PrestaShop. It needs no change.

**Would changing groups #1/#2/#3 affect non-TWIZA behaviour?** `Group` is a
**shop-wide** PrestaShop entity. Changing it would alter display for the whole
catalogue including the 53 inactive imported products, any future non-TWIZA
range, and every Back-Office price screen driven by group context. It is **not
scoped to TWIZA** and cannot be made so without leaving PrestaShop's model.

**Can TWIZA hold its TTC invariant without touching them?** **Yes, entirely.**
The invariant is about the **amount charged**, and §3 preserves that exactly for
every group regardless of display method. Group #1/#2/#3 customers would see a
tax-excluded label — which is *correct behaviour for a tax-excluded display
group*, not a defect.

### 7.3 Separated, as instructed

> **SEPARATE OWNER DECISION — SHOP-WIDE, NOT PART OF THIS CORRECTION.**
> Should customer groups #1, #2 and #3 be switched to tax-included display so
> every visitor sees the final price? It affects the whole shop, is reversible in
> one field per group, and is **deliberately excluded from every wave below.**

---

## 8. Specific-price impact

Three active products carry a specific price. All three: `reduction_type = amount`,
**`reduction_tax = 1`**, `id_currency = 0`, `id_group = 0`, `id_country = 0`,
no date window, `price = -1.000000` (use the product price).

**Repository evidence** — `classes/Product.php:3969-3978`:

```php
if (!$use_tax && $specific_price['reduction_tax']) {
    $specific_price_reduction = $product_tax_calculator->removeTaxes($specific_price_reduction);
}
if ($use_tax && !$specific_price['reduction_tax']) {
    $specific_price_reduction = $product_tax_calculator->addTaxes($specific_price_reduction);
}
```

With `reduction_tax = 1` and `$use_tax = true`, **neither branch fires** — the
reduction is already tax-included and is subtracted from the TTC price as-is.

**Therefore the discounted TTC is preserved by the same construction, at every
rate:**

| Product | Base TTC | Discount | **Discounted TTC today** | @20 % | @14 % | @10 % | @0 % |
|---|---|---|---|---|---|---|---|
| **1254** | 199.00 | 40.00 | **159.00** | **159.00** ✓ | **159.00** ✓ | **159.00** ✓ | **159.00** ✓ |
| **1255** | 199.00 | 30.00 | **169.00** | **169.00** ✓ | **169.00** ✓ | **169.00** ✓ | **169.00** ✓ |
| **1258** | 199.00 | 30.00 | **169.00** | **169.00** ✓ | **169.00** ✓ | **169.00** ✓ | **169.00** ✓ |

**No `specific_price` row needs to be touched, and none is proposed.**

**The tax-excluded *label* does move** for these products in groups #1/#2/#3 —
e.g. #1254 at 20 % would display HT 132.50 instead of 159.00. That is the same
label effect as §7.1, and the **charged** discounted price is unchanged.

**No active product is marked `REQUIRES_PRICE_RULE_DECISION`** — the condition
that would trigger it (`reduction_tax = 0`, or a percentage reduction interacting
with rounding) does not occur on any active product. **Inactive #1187 does carry
`reduction_tax = 0`** and would need that treatment if Wave 6 is ever authorised.

---

## 9. Historical safety

**The correction is prospective. Nothing historical is rewritten.**

- `ps_order_detail` **snapshots** `id_tax_rules_group`, `tax_rate`, `tax_name`,
  `tax_computation_method`, `unit_price_tax_excl/incl`,
  `total_price_tax_excl/incl`, `original_product_price` — populated at order
  time, never derived on read.
- `PS_ORDER_RECALCULATE_PRICES` is **not set**.
- Updating `ps_product` / `ps_product_shop` **cannot reach** `ps_order_detail`,
  `ps_order_detail_tax`, `ps_order_invoice`, `ps_order_invoice_tax` or
  `ps_orders` — no foreign key, trigger, view or cascade.
- All 602 orders currently record `tax_rate 0.000`, empty `tax_name`,
  `tax_incl == tax_excl`, and `order_detail_tax` / `order_invoice_tax` are
  **empty**.

**Explicitly distinguished:**

| | |
|---|---|
| **Catalogue correction** — IN SCOPE for Gate B | future prices carry an explicit Moroccan classification |
| **Historical accounting correction / refund** — **OUT OF SCOPE** | if past sales should have carried VAT, that is an accounting matter with the tax authority, not a database operation. **This phase neither performs nor recommends it.** |

---

## 10. TWIZA financial separation — re-confirmed

Re-measured this run:

| Check | Result |
|---|---|
| Tax/TVA/VAT/TTC tokens in settlement domain + application code | **0** |
| TWIZA classes reading `ps_product.price` | **0** |
| Module writes to `ps_product` or any tax table | **0** |

The chain `offer.purchase_price → batch.purchase_price_snapshot →
settlement_line.unit_purchase_price → bcmul(qty, unit)` contains **no tax term**
and no catalogue price.

**Customer VAT belongs to the customer-sale layer. Nothing in this correction
alters cooperative economics.** No contradiction found; no STOP.

---

## 11. The product tax decision matrix

**This is the deliverable.** Per D4, **no row carries an invented classification.**

`TARGET_TTC` is fixed by measurement (§2.1) and is **not** an owner decision.
`CLASSIFICATION` is entirely an owner/accountant decision. `NEW_BASE_PRICE` is
then arithmetic (§3.1) with no discretion left.

| # | id | Product | Current trg | Current rate | Current base (`product_shop`) | **TARGET_TTC** | **CLASSIFICATION** | Target group | New base price | Resulting TTC | Specific price | Sold | Risk |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| 1 | 1245 | Tapis Khemisset Berbère | 52 | 0 % | 6 000.00 | **6 000.00** | **OWNER/ACCOUNTANT REQUIRED** | *pending* | §3.1 row | = TARGET | none | 0 | **LOW** |
| 2 | 1252 | Gourde Artisanale en Cuivre | 52 | 0 % | 180.00 | **180.00** | **OWNER/ACCOUNTANT REQUIRED** | *pending* | §3.1 row | = TARGET | none | 0 | **LOW** |
| 3 | 1256 | Tapis Berbère de Beni Ouarain | 52 | 0 % | 2 555.00 | **2 555.00** | **OWNER/ACCOUNTANT REQUIRED** | *pending* | §3.1 row | = TARGET | none | 0 | **LOW** |
| 4 | 1257 | Tapis de Taznakht | 52 | 0 % | 2 549.00 | **2 549.00** | **OWNER/ACCOUNTANT REQUIRED** | *pending* | §3.1 row | = TARGET | none | 0 | **LOW** |
| 5 | 1260 | Gobelet Artisanal en Cuivre | 52 | 0 % | 250.00 | **250.00** | **OWNER/ACCOUNTANT REQUIRED** | *pending* | §3.1 row | = TARGET | none | 0 | **LOW** |
| 6 | 1240 | *(ar)* قنينة النحاس النقي 100% | 52 | 0 % | **189.00** | **189.00** | **OWNER/ACCOUNTANT REQUIRED** | *pending* | §3.1 row | = TARGET | none | 3 | **MEDIUM** — sales; **price columns diverge** |
| 7 | 1242 | Bracelet en Cuivre | 52 | 0 % | 100.00 | **100.00** | **OWNER/ACCOUNTANT REQUIRED** | *pending* | §3.1 row | = TARGET | none | 3 | MEDIUM — sales |
| 8 | 1244 | Tapis Berbère de Boujaad | 52 | 0 % | 4 000.00 | **4 000.00** | **OWNER/ACCOUNTANT REQUIRED** | *pending* | §3.1 row | = TARGET | none | 3 | MEDIUM — sales |
| 9 | 1248 | Théière Nomade en Cuivre | 52 | 0 % | 500.00 | **500.00** | **OWNER/ACCOUNTANT REQUIRED** | *pending* | §3.1 row | = TARGET | none | 1 | MEDIUM — sales |
| 10 | 1249 | Théière Artisanale Marocaine | 52 | 0 % | 350.00 | **350.00** | **OWNER/ACCOUNTANT REQUIRED** | *pending* | §3.1 row | = TARGET | none | 1 | MEDIUM — sales |
| 11 | 1250 | Tapis Boucherouite | 52 | 0 % | 3 999.00 | **3 999.00** | **OWNER/ACCOUNTANT REQUIRED** | *pending* | §3.1 row | = TARGET | none | 2 | MEDIUM — sales |
| 12 | 1251 | Tapis Azilal | 52 | 0 % | 3 500.00 | **3 500.00** | **OWNER/ACCOUNTANT REQUIRED** | *pending* | §3.1 row | = TARGET | none | 1 | MEDIUM — sales |
| 13 | 1254 | Mug en cuivre élégant | 52 | 0 % | 199.00 | **199.00** *(disc. 159.00)* | **OWNER/ACCOUNTANT REQUIRED** | *pending* | §3.1 row | = TARGET, **disc. preserved** | `reduction_tax=1` | 0 | MEDIUM — discount |
| 14 | 1255 | Bracelet en cuivre authentique | 52 | 0 % | 199.00 | **199.00** *(disc. 169.00)* | **OWNER/ACCOUNTANT REQUIRED** | *pending* | §3.1 row | = TARGET, **disc. preserved** | `reduction_tax=1` | 0 | MEDIUM — discount |
| 15 | 1258 | Set en cuivre élégant | 52 | 0 % | 199.00 | **199.00** *(disc. 169.00)* | **OWNER/ACCOUNTANT REQUIRED** | *pending* | §3.1 row | = TARGET, **disc. preserved** | `reduction_tax=1` | 0 | MEDIUM — discount |
| 16 | **1253** | **Bracelet Magnétique Artisanal** | 52 | 0 % | 100.00 | **100.00** | **OWNER/ACCOUNTANT REQUIRED** | *pending* | §3.1 row | = TARGET | none | 0 | **HIGH — Pilot 1 offer #289 + open batch #677; renamed by the owner today** |

**Confidence and source, per column:**

| Column | Category |
|---|---|
| Current group, rate, base price, sales, offer, batch, specific price | **live DB evidence** |
| `TARGET_TTC`, current TTC, discounted TTC | **PrestaShop runtime calculation** |
| New base price, resulting TTC | **PrestaShop runtime calculation** (`TaxCalculator`), once the group is chosen |
| Price semantics = TTC | **owner decision D1** |
| **Fiscal classification** | **ACCOUNTANT/LEGAL DECISION STILL MISSING** — for all 16 |

**Every active row is approvable individually.** The owner or accountant fills in
one classification per row; everything to its right is then determined.

---

## 12. Execution waves — designed, not executed

Reordered from the brief's suggestion, with the reason stated.

| Wave | Content | Precondition |
|---|---|---|
| **0** | **Configuration prerequisites only.** Create a group for `MA_EXEMPT` (§5.3) and/or `MA_REDUCED_7` (§6.2) **if and only if** the approved matrix uses them. **No product touched.** | approved matrix names a classification with no group |
| **1** | **One** LOW-risk product: **#1245, #1252, #1256, #1257 or #1260** — no sales, no specific price, no TWIZA relation | classification approved for it |
| **2** | Remaining LOW-risk products from that set | Wave 1 verified |
| **3** | Products with sales history: **#1242, #1244, #1248, #1249, #1250, #1251** | Wave 2 verified |
| **4** | **#1240** — sales history **and** the `product`/`product_shop` price divergence | Wave 3 verified; divergence resolved as its own decision |
| **5** | Specific-price products **#1254, #1255, #1258** | Wave 4 verified |
| **6** | **#1253 only** — Pilot 1, after independent verification of offer #289, batch #677 and the ledger | Wave 5 verified |
| **7** | The 53 inactive products, **only if the owner explicitly includes them**; #1186/#1235 need combination handling, #1187 needs `reduction_tax = 0` treatment | explicit owner instruction |

**Two changes from the brief's ordering, both evidence-driven:**

1. **#1240 gets its own wave.** Its two price columns disagree (199 vs 189). A
   correction must decide *which* is authoritative before rewriting either, and
   folding that into a bulk wave would silently resolve a question nobody asked.
2. **Specific-price products move ahead of Pilot 1.** The brief put Pilot last,
   and §8 proves the discount products are *arithmetically safe* — their
   discounted TTC is preserved at every rate. Pilot #1253 is the only row with a
   live TWIZA offer and an open batch, so it should be the last thing touched, not
   the second-to-last.

---

## 13. Rollback design

### 13.1 Export, before any write

```sql
-- TAX-FIX-1 Gate B, step 1. BEFORE any UPDATE. CSV, outside the web root, mode 600.
SELECT p.id_product,
       p.id_tax_rules_group  AS orig_product_trg,
       p.price               AS orig_product_price,
       ps.id_shop,
       ps.id_tax_rules_group AS orig_shop_trg,
       ps.price              AS orig_shop_price
FROM   qb0j_product p
JOIN   qb0j_product_shop ps ON ps.id_product = p.id_product
ORDER  BY p.id_product, ps.id_shop;
```

**All four value columns**, because a TTC-preserving correction writes the price
as well as the group, and because §0 proved the two tables can already disagree.

**No `specific_price` field is exported**, because §8 proves the approved
correction touches none. If a future classification requires one, its
`id_specific_price`, `reduction`, `reduction_type`, `reduction_tax` and `price`
join the export **before** that wave runs.

### 13.2 Rollback — by primary key, never by value

```sql
UPDATE qb0j_product
   SET id_tax_rules_group = :orig_product_trg,
       price              = :orig_product_price
 WHERE id_product = :id;

UPDATE qb0j_product_shop
   SET id_tax_rules_group = :orig_shop_trg,
       price              = :orig_shop_price
 WHERE id_product = :id AND id_shop = :shop;
```

**Forbidden, and this is not stylistic:**

```sql
-- NEVER. Products created after the correction would be swept into a state they never had.
UPDATE qb0j_product SET id_tax_rules_group = 52 WHERE id_tax_rules_group = 53;
```

Restore **only** ids present in the export. A row created after the correction is
absent from it and must be left alone.

**A full database restore is disaster recovery, not rollback.** This shop took
**three orders during Gate A alone** and one during TAX-GOV-1. A restore would
destroy every order, customer and cart created since the dump.

---

## 14. Gate B transaction plan

### 14.1 Before the first write — all must hold

1. **Fresh verified backup**: gzip tested, `-- Dump completed` present, table
   count checked, md5 recorded, mode 600, outside the web root.
2. Per-row rollback export (§13.1), row count equal to `ps_product` count.
3. **Owner/accountant-approved matrix**, one classification per product.
4. Fingerprints recorded: `product`, `product_shop`, `tax`, `tax_rule`,
   `tax_rules_group`, `specific_price`, `group`, `stock_available`, the three
   TWIZA tables.
5. **Current order count and newest order id**, so window activity is separable.
6. Pilot 1 state: offer #289, batch #677, ledger sum, membership.
7. `_PS_MODE_DEV_` **false**, verified at runtime.
8. Suite **11 858 / 0**; diagnostics **646 / 3 known**.

### 14.2 Per wave

```
for each wave:
    verify preconditions and the previous wave's assertions still hold
    BEGIN
      UPDATE qb0j_product      SET id_tax_rules_group=:g, price=:ht WHERE id_product=:id
      UPDATE qb0j_product_shop SET id_tax_rules_group=:g, price=:ht WHERE id_product=:id AND id_shop=1
    COMMIT                                   -- one wave, explicit ids, nothing else
    recompute through PrestaShop:
      Product::getPriceStatic(id, true , …)  == TARGET_TTC(id)          -- charged
      Product::getPriceStatic(id, true , …, $usereduc=true) == TARGET_DISCOUNTED(id)
      TaxManagerFactory::getManager(MA_address, g)->getTaxCalculator()->getTotalRate() == expected
    verify no unexpected table moved (all fingerprints except the two product ones)
    verify order history invariants unchanged, allowing only orders newer than the recorded id
    verify Pilot 1 and stock_available identical
    STOP ON FIRST MISMATCH — do not continue to the next wave
```

**No single bulk `UPDATE`.** Each wave is explicit ids only. Wave 1 is one
product, verified end to end, before anything else is written.

---

## 15. Diagnostic improvement plan

**Nothing implemented in Gate A** — the brief permits a read-only diagnostic, and
even that is deferred, because the expected rate is exactly what is still
undecided. Writing the check now would mean encoding an answer §11 says nobody
has.

**Design for Gate B**, resolving the *actual* rule for the shop's own country
rather than matching a group name:

| Outcome | Condition | Severity |
|---|---|---|
| `tax_group_foreign_for_shop_country` | group has rules, **none matches `PS_SHOP_COUNTRY_ID`** | **ERROR** — the current #52 state, caught for the right reason |
| `tax_group_absent` | `id_tax_rules_group = 0` | **WARNING** — catches the 4 products nothing reports today |
| `tax_group_resolves_unexpected_rate` | resolved rate ≠ the approved classification's rate | **ERROR** |
| `tax_classification_not_approved` | product carries no approved classification | **WARNING** |
| `tax_group_ok` | resolves to the approved Moroccan rate | ok |

**The existing name-based warning is NOT weakened or removed.** It stays until
the resolution-based check demonstrably supersedes it, and the goal is not to
make it go quiet — under the design above, a correctly-classified catalogue makes
it go quiet **as a consequence**.

---

## 16. ADR-209 / SSP-7 impact

**ADR-209 is not rewritten.** Reassessed against the owner's decisions:

Its stated closing condition is: *"The active catalogue carries a correct
Moroccan tax rules group, and `offer_product_tax_quality_warning` returns zero
for every offer that would appear in a cooperative-visible statement."*

**Would Gate B satisfy that?** Literally, yes — #1253 would carry a Moroccan
group and the warning would return zero.

**Is that sufficient to open SSP-7? No.** Two things remain, and neither is
technical:

1. **The classification must be accountant-backed, not merely Moroccan.** A
   product moved to a Moroccan group on a guess would clear the warning and leave
   the figures just as unfounded. The gate's spirit is *unambiguous fiscal
   meaning*, and §11 shows all 16 rows still say
   `OWNER/ACCOUNTANT CLASSIFICATION REQUIRED`.
2. **Settlement governance is a separate ADR-209 clause** — *"explicit governance
   authorising cooperative participation in settlement"* — untouched by anything
   here, since §10 proves settlement has no tax term at all.

**D1 does not close the gate.** Deciding that the price is TTC makes the price
*definite*; it does not make it *fiscally classified*. The gate closes when the
catalogue carries an accountant-approved classification **and** settlement
governance is granted separately.

**Recommendation: TAX-FIX-1 Gate B is necessary but not sufficient for SSP-7.**

---

## 17. No silent architecture change

Nothing in this plan creates a tax engine, duplicates PrestaShop's calculation,
puts tax arithmetic in `twizasolidarity`, adds VAT to settlement, touches
`quickorder`, changes any SSP state machine or `ActorType`, alters product
creation ownership, introduces automatic classification, or lets SSP write
`ps_product`.

Every computation above runs **PrestaShop's own** `TaxManagerFactory`,
`TaxCalculator`, `Product::getPriceStatic()` and `Tools::ps_round()`. The
correction itself is **two `UPDATE` statements per product on PrestaShop's own
catalogue columns** — the operation the Back Office performs when an employee
edits a product.

**One modelling gap is reported rather than worked around**: `MA_EXEMPT` has no
faithful representation on this installation today (§5.3). The answer is a
PrestaShop tax rules group created through PrestaShop, in Wave 0, with owner
approval — not a module-side flag.

---

## 18. Evidence categories

| Category | Examples |
|---|---|
| **Repository evidence** | `classes/Product.php:3969-3978` reduction arithmetic · `OrderDetail.php:596` writes `getTaxesName()` · `Order::ROUND_LINE = 2` · module contains no tax write |
| **Live DB evidence** | 69 products · 16 active on group #52 · #1240's diverging price columns · 602 orders all at `tax_rate 0.000` · MA groups exist with 0 products · tax #56 has 0 rules · group member and buyer counts |
| **PrestaShop runtime calculation** | every TTC and HT in §2 and §3 · the four-rate round-trip · `getTaxesName()` per group · rate resolution per address |
| **Owner decision** | D1 price = TTC · D2 per-product treatment · D3 exempt ≠ zero-rated · D4 no classification by the agent |
| **ACCOUNTANT / LEGAL — STILL MISSING** | **the fiscal classification of all 16 active products**, and whether the 53 inactive ones share it |

**No product is marked exempt because its current rate happens to be zero.** All
16 currently resolve to 0 %, and all 16 remain `TAX_CLASSIFICATION_REQUIRED`.

---

## 19. Risks

| # | Risk | Mitigation |
|---|---|---|
| R1 | A classification is guessed and the catalogue looks fixed while remaining unfounded | §11 leaves every row unfilled; Gate B refuses a wave without an approved classification |
| R2 | #1240's diverging price columns are silently resolved by a bulk write | Its own wave (Wave 4) and its own owner question (Q4) |
| R3 | Groups #1/#2/#3 see a changed tax-excluded label and it is read as a price cut | §7 quantifies it: **4 buyers ever**. Flagged as a separate shop-wide decision, not smuggled in |
| R4 | `MA_EXEMPT` mapped to group 0, becoming indistinguishable from the 4 never-configured products | §5.3 refuses it; Wave 0 creates a named group instead |
| R5 | A 7 % classification is approved with no group to hold it | §6.2; Wave 0 blocks |
| R6 | Live orders land mid-wave and confuse verification | Order count and newest id recorded before each wave; window orders enumerated individually |
| R7 | Rollback sweeps products created after the correction | §13.2 restores by primary key from the export only |
| R8 | Pilot 1 disturbed | #1253 is **last**, its own wave, after independent verification |
| R9 | Someone concludes past sales must be re-taxed | §9 puts historical accounting **out of scope**, explicitly |
| R10 | Rounding drift at scale | §3.1 verified all 16 × 4 combinations; per-wave recomputation through PrestaShop repeats it against reality |

---

## 20. Recommendation

**Send §11 to the accountant with exactly one column to fill in.**

Everything else is settled: the target TTC is measured, the arithmetic is
PrestaShop's own and verified exact at four rates, the discounts survive
untouched, the group that carries 99 % of orders needs no change, historical
orders cannot move, and cooperative economics never meet the tax rule.

Two configuration prerequisites will surface as soon as the answers arrive:
**`MA_EXEMPT` needs a named group** and **7 % has no group at all**. Both are
Wave 0, both cost two rows, and both must be approved rather than assumed.

**Do not begin with #1253.** It carries Pilot 1's only offer and its only open
batch, and the owner renamed it today. Begin with **#1252** or **#1260** — no
sales, no discount, no TWIZA relation, small value.

---

## 21. Owner decision table

| Q | Decision required | Who | Blocks |
|---|---|---|---|
| **Q1** | **Fiscal classification of each of the 16 active products** — `MA_STANDARD_20` / `MA_REDUCED_14` / `MA_REDUCED_10` / `MA_REDUCED_7` / `MA_ZERO_RATE` / `MA_EXEMPT`. One per row, §11. | **accountant** | **all waves** |
| **Q2** | Is `MA_EXEMPT` used at all? If yes, approve creating a dedicated *"MA Exonéré (0%)"* group so it is distinguishable from the 4 never-configured products (§5.3). | owner + accountant | Wave 0 |
| **Q3** | Is `MA_REDUCED_7` used? If yes, approve creating its group — it does not exist (§6.2). | owner + accountant | Wave 0 |
| **Q4** | **#1240: which price is authoritative — `ps_product` 199.00 or `ps_product_shop` 189.00?** The shop currently sells at **189.00**. | **owner** | Wave 4 |
| **Q5** | Do the **53 inactive products** get classified now, or stay out until reactivated? 224 of their order lines already carry `id_tax_rules_group = 0`. | owner | Wave 7 |
| **Q6** | **Separate, shop-wide:** switch customer groups #1/#2/#3 to tax-included display? Affects the whole shop, not just TWIZA. **Not part of any wave.** | owner | nothing |
| **Q7** | Confirm historical accounting correction is out of scope — no re-taxing or refunding of the 602 past orders. | owner + accountant | nothing |

**Per-product questions — none has a guessed target group:**

> For each of **#1240, #1242, #1244, #1245, #1248, #1249, #1250, #1251, #1252,
> #1253, #1254, #1255, #1256, #1257, #1258, #1260** — *what is the Moroccan VAT
> treatment of this product?* The final customer price is already fixed by
> measurement and will not change (§3.1). Only the classification is open.

---

## 22. Gate A closure

| Invariant | State |
|---|---|
| `product(id, active, price, trg)` | **`09446c12ce1663dbc465ac0b9a9449b5`** — unchanged |
| `product_shop(id, shop, trg, active, price)` | **`69de82c68f469e4a2f239af49163b253`** — unchanged |
| `tax` / `tax_rule` / `tax_rules_group` | `72d51aa6…` / `531a81aa…` / `c9297682…` — unchanged |
| `specific_price` | `26481acc…` — unchanged |
| `group` (price_display_method) | `c4551c42…` — unchanged |
| TWIZA offer / batch / movement | `819eb684…` / `6bb3df0a…` / `3268bfdd…` — unchanged |
| Pilot 1 | offer #289, batch #677, ledger +3, membership #140↔#303 — unchanged |
| Orders | **not written**; 602 present, three placed by real customers during the phase |
| `stock_available` | **not written**; moved only through those orders |
| Module version / schema | **1.11.0 / 21** — not bumped |
| Migration | **none** |
| `_PS_MODE_DEV_` | **false throughout** |
| Suite / diagnostics / lint | **11 858 / 0** · **646 / 3 known** · **273 files clean** |
| Core, theme, `quickorder`, `cooperativemaker`, `orderdeliverydocs`, `localization/ma.xml` | **untouched** |

**No catalogue tax correction was executed. No product price was changed. No tax
group was changed. No customer-group display mode was changed. Nothing was
mapped to MA Zero Rate. No other phase was started.**
