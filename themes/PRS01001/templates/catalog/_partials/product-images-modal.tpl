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
<div class="modal fade js-product-images-modal" id="product-modal">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-body">
        {assign var=imagesCount value=$product.images|count}
        <figure>
          {if $product.default_image}
            <img
              class="js-modal-product-cover product-cover-modal"
              width="{$product.default_image.bySize.large_default.width|escape:'htmlall':'UTF-8'}"
              src="{$product.default_image.bySize.large_default.url|escape:'htmlall':'UTF-8'}"
              {if !empty($product.default_image.legend)}
                alt="{$product.default_image.legend|escape:'htmlall':'UTF-8'}"
                title="{$product.default_image.legend|escape:'htmlall':'UTF-8'}"
              {else}
                alt="{$product.name|escape:'htmlall':'UTF-8'}"
              {/if}
              height="{$product.default_image.bySize.large_default.height|escape:'htmlall':'UTF-8'}"
            >
          {else}
            <img src="{$urls.no_picture_image.bySize.large_default.url|escape:'htmlall':'UTF-8'}" loading="lazy" />
          {/if}
        </figure>
        <aside id="thumbnails" class="thumbnails js-thumbnails text-xs-center">
          {block name='product_images'}
            <div class="js-modal-mask mask {if $imagesCount <= 5} nomargin {/if}">
              <ul class="product-images js-modal-product-images">
                {foreach from=$product.images item=image}
                  <li class="thumb-container js-thumb-container">
                    <img
                      data-image-large-src="{$image.large.url|escape:'htmlall':'UTF-8'}"
                      class="thumb js-modal-thumb"
                      src="{$image.medium.url|escape:'htmlall':'UTF-8'}"
                      {if !empty($image.legend)}
                        alt="{$image.legend|escape:'htmlall':'UTF-8'}"
                        title="{$image.legend|escape:'htmlall':'UTF-8'}"
                      {else}
                        alt="{$product.name|escape:'htmlall':'UTF-8'}"
                      {/if}
                    >
                  </li>
                {/foreach}
              </ul>
            </div>
          {/block}
          {if $imagesCount > 5}
            <div class="arrows js-modal-arrows">
              <i class="material-icons arrow-up js-modal-arrow-up">&#xE5C7;</i>
              <i class="material-icons arrow-down js-modal-arrow-down">&#xE5C5;</i>
            </div>
          {/if}
        </aside>
      </div>
    </div><!-- /.modal-content -->
  </div><!-- /.modal-dialog -->
</div><!-- /.modal -->
