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
{block name='pack_miniature_item'}
<article>
  <div class="card">
    <div class="pack-product-container">
      <div class="thumb-mask">
        <div class="mask">
            <a href="{$product.url|escape:'htmlall':'UTF-8'}" title="{$product.name|escape:'htmlall':'UTF-8'}">
              {if !empty($product.default_image.medium)}
          <img
                        src="{$product.default_image.medium.url|escape:'htmlall':'UTF-8'}"
                        {if !empty($product.default_image.legend)}
                          alt="{$product.default_image.legend|escape:'htmlall':'UTF-8'}"
                          title="{$product.default_image.legend|escape:'htmlall':'UTF-8'}"
                        {else}
                          alt="{$product.name|escape:'htmlall':'UTF-8'}"
                        {/if}
                        loading="lazy"
                        data-full-size-image-url="{$product.default_image.large.url|escape:'htmlall':'UTF-8'}"
          >
              {else}
                <img src="{$urls.no_picture_image.bySize.medium_default.url|escape:'htmlall':'UTF-8'}" loading="lazy" />
              {/if}
            </a>
        </div>
      </div>
      <div class="pack-product-name">
          <a href="{$product.url|escape:'htmlall':'UTF-8'}" title="{$product.name|escape:'htmlall':'UTF-8'}">
        {$product.name|escape:'htmlall':'UTF-8'}
          </a>
      </div>

        {if $showPackProductsPrice}
      <div class="pack-product-price">
        <strong>{$product.price|escape:'htmlall':'UTF-8'}</strong>
      </div>
        {/if}

      <div class="pack-product-quantity">
        <span>x {$product.pack_quantity|escape:'htmlall':'UTF-8'}</span>
      </div>
    </div>
  </div>
</article>
{/block}
