{*
 * TWIZA Solidarity — cooperative accounts (SSP-1).
 *
 * An employee grants and revokes cooperative memberships here. No cooperative
 * can reach this screen, and SSP-1 ships no screen that a cooperative can
 * reach at all.
 *
 * No business logic lives in this file. "Would this membership resolve today"
 * is decided in the controller from the same three cooperative conditions the
 * resolver applies, and arrives here as a boolean.
 *}

<div class="ts-health ts-coop-users">

  <div class="panel">
    <div class="panel-heading">
      <i class="icon-user"></i> {l s='Cooperative accounts' d='Modules.Twizasolidarity.Admin'}
      <span class="badge">{$ts_active_count|intval}</span>
    </div>
    <p class="ts-intro">
      {l s='A cooperative account is an existing store customer who is allowed to act for one cooperative. It is not a Back Office account, it carries no password of its own, and it grants nothing beyond that cooperative.' d='Modules.Twizasolidarity.Admin'}
    </p>
    <p class="ts-intro">
      {l s='Mapping is explicit. Nothing here is inferred from a matching email address, name or phone number, and no membership is ever created by an upgrade.' d='Modules.Twizasolidarity.Admin'}
    </p>
  </div>

  {* ─────────────── Look up a customer before granting ─────────────── *}
  {if $ts_can_edit}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-search"></i> {l s='Check a customer first' d='Modules.Twizasolidarity.Admin'}
    </div>
    <p class="ts-intro">
      {l s='A membership is created from an id typed into a box, and a typo in that box gives a stranger the run of a cooperative. Look the id up before you grant it. This is not a search by name — the mapping must stay deliberate.' d='Modules.Twizasolidarity.Admin'}
    </p>
    <form method="get" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-filter-form">
      <div class="row">
        <div class="col-lg-3">
          <label>{l s='Customer ID' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="number" min="1" class="form-control" name="ts_lookup_customer"
                 value="{if $ts_lookup}{$ts_lookup.id|intval}{/if}" />
        </div>
        <div class="col-lg-3">
          <label>&nbsp;</label>
          <button type="submit" class="btn btn-default form-control">{l s='Look up' d='Modules.Twizasolidarity.Admin'}</button>
        </div>
      </div>
    </form>

    {if $ts_lookup}
      {if !$ts_lookup.found}
        <p class="alert alert-warning">{l s='No such customer, or the account has been deleted.' d='Modules.Twizasolidarity.Admin'}</p>
      {else}
        <table class="table">
          <tr><th>{l s='Customer' d='Modules.Twizasolidarity.Admin'}</th>
              <td>#{$ts_lookup.id|intval} — {$ts_lookup.name|escape:'html':'UTF-8'} &lt;{$ts_lookup.email|escape:'html':'UTF-8'}&gt;</td></tr>
          <tr><th>{l s='Account state' d='Modules.Twizasolidarity.Admin'}</th>
              <td>{if $ts_lookup.active}{l s='active' d='Modules.Twizasolidarity.Admin'}{else}{l s='disabled' d='Modules.Twizasolidarity.Admin'}{/if}</td></tr>
          <tr><th>{l s='Cooperative access' d='Modules.Twizasolidarity.Admin'}</th>
              <td>
                {if $ts_lookup.has_active_membership}
                  <span class="badge badge-warning">{$ts_lookup.membership_cooperative|escape:'html':'UTF-8'} ({$ts_lookup.membership_role|escape:'html':'UTF-8'})</span>
                  <small class="text-muted">{l s='One customer may act for one cooperative. Revoke this before granting another.' d='Modules.Twizasolidarity.Admin'}</small>
                {else}
                  <span class="badge badge-success">{l s='none — free to link' d='Modules.Twizasolidarity.Admin'}</span>
                {/if}
              </td></tr>
        </table>
      {/if}
    {/if}
  </div>
  {/if}

  {* ─────────────── Grant ─────────────── *}
  {if $ts_can_edit}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-plus"></i> {l s='Grant access' d='Modules.Twizasolidarity.Admin'}
    </div>

    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-form">
      <div class="row">
        <div class="col-lg-3">
          <label>{l s='Customer ID' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="number" min="1" class="form-control" name="id_customer" required />
          <p class="help-block">{l s='The PrestaShop customer, by id. The customer must already exist.' d='Modules.Twizasolidarity.Admin'}</p>
        </div>
        <div class="col-lg-4">
          <label>{l s='Cooperative' d='Modules.Twizasolidarity.Admin'}</label>
          <select name="id_ts_cooperative" class="form-control" required>
            <option value="">{l s='Choose…' d='Modules.Twizasolidarity.Admin'}</option>
            {foreach from=$ts_cooperatives item=coop}
              <option value="{$coop.id_ts_cooperative|intval}">
                {$coop.code|escape:'html':'UTF-8'} — {$coop.legal_name|escape:'html':'UTF-8'}
              </option>
            {/foreach}
          </select>
        </div>
        <div class="col-lg-2">
          <label>{l s='Role' d='Modules.Twizasolidarity.Admin'}</label>
          <select name="role" class="form-control">
            {foreach from=$ts_roles key=roleKey item=roleLabel}
              <option value="{$roleKey|escape:'html':'UTF-8'}"{if $roleKey == $ts_default_role} selected="selected"{/if}>
                {$roleLabel|escape:'html':'UTF-8'}
              </option>
            {/foreach}
          </select>
        </div>
        <div class="col-lg-3">
          <label>{l s='Note' d='Modules.Twizasolidarity.Admin'}</label>
          <input type="text" class="form-control" name="note" maxlength="255" />
        </div>
      </div>
      <div class="panel-footer">
        <button type="submit" name="submitTsMembershipGrant" class="btn btn-default pull-right">
          <i class="process-icon-save"></i> {l s='Grant' d='Modules.Twizasolidarity.Admin'}
        </button>
      </div>
    </form>
  </div>
  {/if}

  {* ─────────────── Memberships ─────────────── *}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-list"></i> {l s='Memberships' d='Modules.Twizasolidarity.Admin'}
      <span class="badge">{$ts_total_count|intval}</span>
    </div>

    {if $ts_memberships|@count == 0}
      <p class="ts-empty">
        {l s='No cooperative account exists yet. That is the expected state until somebody is deliberately given one.' d='Modules.Twizasolidarity.Admin'}
      </p>
    {else}
      <table class="table">
        <thead>
          <tr>
            <th>{l s='Customer' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Cooperative' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Role' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='State' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Granted' d='Modules.Twizasolidarity.Admin'}</th>
            {if $ts_can_edit}<th></th>{/if}
          </tr>
        </thead>
        <tbody>
          {foreach from=$ts_memberships item=m}
            <tr>
              <td>#{$m.id_customer|intval}</td>
              <td>
                {$m.cooperative_code|escape:'html':'UTF-8'}
                <small class="text-muted">{$m.cooperative_name|escape:'html':'UTF-8'}</small>
              </td>
              <td>{$m.role_label|escape:'html':'UTF-8'}</td>
              <td>
                {if !$m.active}
                  <span class="badge badge-danger">{l s='Revoked' d='Modules.Twizasolidarity.Admin'}</span>
                  {if $m.revoked_at}<small>{$m.revoked_at|escape:'html':'UTF-8'}</small>{/if}
                  {if $m.revoke_reason}<small class="text-muted">{$m.revoke_reason|escape:'html':'UTF-8'}</small>{/if}
                {elseif !$m.resolves}
                  <span class="badge badge-warning">{l s='Active, but does not resolve' d='Modules.Twizasolidarity.Admin'}</span>
                  <small class="text-muted">{l s='The cooperative is not approved, verified and active.' d='Modules.Twizasolidarity.Admin'}</small>
                {else}
                  <span class="badge badge-success">{l s='Active' d='Modules.Twizasolidarity.Admin'}</span>
                {/if}
              </td>
              <td>
                {$m.granted_at|escape:'html':'UTF-8'}
                <small class="text-muted">{l s='by employee' d='Modules.Twizasolidarity.Admin'} #{$m.granted_by|intval}</small>
              </td>
              {if $ts_can_edit}
                <td class="text-right">
                  {if $m.active}
                    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form">
                      <input type="hidden" name="id_customer" value="{$m.id_customer|intval}" />
                      <input type="hidden" name="id_ts_cooperative" value="{$m.id_cooperative|intval}" />
                      <input type="text" name="revoke_reason" class="form-control input-sm"
                             placeholder="{l s='Reason' d='Modules.Twizasolidarity.Admin'}" maxlength="255" />
                      <button type="submit" name="submitTsMembershipRevoke" class="btn btn-xs btn-danger">
                        {l s='Revoke' d='Modules.Twizasolidarity.Admin'}
                      </button>
                    </form>
                  {else}
                    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}" class="ts-inline-form">
                      <input type="hidden" name="id_customer" value="{$m.id_customer|intval}" />
                      <input type="hidden" name="id_ts_cooperative" value="{$m.id_cooperative|intval}" />
                      <input type="hidden" name="role" value="{$m.role|escape:'html':'UTF-8'}" />
                      <button type="submit" name="submitTsMembershipGrant" class="btn btn-xs btn-default">
                        {l s='Restore' d='Modules.Twizasolidarity.Admin'}
                      </button>
                    </form>
                  {/if}
                </td>
              {/if}
            </tr>
          {/foreach}
        </tbody>
      </table>
    {/if}
  </div>

  {* ─────────────── Audit ─────────────── *}
  <div class="panel">
    <div class="panel-heading">
      <i class="icon-lock"></i> {l s='Access audit trail' d='Modules.Twizasolidarity.Admin'}
      <span class="badge">{$ts_audit_total|intval}</span>
    </div>
    <p class="ts-intro">
      {l s='Append-only. Nothing in the module updates or deletes one of these rows. Refusals are recorded as well as grants, because the question after an incident is what was turned away.' d='Modules.Twizasolidarity.Admin'}
      {if $ts_audit_denied > 0}
        <strong>{l s='Refusals so far:' d='Modules.Twizasolidarity.Admin'} {$ts_audit_denied|intval}</strong>
      {/if}
    </p>

    {if $ts_audit_events|@count == 0}
      <p class="ts-empty">{l s='No access event has been recorded yet.' d='Modules.Twizasolidarity.Admin'}</p>
    {else}
      <table class="table">
        <thead>
          <tr>
            <th>{l s='When' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Action' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Customer' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Cooperative' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Outcome' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Reason' d='Modules.Twizasolidarity.Admin'}</th>
          </tr>
        </thead>
        <tbody>
          {foreach from=$ts_audit_events item=e}
            <tr>
              <td>{$e.occurred_at|escape:'html':'UTF-8'}</td>
              <td><code>{$e.action|escape:'html':'UTF-8'}</code></td>
              <td>{if $e.id_customer}#{$e.id_customer|intval}{else}—{/if}</td>
              <td>{if $e.id_ts_cooperative}#{$e.id_ts_cooperative|intval}{else}—{/if}</td>
              <td>
                {if $e.outcome == 'denied'}
                  <span class="badge badge-danger">{$e.outcome|escape:'html':'UTF-8'}</span>
                {else}
                  <span class="badge">{$e.outcome|escape:'html':'UTF-8'}</span>
                {/if}
              </td>
              <td><small>{$e.reason|escape:'html':'UTF-8'}</small></td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {/if}
  </div>

</div>
