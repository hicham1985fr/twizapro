{if !empty($coop_badges)}
  {foreach from=$coop_badges item=coop_badge}
    <a class="cooperativemaker-pbadge" href="{$coop_badge.url|escape:'html':'UTF-8'}">
      <img class="cooperativemaker-pbadge__logo" src="{$coop_badge.image_url|escape:'html':'UTF-8'}" alt="{$coop_badge.name|escape:'html':'UTF-8'}" loading="lazy">
      <span class="cooperativemaker-pbadge__text">
        <span class="cooperativemaker-pbadge__label">{l s='Fabriqué par la coopérative' mod='cooperativemaker'}</span>
        <span class="cooperativemaker-pbadge__name">{$coop_badge.name|escape:'html':'UTF-8'}</span>
      </span>
      <svg class="cooperativemaker-pbadge__arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"></path></svg>
    </a>
  {/foreach}
{/if}
