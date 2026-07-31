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

{if $cptestimonial.slides}
	<section class="testimonial-block-part">
		<div class="container">
			<div class="products-section-title">
			</div>		
			<div id="spe_res">
				<div id="cptestimonial" class="cp-carousel product_list">
					{foreach from=$cptestimonial.slides item=slide}
						<article class="slide cptestimonial-container">
						<div class="cptestimonial-container-inner">
							{if $slide.description}
								<div class="testimonial-banner-description">
								<span class="review-img"></span>
									{$slide.description nofilter}
								</div>
							{/if}
							<div class="testimonial-img-title">		
								<a class="testimonial-img" href="{$slide.url}" title="{$slide.title}">
									<img class="lazyload" data-src="{$slide.image_url}" alt="{$slide.title}" title="{$slide.title}" width="47" height="47"/>								
								</a>
								<span class="testi-title">{$slide.title}</span>		
							</div>
						</div>	
						</article>
						
					{/foreach}
				</div>
				<div class="customNavigation">
					<i class="btn prev cptesti_prev">&nbsp;</i>
					<i class="btn next cptesti_next">&nbsp;</i>
				</div>
			</div>
		</div>		
	</section>	
{/if}