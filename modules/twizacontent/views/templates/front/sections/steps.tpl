{* Numbered steps *}
<section class="twd-section twd-steps">
  <div class="twd-wrap">
    <div class="twd-head twd-head--center">
      {if $vm.kicker}<span class="twd-kicker">{$vm.kicker}</span>{/if}
      {if $vm.title}<h2 class="twd-h2">{$vm.title}</h2>{/if}
      {if $vm.lead}<p class="twd-lead">{$vm.lead}</p>{/if}
    </div>
    <div class="twd-steps__list">
      {foreach $vm.steps as $i => $s}
        {if $s.t || $s.d}
          <div class="twd-step">
            <span class="twd-step__num">{$i+1}</span>
            {if $s.t}<h3>{$s.t}</h3>{/if}
            {if $s.d}<p>{$s.d}</p>{/if}
          </div>
        {/if}
      {/foreach}
    </div>
  </div>
</section>
