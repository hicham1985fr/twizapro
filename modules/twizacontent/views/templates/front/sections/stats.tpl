{* Key figures row *}
<section class="twd-section twd-stats twd-section--tint">
  <div class="twd-wrap">
    {if $vm.kicker || $vm.title}
      <div class="twd-head twd-head--center">
        {if $vm.kicker}<span class="twd-kicker">{$vm.kicker}</span>{/if}
        {if $vm.title}<h2 class="twd-h2">{$vm.title}</h2>{/if}
      </div>
    {/if}
    <div class="twd-stats__row">
      {foreach $vm.stats as $s}
        {if $s.num || $s.label}
          <div class="twd-stat">
            <div class="twd-stat__num">{$s.num}</div>
            <div class="twd-stat__label">{$s.label}</div>
          </div>
        {/if}
      {/foreach}
    </div>
  </div>
</section>
