
{**
 * Front-office template: Landing Page Category Products section.
 *
 * WHY THIS TEMPLATE EXISTS:
 *   The ps_categoryproducts module was suppressed from displayFooterProduct
 *   in hookDisplayProductExtraContent() via the Cache API. This template
 *   renders the same category products in our controlled position: AFTER
 *   Features → Reviews → Related Products, as the FOURTH section.
 *
 * Variables:
 *   $landing_category_products - array of enriched product data
 *   $landing_category_name    - name of the product's default category
 *}

{if $landing_category_products && count($landing_category_products) > 0}
    <section class="ps-landing-category-products">
        <div class="container">
            <h2 class="ps-landing-section-title">
                {if $landing_category_name}
                    {$landing_category_name|escape:'htmlall':'UTF-8'}
                {else}
                    {l s='Products in the same category' mod='ps_productlanding'}
                {/if}
            </h2>

            <div class="ps-landing-category-grid">
                {foreach from=$landing_category_products item=product}
                    <article class="ps-landing-category-card">
                        {* Product Image *}
                        <a href="{$product.url|escape:'htmlall':'UTF-8'}"
                           class="ps-landing-category-image-link"
                           title="{$product.name|escape:'htmlall':'UTF-8'}">
                            {if $product.cover_image}
                                <img src="{$product.cover_image|escape:'htmlall':'UTF-8'}"
                                     alt="{$product.name|escape:'htmlall':'UTF-8'}"
                                     loading="lazy"
                                     class="ps-landing-category-image" />
                            {else}
                                <span class="ps-landing-category-no-image">
                                    {l s='No image' mod='ps_productlanding'}
                                </span>
                            {/if}
                        </a>

                        {* Product Info *}
                        <div class="ps-landing-category-info">
                            <h3 class="ps-landing-category-name">
                                <a href="{$product.url|escape:'htmlall':'UTF-8'}"
                                   title="{$product.name|escape:'htmlall':'UTF-8'}">
                                    {$product.name|escape:'htmlall':'UTF-8'}
                                </a>
                            </h3>

                            <div class="ps-landing-category-price">
                                {if isset($product.price_amount) && $product.price_amount > 0}
                                    {if isset($product.specific_prices) && $product.specific_prices}
                                        <span class="ps-landing-category-price-old">
                                            {$product.regular_price|escape:'htmlall':'UTF-8'}
                                        </span>
                                    {/if}
                                    <span class="ps-landing-category-price-current">
                                        {$product.price|escape:'htmlall':'UTF-8'}
                                    </span>
                                {/if}
                            </div>
                        </div>
                    </article>
                {/foreach}
            </div>
        </div>
    </section>
{/if}
