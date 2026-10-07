{**
 * TWIZA Super Tags — the Marketplace's row of tags, drawn by the module on a
 * theme that does not draw it (ThemeSupport::aware() false; on twiza.pro the
 * theme's tw-entry-blocks.tpl draws it, with the univers beside it).
 *
 * The theme's own markup and classes (.tw-entry), so the module's copy of
 * its rules dresses it the same. Nothing renders when the list is empty.
 *
 * Parameters
 *   tags   from TagPages::marketplace() — name, url, count
 *}
{if !empty($tags)}
  <div class="tw-entry tw-stag-entry"{if $language.is_rtl|default:0} dir="rtl"{/if}>
    <section class="tw-entry__block" aria-labelledby="tw-stag-entry-title">
      <h2 class="tw-entry__title" id="tw-stag-entry-title">{l s='Browse by family' d='Modules.Twizasupertags.Shop'}</h2>
      <ul class="tw-entry__grid">
        {foreach from=$tags item=stT}
          <li class="tw-entry__card">
            <a href="{$stT.url|escape:'html':'UTF-8'}">
              <span class="tw-entry__name">{$stT.name|escape:'html':'UTF-8'}</span>
              <span class="tw-entry__count">{$stT.count|intval}</span>
            </a>
          </li>
        {/foreach}
      </ul>
    </section>
  </div>
{/if}
