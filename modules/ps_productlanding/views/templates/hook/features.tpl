
{**
 * Front-office template: Landing Page Features section.
 *
 * Rendered by hookDisplayFooterProduct.
 * Large image cards with title below — matches COD landing page style.
 *
 * Variables:
 *   $landing_features - array of feature items (already language-resolved)
 *   $upload_url       - public URL to the module uploads directory
 *}

<section class="ps-landing-features">
    <div class="container">
        <h2 class="ps-landing-section-title">{l s='Why Choose This Product' mod='ps_productlanding'}</h2>
        <p class="ps-landing-section-subtitle">{l s='Discover the key advantages of this product at a glance.' mod='ps_productlanding'}</p>

        <div class="ps-landing-features-grid">
            {foreach from=$landing_features item=feature key=fi}
                <div class="ps-landing-feature-card">
                    {if $feature.image}
                        <div class="ps-landing-feature-image">
                            <img src="{$upload_url}{$feature.image|escape:'htmlall':'UTF-8'}"
                                 alt="{$feature.title|escape:'htmlall':'UTF-8'}"
                                 loading="lazy" />
                        </div>
                    {/if}
                    <div class="ps-landing-feature-info">
                        <h3 class="ps-landing-feature-title">
                            {$feature.title|escape:'htmlall':'UTF-8'}
                        </h3>
                        {if $feature.description}
                            <p class="ps-landing-feature-desc">
                                {$feature.description|escape:'htmlall':'UTF-8'}
                            </p>
                        {/if}
                    </div>
                </div>
            {/foreach}
        </div>
    </div>
</section>
