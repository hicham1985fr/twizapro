{**
 * TWIZA — the body of the favourites drawer.
 *
 * Fetched by twizacontent's `favorites` front controller and dropped into the
 * drawer the theme's header renders. Three states, and only ever one of them:
 * a guest is invited to sign in, an empty list is invited to go shopping, and
 * a filled one lists its pieces.
 *
 * The « Ajouter au panier » button is a REAL form posting to the cart with
 * data-button-action="add-to-cart". themes/core.js binds that attribute
 * delegated on <body>, so it works on markup injected long after page load,
 * serialises the form, posts it and emits updateCart — which is what refreshes
 * the header's cart badge. Do not turn it into a bespoke fetch().
 *
 * Strings are an inline FR/AR dictionary, the same convention the header, the
 * footer and the bespoke pages use: the catalogue has no Arabic for these and
 * {l s=} would render them in English on the Arabic site.
 *
 * Nothing global is available here — this template is fetched from
 * postProcess(), before FrontController assigns $language, $urls or
 * $static_token. Every value comes from the controller.
 *}
{if $fav_rtl}
  {assign var=fT value=[
    'signin_h'  => 'سجّلوا الدخول لتجدوا مفضلاتكم',
    'signin_p'  => 'قطعكم المفضلة تنتظركم في فضائكم على TWIZA.',
    'signin'    => 'تسجيل الدخول',
    'register'  => 'إنشاء حساب',
    'empty_h'   => 'قائمة المفضلة فارغة',
    'empty_p'   => 'أضيفوا القطع التي تعجبكم بالنقر على القلب.',
    'discover'  => 'اكتشفوا إبداعاتنا',
    'add'       => 'أضف إلى السلة',
    'see'       => 'اطّلع على المنتج',
    'remove'    => 'أزل من المفضلة'
  ]}
{else}
  {assign var=fT value=[
    'signin_h'  => 'Connectez-vous pour retrouver vos favoris',
    'signin_p'  => 'Vos coups de cœur vous attendent dans votre espace TWIZA.',
    'signin'    => 'Se connecter',
    'register'  => 'Créer un compte',
    'empty_h'   => 'Votre liste de favoris est vide',
    'empty_p'   => 'Ajoutez les pièces qui vous plaisent en cliquant sur le cœur.',
    'discover'  => 'Découvrir nos créations',
    'add'       => 'Ajouter au panier',
    'see'       => 'Voir la pièce',
    'remove'    => 'Retirer des favoris'
  ]}
{/if}

{if !$fav_logged}

  <div class="tw-fav__state">
    <span class="tw-fav__state-icon" aria-hidden="true">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20s-7-4.6-7-9.3A3.7 3.7 0 0 1 12 8a3.7 3.7 0 0 1 7-2.3c0 4.7-7 9.3-7 9.3Z"></path></svg>
    </span>
    <p class="tw-fav__state-h">{$fT.signin_h}</p>
    <p class="tw-fav__state-p">{$fT.signin_p}</p>
    <a class="tw-fav__btn tw-fav__btn--solid" href="{$fav_login_url|escape:'html':'UTF-8'}">{$fT.signin}</a>
    <a class="tw-fav__btn" href="{$fav_register_url|escape:'html':'UTF-8'}">{$fT.register}</a>
  </div>

{elseif !$fav_products|count}

  <div class="tw-fav__state">
    <span class="tw-fav__state-icon" aria-hidden="true">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20s-7-4.6-7-9.3A3.7 3.7 0 0 1 12 8a3.7 3.7 0 0 1 7-2.3c0 4.7-7 9.3-7 9.3Z"></path></svg>
    </span>
    <p class="tw-fav__state-h">{$fT.empty_h}</p>
    <p class="tw-fav__state-p">{$fT.empty_p}</p>
    <a class="tw-fav__btn tw-fav__btn--solid" href="{$fav_shop_url|escape:'html':'UTF-8'}">{$fT.discover}</a>
  </div>

{else}

  <ul class="tw-fav__list">
    {foreach from=$fav_products item=p}
      <li class="tw-fav__row" data-fav-row="{$p.id_product|intval}">

        <a class="tw-fav__thumb" href="{$p.url}" aria-label="{$fT.see}">
          {if $p.cover}
            <img src="{$p.cover.bySize.small_default.url}" alt="{$p.name|escape:'html':'UTF-8'}" loading="lazy" width="98" height="98">
          {else}
            <img src="{$p.default_image.bySize.small_default.url|default:''}" alt="{$p.name|escape:'html':'UTF-8'}" loading="lazy" width="98" height="98">
          {/if}
        </a>

        <div class="tw-fav__col">
          {* dir="auto" so a Latin product name inside the Arabic drawer is laid
             out as its own LTR run — same reason as the product card. *}
          <a class="tw-fav__name" href="{$p.url}" dir="auto">{$p.name|truncate:52:'…'}</a>

          {if !empty($p.cooperatives)}
            <span class="tw-fav__coop">{$p.cooperatives[0].name|escape:'html':'UTF-8'}</span>
          {/if}

          {if $p.show_price}
            <span class="tw-fav__price">
              {if $p.has_discount}<del>{$p.regular_price}</del> {/if}{$p.price}
            </span>
          {/if}

          {if !empty($p.add_to_cart_url)}
            <form class="tw-fav__addform" action="{$fav_cart_url|escape:'html':'UTF-8'}" method="post">
              <input type="hidden" name="token" value="{$fav_token|escape:'html':'UTF-8'}">
              <input type="hidden" name="id_product" value="{$p.id_product|intval}">
              <input type="hidden" name="id_product_attribute" value="{$p.id_product_attribute|intval}">
              <input type="hidden" name="qty" value="1">
              <button class="tw-fav__add" type="submit" data-button-action="add-to-cart">{$fT.add}</button>
            </form>
          {else}
            <a class="tw-fav__add" href="{$p.url}">{$fT.see}</a>
          {/if}
        </div>

        <button class="tw-fav__remove" type="button"
                data-fav-remove="{$p.id_product|intval}"
                aria-label="{$fT.remove}" title="{$fT.remove}">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"></path></svg>
        </button>

      </li>
    {/foreach}
  </ul>

{/if}
