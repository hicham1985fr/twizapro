<?php

global $_MODULE;
$_MODULE = array();

// ps_wirepayment.php
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_' . md5('Wire payment')] = 'الدفع بتحويل بنكي';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_' . md5('Accept wire payments by displaying your account details during the checkout.')] = 'قبول الدفع بالتحويل البنكي من خلال عرض تفاصيل حسابك أثناء إتمام الطلب.';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_' . md5('Are you sure about removing these details?')] = 'هل أنت متأكد من إزالة هذه التفاصيل؟';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_' . md5('Account owner and account details must be configured before using this module.')] = 'يجب إعداد صاحب الحساب وتفاصيل الحساب قبل استخدام هذه الوحدة.';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_' . md5('No currency has been set for this module.')] = 'لم يتم تعيين عملة لهذه الوحدة.';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_' . md5('Settings updated')] = 'تم تحديث الإعدادات';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_' . md5('Account details')] = 'تفاصيل الحساب';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_' . md5('Account owner')] = 'صاحب الحساب';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_' . md5('Such as bank branch, IBAN number, BIC, etc.')] = 'مثل فرع البنك، رقم الحساب الدولي IBAN، رمز البنك BIC، إلخ.';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_' . md5('Bank address')] = 'عنوان البنك';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_' . md5('Save')] = 'حفظ';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_' . md5('Customization')] = 'التخصيص';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_' . md5('Reservation period')] = 'فترة الحجز';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_' . md5('Number of days the items remain reserved')] = 'عدد الأيام التي تبقى فيها المنتجات محجوزة';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_' . md5('Information to the customer')] = 'معلومات للعميل';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_' . md5('Information on the bank transfer (processing time, starting of the shipping...)')] = 'معلومات عن التحويل البنكي (مدة المعالجة، بداية الشحن...)';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_' . md5('Display the invitation to pay in the order confirmation page')] = 'عرض دعوة الدفع في صفحة تأكيد الطلب';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_' . md5('Your country\'s legislation may require you to send the invitation to pay by email only. Disabling the option will hide the invitation on the confirmation page.')] = 'قد يتطلب تشريع بلدك إرسال دعوة الدفع عبر البريد الإلكتروني فقط. تعطيل هذا الخيار سيخفي الدعوة من صفحة التأكيد.';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_' . md5('Yes')] = 'نعم';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_' . md5('No')] = 'لا';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_' . md5('%1$s (tax incl.)')] = '%1$s (شامل الضريبة)';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_' . md5('Pay by bank wire')] = 'الدفع بتحويل بنكي';

// infos.tpl
$_MODULE['<{ps_wirepayment}prestashop>infos_' . md5('This module allows you to accept secure payments by bank wire.')] = 'تتيح لك هذه الوحدة قبول المدفوعات الآمنة عبر التحويل البنكي.';
$_MODULE['<{ps_wirepayment}prestashop>infos_' . md5('If the client chooses to pay by bank wire, the order status will change to \'Waiting for Payment\'.')] = 'إذا اختار العميل الدفع بالتحويل البنكي، ستتغير حالة الطلب إلى \'في انتظار الدفع\'.';
$_MODULE['<{ps_wirepayment}prestashop>infos_' . md5('That said, you must manually confirm the order upon receiving the bank wire.')] = 'ومع ذلك، يجب عليك تأكيد الطلب يدوياً عند استلام التحويل البنكي.';

// ps_wirepayment_intro.tpl
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_intro_' . md5('Please transfer the invoice amount to our bank account. You will receive our order confirmation by email containing bank details and order number.')] = 'يرجى تحويل مبلغ الفاتورة إلى حسابنا البنكي. ستتلقى تأكيد الطلب عبر البريد الإلكتروني يتضمن تفاصيل الحساب البنكي ورقم الطلب.';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_intro_' . md5('Goods will be reserved %s days for you and we\'ll process the order immediately after receiving the payment.')] = 'سيتم حجز البضائع لمدة %s أيام وسنقوم بمعالجة الطلب فور استلام الدفع.';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_intro_' . md5('Goods will be reserved %s day for you and we\'ll process the order immediately after receiving the payment.')] = 'سيتم حجز البضائع لمدة %s يوم وسنقوم بمعالجة الطلب فور استلام الدفع.';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_intro_' . md5('More information')] = 'مزيد من المعلومات';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_intro_' . md5('Bankwire')] = 'تحويل بنكي';
$_MODULE['<{ps_wirepayment}prestashop>ps_wirepayment_intro_' . md5('Payment is made by transfer of the invoice amount to the following account:')] = 'يتم الدفع عن طريق تحويل مبلغ الفاتورة إلى الحساب التالي:';

// payment_return.tpl
$_MODULE['<{ps_wirepayment}prestashop>payment_return_' . md5('Your order on %s is complete.')] = 'طلبك على %s مكتمل.';
$_MODULE['<{ps_wirepayment}prestashop>payment_return_' . md5('Please send us a bank wire with:')] = 'يرجى إرسال تحويل بنكي مع:';
$_MODULE['<{ps_wirepayment}prestashop>payment_return_' . md5('Please specify your order reference %s in the bankwire description.')] = 'يرجى تحديد مرجع طلبك %s في وصف التحويل البنكي.';
$_MODULE['<{ps_wirepayment}prestashop>payment_return_' . md5('We\'ve also sent you this information by e-mail.')] = 'لقد أرسلنا لك هذه المعلومات أيضاً عبر البريد الإلكتروني.';
$_MODULE['<{ps_wirepayment}prestashop>payment_return_' . md5('Your order will be sent as soon as we receive payment.')] = 'سيتم شحن طلبك فور استلامنا للدفع.';
$_MODULE['<{ps_wirepayment}prestashop>payment_return_' . md5('If you have questions, comments or concerns, please contact our [1]expert customer support team[/1].')] = 'إذا كانت لديك أسئلة أو تعليقات أو استفسارات، يرجى الاتصال بـ[1]فريق دعم العملاء[/1].';

// payment.tpl
$_MODULE['<{ps_wirepayment}prestashop>payment_' . md5('Pay by bank wire')] = 'الدفع بتحويل بنكي';
$_MODULE['<{ps_wirepayment}prestashop>payment_' . md5('(order processing will be longer)')] = '(ستكون معالجة الطلب أطول)';

// _partials/payment_infos.tpl
$_MODULE['<{ps_wirepayment}prestashop>payment_infos_' . md5('Amount')] = 'المبلغ';
$_MODULE['<{ps_wirepayment}prestashop>payment_infos_' . md5('Name of account owner')] = 'اسم صاحب الحساب';
$_MODULE['<{ps_wirepayment}prestashop>payment_infos_' . md5('Please include these details')] = 'يرجى تضمين هذه التفاصيل';
$_MODULE['<{ps_wirepayment}prestashop>payment_infos_' . md5('Bank name')] = 'اسم البنك';

// controllers/front/validation.php
$_MODULE['<{ps_wirepayment}prestashop>validation_' . md5('This payment method is not available.')] = 'طريقة الدفع هذه غير متوفرة.';
