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
 <div class="featured_title">	
	<div class="products-section-title">
		<h2 class="title">{l s='Popular Products' d='Shop.Theme.Global'}</h2>
	</div>
	<section class="featured-products clearfix ps_feature">
		<div id="spe_res">
			<div class="products">
				<div class="featured_grid product_list grid row gridcount">
				{foreach from=$products item="product"}
					<article class="product_item col-xs-12 col-sm-6 col-md-4 col-lg-3">
					{include file="catalog/_partials/miniatures/product.tpl" product=$product}
					</article>
				{/foreach}
				</div>
				<a class="btn all-product-link pull-xs-left pull-md-right" href="{$allProductsLink|escape:'htmlall':'UTF-8'}">
					{l s='All products' d='Shop.Theme.Global'}<i class="material-icons">&#xE315;</i>
				</a>
			</div>
		</div>
	</section>
</div>