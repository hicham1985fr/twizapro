{*
 * Your producers — the agrégateur's section (ADR-308).
 *
 * Profils Twiza.xlsx: « maintenir un réseau réel, actif et vérifié »,
 * « référencer individuellement chaque producteur », « ne pas substituer un
 * producteur sans validation ». The agrégateur sends a producer's file; TWIZA
 * verifies the producer and links it to the network. Only TWIZA links and
 * removes a producer. Which producer serves which order is not decided here:
 * TWIZA's allocation is off by design.
 *}
<h3 class="ts-space__subtitle-h">{l s='Producers in your network' d='Modules.Twizasolidarity.Shop'}</h3>
{if $ts_view.network.rows}
  <div class="ts-space__tablewrap">
    <table class="ts-space__table">
      <thead>
        <tr>
          <th scope="col">{l s='Producer' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='Role' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='In your network since' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='Verification' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='On sale at TWIZA' d='Modules.Twizasolidarity.Shop'}</th>
        </tr>
      </thead>
      <tbody>
        {foreach from=$ts_view.network.rows item=p}
          <tr>
            <td class="ts-space__cell-title" data-label="{l s='Producer' d='Modules.Twizasolidarity.Shop'}" dir="auto">{$p.name|escape:'html':'UTF-8'}{if $p.status == 'ended'} <span class="ts-space__state">{l s='left the network' d='Modules.Twizasolidarity.Shop'}</span>{/if}</td>
            <td data-label="{l s='Role' d='Modules.Twizasolidarity.Shop'}">{$p.kind_label|escape:'html':'UTF-8'}</td>
            <td data-label="{l s='In your network since' d='Modules.Twizasolidarity.Shop'}">{$p.linked_at|date_format:'%Y-%m-%d'}{if $p.ended_at} – {$p.ended_at|date_format:'%Y-%m-%d'}{/if}</td>
            <td data-label="{l s='Verification' d='Modules.Twizasolidarity.Shop'}">{$p.verification_label|escape:'html':'UTF-8'}</td>
            <td data-label="{l s='On sale at TWIZA' d='Modules.Twizasolidarity.Shop'}">{if $p.live}{l s='Yes' d='Modules.Twizasolidarity.Shop'} ({$p.approved_offers|intval}){else}{l s='Not yet' d='Modules.Twizasolidarity.Shop'}{/if}{if $p.end_reason}<br><small dir="auto">{$p.end_reason|escape:'html':'UTF-8'}</small>{/if}</td>
          </tr>
        {/foreach}
      </tbody>
    </table>
  </div>
{else}
  <p class="ts-space__empty">{l s='No producer is linked to your network yet. Send TWIZA a file for each producer you work with.' d='Modules.Twizasolidarity.Shop'}</p>
{/if}
<p class="ts-space__footnote">{l s='To remove or replace a producer, write to TWIZA: a producer leaves a network only with the validation of TWIZA.' d='Modules.Twizasolidarity.Shop'}</p>

{include file='module:twizasolidarity/views/templates/front/space/_producer_files.tpl' tsRef=$ts_view.network tsSection='network'}
