{**
 * TWIZA Super Tags — a tag's page (phase 3).
 *
 * Top to bottom: the tag (name, its words, how many creations), the chips —
 * the tags the same categories carry, of a type shown as chips — then the
 * shop's own listing (sorting, paging, cards). Beside it, the filter of
 * phase 4 (facets.tpl), in the wrapper ps_facetedsearch draws on a category
 * page — so the theme's « Afficher les filtres » drawer opens it on a phone.
 *
 * The chips reuse the theme's .tw-tags / .tw-tag: a chip is a door, so it is
 * a link, with its count, and « All » undoes it.
 *}
{extends file='catalog/listing/product-list.tpl'}

{block name='left_column'}
  <div id="left-column" class="col-xs-12 col-md-4 col-lg-3">
    {if !empty($listing.rendered_facets)}
      <div id="search_filters_wrapper" class="hidden-sm-down">
        <div id="search_filter_controls" class="hidden-md-up">
          <button class="btn btn-secondary ok">
            <i class="material-icons rtl-no-flip">&#xE876;</i>
            {l s='OK' d='Shop.Theme.Actions'}
          </button>
        </div>
        {$listing.rendered_facets nofilter}
      </div>
    {/if}
  </div>
{/block}

{block name='content'}
  <section id="main" class="tw-stag">

    <header id="js-product-list-header" class="tw-tag-head">
      <h1 class="tw-tag-head__title">{$st_tag.name|escape:'html':'UTF-8'}</h1>
      <p class="tw-tag-head__place">
        {l s='%count% creations' d='Modules.Twizasupertags.Shop' sprintf=['%count%' => $st_tag.count]}
      </p>
      {if $st_tag.description}
        <div class="tw-stag__intro">{$st_tag.description nofilter}</div>
      {/if}
    </header>

    {if $st_chips}
      <nav class="tw-tags" aria-label="{l s='Narrow this page' d='Modules.Twizasupertags.Shop'}">
        <ul class="tw-tags__list">
          <li>
            <a class="tw-tag{if !$st_chip} is-current{/if}" href="{$st_all_url|escape:'html':'UTF-8'}"{if !$st_chip} aria-current="page"{/if}>
              <span class="tw-tag__name">{l s='All' d='Modules.Twizasupertags.Shop'}</span>
              <span class="tw-tag__count">{$st_tag.count|intval}</span>
            </a>
          </li>
          {foreach from=$st_chips item=stChip}
            <li>
              <a class="tw-tag{if $stChip.current} is-current{/if}" href="{$stChip.url|escape:'html':'UTF-8'}"{if $stChip.current} aria-current="page"{/if}>
                <span class="tw-tag__name">{$stChip.name|escape:'html':'UTF-8'}</span>
                <span class="tw-tag__count">{$stChip.count|intval}</span>
              </a>
            </li>
          {/foreach}
        </ul>
      </nav>
    {/if}

    {if $listing.products|count}
      <section id="products" class="tw-stag__products">
        {include file='catalog/_partials/products-top.tpl' listing=$listing}
        <div class="tw-chips-wrap">{$listing.rendered_active_filters nofilter}</div>
        {include file='catalog/_partials/products.tpl' listing=$listing productClass="col-xs-12 col-sm-6 col-xl-4"}
        {include file='catalog/_partials/products-bottom.tpl' listing=$listing}
      </section>
    {elseif $st_facets.any|default:false}
      {* a price typed by hand can leave nothing: say so, and keep the way back *}
      <div class="tw-chips-wrap">{$listing.rendered_active_filters nofilter}</div>
      <p class="tw-stag__empty">{l s='No creation matches these filters.' d='Modules.Twizasupertags.Shop'}</p>
    {else}
      <p class="tw-stag__empty">{l s='No creation carries this tag yet.' d='Modules.Twizasupertags.Shop'}</p>
    {/if}

  </section>
{/block}
