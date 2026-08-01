# P11 — Replenishment policy

`REPLENISHMENT_POLICY_V1`

## 1. Scope: product + combination + sales point

A shop that is out of the 500g jars is out of them whatever the 1kg shelf
looks like. A policy keyed on product alone could not tell them apart, and
would order the wrong thing (ADR-141).

**The cooperative is deliberately absent.** A need says *"this point needs this
many of that product"*. Who supplies it is a separate decision, made later, by
a person — and building the supplier into the need would decide it in advance
and call it arithmetic.

The policy table carries no supplier price either. A threshold is not a
commercial term.

## 2. Thresholds

| Field | Rule |
|---|---|
| `reorder_point` | ≥ 0 |
| `target_stock_level` | **strictly above** the reorder point |
| `minimum_order_quantity` | ≥ 1 |
| `maximum_order_quantity` | optional; ≥ minimum when set |
| `review_period_days` | optional; ≥ 1 when set |

`target > reorder` is the one that matters. If they were equal, crossing the
reorder point would suggest ordering **zero** — a policy that fires and then
asks for nothing, which reads as "no need" and is the hardest kind of bug to
notice.

One **active** policy per product, combination and point, enforced by a unique
index that includes `active` so superseded policies survive as history.

## 3. The suggestion

```
if projected_supply > reorder_point:   need = 0
else:                                  need = target − projected_supply
                                       need = max(need, minimum)
                                       need = min(need, maximum)   (when set)
```

Above the reorder point means **no need at all**, not a small one. A policy
that trickled out orders every time a jar sold would flood cooperatives with
requests for two units.

The minimum **raises a real need; it never invents one**. Applying it to a zero
need would order four jars nobody asked for.

## 4. No forecasting

Nothing extrapolates a trend, models a season, or predicts demand. V1 compares
what is there against a threshold a person set. A forecast invented in a
planning phase would quietly become the buying policy for a marketplace of
cooperatives.

## P11.5 — one threshold, not two

`STALE_INBOUND_DAYS` and `STALE_INBOUND_VERSION` now **delegate** to
`ExpectedInboundAgePolicy`. P11 held its own copy of 30 while the repository
compared separately — two constants and two comparisons for one threshold
(ADR-153).
