{**
 * SURCHARGE DU THÈME ENFANT — la page de recherche, et surtout la recherche
 * QUI NE TROUVE RIEN.
 *
 * Avant : « Aucun produit ne correspond à votre recherche. Veuillez essayer
 * d'autres mots-clés. » — une impasse. Le client a tapé un mot, la boutique
 * lui répond qu'il s'est trompé, et le laisse là.
 *
 * Maintenant : la même phrase, puis UNE SORTIE — les familles commerciales qui
 * ont réellement des produits, et un champ pour réessayer sans remonter la
 * page. `ts_families` est posé par twizasolidarity sur chaque page front et
 * exclut les familles vides : proposer une étagère sans rien dessus est pire
 * que ne rien proposer.
 *
 * Si le module n'a rien posé, la page retombe exactement sur le message
 * d'origine — une sortie absente ne doit pas casser la page.
 *}
{extends file='catalog/listing/product-list.tpl'}

{* ADR-328 §6 — as Etsy refines a search: « All » and each collection the
   matches fall in, with its count; each keeps the words typed. Set by
   twizatags (`ts_search_collections`); absent, nothing is drawn. *}
{block name='product_list_header'}
  {$smarty.block.parent}
  {capture assign=twRefineHeading}{l s='Refine by collection' d='Modules.Twizatags.Shop'}{/capture}
  {include file='module:twizatags/views/templates/hook/tag_strip.tpl' tags=$ts_search_collections|default:[] heading=$twRefineHeading}
{/block}

{block name="error_content"}
  <div class="tw-noresult">
    <h4 id="product-search-no-matches" class="tw-noresult__title">
      {l s='No matches were found for your search' d='Shop.Theme.Catalog'}
    </h4>

    <form method="get" action="{$urls.pages.search}" class="tw-noresult__form" role="search">
      <input type="hidden" name="controller" value="search">
      <label class="tw-noresult__label" for="tw-noresult-q">
        {l s='Please try other keywords to describe what you are looking for.' d='Shop.Theme.Catalog'}
      </label>
      <div class="tw-noresult__row">
        <input type="search" id="tw-noresult-q" name="s"
               value="{$search_string|default:''|escape:'html':'UTF-8'}"
               autocomplete="off" spellcheck="false">
        <button type="submit" class="btn btn-primary">{l s='Search' d='Shop.Theme.Actions'}</button>
      </div>
    </form>

    {if !empty($ts_families)}
      <p class="tw-noresult__lead">{l s='Or start from one of our families:' d='Shop.Theme.Catalog'}</p>

      <ul class="tw-noresult__families">
        {foreach from=$ts_families item=family}
          <li class="tw-noresult__family">
            <a href="{$family.url|escape:'html':'UTF-8'}">
              <span class="tw-noresult__name">{$family.name|escape:'html':'UTF-8'}</span>
              <span class="tw-noresult__count">{$family.count|intval}</span>
            </a>
          </li>
        {/foreach}
      </ul>
    {/if}
  </div>
{/block}

{block name='product_list'}
  {include file='catalog/_partials/products.tpl' listing=$listing productClass="col-xs-12 col-sm-6 col-xl-3"}
{/block}
