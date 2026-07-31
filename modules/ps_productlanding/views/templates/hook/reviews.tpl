
{**
 * Front-office template: Landing Page Reviews section.
 *
 * Horizontal slider with CSS scroll-snap. Shows 3 cards at a time on desktop.
 * If reviews fit in the viewport, arrows are hidden automatically.
 * Navigation via left/right arrows + touch swipe (native scroll-snap).
 *
 * Variables:
 *   $landing_reviews - array of review items (unlimited count)
 *   $upload_url      - public URL to the module uploads directory
 *}

<style>
.ps-landing-review-avatar {
    width: 100% !important;
    aspect-ratio: 4 / 5 !important;
    overflow: hidden !important;
    background: #f5f5f5 !important;
    margin-bottom: 12px;
    border-radius: 10px 10px 0 0;
}
.ps-landing-review-avatar img {
    width: 100% !important;
    height: 100% !important;
    object-fit: cover !important;
    display: block !important;
    border-radius: 0 !important;
}
.ps-landing-review-avatar-placeholder {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    width: 100% !important;
    height: 100% !important;
    background-color: #2fb5d2 !important;
    color: #fff !important;
    font-size: 1.4rem !important;
    font-weight: 700 !important;
}
</style>
<section class="ps-landing-reviews">
    <div class="container">
        <h2 class="ps-landing-section-title">{l s='What Our Customers Say' mod='ps_productlanding'}</h2>

        <div class="ps-landing-reviews-slider-wrapper">
            {* Left Arrow *}
            <button type="button" class="ps-landing-slider-arrow ps-landing-slider-arrow--left" aria-label="Previous">&#10094;</button>

            {* Scrollable Track *}
            <div class="ps-landing-reviews-track">
                {foreach from=$landing_reviews item=review key=ri}
                    <div class="ps-landing-review-card">
                        {* Avatar *}
                        <div class="ps-landing-review-avatar">
                            {if $review.avatar}
                                <img src="{$upload_url}{$review.avatar|escape:'htmlall':'UTF-8'}"
                                     alt="{$review.name|escape:'htmlall':'UTF-8'}"
                                     loading="lazy" />
                            {else}
                                <span class="ps-landing-review-avatar-placeholder">
                                    {$review.name|truncate:1:'':true|upper}
                                </span>
                            {/if}
                        </div>

                        {* Stars *}
                        <div class="ps-landing-review-stars">
                            {for $s=1 to 5}
                                <span class="ps-landing-star{if $s <= $review.rating} ps-landing-star--active{/if}">&#9733;</span>
                            {/for}
                        </div>

                        {* Review Text *}
                        {if $review.text}
                            <p class="ps-landing-review-text">
                                {$review.text|escape:'htmlall':'UTF-8'}
                            </p>
                        {/if}

                        {* Author info *}
                        <div class="ps-landing-review-author">
                            <span class="ps-landing-review-name">{$review.name|escape:'htmlall':'UTF-8'}</span>
                            {if $review.city}
                                <span class="ps-landing-review-city">&mdash; {$review.city|escape:'htmlall':'UTF-8'}</span>
                            {/if}
                        </div>
                    </div>
                {/foreach}
            </div>

            {* Right Arrow *}
            <button type="button" class="ps-landing-slider-arrow ps-landing-slider-arrow--right" aria-label="Next">&#10095;</button>
        </div>
    </div>
</section>

{* Minimal slider navigation JS — no external library *}
<script type="text/javascript">
(function() {
    var wrapper = document.querySelector('.ps-landing-reviews-slider-wrapper');
    if (!wrapper) return;

    var track = wrapper.querySelector('.ps-landing-reviews-track');
    var leftBtn = wrapper.querySelector('.ps-landing-slider-arrow--left');
    var rightBtn = wrapper.querySelector('.ps-landing-slider-arrow--right');

    if (!track || !leftBtn || !rightBtn) return;

    function getCardWidth() {
        var card = track.querySelector('.ps-landing-review-card');
        if (!card) return 300;
        var style = window.getComputedStyle(track);
        var gap = parseInt(style.gap) || 24;
        return card.offsetWidth + gap;
    }

    function updateArrows() {
        var maxScroll = track.scrollWidth - track.clientWidth;
        leftBtn.style.display = (track.scrollLeft <= 5) ? 'none' : '';
        rightBtn.style.display = (track.scrollLeft >= maxScroll - 5) ? 'none' : '';
    }

    leftBtn.addEventListener('click', function() {
        track.scrollBy({ left: -getCardWidth(), behavior: 'smooth' });
    });

    rightBtn.addEventListener('click', function() {
        track.scrollBy({ left: getCardWidth(), behavior: 'smooth' });
    });

    track.addEventListener('scroll', updateArrows);
    window.addEventListener('resize', updateArrows);

    // Initial state
    updateArrows();
})();
</script>
