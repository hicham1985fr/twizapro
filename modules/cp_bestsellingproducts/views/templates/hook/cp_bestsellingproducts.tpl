{*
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
*  @copyright  2007-2017 PrestaShop SA
*  @license    http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
*  International Registered Trademark & Property of PrestaShop SA
*}

<section class="bestseller-products">
	<div class="container">
		<div class="products-section-title">
			<h2 class="title">{l s='Bestseller Products' mod='cp_bestsellingproducts'}</h2>
			<span class="sub-title">{l s='Check out our collection of the top Bestseller Products that encourage conversion' mod='cp_bestsellingproducts'}</span>
		</div>		
		<div id="spe_res">
			<div class="products">					
				{assign var='sliderFor' value=7} <!-- Define Number of product for SLIDER -->				
				{if $slider == 1 && $no_prod >= $sliderFor}
				<div class="customNavigation">
					<i class="btn prev bestseller_prev">&nbsp;</i>
					<i class="btn next bestseller_next">&nbsp;</i>
				</div>
				{/if}
				{if $slider == 1 && $no_prod >= $sliderFor}
				<div id="bestseller-carousel" class="cp-carousel product_list">
				{else}
				<div id="bestseller-grid" class="bestseller_grid product_list grid row gridcount">
				{/if}				
					{foreach from=$products item="product"}
						<article class="{if $slider == 1 && $no_prod >= $sliderFor}item{else}product_item col-xs-12 col-sm-6 col-md-4 col-lg-3{/if}">
							{include file="catalog/_partials/miniatures/product.tpl" product=$product}
						</article>
					{/foreach}
					{if $slider == 0}
						<article class="loadmore">
							<div class="cp-message"><i class="material-icons">&#xE811;</i>{l s='No more products found!' mod='cp_bestsellingproducts'}</div>
							<button class="btn btn-default gridcount btn-primary">{l s='View More' mod='cp_bestsellingproducts'}</button>
						</article>
					{/if}	
				</div>	
			</div>
		</div>
	</div>
</section>
