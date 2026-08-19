{**
 * Copyright since 2007 PrestaShop SA and Contributors
 * PrestaShop is an International Registered Trademark & Property of PrestaShop SA
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License 3.0 (AFL-3.0)
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * @author    PrestaShop SA <contact@prestashop.com>
 * @copyright Since 2007 PrestaShop SA and Contributors
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 *}

{**
 * TWIZA — brief « Modifications UX Compte Client » (13 août 2026) §7e:
 * « Harmoniser le footer, la typographie et la hiérarchie visuelle avec
 *   l'identité TWIZA », and §7f: keep the technical RGPD data but make it
 * legible.
 *
 * What changed from the module's own stylesheet:
 *   - the palette is the shop's (orange #F0901C, ink #2B251E, line #ECE2D2)
 *     instead of PrestaShop's greys;
 *   - `white-space: nowrap` is gone. It was set on every cell, so a customer
 *     message or a referrer URL ran off the page edge and was cut. Cells now
 *     wrap, which is the whole of §7f;
 *   - section titles carry a rule and breathe, so a reader can find the
 *     section they were looking for.
 *
 * TCPDF understands a small subset of CSS: colours, font sizes and weights,
 * text-align, backgrounds, borders and widths on tables. Anything else here
 * would be silently dropped, which is why the layout still leans on tables.
 *}

{assign var=twiza_orange value="#F0901C"}
{assign var=twiza_ink value="#2B251E"}
{assign var=twiza_muted value="#7C7167"}
{assign var=color_header value="#FBF7F0"}
{assign var=color_border value="#ECE2D2"}
{assign var=color_border_lighter value="#F2EADC"}
{assign var=color_line_even value="#FFFFFF"}
{assign var=color_line_odd value="#FCFAF6"}
{assign var=font_size_text value="8.5pt"}
{assign var=font_size_header value="8.5pt"}
{assign var=font_size_product value="8.5pt"}
{assign var=height_header value="22px"}
{assign var=table_padding value="5px"}

<style>
    table, th, td {
        margin: 0!important;
        padding: 0!important;
        vertical-align: middle;
        font-size: {$font_size_text};
        color: {$twiza_ink};
    }

    h2 {
        color: {$twiza_ink};
        font-size: 13pt;
        font-weight: bold;
        border-bottom: 1.4px solid {$twiza_orange};
        padding-bottom: 3px;
    }

    table.product {
        border: 1px solid {$color_border};
        border-collapse: collapse;
    }

    table#addresses-tab tr td {
        font-size: {$font_size_text};
    }

    table#summary-tab,
    table#total-tab,
    table#note-tab,
    table#tax-tab,
    table#payment-tab,
    table#shipping-tab {
        padding: {$table_padding};
        border: 1px solid {$color_border};
    }

    table#note-tab td.note {
        word-wrap: break-word;
    }

    th.product {
        border-bottom: 1px solid {$color_border};
    }

    tr.discount th.header {
        border-top: 1px solid {$color_border};
    }

    tr.product td {
        border-bottom: 1px solid {$color_border_lighter};
    }

    tr.color_line_even {
        background-color: {$color_line_even};
    }

    tr.color_line_odd {
        background-color: {$color_line_odd};
    }

    td.product {
        vertical-align: middle;
        font-size: {$font_size_product};
    }

    th.header,
    th.header-right {
        font-size: {$font_size_header};
        height: {$height_header};
        background-color: {$color_header};
        color: {$twiza_ink};
        vertical-align: middle;
        font-weight: bold;
    }

    th.header {
        text-align: center;
    }

    th.header-right {
        text-align: right;
    }

    th.payment,
    th.shipping,
    th.tva {
        background-color: {$color_header};
        vertical-align: middle;
        font-weight: bold;
    }

    /* the rule between two records of the same table */
    tr.separator td {
        border-top: 1px solid {$color_border};
    }

    .left { text-align: left; }
    .fright { float: right; }
    .right { text-align: right; }
    .center { text-align: center; }
    .bold { font-weight: bold; }
    .muted { color: {$twiza_muted}; }
    .accent { color: {$twiza_orange}; }

    .border { border: 1px solid {$color_border}; }

    .no_top_border {
        border-top:hidden;
        border-bottom:1px solid {$color_border};
        border-left:1px solid {$color_border};
        border-right:1px solid {$color_border};
    }

    .no_border {
        border-top:hidden;
        border-bottom:hidden;
        border-left:hidden;
        border-right:hidden;
    }

    /* the label column of the two-column info grids */
    .grey {
        background-color: {$color_header};
        color: {$twiza_muted};
    }

    /* This is used for the border size */
    .white {
        background-color: #FFFFFF;
    }

    .big,
    tr.big td { font-size: 110%; }

    .small, table.small th, table.small td { font-size: small; }
</style>
