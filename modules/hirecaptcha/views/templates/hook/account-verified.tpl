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
{if $account_verified}
    <p class="alert alert-success container" style="text-align: center;">
        {l s='Your account successfully verified' mod='hirecaptcha'}
    </p>
{else}
    <p class="alert alert-danger container hi-email-verification-notification" style="text-align: center;">
        {l s='We couldn\'t verify your account.' mod='hirecaptcha'} <a href="#" class="hi-send-verification-email">{l s='Try again.' mod='hirecaptcha'}</a>
    </p>
{/if}