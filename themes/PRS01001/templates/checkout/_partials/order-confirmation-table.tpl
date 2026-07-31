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
<div id="order-items" class="col-md-8">

  {block name='order_items_table_head'}
      <h3 class="card-title h3 col-md-6 col-12">{l s='Order items' d='Shop.Theme.Checkout'}</h3>
      <h3 class="card-title h3 col-md-2 text-md-center _desktop-title">{l s='Unit price' d='Shop.Theme.Checkout'}</h3>
      <h3 class="card-title h3 col-md-2 text-md-center _desktop-title">{l s='Quantity' d='Shop.Theme.Checkout'}</h3>
      <h3 class="card-title h3 col-md-2 text-md-center _desktop-title">{l s='Total products' d='Shop.Theme.Checkout'}</h3>
  {/block}

  <div class="order-confirmation-table">

    {block name='order_confirmation_table'}
      {foreach from=$products item=product}
        <div class="order-line row">
          <div class="col-sm-2 col-xs-3">
            <span class="image">
              {if !empty($product.default_image)}
                <img data-src="{$product.default_image.medium.url|escape:'htmlall':'UTF-8'}" src="{$urls.img_url|escape:'htmlall':'UTF-8'}megnor/home_default_loading.gif" class="lazyload" loading="lazy" />
              {else}
                <img class="lazyload" data-src="{$urls.no_picture_image.bySize.medium_default.url|escape:'htmlall':'UTF-8'}" src="{$urls.img_url|escape:'htmlall':'UTF-8'}megnor/home_default_loading.gif" loading="lazy" />
              {/if}
            </span>
          </div>
          <div class="col-sm-4 col-xs-9 details">
            {if $add_product_link}<a href="{$product.url|escape:'htmlall':'UTF-8'}" target="_blank">{/if}
              <span>{$product.name|escape:'htmlall':'UTF-8'}</span>
            {if $add_product_link}</a>{/if}
            {if is_array($product.customizations) && $product.customizations|count}
              {foreach from=$product.customizations item="customization"}
                <div class="customizations">
                  <a href="#" data-toggle="modal" data-target="#product-customizations-modal-{$customization.id_customization|escape:'htmlall':'UTF-8'}">{l s='Product customization' d='Shop.Theme.Catalog'}</a>
                </div>
                <div class="modal fade customization-modal" id="product-customizations-modal-{$customization.id_customization|escape:'htmlall':'UTF-8'}" tabindex="-1" role="dialog" aria-hidden="true">
                  <div class="modal-dialog" role="document">
                    <div class="modal-content">
                      <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                          <span aria-hidden="true">&times;</span>
                        </button>
                        <h4 class="modal-title">{l s='Product customization' d='Shop.Theme.Catalog'}</h4>
                      </div>
                      <div class="modal-body">
                        {foreach from=$customization.fields item="field"}
                          <div class="product-customization-line row">
                            <div class="col-sm-3 col-xs-4 label">
                              {$field.label|escape:'htmlall':'UTF-8'}
                            </div>
                            <div class="col-sm-9 col-xs-8 value">
                              {if $field.type == 'text'}
                                {if (int)$field.id_module}
                                  {$field.text|escape:'htmlall':'UTF-8' nofilter}
                                {else}
                                  {$field.text|escape:'htmlall':'UTF-8'}
                                {/if}
                              {elseif $field.type == 'image'}
                                <img data-src="{$field.image.small.url|escape:'htmlall':'UTF-8'}" src="{$urls.img_url|escape:'htmlall':'UTF-8'}megnor/home_default_loading.gif" class="lazyload" loading="lazy">
                              {/if}
                            </div>
                          </div>
                        {/foreach}
                      </div>
                    </div>
                  </div>
                </div>
              {/foreach}
            {/if}
            {hook h='displayProductPriceBlock' product=$product type="unit_price"}
          </div>
          <div class="col-sm-6 col-xs-12 qty">
            <div class="row">
              <div class="col-xs-4 text-sm-center text-xs-left">{$product.price|escape:'htmlall':'UTF-8'}</div>
              <div class="col-xs-4 text-xs-center">{$product.quantity|escape:'htmlall':'UTF-8'}</div>
              <div class="col-xs-4 text-xs-center bold">{$product.total|escape:'htmlall':'UTF-8'}</div>
            </div>
          </div>
        </div>
      {/foreach}

      <hr>

      <table>
        {foreach $subtotals as $subtotal}
          {if $subtotal !== null && $subtotal.type !== 'tax' && $subtotal.label !== null}
            <tr>
              <td>{$subtotal.label|escape:'htmlall':'UTF-8'}</td>
              <td>{if 'discount' == $subtotal.type}-&nbsp;{/if}{$subtotal.value|escape:'htmlall':'UTF-8'}</td>
            </tr>
          {/if}
        {/foreach}

        {if !$configuration.display_prices_tax_incl && $configuration.taxes_enabled}
          <tr>
            <td><span class="text-uppercase">{$totals.total.label|escape:'htmlall':'UTF-8'}&nbsp;{$labels.tax_short|escape:'htmlall':'UTF-8'}</span></td>
            <td>{$totals.total.value|escape:'htmlall':'UTF-8'}</td>
          </tr>
          <tr class="total-value font-weight-bold">
            <td><span class="text-uppercase">{$totals.total_including_tax.label|escape:'htmlall':'UTF-8'}</span></td>
            <td>{$totals.total_including_tax.value|escape:'htmlall':'UTF-8'}</td>
          </tr>
        {else}
          <tr class="total-value font-weight-bold">
            <td><span class="text-uppercase">{$totals.total.label|escape:'htmlall':'UTF-8'}&nbsp;{if $configuration.taxes_enabled}{$labels.tax_short|escape:'htmlall':'UTF-8'}{/if}</span></td>
            <td>{$totals.total.value|escape:'htmlall':'UTF-8'}</td>
          </tr>
        {/if}
        {if $subtotals.tax !== null && $subtotals.tax.label !== null}
          <tr class="sub taxes">
            <td colspan="2"><span class="label">{l s='%label%:' sprintf=['%label%' => $subtotals.tax.label] d='Shop.Theme.Global'}</span>&nbsp;<span class="value">{$subtotals.tax.value|escape:'htmlall':'UTF-8'}</span></td>
          </tr>
        {/if}
      </table>
    {/block}

  </div>
</div>
