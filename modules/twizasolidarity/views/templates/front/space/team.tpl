{*
 * People with access, and your own security (ADR-301).
 *
 * NAMES, SINCE 2026-09-29. This section showed counts only, because listing
 * who else can open the space was a data-exposure decision no template
 * should take. The owner took it: members of one partner see each other.
 * Adding or removing someone is still TWIZA's act, granted and audited
 * (SSP-1) — there is no control for it here.
 *
 * The password is PrestaShop's: this links to the shop's own identity page
 * rather than inventing a second password system.
 *}
<div class="ts-space__stats" role="list">
  <div class="ts-space__stat" role="listitem">
    <span class="ts-space__stat-label">{l s='People with access' d='Modules.Twizasolidarity.Shop'}</span>
    <span class="ts-space__stat-value">{$ts_view.team.total|intval}</span>
  </div>
  <div class="ts-space__stat" role="listitem">
    <span class="ts-space__stat-label">{l s='Owners' d='Modules.Twizasolidarity.Shop'}</span>
    <span class="ts-space__stat-value">{$ts_view.team.owners|intval}</span>
  </div>
  <div class="ts-space__stat" role="listitem">
    <span class="ts-space__stat-label">{l s='Operators' d='Modules.Twizasolidarity.Shop'}</span>
    <span class="ts-space__stat-value">{$ts_view.team.operators|intval}</span>
  </div>
</div>

{if $ts_view.members}
  <ul class="ts-members">
    {foreach from=$ts_view.members item=m}
      <li class="ts-members__item">
        <span class="ts-members__name" dir="auto">{$m.name|escape:'html':'UTF-8'}{if $m.is_you} ({l s='you' d='Modules.Twizasolidarity.Shop'}){/if}</span>
        <span class="ts-members__role">{if $m.is_owner}{l s='Owner' d='Modules.Twizasolidarity.Shop'}{else}{l s='Operator' d='Modules.Twizasolidarity.Shop'}{/if}</span>
        {if $m.since}<span class="ts-members__since">{l s='Since' d='Modules.Twizasolidarity.Shop'} {$m.since|date_format:'%Y-%m-%d'}</span>{/if}
      </li>
    {/foreach}
  </ul>
{/if}
<div class="ts-space__note">
  <h3 class="ts-space__note-title">{l s='Your own access' d='Modules.Twizasolidarity.Shop'}</h3>
  <p>
    {if $ts_view.membership.is_owner}
      {l s='You are an owner. An owner can propose terms, propose products and declare dispatches.' d='Modules.Twizasolidarity.Shop'}
    {else}
      {l s='You are an operator. An operator can read everything here; proposing terms and declaring dispatches are for an owner to do.' d='Modules.Twizasolidarity.Shop'}
    {/if}
  </p>
  <p class="ts-space__footnote">
    {l s='Access is granted and withdrawn by TWIZA. Ask your TWIZA contact to add or remove somebody.' d='Modules.Twizasolidarity.Shop'}
  </p>
</div>

<div class="ts-space__note">
  <h3 class="ts-space__note-title">{l s='Your security' d='Modules.Twizasolidarity.Shop'}</h3>
  <p>{l s='You sign in with your TWIZA customer account. Keep its password to yourself: each person has their own access, and the activity log records what each one did.' d='Modules.Twizasolidarity.Shop'}</p>
  <p><a class="ts-space__link" href="{$ts_identity_url|escape:'html':'UTF-8'}">{l s='Change your password' d='Modules.Twizasolidarity.Shop'}</a></p>
</div>
