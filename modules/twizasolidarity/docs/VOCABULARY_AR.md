# The Arabic vocabulary — one word per thing

**Owner decision, 2026-09-16.** Binding on every string shipped from this date.

This file exists because the same physical place was being called four
different things in Arabic on four different screens, and the owner could not
find their own showroom.

---

## 1. What was wrong

Measured on 2026-09-16, before the change:

| Screen | Word it used |
|---|---|
| Sales points tab | نقطة البيع |
| The `shop` point type | متجر |
| The POS tab | البيع بالمحل |
| The counter's own selector | أيّ محل |
| And the data in point 273 | **معرض** تويزة — مراكش |

Four words for one place, and the fifth — the one the owner actually used and
the one already stored in the data — was in none of the interface.

### The collision that made it unusable

**« نقطة البيع » meant two different things.** It named the physical place
record, AND it is the literal translation of POS (point of sale), which is the
screen. A person asked to open « نقطة البيع » had no way to know whether they
were being sent to a record or a till.

### And a contradiction underneath

An entity called « نقطة بيع » contained a **depot, which does not sell**. That
is why `can_sell_in_store` exists at all: the entity's name promises something
only some of its types deliver. Renaming the entity removes the contradiction
rather than documenting it.

---

## 2. The vocabulary, as decided

| Concept | English (code, unchanged) | Arabic — USE THIS | Never again |
|---|---|---|---|
| The entity: any physical place TWIZA operates | `sales point` | **مرفق** · pl. **مرافق تويزا** | نقطة البيع · نقاط البيع |
| A place that sells over a counter (`PointType::SHOP`) | `shop` | **معرض** | متجر · محل |
| A place that only stores (`PointType::DEPOT`) | `depot` | **مستودع** | — |
| A place customers collect from (`PointType::PICKUP_POINT`) | `pickup_point` | **نقطة استلام** | — |
| Both at once (`PointType::HYBRID`) | `hybrid` | **مختلط** | — |
| The act of selling face to face | `counter sale` | **البيع على المنضدة** | البيع بالمحل |
| The physical counter | `counter` | **المنضدة** | المحل |
| The cash drawer and its Z report | `till` | **الصندوق** | — |
| The online shop (PrestaShop itself) | `shop` / `store` | **المتجر** | — |

### The one word that has to do two jobs, and why that is safe

`shop` is English for BOTH the point type and PrestaShop's own store. In Arabic
they separate cleanly — **معرض** for the place, **المتجر** for the software —
so the ambiguity that exists in the code does not reach anybody reading a
screen. This is the one place where the Arabic is clearer than the English, and
it is not an accident: it is why the translation is driven from the SOURCE
STRING and not from the Arabic word.

**A translator changing these must read the English first.** « the shop
publishes » is the online store; « Shop » as a point type is a معرض. A blind
find-and-replace over the Arabic breaks one of them every time.

---

## 3. What was deliberately NOT renamed

**The code.** `ts_sales_point`, `PointType`, `AdminTsSalesPoints`,
`can_sell_in_store` — all unchanged. A schema rename is not a translation: it
would touch forty files, every migration, and every integrity check, to fix a
confusion nobody reading the code has ever reported. The English identifier is
not what sent the owner to the wrong screen; the Arabic label was.

If the entity is ever renamed in code, this table is where the Arabic already
is, and it will not have to be re-decided.

---

## 4. The data defect this found

Point 272 was stored with `point_type = 'warehouse'` — **a value
`PointType::all()` does not declare**. The screen printed the raw string
because it could find no label for it, which is the fallback working exactly
as designed and also the only reason anybody noticed.

Corrected to `depot`, which is the declared value for a place that stores and
does not sell.
