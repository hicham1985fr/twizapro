
{**
 * Front-office template: Landing Page Related Products section.
 *
 * WHY THIS TEMPLATE EXISTS:
 *   The default Related Products block was suppressed by clearing the Smarty
 *   $accessories variable in hookDisplayProductExtraContent(). This template
 *   renders the same products in our controlled position: AFTER Features and
 *   Reviews, as the THIRD and final landing page section.
 *
 * RENDERING APPROACH:
 *   Each product card is rendered manually rather than including the theme's
 *   catalog/_partials/miniatures/product.tpl, because the miniature partial
 *   expects a "presented" product object (from ProductPresenter) whose
 *   structure varies between PS 1.7.x and 8.x. Using our own markup with
 *   Product::getProductProperties() data ensures cross-version compatibility.
 *
 *   The styling intentionally matches the Classic theme's product grid to
 *   maintain visual consistency.
 *
 * NO SCHEMA.ORG MARKUP:
 *   Per module requirements, no structured data is injected. This section
 *   is purely presentational.
 *
 * Variables:
 *   $landing_related_products - array of enriched product data
 *                               (from Product::getProductProperties + URL/image)
 *}

{if $landing_related_products && count($landing_related_products) > 0}
    <section class="ps-landing-related">
        <div class="container">
            <h2 class="ps-landing-section-title">
                {l s='You might also like' mod='ps_productlanding'}
            </h2>

            <div class="ps-landing-related-grid">
                {foreach from=$landing_related_products item=product}
                    <article class="ps-landing-related-card">
                        {* Product Image *}
                        <a href="{$product.url|escape:'htmlall':'UTF-8'}"
                           class="ps-landing-related-image-link"
                           title="{$product.name|escape:'htmlall':'UTF-8'}">
                            {if $product.cover_image}
                                <img src="{$product.cover_image|escape:'htmlall':'UTF-8'}"
                                     alt="{$product.name|escape:'htmlall':'UTF-8'}"
                                     loading="lazy"
                                     class="ps-landing-related-image" />
                            {else}
                                <span class="ps-landing-related-no-image">
                                    {l s='No image' mod='ps_productlanding'}
                                </span>
                            {/if}
                        </a>

                        {* Product Info *}
                        <div class="ps-landing-related-info">
                            {* Product Name *}
                            <h3 class="ps-landing-related-name">
                                <a href="{$product.url|escape:'htmlall':'UTF-8'}"
                                   title="{$product.name|escape:'htmlall':'UTF-8'}">
                                    {$product.name|escape:'htmlall':'UTF-8'}
                                </a>
                            </h3>

                            {* Product Price *}
                            <div class="ps-landing-related-price">
                                {if isset($product.price_amount) && $product.price_amount > 0}
                                    {* Show discounted price if applicable *}
                                    {if isset($product.specific_prices) && $product.specific_prices}
                                        <span class="ps-landing-related-price-old">
                                            {$product.regular_price|escape:'htmlall':'UTF-8'}
                                        </span>
                                    {/if}
                                    <span class="ps-landing-related-price-current">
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
