{if !empty($cooperatives)}
  {foreach from=$cooperatives item=cooperative}
    <article class="coop">
      <a href="{$cooperative.url|escape:'html':'UTF-8'}" class="coop__media">
        <img src="{$cooperative.image_url|escape:'html':'UTF-8'}" alt="{$cooperative.name|escape:'html':'UTF-8'}" loading="lazy">
        {if !empty($cooperative.territoire_name)}<span class="coop__terr">{$pin nofilter}{$cooperative.territoire_name|escape:'html':'UTF-8'}</span>{/if}
      </a>
      <div class="coop__body">
        <h3><a href="{$cooperative.url|escape:'html':'UTF-8'}">{$cooperative.name|escape:'html':'UTF-8'}</a></h3>
        <span class="coop__spec">{$cooperative.products_count|intval} {l s='produit(s)' mod='cooperativemaker'}</span>
        <p class="coop__txt">{$cooperative.description|strip_tags|truncate:150:'...'}</p>
      </div>
    </article>
  {/foreach}
{else}
  {foreach from=$fallback_cooperatives item=c}
    <article class="coop">
      <div class="coop__media"><img src="{$fallback_img}{$c.img}" alt="{$c.name|escape:'html':'UTF-8'}" loading="lazy">
        {* The static fallback hardcodes « Khémisset » too, so it is hidden on the
           same terms as the live cards — this branch renders whenever the module
           returns nothing (disabled, or every cooperative deactivated). *}
        {if !$hide_territoire}<span class="coop__terr">{$pin nofilter}{$c.terr|escape:'html':'UTF-8'}</span>{/if}</div>
      <div class="coop__body"><h3>{$c.name|escape:'html':'UTF-8'}</h3>
        <span class="coop__spec">{$c.spec|escape:'html':'UTF-8'}</span>
        <p class="coop__txt">{$c.txt|escape:'html':'UTF-8'}</p></div>
    </article>
  {/foreach}
{/if}
