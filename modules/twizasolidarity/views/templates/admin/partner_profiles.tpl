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
  {* ADR-309 — who makes an intermediary's products. Open the proof, then
     record the maker on the offer, or decline with a reason. *}
  <div class="panel">
    <div class="panel-heading"><i class="icon-certificate"></i> {l s='Makers declared by intermediaries' d='Modules.Twizasolidarity.Admin'} <span class="badge">{$ts_makers_open|intval}</span></div>
    <p class="ts-intro">{l s='A revendeur or an agrégateur names who makes a product and attaches the proof of provenance. Approving writes the maker on the offer, which then satisfies the rule that an intermediary offer names its producer.' d='Modules.Twizasolidarity.Admin'}</p>
    {if $ts_makers}
      <table class="table">
        <thead><tr>
          <th>{l s='Partner' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Offer' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Declared maker' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Proof' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
          <th></th>
        </tr></thead>
        <tbody>
          {foreach from=$ts_makers item=mk}
            <tr>
              <td>{$mk.partner_name|escape:'html':'UTF-8'} <span class="text-muted">{$mk.partner_code|escape:'html':'UTF-8'}</span></td>
              <td>{$mk.product_name|escape:'html':'UTF-8'}<br><span class="text-muted">{$mk.offer_code|escape:'html':'UTF-8'}</span></td>
              <td><strong dir="auto">{$mk.maker_name|escape:'html':'UTF-8'}</strong>{if $mk.maker_partner_code} <span class="label label-info">{l s='Network producer' d='Modules.Twizasolidarity.Admin'} {$mk.maker_partner_code|escape:'html':'UTF-8'}</span>{/if}{if $mk.maker_locality} — <span dir="auto">{$mk.maker_locality|escape:'html':'UTF-8'}</span>{/if}<br>{$mk.type_label|escape:'html':'UTF-8'}{if $mk.note}<br><small class="text-muted" dir="auto">{$mk.note|escape:'html':'UTF-8'}</small>{/if}</td>
              <td>{if $mk.proof_original_name}<a href="{$mk.proof_url|escape:'html':'UTF-8'}">{$mk.proof_original_name|escape:'html':'UTF-8'}</a>{else}<span class="text-muted">{l s='No proof — a producer of the network' d='Modules.Twizasolidarity.Admin'}</span>{/if}<br><span class="text-muted">{$mk.declared_at|escape:'html':'UTF-8'}</span></td>
              <td>{$mk.status_label|escape:'html':'UTF-8'}{if $mk.review_reason}<br><small class="text-muted" dir="auto">{$mk.review_reason|escape:'html':'UTF-8'}</small>{/if}</td>
              <td>
                {if $ts_can_edit && $mk.status == 'submitted'}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
                    <input type="hidden" name="ts_maker" value="{$mk.id_ts_offer_maker_declaration|intval}">
                    <input type="hidden" name="ts_action" value="approve">
                    <button type="submit" name="submitTsMaker" value="1" class="btn btn-primary btn-sm" onclick="this.form.ts_action.value='approve'">{l s='Record the maker' d='Modules.Twizasolidarity.Admin'}</button>
                    <input type="text" name="ts_reason" class="form-control input-sm" maxlength="255" dir="auto" placeholder="{l s='Reason, if you decline' d='Modules.Twizasolidarity.Admin'}">
                    <button type="submit" name="submitTsMaker" value="1" class="btn btn-default btn-sm" onclick="this.form.ts_action.value='reject'">{l s='Decline' d='Modules.Twizasolidarity.Admin'}</button>
                  </form>
                {/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {else}
      <p class="text-muted">{l s='No maker has been declared yet.' d='Modules.Twizasolidarity.Admin'}</p>
    {/if}
  </div>
  <div class="panel">
    <div class="panel-heading"><i class="icon-tags"></i> {l s='Specialities declared by producers' d='Modules.Twizasolidarity.Admin'} <span class="badge">{$ts_specialities_open|intval}</span></div>
    <p class="text-muted">{l s='A product is put out to the producers whose approved specialities cover its category. Approve only what the producer really makes.' d='Modules.Twizasolidarity.Admin'}</p>
    {if $ts_specialities}
      <table class="table">
        <thead><tr>
          <th>{l s='Partner' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Declaration' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Decision' d='Modules.Twizasolidarity.Admin'}</th>
        </tr></thead>
        <tbody>
          {foreach from=$ts_specialities item=sp}
            <tr>
              <td>{$sp.partner_name|escape:'html':'UTF-8'}<br><small class="text-muted">{$sp.partner_code|escape:'html':'UTF-8'} · <bdi>{$sp.declared_at|escape:'html':'UTF-8'}</bdi></small></td>
              <td><strong>{$sp.action_label|escape:'html':'UTF-8'}</strong> — {$sp.category_name|escape:'html':'UTF-8'}{if $sp.note}<br><small dir="auto">{$sp.note|escape:'html':'UTF-8'}</small>{/if}</td>
              <td>{$sp.status_label|escape:'html':'UTF-8'}{if $sp.review_reason}<br><small dir="auto">{$sp.review_reason|escape:'html':'UTF-8'}</small>{/if}</td>
              <td>
                {if $ts_can_edit && $sp.status == 'submitted'}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
                    <input type="hidden" name="ts_speciality" value="{$sp.id_ts_speciality_declaration|intval}">
                    <input type="hidden" name="submitTsSpeciality" value="1">
                    <button type="submit" name="ts_action" value="approve" class="btn btn-primary btn-sm">{l s='Approve' d='Modules.Twizasolidarity.Admin'}</button>
                    <input type="text" name="ts_reason" class="form-control input-sm" maxlength="255" dir="auto" placeholder="{l s='Reason, if not accepted' d='Modules.Twizasolidarity.Admin'}">
                    <button type="submit" name="ts_action" value="reject" class="btn btn-default btn-sm">{l s='Not accepted' d='Modules.Twizasolidarity.Admin'}</button>
                  </form>
                {/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {else}
      <p class="text-muted">{l s='No producer has declared a speciality yet.' d='Modules.Twizasolidarity.Admin'}</p>
    {/if}
  </div>
</div>
