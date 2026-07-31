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
{block name='cart_summary_product_line'}
  <div class="media-left">
    <a href="{$product.url|escape:'htmlall':'UTF-8'}" title="{$product.name|escape:'htmlall':'UTF-8'}">
      {if $product.default_image}
        <img class="media-object lazyload" data-src="{$product.default_image.small.url|escape:'htmlall':'UTF-8'}" src="{$urls.img_url|escape:'htmlall':'UTF-8'}megnor/home_default_loading.gif" alt="{$product.name|escape:'htmlall':'UTF-8'}" loading="lazy">
      {else}
        <img class="lazyload" data-src="{$urls.no_picture_image.bySize.small_default.url|escape:'htmlall':'UTF-8'}" src="{$urls.img_url|escape:'htmlall':'UTF-8'}megnor/home_default_loading.gif" loading="lazy" />
      {/if}
    </a>
  </div>
  <div class="media-body">
    <span class="product-name">
        <a href="{$product.url}" target="_blank" rel="noopener noreferrer nofollow">{$product.name|escape:'htmlall':'UTF-8'}</a>
    </span>
    <span class="product-quantity">x{$product.quantity|escape:'htmlall':'UTF-8'}</span>
    <span class="product-price pull-xs-right">{$product.price|escape:'htmlall':'UTF-8'}</span>
    {hook h='displayProductPriceBlock' product=$product type="unit_price"}
 {foreach from=$product.attributes key="attribute" item="value"}
        <div class="product-line-info product-line-info-secondary text-muted">
            <span class="label">{$attribute|escape:'htmlall':'UTF-8'}:</span>
            <span class="value">{$value|escape:'htmlall':'UTF-8'}</span>
        </div>
    {/foreach}
  </div>
{/block}
