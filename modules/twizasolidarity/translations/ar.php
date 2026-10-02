<?php
/**
 * Arabic (ar) translations for the front office strings of twizasolidarity (moved from cooperativemaker, P17 directory migration).
 *
 * Keys follow the PrestaShop legacy module-translation format:
 *   strtolower('<{<module>}prestashop>' . <tpl-basename-or-source>) . '_' . md5(<source string>)
 * The source language of the module is French, so French pages fall back to the
 * source strings and only Arabic needs an explicit catalog here.
 */
global $_MODULE;
$_MODULE = array();

// views/templates/front/list.tpl  + breadcrumb (source: cooperativemaker)
$_MODULE['<{twizasolidarity}prestashop>list_f75cc2183b2393eedaebcd64f626de58'] = 'اقرأ المزيد';
// Pager under the cooperatives grid. %from%/%to%/%total% are positional and
// must survive: PrestaShop substitutes them by name after the lookup.
$_MODULE['<{twizasolidarity}prestashop>list_292d37187f30bfe76e7fa34f249fd39d'] = 'السابق';
$_MODULE['<{twizasolidarity}prestashop>list_257a7b4c17035553819990bc73114989'] = 'التالي';
$_MODULE['<{twizasolidarity}prestashop>list_a7264f2579d164db93da58ae63836400'] = 'الصفحة %n%';

// views/templates/front/detail.tpl
$_MODULE['<{twizasolidarity}prestashop>detail_b9849b2815a2562e5ef3de9da19de25a'] = 'لا توجد منتجات مُسندة في الوقت الحالي.';
// 1 · identité
$_MODULE['<{twizasolidarity}prestashop>detail_cc616b269e5b70895aaedfaff0377206'] = 'قطعة معروضة للبيع';
$_MODULE['<{twizasolidarity}prestashop>detail_bbbbc13d8c12517a5d58c47db96f610b'] = 'قطعة معروضة للبيع';
$_MODULE['<{twizasolidarity}prestashop>detail_08b3386ee774b3f5a8380f0bebbe887f'] = 'اكتشف إبداعاتها';
// 2 · ses créations
$_MODULE['<{twizasolidarity}prestashop>detail_e59744c6a54f1bcf534a672e25fab627'] = 'مهارتها';
$_MODULE['<{twizasolidarity}prestashop>detail_e06278dbf8af70bb8b35f1c57fd119b7'] = 'إبداعاتها';
// ⚠ APOSTROPHES ARE ESCAPED BEFORE HASHING. classes/Translate.php:50 runs
// preg_replace("/\\\*'/", "\'", $string) on the source string and hashes THAT,
// so the key for « … aujourd'hui … » is md5 of « … aujourd\'hui … ». Hashing
// the string as it reads in the template yields 725d0b36… — a key nothing ever
// looks up, and the line silently stays French on the Arabic page.
// 3 · d'autres coopératives
$_MODULE['<{twizasolidarity}prestashop>detail_83d7c4db6d0e7126f00b9381141d0df7'] = 'تابع';
// escaped-apostrophe key, as above: md5 of « D\'autres coopératives »
$_MODULE['<{twizasolidarity}prestashop>detail_ddb5d5dd3f8787fea37abe2ae2fe2406'] = 'قطعة';
$_MODULE['<{twizasolidarity}prestashop>detail_e70c82eacdb9d6be59c383b7e738340e'] = 'قطعة';

// views/templates/hook/home_cooperatives.tpl
$_MODULE['<{twizasolidarity}prestashop>home_cooperatives_b73fd0dfbaeabce583bb492f22b8f27f'] = 'منتج';

// views/templates/hook/product_badge.tpl

/* Les metadonnees des pages publiques (titre, description) — ajoutees
   2026-09-08, quand ces pages ont cesse de s'appeler toutes « Twiza ». */
$_MODULE['<{twizasolidarity}prestashop>twizasolidarity_3acccfe08dd85dff24d4ad006bc3af19'] = '%1$s: %2$d إبداعاً معروضاً للبيع على TWIZA.';

