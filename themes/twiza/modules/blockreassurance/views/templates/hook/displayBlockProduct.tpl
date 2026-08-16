{**
 * TWIZA Clair — a reassurance row is a real link
 * (child-theme override of blockreassurance's displayBlockProduct.tpl)
 *
 * The module makes a configured row clickable with `onclick="window.open(…)"`
 * on a <div>. That opens a second tab nobody asked for, and it is not a link:
 * it cannot be focused, middle-clicked, copied, opened in a new tab on
 * purpose, or announced by a screen reader — and inline JS is the first thing
 * a Content-Security-Policy strips. The 13 August UX report asks for the whole
 * row to lead to its policy page, so a configured row is an <a> here and an
 * unconfigured one stays the plain <div> it always was.
 *
 * Everything inside the row is the module's markup, unchanged, so the module's
 * own CSS (which selects `.blockreassurance_product .item-product` and
 * `p.block-title`, by descent) keeps applying. The theme's card layout in
 * twiza.4.css § « 5 · réassurance » selects the row as `> div, > a` for the
 * same reason — a row that changes element must not lose its grid.
 *}

<div class="blockreassurance_product">
    {foreach from=$blocks item=$block key=$key}
        {assign var=brLinked value=($block['type_link'] !== $LINK_TYPE_NONE && !empty($block['link']))}

        {if $brLinked}<a class="br-row br-row--link" href="{$block['link']|escape:'html':'UTF-8'}">{else}<div class="br-row">{/if}
            <span class="item-product">
                {if $block['icon'] != 'undefined'}
                    {if $block['custom_icon']}
                    <img {if $block['is_svg']}class="svg invisible" {/if}src="{$block['custom_icon']}">
                    {elseif $block['icon']}
                    <img class="svg invisible" src="{$block['icon']}">
                    {/if}
                {/if}&nbsp;
            </span>
            {if empty($block['description'])}
              <p class="block-title" style="color:{$textColor};">{$block['title']}</p>
            {else}
              <span class="block-title" style="color:{$textColor};">{$block['title']}</span>
              <p style="color:{$textColor};">{$block['description'] nofilter}</p>
            {/if}
        {if $brLinked}</a>{else}</div>{/if}
    {/foreach}
    <div class="clearfix"></div>
</div>
