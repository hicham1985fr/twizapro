{*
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
*  @author    PrestaShop SA <contact@prestashop.com>
*  @copyright 2007-2017 PrestaShop SA
*  @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
*  International Registered Trademark & Property of PrestaShop SA
*}
<section id="cpcategorytabs" class="tabs products_block clearfix"> 
	<div class="container">		
		<div class="products-section-title">					
			<h2 class="title">{l s='Shop By Categories' mod='cp_categoryproductsslider'}</h2>			
			<span class="sub-title">{l s='Check out our collection of the top Category Products that encourage conversion' mod='cp_categoryproductsslider'}</span>
		</div>
	 	<div class="cpcategory-content">
			<ul id="cpcategory-tabs" class="nav nav-tabs clearfix">
			{$count=0}
			{foreach from=$cpcategoryproductssliderinfos item=cpcategoryproductssliderinfo}
				<li class="nav-item">
					<a href="#tab_{$cpcategoryproductssliderinfo.id}" data-toggle="tab" class="nav-link {if $count == 0}active{/if}">{$cpcategoryproductssliderinfo.name}</a>
				</li>
				{$count= $count+1}
			{/foreach}
			</ul>
		</div>

		<div class="tab-content">
		<div id="spe_res">				
			{$tabcount=0}
				{foreach from=$cpcategoryproductssliderinfos item=cpcategoryproductssliderinfo}
					<div id="tab_{$cpcategoryproductssliderinfo.id}" class="category-tab-content {if $tabcount == 0}active{/if}">
												
							{if isset($cpcategoryproductssliderinfo.product) && $cpcategoryproductssliderinfo.product}
							{assign var='sliderFor' value=1}
							{assign var='productCount' value=count($cpcategoryproductssliderinfo.product)}
							<div class="categorylist-block">
								{*	
								{if isset($cpcategoryproductssliderinfo.cate_id) && $cpcategoryproductssliderinfo.cate_id}
									{if $cpcategoryproductssliderinfo.id == $cpcategoryproductssliderinfo.cate_id.id_category}
										<div class="categoryimage">
											<img data-src="{$image_url}/{$cpcategoryproductssliderinfo.cate_id.image}" alt="" class="category_img lazyload"/>
										</div>									
									{else}	
										<div class="category-image">
											<img data-src="{$image_url}/categoryslider_placeholder.jpg" alt="{$cpcategoryproductssliderinfo.name}" class="category_img lazyload"/>
										</div>
									{/if}						
								{else}
									<div class="category-image">
										<img data-src="{$image_url}/categoryslider_placeholder.jpg" alt="{$cpcategoryproductssliderinfo.name}" class="category_img lazyload"/>
									</div>
								{/if}   
								*}

								<div class="products">
								<div class="products-section-title">
							<h2 class="title">{$cpcategoryproductssliderinfo.name}</h2>
							<span class="short-details">{l s='Check out our collection of the top Featured Products that encourage conversion.' mod='cp_featuredproducts'}</span>
						</div>
									{if $slider == 1 && $productCount >= $sliderFor}
									<div id="cpcategory{$cpcategoryproductssliderinfo.id}-carousel" class="cp-carousel product_list product_slider_grid" data-catid="{$cpcategoryproductssliderinfo.id}">
									{else}
									<div id="cpcategory{$cpcategoryproductssliderinfo.id}" class="product_list grid product_slider_grid" data-catid="{$cpcategoryproductssliderinfo.id}">
									{/if}
								
										{foreach from=$cpcategoryproductssliderinfo.product item='product'}
											<article class="{if $slider == 1 && $productCount >= $sliderFor}item{else}product_item col-xs-12 col-sm-6 col-md-4 col-lg-3{/if}">
												{include file="catalog/_partials/miniatures/product.tpl" product=$product}
											</article>
										{/foreach}
										{if $slider == 0}
											<article class="loadmore">
												<div class="cp-message"><i class="material-icons">&#xE811;</i>{l s='No more products found!' mod='cp_categoryproductsslider'}</div>
												<button class="btn btn-default gridcount btn-primary">{l s='View More' mod='cp_categoryproductsslider'}</button>
											</article>
										{/if}
									</div>
									{if $slider == 1 && $productCount >= $sliderFor}
										<div class="customNavigation">
											<i class="btn prev cpcategory_prev">&nbsp;</i>
											<i class="btn next cpcategory_next">&nbsp;</i>
										</div>
									{/if}			
								</div>
							</div>
							{else}
								<div class="alert alert-info">{l s='No Products in current tab at this time.' mod='cp_categoryproductsslider'}</div>
							{/if}
					</div> 
				{$tabcount= $tabcount+1}
			{/foreach}
		</div>
		</div>
	</div>
</section>