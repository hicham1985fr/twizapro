{**
 * TWIZA Clair — cart override: icon + count badge in header, dropdown preserved.
 * Keeps .blockcart.cart-preview, data-refresh-url, .header/.body so core JS works.
 *}
<div id="blockcart-wrapper">
  <div class="blockcart cart-preview tw-cart-block{if $cart.products_count > 0} active{/if}" data-refresh-url="{$refresh_url}">
    <div class="header">
      <a class="tw-cart-link" rel="nofollow" href="{$cart_url}" aria-label="{l s='Cart' d='Shop.Theme.Actions'}">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8h12l-1 12H7L6 8Z"></path><path d="M9 8V6a3 3 0 0 1 6 0v2"></path></svg>
        <span class="tw-cart-badge{if $cart.products_count > 0} show{/if}">{$cart.products_count}</span>
        <span class="tw-cart-srtext">{$cart.summary_string}</span>
      </a>
    </div>
    <div class="body">
      <ul>
        {foreach from=$cart.products item=product}
          <li>{include 'module:ps_shoppingcart/ps_shoppingcart-product-line.tpl' product=$product}</li>
        {/foreach}
      </ul>
      {* `amount` is the raw float — 8000 — and `value` is the formatted price,
         « 8 000,00 Dh ». The presenter also writes « gratuit » into the shipping
         `value` when it costs nothing, which the number could never say. *}
      <div class="cart-subtotals">
        {foreach from=$cart.subtotals item="subtotal"}
          {if isset($subtotal.type, $subtotal.label, $subtotal.value)}
            <div class="{$subtotal.type}">
              <span class="label">{$subtotal.label}</span>
              <span class="value">{$subtotal.value}</span>
            </div>
          {/if}
        {/foreach}
      </div>
      <div class="cart-total">
        <span class="label">{$cart.totals.total.label}</span>
        <span class="value">{$cart.totals.total.value}</span>
      </div>
    </div>
  </div>
</div>
