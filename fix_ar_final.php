<?php
/**
 * Fix remaining untranslated Arabic translations in ETS Marketplace module
 * Reads /tmp/remaining_keys.txt and applies Arabic translations
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

$arFile = '/home/u811419378/domains/twiza.shop/public_html/modules/ets_marketplace/translations/ar.php';
$copyTo = '/home/u811419378/domains/twiza.shop/public_html/modules/ets_marketplace/ets_marketplace/translations/ar.php';
$keysFile = '/tmp/remaining_keys.txt';

// Build translation map: line_number => arabic_translation
$translations = [];

// Read remaining keys
$lines = file($keysFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
foreach ($lines as $line) {
    $parts = explode('|', $line, 3);
    if (count($parts) < 3) continue;
    $lineNum = (int)$parts[0];
    $key = $parts[1];
    $value = $parts[2];
    $translations[$lineNum] = getArabicTranslation($value, $key);
}

echo "Loaded " . count($translations) . " translations to apply.\n";

// Read original file
$arLines = file($arFile);
$totalLines = count($arLines);
echo "Original file has $totalLines lines.\n";

$changed = 0;
foreach ($translations as $lineNum => $arabicText) {
    $idx = $lineNum - 1; // 0-based index
    if (!isset($arLines[$idx])) {
        echo "WARNING: Line $lineNum not found in file.\n";
        continue;
    }

    $originalLine = $arLines[$idx];

    // Extract the key part and replace value
    if (preg_match("/^(\\\$_MODULE\['[^']+'\]\s*=\s*')(.*)(';\s*)$/", $originalLine, $m)) {
        $newLine = $m[1] . $arabicText . $m[3];
        if ($newLine !== $originalLine) {
            $arLines[$idx] = $newLine;
            $changed++;
        }
    } else {
        echo "WARNING: Could not parse line $lineNum: " . trim($originalLine) . "\n";
    }
}

echo "Changed $changed lines.\n";

// Write file
$result = file_put_contents($arFile, implode('', $arLines));
if ($result === false) {
    echo "ERROR: Failed to write $arFile\n";
    exit(1);
}
echo "Written to $arFile ($result bytes)\n";

// Copy to secondary location
$copyDir = dirname($copyTo);
if (!is_dir($copyDir)) {
    mkdir($copyDir, 0755, true);
    echo "Created directory $copyDir\n";
}
$result2 = copy($arFile, $copyTo);
echo "Copied to $copyTo: " . ($result2 ? "SUCCESS" : "FAILED") . "\n";

echo "\nDone! Fixed $changed translations.\n";

// ============================================================
// Translation function
// ============================================================
function getArabicTranslation($value, $key) {
    // Comprehensive mapping of exact values to Arabic translations
    $exactMap = [
        // ---- ets_mp_defines ----
        'Google reCAPTCHA v3 (قديم)' => 'Google reCAPTCHA v3 (قديم)',
        'reCAPTCHA Enterprise - حسب النقاط' => 'reCAPTCHA Enterprise - حسب النقاط',
        'Autoriser le vendeur à créer ses propres caractéristiques de produit' => 'السماح للبائع بإنشاء خصائص المنتج الخاصة به',
        'Accepted formats: jpg, png, gif, jpeg. Limit: %sMb' => 'الصيغ المقبولة: jpg, png, gif, jpeg. الحد: %sMb',
        'Envoyer un e-mail lorsque le compte du vendeur va expirer avant' => 'إرسال بريد إلكتروني عندما يوشك حساب البائع على الانتهاء قبل',
        'API key (Google Cloud) - score-based' => 'API key (Google Cloud) - حسب النقاط',
        'API key' => 'مفتاح API',
        'La commission sera créée avec le statut "Approuvé" si le statut de la commande est' => 'سيتم إنشاء العمولة بحالة "موافق عليها" إذا كانت حالة الطلب هي',
        'Demandez au vendeur de soumettre une facture lorsqu\\\'il retire le solde de sa commission.' => 'اطلب من البائع تقديم فاتورة عند سحب رصيد عمولته.',
        'Lorsque le groupe de boutiques est mis à niveau' => 'عند ترقية مجموعة المتاجر',
        'Project ID' => 'معرف المشروع',
        'Sélectionnez les groupes de clients qui peuvent rejoindre la place de marché et devenir vendeur' => 'حدد مجموعات العملاء الذين يمكنهم الانضمام إلى السوق وأن يصبحوا بائعين',
        'Le montant maximum du solde de la commission que les vendeurs peuvent convertir en code de bon (à chaque fois qu\\\'ils le font). Laissez vide pour permettre aux vendeurs de convertir n\\\'importe quel montant de solde de commission en code de bon d\\\'achat.' => 'الحد الأقصى لرصيد العمولة الذي يمكن للبائعين تحويله إلى رمز قسيمة (في كل مرة). اتركه فارغاً للسماح للبائعين بتحويل أي مبلغ من رصيد العمولة إلى رمز قسيمة شراء.',
        'Key ID (Site key)' => 'معرف المفتاح (مفتاح الموقع)',
        'Activez le marché et permettez aux clients de devenir des vendeurs de votre site Web. Ils peuvent télécharger leurs produits pour les vendre sur votre site Web et obtenir une commission' => 'قم بتفعيل السوق والسماح للعملاء بأن يصبحوا بائعين على موقعك. يمكنهم رفع منتجاتهم لبيعها على موقعك والحصول على عمولة',
        'Les messages de notification ("Nouvelle commission créée", "Commission validée", "Nouvelle demande de retrait", etc.) seront envoyés à ces adresses e-mail. Entrez les adresses e-mail séparées par une virgule (",") si vous souhaitez envoyer des notifications à plus d\\\'une adresse.' => 'سيتم إرسال رسائل الإشعارات ("عمولة جديدة تم إنشاؤها"، "عمولة تم التحقق منها"، "طلب سحب جديد"، إلخ) إلى عناوين البريد الإلكتروني هذه. أدخل عناوين البريد الإلكتروني مفصولة بفاصلة ("،") إذا كنت ترغب في إرسال إشعارات لأكثر من عنوان.',
        'Autoriser le vendeur à utiliser les attributs globaux du magasin' => 'السماح للبائع باستخدام الخصائص العامة للمتجر',
        'Adresses e-mail pour recevoir des notifications' => 'عناوين البريد الإلكتروني لتلقي الإشعارات',
        'Home الصفحة' => 'الصفحة الرئيسية',
        'Message lorsque le vendeur crée la boutique (sans frais)' => 'الرسالة عند إنشاء البائع للمتجر (بدون رسوم)',
        'Autoriser les vendeurs à fermer temporairement leur boutique. Tous les produits en mode vacances seront désactivés et ne pourront pas être activés tant que la boutique du vendeur ne sera pas de nouveau en ligne.' => 'السماح للبائعين بإغلاق متجرهم مؤقتاً. جميع المنتجات في وضع الإجازة سيتم تعطيلها ولا يمكن تفعيلها حتى يعود متجر البائع للعمل مرة أخرى.',
        'Vous pouvez personnaliser le taux de commission pour chaque magasin vendeur ou groupe de magasins. Cliquez sur' => 'يمكنك تخصيص نسبة العمولة لكل متجر بائع أو مجموعة متاجر. انقر على',
        'Permettre aux vendeurs de payer leur commande en utilisant le solde de la commission' => 'السماح للبائعين بدفع طلباتهم باستخدام رصيد العمولة',
        'Ne validez la commission que si la commande a été modifiée aux statuts ci-dessus pour' => 'لا تصادق على العمولة إلا إذا تم تغيير الطلب إلى الحالات أعلاه لمدة',
        'Produit dupliqué avec succès.' => 'تم تكرار المنتج بنجاح.',
        'Autoriser le vendeur à créer un produit avec des combinaisons' => 'السماح للبائع بإنشاء منتج بتوليفات',
        'Lorsque le retrait du vendeur est approuvé ou refusé' => 'عند الموافقة على سحب البائع أو رفضه',
        'Lorsque les vendeurs soumettent une demande pour rejoindre le marché' => 'عند تقديم البائعين طلباً للانضمام إلى السوق',
        'When العمولة is تم إنشاؤه for البائع' => 'عند إنشاء عمولة للبائع',
        'When البائع تحديث المنتج' => 'عند تحديث البائع للمنتج',
        'Message lorsque le vendeur crée la boutique (Frais requis)' => 'الرسالة عند إنشاء البائع للمتجر (رسوم مطلوبة)',
        'Out of المخزون behavior' => 'سلوك نفاد المخزون',
        'Autoriser les vendeurs à générer leur code de bon d\\\'achat ?' => 'السماح للبائعين بإنشاء رمز قسيمة الشراء الخاصة بهم؟',
        'Solde de commission maximum pouvant être converti en bon d\\\'achat (à chaque fois)' => 'الحد الأقصى لرصيد العمولة الذي يمكن تحويله إلى قسيمة شراء (في كل مرة)',
        'Le produit téléchargé est invisible jusqu\\\'à ce qu\\\'il soit approuvé par l\\\'administrateur' => 'المنتج المرفوع غير مرئي حتى تتم الموافقة عليه من قبل المسؤول',
        'Secret key' => 'المفتاح السري',
        'When جديد المنتج is تم الرفع by البائع' => 'عند رفع منتج جديد من قبل البائع',
        'Exclure les taxes avant de calculer la commission' => 'استبعاد الضرائب قبل حساب العمولة',
        'Compte PayPal : example@paypal_email' => 'حساب PayPal : example@paypal_email',
        'Ils peuvent utiliser ce bon lors de la validation de leur commande' => 'يمكنهم استخدام هذه القسيمة عند تأكيد طلبهم',
        'Exiger que les clients soumettent une demande' => 'مطالبة العملاء بتقديم طلب',
        'La commission sera créée avec le statut "En attente" si le statut de la commande est' => 'سيتم إنشاء العمولة بحالة "معلقة" إذا كانت حالة الطلب هي',
        'Entrez votre compte PayPal ou votre compte bancaire ici pour obtenir les frais d\\\'inscription. Balise disponible : [highlight] [shop_id] [end_highlight] , [highlight] [shop_name] [end_highlight] , [highlight] [seller_name] [end_highlight] , [highlight] [seller_email] [end_highlight]' => 'أدخل حساب PayPal أو حسابك البنكي هنا للحصول على رسوم التسجيل. العلامات المتاحة: [highlight] [shop_id] [end_highlight] , [highlight] [shop_name] [end_highlight] , [highlight] [seller_name] [end_highlight] , [highlight] [seller_email] [end_highlight]',
        'Quand envoyer un email ?' => 'متى يتم إرسال البريد الإلكتروني؟',
        'Balises disponibles : [highlight] [application_declined_reason] [end_highlight]' => 'العلامات المتاحة: [highlight] [application_declined_reason] [end_highlight]',
        'Délai de livraison des produits en rupture de stock avec les commandes autorisées' => 'مدة توصيل المنتجات غير المتوفرة مع الطلبات المسموح بها',
        'Autoriser le vendeur à utiliser les marques mondiales du magasin (fabricants)' => 'السماح للبائع باستخدام العلامات التجارية العالمية للمتجر (المصنعين)',
        'Défilement infini dans la page de la boutique' => 'التمرير اللانهائي في صفحة المتجر',
        'Vous (administrateur) devrez approuver manuellement les demandes d\\\'adhésion au marché' => 'ستحتاج (كمسؤول) إلى الموافقة يدوياً على طلبات الانضمام إلى السوق',
        'Le solde du vendeur doit dépasser cette valeur pour permettre aux vendeurs de se retirer. Laissez vide pour permettre au vendeur d\\\'utiliser le solde de la commission sans cette limite' => 'يجب أن يتجاوز رصيد البائع هذه القيمة للسماح للبائعين بالسحب. اتركه فارغاً للسماح للبائع باستخدام رصيد العمولة بدون هذا الحد',

        // form_payment_method
        'Créer une nouvelle méthode de retrait' => 'إنشاء طريقة سحب جديدة',
        'Fee (fixed amount)' => 'الرسوم (مبلغ ثابت)',
        'Fee (percentage)' => 'الرسوم (نسبة مئوية)',
        'Accepted formats: jpg, png, gif. Limit' => 'الصيغ المقبولة: jpg, png, gif. الحد',
        'Method الحقل النوع' => 'نوع حقل الطريقة',
        'Montant fixe à chaque demande de retrait' => 'مبلغ ثابت لكل طلب سحب',

        // header
        'Bien envoyé' => 'تم الإرسال بنجاح',
        'Confirmez-vous que vous avez effectué le paiement?' => 'هل تؤكد أنك قمت بالدفع؟',

        // images
        'JPG, GIF or PNG format.' => 'صيغة JPG أو GIF أو PNG.',
        'Taille recommandée 800 x 800 px pour le thème par défaut.' => 'الحجم الموصى به 800 × 800 بكسل للقالب الافتراضي.',

        // import
        'ID المجموعة of محدد السعر in الصف' => 'معرف المجموعة لسعر محدد في الصف',
        'ID العملة of محدد السعر in الصف' => 'معرف العملة لسعر محدد في الصف',
        'Short الوصف in الصف' => 'الوصف المختصر في الصف',
        'You do not have صلاحية to إضافة a جديد المنتج You are مسموح to إضافة %d المنتجات الحد الأقصى' => 'ليس لديك صلاحية لإضافة منتج جديد. يُسمح لك بإضافة %d منتجات كحد أقصى',
        'Taxe de réduction du prix spécifique de la combinaison en rangée' => 'ضريبة تخفيض السعر المحدد للتوليفة في الصف',
        'Affichez vos données' => 'عرض بياناتك',
        'ID المجموعة of محدد السعر of combination in الصف' => 'معرف المجموعة لسعر محدد للتوليفة في الصف',
        'Some duplicated data columns are existing' => 'توجد بعض أعمدة البيانات المكررة',
        'Type de réduction du prix spécifique de la combinaison en rangée' => 'نوع تخفيض السعر المحدد للتوليفة في الصف',
        'ID العميل of محدد السعر in الصف' => 'معرف العميل لسعر محدد في الصف',
        'Reduction الضريبة of محدد السعر in الصف' => 'ضريبة التخفيض لسعر محدد في الصف',
        'To of محدد السعر in الصف' => 'إلى لسعر محدد في الصف',
        'Reduction of محدد السعر in الصف' => 'التخفيض لسعر محدد في الصف',
        'Reduction النوع of محدد السعر in الصف' => 'نوع التخفيض لسعر محدد في الصف',
        'ID البلد of محدد السعر of combination in الصف' => 'معرف البلد لسعر محدد للتوليفة في الصف',
        'Le nombre de produits importés dépasse la quantité autorisée. Vous pouvez ajouter %d produits maximum' => 'عدد المنتجات المستوردة يتجاوز الكمية المسموح بها. يمكنك إضافة %d منتجات كحد أقصى',
        'Combination in الصف' => 'التوليفة في الصف',
        'Réduction du prix spécifique de combinaison en rangée' => 'تخفيض السعر المحدد للتوليفة في الصف',
        'ID العملة of محدد السعر of combination in الصف' => 'معرف العملة لسعر محدد للتوليفة في الصف',
        'From of محدد السعر in الصف' => 'من لسعر محدد في الصف',
        'ID العميل of محدد السعر of combination in الصف' => 'معرف العميل لسعر محدد للتوليفة في الصف',
        'ID البلد of محدد السعر in الصف' => 'معرف البلد لسعر محدد في الصف',
        'is صالح' => 'صالح',
        'Rewrite رابط in الصف' => 'إعادة كتابة الرابط في الصف',
        'Veuillez faire correspondre chaque colonne de votre fichier CSV source à l\\\'une des colonnes de destination.' => 'يرجى مطابقة كل عمود من ملف CSV المصدر مع أحد أعمدة الوجهة.',
        'To of محدد السعر of combination in الصف' => 'إلى لسعر محدد للتوليفة في الصف',
        'From الكمية of محدد السعر in الصف' => 'من الكمية لسعر محدد في الصف',

        // import_upload
        'Téléchargez le fichier .csv de vos produits en suivant le format de l\\\'exemple de fichier:' => 'قم بتحميل ملف .csv لمنتجاتك باتباع تنسيق ملف المثال:',

        // limit
        'Items per الصفحة' => 'العناصر لكل صفحة',

        // list_combinations
        'Ce type de code produit est spécifique à l\\\'Europe et au Japon, mais est largement utilisé à l\\\'échelle internationale. Il s\\\'agit d\\\'un surensemble du code UPC: tous les produits marqués d\\\'un EAN seront acceptés en Amérique du Nord.' => 'هذا النوع من رمز المنتج خاص بأوروبا واليابان، لكنه يُستخدم على نطاق واسع دولياً. وهو مجموعة شاملة لرمز UPC: جميع المنتجات التي تحمل رمز EAN ستُقبل في أمريكا الشمالية.',
        'Cette combinaison a-t-elle un prix unitaire différent?' => 'هل لهذه التوليفة سعر وحدة مختلف؟',
        'Cette combinaison a-t-elle un prix différent? Est-il moins cher ou plus cher que le prix de détail par défaut?' => 'هل لهذه التوليفة سعر مختلف؟ هل هو أرخص أم أغلى من سعر التجزئة الافتراضي؟',
        'Min. الكمية for sale' => 'الحد الأدنى للكمية للبيع',
        'Impact sur le prix unitaire (HT)' => 'التأثير على سعر الوحدة (بدون ضريبة)',
        'Sélectionnez des images de cette combinaison:' => 'حدد صور هذه التوليفة:',
        'ISBN code' => 'رمز ISBN',
        'Le prix de vente final (HT) sera' => 'سعر البيع النهائي (بدون ضريبة) سيكون',
        'L\\\'e-mail sera envoyé à tous les utilisateurs qui ont le droit d\\\'exécuter la page de Stock.' => 'سيتم إرسال البريد الإلكتروني إلى جميع المستخدمين الذين لديهم صلاحية الوصول إلى صفحة المخزون.',
        'Set as افتراضي combination' => 'تعيين كتوليفة افتراضية',
        'La quantité minimale requise pour acheter ce produit (définie sur 1 pour désactiver cette caractéristique). Par exemple: s\\\'il est défini sur 3, les clients ne pourront acheter le produit que s\\\'ils en prennent au moins 3 en quantité.' => 'الحد الأدنى للكمية المطلوبة لشراء هذا المنتج (اضبطه على 1 لتعطيل هذه الميزة). مثال: إذا تم ضبطه على 3، لن يتمكن العملاء من شراء المنتج إلا إذا أخذوا 3 على الأقل.',
        'Final السعر' => 'السعر النهائي',

        // list_helper
        'Voulez-vous annuler cette commission?' => 'هل تريد إلغاء هذه العمولة؟',
        'Voulez-vous annuler cette facture?' => 'هل تريد إلغاء هذه الفاتورة؟',
        'Voulez-vous annuler la commission?' => 'هل تريد إلغاء العمولة؟',
        'Voulez-vous approuver la commission?' => 'هل تريد الموافقة على العمولة؟',
        'Do you want to حذف الكل العمولات in المتجر' => 'هل تريد حذف جميع العمولات في المتجر',
        'Assign المنتج' => 'تعيين المنتج',
        'Do you want to حذف الكل المنتجات in المتجر' => 'هل تريد حذف جميع المنتجات في المتجر',
        'Voulez-vous supprimer les éléments sélectionnés ?' => 'هل تريد حذف العناصر المحددة؟',
        'Set as مدفوع' => 'تعيين كمدفوع',
        'Voulez-vous refuser et déduire la commission ce retrait?' => 'هل تريد رفض وخصم عمولة هذا السحب؟',
        'Voulez-vous supprimer cette boutique et toutes les données ?' => 'هل تريد حذف هذا المتجر وجميع البيانات؟',
        'Voulez-vous supprimer ce produit ?' => 'هل تريد حذف هذا المنتج؟',
        'Voulez-vous envoyer des e-mails sélectionnés ?' => 'هل تريد إرسال رسائل البريد الإلكتروني المحددة؟',
        'Send emails' => 'إرسال رسائل البريد الإلكتروني',
        'Voulez-vous annuler cette facturation?' => 'هل تريد إلغاء هذه الفاتورة؟',
        'Voulez-vous payer cette facture? Veuillez vous assurer que ce vendeur vous a déjà envoyé les frais' => 'هل تريد دفع هذه الفاتورة؟ يرجى التأكد من أن هذا البائع قد أرسل لك الرسوم بالفعل',
        'Voulez-vous approuver ce retrait?' => 'هل تريد الموافقة على هذا السحب؟',
        'Voulez-vous supprimer cette boutique ?' => 'هل تريد حذف هذا المتجر؟',
        'Successful تحديث' => 'تم التحديث بنجاح',
        'Not متاح for الطلب' => 'غير متاح للطلب',
        'Voulez-vous déduire cette commission?' => 'هل تريد خصم هذه العمولة؟',
        'Assign المنتجات' => 'تعيين المنتجات',
        'Send البريد الإلكتروني' => 'إرسال البريد الإلكتروني',
        'Voulez-vous rembourser cette commission?' => 'هل تريد استرداد هذه العمولة؟',

        // manager
        'Gestionnaire mis à jour avec succès' => 'تم تحديث المدير بنجاح',
        'Vous pouvez inviter d\\\'autres personnes à devenir responsables de magasin et leur attribuer des privilèges de gestion.' => 'يمكنك دعوة أشخاص آخرين ليصبحوا مديري متجر وتعيين صلاحيات الإدارة لهم.',
        'Accepted' => 'مقبول',
        'Il existe déjà un compte vendeur avec l\\\'adresse e-mail saisie' => 'يوجد بالفعل حساب بائع بعنوان البريد الإلكتروني المدخل',
        'Une erreur s\\\'est produite lors de la création du gestionnaire' => 'حدث خطأ أثناء إنشاء المدير',
        'Une erreur s\\\'est produite lors de l\\\'enregistrement du gestionnaire' => 'حدث خطأ أثناء حفظ المدير',
        'Il n\\\'y a pas de compte existant correspondant à l\\\'email saisi' => 'لا يوجد حساب مطابق للبريد الإلكتروني المدخل',
        'Cet utilisateur a reçu le rôle de responsable de boutique' => 'تم منح هذا المستخدم دور مدير المتجر',
        'Une erreur s\\\'est produite lors de la suppression du gestionnaire' => 'حدث خطأ أثناء حذف المدير',
        'Voulez-vous autoriser ce compte à supprimer le produit?' => 'هل تريد السماح لهذا الحساب بحذف المنتج؟',
        'Invitation to become store manager' => 'دعوة لتصبح مدير متجر',

        // map
        'Radius (km):' => 'نطاق البحث (كم):',
        'Your location:' => 'موقعك:',
        'Aucun boutique n\\\'a été trouvé. Veuillez essayer de sélectionner un rayon plus large.' => 'لم يتم العثور على أي متجر. يرجى محاولة تحديد نطاق أوسع.',
        'Adresse, code postal, ville, état ou pays' => 'العنوان، الرمز البريدي، المدينة، الولاية أو البلد',
        'Numerical الطلب' => 'ترتيب رقمي',
        'Entrez un emplacement (par exemple, code postal, adresse, ville ou pays) afin de trouver les boutiques les plus proches.' => 'أدخل موقعاً (مثل الرمز البريدي، العنوان، المدينة أو البلد) للعثور على أقرب المتاجر.',

        // messages
        'Last replied by:' => 'آخر رد من:',
        'Le message est trop volumineux. Il doit être compris entre 0 et 1600 caractères' => 'الرسالة كبيرة جداً. يجب أن تكون بين 0 و 1600 حرف',
        'Une erreur s\\\'est produite lors de l\\\'envoi d\\\'un e-mail au client.' => 'حدث خطأ أثناء إرسال بريد إلكتروني إلى العميل.',
        'Réf de commande' => 'مرجع الطلب',

        // myseller
        'Your application is waiting for approval' => 'طلبك في انتظار الموافقة',
        'Your البائع الحساب' => 'حساب البائع الخاص بك',

        // options
        'Ce type de code produit est propre à l\\\'Europe et au Japon, mais est utilisé dans le monde entier. C\\\'est une évolution du code UPC : tous les produits ayant un code EAN sont acceptés en Amérique du Nord.' => 'هذا النوع من رمز المنتج خاص بأوروبا واليابان، لكنه يُستخدم في جميع أنحاء العالم. وهو تطوير لرمز UPC: جميع المنتجات التي تحمل رمز EAN مقبولة في أمريكا الشمالية.',
        'Toutes les boutiques ne vendent pas que des produits neufs. Cette option vous permet d\\\'indiquer l\\\'état du produit, qui peut être demandé par certaines places de marché.' => 'ليست كل المتاجر تبيع منتجات جديدة فقط. يتيح لك هذا الخيار تحديد حالة المنتج، والتي قد تطلبها بعض الأسواق.',
        'Ce type de code produit est très utilisé aux États-Unis, au Canada, au Royaume-Uni, en Australie, en Nouvelle-Zélande et dans d\\\'autres pays.' => 'هذا النوع من رمز المنتج يُستخدم بكثرة في الولايات المتحدة وكندا والمملكة المتحدة وأستراليا ونيوزيلندا ودول أخرى.',
        'Le code ISBN est utilisé à travers le monde pour identifier les livres et leurs différentes éditions.' => 'يُستخدم رمز ISBN في جميع أنحاء العالم لتعريف الكتب وإصداراتها المختلفة.',
        'Les clients peuvent personnaliser le produit en renseignant un texte ou en fournissant une image de leur choix.' => 'يمكن للعملاء تخصيص المنتج عن طريق إدخال نص أو تقديم صورة من اختيارهم.',
        'Les balises permettent d\\\'aider vos clients à trouver vos produits via la barre de recherche.' => 'تساعد الكلمات المفتاحية عملاءك في العثور على منتجاتك عبر شريط البحث.',
        'Use a comma to create separate tags. E.g.: dress, cotton, party dresses.' => 'استخدم فاصلة لإنشاء كلمات مفتاحية منفصلة. مثال: فستان, قطن, فساتين سهرة.',
        'Attached الملفات' => 'الملفات المرفقة',
        'Il n\\\'y a pas de document joint.' => 'لا يوجد مستند مرفق.',
        'Ajoutez des fichiers que le client peut télécharger directement depuis la fiche produit (instructions, mode d\\\'emploi, recette, etc.).' => 'أضف ملفات يمكن للعميل تحميلها مباشرة من صفحة المنتج (تعليمات، دليل الاستخدام، وصفة، إلخ).',
        'Show السعر' => 'عرض السعر',

        // orders
        'Une erreur s\\\'est produite lors de la modification du statut de la commande ou nous n\\\'avons pas pu envoyer d\\\'e-mail au client.' => 'حدث خطأ أثناء تعديل حالة الطلب أو لم نتمكن من إرسال بريد إلكتروني إلى العميل.',
        'Une erreur s\\\'est produite lors de l\\\'envoi d\\\'un e-mail au client.' => 'حدث خطأ أثناء إرسال بريد إلكتروني إلى العميل.',
        'La commande a déjà reçu ce statut' => 'الطلب حصل بالفعل على هذه الحالة',
        'This المنتج is out of المخزون' => 'هذا المنتج غير متوفر في المخزون',
        'Une erreur s\\\'est produite lors de l\\\'enregistrement du transporteur de la commande' => 'حدث خطأ أثناء حفظ شركة شحن الطلب',
        'You do not have صلاحية to تعديل الطلب الحالة' => 'ليس لديك صلاحية لتعديل حالة الطلب',

        // pack
        'Ajoutez des produits à votre pack' => 'أضف منتجات إلى حزمتك',
        'Liste des produits pour ce pack' => 'قائمة المنتجات لهذه الحزمة',
        'REF:' => 'المرجع:',

        // payment
        'dans votre solde de commission qui peut être utilisé pour payer cette commande.' => 'في رصيد عمولتك الذي يمكن استخدامه لدفع هذا الطلب.',

        // payment_return
        'Pour toute question ou pour plus d\\\'informations, veuillez contacter notre' => 'لأي سؤال أو لمزيد من المعلومات، يرجى الاتصال بـ',
        'Votre commande sur %s est terminée.' => 'تم إتمام طلبك على %s.',
        'Vous avez choisi la méthode de paiement par commission.' => 'لقد اخترت طريقة الدفع بالعمولة.',
        'Votre commande vous sera envoyée très prochainement.' => 'سيتم إرسال طلبك إليك قريباً جداً.',

        // payment_withdraw
        'Nous sommes désolés! Cette méthode de paiement n\\\'est pas disponible, veuillez sélectionner une autre méthode' => 'نأسف! طريقة الدفع هذه غير متاحة، يرجى اختيار طريقة أخرى',
        'Additional معلومات' => 'معلومات إضافية',
        'Remarque : Les frais de retrait ont été calculés.' => 'ملاحظة: تم حساب رسوم السحب.',
        'Le retrait n\\\'est pas disponible. Vous devez avoir au moins' => 'السحب غير متاح. يجب أن يكون لديك على الأقل',
        'You will receive:' => 'ستتلقى:',
        'Max المبلغ' => 'الحد الأقصى للمبلغ',
        'Min المبلغ' => 'الحد الأدنى للمبلغ',
        'Temps de traitement estimé :' => 'وقت المعالجة المقدر:',
        'Le retrait n\\\'est pas disponible. Vous devez avoir un solde positif pour soumettre votre demande de retrait.' => 'السحب غير متاح. يجب أن يكون لديك رصيد إيجابي لتقديم طلب السحب.',
        'Veuillez remplir les champs ci-dessous avec les informations requises puis soumettre votre demande de retrait.' => 'يرجى ملء الحقول أدناه بالمعلومات المطلوبة ثم تقديم طلب السحب.',
        'Votre dernière demande de retrait est en attente de traitement. Veuillez attendre que la dernière demande soit traitée avant d\\\'en soumettre une nouvelle' => 'طلب السحب الأخير في انتظار المعالجة. يرجى الانتظار حتى تتم معالجة الطلب الأخير قبل تقديم طلب جديد',
        'Veuillez confirmer que vous souhaitez vous retirer' => 'يرجى تأكيد رغبتك في السحب',
        'dans votre "Solde disponible pour le retrait" afin de pouvoir soumettre votre demande de retrait' => 'في "رصيدك المتاح للسحب" لتتمكن من تقديم طلب السحب',

        // payments
        'Sort الطلب' => 'ترتيب الطلب',

        // pdf
        'Impossible de charger l\\\'objet facture de la commande' => 'تعذر تحميل كائن فاتورة الطلب',
        'The الطلب ID -- or the الطلب الفاتورة ID -- is missing.' => 'معرف الطلب -- أو معرف فاتورة الطلب -- مفقود.',
        'Impossible de charger l\\\'objet de la commande' => 'تعذر تحميل كائن الطلب',
        'La facture de la commande est introuvable dans votre base de données.' => 'فاتورة الطلب غير موجودة في قاعدة البيانات.',

        // price
        'Prix public unitaire (HT)' => 'سعر الوحدة للعامة (بدون ضريبة)',
        'Prix de revient (HT)' => 'سعر التكلفة (بدون ضريبة)',
        'Vous pouvez définir des prix spécifiques pour les clients appartenant à différents groupes, différents pays, etc.' => 'يمكنك تحديد أسعار خاصة للعملاء من مجموعات مختلفة، بلدان مختلفة، إلخ.',
        'Fixed السعر' => 'السعر الثابت',

        // product
        'Chaque code de réduction ne peut s\\\'appliquer qu\\\'à un seul produit' => 'كل رمز خصم يمكن تطبيقه على منتج واحد فقط',

        // product_bulk
        'Deletion in progress...' => 'جاري الحذف...',
        'Deactivation in progress...' => 'جاري التعطيل...',
        'Activating المنتجات' => 'جاري تفعيل المنتجات',
        'Ces produits seront définitivement supprimés. Veuillez confirmer.' => 'سيتم حذف هذه المنتجات نهائياً. يرجى التأكيد.',
        'Duplication in progress...' => 'جاري التكرار...',
        'Deactivating المنتجات' => 'جاري تعطيل المنتجات',
        'Deleting المنتجات' => 'جاري حذف المنتجات',
        'Duplicating المنتجات' => 'جاري تكرار المنتجات',

        // product_changed
        'Il n\\\'y a pas de nouveau changement.' => 'لا توجد تغييرات جديدة.',

        // product_detail
        'About المتجر' => 'حول المتجر',
        'Follower:' => 'متابع:',
        'Vous devez vous connecter pour signaler cette produit' => 'يجب عليك تسجيل الدخول للإبلاغ عن هذا المنتج',

        // products
        'Upc is too long. It should have 12 characters or less.' => 'رمز UPC طويل جداً. يجب أن يحتوي على 12 حرفاً أو أقل.',
        'Une erreur s\\\'est produite lors de la mise à jour du prix spécifique' => 'حدث خطأ أثناء تحديث السعر المحدد',
        'Summary is not صالح in' => 'الملخص غير صالح في',
        'Vous n\\\'êtes pas autorisé à activer ce produit #%d' => 'غير مصرح لك بتفعيل هذا المنتج #%d',
        'Attribut généré avec succès' => 'تم إنشاء الخاصية بنجاح',
        'ISBN is too long. It should have 32 characters or less.' => 'رمز ISBN طويل جداً. يجب أن يحتوي على 32 حرفاً أو أقل.',
        'Une erreur s\\\'est produite lors de la mise à jour de l\\\'état.' => 'حدث خطأ أثناء تحديث الحالة.',
        'Veuillez sélectionner au moins un attribut.' => 'يرجى تحديد خاصية واحدة على الأقل.',
        'Aucune valeur de réduction n\\\'a été soumise' => 'لم يتم تقديم أي قيمة خصم',
        'Removed attachment successfully' => 'تمت إزالة المرفق بنجاح',
        'Une erreur s\\\'est produite lors du téléchargement de la pièce jointe' => 'حدث خطأ أثناء تحميل المرفق',
        'L\\\'étiquette de personnalisation est requise' => 'تسمية التخصيص مطلوبة',
        'Le nom du produit n\\\'est pas valide dans' => 'اسم المنتج غير صالح في',
        'Une erreur s\\\'est produite lors de la mise à jour de l\\\'image' => 'حدث خطأ أثناء تحديث الصورة',
        'You do not have صلاحية to تعديل المنتج' => 'ليس لديك صلاحية لتعديل المنتج',
        'Vous n\\\'êtes pas autorisé à modifier le statut d\\\'achat désactivé' => 'غير مصرح لك بتعديل حالة الشراء المعطل',
        'Le produit de l\\\'article de pack #%s n\\\'est pas valide' => 'منتج عنصر الحزمة #%s غير صالح',
        'Position mise à jour avec succès' => 'تم تحديث الموضع بنجاح',
        'La quantité d\\\'article de pack #%s est requise' => 'كمية عنصر الحزمة #%s مطلوبة',
        'Une erreur s\\\'est produite lors de l\\\'enregistrement de la pièce jointe' => 'حدث خطأ أثناء حفظ المرفق',
        'Vous n\\\'êtes pas autorisé à désactiver ce produit #%d' => 'غير مصرح لك بتعطيل هذا المنتج #%d',
        'Prix spécifique ajouté avec succès' => 'تمت إضافة السعر المحدد بنجاح',
        'Cette image n\\\'a pas été acceptée comme image de couverture' => 'لم يتم قبول هذه الصورة كصورة غلاف',
        'La description est trop longue. Il doit contenir au moins 21844 caractères.' => 'الوصف طويل جداً. يجب ألا يتجاوز 21844 حرفاً.',
        'Une erreur s\\\'est produite lors de la copie de l\\\'image, le fichier n\\\'existe plus' => 'حدث خطأ أثناء نسخ الصورة، الملف لم يعد موجوداً',
        'Une erreur s\\\'est produite lors de la suppression du prix spécifique' => 'حدث خطأ أثناء حذف السعر المحدد',
        'Ean13 is too long. It should have 13 characters or less.' => 'رمز EAN13 طويل جداً. يجب أن يحتوي على 13 حرفاً أو أقل.',
        'Afficher la condition n\\\'est pas valide' => 'عرض الحالة غير صالح',
        'Vous n\\\'êtes pas autorisé à modifier ce produit #%d' => 'غير مصرح لك بتعديل هذا المنتج #%d',
        'characters مسموح' => 'أحرف مسموح بها',
        'A جديد المنتج has been تم الرفع' => 'تم رفع منتج جديد',
        'Impossible d\\\'initialiser ces paramètres. Une combinaison est manquante ou un objet ne peut pas être chargé.' => 'تعذر تهيئة هذه الإعدادات. توليفة مفقودة أو لا يمكن تحميل كائن.',
        'Legend is not صالح in' => 'التسمية غير صالحة في',
        'L\\\'étiquette de personnalisation n\\\'est pas valide' => 'تسمية التخصيص غير صالحة',
        'Votre boutique est en mode vacances. Tous vos produits ont été désactivés et ne peuvent pas être activés tant que votre boutique n\\\'est pas à nouveau en ligne' => 'متجرك في وضع الإجازة. تم تعطيل جميع منتجاتك ولا يمكن تفعيلها حتى يعود متجرك للعمل مرة أخرى',
        'Tags are not صالح' => 'الكلمات المفتاحية غير صالحة',
        'Une erreur s\\\'est produite lors de la suppression de l\\\'image' => 'حدث خطأ أثناء حذف الصورة',
        'Ce pack est vide. Vous devez ajouter au moins un article de produit.' => 'هذه الحزمة فارغة. يجب إضافة عنصر منتج واحد على الأقل.',
        'Remplissez une brève description du produit (affichée sur la page du produit et la liste des produits comme résumé pour les clients et les moteurs de recherche). Pour des informations détaillées, utilisez l\\\'onglet description.' => 'أدخل وصفاً موجزاً للمنتج (يُعرض في صفحة المنتج وقائمة المنتجات كملخص للعملاء ومحركات البحث). للمعلومات التفصيلية، استخدم علامة تبويب الوصف.',
        'La quantité de l\\\'article de pack #%s n\\\'est pas valide' => 'كمية عنصر الحزمة #%s غير صالحة',
        'Une erreur s\\\'est produite lors de la copie de l\\\'image, la largeur du fichier est de 0 px' => 'حدث خطأ أثناء نسخ الصورة، عرض الملف 0 بكسل',
        'There is a جديد المنتج تحديث' => 'يوجد تحديث منتج جديد',
        'You do not صلاحية تحديث this صورة' => 'ليس لديك صلاحية لتحديث هذه الصورة',
        'Le formulaire de téléchargement de photos s\\\'affiche lorsque le nouveau produit est ajouté avec succès' => 'يظهر نموذج تحميل الصور عند إضافة المنتج الجديد بنجاح',
        'Votre nouveau produit vient d\\\'être soumis avec succès. Il attend d\\\'être approuvé par l\\\'administrateur' => 'تم تقديم منتجك الجديد بنجاح. وهو في انتظار موافقة المسؤول',
        'Le méta description est trop long. Il doit contenir 512 caractères ou moins.' => 'الوصف التعريفي طويل جداً. يجب أن يحتوي على 512 حرفاً أو أقل.',
        'Base الإعدادات' => 'الإعدادات الأساسية',
        'Une erreur s\\\'est produite lors de la création du prix spécifique' => 'حدث خطأ أثناء إنشاء السعر المحدد',
        'La "réécriture du lien du produit" n\\\'est pas valide dans' => 'إعادة كتابة رابط المنتج غير صالحة في',
        'Combinaison si l\\\'élément de pack #%s n\\\'est pas valide' => 'التوليفة إذا كان عنصر الحزمة #%s غير صالح',
        'Un prix spécifique existe déjà pour ces paramètres.' => 'يوجد بالفعل سعر محدد لهذه المعايير.',
        'L\\\'identifiant de l\\\'article du pack de produits est requis' => 'معرف عنصر حزمة المنتج مطلوب',
        'Besoin d\\\'un attribut de combinaison par défaut' => 'مطلوب خاصية توليفة افتراضية',
        'Une erreur s\\\'est produite lors de la copie de cette image:' => 'حدث خطأ أثناء نسخ هذه الصورة:',
        'Le nom est trop long. Il doit contenir 128 caractères ou moins.' => 'الاسم طويل جداً. يجب أن يحتوي على 128 حرفاً أو أقل.',
        'Vous n\\\'avez pas l\\\'autorisation d\\\'accéder à ce produit' => 'ليس لديك صلاحية للوصول إلى هذا المنتج',
        'Le titre méta est trop long. Il doit contenir 128 caractères ou moins.' => 'العنوان التعريفي طويل جداً. يجب أن يحتوي على 128 حرفاً أو أقل.',
        'Une erreur s\\\'est produite lors de la tentative de création d\\\'un nouveau dossier' => 'حدث خطأ أثناء محاولة إنشاء مجلد جديد',
        'Summary is too long. It should have 800 characters or less.' => 'الملخص طويل جداً. يجب أن يحتوي على 800 حرف أو أقل.',
        'Une erreur s\\\'est produite lors de la copie de l\\\'image, vérifiez votre limite de mémoire.' => 'حدث خطأ أثناء نسخ الصورة، تحقق من حد الذاكرة.',
        'L\\\'élément de pack #%s n\\\'est pas valide' => 'عنصر الحزمة #%s غير صالح',
        'La "réécriture du lien du produit" est trop long. Il doit contenir 128 caractères ou moins.' => 'إعادة كتابة رابط المنتج طويلة جداً. يجب أن تحتوي على 128 حرفاً أو أقل.',
        'Une erreur s\\\'est produite lors de la création d\\\'une image supplémentaire' => 'حدث خطأ أثناء إنشاء صورة إضافية',
        'You do not have صلاحية to حذف المنتج' => 'ليس لديك صلاحية لحذف المنتج',
        'Soumis avec succès. Il attend d\\\'être approuvé par l\\\'administrateur' => 'تم التقديم بنجاح. في انتظار موافقة المسؤول',

        // products_seller_other
        'Mêmes produits d\\\'autres vendeurs ' => 'نفس المنتجات من بائعين آخرين',
        'Mêmes produits d\\\'autres vendeurs' => 'نفس المنتجات من بائعين آخرين',

        // profile
        'Choose a ملف' => 'اختر ملفاً',
        'Taille recommandée : 1170 x 170 px. Formats acceptés : jpg, png, gif. ' => 'الحجم الموصى به: 1170 × 170 بكسل. الصيغ المقبولة: jpg, png, gif.',
        'Taille recommandée : 250 x 250 px. Formats acceptés : jpg, png, gif. ' => 'الحجم الموصى به: 250 × 250 بكسل. الصيغ المقبولة: jpg, png, gif.',
        'Taille recommandée : 1170 x 170 px. Formats acceptés : jpg, png, gif.' => 'الحجم الموصى به: 1170 × 170 بكسل. الصيغ المقبولة: jpg, png, gif.',
        'Taille recommandée : 250 x 250 px. Formats acceptés : jpg, png, gif.' => 'الحجم الموصى به: 250 × 250 بكسل. الصيغ المقبولة: jpg, png, gif.',

        // quantities
        'Utiliser le comportement par défaut (Refuser les commandes)' => 'استخدام السلوك الافتراضي (رفض الطلبات)',
        'Allow الطلبات' => 'السماح بالطلبات',
        'Decrement pack only.' => 'إنقاص الحزمة فقط.',
        'Décrémenter les produits en pack uniquement.' => 'إنقاص منتجات الحزمة فقط.',
        'Nombre de téléchargements autorisés par client. Réglez sur 0 pour des téléchargements illimités.' => 'عدد التحميلات المسموح بها لكل عميل. اضبطه على 0 لتحميلات غير محدودة.',
        'Pack quantities' => 'كميات الحزمة',
        'Téléchargez un fichier depuis votre ordinateur (20M max.)' => 'حمّل ملفاً من جهاز الكمبيوتر الخاص بك (20 ميجا كحد أقصى)',
        'Decrement both.' => 'إنقاص كليهما.',
        'Ce produit a-t-il un fichier associé?' => 'هل يحتوي هذا المنتج على ملف مرتبط؟',
        'Défaut : Décrémenter uniquement le pack' => 'افتراضي: إنقاص الحزمة فقط',
        'The full filename with its extension (e.g. Book.pdf)' => 'اسم الملف الكامل مع الامتداد (مثال: Book.pdf)',
        'Comportement lorsque le produit est en rupture de stock' => 'السلوك عند نفاد المنتج من المخزون',
        'La quantité minimale requise pour acheter ce produit (définie sur 1 pour désactiver cette caractéristique). Par exemple: s\\\'il est défini sur 3, les clients ne pourront acheter le produit que s\\\'ils en prennent au moins 3 en quantité.' => 'الحد الأدنى للكمية المطلوبة لشراء هذا المنتج (اضبطه على 1 لتعطيل هذه الميزة). مثال: إذا تم ضبطه على 3، لن يتمكن العملاء من شراء المنتج إلا إذا أخذوا 3 على الأقل.',
        'S\\\'il est défini, le fichier ne sera pas téléchargeable après cette date. Laissez vide si vous ne souhaitez pas joindre de date d\\\'expiration.' => 'إذا تم تحديده، لن يكون الملف متاحاً للتحميل بعد هذا التاريخ. اتركه فارغاً إذا لم ترغب في إضافة تاريخ انتهاء.',
        'Deny الطلبات' => 'رفض الطلبات',

        // quick_view_order
        'Re-stock المنتجات' => 'إعادة تخزين المنتجات',
        'Prix produit(s), exclure le montant du bon de réduction :' => 'سعر المنتج(ات)، باستثناء مبلغ قسيمة الخصم:',
        'Prix produit(s), exclure le montant du bon de réduction:' => 'سعر المنتج(ات)، باستثناء مبلغ قسيمة الخصم:',
        'Generate a القسيمة' => 'إنشاء قسيمة',
        'Ce produit ne peut pas être retourné.' => 'لا يمكن إرجاع هذا المنتج.',
        'Télécharger le bon de livraison au format PDF' => 'تحميل إيصال التوصيل بصيغة PDF',
        'Include amount of initial bon de réduction :' => 'تضمين مبلغ قسيمة الخصم الأولية:',
        'Include amount of initial bon de réduction:' => 'تضمين مبلغ قسيمة الخصم الأولية:',
        'Cette commande a été partiellement payée par bon de réduction. Choisissez le montant que vous souhaitez rembourser :' => 'تم دفع هذا الطلب جزئياً بقسيمة خصم. اختر المبلغ الذي تريد استرداده:',
        'Cette commande a été partiellement payée par bon de réduction. Choisissez le montant que vous souhaitez rembourser:' => 'تم دفع هذا الطلب جزئياً بقسيمة خصم. اختر المبلغ الذي تريد استرداده:',
        'Return المنتجات' => 'إرجاع المنتجات',
        'Cette commande a été passée par un invité.' => 'تم تقديم هذا الطلب من قبل زائر.',
        'Rembourser les frais d\\\'expédition' => 'استرداد رسوم الشحن',
        'Refund المنتجات' => 'استرداد المنتجات',
        'Montant de votre choix :' => 'المبلغ الذي تختاره:',
        'Montant de votre choix:' => 'المبلغ الذي تختاره:',
        'Product(s) السعر' => 'سعر المنتج(ات)',
        'Exclure le montant du bon de réduction :' => 'استبعاد مبلغ قسيمة الخصم:',
        'Exclure le montant du bon de réduction:' => 'استبعاد مبلغ قسيمة الخصم:',
        'Imprimer cette commande' => 'طباعة هذا الطلب',
        'La quantité à annuler est supérieure à la quantité disponible.' => 'الكمية المراد إلغاؤها أكبر من الكمية المتاحة.',
        'Generate a credit slip' => 'إنشاء إيصال ائتمان',

        // ratings
        'Vous n\\\'avez pas la صلاحية d\\\'accéder à cette الصفحة' => 'ليس لديك صلاحية للوصول إلى هذه الصفحة',
        'Vous n\\\'êtes pas autorisé à approuver cet avis' => 'غير مصرح لك بالموافقة على هذا التقييم',
        'Vous n\\\'êtes pas autorisé à supprimer cet avis' => 'غير مصرح لك بحذف هذا التقييم',

        // registration
        'and will adhere to them unconditionally.' => 'وسألتزم بها دون قيد أو شرط.',
        'L\\\'e-mail est déjà utilisé, veuillez en choisir un autre' => 'البريد الإلكتروني مستخدم بالفعل، يرجى اختيار بريد آخر',
        'Votre application a ete soumise avec succes. Notre équipe examine la candidature et nous vous répondrons dans les plus brefs délais' => 'تم تقديم طلبك بنجاح. فريقنا يراجع الطلب وسنرد عليك في أقرب وقت ممكن',
        'Vous avez refusé l\\\'invitation à la gestion de la boutique. Que diriez-vous de vous inscrire à votre propre boutique?' => 'لقد رفضت دعوة إدارة المتجر. ما رأيك في التسجيل لمتجرك الخاص؟',
        'Full الاسم' => 'الاسم الكامل',
        'Terms of service' => 'شروط الخدمة',
        'Le mot de passe doit comporter entre %d et %d caractères' => 'يجب أن تتراوح كلمة المرور بين %d و %d حرفاً',
        'L\\\'email est déjà utilisé, veuillez en choisir un autre ou vous connecter' => 'البريد الإلكتروني مستخدم بالفعل، يرجى اختيار بريد آخر أو تسجيل الدخول',
        'Donnez-nous plus d\\\'informations sur vous et vos produits que vous allez vendre sur notre marketplace' => 'أعطنا المزيد من المعلومات عنك وعن المنتجات التي ستبيعها على سوقنا',
        'The الحد الأدنى score must be: %s' => 'يجب أن يكون الحد الأدنى للنقاط: %s',

        // related
        'Related المنتج' => 'المنتج ذو الصلة',

        // seller
        'Votre boutique est mise à jour' => 'تم تحديث متجرك',
        'Votre boutique a été désactivée' => 'تم تعطيل متجرك',
        'Votre boutique a été activée' => 'تم تفعيل متجرك',
        'A البائع has مؤكد الدفع' => 'قام البائع بتأكيد الدفع',
        'Votre boutique a été refusée' => 'تم رفض متجرك',
        'Votre boutique a expiré' => 'انتهت صلاحية متجرك',
        'Your متابَع المتاجر' => 'المتاجر التي تتابعها',

        // seller_info
        'Montant total des commissions retirées par ce vendeur, utilisées par ce vendeur pour payer ses commandes, converties en bons de réduction par ce vendeur et déduites par l\'administrateur de la marketplace' => 'إجمالي العمولات المسحوبة من هذا البائع، المستخدمة لدفع طلباته، المحولة إلى قسائم خصم والمخصومة من قبل مسؤول السوق',
        'Montant total des commissions retirées par ce vendeur, utilisées par ce vendeur pour payer ses commandes, converties en bons de réduction par ce vendeur et déduites par l\\\'administrateur de la marketplace' => 'إجمالي العمولات المسحوبة من هذا البائع، المستخدمة لدفع طلباته، المحولة إلى قسائم خصم والمخصومة من قبل مسؤول السوق',
        'Modify البائع الرصيد' => 'تعديل رصيد البائع',
        'Le montant de commissions restant après la conversion en bons de réduction, le retrait, le paiement des commandes ou la déduction de l\'administrateur' => 'مبلغ العمولات المتبقي بعد التحويل إلى قسائم خصم، السحب، دفع الطلبات أو خصم المسؤول',
        'Le montant de commissions restant après la conversion en bons de réduction, le retrait, le paiement des commandes ou la déduction de l\\\'administrateur' => 'مبلغ العمولات المتبقي بعد التحويل إلى قسائم خصم، السحب، دفع الطلبات أو خصم المسؤول',
        'Déduit par l\\\'administrateur' => 'مخصوم من قبل المسؤول',
        'Ajouté par l\\\'administrateur' => 'مضاف من قبل المسؤول',

        // seller_order
        'Info boutique' => 'معلومات المتجر',

        // seo
        'Pour avoir une description différente de celle de votre produit dans les pages de résultats de recherche, écrivez-la ici.' => 'للحصول على وصف مختلف عن وصف منتجك في صفحات نتائج البحث، اكتبه هنا.',
        'Il s\\\'agit de l\\\'URL lisible par l\\\'homme, générée à partir du nom du produit. Tu peux le changer si tu veux.' => 'هذا هو الرابط القابل للقراءة، المُنشأ من اسم المنتج. يمكنك تغييره إذا أردت.',
        'characters used (recommended)' => 'أحرف مستخدمة (موصى به)',
        'Cette description apparaîtra dans les moteurs de recherche. Vous avez besoin d\\\'une seule phrase, plus courte que 160 caractères (espaces compris).' => 'سيظهر هذا الوصف في محركات البحث. تحتاج إلى جملة واحدة، أقصر من 160 حرفاً (بما في ذلك المسافات).',
        'Améliorez votre classement et la façon dont votre page produit apparaîtra dans les résultats des moteurs de recherche.' => 'حسّن ترتيبك وطريقة ظهور صفحة منتجك في نتائج محركات البحث.',
        'Pour avoir un titre différent du nom du produit, entrez-le ici.' => 'للحصول على عنوان مختلف عن اسم المنتج، أدخله هنا.',
        'Titre public de la page produit et des moteurs de recherche. Laissez vide pour utiliser le nom du produit. Le nombre de caractères restants s\\\'affiche à gauche du champ.' => 'العنوان العام لصفحة المنتج ومحركات البحث. اتركه فارغاً لاستخدام اسم المنتج. يظهر عدد الأحرف المتبقية على يسار الحقل.',
        'Optimisation du moteur de recherche' => 'تحسين محركات البحث',

        // shipping
        'Afficher le délai de livraison d\\\'un produit est conseillé aux marchands vendant en Europe pour se conformer aux lois locales.' => 'يُنصح التجار الذين يبيعون في أوروبا بعرض مدة توصيل المنتج للامتثال للقوانين المحلية.',
        'Spécifiez le délai de livraison de ce produit' => 'حدد مدة توصيل هذا المنتج',
        'Facturer des frais d\\\'expédition supplémentaires en fonction des dimensions du paquet couvertes ici' => 'فرض رسوم شحن إضافية بناءً على أبعاد الحزمة المذكورة هنا',
        'Délai de livraison des produits en stock:' => 'مدة توصيل المنتجات المتوفرة:',
        'Si un livraison a une taxe, elle sera ajoutée aux frais d\\\'expédition. Ne s\\\'applique pas à la livraison gratuite.' => 'إذا كان هناك ضريبة على الشحن، ستُضاف إلى رسوم الشحن. لا ينطبق على الشحن المجاني.',
        'Package dimension' => 'أبعاد الحزمة',
        'Si aucun livraison n\\\'est sélectionné, tous les livraisons seront disponibles pour les commandes des clients.' => 'إذا لم يتم تحديد أي شركة شحن، ستكون جميع شركات الشحن متاحة لطلبات العملاء.',
        'Délai de livraison des produits en rupture de stock avec commandes autorisées:' => 'مدة توصيل المنتجات غير المتوفرة مع الطلبات المسموح بها:',
        'Ce produit entraîne-t-il des frais de livraison supplémentaires?' => 'هل يترتب على هذا المنتج رسوم شحن إضافية؟',
        'Veuillez sélectionner votre méthode d\\\'expédition préférée pour le(s) produit(s) suivant(s):' => 'يرجى تحديد طريقة الشحن المفضلة للمنتج(ات) التالية:',

        // shop
        'Catégories sélectionnées' => 'الفئات المحددة',
        'Unfollow successfully' => 'تم إلغاء المتابعة بنجاح',
        'Sub الفئات' => 'الفئات الفرعية',
        'Vous devez vous connecter pour signaler cette boutique' => 'يجب عليك تسجيل الدخول للإبلاغ عن هذا المتجر',

        // specific_price
        'Unit(s)' => 'وحدة(وحدات)',
        'Laisser le prix initial' => 'ترك السعر الأصلي',
        'Starting at' => 'ابتداءً من',

        // stock
        'Les données soumises sont vides' => 'البيانات المقدمة فارغة',
        'Une erreur s\\\'est produite lors de l\\\'enregistrement des données' => 'حدث خطأ أثناء حفظ البيانات',

        // supplier
        'Vous pouvez spécifier des références de produit pour chaque fournisseur associé. Cliquez sur "Enregistrer" après avoir changé les fournisseurs sélectionnés pour afficher les références produits associées.' => 'يمكنك تحديد مراجع المنتج لكل مورد مرتبط. انقر على "حفظ" بعد تغيير الموردين المحددين لعرض مراجع المنتجات المرتبطة.',
        'Vous pouvez spécifier des références fournisseurs en fonction des fournisseurs précédemment associés.' => 'يمكنك تحديد مراجع الموردين بناءً على الموردين المرتبطين سابقاً.',
        'You do not have صلاحية to configure this مورد' => 'ليس لديك صلاحية لتكوين هذا المورد',
        'Choisissez les fournisseurs associés à ce produit' => 'اختر الموردين المرتبطين بهذا المنتج',
        'Cette interface vous permet de spécifier les fournisseurs du produit actuel et ses combinaisons, le cas échéant.' => 'تتيح لك هذه الواجهة تحديد موردي المنتج الحالي وتوليفاته، إن وجدت.',

        // suppliers_16
        'Using الموردون' => 'استخدام الموردين',
        'Utilisez à la fois les fournisseurs mondiaux du boutique et vos propres fournisseurs' => 'استخدم كلاً من الموردين العالميين للمتجر والموردين الخاصين بك',

        // suppliers
        'Une erreur s\\\'est produite lors du téléchargement du logo du fournisseur' => 'حدث خطأ أثناء تحميل شعار المورد',
        'Une erreur s\\\'est produite lors de la création de l\\\'adresse du fournisseur' => 'حدث خطأ أثناء إنشاء عنوان المورد',
        'Numéro de téléphone mobile de ce fournisseur' => 'رقم الهاتف المحمول لهذا المورد',
        'Le code postal / postal n\\\'est pas valide - devrait ressembler à "%s"' => 'الرمز البريدي غير صالح - يجب أن يكون بصيغة "%s"',
        'Le code postal / postal n\\\'est pas valide' => 'الرمز البريدي غير صالح',
        'Une erreur s\\\'est produite lors de l\\\'enregistrement de l\\\'adresse du fournisseur' => 'حدث خطأ أثناء حفظ عنوان المورد',
        'Pour ajouter des balises, cliquez dans le champ, écrivez quelque chose, puis appuyez sur la touche "Entrée". Caractères non valides : ;=#{} ' => 'لإضافة كلمات مفتاحية، انقر في الحقل، اكتب شيئاً، ثم اضغط على مفتاح "Enter". الأحرف غير الصالحة: ;=#{}',
        'Les méta-mots clés ne sont pas valides dans' => 'الكلمات المفتاحية التعريفية غير صالحة في',

        // vacation
        'Le vendeur est actuellement en vacances. Ajoutez les produits à votre panier et achetez lorsque le vendeur est de retour.' => 'البائع حالياً في إجازة. أضف المنتجات إلى سلة التسوق واشترِ عند عودة البائع.',
        'Mis à jour avec succés' => 'تم التحديث بنجاح',
        'Une erreur s\\\'est produite lors de l\\\'enregistrement' => 'حدث خطأ أثناء الحفظ',
        'Désactiver la fonctionnalité Shopping et montrer les notifications' => 'تعطيل ميزة التسوق وإظهار الإشعارات',
        'Le vendeur est actuellement en vacances. Ce magasin rouvrira ultérieurement' => 'البائع حالياً في إجازة. سيُعاد فتح هذا المتجر لاحقاً',
        'Show الإشعارات' => 'عرض الإشعارات',
        'La date de fin des vacances doit être postérieure à la date de début des vacances' => 'يجب أن يكون تاريخ نهاية الإجازة بعد تاريخ بداية الإجازة',

        // validation
        'Ce mode de paiement n\\\'est pas disponible.' => 'طريقة الدفع هذه غير متاحة.',

        // view
        'Aucune marchandise n\\\'est encore retournée' => 'لم يتم إرجاع أي بضاعة بعد',
        'Recycled packaging' => 'تغليف معاد تدويره',
        'SIRET' => 'SIRET',
        'APE' => 'APE',
        'Erreur: le prix du produit doit être défini' => 'خطأ: يجب تحديد سعر المنتج',
        'Pour ce groupe de clients, les prix sont affichés comme:' => 'لهذه المجموعة من العملاء، تُعرض الأسعار كـ:',
        'Total dépensé depuis la date d\\\'inscription' => 'إجمالي المبلغ المنفق منذ تاريخ التسجيل',
        'Merchandise Returns' => 'إرجاع البضائع',
        'Pas de bon de livraison' => 'لا يوجد إيصال توصيل',
        'Erreur: aucun produit n\\\'a été sélectionné' => 'خطأ: لم يتم تحديد أي منتج',
        'Print الطلب' => 'طباعة الطلب',
        'Erreur. Vous ne pouvez pas rembourser un montant négatif.' => 'خطأ. لا يمكنك استرداد مبلغ سالب.',
        'Process a partial refund' => 'معالجة استرداد جزئي',
        'Erreur: la quantité de produits doit être définie' => 'خطأ: يجب تحديد كمية المنتجات',
        'Voir le bon de livraison' => 'عرض إيصال التوصيل',
        'Voulez-vous vraiment ajouter cette quantité?' => 'هل تريد حقاً إضافة هذه الكمية؟',
        'Voulez-vous vraiment créer une nouvelle facture?' => 'هل تريد حقاً إنشاء فاتورة جديدة؟',
        'Process a standard refund' => 'معالجة استرداد قياسي',
        'Les retours de marchandise sont désactivés' => 'إرجاع البضائع معطل',

        // view_report
        'Reported المتجر' => 'المتجر المُبلغ عنه',
        'Reported المنتج' => 'المنتج المُبلغ عنه',
        'Reporter:' => 'المُبلِّغ:',

        // voucher
        'dans votre solde. Il peut être converti en code de bon. Remplissez les champs obligatoires ci-dessous pour convertir votre solde de commission en code de bon. Le code de bon peut être utilisé pour acheter votre panier.' => 'في رصيدك. يمكن تحويله إلى رمز قسيمة. املأ الحقول الإلزامية أدناه لتحويل رصيد عمولتك إلى رمز قسيمة. يمكن استخدام رمز القسيمة لشراء سلة التسوق الخاصة بك.',
        'Impossible de trouver votre bon de réduction' => 'تعذر العثور على قسيمة الخصم الخاصة بك',
        'Vos bons de réduction' => 'قسائم الخصم الخاصة بك',
        'Remarque : disponibilité des coupons :' => 'ملاحظة: توفر القسائم:',
        'Le code de réduction a bien été appliqué au panier.' => 'تم تطبيق رمز الخصم على سلة التسوق بنجاح.',
        'Un problème est survenu lors de la tentative d\\\'application du code de réduction' => 'حدثت مشكلة أثناء محاولة تطبيق رمز الخصم',
        'Min المبلغ to convert' => 'الحد الأدنى للمبلغ للتحويل',
        'Converti du solde de la commission' => 'محوّل من رصيد العمولة',
        'Votre bon de réduction a été utilisé' => 'تم استخدام قسيمة الخصم الخاصة بك',
        'Le montant à convertir en code de bon doit être supérieur à' => 'يجب أن يكون المبلغ المراد تحويله إلى رمز قسيمة أكبر من',
        'Your cart is empty.' => 'سلة التسوق فارغة.',
        'Votre code de réduction n\\\'est pas disponible pour votre compte.' => 'رمز الخصم الخاص بك غير متاح لحسابك.',
        'You have successfully converted' => 'لقد تم التحويل بنجاح',
        'Le bon de réduction est déjà utilisé ou non disponible.' => 'قسيمة الخصم مستخدمة بالفعل أو غير متاحة.',
        'Le bon de réduction n\\\'est pas disponible. Vous devez avoir un solde positif pour soumettre votre demande de conversion.' => 'قسيمة الخصم غير متاحة. يجب أن يكون لديك رصيد إيجابي لتقديم طلب التحويل.',
        'Max المبلغ to convert' => 'الحد الأقصى للمبلغ للتحويل',
        'Appliquer le code de réduction à mon panier' => 'تطبيق رمز الخصم على سلة التسوق',
        'Le montant à convertir en code de bon doit être inférieur à' => 'يجب أن يكون المبلغ المراد تحويله إلى رمز قسيمة أقل من',
        'en code de bon:' => 'إلى رمز قسيمة:',

        // withdraw
        'Le montant à retirer doit être supérieur à' => 'يجب أن يكون مبلغ السحب أكبر من',
        'Vos dernières demandes de retrait' => 'آخر طلبات السحب الخاصة بك',
        'Le montant à retirer doit être inférieur à' => 'يجب أن يكون مبلغ السحب أقل من',
        'Sélectionnez l\\\'une des méthodes de paiement disponibles ci-dessous pour soumettre votre demande de retrait d\\\'argent' => 'حدد إحدى طرق الدفع المتاحة أدناه لتقديم طلب سحب الأموال',
        'Estimer le temps de traitement' => 'تقدير وقت المعالجة',
    ];

    // First try exact match
    if (isset($exactMap[$value])) {
        return $exactMap[$value];
    }

    // Try with trimmed value (trailing spaces)
    $trimmed = rtrim($value);
    if (isset($exactMap[$trimmed])) {
        return $exactMap[$trimmed];
    }

    // Try without trailing space
    if (isset($exactMap[$value . ' '])) {
        return $exactMap[$value . ' '];
    }

    // For values that appear in multiple template files (same value, different key)
    // Return original if it looks like it's already Arabic or a technical term
    if (isAlreadyArabicOrTechnical($value)) {
        return $value;
    }

    // Fallback: log unmatched and return original
    echo "UNMATCHED [line from key $key]: $value\n";
    return $value;
}

function isAlreadyArabicOrTechnical($value) {
    // Check if value starts with Arabic character
    if (preg_match('/^[\x{0600}-\x{06FF}]/u', $value)) {
        return true;
    }
    // Technical terms that should stay
    $technicalTerms = ['PayPal', 'PDF', 'ISBN', 'SIRET', 'APE', 'Google reCAPTCHA', 'reCAPTCHA'];
    foreach ($technicalTerms as $term) {
        if (strpos($value, $term) === 0) {
            return true;
        }
    }
    return false;
}
