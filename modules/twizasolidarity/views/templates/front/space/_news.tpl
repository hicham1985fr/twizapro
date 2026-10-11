{*
 * A list of news items — shared by the news section and the overview.
 * Expects `tsNewsItems`. The reference (a code, a product, a subject) is
 * printed apart from the sentence, never inside it, so each language keeps
 * its own word order.
 *}
{if $tsNewsItems}
  <ul class="ts-news">
    {foreach from=$tsNewsItems item=item}
      <li class="ts-news__item{if $item.is_new} is-new{/if}">
        <a class="ts-news__link" href="{$item.url|escape:'html':'UTF-8'}">
          <span class="ts-news__what">
            {if $item.is_new}<span class="ts-news__dot" aria-label="{l s='New' d='Modules.Twizasolidarity.Shop'}"></span>{/if}
            {$ts_messaging.news[$item.type]|escape:'html':'UTF-8'}
          </span>
          <span class="ts-news__ref" dir="auto">
            {$item.ref|escape:'html':'UTF-8'}
            {if $item.type == 'revision_decided' && isset($ts_messaging.revision_states[$item.state])}
              — {$ts_messaging.revision_states[$item.state]|escape:'html':'UTF-8'}
            {elseif $item.type == 'proposal_decided' && isset($ts_messaging.proposal_states[$item.state])}
              — {$ts_messaging.proposal_states[$item.state]|escape:'html':'UTF-8'}
            {elseif $item.type == 'supply_requested' && $item.quantity}
              — × {$item.quantity|intval}
            {/if}
          </span>
          <time class="ts-news__time" datetime="{$item.at|escape:'html':'UTF-8'}"><bdi dir="ltr">{$item.at|date_format:'%Y-%m-%d'}</bdi></time>
        </a>
      </li>
    {/foreach}
  </ul>
{else}
  <p class="ts-space__empty">{l s='Nothing new from TWIZA in the last 90 days.' d='Modules.Twizasolidarity.Shop'}</p>
{/if}
