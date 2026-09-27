# تصميمُ بروفايلات الشركاء — الدفعة F، الخطوة F0

> **بلا كود.** هذا الملفّ تصميمٌ يُعرَض للموافقة. لا جدولَ أُنشئ، ولا عمودَ
> أُضيف، ولا سطرَ كُتب في قاعدة البيانات، ولا رقمَ إصدارٍ رُفِع.
>
> **مقيسٌ يوم 2026‑09‑27** من قاعدة `u811419378_solida` ومن كود الموديل
> `twizasolidarity` 1.41.0 (schema 39)، وكلُّ رقمٍ هنا بجانبه أمرُ إعادة قياسه.
>
> المصدر النصّيّ للأدوار: `Profils Twiza.xlsx` — سبعةُ أسطر، خمسةُ أعمدة
> (Famille · Rôle · Engagements du partenaire · Engagements de Station A / TWIZA ·
> Structure de rémunération). الاقتباساتُ الفرنسيّة في §٩ حرفيّةٌ من الملفّ.

---

## ٠ · خلاصةُ التصميم في عشرة أسطر

1. **هناك محورانِ لا محور**: ما **هو** الشريك (`partner_kind`)، وكيف **يُدفَع له**
   (اتّفاقُ أجرٍ). ودمجُهما في حقلٍ واحدٍ هو الخطأ الذي يجعل «مُحيلًا صار
   مُجمِّعًا» يفقد مكافأته القديمة.
2. **أربعةُ أنماطِ أجرٍ فقط**، لا سبعة: `purchase_price` (قائمٌ اليوم وغيرُ
   عمولة) · `fixed_once` · `pct_of_purchase_received` · `pct_of_net_sales_collected`.
3. **الاتّفاقُ يُجمَّد عند التوقيع.** التعديلُ = اتّفاقٌ جديدٌ يُنهي السابق بتاريخ.
4. **الاستحقاقُ append‑only.** سطرٌ لكلّ حدثٍ مولِّد. المرتجعُ = سطرٌ عكسيّ.
5. **كلُّ المبالغ نصوصٌ عشريّة عبر bcmath** بمقياس 6، كما `SettlementPolicy`.
6. **لا دفعَ فعليّ.** الاستحقاقُ يُسجَّل، ويدخل كشفَ التسوية كفئةٍ منفصلة، كما
   تفعل التسويةُ اليوم: `paid_at` و`payment_reference` يكتبهما موظّفٌ بعد أن
   يدفع بيده.
7. **المحرّكُ كلُّه في جانب الموظَّف.** لا يصير أيُّ جدولِ عمولةٍ مَورِدًا يكتبه
   شريكٌ من بوّابته، فتبقى حدودُ SSP‑2 وADR‑109 صحيحةً حرفيًّا لا شكليًّا.
8. **«البيعُ الصافي المحصَّل» غيرُ قابلٍ للقياس اليوم في القناة الرقميّة** — §٨.
   وهو قابلٌ للقياس في الطرفيّة: 3 165,000000 درهم في 10 حركاتِ صندوق.
9. **الواجهةُ لا تتغيّر إلّا صدقًا**: «Revendeur» لا يُقدَّم منتِجًا، والمنتِجُ
   الحقيقيّ يُسمّى حين يكون معلَنًا. لا شيء يوحي بأنّ الشريك هو البائع.
10. **وهذا كلُّه محجوزٌ بقرارٍ واحدٍ للمالك** — §١ — لأنّ «لا نموذجَ عمولات»
    قرارٌ **مجمَّدٌ** مكتوبٌ في حدودِ المشروع، لا فراغٌ يُملأ.

---

## ١ · ⛔ القرارُ الذي يسبق كلَّ كود: §3 مجمَّدةٌ اليوم

`docs/SSP_BOUNDARIES.md` §3 «Financial model — **frozen**» تقول حرفيًّا:

> ```
> purchase_price → frozen on StockBatch → sale_out → settlement entitlement
> ```
> - **No commission model.** There is no commission column in any of the 56 owned
>   tables, and none is introduced.
> - **No seller balance.** A mutable balance field would contradict an
>   append-only ledger; the entitlement is derived, not stored.
> - **No withdrawal workflow.**

وليست جملةً عارضة: `src/Domain/Cooperative/PartnerKind.php` يشرح في تعليقه
**لماذا لا يعرف إلّا خمسَ قيم** والأربعُ الناقصةُ هي بالضبط أدوارُ العمولة:

> *"The business model recognises seven partner roles. Four of them — référenceur,
> agrégateur, vendeur exposant, exploitant — are paid by COMMISSION, which
> `docs/SSP_BOUNDARIES.md` §3 excludes from the financial model… Adding
> vocabulary for a role the module refuses to operate would be a value that can
> be stored and never honoured."*

**فالدفعةُ F ليست إضافةً على تصميمٍ مفتوح: هي فكُّ تجميدٍ.** وقائمةُ
«Stop conditions» في §8 من الملفّ نفسه تُلزم بالتوقّف والرجوع إلى قرارٍ عند
«rewriting an accepted ADR» — وهذا هو.

### ما أطلبه بالتحديد

| # | القرار | ما يحدث إن قيل «نعم» | ما يحدث إن قيل «لا» |
|---|---|---|---|
| **D‑F0‑1** | فكُّ تجميد §3 لإدخال نموذجِ عمولة **مُسجِّلٍ فقط**، بلا رصيدٍ قابلٍ للتعديل وبلا مسارِ سحب | تُنفَّذ F1…F4 و F6 كما في هذا الملفّ، ويُكتَب ADR‑290 يعدّل §3 صراحةً ويُبقي «no seller balance» و«no withdrawal workflow» كما هما | تتوقّف F عند F1 فقط (قواعدُ الصدق في الصنف التجاريّ، بلا مال)، وهي وحدها لا تحتاج §3 |

> **ملاحظةٌ تخفّف القرار، ولا تستبدله:** «لا رصيدَ قابلًا للتعديل» و«لا مسارَ
> سحب» يبقيان محفوظين في هذا التصميم بحرفهما. الذي يُفَكّ هو «لا عمودَ عمولة»
> فقط. والسببُ الذي كُتبت من أجله §3 — أنّ الاستحقاقَ مُشتَقٌّ لا مخزَّن — يبقى
> قائمًا: الاستحقاقُ سطرُ حدثٍ لا خانةُ رصيد.

---

## ٢ · ما يملكه النظامُ اليوم — مقيسًا

```bash
php -r 'define("_PS_ADMIN_DIR_","/home/u811419378/domains/twiza.pro/public_html/adminstationa");require_once "config/config.inc.php";$P=_DB_PREFIX_;$db=Db::getInstance();foreach($db->executeS("SELECT partner_kind, COUNT(*) n FROM `${P}ts_cooperative` GROUP BY 1 ORDER BY n DESC") as $r) printf("%-16s %d\n",$r["partner_kind"],$r["n"]);'
```

| الصنف اليوم | العدد | ما يفعله في الكود |
|---|---|---|
| `production_unit` | 121 | تسميةٌ في الصفحة العامّة، و`makesWhatItSells()` تقول true |
| `unspecified` | 74 | تسميةٌ محيَّدة «Partenaire TWIZA» |
| `artisan` | 2 | تسميةٌ + `makesWhatItSells()` true |
| `reseller` | 1 | تسميةٌ «Partenaire distributeur» + `makesWhatItSells()` **false** |
| `association` | 1 | تسميةٌ + true |
| **المجموع** | **199** | |

وما يملكه المالُ اليوم:

| الجدول | الأسطر | الدورُ في المال |
|---|---|---|
| `ts_cooperative_product_offer` | 915 | `purchase_price decimal(20,6)` — سعرُ الشراء، ملكُ الموديل |
| `ts_offer_price_history` | 950 | كلُّ تغيير سعرٍ، بمن غيّره ولماذا |
| `ts_stock_batch` | 25 | يُجمَّد عليه `purchase_price` عند الاستلام (ADR‑020) |
| `ts_stock_movement` | 33 | الدفتر. `sale_out` هو الحدثُ الوحيدُ المولِّد للاستحقاق (ADR‑155) |
| `ts_settlement_line` | 3 | سطرُ استحقاق: كمّيّة × سعرُ وحدة، بعملةٍ ومقياسِ 6 |
| `ts_settlement_adjustment` | 1 | تعديلٌ موقَّعٌ بنوعه |
| `ts_settlement_statement` | 1 | كشفٌ: gross · adjustment · net · payment_status · paid_at |
| `ts_settlement_payment` | 1 | دفعةٌ **يسجّلها موظّف**، لا تحويلٌ آليّ |
| `ts_settlement_reversal` | 1 | **السابقةُ الحاضرة للعكس**: سطرٌ مستقلٌّ بكمّيّةٍ وسعرٍ ومبلغ، بلا UPDATE |
| `ts_till_movement` / `ts_till_tender` | 10 / 6 | المالُ المحصَّلُ فعلًا في الطرفيّة |
| `ts_sales_point` | 3 | نقطتا عرضٍ ومستودع — **كلُّها لتويزا، ولا عمودَ مستغِلّ** |

والحسابُ كلُّه في ملفّين فقط: `SettlementPolicy` و`OfferSelectionPolicy`، وكلاهما
على سعرِ الشراء لا على سعرِ البيع (ADR‑224). و`SettlementPolicy::SCALE = 6`،
و`add/subtract/compare/lineAmount` كلُّها bcmath.

القناةُ موجودةٌ أصلًا، وهي بالضبط ما تحتاجه عمولةُ المستغِلّ:
`src/Domain/Cart/SalesChannel.php` — `pos_counter` · `assisted_kiosk` ·
`phone_order` · `kiosk` · `online_web`. وكلُّ الطلباتِ الثمانيةِ الموجودة
`pos_counter`.

---

## ٣ · نموذجُ المجال — محورانِ لا محور

```
         ما هو الشريك                      كيف يُدفَع له
   ┌──────────────────────┐        ┌────────────────────────────┐
   │  PartnerKind         │        │  CommissionAgreement       │
   │  (صفةٌ واحدةٌ للشريك) │        │  (عقدٌ أو أكثر، لكلٍّ نطاقٌ  │
   │                      │        │   وتاريخا سريان)           │
   └──────────┬───────────┘        └─────────────┬──────────────┘
              │                                  │
              │  يفرض قواعدَ صدقٍ                 │  يولِّد استحقاقًا عند حدث
              ▼                                  ▼
   ┌──────────────────────┐        ┌────────────────────────────┐
   │  PartnerKindRule     │        │  CommissionAccrual         │
   │  (ما يمنعه الصنف)    │        │  (append-only، bcmath)     │
   └──────────────────────┘        └─────────────┬──────────────┘
                                                 │ يدخل كفئةٍ منفصلة
                                                 ▼
                                   ┌────────────────────────────┐
                                   │  SettlementStatement       │
                                   │  (القائمُ اليوم، بلا تغييرِ │
                                   │   بنيةٍ في سطورِ الشراء)    │
                                   └────────────────────────────┘
```

