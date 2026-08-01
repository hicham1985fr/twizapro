# P11.5 — Staleness

## 1. The threshold

```
EXPECTED_INBOUND_POLICY_V1 · STALE_DAYS = 30 · INCLUSIVE
```

Exactly thirty days is **still fresh**. Thirty-one is stale. One documented
rule, stated in `describe()` rather than left for somebody to infer from a
comparison operator.

`ReplenishmentPolicy::STALE_INBOUND_DAYS` now delegates to this constant
instead of holding a second copy of 30.

## 2. Day granularity

Ages are compared at day granularity. A threshold measured in days that
flipped at an arbitrary time of day would classify the same shipment
differently depending on when the screen was opened.

## 3. The five outcomes

| Status | Counts as supply | When |
|---|---|---|
| `future` | **yes** | the reference date has not come due |
| `fresh` | **yes** | age ≤ 30 days |
| `stale` | no | age > 30 days |
| `closed` | no | a person closed the remainder |
| `resolved` | no | nothing outstanding |

## 4. A future date is not zero days old

`age_days` goes negative and `days_until_expected` is reported. Clamping to
zero would lose the one number an operator actually wants — how long until the
goods are meant to arrive (ADR-152).

## 5. Closure beats every date

A person said the rest is not coming, and no arithmetic overrides a person
saying that. `closed` is decided before any date is even read.

## 6. The fallback is labelled, never silent

When no operational date exists, `created_at` is used and
`uses_created_at_fallback` is set. A diagnostic reports it as a **warning**.

It is not an exemption: a shipment created long ago still goes stale.
Treating a dateless shipment as fresh indefinitely would hide it forever.

## 7. Why half the diagnostics read source code

The defect was not a bad row — it was a line of code. No data check could ever
have found `updated_at` being used as an age reference. Six of the twenty new
checks scan the source: age arithmetic on `updated_at`, a duplicated staleness
calculation, SQL date arithmetic, the policy losing purity, the policy not
being applied, and the policy not loading (ADR-151).
