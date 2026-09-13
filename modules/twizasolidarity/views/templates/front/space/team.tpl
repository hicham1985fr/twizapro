{*
 * People with access.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  COUNTS, NOT A LIST OF NAMES.                                          │
 * │                                                                        │
 * │  Showing who else can open this space would publish one colleague's    │
 * │  identity to another, and adding or removing an access is not a        │
 * │  self-service action in any shipped phase — memberships are granted by │
 * │  TWIZA and audited (SSP-1).                                            │
 * │                                                                        │
 * │  So this section states the shape of the team and who to ask. A list   │
 * │  of names would be a new data-exposure decision, and that decision is  │
 * │  not a template's to make.                                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *}
<div class="ts-space__stats" role="list">
  <div class="ts-space__stat" role="listitem">
    <span class="ts-space__stat-value">{$ts_view.team.total|intval}</span>
    <span class="ts-space__stat-label">{l s='People with access' d='Modules.Twizasolidarity.Shop'}</span>
  </div>
  <div class="ts-space__stat" role="listitem">
    <span class="ts-space__stat-value">{$ts_view.team.owners|intval}</span>
    <span class="ts-space__stat-label">{l s='Owners' d='Modules.Twizasolidarity.Shop'}</span>
  </div>
  <div class="ts-space__stat" role="listitem">
    <span class="ts-space__stat-value">{$ts_view.team.operators|intval}</span>
    <span class="ts-space__stat-label">{l s='Operators' d='Modules.Twizasolidarity.Shop'}</span>
  </div>
</div>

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
