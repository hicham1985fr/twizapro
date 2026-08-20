{**
 * TWIZA Clair — « Créez votre compte ».
 *
 * The other door into the account area, and the same argument as
 * customer/authentication.tpl next to it: classic printed a full-width
 * bootstrap slab, a nine-row form on the 3/6/3 column grid, and the way back
 * to sign-in as a sentence with a link inside it. This is the account area's
 * own language instead — halo, Playfair title, muted lede, one centred card.
 *
 * WIDER THAN THE SIGN-IN CARD ON PURPOSE. This form has nine fields where the
 * other has two, and at the sign-in card's width the newsletter and RGPD
 * consent lines wrapped to four lines each. `--tw-auth-w` carries the
 * difference so both pages share one rule.
 *
 * `$hook_create_account_top` and classic's `customer-form.tpl` are rendered
 * untouched — psgdpr's consent checkbox, the newsletter opt-in and the
 * password policy all arrive through them.
 *
 * FR and AR are written inline, as everywhere else in this theme.
 *}
{extends file='page.tpl'}

{assign var=twAuRTL value=($language.iso_code == 'ar')}

{block name='page_title'}
  {if $twAuRTL}إنشاء حساب{else}Créez votre compte{/if}
{/block}

{block name='page_header_container'}{/block}

{block name='page_content_container'}
  <div class="tw-auth tw-auth--register"{if $twAuRTL} dir="rtl"{/if}>

    <header class="tw-auth__head">
      <span class="tw-auth__seal" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
          <circle cx="10" cy="8" r="3.6"/>
          <path d="M3.2 20.2a6.9 6.9 0 0 1 12.2-4.4"/>
          <path d="M18.5 14.6v6M15.5 17.6h6"/>
        </svg>
      </span>
      <h1 class="tw-auth__title">
        {if $twAuRTL}انضمّوا إلى تويزا{else}Rejoignez TWIZA{/if}
      </h1>
      <p class="tw-auth__sub">
        {if $twAuRTL}
          حساب واحد لتتبّعوا طلباتكم، وتحفظوا مفضلاتكم، وتطلبوا بسرعة أكبر.
        {else}
          Un compte pour suivre vos commandes, garder vos favoris et commander plus vite.
        {/if}
      </p>
    </header>

    <div id="content" class="page-content tw-auth__card">
      {$hook_create_account_top nofilter}

      <section class="register-form">
        {render file='customer/_partials/customer-form.tpl' ui=$register_form}
      </section>
    </div>

    <div class="tw-auth__alt">
      <span class="tw-auth__alt-q">
        {if $twAuRTL}لديكم حساب بالفعل؟{else}Vous avez déjà un compte ?{/if}
      </span>
      <a class="tw-auth__alt-btn" href="{$urls.pages.authentication}">
        {if $twAuRTL}تسجيل الدخول{else}Se connecter{/if}
        <svg class="arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
      </a>
    </div>

  </div>
{/block}
