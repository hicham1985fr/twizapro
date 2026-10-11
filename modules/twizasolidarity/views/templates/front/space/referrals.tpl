{*
 * Partners you referred — the référenceur's section.
 *
 * Profils Twiza.xlsx: « transmettre un dossier exploitable », « éviter les
 * doublons », « enregistrer l'origine du référencement » and « informer le
 * Référenceur de leur validation ou rejet ».
 *
 * ADR-305: the référenceur SENDS a producer's file here. The file creates no
 * partner and records no referral; an employee reads it and decides, and the
 * decision and its reason are shown below. Nothing is sent outward. Then the
 * partners TWIZA recorded as referred by this référenceur, as before — no
 * amount: the bonus is in « What you are owed ».
 *}
{include file='module:twizasolidarity/views/templates/front/space/_producer_files.tpl' tsRef=$ts_view.referrals tsSection='referrals'}

<h3 class="ts-space__subtitle-h">{l s='Partners recorded from your files' d='Modules.Twizasolidarity.Shop'}</h3>
{if $ts_view.referrals.rows}
  <div class="ts-space__tablewrap">
    <table class="ts-space__table">
      <thead>
        <tr>
          <th scope="col">{l s='Partner' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='Role' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='Referred on' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='Participation' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='Verification' d='Modules.Twizasolidarity.Shop'}</th>
          <th scope="col">{l s='On sale at TWIZA' d='Modules.Twizasolidarity.Shop'}</th>
        </tr>
      </thead>
      <tbody>
        {foreach from=$ts_view.referrals.rows item=ref}
          <tr>
            <td class="ts-space__cell-title" data-label="{l s='Partner' d='Modules.Twizasolidarity.Shop'}" dir="auto">{$ref.name|escape:'html':'UTF-8'}</td>
            <td data-label="{l s='Role' d='Modules.Twizasolidarity.Shop'}">{$ref.kind_label|escape:"html":"UTF-8"}</td>
            <td data-label="{l s='Referred on' d='Modules.Twizasolidarity.Shop'}">{if $ref.referred_at}{$ref.referred_at|date_format:'%Y-%m-%d'}{else}—{/if}</td>
            <td data-label="{l s='Participation' d='Modules.Twizasolidarity.Shop'}">
              {if $ref.status == 'approved'}{l s='approved' d='Modules.Twizasolidarity.Shop'}
              {elseif $ref.status == 'suspended'}{l s='suspended' d='Modules.Twizasolidarity.Shop'}
              {elseif $ref.status == 'under_review'}{l s='under review' d='Modules.Twizasolidarity.Shop'}
              {elseif $ref.status == 'archived'}{l s='archived' d='Modules.Twizasolidarity.Shop'}
              {else}{l s='draft' d='Modules.Twizasolidarity.Shop'}{/if}
            </td>
            <td data-label="{l s='Verification' d='Modules.Twizasolidarity.Shop'}">
              {if $ref.verification_status == 'verified'}{l s='verified' d='Modules.Twizasolidarity.Shop'}
              {elseif $ref.verification_status == 'pending'}{l s='pending' d='Modules.Twizasolidarity.Shop'}
              {elseif $ref.verification_status == 'rejected'}{l s='rejected' d='Modules.Twizasolidarity.Shop'}
              {elseif $ref.verification_status == 'expired'}{l s='expired' d='Modules.Twizasolidarity.Shop'}
              {else}{l s='not verified' d='Modules.Twizasolidarity.Shop'}{/if}
            </td>
            <td data-label="{l s='On sale at TWIZA' d='Modules.Twizasolidarity.Shop'}">{if $ref.live}{l s='Yes' d='Modules.Twizasolidarity.Shop'} ({$ref.approved_offers|intval}){else}{l s='Not yet' d='Modules.Twizasolidarity.Shop'}{/if}</td>
          </tr>
        {/foreach}
      </tbody>
    </table>
  </div>
{else}
  <p class="ts-space__empty">{l s='No partner is recorded as referred by you yet. When TWIZA registers a producer you brought, it appears here.' d='Modules.Twizasolidarity.Shop'}</p>
{/if}
<p class="ts-space__footnote">
  {l s='TWIZA records who referred each partner. Ask your TWIZA contact if a producer you brought is missing.' d='Modules.Twizasolidarity.Shop'}
</p>
