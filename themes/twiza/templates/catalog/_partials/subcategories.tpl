{**
 * TWIZA Clair — Subcategories block (marketplace / category pages)
 *
 * Replaces classic's img-fluid-in-a-square markup (which left the cream khatem
 * placeholder showing around portrait/landscape photos) with clean cover cards:
 * the category image fills the card (object-fit:cover), the name is overlaid at
 * the bottom over a gradient, and a hover reveals an accent arrow + zooms the
 * photo — mirroring the homepage "univers" cards and the category hero.
 * Native PS category image + name, so staff edit them in BO ▸ Catégories.
 *}
{if !empty($subcategories)}
  {if (isset($display_subcategories) && $display_subcategories eq 1) || !isset($display_subcategories) }
    {assign var=twScIsRTL value=($language.iso_code == 'ar')}
    <section id="subcategories" class="tw-subcats"{if $twScIsRTL} dir="rtl"{/if}>
      <h2 class="tw-subcats__heading">{if $twScIsRTL}الفئات الفرعية{else}Sous-catégories{/if}</h2>

      <ul class="tw-subcats__grid">
        {foreach from=$subcategories item=subcategory}
          <li class="tw-subcat">
            <a class="tw-subcat__link" href="{$subcategory.url}" title="{$subcategory.name|escape:'html':'UTF-8'}">
              <div class="tw-subcat__media">
                {if !empty($subcategory.image.large.url)}
                  <img class="tw-subcat__img" src="{$subcategory.image.large.url}" alt="{$subcategory.name|escape:'html':'UTF-8'}" loading="lazy">
                {else}
                  <span class="tw-subcat__ph" aria-hidden="true"></span>
                {/if}
              </div>
              <span class="tw-subcat__name">{$subcategory.name|escape:'html':'UTF-8'}</span>
              <span class="tw-subcat__go" aria-hidden="true">
                <svg class="arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
              </span>
            </a>
          </li>
        {/foreach}
      </ul>
    </section>
  {/if}
{/if}
