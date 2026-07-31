

<div class="tab-pane fade{if !$product.description} in active{/if}"
   id="product-details"
   data-product="{$product.embedded_attributes|json_encode}"
   role="tabpanel"
   >
   <div class="js-product-attributes-source">    

   {block name='product_reference'}

   {if isset($product_manufacturer->id)}
   <div class="product-manufacturer">
      {if isset($manufacturer_image_url)}
      <a href="{$product_brand_url|escape:'htmlall':'UTF-8'}">
      <img src="{$manufacturer_image_url|escape:'htmlall':'UTF-8'}" class="img img-thumbnail manufacturer-logo" alt="{$product_manufacturer->name|escape:'htmlall':'UTF-8'}" loading="lazy">
      </a>
      {else}
      <label class="label">{l s='Brand' d='Shop.Theme.Catalog'}</label>
      <span>
      <a href="{$product_brand_url|escape:'htmlall':'UTF-8'}">{$product_manufacturer->name|escape:'htmlall':'UTF-8'}</a>
      </span>
      {/if}
   </div>
   {/if}

   {if isset($product.reference_to_display) && $product.reference_to_display neq ''}   
   <div class="js-product-reference-source">
      <div class="product-reference">
         <label class="label">{l s='Reference' d='Shop.Theme.Catalog'} </label>
         <span itemprop="sku">: {$product.reference_to_display|escape:'htmlall':'UTF-8'}</span>
      </div>
   </div>
   {/if}
   {/block}

   {block name='product_quantities'}
   {if $product.show_quantities}
   <div class="product-quantities">
      <label class="label">{l s='In stock' d='Shop.Theme.Catalog'}</label>
      <span data-stock="{$product.quantity|escape:'htmlall':'UTF-8'}" data-allow-oosp="{$product.allow_oosp|escape:'htmlall':'UTF-8'}">: {$product.quantity|escape:'htmlall':'UTF-8'} {$product.quantity_label|escape:'htmlall':'UTF-8'}</span>
   </div>
   {/if}
   {/block}

   {block name='product_availability_date'}
   {if $product.availability_date}
   <div class="product-availability-date">
      <label>{l s='Availability date' d='Shop.Theme.Catalog'} </label>
      <span>: {$product.availability_date|escape:'htmlall':'UTF-8'}</span>
   </div>
   {/if}
   {/block}

   {block name='product_out_of_stock'}
   <div class="product-out-of-stock">
      {hook h='actionProductOutOfStock' product=$product}
   </div>
   {/block}    

   <div class="qtyprogress">
      <span class="quantityavailable">
      {if $product.quantity <= 0}
         <span>{l s='Out of Stock' d='Shop.Theme.Actions'}</span>
      {else}
         <span>{l s='Hurry! only' d='Shop.Theme.Actions'} <strong class="quantity">{$product.quantity|escape:'htmlall':'UTF-8'} </strong>{l s='items left in stock.' d='Shop.Theme.Actions'}</span>
      {/if}
      </span>      
      <div class="progress">
         <div class="progress-bar" role="progressbar"></div>
      </div>
   </div>  

   </div>
   {block name='product_condition'}
   {if $product.condition}
   <div class="product-condition">
      <label class="label">{l s='Condition' d='Shop.Theme.Catalog'} </label>
      <link itemprop="itemCondition" href="{$product.condition.schema_url|escape:'htmlall':'UTF-8'}"/>
      <span>{$product.condition.label|escape:'htmlall':'UTF-8'}</span>
   </div>
   {/if}
   {/block}
   {block name='product_features'}
   {if $product.grouped_features}
   <section class="product-features">
      <h3 class="h6">{l s='Data sheet' d='Shop.Theme.Catalog'}</h3>
      <dl class="data-sheet">
         {foreach from=$product.grouped_features item=feature}
         <dt class="name">{$feature.name|escape:'htmlall':'UTF-8'}</dt>
         <dd class="value">{$feature.value|escape:'htmlall'|nl2br nofilter}</dd>
         {/foreach}
      </dl>
   </section>
   {/if}
   {/block}   
   {* if product have specific references, a table will be added to product details section *}
   {block name='product_specific_references'}
   {if !empty($product.specific_references)}
   <section class="product-features">
      <h3 class="h6">{l s='Specific References' d='Shop.Theme.Catalog'}</h3>
      <dl class="data-sheet">
         {foreach from=$product.specific_references item=reference key=key}
         <dt class="name">{$key|escape:'htmlall':'UTF-8'}</dt>
         <dd class="value">{$reference|escape:'htmlall':'UTF-8'}</dd>
         {/foreach}
      </dl>
   </section>
   {/if}
   {/block}
</div>
