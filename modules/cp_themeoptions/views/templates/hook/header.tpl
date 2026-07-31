{**
 * Copyright since 2007 PrestaShop SA and Contributors
 * PrestaShop is an International Registered Trademark & Property of PrestaShop SA
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License 3.0 (AFL-3.0)
 * that is bundled with this package in the file LICENSE.md.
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
 * needs please refer to https://devdocs.prestashop.com/ for more information.
 *
 * @author    PrestaShop SA and Contributors <contact@prestashop.com>
 * @copyright Since 2007 PrestaShop SA and Contributors
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
*}

{if $bodyFont}
<link href="//fonts.googleapis.com/css?family={$bodyFont}:300,400,500,600,700,800,900&display=swap" rel="stylesheet" id="body_font">
<link href="//fonts.googleapis.com/css?family=Oswald:300,400,500,600,700,800,900&display=swap" rel="stylesheet" id="banner_font">
{/if}

{if $titleFont}   
    {if $titleFont != $bodyFont}
        <link href="{if $titleFont != $bodyFont}//fonts.googleapis.com/css?family={$titleFont}:300,400,500,600,700,800,900&display=swap{else}#{/if}" rel="stylesheet" id="title_font">    
    {/if}
{/if}

{if $customCSSCode}
<style type="text/css">
    {$customCSSCode nofilter}
</style>
{/if}