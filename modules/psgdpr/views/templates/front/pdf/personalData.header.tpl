{**
 * TWIZA — the personal-data export's own header.
 *
 * Brief « Modifications UX Compte Client » (13 août 2026) §7e. It carries what
 * PrestaShop's shared pdf/header.tpl carries — logo, date, whose data this is —
 * with the type of this document rather than 14pt grey, and with one fix the
 * shared header does not have:
 *
 * TCPDF mirrors table cells when the document language is right-to-left, and
 * the mirrored logo cell starts at the right margin, so the logo was drawn
 * half off the page on every Arabic export. Writing the cells in the other
 * order for Arabic puts the logo back on the left, whole. `dir="ltr"` on the
 * table does not help — TCPDF's RTL is a document mode, not an attribute.
 *
 * The invoice and the delivery slip keep the shared header untouched.
 *}
<table style="width: 100%;">
    <tr>
        {if $is_rtl}
            <td style="width: 55%; text-align: left;">
                <span style="font-size: 10pt; color: #7C7167;">{$date|escape:'html':'UTF-8'}</span><br />
                <span style="font-size: 11pt; color: #2B251E; font-weight: bold;">{$title|escape:'html':'UTF-8'}</span>
            </td>
            <td style="width: 45%; text-align: right;">
                {if $logo_path}
                    <img src="{$logo_path}" style="width:{$width_logo}px; height:{$height_logo}px;" />
                {else}
                    <span style="font-size: 15pt; font-weight: bold; color: #2B251E;">{$shop_name|escape:'html':'UTF-8'}</span>
                {/if}
            </td>
        {else}
            <td style="width: 45%; text-align: left;">
                {if $logo_path}
                    <img src="{$logo_path}" style="width:{$width_logo}px; height:{$height_logo}px;" />
                {else}
                    <span style="font-size: 15pt; font-weight: bold; color: #2B251E;">{$shop_name|escape:'html':'UTF-8'}</span>
                {/if}
            </td>
            <td style="width: 55%; text-align: right;">
                <span style="font-size: 10pt; color: #7C7167;">{$date|escape:'html':'UTF-8'}</span><br />
                <span style="font-size: 11pt; color: #2B251E; font-weight: bold;">{$title|escape:'html':'UTF-8'}</span>
            </td>
        {/if}
    </tr>
</table>
