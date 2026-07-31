{**
 * TWIZA Clair — featured products override.
 * Renders the design's .product cards with REAL catalog data.
 * Heading + "all products" CTA live in the theme's index.tpl Section 4.
 *}
{if $products}
  <div class="products">
    {foreach from=$products item="product"}
      <article class="product" data-id-product="{$product.id_product}">
        <div class="product__media">
          {* CooperativeMaker: show a badge for each cooperative the product is assigned to. *}
          {if !empty($product.cooperatives)}
            {foreach from=$product.cooperatives item="coop"}
              <a class="product__coop-badge" href="{$coop.url|escape:'html':'UTF-8'}">{$coop.name|escape:'html':'UTF-8'}</a>
            {/foreach}
          {elseif !empty($product.manufacturer_name)}
            <span class="product__tag">{$product.manufacturer_name}</span>
          {/if}
          <button class="wish" type="button" data-wish aria-label="{l s='Add to wishlist' d='Shop.Theme.Actions'}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20s-7-4.6-7-9.3A3.7 3.7 0 0 1 12 8a3.7 3.7 0 0 1 7-2.3c0 4.7-7 9.3-7 9.3Z"></path></svg>
          </button>
          <a href="{$product.url}" class="product__imglink">
            {if $product.cover}
              <img src="{$product.cover.bySize.home_default.url}" alt="{if !empty($product.cover.legend)}{$product.cover.legend}{else}{$product.name|escape:'html'}{/if}" loading="lazy">
            {else}
              <img src="{$urls.no_picture_image.bySize.home_default.url}" alt="{$product.name|escape:'html'}" loading="lazy">
            {/if}
          </a>
        </div>
        <div class="product__body">
          <h3 class="product__name"><a href="{$product.url}">{$product.name|truncate:42:'…'}</a></h3>
          {if !empty($product.reference)}<p class="product__desc">{$product.reference}</p>{/if}
          <div class="product__foot">
            {if $product.show_price}
              <div class="product__price">
                {if $product.has_discount}<del class="product__old">{$product.regular_price}</del> {/if}{$product.price}
              </div>
            {else}
              <div class="product__price"></div>
            {/if}
            <a class="product__add" href="{$product.url}">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"></path></svg>
              {l s='Voir' d='Shop.Theme.Actions'}
            </a>
          </div>
        </div>
      </article>
    {/foreach}
  </div>
{/if}
