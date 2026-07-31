{* Cards grid *}
<section class="twd-section twd-cards">
  <div class="twd-wrap">
    <div class="twd-head twd-head--center">
      {if $vm.kicker}<span class="twd-kicker">{$vm.kicker}</span>{/if}
      {if $vm.title}<h2 class="twd-h2">{$vm.title}</h2>{/if}
      {if $vm.lead}<p class="twd-lead">{$vm.lead}</p>{/if}
    </div>
    <div class="twd-grid twd-grid--{$vm.opt_cols|default:'3'}">
      {foreach $vm.cards as $c}
        {if $c.t || $c.d}
          <article class="twd-card">
            {if $c.t}<h3>{$c.t}</h3>{/if}
            {if $c.d}<p>{$c.d}</p>{/if}
          </article>
        {/if}
      {/foreach}
    </div>
  </div>
</section>
