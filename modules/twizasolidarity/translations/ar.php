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
$_MODULE['<{twizasolidarity}prestashop>list_c7ba1b534b5a64601e4f20b3db1fdfc9'] = 'كل التعاونيات';
$_MODULE['<{twizasolidarity}prestashop>list_7ad288372414604f25577fd9ff4e0e67'] = 'لا توجد تعاونيات نشطة في الوقت الحالي.';
$_MODULE['<{twizasolidarity}prestashop>list_f75cc2183b2393eedaebcd64f626de58'] = 'اقرأ المزيد';
// Pager under the cooperatives grid. %from%/%to%/%total% are positional and
// must survive: PrestaShop substitutes them by name after the lookup.
$_MODULE['<{twizasolidarity}prestashop>list_8fdd209fb114013244b471843c69fc4e'] = 'تصفّح صفحات التعاونيات';
$_MODULE['<{twizasolidarity}prestashop>list_292d37187f30bfe76e7fa34f249fd39d'] = 'السابق';
$_MODULE['<{twizasolidarity}prestashop>list_257a7b4c17035553819990bc73114989'] = 'التالي';
$_MODULE['<{twizasolidarity}prestashop>list_a7264f2579d164db93da58ae63836400'] = 'الصفحة %n%';
$_MODULE['<{twizasolidarity}prestashop>list_3aa79b1ca5f4985b37f0768ad21b954f'] = 'التعاونيات %from%-%to% من أصل %total%';
$_MODULE['<{twizasolidarity}prestashop>cooperativemaker_c7ba1b534b5a64601e4f20b3db1fdfc9'] = 'كل التعاونيات';

// views/templates/front/detail.tpl
$_MODULE['<{twizasolidarity}prestashop>detail_d3fa67e5af9e3822a5f7c66e2ea778ff'] = 'منتجات هذه التعاونية';
$_MODULE['<{twizasolidarity}prestashop>detail_b9849b2815a2562e5ef3de9da19de25a'] = 'لا توجد منتجات مُسندة في الوقت الحالي.';
// 1 · identité
$_MODULE['<{twizasolidarity}prestashop>detail_c7ba1b534b5a64601e4f20b3db1fdfc9'] = 'كل التعاونيات';
$_MODULE['<{twizasolidarity}prestashop>detail_d81f2accbd7c8e550f8c2011a0e4858c'] = 'تعاونية شريكة';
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
$_MODULE['<{twizasolidarity}prestashop>detail_901fd99261290bc04ca5953e5d84a3ce'] = 'القطع التي تعرضها هذه التعاونية اليوم على تويزا.';
$_MODULE['<{twizasolidarity}prestashop>detail_a4348ae9d1aa9785d638b9c5edf5b52e'] = 'اكتشف التعاونيات الأخرى';
// 3 · d'autres coopératives
$_MODULE['<{twizasolidarity}prestashop>detail_83d7c4db6d0e7126f00b9381141d0df7'] = 'تابع';
// escaped-apostrophe key, as above: md5 of « D\'autres coopératives »
$_MODULE['<{twizasolidarity}prestashop>detail_1801af740207814859508c512187bc35'] = 'تعاونيات أخرى';
$_MODULE['<{twizasolidarity}prestashop>detail_47fecb5615fa5e6d62d68fbaa907ad80'] = 'عرض كل التعاونيات';
$_MODULE['<{twizasolidarity}prestashop>detail_ddb5d5dd3f8787fea37abe2ae2fe2406'] = 'قطعة';
$_MODULE['<{twizasolidarity}prestashop>detail_e70c82eacdb9d6be59c383b7e738340e'] = 'قطعة';

// views/templates/hook/home_cooperatives.tpl
$_MODULE['<{twizasolidarity}prestashop>home_cooperatives_b73fd0dfbaeabce583bb492f22b8f27f'] = 'منتج';

// views/templates/hook/product_badge.tpl
$_MODULE['<{twizasolidarity}prestashop>product_badge_2f5c306f07b27094bb22b5d38eec6c63'] = 'من إنتاج تعاونية';

/* Les metadonnees des pages publiques (titre, description) — ajoutees
   2026-09-08, quand ces pages ont cesse de s'appeler toutes « Twiza ». */
$_MODULE['<{twizasolidarity}prestashop>twizasolidarity_d6ac69d202918717c88388b63cc3184b'] = 'الحرفيون والتعاونيات';
$_MODULE['<{twizasolidarity}prestashop>twizasolidarity_1a9d2e66a278bc6cd1232d45e27c23e9'] = '%d تعاونية وحرفياً شركاء TWIZA، مهاراتهم وإبداعاتهم.';
$_MODULE['<{twizasolidarity}prestashop>twizasolidarity_3acccfe08dd85dff24d4ad006bc3af19'] = '%1$s: %2$d إبداعاً معروضاً للبيع على TWIZA.';
$_MODULE['<{twizasolidarity}prestashop>twizasolidarity_e24169f217a08505bc56cf3b33f0b6d6'] = '%s، تعاونية شريكة لـTWIZA.';

/* Partner kind — the eyebrow on a partner page. Five labels rather than the
   one literal that used to be printed on all 196, whatever the partner was. */
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_6a89873ad25c0c05e61b10f19b53a682'] = 'شريك تويزا';  // unspecified
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_d81f2accbd7c8e550f8c2011a0e4858c'] = 'تعاونية شريكة';  // production_unit
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_6e484e22dd3667dce638751c75aabf59'] = 'حرفي شريك';  // artisan
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_428a8de9b6eedad7d08fe3769588f0fa'] = 'جمعية شريكة';  // association
$_MODULE['<{twizasolidarity}prestashop>cooperativedirectoryservice_cf51872e4590fbd4d4b66d80600d4529'] = 'شريك موزِّع';  // reseller

// F6 — wording for a partner that does NOT make what it supplies, and the
// line that names the real producer. Same page, different truth.
$_MODULE['<{twizasolidarity}prestashop>detail_f2e8699916227b8cff6b5f5b4c6f1e64'] = 'منتجات من صنع';
$_MODULE['<{twizasolidarity}prestashop>detail_b21ef4b5a9c6f862304c24f0852a3b8c'] = 'منتج معروض للبيع';
$_MODULE['<{twizasolidarity}prestashop>detail_8e1cf928fe0cdfbe34930d60a28ddc33'] = 'منتجات معروضة للبيع';
$_MODULE['<{twizasolidarity}prestashop>detail_278cb6a84561a5278978daa725553257'] = 'اطّلع على منتجاته';
$_MODULE['<{twizasolidarity}prestashop>detail_945aac6503b571dcc6b0babf34490ba2'] = 'منتجاته';
$_MODULE['<{twizasolidarity}prestashop>detail_de43aeb7e4432aa3f67f297f183861b8'] = 'القطع التي يعرضها هذا الشريك اليوم على تويزا.';
$_MODULE['<{twizasolidarity}prestashop>detail_6ace173210f03650f24c07760b4d294f'] = 'اكتشف تعاونياتنا';
$_MODULE['<{twizasolidarity}prestashop>detail_843867d48f7c27f057894a8420d210e1'] = 'تعاونياتنا';