**لماذا محوران.** الملفُّ نفسه يقولها في سطرين: «Aucune commission d’agrégation
**sauf s’il exerce séparément cette fonction**» (Revendeur)، و«Une commission
commerciale temporaire ne s’applique que **si le Référenceur participe ensuite
réellement au suivi des ventes**» (Référenceur). فالدورُ التجاريُّ واحد،
والاتّفاقاتُ قد تكون اثنين. وحقلٌ واحدٌ لا يعبّر عن ذلك إلّا بالكذب.

**ولماذا `partner_kind` يبقى واحدًا.** هو ما تطبعه الصفحةُ العامّة، وطبعُ صفتين
للشريك نفسه على صفحةٍ واحدة يربك الزبون. الصفةُ واحدة، والعقودُ متعدّدة.

### الأنماطُ الأربعة، ولماذا ليست سبعة

| النمط | مَن يُدفع به | الحدثُ المولِّد | الأساس |
|---|---|---|---|
| `purchase_price` *(قائمٌ، ليس عمولة)* | Artisan · Unité · Revendeur | `sale_out` | كمّيّة × سعرُ شراءٍ مجمَّدٌ على الدفعة |
| `fixed_once` | Référenceur | «شريكٌ مفعَّل» مرّةً واحدة | مبلغٌ ثابت، بلا أساس |
| `pct_of_purchase_received` | Agrégateur | استلامٌ **مقبول** | كمّيّةُ `accepted_quantity` × سعرُ الشراء HT |
| `pct_of_net_sales_collected` | Vendeur exposant · Exploitant | مالٌ **محصَّلٌ فعلًا** | مبيعاتٌ محصَّلة − مرتجعاتٌ مردودة |

ثلاثةُ أنماطِ عمولة، لا أربعة: **العارضُ والمستغِلُّ لهما النمطُ نفسه**، ويختلفان
في النطاق لا في الحساب — العارضُ نطاقُه (نقطةُ بيع × فئة)، والمستغِلُّ نطاقُه
(نقطةُ بيع × قناة). ودمجُهما في نمطٍ واحدٍ يمنع نسختين من الحساب نفسه، وهو
السببُ الذي كُتب به ADR‑224 عن الأسعار.

والرابعُ في الملفّ — «مكافأةُ أهدافٍ» للمستغِلّ — **ليس نمطًا محسوبًا**: انظر §٧.٥.

---

## ٤ · الجداولُ المقترحة — schema 40

> كلُّ الأسماءِ بالبادئة `ts_`، وكلُّ المبالغِ `decimal(20,6)` كما في التسوية
> القائمة، وكلُّ الجداولِ **بلا `id_shop`** (ADR‑200)، وكلُّها تُضاف إلى
> `neverWritableResources()` فورَ إنشائها.

### ٤.١ `ts_partner_kind_rule` — ما يمنعه الصنفُ التجاريّ (F1)

| العمود | النوع | الدور |
|---|---|---|
| `id_ts_partner_kind_rule` | int unsigned PK | |
| `partner_kind` | varchar(24) | من `PartnerKind::all()` الموسَّع |
| `rule_code` | varchar(48) | `requires_actual_producer` · `forbids_handmade_claim` … |
| `enforcement` | varchar(16) | `block` · `warn` · `record` |
| `policy_version` | varchar(32) | |
| `active` | tinyint(1) | |
| `created_at` / `updated_at` | datetime | |

**جدولٌ لا ثوابتُ كود، لأنّ القاعدةَ قد تُعطَّل بقرارٍ إداريّ دون إصدارٍ جديد.**
ولأنّ `enforcement` عمود: قاعدةٌ تولد `warn` ثمّ تصير `block` بعد أن يُنظَّف
البيانُ، وهو المسارُ الواقعيُّ مع 74 شريكًا صنفُهم `unspecified`.

القيمتان الأوليّتان مفروضتان، كما في الكرّاس:

1. `reseller` → `requires_actual_producer` = **block**: لا يُعتمد عرضٌ دون
   `actual_producer_name` معلَن (أو `actual_producer_partner_id`).
2. `reseller` → `forbids_handmade_claim` = **block**: وسمُ «Fait main» — الذي صار
   `claim` في A4 — لا يُصدَّق على منتَجه دون أساسٍ يسمّي المنتِجَ الحقيقيّ.

### ٤.٢ عمودانِ جديدان على `ts_cooperative` (F1 · F3)

| العمود | النوع | الدور |
|---|---|---|
| `actual_producer_name` | varchar(255) NULL | المنتِجُ الحقيقيُّ حين يكون الشريكُ ليس هو |
| `actual_producer_partner_id` | int unsigned NULL | إن كان المنتِجُ الحقيقيُّ شريكًا مسجَّلًا |
| `referred_by_partner_id` | int unsigned NULL | المُحيل |
| `referred_at` | datetime NULL | متى أُحيل |
| `activated_at` | datetime NULL | متى **فُعِّل** — وهذا وحده يولّد المكافأة |

> `referred_by_partner_id` **ليس** مفتاحًا خارجيًّا إلى جدولٍ آخر: المُحيلُ شريكٌ
> في `ts_cooperative` نفسه، كما أنّ المُجمِّعَ شريكٌ فيه. وهذه علاقةٌ ذاتيّةٌ
> تحتاج قاعدةً واحدةً صريحة: **شريكٌ لا يُحيل نفسه**.

### ٤.٣ `ts_commission_agreement` — العقد (F2)

| العمود | النوع | الدور |
|---|---|---|
| `id_ts_commission_agreement` | int unsigned PK | |
| `code` | varchar(32) UNIQUE | |
| `id_ts_cooperative` | int unsigned | الشريكُ المستحِقّ |
| `partner_role` | varchar(24) | الدورُ في هذا العقد (قد يخالف `partner_kind`) |
| `rule` | varchar(32) | `fixed_once` · `pct_of_purchase_received` · `pct_of_net_sales_collected` |
| `rate_percent` | decimal(9,6) NULL | نسبةٌ مئويّة، نصًّا. `10.000000` تعني 10٪ |
| `fixed_amount` | decimal(20,6) NULL | لـ`fixed_once` |
| `currency_iso` | char(3) | `MAD` وحدها في V1 |
| `scope_type` | varchar(24) | `global` · `category` · `sales_point` · `sales_point_category` · `sales_point_channel` |
| `scope_id_category` | int unsigned NULL | |
| `scope_id_ts_sales_point` | int unsigned NULL | |
| `scope_sales_channel` | varchar(24) NULL | من `SalesChannel` |
| `regime` | varchar(16) NULL | `consignment` · `purchase` — نظامُ (نقطةِ بيع × فئة) في F4 |
| `valid_from` / `valid_to` | datetime / datetime NULL | |
| `agreement_status` | varchar(16) | `draft` · `signed` · `superseded` · `terminated` |
| `signed_by_employee` / `signed_at` | int unsigned / datetime | |
| `supersedes_id` / `superseded_by_id` | int unsigned NULL | سلسلةُ التعديل |
| `terms_hash` | char(64) | بصمةُ الشروطِ الماليّة عند التوقيع |
| `policy_version` | varchar(32) | |
| `notes_internal` | text | |
| `created_at` / `updated_at` | datetime | |

**«ثابتٌ بعد التوقيع» يُفرَض بثلاث آليّاتٍ لا بواحدة:**

1. `agreement_status = signed` → المستودعُ لا يكتب أيًّا من الأعمدة الماليّة
   (`rule`، `rate_percent`، `fixed_amount`، النطاق، `valid_from`) — قائمةٌ حرفيّة
   في المستودع، كما يفعل `OfferPromotionRepository` بقائمةٍ صريحةٍ من عشرةِ أعمدةٍ مسمّاةٍ واحدًا واحدًا.
2. `terms_hash` يُحسَب عند التوقيع ويُعاد حسابُه في التشخيص؛ اختلافُه خطأٌ
   بدرجة ERROR.
3. **الاستحقاقُ يحمل `id_ts_commission_agreement` و`terms_hash`**، فحتّى لو
   تغيّر العقدُ بيدٍ في قاعدة البيانات، السطرُ المسجَّلُ يشهد على ما كان.

والتعديل: عقدٌ جديدٌ `supersedes_id` عليه، و`valid_to` يُكتَب على القديم، وحالتُه
تصير `superseded`. **ولا يُحسَب استحقاقٌ بعقدَين على حدثٍ واحد**: قاعدةُ
التداخل في §٦.

### ٤.٤ `ts_commission_accrual` — الاستحقاق، append‑only (F2)

| العمود | النوع | الدور |
|---|---|---|
| `id_ts_commission_accrual` | int unsigned PK | |
| `code` | varchar(32) UNIQUE | |
| `id_ts_commission_agreement` | int unsigned | العقدُ الذي وَلَّده |
| `id_ts_cooperative_snapshot` | int unsigned | الشريكُ، لقطةً |
| `accrual_type` | varchar(32) | `earned` · `reversal` |
| `trigger_event` | varchar(40) | `partner_activated` · `receipt_accepted` · `sale_collected` · `sale_refunded` · `receipt_rejected_later` |
| `id_ts_receiving_line` | int unsigned NULL | المرجع، حسب الحدث |
| `id_ts_till_movement` | int unsigned NULL | |
| `id_ts_stock_movement` | int unsigned NULL | |
| `id_order` / `id_order_detail` | int unsigned NULL | |
| `id_ts_cooperative_activated` | int unsigned NULL | لـ`partner_activated` |
| `reverses_accrual_id` | int unsigned NULL | السطرُ المعكوس |
| `basis_quantity` | int unsigned NULL | |
| `basis_unit_amount` | decimal(20,6) NULL | |
| `basis_amount` | decimal(20,6) | **الأساس، مخزَّنٌ لا مُعاد حسابه** |
| `rate_percent_snapshot` | decimal(9,6) NULL | |
| `fixed_amount_snapshot` | decimal(20,6) NULL | |
| `amount` | decimal(20,6) | المبلغُ، موقَّع: `earned` موجب، `reversal` سالب |
| `currency_iso` | char(3) | |
| `sales_channel_snapshot` | varchar(24) NULL | `pos_counter` ≠ `assisted_kiosk` |
| `regime_snapshot` | varchar(16) NULL | |
| `terms_hash_snapshot` | char(64) | |
| `policy_version` | varchar(32) | |
| `id_ts_settlement_statement` | int unsigned NULL | الكشفُ الذي حمله، إن حُمِل |
| `operation_key` | varchar(64) UNIQUE | **مانعُ التكرار** |
| `payload_hash` | char(64) | |
| `occurred_at` | datetime | متى وقع الحدث |
| `created_at` | datetime | متى سُجّل |
| *(لا `updated_at`)* | | **غيابُه هو التصميم** |

