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
<div id="_desktop_language_selector">
  <div class="language-selector-wrapper">
    <div class="language-selector dropdown js-dropdown">
      <span class="expand-more" data-toggle="dropdown">{$language.iso_code|escape:'htmlall':'UTF-8'}</span>
      <span data-target="dropdown" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" >
        <i class="material-icons expand-more">&#xE313;</i>
      </span>
      <ul class="dropdown-menu">
        {foreach from=$languages item=language}
          <li {if $language.id_lang == $current_language.id_lang} class="current" {/if}>
            <a href="{url entity='language' id=$language.id_lang}" class="dropdown-item"><img src="{$urls.base_url|escape:'htmlall':'UTF-8'}img/l/{$language.id_lang|escape:'htmlall':'UTF-8'}.jpg" alt="{$language.iso_code|escape:'htmlall':'UTF-8'}" width="16" height="11" />{$language.name_simple|escape:'htmlall':'UTF-8'}</a>
          </li>
        {/foreach}
      </ul>
      <select class="link hidden-lg-up hidden-md-down">
        {foreach from=$languages item=language}
          <option value="{url entity='language' id=$language.id_lang}"{if $language.id_lang == $current_language.id_lang} selected="selected"{/if}>{$language.name_simple|escape:'htmlall':'UTF-8'}</option>
        {/foreach}
      </select>
  </div>
</div>
</div>
    <div class="link hidden-lg-up vertical_language">
        <ul class="dropdown-menu">
        {foreach from=$languages item=language}
          <li {if $language.id_lang == $current_language.id_lang} class="current" {/if}>
            <a href="{url entity='language' id=$language.id_lang}" class="dropdown-item"><img src="{$urls.base_url|escape:'htmlall':'UTF-8'}img/l/{$language.id_lang|escape:'htmlall':'UTF-8'}.jpg" alt="{$language.iso_code|escape:'htmlall':'UTF-8'}" width="16" height="16" />{$language.iso_code|escape:'htmlall':'UTF-8'}</a>
          </li>
        {/foreach}
      </ul>
</div>

