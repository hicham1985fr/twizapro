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
*  @author PrestaShop SA <contact@prestashop.com>
*  @copyright  2007-2017 PrestaShop SA
*  @license    http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
*  International Registered Trademark & Property of PrestaShop SA
*}

<section class="special-products">
   <div class="special_container container">
      <div class="products-section-title">
         <h2 class="title">{l s='Best deal of the week' mod='cp_specialsproducts'}</h2>
         <span class="sub-title">{l s='Check out our collection of the finest offer never seen this before on the newest products' mod='cp_specialsproducts'}</span>
      </div>
            
      <div class="special_inner">         
         <div id="spe_res">
            <div class="products">
               {assign var='sliderFor' value=3} <!-- Define Number of product for SLIDER -->
               {assign var='productCount' value=0}
               {if $slider == 1 && $no_prod >= $sliderFor}
                     <div class="product-carousel">   
                     <div id="special-carousel" class="cp-carousel product_list">        
                     {else}
                     <div id="special-grid" class="special_grid product_list grid row gridcount">          
                  {/if}
                  {foreach from=$products item="product"}
                  {$productCount=$productCount+1}
                     <article class="{if $slider == 1 && $no_prod >= $sliderFor}item{else}product_item col-xs-12 col-sm-12 col-md-12 col-lg-12 col-xl-6{/if}">    
                        {include file="catalog/_partials/miniatures/product-specialproduct.tpl" product=$product}
                     </article>
                  {/foreach}
                  {if $slider == 0}
                     <article class="loadmore">
                        <div class="cp-message"><i class="material-icons">&#xE811;</i>{l s='No more products found!' mod='cp_specialsproducts'}</div>
                        <button class="btn btn-default gridcount">{l s='View More' mod='cp_specialsproducts'}</button>
                     </article>
                  {/if}
                     </div>
                     {if $slider == 1 && $no_prod >= $sliderFor}
                     </div>
                     {/if}
            </div>
         </div>
      </div>
      {if $slider == 1 && $no_prod >= $sliderFor}
         <div class="customNavigation">
            <i class="btn prev special_prev"></i>
            <i class="btn next special_next"></i>
         </div>
      {/if}
   </div>
</section>