{**
 * TWIZA Solidarity — one main tag within one place (« هدايا » in « زرابي بجعد »).
 *
 * The shop's own listing: extends the same product-list layout as a category
 * page, so filters, sorting, paging and cards are identical. Only the header is
 * ours — it names both halves of the intersection and links each one back to
 * its whole.
 *}
{extends file='catalog/listing/product-list.tpl'}

{block name='product_list_header'}
  <header class="tw-tag-head">
    <h1 class="h1 tw-tag-head__title">{$ts_tag.name|escape:'html':'UTF-8'}</h1>
    <p class="tw-tag-head__place">
      {l s='In' d='Modules.Twizasolidarity.Shop'}
      <a href="{$ts_place.url|escape:'html':'UTF-8'}">{$ts_place.name|escape:'html':'UTF-8'}</a>
      · <a href="{$ts_tag.url|escape:'html':'UTF-8'}">{l s='See the whole tag' d='Modules.Twizasolidarity.Shop'}</a>
    </p>
    {include file='module:twizasolidarity/views/templates/hook/tag_strip.tpl' tags=$ts_tag_strip|default:[]}
  </header>
{/block}
