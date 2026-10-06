{**
 * TWIZA Super Tags — the tags of a type shown « under the header » (owner,
 * 2026-10-06: « النوع أ » → the bar under the header). Same row and classes
 * as the collection bar it replaces (.tw-catbar), so the theme's styles,
 * its #header-weight colours and its RTL hold as they are. Nothing renders
 * when the list is empty.
 *
 * Parameters
 *   bar   from TwizaSuperTags::hookDisplayHeader() — name, url, current
 *}
{if !empty($bar)}
  <nav class="tw-catbar" id="tw-catbar" aria-label="{l s='Super Tags' d='Modules.Twizasupertags.Shop'}">
    <ul class="tw-catbar__list">
      {foreach from=$bar item=stBar}
        <li>
          <a class="tw-catbar__link{if $stBar.current} is-current{/if}" href="{$stBar.url|escape:'html':'UTF-8'}"{if $stBar.current} aria-current="page"{/if}>{$stBar.name|escape:'html':'UTF-8'}</a>
        </li>
      {/foreach}
    </ul>
  </nav>
{/if}
