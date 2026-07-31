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
{extends file="helpers/list/list_content.tpl"}
{block name="td_content"}
    {if $key == 'verified'}
        {assign var="id" value=$tr.id_hiemailverification}
        <a data-id="{$id|intval}" data-status="{$tr.verified|escape:'htmlall':'UTF-8'}" class="{$table}-status btn {if !$tr.verified}btn-danger{else}btn-success{/if}" title="{if !$tr.verified}{l s='Disabled' mod='hirecaptcha'}{else}{l s='Enabled' mod='hirecaptcha'}{/if}">
            <i class="{if !$tr.verified}icon-remove{else}icon-check{/if}"></i>
        </a>
    {elseif $key == 'reminded'}
        <button type="button" class="btn">
            <i class="{if !$tr.reminded}icon-remove{else}icon-check{/if}"></i>
        </button>
    {elseif $key == 'send_reminder'}
        {if !$tr.verified}
            <button data-action="sendReminder" data-id="{$tr.id_hiemailverification|intval}" class="btn btn-default hi-module-custom-action-button">
                <i class="icon-send"></i>
                {l s='Send Reminder' mod='hirecaptcha'}
            </button>
        {else}
            ----
        {/if}
    {else}
        {$smarty.block.parent}
    {/if}
{/block}