/* Partner kind — the eyebrow on a partner page. Five labels rather than the
   one literal that used to be printed on all 196, whatever the partner was. */
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_6a89873ad25c0c05e61b10f19b53a682'] = 'شريك تويزا';  // unspecified
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_428a8de9b6eedad7d08fe3769588f0fa'] = 'جمعية شريكة';  // association
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_9f29898a6de578e664777f918176f8a5'] = 'وحدة إنتاج حرفي';  // production_unit
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_2d0fa442fde2a559a3ecdd8f6b4a7335'] = 'حرفي منتِج';  // artisan
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_738d12475e6cb3415585f94c72363db3'] = 'بائع جامع';  // reseller
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_f47aa9cb11df12afbb33fb684375b260'] = 'مُجمِّع إنتاج';  // aggregator

// F6 — wording for a partner that does NOT make what it supplies, and the
// line that names the real producer. Same page, different truth.
$_MODULE['<{twizasolidarity}prestashop>detail_f2e8699916227b8cff6b5f5b4c6f1e64'] = 'منتجات من صنع';
$_MODULE['<{twizasolidarity}prestashop>detail_b21ef4b5a9c6f862304c24f0852a3b8c'] = 'منتج معروض للبيع';
$_MODULE['<{twizasolidarity}prestashop>detail_8e1cf928fe0cdfbe34930d60a28ddc33'] = 'منتجات معروضة للبيع';
$_MODULE['<{twizasolidarity}prestashop>detail_278cb6a84561a5278978daa725553257'] = 'اطّلع على منتجاته';
$_MODULE['<{twizasolidarity}prestashop>detail_945aac6503b571dcc6b0babf34490ba2'] = 'منتجاته';
$_MODULE['<{twizasolidarity}prestashop>detail_1798e786bbedd6577da45d9b6fbc811b'] = 'القطع التي يعرضها هذا الشريك اليوم على تويزا.';

/* 2026-09-27 — « coopérative » becomes « partenaire » (owner, after Profils Twiza.xlsx):
   the directory holds partners in seven roles, not cooperatives. */
$_MODULE['<{twizasolidarity}prestashop>detail_424f6b6bb10176b6f516046e8e319c65'] = 'كل الشركاء';
$_MODULE['<{twizasolidarity}prestashop>detail_8ee9843bfc0b90bdda3947e5ff5112e5'] = 'القطع التي يصنعها هذا الشريك ويعرضها اليوم على تويزا.';
$_MODULE['<{twizasolidarity}prestashop>detail_a11301b2b61aa1bfd0bf42024588f988'] = 'اكتشف الشركاء الآخرين';
$_MODULE['<{twizasolidarity}prestashop>detail_e9d5fb6a3efb3fd24d30ac2a4e4851fc'] = 'اكتشف شركاءنا';
$_MODULE['<{twizasolidarity}prestashop>detail_f4f606619b083c0e826cb93a2feb6cae'] = 'شركاء آخرون';
$_MODULE['<{twizasolidarity}prestashop>detail_f05e109a9823f9ea2ec0b362281eec0f'] = 'شركاؤنا';
$_MODULE['<{twizasolidarity}prestashop>detail_4ad45f0df837de5a0d9b54994e50881a'] = 'عرض كل الشركاء';
$_MODULE['<{twizasolidarity}prestashop>list_ffb90de207775c8dda7612b551cb8518'] = 'تصفّح صفحات الشركاء';
$_MODULE['<{twizasolidarity}prestashop>list_ac3dbfc5d0b4bff2b3dea20e5df3faee'] = 'الشركاء %from%-%to% من أصل %total%';
$_MODULE['<{twizasolidarity}prestashop>list_2fc43f8a930fa52c1ccb9068f68cbbd4'] = 'لا يوجد شركاء نشطون في الوقت الحالي.';
$_MODULE['<{twizasolidarity}prestashop>product_badge_bfbc370c7bedaa2538196097a4bf030b'] = 'يعرضه الشريك';
$_MODULE['<{twizasolidarity}prestashop>twizasolidarity_64c0b584fae9dc06d745ceab7da2457c'] = '%s، شريك لـTWIZA.';
$_MODULE['<{twizasolidarity}prestashop>twizasolidarity_424f6b6bb10176b6f516046e8e319c65'] = 'كل الشركاء';
$_MODULE['<{twizasolidarity}prestashop>twizasolidarity_737eecbf44fefab13e2b68af454e8afd'] = 'الحرفيون والشركاء';
$_MODULE['<{twizasolidarity}prestashop>twizasolidarity_16621bb22466ba915d7357d61c33b4f1'] = '%d من الحرفيين وشركاء TWIZA، مهاراتهم وإبداعاتهم.';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_19b4e454c5434474de376ba818c5c653'] = 'تُعرض قائمة الشركاء تلقائيًا تحت هذه المقدّمة.';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_95264f1dea76c1e75ba9bc04cdfe91af'] = 'حُفظ محتوى صفحة « الحرفيون والشركاء ».';

