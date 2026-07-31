{*
 * TWIZA Solidarity — health and configuration page.
 * Read-only. Offers exactly one action, and that action mutates nothing.
 *}

<div class="ts-health">

  <div class="panel">
    <div class="panel-heading">
      <i class="icon-heartbeat"></i> {l s='TWIZA Solidarity — Health' d='Modules.Twizasolidarity.Admin'}
    </div>

    <p class="ts-intro">
      {l s='This module currently provides technical infrastructure only: lifecycle, schema versioning, this page and diagnostics. No cooperative, sales point, stock or order behaviour is implemented yet.' d='Modules.Twizasolidarity.Admin'}
    </p>

    <form method="post" action="{$ts_form_action|escape:'html':'UTF-8'}">
      <button type="submit" name="submitTsRunDiagnostics" class="btn btn-default">
        <i class="icon-refresh"></i> {l s='Run non-destructive diagnostics' d='Modules.Twizasolidarity.Admin'}
      </button>
      <span class="help-block ts-inline-help">
        {l s='Recomputes every check below. Writes nothing to the database.' d='Modules.Twizasolidarity.Admin'}
      </span>
    </form>
  </div>

  <div class="row">
    <div class="col-lg-6">
      <div class="panel">
        <div class="panel-heading"><i class="icon-info-circle"></i> {l s='Environment' d='Modules.Twizasolidarity.Admin'}</div>
        <table class="table ts-table">
          <tbody>
          {foreach from=$ts_environment item=row}
            <tr>
              <td class="ts-label">{$row.label|escape:'html':'UTF-8'}</td>
              <td class="ts-value"><span class="ts-badge ts-{$row.status|escape:'html':'UTF-8'}">{$row.value|escape:'html':'UTF-8'}</span></td>
            </tr>
          {/foreach}
          </tbody>
        </table>
      </div>
    </div>

    <div class="col-lg-6">
      <div class="panel">
        <div class="panel-heading"><i class="icon-cogs"></i> {l s='Installation state' d='Modules.Twizasolidarity.Admin'}</div>
        <table class="table ts-table">
          <tbody>
          {foreach from=$ts_installation item=row}
            <tr>
              <td class="ts-label">{$row.label|escape:'html':'UTF-8'}</td>
              <td class="ts-value"><span class="ts-badge ts-{$row.status|escape:'html':'UTF-8'}">{$row.value|escape:'html':'UTF-8'}</span></td>
            </tr>
          {/foreach}
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="panel">
    <div class="panel-heading"><i class="icon-check-square-o"></i> {l s='Environment checks' d='Modules.Twizasolidarity.Admin'}</div>
    <table class="table ts-table">
      <tbody>
      {foreach from=$ts_checks item=row}
        <tr>
          <td class="ts-label">{$row.label|escape:'html':'UTF-8'}</td>
          <td class="ts-value"><span class="ts-badge ts-{$row.status|escape:'html':'UTF-8'}">{$row.value|escape:'html':'UTF-8'}</span></td>
        </tr>
      {/foreach}
      </tbody>
    </table>
  </div>

  <div class="panel">
    <div class="panel-heading"><i class="icon-warning"></i> {l s='Known risks (informational)' d='Modules.Twizasolidarity.Admin'}</div>
    <p class="ts-intro">
      {l s='These conditions pre-date this module. It reports them and does not change them.' d='Modules.Twizasolidarity.Admin'}
    </p>
    <table class="table ts-table">
      <tbody>
      {foreach from=$ts_risks item=row}
        <tr>
          <td class="ts-label">{$row.label|escape:'html':'UTF-8'}</td>
          <td class="ts-value"><span class="ts-badge ts-{$row.status|escape:'html':'UTF-8'}">{$row.value|escape:'html':'UTF-8'}</span></td>
        </tr>
      {/foreach}
      </tbody>
    </table>
  </div>

  <div class="panel">
    <div class="panel-heading">
      <i class="icon-stethoscope"></i> {l s='Data integrity' d='Modules.Twizasolidarity.Admin'}
      {if $ts_integrity_problems > 0}
        <span class="ts-badge ts-warning">{$ts_integrity_problems|intval}</span>
      {else}
        <span class="ts-badge ts-ok">{l s='Clean' d='Modules.Twizasolidarity.Admin'}</span>
      {/if}
    </div>
    <p class="ts-intro">
      {l s='Read-only checks. Nothing here is repaired automatically — each row links to the screen where it can be corrected by hand.' d='Modules.Twizasolidarity.Admin'}
    </p>
    <div class="table-responsive">
      <table class="table ts-table">
        <thead>
          <tr>
            <th>{l s='Check' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Count' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Examples' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Fix in' d='Modules.Twizasolidarity.Admin'}</th>
          </tr>
        </thead>
        <tbody>
        {foreach from=$ts_integrity item=check}
          <tr>
            <td class="ts-label">{$check.label|escape:'html':'UTF-8'}</td>
            <td><span class="ts-badge ts-{$check.severity|escape:'html':'UTF-8'}">{$check.count|intval}</span></td>
            <td>{if $check.sample}<code>{$check.sample|escape:'html':'UTF-8'}</code>{else}<span class="ts-muted">—</span>{/if}</td>
            <td>
              {if $check.count > 0}
                <a href="{$link->getAdminLink($check.target)|escape:'html':'UTF-8'}">{$check.target|escape:'html':'UTF-8'}</a>
              {else}
                <span class="ts-muted">—</span>
              {/if}
            </td>
          </tr>
        {/foreach}
        </tbody>
      </table>
    </div>
  </div>

  <div class="panel">
    <div class="panel-heading"><i class="icon-list"></i> {l s='Configuration keys' d='Modules.Twizasolidarity.Admin'}</div>
    <table class="table ts-table">
      <thead>
        <tr>
          <th>{l s='Key' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Present' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Value' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='Owner' d='Modules.Twizasolidarity.Admin'}</th>
          <th>{l s='On uninstall' d='Modules.Twizasolidarity.Admin'}</th>
        </tr>
      </thead>
      <tbody>
      {foreach from=$ts_configuration item=row}
        <tr>
          <td><code>{$row.key|escape:'html':'UTF-8'}</code></td>
          <td>{$row.present|escape:'html':'UTF-8'}</td>
          <td>{$row.value|escape:'html':'UTF-8'}</td>
          <td>{$row.owner|escape:'html':'UTF-8'}</td>
          <td>{$row.uninstall|escape:'html':'UTF-8'}</td>
        </tr>
      {/foreach}
      </tbody>
    </table>
  </div>

  <div class="panel">
    <div class="panel-heading"><i class="icon-database"></i> {l s='Schema history' d='Modules.Twizasolidarity.Admin'}</div>
    {if $ts_schema_history}
      <table class="table ts-table">
        <thead>
          <tr>
            <th>{l s='Schema version' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Module version' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Applied at' d='Modules.Twizasolidarity.Admin'}</th>
            <th>{l s='Note' d='Modules.Twizasolidarity.Admin'}</th>
          </tr>
        </thead>
        <tbody>
        {foreach from=$ts_schema_history item=row}
          <tr>
            <td>{$row.schema_version|escape:'html':'UTF-8'}</td>
            <td>{$row.module_version|escape:'html':'UTF-8'}</td>
            <td>{$row.applied_at|escape:'html':'UTF-8'}</td>
            <td>{$row.note|escape:'html':'UTF-8'}</td>
          </tr>
        {/foreach}
        </tbody>
      </table>
    {else}
      <p class="ts-intro">{l s='No schema history recorded.' d='Modules.Twizasolidarity.Admin'}</p>
    {/if}
  </div>

  <div class="panel">
    <div class="panel-heading"><i class="icon-plug"></i> {l s='Registered hooks' d='Modules.Twizasolidarity.Admin'}</div>
    {if $ts_hooks_count > 0}
      <ul class="ts-list">
        {foreach from=$ts_hooks item=hook}
          <li><code>{$hook|escape:'html':'UTF-8'}</code></li>
        {/foreach}
      </ul>
    {else}
      <p class="ts-intro">
        {l s='None. This module registers no hook, because it has no behaviour to attach to the store yet.' d='Modules.Twizasolidarity.Admin'}
      </p>
    {/if}
  </div>

  <div class="panel">
    <div class="panel-heading"><i class="icon-shield"></i> {l s='Uninstall policy' d='Modules.Twizasolidarity.Admin'}</div>
    <div class="row">
      <div class="col-lg-6">
        <h4>{l s='A standard uninstall removes' d='Modules.Twizasolidarity.Admin'}</h4>
        <ul class="ts-list">
          {foreach from=$ts_uninstall_scope.removes item=line}
            <li>{$line|escape:'html':'UTF-8'}</li>
          {/foreach}
        </ul>
      </div>
      <div class="col-lg-6">
        <h4>{l s='A standard uninstall retains' d='Modules.Twizasolidarity.Admin'}</h4>
        <ul class="ts-list">
          {foreach from=$ts_uninstall_scope.retains item=line}
            <li>{$line|escape:'html':'UTF-8'}</li>
          {/foreach}
        </ul>
      </div>
    </div>
    <div class="alert alert-info ts-purge-note">
      <strong>{l s='Destructive purge:' d='Modules.Twizasolidarity.Admin'}</strong>
      {if $ts_purge_available}
        {l s='Available.' d='Modules.Twizasolidarity.Admin'}
      {else}
        {$ts_purge_reason|escape:'html':'UTF-8'}
      {/if}
    </div>
  </div>

</div>
