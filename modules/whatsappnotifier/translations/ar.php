<?php

global $_MODULE;
$_MODULE = [];

// Module info
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_2f259eca6c69a001701552ce8c55bc6e'] = 'واتساب لإشعارات الطلبات';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_d2d0c9f72c27df8c8b37bbd8641cc05b'] = 'إرسال إشعارات واتساب للعملاء عند تغيير حالة الطلب.';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_876f23178c29dc2552c0b48bf23cd9bd'] = 'هل أنت متأكد من رغبتك في إلغاء تثبيت هذا الموديول؟';

// Configuration page
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_f4f70727dc34561dfde1a3c529b6205c'] = 'الإعدادات';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_c9cc8cce247e49bae79f15173ce97354'] = 'حفظ';

// Global Settings
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_8b7ccad4347c4ceeef7a82d52c70b9c3'] = 'الإعدادات العامة لواتساب';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_3c6e0b8a9c15224a8228b9a98ca1531d'] = 'نعم';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_7fa3b767c460b54a2be4d49030b349c7'] = 'لا';

// Enable WhatsApp
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_e8b7e61e6f6a6e2e7b4c8f5e4f3c2b1a'] = 'تفعيل إشعارات واتساب';

// Provider
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6'] = 'مزود خدمة واتساب';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6e7'] = 'Wasender API';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_c3d4e5f6a7b8c9d0e1f2a3b4c5d6e7f8'] = 'مزود HTTP عام';

// Replace Email
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_d4e5f6a7b8c9d0e1f2a3b4c5d6e7f8a9'] = 'استبدال إشعارات البريد الإلكتروني';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_e5f6a7b8c9d0e1f2a3b4c5d6e7f8a9b0'] = 'إذا تم التفعيل، سيتم تعطيل إشعارات البريد الإلكتروني. إذا تم التعطيل، سيتم إرسال كل من واتساب والبريد الإلكتروني.';

// Default Template
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_f6a7b8c9d0e1f2a3b4c5d6e7f8a9b0c1'] = 'قالب الرسالة الافتراضي';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_a7b8c9d0e1f2a3b4c5d6e7f8a9b0c1d2'] = 'المتغيرات المتاحة: {customer_name}, {order_reference}, {order_id}, {order_status}, {customer_phone}';

// Wasender Settings
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_b8c9d0e1f2a3b4c5d6e7f8a9b0c1d2e3'] = 'رابط API لـ Wasender';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_c9d0e1f2a3b4c5d6e7f8a9b0c1d2e3f4'] = 'رمز Wasender';

// Generic Settings
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_d0e1f2a3b4c5d6e7f8a9b0c1d2e3f4a5'] = 'رابط API العام';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_e1f2a3b4c5d6e7f8a9b0c1d2e3f4a5b6'] = 'رؤوس API العامة (JSON)';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_f2a3b4c5d6e7f8a9b0c1d2e3f4a5b6c7'] = 'مثال: {"Authorization": "Bearer token", "Content-Type": "application/json"}';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_a3b4c5d6e7f8a9b0c1d2e3f4a5b6c7d8'] = 'تعيين البيانات العامة (JSON)';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_b4c5d6e7f8a9b0c1d2e3f4a5b6c7d8e9'] = 'مثال: {"to": "{phone}", "body": "{message}"}';

// Order State Templates
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_c5d6e7f8a9b0c1d2e3f4a5b6c7d8e9f0'] = 'قوالب الرسائل حسب حالة الطلب';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_d6e7f8a9b0c1d2e3f4a5b6c7d8e9f0a1'] = 'تكوين قوالب رسائل واتساب لكل حالة طلب. إذا لم يتم تحديد قالب، سيتم استخدام القالب الافتراضي.';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_e7f8a9b0c1d2e3f4a5b6c7d8e9f0a1b2'] = 'حالة الطلب';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_f8a9b0c1d2e3f4a5b6c7d8e9f0a1b2c3'] = 'مفعل';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_a9b0c1d2e3f4a5b6c7d8e9f0a1b2c3d4'] = 'قالب الرسالة';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_b0c1d2e3f4a5b6c7d8e9f0a1b2c3d4e5'] = 'إجراء';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_c1d2e3f4a5b6c7d8e9f0a1b2c3d4e5f6'] = 'استخدام القالب الافتراضي إذا كان فارغاً';

// Messages
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_d2e3f4a5b6c7d8e9f0a1b2c3d4e5f6a7'] = 'تم تحديث الإعدادات بنجاح';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_e3f4a5b6c7d8e9f0a1b2c3d4e5f6a7b8'] = 'رابط API Wasender غير صالح';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_f4a5b6c7d8e9f0a1b2c3d4e5f6a7b8c9'] = 'رابط API العام غير صالح';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_a5b6c7d8e9f0a1b2c3d4e5f6a7b8c9d0'] = 'تم حفظ قالب حالة الطلب بنجاح';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_b6c7d8e9f0a1b2c3d4e5f6a7b8c9d0e1'] = 'خطأ في حفظ القالب: ';

// Template variables description
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_c7d8e9f0a1b2c3d4e5f6a7b8c9d0e1f2'] = 'المتغيرات المتاحة:';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_d8e9f0a1b2c3d4e5f6a7b8c9d0e1f2a3'] = '{customer_name} - الاسم الكامل للعميل';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_e9f0a1b2c3d4e5f6a7b8c9d0e1f2a3b4'] = '{customer_firstname} - الاسم الأول للعميل';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_f0a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5'] = '{customer_lastname} - اللقب للعميل';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6'] = '{customer_phone} - رقم هاتف العميل';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6e7'] = '{order_reference} - مرجع الطلب';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_c3d4e5f6a7b8c9d0e1f2a3b4c5d6e7f8'] = '{order_id} - معرف الطلب';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_d4e5f6a7b8c9d0e1f2a3b4c5d6e7f8a9'] = '{order_status} - حالة الطلب الحالية';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_e5f6a7b8c9d0e1f2a3b4c5d6e7f8a9b0'] = '{order_total} - إجمالي الطلب مع العملة';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_f6a7b8c9d0e1f2a3b4c5d6e7f8a9b0c1'] = '{order_date} - تاريخ الطلب';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_a7b8c9d0e1f2a3b4c5d6e7f8a9b0c1d2'] = '{shop_name} - اسم المتجر';

// Additional messages
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_1'] = 'التكوين';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_2'] = 'الإعدادات العامة';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_3'] = 'القوالب حسب الحالة';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_4'] = 'التوثيق';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_5'] = 'الدعم';
