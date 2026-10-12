{**
 * TWIZA Clair — Faceted-search panel (ps_facetedsearch override)
 *
 * Brief « Améliorations design de la Marketplace », point 2:
 *   « Rendre le panneau de filtres plus compact et plus lisible. Ajouter une
 *     action "Réinitialiser" et conserver les filtres Catégories,
 *     Disponibilité, Sélections et Prix. »
 *
 * This overrides the MODULE's template, not classic's
 * catalog/_partials/facets.tpl — ps_facetedsearch renders its own file and
 * iterates $displayedFacets (classic's iterates $facets), so a theme-level
 * _partials override is never reached on this shop.
 *
 * Kept verbatim from the module because its JS binds to them: the #search_filters
 * id, data-type / data-name on each section, the facet_{id} ids, the
 * faceted-slider markup and its data-slider-* attributes, and js-search-link.
 *
 * Changed:
 *   - one panel head (« Filtres ») carrying « Réinitialiser » at the far end,
 *     replacing the stray "Filter By" line plus a clear-all block that only
 *     appeared once a filter was active. The action now always holds its place —
 *     muted and inert when there is nothing to reset — so it never shifts;
 *   - a single facet title instead of the module's two (one hidden-sm-down, one
 *     for mobile), which is what made the panel tall;
 *   - each facet is an ACCORDION (mockup ex_twiza.jpeg, 2026-10-02): its title
 *     is a real <button> with aria-expanded / aria-controls and a chevron, its
 *     list carries `hidden` when closed. Bootstrap's data-toggle="collapse" is
 *     gone — its own handler would fight the theme's. The first three facets
 *     and any facet with a ticked value render open; custom.4.js ▸
 *     facetAccordion handles clicks and restores the visitor's choices after
 *     each ajax re-render;
 *   - 2026-10-12 — AS ON ETSY (owner, Marketplace step 3): a list longer than
 *     six shows six (and every ticked value) behind « Voir plus », a list
 *     longer than twelve gets a box to find a value by typing, and the price
 *     is chosen from ranges (Moins de 100 Dh … Plus de 1 000 Dh) or typed as
 *     a minimum and a maximum instead of the slider. All three only take
 *     effect once custom.4.js has made the drawer (body.tw-drawer-ready):
 *     without JavaScript every value shows and the slider stays;
 *   - no facet is filtered out here: which facets exist is a BO decision
 *     (BO ▸ Modules ▸ Recherche à facettes), and the four the brief names are
 *     the four configured today.
 *}
{* With filters ticked down to a single piece the module may have no facet
   left to offer, and the panel used to vanish — taking « Réinitialiser tout »
   and the shelf's « Catégorie » block with it. The head stays while a filter
   is active. *}
{if $displayedFacets|count || $activeFilters|count}
  {assign var=twFsIsRTL value=($language.iso_code == 'ar')}
  <div id="search_filters" class="tw-facets"{if $twFsIsRTL} dir="rtl"{/if}>

    {block name='facets_title'}
      <div class="tw-facets__head">
        <span class="tw-facets__title">
          <svg class="tw-facets__ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M3 6h18M6 12h12M10 18h4"/></svg>
          {if $twFsIsRTL}عوامل التصفية{else}Filtres{/if}
        </span>

        {block name='facets_clearall_button'}
          {if $activeFilters|count}
            <div id="_desktop_search_filters_clear_all" class="clear-all-wrapper">
              <button data-search-url="{$clear_all_link}" class="btn btn-tertiary js-search-filters-clear-all tw-facets__reset" type="button">
                {if $twFsIsRTL}إعادة تعيين الكل{else}Réinitialiser tout{/if}
              </button>
            </div>
          {else}
            <span class="tw-facets__reset tw-facets__reset--off" aria-hidden="true">
              {if $twFsIsRTL}إعادة تعيين الكل{else}Réinitialiser tout{/if}
            </span>
          {/if}
        {/block}
      </div>
    {/block}

    {* ORDER AND NAMES, as the owner's mockup draws the column (2026-10-02):
       Catégorie · Univers · Type · Style / Collection · Matière · the rest ·
       Prix last. ps_facetedsearch hands the facets over in its BO order; they
       are re-sorted here, for display only.

       The facets are recognised by type, and features by their NAME in the
       page's language — the theme names no database id, and this file is
       re-rendered by the module on every filter click, where no theme or
       module variable is assigned. A feature renamed in the back office simply
       keeps its own name and falls in with « the rest »; nothing breaks.

       Only the visible title changes. `data-name`, the radio `name` and the
       slider's label keep the module's own label: the filter URLs
       (?q=Type-Hanbel) are built from it.

       « Univers » is the ORIGINE feature: the five values (Khémisset, Boujaad,
       Azilal, Beni Ouarain, Taznakht) are the territories the universes are
       named after, and its counts are the module's own. The « Nos Univers »
       categories (194) cannot be a facet here — ps_facetedsearch only offers
       the current category's children — and hold five products between them.

       « Type de tapis » on the Tapis shelf only, recognised by its slug like
       the shelf strip's icons (the slug is « tapis » in both languages): on the
       family the same facet lists cushions, plaids and cloth. *}
    {assign var=twRugShelf value=(isset($category.link_rewrite) && $category.link_rewrite == 'tapis')}
    {assign var=twOrdered value=[]}
    {foreach from=[0,1,2,3,4,5,6,7,8,9] item=twRank}
      {foreach from=$displayedFacets item=twFc}
        {assign var=twL value=$twFc.label}
        {assign var=twR value=8}
        {if $twFc.type == 'category'}
          {assign var=twR value=0}
          {if $twFsIsRTL}{assign var=twL value='التصنيف'}{else}{assign var=twL value='Catégorie'}{/if}
        {elseif $twFc.type == 'price'}
          {assign var=twR value=9}
        {elseif $twFc.type == 'feature' && in_array($twFc.label, ['Origine', 'المنشأ'])}
          {assign var=twR value=1}
          {if $twFsIsRTL}{assign var=twL value='العوالم'}{else}{assign var=twL value='Univers'}{/if}
        {elseif $twFc.type == 'feature' && in_array($twFc.label, ['Type', 'النوع'])}
          {assign var=twR value=2}
          {if $twRugShelf}{if $twFsIsRTL}{assign var=twL value='نوع الزربية'}{else}{assign var=twL value='Type de tapis'}{/if}{/if}
        {elseif $twFc.type == 'feature' && in_array($twFc.label, ['Style', 'النمط'])}
          {assign var=twR value=3}
          {if $twFsIsRTL}{assign var=twL value='النمط / المجموعة'}{else}{assign var=twL value='Style / Collection'}{/if}
        {elseif $twFc.type == 'feature' && in_array($twFc.label, ['Matière', 'المادّة'])}
          {assign var=twR value=4}
        {* Couleur and Dimensions follow Matière, as in the mockup (owner, 2026-10-02:
           « أضف خانتي اللون والمقاس للزرابي » — data from bin/catalog/rug-colour-size.php). *}
        {elseif $twFc.type == 'feature' && in_array($twFc.label, ['Couleur principale', 'اللون الرئيسي'])}
          {assign var=twR value=5}
        {elseif $twFc.type == 'feature' && in_array($twFc.label, ['Dimensions', 'المقاس'])}
          {assign var=twR value=6}
        {elseif $twFc.type == 'feature' || $twFc.type == 'attribute_group'}
          {assign var=twR value=7}
        {/if}
        {if $twR == $twRank}{append var=twOrdered value=['facet' => $twFc, 'label' => $twL]}{/if}
      {/foreach}
    {/foreach}

    {* A SHELF HAS NO CHILDREN, so ps_facetedsearch offers it no « Catégorie »
       facet — but the mockup ticks « Tapis » among its siblings. The siblings
       come from the shelf strip's own list (`ts_shelf_strip`, twizasolidarity),
       each a link to its shelf with the shelf's real product count, the current
       one ticked. It is NAVIGATION, not a filter: ticking another shelf opens
       that shelf. On a family the native facet does the filtering and this is
       not drawn. The module's variable is absent when the faceted search
       re-renders this file, so custom.4.js ▸ facetAccordion keeps the block
       from the first render and puts it back. *}
    {assign var=twShelfSiblings value=false}
    {if !empty($ts_shelf_strip)}
      {foreach from=$ts_shelf_strip item=twSh}{if $twSh.active}{assign var=twShelfSiblings value=true}{/if}{/foreach}
    {/if}
    {if $twShelfSiblings}
      {assign var=_expand_id value=10|mt_rand:100000}
      <section class="facet clearfix tw-facet tw-facet--shelves is-open" data-type="tw-shelves" data-name="tw-shelves">
        <h3 class="tw-facet__title">
          <button type="button" class="tw-facet__toggle" id="facet_btn_{$_expand_id}" aria-expanded="true" aria-controls="facet_{$_expand_id}">
            <span class="h6 facet-title">{if $twFsIsRTL}التصنيف{else}Catégorie{/if}</span>
            <svg class="tw-facet__chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M6 9l6 6 6-6"/></svg>
          </button>
        </h3>
        <ul id="facet_{$_expand_id}" class="tw-facet__list" aria-labelledby="facet_btn_{$_expand_id}">
          {foreach from=$ts_shelf_strip item=twSh}
            <li>
              <a class="facet-label tw-facet__nav{if $twSh.active} active{/if}" href="{$twSh.url|escape:'html':'UTF-8'}"{if $twSh.active} aria-current="page"{/if}>
                <span class="custom-checkbox" aria-hidden="true"><input type="checkbox" tabindex="-1"{if $twSh.active} checked{/if} disabled><span><i class="material-icons rtl-no-flip checkbox-checked">&#xE5CA;</i></span></span>
                <span class="tw-facet__navname">{$twSh.name|escape:'html':'UTF-8'}</span>
                <span class="magnitude">({$twSh.count|intval})</span>
              </a>
            </li>
          {/foreach}
        </ul>
      </section>
    {/if}

    {assign var=twOpenOffset value=0}{if $twShelfSiblings}{assign var=twOpenOffset value=1}{/if}
    {foreach from=$twOrdered item="twF" name=twFacets}
      {assign var=facet value=$twF.facet}
      {assign var=_expand_id value=10|mt_rand:100000}
      {assign var=_collapse value=true}
      {foreach from=$facet.filters item="filter"}
        {if $filter.active}{assign var=_collapse value=false}{/if}
      {/foreach}
      {* OPEN AT REST: the first three (on a family that is Catégories, Type,
         Style), and any facet holding an active value — a ticked box must never
         hide inside a closed panel. The visitor's own openings and closings are
         remembered by custom.4.js ▸ facetAccordion and put back after every
         ajax re-render, which comes through this same file. *}
      {assign var=twFacetOpen value=(!$_collapse || ($smarty.foreach.twFacets.index + $twOpenOffset) < 3)}
      <section class="facet clearfix tw-facet{if $twFacetOpen} is-open{/if}{if !$_collapse} has-active{/if}" data-type="{$facet.type}" data-name="{$facet.label}">

        <h3 class="tw-facet__title">
          <button type="button" class="tw-facet__toggle" id="facet_btn_{$_expand_id}"
                  aria-expanded="{if $twFacetOpen}true{else}false{/if}" aria-controls="facet_{$_expand_id}">
            <span class="h6 facet-title">{$twF.label}</span>
            <svg class="tw-facet__chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M6 9l6 6 6-6"/></svg>
          </button>
        </h3>

        {if in_array($facet.widgetType, ['radio', 'checkbox'])}
          {block name='facet_item_other'}
            {assign var=twShown value=0}
            {foreach from=$facet.filters item="filter"}{if $filter.displayed}{assign var=twShown value=$twShown+1}{/if}{/foreach}
            {if $twShown > 12}
              <div class="tw-facet__find" data-for="facet_{$_expand_id}">
                <input type="search" class="tw-facet__findinput" autocomplete="off"
                       aria-label="{if $twFsIsRTL}ابحث في «{$twF.label}»{else}Chercher dans « {$twF.label} »{/if}"
                       placeholder="{if $twFsIsRTL}ابحث في «{$twF.label}»…{else}Chercher dans « {$twF.label} »…{/if}">
              </div>
            {/if}
            {assign var=twIdx value=0}
            <ul id="facet_{$_expand_id}" class="tw-facet__list{if $twShown > 6} tw-facet__list--long{/if}" aria-labelledby="facet_btn_{$_expand_id}"{if !$twFacetOpen} hidden{/if}>
              {foreach from=$facet.filters key=filter_key item="filter"}
                {if !$filter.displayed}
                  {continue}
                {/if}
                {assign var=twIdx value=$twIdx+1}
                <li{if $twIdx > 6 && !$filter.active} class="tw-facet__extra"{/if}>
                  <label class="facet-label{if $filter.active} active {/if}" for="facet_input_{$_expand_id}_{$filter_key}">
                    {if $facet.multipleSelectionAllowed}
                      <span class="custom-checkbox">
                        <input id="facet_input_{$_expand_id}_{$filter_key}" data-search-url="{$filter.nextEncodedFacetsURL}" type="checkbox" {if $filter.active }checked{/if}>
                        {if isset($filter.properties.color)}
                          <span class="color" style="background-color:{$filter.properties.color}"></span>
                        {elseif isset($filter.properties.texture)}
                          <span class="color texture" style="background-image:url({$filter.properties.texture})"></span>
                        {else}
                          <span {if !$js_enabled} class="ps-shown-by-js" {/if}><i class="material-icons rtl-no-flip checkbox-checked">&#xE5CA;</i></span>
                        {/if}
                      </span>
                    {else}
                      <span class="custom-radio">
                        <input id="facet_input_{$_expand_id}_{$filter_key}" data-search-url="{$filter.nextEncodedFacetsURL}" type="radio" name="filter {$facet.label}" {if $filter.active }checked{/if}>
                        <span {if !$js_enabled} class="ps-shown-by-js" {/if}></span>
                      </span>
                    {/if}

                    <a href="{$filter.nextEncodedFacetsURL}" class="_gray-darker search-link js-search-link" rel="nofollow">
                      {$filter.label}
                      {if $filter.magnitude and $show_quantities}
                        <span class="magnitude">({$filter.magnitude})</span>
                      {/if}
                    </a>
                  </label>
                </li>
              {/foreach}
            </ul>
            {if $twShown > 6}
              <button type="button" class="tw-facet__more" aria-controls="facet_{$_expand_id}" aria-expanded="false"
                      data-more="{if $twFsIsRTL}عرض المزيد ({$twShown - 6}){else}Voir plus ({$twShown - 6}){/if}"
                      data-less="{if $twFsIsRTL}عرض أقل{else}Voir moins{/if}">{if $twFsIsRTL}عرض المزيد ({$twShown - 6}){else}Voir plus ({$twShown - 6}){/if}</button>
            {/if}
          {/block}

        {elseif $facet.widgetType == 'dropdown'}
          {block name='facet_item_dropdown'}
            <ul id="facet_{$_expand_id}" class="tw-facet__list" aria-labelledby="facet_btn_{$_expand_id}"{if !$twFacetOpen} hidden{/if}>
              <li>
                <div class="col-sm-12 col-xs-12 col-md-12 facet-dropdown dropdown">
                  <a class="select-title" rel="nofollow" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                    {$active_found = false}
                    <span>
                      {foreach from=$facet.filters item="filter"}
                        {if $filter.active}
                          {$filter.label}
                          {if $filter.magnitude and $show_quantities}({$filter.magnitude}){/if}
                          {$active_found = true}
                        {/if}
                      {/foreach}
                      {if !$active_found}{l s='(no filter)' d='Shop.Theme.Global'}{/if}
                    </span>
                    <i class="material-icons float-xs-right">&#xE5C5;</i>
                  </a>
                  <div class="dropdown-menu">
                    {foreach from=$facet.filters item="filter"}
                      {if !$filter.active}
                        <a rel="nofollow" href="{$filter.nextEncodedFacetsURL}" class="select-list js-search-link">
                          {$filter.label}
                          {if $filter.magnitude and $show_quantities}({$filter.magnitude}){/if}
                        </a>
                      {/if}
                    {/foreach}
                  </div>
                </div>
              </li>
            </ul>
          {/block}

        {elseif $facet.widgetType == 'slider'}
          {block name='facet_item_slider'}
            {foreach from=$facet.filters item="filter"}
              <ul id="facet_{$_expand_id}"
                class="faceted-slider tw-facet__list" aria-labelledby="facet_btn_{$_expand_id}"{if !$twFacetOpen} hidden{/if}
                data-slider-min="{$facet.properties.min}"
                data-slider-max="{$facet.properties.max}"
                data-slider-id="{$_expand_id}"
                data-slider-values="{$filter.value|@json_encode}"
                data-slider-unit="{$facet.properties.unit}"
                data-slider-label="{$facet.label}"
                data-slider-specifications="{$facet.properties.specifications|@json_encode}"
                data-slider-encoded-url="{$filter.nextEncodedFacetsURL}"
              >
                <li class="tw-price__slider">
                  <p id="facet_label_{$_expand_id}">{$filter.label}</p>
                  <div id="slider-range_{$_expand_id}"></div>
                </li>
                {* Etsy's price: ranges, then « Personnalisé ». custom.4.js ▸
                   priceRanges builds the URL exactly as the module's slider
                   does (its encoded URL + « label-unit-min-max ») and hands it
                   to the same `updateFacets` event. The bounds follow the catalogue (2026-10-12, 906 active):
                   389 under 100 Dh, 246 from 100 to 300, 168 from 300 to
                   1 000, 103 above. *}
                {assign var=twPv value=$filter.value}
                {assign var=twPmax value=$facet.properties.max|intval}
                {if $twFsIsRTL}
                  {assign var=twPr value=[['', '', 'كل الأسعار'], [0, 100, 'أقل من 100 د.م.'], [100, 300, 'من 100 إلى 300 د.م.'], [300, 1000, 'من 300 إلى 1000 د.م.'], [1000, $twPmax, 'أكثر من 1000 د.م.']]}
                {else}
                  {assign var=twPr value=[['', '', 'Tous les prix'], [0, 100, 'Moins de 100 Dh'], [100, 300, '100 à 300 Dh'], [300, 1000, '300 à 1 000 Dh'], [1000, $twPmax, 'Plus de 1 000 Dh']]}
                {/if}
                <li class="tw-price">
                  <ul class="tw-price__opts">
                    {foreach from=$twPr item=twP}
                      {if $twP[0] === ''}
                        {assign var=twPon value=empty($twPv)}
                      {else}
                        {assign var=twPon value=(!empty($twPv) && $twPv[0]|intval == $twP[0] && $twPv[1]|intval == $twP[1])}
                      {/if}
                      <li><button type="button" class="tw-price__opt{if $twPon} is-on{/if}" aria-pressed="{if $twPon}true{else}false{/if}" data-min="{$twP[0]}" data-max="{$twP[1]}">{$twP[2]}</button></li>
                    {/foreach}
                  </ul>
                  <div class="tw-price__custom">
                    <label class="tw-price__field"><span>{if $twFsIsRTL}من{else}Min{/if}</span>
                      <input type="number" inputmode="numeric" min="0" step="1" class="tw-price__min" value="{if !empty($twPv)}{$twPv[0]|intval}{/if}"></label>
                    <span class="tw-price__dash" aria-hidden="true">–</span>
                    <label class="tw-price__field"><span>{if $twFsIsRTL}إلى{else}Max{/if}</span>
                      <input type="number" inputmode="numeric" min="0" step="1" class="tw-price__max" value="{if !empty($twPv) && $twPv[1]|intval < $twPmax}{$twPv[1]|intval}{/if}"></label>
                    <button type="button" class="tw-price__go">{if $twFsIsRTL}تطبيق{else}OK{/if}</button>
                  </div>
                </li>
              </ul>
            {/foreach}
          {/block}
        {/if}
      </section>
    {/foreach}
  </div>
{else}
  <div id="search_filters" style="display:none;"></div>
{/if}
