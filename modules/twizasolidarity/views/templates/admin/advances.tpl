{*
 * TWIZA Solidarity — advances asked by producers (ADR-312). Approve up to the
 * amount asked, or decline with a reason; record the payment TWIZA made by
 * hand; deduct it on a statement not yet approved. No balance is kept: what
 * is still to deduct is the requests in status « paid ».
 *}
<div class="ts-admin ts-advances">
  <div class="panel">
    <div class="panel-heading"><i class="icon-money"></i> {l s='Advances asked by producers' d='Modules.Twizasolidarity.Admin'} <span class="badge">{$ts_open|intval}</span></div>
    <p class="text-muted">{l s='An artisan or a production unit asks for an advance against what TWIZA asked it for. No ceiling is programmed: you decide the amount, up to what was asked. TWIZA pays by hand; nothing is paid or sent from this screen.' d='Modules.Twizasolidarity.Admin'}</p>
    {if $ts_rows}
      <table class="table">
        <thead><tr>
          <th>{l s='Request' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Producer' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Against' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='For' d='Modules.Twizasolidarity.Admin'}</th>
          <th class="text-right">{l s='Order worth' d='Modules.Twizasolidarity.Admin'}</th>
          <th class="text-right">{l s='Amount asked' d='Modules.Twizasolidarity.Admin'}</th>
          <th class="text-right">{l s='Amount granted' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Next step' d='Modules.Twizasolidarity.Admin'}</th>
        </tr></thead>
        <tbody>
          {foreach from=$ts_rows item=r}
            <tr>
              <td><strong><bdi style="white-space:nowrap">{$r.code|escape:'html':'UTF-8'}</bdi></strong><br><small class="text-muted"><bdi style="white-space:nowrap">{$r.requested_at|escape:'html':'UTF-8'}</bdi></small></td>
              <td>{$r.partner_name|escape:'html':'UTF-8'}<br><small class="text-muted">{$r.partner_code|escape:'html':'UTF-8'}</small></td>
              <td>{$r.basis_label|escape:'html':'UTF-8'} <bdi style="white-space:nowrap">{$r.basis_code|escape:'html':'UTF-8'}</bdi><br><small dir="auto">{$r.product_name|escape:'html':'UTF-8'}</small></td>
              <td>{$r.purpose_label|escape:'html':'UTF-8'}{if $r.note}<br><small dir="auto">{$r.note|escape:'html':'UTF-8'}</small>{/if}</td>
              <td class="text-right">{if $r.basis_value !== null}{$r.basis_value|string_format:'%.2f'}{else}—{/if}</td>
              <td class="text-right">{$r.amount_requested|string_format:'%.2f'}</td>
              <td class="text-right">{if $r.amount_approved !== null}{$r.amount_approved|string_format:'%.2f'}{else}—{/if}</td>
              <td>
                {$r.status_label|escape:'html':'UTF-8'}
                {if $r.decision_reason}<br><small dir="auto">{$r.decision_reason|escape:'html':'UTF-8'}</small>{/if}
                {if $r.paid_on}<br><small><bdi style="white-space:nowrap">{$r.paid_on|escape:'html':'UTF-8'}</bdi> · <bdi style="white-space:nowrap">{$r.payment_reference|escape:'html':'UTF-8'}</bdi></small>{/if}
                {if $r.statement_code}<br><small>{l s='On statement' d='Modules.Twizasolidarity.Admin'} <bdi style="white-space:nowrap">{$r.statement_code|escape:'html':'UTF-8'}</bdi></small>{/if}
              </td>
              <td>
                {if $ts_can_edit && $r.status == 'submitted'}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline" style="margin-bottom:.4rem">
                    <input type="hidden" name="ts_action" value="approve">
                    <input type="hidden" name="ts_advance" value="{$r.id_ts_advance_request|intval}">
                    <input type="text" name="ts_amount" class="form-control input-sm" size="9" inputmode="decimal" dir="ltr" value="{$r.amount_requested|string_format:'%.2f'}" aria-label="{l s='Amount granted (MAD)' d='Modules.Twizasolidarity.Admin'}">
                    <input type="text" name="ts_note" class="form-control input-sm" maxlength="255" dir="auto" placeholder="{l s='Note for the producer (optional)' d='Modules.Twizasolidarity.Admin'}">
                    <button type="submit" name="submitTsAdvance" value="1" class="btn btn-primary btn-sm">{l s='Approve' d='Modules.Twizasolidarity.Admin'}</button>
                  </form>
                {/if}
                {if $ts_can_edit && ($r.status == 'submitted' || $r.status == 'approved')}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline" style="margin-bottom:.4rem">
                    <input type="hidden" name="ts_action" value="decline">
                    <input type="hidden" name="ts_advance" value="{$r.id_ts_advance_request|intval}">
                    <input type="text" name="ts_reason" class="form-control input-sm" maxlength="255" required dir="auto" placeholder="{l s='Reason the producer reads' d='Modules.Twizasolidarity.Admin'}">
                    <button type="submit" name="submitTsAdvance" value="1" class="btn btn-default btn-sm">{l s='Decline' d='Modules.Twizasolidarity.Admin'}</button>
                  </form>
                {/if}
                {if $ts_can_edit && $r.status == 'approved'}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
                    <input type="hidden" name="ts_action" value="paid">
                    <input type="hidden" name="ts_advance" value="{$r.id_ts_advance_request|intval}">
                    <input type="date" name="ts_paid_on" class="form-control input-sm" required max="{$ts_today|escape:'html':'UTF-8'}" value="{$ts_today|escape:'html':'UTF-8'}">
                    <input type="text" name="ts_reference" class="form-control input-sm" maxlength="64" required dir="ltr" placeholder="{l s='Transfer, cheque or receipt no.' d='Modules.Twizasolidarity.Admin'}">
                    <button type="submit" name="submitTsAdvance" value="1" class="btn btn-success btn-sm">{l s='Record the payment' d='Modules.Twizasolidarity.Admin'}</button>
                  </form>
                {/if}
                {if $ts_can_edit && $r.status == 'paid'}
                  {if $r.statements}
                    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
                      <input type="hidden" name="ts_action" value="deduct">
                      <input type="hidden" name="ts_advance" value="{$r.id_ts_advance_request|intval}">
                      <select name="ts_statement" class="form-control input-sm">
                        {foreach from=$r.statements item=st}<option value="{$st.id|intval}">{$st.code|escape:'html':'UTF-8'} · {$st.net_amount|string_format:'%.2f'}</option>{/foreach}
                      </select>
                      <button type="submit" name="submitTsAdvance" value="1" class="btn btn-warning btn-sm">{l s='Deduct on this statement' d='Modules.Twizasolidarity.Admin'}</button>
                    </form>
                  {else}
                    <small class="text-muted">{l s='No statement of this producer is open yet. Deduct it when its next statement is calculated.' d='Modules.Twizasolidarity.Admin'}</small>
                  {/if}
                {/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {else}
      <p class="text-muted">{l s='No producer has asked for an advance yet.' d='Modules.Twizasolidarity.Admin'}</p>
    {/if}
  </div>
</div>
