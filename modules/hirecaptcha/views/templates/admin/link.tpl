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
<a
    href="{$link nofilter}"
    target="{$target|escape:'htmlall':'UTF-8'}"
    {if $class}class="{$class|escape:'htmlall':'UTF-8'}"{/if}
    {if $dataAttributes}
        {foreach from=$dataAttributes key=dataAttributeKey item=dataAttributeValue}
            data-{$dataAttributeKey|escape:'html':'UTF-8'}="{$dataAttributeValue|escape:'html':'UTF-8'}"
        {/foreach}
    {/if}
>
    {$title|escape:'htmlall':'UTF-8'}
</a>