**غيابُ `updated_at` مقصودٌ ومُعلَن.** جدولٌ append‑only لا يملك زمنَ تعديل، ولو
ملكه لسأل القارئُ بعد سنةٍ: ما الذي عُدِّل؟ والتشخيصُ سيبحث عن `UPDATE` و`DELETE`
على هذا الجدول في كلّ ملفّات الموديل، كما يفعل الموضوعُ 637 مع الأسعار.

**`operation_key` هو ما يمنع «مكافأةُ المُحيل لا تتكرّر ولو أُعيد تفعيل الشريك»**:
المفتاحُ لـ`partner_activated` هو `referral:{id_agreement}:{id_partner_activated}`
— لا تاريخٌ فيه ولا عدّاد. فإعادةُ التفعيل تصطدم بالفريد وتُرفَض في القاعدة، لا
في شرطِ `if` قد يُنسى.

### ٤.٥ `ts_sales_point_regime` — نظامُ (نقطةِ بيع × فئة) (F4)

| العمود | النوع | الدور |
|---|---|---|
| `id_ts_sales_point_regime` | int unsigned PK | |
| `id_ts_sales_point` | int unsigned | |
| `id_category` | int unsigned | `0` = كلُّ الفئات |
| `regime` | varchar(16) | `consignment` (مخزونُ تويزا → عمولة) · `purchase` (شراء → هامش، بلا عمولة) |
| `id_ts_commission_agreement` | int unsigned NULL | العقدُ المطبَّق حين `consignment` |
| `valid_from` / `valid_to` | datetime / datetime NULL | |
| `declared_by_employee` / `declared_at` | int unsigned / datetime | |
| `active_pair_key` | varchar(64) UNIQUE | نظامٌ واحدٌ ساريٌ لكلّ (نقطة × فئة) |
| `created_at` / `updated_at` | datetime | |

`active_pair_key` هو النمطُ الذي يستعمله `ts_sales_point_user` اليوم للغرضِ
نفسِه: فريدٌ يُحمل قيمةً حين يكون السطرُ ساريًا، و`NULL` حين لا، فتفرض القاعدةُ
الوحدانيّةَ بدل الكود.

وعمودٌ واحدٌ على `ts_sales_point`:

| العمود | النوع | الدور |
|---|---|---|
| `operator_partner_id` | int unsigned NULL | المستغِلُّ، إن لم تكن النقطةُ مُشغَّلةً بتويزا نفسها |

`NULL` هو حالُ النقاطِ الثلاثِ اليوم، وهو الجوابُ الصحيح: تويزا تشغّلها بنفسها.

### ٤.٦ ما لا يُنشأ

| لا يُنشأ | لماذا |
|---|---|
| `commission_balance` أو أيُّ خانةِ رصيد | §3 «No seller balance» تبقى نافذة. الرصيدُ مجموعُ `amount` لا عمود |
| `withdrawal_request` | §3 «No withdrawal workflow» تبقى نافذة |
| عمودُ عمولةٍ في `ts_settlement_line` | سطرُ الشراءِ لا يحمل عمولة: العمولةُ فئةٌ منفصلةٌ في الكشف — §٧.٦ |
| جدولُ «أهداف» أو «جودةِ خدمة» | مكافأةُ الأهداف ليست حسابًا — §٧.٥ |
| أيُّ جدولِ توزيعٍ أو أولويّةٍ للمُجمِّع | «الأولويّةُ للمجمِّع الجيّد» مؤشّرُ قراءةٍ لا قاعدةُ توزيع — §٨.٣ |

---

## ٥ · مفرداتُ `partner_kind` بعد التوسيع (F1)

| القيمة | الحالة | الملاحظة |
|---|---|---|
| `unspecified` | قائمة | تبقى الافتراضيّة، و74 شريكًا عليها |
| `production_unit` | قائمة | 121 |
| `artisan` | قائمة | 2 |
| `association` | قائمة | 1 |
| `reseller` | قائمة | 1 — وعليه أوّلُ قاعدتين مفروضتين |
| **`referrer`** | جديدة | لا يوَرِّد، ولا يحمل عرضًا |
| **`aggregator`** | جديدة | يوَرِّد باسم منتِجين، ومحجوزٌ بقرارِ مالك (§٨.٣) |
| **`exhibitor`** | جديدة | يعرض في مكانه، ولا يملك حسابَ موظّفٍ في تويزا بالضرورة |
| **`operator`** | جديدة | يشغّل نقطةَ بيعٍ لتويزا |

**قواعدُ الصدقِ التي تتبع الصنف** — وهذه هي الفائدةُ الحقيقيّةُ من F1 حتّى لو
قيل «لا» في D‑F0‑1:

| الصنف | `makesWhatItSells()` | يحمل عرضًا؟ | التسميةُ العامّة |
|---|---|---|---|
| `production_unit` · `artisan` · `association` | **true** | نعم | كما اليوم |
| `reseller` | false | نعم، بشرطِ `actual_producer_*` | «Partenaire distributeur» |
| `referrer` | false | **لا** | لا صفحةَ عامّةَ له أصلًا |
| `aggregator` | **false** | نعم، باسمِ منتِجٍ مسمّى | «Partenaire agrégateur» |
| `exhibitor` | false | لا | «Point de vente partenaire» |
| `operator` | false | لا | «Point de vente partenaire» |

> **`aggregator` يجيب false، وهذا ليس تفصيلًا.** المُجمِّعُ لا يصنع؛ الملفُّ نفسه
> يُلزمه بأن «confirmer l’identité du producteur retenu» و«ne pas… substituer un
> producteur sans validation». فعرضُه يجب أن يسمّي منتِجَه الحقيقيّ، بنفسِ
> القاعدةِ التي تُلزم `reseller`. ووسمُ «Fait main» عليه يمرُّ بالأساسِ نفسِه.

و`referrer` لا صفحةَ له: هو ليس مورِّدًا، ونشرُ صفحةٍ عامّةٍ لمن لا يورِّد شيئًا
هو ما فعله الموديلُ قبل A بأن طبع «Coopérative partenaire» على 196 شريكًا.

---

## ٦ · آلاتُ الحالات

### ٦.١ العقد

```
        ┌───────┐   sign (موظّفٌ مخوَّل)    ┌────────┐
        │ draft │ ───────────────────────► │ signed │
        └───┬───┘                          └───┬────┘
            │ discard                          │
            ▼                                  ├── terminate ──► terminated
        (يُحذَف: لم يولّد شيئًا)                  │      (valid_to = now)
                                               │
                                               └── supersede ──► superseded
                                                  (عقدٌ جديدٌ يحمل supersedes_id)
```

| الانتقال | الشرط | الأثر |
|---|---|---|
| `draft → signed` | اكتمالُ الحقولِ الماليّة · نسبةٌ في [0, 100] · `valid_from` ≥ اليوم أو مبرَّرٌ بنصّ · **لا تداخلَ نطاقٍ مع عقدٍ ساري** | يُحسَب `terms_hash`؛ تُقفَل الأعمدةُ الماليّة |
| `signed → superseded` | عقدٌ جديدٌ موقَّع | `valid_to` = `valid_from` الجديدِ ناقصَ ثانية |
| `signed → terminated` | قرارُ موظّف + `reason_note` | لا استحقاقَ بعد `valid_to` |
| **أيُّ انتقالٍ يمسّ عقدًا وَلَّد استحقاقًا** | — | **ممنوع** على الأعمدةِ الماليّة؛ مسموحٌ على `valid_to` و`agreement_status` فقط |

**قاعدةُ التداخل** هي ما يمنع الدفعَ مرّتين: لا عقدَين `signed` لنفسِ
(الشريك × الدور × النطاق) تتقاطع فترتاهما. وتُفرَض بعمودٍ فريدٍ محسوبٍ على
النمطِ نفسِه (`active_scope_key`) لا بقراءةٍ قبل الكتابة، لأنّ القراءةَ قبلَ
الكتابةِ تسابقُها كتابةٌ أخرى.

### ٦.٢ الاستحقاق — آلةٌ بحالتين، وهذا هو بيتُ القصيد

```
    حدثٌ مولِّد ──► [ earned ]        (سطرٌ موجب، لا يتغيّر أبدًا)
                        │
                        │ مرتجعٌ · إلغاءٌ · عدمُ مطابقةٍ لاحق
                        ▼
                   [ reversal ]      (سطرٌ سالبٌ جديد، reverses_accrual_id)
```

**لا حالةَ ثالثة، ولا انتقالَ خارجًا من `earned`.** السطرُ لا «يُلغى» ولا
«يُعدَّل»: يُضاف سطرٌ عكسيّ. وهذا حرفيًّا ما يفعله `ts_settlement_reversal`
اليوم مع سطورِ التسوية، فالنمطُ مُجرَّبٌ في هذا الموديل لا مستوردٌ من خارجه.

والعكسُ **جزئيّ**: مرتجعُ 5 وحداتٍ من 80 يعكس نسبةَ 5/80 من المبلغ، بكمّيّةٍ
وسعرِ وحدةٍ مصرَّحين في السطرِ العكسيّ — لا بحسابٍ يستنتجه القارئُ لاحقًا.

**قاعدةُ الحدّ:** مجموعُ ما عُكس على سطرٍ لا يتجاوز مبلغَه. والفحصُ على
`reverses_accrual_id` بقراءةٍ داخل معاملة، مع فريدٍ على
`(reverses_accrual_id, operation_key)`.

### ٦.٣ تفعيلُ الشريك — ما يولّد مكافأةَ المُحيل (F3)

```
   proposed ──► verified ──► ACTIVATED ──► (suspended ⇄ ACTIVATED) ──► archived
                                │
                                └─ أوّلَ مرّةٍ فقط: accrual(fixed_once)
```

