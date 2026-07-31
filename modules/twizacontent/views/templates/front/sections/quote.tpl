{* Pull quote / testimonial *}
<section class="twd-section twd-quote twd-section--tint">
  <div class="twd-wrap">
    <div class="twd-quote__inner">
      {if $vm.avatar}<img class="twd-quote__avatar" src="{$vm.avatar}" alt="{$vm.author|default:''}" loading="lazy">{/if}
      <div class="twd-quote__mark">&ldquo;</div>
      {if $vm.quote}<blockquote>{$vm.quote}</blockquote>{/if}
      {if $vm.author}<div class="twd-quote__author">{$vm.author}</div>{/if}
      {if $vm.role}<div class="twd-quote__role">{$vm.role}</div>{/if}
    </div>
  </div>
</section>
