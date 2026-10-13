{**
 * TWIZA Clair — the bar above the products, as on Etsy (owner, 2026-10-13,
 * ADR-340 step 3)
 *
 * The category's name, then ONE row:
 *   « ⚙ Tous les filtres » (a grey pill, how many filters are on)
 *   · quick chips, scrolled sideways, a fade and « › » at the edge
 *   · how many creations, with an « i » that says what they are (and that
 *     delivery is free — owner, 2026-10-13: a fact, not a filter)
 *   · the sort, as words: « Trier par : Le plus pertinent ▾ ».
 *
 * The chips are REAL filters, applied at once (owner, 2026-10-13): under
 * 200 DH, « En promotion » when something is discounted, and the most
 * frequent values of the listing's own facets (Type, Matière, Technique,
 * Style, Origine…). This file cannot see the facets — ps_facetedsearch hands
 * the listing only their HTML — so custom.4.js ▸ quickChips builds them
 * from it, and each chip sends the value's own address through the module's
 * `updateFacets`: the ajax, the URL and the history stay the module's. An
 * active filter is a dark chip with « × ». Their words travel on data-*.
 *
 * ⚠ ps_facetedsearch replaces this whole element on every filter: anything
 * here is bound by delegation (custom.4.js), never directly.
 *}
{assign var=twPtIsRTL value=($language.iso_code == 'ar')}
{assign var=twPtCount value=$listing.pagination.total_items}
<div id="js-product-list-top" class="row products-selection tw-ctrlbar" data-total="{$twPtCount|intval}"{if $twPtIsRTL} dir="rtl"{/if}>
  {if $page.page_name == 'category' && !empty($category.name)}
    <h2 class="tw-ctrlbar__title">{$category.name}</h2>
    {* The filters drawer's « Catégories » (ADR-340 step 4): the way up
       (the breadcrumb, without the home page and without this category),
       this category, and its children — as links. Read by custom.4.js ▸
       filterDrawer; json_encode escapes « / », so no name closes the tag. *}
    {assign var=twNavUp value=[]}
    {if !empty($breadcrumb.links)}
      {foreach from=$breadcrumb.links item=twBc name=twBcs}
        {if !$smarty.foreach.twBcs.first && !$smarty.foreach.twBcs.last}{append var=twNavUp value=['name' => $twBc.title, 'url' => $twBc.url]}{/if}
      {/foreach}
    {/if}
    {assign var=twNavDown value=[]}
    {if !empty($subcategories)}
      {foreach from=$subcategories item=twSub}{append var=twNavDown value=['name' => $twSub.name, 'url' => $twSub.url]}{/foreach}
    {/if}
    {assign var=twNavRoot value=$twiza_map.marketplace|default:2}
    <script type="application/json" id="tw-catnav">{['all' => $link->getCategoryLink($twNavRoot), 'root' => ($category.id|intval == $twNavRoot|intval), 'up' => $twNavUp, 'current' => $category.name, 'down' => $twNavDown]|json_encode nofilter}</script>
  {/if}

  <div class="tw-tb">
    {if !empty($listing.rendered_facets)}
      <button id="tw_filters_open" class="tw-tb__all" type="button" aria-expanded="false" aria-controls="left-column"
              data-title="{if $twPtIsRTL}عوامل التصفية{else}Filtres{/if}"
              data-reset="{if $twPtIsRTL}إعادة تعيين{else}Réinitialiser{/if}"
              data-cats="{if $twPtIsRTL}التصنيفات{else}Catégories{/if}"
              data-allcats="{if $twPtIsRTL}كل التصنيفات{else}Toutes les catégories{/if}"
              data-show="{if $twPtIsRTL}كل عوامل التصفية{else}Tous les filtres{/if}"
              data-hide="{if $twPtIsRTL}إخفاء عوامل التصفية{else}Masquer les filtres{/if}">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M4 7h10M18 7h2M4 17h4M12 17h8"/><circle cx="16" cy="7" r="2"/><circle cx="10" cy="17" r="2"/></svg>
        <span class="tw-tb__label">{if $twPtIsRTL}كل عوامل التصفية{else}Tous les filtres{/if}</span>
        <span class="tw-tb__n" hidden></span>
      </button>

      <div class="tw-tb__chips" role="group" aria-label="{if $twPtIsRTL}عوامل تصفية سريعة{else}Filtres rapides{/if}"
           data-t-under="{if $twPtIsRTL}أقل من 200 درهم{else}Moins de 200 DH{/if}"
           data-t-sale="{if $twPtIsRTL}في التخفيض{else}En promotion{/if}"
           data-t-remove="{if $twPtIsRTL}إزالة عامل التصفية: %s{else}Retirer le filtre : %s{/if}">
        <button type="button" class="tw-tb__arrow tw-tb__arrow--start" tabindex="-1" aria-hidden="true" hidden>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="m15 6-6 6 6 6"/></svg>
        </button>
        <div class="tw-tb__track"></div>
        <button type="button" class="tw-tb__arrow tw-tb__arrow--end" tabindex="-1" aria-hidden="true" hidden>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="m9 6 6 6-6 6"/></svg>
        </button>
      </div>
    {/if}

    <p class="tw-tb__count">
      {block name='product_count'}
        <span class="tw-ctrlbar__n">
          {if $twPtIsRTL}
            {if $twPtCount > 1}{$twPtCount} إبداعاً{elseif $twPtCount == 1}إبداع واحد{else}لا توجد إبداعات{/if}
          {else}
            {if $twPtCount > 1}{$twPtCount} créations{elseif $twPtCount == 1}1 création{else}Aucune création{/if}
          {/if}
        </span>
      {/block}
      <span class="tw-tb__info">
        <button type="button" class="tw-tb__infobtn" aria-describedby="tw-tb-tip" aria-label="{if $twPtIsRTL}معلومات{else}En savoir plus{/if}">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
        </button>
        <span class="tw-tb__tip" role="tooltip" id="tw-tb-tip">{if $twPtIsRTL}إبداعات يقدّمها شركاء تويزا. التوصيل مجاني في كل المغرب، والدفع عند الاستلام.{else}Les créations proposées par les partenaires de TWIZA. Livraison gratuite partout au Maroc, paiement à la livraison.{/if}</span>
      </span>
    </p>

    {block name='sort_by'}
      <div class="tw-tb__sort">
        {include file='catalog/_partials/sort-orders.tpl' sort_orders=$listing.sort_orders}
      </div>
    {/block}
  </div>
</div>