`activated_at` يُكتَب **مرّةً واحدةً ولا يُمحى**. والتعليقُ ثمّ الإرجاعُ لا يعيد
التفعيل: `operation_key` يمنع، و`activated_at` غيرُ فارغٍ يمنع، وكلاهما مقصود —
حاجزٌ في القاعدةِ وحاجزٌ في المجال.

**وما هو «مفعَّل»؟** ليس `active = 1` وحده: شريكٌ نشِطٌ بلا عرضٍ معتمدٍ لم
يُنتج شيئًا. التعريفُ المقترَح، وهو قرارٌ أعرضه لا أفترضه:

> **مفعَّل = `ts_cooperative.status = 'approved'` **و** `verification_status =
> 'verified'` **و** `active = 1` **و** عرضٌ واحدٌ على الأقلّ `status = 'approved'`
> و`active = 1`.**

> **`approved` لا `active`**، و`CooperativeStatus` لا يعرف قيمةً باسم `active`
> أصلًا (`draft` · `pending_review` · `approved` · `suspended` · `archived`).
> والـ199 شريكًا كلُّهم `approved` و`verified` اليوم، فالشرطان الأوّلان لا
> يُقصيان أحدًا — **والعرضُ المعتمدُ هو الذي يُقصي**: 40 عرضًا من 915 حالتُه
> `approved`، و873 `draft`.

**وهذا التعريفُ يعطي 10 شركاءَ اليوم، وهو نفسُ الرقمِ المعروضِ على الصفحةِ
العامّة — بالمصادفةِ لا بالهُويّة.** `PublicFiguresService` يسأل سؤالًا أضعف
(`c.active = 1` و`o.active = 1` فقط، بلا `status` ولا `verification_status`)،
ويعطي 10 كذلك لأنّ كلَّ عرضٍ `active = 1` هو `approved` في هذه البيانات. فإن
نُشِّط عرضٌ مسوَّدةٌ غدًا افترق الرقمان، **وهذا مقصودٌ**: الصفحةُ تعرض من يورِّد،
والمكافأةُ تُدفَع على من اعتُمد.

```bash
php -r 'define("_PS_ADMIN_DIR_","/home/u811419378/domains/twiza.pro/public_html/adminstationa");require_once "config/config.inc.php";$P=_DB_PREFIX_;$db=Db::getInstance();echo (int)$db->getValue("SELECT COUNT(DISTINCT c.id_ts_cooperative) FROM `${P}ts_cooperative` c INNER JOIN `${P}ts_cooperative_product_offer` o ON o.id_ts_cooperative=c.id_ts_cooperative AND o.active=1 AND o.status=\"approved\" WHERE c.active=1 AND c.status=\"approved\" AND c.verification_status=\"verified\""),"\n";'
```

### ٦.٤ منعُ التكرار في الإحالة (F3)

ثلاثُ بصماتٍ، وأيُّ تصادمٍ يوقف الإحالةَ للمراجعةِ البشريّة لا يرفضها:

| البصمة | التطبيع |
|---|---|
| ICE | أرقامٌ فقط |
| الهاتف | أرقامٌ فقط، بلا `+212` ولا صفرٍ بادئ |
| الاسم | `Tools::replaceAccentedChars` + خفضٌ + حذفُ ما ليس حرفًا/رقمًا |

**التطبيعُ هو ما يجعل البصمةَ تعمل، وهو نفسُه الذي استعملته الدفعةُ D**: الوسومُ
تُخزَّن مطبَّعةً (`Boujâd → boujad`)، فالنمطُ معروفٌ ومُقاسٌ في هذا المشروع.

وحالةُ التصادمِ لا تُرفَض تلقائيًّا: شريكان في قريةٍ واحدةٍ قد يتقاسمان هاتفًا.
السطرُ يصير `referral_status = duplicate_suspected` وينتظر موظّفًا. **ولا مكافأةَ
على مشتبَهٍ فيه.**

---

## ٧ · الحساب — أمثلةٌ بالأرقام، محسوبةٌ لا مُتصوَّرة

> كلُّ رقمٍ أدناه ناتجُ تنفيذٍ فعليٍّ لـ bcmath على هذا الخادم، بالدالّة:
> ```php
> function commission(string $base, string $ratePercent): string {
>     return bcdiv(bcmul($base, $ratePercent, 12), '100', 6);
> }
> ```
> **مقياسُ الوسيطِ 12 ثمّ القسمةُ على 6**، لا 6 ثمّ 6: الضربُ بمقياسٍ أضيق
> يقطع أرقامًا قبل أن تُقسَم، والفرقُ يظهر في النسبِ الكسريّة.

### ٧.١ `pct_of_purchase_received` — المُجمِّع، واختبارُ الكرّاس

| الأساس | النسبة | النتيجة |
|---|---|---|
| `1234.500000` | `10.000000` | **`123.450000`** ✔ الرقمُ المطلوبُ في الكرّاس بالضبط |
| `987.600000` | `10.000000` | `98.760000` |
| `4500.000000` | `7.500000` | `337.500000` |
| `1234.500000` | `0.000000` | `0.000000` |

ومعه **فخُّ الفاصلةِ العائمة، مُظهَرًا لا موصوفًا**:

```
float : 1234.50 * 10 / 100 = 123.45000000000000284217
bcmath:                      123.450000
```

الفرقُ 2.8 × 10⁻¹⁵ درهم لا يُرى في معاملةٍ واحدة. لكن مجموعَ ألفِ سطرٍ يُرى،
وتعاونيّةٌ تجمع بآلتها الحاسبة ترى عددًا آخر — وتكون هي المُحِقّة. وهذا هو
`ADR-159` نفسه، مطبَّقًا على العمولة.

**والقطعُ لا التدوير، ومُعلَنٌ كذلك:** `10.000000 × 3.333333٪ = 0.3333333` وتُخزَّن
`0.333333`. القيمةُ المقطوعةُ 0.0000003 درهم، والقطعُ **في جانبِ تويزا لا في
جانبِ الشريك** لو كانت العمولةُ عليها، وفي جانبِ الشريكِ هنا لأنّها له. وهو
اختيارٌ أعلنه: `bcdiv` يقطع، ولا أضع `round()` قبلَ العرض (القيدُ ٤).

### ٧.٢ الاستلامُ الجزئيّ — ولماذا «المستلَم» خطأٌ و«المقبول» صواب

إرسالٌ من 100 وحدةٍ بسعرِ شراءٍ `15.250000`، والاستلامُ الفعليّ:
`received = 100` · `accepted = 80` · `rejected = 20`.

| الحساب | الأساس | العمولة 10٪ |
|---|---|---|
| على `accepted_quantity` ✔ | `1220.000000` | **`122.000000`** |
| على `received_quantity` ✘ | `1525.000000` | `152.500000` |

الفرقُ **30,500000 درهم على إرسالٍ واحد**، وهو بالضبط ما يستبعده نصُّ الملفّ:
«hors transport, taxes, retours, annulations et **produits non conformes**».

وعمودُ `accepted_quantity` موجودٌ في `ts_receiving_line` اليوم، إلى جانب
`quarantined_quantity` و`rejected_quantity` و`shortage_quantity` و
`excess_quantity`. **والحَجْرُ (`quarantine`) ليس قبولًا**: لا استحقاقَ عليه حتّى
يُفرَج عنه بفحصِ جودةٍ فيصير مقبولًا، وحينها يولّد سطرًا `earned` جديدًا بتاريخِ
الإفراج.

### ٧.٣ المرتجعُ بعد الاستحقاق — بالعكسِ لا بالتعديل

مرتجعُ 5 وحداتٍ من الثمانين المقبولة:

| السطر | النوع | الأساس | المبلغ |
|---|---|---|---|
| ١ | `earned` | `1220.000000` | `+122.000000` |
| ٢ | `reversal` | `76.250000` | **`−7.625000`** |
| **الصافي** | | | **`114.375000`** |

سطرانِ في الدفتر، لا سطرٌ مُعدَّل. والسطرُ الأوّلُ يبقى كما كُتِب — يشهد أنّ
122 درهمًا استُحقّت يومًا، وأنّ 7,625 رُدّت. و`UPDATE` عليه كان سيمحو النصفَ
الأوّلَ من الحقيقة.

### ٧.٤ `pct_of_net_sales_collected` — على مالٍ محصَّلٍ فعلًا، ومقيسٍ اليوم

المالُ المحصَّلُ في الطرفيّة، من قاعدة البيانات لا من مثال:

```bash
php -r 'define("_PS_ADMIN_DIR_","/home/u811419378/domains/twiza.pro/public_html/adminstationa");require_once "config/config.inc.php";$P=_DB_PREFIX_;$db=Db::getInstance();foreach($db->executeS("SELECT sp.code, m.movement_type, COUNT(*) n, SUM(m.amount) s FROM `${P}ts_till_movement` m JOIN `${P}ts_till_session` t ON t.id_ts_till_session=m.id_ts_till_session JOIN `${P}ts_sales_point` sp ON sp.id_ts_sales_point=t.id_ts_sales_point GROUP BY 1,2") as $r) printf("%-18s %-8s %2d %s\n",$r["code"],$r["movement_type"],$r["n"],$r["s"]);'
```

| نقطةُ البيع | حركات `sale` | المحصَّل | لو كانت عمولةُ استغلالٍ 12٪ |
|---|---|---|---|
| `SHOWROOM-MRK-01` | 3 | `2455.000000` | `294.600000` |
| `SHOWROOM-CAS-01` | 7 | `710.000000` | `85.200000` |
| **المجموع** | **10** | **`3165.000000`** | `379.800000` |

**«الصافي» يعني `sale` ناقصَ `refund`**، وكلاهما قيمةٌ في
`TillMovementType` اليوم (`sale` · `refund` · `pay_in` · `pay_out`). ولا سطرَ
`refund` في الجدولِ الآن، فالصافي يساوي الإجماليَّ صدفةً لا تصميمًا — والحسابُ
يطرحه على كلّ حال.

**و«المحصَّل» ليس «المطلوب»**، وهذا اختبارُ التحوّلِ الذي طلبه الكرّاس: عمولةٌ
تُحسَب على `total_paid` من `ps_orders` تدفع على طلبٍ لم يُسلَّم ولم يُدفَع. أمّا
`ts_till_movement` فسطرٌ يكتبه صرّافٌ عند صندوقٍ مفتوحٍ بمبلغٍ قبضه بيده.

