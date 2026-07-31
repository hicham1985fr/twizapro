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

{hook h='displayStCompareTopLink'}

{hook h='displayStWishlistTopLink'}

<div class="overlay"></div>
<div id="_desktop_cart">
   <div class="blockcart" data-refresh-url="{$refresh_url|escape:'htmlall':'UTF-8'}">
      <div class="header blockcart-header">
         <span class="icon_menu">
         <span class="carthome" rel="nofollow"></span>
         <span class="cart-products-counthome">{$cart.products_count|escape:'htmlall':'UTF-8'}</span>
         <span rel="nofollow" class="cart_custom"> 
            {* 
            <span class="hidden-md-down cart-shoptext">{l s='My Cart' d='Shop.Theme.Global'}</span>
            <span class="hidden-md-down cart-products-count cart-count-producttext">{l s='item' d='Shop.Theme.Global'}({$cart.products_count|escape:'htmlall':'UTF-8'}) - {$cart.totals.total.value|escape:'htmlall':'UTF-8'}</span>
            *}
            <span class="hidden-md-down cart-products-count cart-count-producttext">{$cart.totals.total.value|escape:'htmlall':'UTF-8'}</span>
         </span>			
         </span>	 				
         <div class="cart_block block exclusive">
            <div class="top-block-cart">
               <div class="toggle-title">{l s='Shopping Cart' d='Shop.Theme.Global'} ({$cart.products_count|escape:'htmlall':'UTF-8'})</div>
               <div class="close-icon">{l s='close' d='Shop.Theme.Global'}</div>
            </div>
            <div class="block_content">
               {if $cart.products_count > 0}
                  <div class="cart_block_list">
                     {foreach from=$cart.products item=product}								
                     <div class="cart-item">
                        <div class="cart-image">
                           {if $product.cover}
                              <a href="{$product.url|escape:'htmlall':'UTF-8'}"><img src="{$product.cover.bySize.cart_default.url|escape:'htmlall':'UTF-8'}" height="{$product.cover.bySize.cart_default.height|escape:'htmlall':'UTF-8'}" width="{$product.cover.bySize.cart_default.width|escape:'htmlall':'UTF-8'}" alt="{$product.name|escape:'quotes'}"></a>
                              {else}
                              <a href="{$product.url|escape:'htmlall':'UTF-8'}" class="thumbnail product-thumbnail">
                                 <img
                                    class="lazyload"
                                    data-src="{$urls.no_picture_image.bySize.cart_default.url|escape:'htmlall':'UTF-8'}"
                                    src="{$urls.img_url|escape:'htmlall':'UTF-8'}megnor/home_default_loading.gif"
                                 >
                              </a>
                           {/if}
                        </div>
                        <div class="cart-info">
                           <span class="product-name"><a href="{$product.url|escape:'htmlall':'UTF-8'}">{$product.name|truncate:30:'...'}</a></span>
                           <span class="product-quantity">{$product.quantity|escape:'htmlall':'UTF-8'}&nbsp;x</span>
                           <span class="product-price">{$product.price|escape:'htmlall':'UTF-8'}</span>
                        </div>
                        <a class = "remove-from-cart"
                              rel                         = "nofollow"
                              href                        = "{$product.remove_from_cart_url|escape:'htmlall':'UTF-8'}"
                              data-link-action            = "delete-from-cart"
                              data-id-product             = "{$product.id_product|escape:'javascript':'UTF-8'}"
                              data-id-product-attribute   = "{$product.id_product_attribute|escape:'javascript':'UTF-8'}"
                              data-id-customization        = "{$product.id_customization|escape:'javascript':'UTF-8'}"
                              >
                           <i class="material-icons pull-xs-left">delete</i>
                        </a>
                        {*
                        {if $product.customizations|count}
                        <div class="customizations">
                           <ul>
                              {foreach from=$product.customizations item='customization'}
                              <li>
                                 <span class="product-quantity">{$customization.quantity|escape:'htmlall':'UTF-8'}</span>
                                 <a href="{$customization.remove_from_cart_url|escape:'htmlall':'UTF-8'}" title="{l s='remove from cart' d='Shop.Theme.Global'}" class="remove-from-cart" rel="nofollow">{l s='Remove' d='Shop.Theme.Global'}</a>
                                 <ul>
                                    {foreach from=$customization.fields item='field'}
                                    <li>
                                       <span>{$field.label|escape:'htmlall':'UTF-8'}</span>
                                       {if $field.type == 'text'}
                                       <span>{$field.text|escape:'htmlall':'UTF-8'}</span>
                                       {else if $field.type == 'image'}
                                       <img class="lazyload" data-src="{$field.image.small.url|escape:'htmlall':'UTF-8'}" src="{$urls.img_url|escape:'htmlall':'UTF-8'}megnor/home_default_loading.gif">
                                       {/if}
                                    </li>
                                    {/foreach}
                                 </ul>
                              </li>
                              {/foreach}
                           </ul>
                        </div>
                        {/if}
                        *}
                     </div>
                     {/foreach}	
                  </div>
                  {else}
                  <div class="no-more-item">
                     <div class="no-img" ><img src="{$urls.img_url|escape:'htmlall':'UTF-8'}megnor/empty-cart.svg" width="80" height="111"></div>
                     <div class="empty-text">{l s='There are no more items in your cart' d='Shop.Theme.Global'} </div>
                     <a rel="nofollow" href="{$urls.pages.index|escape:'htmlall':'UTF-8'}" class="continue"><button type="button" class="btn btn-secondary btn-primary">{l s='Continue shopping' d='Shop.Theme.Global'}</button></a>
                  </div>
               {/if}
            </div>
            {if $cart.products_count > 0}
               <div class="card cart-summary">
                  <div class="card-block">
                     {foreach from=$cart.subtotals item="subtotal"}
                     {if $subtotal && $subtotal.value|count_characters > 0 && $subtotal.type !== 'tax'}
                     <div class="cart-summary-line" id="cart-subtotal-{$subtotal.type|escape:'htmlall':'UTF-8'}">
                        <span class="label{if 'products' === $subtotal.type} js-subtotal{/if}">
                        {if 'products' == $subtotal.type}
                        {$cart.summary_string|escape:'htmlall':'UTF-8'}
                        {else}
                        {$subtotal.label|escape:'htmlall':'UTF-8'}
                        {/if}
                        </span>
                        <span class="value">
                        {if 'discount' == $subtotal.type}-&nbsp;{/if}{$subtotal.value|escape:'htmlall':'UTF-8'}
                        </span>
                        {if $subtotal.type === 'shipping'}
                        <div><small class="value">{hook h='displayCheckoutSubtotalDetails' subtotal=$subtotal}</small></div>
                        {/if}
                     </div>
                     {/if}
                     {/foreach}
                  </div>
                  <div class="card-block">
                     {block name='cart_summary_total'}
                     {if !$configuration.display_prices_tax_incl && $configuration.taxes_enabled}
                     <div class="cart-summary-line">
                        <span class="label">{$cart.totals.total.label|escape:'htmlall':'UTF-8'}&nbsp;{$cart.labels.tax_short|escape:'htmlall':'UTF-8'}</span>
                        <span class="value">{$cart.totals.total.value|escape:'htmlall':'UTF-8'}</span>
                     </div>
                     <div class="cart-summary-line cart-total">
                        <span class="label">{$cart.totals.total_including_tax.label|escape:'htmlall':'UTF-8'}</span>
                        <span class="value">{$cart.totals.total_including_tax.value|escape:'htmlall':'UTF-8'}</span>
                     </div>
                     {else}
                     <div class="cart-summary-line cart-total">
                        <span class="label">{$cart.totals.total.label|escape:'htmlall':'UTF-8'}&nbsp;{if $configuration.taxes_enabled}{$cart.labels.tax_short|escape:'htmlall':'UTF-8'}{/if}</span>
                        <span class="value">{$cart.totals.total.value|escape:'htmlall':'UTF-8'}</span>
                     </div>
                     {/if}
                     {/block}
                     {block name='cart_summary_tax'}
                     {if $cart.subtotals.tax}
                     <div class="cart-summary-line">
                        <span class="label sub">{l s='%label%:' sprintf=['%label%' => $cart.subtotals.tax.label] d='Shop.Theme.Global'}</span>
                        <span class="value sub">{$cart.subtotals.tax.value|escape:'htmlall':'UTF-8'}</span>
                     </div>
                     {/if}
                     {/block}
                  </div>
               </div>
               <div class="checkout card-block">
                  <a rel="nofollow" href="{$cart_url|escape:'htmlall':'UTF-8'}" class="viewcart"><button type="button" class="btn btn-primary viewcart_button">{l s='View Cart' d='Shop.Theme.Global'}</button></a>
                  <a rel="nofollow" href="{$urls.pages.order_login|escape:'htmlall':'UTF-8'}" class="checkout"><button type="button" class="btn btn-primary checkout_button">{l s='CheckOut' d='Shop.Theme.Global'}</button></a>
               </div>
            {/if}
         </div>
      </div>
   </div>
</div>
