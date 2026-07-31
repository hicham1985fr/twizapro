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
<div class="container text-xs-center mobile">
			<div class="menu-container">
				<div class="menu-icon">
					<div class="cat-title"> <i class="material-icons menu-open">&#xE5D2;</i> {l s='' mod='cp_sideverticalmenu'}</div>
				</div>
			</div>
</div>
<div id="cp_sidevertical_menu_top" class="tmvm-contener sidevertical-menu clearfix col-lg-12  hb-animate-element top-to-bottom">
    <div class="title_main_menu">
      <div class="title_menu">{l s='Menu' mod='cp_sideverticalmenu'}</div>
        <div class="menu-icon active">
          <div class="cat-title title2">
            <i class="material-icons menu-close">&#xE5CD;</i>
          </div>
        </div>
      </div>
    {assign var=_counter value=0}
    {function name="menu" nodes=[] depth=0 parent=null}
    {if $nodes|count}
      <ul class="top-menu" {if $depth == 0}id="top-menu"{/if} data-depth="{$depth}">
        {foreach from=$nodes item=node}
            <li class="{$node.type}{if $node.current} current {/if}" id="{$node.page_identifier}">
            {assign var=_counter value=$_counter+1}
              <a
                class="{if $depth >= 0}dropdown-item{/if}{if $depth === 1} dropdown-submenu{/if}"
                href="{$node.url}" data-depth="{$depth}"
                {if $node.open_in_new_window} target="_blank" {/if}
              >
                {if $node.children|count}
                  {* Cannot use page identifier as we can have the same page several times *}
                  {assign var=_expand_id value=10|mt_rand:100000}
                  <span class="pull-xs-right">
                    <span data-target="#top_sub_menu_{$_expand_id}" data-toggle="collapse" class="navbar-toggler collapse-icons">
                      <i class="material-icons add">&#xe145;</i>
                      <i class="material-icons remove">&#xE15B;</i>
                    </span>
                  </span>
                {/if}
                {$node.label}
              </a>
              {if $node.children|count}
              <div {if $depth === 0} class="popover sub-menu js-sub-menu collapse"{else} class="collapse"{/if} id="top_sub_menu_{$_expand_id}">
                {menu nodes=$node.children depth=$node.depth parent=$node}
              </div>
              {/if}
            </li>
        {/foreach}
      </ul>
    {/if}
{/function}
	
  <div class="menu sidevertical-menu js-top-menu position-static" id="sidevertical_menu">	  
    <div class="js-top-menu mobile">
      {menu nodes=$menu.children}
    </div>
  </div>
  
  <div class="verticalmenu-side">
	<div class="vertical-side-top-text">
    	{hook h='displayCustomerSide'}
  		{hook h='displayStWishlistTopLink'}
		{hook h='displayStCompareTopLink'}
	</div>
	{hook h='displaySide'}
</div>
</div>


<script type="text/javascript">
	var moreCategoriesText = "{l s='More' mod='cp_sideverticalmenu'}";
	var lessCategoriesText = "{l s='Less' mod='cp_sideverticalmenu'}";
</script>