### ٧.٥ الحضوريُّ ≠ الرقميُّ المساعَد — وقناتُهما موجودةٌ أصلًا

نقطةٌ واحدةٌ بعقدَين، نطاقُهما `sales_point_channel`:

| القناة | `SalesChannel` | المحصَّل | النسبة | العمولة |
|---|---|---|---|---|
| بيعٌ حضوريّ | `pos_counter` | `1875.500000` | `8.000000` | `150.040000` |
| طلبٌ رقميٌّ مساعَد | `assisted_kiosk` · `phone_order` | `940.000000` | `5.000000` | `47.000000` |
| **المجموع** | | | | **`197.040000`** |

**وهذا هو الموضعُ الذي لم أحتج فيه إلى مفردةٍ جديدة**: `SalesChannel` يميّز
الخمسةَ منذ P8، و`ts_order_context.sales_channel` يحملها على كلّ طلب.

#### «مكافأةُ الأهداف» ليست حسابًا — وأقولها صريحةً

نصُّ الملفّ: «Un bonus peut être prévu selon les objectifs, la **qualité de
service** et la **fiabilité des inventaires**».

«جودةُ الخدمة» ليست عمودًا، ولن أخترع لها واحدًا. والمقترَح: المكافأةُ تُدخَل
كـ`ts_settlement_adjustment` من نوع جديد `operator_bonus`، **بمبلغٍ يكتبه موظّفٌ
و`reason_note` يشرح على أيّ أساس**. والجدولُ قائمٌ وموقَّعٌ بنوعه اليوم.

أمّا «fiabilité des inventaires» فهي الشيءُ الوحيدُ من الثلاثةِ القابلُ للقياس:
`ts_till_session.difference` موجودٌ ومحسوبٌ لكلّ جلسةٍ مغلقة، و
`ts_stock_parity_snapshot` يقيس فرقَ الدفترِ عن `StockAvailable`. **ويُعرَضان
للموظّفِ كمؤشّرَين، ولا يُضربان في شيء.**

### ٧.٦ كيف تدخل العمولةُ كشفَ التسوية — بلا تغييرِ بنية

`ts_settlement_statement` يحمل اليوم `gross_amount` · `adjustment_amount` ·
`net_amount` · `eligible_quantity` · `line_count`.

| ما يُعرَض | من أين |
|---|---|
| سطورُ الشراء | `ts_settlement_line` — كما اليوم، بلا عمودٍ جديد |
| **فئةُ العمولة** | `ts_commission_accrual` حيث `id_ts_settlement_statement` = هذا الكشف |
| الصافي | `gross` + `adjustments` + **مجموعُ العمولةِ الموقَّع** |

**كشفٌ واحدٌ قد يحمل النوعين** لشريكٍ هو منتِجٌ ومُجمِّعٌ في الوقتِ نفسِه، وهذه
حالةٌ ينصُّ عليها الملفّ. والعرضُ يفصلهما بعنوانين، لأنّ خلطَ سعرِ شراءٍ
بعمولةٍ في مجموعٍ واحدٍ يُخفي أيَّ الرقمين تغيّر.

**ولا دفعَ فعليّ.** `ts_settlement_payment` كما هو: موظّفٌ يدفع بيده، ثمّ يسجّل
`payment_reference` و`paid_at`. لا تحويلَ ولا نداءَ بنكٍ ولا قدرةَ على ذلك
(القيدُ ١).

---

## ٨ · ما لا يمكن بناؤه اليوم — وهذا أهمُّ ما في الملفّ

### ٨.١ ⛔ «البيعُ الصافي المحصَّل» غيرُ قابلٍ للملاحظةِ في القناةِ الرقميّة

`OutcomeFact::PAYMENT_COLLECTED` موجودٌ في المفردات. ولا حالةَ طلبٍ واحدةٍ في
هذا المتجرِ تُنتجه. الحالةُ الوحيدةُ المرشَّحة — 30 «Payée» — **سُحِبت**، وهذا
نصُّ `OrderStateOutcomeMap` عنها:

> *"REFUSED at P17-B.1A, and its outcome WITHDRAWN. Named "paid" while flagged
> paid=0. All 58 uses fell in nine hours of 2026-05-21 by one employee… All 58
> already held money beforehand, and 190 money-carrying orders never reached it.
> It is a discontinued one-off administrative sweep, not a payment fact."*

**فالنتيجة، بلا تلطيف:** عمولةُ العارضِ أو المستغِلِّ على **الطلبِ الرقميِّ
المساعَد** غيرُ قابلةٍ للحسابِ اليوم، لأنّ الحدثَ المولِّدَ لها لا يُسجَّل في
أيّ مكان. والقناةُ الحضوريّةُ قابلةٌ، لأنّ الصندوقَ يسجّل المال.

ثلاثةُ مخارج، والقرارُ للمالك:

| # | المخرج | ما يعنيه |
|---|---|---|
| أ | **بناءُ F4 للقناةِ الحضوريّةِ وحدها** (المقترَح) | `sales_point_channel` بنطاقِ `pos_counter` يعمل اليوم. وعقدُ القناةِ الرقميّةِ يُوقَّع ولا يولّد شيئًا حتّى يوجد حدثُ تحصيل، وهذا أصدقُ من صفرٍ يبدو حسابًا |
| ب | إضافةُ حالةِ طلبٍ «مُحصَّل» يضغطها موظّفٌ | تغييرٌ في سلوكِ مركزِ النداء لا في الموديل — قرارُ تشغيلٍ لا قرارُ كود |
| ج | حسابُها على «سُلِّم» (`DELIVERED`، الحالةُ 5) | **تدفع على طلبٍ سُلِّم ولم يُقبَض ثمنُه.** والمتجرُ مقيسٌ اليوم: 1 656 طلبًا، **1 639 منها بالدفعِ عند التسليم** (1 568 «Quick Order (COD)» + 50 + 21) و17 بيعَ مقصف. فـ98,9٪ من الطلباتِ لا يُقبَض ثمنُها إلّا على البابِ، والتسليمُ فيها ليس تقريبًا للتحصيل: هو خطأٌ منهجيّ |

### ٨.٢ ⛔ 875 عرضًا بسعرِ شراءٍ صفر

`pct_of_purchase_received` أساسُه سعرُ الشراء. وسعرُ الشراءِ صفرٌ في 875 من 915
عرضًا (خارجُ النطاقِ ٦ في الكرّاس). فالعمولةُ على أيٍّ منها **صفرٌ حسابيًّا
صحيحٌ ومعنًى خاطئ**.

والتصميمُ لا يخترع بيانًا: `basis_amount = 0` يُسجَّل، **ويُرفَع تشخيصٌ بدرجة
WARNING** يقول «عمولةٌ محسوبةٌ على أساسٍ صفريّ» مع عدِّ الأسطر. لا يُخفى ولا
يُلفَّق.

### ٨.٣ ⛔ المُجمِّع — F5 يبقى آخرًا

علاقةُ `aggregator → producers` تحتاج نموذجَ الموزِّع، وهو مطفأٌ بقفلين
(`TS_ALLOCATION_OPERATIONAL_*`)، **ولا يلمسهما هذا التصميم**.

و«priorité opérationnelle à l’Agrégateur performant» في الملفّ: **مؤشّرُ قراءةٍ
لا قاعدةُ توزيع.** يُحسَب ويُعرَض للموظّف؛ ولا يدخل أيَّ اختيارِ مورِّد. و
`OfferSelectionPolicy` لا يسمع به. والسببُ مكتوبٌ في حدودِ المشروعِ منذ P17:
عدالةُ التوزيعِ قرارٌ سياسيٌّ لا تقنيّ.

### ٨.٤ العربونُ (acompte) — دفعةٌ قبل الاستحقاق

نصُّ الملفّ للصانع: «Acompte possible pour une commande personnalisée ou
nécessitant l’achat de matières premières».

والعربونُ **دفعةٌ قبل `sale_out`**، أي قبل أن يوجد استحقاق. و`SettlementPolicy`
مبنيٌّ على أنّ الحدثَ الوحيدَ المولِّدَ هو `sale_out` (ADR‑155)، فالعربونُ إمّا:

| المقترَح | الأثر |
|---|---|
| **(أ) `ts_settlement_adjustment` بنوعٍ جديد `advance_paid` بمبلغٍ سالب** ✔ | يُسجَّل في الكشفِ التالي كخصمٍ من المستحقّ. لا جدولَ جديد، ولا رصيدَ، ولا مسارَ سحب، والنوعُ موقَّعٌ بذاته كما بقيّةُ الأنواع |
| (ب) جدولُ سلَفٍ مستقلّ | خانةُ رصيدٍ بلباسٍ آخر، وتصطدم بـ§3 «no seller balance» |

و«لا مناولةَ دون موافقة» — «ne pas sous-traiter sans accord» — **التزامٌ تعاقديٌّ
لا قاعدةٌ في الكود**: لا يرى النظامُ من صنع القطعةَ فعلًا. وما يمكن بناؤه: علَمٌ
مُعلَنٌ `subcontracting_allowed` على الشريكِ، يُعرَض في مراجعةِ العرضِ لا في
الصفحةِ العامّة. **علَمٌ معلوماتيّ، لا كشفُ غشّ.**

---

## ٩ · إسقاطُ كلِّ التزامٍ من الملفّ

> الاقتباساتُ فرنسيّةٌ حرفيّة. والرموز:
> **قاعدة** = قاعدةٌ مفروضةٌ في الكود (والآليّةُ مسمّاة) ·
> **مُقاس** = النظامُ يسجّل أو يقيس، ولا يفرض ·
> **تعاقديّ** = التزامٌ خارج النظام، لا يمكن للكودِ رؤيتُه ·
> **تعاقديّ + أثر** = تعاقديّ، لكنّ النظامَ يحفظ ما يُحاسَب عليه.
>
> **133 سطرًا، وأكثرُ من نصفِها قاعدةٌ في الكود، وثلثُها تعاقديٌّ محض** (العدُّ
> في §٩.٨). وهذه ليست هزيمة: عقدٌ يقول «افعل» ونظامٌ يقول «سجّلتُ» شيئان
> مختلفان، وخلطُهما يُنتج كودًا يدّعي فرضَ ما لا يراه.

### ٩.١ Artisan producteur — Production

