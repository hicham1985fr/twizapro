
{**
 * Front-office template: Rating bar displayed under product title.
 *
 * Rendered by hookDisplayProductListReviews.
 * Shows average star rating and review count.
 *
 * Variables:
 *   $rating_avg   - float Average rating (e.g. 4.7)
 *   $rating_count - int   Number of reviews
 *}

<style>
.ps-landing-rating-bar {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 6px 0;
}
.ps-landing-rating-stars {
    display: inline-flex;
    gap: 1px;
}
.ps-landing-rating-star {
    font-size: 16px;
    color: #ddd;
}
.ps-landing-rating-star--active {
    color: #f5a623;
}
.ps-landing-rating-star--half {
    position: relative;
    color: #ddd;
}
.ps-landing-rating-star--half::before {
    content: '\2605';
    position: absolute;
    left: 0;
    overflow: hidden;
    width: 50%;
    color: #f5a623;
}
.ps-landing-rating-avg {
    font-size: 14px;
    font-weight: 700;
    color: #333;
}
.ps-landing-rating-count {
    font-size: 13px;
    color: #888;
}
.ps-landing-rating-count a {
    color: #e67e22;
    text-decoration: none;
}
.ps-landing-rating-count a:hover {
    text-decoration: underline;
}
</style>

<div class="ps-landing-rating-bar">
    <div class="ps-landing-rating-stars">
        {assign var="full_stars" value=$rating_avg|floor}
        {assign var="has_half" value=($rating_avg - $full_stars >= 0.3 && $rating_avg - $full_stars < 0.8)}
        {for $s=1 to 5}
            {if $s <= $full_stars}
                <span class="ps-landing-rating-star ps-landing-rating-star--active">&#9733;</span>
            {elseif $has_half && $s == $full_stars + 1}
                <span class="ps-landing-rating-star ps-landing-rating-star--half">&#9733;</span>
            {else}
                <span class="ps-landing-rating-star">&#9733;</span>
            {/if}
        {/for}
    </div>
    <span class="ps-landing-rating-avg">{$rating_avg}</span>
    <span class="ps-landing-rating-count">
        <a href="#ps-landing-reviews" onclick="document.querySelector('.ps-landing-reviews').scrollIntoView({ldelim}behavior:'smooth'{rdelim}); return false;">
            ({$rating_count} {l s='avis clients' mod='ps_productlanding'})
        </a>
    </span>
</div>
