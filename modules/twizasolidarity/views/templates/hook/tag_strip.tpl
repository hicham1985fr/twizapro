{**
 * TWIZA Solidarity — the main tags (أوسمة) offered on this page.
 *
 * A row of doors, not of pills: each one OPENS something — the tag's own page
 * on the home page, the tag within this place everywhere else. The module
 * hands over only tags that hold at least one product here, already named in
 * the page's language, so this file decides nothing.
 *
 * Parameters
 *   tags     the list from TwizaSolidarity::tagStripFor(); nothing renders when empty
 *   heading  optional visible text; the nav is labelled either way
 *}
{if !empty($tags)}
  <nav class="tw-tags" aria-label="{l s='Browse by tag' d='Modules.Twizasolidarity.Shop'}">
    <span class="tw-tags__heading">{if !empty($heading)}{$heading|escape:'html':'UTF-8'}{else}{l s='Browse by tag' d='Modules.Twizasolidarity.Shop'}{/if}</span>
    <ul class="tw-tags__list">
      {foreach from=$tags item=tsTag}
        <li>
          <a class="tw-tag{if $tsTag.current} is-current{/if}" href="{$tsTag.url|escape:'html':'UTF-8'}"{if $tsTag.current} aria-current="page"{/if}>
            <span class="tw-tag__name">{$tsTag.name|escape:'html':'UTF-8'}</span>
            <span class="tw-tag__count">{$tsTag.products|intval}</span>
          </a>
        </li>
      {/foreach}
    </ul>
  </nav>
{/if}