| الالتزام (حرفيًّا) | الطرف | الإسقاط |
|---|---|---|
| Fabriquer personnellement les produits déclarés | الشريك | **تعاقديّ** — النظامُ لا يرى من صنع |
| respecter les caractéristiques, matières, finitions et niveaux de qualité validés | الشريك | **مُقاس** — `ts_quality_inspection` + `ts_quality_inspection_finding` (7 / 2 سطرًا) |
| communiquer ses prix, capacités et délais réels | الشريك | **قاعدة** — `purchase_price` · `production_capacity_quantity` · `preparation_days_min/max` على العرض، وكلُّها مطلوبةٌ للاعتماد |
| accepter ou refuser rapidement les commandes | الشريك | **مُقاس** — بوّابةُ الإرسال (P17D7) تسجّل الاستجابة؛ «بسرعة» تعاقديّ |
| signaler toute rupture ou difficulté | الشريك | **تعاقديّ + أثر** — يملك سبيلَ الإبلاغ عبر العرض، ولا إلزامَ في الكود |
| ne pas sous-traiter sans accord | الشريك | **تعاقديّ** — §٨.٤. أقصى ما يُبنى علَمٌ مُعلَن |
| corriger ou remplacer les produits non conformes qui lui sont imputables | الشريك | **قاعدة** — `rejected_quantity` يُخرِجها من الأساس (§٧.٢)، و`ts_settlement_reversal` تعكس ما دُفع |
| assurer la traçabilité de sa production | الشريك | **قاعدة** — `supplier_lot_reference_snapshot` + `production_date_snapshot` على سطرِ الاستلام |
| Référencer et présenter **fidèlement** l’artisan et ses produits | تويزا | **قاعدة** — `PartnerKind::label()` و`makesWhatItSells()`؛ وهذا بالضبط ما أصلحته الدفعةُ A |
| communiquer des commandes précises | تويزا | **قاعدة** — `ts_replenishment_request` + `_item` |
| respecter le prix d’achat convenu | تويزا | **قاعدة** — مُجمَّدٌ على الدفعة (ADR‑020) ويُعاد التحقّقُ منه في `SettlementReconciliationService` |
| ne pas modifier les caractéristiques sans validation | تويزا | **قاعدة** — `ts_cooperative_product_offer_revision` + `ts_offer_price_history` |
| assurer la commercialisation et le suivi des ventes | تويزا | **تعاقديّ** |
| payer les produits conformes dans les délais convenus | تويزا | **مُقاس** — `ts_settlement_statement.paid_at`؛ **«في الأجل» لا يُفرَض: لا دفعَ آليّ (القيدُ ١)** |
| fournir les retours utiles pour améliorer les produits | تويزا | **تعاقديّ** |
| **Prix d’achat convenu par produit, déterminé dans la fiche produit** | الأجر | **قائمٌ اليوم** — `purchase_price` على العرض، لا عمولة |
| **Acompte possible** pour une commande personnalisée | الأجر | **⛔ مقترَح** — `advance_paid` سالبٌ في `ts_settlement_adjustment` (§٨.٤) |

### ٩.٢ Unité de production artisanale — Production

| الالتزام | الطرف | الإسقاط |
|---|---|---|
| Déclarer l’atelier, les équipements et les personnes mobilisées | الشريك | **مُقاس** — `ts_cooperative_capability` (3 أسطر) + بوّابةُ البروفايل (SSP‑2B) |
| garantir la capacité annoncée | الشريك | **مُقاس** — `production_capacity_quantity/period`، و**طاقةٌ ليست مخزونًا** (ADR‑091) |
| organiser la production | الشريك | **تعاقديّ** |
| répartir équitablement le travail lorsqu’elle regroupe plusieurs producteurs | الشريك | **تعاقديّ** — داخلُ التعاونيّةِ خارجُ النظامِ تمامًا |
| tenir une traçabilité par lot | الشريك | **قاعدة** — `ts_stock_batch` (25) + لقطةُ مرجعِ الدفعة |
| réaliser le contrôle qualité | الشريك | **مُقاس** — `ts_quality_inspection` |
| respecter les volumes et délais | الشريك | **مُقاس** — `shortage_quantity` · `excess_quantity` على سطرِ الاستلام |
| informer TWIZA de tout changement de matière, procédé ou capacité | الشريك | **تعاقديّ + أثر** — مقترَحُ تغييرِ بروفايل (`ts_cooperative_profile_change`) |
| coopérer aux contrôles | الشريك | **تعاقديّ** |
| Fournir les spécifications, volumes et délais | تويزا | **قاعدة** — طلبُ التزويد |
| valider les prototypes ou échantillons | تويزا | **مُقاس** — `ts_product_proposal` (1) |
| partager les prévisions disponibles | تويزا | **تعاقديّ** |
| respecter les prix et paiements | تويزا | **قاعدة** — كما ٩.١ |
| accompagner… la standardisation, le design et la montée en capacité | تويزا | **تعاقديّ** |
| ne pas imposer une modification substantielle sans révision du prix ou du délai | تويزا | **قاعدة** — `ts_offer_price_history` يربط كلَّ تغييرٍ بمُراجَعةٍ وسبب |
| **Prix de production convenu, par produit, lot ou commande** | الأجر | **قائم** — `purchase_price` |
| **Une tarification par volume… sans descendre sous le prix minimum accepté par l’unité** | الأجر | **⛔ ناقص** — لا عمودَ حدٍّ أدنى اليوم. المقترَح: `minimum_accepted_price` على العرض، و**قاعدةُ منعٍ** عند حفظِ سعرٍ أدنى منه. عمودٌ واحد، وقيمتُه أنّه يمنع بدل أن يُذكِّر |

### ٩.٣ Référenceur — Référencement

| الالتزام | الطرف | الإسقاط |
|---|---|---|
| Identifier des artisans ou unités **réels** | الشريك | **مُقاس** — `verification_status` |
| vérifier les informations minimales | الشريك | **قاعدة** — `CooperativeValidator` |
| obtenir leur accord de mise en relation | الشريك | **تعاقديّ** |
| transmettre un dossier exploitable | الشريك | **قاعدة** — حقولُ الإحالةِ الدنيا |
| **éviter les doublons** | الشريك | **قاعدة** — ثلاثُ بصمات (§٦.٤)، و`duplicate_suspected` توقف المكافأة |
| ne promettre ni référencement ni commande | الشريك | **تعاقديّ** |
| ne percevoir aucun paiement non autorisé auprès des artisans | الشريك | **تعاقديّ** — مالٌ يتحرّك خارج النظامِ لا يُرى فيه |
| déclarer les conflits d’intérêts | الشريك | **تعاقديّ + أثر** — قاعدةُ «لا يُحيل نفسه» تغطّي أظهرَ صورةٍ منه فقط |
| Fournir les critères et outils de référencement | تويزا | **تعاقديّ** |
| **vérifier si le partenaire est déjà enregistré** | تويزا | **قاعدة** — البصماتُ الثلاث |
| étudier les profils transmis | تويزا | **مُقاس** — شاشةُ «Référencements» (F3) |
| informer le Référenceur de leur validation ou rejet | تويزا | **تعاقديّ** — **لا إشعارَ يُرسَل من هذا النظام (القيدُ ١)**؛ الحالةُ تُعرَض في الشاشة |
| **enregistrer l’origine du référencement** | تويزا | **قاعدة** — `referred_by_partner_id` + `referred_at` |
| payer la rémunération lorsque les conditions sont réunies | تويزا | **قاعدة** (الحساب) + **مُقاس** (الدفع) |
| **Prime fixe par artisan validé et activé, versée une seule fois** | الأجر | **⛔ مقترَح** — `fixed_once`، و`operation_key` يمنع التكرارَ في القاعدةِ نفسِها (§٤.٤) |
| **Une commission commerciale temporaire… que si le Référenceur participe réellement au suivi des ventes** | الأجر | **⛔ مقترَح، وهو سببُ فصلِ المحورين** — عقدٌ ثانٍ `pct_of_net_sales_collected` بـ`valid_to` غيرِ فارغ. و«participe réellement» **تعاقديّ**: الموظّفُ يوقّع أو لا يوقّع |

### ٩.٤ Agrégateur de production — Agrégation ⛔ (F5)

| الالتزام | الطرف | الإسقاط |
|---|---|---|
| Maintenir un réseau réel, actif et vérifié | الشريك | **مُقاس** — علاقةُ مُجمِّعٍ ← منتِجين (F5) |
| **référencer individuellement chaque producteur** | الشريك | **قاعدة** — سطرٌ لكلّ منتِجٍ في `ts_cooperative`، لا اسمٌ حرٌّ |
| actualiser les prix, capacités et disponibilités | الشريك | **قاعدة** — العرضُ ومراجعتُه |
| recevoir les commandes transmises par TWIZA | الشريك | **مُقاس** — بوّابةُ الإرسال |
| **les affecter conformément au système de répartition TWIZA** | الشريك | **⛔ لا قاعدة** — نظامُ التوزيعِ مطفأٌ بقفلين ولا يُلمَس (§٨.٣) |
| **confirmer l’identité du producteur retenu** | الشريك | **قاعدة** — `actual_producer_partner_id` إلزاميٌّ على عرضِ المُجمِّع |
| coordonner la production et les délais | الشريك | **تعاقديّ** |
| assurer un premier contrôle qualité | الشريك | **مُقاس** — `ts_quality_inspection` |
| organiser la collecte ou consolidation | الشريك | **تعاقديّ** — ويُدفَع عنه منفصلًا (أدناه) |
| signaler les risques · transmettre les données de suivi | الشريك | **تعاقديّ + أثر** |
| **ne pas modifier le prix producteur** | الشريك | **قاعدة** — سعرُ الشراءِ يكتبه موظّفٌ عبر `OfferPromotionRepository` وحده؛ لا كاتبَ لشريك |
| **ni substituer un producteur sans validation** | الشريك | **قاعدة** — تغييرُ `actual_producer_partner_id` يمرّ بمراجعة |
| permettre les contrôles et la communication directe avec les producteurs | الشريك | **تعاقديّ** |
| Mettre à disposition les critères de référencement et d’affectation | تويزا | **تعاقديّ** |
| transmettre des commandes complètes | تويزا | **قاعدة** — طلبُ التزويد |
| **enregistrer l’identité des producteurs et les affectations** | تويزا | **قاعدة** — F5 |
| respecter le prix d’achat convenu | تويزا | **قاعدة** — مجمَّدٌ على الدفعة |
| **communiquer les relevés de commandes servant au calcul de la commission** | تويزا | **قاعدة** — `ts_commission_accrual` هو الكشفُ نفسُه: سطرٌ بمرجعِ استلامٍ وأساسٍ ونسبةٍ ومبلغ |
| payer les commandes conformes et les commissions dans les délais | تويزا | **مُقاس** |
| fournir les retours qualité | تويزا | **مُقاس** — نتائجُ الفحص |
| **accorder une priorité opérationnelle à l’Agrégateur performant, sans garantir un volume minimum** | تويزا | **⛔ مؤشّرُ قراءةٍ لا قاعدة** (§٨.٣). و«بلا ضمانِ حجمٍ أدنى» **تعاقديّ**، ومريحٌ: لا شيءَ في الكودِ يضمن حجمًا |
| **Commission… recommandée à 10 % du prix d’achat HT des produits effectivement réceptionnés et validés** | الأجر | **⛔ مقترَح** — `pct_of_purchase_received` على `accepted_quantity`. و«10٪ **موصى بها**» تعني أنّ النسبةَ في العقدِ لا في الكود: `rate_percent` عمود، ولا قيمةَ افتراضيّةَ له |
| **hors transport, taxes, retours, annulations et produits non conformes** | الأجر | **قاعدة** — الأساسُ `accepted_quantity × purchase_price`: لا نقلَ فيه ولا ضريبة (ADR‑224)، والمرتجعُ سطرٌ عكسيّ، وغيرُ المطابقِ مستبعَدٌ أصلًا (§٧.٢) |
| **Les frais logistiques sont rémunérés séparément lorsqu’ils sont réellement assumés** | الأجر | **مقترَح** — `ts_settlement_adjustment` بنوعٍ `logistics_reimbursement`؛ **لا عمولةَ عليه**، فهو ليس أساسًا |

