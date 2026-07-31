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
{block name='header_banner'}
  <div class="header-banner">
    {hook h='displayBanner'}
  </div>
{/block}
{block name='header_nav'}
	<nav class="header-nav">
		<div class="container">
			<div class="left-nav">
				{hook h='displayNav1'}
			</div>
			<div class="right-nav">
				{hook h='displayNav2'}
			</div>
		</div>		
	</nav>
{/block}
{block name='header_top'}
	<div class="header-top">
		<div class="header-div">
			<div class="container">

				<div class="header-left">
					{hook h='displayHeaderLeft'}
				</div>	

				<div class="header-center">
					{hook h='displayHeaderCenter'}

					<div class="header_logo" id="_desktop_logo">
						{if $shop.logo_details}
							{if $page.page_name == 'index'}
								<a href="{$urls.pages.index|escape:'htmlall':'UTF-8'}">
									<img
									class="logo"
									src="{$shop.logo_details.src|escape:'htmlall':'UTF-8'}"
									alt="{$shop.name|escape:'htmlall':'UTF-8'}"
									loading="lazy">
								</a>							
								{else}
								<a href="{$urls.pages.index|escape:'htmlall':'UTF-8'}">
									<img
									class="logo"
									src="{$shop.logo_details.src|escape:'htmlall':'UTF-8'}"
									alt="{$shop.name|escape:'htmlall':'UTF-8'}"
									loading="lazy">
								</a>
							{/if}
						{/if}
					</div>
					
				</div>	

				<div class="header-right">
					{hook h='displayHeaderRight'}
				</div>	
				
				{hook h='displayTop'}		
					
			</div>
		</div>
	</div>
	<div class="header-top-main bg_main">
		<div class="container">
			{hook h='displayNavFullWidth'}
		</div>
	</div>		
{/block}
