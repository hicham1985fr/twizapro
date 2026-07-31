<?php

global $_MODULE;
$_MODULE = array();

// ps_checkpayment.php
$_MODULE['<{ps_checkpayment}prestashop>ps_checkpayment_' . md5('Payments by check')] = 'الدفع بشيك';
$_MODULE['<{ps_checkpayment}prestashop>ps_checkpayment_' . md5('Display contact details blocks to make it easy for customers to pay by check on your store.')] = 'عرض كتل تفاصيل الاتصال لتسهيل الدفع بشيك على متجرك.';
$_MODULE['<{ps_checkpayment}prestashop>ps_checkpayment_' . md5('Are you sure you want to delete these details?')] = 'هل أنت متأكد من حذف هذه التفاصيل؟';
$_MODULE['<{ps_checkpayment}prestashop>ps_checkpayment_' . md5('The "Payee" and "Address" fields must be configured before using this module.')] = 'يجب إعداد حقلي "المستفيد" و"العنوان" قبل استخدام هذه الوحدة.';
$_MODULE['<{ps_checkpayment}prestashop>ps_checkpayment_' . md5('No currency has been set for this module.')] = 'لم يتم تعيين عملة لهذه الوحدة.';
$_MODULE['<{ps_checkpayment}prestashop>ps_checkpayment_' . md5('The "Payee" field is required.')] = 'حقل "المستفيد" مطلوب.';
$_MODULE['<{ps_checkpayment}prestashop>ps_checkpayment_' . md5('The "Address" field is required.')] = 'حقل "العنوان" مطلوب.';
$_MODULE['<{ps_checkpayment}prestashop>ps_checkpayment_' . md5('Settings updated')] = 'تم تحديث الإعدادات';
$_MODULE['<{ps_checkpayment}prestashop>ps_checkpayment_' . md5('Pay by Check')] = 'الدفع بشيك';
$_MODULE['<{ps_checkpayment}prestashop>ps_checkpayment_' . md5('Contact details')] = 'تفاصيل الاتصال';
$_MODULE['<{ps_checkpayment}prestashop>ps_checkpayment_' . md5('Payee (name)')] = 'المستفيد (الاسم)';
$_MODULE['<{ps_checkpayment}prestashop>ps_checkpayment_' . md5('Address')] = 'العنوان';
$_MODULE['<{ps_checkpayment}prestashop>ps_checkpayment_' . md5('Address where the check should be sent to.')] = 'العنوان الذي يجب إرسال الشيك إليه.';
$_MODULE['<{ps_checkpayment}prestashop>ps_checkpayment_' . md5('Save')] = 'حفظ';
$_MODULE['<{ps_checkpayment}prestashop>ps_checkpayment_' . md5('(tax incl.)')] = '(شامل الضريبة)';

// infos.tpl
$_MODULE['<{ps_checkpayment}prestashop>infos_' . md5('This module allows you to accept payments by check.')] = 'تتيح لك هذه الوحدة قبول المدفوعات بشيك.';
$_MODULE['<{ps_checkpayment}prestashop>infos_' . md5('If the client chooses this payment method, the order status will change to \'Waiting for payment\'.')] = 'إذا اختار العميل طريقة الدفع هذه، ستتغير حالة الطلب إلى \'في انتظار الدفع\'.';
$_MODULE['<{ps_checkpayment}prestashop>infos_' . md5('You will need to manually confirm the order as soon as you receive a check.')] = 'ستحتاج إلى تأكيد الطلب يدوياً فور استلامك للشيك.';

// payment_infos.tpl
$_MODULE['<{ps_checkpayment}prestashop>payment_infos_' . md5('Please send us your check following these rules:')] = 'يرجى إرسال الشيك الخاص بك وفقاً للقواعد التالية:';
$_MODULE['<{ps_checkpayment}prestashop>payment_infos_' . md5('Amount')] = 'المبلغ';
$_MODULE['<{ps_checkpayment}prestashop>payment_infos_' . md5('Payee')] = 'المستفيد';
$_MODULE['<{ps_checkpayment}prestashop>payment_infos_' . md5('Send your check to this address')] = 'أرسل الشيك إلى هذا العنوان';

// payment.tpl
$_MODULE['<{ps_checkpayment}prestashop>payment_' . md5('Pay by check')] = 'الدفع بشيك';
$_MODULE['<{ps_checkpayment}prestashop>payment_' . md5('(order processing will be longer)')] = '(ستكون معالجة الطلب أطول)';

// payment_return.tpl
$_MODULE['<{ps_checkpayment}prestashop>payment_return_' . md5('Your order on %s is complete.')] = 'طلبك على %s مكتمل.';
$_MODULE['<{ps_checkpayment}prestashop>payment_return_' . md5('Your check must include:')] = 'يجب أن يتضمن الشيك:';
$_MODULE['<{ps_checkpayment}prestashop>payment_return_' . md5('Payment amount.')] = 'مبلغ الدفع.';
$_MODULE['<{ps_checkpayment}prestashop>payment_return_' . md5('Payable to the order of')] = 'يُدفع لأمر';
$_MODULE['<{ps_checkpayment}prestashop>payment_return_' . md5('Mail to')] = 'أرسل إلى';
$_MODULE['<{ps_checkpayment}prestashop>payment_return_' . md5('Do not forget to insert your order reference %s.')] = 'لا تنسَ إدراج مرجع طلبك %s.';
$_MODULE['<{ps_checkpayment}prestashop>payment_return_' . md5('An email has been sent to you with this information.')] = 'تم إرسال بريد إلكتروني إليك بهذه المعلومات.';
$_MODULE['<{ps_checkpayment}prestashop>payment_return_' . md5('Your order will be sent as soon as we receive your payment.')] = 'سيتم شحن طلبك فور استلامنا لدفعتك.';
$_MODULE['<{ps_checkpayment}prestashop>payment_return_' . md5('For any questions or for further information, please contact our')] = 'لأي أسئلة أو لمزيد من المعلومات، يرجى الاتصال بـ';
$_MODULE['<{ps_checkpayment}prestashop>payment_return_' . md5('customer service department.')] = 'قسم خدمة العملاء.';

// controllers/front/validation.php
$_MODULE['<{ps_checkpayment}prestashop>validation_' . md5('This payment method is not available.')] = 'طريقة الدفع هذه غير متوفرة.';
