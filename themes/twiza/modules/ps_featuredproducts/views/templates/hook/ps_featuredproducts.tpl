{**
 * TWIZA Clair — featured products.
 * Grid only: the heading and CTA come from the rail that includes this widget
 * (see _partials/tw-rail.tpl). Outputs nothing when there are no products, so
 * the surrounding rail can hide itself.
 *}
{if $products}
  <div class="products">
    {foreach from=$products item="product"}
      {include file='_partials/tw-product-card.tpl' product=$product}
    {/foreach}
  </div>
{/if}
