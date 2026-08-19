{**
 * TWIZA — the personal-data export's own footer.
 *
 * Brief « Modifications UX Compte Client » (13 août 2026) §7e. PrestaShop's
 * pdf/footer.tpl is shared with the invoice and the delivery slip, so this
 * document carries its own rather than restyling three documents to fix one.
 *
 * The number printed is PS_SHOP_PHONE, set in BO ▸ Paramètres de la boutique ▸
 * Coordonnées. §7d asks for STATION A's official landline in place of the
 * mobile currently stored there — that is a value, not a template, and it is
 * still the mobile at the time of writing.
 *}
<table style="width: 100%; border-top: 1.2px solid #F0901C;">
    <tr>
        <td style="width: 62%; font-size: 6.5pt; color: #7C7167; text-align: left;">
            <b style="color: #2B251E;">{$shop_name|escape:'html':'UTF-8'}</b>{if $shop_details} &ndash; {$shop_details|escape:'html':'UTF-8'}{/if}
        </td>
        <td style="width: 38%; font-size: 6.5pt; color: #7C7167; text-align: right;">
            {if $shop_phone}
                {l s='For any assistance, contact us' mod='psgdpr'} &nbsp;
                <b style="color: #F0901C;">{l s='Tel.' mod='psgdpr'} : {$shop_phone|escape:'html':'UTF-8'}</b>
            {else}
                {$shop_address|escape:'html':'UTF-8'}
            {/if}
        </td>
    </tr>
</table>
