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
<div id="_desktop_user_info">

   {*<a class="locator top-link" href="{$urls.pages.stores|escape:'htmlall':'UTF-8'}">
      <i class="locator-icon"></i>
      <span>{l s='Store Locator' d='Shop.Theme.Actions'}</span>
   </a>

   <a class="track-order top-link" href="{$urls.pages.history|escape:'htmlall':'UTF-8'}">
      <i class="track-icon"></i>
      <span>{l s='Track Your Order' d='Shop.Theme.Actions'}</span>
   </a>*}

   <a class="contact-us top-link" href="{$urls.pages.contact|escape:'htmlall':'UTF-8'}">
      <i class="track-icon"></i>
      <span>{l s='Contact us' d='Shop.Theme.Global'}</span>
   </a>
   
   {if $logged}
   <div class="tm_userinfotitle dropdown js-dropdown">
      <a
         class="account top-link"        
         title="{l s='View my customer account' d='Shop.Theme.Global'}"
         rel="nofollow"
         data-target="dropdown" 
         data-toggle="dropdown" 
         aria-haspopup="true" 
         aria-expanded="false" 
         >  
         <i class="account-icon"></i>       
         <span>{$customerName|escape:'htmlall':'UTF-8'}</span>
         <i class="material-icons expand-more">&#xE313;</i>
      </a>
      <ul class="user-info dropdown-menu" id="desc_user_info">
         <a
            class="my-account"
            href="{$my_account_url|escape:'htmlall':'UTF-8'}"
            title="{l s='View my customer account' d='Shop.Theme.Global'}"
            rel="nofollow"
            >
            <span>{l s='My account' d='Shop.Theme.Actions'}</span>
         </a>
         <a
            class="information"
            href="{$urls.pages.identity|escape:'htmlall':'UTF-8'}"
            title="{l s='View my information' d='Shop.Theme.Global'}"
            rel="nofollow"
            >
         <i class="material-icons">&#xE853;</i>
         <span class="information">{l s='information' d='Shop.Theme.Global'}</span>
         </a>
         <a
            class="history"
            href="{$urls.pages.history|escape:'htmlall':'UTF-8'}"
            title="{l s='View your history' d='Shop.Theme.Global'}"
            rel="nofollow"
            >
         <i class="material-icons">&#xE916;</i>
         <span class="history">{l s='order history' d='Shop.Theme.Global'}</span>
         </a>
         <a
            class="order-slip"
            href="{$urls.pages.order_slip|escape:'htmlall':'UTF-8'}"
            title="{l s='View your order-slip' d='Shop.Theme.Global'}"
            rel="nofollow"
            >
         <i class="material-icons">&#xE8B0;</i>
         <span class="order-slip">{l s='order slip' d='Shop.Theme.Global'}</span>
         </a>
         {if $logged}
         <a
            class="logout hidden-md-down"
            href="{$logout_url|escape:'htmlall':'UTF-8'}"
            rel="nofollow"
            >
         <i class="material-icons">&#xe898;</i> 
         {l s='Sign out' d='Shop.Theme.Actions'}
         </a>
         {/if}
      </ul>
 
   </div>
   <div class="tm_userinfotitle hidden-lg-up hidden-md-down">
      <a
         class="account top-link"
         href="{$my_account_url|escape:'htmlall':'UTF-8'}"
         title="{l s='View my customer account' d='Shop.Theme.Global'}"
         rel="nofollow"
         >
         <i class="account-icon"></i>
         <span class="hidden-md-down">{$customerName|escape:'htmlall':'UTF-8'}</span>
      </a>
   </div>
   
   {else}

      <a
      class="sign-in account top-link"
      href="{$my_account_url|escape:'htmlall':'UTF-8'}"
      title="{l s='Log in to your customer account' d='Shop.Theme.Global'}"
      rel="nofollow"
      >
      <i class="account-icon"></i>
      <span>{l s='Sign in' d='Shop.Theme.Actions'}</span>
      </a>

      <a
      class="become-seller top-link"
      href="{url entity='module' name='ets_marketplace' controller='registration'}"
      title="{l s='Become a seller' d='Shop.Theme.Actions'}"
      rel="nofollow"
      >
      <i class="material-icons">&#xE8D1;</i>
      <span>{l s='Become a seller' d='Shop.Theme.Actions'}</span>
      </a>

   {/if}
   </div>
   
   <div class="user-info-side" id="verticalmenu_desktop_user_info">
    {if $logged}
      <a
        class="logout"
        href="{$logout_url|escape:'htmlall':'UTF-8'}"
        rel="nofollow"
         >
        {l s='Sign out' d='Shop.Theme.Global'}
      </a>
    {else}
      <a
        href="{$my_account_url|escape:'htmlall':'UTF-8'}"
        title="{l s='Log in to your customer account' d='Shop.Theme.Global'}"
        rel="nofollow"
         >
        <span>{l s='Sign in' d='Shop.Theme.Global'}</span>
      </a>
      {/if}
    
  </div>

