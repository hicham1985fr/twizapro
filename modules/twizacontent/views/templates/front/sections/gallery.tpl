{* Photo gallery *}
<section class="twd-section twd-gallery">
  <div class="twd-wrap">
    {if $vm.kicker || $vm.title}
      <div class="twd-head twd-head--center">
        {if $vm.kicker}<span class="twd-kicker">{$vm.kicker}</span>{/if}
        {if $vm.title}<h2 class="twd-h2">{$vm.title}</h2>{/if}
      </div>
    {/if}
    <div class="twd-gallery__grid twd-grid--{$vm.opt_cols|default:'4'}">
      {foreach $vm.items as $it}
        {if $it.img}
          <figure class="twd-gitem">
            <img src="{$it.img}" alt="{$it.cap|default:''}" loading="lazy">
            {if $it.cap}<figcaption class="twd-gitem__cap">{$it.cap}</figcaption>{/if}
          </figure>
        {/if}
      {/foreach}
    </div>
  </div>
</section>
