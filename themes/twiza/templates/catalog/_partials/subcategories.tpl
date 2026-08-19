{**
 * TWIZA Clair — Subcategories block (marketplace / category pages)
 *
 * Brief « Améliorations design de la Marketplace », point 4:
 *   « Présenter "Art du Métal" et "Art du Textile" sous forme de cartes
 *     horizontales plus modernes avec image, courte description et flèche de
 *     navigation. »
 *
 * So the card is now a ROW — square thumbnail at the start, text block in the
 * middle, arrow pinned at the end — where it used to be a tall cover card with
 * the name overlaid on the photo. The photo no longer carries text, so it needs
 * no scrim and stays legible whatever was uploaded.
 *
 * The description is the native category description (BO ▸ Catalogue ▸
 * Catégories), stripped of its HTML and truncated: those fields hold full
 * paragraphs, and a card wants one line. A category with no description simply
 * renders without one — the row keeps its shape.
 *}
{* A child with no sellable product is dropped: its row would lead to an empty
   listing. twizacontent counts them (subcat_counts) — a category present in the
   map has at least one. The filtering happens BEFORE the section is opened, so a
   parent whose children are all empty prints nothing at all rather than a
   heading over an empty list. With the module off the map is absent and every
   child renders, exactly as before. *}
{assign var=twScRows value=[]}
{foreach from=$subcategories|default:[] item=twScRow}
  {if !isset($twiza_content.subcat_counts) || isset($twiza_content.subcat_counts[$twScRow.id_category])}
    {append var=twScRows value=$twScRow}
  {/if}
{/foreach}

{if !empty($twScRows)}
  {if (isset($display_subcategories) && $display_subcategories eq 1) || !isset($display_subcategories) }
    {assign var=twScIsRTL value=($language.iso_code == 'ar')}
    <section id="subcategories" class="tw-subcats"{if $twScIsRTL} dir="rtl"{/if}>
      <h2 class="tw-subcats__heading">{if $twScIsRTL}الفئات الفرعية{else}Sous-catégories{/if}</h2>

      <ul class="tw-subcats__grid">
        {foreach from=$twScRows item=subcategory}
          {assign var=twScDesc value=($subcategory.description|default:''|strip_tags|trim)}
          <li class="tw-subcat">
            <a class="tw-subcat__link" href="{$subcategory.url}" title="{$subcategory.name|escape:'html':'UTF-8'}">
              {* The core `category_default` thumbnail is FITTED into 141×180 and
                 padded with white, so how much of the tile is photograph depends
                 on the aspect of whatever was uploaded — under object-fit:cover
                 that white is part of the picture and the strips read as
                 different sizes. twizacontent cuts a proper 6:5 cover instead;
                 the core format stays as the fallback when there is no crop. *}
              {assign var=twScCover value=$twiza_content.subcat_covers[$subcategory.id_category]|default:''}
              <span class="tw-subcat__media">
                {if $twScCover}
                  <img class="tw-subcat__img" src="{$twScCover}" alt="{$subcategory.name|escape:'html':'UTF-8'}" loading="lazy">
                {elseif !empty($subcategory.image.large.url)}
                  <img class="tw-subcat__img" src="{$subcategory.image.large.url}" alt="{$subcategory.name|escape:'html':'UTF-8'}" loading="lazy">
                {else}
                  <span class="tw-subcat__ph" aria-hidden="true"></span>
                {/if}
              </span>

              <span class="tw-subcat__body">
                <span class="tw-subcat__name">{$subcategory.name|escape:'html':'UTF-8'}</span>
                {if $twScDesc}
                  <span class="tw-subcat__desc">{$twScDesc|truncate:95:'…'|escape:'html':'UTF-8'}</span>
                {/if}
              </span>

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
