{**
 * TWIZA Tags — the collections under the header (ADR-330), as Etsy lists its
 * sections under its own. PrestaShop's main menu stays above; this is a
 * second, quieter row. The module hands over the list in the back office's
 * category order, already named in the page's language; nothing renders when
 * it is empty.
 *
 * Parameters
 *   collections   the list from TwizaTags::assignCollectionBar()
 *}
{if !empty($collections)}
  <nav class="tw-catbar" id="tw-catbar" aria-label="{l s='Collections' d='Modules.Twizatags.Shop'}">
    <ul class="tw-catbar__list">
      {foreach from=$collections item=tsBar}
        <li>
          <a class="tw-catbar__link{if $tsBar.current} is-current{/if}" href="{$tsBar.url|escape:'html':'UTF-8'}"{if $tsBar.current} aria-current="page"{/if}>{$tsBar.name|escape:'html':'UTF-8'}</a>
        </li>
      {/foreach}
    </ul>
  </nav>
{/if}
