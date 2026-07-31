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
*  @author PrestaShop SA <contact@prestashop.com>
 * @copyright 2007-2017 PrestaShop SA
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
*  International Registered Trademark & Property of PrestaShop SA
*}
<section class="productscategory-products clearfix">
	<div class="products-section-title">
		<h2 class="title">
			{if $products|@count == 1}
				{l s='%s other product in the same category:' sprintf=[$products|@count] d='Modules.Categoryproducts.Shop'}
			{else}
				{l s='%s other products in the same category:' sprintf=[$products|@count] d='Modules.Categoryproducts.Shop'}
			{/if}
		</h2>
	</div>  
	{assign var='sliderFor' value=1} <!-- Define Number of product for SLIDER -->
	{assign var='productCount' value=count($products)} 
	{if $productCount >= $sliderFor}
		<div class="customNavigation">
			<i class="btn prev productscategory_prev">&nbsp;</i>
			<i class="btn next productscategory_next">&nbsp;</i>
		</div>
	{/if}
  	<div id="spe_res">
		<div class="products">		
			
			{if $productCount >= $sliderFor}
				<div id="productscategory-carousel" class="tm-carousel product_list">
			{else}
				<div id="productscategory-grid" class="productscategory_grid product_list grid row gridcount">
			{/if}
		
			{foreach from=$products item="product"}
				<article class="{if $productCount >= $sliderFor}item{else}product_item col-xs-12 col-sm-6 col-md-4 col-lg-3{/if}">
					{include file="catalog/_partials/miniatures/product.tpl" product=$product}
				</article>
			{/foreach}
			</div>
		</div>
	</div>
	
</section>
