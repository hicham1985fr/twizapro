{**
 * 2012 - 2025 HiPresta
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License 3.0 (AFL-3.0).
 * It is also available through the world-wide-web at this URL: https://opensource.org/licenses/AFL-3.0
 *
 * @author    HiPresta <support@hipresta.com>
 * @copyright HiPresta 2025
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 *
 * @website   https://hipresta.com
 *}
<div class="col-lg-2 hi-module-menu-container">
    <div class="list-group">
        {foreach from=$tabs key=tab_key item=tab}
            <a 
                {if $tab_key == 'version' || $tab_key == 'rateMe'} style="margin-top:30px;" {/if}
                class="list-group-item {if $tab_key == $active_tab || ($active_tab == '' && $tab_key == 'generel_settings')}active{/if}"
                href="{if isset($tab.url)}{$tab.url nofilter}{else}{$module_url|escape:'htmlall':'UTF-8'}&{$module_tab_key|escape:'htmlall':'UTF-8'}={$tab_key|escape:'htmlall':'UTF-8'}{/if}"
                {if isset($tab.url)}
                    target="_blank"
                {/if}
            >
                {if isset($tab.icon)}
                    <i class="{$tab.icon}" {if $tab_key == 'rateMe'}style="color: orange;"{/if}></i>
                {elseif isset($tab.iconImage)}
                    <img src="{$moduleDir|escape:'htmlall':'UTF-8'}/views/img/{$tab.iconImage|escape:'htmlall':'UTF-8'}" width="35" height="35">
                {/if}
                <div class="hi-module-menu-item-txt">
                    <span>
                        {if $tab_key != 'version'}
                            {$tab.title|escape:'htmlall':'UTF-8'}
                        {else}
                            {$tab.title|escape:'htmlall':'UTF-8'} - {$module_version|escape:'html':'UTF-8'}
                        {/if}
                    </span>
                    {if isset($tab.subtitle)}
                        <small>{$tab.subtitle}</small>
                    {/if}
                </div>

                {if isset($tab.optionEnabled)}
                    {if $tab.optionEnabled}
                        <div class="pulsating-dot-green" title="{l s='The form is protected' mod='hirecaptcha'}"></div>
                    {else}
                        <div class="dot-red" title="{l s='The form is not protected' mod='hirecaptcha'}"></div>
                    {/if}
                {/if}
            </a>
        {/foreach}
    </div>
</div>