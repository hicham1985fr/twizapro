{**
 * TWIZA Clair — « Votre compte », the account dashboard.
 *
 * Brief « Modifications UX Compte Client » (13 août 2026), §1. Its validated
 * mockup is one greeting, six equal cards each carrying an icon, a French
 * label and a line saying what it is for, then a « Continuer mes achats » card
 * and « Se déconnecter » on the last row.
 *
 * What classic shipped instead: seven bare links in a bootstrap row, labelled
 * in the shop's own vocabulary (« Avoirs », « Historique et détails de mes
 * commandes ») with two of them still in English, and nothing telling a
 * customer which one holds what.
 *
 * THE HOOK IS STILL CALLED. `displayCustomerAccount` is where blockwishlist and
 * psgdpr add their links, and where any future module will add its own. We
 * render those two ourselves — as « Mes favoris » and as the RGPD row the brief
 * asks to keep separate from the profile — so the captured hook output has
 * exactly those two anchors removed and whatever remains is printed below the
 * grid rather than dropped. A module installed tomorrow still appears.
 *
 * « MES FAVORIS » IS A BUTTON, NOT A LINK. blockwishlist's own account page is
 * a Vue container this theme never boots (see the favourites drawer note in
 * twizacontent), so its « My wishlists » link led to a page that renders an
 * empty shell. The tile opens the drawer the header heart opens. Without
 * JavaScript it does nothing — like every other heart on this shop.
 *
 * FR and AR are written inline, as everywhere else in this theme: the shop
 * serves two languages and these strings are its own.
 *}
{extends file='customer/page.tpl'}

{assign var=twAcRTL value=($language.iso_code == 'ar')}
{assign var=twAcName value=$customer.firstname|escape:'html':'UTF-8'}

{block name='page_title'}
  {if $twAcRTL}حسابي{else}Votre compte{/if}
{/block}

