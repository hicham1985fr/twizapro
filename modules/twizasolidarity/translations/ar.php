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
$_MODULE['<{twizasolidarity}prestashop>detail_de43aeb7e4432aa3f67f297f183861b8'] = 'القطع التي يعرضها هذا الشريك اليوم على تويزا.';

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
