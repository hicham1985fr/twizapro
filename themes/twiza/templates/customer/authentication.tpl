{**
 * TWIZA Clair — « Connectez-vous ».
 *
 * WHY THIS FILE EXISTS: classic answered the sign-in page with a full-width
 * bootstrap `.card.card-block` — a 1240px slab holding one 6-column form —
 * then closed it with an `<hr/>` and a bare blue link. Nothing on the screen
 * belonged to this shop: not the width, not the typography, not the buttons.
 * The account dashboard next door has had its own language since the 13 août
 * brief (see customer/my-account.tpl); the two doors into it now speak it too.
 *
 * The shape is the one the dashboard already uses — a halo, a Playfair title,
 * a muted line saying what is behind the door — over a single centred card,
 * with the way to the OTHER door as a real target underneath rather than a
 * sentence with a link buried in it.
 *
 * The form itself is still classic's `login-form.tpl`, rendered untouched:
 * it carries `data-link-action="sign-in"`, the password-strength wiring and
 * the field names the controller validates. Everything below is CSS reaching
 * into that markup (`.tw-auth` in twiza.4.css) — the day PrestaShop changes
 * the partial, this page follows it instead of breaking.
 *
 * FR and AR are written inline, as everywhere else in this theme: the shop
 * serves two languages and these strings are its own.
 *}
{extends file='page.tpl'}

{assign var=twAuRTL value=($language.iso_code == 'ar')}

{block name='page_title'}
  {if $twAuRTL}تسجيل الدخول{else}Connectez-vous{/if}
{/block}

{* the stock <header class="page-header"><h1> is replaced by the one inside
   the card below, so the page does not announce itself twice *}
{block name='page_header_container'}{/block}

{block name='page_content_container'}
  <div class="tw-auth tw-auth--login"{if $twAuRTL} dir="rtl"{/if}>

    <header class="tw-auth__head">
      <span class="tw-auth__seal" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
          <circle cx="12" cy="8" r="3.6"/>
          <path d="M4.6 20.2a7.4 7.4 0 0 1 14.8 0"/>
        </svg>
      </span>
      <h1 class="tw-auth__title">
        {if $twAuRTL}مرحباً بعودتكم{else}Content de vous revoir{/if}
      </h1>
      <p class="tw-auth__sub">
        {if $twAuRTL}
          سجّلوا الدخول لتتبّعوا طلباتكم وتجدوا مفضلاتكم.
        {else}
          Connectez-vous pour suivre vos commandes et retrouver vos favoris.
        {/if}
      </p>
    </header>

    {* #content and .page-content are kept: classic's own scripts and the
       notification block address the page by them. Only `card card-block`
       goes, and with it the full-width bootstrap slab. *}
    <div id="content" class="page-content tw-auth__card">
      <section class="login-form">
        {render file='customer/_partials/login-form.tpl' ui=$login_form}
      </section>

      {block name='display_after_login_form'}
        {hook h='displayCustomerLoginFormAfter'}
      {/block}
    </div>

    <div class="tw-auth__alt">
      <span class="tw-auth__alt-q">
        {if $twAuRTL}ليس لديكم حساب بعد؟{else}Pas encore de compte ?{/if}
      </span>
      <a class="tw-auth__alt-btn" href="{$urls.pages.register}" data-link-action="display-register-form">
        {if $twAuRTL}إنشاء حساب{else}Créer un compte{/if}
        <svg class="arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
      </a>
    </div>

  </div>
{/block}
