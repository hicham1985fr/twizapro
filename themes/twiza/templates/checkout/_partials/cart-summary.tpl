{**
 * Child-theme override of classic's cart-summary.tpl.
 *
 * Identical to classic except for the header strip at the top. The cart page's
 * summary got one in `cart-detailed-totals.tpl`; without the same strip here
 * the money column on checkout opened straight on « 1 article » and read as a
 * loose stack of rows rather than the card it sits in. The label is bilingual
 * inline — the same pattern the footer, the custom CMS pages and the cart
 * summary use, since the XLF milestone is still deferred.
 *}
<section id="js-checkout-summary" class="card js-cart" data-refresh-url="{$urls.pages.cart}?ajax=1&action=refresh">

  <div class="tw-sum__head">
    <span class="tw-sum__title">{if $language.iso_code == 'ar'}ملخّص الطلب{else}Récapitulatif{/if}</span>
  </div>

  <div class="card-block">
    {block name='hook_checkout_summary_top'}
      {include file='checkout/_partials/cart-summary-top.tpl' cart=$cart}
    {/block}

    {block name='cart_summary_products'}
      {include file='checkout/_partials/cart-summary-products.tpl' cart=$cart}
    {/block}

    {block name='cart_summary_subtotals'}
      {include file='checkout/_partials/cart-summary-subtotals.tpl' cart=$cart}
    {/block}
  </div>

  {block name='cart_summary_totals'}
    {include file='checkout/_partials/cart-summary-totals.tpl' cart=$cart}
  {/block}

  {block name='cart_summary_voucher'}
    {include file='checkout/_partials/cart-voucher.tpl'}
  {/block}

</section>
