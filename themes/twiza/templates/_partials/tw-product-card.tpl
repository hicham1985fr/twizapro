{**
 * TWIZA Clair — one product card, shared by every homepage rail
 * (sélection, promos, nouveautés, meilleures ventes).
 *
 * Dual CTA:
 *   « Ajouter au panier » — a real cart POST. The button lives inside a
 *     <form action="{$urls.pages.cart}"> and carries
 *     data-button-action="add-to-cart", which is the contract themes/core.js
 *     binds: it serialises THIS form, appends &add=1&action=update, posts it
 *     and emits updateCart, so ps_shoppingcart refreshes the header badge.
 *     Do not rename the attribute or move the button out of the form.
 *   « Commander » — the cash-on-delivery form (#qo-box) on the product page,
 *     which is the funnel every order has gone through so far.
 *
 * add_to_cart_url is the presenter's own "can this be added straight from a
 * listing" signal: it is null for products needing a combination choice or
 * required customization (ProductListingLazyArray::getAddToCartUrl). Those
 * fall back to a link to the product page instead of a broken button.
 *
 * 2026-10-12 — AS ON ETSY (owner, Marketplace step 1). The photo carries the
 * card: square, with a second photo on hover when the product has one. Under
 * it, the name on two lines, the price (the old one struck through and the
 * saving beside it), ONE badge and the heart. No flag on the photo, no stars
 * (the shop has no reviews: owner, « قم بإخفاءها »), no maker (unchanged).
 * The two buttons above are kept, NOT deleted: they come back when BO ▸
 * Twiza Content ▸ « Cartes produit » says Oui ($twiza_card.buttons).
 *
 * Expects: $product (presented listing product).
 *}
{assign var=twcIsRTL value=false}
{if $language.iso_code == 'ar'}{assign var=twcIsRTL value=true}{/if}

{if $twcIsRTL}
  {assign var=twcAdd   value='أضف إلى السلة'}
  {assign var=twcOrder value='اطلب الآن'}
  {assign var=twcPick  value='اختر'}
{else}
  {assign var=twcAdd   value='Ajouter au panier'}
  {assign var=twcOrder value='Commander'}
  {assign var=twcPick  value='Choisir'}
{/if}

{* ⚠ 500 GUARD — do not remove. Reading `add_to_cart_url` runs core's
   ProductListingLazyArray::shouldEnableAddToCartButton(), which does
   `isset($product['attributes']) && count($product['attributes'])`. It assumes
   `attributes` is always an array. On the ORDER-CONFIRMATION page it is not:
   OrderLazyArray copies the value straight off the cart row
   (`$orderProduct['attributes'] = $cartProduct['attributes']`), and the cart
   carries it as the STRING summary « Couleur : Rouge » — empty string when the
   product has no combination. Any product that is BOTH in the order AND in the
   featured block below it then reaches `count('')` → uncaught TypeError →
   blank 500 with no output and nothing in the logs.
   It bites in Arabic and not in French because the cart row only has the key at
   all in AR; in FR it is absent, so core's own `else` branch assigns `[]`.
   Core cannot be overridden here (src/Adapter is outside the override system),
   so the fix is to not ask the question when the answer would crash: a product
   whose `attributes` is not an array simply falls back to the « Choisir » link
   to its page, which is what an un-addable product renders anyway. *}
{assign var=twcAttrsSafe value=true}
{if isset($product.attributes) && !is_array($product.attributes)}
  {assign var=twcAttrsSafe value=false}
{/if}

{assign var=twcCanAdd value=false}
{if $twcAttrsSafe && !empty($product.add_to_cart_url)}
  {if !isset($product.availability) || $product.availability != 'unavailable'}
    {assign var=twcCanAdd value=true}
  {/if}
{/if}

<article class="product" data-id-product="{$product.id_product}">
  <div class="product__media">
    {* CooperativeMaker: show a badge for each cooperative the product is assigned to.
     *
     * TEMPORARY: $twcHideCoopTag hides the maker tag on every card. It covers
     * the manufacturer fallback too — that branch is NOT a second opinion, it
     * is what renders once the cooperative branch goes quiet, and the only
     * manufacturer in the catalogue is the test record « Sous teste » on two
     * products. Hiding one without the other swaps a cooperative name for a
     * test string. Set the flag to false to bring both back. *}
    {assign var=twcHideCoopTag value=true}
    {if !$twcHideCoopTag}
      {if !empty($product.cooperatives)}
        {foreach from=$product.cooperatives item="coop"}
          <a class="product__coop-badge" href="{$coop.url|escape:'html':'UTF-8'}">{$coop.name|escape:'html':'UTF-8'}</a>
        {/foreach}
      {elseif !empty($product.manufacturer_name)}
        <span class="product__tag">{$product.manufacturer_name}</span>
      {/if}
    {/if}


    {* The heart is real: custom.4.js posts to twizacontent's favorites endpoint
       and repaints from the answer. `data-wish` carries the product id so the
       button does not depend on sitting inside its article — the drawer and any
       future layout can reuse it as is. *}
    <button class="wish" type="button" data-wish="{$product.id_product|intval}" aria-pressed="false"
            aria-label="{if $twcIsRTL}أضف إلى المفضلة{else}Ajouter aux favoris{/if}">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20s-7-4.6-7-9.3A3.7 3.7 0 0 1 12 8a3.7 3.7 0 0 1 7-2.3c0 4.7-7 9.3-7 9.3Z"></path></svg>
    </button>

    {* The medals (owner, 2026-10-12, ADR-339 step 4): the product page's
       partial at card size, hung at the top corner OPPOSITE the heart. Two at
       most, already chosen by the module; the pill below never repeats one. *}
    {if $twcIsRTL}{assign var=twcMedalLabel value='شهادات تحقّقت منها تويزا'}{assign var=twcMedalVerified value='تحقّقت منها تويزا'}
    {else}{assign var=twcMedalLabel value='Certifications vérifiées par TWIZA'}{assign var=twcMedalVerified value='vérifié par TWIZA'}{/if}
    {include file='module:twizabadges/views/templates/hook/medals.tpl'
             medals=$product.ts_medals|default:[] label=$twcMedalLabel verified=$twcMedalVerified size='card' uid="c`$product.id_product`"}

    {* The card asked for `home_default` — 250×250 — and for nothing else, on every
       screen. Every grid on this site draws it wider than that: 394px on the
       homepage, 351 in search, up to 499 at a 576px viewport. So the browser was
       inventing pixels on every card, ×1.58 on a desktop and ×3.16 on a phone,
       which is the « les photos sont pixelisées » complaint in one line of markup.

       The sharp files were already on disk — all 1412 product images have their
       `medium_default` (452) and `large_default` (800) generated. srcset just
       stops us choosing for the browser: it knows its own box and its own pixel
       density, and it picks. Nothing is regenerated, nothing changes in BO.

       The `w` descriptors are read from the image types rather than typed here,
       so redefining a type in BO ▸ Design ▸ Images keeps them honest — a lying
       descriptor is worse than no srcset at all.

       `sizes` is measured, not guessed (probe-cardw.mjs across five pages and
       thirteen viewports): ~96vw below 576px, about half the viewport up to
       991px, a ~400px box above. It overestimates on the narrower grids — the
       créations page draws 292px — and that only ever costs a tier, never
       sharpness.

       `loading="lazy"` stays, and it is what keeps the bigger files a cost paid
       per screen actually looked at rather than per page opened.

       ⚠ Build the srcset with {if}, never with a ternary inside a |cat: argument:
       `value=$s|cat:($s ? ', ' : '')` is a SmartyCompilerException, and a card
       that fails to COMPILE does not 500 — PrestaShop renders it as nothing, so
       the listing silently loses every product. *}
    {if $product.cover}
      {assign var=twcImg value=$product.cover}
    {else}
      {assign var=twcImg value=$urls.no_picture_image}
    {/if}

    {* Two srcsets, one per format. `sources` is what PrestaShop 8.2 fills once
       the `multiple_image_format` feature flag is on and PS_IMAGE_FORMAT lists
       more than jpg; it holds the same thumbnail in each configured format, and
       the .webp of a photograph on this shop weighs a fraction of the .jpg —
       431 KB → 11 KB on the worst of them, because PS_IMAGE_QUALITY is `png`
       and the "jpg" files actually hold PNG data.

       The <img> keeps the jpg set, so a browser without WebP still gets exactly
       what it got before; `sources` being empty (flag off) simply skips the
       <source> and leaves the card as it was. *}
    {assign var=twcSrcset value=''}
    {assign var=twcWebp value=''}
    {foreach from=['home_default', 'medium_default', 'large_default'] item=twcSize}
      {if !empty($twcImg.bySize[$twcSize].url) && !empty($twcImg.bySize[$twcSize].width)}
        {if $twcSrcset != ''}{assign var=twcSrcset value=$twcSrcset|cat:', '}{/if}
        {assign var=twcSrcset value=$twcSrcset|cat:$twcImg.bySize[$twcSize].url|cat:' '|cat:$twcImg.bySize[$twcSize].width|cat:'w'}
        {if !empty($twcImg.bySize[$twcSize].sources.webp)}
          {if $twcWebp != ''}{assign var=twcWebp value=$twcWebp|cat:', '}{/if}
          {assign var=twcWebp value=$twcWebp|cat:$twcImg.bySize[$twcSize].sources.webp|cat:' '|cat:$twcImg.bySize[$twcSize].width|cat:'w'}
        {/if}
      {/if}
    {/foreach}
    {assign var=twcSizes value='(max-width: 575px) 96vw, (max-width: 991px) 48vw, 400px'}

    <a href="{$product.url}" class="product__imglink">
      {* ⚠ <picture> is display:inline by default. `.product__media img` is sized
         `height:100%`, which resolves against its PARENT — so an unstyled
         <picture> between them leaves the image at its natural height and the
         card's layout collapses. `.product__media picture` is given block +
         100%/100% in twiza.4.css for exactly this reason. *}
      <picture>
        {if $twcWebp != ''}<source type="image/webp" srcset="{$twcWebp}" sizes="{$twcSizes}">{/if}
        <img src="{$twcImg.bySize.home_default.url}"
             {if $twcSrcset != ''}srcset="{$twcSrcset}" sizes="{$twcSizes}"{/if}
             alt="{if $product.cover && !empty($product.cover.legend)}{$product.cover.legend}{else}{$product.name|escape:'html'}{/if}"
             loading="lazy">
      </picture>
      {* The second photo, as Etsy turns a card over on hover. Only the first
         image that is NOT the cover, drawn at medium size (452px covers the
         square at every width this grid uses); decorative, since the cover's
         alt already names the product. CSS shows it only where a pointer can
         hover, so a phone never downloads a photo it cannot see:
         `loading="lazy"` on an element that stays display:none is never
         fetched. *}
      {assign var=twcAlt value=null}
      {if !empty($product.images) && is_array($product.images)}
        {foreach from=$product.images item=twcIm}
          {if !$twcAlt && (!$product.cover || $twcIm.id_image != $product.cover.id_image) && !empty($twcIm.bySize.medium_default.url)}
            {assign var=twcAlt value=$twcIm}
          {/if}
        {/foreach}
      {/if}
      {if $twcAlt}
        <img class="product__alt" src="{if !empty($twcAlt.bySize.medium_default.sources.webp)}{$twcAlt.bySize.medium_default.sources.webp}{else}{$twcAlt.bySize.medium_default.url}{/if}" alt="" loading="lazy" aria-hidden="true">
      {/if}
    </a>
  </div>

  <div class="product__body">
    {* dir="auto" so a Latin product name inside the Arabic page is laid out as
       its own LTR paragraph. Without it the line-clamp ellipsis is a neutral
       character, takes the paragraph direction, and jumps to the FRONT of the
       name — « …Mug en cuivre élégant » instead of « Mug en cuivre élégant… ». *}
    <h3 class="product__name"><a href="{$product.url}" dir="auto">{$product.name}</a></h3>

    <div class="product__foot">
      {if $product.show_price}
        <div class="product__price">
          <span class="product__now">{$product.price}</span>
          {if $product.has_discount}
            <span class="product__was"><del class="product__old">{$product.regular_price}</del>
            <span class="product__save">{if $product.discount_type == 'percentage'}({$product.discount_percentage}){else}({$product.discount_amount_to_display}){/if}</span></span>
          {/if}
        </div>
      {else}
        <div class="product__price"></div>
      {/if}

      {* TWIZA badges: what TWIZA says about THIS PRODUCT.
       *
       * Not its category's and not its cooperative's — the card already carries
       * a LIST of cooperatives ($product.cooperatives), and one « تعاونية
       * موثَّقة » beside this price would have to pick one of them. The module
       * hands over only what is published, already named in the page's
       * language, so this line cannot show an unverified claim by accident. *}
      {if $twcIsRTL}{assign var=twcBadgeLabel value='ما تقوله تويزا عن هذا المنتج'}
      {else}{assign var=twcBadgeLabel value='Ce que TWIZA dit de ce produit'}{/if}
      {include file='module:twizabadges/views/templates/hook/badges.tpl'
               badges=$product.ts_badges_card|default:$product.ts_badges|default:[] label=$twcBadgeLabel}

      {* No stars: the shop has no reviews, and the owner asked to hide them
         (2026-10-12). The displayProductListReviews hook is not called. *}

      {if $twiza_card.buttons|default:false}
      <div class="product__cta">
        {if $twcCanAdd}
          <form action="{$urls.pages.cart}" method="post" class="product__addform">
            <input type="hidden" name="token" value="{$static_token}">
            <input type="hidden" name="id_product" value="{$product.id_product|intval}">
            <input type="hidden" name="id_product_attribute" value="{$product.id_product_attribute|intval}">
            <input type="hidden" name="qty" value="1">
            <button class="product__add" type="submit" data-button-action="add-to-cart">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8h12l-1 11H7L6 8Z"></path><path d="M9 8V6.5a3 3 0 0 1 6 0V8"></path></svg>
              <span>{$twcAdd}</span>
            </button>
          </form>
        {else}
          <a class="product__add" href="{$product.url}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h13M13 6l6 6-6 6"></path></svg>
            <span>{$twcPick}</span>
          </a>
        {/if}

        {* The COD form is rendered by quickorder on the product page. *}
        <a class="product__order" href="{$product.url}#qo-box">{$twcOrder}</a>
      </div>
      {/if}
    </div>
  </div>
</article>
