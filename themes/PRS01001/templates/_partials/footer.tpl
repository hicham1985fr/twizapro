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

<style>
  #wrapper, section#wrapper {
    min-height: 0 !important;
    padding-bottom: 0 !important;
    margin-bottom: 0 !important;
  }
  body#product main, body#product #main, body#product .page-content {
    margin-bottom: 0 !important;
    padding-bottom: 0 !important;
  }
  .page-footer, footer.page-footer {
    margin: 0 !important;
    padding: 0 !important;
  }
  .footer-container { margin-top: 0 !important; padding-top: 0 !important; }
  .footer-hidden-hooks { display: none !important; height: 0 !important; }
</style>
<div class="footer-container">

  {* Hidden: render displayFooter hook so modules like cp_themeoptions (primary color vars) still load *}
  <div class="footer-hidden-hooks">
    {hook h='displayFooter'}
    {hook h='displayFooterleft'}
  </div>

  <div class="footer-after hb-animate-element bottom-to-top">
    <div class="container">      
      <p class="copyright">
      {block name='copyright_link'}
        <a href="https://twiza.shop/" target="_blank" rel="noopener noreferrer nofollow">
          {l s='%copyright% %year% - Ecommerce software by %prestashop%' sprintf=['%prestashop%' => 'Station A<sup>cp</sup>', '%year%' => 'Y'|date, '%copyright%' => '©'] d='Shop.Theme.Global'}
        </a>
      {/block}
      </p>  
      {hook h='displayFooterAfter'}
    </div>
  </div>
</div>
<div class="top_button">
  <i class="material-icons expand_less">&#xe5ce;</i>
</div>
