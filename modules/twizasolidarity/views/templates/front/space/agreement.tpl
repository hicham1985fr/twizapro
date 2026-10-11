{*
 * Your agreement (ADR-302). How this role is paid — in the words of Profils
 * Twiza.xlsx — and the terms TWIZA SIGNED with this partner. A draft is
 * TWIZA's working copy and never appears here. Read-only: a question about a
 * term is a message to TWIZA.
 *}
{assign var=ag value=$ts_view.agreement}
{if !$ag.allowed}
  <p class="ts-space__empty">{l s='Your agreement cannot be shown right now.' d='Modules.Twizasolidarity.Shop'}</p>
{else}
  <div class="ts-space__note">
    <h3 class="ts-space__note-title">{l s='How your role is paid' d='Modules.Twizasolidarity.Shop'}</h3>
    <p>{$ag.model|escape:'html':'UTF-8'}</p>
    {if $ag.supplies}
      <p>
        {if $ag.approved_offers|intval > 0}
          {l s='Your purchase prices are the ones on your approved offers:' d='Modules.Twizasolidarity.Shop'}
          <strong>{$ag.approved_offers|intval}</strong>.
        {else}
          {l s='No offer of yours is approved yet, so no purchase price is agreed. Your TWIZA contact creates the first offer with you.' d='Modules.Twizasolidarity.Shop'}
        {/if}
        <a class="ts-space__link" href="{$ts_agreement_links.offers|escape:'html':'UTF-8'}">{l s='See your offers' d='Modules.Twizasolidarity.Shop'}</a>
      </p>
    {/if}
  </div>

  <h3 class="ts-space__subtitle-h">{l s='Commission terms signed with TWIZA' d='Modules.Twizasolidarity.Shop'}</h3>
  {if $ag.agreements}
    <div class="ts-space__tablewrap">
      <table class="ts-space__table">
        <thead><tr>
          <th>{l s='Rule' d='Modules.Twizasolidarity.Shop'}</th>
          <th>{l s='Terms' d='Modules.Twizasolidarity.Shop'}</th>
          <th>{l s='Where' d='Modules.Twizasolidarity.Shop'}</th>
          <th>{l s='Valid' d='Modules.Twizasolidarity.Shop'}</th>
          <th>{l s='Status' d='Modules.Twizasolidarity.Shop'}</th>
        </tr></thead>
        <tbody>
          {foreach from=$ag.agreements item=a}
            <tr{if !$a.is_current} class="is-past"{/if}>
              <td class="ts-space__cell-title" data-label="{l s='Rule' d='Modules.Twizasolidarity.Shop'}">{$a.rule_label|escape:'html':'UTF-8'} <span class="ts-space__code">{$a.code|escape:'html':'UTF-8'}</span></td>
              <td data-label="{l s='Terms' d='Modules.Twizasolidarity.Shop'}"><strong dir="ltr">{$a.terms|escape:'html':'UTF-8'}</strong></td>
              <td data-label="{l s='Where' d='Modules.Twizasolidarity.Shop'}">{if $a.point_name}<span dir="auto">{$a.point_name|escape:'html':'UTF-8'}</span>{else}{l s='Everywhere' d='Modules.Twizasolidarity.Shop'}{/if}</td>
              <td data-label="{l s='Valid' d='Modules.Twizasolidarity.Shop'}">{$a.valid_from|date_format:'%Y-%m-%d'} – {if $a.valid_to}{$a.valid_to|date_format:'%Y-%m-%d'}{else}…{/if}</td>
              <td data-label="{l s='Status' d='Modules.Twizasolidarity.Shop'}">{if $a.is_current}{l s='In force' d='Modules.Twizasolidarity.Shop'}{else}{l s='Ended' d='Modules.Twizasolidarity.Shop'}{/if}</td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    </div>
  {else}
    <p class="ts-space__empty">{l s='No commission agreement is signed with you.' d='Modules.Twizasolidarity.Shop'}</p>
  {/if}

  <p class="ts-space__footnote">
    {l s='A signed term cannot change: a new agreement replaces it from a date, and the old one stays here, ended. Your contract, when TWIZA publishes it, is in « Documents from TWIZA ».' d='Modules.Twizasolidarity.Shop'}
    <a class="ts-space__link" href="{$ts_agreement_links.documents|escape:'html':'UTF-8'}">{l s='Documents from TWIZA' d='Modules.Twizasolidarity.Shop'}</a>
  </p>
{/if}
