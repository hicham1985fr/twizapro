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
<span class="product-quantity">{$product.quantity|escape:'htmlall':'UTF-8'}</span>
<span class="product-name">{$product.name|escape:'htmlall':'UTF-8'}</span>
<span class="product-price">{$product.price|escape:'htmlall':'UTF-8'}</span>
<a  class="remove-from-cart"
    rel="nofollow"
    href="{$product.remove_from_cart_url|escape:'htmlall':'UTF-8'}"
    data-link-action="remove-from-cart"
    title="{l s='remove from cart' d='Shop.Theme.Global'}"
>
    {l s='Remove' d='Shop.Theme.Global'}
</a>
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
                                    <span>{$field.text|escape:'htmlall':'UTF-8' nofilter}</span>
                                {elseif $field.type == 'image'}
                                    <img class="lazyload" data-src="{$field.image.small.url|escape:'htmlall':'UTF-8'}" src="{$urls.img_url|escape:'htmlall':'UTF-8'}megnor/home_default_loading.gif" loading="lazy">
                                {/if}
                            </li>
                        {/foreach}
                    </ul>
                </li>
            {/foreach}
        </ul>
    </div>
{/if}
