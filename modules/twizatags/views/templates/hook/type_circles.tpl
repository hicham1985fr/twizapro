{**
 * TWIZA Tags — « Parcourir par type » (ADR-328 §6), as Etsy opens a category.
 *
 * A round photo for each Type the collection holds, its name and its count;
 * each opens THIS page filtered by that Type, exactly as the « Type » filter
 * would — the module hands over the finished `q=` link. The one already
 * chosen is marked. A Type with no photo shows its initial instead of a hole.
 *
 * Parameters
 *   circles   the list from TwizaTags::typeCircles(); nothing renders when empty
 *}
{if !empty($circles)}
  <nav class="tw-circles" aria-label="{l s='Browse by type' d='Modules.Twizatags.Shop'}">
    <h2 class="tw-circles__heading">{l s='Browse by type' d='Modules.Twizatags.Shop'}</h2>
    <ul class="tw-circles__list">
      {foreach from=$circles item=tsCircle}
        <li class="tw-circles__item{if $tsCircle.active} is-current{/if}">
          <a class="tw-circles__link" href="{$tsCircle.url|escape:'html':'UTF-8'}"{if $tsCircle.active} aria-current="true"{/if}>
            <span class="tw-circles__photo">
              {if $tsCircle.image}
                <img src="{$tsCircle.image|escape:'html':'UTF-8'}" alt="" loading="lazy" width="250" height="250">
              {else}
                <span class="tw-circles__initial" aria-hidden="true">{$tsCircle.name|truncate:1:''|escape:'html':'UTF-8'}</span>
              {/if}
            </span>
            <span class="tw-circles__name">{$tsCircle.name|escape:'html':'UTF-8'}</span>
            <span class="tw-circles__count">{$tsCircle.count|intval}</span>
          </a>
        </li>
      {/foreach}
    </ul>
  </nav>
{/if}
