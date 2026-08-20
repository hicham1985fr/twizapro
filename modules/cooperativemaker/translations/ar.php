<?php
/**
 * Arabic (ar) translations for the front office strings of cooperativemaker.
 *
 * Keys follow the PrestaShop legacy module-translation format:
 *   strtolower('<{<module>}prestashop>' . <tpl-basename-or-source>) . '_' . md5(<source string>)
 * The source language of the module is French, so French pages fall back to the
 * source strings and only Arabic needs an explicit catalog here.
 */
global $_MODULE;
$_MODULE = array();

// views/templates/front/list.tpl  + breadcrumb (source: cooperativemaker)
$_MODULE['<{cooperativemaker}prestashop>list_c7ba1b534b5a64601e4f20b3db1fdfc9'] = 'كل التعاونيات';
$_MODULE['<{cooperativemaker}prestashop>list_7ad288372414604f25577fd9ff4e0e67'] = 'لا توجد تعاونيات نشطة في الوقت الحالي.';
$_MODULE['<{cooperativemaker}prestashop>list_f75cc2183b2393eedaebcd64f626de58'] = 'اقرأ المزيد';
// Pager under the cooperatives grid. %from%/%to%/%total% are positional and
// must survive: PrestaShop substitutes them by name after the lookup.
$_MODULE['<{cooperativemaker}prestashop>list_8fdd209fb114013244b471843c69fc4e'] = 'تصفّح صفحات التعاونيات';
$_MODULE['<{cooperativemaker}prestashop>list_292d37187f30bfe76e7fa34f249fd39d'] = 'السابق';
$_MODULE['<{cooperativemaker}prestashop>list_257a7b4c17035553819990bc73114989'] = 'التالي';
$_MODULE['<{cooperativemaker}prestashop>list_a7264f2579d164db93da58ae63836400'] = 'الصفحة %n%';
$_MODULE['<{cooperativemaker}prestashop>list_3aa79b1ca5f4985b37f0768ad21b954f'] = 'التعاونيات %from%-%to% من أصل %total%';
$_MODULE['<{cooperativemaker}prestashop>cooperativemaker_c7ba1b534b5a64601e4f20b3db1fdfc9'] = 'كل التعاونيات';

// views/templates/front/detail.tpl
$_MODULE['<{cooperativemaker}prestashop>detail_d3fa67e5af9e3822a5f7c66e2ea778ff'] = 'منتجات هذه التعاونية';
$_MODULE['<{cooperativemaker}prestashop>detail_b9849b2815a2562e5ef3de9da19de25a'] = 'لا توجد منتجات مُسندة في الوقت الحالي.';

// views/templates/hook/home_cooperatives.tpl
$_MODULE['<{cooperativemaker}prestashop>home_cooperatives_b73fd0dfbaeabce583bb492f22b8f27f'] = 'منتج';

// views/templates/hook/product_badge.tpl
$_MODULE['<{cooperativemaker}prestashop>product_badge_2f5c306f07b27094bb22b5d38eec6c63'] = 'من إنتاج تعاونية';
