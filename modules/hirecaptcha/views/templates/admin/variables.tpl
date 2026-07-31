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
<script type="text/javascript">
    {literal}
        var psv = {/literal}{$psv|escape:'htmlall':'UTF-8'}{literal};
        var id_lang = {/literal}{$id_lang|escape:'htmlall':'UTF-8'}{literal};
        var hirecaptcha_secure_key = '{/literal}{$hirecaptcha_secure_key|escape:'htmlall':'UTF-8'}{literal}';
        var hirecaptcha_admin_controller = '{/literal}{$hirecaptcha_admin_controller nofilter}{literal}';
        var address_token = '{/literal}{getAdminToken tab='AdminAddresses'}{literal}';
        var select2Placeholder = "{/literal}{l s='-- Choose --' mod='hirecaptcha'}{literal}";
        var ajaxErrorMessage = "{/literal}{l s='Something went wrong, please refresh the page and try again' mod='hirecaptcha'}{literal}";
    {/literal}
</script>
