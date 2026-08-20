{**
 * TWIZA — « Devenir partenaire » (page dédiée + formulaire)
 *
 * Rendered by TwizacontentPartnerModuleFrontController. The brief
 * (TWIZA_Formulaire_Devenir_Partenaire_Redirection) asks for a page that shows
 * the partnership form directly — never the customer-support contact form —
 * and a confirmation on this same page once it is sent.
 *
 * All copy lives here, French and Arabic side by side, the way the theme's own
 * pages (notre-modele, territoires, footer) carry theirs. The controller only
 * ever hands over error CODES, so a wording change never needs PHP.
 *
 * Layout follows the brief's visual: an identity column on the left (title,
 * accroche, the four partner profiles, a help card) and the form panel on the
 * right, closing on a three-point reassurance strip.
 *}
{extends file=$layout}

{block name='content'}

{assign var=isRTL value=$tw_is_rtl}

{* ---- icon vocabulary (same 24×24 stroke set the theme's pages use) ---- *}
{assign var=IC value=[
  'users'=>'<path d="M16 19v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 17.5V19"/><circle cx="9.5" cy="8" r="3.2"/><path d="M17.2 14.3a3.5 3.5 0 0 1 2.8 3.2V19"/><path d="M15.5 5.2a3.2 3.2 0 0 1 0 5.6"/>',
  'bank'=>'<path d="M3.5 9.5 12 4.5l8.5 5"/><path d="M5 9.5V18M9.7 9.5V18M14.3 9.5V18M19 9.5V18"/><path d="M3 20.5h18"/>',
  'briefcase'=>'<rect x="3" y="7.5" width="18" height="12" rx="2"/><path d="M8.5 7.5V6a2 2 0 0 1 2-2h3a2 2 0 0 1 2 2v1.5"/><path d="M3 12.5h18"/>',
  'handshake'=>'<path d="M3 10.5 6.5 7a2 2 0 0 1 2.8 0L12 9.7 14.7 7a2 2 0 0 1 2.8 0L21 10.5"/><path d="M21 10.5v3.2l-3.4 3.4a1.7 1.7 0 0 1-2.4 0L12 13.9l-3.2 3.2a1.7 1.7 0 0 1-2.4 0L3 13.7v-3.2"/>',
  'help'=>'<circle cx="12" cy="12" r="8.4"/><path d="M9.6 9.5a2.5 2.5 0 1 1 3.4 2.3c-.7.3-1 .9-1 1.6v.4"/><circle cx="12" cy="17" r="1" fill="currentColor" stroke="none"/>',
  'clock'=>'<circle cx="12" cy="12" r="8.4"/><path d="M12 7.4V12l3 1.8"/>',
  'shield'=>'<path d="m12 3 7 3v5.5c0 4.3-3 7.6-7 9-4-1.4-7-4.7-7-9V6l7-3Z"/><path d="m9 12 2 2 4-4"/>',
  'clip'=>'<path d="M20 11.5 12.3 19.2a4.4 4.4 0 0 1-6.2-6.2l7.9-7.9a2.9 2.9 0 1 1 4.1 4.1l-7.8 7.8a1.4 1.4 0 0 1-2-2l7.2-7.2"/>',
  'send'=>'<path d="M21 3 3 10.4l7.2 3.4L13.6 21 21 3Z"/><path d="m10.2 13.8 3.4-3.4"/>',
  'check'=>'<circle cx="12" cy="12" r="8.4"/><path d="m8.4 12.2 2.6 2.6 4.6-5.2"/>',
  'chevron'=>'<path d="m9 6 6 6-6 6"/>',
  'warn'=>'<path d="M12 4.5 21 19.5H3L12 4.5Z"/><path d="M12 10v4"/><circle cx="12" cy="16.8" r="1" fill="currentColor" stroke="none"/>'
]}

{* ---- copy dictionary ----
   Note on the Arabic title: the « لـ » prefix is welded to its noun, so the
   coloured half of the heading is the whole word لتويزا, not the bare brand
   with a stray prefix left behind in ink. *}
{if $isRTL}
  {assign var=T value=[
    'h1_a'=>'كن شريكًا',
    'h1_b'=>'لتويزا',
    'lede'=>'انضمّ إلى شبكتنا، ولنساهم معًا في تثمين الصناعة التقليدية والحرفيين والمجالات الترابية.',
    'profiles_h'=>'من أنت؟',
    'p_artisan_t'=>'حرفي / تعاونية',
    'p_artisan_d'=>'اعرض إبداعاتك وانضمّ إلى سوقنا الإلكتروني.',
    'p_terr_t'=>'مجال ترابي / مؤسسة',
    'p_terr_d'=>'ثمّن مجالك الترابي ومهاراته.',
    'p_ent_t'=>'شركة / علامة تجارية',
    'p_ent_d'=>'طوّر شراكة رابحة مع تويزا.',
    'p_autre_t'=>'شريك آخر',
    'p_autre_d'=>'اقترح تعاونًا أو مشروعًا مشتركًا.',
    'help_t'=>'سؤال؟',
    'help_1'=>'راسلنا على',
    'help_2'=>'أو اطّلع على',
    'help_link'=>'صفحة المساعدة',
    'form_h'=>'حدّثنا عن مشروعك',
    'form_p'=>'املأ هذا النموذج وسيتواصل معك فريقنا في أقرب الآجال.',
    'l_profile'=>'ملفك',
    'ph_profile'=>'اختر ملفك',
    'l_org'=>'اسم المنظمة / الكيان',
    'ph_org'=>'مثال: تعاونية الأمل',
    'l_manager'=>'اسم المسؤول',
    'ph_manager'=>'مثال: محمد بنعلي',
    'l_email'=>'البريد الإلكتروني المهني',
    'ph_email'=>'exemple@entreprise.com',
    'l_phone'=>'الهاتف',
    'ph_phone'=>'+212 6 00 00 00 00',
    'l_city'=>'المدينة / المجال الترابي',
    'ph_city'=>'مثال: مراكش، فاس، شفشاون...',
    'l_type'=>'نوع الشراكة المطلوبة',
    'ph_type'=>'اختر نوع الشراكة',
    'l_msg'=>'قدّم لنا نشاطك أو مشروعك',
    'ph_msg'=>'صف نشاطك وأهدافك والطريقة التي ترغب بها في التعاون مع تويزا...',
    'l_doc'=>'ملف تقديمي',
    'optional'=>'اختياري',
    'doc_hint'=>'أضف ملفًا (PDF، PPT، DOC، JPG، PNG) — بحد أقصى %s ميغابايت',
    'doc_change'=>'تغيير الملف',
    'consent'=>'أوافق على استخدام معلوماتي لمعالجة طلب الشراكة الخاص بي.',
    'consent_more'=>'اعرف المزيد',
    'submit'=>'أرسل طلب الشراكة',
    'req_note'=>'الحقول المؤشّرة بـ * إلزامية.',
    'ok_t'=>'تم استلام طلبك',
    'ok_p'=>'شكرًا لك. وصل طلب الشراكة إلى فريق تويزا، وسنعود إليك على البريد الإلكتروني الذي زوّدتنا به.',
    'ok_ref'=>'مرجع طلبك',
    'ok_again'=>'إرسال طلب آخر',
    'ok_home'=>'العودة إلى الصفحة الرئيسية',
    'r1_t'=>'ردّ خلال 48 ساعة',
    'r1_d'=>'فريقنا يجيبك بسرعة',
    'r2_t'=>'بيانات محمية',
    'r2_d'=>'معلوماتك في أمان',
    'r3_t'=>'التزام تويزا',
    'r3_d'=>'معًا من أجل الصناعة التقليدية',
    'e_required'=>'هذا الحقل إلزامي.',
    'e_email'=>'يرجى إدخال بريد إلكتروني صحيح.',
    'e_phone'=>'يرجى إدخال رقم هاتف صحيح.',
    'e_short'=>'يرجى وصف مشروعك في 20 حرفًا على الأقل.',
    'e_long'=>'النص طويل جدًا.',
    'e_consent'=>'يرجى قبول استخدام معلوماتك.',
    'e_doc_size'=>'الملف كبير جدًا.',
    'e_doc_type'=>'صيغة الملف غير مقبولة.',
    'e_doc_upload'=>'تعذّر رفع الملف. يرجى المحاولة مجددًا.',
    'e_g_rate'=>'لقد أرسلت عدة طلبات للتو. يرجى الانتظار قليلًا قبل إرسال طلب جديد.',
    'e_g_spam'=>'تعذّر إرسال النموذج.',
    'e_g_store'=>'حدث خطأ أثناء التسجيل. يرجى المحاولة مجددًا بعد قليل.',
    'e_head'=>'يرجى تصحيح ما يلي:',
    't_referencement'=>'عرض المنتجات على السوق الإلكتروني',
    't_distribution'=>'التوزيع / إعادة البيع',
    't_sourcing'=>'التموين وطلبات الجملة',
    't_accompagnement'=>'المواكبة / التكوين',
    't_financement'=>'التمويل والدعم',
    't_institutionnel'=>'شراكة مؤسساتية',
    't_media'=>'إعلام وتواصل',
    't_autre'=>'أخرى'
  ]}
{else}
  {assign var=T value=[
    'h1_a'=>'Devenez partenaire de',
    'h1_b'=>'TWIZA',
    'lede'=>'Rejoignez notre réseau et contribuons ensemble à valoriser l\'artisanat, les artisans et les territoires.',
    'profiles_h'=>'Vous êtes…',
    'p_artisan_t'=>'Artisan / Coopérative',
    'p_artisan_d'=>'Référencez vos créations et rejoignez notre marketplace.',
    'p_terr_t'=>'Territoire / Institution',
    'p_terr_d'=>'Valorisez votre territoire et ses savoir-faire.',
    'p_ent_t'=>'Entreprise / Marque',
    'p_ent_d'=>'Développez un partenariat gagnant avec TWIZA.',
    'p_autre_t'=>'Autre partenaire',
    'p_autre_d'=>'Proposez une collaboration ou un projet commun.',
    'help_t'=>'Une question ?',
    'help_1'=>'Écrivez-nous à',
    'help_2'=>'ou consultez notre',
    'help_link'=>'page d\'aide',
    'form_h'=>'Nous parler de votre projet',
    'form_p'=>'Remplissez ce formulaire et notre équipe vous contactera dans les meilleurs délais.',
    'l_profile'=>'Votre profil',
    'ph_profile'=>'Sélectionnez votre profil',
    'l_org'=>'Nom de l\'organisation / Entité',
    'ph_org'=>'Ex. : Cooperativa Al Amal',
    'l_manager'=>'Nom du responsable',
    'ph_manager'=>'Ex. : Mohamed Benali',
    'l_email'=>'E-mail professionnel',
    'ph_email'=>'exemple@entreprise.com',
    'l_phone'=>'Téléphone',
    'ph_phone'=>'+212 6 00 00 00 00',
    'l_city'=>'Ville / Territoire',
    'ph_city'=>'Ex. : Marrakech, Fès, Chefchaouen…',
    'l_type'=>'Type de partenariat souhaité',
    'ph_type'=>'Sélectionnez le type de partenariat',
    'l_msg'=>'Présentez-nous votre activité ou votre projet',
    'ph_msg'=>'Décrivez votre activité, vos objectifs et la manière dont vous souhaitez collaborer avec TWIZA…',
    'l_doc'=>'Document de présentation',
    'optional'=>'Optionnel',
    'doc_hint'=>'Ajouter un fichier (PDF, PPT, DOC, JPG, PNG) — Max. %s Mo',
    'doc_change'=>'Changer de fichier',
    'consent'=>'J\'accepte que mes informations soient utilisées pour traiter ma demande de partenariat.',
    'consent_more'=>'En savoir plus',
    'submit'=>'Envoyer ma demande de partenariat',
    'req_note'=>'Les champs marqués d\'un * sont obligatoires.',
    'ok_t'=>'Votre demande est bien reçue',
    'ok_p'=>'Merci. Votre demande de partenariat est arrivée chez l\'équipe TWIZA, qui vous répondra à l\'adresse e-mail que vous nous avez laissée.',
    'ok_ref'=>'Référence de votre demande',
    'ok_again'=>'Envoyer une autre demande',
    'ok_home'=>'Revenir à l\'accueil',
    'r1_t'=>'Réponse sous 48h',
    'r1_d'=>'Notre équipe vous répond rapidement',
    'r2_t'=>'Données sécurisées',
    'r2_d'=>'Vos informations sont protégées',
    'r3_t'=>'Engagement TWIZA',
    'r3_d'=>'Ensemble pour l\'artisanat',
    'e_required'=>'Ce champ est obligatoire.',
    'e_email'=>'Merci d\'indiquer une adresse e-mail valide.',
    'e_phone'=>'Merci d\'indiquer un numéro de téléphone valide.',
    'e_short'=>'Décrivez votre projet en 20 caractères au moins.',
    'e_long'=>'Ce texte est trop long.',
    'e_consent'=>'Merci d\'accepter l\'utilisation de vos informations.',
    'e_doc_size'=>'Ce fichier est trop lourd.',
    'e_doc_type'=>'Ce format de fichier n\'est pas accepté.',
    'e_doc_upload'=>'Le fichier n\'a pas pu être envoyé. Merci de réessayer.',
    'e_g_rate'=>'Vous venez d\'envoyer plusieurs demandes. Merci de patienter un moment avant d\'en déposer une nouvelle.',
    'e_g_spam'=>'Le formulaire n\'a pas pu être envoyé.',
    'e_g_store'=>'Un incident a empêché l\'enregistrement. Merci de réessayer dans un instant.',
    'e_head'=>'Merci de corriger les points suivants :',
    't_referencement'=>'Référencement de produits sur la marketplace',
    't_distribution'=>'Distribution / revente',
    't_sourcing'=>'Sourcing & commandes B2B',
    't_accompagnement'=>'Accompagnement / formation',
    't_financement'=>'Financement & subventions',
    't_institutionnel'=>'Partenariat institutionnel',
    't_media'=>'Média & communication',
    't_autre'=>'Autre'
  ]}
{/if}

{* Profile cards, in the order the brief's visual lists them. *}
{assign var=PROFILES value=[
  ['k'=>'artisan',    'ic'=>'users',      't'=>$T.p_artisan_t, 'd'=>$T.p_artisan_d],
  ['k'=>'territoire', 'ic'=>'bank',       't'=>$T.p_terr_t,    'd'=>$T.p_terr_d],
  ['k'=>'entreprise', 'ic'=>'briefcase',  't'=>$T.p_ent_t,     'd'=>$T.p_ent_d],
  ['k'=>'autre',      'ic'=>'handshake',  't'=>$T.p_autre_t,   'd'=>$T.p_autre_d]
]}

<main id="content" class="tw-pf{if $isRTL} tw-pf--rtl{/if}"{if $isRTL} dir="rtl"{/if}>
  <div class="tw-pf__wrap">

    {* ======================= IDENTITY COLUMN ======================= *}
    <aside class="tw-pf__side">
      <h1 class="tw-pf__title">{$T.h1_a} <em>{$T.h1_b}</em></h1>
      <p class="tw-pf__lede">{$T.lede}</p>

      <h2 class="tw-pf__sideh">{$T.profiles_h}</h2>
      <ul class="tw-pf__profiles">
        {foreach $PROFILES as $p}
          <li>
            {* A real link, so the list works with JavaScript off; the script
               upgrades it into "pick this profile and jump to the form". *}
            <a class="tw-pf__prof" href="#tw-pf-profile" data-tw-profile="{$p.k}">
              <span class="tw-pf__prof-ic">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC[$p.ic] nofilter}</svg>
              </span>
              <span class="tw-pf__prof-body">
                <strong>{$p.t}</strong>
                <small>{$p.d}</small>
              </span>
              <span class="tw-pf__prof-go" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">{$IC.chevron nofilter}</svg>
              </span>
            </a>
          </li>
        {/foreach}
      </ul>

      <div class="tw-pf__help">
        <span class="tw-pf__help-ic">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC.help nofilter}</svg>
        </span>
        <div class="tw-pf__help-body">
          <strong>{$T.help_t}</strong>
          <p>
            {$T.help_1} <a href="mailto:{$tw_contact_email|escape:'html':'UTF-8'}">{$tw_contact_email|escape:'html':'UTF-8'}</a>
            {$T.help_2} <a href="{$tw_help_url}">{$T.help_link}</a>.
          </p>
        </div>
      </div>
    </aside>

    {* ========================== FORM PANEL ========================== *}
    <section class="tw-pf__panel" id="tw-pf-form">

      {if $tw_sent_ref}

        {* ---- confirmation, on this same page (the brief's requirement) ---- *}
        <div class="tw-pf__done" role="status">
          <span class="tw-pf__done-ic">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC.check nofilter}</svg>
          </span>
          <h2>{$T.ok_t}</h2>
          <p>{$T.ok_p}</p>
          <p class="tw-pf__ref">{$T.ok_ref} <strong>{$tw_sent_ref|escape:'html':'UTF-8'}</strong></p>
          <div class="tw-pf__done-actions">
            <a class="tw-pf__btn tw-pf__btn--solid" href="{$tw_action}">{$T.ok_again}</a>
            <a class="tw-pf__btn tw-pf__btn--ghost" href="{$urls.pages.index}">{$T.ok_home}</a>
          </div>
        </div>

      {else}

        <header class="tw-pf__panel-head">
          <h2>{$T.form_h}</h2>
          <p>{$T.form_p}</p>
        </header>

        {if isset($tw_errors.global)}
          <div class="tw-pf__alert" role="alert">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC.warn nofilter}</svg>
            <span>{if $tw_errors.global == 'rate'}{$T.e_g_rate}{elseif $tw_errors.global == 'store'}{$T.e_g_store}{else}{$T.e_g_spam}{/if}</span>
          </div>
        {elseif $tw_errors}
          <div class="tw-pf__alert" role="alert">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC.warn nofilter}</svg>
            <span>{$T.e_head}</span>
          </div>
        {/if}

        <form class="tw-pf__form" action="{$tw_action}" method="post" enctype="multipart/form-data" novalidate>

          {* Left empty by people, filled by robots. *}
          <div class="tw-pf__hp" aria-hidden="true">
            <label for="tw-pf-website">Website</label>
            <input type="text" id="tw-pf-website" name="tw_website" value="" tabindex="-1" autocomplete="off">
          </div>

          <div class="tw-pf__field">
            <label class="tw-pf__label" for="tw-pf-profile">{$T.l_profile} <i>*</i></label>
            <select id="tw-pf-profile" name="tw_profile" class="tw-pf__control{if isset($tw_errors.profile)} is-error{/if}" required>
              <option value="">{$T.ph_profile}</option>
              {foreach $PROFILES as $p}
                <option value="{$p.k}"{if $tw_values.profile == $p.k} selected{/if}>{$p.t}</option>
              {/foreach}
            </select>
            {if isset($tw_errors.profile)}<p class="tw-pf__err">{$T.e_required}</p>{/if}
          </div>

          <div class="tw-pf__row">
            <div class="tw-pf__field">
              <label class="tw-pf__label" for="tw-pf-org">{$T.l_org} <i>*</i></label>
              <input type="text" id="tw-pf-org" name="tw_organisation" class="tw-pf__control{if isset($tw_errors.organisation)} is-error{/if}"
                     value="{$tw_values.organisation|escape:'html':'UTF-8'}" placeholder="{$T.ph_org}" maxlength="191" required>
              {if isset($tw_errors.organisation)}<p class="tw-pf__err">{$T.e_required}</p>{/if}
            </div>
            <div class="tw-pf__field">
              <label class="tw-pf__label" for="tw-pf-manager">{$T.l_manager} <i>*</i></label>
              <input type="text" id="tw-pf-manager" name="tw_manager" class="tw-pf__control{if isset($tw_errors.manager)} is-error{/if}"
                     value="{$tw_values.manager|escape:'html':'UTF-8'}" placeholder="{$T.ph_manager}" maxlength="191" required>
              {if isset($tw_errors.manager)}<p class="tw-pf__err">{$T.e_required}</p>{/if}
            </div>
          </div>

          <div class="tw-pf__row">
            <div class="tw-pf__field">
              <label class="tw-pf__label" for="tw-pf-email">{$T.l_email} <i>*</i></label>
              <input type="email" id="tw-pf-email" name="tw_email" class="tw-pf__control{if isset($tw_errors.email)} is-error{/if}"
                     value="{$tw_values.email|escape:'html':'UTF-8'}" placeholder="{$T.ph_email}" maxlength="191" required>
              {if isset($tw_errors.email)}<p class="tw-pf__err">{$T.e_email}</p>{/if}
            </div>
            <div class="tw-pf__field">
              <label class="tw-pf__label" for="tw-pf-phone">{$T.l_phone} <i>*</i></label>
              <input type="tel" id="tw-pf-phone" name="tw_phone" class="tw-pf__control{if isset($tw_errors.phone)} is-error{/if}"
                     value="{$tw_values.phone|escape:'html':'UTF-8'}" placeholder="{$T.ph_phone}" maxlength="64" dir="ltr" required>
              {if isset($tw_errors.phone)}<p class="tw-pf__err">{$T.e_phone}</p>{/if}
            </div>
          </div>

          <div class="tw-pf__field">
            <label class="tw-pf__label" for="tw-pf-city">{$T.l_city} <i>*</i></label>
            <input type="text" id="tw-pf-city" name="tw_city" class="tw-pf__control{if isset($tw_errors.city)} is-error{/if}"
                   value="{$tw_values.city|escape:'html':'UTF-8'}" placeholder="{$T.ph_city}" maxlength="191" required>
            {if isset($tw_errors.city)}<p class="tw-pf__err">{$T.e_required}</p>{/if}
          </div>

          <div class="tw-pf__field">
            <label class="tw-pf__label" for="tw-pf-type">{$T.l_type} <i>*</i></label>
            <select id="tw-pf-type" name="tw_partnership" class="tw-pf__control{if isset($tw_errors.partnership)} is-error{/if}" required>
              <option value="">{$T.ph_type}</option>
              {foreach $tw_partnerships as $k}
                {assign var=tk value="t_`$k`"}
                <option value="{$k}"{if $tw_values.partnership == $k} selected{/if}>{$T[$tk]}</option>
              {/foreach}
            </select>
            {if isset($tw_errors.partnership)}<p class="tw-pf__err">{$T.e_required}</p>{/if}
          </div>

          <div class="tw-pf__field">
            <label class="tw-pf__label" for="tw-pf-msg">{$T.l_msg} <i>*</i></label>
            <div class="tw-pf__textwrap">
              <textarea id="tw-pf-msg" name="tw_message" rows="6" maxlength="{$tw_max_message}"
                        class="tw-pf__control{if isset($tw_errors.message)} is-error{/if}"
                        placeholder="{$T.ph_msg}" required
                        data-tw-counter="tw-pf-count">{$tw_values.message|escape:'html':'UTF-8'}</textarea>
              <span class="tw-pf__count" id="tw-pf-count">{$tw_values.message|count_characters:true}/{$tw_max_message}</span>
            </div>
            {if isset($tw_errors.message)}<p class="tw-pf__err">{if $tw_errors.message == 'long'}{$T.e_long}{else}{$T.e_short}{/if}</p>{/if}
          </div>

          <div class="tw-pf__field">
            {assign var=docHint value=$T.doc_hint|replace:'%s':$tw_max_upload_mb}
            <span class="tw-pf__label">{$T.l_doc} <span class="tw-pf__opt">{$T.optional}</span></span>
            <label class="tw-pf__file{if isset($tw_errors.document)} is-error{/if}" for="tw-pf-doc">
              <span class="tw-pf__file-ic">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC.clip nofilter}</svg>
              </span>
              <span class="tw-pf__file-txt" data-tw-filelabel data-tw-filedefault="{$docHint|escape:'html':'UTF-8'}">{$docHint}</span>
              <input type="file" id="tw-pf-doc" name="tw_document" accept=".pdf,.ppt,.pptx,.doc,.docx,.jpg,.jpeg,.png">
            </label>
            {if isset($tw_errors.document)}
              <p class="tw-pf__err">
                {if $tw_errors.document == 'size'}{$T.e_doc_size}
                {elseif $tw_errors.document == 'type'}{$T.e_doc_type}
                {else}{$T.e_doc_upload}{/if}
              </p>
            {/if}
          </div>

          <div class="tw-pf__consent{if isset($tw_errors.consent)} is-error{/if}">
            <input type="checkbox" id="tw-pf-consent" name="tw_consent" value="1"{if $tw_values.consent} checked{/if} required>
            <label for="tw-pf-consent">{$T.consent}</label>
            <a class="tw-pf__more" href="{$tw_privacy_url}">{$T.consent_more}</a>
          </div>
          {if isset($tw_errors.consent)}<p class="tw-pf__err tw-pf__err--consent">{$T.e_consent}</p>{/if}

          <div class="tw-pf__submit">
            <p class="tw-pf__note">{$T.req_note}</p>
            <button type="submit" name="submitTwizaPartner" value="1" class="tw-pf__btn tw-pf__btn--solid">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC.send nofilter}</svg>
              <span>{$T.submit}</span>
            </button>
          </div>

        </form>

      {/if}

      {* ---- reassurance strip: shown under the form and under the confirmation ---- *}
      <ul class="tw-pf__reassure">
        <li>
          <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC.clock nofilter}</svg></span>
          <div><strong>{$T.r1_t}</strong><small>{$T.r1_d}</small></div>
        </li>
        <li>
          <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC.shield nofilter}</svg></span>
          <div><strong>{$T.r2_t}</strong><small>{$T.r2_d}</small></div>
        </li>
        <li>
          <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{$IC.handshake nofilter}</svg></span>
          <div><strong>{$T.r3_t}</strong><small>{$T.r3_d}</small></div>
        </li>
      </ul>

    </section>

  </div>
</main>

{/block}
