{* Hero — full-bleed image with overlay + title/subtitle/CTAs *}
<section class="twd-hero twd-hero--{$vm.opt_overlay|default:'dark'} twd-hero--{$vm.opt_align|default:'center'}">
  {if $vm.bg}<img class="twd-hero__img" src="{$vm.bg}" alt="{$vm.title|strip_tags}" loading="eager">{/if}
  <div class="twd-hero__inner">
    <div class="twd-wrap">
      <div class="twd-hero__box">
        {if $vm.eyebrow}<span class="twd-kicker">{$vm.eyebrow}</span>{/if}
        {if $vm.title}<h1>{$vm.title nofilter}</h1>{/if}
        {if $vm.subtitle}<p class="twd-hero__sub">{$vm.subtitle}</p>{/if}
        {if $vm.desc}<p class="twd-hero__desc">{$vm.desc}</p>{/if}
        {if $vm.ctas}
          <div class="twd-btns">
            {foreach $vm.ctas as $i => $c}
              {if $c.label}<a class="twd-btn {if $i == 0}twd-btn--primary{else}twd-btn--ghost{/if}" href="{$c.href|default:'#'}">{$c.label}</a>{/if}
            {/foreach}
          </div>
        {/if}
      </div>
    </div>
  </div>
</section>
