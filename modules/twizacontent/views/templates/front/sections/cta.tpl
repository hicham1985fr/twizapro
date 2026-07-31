{* Call-to-action band *}
<section class="twd-section twd-cta twd-cta--{$vm.opt_style|default:'dark'}">
  <div class="twd-wrap">
    <div class="twd-cta__inner">
      {if $vm.title}<h2>{$vm.title nofilter}</h2>{/if}
      {if $vm.text}<p>{$vm.text}</p>{/if}
      {if $vm.buttons}
        <div class="twd-btns">
          {foreach $vm.buttons as $i => $b}
            {if $b.label}<a class="twd-btn {if $i == 0}twd-btn--primary{else}twd-btn--ghost{/if}" href="{$b.href|default:'#'}">{$b.label}</a>{/if}
          {/foreach}
        </div>
      {/if}
    </div>
  </div>
</section>
