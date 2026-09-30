{*
 * TWIZA Solidarity — the producer files référenceurs send (ADR-305).
 * Accepting names the partner the file became and records the referral;
 * refusing needs a reason the référenceur reads. The match the system found
 * is shown here only — never to the référenceur.
 *}
<div class="ts-admin ts-referrals">
  <div class="panel">
    <div class="panel-heading"><i class="icon-user-plus"></i> {l s='Producer files from référenceurs' d='Modules.Twizasolidarity.Admin'} <span class="badge">{$ts_open|intval}</span></div>
    <p class="ts-intro">{l s='Call the producer, check that they are real and not already a partner, then decide. To accept, create the partner first in the partners screen (or find it), then name it here: that records who referred it, and the référenceur\'s bonus follows when the partner is activated.' d='Modules.Twizasolidarity.Admin'}</p>
    {if $ts_files}
      <table class="table">
        <thead><tr>
          <th>{l s='File' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Producer' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Contact' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Sent by' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
          <th></th>
        </tr></thead>
        <tbody>
          {foreach from=$ts_files item=f}
            <tr{if $f.is_open && $f.hint_text} class="warning"{/if}>
              <td>{$f.code|escape:'html':'UTF-8'}<br><span class="text-muted">{$f.submitted_at|escape:'html':'UTF-8'}</span></td>
              <td>
                <strong dir="auto">{$f.producer_name|escape:'html':'UTF-8'}</strong>
                <span class="text-muted">· {$f.kind_label|escape:'html':'UTF-8'}</span><br>
                <span dir="auto">{$f.craft|escape:'html':'UTF-8'} — {$f.locality|escape:'html':'UTF-8'}</span>
                {if $f.note}<br><small class="text-muted" dir="auto">{$f.note|escape:'html':'UTF-8'}</small>{/if}
                {if $f.hint_text}<br><strong>{$f.hint_text|escape:'html':'UTF-8'}</strong>{/if}
              </td>
              <td><span dir="ltr">{$f.phone|escape:'html':'UTF-8'}</span>{if $f.contact_name}<br><span dir="auto">{$f.contact_name|escape:'html':'UTF-8'}</span>{/if}</td>
              <td>{$f.referrer_name|escape:'html':'UTF-8'} <span class="text-muted">{$f.referrer_code|escape:'html':'UTF-8'}</span><br><span class="label label-default">{$f.purpose_label|escape:'html':'UTF-8'}</span></td>
              <td>{$f.status_label|escape:'html':'UTF-8'}{if $f.review_reason}<br><small class="text-muted" dir="auto">{$f.review_reason|escape:'html':'UTF-8'}</small>{/if}</td>
              <td>
                {if $ts_can_edit && $f.is_open}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
                    <input type="hidden" name="ts_file" value="{$f.id_ts_referral_submission|intval}">
                    <input type="hidden" name="ts_action" value="start">
                    {if $f.may_start}
                      <button type="submit" name="submitTsReferral" value="1" class="btn btn-default btn-sm" onclick="this.form.ts_action.value='start'">{l s='Start studying it' d='Modules.Twizasolidarity.Admin'}</button>
                    {/if}
                    <div class="form-inline" style="margin-top:.4rem">
                      <select name="ts_partner" class="form-control input-sm">
                        <option value="0">{l s='The partner it became…' d='Modules.Twizasolidarity.Admin'}</option>
                        {foreach from=$ts_partners item=p}<option value="{$p.id|intval}">{$p.name|escape:'html':'UTF-8'}</option>{/foreach}
                      </select>
                      <button type="submit" name="submitTsReferral" value="1" class="btn btn-primary btn-sm" onclick="this.form.ts_action.value='accept'">{l s='Accept' d='Modules.Twizasolidarity.Admin'}</button>
                    </div>
                    <div class="form-inline" style="margin-top:.4rem">
                      <input type="text" name="ts_reason" class="form-control input-sm" maxlength="255" dir="auto" placeholder="{l s='Reason the référenceur will read' d='Modules.Twizasolidarity.Admin'}">
                      <button type="submit" name="submitTsReferral" value="1" class="btn btn-default btn-sm" onclick="this.form.ts_action.value='reject'">{l s='Not accepted' d='Modules.Twizasolidarity.Admin'}</button>
                      <button type="submit" name="submitTsReferral" value="1" class="btn btn-default btn-sm" onclick="this.form.ts_action.value='duplicate'">{l s='Already known' d='Modules.Twizasolidarity.Admin'}</button>
                    </div>
                  </form>
                {/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {else}
      <p class="text-muted">{l s='No file has been sent yet.' d='Modules.Twizasolidarity.Admin'}</p>
    {/if}
  </div>

  {* ADR-308 — the agrégateurs' networks: linked by accepting a file, ended
     here with a reason the agrégateur reads. *}
  <div class="panel">
    <div class="panel-heading"><i class="icon-sitemap"></i> {l s='Networks of the agrégateurs' d='Modules.Twizasolidarity.Admin'} <span class="badge">{$ts_network|@count|intval}</span></div>
    {if $ts_network}
      <table class="table">
        <thead><tr>
          <th>{l s='Agrégateur' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Producer' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Since' d='Modules.Twizasolidarity.Admin'}</th>
          <th></th>
        </tr></thead>
        <tbody>
          {foreach from=$ts_network item=n}
            <tr{if $n.status == 'ended'} class="text-muted"{/if}>
              <td>{$n.aggregator_name|escape:'html':'UTF-8'} <span class="text-muted">{$n.aggregator_code|escape:'html':'UTF-8'}</span></td>
              <td dir="auto">{$n.name|escape:'html':'UTF-8'} <span class="text-muted">{$n.code|escape:'html':'UTF-8'}</span></td>
              <td>{$n.linked_at|escape:'html':'UTF-8'}{if $n.ended_at}<br>{l s='Left' d='Modules.Twizasolidarity.Admin'}: {$n.ended_at|escape:'html':'UTF-8'} — <span dir="auto">{$n.end_reason|escape:'html':'UTF-8'}</span>{/if}</td>
              <td>
                {if $ts_can_edit && $n.status == 'active'}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
                    <input type="hidden" name="ts_link" value="{$n.id_ts_partner_network|intval}">
                    <input type="hidden" name="ts_action" value="end_link">
                    <input type="text" name="ts_reason" class="form-control input-sm" maxlength="255" dir="auto" placeholder="{l s='Reason the agrégateur will read' d='Modules.Twizasolidarity.Admin'}">
                    <button type="submit" name="submitTsReferral" value="1" class="btn btn-default btn-sm">{l s='Remove from the network' d='Modules.Twizasolidarity.Admin'}</button>
                  </form>
                {/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {else}
      <p class="text-muted">{l s='No producer is linked to a network yet.' d='Modules.Twizasolidarity.Admin'}</p>
    {/if}
  </div>
</div>
