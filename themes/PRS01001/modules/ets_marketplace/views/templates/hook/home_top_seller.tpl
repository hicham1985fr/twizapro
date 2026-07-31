{*
 * Copyright ETS Software Technology Co., Ltd
 *
 * NOTICE OF LICENSE
 *
 * This file is not open source! Each license that you purchased is only available for 1 website only.
 * If you want to use this file on more websites (or projects), you need to purchase additional licenses.
 * You are not allowed to redistribute, resell, lease, license, sub-license or offer our resources to any third party.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade PrestaShop to newer
 * versions in the future.
 *
 * @author ETS Software Technology Co., Ltd
 * @copyright  ETS Software Technology Co., Ltd
 * @license    Valid for 1 website (or project) for each purchase of license
*}

{if isset($top_sellers) && $top_sellers}
    <section class="brands">
        <div class="container">
            <div class="products-section-title">
                <h2 class="title">{l s='Acheter par Vendeurs populaires' mod='ets_marketplace'}</h2>
                <span class="sub-title">{l s='Découvrez les créations uniques des artisans les plus appréciés.' mod='ets_marketplace'}</span>
            </div>
            <div class="products">
                {if $top_sellers}
                    <div id="brand-grid" class="brand_grid product_list grid row gridcount">
                        {foreach from=$top_sellers item=seller}
                            <article class="product_item col-xs-12 col-sm-4 col-md-3">
                                <div class="brand-area">
                                    <div class="brand-image">
                                        <a href="{$seller.link|escape:'html':'UTF-8'}" title="{$seller.shop_name|escape:'html':'UTF-8'}">
                                            <img class="lazyload"
                                                 data-src="{$link->getMediaLink("`$smarty.const.__PS_BASE_URI__`img/mp_seller/`$seller.shop_logo|escape:'html':'UTF-8'`")}"
                                                 src="{$urls.img_url}megnor/home_default_brand_loading.gif"
                                                 alt="{$seller.shop_name|escape:'html':'UTF-8'}" width="100%" height="100%"/>
                                        </a>
                                    </div>
                                    <span class="h3 product-title" itemprop="name">
                                        <a class="product-name" itemprop="url"
                                           href="{$seller.link|escape:'html':'UTF-8'}" title="{$seller.shop_name|escape:'html':'UTF-8'}"
                                           title="{$seller.shop_name|escape:'html':'UTF-8'}">
                                            {$seller.shop_name|escape:'html':'UTF-8'}
                                        </a>
                                    </span>
                                </div>
                            </article>
                        {/foreach}
                    </div>
                {else}
                    <p>{l s='No sellers' mod='ets_marketplace'}</p>
                {/if}
            </div>
        </div>
    </section>
{/if}