### ٩.٥ Revendeur collecteur — Commercialisation

| الالتزام | الطرف | الإسقاط |
|---|---|---|
| Garantir qu’il est propriétaire des produits proposés | الشريك | **تعاقديّ** |
| justifier leur provenance et son droit de les vendre | الشريك | **تعاقديّ** |
| **identifier le véritable producteur** | الشريك | **قاعدة — أوّلُ قاعدتي F1** — `actual_producer_name` إلزاميٌّ لاعتمادِ العرض، `enforcement = block` |
| fournir un prix de gros | الشريك | **قاعدة** — `purchase_price` |
| garantir les stocks annoncés | الشريك | **مُقاس** |
| **ne pas présenter comme artisanale une production qui ne l’est pas** | الشريك | **قاعدة — ثاني قاعدتي F1** — «Fait main» صار `claim` في A4، ولا يُصدَّق دون أساسٍ يسمّي المنتِج |
| assurer la conformité des produits | الشريك | **مُقاس** |
| supporter le risque sur son propre stock | الشريك | **قاعدة** — `SupplyMode::PURCHASED` لا يدخل تسويةَ البيع (`prepaid_or_external_settlement_required`) |
| traiter les non-conformités antérieures à la livraison | الشريك | **مُقاس** |
| Valider les produits avant leur mise en vente | تويزا | **قاعدة** — `status` + `eligibility_status` على العرض |
| respecter le prix de gros confirmé | تويزا | **قاعدة** |
| transmettre les commandes · assurer la commercialisation | تويزا | **قاعدة** / **تعاقديّ** |
| payer les produits conformes | تويزا | **مُقاس** |
| informer le Revendeur des réclamations | تويزا | **تعاقديّ** — لا إرسالَ (القيدُ ١) |
| **ne pas attribuer au Revendeur la qualité de producteur lorsqu’il ne l’est pas** | تويزا | **قاعدة** — `makesWhatItSells()` = false، والتسميةُ «Partenaire distributeur». **وهذه الجملةُ هي التي بُني عليها `PartnerKind` أصلًا**، ومكتوبةٌ في تعليقِ الصنف |
| **Achat au prix de gros convenu… marge entre son prix d’acquisition et son prix de vente à TWIZA** | الأجر | **قائم** — هامشُه شأنُه، ولا يُحسَب في النظام |
| **Aucune commission d’agrégation sauf s’il exerce séparément cette fonction** | الأجر | **قاعدة** — لا عقدَ عمولةٍ لـ`reseller` إلّا بعقدٍ مستقلٍّ دورُه `aggregator`. **وهذا هو المحورُ الثاني بعينه** (§٣) |

### ٩.٦ Vendeur exposant — Commercialisation physique

| الالتزام | الطرف | الإسقاط |
|---|---|---|
| Exposer et conserver correctement les produits | الشريك | **تعاقديّ** |
| **identifier leur propriétaire** | الشريك | **قاعدة** — `ts_sales_point_regime.regime`: مخزونُ تويزا أم مخزونُه |
| respecter les prix et promotions validés | الشريك | **قاعدة** — السعرُ ملكُ برستاشوب (ADR‑224)، ولا يكتبه شريك |
| **enregistrer toutes les ventes** | الشريك | **قاعدة** — بيعُ الطرفيّةِ يفتح جلسةَ صندوقٍ ويكتب `ts_till_movement`؛ **و«ventes nettes encaissées» تُحسَب من هذا وحده** |
| actualiser les stocks · participer aux inventaires | الشريك | **مُقاس** — `ts_stock_parity_snapshot` |
| **ne pas vendre hors système les produits confiés** | الشريك | **تعاقديّ** — بيعٌ خارج النظامِ لا يراه النظام. **والفرقُ يُقاس** في جردٍ: `difference` على جلسةِ الصندوق |
| informer les clients · respecter les règles de retour | الشريك | **تعاقديّ** / **مُقاس** (`ts_customer_return`) |
| répondre des pertes ou dommages selon les conditions de garde | الشريك | **تعاقديّ + أثر** — حركةُ تصحيحٍ في الدفتر بسببٍ مصرَّح |
| Fournir ou valider les produits exposés | تويزا | **قاعدة** |
| transmettre les informations commerciales | تويزا | **تعاقديّ** |
| **définir les prix lorsqu’elle reste propriétaire du stock** | تويزا | **قاعدة** — ADR‑224 |
| fournir un outil de suivi | تويزا | **قاعدة** — الطرفيّةُ نفسُها |
| assurer le réassort selon les disponibilités | تويزا | **مُقاس** — `ts_replenishment_*` |
| **communiquer les relevés de vente** | تويزا | **قاعدة** — حركاتُ الصندوقِ + أسطرُ الاستحقاق |
| payer les commissions | تويزا | **مُقاس** — تسجيلٌ لا تحويل |
| traiter les demandes nécessitant l’intervention du producteur ou du hub | تويزا | **تعاقديّ** |
| **Si le stock appartient à TWIZA : commission sur les ventes nettes encaissées** | الأجر | **⛔ مقترَح** — `pct_of_net_sales_collected` بنطاقِ `sales_point_category`، **وللقناةِ الحضوريّةِ فقط اليوم** (§٨.١) |
| **Si le vendeur achète le stock : marge de revente, sans commission** | الأجر | **قاعدة** — `regime = purchase` → لا عقدَ عمولةٍ ولا استحقاق. **وقاعدةُ تحقّقٍ صريحة:** نظامٌ `purchase` مع عقدِ عمولةٍ ساري = خطأٌ بدرجة ERROR |
| **Le régime doit être indiqué pour chaque catégorie de produits** | الأجر | **قاعدة** — سطرٌ لكلّ (نقطة × فئة)، و`active_pair_key` فريدٌ يمنع نظامين متداخلين |

### ٩.٧ Exploitant partenaire TWIZA — Réseau physique

| الالتزام | الطرف | الإسقاط |
|---|---|---|
| Exploiter le Corner, Store ou Experience selon les standards TWIZA | الشريك | **تعاقديّ** |
| respecter l’identité de marque | الشريك | **تعاقديّ** |
| assurer l’ouverture, l’accueil et le conseil | الشريك | **مُقاس** — `ts_sales_point_hours` (0 سطرًا اليوم) + جلساتُ الصندوق |
| présenter le catalogue physique et digital | الشريك | **قاعدة** — الطرفيّةُ والكشك |
| **enregistrer toutes les opérations** | الشريك | **قاعدة** — جلسةُ صندوقٍ لكلّ بيع |
| préserver les produits et équipements | الشريك | **تعاقديّ** |
| réaliser les inventaires | الشريك | **مُقاس** — `ts_stock_parity_snapshot` |
| transmettre les commandes | الشريك | **قاعدة** |
| assurer le premier niveau de service client | الشريك | **تعاقديّ** |
| **fournir les données d’activité** | الشريك | **قاعدة** — تُنتَج آليًّا من الطرفيّة، فلا يحتاج «تقديمَها» |
| respecter les objectifs et procédures convenus | الشريك | **تعاقديّ** |
| Autoriser l’utilisation limitée de la marque | تويزا | **تعاقديّ** |
| fournir le concept, les procédures, les outils et la formation | تويزا | **تعاقديّ** + الطرفيّة |
| alimenter le catalogue | تويزا | **قاعدة** |
| organiser l’approvisionnement ou le traitement des commandes | تويزا | **قاعدة** — `ts_order_fulfillment` |
| assurer le support opérationnel | تويزا | **تعاقديّ** |
| mettre à disposition les campagnes validées | تويزا | **تعاقديّ** |
| **fournir le reporting** | تويزا | **قاعدة** — أسطرُ الاستحقاقِ هي التقرير |
| payer les commissions | تويزا | **مُقاس** |
| accompagner l’amélioration des performances du point | تويزا | **تعاقديّ** |
| **Commission d’exploitation sur les ventes nettes encaissées** | الأجر | **⛔ مقترَح** — `pct_of_net_sales_collected`، نطاقُه `sales_point_channel` |
| **éventuellement une commission différente pour les ventes physiques et les commandes digitales assistées** | الأجر | **قاعدة** — عقدانِ بقناتين: `pos_counter` مقابل `assisted_kiosk`/`phone_order` (§٧.٥). **والقناةُ موجودةٌ في `SalesChannel` منذ P8** |
| **Un bonus… selon les objectifs, la qualité de service et la fiabilité des inventaires** | الأجر | **⛔ ليس حسابًا** — `ts_settlement_adjustment` نوعُه `operator_bonus`، مبلغُه بيدِ موظّفٍ وسببُه نصٌّ (§٧.٥). «جودةُ الخدمة» ليست عمودًا ولن أخترعَ لها واحدًا |

### ٩.٨ الخلاصةُ العدديّة للإسقاط

**133 سطرًا** في الجداولِ السبعةِ أعلاه (بعضُ الأسطرِ يجمع شرطين متجاورين في
النصّ الأصليّ، وبعضُها يحمل حكمين). والعدُّ مأخوذٌ من الملفّ نفسِه لا مقدَّرًا:

