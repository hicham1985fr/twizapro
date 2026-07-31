{*
 * Dynamic Twiza page wrapper. Iterates the resolved section list and includes
 * the matching section partial, passing its view-model as `vm`.
 * Section templates reuse the theme's twiza CSS classes so pages stay on-brand.
 *}
{extends file=$layout}

{block name='content'}
<main id="content" class="twiza-home twiza-dynamic"{if $tw_is_rtl} dir="rtl"{/if}>
  {foreach $tw_sections as $s}
    {include file="module:twizacontent/views/templates/front/sections/`$s.template`.tpl" vm=$s.vm rtl=$tw_is_rtl}
  {/foreach}
</main>
{/block}
