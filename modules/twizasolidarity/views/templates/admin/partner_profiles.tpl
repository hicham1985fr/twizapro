{*
 * TWIZA Solidarity — profile changes to check, and declarations (ADR-301).
 * The one screen where an account number is shown whole: checking it against
 * the bank document is the job. The partner reads a rejection's reason.
 *}
<div class="ts-admin ts-partner-profiles">
  <div class="panel">
    <div class="panel-heading"><i class="icon-check"></i> {l s='Profile changes to check' d='Modules.Twizasolidarity.Admin'} <span class="badge">{$ts_queue|@count|intval}</span></div>
    <p class="ts-intro">{l s='What partners asked to change in their legal and bank details. Check each value against the partner\'s documents: approving writes it on the partner, rejecting keeps the value already checked and shows the partner your reason.' d='Modules.Twizasolidarity.Admin'}</p>
    {if $ts_queue}
      <table class="table">
        <thead><tr>
          <th>{l s='Partner' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Detail' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Current value' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Proposed value' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Asked by' d='Modules.Twizasolidarity.Admin'}</th>
          <th></th>
        </tr></thead>
        <tbody>
          {foreach from=$ts_queue item=ch}
            <tr>
              <td>{$ch.partner_name|escape:'html':'UTF-8'} <span class="text-muted">{$ch.partner_code|escape:'html':'UTF-8'} · {$ch.kind_label|escape:'html':'UTF-8'}</span></td>
              <td><strong>{$ch.field_label|escape:'html':'UTF-8'}</strong></td>
              <td dir="auto">{$ch.current_value|default:'—'|escape:'html':'UTF-8'}</td>
              <td dir="auto"><strong>{$ch.proposed_value|default:'—'|escape:'html':'UTF-8'}</strong></td>
              <td>{$ch.requested_by_name|escape:'html':'UTF-8'}<br><span class="text-muted">{$ch.requested_at|escape:'html':'UTF-8'}</span></td>
              <td>
                {if $ts_can_edit}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
                    <input type="hidden" name="ts_change" value="{$ch.id_ts_cooperative_profile_change|intval}">
                    <input type="hidden" name="ts_action" value="approve">
                    <button type="submit" name="submitTsProfile" value="1" class="btn btn-primary btn-sm" onclick="this.form.ts_action.value='approve'">{l s='Approve' d='Modules.Twizasolidarity.Admin'}</button>
                    <input type="text" name="ts_reason" class="form-control input-sm" maxlength="255" placeholder="{l s='Reason, if you reject' d='Modules.Twizasolidarity.Admin'}" dir="auto">
                    <button type="submit" name="submitTsProfile" value="1" class="btn btn-default btn-sm" onclick="this.form.ts_action.value='reject'">{l s='Reject' d='Modules.Twizasolidarity.Admin'}</button>
                  </form>
                {/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {else}
      <p class="text-muted">{l s='Nothing to check.' d='Modules.Twizasolidarity.Admin'}</p>
    {/if}
  </div>

  <div class="panel">
    <div class="panel-heading"><i class="icon-legal"></i> {l s='Conflict-of-interest declarations' d='Modules.Twizasolidarity.Admin'} <span class="badge">{$ts_declarations|@count|intval}</span></div>
    {if $ts_declarations}
      <table class="table">
        <thead><tr>
          <th>{l s='Partner' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Declared' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='By' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Date' d='Modules.Twizasolidarity.Admin'}</th>
        </tr></thead>
        <tbody>
          {foreach from=$ts_declarations item=d}
            <tr{if $d.has_conflict} class="warning"{/if}>
              <td>{$d.partner_name|escape:'html':'UTF-8'} <span class="text-muted">{$d.partner_code|escape:'html':'UTF-8'}</span></td>
              <td dir="auto">{if $d.has_conflict}<strong>{l s='Conflict declared' d='Modules.Twizasolidarity.Admin'}</strong>: {$d.statement|escape:'html':'UTF-8'}{else}{l s='No conflict' d='Modules.Twizasolidarity.Admin'}{/if}</td>
              <td>{$d.declared_by_name|escape:'html':'UTF-8'}</td>
              <td>{$d.declared_at|escape:'html':'UTF-8'}</td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {else}
      <p class="text-muted">{l s='No partner has declared anything yet.' d='Modules.Twizasolidarity.Admin'}</p>
    {/if}
  </div>
</div>
