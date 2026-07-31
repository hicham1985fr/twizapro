{* Text + Image — two-column, image side configurable *}
<section class="twd-section twd-ti twd-ti--{$vm.opt_side|default:'right'}">
  <div class="twd-wrap">
    <div class="twd-ti__grid">
      <div class="twd-ti__body">
        {if $vm.kicker}<span class="twd-kicker">{$vm.kicker}</span>{/if}
        {if $vm.title}<h2 class="twd-h2">{$vm.title}</h2>{/if}
        {foreach $vm.paras as $p}{if $p.v}<p>{$p.v}</p>{/if}{/foreach}
      </div>
      <figure class="twd-ti__media">
        {if $vm.photo}<img src="{$vm.photo}" alt="{$vm.title|default:''}" loading="lazy">{/if}
        {if $vm.caption}<figcaption class="twd-ti__cap">{$vm.caption}</figcaption>{/if}
      </figure>
    </div>
  </div>
</section>
