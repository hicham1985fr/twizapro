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
{if $psv >= 1.7}
    <div class="form-group row">
        <div class="col-md-3 form-control-label">&nbsp;</div>
        <div class="col-md-9">
            <div id="hi_recaptcha_auth"></div>
        </div>
    </div>
{else}
    <div class="form-group">
        <div id="hi_recaptcha_auth"></div>
        {* We need this for PS 1.6 OPC
        reCAPTCHA generates the token with textarea but PS theme OPC doesn't send textarea value with Ajax
        so we copy textarea value to hidden input
        see the function hiRecaptchaOnSubmitAuth from header.tpl *}
        {if $isCheckoutPage}
            <input type="hidden" name="g-recaptcha-response" class="hi-g-recaptcha-response">
        {/if}
    </div>
{/if}