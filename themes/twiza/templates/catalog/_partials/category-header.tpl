{**
 * TWIZA Clair — Category header (hero)
 *
 * Renders the native category cover image as the band background with the
 * category name + description overlaid inside a translucent frame (compact
 * height, so products still appear quickly). Both the image and the
 * description are the standard PrestaShop category fields, so staff edit them
 * in BO ▸ Catalogue ▸ Catégories (no extra module needed).
 *
 * The background uses the ORIGINAL uploaded file (img/c/{id}.jpg) with
 * object-fit:cover — so any photo (portrait, landscape, square) fills the
 * banner without distortion and without PrestaShop's letterbox padding.
 * When no cover image is set, the frame falls back to a clean cream band.
 *}
<div id="js-product-list-header">
    {if $listing.pagination.items_shown_from == 1}
        {assign var=twHasCover value=(!empty($category.image.large.url))}
        {assign var=twIsRTL value=($language.iso_code == 'ar')}
        <div class="tw-cat-hero{if $twHasCover} tw-cat-hero--photo{else} tw-cat-hero--plain{/if}"{if $twIsRTL} dir="rtl"{/if}>
            {if $twHasCover}
                <div class="tw-cat-hero__media">
                    <img class="tw-cat-hero__bg" src="{$urls.img_cat_url}{$category.id}.jpg" alt="{if !empty($category.image.legend)}{$category.image.legend}{else}{$category.name}{/if}" loading="eager">
                </div>
                <div class="tw-cat-hero__scrim"></div>
            {/if}
            <div class="tw-cat-hero__frame">
                <h1 class="tw-cat-hero__title h1">{$category.name}</h1>
                {if $category.description}
                    <div class="tw-cat-hero__desc" id="category-description">{$category.description nofilter}</div>
                {/if}
                {* TWIZA badges for the CATEGORY, and for nothing inside it.
                 * « منتجات موسمية » here is a statement about this shelf;
                 * repeated on a jar it would become a statement about the jar
                 * that nobody checked. The module assigns this variable only
                 * on a category page, and only with what is published. *}
                {if $twIsRTL}{assign var=twBadgeLabel value='ما تقوله تويزا عن هذه الفئة'}
                {else}{assign var=twBadgeLabel value='Ce que TWIZA dit de cette catégorie'}{/if}
                {include file='module:twizasolidarity/views/templates/hook/badges.tpl'
                         badges=$ts_category_badges|default:[] label=$twBadgeLabel}
            </div>
        </div>
    {/if}
</div>