| الإسقاط | العدد | ماذا يعني |
|---|---|---|
| **قاعدة** | **54** | يفرضها الكود، وأكثرُها قائمٌ اليوم |
| **تعاقديّ** | **39** | لا يراها الكود، ولا يجب أن يدّعي |
| **مُقاس** | **27** | النظامُ يسجّل أو يقيس، والمحاسبةُ بشريّة |
| **تعاقديّ + أثر** | **5** | تعاقديّةٌ بأثرٍ محفوظ |
| **قائمٌ اليوم (أجرٌ بلا عمولة)** | **3** | سعرُ الشراء، وهو ليس عمولة |
| **⛔ ينتظر قرارًا** | **10** | تسعةٌ منها ماليّة، وواحدٌ توزيعيّ |

```bash
# إعادةُ العدّ من الملفّ نفسه
grep -c '^|' modules/twizasolidarity/docs/PARTNER_PROFILES_DESIGN.md
```

**44 التزامًا من 133 — ثلثُها تقريبًا — تعاقديّةٌ محضةٌ أو شبهُ محضة.** وهذا هو
الجوابُ الأصدقُ عن «ابنِ منطقَ المشروع»: المنطقُ الذي يُبنى هو ما يستطيع النظامُ
رؤيتَه، والباقي يُكتَب في عقدٍ ويُراجَع بعينٍ بشريّة. ونظامٌ يدّعي فرضَ
«Fabriquer personnellement» يكذب — لا يرى من صنع القطعة. ونظامٌ يفرض
«Aucune commission d’agrégation sauf s’il exerce séparément cette fonction»
يعمل — لأنّ العقدَ سطرٌ في جدول.

**وأثقلُ الأدوارِ التزامًا هو المُجمِّع (24 سطرًا) وأخفُّها المُحيل (16)**، وهذا
مقلوبُ ما يوحي به الأجر: المُحيلُ يُدفَع مرّةً واحدةً بمبلغٍ ثابت، والمُجمِّعُ
يُدفَع بنسبةٍ على كلّ استلام. فالتعقيدُ التعاقديُّ والتعقيدُ الحسابيُّ يسيران
معًا هنا، وهو سببٌ إضافيٌّ لتأجيلِ F5 إلى آخرِ الدفعة.

---

## ١٠ · القرارات المعماريّة المقترَحة

> آخرُ ADR مسجَّل هو **289**، فالترقيمُ من 290.

| ADR | الموضوع | متعلّقٌ بـ |
|---|---|---|
| **290** | **فكُّ تجميدِ §3 لنموذجِ عمولةٍ مُسجِّلٍ فقط**: يُدخَل عمودُ عمولة، ويبقى «no seller balance» و«no withdrawal workflow» نافذين | D‑F0‑1 |
| **291** | `partner_kind` صفةٌ واحدةٌ للشريك، والأجرُ عقدٌ مستقلٌّ قد يتعدّد — محورانِ لا محور | F1 · F2 |
| **292** | الاستحقاقُ append‑only بلا `updated_at`، والتصحيحُ سطرٌ عكسيّ — امتدادُ ADR‑155 و`ts_settlement_reversal` | F2 |
| **293** | العقدُ يُجمَّد عند التوقيع بثلاثِ آليّات: قائمةُ أعمدةٍ حرفيّة، `terms_hash`، ولقطةٌ على الاستحقاق | F2 |
| **294** | أساسُ عمولةِ التجميعِ هو `accepted_quantity` لا `received_quantity`؛ والحَجْرُ ليس قبولًا | F2 · F5 |
| **295** | **«البيعُ الصافي المحصَّل» غيرُ ملاحَظٍ في القناةِ الرقميّة**، فعمولتُها لا تُحسَب حتّى يوجد حدثُ تحصيل — لا تُستبدَل بـ«سُلِّم» | F4 · §٨.١ |
| **296** | محرّكُ العمولةِ كلُّه في جانبِ الموظّف: كلُّ جدولٍ جديدٍ يدخل `neverWritableResources()`، فتبقى SSP‑2 وADR‑109 صحيحةً حرفيًّا | F2 · F4 |
| **297** | مكافأةُ الأهدافِ تعديلٌ موقَّعٌ بيدِ موظّفٍ لا صيغةٌ محسوبة؛ «جودةُ الخدمة» ليست عمودًا | F4 |

---

## ١١ · الاختباراتُ التي ستُضاف — قبل الكود، لا بعده

| # | الاختبار | ما يُسقِطه لو غاب |
|---|---|---|
| 1 | `10٪ × 1234.500000 = 123.450000` بالضبط، نصًّا لا رقمًا | الفاصلةُ العائمة |
| 2 | `float` يُدخَل في حسابِ عمولةٍ → **فشلٌ صريح** (اختبارُ تحوّل) | القيدُ ٤ يصير توصية |
| 3 | استلامٌ جزئيّ: الأساسُ `80 × 15.25` لا `100 × 15.25` | 30,5 درهمٍ زائدةً لكلّ إرسال |
| 4 | الحَجْرُ لا يولّد استحقاقًا؛ والإفراجُ عنه يولّده بتاريخِ الإفراج | دفعٌ على بضاعةٍ محجوزة |
| 5 | مرتجعٌ بعد الاستحقاق → سطرٌ عكسيّ، و**السطرُ الأصليُّ غيرُ مُعدَّل** | append‑only يصير كلامًا |
| 6 | مجموعُ العكسِ لا يتجاوز المبلغَ الأصليّ | استحقاقٌ سالبٌ من لا شيء |
| 7 | مكافأةُ المُحيلِ مرّةً واحدةً ولو أُعيد التفعيلُ ثلاثًا | دفعٌ مكرَّر |
| 8 | شريكٌ لا يُحيل نفسه | مكافأةٌ على وجودِ نفسِه |
| 9 | عمولةُ العارضِ على المحصَّلِ (`ts_till_movement`) لا على المطلوبِ (`total_paid`) | دفعٌ على طلبٍ لم يُدفَع |
| 10 | `regime = purchase` + عقدُ عمولةٍ ساري → **ERROR** | هامشٌ وعمولةٌ معًا |
| 11 | عقدٌ `signed` تُرفَض كتابةُ أيٍّ من أعمدتِه الماليّة | «ثابتٌ بعد التوقيع» يصير توصية |
| 12 | لا عقدَين `signed` متداخلَي النطاقِ والفترة | دفعٌ مرّتين على حدثٍ واحد |
| 13 | `terms_hash` مختلفٌ عن الشروطِ الحاليّة → ERROR في التشخيص | تعديلٌ بيدٍ في القاعدةِ لا يُرى |
| 14 | حسابٌ يعطي `0.000000` على أساسٍ صفريٍّ **ويُرفَع WARNING** | 875 عرضًا بصفرٍ تمرّ صامتة |
| 15 | القناةُ الحضوريّةُ والرقميّةُ المساعَدةُ تولّدان بنسبتين مختلفتين | «éventuellement différente» يصير واحدة |
| 16 | لا `UPDATE` ولا `DELETE` على `ts_commission_accrual` في كلّ ملفّات الموديل | القيدُ ٣ |
| 17 | كلُّ جدولِ عمولةٍ في `neverWritableResources()` | شريكٌ يكتب عمولتَه |
| 18 | عرضُ `reseller` بلا `actual_producer_*` لا يُعتمَد | أوّلُ قاعدتي F1 |
| 19 | «Fait main» على منتَجِ `reseller` بلا أساسٍ لا يُصدَّق | ثانيهما |
| 20 | `aggregator::makesWhatItSells()` = **false** | صفحةٌ تقول «صنعه» عن وسيط |

القاعدةُ التي تعلّمتها هذه الجلسةُ مرارًا: **النتيجةُ غيرُ الفارغةِ ليست دليلًا.**
فكلُّ اختبارٍ أعلاه يُقاس بمُطافرةٍ (mutation) تُفشِله قصدًا قبل أن يُعتمَد.

---

## ١٢ · ⛔ ما ينتظر قرارَك

| # | القرار | خيارٌ أوصي به |
|---|---|---|
| **1** | **D‑F0‑1**: فكُّ تجميدِ §3 لنموذجِ عمولةٍ مُسجِّلٍ فقط؟ | **نعم**، مع بقاءِ «لا رصيد» و«لا سحب» |
| **2** | تعريفُ «شريكٌ مفعَّل» (§٦.٣): `active` + `verified` + عرضٌ معتمدٌ واحد؟ | **نعم** — يوافق الرقمَ المعروضَ على الصفحةِ العامّة |
| **3** | القناةُ الرقميّةُ المساعَدة (§٨.١): (أ) الحضوريُّ وحده الآن · (ب) حالةُ «مُحصَّل» جديدة · (ج) الحسابُ على «سُلِّم» | **(أ)**، و**(ج) مرفوضٌ بحجّة** |
| **4** | العربون (§٨.٤): تعديلٌ سالبٌ في الكشف، أم جدولُ سلَف؟ | **تعديلٌ سالب** |
| **5** | `minimum_accepted_price` على العرض (§٩.٢)؟ | **نعم** — عمودٌ واحدٌ يمنع بدل أن يُذكِّر |
| **6** | مكافأةُ الأهداف (§٧.٥): تعديلٌ بيدِ موظّفٍ لا صيغة؟ | **نعم** |
| **7** | F5 (المُجمِّع): تُبنى الآن أم تُؤجَّل بعد F6؟ | **تُؤجَّل** — تعتمد على موزِّعٍ مطفأ |
| **8** | هل ينشر الصنفُ الجديد `exhibitor`/`operator` صفحةً عامّة؟ | **لا** — ليسوا مورِّدين |
| **9** | 875 عرضًا بسعرِ شراءٍ صفر (§٨.٢): تحذيرٌ ويُمضى، أم منعُ عقدِ عمولةٍ عليها؟ | **تحذيرٌ ويُمضى** — المنعُ يعاقب على بيانٍ ناقص |

**والخطوةُ التاليةُ بعد الموافقة** هي F1 وحدها: توسيعُ `partner_kind`،
و`ts_partner_kind_rule`، والقاعدتانِ المفروضتان على `reseller`. **وهي لا تحتاج
D‑F0‑1**، لأنّها قواعدُ صدقٍ لا مال. فإن كان الجوابُ عن المال «لا» أو «ليس
الآن»، فـF1 وF6 تُنفَّذان كما هما، ويبقى المحرّكُ على الورق.