/* 2026-09-27 — the three roles of Profils Twiza.xlsx that supply nothing. */
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_9232a3f16ebddbc0ee60930f4f7600fd'] = 'مُحيل';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_da60b33a28f304dde9a69c2ad8e56239'] = 'بائع عارض';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_42f359ccfc780b275087d09c749e0980'] = 'مستغِلّ شريك لتويزا';

/* 2026-10-02 — the module's « Configurer » page (getContent): the « Artisans &
   Partenaires » editor. French is the source and stays as it was; Arabic only. */
$_MODULE['<{twizasolidarity}prestashop>directory_content_3a419bbaa0628d0bfbfdee947551b7ca'] = 'محتوى الصفحة';
$_MODULE['<{twizasolidarity}prestashop>directory_content_913d1c7a54f3df0ae61c29e82e19fa08'] = 'عدّلوا نصوص الصفحة وصورها، ثم احفظوا. الحقل الفارغ يعود إلى النص الافتراضي.';
$_MODULE['<{twizasolidarity}prestashop>directory_content_031621855e2608a2f9f713d43ee6ef30'] = 'عرض الصفحة';
$_MODULE['<{twizasolidarity}prestashop>directory_content_1926aef524509a128a0f05164b4fe416'] = 'إعادة التعيين (الصورة الافتراضية)';
$_MODULE['<{twizasolidarity}prestashop>directory_content_63457a47ff6bd3908b7f3ae6ea52925c'] = 'نسخة لكل لغة (صورة مكتوب عليها نص)';
$_MODULE['<{twizasolidarity}prestashop>directory_content_377db4d3c4aa186dca9168ed7951b966'] = 'إزالة هذه النسخة';
$_MODULE['<{twizasolidarity}prestashop>directory_content_aed88202e2432ee2a613f9120ef7486b'] = 'حفظ';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_f0c0e61b4c3fa7e0cbcf64e8e247e75c'] = 'الواجهة — الصورة الرئيسية';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_70b19a62c7bc4c20b12fde7f95d04d65'] = 'سلسلة القيمة — خلفية الشريط';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_5049062d45186c63519cd4a6cb51b5ef'] = 'بطاقة المشكلة 1 — المهارة';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_673d440856dfade8fb265b71f1e9d7d2'] = 'بطاقة المشكلة 2 — الوسطاء';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_2bbf88e1b20b65eb8571c48dcf221d47'] = 'بطاقة المشكلة 3 — الأسواق';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_e861e0095b51ac6ae6b81cb0f19aea77'] = 'بطاقة المشكلة 4 — الدخل';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_0945863e76fddd2f6ef6b05113ab72af'] = 'جوابنا — صورة (اختيارية)';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_67cfa6a1369e53926cd4d6c6684ad1e6'] = 'مبدعونا — صورة (اختيارية)';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_ba0e91e9a06c1714b9290baf889ea652'] = '1 · الواجهة';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_6463843cbf74e0946eac2c541d152224'] = 'العنوان التمهيدي';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_3de21b72584548c5f9035f9cd796093a'] = 'العنوان الرئيسي (السطر الثاني بين <em>…</em> = برتقالي)';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_011cb42ad7ca7f966d4b6cdaca21216f'] = 'الفقرة 1 (يُسمح بـ <b>)';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_da69a2171f1351103137e1ceab3d3fd6'] = 'الفقرة 2 (يُسمح بـ <b>)';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_11503f9ba9c3085b3f2c2de808498a94'] = 'الزر 1 (ممتلئ)';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_0ff756e6cc954d049307e431726d94b5'] = 'الزر 2 (بإطار)';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_9e0eaf20e733ff46ed8831737231ef38'] = 'أرقام رئيسية (4 — الأيقونة ثابتة حسب الموضع)';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_4777bbaaa0aebe104606b77947d0e22d'] = 'الرقم';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_607ff821ece5858e4c2efc295ccb488b'] = 'التسمية';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_31ba8d89e40927ad126553bab38dcde2'] = '2 · لماذا ابتكار تويزا';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_60e23e82271a36951f1fa439d92bda67'] = 'العنوان (السطر الثاني بين <em>…</em> = برتقالي)';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_d9fcb00dd54db7d4267b964467e50390'] = 'المقدّمة';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_4a3c265438d1a98cb35b2d4265ab6b8f'] = 'الشريط — الكتلة الأولى (الحرفي): العنوان';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_10bc402d6c7e86653d01d363c0c859ba'] = 'الشريط — الكتلة الأولى (الحرفي): النص الفرعي';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_661357cc3e8fad606bfa8681fcb9e287'] = 'الشريط — الكتلة الأولى (الحرفي): المبلغ';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_68cde6a4607f0d2a0f9ec66f54ff7418'] = 'الشريط — الكتلة الأولى (الحرفي): الملاحظة';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_8b29df9c50e42a8e4229053e9859eb3f'] = 'الشريط — الوسط: عنوان المسار';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_de0f813facd882b8c8eff2ee821ee1b4'] = 'الشريط — الوسط: ملاحظة السطر 1';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_ead16e5f0a6d8571009bcda25f531e3e'] = 'الشريط — الوسط: ملاحظة السطر 2 (برتقالي)';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_4f7a128e4d7eb9b1119a97a335972797'] = 'الشريط — الكتلة الأخيرة (المستهلك): العنوان';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_3048c59fb54efe6f275f379d54aedde0'] = 'الشريط — الكتلة الأخيرة (المستهلك): المبلغ';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_4ca09d5adac37483cfb6632c6d7c8103'] = 'الشريط — الكتلة الأخيرة (المستهلك): الملاحظة';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_d7e9f3ce10f7f0a37ad05e390c0f7316'] = 'الشريط — الكتلة الأخيرة (المستهلك): النص الفرعي';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_9f00c0dceed63b7fae3fa000a2724753'] = 'عنوان البطاقات (الجزء بين <em>…</em> = برتقالي)';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_aae41abaff1efe6034276e01cb911d0e'] = 'الشريط الختامي — السطر المؤطَّر 1';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_6ef50a68300f6f306abf737deb2c4e4a'] = 'الشريط الختامي — السطر المؤطَّر 2 (برتقالي)';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_f6a879f4e691c73360063c6cff324c02'] = 'الشريط الختامي — النص';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_2920590b096db07ae0cdfd1ad2e4278d'] = 'الشريط الختامي — الزر';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_791eed5006b0f6d5d5ce776ae5867e4d'] = 'مراحل سلسلة القيمة (4 — الأيقونة ثابتة حسب الموضع)';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_e5a2ab4e290ab0a188f8cf32faf3baf8'] = 'بطاقات « الخسائر » (4 — الأيقونة والصورة ثابتتان حسب الموضع)';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_99fb48ddce014d8ad24810eeb3bfde68'] = 'العنوان';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_b5a7adde1af5c87d7fd797b6245c2a39'] = 'الوصف';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_5f5afc8bc859a9fd604923d3a3a7abfa'] = '3 · جوابنا';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_4a68645b2e12cad159e73f81f551d4d3'] = 'العنوان (الجزء بين <em>…</em> = برتقالي)';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_29fcdba13a1cdfb1a3e65fb4122dda9d'] = 'العنوان الفرعي';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_83410ac3a57634eb70cfbe8c4ff9f552'] = 'النص (يُسمح بـ <b>)';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_7ab0fbb1e2152912d3080bb37260c1ee'] = 'الزر الأوسط';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_5530ab52b09aaa7383fa445744fbb6e8'] = 'الركائز (5 — الأيقونة ثابتة حسب الموضع)';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_87bb3cb68149b9910374ccc0abae414d'] = 'عناصر الطمأنة (4 — الأيقونة ثابتة حسب الموضع)';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_a37acb27e542057da8f5ebb0478bc0af'] = '4 · مبدعونا (مقدّمة القائمة)';
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_edd539231409f8cd533bbb60c80fba1c'] = 'تعذّر رفع الملف';
