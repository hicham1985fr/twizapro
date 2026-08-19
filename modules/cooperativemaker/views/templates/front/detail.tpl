{extends file='page.tpl'}

{block name='page_title'}
  {$cooperative.name|escape:'html':'UTF-8'}
{/block}

{block name='page_content'}
  <section class="cooperativemaker-page">
    <article class="cooperativemaker-detail">
      <img class="cooperativemaker-detail__image" src="{$cooperative.image_url|escape:'html':'UTF-8'}" alt="{$cooperative.name|escape:'html':'UTF-8'}" loading="lazy">
      {if !empty($cooperative.territoire_name)}<p><span class="cooperativemaker-territoire">{$cooperative.territoire_name|escape:'html':'UTF-8'}</span></p>{/if}
      {if !empty($cooperative.description)}
        <div class="cooperativemaker-description">{$cooperative.description nofilter}</div>
      {/if}
    </article>

    <h2>{l s='Produits de cette coopérative' mod='cooperativemaker'}</h2>
    {if !empty($products)}
      <div class="cooperativemaker-products">
        {foreach from=$products item=product}
          <article class="cooperativemaker-product">
            <a href="{$product.url|escape:'html':'UTF-8'}">
              {if !empty($product.image_url)}
                <img src="{$product.image_url|escape:'html':'UTF-8'}" alt="{$product.name|escape:'html':'UTF-8'}" loading="lazy">
              {/if}
              <span>{$product.name|escape:'html':'UTF-8'}</span>
            </a>
          </article>
        {/foreach}
      </div>
    {else}
      <p>{l s='Aucun produit assigné pour le moment.' mod='cooperativemaker'}</p>
    {/if}
  </section>
{/block}
