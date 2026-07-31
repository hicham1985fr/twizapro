{**
 * TWIZA Clair — newsletter override: clean vertical pill form.
 * Heading + description live in the theme footer; this renders the form only.
 *}
<div class="block_newsletter tw-news" id="blockEmailSubscription_{$hookName}">
  {if $msg}
    <p class="tw-news-note {if $nw_error}is-error{else}is-success{/if}">{$msg}</p>
  {/if}
  {assign var=nwIsRTL value=($language.iso_code == 'ar')}
  <form action="{$urls.current_url}#blockEmailSubscription_{$hookName}" method="post">
    <div class="tw-news-field">
      <input type="email" name="email" value="{$value}" placeholder="{if $nwIsRTL}عنوان بريدك الإلكتروني{else}Votre adresse e-mail{/if}" aria-label="{if $nwIsRTL}البريد الإلكتروني{else}Adresse e-mail{/if}" required>
      <button type="submit" name="submitNewsletter" value="1">{if $nwIsRTL}اشترك{else}S'inscrire{/if}</button>
    </div>
    {if $conditions}<p class="tw-news-conditions">{$conditions}</p>{/if}
    {hook h='displayNewsletterRegistration'}
    {hook h='displayGDPRConsent' id_module=$id_module}
    <input type="hidden" name="blockHookName" value="{$hookName}">
    <input type="hidden" name="action" value="0">
  </form>
</div>
