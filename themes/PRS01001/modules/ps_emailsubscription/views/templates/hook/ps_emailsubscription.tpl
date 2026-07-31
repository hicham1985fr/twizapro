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
<div class="block_newsletter">                 

   <div class="title">
      <h4 class="block_title ">{l s='Subcribe to our newsletter' d='Shop.Theme.Global'}</h4>    
      <span>{l s='Get all latest information on events, sales and offers' d='Shop.Theme.Global'}</span>
	</div>	  
      
      <div class="block_content">    
         <form action="{$urls.pages.index|escape:'htmlall':'UTF-8'}#footer" method="post">
            <div class="col-xs-12">            
               <div class="input-wrapper">               
               <input
                  name="email"
                  type="email"
                  value="{$value|escape:'htmlall':'UTF-8'}"
                  placeholder="{l s='Your email address' d='Shop.Theme.Global'}"
                  aria-labelledby="block-newsletter-label"
                  required
               >
               <input
                  class="btn btn-primary hidden-xs-down"
                  name="submitNewsletter"
                  type="submit"
                  value="{l s='Subscribe' d='Shop.Theme.Global'}"
               >
               <input
                  class="btn btn-primary hidden-sm-up"
                  name="submitNewsletter"
                  type="submit"
                  value="{l s='OK' d='Shop.Theme.Global'}"
               >
               <input type="hidden" name="action" value="0">

               </div>

               <div class="col-xs-12">
               {if $conditions}
                  {* <p>{$conditions}</p> *}
               {/if}
               {if $msg}
                  <p class="alert {if $nw_error}alert-danger{else}alert-success{/if}">
                     {$msg|escape:'htmlall':'UTF-8'}
                  </p>
               {/if}
               {hook h='displayNewsletterRegistration'}
               {if isset($id_module)}
                  {hook h='displayGDPRConsent' id_module=$id_module}
               {/if}
               </div>               
               <div class="clearfix"></div>
            </div>            
         </form>
      </div>
</div>