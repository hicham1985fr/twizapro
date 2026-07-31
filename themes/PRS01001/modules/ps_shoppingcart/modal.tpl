{**
 * 2007-2017 PrestaShop
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License 3.0 (AFL-3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade PrestaShop to newer
 * versions in the future. If you wish to customize PrestaShop for your
 * needs please refer to http://www.prestashop.com for more information.
 *
 * @author    PrestaShop SA <contact@prestashop.com>
 * @copyright 2007-2017 PrestaShop SA
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 * International Registered Trademark & Property of PrestaShop SA
 *}
<div id="blockcart-modal" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="myModalLabel" aria-hidden="true">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true">&times;</span>
        </button>
        <h4 class="modal-title h6 text-xs-center" id="myModalLabel"><i class="material-icons">&#xE876;</i>{l s='Product successfully added to your shopping cart' d='Shop.Theme.Global'}</h4>
      </div>
      <div class="modal-body">
        <div class="row">
          <div class="col-md-6 divide-right">
            <div class="row">
              <div class="col-md-6">
                {if $product.default_image}
                  <img
                    data-src="{$product.default_image.medium.url|escape:'htmlall':'UTF-8'}"
                    src="{$urls.img_url|escape:'htmlall':'UTF-8'}megnor/home_default_loading.gif"
                    height="{$product.default_image.medium.height|escape:'htmlall':'UTF-8'}"
                    width="{$product.default_image.medium.width|escape:'htmlall':'UTF-8'}"
                    data-full-size-image-url="{$product.default_image.large.url|escape:'htmlall':'UTF-8'}"
                    title="{$product.default_image.legend|escape:'htmlall':'UTF-8'}"
                    alt="{$product.default_image.legend|escape:'htmlall':'UTF-8'}"
                    loading="lazy"
                    class="product-image lazyload"
                  >
                {else}
                  <img
                    data-src="{$urls.no_picture_image.bySize.medium_default.url|escape:'htmlall':'UTF-8'}"
                    src="{$urls.img_url|escape:'htmlall':'UTF-8'}megnor/home_default_loading.gif"
                    height="{$urls.no_picture_image.bySize.medium_default.height|escape:'htmlall':'UTF-8'}"
                    width="{$urls.no_picture_image.bySize.medium_default.width|escape:'htmlall':'UTF-8'}"
                    loading="lazy"
                    class="product-image lazyload"
                  />
                {/if}
              </div>
              <div class="col-md-6">
                <h6 class="h6 product-name">{$product.name|escape:'htmlall':'UTF-8'}</h6>
                <p>{$product.price|escape:'htmlall':'UTF-8'}</p>
                {hook h='displayProductPriceBlock' product=$product type="unit_price"}
                {foreach from=$product.attributes item="property_value" key="property"}
                <span class="{$property|escape:'htmlall':'UTF-8'}"><strong>{l s='%label%:' sprintf=['%label%' => $property] d='Shop.Theme.Global'}</strong> {$property_value|escape:'htmlall':'UTF-8'}</span><br>
                {/foreach}
                <p><strong>{l s='Quantity:' d='Shop.Theme.Global'}</strong>&nbsp;{$product.cart_quantity|escape:'htmlall':'UTF-8'}</p>
              </div>
            </div>
          </div>
          <div class="col-md-6">
            <div class="cart-content">
              {if $cart.products_count > 1}
                <p class="cart-products-count">{l s='There are %products_count% items in your cart.' sprintf=['%products_count%' => $cart.products_count] d='Shop.Theme.Global'}</p>
              {else}
                <p class="cart-products-count">{l s='There is %products_count% item in your cart.' sprintf=['%products_count%' =>$cart.products_count] d='Shop.Theme.Checkout'}</p>
              {/if}
              <p><span class="label">{l s='Subtotal:' d='Shop.Theme.Checkout'}</span>&nbsp;<span class="subtotal value">{$cart.subtotals.products.value|escape:'htmlall':'UTF-8'}</span></p>
              {if $cart.subtotals.shipping.value}
                <p><span>{l s='Shipping:' d='Shop.Theme.Checkout'}</span>&nbsp;<span class="shipping value">{$cart.subtotals.shipping.value|escape:'htmlall':'UTF-8'} {hook h='displayCheckoutSubtotalDetails' subtotal=$cart.subtotals.shipping}</span></p>
              {/if}

              {if !$configuration.display_prices_tax_incl && $configuration.taxes_enabled}
                <p><span>{$cart.totals.total.label|escape:'htmlall':'UTF-8'}&nbsp;{$cart.labels.tax_short|escape:'htmlall':'UTF-8'}</span>&nbsp;<span>{$cart.totals.total.value|escape:'htmlall':'UTF-8'}</span></p>
                <p class="product-total"><span class="label">{$cart.totals.total_including_tax.label|escape:'htmlall':'UTF-8'}</span>&nbsp;<span class="value">{$cart.totals.total_including_tax.value|escape:'htmlall':'UTF-8'}</span></p>
              {else}
                <p class="product-total"><span class="label">{$cart.totals.total.label|escape:'htmlall':'UTF-8'}&nbsp;{if $configuration.taxes_enabled}{$cart.labels.tax_short|escape:'htmlall':'UTF-8'}{/if}</span>&nbsp;<span class="value">{$cart.totals.total.value|escape:'htmlall':'UTF-8'}</span></p>
              {/if}

              {if $cart.subtotals.tax}
                <p class="product-tax">{l s='%label%:' sprintf=['%label%' => $cart.subtotals.tax.label] d='Shop.Theme.Global'}&nbsp;<span class="value">{$cart.subtotals.tax.value|escape:'htmlall':'UTF-8'}</span></p>
              {/if}
          
              <div class="cart-content-btn">
              <button type="button" class="btn btn-secondary btn-primary" data-dismiss="modal">{l s='Continue shopping' d='Shop.Theme.Global'}</button>
              <a href="{$cart_url|escape:'htmlall':'UTF-8'}" class="btn btn-primary"><i class="material-icons">&#xE876;</i>{l s='proceed to checkout' d='Shop.Theme.Global'}</a>
            
 </div>
</div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
