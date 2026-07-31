{**
* 2007-2016 PrestaShop
*
* NOTICE OF LICENSE
*
* This source file is subject to the Academic Free License (AFL 3.0)
* that is bundled with this package in the file LICENSE.txt.
* It is also available through the world-wide-web at this URL:
* http://opensource.org/licenses/afl-3.0.php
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
*  @author PrestaShop SA <contact@prestashop.com>
*  @copyright  2007-2016 PrestaShop SA
*  @license    http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
*  International Registered Trademark & Property of PrestaShop SA
*}
<section class="brands">
	<div class="container">		
		<div class="products-section-title">
			<h2 class="title">{l s='Shop by Popular Brands' mod='cp_brandlogo'}</h2>
			<span class="sub-title">{l s='Check out our collection of the top Popular Brands that encourage conversion.' mod='cp_brandlogo'}</span>
		</div>				
		<div class="products">
			{if $brands}
				{assign var='sliderFor' value=1} <!-- Define Number of product for SLIDER -->
				{assign var='brandCount' value=count($brands)}
		
				{if $slider == 1 && $brandCount >= $sliderFor}
					<div class="customNavigation">
						<i class="btn prev brand_prev">&nbsp;</i>
						<i class="btn next brand_next">&nbsp;</i>
					</div>
					
					<div id="brand-carousel" class="cp-carousel product_list">
					{else}
					<div id="brand-grid" class="brand_grid product_list grid row gridcount">
				{/if}
				{foreach from=$brands item=brand name=brand_list}
					<article class="{if $slider == 1 && $brandCount >= $sliderFor}item{else}product_item col-xs-12 col-sm-4 col-md-3{/if}">
					<div class="brand-area">
						<div class="brand-image">
						<a href="{$link->getmanufacturerLink($brand['id_manufacturer'], $brand['link_rewrite'])}" title="{$brand.name}">							
							<img class="lazyload" data-src="{$link->getManufacturerImageLink($brand['id_manufacturer'])}" src="{$urls.img_url}megnor/home_default_brand_loading.gif" alt="{$brand.name}" width="100%" height="100%"/>							
						</a>
						</div>
						{if $brandname}
							<span class="h3 product-title" itemprop="name">
								<a class="product-name" itemprop="url"  href="{$link->getmanufacturerLink($brand['id_manufacturer'], $brand['link_rewrite'])}" title="{$brand.name}">{$brand.name}</a>
							</span>
						{/if}
					</div>
					</article>
				{/foreach}

				{if $slider == 0}
				<article class="loadmore">
					<div class="cp-message"><i class="material-icons">&#xE811;</i>{l s='No more brands found!' mod='cp_brandlogo'}</div>
					<button class="btn btn-default gridcount">{l s='View More' mod='cp_brandlogo'}</button>
				</article>	
				{/if}			

			</div>
				{else}
				<p>{l s='No brand' mod='cp_brandlogo'}</p>
			{/if}
		</div>
	</div>
</section>