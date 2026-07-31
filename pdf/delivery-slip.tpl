{*
 * Bon de Livraison COD - 100x100mm - Thermal Printer
 * File: /pdf/delivery-slip.tpl
 *}
<style>* { font-family: dejavusans; } table { border-collapse: collapse; }</style>

<table style="width:100%; border:1px solid #222; border-collapse:collapse;">

{* -- Header: Logo (left) + Info (right) -- *}
<tr>
    <td style="width:30%; text-align:center; padding:1px; border-right:1px solid #ccc; border-bottom:1px solid #222; vertical-align:middle;">
        {if $logo_path|default:''}<img src="{$logo_path}" width="42" />{else}<span style="font-size:7px; font-weight:bold; color:#e87e04;">Twiza</span>{/if}
    </td>
    <td style="width:70%; background-color:#e87e04; text-align:center; padding:1px; border-bottom:1px solid #222; vertical-align:middle;">
        <span style="font-size:5.5px; color:#fff; font-weight:bold;">Twiza Marketplace</span><br/>
        <span style="font-size:4px; color:#fff;">{$shop_phone|default:''|escape:'html':'UTF-8'}</span>
    </td>
</tr>

{* -- Info bar: # | City -- *}
<tr>
    <td style="width:30%; background-color:#222; color:#fff; text-align:center; padding:1.5px; font-size:5.5px; font-weight:bold; border-bottom:1px solid #222;">
        #{$delivery_number|default:''}
    </td>
    <td style="width:70%; background-color:#e87e04; color:#fff; text-align:center; padding:1.5px; font-size:5.5px; font-weight:bold; border-bottom:1px solid #222;">
        {if $client_city|default:'' neq '' && $client_city neq '-'}{$client_city|upper|escape:'html':'UTF-8'}{else}---{/if}
    </td>
</tr>

{* -- Sender + City -- *}
<tr>
    <td style="vertical-align:top; padding:1px 2px; border-right:1px solid #ccc; border-bottom:1px solid #ccc; font-size:4.5px; line-height:1.3;">
        <strong>Exp:</strong> {$shop_name|default:''|escape:'html':'UTF-8'}<br/>
        <strong>Tel:</strong> {$shop_phone|default:''|escape:'html':'UTF-8'}<br/>
        <strong>Date:</strong> {$order_date|default:''}
    </td>
    <td style="vertical-align:middle; text-align:center; padding:2px; border-bottom:1px solid #ccc; background-color:#e87e04;">
        <span style="font-size:7px; font-weight:bold; color:#fff;">
            {if $client_city|default:'' neq '' && $client_city neq '-'}{$client_city|upper|escape:'html':'UTF-8'}{else}---{/if}
        </span>
    </td>
</tr>

{* -- Recipient + QR -- *}
<tr>
    <td style="vertical-align:top; padding:1px 2px; border-right:1px solid #ccc; border-bottom:1px solid #ccc; font-size:4.5px; line-height:1.4;">
        <strong>Dest:</strong> {$client_firstname|default:''|escape:'html':'UTF-8'} {$client_lastname|default:''|escape:'html':'UTF-8'}<br/>
        <strong>Tel:</strong> {$client_phone|default:''|escape:'html':'UTF-8'}<br/>
        <strong>Ville:</strong> {$client_city|default:''|escape:'html':'UTF-8'}<br/>
        <strong>Adr:</strong> {$client_address|default:''|escape:'html':'UTF-8'}{if isset($client_address2) && $client_address2 neq '' && $client_address2 neq '-'} {$client_address2|escape:'html':'UTF-8'}{/if}
        {if $order_comment|default:'' neq ''}<br/><strong>Note:</strong> {$order_comment|escape:'html':'UTF-8'}{/if}
    </td>
    <td style="vertical-align:top; padding:0; border-bottom:1px solid #ccc; text-align:center;">
        <table style="width:100%; border-collapse:collapse;">
            <tr><td style="text-align:center; padding:1px;">
                {if $barcode_qr_path|default:''}<img src="{$barcode_qr_path}" width="28" height="28" />{/if}
            </td></tr>
            <tr><td style="text-align:center; padding:0; font-size:4px; color:#e87e04; font-weight:bold;">
                يسمح بفتح الطلبية
            </td></tr>
        </table>
    </td>
</tr>

{* -- Product + COD -- *}
<tr>
    <td style="vertical-align:top; padding:1px 2px; border-right:1px solid #ccc; border-bottom:1px solid #ccc; font-size:4.5px; line-height:1.3;">
        <strong>Produit:</strong> {$products_summary|default:''|escape:'html':'UTF-8'}
    </td>
    <td style="vertical-align:top; padding:0; border-bottom:1px solid #ccc;">
        <table style="width:100%; border-collapse:collapse;">
            <tr><td style="background-color:#e87e04; color:#fff; text-align:center; padding:1px; font-size:5px; font-weight:bold; border-bottom:1px solid #ccc;">A domicile</td></tr>
            <tr><td style="text-align:center; padding:1px; font-size:4px; border-bottom:1px solid #ccc;"><strong>CRBT: C/Espece</strong></td></tr>
            <tr><td style="text-align:center; padding:1px; font-size:9px; font-weight:bold;">{$cod_amount|default:'0.00'} DH</td></tr>
        </table>
    </td>
</tr>

{* -- Reminder + Thanks -- *}
<tr>
    <td style="vertical-align:middle; padding:1px 2px; border-right:1px solid #ccc; border-bottom:1px solid #222; font-size:4px; text-align:center; background-color:#f5f5f5;">
        <span style="color:#e87e04; font-weight:bold;">Twiza Marketplace</span> منصة متعدد الباعة
    </td>
    <td style="vertical-align:middle; text-align:center; padding:1px; border-bottom:1px solid #222; font-size:4px; background-color:#e87e04; color:#fff;">
        <strong>{$shop_name|default:''|escape:'html':'UTF-8'}</strong> - شكراً لثقتكم
    </td>
</tr>

{* -- Barcode + Footer -- *}
<tr>
    <td colspan="2" style="text-align:center; padding:1px 2px; border-bottom:1px solid #222;">
        {if $barcode_1d_path|default:''}<img src="{$barcode_1d_path}" width="130" height="9" />{/if}
        <br/><span style="font-size:5px; font-weight:bold; letter-spacing:1px;">{$order_reference|default:''|escape:'html':'UTF-8'}</span>
    </td>
</tr>
<tr>
    <td colspan="2" style="background-color:#222; color:#fff; text-align:center; padding:1px; font-size:3px;">
        {$shop_name|default:''|escape:'html':'UTF-8'} - {$shop_phone|default:''|escape:'html':'UTF-8'}
    </td>
</tr>

</table>
