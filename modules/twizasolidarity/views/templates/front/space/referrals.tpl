{*
 * Partners you referred — the référenceur's section.
 *
 * Profils Twiza.xlsx: « enregistrer l'origine du référencement » and
 * « informer le Référenceur de leur validation ou rejet ». So: each partner
 * this référenceur brought, and where it stands — draft, under review,
 * approved, and whether it is on sale yet. No amount: the bonus is the
 * commission model the owner deferred.
 *}
{if $ts_view.referrals.rows}
  <div class="ts-space__tablewrap">
    <table class="ts-space__table">
      <thead>
        <tr>
          <th>{l s='Partner' d='Modules.Twizasolidarity.Shop'}</th>
          <th>{l s='Role' d='Modules.Twizasolidarity.Shop'}</th>
          <th>{l s='Referred on' d='Modules.Twizasolidarity.Shop'}</th>
          <th>{l s='Participation' d='Modules.Twizasolidarity.Shop'}</th>
          <th>{l s='Verification' d='Modules.Twizasolidarity.Shop'}</th>
          <th>{l s='On sale at TWIZA' d='Modules.Twizasolidarity.Shop'}</th>
        </tr>
      </thead>
      <tbody>
        {foreach from=$ts_view.referrals.rows item=ref}
          <tr>
            <td dir="auto">{$ref.name|escape:'html':'UTF-8'}</td>
            <td>{$ref.kind_label|escape:"html":"UTF-8"}</td>
            <td>{if $ref.referred_at}{$ref.referred_at|date_format:'%Y-%m-%d'}{else}—{/if}</td>
            <td>
              {if $ref.status == 'approved'}{l s='approved' d='Modules.Twizasolidarity.Shop'}
              {elseif $ref.status == 'suspended'}{l s='suspended' d='Modules.Twizasolidarity.Shop'}
              {elseif $ref.status == 'under_review'}{l s='under review' d='Modules.Twizasolidarity.Shop'}
              {elseif $ref.status == 'archived'}{l s='archived' d='Modules.Twizasolidarity.Shop'}
              {else}{l s='draft' d='Modules.Twizasolidarity.Shop'}{/if}
            </td>
            <td>
              {if $ref.verification_status == 'verified'}{l s='verified' d='Modules.Twizasolidarity.Shop'}
              {elseif $ref.verification_status == 'pending'}{l s='pending' d='Modules.Twizasolidarity.Shop'}
              {elseif $ref.verification_status == 'rejected'}{l s='rejected' d='Modules.Twizasolidarity.Shop'}
              {elseif $ref.verification_status == 'expired'}{l s='expired' d='Modules.Twizasolidarity.Shop'}
              {else}{l s='not verified' d='Modules.Twizasolidarity.Shop'}{/if}
            </td>
            <td>{if $ref.live}{l s='Yes' d='Modules.Twizasolidarity.Shop'} ({$ref.approved_offers|intval}){else}{l s='Not yet' d='Modules.Twizasolidarity.Shop'}{/if}</td>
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
