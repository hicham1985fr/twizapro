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
*  @author    PrestaShop SA <contact@prestashop.com>
*  @copyright 2007-2016 PrestaShop SA
*  @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
*  International Registered Trademark & Property of PrestaShop SA
*}

<section  class="cpcategorylist">
	<div class="cpcategory-container container">		
		<div class="products-section-title">
			<h2 class="title">{l s='Shop by Categories' mod='cp_categorylist'}</h2>
			<span class="sub-title">{l s='Check out all the feature categories for simple product discovery' mod='cp_categorylist'}</span>
		</div>						
		<div id="spe_res">
			<div class="products">
				{if isset($cpcategoryinfos) && $cpcategoryinfos}
					{assign var='sliderFor' value=6}
					{assign var='productCount' value=count($cpcategoryinfos)}					
					{$categorycount=0}
					
					{if  $productCount >= $sliderFor}
						<div class="customNavigation">
							<i class="btn prev cat_prev">&nbsp;</i>
							<i class="btn next cat_next">&nbsp;</i>
						</div>
					{/if}

					{if $productCount >= $sliderFor}
					<div id="cpcategorylist-carousel" class="cp-carousel product_list product_slider_grid">
					{else}
					<div id="cpcategorylist" class="product_list grid row gridcount product_slider_grid">
					{/if}			
					{foreach from=$cpcategoryinfos item=cpcategoryinfo}
						<article>
							<div class="categoryblock{$categorycount} categoryblock item">
								<div class="block_content">
								{if isset($cpcategoryinfo.cate_id) && $cpcategoryinfo.cate_id}
										{if $cpcategoryinfo.id == $cpcategoryinfo.cate_id.id_category}
										    <div class="cat-img">
												<a href="{$cpcategoryinfo.category_url|escape:'htmlall':'UTF-8'}" class="categoryimage" >
													<img src="{$image_url}/{$cpcategoryinfo.cate_id.image}?v121" src="{$urls.img_url}megnor/home_default_loading.gif?v121" alt="{$cpcategoryinfo.name}" class="img-responsive lazyload"	width="100%" height="100%"/>
												</a>
											</div>
											{else}
											<div class="cat-img">
												<a href="{$cpcategoryinfo.category_url|escape:'htmlall':'UTF-8'}" class="categoryimage" >
												<img data-src="{$urls.no_picture_image.bySize.home_default.url}" src="{$urls.img_url}megnor/home_default_loading.gif" alt="{$cpcategoryinfo.name}" class="img-responsive lazyload" width="100%" height="100%"/>
												</a>
											</div>
										{/if}

										{else}
										    <div class="cat-img">
											<a href="{$cpcategoryinfo.category_url|escape:'htmlall':'UTF-8'}" class="categoryimage" >
												<img data-src="{$urls.no_picture_image.bySize.home_default.url}" src="{$urls.img_url}megnor/home_default_loading.gif"  alt="{$cpcategoryinfo.name}" class="img-responsive lazyload" width="100%" height="100%"/>
											</a>
											</div>
									{/if}
									<div class="categorylist">
										<div class="cate-heading">
											<a href="{$cpcategoryinfo.category_url|escape:'htmlall':'UTF-8'}">{$cpcategoryinfo.name}</a>
											<a class="cate-pro-count" href="{$cpcategoryinfo.category_url|escape:'htmlall':'UTF-8'}">{l s='Items' mod='cp_categorylist'}({$cpcategoryinfo.cate_pro_count})</a>
										</div>
										{*
										{if count($cpcategoryinfo.child_cate) > 0}
										<ul class="subcategory">
											{$categorychildcount = 1}
											{foreach $cpcategoryinfo.child_cate item=child}
												{if $categorychildcount <=5}
													<li>
														<a href="{$link->getCategoryLink({$child.id_category},{$child.link_rewrite})}">{$child.name}</a>
													</li>
												{/if}
												{$categorychildcount = $categorychildcount + 1}
											{/foreach}
										</ul>
										<div class="cate-btn">
											<a href="{$cpcategoryinfo.category_url|escape:'htmlall':'UTF-8'}" class="btn">
												{l s='View More' mod='cp_categorylist'}
											</a>
										</div>
										{/if}
										*}
										
									</div>
								</div>
							</div>
						</article>
						{$categorycount = $categorycount + 1}
					{/foreach}
				</div>
					{else}
					<div class="alert alert-info">{l s='No Category is Selected.' mod='cp_categorylist'}</div>
				{/if}
			</div>			
		</div>
	</div>
</section>