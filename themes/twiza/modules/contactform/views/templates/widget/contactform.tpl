{**
 * TWIZA — the « Contactez-nous » form.
 *
 * The stock template wraps each control INSIDE its <label>, which hands the
 * field over to classic's blanket `.label, label { text-align: right }` and
 * leaves every caption hanging off the right edge of the page. Here the label
 * is a sibling with a `for`, carries its own class, and reads from the start of
 * the line in both directions — the same shape as the « Devenir partenaire »
 * form, so the two pages a visitor might write from look like one house.
 *
 * Field names, the honeypot, the token and the GDPR hook are untouched:
 * ContactController reads them by name, so renaming anything here silently
 * breaks the send.
 *
 * The copy is inline, French and Arabic side by side, like every other bespoke
 * page in this theme — and not only for consistency. The module's legacy
 * translations are keyed by TEMPLATE PATH, so moving the file into the theme
 * silently swapped « Sujet » for « Objet » and « ملف مرفق » for « إرفاق ملف »:
 * still translated, both languages, but not the wording the shop had settled
 * on. A dictionary here cannot drift. English is not an active language on this
 * shop, which is why two columns are enough.
 *}
{assign var=isRTL value=($language.iso_code == 'ar')}

{if $isRTL}
  {assign var=C value=[
    'h1'=>'اتصل بنا',
    'lede'=>'سؤال عن طلبك، أو عن إبداعٍ ما، أو عن تويزا؟ اكتب لنا ونجيبك في أقرب وقت.',
    'file_hint'=>'اختياري — صورة أو مستند، بحجم أقصاه 8 ميغابايت.',
    'l_subject'=>'الموضوع', 'l_email'=>'البريد الإلكتروني', 'l_order'=>'رقم الطلب',
    'ph_order'=>'اختر رقم الطلب', 'l_file'=>'ملف مرفق', 'l_message'=>'الرسالة', 'send'=>'إرسال',
    'file_btn'=>'اختر ملفًا', 'file_none'=>'لم يُختر أي ملف'
  ]}
{else}
  {assign var=C value=[
    'h1'=>'Contactez-nous',
    'lede'=>"Une question sur une commande, sur une création ou sur TWIZA ? Écrivez-nous, notre équipe vous répond au plus vite.",
    'file_hint'=>'Optionnel — une image ou un document, 8 Mo au maximum.',
    'l_subject'=>'Sujet', 'l_email'=>'Adresse e-mail', 'l_order'=>'Référence de commande',
    'ph_order'=>'Sélectionner une référence', 'l_file'=>'Document joint', 'l_message'=>'Message', 'send'=>'Envoyer',
    'file_btn'=>'Choisir un fichier', 'file_none'=>'Aucun fichier sélectionné'
  ]}
{/if}


<section class="tw-cf{if $isRTL} tw-cf--rtl{/if}"{if $isRTL} dir="rtl"{/if}>

  <header class="tw-cf__head">
    <h1 class="tw-cf__title">{$C.h1}</h1>
    <p class="tw-cf__lede">{$C.lede}</p>
  </header>

  {if $notifications}
    <div class="tw-cf__note{if $notifications.nw_error} tw-cf__note--err{/if}">
      <ul>
        {foreach $notifications.messages as $notif}
          <li>{$notif|escape:'htmlall':'UTF-8'}</li>
        {/foreach}
      </ul>
    </div>
  {/if}

  {if !$notifications || $notifications.nw_error}
    <form class="tw-cf__form" action="{$urls.pages.contact|escape:'htmlall':'UTF-8'}" method="post"{if $contact.allow_file_upload} enctype="multipart/form-data"{/if}>

      <div class="tw-cf__field">
        <label class="tw-cf__label" for="tw-cf-subject">{$C.l_subject}</label>
        <select class="tw-cf__control" id="tw-cf-subject" name="id_contact">
          {foreach from=$contact.contacts item=contact_elt}
            <option value="{$contact_elt.id_contact|escape:'htmlall':'UTF-8'}">{$contact_elt.name}</option>
          {/foreach}
        </select>
      </div>

      <div class="tw-cf__field">
        <label class="tw-cf__label" for="tw-cf-email">{$C.l_email}</label>
        <input class="tw-cf__control" id="tw-cf-email" type="email" name="from" value="{$contact.email|escape:'htmlall':'UTF-8'}">
      </div>

      {if $contact.orders}
        <div class="tw-cf__field">
          <label class="tw-cf__label" for="tw-cf-order">{$C.l_order}</label>
          <select class="tw-cf__control" id="tw-cf-order" name="id_order">
            <option value="">{$C.ph_order}</option>
            {foreach from=$contact.orders item=order}
              <option value="{$order.id_order|escape:'htmlall':'UTF-8'}">{$order.reference|escape:'htmlall':'UTF-8'}</option>
            {/foreach}
          </select>
        </div>
      {/if}

      {if $contact.allow_file_upload}
        <div class="tw-cf__field">
          <label class="tw-cf__label" for="tw-cf-file">{$C.l_file}</label>
          <input class="tw-cf__control filestyle" id="tw-cf-file" type="file" name="fileUpload" data-icon="false" data-buttonName="btn tw-cf__filebtn" data-buttonText="{$C.file_btn}" data-placeholder="{$C.file_none}">
          <p class="tw-cf__hint">{$C.file_hint}</p>
        </div>
      {/if}

      <div class="tw-cf__field">
        <label class="tw-cf__label" for="tw-cf-message">{$C.l_message}</label>
        <textarea class="tw-cf__control" id="tw-cf-message" name="message" rows="6">{if $contact.message}{$contact.message|escape:'htmlall':'UTF-8'}{/if}</textarea>
      </div>

      {hook h='displayGDPRConsent' id_module=$id_module}

      <div class="tw-cf__foot">
        {* Bots fill every field they find; this one is hidden from people. The
           rule stays inline, as core has it: a honeypot that depends on the
           stylesheet having loaded is a honeypot that shows itself. *}
        <style>input[name=url]{ display:none !important; }</style>
        <input type="text" name="url" value="">
        <input type="hidden" name="token" value="{$token|escape:'htmlall':'UTF-8'}">
        <button class="btn btn-primary tw-cf__send" type="submit" name="submitMessage">
          {$C.send}
        </button>
      </div>
    </form>
  {/if}
</section>
