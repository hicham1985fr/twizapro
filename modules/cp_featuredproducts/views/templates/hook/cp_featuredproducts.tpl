{**
* 2007-2017 PrestaShop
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
*  @copyright  2007-2017 PrestaShop SA
*  @license    http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
*  International Registered Trademark & Property of PrestaShop SA
*}

<section id="featured-products">
	<div class="container">
		<div class="products-section-title">
			<h2 class="title">{l s='Featured Products' mod='cp_featuredproducts'}</h2>	
			<span class="sub-title">{l s='Check out our collection of the top Featured Products that encourage conversion' mod='cp_featuredproducts'}</span>
		</div>
		<div id="spe_res">
			<div class="products">			
				{assign var='sliderFor' value=5} <!-- Define Number of product for SLIDER -->
				{assign var='productCount' value=0}
				{if $slider == 1 && $no_prod >= $sliderFor}
					<div id="feature-carousel" class="cp-carousel product_list">
				{else}
					<div id="feature-grid" class="featured_grid product_list grid row gridcount">
				{/if}
				
				{foreach from=$products item="product"}
					{$productCount=$productCount+1}
					<article class="{if $slider == 1 && $no_prod >= $sliderFor}item{else}product_item col-xs-12 col-sm-6 col-md-4 col-lg-3{/if}">
						{include file="catalog/_partials/miniatures/product.tpl" product=$product}
					</article>
				{/foreach}
				{if $slider == 0}
					<article class="loadmore">
						<div class="cp-message"><i class="material-icons">&#xE811;</i>{l s='No more products found!' mod='cp_featuredproducts'}</div>
						<button class="btn btn-default gridcount">{l s='View More' mod='cp_featuredproducts'}</button>
					</article>
				{/if}	
				</div>
				{if $slider == 1 && $productCount >= $sliderFor}
					<div class="customNavigation">
						<i class="btn prev feature_prev">&nbsp;</i>
						<i class="btn next feature_next">&nbsp;</i>
					</div>
				{/if}		
			</div>
		</div>
	</div>
</section>