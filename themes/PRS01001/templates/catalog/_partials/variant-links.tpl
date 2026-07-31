<div class="variant-links">
  {foreach from=$variants item=variant}
    <a href="{$variant.url|escape:'htmlall':'UTF-8'}"
       class="{if $variant.texture}texture{/if} color"
       title="{$variant.name|escape:'htmlall':'UTF-8'}"
       aria-label="{$variant.name|escape:'htmlall':'UTF-8'}"
      {if $variant.texture} style="background-image: url({$variant.texture|escape:'htmlall':'UTF-8'})" 
      {elseif $variant.html_color_code} style="background-color: {$variant.html_color_code|escape:'htmlall':'UTF-8'}" {/if}
    ></a>
  {/foreach}
  <span class="js-count count"></span>
</div>
