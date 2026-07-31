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

{if $cpleftbanner1.slides}
	<div id="cpleftbanner1" class="left-banner block">
		<h4 class="block_title hidden-lg-up" data-target="#left_banner_toggle" data-toggle="collapse">{l s='Left Banner' mod='cp_leftbanner1'}
		    <span class="pull-xs-right">
		      <span class="navbar-toggler collapse-icons">
		      <i class="material-icons add">&#xE313;</i>
		      <i class="material-icons remove">&#xE316;</i>
		      </span>
		    </span>
	  	</h4>
		<ul class="block_content collapse" id="left_banner_toggle">
			{foreach from=$cpleftbanner1.slides item=slide}
				<li class="slide cpleftbanner1-container">
					<a href="{$slide.url}" title="{$slide.title}">
						<img class="lazyload" src="{$slide.image_url}" alt="{$slide.title}" title="{$slide.title}" width="100%" height="100%" />
					</a>
					{if $slide.description }
						<div class="banner-description">
							{$slide.description nofilter}
						</div>
					{/if}					
				</li>
			{/foreach}
		</ul>
	</div>			
{/if}