{*
 * TWIZA Solidarity — commission agreements and what they owe (ADR-292).
 *
 * Recorded, never paid by code: the amounts ride on the partner's settlement
 * statement as their own category, and an employee pays by hand.
 *}
<div class="ts-admin ts-commissions">

  <div class="panel">
    <div class="panel-heading"><i class="icon-money"></i> {l s='Commissions' d='Modules.Twizasolidarity.Admin'}</div>
    <p class="ts-intro">
      {l s='A commission is recorded, never paid by the system. Sign an agreement, run the pass, and what it owes appears on the partner\'s next settlement statement as its own line. Payment is recorded by hand, as for purchases.' d='Modules.Twizasolidarity.Admin'}
    </p>
    <div class="row">
      <div class="col-md-3"><strong>{l s='Earned' d='Modules.Twizasolidarity.Admin'}</strong><br>{$ts_totals.earned|string_format:'%.2f'} MAD</div>
      <div class="col-md-3"><strong>{l s='Reversed' d='Modules.Twizasolidarity.Admin'}</strong><br>{$ts_totals.reversed|string_format:'%.2f'} MAD</div>
      <div class="col-md-3"><strong>{l s='Net owed' d='Modules.Twizasolidarity.Admin'}</strong><br>{$ts_totals.net|string_format:'%.2f'} MAD</div>
      <div class="col-md-3"><strong>{l s='Not yet on a statement' d='Modules.Twizasolidarity.Admin'}</strong><br>{$ts_totals.unattached|string_format:'%.2f'} MAD</div>
    </div>
    {if $ts_totals.zero_basis > 0}
      <p class="alert alert-warning">
        {l s='Commission calculated on a zero base:' d='Modules.Twizasolidarity.Admin'} {$ts_totals.zero_basis|intval}
        — {l s='the purchase price of those offers is 0. The line is recorded and shows 0; fix the price, not the commission.' d='Modules.Twizasolidarity.Admin'}
      </p>
    {/if}

    {if $ts_can_edit}
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline">
        <button type="submit" name="submitTsCommission" value="1" class="btn btn-default" onclick="this.form.ts_action.value='preview'">{l s='Preview the pass' d='Modules.Twizasolidarity.Admin'}</button>
        <button type="submit" name="submitTsCommission" value="1" class="btn btn-primary" onclick="this.form.ts_action.value='run'">{l s='Run the pass' d='Modules.Twizasolidarity.Admin'}</button>
        <input type="hidden" name="ts_action" value="preview" />
      </form>
    {/if}

    {if $ts_pass}
      <table class="table" style="margin-top:12px">
        <thead><tr><th>{if $ts_pass_written}{l s='Recorded' d='Modules.Twizasolidarity.Admin'}{else}{l s='Would be recorded' d='Modules.Twizasolidarity.Admin'}{/if}</th><th class="text-right">#</th></tr></thead>
        <tbody>
          <tr><td>{l s='Partners activated for the first time' d='Modules.Twizasolidarity.Admin'}</td><td class="text-right">{$ts_pass.activations_recorded|intval}</td></tr>
          {foreach from=$ts_events key=ev item=label}
            <tr><td>{$label|escape:'html':'UTF-8'}</td><td class="text-right">{$ts_pass[$ev]|default:0|intval}</td></tr>
          {/foreach}
          <tr><td>{l s='Already recorded — skipped' d='Modules.Twizasolidarity.Admin'}</td><td class="text-right">{$ts_pass.already_recorded|intval}</td></tr>
        </tbody>
      </table>
    {/if}
  </div>

  <div class="panel">
    <div class="panel-heading"><i class="icon-file-text"></i> {l s='Agreements' d='Modules.Twizasolidarity.Admin'} <span class="badge">{$ts_agreements|@count|intval}</span></div>
    {if $ts_agreements}
      <table class="table">
        <thead>
          <tr>
            <th>{l s='Code' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Partner' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Rule' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Terms' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Scope' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Valid' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Status' d='Modules.Twizasolidarity.Admin'}</th>
            <th class="text-right">{l s='Accrued' d='Modules.Twizasolidarity.Admin'}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          {foreach from=$ts_agreements item=a}
            <tr>
              <td><code>{$a.code|escape:'html':'UTF-8'}</code></td>
              <td>{$a.partner_name|escape:'html':'UTF-8'}</td>
              <td>{$ts_rules[$a.rule]|default:$a.rule|escape:'html':'UTF-8'}</td>
              <td>{if $a.rate_percent !== null}{$a.rate_percent|string_format:'%.2f'} %{else}{$a.fixed_amount|string_format:'%.2f'} MAD{/if}</td>
              <td>{$ts_scopes[$a.scope_type]|default:$a.scope_type|escape:'html':'UTF-8'}{if $a.point_name} — {$a.point_name|escape:'html':'UTF-8'}{/if}{if $a.scope_sales_channel} ({$a.scope_sales_channel|escape:'html':'UTF-8'}){/if}</td>
              <td>{$a.valid_from|substr:0:10} → {if $a.valid_to}{$a.valid_to|substr:0:10}{else}…{/if}</td>
              <td>{$ts_statuses[$a.agreement_status]|default:$a.agreement_status|escape:'html':'UTF-8'}</td>
              <td class="text-right">{$a.accrued|string_format:'%.2f'} <small class="text-muted">({$a.accruals|intval})</small></td>
              <td class="text-right">
                {if $ts_can_edit}
                  <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="form-inline" style="display:inline">
                    <input type="hidden" name="ts_agreement" value="{$a.id_ts_commission_agreement|intval}" />
                    {if $a.agreement_status == 'draft'}
                      <input type="hidden" name="ts_action" value="sign" />
                      <button type="submit" name="submitTsCommission" value="1" class="btn btn-primary btn-xs">{l s='Sign' d='Modules.Twizasolidarity.Admin'}</button>
                      <button type="submit" name="submitTsCommission" value="1" class="btn btn-default btn-xs" onclick="this.form.ts_action.value='discard'">{l s='Discard' d='Modules.Twizasolidarity.Admin'}</button>
                    {elseif $a.agreement_status == 'signed'}
                      <input type="hidden" name="ts_action" value="terminate" />
                      <input type="text" name="ts_reason" class="form-control input-sm" placeholder="{l s='Why it ends' d='Modules.Twizasolidarity.Admin'}" />
                      <button type="submit" name="submitTsCommission" value="1" class="btn btn-default btn-xs">{l s='End' d='Modules.Twizasolidarity.Admin'}</button>
                    {/if}
                  </form>
                {/if}
              </td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {else}
      <p class="ts-note">{l s='No agreement yet. Nothing accrues until one is signed.' d='Modules.Twizasolidarity.Admin'}</p>
    {/if}
  </div>

  {if $ts_can_edit}
  <div class="panel">
    <div class="panel-heading"><i class="icon-plus"></i> {l s='New agreement' d='Modules.Twizasolidarity.Admin'}</div>
    {if !$ts_partners}
      <p class="alert alert-info">{l s='No partner is recorded as Référenceur, Agrégateur, Vendeur exposant or Exploitant yet. Set the role on the partner screen first.' d='Modules.Twizasolidarity.Admin'}</p>
    {else}
      <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
        <input type="hidden" name="ts_action" value="draft" />
        <div class="row">
          <div class="col-md-4">
            <label>{l s='Partner' d='Modules.Twizasolidarity.Admin'}</label>
            <select name="ts_partner" class="form-control">
              {foreach from=$ts_partners item=p}<option value="{$p.id|intval}">{$p.name|escape:'html':'UTF-8'}</option>{/foreach}
            </select>
          </div>
          <div class="col-md-4">
            <label>{l s='Rule' d='Modules.Twizasolidarity.Admin'}</label>
            <select name="ts_rule" class="form-control">
              {foreach from=$ts_rules key=k item=label}<option value="{$k|escape:'html':'UTF-8'}">{$label|escape:'html':'UTF-8'}</option>{/foreach}
            </select>
          </div>
          <div class="col-md-2">
            <label>{l s='Rate (%)' d='Modules.Twizasolidarity.Admin'}</label>
            <input type="text" name="ts_rate" class="form-control" placeholder="10" />
          </div>
          <div class="col-md-2">
            <label>{l s='Fixed amount (MAD)' d='Modules.Twizasolidarity.Admin'}</label>
            <input type="text" name="ts_fixed" class="form-control" />
          </div>
        </div>
        <div class="row" style="margin-top:8px">
          <div class="col-md-3">
            <label>{l s='Scope' d='Modules.Twizasolidarity.Admin'}</label>
            <select name="ts_scope" class="form-control">
              {foreach from=$ts_scopes key=k item=label}<option value="{$k|escape:'html':'UTF-8'}">{$label|escape:'html':'UTF-8'}</option>{/foreach}
            </select>
          </div>
          <div class="col-md-3">
            <label>{l s='Sales point' d='Modules.Twizasolidarity.Admin'}</label>
            <select name="ts_point" class="form-control">
              <option value="0">—</option>
              {foreach from=$ts_points item=pt}<option value="{$pt.id|intval}">{$pt.name|escape:'html':'UTF-8'}</option>{/foreach}
            </select>
          </div>
          <div class="col-md-2">
            <label>{l s='Channel' d='Modules.Twizasolidarity.Admin'}</label>
            <select name="ts_channel" class="form-control">
              <option value="">—</option>
              <option value="pos_counter">pos_counter</option>
              <option value="assisted_kiosk">assisted_kiosk</option>
              <option value="phone_order">phone_order</option>
            </select>
          </div>
          <div class="col-md-2">
            <label>{l s='Valid from' d='Modules.Twizasolidarity.Admin'}</label>
            <input type="date" name="ts_valid_from" class="form-control" value="{$ts_today|escape:'html':'UTF-8'}" />
          </div>
          <div class="col-md-2">
            <label>&nbsp;</label>
            <button type="submit" name="submitTsCommission" value="1" class="btn btn-primary btn-block">{l s='Draft' d='Modules.Twizasolidarity.Admin'}</button>
          </div>
        </div>
        <label style="margin-top:8px">{l s='Notes' d='Modules.Twizasolidarity.Admin'}</label>
        <textarea name="ts_notes" class="form-control" rows="2"></textarea>
        <p class="help-block">{l s='Sales commissions accrue on counter sales only: a digital channel may be signed, and accrues nothing until its collection is recorded.' d='Modules.Twizasolidarity.Admin'}</p>
      </form>
    {/if}
  </div>
  {/if}

  <div class="panel">
    <div class="panel-heading"><i class="icon-list"></i> {l s='Entitlements' d='Modules.Twizasolidarity.Admin'} <span class="badge">{$ts_totals.rows|intval}</span></div>
    {if $ts_accruals}
      <table class="table">
        <thead>
          <tr>
            <th>{l s='Date' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Partner' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Event' d='Modules.Twizasolidarity.Admin'}</th>
            <th class="text-right">{l s='Base' d='Modules.Twizasolidarity.Admin'}</th>
            <th class="text-right">{l s='Amount' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Statement' d='Modules.Twizasolidarity.Admin'}</th>
          </tr>
        </thead>
        <tbody>
          {foreach from=$ts_accruals item=x}
            <tr>
              <td>{$x.occurred_at|substr:0:10}</td>
              <td>{$x.partner_name|escape:'html':'UTF-8'} <small class="text-muted">{$x.agreement_code|escape:'html':'UTF-8'}</small></td>
              <td>{$ts_events[$x.trigger_event]|default:$x.trigger_event|escape:'html':'UTF-8'}</td>
              <td class="text-right">{$x.basis_amount|string_format:'%.2f'}</td>
              <td class="text-right"><strong>{$x.amount|string_format:'%.2f'}</strong></td>
              <td>{if $x.id_ts_settlement_statement}#{$x.id_ts_settlement_statement|intval}{else}<span class="text-muted">—</span>{/if}</td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {else}
      <p class="ts-note">{l s='No entitlement recorded yet.' d='Modules.Twizasolidarity.Admin'}</p>
    {/if}
  </div>
</div>
