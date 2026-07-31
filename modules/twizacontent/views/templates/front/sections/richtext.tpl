{* Rich text — heading + prose paragraphs *}
<section class="twd-section twd-rich twd-rich--{$vm.opt_width|default:'narrow'}">
  <div class="twd-wrap">
    {if $vm.kicker}<span class="twd-kicker">{$vm.kicker}</span>{/if}
    {if $vm.title}<h2 class="twd-h2">{$vm.title}</h2>{/if}
    {if $vm.paras}
      <div class="twd-rich__body">
        {foreach $vm.paras as $p}{if $p.v}<p>{$p.v}</p>{/if}{/foreach}
      </div>
    {/if}
  </div>
</section>