{block name='page_header_container'}
  <header class="tw-acct-hero"{if $twAcRTL} dir="rtl"{/if}>
    <div class="tw-acct-hero__txt">
      <h1 class="tw-acct-hero__hi">
        {if $twAcRTL}مرحباً {$twAcName}{else}Bonjour {$twAcName}{/if}
        {* Drawn, not typed: the mockup's 👋 is an emoji, and an emoji is a font
           the shop does not ship — it renders as a hollow box wherever one is
           missing. Same reason the theme's arrows are paths. *}
        <svg class="tw-acct-hero__wave" viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M11.8 19.5V8.6a1.7 1.7 0 0 1 3.4 0v6.2"/>
          <path d="M15.2 14.8V7.2a1.7 1.7 0 0 1 3.4 0v7.6"/>
          <path d="M18.6 14.8V9.4a1.7 1.7 0 0 1 3.4 0v9"/>
          <path d="M11.8 14.6 9.5 17a2.1 2.1 0 0 0-.3 2.5l2 3.5A6.8 6.8 0 0 0 17.1 26.4h.7a4.2 4.2 0 0 0 4.2-4.2v-3.8"/>
          <path d="M25.2 6.4a6 6 0 0 1 2 2.6"/>
          <path d="M6.6 6.4a6 6 0 0 0-2 2.6"/>
        </svg>
      </h1>
      <p class="tw-acct-hero__sub">
        {if $twAcRTL}
          مرحباً بك في فضائك على تويزا.<br>تابع طلباتك ومفضلاتك وأدر معلوماتك.
        {else}
          Bienvenue dans votre espace TWIZA.<br>Retrouvez vos commandes, vos favoris et gérez vos informations.
        {/if}
      </p>
    </div>
    <span class="tw-acct-hero__seal" aria-hidden="true"></span>
  </header>
{/block}

{block name='page_content'}
  {capture assign=twAcHook}{hook h='displayCustomerAccount'}{/capture}
  {assign var=twAcExtra value=$twAcHook|regex_replace:'#<a\b[^>]*id="(wishlist|psgdpr)-link"[^>]*>.*?</a>#is':''}

  {* The RGPD desk is rendered below, but only if psgdpr is the module putting
     it on the hook — pulling its own href out of the hook output means an
     uninstalled module takes its row with it instead of leaving a dead link.
     preg_replace returns the subject untouched when nothing matched, which is
     the test. *}
  {assign var=twAcGdpr value=$twAcHook|regex_replace:'#^.*?id="psgdpr-link"[^>]*?href="([^"]*)".*$#is':'$1'}

  <div class="tw-acct"{if $twAcRTL} dir="rtl"{/if}>

    <ul class="tw-acct__grid">

      {if !$configuration.is_catalog}
        <li>
          <a class="tw-acct__tile" id="history-link" href="{$urls.pages.history}">
            <span class="tw-acct__ico" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M6 7h12l-1 13H7L6 7Z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg>
            </span>
            <span class="tw-acct__body">
              <span class="tw-acct__name">{if $twAcRTL}طلباتي{else}Mes commandes{/if}</span>
              <span class="tw-acct__desc">{if $twAcRTL}تتبع طلباتي والاطلاع عليها{else}Suivre et consulter mes commandes{/if}</span>
            </span>
            <span class="tw-acct__go" aria-hidden="true">
              <svg class="arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            </span>
          </a>
        </li>
      {/if}

      <li>
        <button type="button" class="tw-acct__tile" id="favorites-link" data-fav-open>
          <span class="tw-acct__ico" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="currentColor" stroke="none"><path d="M12 20.4s-7.2-4.6-7.2-9.4a4.2 4.2 0 0 1 7.2-2.9 4.2 4.2 0 0 1 7.2 2.9c0 4.8-7.2 9.4-7.2 9.4Z"/></svg>
          </span>
          <span class="tw-acct__body">
            <span class="tw-acct__name">{if $twAcRTL}مفضلاتي{else}Mes favoris{/if}</span>
            <span class="tw-acct__desc">{if $twAcRTL}العثور على الإبداعات التي أحبها{else}Retrouver les créations que j'aime{/if}</span>
          </span>
          <span class="tw-acct__go" aria-hidden="true">
            <svg class="arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
          </span>
        </button>
      </li>

      <li>
        {if $customer.addresses|count}
          <a class="tw-acct__tile" id="addresses-link" href="{$urls.pages.addresses}">
        {else}
          <a class="tw-acct__tile" id="address-link" href="{$urls.pages.address}">
        {/if}
            <span class="tw-acct__ico" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s7-6 7-11a7 7 0 1 0-14 0c0 5 7 11 7 11Z"/><circle cx="12" cy="10" r="2.5"/></svg>
            </span>
            <span class="tw-acct__body">
              <span class="tw-acct__name">{if $twAcRTL}عناويني{else}Mes adresses{/if}</span>
              <span class="tw-acct__desc">
                {if $customer.addresses|count}
                  {if $twAcRTL}إدارة عناوين التوصيل{else}Gérer mes adresses de livraison{/if}
                {else}
                  {if $twAcRTL}إضافة عنواني الأول للتوصيل{else}Ajouter ma première adresse de livraison{/if}
                {/if}
              </span>
            </span>
            <span class="tw-acct__go" aria-hidden="true">
              <svg class="arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            </span>
          </a>
      </li>

      <li>
        <a class="tw-acct__tile" id="identity-link" href="{$urls.pages.identity}">
          <span class="tw-acct__ico" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="3.5"/><path d="M4.6 20a7.4 7.4 0 0 1 14.8 0"/></svg>
          </span>
          <span class="tw-acct__body">
            <span class="tw-acct__name">{if $twAcRTL}معلوماتي{else}Mes informations{/if}</span>
            <span class="tw-acct__desc">{if $twAcRTL}تعديل معلوماتي الشخصية وكلمة المرور{else}Modifier mes informations personnelles et mot de passe{/if}</span>
          </span>
          <span class="tw-acct__go" aria-hidden="true">
            <svg class="arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
          </span>
        </a>
      </li>

      {if $configuration.voucher_enabled && !$configuration.is_catalog}
        <li>
          <a class="tw-acct__tile" id="discounts-link" href="{$urls.pages.discount}">
            <span class="tw-acct__ico" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.83 0l-7.2-7.2A2 2 0 0 1 2.8 12V4.8a2 2 0 0 1 2-2H12a2 2 0 0 1 1.4.6l7.2 7.2a2 2 0 0 1 0 2.8Z"/><circle cx="7.6" cy="7.6" r="1.3"/></svg>
            </span>
            <span class="tw-acct__body">
              <span class="tw-acct__name">{if $twAcRTL}قسائم التخفيض{else}Mes bons de réduction{/if}</span>
              <span class="tw-acct__desc">{if $twAcRTL}الاطلاع على قسائمي ومزاياي{else}Consulter mes bons et avantages{/if}</span>
            </span>
            <span class="tw-acct__go" aria-hidden="true">
              <svg class="arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            </span>
          </a>
        </li>
      {/if}

      {if !$configuration.is_catalog}
        <li>
          <a class="tw-acct__tile" id="order-slips-link" href="{$urls.pages.order_slip}">
            <span class="tw-acct__ico" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="6" width="18" height="13" rx="3"/><path d="M3 10h18"/><circle cx="16.5" cy="14.5" r="1.2"/></svg>
            </span>
            <span class="tw-acct__body">
              <span class="tw-acct__name">{if $twAcRTL}أرصدتي{else}Mes avoirs{/if}</span>
              <span class="tw-acct__desc">{if $twAcRTL}الاطلاع على رصيدي وأرصدتي{else}Voir mon solde et mes avoirs{/if}</span>
            </span>
            <span class="tw-acct__go" aria-hidden="true">
              <svg class="arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            </span>
          </a>
        </li>
      {/if}

      {if $configuration.return_enabled && !$configuration.is_catalog}
        <li>
          <a class="tw-acct__tile" id="returns-link" href="{$urls.pages.order_follow}">
            <span class="tw-acct__ico" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M9 14H5v4"/><path d="M5 14a7 7 0 1 0 2-5"/></svg>
            </span>
            <span class="tw-acct__body">
              <span class="tw-acct__name">{if $twAcRTL}مرتجعاتي{else}Mes retours{/if}</span>
              <span class="tw-acct__desc">{if $twAcRTL}متابعة طلبات الإرجاع{else}Suivre mes demandes de retour{/if}</span>
            </span>
            <span class="tw-acct__go" aria-hidden="true">
              <svg class="arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            </span>
          </a>
        </li>
      {/if}

    </ul>

    {* §1 and §6: « Mes informations » is the profile, this is the RGPD desk.
       The brief asks for one of the two — merge them or tell them apart — and
       a separate, plainly labelled row is the one that keeps the export where
       a customer can find it. *}
    {if $twAcGdpr != $twAcHook}
    <a class="tw-acct__rgpd" id="psgdpr-link" href="{$twAcGdpr|escape:'html':'UTF-8'}">
      <span class="tw-acct__ico tw-acct__ico--sm" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 5 6v5c0 4.4 3 8.3 7 10 4-1.7 7-5.6 7-10V6l-7-3Z"/><path d="m9.2 12 2 2 3.6-3.8"/></svg>
      </span>
      <span class="tw-acct__body">
        <span class="tw-acct__name">{if $twAcRTL}بياناتي الشخصية{else}Mes données personnelles{/if}</span>
        <span class="tw-acct__desc">{if $twAcRTL}تصدير بياناتي وممارسة حقوقي (RGPD){else}Exporter mes données et exercer mes droits (RGPD){/if}</span>
      </span>
      <span class="tw-acct__go" aria-hidden="true">
        <svg class="arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
      </span>
    </a>
    {/if}

    {if $twAcExtra|strip_tags|trim}
      <div class="tw-acct__more links">{$twAcExtra nofilter}</div>
    {/if}

    <div class="tw-acct__foot">
      <a class="tw-acct__shop" href="{$link->getCategoryLink($twiza_map.marketplace|default:2)}">
        <span class="tw-acct__ico tw-acct__ico--plain" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M6 7h12l-1 13H7L6 7Z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg>
        </span>
        <span class="tw-acct__body">
          <span class="tw-acct__name">{if $twAcRTL}متابعة التسوق{else}Continuer mes achats{/if}</span>
          <span class="tw-acct__desc tw-acct__desc--accent">{if $twAcRTL}اكتشاف السوق{else}Découvrir la marketplace{/if}</span>
        </span>
        <span class="tw-acct__go" aria-hidden="true">
          <svg class="arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
        </span>
      </a>

      <a class="tw-acct__logout" href="{$urls.actions.logout}">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 12H4"/><path d="M7.5 8.5 4 12l3.5 3.5"/><path d="M13 4h5a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-5"/></svg>
        <span>{if $twAcRTL}تسجيل الخروج{else}Se déconnecter{/if}</span>
      </a>
    </div>

  </div>
{/block}

{block name='page_footer'}{/block}
