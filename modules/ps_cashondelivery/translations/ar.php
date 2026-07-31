<?php

global $_MODULE;
$_MODULE = array();

// ps_cashondelivery.php
$_MODULE['<{ps_cashondelivery}prestashop>ps_cashondelivery_' . md5('Cash on delivery (COD)')] = 'الدفع عند الاستلام';
$_MODULE['<{ps_cashondelivery}prestashop>ps_cashondelivery_' . md5('Accept cash payments on delivery to make it easy for customers to purchase on your store.')] = 'اقبل الدفع نقداً عند الاستلام لتسهيل عملية الشراء لعملائك في متجرك.';
$_MODULE['<{ps_cashondelivery}prestashop>ps_cashondelivery_' . md5('Pay by Cash on Delivery')] = 'الدفع نقداً عند الاستلام';

// TPL: hook/displayOrderConfirmation.tpl
$_MODULE['<{ps_cashondelivery}prestashop>displayorderconfirmation_' . md5('Your order on %s is complete.')] = 'تم إكمال طلبك على %s.';
$_MODULE['<{ps_cashondelivery}prestashop>displayorderconfirmation_' . md5('You have chosen the cash on delivery method.')] = 'لقد اخترت طريقة الدفع عند الاستلام.';
$_MODULE['<{ps_cashondelivery}prestashop>displayorderconfirmation_' . md5('Your order will be sent very soon.')] = 'سيتم إرسال طلبك قريباً جداً.';
$_MODULE['<{ps_cashondelivery}prestashop>displayorderconfirmation_' . md5('For any questions or for further information, please contact our')] = 'لأي استفسار أو لمزيد من المعلومات، يرجى الاتصال بـ';
$_MODULE['<{ps_cashondelivery}prestashop>displayorderconfirmation_' . md5('customer support')] = 'خدمة العملاء';

// TPL: hook/paymentOptions-additionalInformation.tpl
$_MODULE['<{ps_cashondelivery}prestashop>paymentoptions-additionalinformation_' . md5('You pay for the merchandise upon delivery')] = 'تدفع ثمن البضاعة عند الاستلام';
