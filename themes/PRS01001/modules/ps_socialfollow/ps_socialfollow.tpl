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

{block name='block_social'}
  <div class="block-social hb-animate-element left-to-right">
  <h3 class="h3 hidden-md-down">{l s='follow us' d='Shop.Theme.Global'}</h3>
    <ul class="hidden-md-down">
      {foreach from=$social_links item='social_link'}
        <li class="{$social_link.class|escape:'htmlall':'UTF-8'}"><a href="{$social_link.url|escape:'htmlall':'UTF-8'}">{$social_link.label|escape:'htmlall':'UTF-8'}</a></li>
      {/foreach}
    </ul>

<div class="block hidden-lg-up">
  <h4 class="block_title hidden-lg-up" data-target="#block_social_toggle" data-toggle="collapse">{l s='follow us' d='Shop.Theme.Global'}
    <span class="pull-xs-right">
      <span class="navbar-toggler collapse-icons">
      <i class="material-icons add">&#xE313;</i>
      <i class="material-icons remove">&#xE316;</i>
      </span>
    </span>
  </h4>

<div class="col-md-12 col-xs-12 block_content collapse" id="block_social_toggle">
 <ul>
      {foreach from=$social_links item='social_link'}
        <li class="{$social_link.class|escape:'htmlall':'UTF-8'}"><a href="{$social_link.url|escape:'htmlall':'UTF-8'}">{$social_link.label|escape:'htmlall':'UTF-8'}</a></li>
      {/foreach}
    </ul>
    </div>
    </div>
  </div>
{/block}
