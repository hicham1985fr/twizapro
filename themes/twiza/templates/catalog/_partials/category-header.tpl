{**
 * TWIZA Clair — Category header (hero)
 *
 * Renders the native category cover image as the band background with the
 * category name + description overlaid. Both the image and the description are
 * the standard PrestaShop category fields, so staff edit them in BO ▸
 * Catalogue ▸ Catégories (no extra module needed). No copy is ever written
 * here: a category with no description shows its name alone.
 *
 * TWO SHAPES (owner's mockup ex_twiza.jpeg, approved 2026-10-02):
 *   - the Marketplace root keeps the full-bleed photo band it always had;
 *   - every category below it is a ROUNDED CARD inside the page width, under
 *     the breadcrumb (catalog/listing/category.tpl places it), with the text on
 *     a light scrim, as the mockup draws it.
 * `is_root_category` decides — the core's flag, present on the ajax re-render
 * too (ps_facetedsearch replaces #js-product-list-header with this file,
 * rendered by CategoryController without any module hook).
 *
 * THE PICTURE, in order:
 *   1. the category's own image;
 *   2. below the root's children, the PARENT's image — a shelf with no photo
 *      shows its family's, a rayon shows « Univers du Maroc »'s. A child of
 *      the root does not borrow the Marketplace's own photo: that band means
 *      « the whole shop », not « this aisle »;
 *   3. otherwise the cream band, same shape, title only.
 * The parent's file is looked up on disk because nothing in the template says
 * whether a category has an image except its own presented object.
 *
 * The background uses the ORIGINAL uploaded file (img/c/{id}.jpg) with
 * object-fit:cover — so any photo (portrait, landscape, square) fills the
 * banner without distortion and without PrestaShop's letterbox padding.
 *}
<div id="js-product-list-header">
    {if $listing.pagination.items_shown_from == 1}
        {assign var=twIsRTL value=($language.iso_code == 'ar')}
        {assign var=twIsRoot value=(!empty($category.is_root_category))}
        {assign var=twHeroImg value=''}
        {if !empty($category.image.large.url)}
            {assign var=twHeroImg value="`$urls.img_cat_url``$category.id`.jpg"}
        {elseif !$twIsRoot && $category.level_depth > 2 && $category.id_parent > 0 && is_file("`$smarty.const._PS_CAT_IMG_DIR_``$category.id_parent`.jpg")}
            {assign var=twHeroImg value="`$urls.img_cat_url``$category.id_parent`.jpg"}
        {/if}
        <div class="tw-cat-hero{if !$twIsRoot} tw-cat-hero--card{/if}{if $twHeroImg} tw-cat-hero--photo{else} tw-cat-hero--plain{/if}"{if $twIsRTL} dir="rtl"{/if}>
            {if $twHeroImg}
                <div class="tw-cat-hero__media">
                    <img class="tw-cat-hero__bg" src="{$twHeroImg}" alt="{if !empty($category.image.legend)}{$category.image.legend}{else}{$category.name}{/if}" loading="eager">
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
